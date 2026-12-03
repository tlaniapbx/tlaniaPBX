# Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
#
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-3.0-or-later
# shellcheck shell=bash disable=SC2034  # lo cargan las etapas, que usan las variables definidas aquí
# PSTN_NUMBER: número real para la única llamada saliente de prueba (sin llamada real si está vacío;
PHONE_EXT=${PHONE_EXT:-7904}   # el teléfono físico del laboratorio: nunca creado, cambiado ni eliminado por las etapas
# la ruta GUITEST entonces coincide con el ficticio 5550100). TRUNK: troncal saliente.
PSTN_NUMBER=${PSTN_NUMBER:-5550100}; TRUNK=${TRUNK:-trunk2}
# lib de t45: se carga con source en la VM (root). Sin contraseñas en argv.
# directorio de trabajo del servidor: TLANIA_INSTALL_DIR (vm.sh lo pasa; un servidor aún no migrado usa su directorio anterior)
IW=${TLANIA_INSTALL_DIR:-/root/tlania-install}; T45=$IW/t45; FP=$IW/ipbxweb/formpost.py
U=https://127.0.0.1/admin/config.php
W=$T45/w; mkdir -p $W; umask 077
# Los nombres que dependen de la distribución y que usan las etapas se definen aquí y en ningún otro lugar. OS=debian (Debian 13) u OS=el
# (AlmaLinux 10); cualquier otro valor detiene la etapa en lugar de adivinar. En Debian con Tlania instalado,
# provienen de la capa de plataforma del destino (/usr/share/tlania/platform.sh).
OS=unknown; if [ -r /etc/os-release ]; then OS=$(. /etc/os-release; case " ${ID:-} ${ID_LIKE:-} " in
    *" debian "*) echo debian ;; *" rhel "*|*" fedora "*|*" centos "*) echo el ;; *) echo unknown ;; esac); fi
