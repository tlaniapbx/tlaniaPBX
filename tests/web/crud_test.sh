#!/bin/bash
# Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
#
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-3.0-or-later
# CRUD web de la GUI de administración de TlaniaPBX (/admin/config.php) sobre
# el stack docker por defecto (contenedor tlania-dev-pbx-1), con curl:
#
#   0. SEGURIDAD — login con clave errónea rechazado, config.php sin sesión no
#      muestra páginas de módulo, POST sin sesión no escribe, POST con Referer
#      ajeno rechazado (la GUI no usa token CSRF: su defensa es CHECKREFERER).
#   1. EXTENSIÓN PJSIP 7701   (core: users/devices/sip, pjsip + ext-local)
#   2. GRUPO DE TIMBRADO 7790 (ringgroups, contexto ext-group)
#   3. DESTINO MISC           (miscdests, contexto ext-miscdests)
#
# Cada CRUD: alta por el POST del formulario renderizado (formpost.py serializa
# el formulario como lo envía el navegador), fila en MariaDB, lectura en la GUI,
# "Apply Config" (POST handler=reload, el mismo AJAX del botón), comprobación
# en Asterisk (dialplan/pjsip/astdb), edición + persistencia + regeneración y
# baja (desaparece de la BD y del dialplan).
# Al final: ningún error/warning PHP nuevo en /var/log/php-fpm/*.log,
# /var/log/httpd/*error_log ni en /var/log/asterisk/tlaniapbx.log.
#
# Datos: solo se tocan la extensión 7701, el grupo 7790 y los destinos misc con
# descripción 'WebCRUD MD'; todo lo que crea lleva el prefijo 'WebCRUD'. Si
# esos IDs existen sin la marca, aborta (exit 2) sin tocar nada; si existen con
# la marca (corrida anterior interrumpida) los borra primero. La limpieza corre
# también por trap ante cualquier fallo.
#
# Credenciales: la clave root de MariaDB se lee y se usa solo dentro del
# contenedor (/etc/tlania.conf, mysqlrootpwd). La clave web de admin sale de
# TLANIA_ADMIN_PW (por defecto la de desarrollo de docker/README.md) y se pasa
# a curl por stdin, nunca en el argv.
#
# Uso: DOCKER="sudo docker" tests/web/crud_test.sh
#      Variables: PBX_CONTAINER, PBX_URL, TLANIA_ADMIN_USER, TLANIA_ADMIN_PW,
#      WEB_TEST_TMP (directorio para cookies/HTML; si no, mktemp -d y se borra).
#      Servidor Tlania real (sin docker, corriendo en el propio servidor como
#      root): PBX_CONTAINER=local ejecuta los comandos en el host;
#      TLANIA_SSO=1 inicia sesión por el login de Tlania (index.php) y no por
#      el de tlaniaPBX, como hace la integración (tlania_tlaniapbx_auth.php).
set -u
D="${DOCKER:-sudo docker}"
P="${PBX_CONTAINER:-tlania-dev-pbx-1}"
BASE="${PBX_URL:-https://127.0.0.1:18443}"
U="$BASE/admin/config.php"
ADMIN_USER="${TLANIA_ADMIN_USER:-admin}"
ADMIN_PW="${TLANIA_ADMIN_PW:-TlaniaDev.2026}"
EXT=7701
RG=7790
MARK=WebCRUD
MD_DESC="$MARK MD $EXT"
HERE="$(cd "$(dirname "$0")" && pwd)"
FORMPOST="$HERE/formpost.py"
SSO="${TLANIA_SSO:-0}"
# PBX_CONTAINER=local: "$D exec [-i] local CMD..." ejecuta CMD en este host
pbx_local() { shift; [ "${1:-}" = -i ] && shift; shift; "$@"; }
[ "$P" = local ] && D=pbx_local
# vista noaccess de config.php: lo que se ve sin sesión con la integración de Tlania
NOACCESS='The section you requested does not exist'

if [ -n "${WEB_TEST_TMP:-}" ]; then
    T="$WEB_TEST_TMP"; mkdir -p "$T"; KEEP_T=1
else
    T="$(mktemp -d)"; KEEP_T=0
fi
JAR="$T/cookies.txt"

