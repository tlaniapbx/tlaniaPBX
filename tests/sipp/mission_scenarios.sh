#!/bin/bash
# Batería de escenarios de misión con 2 canales + DTMF sobre el stack dedicado
# issabel-runtime (docker/tests/runtime-compose.yaml):
#
#   A. REGISTRO           — registro PJSIP con auth digest de 600 (contacto presente)
#   B. LLAMADA RESPONDIDA — originate 600→601 con dos UAS sipp → CDR ANSWERED + billsec>0
#   C. GRABACIÓN          — MixMonitor vía CLI sobre un originate activo → fichero .wav
#   D. DESVÍO (CF)        — DB(CF/600)=601 → salto cf de macro-dial-one → atiende 601
#   E. CONFERENCIA        — sala meetme 8999 → ConfBridge (participante + log)
#   F. IVR-DTMF           — INVITE a miscapp 6777 → ivr-1 → INFO dtmf-relay Digit=1 → ext-local,600
#   G. AUTH RECHAZADA     — REGISTER de 600 con password errónea → rechazo + log, sin contacto nuevo
#   H. TRANSFERENCIA      — llamada 600→601 + SIP REFER (ciega) a 602 → 601 y 602 en el mismo bridge
#   I. SALIENTE/TRONCAL   — troncal PJSIP + ruta saliente (funciones core reales) → UAS operador + CDR
#
# Fixtures idempotentes por SQL + astdb: devices/users/sip 600 y 601 (pjsip,
# secret sippdev, max_contacts 2, direct_media=no), ringgroup 800, queue 800 con
# cron_random/annually (valida TD-32 en runtime), IVR 1 con entrada
# 1→ext-local,600,1, paging 8001, sala meetme 8999 y miscapp 6777 como ruta de
# acceso al IVR por SIP (los IVR de IssabelPBX no ocupan extensión propia en
# from-internal; 7777 colisiona con el echo-test de ext-test). Para G-I además:
# device/user/sip 602 (destino de la transferencia), troncal PJSIP
# 'Battery carrier' (channelid batt-carrier → UAS operador 172.31.0.50:15070)
# y ruta saliente 'BatteryOut' (patrón exacto $OUT_NUMBER), creadas con
# core_trunks_backendAdd()/core_routing_addbyid() vía `php` en el contenedor.
#
# Notas de laboratorio (ver README-mission-scenarios.md):
# - El 5060/udp del HOST está publicado por otro stack (freepbx17, DNAT global
#   dst-type LOCAL), así que la señalización del lab usa el transporte extra
#   transport-udp-alt en el 5061 del contenedor pbx (fixture reversible) y los
#   sipp usan puertos 15060/15061/16060. Nunca se usa el puerto 5060 en este lab.
# - El identify anónimo sipp-anon (172.31.0.0/24) se estrecha a 172.31.0.250/32
#   para que los REGISTER/INVITE desde 172.31.0.50 se identifiquen por usuario
#   (600/601) y acepten auth digest. Reversible en la limpieza.
# - Convenciones sipp/pjproject: tags SIP sin '@' (pjproject los descarta) y
#   Call-ID literal [call_id] (sipp no mapea respuestas de Call-IDs prefijados).
# - Canales adicionales vía `asterisk -rx "channel originate ..."` (equivalente
#   CLI de AMI Originate); UAS sipp con el escenario uas_media.xml
#   (`sipp -sf uas_media.xml`) como 600 (15060) y 601 (15061) desde el
#   contenedor de pruebas.
#
# Seguridad de datos: antes de crear fixtures la batería comprueba que los IDs
# que usa (users/devices 600-601, ringgroup/queue 800, IVR 1, paging 8001,
# sala $CONF_ROOM, miscapp $IVR_DIALIN) estén libres o lleven su propia marca
# (descripciones 'Sipp 60x', 'RG Test', 'Queue 800', 'TestIVR', 'Paging Test',
# 'Battery conference', 'Battery IVR dialin', troncal 'Battery carrier', ruta
# 'BatteryOut'); si encuentra datos ajenos aborta sin tocar nada. La limpieza
# solo borra filas con esa marca.
#
# Al final se limpian los fixtures EXCEPTO el contacto registrado de 600 y los
# devices/users/sip 600+601 (estado de laboratorio), que se dejan para la
# sesión padre. 602, la troncal y la ruta de prueba sí se retiran.
#
# La clave root de MariaDB se lee de /etc/issabel.conf (mysqlrootpwd) dentro
# del contenedor y se usa SOLO dentro de él (MYSQL_PWD en el shell del
# contenedor): nunca aparece en el argv del host ni en el script.
#
# Uso: cd tests/sipp && DOCKER="sudo docker" ./mission_scenarios.sh
set -u
D="${DOCKER:-sudo docker}"
P=issabel-runtime-pbx-1
S=issabel-runtime-sipptest-1
PBX_SIP=172.31.0.10:5061   # transporte de señalización del lab (ver notas)
SECRET=sippdev             # secret de los endpoints de laboratorio 600/601
CONF_ROOM=8999             # sala de conferencia (tabla meetme)
IVR_DIALIN=6777            # miscapp que enruta a ivr-1,s,1
REC_FILE=/var/spool/asterisk/monitor/mission_battery_mixmon.wav
PJSIP_CUSTOM=/etc/asterisk/pjsip_custom.conf
XFER_EXT=602              # destino de la transferencia ciega (escenario H)
OUT_NUMBER=0055501990     # número saliente de la ruta BatteryOut (escenario I)
CARRIER=batt-carrier      # channelid de la troncal PJSIP de prueba (escenario I)
CARRIER_PORT=15070        # UAS "operador" en sipptest
BAD_REG_PORT=16062        # puerto del REGISTER con password errónea (escenario G)
cd "$(dirname "$0")"

