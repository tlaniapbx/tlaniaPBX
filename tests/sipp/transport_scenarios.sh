#!/bin/bash
# Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
#
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-3.0-or-later
# Batería de transporte/seguridad PJSIP y AMI (misión §6.2/§6.3) sobre el stack
# dedicado tlania-runtime (docker/tests/runtime-compose.yaml):
#
#   T. TLS      — certificado de prueba en /etc/asterisk/keys (ruta por defecto
#                 del producto) → transport-tls generado por retrieve_conf;
#                 REGISTER/INVITE por TLS (sipp -t l1, CA verificada) de 650
#                 (transport=transport-tls) → contacto TLS y llamada contestada.
#                 Intento por UDP contra el endpoint TLS: informativo (no soportado).
#   S. SRTP     — 651 con media_encryption=sdes: oferta RTP/SAVP + a=crypto por TLS
#                 → 200 con RTP/SAVP + a=crypto, CHANNEL(rtp,secure,audio)=1 y RTP
#                 saliente; oferta en claro → 488.
#   W. WebRTC   — 652 con las opciones del "PJSIP WebRTC Device" (transport-wss,
#                 dtls, ice, avpf, rtcp_mux) → endpoint cargado, HTTPS 8089 con
#                 /ws, REGISTER por WS (8088) y WSS (8089), INVITE WebRTC por WSS
#                 → 200 con DTLS (huella del certificado instalado) e ICE.
#                 El medio DTLS-SRTP/ICE no es comprobable con sipp.
#   A. AMI      — usuario de solo lectura creado con manager_add() (módulo
#                 manager): secret bueno/malo, Ping sí / Command y Originate no,
#                 filtrado de eventos por clase (Events on/system/off), cola con
#                 eventwhencalled/eventmemberstatus sin esas claves en el .conf,
#                 php-asmanager del framework a través de un reinicio y una
#                 parada de Asterisk, retrieve_conf tras el reinicio.
#
# Fixtures (todas con marca y retiradas al final):
# - /etc/asterisk/keys/asterisk.pem (cert+clave, CN tlania-transport-lab, firmado
#   por una CA efímera generada en el contenedor; la CA va a sipptest para
#   verificar el servidor). Es la ruta por defecto de HTTPSCERTFILE y del campo
#   "certfile" de la página PJSIP Settings.
# - pjsipsettings certfile/method con seq=97 (la marca): lo que guarda la página
#   (sipsettings/install.php siembra ya certfile=$CERT y method=tlsv1_2: esas
#   filas con los valores por defecto no son datos ajenos y no se borran)
#   PJSIP Settings con sus valores por defecto al pulsar Submit.
# - devices 650-652 (descripción 'transport-lab') con core_devices_add() y los
#   campos devinfo_* del formulario; se borran con core_devices_del().
# - manager 'batt_ami_ro' (permit 127.0.0.1/32, write vacío) con manager_add().
# - cola 851 (descr 'Transport Q') con eventwhencalled/eventmemberstatus=yes.
# El preflight aborta (exit 2) sin tocar nada si cualquiera de esos IDs/ficheros
# tiene datos ajenos (comparaciones NULL-safe).
#
# El escenario A reinicia y para Asterisk (systemctl): al final Asterisk queda
# arrancado y sin los listeners TLS (5067) ni HTTPS (8089) de la batería.
# La clave root de MariaDB se lee y se usa solo dentro del contenedor.
#
# Uso: cd tests/sipp && DOCKER="sudo docker" ./transport_scenarios.sh
set -u
D="${DOCKER:-sudo docker}"
P=tlania-runtime-pbx-1
S=tlania-runtime-sipptest-1
PBX=172.31.0.10
SECRET=sippdev
TLS_PORT=5067            # tlsbindport por defecto del producto (pjsipsettings)
KEYS=/etc/asterisk/keys
CERT=$KEYS/asterisk.pem  # HTTPSCERTFILE y "certfile" por defecto
CN=tlania-transport-lab
MARK_SEQ=97              # marca de las filas pjsipsettings de la batería
MGR=batt_ami_ro
MGR_SECRET=BattRo.2026
QUEUE=851
CA=/tmp/tlslab-ca.pem    # CA de prueba en sipptest
cd "$(dirname "$0")" || exit 1

PASSED=0; FAILED=0; INFO=0; CLEANED_T=0; CLEANED_A=0
check() {
    if [ "$2" = "0" ]; then echo "PASS: $1"; PASSED=$((PASSED+1));
    else echo "FAIL: $1 — $3"; FAILED=$((FAILED+1)); fi
}
info() { echo "INFO: $1"; INFO=$((INFO+1)); }
if ! $D exec "$P" grep -q '^mysqlrootpwd=' /etc/tlania.conf 2>/dev/null; then
    echo "ABORT: no hay mysqlrootpwd en /etc/tlania.conf de $P"; exit 2
