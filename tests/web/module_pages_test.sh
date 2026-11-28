#!/bin/bash
# Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
#
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-3.0-or-later
# Recorrido de las páginas de todos los módulos habilitados de TlaniaPBX
# (/admin/config.php) sobre el stack docker por defecto (tlania-dev-pbx-1):
#
#   - lee de MariaDB los módulos con enabled=1 y, de su module.xml instalado,
#     cada display= de <menuitems> (incluidos los ocultos);
#   - visita cada página y, además, los enlaces de la misma página a sus vistas
#     de solo lectura (alta vacía, edición, pestañas: action=add, tech=..., view=
#     ...), descartando cualquier enlace con verbos que cambian estado;
#   - por cada página exige HTTP 200, sesión activa (no el login), contenido del
#     módulo (no "Not found", no cuerpo vacío), ningún mensaje de error PHP en el
#     HTML y ninguna línea nueva de error/warning/deprecación PHP en
#     /var/log/php-fpm/*.log, /var/log/httpd/*error_log y
#     /var/log/asterisk/tlaniapbx.log (marcas de líneas antes/después de cada
#     página, para atribuir cada línea a la página que la produjo). En
#     tlaniapbx.log los avisos PHP llevan la etiqueta [PHP-WARNING],
#     [PHP-DEPRECATED]...; el patrón \[PHP[A-Z-]*\] los cubre.
#
# Solo hace GET: no crea, modifica ni borra datos.
#
# Credenciales: la clave root de MariaDB se lee y se usa solo dentro del
# contenedor (/etc/tlania.conf, mysqlrootpwd). La clave web de admin sale de
# TLANIA_ADMIN_PW (por defecto la de desarrollo de docker/README.md) y se pasa
# a curl por stdin, nunca en el argv.
#
# Uso: DOCKER="sudo docker" tests/web/module_pages_test.sh
#      Variables: PBX_CONTAINER, PBX_URL, TLANIA_ADMIN_USER, TLANIA_ADMIN_PW,
#      MAX_SUBPAGES (enlaces extra por página, 8), MODULES (lista separada por
#      espacios para limitar el recorrido), WEB_TEST_TMP (directorio para
#      cookies/HTML; si no, mktemp -d y se borra).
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
MAX_SUB="${MAX_SUBPAGES:-8}"
MODDIR=/var/www/html/admin/modules
SSO="${TLANIA_SSO:-0}"
# PBX_CONTAINER=local: "$D exec [-i] local CMD..." ejecuta CMD en este host
pbx_local() { shift; [ "${1:-}" = -i ] && shift; shift; "$@"; }
[ "$P" = local ] && D=pbx_local

if [ -n "${WEB_TEST_TMP:-}" ]; then
    T="$WEB_TEST_TMP"; mkdir -p "$T"; KEEP_T=1
else
    T="$(mktemp -d)"; KEEP_T=0
fi
JAR="$T/cookies.txt"
trap '[ "$KEEP_T" = 0 ] && rm -rf "$T"' EXIT
trap 'exit 130' INT TERM
export TLANIA_SSO="$SSO"