PASSED=0; FAILED=0
pass() { echo "PASS: $1"; PASSED=$((PASSED+1)); }
fail() { echo "FAIL: $1"; FAILED=$((FAILED+1)); }
# check NOMBRE CONDICIÓN(0=ok) DETALLE
check() { if [ "$2" = "0" ]; then pass "$1"; else fail "$1 — $3"; fi; }

# --- contenedor -----------------------------------------------------------
sqlq() { $D exec "$P" sh -c 'MYSQL_PWD=$(sed -n "s/^mysqlrootpwd=//p" /etc/tlania.conf) exec mariadb -N -u root asterisk -e "$1"' _ "$1" 2>/dev/null; }
ast()  { $D exec "$P" asterisk -rx "$1" 2>&1; }
# has_exten EXTEN CONTEXTO: la extensión literal existe (no un patrón como _X.)
has_exten() { ast "dialplan show $1@$2" | grep -q "'$1' =>"; }

if ! $D exec "$P" grep -q '^mysqlrootpwd=' /etc/tlania.conf 2>/dev/null; then
    echo "ABORT: $P no responde o no hay mysqlrootpwd en /etc/tlania.conf"; exit 2
fi
if ! command -v python3 >/dev/null; then echo "ABORT: falta python3 (formpost.py)"; exit 2; fi

# --- HTTP -----------------------------------------------------------------
# get URL SALIDA
get() { curl -sk -b "$JAR" -c "$JAR" -o "$2" -w '%{http_code}' "$1"; }
# form_url HTML FORM_ID PAGE_URL: URL a la que el navegador envía el formulario
form_url() {
    local act
    act=$(grep -o "<form[^>]*id=\"$2\"[^>]*>" "$1" | head -1 | grep -o 'action="[^"]*"' | sed 's/^action="//;s/"$//')
    case "$act" in
        "") echo "$3" ;;
        /*) echo "$BASE$act" ;;
        http*) echo "$act" ;;
        *) echo "$BASE/admin/$act" ;;
    esac
}
# submit HTML FORM_ID PAGE_URL SALIDA [campo=valor ...]: envía el formulario
# renderizado (Referer = la página, como el navegador). Imprime el código HTTP.
submit() {
    local html=$1 id=$2 page=$3 out=$4; shift 4
    python3 "$FORMPOST" "$html" "$id" "$@" > "$T/body" || { echo 000; return; }
    curl -sk -b "$JAR" -c "$JAR" -e "$page" -o "$out" -w '%{http_code}' \
        -H 'Content-Type: application/x-www-form-urlencoded' \
        --data-binary @"$T/body" "$(form_url "$html" "$id" "$page")"
}
# apply_config: el botón "Apply Config" (ipbx_reload() en pbxlib.js)
apply_config() {
    curl -sk -b "$JAR" -c "$JAR" -e "$U" -o "$T/reload.json" --data 'handler=reload' "$U"
    grep -q '"status":true' "$T/reload.json"
}
# login JAR_FILE: imprime 0 si la sesión quedó autenticada
login() {
    local jar=$1
    if [ "$SSO" = 1 ]; then
        curl -sk -b "$jar" -c "$jar" -o "$T/login.html" "$BASE/"
        printf '%s' "$ADMIN_PW" | curl -sk -b "$jar" -c "$jar" -o "$T/login_post.html" \
            --data-urlencode "input_user=$ADMIN_USER" --data-urlencode "input_pass@-" \
            --data-urlencode submit_login= "$BASE/index.php"
        curl -sk -b "$jar" -c "$jar" -o "$T/after_login.html" "$U?display=extensions"
        grep -q 'frm_extensions' "$T/after_login.html"
        return
    fi
    curl -sk -b "$jar" -c "$jar" -o "$T/login.html" "$U"
    printf '%s' "$ADMIN_PW" | curl -sk -b "$jar" -c "$jar" -e "$U" -o "$T/login_post.html" \
        --data-urlencode "username=$ADMIN_USER" --data-urlencode "password@-" "$U"
    curl -sk -b "$jar" -c "$jar" -o "$T/after_login.html" "$U?display=extensions"
    grep -q 'frm_extensions\|user_logout' "$T/after_login.html"
}

# --- logs PHP -------------------------------------------------------------
LOGFILES='/var/log/php-fpm/*.log /var/log/httpd/*error_log /var/log/asterisk/tlaniapbx.log'
# log_marks: "archivo líneas" por archivo existente
log_marks() { $D exec "$P" sh -c "for f in $LOGFILES; do [ -f \"\$f\" ] && echo \"\$f \$(wc -l < \"\$f\")\"; done" 2>/dev/null; }
# new_php_errors MARCAS: líneas nuevas con errores/warnings PHP desde MARCAS
new_php_errors() {
    $D exec -i "$P" sh -c '
        marks=$(cat)
        for f in '"$LOGFILES"'; do
            [ -f "$f" ] || continue
            n=$(printf "%s\n" "$marks" | awk -v f="$f" "\$1==f{print \$2}")
            cur=$(wc -l < "$f")
            [ -n "$n" ] && [ "$cur" -ge "$n" ] || n=0
            case "$f" in
                */tlaniapbx.log) pat="\[(PHP[A-Z-]*|ERROR|WARNING|FATAL|CRITICAL|DEPRECATED)\]" ;;
                *) pat="PHP (Warning|Fatal|Parse|Notice|Deprecated|Recoverable|Error|Stack)|AH01071" ;;
            esac
            tail -n +$((n+1)) "$f" | grep -E "$pat" | sed "s|^|$f: |"
        done' <<< "$1" 2>/dev/null
}