fi
sqlq()  { $D exec "$P" sh -c 'MYSQL_PWD=$(sed -n "s/^mysqlrootpwd=//p" /etc/tlania.conf) exec mariadb -N -u root "$1" -e "$2"' _ "$1" "$2"; }
mx()    { sqlq asterisk "$1" 2>/dev/null; }
wait_until() {
    local t=$(( $1 * 2 )); shift
    while [ "$t" -gt 0 ]; do "$@" && return 0; sleep 0.5; t=$((t-1)); done
    return 1
}
ast()      { $D exec "$P" asterisk -rx "$1" 2>&1; }
retrieve() { $D exec "$P" runuser -u asterisk -- /var/lib/asterisk/bin/retrieve_conf >/dev/null 2>&1; echo $?; }
reload_all() {
    $D exec "$P" bash -c 'for m in res_pjsip.so res_pjsip_endpoint_identifier_ip.so res_pjsip_authenticator_digest.so http; do asterisk -rx "module reload $m" >/dev/null 2>&1; done; asterisk -rx "manager reload" >/dev/null 2>&1; asterisk -rx "module reload app_queue.so" >/dev/null 2>&1'
}
logmark()  { $D exec "$P" wc -l /var/log/asterisk/full 2>/dev/null | awk '{print $1}'; }
logslice() { $D exec "$P" tail -n "+$(( $1 + 1 ))" /var/log/asterisk/full 2>/dev/null; }
has_channel() { ast "core show channels" | grep -q "^$1"; }
no_channels() { ! ast "core show channels" | grep -qE "^(PJSIP|Local)/"; }
has_contact() { ast "pjsip show contacts" | grep -qE "$1"; }
# pjsip_stat CANAL DESPLAZAMIENTO: contador de 'pjsip show channelstats' contado
# desde la columna del canal (la de BridgeId va vacía si no hay bridge):
# +3 = RX count, +7 = TX count
pjsip_stat() { ast "pjsip show channelstats" | awk -v c="$1" -v o="$2" '{for (i=1;i<=NF;i++) if (index($i,c)==1) {print $(i+o); exit}}'; }
chan_of()   { ast "core show channels concise" | awk -F'!' -v c="$1" 'index($1,c)==1 {print $1; exit}'; }
asterisk_up() { $D exec "$P" asterisk -rx "core waitfullybooted" >/dev/null 2>&1; }
ami() { $D exec "$P" runuser -u asterisk -- php /tmp/ami_client.php "$@" 2>&1; }
# sipp en segundo plano en sipptest; sipp_rc NOMBRE SEG devuelve su exit
sipp_bg() { # $1=nombre $2=xml $3=args
    $D exec "$S" rm -f "/tmp/sipp-$1.rc" "/tmp/sipp-$1.msg" >/dev/null 2>&1
    $D exec -d "$S" sh -c "cd /tmp && sipp -sf /tmp/$2 -trace_err -trace_msg -message_file /tmp/sipp-$1.msg $3 >/tmp/sipp-$1.log 2>&1; echo \$? >/tmp/sipp-$1.rc"
}
sipp_rc() {
    wait_until "$2" $D exec "$S" test -s "/tmp/sipp-$1.rc"
    $D exec "$S" cat "/tmp/sipp-$1.rc" 2>/dev/null || echo timeout
}
# líneas SDP del primer "SIP/2.0 200" de la traza de mensajes de sipp
sdp_200() { $D exec "$S" awk '/^SIP\/2.0 200/ {f=1} f && /^(m=|a=)/ {print} f && /^-{10,}/ {exit}' "/tmp/sipp-$1.msg" 2>/dev/null; }

# PHP con el bootstrap de TlaniaPBX (como usuario asterisk)
dev_fixture() { # apply|clean: devices 650-652 con core_devices_add()/core_devices_del()
    $D exec -i "$P" runuser -u asterisk -- php -- "$1" "$SECRET" "$CERT" 2>&1 <<'PHP' | tail -n 2
<?php
$bootstrap_settings['tlaniapbx_auth'] = false;
require '/etc/tlaniapbx.conf';
list(, $act, $secret, $cert) = $argv;
$mark = 'transport-lab';
// campos devinfo_* como los envía el formulario de dispositivos PJSIP
$common = array('secret' => $secret, 'context' => 'from-internal', 'dial' => '', 'nat' => 'yes',
    'disallow' => 'all', 'allow' => 'ulaw&alaw', 'max_contacts' => '2', 'remove_existing' => 'yes',
    'direct_media' => 'no');
$devs = array(
    '650' => $common + array('transport' => 'transport-tls', 'media_encryption' => 'no'),
    '651' => $common + array('transport' => 'transport-tls', 'media_encryption' => 'sdes'),
    // valores por defecto del tipo "PJSIP WebRTC Device" (core_devices_configpageload)
    '652' => array('secret' => $secret, 'context' => 'from-internal', 'dial' => '', 'nat' => 'yes',
        'transport' => 'transport-wss', 'use_avpf' => 'yes', 'rtcp_mux' => 'yes', 'ice_support' => 'yes',
        'media_encryption' => 'dtls', 'dtls_verify' => 'fingerprint', 'media_use_received_transport' => 'yes',
        'disallow' => 'all', 'allow' => 'ulaw,alaw,g722,gsm,vp9,vp8,h264,opus', 'dtls_setup' => 'actpass',
        'dtls_cert_file' => $cert, 'dtls_private_key' => $cert, 'max_contacts' => '2', 'remove_existing' => 'yes'),
);
foreach (array_keys($devs) as $id) {
    $d = core_devices_get($id);
    if (!empty($d) && $d['description'] === $mark) core_devices_del($id);
}
if ($act === 'apply') {
    $_REQUEST['display'] = 'extensions';
    foreach ($devs as $id => $opts) {
        foreach (array_keys($_REQUEST) as $k) if (strpos($k, 'devinfo_') === 0) unset($_REQUEST[$k]);
        foreach ($opts as $k => $v) $_REQUEST["devinfo_$k"] = $v;
        if (!core_devices_add($id, 'pjsip', '', 'fixed', $id, $mark)) { echo "core_devices_add $id falló\n"; exit(1); }
    }
}
echo "DEV-FIXTURE-OK\n";
PHP
}
mgr_fixture() { # apply|clean: manager de solo lectura con manager_add()/manager_del()
    $D exec -i "$P" runuser -u asterisk -- php -- "$1" "$MGR" "$MGR_SECRET" 2>&1 <<'PHP' | tail -n 2
<?php
$bootstrap_settings['tlaniapbx_auth'] = false;
require '/etc/tlaniapbx.conf';
list(, $act, $name, $secret) = $argv;
$m = manager_get($name);
if (!empty($m) && $m['permit'] === '127.0.0.1/255.255.255.255' && $m['write'] === '') manager_del($name);
if ($act === 'apply') {
    // todas las casillas de lectura del formulario, ninguna de escritura
    $rw = manager_format_in(array('rsystem' => 1, 'rcall' => 1, 'rlog' => 1, 'rverbose' => 1, 'rcommand' => 1,
        'ragent' => 1, 'ruser' => 1, 'rconfig' => 1, 'rdtmf' => 1, 'rreporting' => 1, 'rcdr' => 1, 'rdialplan' => 1));
    manager_add($name, $secret, '0.0.0.0/0.0.0.0', '127.0.0.1/255.255.255.255', $rw['read'], $rw['write']);
    if (empty(manager_get($name))) { echo "manager_add falló\n"; exit(1); }
}
echo "MGR-FIXTURE-OK\n";
PHP
}

