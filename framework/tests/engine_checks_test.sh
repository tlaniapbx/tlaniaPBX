#!/bin/bash
# issabelpbx_engine checks found by ShellCheck (2026-11-17):
#  - check_asterisk(): `pid_length == "0" -a != ""` could never be true, so a
#    failed start was never reported; pidof prints nothing when not running.
#  - cd "$progdir"/"$sv_pwd" quoted with || exit; module_admin args and the
#    extensions* glob quoted.
# Usage: bash framework/tests/engine_checks_test.sh
fails=0
check() { if [ "$2" = 0 ]; then echo "PASS: $1"; else echo "FAIL: $1${3:+ — $3}"; fails=$((fails+1)); fi; }
ENGINE="${ENGINE:-$(cd "$(dirname "$0")/../amp_conf/bin" && pwd)/issabelpbx_engine}"
tmp=$(mktemp -d "${TMPDIR:-/tmp}/engine_checks.XXXXXX"); trap 'rm -rf "$tmp"' EXIT
fn=$(sed -n '/^check_asterisk() {$/,/^}$/p' "$ENGINE")
[ -n "$fn" ]; check "check_asterisk() found" $?
mkdir -p "$tmp/bin"
printf '#!/bin/sh\nexit 1\n' > "$tmp/bin/pidof"           # asterisk not running: no output
printf '#!/bin/sh\necho "killall $*" >> "%s/killall.log"\n' "$tmp" > "$tmp/bin/killall"
chmod +x "$tmp/bin/pidof" "$tmp/bin/killall"
out=$(PATH="$tmp/bin:$PATH" PIDOF="$tmp/bin/pidof" ASTLOGDIR=/var/log/asterisk bash -c "$fn"'
check_asterisk; echo "AFTER-CHECK"' 2>&1)
[[ $out == *"Asterisk could not start!"* && $out != *"AFTER-CHECK"* ]]
check "check_asterisk reports a failed start (pidof prints nothing)" $? "$out"
printf '#!/bin/sh\necho 4242\n' > "$tmp/bin/pidof"
out=$(PATH="$tmp/bin:$PATH" PIDOF="$tmp/bin/pidof" bash -c "$fn"'
check_asterisk; echo "AFTER-CHECK"' 2>&1)
[[ $out == *"AFTER-CHECK"* && $out != *"could not start"* ]]
check "check_asterisk stays quiet when asterisk runs" $? "$out"
grep -q 'cd "\$progdir" || exit 1' "$ENGINE" && grep -q 'cd "\$sv_pwd" || exit 1' "$ENGINE"
check "cd to progdir/sv_pwd quoted with || exit" $?
grep -q 'module_admin" "\$3" \${4:+"\$4"}' "$ENGINE" && grep -q 'for i in "\$ASTETCDIR"/extensions\*' "$ENGINE"
check "module_admin args and extensions* glob quoted" $?
[ "$fails" = 0 ] && echo "ALL PASS" || echo "FAILED: $fails"
exit $([ "$fails" = 0 ] && echo 0 || echo 1)