PASSED=0; FAILED=0; CLEANED=0
check() {
    if [ "$2" = "0" ]; then echo "PASS: $1"; PASSED=$((PASSED+1));
    else echo "FAIL: $1 — $3"; FAILED=$((FAILED+1)); fi
}
if ! $D exec "$P" grep -q '^mysqlrootpwd=' /etc/issabel.conf 2>/dev/null; then
    echo "ABORT: no hay mysqlrootpwd en /etc/issabel.conf de $P"
    exit 2
fi
# sqlq BASE CONSULTA: la clave se lee y se usa dentro del contenedor
sqlq()    { $D exec "$P" sh -c 'MYSQL_PWD=$(sed -n "s/^mysqlrootpwd=//p" /etc/issabel.conf) exec mariadb -N -u root "$1" -e "$2"' _ "$1" "$2"; }
mx()      { sqlq asterisk "$1" 2>/dev/null; }
cdrq()    { sqlq asteriskcdrdb "$1" 2>/dev/null; }
# wait_until SEGUNDOS COMANDO...: sondea cada 0.5 s hasta que COMANDO sale 0; 1 si vence
wait_until() {
    local t=$(( $1 * 2 )); shift
    while [ "$t" -gt 0 ]; do "$@" && return 0; sleep 0.5; t=$((t-1)); done
    return 1
}
has_channel() { ast "core show channels" | grep -q "^$1"; }
no_channels() { ! ast "core show channels" | grep -qE "^(PJSIP|Local)/"; }
conf_has_member() { ast "confbridge list $CONF_ROOM" | tail -n +3 | grep -q .; }
ast()     { $D exec "$P" asterisk -rx "$1" 2>&1; }
dbput()   { ast "database put $1 $2 ${3:-}" >/dev/null 2>&1; }
dbdel()   { ast "database del $1 ${2:-}" >/dev/null 2>&1; }
retrieve(){ $D exec "$P" runuser -u asterisk -- /var/lib/asterisk/bin/retrieve_conf >/dev/null 2>&1; echo $?; }
reload_pjsip() {
    $D exec "$P" bash -c 'for m in res_pjsip.so res_pjsip_endpoint_identifier_ip.so res_pjsip_authenticator_digest.so; do asterisk -rx "module reload $m" >/dev/null 2>&1; done'
}
logmark()  { $D exec "$P" wc -l /var/log/asterisk/full 2>/dev/null | awk '{print $1}'; }
logslice() { $D exec "$P" tail -n "+$(( $1 + 1 ))" /var/log/asterisk/full 2>/dev/null; }
uas_start() { # $1=etiqueta $2=puerto señalización $3=puerto rtp [$4=args sipp extra]
    $D exec "$S" sh -c "kill \$(cat /tmp/uas$1.pid) 2>/dev/null; sleep 1; sipp -sf /tmp/uas_media.xml -p $2 -mp $3 -timeout 900s ${4:-} >/tmp/uas$1.log 2>&1 & echo \$! >/tmp/uas$1.pid" >/dev/null 2>&1
}
uas_stop() { $D exec "$S" sh -c "kill \$(cat /tmp/uas$1.pid) 2>/dev/null; rm -f /tmp/uas$1.pid" >/dev/null 2>&1; }
sipptest() { # $1=xml $2=args sipp extra
    $D exec "$S" sh -c "cd /tmp && sipp -sf /tmp/$1 -trace_err $2 >/tmp/sipp-$1.log 2>&1; echo \$?"
}
# trunk_fixture apply|clean: troncal PJSIP 'Battery carrier' + ruta 'BatteryOut'
# con las funciones reales del módulo core (core_trunks_backendAdd,
# core_routing_addbyid, core_trunks_del, core_routing_delbyid) arrancando
# IssabelPBX con /etc/issabelpbx.conf como usuario asterisk. Solo toca filas con
# su marca. El trunkid se elige libre TAMBIÉN en outbound_route_trunks: un id
# huérfano (p. ej. trunk 1 de la ruta 9_outside sin troncal) haría que esa ruta
# ajena heredase la troncal de prueba. 'port' se guarda como lo hace el
# formulario, pero el generador PJSIP lo ignora: el puerto va en 'server'.
trunk_fixture() {
    $D exec -i "$P" runuser -u asterisk -- php -- "$1" "$CARRIER" "$OUT_NUMBER" "$CARRIER_PORT" 2>&1 <<'PHP' | tail -n 2
<?php
$bootstrap_settings['issabelpbx_auth'] = false;
require '/etc/issabelpbx.conf';
list(, $act, $chan, $num, $port) = $argv;
foreach (sql("SELECT route_id FROM outbound_routes WHERE name='BatteryOut'", 'getCol', 0) as $rid) {
    core_routing_delbyid($rid);
}
foreach (sql("SELECT trunkid FROM trunks WHERE channelid='$chan' AND name='Battery carrier'", 'getCol', 0) as $tid) {
    core_trunks_del($tid, 'pjsip');
}
if ($act === 'apply') {
    $used = array_map('intval', array_merge(sql('SELECT trunkid FROM trunks', 'getCol', 0),
                                            sql('SELECT trunk_id FROM outbound_route_trunks', 'getCol', 0)));
    $tn = $used ? max($used) + 1 : 1;
    $cfg = implode("\n", array('authentication=none', 'registration=none',
        // the port goes in its own field (the form's "SIP Server Port"):
        // this exercises the generator's port handling end to end
        'server=172.31.0.50', "port=$port", 'match=172.31.0.251', 'context=from-trunk',
        'transport=transport-udp-alt', 'direct_media=no', 'rtp_symmetric=yes',
        'dtmf_mode=rfc4733', 'codecs=ulaw,alaw')) . "\n";
    core_trunks_backendAdd($tn, 'pjsip', $chan, '', '', '', '', '', $cfg, 'none', 'off', '', 'off',
                           'Battery carrier', '', 'off', false);
    $patterns = array(array('match_pattern_prefix' => '', 'match_pattern_pass' => $num,
                            'match_cid' => '', 'prepend_digits' => ''));
    $trunks = array($tn);
    $rid = core_routing_addbyid('BatteryOut', '', '', '', '', '', 'default', '', $patterns, $trunks);
    echo "trunk=$tn route=$rid\n";
}
echo "TRUNK-FIXTURE-OK\n";
PHP
}
same_bridge() { # $1 $2 prefijos de canal: ambos con el mismo bridge id no vacío
    ast "core show channels concise" | awk -F'!' -v a="$1" -v b="$2" '
        index($1,a)==1 && $13!="" {ba=$13} index($1,b)==1 && $13!="" {bb=$13}
        END {exit !(ba!="" && ba==bb)}'
}