# --- limpieza -------------------------------------------------------------
md_ids() { sqlq "SELECT id FROM miscdests WHERE description LIKE '$MARK MD%'"; }
CLEANED=0
cleanup() {
    [ "$CLEANED" = 1 ] && return 0
    CLEANED=1
    local cj="$T/cleanup_cookies.txt" id
    rm -f "$cj"
    local OLDJAR=$JAR; JAR=$cj
    if login "$cj"; then
        for id in $(md_ids); do
            get "$U?display=miscdests&extdisplay=$id" "$T/c_md.html" >/dev/null
            submit "$T/c_md.html" mainform "$U?display=miscdests&extdisplay=$id" /dev/null action=delete >/dev/null
        done
        if [ -n "$(sqlq "SELECT grpnum FROM ringgroups WHERE grpnum='$RG' AND description LIKE '$MARK%'")" ]; then
            get "$U?display=ringgroups&extdisplay=GRP-$RG" "$T/c_rg.html" >/dev/null
            submit "$T/c_rg.html" mainform "$U?display=ringgroups&extdisplay=GRP-$RG" /dev/null action=delete >/dev/null
        fi
        if [ -n "$(sqlq "SELECT extension FROM users WHERE extension='$EXT' AND name LIKE '$MARK%'")" ]; then
            get "$U?display=extensions&extdisplay=$EXT" "$T/c_ext.html" >/dev/null
            submit "$T/c_ext.html" frm_extensions "$U?display=extensions&extdisplay=$EXT" /dev/null action=delete >/dev/null
        fi
    fi
    # Respaldo por SQL/astdb si la GUI no pudo borrar (solo filas con la marca)
    local left=0
    [ -n "$(md_ids)" ] && { sqlq "DELETE FROM miscdests WHERE description LIKE '$MARK MD%'"; left=1; }
    if [ -n "$(sqlq "SELECT grpnum FROM ringgroups WHERE grpnum='$RG' AND description LIKE '$MARK%'")" ]; then
        sqlq "DELETE FROM ringgroups WHERE grpnum='$RG'"; ast "database deltree RINGGROUP/$RG" >/dev/null; left=1
    fi
    if [ -n "$(sqlq "SELECT extension FROM users WHERE extension='$EXT' AND name LIKE '$MARK%'")" ]; then
        sqlq "DELETE FROM sip WHERE id='$EXT'; DELETE FROM devices WHERE id='$EXT'; DELETE FROM users WHERE extension='$EXT'"
        ast "database deltree AMPUSER/$EXT" >/dev/null; ast "database deltree DEVICE/$EXT" >/dev/null; left=1
    fi
    [ "$left" = 1 ] && echo "AVISO: la limpieza por GUI no bastó; se borró por SQL/astdb"
    apply_config || $D exec "$P" sh -c '/var/lib/asterisk/bin/retrieve_conf >/dev/null 2>&1; asterisk -rx "core reload" >/dev/null 2>&1'
    JAR=$OLDJAR
    [ "$KEEP_T" = 0 ] && rm -rf "$T"
    return 0
}
trap 'cleanup' EXIT
trap 'exit 130' INT TERM

