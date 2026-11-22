#!/bin/bash
# Platform health after the run: no failed systemd unit, no new mandatory-access-control denial since stage 00
# (EL: SELinux enforcing + AVC denials in audit.log; Debian: AppArmor DENIED lines in the kernel journal) and
# system directories still owned by root. Needs only the platform, not Tlania; never passes on missing evidence.
. ./lib.sh
S=$(cat $T45/start 2>/dev/null)
[ -n "$S" ] || { fail "no start mark: run stage 00 first"; summary; exit; }
f=$(systemctl --failed --no-legend --plain 2>/dev/null | awk '{print $1}' | paste -sd' ')
st=$(systemctl is-system-running 2>/dev/null)
check "systemd: 0 failed units, system running" "$([ -z "$f" ] && [ "$st" = running ] && echo 0 || echo 1)" "failed: ${f:-none}; state '${st:-unknown}'"
case $OS in
el)
  m=$(getenforce 2>/dev/null); check "SELinux enforcing" "$([ "$m" = Enforcing ] && echo 0 || echo 1)" "getenforce: '${m:-unavailable}'"
  if [ -r /var/log/audit/audit.log ]; then
    awk -v s="$S" -F'[(:.]' '/type=(AVC|USER_AVC)/ && /denied/ { if ($3+0 >= s) print }' /var/log/audit/audit.log \
      | grep -oE 'scontext=[^ ]+ tcontext=[^ ]+ tclass=[^ ]+' | sed -E 's/:s0(-s0:c0\.c1023)?//g' | sort | uniq -c > $W/mac.txt
    n=$(awk '{n+=$1} END {print n+0}' $W/mac.txt); check "SELinux: 0 new AVC denials since stage 00" "$([ "$n" = 0 ] && echo 0 || echo 1)" "$n denials"
  else fail "SELinux: /var/log/audit/audit.log not readable, AVC denials cannot be counted"; : > $W/mac.txt; fi ;;
debian)
  # S-APPARMOR (D32): stock Debian AppArmor stays as shipped; a denial shows up as apparmor="DENIED" in the kernel log
  if [ "$(cat /sys/module/apparmor/parameters/enabled 2>/dev/null)" = Y ]; then
    if journalctl -k -b -n 1 -q --no-pager >/dev/null 2>&1; then
      journalctl -k --since "@$S" -o cat --no-pager 2>/dev/null | grep 'apparmor="DENIED"' \
        | grep -oE 'profile="[^"]*" name="[^"]*"|operation="[^"]*"' | paste -d' ' - - | sort | uniq -c > $W/mac.txt
      n=$(journalctl -k --since "@$S" -o cat --no-pager 2>/dev/null | grep -c 'apparmor="DENIED"')
      check "AppArmor: 0 new DENIED lines in the kernel journal since stage 00" "$([ "$n" = 0 ] && echo 0 || echo 1)" "$n denials"
    else fail "AppArmor: kernel journal not readable, denials cannot be counted"; : > $W/mac.txt; fi
  else skip "AppArmor: not enabled on this kernel (container?), no denial count possible"; : > $W/mac.txt; fi ;;
esac
cat $W/mac.txt
# System directories must stay owned by root (found once on the real server: /etc owned by asterisk =
# root escalation for the web user)
bad=$(for d in / /etc /usr /usr/bin /usr/sbin /var /var/www /etc/sasl2 /etc/sudoers.d /etc/systemd /etc/apache2 /etc/php; do
  [ -e "$d" ] && [ "$(stat -c %U "$d")" != root ] && echo "$d=$(stat -c %U:%G "$d")"; done)
check "system directories owned by root" "$([ -z "$bad" ] && echo 0 || echo 1)" "$bad"
summary