lab_apply() {
    # transporte alt 5061 + identify anónimo estrechado (idempotente, reversible)
    $D exec "$P" bash -c "
        grep -q 'transport-udp-alt' $PJSIP_CUSTOM || printf '\n[transport-udp-alt]\ntype=transport\nprotocol=udp\nbind=0.0.0.0:5061\n' >> $PJSIP_CUSTOM
        sed -i 's|^match=172.31.0.0/24|match=172.31.0.250/32|' $PJSIP_CUSTOM
        grep -q 'match=172.31.0.250/32' $PJSIP_CUSTOM || echo 'BATT-ERROR: identify-anon no neutralizado'
    " 2>/dev/null
    reload_pjsip
}
lab_revert() {
    $D exec "$P" bash -c "
        sed -i 's|^match=172.31.0.250/32|match=172.31.0.0/24|' $PJSIP_CUSTOM
        sed -i '/^\[transport-udp-alt\]$/,/^bind=0.0.0.0:5061$/d' $PJSIP_CUSTOM
    " 2>/dev/null
    reload_pjsip
}

cleanup_fixtures() {
    [ "$CLEANED" = "1" ] && return 0
    CLEANED=1
    echo '=== LIMPIEZA: fixtures revertidos (el contacto de 600 queda registrado) ==='
    uas_stop 600; uas_stop 601; uas_stop $XFER_EXT; uas_stop carrier
    ast "channel request hangup all" >/dev/null 2>&1
    ast "core set verbose 0" >/dev/null 2>&1
    ast "pjsip set logger off" >/dev/null 2>&1
    # 600/601 son endpoints propios de la batería (preflight lo garantiza)
    dbdel CF 600
    dbdel AMPUSER 600/device; dbdel AMPUSER 600/cidname; dbdel AMPUSER 600/ringtimer
    dbdel AMPUSER 601/device; dbdel AMPUSER 601/cidname; dbdel AMPUSER 601/ringtimer
    dbdel DEVICE PJSIP/600/dial; dbdel DEVICE PJSIP/601/dial
    # 602 solo existe para el escenario H: se retira entero (con su marca)
    dbdel AMPUSER $XFER_EXT/device; dbdel AMPUSER $XFER_EXT/cidname; dbdel AMPUSER $XFER_EXT/ringtimer
    dbdel DEVICE PJSIP/$XFER_EXT/dial
    mx "DELETE s FROM sip s JOIN devices d ON d.id=s.id WHERE s.id='$XFER_EXT' AND d.description='sipp'"
    mx "DELETE FROM devices WHERE id='$XFER_EXT' AND description='sipp'"
    mx "DELETE FROM users WHERE extension='$XFER_EXT' AND name='Sipp $XFER_EXT'"
    TF=$(trunk_fixture clean | tail -n 1)
    [ "$TF" = "TRUNK-FIXTURE-OK" ] || echo "AVISO: limpieza de troncal/ruta de prueba: $TF"
    # solo filas con la marca de la batería
    mx "DELETE FROM ringgroups WHERE grpnum='800' AND description='RG Test'"
    mx "DELETE d FROM queues_details d JOIN queues_config c ON c.extension=d.id WHERE d.id='800' AND c.descr='Queue 800'"
    mx "DELETE FROM queues_config WHERE extension='800' AND descr='Queue 800'"
    mx "DELETE e FROM ivr_entries e JOIN ivr_details i ON i.id=e.ivr_id WHERE e.ivr_id=1 AND i.name='TestIVR'"
    mx "DELETE FROM ivr_details WHERE id=1 AND name='TestIVR'"
    mx "DELETE g FROM paging_groups g JOIN paging_config c ON c.page_group=g.page_number WHERE g.page_number='8001' AND c.description='Paging Test'"
    mx "DELETE FROM paging_config WHERE page_group='8001' AND description='Paging Test'"
    mx "DELETE FROM meetme WHERE exten='$CONF_ROOM' AND description='Battery conference'"
    mx "DELETE f FROM featurecodes f JOIN miscapps m ON f.featurename=CONCAT('miscapp_', m.miscapps_id) WHERE m.ext='$IVR_DIALIN' AND m.description='Battery IVR dialin'; DELETE FROM miscapps WHERE ext='$IVR_DIALIN' AND description='Battery IVR dialin'"
    R=$(retrieve); check "limpieza: retrieve_conf final (exit 0)" "$R" "$R"
    ast "dialplan reload" >/dev/null 2>&1
    CRON800=$($D exec "$P" crontab -l -u asterisk 2>/dev/null | grep -c "queue_reset_stats.php --id=800")
    [ "$CRON800" = "0" ] && echo "PASS: limpieza: cron de queue 800 retirado" && PASSED=$((PASSED+1)) \
        || { echo "FAIL: limpieza: cron de queue 800 sigue presente"; FAILED=$((FAILED+1)); }
    lab_revert
    echo "estado final (deja para la sesión padre):"
    ast "pjsip show contacts" | grep -E "600/sip:600@|601/sip:601@" | sed 's/^/  /'
    $D exec "$P" rm -f "$REC_FILE" >/dev/null 2>&1
}
preflight_fixture_ids() {
    # filas que ocupan los IDs de la batería SIN su marca = datos ajenos
    local q="SELECT CONCAT_WS(' ', 'users', extension, name) FROM users WHERE extension IN ('600','601','$XFER_EXT') AND NOT (name <=> CONCAT('Sipp ', extension))
      UNION ALL SELECT CONCAT_WS(' ', 'devices', id, description) FROM devices WHERE id IN ('600','601','$XFER_EXT') AND NOT (description <=> 'sipp')
      UNION ALL SELECT CONCAT_WS(' ', 'sip', id, 'sin device marcado') FROM sip WHERE id='$XFER_EXT' AND NOT EXISTS (SELECT 1 FROM devices WHERE id='$XFER_EXT' AND description <=> 'sipp') GROUP BY id
      UNION ALL SELECT CONCAT_WS(' ', 'trunks', trunkid, channelid, name) FROM trunks WHERE channelid='$CARRIER' AND NOT (name <=> 'Battery carrier')
      UNION ALL SELECT CONCAT_WS(' ', 'outbound_route_patterns', p.route_id, r.name) FROM outbound_route_patterns p LEFT JOIN outbound_routes r ON r.route_id=p.route_id WHERE p.match_pattern_pass='$OUT_NUMBER' AND NOT (r.name <=> 'BatteryOut')
      UNION ALL SELECT CONCAT_WS(' ', 'ringgroups', grpnum, description) FROM ringgroups WHERE grpnum='800' AND NOT (description <=> 'RG Test')
      UNION ALL SELECT CONCAT_WS(' ', 'queues_config', extension, descr) FROM queues_config WHERE extension='800' AND NOT (descr <=> 'Queue 800')
      UNION ALL SELECT CONCAT_WS(' ', 'ivr_details', id, name) FROM ivr_details WHERE id=1 AND NOT (name <=> 'TestIVR')
      UNION ALL SELECT CONCAT_WS(' ', 'paging_config', page_group, description) FROM paging_config WHERE page_group='8001' AND NOT (description <=> 'Paging Test')
      UNION ALL SELECT CONCAT_WS(' ', 'meetme', exten, description) FROM meetme WHERE exten='$CONF_ROOM' AND NOT (description <=> 'Battery conference')
      UNION ALL SELECT CONCAT_WS(' ', 'miscapps', ext, description) FROM miscapps WHERE ext='$IVR_DIALIN' AND NOT (description <=> 'Battery IVR dialin')"
    local foreign
    foreign=$(sqlq asterisk "$q" 2>/dev/null) || {
        echo "ABORT: preflight no pudo consultar la base asterisk en $P"; return 1; }
    if [ -n "$foreign" ]; then
        echo "ABORT: los IDs de la batería ya tienen datos ajenos; no se toca nada:"
        echo "$foreign" | sed 's/^/  /'
        return 1
    fi
}
preflight_fixture_ids || exit 2
trap cleanup_fixtures EXIT

