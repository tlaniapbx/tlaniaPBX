#!/usr/bin/env bash
#
# Deterministic test for the dahdiconfig engine hook (I104):
#  - the package installs it root-owned into /usr/libexec/issabelpbx, the
#    only directory the engine sources hooks from as root;
#  - as root, DAHDIEXEC (an asterisk-writable setting) runs only when it and
#    the directories above it are root-owned and not writable by others;
#  - as root, only /etc/dahdi/system.conf is given to asterisk, with chown -h;
#    /etc/dahdi/modules, modprobe.d/dahdi.conf and wanpipe stay root's;
#  - without the module's settings (module not installed) the hook does
#    nothing; as a normal user DAHDIEXEC still runs as before.
# Root is simulated with unshare -r; chown is a stub that logs its argv.
#
# Usage: bash framework/tests/dahdiconfig_hook_test.sh
# Prints one PASS/FAIL line per assertion; exits 1 when any assertion fails.

here=$(cd "$(dirname "$0")" && pwd)
spec="${IPBX_TEST_SPEC:-$here/../../issabelPBX.spec}"
hook="${IPBX_TEST_HOOK:-$here/../../dahdiconfig/bin/issabelpbx_engine_hook_dahdiconfig}"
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

# --- spec ---------------------------------------------------------------------
grep -qE '^install -m 0755 dahdiconfig/bin/issabelpbx_engine_hook_dahdiconfig %\{buildroot\}%\{_libexecdir\}/issabelpbx/issabelpbx_engine_hook_dahdiconfig$' "$spec" &&
	grep -qxF '%attr(0755,root,root) %{_libexecdir}/issabelpbx/issabelpbx_engine_hook_dahdiconfig' "$spec"
check "spec: hook installed root:root 0755 into %{_libexecdir}/issabelpbx and listed in %files" $?

# --- hook behaviour -------------------------------------------------------------
stub="$tmp/stub"; mkdir -p "$stub"
printf '#!/bin/sh\nprintf "%%s\\n" "chown $*" >>"$STUBLOG"\n' > "$stub/chown"
chmod +x "$stub/chown"
printf '#!/bin/sh\necho "EXEC-RAN $1"\n' > "$tmp/dahdi"
touch "$tmp/system.conf" "$tmp/modules" "$tmp/modprobe.conf"

# Already root (CI containers, a root shell): root cases run as is and the
# normal-user cases drop to nobody, so the scratch tree must be readable.
if [ "$(id -u)" = 0 ]; then
	as_root=""
	as_user="setpriv --reuid=65534 --regid=65534 --clear-groups"
	chmod 0755 "$tmp" "$stub"
else
	as_root="unshare -r"
	as_user=""
fi

# run_hook <as_root:0|1> <command passed to the hook> <shell code> [VAR=value ...]
run_hook() {
	local root=$1 cmd=$2 body=$3
	shift 3
	local code=". \"\$HOOK\" $cmd; $body"
	if [ "$root" = 1 ]; then
		env PATH="$stub:$PATH" STUBLOG="$tmp/chown.log" HOOK="$hook" AMPASTERISKUSER=asterisk AMPASTERISKGROUP=asterisk "$@" $as_root bash -c "$code" 2>&1
	else
		env PATH="$stub:$PATH" STUBLOG="$tmp/chown.log" HOOK="$hook" AMPASTERISKUSER=asterisk AMPASTERISKGROUP=asterisk "$@" $as_user bash -c "$code" 2>&1
	fi
}

# group-writable DAHDIEXEC: root refuses it
chmod 0775 "$tmp/dahdi"
out=$(run_hook 1 stop stop_asterisk_hook_dahdiconfig DAHDIEXEC="$tmp/dahdi")
[[ $out != *EXEC-RAN* ]] && [[ $out == *"not running DAHDIEXEC"* ]]
check "root: group-writable DAHDIEXEC is not run" $? "$out"
# 0755 file but in a world-writable directory chain (/tmp): refused as well
chmod 0755 "$tmp/dahdi"
out=$(run_hook 1 stop stop_asterisk_hook_dahdiconfig DAHDIEXEC="$tmp/dahdi")
[[ $out != *EXEC-RAN* ]]
check "root: DAHDIEXEC under a directory others can write is not run" $? "$out"
# root runs the path the trust check resolved, never DAHDIEXEC itself: a
# symlink asterisk swaps after the check must not change what root runs
printf '#!/bin/sh\necho "SWAPPED-RAN $1"\n' > "$tmp/swapped"; chmod 0755 "$tmp/swapped"
ln -sfn "$tmp/swapped" "$tmp/link"
out=$(run_hook 1 stop "dahdiconfig_trusted_path() { echo \"$tmp/dahdi\"; }; stop_asterisk_hook_dahdiconfig" DAHDIEXEC="$tmp/link")
[[ $out == *"EXEC-RAN stop"* ]] && [[ $out != *SWAPPED-RAN* ]]
check "root: runs the resolved trusted path, not the DAHDIEXEC symlink" $? "$out"
# normal user: runs as before (its own rights)
out=$(run_hook 0 stop stop_asterisk_hook_dahdiconfig DAHDIEXEC="$tmp/dahdi")
[[ $out == *"EXEC-RAN stop"* ]]
check "normal user: DAHDIEXEC stop still runs" $? "$out"
out=$(run_hook 0 start true DAHDIEXEC="$tmp/dahdi")
[[ $out == *"EXEC-RAN start"* ]]
check "normal user: sourcing with 'start' still starts DAHDI" $? "$out"

# chown as root
rm -f "$tmp/chown.log"
out=$(run_hook 1 chown chown_asterisk_hook_dahdiconfig DAHDIEXEC="$tmp/dahdi" DAHDISYSTEMLOC="$tmp/system.conf" DAHDIMODULESLOC="$tmp/modules" DAHDIMODPROBELOC="$tmp/modprobe.conf")
log=$(cat "$tmp/chown.log" 2>/dev/null)
[ "$log" = "chown -h asterisk:asterisk /etc/dahdi/system.conf" ]
check "root chown: only system.conf, with -h (modules/modprobe.d/wanpipe stay root's)" $? "log: $log
  $out"

# module not installed (no DAHDI settings): nothing happens
rm -f "$tmp/chown.log"
out=$(run_hook 1 start 'stop_asterisk_hook_dahdiconfig; chown_asterisk_hook_dahdiconfig' DAHDISYSTEMLOC="$tmp/system.conf")
[ -z "$out" ] && [ ! -e "$tmp/chown.log" ]
check "module not installed (no DAHDIEXEC): start/stop/chown do nothing" $? "out: $out
  log: $(cat "$tmp/chown.log" 2>&1)"

echo
if [ $failures -gt 0 ]; then
	echo "$failures assertion(s) failed"
	exit 1
fi
echo "all assertions passed"
