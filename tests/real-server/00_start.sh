#!/bin/bash
# Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
#
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-3.0-or-later
# Marks the start of a run (window of the MAC denial count of stage 10, recordings to clean up) and checks the tools.
# The mark is the epoch in $T45/start; on Debian it is also written to the journal (tag tlania-battery), so the
# window of stage 10 (journalctl --since @mark) can be found next to the denials it counts.
. ./lib.sh
date +%s > "$T45/start"
S=$(cat "$T45/start")
[ -x "$SIPP" ] || { echo "ABORT: $SIPP missing (vm.sh setup builds SIPp 3.7.3 from source)"; exit 2; }
audit_count() { if [ -r /var/log/audit/audit.log ]; then grep -c "$1" /var/log/audit/audit.log; else echo "n/a (no readable audit.log)"; fi; }
case $OS in
el) echo "start $(date -d @"$S" '+%F %T') ($OS); denied lines in audit.log so far: $(audit_count denied)" ;;
debian)
  logger -t tlania-battery "stage 00 start mark $S ($(date -d @"$S" '+%F %T'))" || { echo "ABORT: cannot write the start mark to the journal (logger)"; exit 2; }
  echo "start $(date -d @"$S" '+%F %T') ($OS); start mark written to the journal (journalctl -t tlania-battery)"
  echo "AppArmor DENIED so far: kernel journal of this boot $(journalctl -k -b -o cat --no-pager 2>/dev/null | grep -c 'apparmor="DENIED"'); audit.log $(audit_count 'apparmor="DENIED"')" ;;
esac
echo "Tlania installed: $( (need_tlania) >/dev/null && echo yes || echo 'no (stages 01-06, 09 and 11 will stop with ABORT)')"