echo "=== 0. fixtures idempotentes (devices/users/sip 600+601, ringgroup 800, queue 800"
echo "     con cron_random/annually, IVR 1, paging 8001, meetme $CONF_ROOM, miscapp $IVR_DIALIN,"
echo "     transporte 5061 e identify por usuario; 602, troncal $CARRIER y ruta BatteryOut) ==="
lab_apply
$D cp uas_media.xml "$S":/tmp/uas_media.xml >/dev/null 2>&1
for E in 600 601 $XFER_EXT; do
    mx "INSERT INTO users (extension, name, voicemail, mohclass) VALUES ('$E','Sipp $E','default','default') ON DUPLICATE KEY UPDATE name=VALUES(name)"
    mx "INSERT INTO devices (id, tech, dial, devicetype, user, description) VALUES ('$E','pjsip','PJSIP/$E','fixed','$E','sipp') ON DUPLICATE KEY UPDATE tech=VALUES(tech)"
    # pares keyword/data equivalentes a core_devices_addsip(...,'pjsip') + opciones
    # pjsip nativas (direct_media=no: sin re-INVITE hacia los UAS de prueba)
    mx "REPLACE INTO sip (id,keyword,data,flags) VALUES
        ('$E','account','$E',2),
        ('$E','secret','$SECRET',3),
        ('$E','context','from-internal',4),
        ('$E','host','dynamic',5),
        ('$E','type','friend',6),
        ('$E','nat','yes',7),
        ('$E','transport','transport-udp-alt',8),
        ('$E','disallow','all',9),
        ('$E','allow','ulaw&alaw',10),
        ('$E','max_contacts','2',11),
        ('$E','remove_existing','yes',12),
        ('$E','direct_media','no',13),
        ('$E','callgroup','1',14),
        ('$E','pickupgroup','1',15)"
    # sin fila mailbox: evitar NOTIFY MWI no solicitado que confunde a los UAS
    mx "DELETE FROM sip WHERE id='$E' AND keyword='mailbox'"
    dbput AMPUSER $E/device "PJSIP/$E"
    dbput AMPUSER $E/cidname "Sipp $E"
    dbput AMPUSER $E/ringtimer 15
    # imprescindible: macro-dial-one resuelve THISDIAL desde AstDB DEVICE/…/dial
    dbput DEVICE PJSIP/$E/dial "PJSIP/$E"
