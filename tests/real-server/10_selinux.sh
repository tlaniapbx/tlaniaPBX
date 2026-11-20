#!/bin/bash
# Denegaciones AVC desde 00_start, agrupadas por scontext/tcontext/tclass; modo de SELinux.
. ./lib.sh
S=$(cat $T45/start)
awk -v s=$S -F'[(:.]' '/type=(AVC|USER_AVC)/ && /denied/ { if ($3+0 >= s) print }' /var/log/audit/audit.log \
  | grep -oE 'scontext=[^ ]+ tcontext=[^ ]+ tclass=[^ ]+' | sed -E 's/:s0(-s0:c0\.c1023)?//g' | sort | uniq -c > $W/avc.txt
echo "SELinux $(getenforce); new AVC denials: $(awk '{n+=$1} END {print n+0}' $W/avc.txt)"; cat $W/avc.txt
# Los directorios del sistema deben seguir siendo propiedad de root (hallado una vez en el servidor real:
# /etc propiedad de asterisk = escalada a root para el usuario web)
bad=$(for d in / /etc /usr /usr/bin /usr/sbin /var /var/www /etc/sasl2 /etc/sudoers.d /etc/systemd; do
  [ -e "$d" ] && [ "$(stat -c %U "$d")" != root ] && echo "$d=$(stat -c %U:%G "$d")"; done)
echo "System directories owned by root: ${bad:-yes}"
[ -z "$bad" ] || echo "FAIL: system directories not owned by root: $bad"

