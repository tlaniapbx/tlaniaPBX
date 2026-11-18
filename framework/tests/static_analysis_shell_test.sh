#!/usr/bin/env bash
#
# Regression test for the ShellCheck findings fixed in shipped shell scripts:
#  - dahdiconfig/bin/issabelpbx_engine_hook_dahdiconfig: "[ -f $DAHDIEXEC ]"
#    with an empty or unset DAHDIEXEC is "[ -f ]", which is true, so the hook
#    ran "$DAHDIEXEC stop", i.e. a command literally named "stop" (SC2086);
#    the chown hook likewise chowned files whose *_LOC setting was empty, and
#    wanrouter output went to a "wanrouter_tmp" file in the current directory.
#  - framework/start_asterisk: check_asterisk() tested pidof output length
#    == "0", which never happens (no asterisk = empty output), so a failed
#    start was always reported as "Asterisk Started".
#  - tests/sipp/mission_scenarios.sh: cd without "|| exit" (SC2164).
# Functions are run against stub commands that log their argv.
#
# Usage: bash framework/tests/static_analysis_shell_test.sh [repo-root]
# Prints one PASS/FAIL line per assertion; exits 1 when any assertion fails.

here=$(cd "$(dirname "$0")" && pwd)
root=${1:-$here/../..}
hook="$root/dahdiconfig/bin/issabelpbx_engine_hook_dahdiconfig"
startast="$root/framework/start_asterisk"
sipp="$root/tests/sipp/mission_scenarios.sh"
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT

failures=0
check() { # name, condition result (0 = ok), detail
	if [ "$2" -eq 0 ]; then
		echo "PASS: $1"
	else
		echo "FAIL: $1"
		[ -n "$3" ] && echo "  $3"
		failures=$((failures + 1))
	fi
}

extract() { # script, function name
	sed -n "/^$2() {\$/,/^}\$/p;/^function $2() {\$/,/^}\$/p" "$1"
}

# stub commands log their name and argv to $tmp/log
mkdir -p "$tmp/bin" "$tmp/cwd"
for c in start stop chown which killall pidof sleep wanrouter dahdi; do
	cat >"$tmp/bin/$c" <<EOF
#!/bin/sh
echo "$c \$*" >>"$tmp/log"
case "$c" in which) [ "\$1" = wanrouter ] && [ -n "\$STUB_WANROUTER" ] && { echo "$tmp/bin/wanrouter"; exit 0; }; exit 1;; esac
case "$c" in wanrouter) echo "wanrouter output"; exit 0;; esac
exit 0
EOF
	chmod +x "$tmp/bin/$c"
done

run_hook() { # function, env assignments...
	local fn=$1; shift
	: >"$tmp/log"
	(cd "$tmp/cwd" && env -i PATH="$tmp/bin:/usr/bin:/bin" "$@" \
		bash -c "$(extract "$hook" dahdiconfig_enabled)
$(extract "$hook" dahdiconfig_trusted_path)
$(extract "$hook" dahdiconfig_run_exec)
$(extract "$hook" dahdiconfig_start_it_up)
$(extract "$hook" "$fn")
$fn" >"$tmp/out" 2>&1)
}

# 1. empty DAHDIEXEC must not run a command named "stop" / "start"
run_hook stop_asterisk_hook_dahdiconfig DAHDIEXEC=
grep -q '^stop' "$tmp/log"
check "dahdi hook: empty DAHDIEXEC does not run 'stop'" $((! $?)) "$(cat "$tmp/log")"
run_hook dahdiconfig_start_it_up DAHDIEXEC=
grep -q '^start' "$tmp/log"
check "dahdi hook: empty DAHDIEXEC does not run 'start'" $((! $?)) "$(cat "$tmp/log")"

# 2. a real DAHDIEXEC still runs
run_hook stop_asterisk_hook_dahdiconfig DAHDIEXEC="$tmp/bin/dahdi"
grep -qx 'dahdi stop' "$tmp/log"
check "dahdi hook: DAHDIEXEC set runs '\$DAHDIEXEC stop'" $? "$(cat "$tmp/log")"

# 3. empty *_LOC settings do not chown anything
run_hook chown_asterisk_hook_dahdiconfig DAHDISYSTEMLOC= DAHDIMODPROBELOC= DAHDIMODULESLOC= \
	AMPASTERISKUSER=asterisk AMPASTERISKGROUP=asterisk
grep -q '^chown' "$tmp/log"
check "dahdi hook: empty *_LOC settings chown nothing" $((! $?)) "$(cat "$tmp/log")"
touch "$tmp/system.conf"
# (DAHDIEXEC set: the module is installed; -h: a link itself, not its target)
run_hook chown_asterisk_hook_dahdiconfig DAHDISYSTEMLOC="$tmp/system.conf" DAHDIEXEC="$tmp/bin/dahdi" \
	AMPASTERISKUSER=asterisk AMPASTERISKGROUP=asterisk
grep -qx 'chown -h asterisk:asterisk /etc/dahdi/system.conf' "$tmp/log"
check "dahdi hook: existing DAHDISYSTEMLOC is still chowned" $? "$(cat "$tmp/log")"

# 4. wanrouter output is captured without a temp file in the current
# directory, so it works from an unwritable cwd (amportal runs from anywhere)
chmod 555 "$tmp/cwd"
run_hook dahdiconfig_start_it_up STUB_WANROUTER=1 DAHDIEXEC="$tmp/bin/dahdi"
chmod 755 "$tmp/cwd"
grep -qx 'wanrouter start' "$tmp/log" && grep -qx 'wanrouter output' "$tmp/out"
check "dahdi hook: wanrouter start works from an unwritable cwd" $? "$(cat "$tmp/log" "$tmp/out")"

# 5. start_asterisk check_asterisk reports a failed start (pidof prints nothing)
: >"$tmp/log"
out=$(env -i PATH="$tmp/bin:/usr/bin:/bin" bash -c "$(extract "$startast" asterisk_running)
$(extract "$startast" check_asterisk)
check_asterisk; echo CONTINUED" 2>&1)
case "$out" in *"Asterisk could not start!"*) r=0 ;; *) r=1 ;; esac
check "start_asterisk: check_asterisk detects asterisk not running" $r "$out"

# 6. ...and stays quiet while asterisk runs
printf '#!/bin/sh\necho 1234\n' >"$tmp/bin/pidof"
out=$(env -i PATH="$tmp/bin:/usr/bin:/bin" bash -c "$(extract "$startast" asterisk_running)
$(extract "$startast" check_asterisk)
check_asterisk; echo CONTINUED" 2>&1)
[ "$out" = "CONTINUED" ]
check "start_asterisk: check_asterisk passes while asterisk runs" $? "$out"

# 7. no bare cd in the SIPp mission script
grep -nE '^[[:space:]]*cd [^|]*$' "$sipp" >"$tmp/cd" 2>/dev/null
check "mission_scenarios.sh: every cd is guarded" $(( $(wc -l <"$tmp/cd") > 0 )) "$(cat "$tmp/cd")"

for f in "$hook" "$startast" "$sipp"; do
	bash -n "$f"
	check "bash -n ${f#"$root"/}" $?
done

[ "$failures" -eq 0 ] || exit 1
exit 0