done
mx "INSERT INTO ringgroups (grpnum, strategy, grptime, grppre, grplist, annmsg_id, postdest, description, alertinfo, remotealert_id, needsconf, toolate_id, ringing, cwignore, cfignore, cpickup, recording) VALUES ('800','ringall',20,'','600',0,'','RG Test','',0,'',0,'ringing','','','','') ON DUPLICATE KEY UPDATE grplist=VALUES(grplist)"
mx "INSERT INTO queues_config (extension, descr, grppre, alertinfo, ringing, maxwait, password, ivr_id, dest, destcontinue, cwignore, queuewait, use_queue_context, togglehint) VALUES ('800','Queue 800','','',0,'','','','','',0,0,0,0) ON DUPLICATE KEY UPDATE descr=VALUES(descr)"
mx "REPLACE INTO queues_details (id,keyword,data,flags) VALUES ('800','name','Queue 800',0),('800','strategy','ringall',0),('800','timeout','10',0),('800','retry','5',0),('800','cron_random','true',0),('800','cron_schedule','annually',0)"
mx "REPLACE INTO ivr_details (id, name, description, announcement, directdial, invalid_loops, invalid_retry_recording, invalid_destination, timeout_enabled, invalid_recording, retvm, timeout_time, timeout_recording, timeout_retry_recording, timeout_destination) VALUES (1,'TestIVR','',0,'',3,'','app-blackhole,hangup,1','','','',5,'','','app-blackhole,hangup,1')"
mx "DELETE FROM ivr_entries WHERE ivr_id=1"
mx "INSERT INTO ivr_entries (ivr_id, selection, dest, ivr_ret, spoken) VALUES (1,'1','ext-local,600,1',0,'')"
mx "REPLACE INTO paging_config (page_group, force_page, duplex, description) VALUES ('8001',0,0,'Paging Test')"
mx "DELETE FROM paging_groups WHERE page_number='8001'"
mx "INSERT INTO paging_groups (page_number, ext) VALUES ('8001','600')"
mx "REPLACE INTO meetme (exten, options, userpin, adminpin, description, joinmsg_id, music, users) VALUES ('$CONF_ROOM','','','','Battery conference',0,'',0)"
mx "DELETE FROM miscapps WHERE ext='$IVR_DIALIN'"
mx "INSERT INTO miscapps (ext, description, dest) VALUES ('$IVR_DIALIN','Battery IVR dialin','ivr-1,s,1')"
# miscapps_list exige featurecode habilitado para generar dialplan
MID=$(mx "SELECT miscapps_id FROM miscapps WHERE ext='$IVR_DIALIN' LIMIT 1")
mx "REPLACE INTO featurecodes (modulename, featurename, description, defaultcode, customcode, enabled, providedest) VALUES ('miscapps','miscapp_$MID','Battery IVR dialin','$IVR_DIALIN','',1,1)"
TF=$(trunk_fixture apply)
echo "$TF" | grep -q '^TRUNK-FIXTURE-OK$' || echo "AVISO: fixture troncal/ruta: $TF"

R=$(retrieve); check "0a: retrieve_conf tras fixtures (exit 0)" "$R" "$R"
reload_pjsip; sleep 2
ast "dialplan reload" >/dev/null 2>&1
# verbose(3) ya va a full según logger.conf; el núcleo también debe generarlo
ast "core set verbose 3" >/dev/null 2>&1
ast "pjsip set logger on" >/dev/null 2>&1

N=$(ast "pjsip show endpoints" | grep -cE "Endpoint: +(600|601)( |$)")
[ "$N" = "2" ] && echo "PASS: 0b: endpoints pjsip 600 y 601 cargados" && PASSED=$((PASSED+1)) \
    || { echo "FAIL: 0b: endpoints 600/601 cargados=$N (esperado 2)"; FAILED=$((FAILED+1)); }
for CHK in "800@from-internal:ext-(group|queues)" "$CONF_ROOM@from-internal:ext-meetme" "$IVR_DIALIN@from-internal:app-miscapps" "8001@from-internal:ext-paging"; do
    EXT="${CHK%%:*}"; CTXRE="${CHK#*:}"
    OK=$(ast "dialplan show $EXT" | grep -cE "'$CTXRE'")
    if [ "${OK:-0}" -ge 1 ]; then
        echo "PASS: 0c: dialplan $EXT ($CTXRE) generado"; PASSED=$((PASSED+1))
    else
        echo "FAIL: 0c: dialplan $EXT ($CTXRE) sin generar"; FAILED=$((FAILED+1))
    fi