case $OS in
debian) WEBMAIL_PKG=roundcube
    if [ -r /usr/share/tlania/platform.sh ]; then
        # Tlania instalado: los nombres provienen de su capa de plataforma (tlania-config-helpers);
        # las herramientas de Cyrus están junto a bin.reconstruct
        # shellcheck source=/dev/null
        . /usr/share/tlania/platform.sh
        if ! { MAILLOG=$(platform_get file.mail_log) && APACHE_LOG=$(platform_get file.apache_error_log) &&
            CYR_RECONSTRUCT=$(platform_get bin.reconstruct) && TFTP_ROOT=$(platform_get dir.tftp_root); }; then
            echo "ABORT: the platform layer of the server (/usr/share/tlania/platform.sh) cannot be read"; exit 2
        fi
        CYR_BIN=${CYR_RECONSTRUCT%/*}
        pkg_has() { platform_pkg_installed "$1"; }
    else
        # Debian 13 sin paquetes de Tlania (p. ej., la base de docker): los mismos valores, escritos aquí
        MAILLOG=/var/log/mail.log; APACHE_LOG=/var/log/apache2/error.log; CYR_BIN=/usr/lib/cyrus/bin
        TFTP_ROOT=/srv/tftp
        pkg_has() { dpkg-query -W -f='${db:Status-Status}' "$1" 2>/dev/null | grep -qx installed; }
    fi
    CYR_MBOXLIST=$CYR_BIN/ctl_mboxlist; CYR_QUOTA=$CYR_BIN/quota
    # pool php-fpm tlania (php_admin_value[error_log]), el maestro de FPM, Apache (todos los vhosts), tlaniaPBX
    WEBLOGS=(/var/log/tlania-php/error.log /var/log/php*-fpm.log "$APACHE_LOG" /var/log/asterisk/tlaniapbx.log) ;;
el) MAILLOG=/var/log/maillog; WEBMAIL_PKG=roundcubemail; APACHE_LOG=/var/log/httpd/ssl_error_log
    TFTP_ROOT=/tftpboot   # dir.tftp_root de la capa de EL
    CYR_MBOXLIST=ctl_mboxlist; CYR_QUOTA=cyr_quota
    WEBLOGS=(/var/log/php-fpm/www-error.log /var/log/php-fpm/error.log "$APACHE_LOG" /var/log/asterisk/tlaniapbx.log)
    pkg_has() { rpm -q "$1" >/dev/null 2>&1; } ;;
*) echo "ABORT: unsupported target (/etc/os-release is neither Debian nor EL)"; exit 2 ;;
esac
# need_tlania: las etapas de la PBX se detienen aquí, de forma explícita, en un servidor sin Tlania instalado (nunca pasan en silencio)
need_tlania() { local m=""; [ -r /etc/tlania.conf ] || m="$m /etc/tlania.conf"; [ -x $IW/web.sh ] || m="$m $IW/web.sh"
  command -v asterisk >/dev/null || m="$m asterisk"; [ -f /var/log/asterisk/full ] || m="$m /var/log/asterisk/full"
  [ -z "$m" ] || { echo "ABORT: Tlania is not installed on this server (missing:$m); stage $(basename "$0") needs it"; exit 3; }; }
sqlq() { MYSQL_PWD=$(sed -n 's/^mysqlrootpwd=//p' /etc/tlania.conf) mariadb -N -u root "$1" -e "$2" 2>&1; }
mx() { sqlq asterisk "$1"; }
cdrq() { sqlq asteriskcdrdb "$1"; }
ast() { asterisk -rx "$1" 2>&1; }
web() { $IW/web.sh "$@"; }   # out ruta [args de curl]
gget() { web "$2" "/admin/config.php?$1" >/dev/null; }      # query out
# gsubmit page_html form_id referer_query out [anulaciones...]
gsubmit() { local h=$1 id=$2 ref=$3 out=$4; shift 4
  python3 $FP "$h" "$id" "$@" > $W/body || { echo "formpost failed $h $id"; return 1; }
  web "$out" "/admin/config.php" -e "$U?$ref" -H 'Content-Type: application/x-www-form-urlencoded' --data-binary @$W/body; }
apply() { web $W/reload.json /admin/config.php -e $U --data handler=reload >/dev/null; grep -q '"status":true' $W/reload.json || { echo "APPLY FAILED: $(head -c 300 $W/reload.json)"; return 1; }; sleep 2; }
PASSED=0; FAILED=0; SKIPPED=0
pass() { echo "PASS: $1"; PASSED=$((PASSED+1)); }
fail() { echo "FAIL: $1"; FAILED=$((FAILED+1)); }
skip() { echo "SKIP: $1"; SKIPPED=$((SKIPPED+1)); }
check() { if [ "$2" = 0 ]; then pass "$1"; else fail "$1 — $3"; fi; }
# summary: línea final de una etapa; el código de salida es distinto de cero cuando alguna comprobación falló (vm.sh lo informa)
summary() { echo "RESUMEN PASS=$PASSED FAIL=$FAILED SKIP=$SKIPPED"; [ "$FAILED" = 0 ]; }
logmark() { wc -l < /var/log/asterisk/full; }
logslice() { tail -n "+$(( $1 + 1 ))" /var/log/asterisk/full; }
wait_until() { local t=$(( $1 * 2 )); shift; while [ $t -gt 0 ]; do "$@" && return 0; sleep 0.5; t=$((t-1)); done; return 1; }
SIPP=$T45/sipp-3.7.3/sipp; X=$T45/xml; PBX=127.0.0.1:5060; SEC=$T45/secrets
sec() { sed -n "s/^$1=//p" $SEC; }
# xmlfor XML EXT [badpw]: copia por extensión con las credenciales digest dentro del archivo 0600
xmlfor() { local o=$W/x_$2_$1; local p; p=$(sec $2); [ -n "${3:-}" ] && p="wrong$p"
  python3 -c 'import sys; s=open(sys.argv[1]).read(); u,p=sys.argv[3],open(sys.argv[4]).read().strip()
s=s.replace("[authentication]","[authentication username=%s password=%s]"%(u,p)); open(sys.argv[2],"w").write(s)' $X/$1 $o $2 <(printf '%s' "$p"); echo $o; }
infof() { printf 'SEQUENTIAL\n%s;\n' "$1" > $W/inf_$1; echo $W/inf_$1; }
sport() { echo $((27000 + ${1: -2} * 10 + ${2:-0})); }   # puerto de señalización por ext (+desplazamiento); fuera del rango RTP de Asterisk (10000-20000)
mport() { echo $((30000 + ${1: -2} * 100 + ${2:-0} * 10)); }
# sreg EXT [desplazamiento] [bad]: REGISTER; imprime el rc de sipp
sreg() { local x; x=$(xmlfor reg_auth.xml $1 ${3:-}); (cd $W && timeout 20 $SIPP -sf $x -inf "$(infof $1)" -i 127.0.0.1 -p "$(sport $1 ${2:-0})" -m 1 -timeout 10s -trace_err -error_file $W/reg_$1.err $PBX >$W/reg_$1.log 2>&1); echo $?; }
uas_start() { sed "s#/root/tlania-install/#$IW/#g" $X/uas_media.xml > $W/uas_media.xml.$$ && mv -f $W/uas_media.xml.$$ $W/uas_media.xml  # ruta del pcap en $IW
  (cd $W && nohup $SIPP -aa -sf $W/uas_media.xml -i 127.0.0.1 -p "$(sport $1 ${2:-0})" -mp "$(mport $1 ${2:-0})" -timeout 1200s -trace_msg -message_file $W/uas_$1.msg -bg $PBX >$W/uas_$1.log 2>&1); sleep 0.5; }
uas_stop() { pkill -f "uas_media.xml -i 127.0.0.1 -p $(sport $1 ${2:-0}) " 2>/dev/null; true; }
# scall XML EXT DIAL [args extra de sipp]: llamada UAC desde EXT; imprime rc
scall() { local xml=$1 e=$2 d=$3; shift 3; local x; x=$(xmlfor $xml $e)
  (cd $W && timeout 90 $SIPP -sf $x -i 127.0.0.1 -p "$(sport $e 5)" -mp "$(mport $e 5)" -m 1 -timeout 60s -s "$d" -key caller $e -trace_err -error_file $W/call_${e}.err "$@" $PBX >$W/call_$e.log 2>&1); echo $?; }
has_contact() { ast "pjsip show contacts" | grep -q "$1"; }
has_channel() { ast "core show channels concise" | grep -q "^$1"; }
no_channels() { ! ast "core show channels concise" | grep -qE "^(PJSIP/79|Local/)"; }

# online EXT: UAS (responde OPTIONS automáticamente) en sport, luego REGISTER desde sport+1 con Contact -> puerto del UAS
online() { local e=$1 x; uas_stop $e; uas_start $e; x=$(xmlfor reg_contact.xml $e)
  (cd $W && timeout 20 $SIPP -sf $x -inf "$(infof $e)" -i 127.0.0.1 -p "$(sport $e 1)" -key cport "$(sport $e)" -m 1 -timeout 10s $PBX >$W/regc_$e.log 2>&1)
  # un OPTIONS enviado antes de que el UAS estuviera activo expira 3 s después y devuelve el contacto a
  # Unreachable: dejar que expire, luego calificar de nuevo y exigir Avail
  local ok; ok="asterisk -rx 'pjsip show contacts' | grep -qE '$e/sip:$e@127.0.0.1:$(sport $e) +[0-9a-f]+ +Avail '"
  ast "pjsip qualify $e" >/dev/null; wait_until 10 bash -c "$ok" || return 1
  sleep 3.5; ast "pjsip qualify $e" >/dev/null; wait_until 10 bash -c "$ok"; }
# gform QUERY: GET de una página de la GUI (con Referer: CHECKREFERER también protege los GET que llevan action=)
gform() { local f; f=$W/g_$(echo "$1" | tr -c 'A-Za-z0-9\n' '_').html; web $f "/admin/config.php?$1" -e "$U" >/dev/null; echo $f; }
# gpost QUERY FORMID [anulaciones...] -> imprime el código HTTP; la respuesta queda en $W/last.html
gpost() { local q=$1 id=$2; shift 2; local f; f=$(gform "$q")
  python3 $FP $f $id "$@" > $W/body || { echo "formpost-fail"; return 1; }
  web $W/last.html "/admin/config.php?$q" -e "$U?$q" -H 'Content-Type: application/x-www-form-urlencoded' --data-binary @$W/body; }
# dest IDX SELECT VALUE -> anulaciones para un selector de destino
dest() { echo "goto$1=$2$1" "$2$1=$3"; }
# dval HTML SELECTNAME REGEX: primer valor de opción de ese select que coincida con REGEX (valor o etiqueta)
dval() { python3 -c '
import sys,re,html
h=open(sys.argv[1]).read()
for m in re.finditer(r"<select([^>]*)>(.*?)</select>",h,re.S):
    n=re.search(r"name=\"([^\"]*)\"",m.group(1))
    if not n or n.group(1)!=sys.argv[2]: continue
    for v,t in re.findall(r"<option[^>]*value=\"([^\"]*)\"[^>]*>([^<]*)",m.group(2)):
        if re.search(sys.argv[3],v) or re.search(sys.argv[3],html.unescape(t)): print(html.unescape(v)); sys.exit(0)
sys.exit(1)' "$@"; }
# dpick HTML IDX DATACLASS LABELREGEX -> "gotoIDX=<select> <select>=<value>" para el selector de destino
dpick() { python3 -c '
import sys,re,html
h=open(sys.argv[1]).read(); idx=sys.argv[2]
for m in re.finditer(r"<select([^>]*)>(.*?)</select>",h,re.S):
    a=m.group(1); n=re.search(r"name=\"([^\"]*)\"",a); c=re.search(r"data-class=\"([^\"]*)\"",a)
    cls=c.group(1) if c else re.sub(r"(_[0-9a-f]{32})?[0-9]+$","",n.group(1)) if n else ""
    if not n or cls!=sys.argv[3] or not n.group(1).endswith(idx): continue
    for v,t in re.findall(r"<option[^>]*value=\"([^\"]*)\"[^>]*>([^<]*)",m.group(2)):
        if re.search(sys.argv[4],html.unescape(t)) or re.search(sys.argv[4],v):
            print("goto%s=%s %s=%s"%(idx,n.group(1),n.group(1),html.unescape(v))); sys.exit(0)
sys.exit(1)' "$@"; }
# gen NAME SCRIPT [flags de mkuac]: escenario UAC generado en $X/gen_NAME.xml
gen() { local n=$1 s=$2; shift 2; python3 $T45/mkuac.py $X/gen_$n.xml "$s" "$@"; }
# ucall EXT DIAL XML [desplazamiento] [args extra de sipp]: llamada UAC; imprime el rc de sipp; log en $W/uc_EXT_OFF.log
ucall() { local e=$1 d=$2 xml=$3 o=${4:-5}; if [ $# -ge 4 ]; then shift 4; else shift $#; fi; local x; x=$(xmlfor $xml $e)
  (cd $W && timeout 120 $SIPP -aa -sf $x -i 127.0.0.1 -p "$(sport $e $o)" -mp "$(mport $e $o)" -m 1 -timeout 90s -s "$d" -key caller $e -trace_err -error_file $W/uc_${e}_$o.err "$@" $PBX >$W/uc_${e}_$o.log 2>&1); echo $?; }
ours() { ast "core show channels concise" | grep -E "^(PJSIP/(79|$TRUNK)|Local/[^!]*79)" | cut -d'!' -f1; }
# sipp_stop_all: todos los SIPp de la batería, UAC y UAS por igual (uas_start se ejecuta desde $W, fuera de $X)
sipp_stop_all() { pkill -f -- "$SIPP " 2>/dev/null; true; }
hangup_ours() { local c; for c in $(ours); do ast "channel request hangup $c" >/dev/null; done; sleep 1; }
msgmark() { wc -l < $W/uas_$1.msg 2>/dev/null || echo 0; }
msgslice() { tail -n "+$(( $2 + 1 ))" $W/uas_$1.msg 2>/dev/null; }
vmcount() { ls /var/spool/asterisk/voicemail/default/$1/$2/msg*.txt 2>/dev/null | wc -l; }