# --- comprobación previa de IDs ------------------------------------------
foreign=""
n=$(sqlq "SELECT COUNT(*) FROM users WHERE extension='$EXT' AND name NOT LIKE '$MARK%'"); [ "${n:-1}" != 0 ] && foreign="$foreign users/$EXT"
n=$(sqlq "SELECT COUNT(*) FROM devices WHERE id='$EXT' AND description NOT LIKE '$MARK%'"); [ "${n:-1}" != 0 ] && foreign="$foreign devices/$EXT"
n=$(sqlq "SELECT COUNT(*) FROM ringgroups WHERE grpnum='$RG' AND description NOT LIKE '$MARK%'"); [ "${n:-1}" != 0 ] && foreign="$foreign ringgroups/$RG"
for id in $EXT $RG; do
    n=$(sqlq "SELECT (SELECT COUNT(*) FROM users WHERE extension='$id' AND name NOT LIKE '$MARK%') + (SELECT COUNT(*) FROM queues_config WHERE extension='$id') + (SELECT COUNT(*) FROM meetme WHERE exten='$id') + (SELECT COUNT(*) FROM miscapps WHERE ext='$id')")
    [ "${n:-1}" != 0 ] && foreign="$foreign id/$id"
done
if [ -n "$foreign" ]; then
    trap - EXIT
    echo "ABORT: IDs de prueba ocupados por datos ajenos:$foreign"; [ "$KEEP_T" = 0 ] && rm -rf "$T"; exit 2
fi
if [ -n "$(sqlq "SELECT 1 FROM users WHERE extension='$EXT' UNION SELECT 1 FROM ringgroups WHERE grpnum='$RG'")$(md_ids)" ]; then
    echo "INFO: restos de una corrida anterior ($MARK); se limpian primero"
    cleanup; CLEANED=0
    [ "$KEEP_T" = 0 ] && mkdir -p "$T"
fi

LOGMARKS=$(log_marks)

echo "=== 0. Autenticación y CSRF ==="
rm -f "$T/anon.txt"
code=$(curl -sk -b "$T/anon.txt" -c "$T/anon.txt" -o "$T/anon_ext.html" -w '%{http_code}' "$U?display=extensions")
if [ "$SSO" = 1 ]; then anon_ok=$(grep -q "$NOACCESS" "$T/anon_ext.html" && echo 1); else
    anon_ok=$(grep -q 'name="password"' "$T/anon_ext.html" && echo 1); fi
if [ "$code" = 200 ] && [ "${anon_ok:-}" = 1 ] && ! grep -q 'frm_extensions\|devinfo_secret\|user_logout' "$T/anon_ext.html"; then
    pass "0a: config.php?display=extensions sin sesión muestra el login (o noaccess con TLANIA_SSO), no la página del módulo"
else
    fail "0a: sin sesión se expone la página de extensiones (HTTP $code, $T/anon_ext.html)"
fi
curl -sk -b "$T/anon.txt" -c "$T/anon.txt" -e "$U" -o /dev/null \
    --data "display=miscdests&action=add&description=$MARK+MD+anon&destdial=$EXT" "$U"
n=$(sqlq "SELECT COUNT(*) FROM miscdests WHERE description='$MARK MD anon'")
check "0b: POST sin sesión no escribe en la BD" "$([ "$n" = 0 ] && echo 0 || echo 1)" "filas=$n"
rm -f "$T/bad.txt"
if [ "$SSO" = 1 ]; then
    # login de Tlania con clave errónea: vuelve a mostrar el formulario y no da sesión
    curl -sk -b "$T/bad.txt" -c "$T/bad.txt" -o /dev/null "$BASE/"
    printf '%s' "wrong-$ADMIN_PW" | curl -sk -b "$T/bad.txt" -c "$T/bad.txt" -o "$T/bad_login.html" \
        --data-urlencode "input_user=$ADMIN_USER" --data-urlencode "input_pass@-" \
        --data-urlencode submit_login= "$BASE/index.php"
    curl -sk -b "$T/bad.txt" -c "$T/bad.txt" -o "$T/bad_after.html" "$U?display=extensions"
    bad_ok=$(grep -q 'name="input_pass"' "$T/bad_login.html" && grep -q "$NOACCESS" "$T/bad_after.html" && echo 1)