done
# TD-32 en runtime: cron aleatorio anual de queue_reset_stats para la cola 800
# (minuto hora día-del-mes mes *). El path cron_random acumula los campos por
# fallthrough sin reiniciar $cron (framework/tests/queues_cron_test.php).
CRONLINE=$($D exec "$P" crontab -l -u asterisk 2>/dev/null | grep "queue_reset_stats.php --id=800" | head -1)
if echo "$CRONLINE" | grep -qE "^[0-9]+ [0-9]+ [0-9]+ [0-9]+ \* "; then
    echo "PASS: 0d: TD-32 runtime — cron aleatorio anual de queue 800 generado: $CRONLINE"; PASSED=$((PASSED+1))
else
    echo "FAIL: 0d: TD-32 runtime — cron de queue 800 ausente o mal formado: '$CRONLINE'"; FAILED=$((FAILED+1))
fi

echo '=== A. REGISTRO: 600 registrado con auth digest ==='
$D cp reg_auth.xml "$S":/tmp/reg_auth.xml >/dev/null 2>&1
$D exec "$S" sh -c "printf 'SEQUENTIAL\n600\n' > /tmp/inf600.txt" >/dev/null 2>&1
RC=$(sipptest reg_auth.xml "-inf /tmp/inf600.txt -p 15060 -m 1 -timeout 15s -au 600 -ap $SECRET $PBX_SIP")
# la inyección solo lleva el usuario; password va por -ap (los [fieldN] anidados
# en [authentication] no se expanden en sipp)
CONTACT=$(ast "pjsip show contacts" | grep "600/sip:600@" | head -1)
if [ "$RC" = "0" ] && [ -n "$CONTACT" ]; then
    echo "PASS: A: contacto de 600 presente tras REGISTER con auth (sipp exit 0): $(echo "$CONTACT" | awk '{print $1, $2}')"; PASSED=$((PASSED+1))
else
    echo "FAIL: A: registro 600 (sipp exit=$RC, contacto='$CONTACT')"; FAILED=$((FAILED+1))
fi

echo '=== B. LLAMADA INTERNA RESPONDIDA (600→601, dos UAS sipp, CDR) ==='
$D exec "$S" sh -c "printf 'SEQUENTIAL\n601\n' > /tmp/inf601.txt" >/dev/null 2>&1
RC=$(sipptest reg_auth.xml "-inf /tmp/inf601.txt -p 15061 -m 1 -timeout 15s -au 601 -ap $SECRET $PBX_SIP")
C601=$(ast "pjsip show contacts" | grep -c "601/sip:601@")
uas_start 600 15060 16000; uas_start 601 15061 16002; sleep 2
T0=$($D exec "$P" date '+%Y-%m-%d %H:%M:%S')
ast "channel originate Local/600@from-internal extension 601@from-internal" >/dev/null 2>&1
wait_until 15 has_channel PJSIP/601
sleep 3   # duración mínima de la llamada puenteada para billsec>0
CH600=$(ast "core show channels" | grep -c "^PJSIP/600")
CH601=$(ast "core show channels" | grep -c "^PJSIP/601")
ast "channel request hangup all" >/dev/null 2>&1
wait_until 10 no_channels; sleep 1   # el CDR se escribe al cerrar el canal
# la optimización de canales Local reparte el billsec entre las patas Dial y la
# pata puenteadas (dst vacío): se exigen ambas evidencias
CDRDIAL=$(cdrq "SELECT COUNT(*) FROM cdr WHERE calldate>='$T0' AND dst IN ('600','601') AND disposition='ANSWERED'")
CDRBILL=$(cdrq "SELECT GROUP_CONCAT(dst,'/',billsec) FROM cdr WHERE calldate>='$T0' AND disposition='ANSWERED' AND billsec>0")
if [ "${CDRDIAL:-0}" -ge 2 ] && [ -n "$CDRBILL" ]; then
    echo "PASS: B: CDR ANSWERED billsec>0 (canales PJSIP/600=$CH600 PJSIP/601=$CH601; patas=$CDRDIAL billsec=$CDRBILL)"; PASSED=$((PASSED+1))
else
    echo "FAIL: B: llamada 600→601 (patas=${CDRDIAL:-0} billsec='$CDRBILL' ch600=$CH600 ch601=$CH601 reg601=$C601 reg-rc=$RC)"; FAILED=$((FAILED+1))
fi

echo '=== C. GRABACIÓN: MixMonitor vía CLI sobre un originate activo ==='
$D exec "$P" rm -f "$REC_FILE" >/dev/null 2>&1
LOG0=$(logmark)
ast "channel originate Local/600@from-internal extension 601@from-internal" >/dev/null 2>&1
wait_until 15 has_channel PJSIP/600
CH=$(ast "core show channels" | grep "^PJSIP/600" | awk '{print $1}' | head -1)
ast "mixmonitor start $CH $REC_FILE" >/dev/null 2>&1
sleep 5   # duración grabada (>5000 bytes)
ast "channel request hangup all" >/dev/null 2>&1
wait_until 10 no_channels
SIZE=$($D exec "$P" stat -c '%s' "$REC_FILE" 2>/dev/null); SIZE=${SIZE:-0}
LOGMM=$(logslice "$LOG0" | grep -m1 "MixMonitor")
if [ "$SIZE" -gt 5000 ] && [ -n "$LOGMM" ]; then
    echo "PASS: C: grabación $REC_FILE (${SIZE} bytes) — $(echo "$LOGMM" | cut -c1-140)"; PASSED=$((PASSED+1))
