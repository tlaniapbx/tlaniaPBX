#!/bin/bash
# Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
#
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-3.0-or-later
# Platform health after the run: no failed systemd unit, no new mandatory-access-control denial since the
# start mark of stage 00 and system directories still owned by root. Needs only the platform, not Tlania;
# never passes on missing evidence.
#   EL:     SELinux enforcing; AVC/USER_AVC denials in /var/log/audit/audit.log.
#   Debian: AppArmor enabled (D32: stock Debian AppArmor, as shipped); apparmor="DENIED" records in the
#           kernel journal and, when auditd is installed (it then receives the kernel audit records instead
#           of the kernel log), in /var/log/audit/audit.log. Grouped by profile and operation.
. ./lib.sh
S=$(cat "$T45/start" 2>/dev/null)
case $S in ''|*[!0-9]*) fail "no start mark ($T45/start): run stage 00 first"; summary; exit;; esac
echo "window: since $(date -d @"$S" '+%F %T') (stage 00 start mark)"
# audit_since: records of /var/log/audit/audit.log stamped at or after the start mark (msg=audit(EPOCH.ms:serial))
audit_since() { awk -v s="$S" 'match($0, /msg=audit\([0-9]+/) { if (substr($0, RSTART + 10, RLENGTH - 10) + 0 >= s) print }' /var/log/audit/audit.log; }

f=$(systemctl --failed --no-legend --plain 2>/dev/null | awk '{print $1}' | paste -sd' ')
st=$(systemctl is-system-running 2>/dev/null)
echo "systemctl --failed: ${f:-0 units}; is-system-running: ${st:-unknown}"
check "systemd: 0 failed units, system running" "$([ -z "$f" ] && [ "$st" = running ] && echo 0 || echo 1)" "failed: ${f:-none}; state '${st:-unknown}'"
: > "$W/mac.txt"
case $OS in
el)
  m=$(getenforce 2>/dev/null); check "SELinux enforcing" "$([ "$m" = Enforcing ] && echo 0 || echo 1)" "getenforce: '${m:-unavailable}'"
  if [ -r /var/log/audit/audit.log ]; then
    audit_since | grep -E 'type=(AVC|USER_AVC)' | grep denied \
      | grep -oE 'scontext=[^ ]+ tcontext=[^ ]+ tclass=[^ ]+' | sed -E 's/:s0(-s0:c0\.c1023)?//g' | sort | uniq -c > "$W/mac.txt"
    n=$(awk '{n+=$1} END {print n+0}' "$W/mac.txt"); check "SELinux: 0 new AVC denials since stage 00" "$([ "$n" = 0 ] && echo 0 || echo 1)" "$n denials"
  else fail "SELinux: /var/log/audit/audit.log not readable, AVC denials cannot be counted"; fi ;;
debian)
  ctr=$(systemd-detect-virt -c 2>/dev/null); [ "$ctr" = none ] && ctr=""
  if [ "$(cat /sys/module/apparmor/parameters/enabled 2>/dev/null)" = Y ]; then
    pass "AppArmor enabled in the kernel"
    if command -v aa-status >/dev/null; then
      aa-status 2>/dev/null | grep -E '^[0-9]+ (profiles|processes) ' | sed 's/^/  aa-status: /'
    elif [ -r /sys/kernel/security/apparmor/profiles ]; then
      echo "  aa-status not installed; profile modes from securityfs:"
      sed -nE 's/.*\(([a-z]+)\)$/\1/p' /sys/kernel/security/apparmor/profiles | sort | uniq -c | sed 's/^/  /'
    else echo "  aa-status not installed and securityfs not mounted: no profile mode summary"; fi
  elif [ -n "$ctr" ]; then skip "AppArmor: not enabled on the kernel this $ctr container shares, no profile modes"
  else fail "AppArmor not enabled on this kernel (/sys/module/apparmor/parameters/enabled), denials are not enforced"; fi
  # denial sources: the kernel journal (not in a container: it shares the host kernel and gets no kernel
  # log) and the audit log of auditd when it is installed
  src=(); : > "$W/mac_lines"
  if [ -z "$ctr" ] && journalctl -k -b -n 1 -q --no-pager >/dev/null 2>&1; then
    src+=(kernel-journal); journalctl -k --since "@$S" -o cat --no-pager 2>/dev/null | grep 'apparmor="DENIED"' >> "$W/mac_lines"
  fi
  if [ -e /var/log/audit/audit.log ]; then
    if [ -r /var/log/audit/audit.log ]; then src+=(audit.log); audit_since | grep 'apparmor="DENIED"' >> "$W/mac_lines"
    else src+=(audit.log-unreadable); fi
  fi
  if [[ " ${src[*]} " == *" audit.log-unreadable "* ]]; then
    fail "AppArmor: /var/log/audit/audit.log exists but is not readable, denials cannot be counted"
  elif [ ${#src[@]} = 0 ]; then
    if [ -n "$ctr" ]; then skip "AppArmor: no denial source in this $ctr container (no kernel journal, no auditd)"
    else fail "AppArmor: neither the kernel journal nor /var/log/audit/audit.log is readable, denials cannot be counted"; fi
  else
    # profile and operation of each denial (the fields are matched by name, any order, any class)
    awk '{ p = "profile=?"; o = "operation=?"
           if (match($0, / profile="[^"]*"/)) p = substr($0, RSTART + 1, RLENGTH - 1)
           if (match($0, / operation="[^"]*"/)) o = substr($0, RSTART + 1, RLENGTH - 1)
           print p, o }' "$W/mac_lines" | sort | uniq -c > "$W/mac.txt"
    n=$(wc -l < "$W/mac_lines")
    check "AppArmor: 0 new DENIED records since stage 00 (sources: ${src[*]})" "$([ "$n" = 0 ] && echo 0 || echo 1)" "$n denials"
  fi ;;
esac
cat "$W/mac.txt"
# System directories must stay owned by root (found once on the real server: /etc owned by asterisk =
# root escalation for the web user)
bad=$(for d in / /etc /usr /usr/bin /usr/sbin /var /var/www /etc/sasl2 /etc/sudoers.d /etc/systemd /etc/apache2 /etc/php; do
  [ -e "$d" ] && [ "$(stat -c %U "$d")" != root ] && echo "$d=$(stat -c %U:%G "$d")"; done)
check "system directories owned by root" "$([ -z "$bad" ] && echo 0 || echo 1)" "$bad"
summary
