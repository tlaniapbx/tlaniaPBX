#!/bin/bash
# Marks the start of a run (window of the MAC denial count of stage 10, recordings to clean up) and checks the tools.
. ./lib.sh
date +%s > $T45/start
[ -x $SIPP ] || { echo "ABORT: $SIPP missing (vm.sh setup builds SIPp 3.7.3 from source)"; exit 2; }
case $OS in
el) echo "start $(date -d @"$(cat $T45/start)" '+%F %T') ($OS); denied lines in audit.log so far: $(grep -c denied /var/log/audit/audit.log)" ;;
debian) echo "start $(date -d @"$(cat $T45/start)" '+%F %T') ($OS); AppArmor DENIED lines in the kernel journal of this boot: $(journalctl -k -b -o cat --no-pager 2>/dev/null | grep -c 'apparmor="DENIED"')" ;;
esac
echo "Tlania installed: $( (need_tlania) >/dev/null && echo yes || echo 'no (stages 01-06, 09 and 11 will stop with ABORT)')"