else
    echo "FAIL: C: grabación (tamaño=$SIZE bytes, canal='$CH', log='$LOGMM')"; FAILED=$((FAILED+1))
fi

echo '=== D. DESVÍO INCONDICIONAL: CF 600→601 (astdb) ==='
LOG0=$(logmark)
dbput CF 600 601
ast "channel originate Local/600@from-internal application Wait 12" >/dev/null 2>&1
wait_until 15 has_channel PJSIP/601
CHS=$(ast "core show channels")
FWD=$(echo "$CHS" | grep -c "^PJSIP/601")
NOT600=$(echo "$CHS" | grep -c "^PJSIP/600")
CFLOG=$(logslice "$LOG0" | grep -m1 "cf,1()")
ast "channel request hangup all" >/dev/null 2>&1
wait_until 10 no_channels
dbdel CF 600
if [ "$FWD" -ge 1 ] && [ "$NOT600" = "0" ] && [ -n "$CFLOG" ]; then
    echo "PASS: D: llamada desviada a 601 (PJSIP/601=$FWD, PJSIP/600=$NOT600) — $(echo "$CFLOG" | cut -c1-140)"; PASSED=$((PASSED+1))
else
    echo "FAIL: D: desvío (fwd601=$FWD, ch600=$NOT600, log='$CFLOG')"; FAILED=$((FAILED+1))
fi

echo "=== E. CONFERENCIA: sala $CONF_ROOM → ConfBridge ==="
LOG0=$(logmark)
ast "channel originate Local/$CONF_ROOM@from-internal application Wait 12" >/dev/null 2>&1
wait_until 15 conf_has_member
CBL=$(ast "confbridge list $CONF_ROOM" | tail -n +3 | grep -c .)
LOGCB=$(logslice "$LOG0" | grep -m1 "ConfBridge")
ast "channel request hangup all" >/dev/null 2>&1
wait_until 10 no_channels
if [ "$CBL" -ge 1 ] && [ -n "$LOGCB" ]; then
    echo "PASS: E: participante en ConfBridge $CONF_ROOM (participantes=$CBL) — $(echo "$LOGCB" | cut -c1-140)"; PASSED=$((PASSED+1))
else
    echo "FAIL: E: conferencia (participantes=$CBL, log='$LOGCB')"; FAILED=$((FAILED+1))
fi

echo "=== F. IVR + DTMF: INVITE $IVR_DIALIN → ivr-1 → INFO dtmf-relay Digit=1 → ext-local,600 ==="
$D cp ivr_dtmf.xml "$S":/tmp/ivr_dtmf.xml >/dev/null 2>&1
LOG0=$(logmark)
RC=$(sipptest ivr_dtmf.xml "-p 16060 -mp 16004 -m 1 -timeout 45s -au 600 -ap $SECRET $PBX_SIP")
IVRJUMP=$(logslice "$LOG0" | grep -m1 "Executing \[1@ivr-1")
if [ "$RC" = "0" ] && [ -n "$IVRJUMP" ]; then
    echo "PASS: F: DTMF 1 (INFO dtmf-relay) enrutado por ivr-1 (sipp exit 0): $(echo "$IVRJUMP" | cut -c1-160)"; PASSED=$((PASSED+1))
else
    echo "FAIL: F: IVR-DTMF (sipp exit=$RC, salto='$IVRJUMP') — ver /tmp/sipp-ivr_dtmf.xml.log en sipptest"; FAILED=$((FAILED+1))
fi

echo "=== G. AUTH RECHAZADA: REGISTER de 600 con password errónea (puerto $BAD_REG_PORT) ==="
LOG0=$(logmark)
# mismo escenario que A, pero con -ap erróneo: tras el REGISTER con
# credenciales Asterisk vuelve a retar (401) en vez de 200 → sipp aborta (exit≠0)
RC=$(sipptest reg_auth.xml "-inf /tmp/inf600.txt -p $BAD_REG_PORT -m 1 -timeout 15s -au 600 -ap ${SECRET}-wrong $PBX_SIP")
auth_failed_logged() { logslice "$LOG0" | grep -q "failed for '172.31.0.50:$BAD_REG_PORT'.*Failed to authenticate"; }
wait_until 10 auth_failed_logged
AUTHLOG=$(logslice "$LOG0" | grep -m1 "failed for '172.31.0.50:$BAD_REG_PORT'.*Failed to authenticate")
BADC=$(ast "pjsip show contacts" | grep -c "600/sip:600@172.31.0.50:$BAD_REG_PORT")
if [ "$RC" != "0" ] && [ -n "$AUTHLOG" ] && [ "$BADC" = "0" ]; then
    echo "PASS: G: REGISTER con password errónea rechazado (sipp exit=$RC, sin contacto :$BAD_REG_PORT) — $(echo "$AUTHLOG" | cut -c1-200)"; PASSED=$((PASSED+1))
else
    echo "FAIL: G: auth rechazada (sipp exit=$RC esperado≠0, contactos :$BAD_REG_PORT=$BADC esperado 0, log='$AUTHLOG')"; FAILED=$((FAILED+1))