else
    curl -sk -b "$T/bad.txt" -c "$T/bad.txt" -o /dev/null "$U"
    printf '%s' "wrong-$ADMIN_PW" | curl -sk -b "$T/bad.txt" -c "$T/bad.txt" -e "$U" -o "$T/bad_login.html" \
        --data-urlencode "username=$ADMIN_USER" --data-urlencode "password@-" "$U"
    curl -sk -b "$T/bad.txt" -c "$T/bad.txt" -o "$T/bad_after.html" "$U?display=extensions"
    bad_ok=$(grep -q 'Invalid Username or Password' "$T/bad_login.html" && echo 1)
fi
if [ "${bad_ok:-}" = 1 ] && ! grep -q 'frm_extensions\|user_logout' "$T/bad_after.html"; then
    pass "0c: login con clave errónea rechazado (sin sesión)"
else
    fail "0c: clave errónea no rechazada ($T/bad_login.html)"
fi
rm -f "$JAR"
if login "$JAR"; then pass "0d: login de $ADMIN_USER con la clave correcta"; else
    fail "0d: login de $ADMIN_USER falló ($T/after_login.html)"; echo "RESUMEN: PASS=$PASSED FAIL=$FAILED (sin sesión no se puede seguir)"; exit 1
fi
curl -sk -b "$JAR" -c "$JAR" -e "https://attacker.invalid/" -o "$T/badref.html" \
    --data "display=miscdests&action=add&description=$MARK+MD+csrf&destdial=$EXT" "$U"
n=$(sqlq "SELECT COUNT(*) FROM miscdests WHERE description='$MARK MD csrf'")
if [ "$n" = 0 ] && grep -q 'REFERER does not match' "$T/badref.html"; then
    pass "0e: POST con sesión y Referer ajeno rechazado (CHECKREFERER; la GUI no usa token CSRF)"
else
    fail "0e: POST con Referer ajeno aceptado (filas=$n, $T/badref.html)"
fi

echo "=== 1. Extensión PJSIP $EXT ==="
SECRET="Wc$(od -An -N8 -tx1 /dev/urandom | tr -d ' \n')"
PG="$U?display=extensions&tech_hardware=pjsip_generic"
get "$PG" "$T/ext_new.html" >/dev/null
code=$(submit "$T/ext_new.html" frm_extensions "$PG" "$T/ext_add.html" extension=$EXT name="$MARK $EXT" devinfo_secret="$SECRET")
row=$(sqlq "SELECT CONCAT_WS('|',u.name,d.tech,d.dial,(SELECT data FROM sip WHERE id='$EXT' AND keyword='max_contacts')) FROM users u JOIN devices d ON d.id=u.extension WHERE u.extension='$EXT'")
check "1C: alta por formulario → users/devices/sip" "$([ "$row" = "$MARK $EXT|pjsip|PJSIP/$EXT|1" ] && echo 0 || echo 1)" "HTTP $code, fila='$row'"
PE="$U?display=extensions&extdisplay=$EXT"
get "$PE" "$T/ext_edit.html" >/dev/null
check "1R: la GUI muestra la extensión creada" "$(grep -q "value=\"$MARK $EXT\"" "$T/ext_edit.html" && echo 0 || echo 1)" "$T/ext_edit.html"
apply_config; rc=$?
if [ $rc = 0 ] && has_exten $EXT from-internal && ast "pjsip show endpoint $EXT" | grep -q "Endpoint:  $EXT/"; then
    pass "1A: Apply Config → '$EXT' en from-internal y endpoint PJSIP cargado"
else
    fail "1A: tras Apply Config falta dialplan/endpoint (reload: $(cat "$T/reload.json" 2>/dev/null | cut -c1-160))"
fi
code=$(submit "$T/ext_edit.html" frm_extensions "$PE" "$T/ext_upd.html" name="$MARK $EXT edited" devinfo_max_contacts=3)
row=$(sqlq "SELECT CONCAT_WS('|',u.name,(SELECT data FROM sip WHERE id='$EXT' AND keyword='max_contacts')) FROM users u WHERE u.extension='$EXT'")
check "1U: edición persistida (name, max_contacts=3)" "$([ "$row" = "$MARK $EXT edited|3" ] && echo 0 || echo 1)" "HTTP $code, fila='$row'"
apply_config
mc=$(ast "pjsip show aor $EXT" | awk '/max_contacts/{print $3; exit}')
cid=$(ast "database get AMPUSER/$EXT cidname" | sed -n 's/^Value: //p')
check "1U: regenerado (aor max_contacts=$mc, AMPUSER cidname)" "$([ "$mc" = 3 ] && [ "$cid" = "$MARK $EXT edited" ] && echo 0 || echo 1)" "max_contacts='$mc' cidname='$cid'"

