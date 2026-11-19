#!/bin/bash
# AVC denials since 00_start, grouped by scontext/tcontext/tclass; SELinux mode.
. ./lib.sh
S=$(cat $T45/start)
awk -v s=$S -F'[(:.]' '/type=(AVC|USER_AVC)/ && /denied/ { if ($3+0 >= s) print }' /var/log/audit/audit.log \
  | grep -oE 'scontext=[^ ]+ tcontext=[^ ]+ tclass=[^ ]+' | sed -E 's/:s0(-s0:c0\.c1023)?//g' | sort | uniq -c > $W/avc.txt
echo "SELinux $(getenforce); new AVC denials: $(awk '{n+=$1} END {print n+0}' $W/avc.txt)"; cat $W/avc.txt