PASSED=0; FAILED=0; FAILS=""
pass() { PASSED=$((PASSED+1)); [ -n "${VERBOSE:-}" ] && echo "PASS: $1"; return 0; }
fail() { echo "FAIL: $1"; FAILED=$((FAILED+1)); FAILS="$FAILS
  $1"; }

sqlq() { $D exec "$P" sh -c 'MYSQL_PWD=$(sed -n "s/^mysqlrootpwd=//p" /etc/tlania.conf) exec mariadb -N -u root asterisk -e "$1"' _ "$1" 2>/dev/null; }

if ! $D exec "$P" grep -q '^mysqlrootpwd=' /etc/tlania.conf 2>/dev/null; then
    echo "ABORT: $P no responde o no hay mysqlrootpwd en /etc/tlania.conf"; exit 2
fi
if ! command -v python3 >/dev/null; then echo "ABORT: falta python3"; exit 2; fi

# --- logs PHP (mismos archivos y patrones que crud_test.sh, más DEPRECATED) --
LOGFILES='/var/log/php-fpm/*.log /var/log/httpd/*error_log /var/log/asterisk/tlaniapbx.log'
log_marks() { $D exec "$P" sh -c "for f in $LOGFILES; do [ -f \"\$f\" ] && echo \"\$f \$(wc -l < \"\$f\")\"; done" 2>/dev/null; }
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

# --- análisis del HTML ----------------------------------------------------
cat > "$T/page.py" <<'PY'
# page.py check HTML  -> "OK" o el motivo del fallo
# page.py links HTML DISPLAY MAX -> query strings de enlaces seguros de la página
import html, os, re, sys
from urllib.parse import urlsplit, parse_qsl, urlencode

def body(s):
    i = s.find('id="page_body"')
    j = s.find('id="footer"', i if i >= 0 else 0)
    return s[i:j] if i >= 0 and j > i else ''

ERR = re.compile(r'(Fatal error|Parse error|Uncaught [A-Za-z\\]*(Error|Exception)|Stack trace:|'
                 r'<b>(Warning|Notice|Deprecated|Strict Standards)</b>:|'
                 r'^(Warning|Notice|Deprecated): .* on line \d+|'
                 r'Call to undefined (function|method)|SQLSTATE\[|DB Error:|DB_Error)', re.M)

def check(path):
    s = open(path, encoding='utf-8', errors='replace').read()
    if 'id="loginform"' in s:
        return 'muestra el login (sesión perdida)'
    # con TLANIA_SSO no hay cabecera user_logout (la sesión es la de Tlania):
    # una sesión perdida se ve como "Not found" (vista noaccess), abajo
    if os.environ.get('TLANIA_SSO', '0') != '1' and 'user_logout' not in s:
        return 'sin la cabecera de sesión (página incompleta o en blanco)'
    m = ERR.search(s)
    if m:
        a = max(0, m.start() - 80)
        return 'error en el HTML: ' + re.sub(r'\s+', ' ', re.sub(r'<[^>]+>', '', s[a:m.end() + 160]))[:240]
    b = body(s)
    if 'The section you requested does not exist' in b:
        return 'Not found / sin acceso'
    if 'Potential Security Breach' in b:
        return 'bloqueada por CHECKREFERER (badrefer)'
    t = re.sub(r'<script.*?</script>|<style.*?</style>', '', b, flags=re.S)
    t = re.sub(r'\s+', ' ', html.unescape(re.sub(r'<[^>]+>', ' ', t))).strip()
    if len(t) < 30 and '<form' not in b and '<table' not in b:
        return 'contenido del módulo vacío (%d caracteres)' % len(t)
    return 'OK'

# verbos que cambian estado, al principio de una clave o de un valor (no "trunk")
UNSAFE = re.compile(r'^(del|remov|restart|reload|kill|clear|reset|run|start|stop|download|export|'
                    r'import|upload|install|uninstall|toggle|enable|disable|save|submit|confirm|'
                    r'restore|hangup|apply|originate|backup|dump|send|logout|update|insert|copy|'
                    r'move|duplicate|sync|regen|reboot|flush|add_|edit_|process|exec|purge|unlink)', re.I)
SKIPKEYS = {'handler', 'quietmode', 'fw_popover', 'fw_popover_process', 'logout', 'restrictmods'}

def links(path, display, mx):
    s = open(path, encoding='utf-8', errors='replace').read()
    seen, out = set(), []
    # formulario de alta de extensiones/dispositivos: el selector tech_hardware
    # envía display=...&tech_hardware=<tecnología> (una vista de alta por opción)
    m = re.search(r'<select[^>]*name="tech_hardware"[^>]*>(.*?)</select>', body(s), re.S)
    if m:
        for v in re.findall(r'<option value="([A-Za-z0-9_]+)"', m.group(1)):
            out.append(urlencode([('display', display), ('tech_hardware', v)]))
    for href in re.findall(r'href\s*=\s*["\']([^"\']+)["\']', body(s)):
        href = html.unescape(href).strip()
        u = urlsplit(href)
        if u.scheme or u.netloc or not (u.path in ('', 'config.php') or u.path.endswith('/config.php')):
            continue
        q = parse_qsl(u.query, keep_blank_values=True)
        d = dict(q)
        if d.get('display') != display or len(q) < 2 or any(k in SKIPKEYS for k in d):
            continue
        if any(UNSAFE.search(k) or UNSAFE.search(v) for k, v in q if k != 'display'):
            continue
        # una visita por forma de enlace: mismas claves y mismos action/tech/view/type
        key = (tuple(sorted(d)), tuple((k, d[k]) for k in sorted(d)
                                      if k in ('action', 'tech', 'tech_hardware', 'view', 'type', 'tab', 'mode')))
        if key in seen:
            continue
        seen.add(key)
        out.append(urlencode(q))
        if len(out) >= mx:
            break
    print('\n'.join(out))

if sys.argv[1] == 'check':
    print(check(sys.argv[2]))
else:
    links(sys.argv[2], sys.argv[3], int(sys.argv[4]))
PY

# menuitems MODULE: display= de cada <menuitems> del module.xml instalado.
# Con TLANIA_SSO=1 imprime "!NOEMBED" si el módulo no tiene <embedcategory>:
# tlania_tlaniapbx_auth.php (pbx) solo habilita las secciones de módulos con
# embedcategory y quita core/ampusers, así que esas páginas muestran "noaccess"
# por diseño dentro de Tlania.
menuitems() {
    $D exec "$P" cat "$MODDIR/$1/module.xml" 2>/dev/null | python3 -c '
import os, sys, xml.etree.ElementTree as ET
try:
    r = ET.fromstring(sys.stdin.read())
except Exception as e:
    print("!XML " + str(e)); sys.exit()
m = r.find("menuitems")
sso = os.environ.get("TLANIA_SSO", "0") == "1"
if sso and m is not None and len(m) and r.find("embedcategory") is None:
    print("!NOEMBED"); sys.exit()
for c in (m if m is not None else []):
    d = c.get("display") or c.tag
    if not (sso and d == "ampusers"):
        print(d)'
}

login() {
    rm -f "$JAR"
    if [ "$SSO" = 1 ]; then
        curl -sk -b "$JAR" -c "$JAR" -o /dev/null "$BASE/"
        printf '%s' "$ADMIN_PW" | curl -sk -b "$JAR" -c "$JAR" -o "$T/login_post.html" \
            --data-urlencode "input_user=$ADMIN_USER" --data-urlencode "input_pass@-" \
            --data-urlencode submit_login= "$BASE/index.php"
        curl -sk -b "$JAR" -c "$JAR" -o "$T/after_login.html" "$U?display=extensions"
        grep -q 'frm_extensions' "$T/after_login.html"
        return
    fi
    curl -sk -b "$JAR" -c "$JAR" -o "$T/login.html" "$U"
    printf '%s' "$ADMIN_PW" | curl -sk -b "$JAR" -c "$JAR" -e "$U" -o "$T/login_post.html" \
        --data-urlencode "username=$ADMIN_USER" --data-urlencode "password@-" "$U"
    curl -sk -b "$JAR" -c "$JAR" -o "$T/after_login.html" "$U?display=extensions"
    grep -q 'user_logout' "$T/after_login.html"
}

# visit NOMBRE QUERY: GET de la página con verificación de HTTP, HTML y logs
NPAGE=0
visit() {
    local name=$1 q=$2 out marks code why errs
    NPAGE=$((NPAGE+1)); out="$T/p$NPAGE.html"
    marks=$(log_marks)
    code=$(curl -sk -b "$JAR" -c "$JAR" -e "$U" -o "$out" -w '%{http_code}' --max-time 120 "$U?$q")
    errs=$(new_php_errors "$marks")
    if [ "$code" != 200 ]; then
        fail "$name ($q): HTTP $code"
    else
        why=$(python3 "$T/page.py" check "$out")
        if [ "$why" != OK ]; then fail "$name ($q): $why"
        elif [ -n "$errs" ]; then fail "$name ($q): líneas PHP nuevas en logs: $(echo "$errs" | head -3 | cut -c1-300 | tr '\n' ' ')"
        else pass "$name ($q)"; fi
    fi
    # una página que pierde la sesión no debe arrastrar al resto
    grep -q 'id="loginform"' "$out" && login
    [ "$SSO" = 1 ] && grep -q 'The section you requested does not exist' "$out" && login
}

if ! login; then echo "ABORT: no se pudo iniciar sesión como $ADMIN_USER en $U"; exit 2; fi

MODS="${MODULES:-$(sqlq 'SELECT modulename FROM modules WHERE enabled=1 ORDER BY modulename')}"
[ -n "$MODS" ] || { echo "ABORT: no hay módulos habilitados"; exit 2; }
NMOD=0; NNOMENU=0; NNOEMBED=0; NOEMBED=""
for m in $MODS; do
    NMOD=$((NMOD+1))
    disps=$(menuitems "$m")
    case "$disps" in
        "!XML"*) fail "$m: module.xml ilegible: $disps"; continue ;;
        "!NOEMBED") NNOEMBED=$((NNOEMBED+1)); NOEMBED="$NOEMBED $m"; continue ;;
    esac
    if [ -z "$disps" ]; then NNOMENU=$((NNOMENU+1)); continue; fi
    for d in $disps; do
        visit "$m/$d" "display=$d"
        main="$T/p$NPAGE.html"
        for q in $(python3 "$T/page.py" links "$main" "$d" "$MAX_SUB"); do
            visit "$m/$d" "$q"
        done
    done
done

echo '----------------------------------------'
echo "Módulos habilitados: $NMOD ($NNOMENU sin páginas propias); páginas visitadas: $NPAGE"
[ "$NNOEMBED" -gt 0 ] && echo "SKIP: $NNOEMBED módulos sin <embedcategory>, no accesibles con la sesión de Tlania:$NOEMBED (y core/ampusers)"
[ "$FAILED" = 0 ] || printf 'Fallos:%s\n' "$FAILS"
echo "RESUMEN: PASS=$PASSED FAIL=$FAILED"
[ "$KEEP_T" = 1 ] && echo "Artefactos: $T"
[ "$FAILED" = 0 ]