echo "=== 2. Grupo de timbrado $RG ==="
PR="$U?display=ringgroups"
get "$PR" "$T/rg_new.html" >/dev/null
BH=$(grep -o '<select data-class="blackhole"[^>]*name="[^"]*0"' "$T/rg_new.html" | head -1 | sed 's/.*name="//;s/"$//')
code=$(submit "$T/rg_new.html" mainform "$PR" "$T/rg_add.html" account=$RG description="$MARK RG $RG" grplist=$EXT goto0="$BH")
row=$(sqlq "SELECT CONCAT_WS('|',strategy,grptime,grplist,postdest,description) FROM ringgroups WHERE grpnum='$RG'")
check "2C: alta por formulario → ringgroups" "$([ "$row" = "ringall|20|$EXT|app-blackhole,hangup,1|$MARK RG $RG" ] && echo 0 || echo 1)" "HTTP $code, fila='$row' (destino '$BH')"
PRE="$U?display=ringgroups&extdisplay=GRP-$RG"
get "$PRE" "$T/rg_edit.html" >/dev/null
check "2R: la GUI muestra el grupo creado" "$(grep -q "value=\"$MARK RG $RG\"" "$T/rg_edit.html" && echo 0 || echo 1)" "$T/rg_edit.html"
apply_config; rc=$?
dp=$(ast "dialplan show $RG@ext-group")
if [ $rc = 0 ] && has_exten $RG from-internal && grep -q "RingGroupMethod=ringall" <<< "$dp" && grep -q "macro-dial,s,1(20,\${DIAL_OPTIONS},$EXT)" <<< "$dp"; then
    pass "2A: Apply Config → '$RG' en ext-group (ringall, Gosub macro-dial 20s → $EXT)"
else
    fail "2A: dialplan del grupo ausente o incorrecto: $(echo "$dp" | grep -E 'RingGroupMethod|macro-dial' | tr -s ' ' | head -2)"
fi
code=$(submit "$T/rg_edit.html" mainform "$PRE" "$T/rg_upd.html" description="$MARK RG $RG edited" grptime=25 strategy=hunt)
row=$(sqlq "SELECT CONCAT_WS('|',strategy,grptime,description) FROM ringgroups WHERE grpnum='$RG'")
check "2U: edición persistida (hunt, 25 s)" "$([ "$row" = "hunt|25|$MARK RG $RG edited" ] && echo 0 || echo 1)" "HTTP $code, fila='$row'"
apply_config
dp=$(ast "dialplan show $RG@ext-group")
check "2U: dialplan regenerado (hunt, 25 s)" "$(grep -q 'RingGroupMethod=hunt' <<< "$dp" && grep -q "macro-dial,s,1(25," <<< "$dp" && echo 0 || echo 1)" "$(echo "$dp" | grep -E 'RingGroupMethod|macro-dial' | tr -s ' ' | head -2)"

echo "=== 3. Destino misc ($MD_DESC) ==="
PM="$U?display=miscdests"
get "$PM" "$T/md_new.html" >/dev/null
code=$(submit "$T/md_new.html" mainform "$PM" "$T/md_add.html" description="$MD_DESC" destdial=$EXT)
MDID=$(sqlq "SELECT id FROM miscdests WHERE description='$MD_DESC'")
row=$(sqlq "SELECT destdial FROM miscdests WHERE description='$MD_DESC'")
check "3C: alta por formulario → miscdests (id=$MDID)" "$([ -n "$MDID" ] && [ "$row" = "$EXT" ] && echo 0 || echo 1)" "HTTP $code, destdial='$row'"
PME="$U?display=miscdests&extdisplay=$MDID"
get "$PME" "$T/md_edit.html" >/dev/null
check "3R: la GUI muestra el destino creado" "$(grep -q "value=\"$MD_DESC\"" "$T/md_edit.html" && echo 0 || echo 1)" "$T/md_edit.html"
apply_config; rc=$?
dp=$(ast "dialplan show $MDID@ext-miscdests")
check "3A: Apply Config → ext-miscdests,$MDID salta a from-internal,$EXT" "$([ $rc = 0 ] && [ -n "$MDID" ] && grep -q "Goto(from-internal,$EXT,1)" <<< "$dp" && echo 0 || echo 1)" "$(echo "$dp" | grep -m1 Goto | tr -s ' ')"
code=$(submit "$T/md_edit.html" mainform "$PME" "$T/md_upd.html" destdial=$RG)
row=$(sqlq "SELECT destdial FROM miscdests WHERE id='$MDID'")
check "3U: edición persistida (destdial=$RG)" "$([ "$row" = "$RG" ] && echo 0 || echo 1)" "HTTP $code, destdial='$row'"
apply_config
dp=$(ast "dialplan show $MDID@ext-miscdests")
check "3U: dialplan regenerado (Goto from-internal,$RG)" "$(grep -q "Goto(from-internal,$RG,1)" <<< "$dp" && echo 0 || echo 1)" "$(echo "$dp" | grep -m1 Goto | tr -s ' ')"