preflight() {
    local q="SELECT CONCAT_WS(' ', 'devices', id, description) FROM devices WHERE id IN ('650','651','652') AND NOT (description <=> 'transport-lab')
      UNION ALL SELECT CONCAT_WS(' ', 'users', extension, name) FROM users WHERE extension IN ('650','651','652')
      UNION ALL SELECT CONCAT_WS(' ', 'sip', id, 'sin device marcado') FROM sip WHERE id IN ('650','651','652') AND NOT EXISTS (SELECT 1 FROM devices d WHERE d.id=sip.id AND d.description <=> 'transport-lab') GROUP BY id
      UNION ALL SELECT CONCAT_WS(' ', 'pjsipsettings', keyword, data, seq) FROM pjsipsettings WHERE keyword IN ('certfile','method') AND NOT (seq <=> $MARK_SEQ) AND NOT ((keyword = 'certfile' AND data <=> '$CERT') OR (keyword = 'method' AND data <=> 'tlsv1_2'))
      UNION ALL SELECT CONCAT_WS(' ', 'manager', name, permit) FROM manager WHERE name='$MGR' AND NOT (permit <=> '127.0.0.1/255.255.255.255' AND \`write\` <=> '')
      UNION ALL SELECT CONCAT_WS(' ', 'queues_config', extension, descr) FROM queues_config WHERE extension='$QUEUE' AND NOT (descr <=> 'Transport Q')"
    local foreign
    foreign=$(sqlq asterisk "$q" 2>/dev/null) || { echo "ABORT: preflight no pudo consultar la base asterisk en $P"; return 1; }
    # certificado: solo se toca si es el de la batería (CN); asterisk.key ajena
    # cambiaría lo que genera el producto (cert+clave separados)
    local certinfo
    certinfo=$($D exec "$P" sh -c "
        [ -e $CERT ] && ! openssl x509 -in $CERT -noout -subject 2>/dev/null | grep -q 'CN *= *$CN\$' && echo 'fichero $CERT ajeno'
        [ -e $KEYS/asterisk.key ] && echo 'fichero $KEYS/asterisk.key ajeno'
        true")
    foreign="$foreign${certinfo:+$'\n'$certinfo}"
    if [ -n "$foreign" ]; then
        echo "ABORT: los IDs/ficheros de la batería ya tienen datos ajenos; no se toca nada:"
        echo "$foreign" | sed 's/^/  /'
        return 1
    fi
}

cert_install() {
    # CA efímera + certificado de servidor (SAN IP del PBX), generados en el
    # contenedor; se instala el PEM combinado cert+clave en la ruta por defecto
    $D exec "$P" sh -c "
        set -e
        rm -rf /tmp/tlslab; mkdir -m 700 /tmp/tlslab; cd /tmp/tlslab
        openssl req -x509 -newkey rsa:2048 -nodes -keyout ca.key -out ca.pem -days 2 -subj '/CN=$CN-ca' 2>/dev/null
        openssl req -newkey rsa:2048 -nodes -keyout srv.key -out srv.csr -subj '/CN=$CN' 2>/dev/null
        printf 'subjectAltName=IP:$PBX,IP:127.0.0.1\nextendedKeyUsage=serverAuth\n' > ext.cnf
        openssl x509 -req -in srv.csr -CA ca.pem -CAkey ca.key -CAcreateserial -out srv.pem -days 2 -extfile ext.cnf 2>/dev/null
        if [ ! -d $KEYS ]; then mkdir -p $KEYS; touch $KEYS/.transport-lab-dir; fi
        cat srv.pem srv.key > $CERT
        chown -R asterisk:asterisk $KEYS; chmod 600 $CERT
        rm -f ca.key srv.key srv.csr
    " || return 1
    $D exec "$P" cat /tmp/tlslab/ca.pem | $D exec -i "$S" sh -c "cat > $CA"
}

cleanup_transport() {
    [ "$CLEANED_T" = "1" ] && return 0
    CLEANED_T=1
    echo '=== LIMPIEZA T/S/W: devices 650-652, filas pjsipsettings, certificado ==='
    $D exec "$S" sh -c 'pkill -f "sipp -sf /tmp/(tls|srtp|ws)_" 2>/dev/null' >/dev/null 2>&1
    ast "channel request hangup all" >/dev/null 2>&1
    DF=$(dev_fixture clean | tail -n 1)
    [ "$DF" = "DEV-FIXTURE-OK" ] || echo "AVISO: limpieza de devices 650-652: $DF"
    mx "DELETE FROM pjsipsettings WHERE keyword IN ('certfile','method') AND seq=$MARK_SEQ"
    $D exec "$P" sh -c "
        openssl x509 -in $CERT -noout -subject 2>/dev/null | grep -q 'CN *= *$CN\$' && rm -f $CERT
        if [ -e $KEYS/.transport-lab-dir ]; then rm -f $KEYS/.transport-lab-dir; rmdir $KEYS 2>/dev/null; fi
        rm -rf /tmp/tlslab" >/dev/null 2>&1
    $D exec "$S" sh -c "rm -f $CA /tmp/inf65?.txt /tmp/sipp-tls* /tmp/sipp-srtp* /tmp/sipp-ws* /tmp/sipp-udp* /tmp/tls_*errors.log /tmp/srtp_*errors.log /tmp/ws_*errors.log" >/dev/null 2>&1
    R=$(retrieve); check "limpieza T/S/W: retrieve_conf (exit 0)" "$R" "$R"
    reload_all
    NOTLS=$($D exec "$P" sh -c 'grep -c "^\[transport-tls\]" /etc/asterisk/pjsip_transport_additional.conf; grep -c "^tlsenable=yes" /etc/asterisk/http_additional.conf' | tr '\n' ' ')
    [ "$NOTLS" = "0 0 " ]; check "limpieza T/S/W: sin transport-tls ni tlsenable=yes generados" "$?" "conteos='$NOTLS'"
}

cleanup_ami() {
    [ "$CLEANED_A" = "1" ] && return 0
    CLEANED_A=1
    echo '=== LIMPIEZA A: manager de prueba, cola 851, Asterisk arrancado ==='
    # nunca dejar Asterisk parado (escenario A4)
    $D exec "$P" systemctl start asterisk >/dev/null 2>&1
    wait_until 60 asterisk_up
    MF=$(mgr_fixture clean | tail -n 1)
    [ "$MF" = "MGR-FIXTURE-OK" ] || echo "AVISO: limpieza del manager $MGR: $MF"
    mx "DELETE d FROM queues_details d JOIN queues_config c ON c.extension=d.id WHERE d.id='$QUEUE' AND c.descr='Transport Q'"
    mx "DELETE FROM queues_config WHERE extension='$QUEUE' AND descr='Transport Q'"
    $D exec "$P" sh -c 'rm -rf /tmp/ami_client.php /tmp/amilab' >/dev/null 2>&1
    R=$(retrieve); check "limpieza A: retrieve_conf (exit 0)" "$R" "$R"
    reload_all
    ast "dialplan reload" >/dev/null 2>&1
    LEFT=$($D exec "$P" sh -c "grep -c '^\[$MGR\]' /etc/asterisk/manager_additional.conf; grep -c '^\[$QUEUE\]' /etc/asterisk/queues_additional.conf" | tr '\n' ' ')
    [ "$LEFT" = "0 0 " ]; check "limpieza A: sin manager $MGR ni cola $QUEUE generados" "$?" "conteos='$LEFT'"
}
cleanup_all() { cleanup_transport; cleanup_ami; }

preflight || exit 2
trap cleanup_all EXIT

echo "=== 0. fixtures: certificado de prueba en $CERT, devices 650-652 (core_devices_add) ==="
cert_install || { echo "ABORT: no se pudo generar/instalar el certificado de prueba"; exit 2; }
DF=$(dev_fixture apply)
echo "$DF" | grep -q '^DEV-FIXTURE-OK$' || echo "AVISO: fixture devices: $DF"
for X in tls_register.xml tls_call.xml srtp_call.xml ws_call.xml; do $D cp "$X" "$S:/tmp/$X" >/dev/null 2>&1; done
for E in 650 651 652; do $D exec "$S" sh -c "printf 'SEQUENTIAL\n$E\n' > /tmp/inf$E.txt" >/dev/null 2>&1; done
$D cp ami_client.php "$P:/tmp/ami_client.php" >/dev/null 2>&1
$D exec "$P" chmod 644 /tmp/ami_client.php

echo "=== T0. valores por defecto del producto: solo el PEM combinado (lo que muestran PJSIP Settings y HTTPS) ==="
R=$(retrieve); check "T0: retrieve_conf con el certificado instalado (exit 0)" "$R" "$R"
reload_all
GEN=$($D exec "$P" cat /etc/asterisk/pjsip_transport_additional.conf 2>/dev/null)
HTTPS=$($D exec "$P" grep '^tlsenable=' /etc/asterisk/http_additional.conf 2>/dev/null)
[ "$HTTPS" = "tlsenable=yes" ]; check "T0a: HTTPS (HTTPSCERTFILE=$CERT) habilitado por el generador ($HTTPS)" "$?" "http_additional.conf: '$HTTPS'"
if echo "$GEN" | grep -q '^\[transport-tls\]'; then
    check "T0b: transport-tls generado con el certfile por defecto de PJSIP Settings" 0 ""
else
    check "T0b: transport-tls generado con el certfile por defecto de PJSIP Settings" 1 \
        "DEFECTO: sipsettings/install.php:100,120-123 siembra la clave 'certtfile' (typo) y el generador (core/functions.inc.php:493) lee 'certfile'; sin esa fila exige además $KEYS/asterisk.key (core/functions.inc.php:525-536) y descarta el transporte en silencio"
fi
# lo que guarda la página PJSIP Settings con sus valores por defecto (Submit):
# certfile=$CERT; el método TLS se prueba primero sin fila (valor sembrado)
mx "INSERT INTO pjsipsettings (keyword,data,seq,type) VALUES ('certfile','$CERT',$MARK_SEQ,0) ON DUPLICATE KEY UPDATE data=VALUES(data)"
R=$(retrieve); reload_all; sleep 1
# éxito = el servidor presenta el certificado de prueba y la cadena verifica
# (un handshake fallido también imprime "Verify return code: 0")
HS=$($D exec "$P" sh -c "timeout 5 openssl s_client -connect 127.0.0.1:$TLS_PORT -CAfile /tmp/tlslab/ca.pem </dev/null 2>&1 | grep -E '^subject=|^ *Protocol *:|Verify return code|no peer certificate' | tr -s ' ' | tr '\n' ' '")
HSLOG=$($D exec "$P" sh -c "tail -n 50 /var/log/asterisk/full | grep -m1 'no protocols available'")
if echo "$HS" | grep -q "subject=CN *= *$CN " && echo "$HS" | grep -q 'Verify return code: 0'; then
    check "T0c: handshake TLS en :$TLS_PORT sin 'method' en pjsipsettings (valor de instalación)" 0 ""
else
    check "T0c: handshake TLS en :$TLS_PORT sin 'method' en pjsipsettings (valor de instalación)" 1 \
        "DEFECTO: sin fila 'method' (sipsettings/install.php no la siembra; la página asume tlsv1_2 en sipsettings/page.pjsipsettings.php:18,161) el generador no emite method= (core/functions.inc.php:490) y pjproject usa su método por defecto, que OpenSSL 3/EL10 rechaza: '$(echo "$HSLOG" | sed 's/.*SSL routines::/SSL routines::/' | cut -c1-60)' [$HS]"
fi
mx "INSERT INTO pjsipsettings (keyword,data,seq,type) VALUES ('method','tlsv1_2',$MARK_SEQ,0) ON DUPLICATE KEY UPDATE data=VALUES(data)"
R=$(retrieve); check "T0d: retrieve_conf con certfile/method de PJSIP Settings (exit 0)" "$R" "$R"
reload_all; sleep 1
TLSCONF=$($D exec "$P" sh -c "sed -n '/^\[transport-tls\]/,/^\$/p' /etc/asterisk/pjsip_transport_additional.conf" | tr '\n' ' ')
LISTEN=$($D exec "$P" sh -c "ss -lnt | grep -cE ':($TLS_PORT|8089) '")
SHOWTLS=$(ast "pjsip show transports" | grep -E "transport-tls +tls .*:$TLS_PORT")
if echo "$TLSCONF" | grep -q "method=tlsv1_2.*cert_file=$CERT priv_key_file=$CERT bind=0.0.0.0:$TLS_PORT" && [ "$LISTEN" = "2" ] && [ -n "$SHOWTLS" ]; then
    echo "PASS: T0e: transport-tls cargado y escuchando en :$TLS_PORT, HTTPS en :8089 ($(echo "$TLSCONF" | cut -c1-150))"; PASSED=$((PASSED+1))
else
    echo "FAIL: T0e: transporte TLS (conf='$TLSCONF', listeners=$LISTEN esperado 2, show='$SHOWTLS')"; FAILED=$((FAILED+1))
fi
N=$(ast "pjsip show endpoints" | grep -cE "Endpoint: +65[012]/")
[ "$N" = "3" ]; check "T0f: endpoints 650-652 cargados" "$?" "cargados=$N esperado 3"

echo "=== T. TLS: REGISTER e INVITE de 650 (transport-tls) por TLS con la CA de prueba verificada ==="
sipp_bg tls1 tls_register.xml "-t l1 -tls_ca $CA -inf /tmp/inf650.txt -p 17060 -m 1 -timeout 20s -au 650 -ap $SECRET $PBX:$TLS_PORT"
wait_until 10 has_contact "650/sip:650@172.31.0.50:17060;transport=TLS"
CT=$(ast "pjsip show contacts" | grep -m1 "650/sip:650@172.31.0.50:17060;transport=TLS" | awk '{print $2}')
RC=$(sipp_rc tls1 20)
[ "$RC" = "0" ] && [ -n "$CT" ]; check "T1: REGISTER por TLS aceptado (sipp exit=$RC, contacto $CT)" "$?" "sipp exit=$RC contacto='$CT' — ver /tmp/sipp-tls1.log en sipptest"
LOG0=$(logmark)
sipp_bg tls2 tls_call.xml "-t l1 -tls_ca $CA -p 17062 -mp 17100 -m 1 -timeout 30s -s '*43' -key caller 650 -au 650 -ap $SECRET $PBX:$TLS_PORT"
wait_until 15 has_channel PJSIP/650-; sleep 3
CH=$(chan_of PJSIP/650-)
TX=$(pjsip_stat 650- 7)
SECSIG=$(ami getvar "$CH" 'CHANNEL(pjsip,secure)' | tail -1)
SECMED=$(ami getvar "$CH" 'CHANNEL(rtp,secure,audio)' | tail -1)
RC=$(sipp_rc tls2 20)
ANS=$(logslice "$LOG0" | grep -m1 -E "Executing \[\*43@from-internal:[0-9]+\] Answer\(\"PJSIP/650-")
if [ "$RC" = "0" ] && [ "${TX:-0}" -ge 100 ] && echo "$SECSIG" | grep -q '=1 ' && echo "$SECMED" | grep -q '=0 ' && [ -n "$ANS" ]; then
    echo "PASS: T2: INVITE por TLS a *43 contestado (sipp exit 0, RTP TX=$TX en 3 s, $SECSIG, $SECMED)"; PASSED=$((PASSED+1))
else
    echo "FAIL: T2: llamada por TLS (sipp exit=$RC, tx=$TX, '$SECSIG', '$SECMED', answer='$(echo "$ANS" | cut -c1-80)') — ver /tmp/sipp-tls2.log en sipptest"; FAILED=$((FAILED+1))
fi
wait_until 10 no_channels
# T3: Asterisk no restringe el transporte de entrada de un endpoint PJSIP
# ('transport' solo elige el transporte saliente): se documenta el resultado
sipp_bg udp1 tls_register.xml "-t u1 -inf /tmp/inf650.txt -p 17074 -m 1 -timeout 20s -au 650 -ap $SECRET $PBX:5060"
wait_until 10 has_contact "650/sip:650@172.31.0.50:17074"
UDPC=$(ast "pjsip show contacts" | grep -m1 "650/sip:650@172.31.0.50:17074" | awk '{print $2}')
RC=$(sipp_rc udp1 20)
if [ -n "$UDPC" ]; then
    info "T3: NO SOPORTADO — REGISTER por UDP del endpoint TLS 650 aceptado (sipp exit=$RC, contacto $UDPC): PJSIP no tiene restricción de transporte de entrada por endpoint ('transport' solo aplica a peticiones salientes) e TlaniaPBX no ofrece otro control"
else
    info "T3: REGISTER por UDP del endpoint TLS 650 rechazado (sipp exit=$RC)"
fi

echo "=== S. SRTP: 651 (media_encryption=sdes) negocia SDES-SRTP por TLS ==="
sipp_bg tls3 tls_register.xml "-t l1 -tls_ca $CA -inf /tmp/inf651.txt -p 17064 -m 1 -timeout 20s -au 651 -ap $SECRET $PBX:$TLS_PORT"
RCR=$(sipp_rc tls3 20)
LOG0=$(logmark)
sipp_bg srtp1 srtp_call.xml "-t l1 -tls_ca $CA -p 17066 -mp 17104 -m 1 -timeout 30s -s '*43' -key caller 651 -au 651 -ap $SECRET $PBX:$TLS_PORT"
wait_until 15 has_channel PJSIP/651-; sleep 3
CH=$(chan_of PJSIP/651-)
TX=$(pjsip_stat 651- 7)
SECMED=$(ami getvar "$CH" 'CHANNEL(rtp,secure,audio)' | tail -1)
RC=$(sipp_rc srtp1 20)
SDP=$(sdp_200 srtp1 | tr '\n' ' ')
if [ "$RC" = "0" ] && [ "$RCR" = "0" ] && echo "$SDP" | grep -qE "m=audio [0-9]+ RTP/SAVP .*a=crypto:[0-9]+ AES_CM_128_HMAC_SHA1_" && echo "$SECMED" | grep -q '=1 ' && [ "${TX:-0}" -ge 100 ]; then
    echo "PASS: S1: SDES-SRTP negociado (respuesta: $(echo "$SDP" | grep -oE 'm=audio [0-9]+ RTP/SAVP|a=crypto:[0-9]+ AES_CM_128_HMAC_SHA1_[0-9]+' | tr '\n' ' '); $SECMED; RTP TX=$TX en 3 s)"; PASSED=$((PASSED+1))
else
    echo "FAIL: S1: SDES-SRTP (sipp exit=$RC reg=$RCR, sdp200='$(echo "$SDP" | cut -c1-160)', '$SECMED', tx=$TX) — ver /tmp/sipp-srtp1.log en sipptest"; FAILED=$((FAILED+1))
fi
wait_until 10 no_channels
# S2: oferta en claro (RTP/AVP sin a=crypto) al endpoint SDES → 488
LOG0=$(logmark)
sipp_bg srtp2 tls_call.xml "-t l1 -tls_ca $CA -p 17076 -mp 17112 -m 1 -timeout 20s -s '*43' -key caller 651 -au 651 -ap $SECRET $PBX:$TLS_PORT"
RC=$(sipp_rc srtp2 25)
R488=$($D exec "$S" grep -m1 "^SIP/2.0 488" /tmp/sipp-srtp2.msg 2>/dev/null)
NEG=$(logslice "$LOG0" | grep -m1 "651: Couldn't negotiate stream")
if [ "$RC" != "0" ] && [ -n "$R488" ] && ! has_channel PJSIP/651-; then
    echo "PASS: S2: oferta RTP/AVP sin cifrar a 651 rechazada ($R488) — $(echo "$NEG" | sed 's/.*res_pjsip_session.c: *//' | cut -c1-90)"; PASSED=$((PASSED+1))
else
    echo "FAIL: S2: oferta en claro al endpoint SDES (sipp exit=$RC, respuesta='$R488', log='$NEG')"; FAILED=$((FAILED+1))
fi
ast "channel request hangup all" >/dev/null 2>&1; wait_until 10 no_channels

echo "=== W. WebRTC: 652 con las opciones del PJSIP WebRTC Device, WS/WSS por el servidor HTTP ==="
EP=$(ast "pjsip show endpoint 652")
WOPT=$(echo "$EP" | grep -E "^ (transport|media_encryption|ice_support|use_avpf|rtcp_mux|dtls_verify|dtls_setup|dtls_cert_file|media_use_received_transport) " | awk '{print $1"="$3}' | tr '\n' ' ')
HTTPST=$(ast "http show status")
if echo "$WOPT" | grep -q "transport=transport-wss" && echo "$WOPT" | grep -q "media_encryption=dtls" \
   && echo "$WOPT" | grep -q "ice_support=true" && echo "$WOPT" | grep -q "use_avpf=true" && echo "$WOPT" | grep -q "rtcp_mux=true" \
   && echo "$WOPT" | grep -q "dtls_cert_file=$CERT" && echo "$HTTPST" | grep -q "HTTPS Server Enabled and Bound to 0.0.0.0:8089" \
   && echo "$HTTPST" | grep -q "^/ws => Asterisk HTTP WebSocket"; then
    echo "PASS: W1: endpoint WebRTC cargado ($WOPT) y /ws servido por HTTP 8088 y HTTPS 8089"; PASSED=$((PASSED+1))
else
    echo "FAIL: W1: config WebRTC (opciones='$WOPT', http='$(echo "$HTTPST" | grep -E "Bound|/ws" | tr '\n' ' ')')"; FAILED=$((FAILED+1))
fi
for V in "ws1 w1 8088 17068 WS" "ws2 x1 8089 17070 WSS"; do
    set -- $V
    sipp_bg "$1" tls_register.xml "-t $2 -ws_path /ws -tls_ca $CA -inf /tmp/inf652.txt -p $4 -m 1 -timeout 20s -au 652 -ap $SECRET $PBX:$3"
    # Asterisk guarda el contacto WSS como 'transport=ws' (minúsculas): el
    # puerto local distingue WS (17068) de WSS (17070) y el Via del 200 el transporte
    wait_until 10 has_contact "652/sip:652@172.31.0.50:$4;transport=(WS|WSS|ws)"
    WC=$(ast "pjsip show contacts" | grep -m1 -E "652/sip:652@172.31.0.50:$4;transport=(WS|WSS|ws)" | awk '{print $2}')
    RC=$(sipp_rc "$1" 20)
    VIA=$($D exec "$S" awk '/^SIP\/2.0 200/ {f=1} f && /^Via:/ {print $2; exit}' "/tmp/sipp-$1.msg" 2>/dev/null)
    [ "$RC" = "0" ] && [ -n "$WC" ] && [ "$VIA" = "SIP/2.0/$5" ]; check "W2: REGISTER por $5 (:$3/ws) aceptado (sipp exit=$RC, 200 con Via $VIA, contacto $WC)" "$?" "sipp exit=$RC via='$VIA' contacto='$WC' contactos='$(ast "pjsip show contacts" | grep -E "65[012]/" | awk '{print $2}' | tr '\n' ' ')' — ver /tmp/sipp-$1.log en sipptest"
done
LOG0=$(logmark)
sipp_bg ws3 ws_call.xml "-t x1 -ws_path /ws -tls_ca $CA -p 17072 -mp 17108 -m 1 -timeout 30s -s '*43' -key caller 652 -au 652 -ap $SECRET $PBX:8089"
wait_until 15 has_channel PJSIP/652-
RC=$(sipp_rc ws3 25)
SDP=$(sdp_200 ws3)
FPA=$(echo "$SDP" | sed -n 's/^a=fingerprint:[Ss][Hh][Aa]-256 //p' | head -1 | tr -d '\r')
FPC=$($D exec "$P" sh -c "openssl x509 -in $CERT -noout -fingerprint -sha256 | sed 's/.*=//'")
if [ "$RC" = "0" ] && echo "$SDP" | grep -qE "^m=audio [0-9]+ UDP/TLS/RTP/SAVPF" && [ -n "$FPA" ] && [ "$FPA" = "$FPC" ] \
   && echo "$SDP" | grep -q "^a=ice-ufrag:" && echo "$SDP" | grep -q "^a=rtcp-mux"; then
    echo "PASS: W3: INVITE WebRTC por WSS contestado con DTLS-SRTP (huella = certificado $CERT: ${FPA:0:23}…) e ICE + rtcp-mux"; PASSED=$((PASSED+1))
else
    echo "FAIL: W3: INVITE WebRTC por WSS (sipp exit=$RC, huella respuesta='$FPA' cert='$FPC', sdp200='$(echo "$SDP" | tr '\n' ' ' | cut -c1-160)') — ver /tmp/sipp-ws3.log en sipptest"; FAILED=$((FAILED+1))
fi
info "W4: NO COMPROBABLE — medio WebRTC (handshake DTLS + ICE + SRTP): sipp no tiene pila DTLS/ICE; se comprueba la señalización (W2/W3) y la oferta DTLS de Asterisk con el certificado del producto"
ast "channel request hangup all" >/dev/null 2>&1; wait_until 10 no_channels

cleanup_transport

echo "=== A. AMI: usuario de solo lectura (módulo manager), eventos, reconexión del framework ==="
MF=$(mgr_fixture apply)
echo "$MF" | grep -q '^MGR-FIXTURE-OK$' || echo "AVISO: fixture manager: $MF"
mx "INSERT INTO queues_config (extension, descr, grppre, alertinfo, ringing, maxwait, password, ivr_id, dest, destcontinue, cwignore, queuewait, use_queue_context, togglehint) VALUES ('$QUEUE','Transport Q','','',0,'','','','','',0,0,0,0) ON DUPLICATE KEY UPDATE descr=VALUES(descr)"
mx "REPLACE INTO queues_details (id,keyword,data,flags) VALUES ('$QUEUE','strategy','ringall',0),('$QUEUE','timeout','15',0),('$QUEUE','eventwhencalled','yes',0),('$QUEUE','eventmemberstatus','yes',0)"
R=$(retrieve); check "A0: retrieve_conf con manager $MGR y cola $QUEUE (exit 0)" "$R" "$R"
reload_all
MCONF=$($D exec "$P" sh -c "sed -n '/^\[$MGR\]/,/^\$/p' /etc/asterisk/manager_additional.conf" | grep -vE '^secret' | tr '\n' ' ')
MSHOW=$(ast "manager show user $MGR" | grep -E "write perm" | tr -s ' ')
if echo "$MCONF" | grep -q "permit=127.0.0.1/255.255.255.255" && echo "$MSHOW" | grep -q "write perm: <none>"; then
    echo "PASS: A0b: manager de solo lectura generado y cargado ($(echo "$MCONF" | cut -c1-120); $MSHOW)"; PASSED=$((PASSED+1))
else
    echo "FAIL: A0b: manager $MGR (conf='$MCONF', show='$MSHOW')"; FAILED=$((FAILED+1))
fi
LOG0=$(logmark)
GOOD=$(ami raw "$MGR" "$MGR_SECRET" Ping | tr '\n' ' ')
BAD=$(ami raw "$MGR" "${MGR_SECRET}-wrong" Ping | tr '\n' ' ')
authfail_logged() { logslice "$LOG0" | grep -q "127.0.0.1 failed to authenticate as '$MGR'"; }
wait_until 5 authfail_logged
AUTHLOG=$(logslice "$LOG0" | grep -m1 "failed to authenticate as '$MGR'")
if echo "$GOOD" | grep -q "LOGIN: Success.*Ping: Success" && echo "$BAD" | grep -q "LOGIN: Error | Authentication failed" && ! echo "$BAD" | grep -q "Ping:" && [ -n "$AUTHLOG" ]; then
    echo "PASS: A1: secret correcto aceptado y erróneo rechazado ('$(echo "$BAD" | sed 's/ *$//')') — $(echo "$AUTHLOG" | sed 's/.*manager.c: //')"; PASSED=$((PASSED+1))
else
    echo "FAIL: A1: autenticación AMI (bueno='$GOOD', malo='$BAD', log='$AUTHLOG')"; FAILED=$((FAILED+1))
fi
PERM=$(ami raw "$MGR" "$MGR_SECRET" Command Originate CoreStatus | tr '\n' ' ')
ORIG=$(ast "core show channels" | grep -c "^Local/\*43@from-internal")
if echo "$PERM" | grep -q "Command: Error | Permission denied" && echo "$PERM" | grep -q "Originate: Error | Permission denied" \
   && echo "$PERM" | grep -q "CoreStatus: Error | Permission denied" && [ "$ORIG" = "0" ]; then
    echo "PASS: A2: el usuario de solo lectura no puede Command/Originate/CoreStatus ($(echo "$PERM" | sed 's/LOGIN[^|]*| [^ ]* [^ ]* //'))"; PASSED=$((PASSED+1))
else
    echo "FAIL: A2: permisos AMI (respuestas='$PERM', canales originados=$ORIG)"; FAILED=$((FAILED+1))
fi
# A3: filtrado de eventos por clase según 'Events:' del Login
$D exec "$P" sh -c 'rm -rf /tmp/amilab; mkdir -p /tmp/amilab; chown asterisk /tmp/amilab'
ev_run() { # $1=máscara: devuelve la línea EVENTS tras un originate de 3 s
    $D exec "$P" rm -f /tmp/amilab/evready "/tmp/amilab/ev_$1.out"
    $D exec -d "$P" sh -c "runuser -u asterisk -- php /tmp/ami_client.php events $MGR $MGR_SECRET $1 7 /tmp/amilab/evready > /tmp/amilab/ev_$1.out 2>&1"
    wait_until 10 $D exec "$P" test -f /tmp/amilab/evready
    ast "channel originate Local/*43@from-internal application Wait 3" >/dev/null 2>&1
    wait_until 15 $D exec "$P" grep -q '^EVENTS' "/tmp/amilab/ev_$1.out"
    $D exec "$P" grep '^EVENTS' "/tmp/amilab/ev_$1.out"
}
EON=$(ev_run on); ESYS=$(ev_run system); EOFF=$(ev_run off)
wait_until 10 no_channels
if echo "$EON" | grep -q "Newchannel=" && ! echo "$ESYS" | grep -qE "Newchannel|Newexten|Hangup=" && [ "$(echo "$EOFF" | awk '{print $2}')" = "0" ]; then
    echo "PASS: A3: eventos filtrados por clase (on: $(echo "$EON" | awk '{print $2}') eventos con Newchannel; system: '$(echo "$ESYS" | cut -c1-60)'; off: '$EOFF')"; PASSED=$((PASSED+1))
else
    echo "FAIL: A3: filtrado de eventos (on='$EON', system='$ESYS', off='$EOFF')"; FAILED=$((FAILED+1))
fi
QCONF=$($D exec "$P" sh -c "sed -n '/^\[$QUEUE\]/,/^\[/p' /etc/asterisk/queues_additional.conf")
QSHOW=$(ast "queue show $QUEUE" | head -1)
QWARN=$(logslice "$LOG0" | grep -m1 -iE "eventwhencalled|eventmemberstatus")
if [ -n "$QCONF" ] && ! echo "$QCONF" | grep -qE "^(eventwhencalled|eventmemberstatus)" && echo "$QSHOW" | grep -q "^$QUEUE " && [ -z "$QWARN" ]; then
    echo "PASS: A3b: cola $QUEUE con eventwhencalled/eventmemberstatus=yes en BD generada sin esas claves (eliminadas en Asterisk 12+) y cargada: $(echo "$QSHOW" | cut -c1-70)"; PASSED=$((PASSED+1))
else
    echo "FAIL: A3b: claves de eventos de cola (conf='$(echo "$QCONF" | tr '\n' ' ' | cut -c1-160)', show='$QSHOW', log='$QWARN')"; FAILED=$((FAILED+1))
fi
# A4: php-asmanager del framework ($astman del bootstrap, AMPMGRUSER) con una
# conexión abierta durante un reinicio y durante una parada de Asterisk
rst_run() { # $1=restart|down
    $D exec "$P" sh -c "rm -rf /tmp/amilab/$1; mkdir -p /tmp/amilab/$1; chown asterisk /tmp/amilab/$1"
    $D exec -d "$P" sh -c "runuser -u asterisk -- php /tmp/ami_client.php $1 /tmp/amilab/$1 > /tmp/amilab/$1.out 2>&1; echo \$? > /tmp/amilab/$1.rc"
    wait_until 20 $D exec "$P" test -f "/tmp/amilab/$1/ready"
}
rst_done() { $D exec "$P" test -f "/tmp/amilab/$1.rc"; }
rst_out()  { $D exec "$P" sh -c "cat /tmp/amilab/$1.out; echo rc=\$(cat /tmp/amilab/$1.rc 2>/dev/null)" | tr '\n' ' '; }
rst_run restart
$D exec "$P" systemctl restart asterisk >/dev/null 2>&1
wait_until 60 asterisk_up
$D exec "$P" touch /tmp/amilab/restart/bounced
wait_until 30 rst_done restart
OUT=$(rst_out restart)
UPT=$(ast "core show uptime" | head -1)
if echo "$OUT" | grep -q "BEFORE: ok .*BOUNCED: reconnected .*rc=0"; then
    echo "PASS: A4a: php-asmanager reconecta tras reiniciar Asterisk ($(echo "$OUT" | cut -c1-80); $UPT)"; PASSED=$((PASSED+1))
else
    echo "FAIL: A4a: reconexión tras reinicio ($(echo "$OUT" | cut -c1-300))"; FAILED=$((FAILED+1))
fi
R=$(retrieve); check "A4b: retrieve_conf tras el reinicio de Asterisk (exit 0)" "$R" "$R"
rst_run down
$D exec "$P" systemctl stop asterisk >/dev/null 2>&1
$D exec "$P" touch /tmp/amilab/down/down
dn_done() { rst_done down || $D exec "$P" test -f /tmp/amilab/down/downdone; }
wait_until 30 dn_done
$D exec "$P" systemctl start asterisk >/dev/null 2>&1
wait_until 60 asterisk_up
$D exec "$P" touch /tmp/amilab/down/up
wait_until 30 rst_done down
OUT=$(rst_out down)
if echo "$OUT" | grep -q "DOWN: false in .*UP: reconnected .*rc=0"; then
    echo "PASS: A4c: con Asterisk parado php-asmanager devuelve false sin error fatal y reconecta al volver ($(echo "$OUT" | cut -c1-120))"; PASSED=$((PASSED+1))
else
    echo "FAIL: A4c: php-asmanager con Asterisk parado — DEFECTO: framework/amp_conf/htdocs/admin/libraries/php-asmanager.php:229 el bucle de reintento llama a disconnect() con \$this->socket=false tras un connect() fallido; disconnect() (:396-399) → Logoff() → send_request() hace fwrite(false) (:222) → TypeError fatal en PHP 8 (fix: en send_request() tratar !is_resource(\$this->socket) como respuesta false sin fwrite, y en disconnect() hacer logoff/fclose solo si is_resource(), dejando \$this->socket=false). Salida: $(echo "$OUT" | grep -oE "BEFORE: [a-z]+|PHP Fatal error: +Uncaught [A-Za-z]+: [^#]{0,110}|DOWN: [^U]*|UP: [a-z]+|rc=[0-9]*" | tr '\n' ' ')"; FAILED=$((FAILED+1))
fi
R=$(retrieve); check "A4d: retrieve_conf tras parar/arrancar Asterisk (exit 0)" "$R" "$R"

cleanup_ami
trap - EXIT
STALE=$($D exec "$P" sh -c "ss -lnt | grep -cE ':($TLS_PORT|8089) '")
[ "$STALE" = "0" ]; check "final: sin listeners TLS :$TLS_PORT ni HTTPS :8089 de la batería" "$?" "listeners=$STALE"

echo '----------------------------------------'
echo "RESUMEN: PASS=$PASSED FAIL=$FAILED INFO=$INFO (T TLS, S SRTP, W WebRTC, A AMI)"
exit $FAILED
