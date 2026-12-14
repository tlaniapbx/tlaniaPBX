#!/bin/bash
# Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
#
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-3.0-or-later
# Verificación en vivo del módulo fax: un fax real (SendFAX -> ReceiveFAX sobre canales Local) cuyo
# caller-ID lleva sintaxis de shell debe llegar a fax2mail.php sin ejecutarla.
# Temporal: instala el módulo fax de tlaniaPBX desde el árbol del repo, habilita fax
# para 7902 y añade [faxinj-src] a extensions_custom.conf; todo se deshace al salir.
# Uso (root): fax_callerid_injection.sh <ruta-al-árbol-de-tlaniaPBX>
set -u
TREE=$1
MODDIR=/var/www/html/admin/modules/fax
BIN=/var/lib/asterisk/bin
SPOOL=/var/spool/asterisk/tmp
CUSTOM=/etc/asterisk/extensions_custom.conf
W=$(mktemp -d)
# registro de correo de la plataforma: file.mail_log de la capa de plataforma de Tlania si está
# instalada; si no, Debian (rsyslog) escribe mail.log y EL escribe maillog
if [ -r /usr/share/tlania/platform.sh ]; then
    # shellcheck source=/dev/null
    . /usr/share/tlania/platform.sh
    MAILLOG=$(platform_get file.mail_log) || exit 2
else
    MAILLOG=/var/log/maillog; [ -f /etc/debian_version ] && MAILLOG=/var/log/mail.log
fi
MA="runuser -u asterisk -- $BIN/module_admin"
MYSQL_PWD=$(sed -n 's/^[[:space:]]*mysqlrootpwd[[:space:]]*=[[:space:]]*//p' /etc/tlania.conf | head -1); export MYSQL_PWD
sqlq() { mariadb -uroot -N asterisk -e "$1"; }
had_mod=$([ -d $MODDIR ] && echo y)
had_bin=$([ -e $BIN/fax2mail.php ] && echo y)
cp -p $CUSTOM $W/custom.bak
cleanup() {
    cp -p $W/custom.bak $CUSTOM
    if [ -z "$had_mod" ]; then
        $MA uninstall fax >/dev/null 2>&1
        $MA delete fax >/dev/null 2>&1
        rm -rf $MODDIR
        sqlq "DELETE FROM modules WHERE modulename='fax'" 2>/dev/null
    fi
    [ -z "$had_bin" ] && rm -f $BIN/fax2mail.php
    $MA reload >/dev/null 2>&1
    rm -f $SPOOL/faxinj.tif $SPOOL/faxinj_a $SPOOL/faxinj_b
    rm -rf $W
}
trap cleanup EXIT
pass=0; fail=0
check() { if [ "$2" = 0 ]; then echo "PASS: $1"; pass=$((pass+1)); else echo "FAIL: $1 -- $3"; fail=$((fail+1)); fi; }

# 1. módulo fax desde el árbol del repositorio
[ -z "$had_mod" ] && { cp -a "$TREE/fax" $MODDIR; chown -R asterisk:asterisk $MODDIR; restorecon -R $MODDIR 2>/dev/null; }
$MA install fax > $W/install.log 2>&1
check "fax module installed" "$(sqlq "SELECT enabled FROM modules WHERE modulename='fax'" | grep -qx 1 && echo 0 || echo 1)" "$(tail -3 $W/install.log | tr '\n' ' ')"
[ -e $BIN/fax2mail.php ] || { install -o asterisk -g asterisk -m 0755 "$TREE/fax/bin/fax2mail.php" $BIN/fax2mail.php; restorecon $BIN/fax2mail.php 2>/dev/null; }
sqlq "REPLACE INTO fax_users (user, faxenabled, faxemail, faxattachformat) VALUES ('7902','true','root@localhost','pdf')"
$MA reload > $W/reload.log 2>&1
asterisk -rx "dialplan show h@ext-fax" > $W/h.txt
check "ext-fax h: System() gets the caller-id through FILTER()" "$(grep -q 'fax2mail.php' $W/h.txt && grep -q 'FILTER(' $W/h.txt && echo 0 || echo 1)" "$(grep -m1 System $W/h.txt | cut -c1-160)"

# 2. una página de fax real (TIFF G3, 204x196 dpi, 1728 px de ancho)
printf '%%!PS\n/Helvetica findfont 48 scalefont setfont 100 1500 moveto (Tlania fax test) show showpage\n' > $W/page.ps
gs -q -dNOPAUSE -dBATCH -dSAFER -sDEVICE=tiffg3 -r204x196 -g1728x2156 -sOutputFile=$SPOOL/faxinj.tif $W/page.ps
chown asterisk:asterisk $SPOOL/faxinj.tif
check "test page generated" "$([ -s $SPOOL/faxinj.tif ] && echo 0 || echo 1)" ""

# 3. el llamante hostil: sintaxis de shell en el nombre y el número
cat >> $CUSTOM <<'EOF'

[faxinj-src]
exten => s,1,Set(CALLERID(name)=x$(touch /var/spool/asterisk/tmp/faxinj_a)y)
 same => n,Set(CALLERID(num)=`touch /var/spool/asterisk/tmp/faxinj_b`)
 same => n,Set(__FROM_DID=faxinj)
 same => n,Dial(Local/7902@ext-fax/n)
EOF
asterisk -rx "dialplan reload" >/dev/null
L0=$(wc -l < /var/log/asterisk/full); M0=$(wc -l < $MAILLOG)
asterisk -rx "channel originate Local/s@faxinj-src/n application SendFAX $SPOOL/faxinj.tif" >/dev/null
for _ in $(seq 1 90); do
    tail -n +$((L0+1)) /var/log/asterisk/full | grep -q 'fax2mail.php' && break
    sleep 2
done
sleep 5
tail -n +$((L0+1)) /var/log/asterisk/full > $W/full.txt
tail -n +$((M0+1)) $MAILLOG > $W/mail.txt
check "the fax was received (statusstr OK, TIFF present at hangup)" "$(grep -q 'statusstr: OK' $W/full.txt && grep -q 'h@ext-fax:1\] GotoIf(.*"0?failed")' $W/full.txt && echo 0 || echo 1)" "$(grep -m1 -o 'statusstr: [^"]*' $W/full.txt)"
sysline=$(grep -m1 'System(.*fax2mail.php' $W/full.txt)
check "fax2mail.php ran from System()" "$([ -n "$sysline" ] && echo 0 || echo 1)" ""
echo "  System(): $(echo "$sysline" | grep -o -- "--callerid '[^']*'")"
check "the caller-id reached the shell quoted, without \$ or backticks" "$(echo "$sysline" | grep -o -- "--callerid '[^']*'" | grep -q '[$`]' && echo 1 || echo 0)" "$sysline"
check "no command from the caller-id ran (faxinj_a, faxinj_b absent)" "$([ ! -e $SPOOL/faxinj_a ] && [ ! -e $SPOOL/faxinj_b ] && echo 0 || echo 1)" "$(ls $SPOOL/faxinj_* 2>/dev/null)"
check "the fax email was sent to root@localhost" "$(grep -q 'to=<root@localhost>.*status=sent' $W/mail.txt && echo 0 || echo 1)" "$(grep -m2 'to=<' $W/mail.txt | cut -c1-160)"
echo "RESUMEN PASS=$pass FAIL=$fail"