echo "=== Bajas (en orden de dependencias: misc, grupo, extensión) ==="
get "$PME" "$T/md_del.html" >/dev/null
code=$(submit "$T/md_del.html" mainform "$PME" /dev/null action=delete)
n=$(sqlq "SELECT COUNT(*) FROM miscdests WHERE id='$MDID'")
check "3D: baja → fila borrada" "$([ "$n" = 0 ] && echo 0 || echo 1)" "HTTP $code, filas=$n"
get "$PRE" "$T/rg_del.html" >/dev/null
code=$(submit "$T/rg_del.html" mainform "$PRE" /dev/null action=delete)
n=$(sqlq "SELECT COUNT(*) FROM ringgroups WHERE grpnum='$RG'")
check "2D: baja → fila borrada" "$([ "$n" = 0 ] && echo 0 || echo 1)" "HTTP $code, filas=$n"
get "$PE" "$T/ext_del.html" >/dev/null
code=$(submit "$T/ext_del.html" frm_extensions "$PE" /dev/null action=delete)
n=$(sqlq "SELECT (SELECT COUNT(*) FROM users WHERE extension='$EXT')+(SELECT COUNT(*) FROM devices WHERE id='$EXT')+(SELECT COUNT(*) FROM sip WHERE id='$EXT')")
check "1D: baja → users/devices/sip borrados" "$([ "$n" = 0 ] && echo 0 || echo 1)" "HTTP $code, filas=$n"
apply_config; rc=$?
gone=0; why=""
has_exten $EXT from-internal && { gone=1; why="$why dialplan/$EXT"; }
ast "pjsip show endpoint $EXT" | grep -q "Endpoint:  $EXT/" && { gone=1; why="$why endpoint/$EXT"; }
ast "database show AMPUSER/$EXT" | grep -q "^/AMPUSER/$EXT/" && { gone=1; why="$why astdb/AMPUSER"; }
has_exten $RG from-internal && { gone=1; why="$why dialplan/$RG"; }
[ -n "$MDID" ] && has_exten "$MDID" ext-miscdests && { gone=1; why="$why ext-miscdests/$MDID"; }
check "D: tras Apply Config no queda nada en Asterisk (dialplan, pjsip, astdb)" "$([ $rc = 0 ] && echo $gone || echo 1)" "quedan:$why"

cleanup
echo "=== Logs PHP ==="
errs=$(new_php_errors "$LOGMARKS")
if [ -z "$errs" ]; then
    pass "L: sin errores/warnings PHP nuevos en php-fpm, httpd ni tlaniapbx.log"
else
    fail "L: errores/warnings PHP nuevos:"; echo "$errs" | head -20 | cut -c1-300
fi

echo '----------------------------------------'
echo "RESUMEN: PASS=$PASSED FAIL=$FAILED (0 auth/CSRF, 1 extensión PJSIP $EXT, 2 grupo $RG, 3 destino misc, L logs PHP)"
[ "$KEEP_T" = 1 ] && echo "Artefactos: $T"
[ "$FAILED" = 0 ]