fi

echo "=== H. TRANSFERENCIA CIEGA: 600→601 establecida, SIP REFER a $XFER_EXT ==="
$D cp refer_uac.xml "$S":/tmp/refer_uac.xml >/dev/null 2>&1
$D exec "$S" sh -c "printf 'SEQUENTIAL\n$XFER_EXT\n' > /tmp/inf$XFER_EXT.txt" >/dev/null 2>&1
RCR=$(sipptest reg_auth.xml "-inf /tmp/inf$XFER_EXT.txt -p 15062 -m 1 -timeout 15s -au $XFER_EXT -ap $SECRET $PBX_SIP")
uas_start $XFER_EXT 15062 16020; sleep 2
LOG0=$(logmark)
# el UAC (600, puerto 16064) llama a 601 (UAS 15061), espera 2 s puenteado y
# envía REFER Refer-To: 602; sale 0 tras 202 + NOTIFY sipfrag + BYE de Asterisk
RC=$(sipptest refer_uac.xml "-p 16064 -mp 16028 -m 1 -timeout 40s -s 601 -key xfer $XFER_EXT -au 600 -ap $SECRET $PBX_SIP")
# tras la transferencia el transferido (PJSIP/601) queda en el bridge del destino
wait_until 15 same_bridge PJSIP/601 PJSIP/$XFER_EXT
BR=$(ast "core show channels concise" | awk -F'!' '$1 ~ /^PJSIP\/(601|'"$XFER_EXT"')-/ {print $1 "@" $13}' | tr '\n' ' ')
same_bridge PJSIP/601 PJSIP/$XFER_EXT; SAMEBR=$?
NOT600=$(ast "core show channels" | grep -c "^PJSIP/600")
XFERLOG=$(logslice "$LOG0" | grep -m1 -E "Executing \[$XFER_EXT@from-internal(-xfer)?:1\].*\"PJSIP/601-")
ast "channel request hangup all" >/dev/null 2>&1
wait_until 10 no_channels
if [ "$RC" = "0" ] && [ "$SAMEBR" = "0" ] && [ "$NOT600" = "0" ] && [ -n "$XFERLOG" ]; then
    echo "PASS: H: REFER aceptado y 601 transferido a $XFER_EXT (mismo bridge: $BR; transferidor 600 colgado) — $(echo "$XFERLOG" | cut -c1-160)"; PASSED=$((PASSED+1))
else
    echo "FAIL: H: transferencia (sipp exit=$RC, bridge 601/$XFER_EXT=$SAMEBR [$BR], canales 600=$NOT600, reg$XFER_EXT=$RCR, log='$XFERLOG') — ver /tmp/sipp-refer_uac.xml.log en sipptest"; FAILED=$((FAILED+1))
fi

echo "=== I. SALIENTE POR TRONCAL: 600 marca $OUT_NUMBER → ruta BatteryOut → troncal $CARRIER → UAS operador ==="
$D cp uac_call.xml "$S":/tmp/uac_call.xml >/dev/null 2>&1
$D exec "$S" rm -f /tmp/carrier_msgs.log >/dev/null 2>&1
uas_start carrier $CARRIER_PORT 16024 "-trace_msg -message_file /tmp/carrier_msgs.log"; sleep 2
LOG0=$(logmark)
T0=$($D exec "$P" date '+%Y-%m-%d %H:%M:%S')
RC=$(sipptest uac_call.xml "-p 16066 -mp 16032 -m 1 -timeout 30s -s $OUT_NUMBER -au 600 -ap $SECRET $PBX_SIP")
wait_until 10 no_channels; sleep 1   # el CDR se escribe al cerrar el canal
INVITE_RX=$($D exec "$S" grep -m1 "^INVITE sip:$OUT_NUMBER@172.31.0.50:$CARRIER_PORT" /tmp/carrier_msgs.log 2>/dev/null)
ROUTELOG=$(logslice "$LOG0" | grep -m1 "Dial(\"PJSIP/600-.*PJSIP/$OUT_NUMBER@$CARRIER")
CDROUT=$(cdrq "SELECT CONCAT_WS(' ', src, dst, dstchannel, disposition, CONCAT('billsec=', billsec)) FROM cdr WHERE calldate>='$T0' AND dst='$OUT_NUMBER' AND dstchannel LIKE 'PJSIP/$CARRIER-%' AND disposition='ANSWERED' LIMIT 1")
uas_stop carrier
if [ "$RC" = "0" ] && [ -n "$INVITE_RX" ] && [ -n "$CDROUT" ] && [ -n "$ROUTELOG" ]; then
    echo "PASS: I: INVITE recibido por el operador ($INVITE_RX) y CDR por la troncal: $CDROUT"; PASSED=$((PASSED+1))
else
    echo "FAIL: I: saliente (sipp exit=$RC, invite='$INVITE_RX', cdr='$CDROUT', dial='$(echo "$ROUTELOG" | cut -c1-120)') — ver /tmp/sipp-uac_call.xml.log y /tmp/uascarrier.log en sipptest"; FAILED=$((FAILED+1))
fi

cleanup_fixtures
trap - EXIT

echo '----------------------------------------'
echo "RESUMEN: PASS=$PASSED FAIL=$FAILED (A registro, B llamada/CDR, C grabación, D desvío, E conferencia, F IVR-DTMF, G auth rechazada, H transferencia, I saliente/troncal)"
exit $FAILED
