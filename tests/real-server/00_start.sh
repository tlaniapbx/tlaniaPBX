#!/bin/bash
# Marks the start of a run (SELinux denial window, recordings to clean) and checks the tools.
. ./lib.sh
date +%s > $T45/start
[ -x $SIPP ] || { echo "ABORT: $SIPP missing (vm.sh builds SIPp 3.7.3 from source)"; exit 2; }
echo "start $(date -d @$(cat $T45/start) '+%F %T'); denied lines in audit.log so far: $(grep -c denied /var/log/audit/audit.log)"
