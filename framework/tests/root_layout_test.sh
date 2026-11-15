#!/usr/bin/env bash
#
# Deterministic test for what root runs from amp_conf/sbin/amportal and
# amp_conf/bin/issabelpbx_engine. AMPBIN (/var/lib/asterisk/bin), AMPWEBROOT
# and /etc/issabelpbx.conf are writable by the asterisk user, so:
#  - amportal runs only the root-owned /usr/libexec/issabelpbx/issabelpbx_engine
#    and runs /usr/libexec/issabelpbx/gen_amp_conf.php as the asterisk user;
#  - the engine runs AMPBIN tools and PHP that includes issabelpbx.conf as the
#    asterisk user (run_as_asterisk), never as root;
#  - issabelPBX.spec installs both scripts root:root under %{_libexecdir}.
# run_as_asterisk is extracted from each script and run against stub runuser,
# su, setsid and id commands that log their argv.
#
# Usage: bash framework/tests/root_layout_test.sh
# Prints one PASS/FAIL line per assertion; exits 1 when any assertion fails.

here=$(cd "$(dirname "$0")" && pwd)
amportal="$here/../amp_conf/sbin/amportal"
engine="$here/../amp_conf/bin/issabelpbx_engine"
spec="$here/../../issabelPBX.spec"
installamp="$here/../install_amp"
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
	sed -n "/^$2() {\$/,/^}\$/p" "$1"
}

# stub commands: id knows asterisk (998), pbx (1500) and root (0)
mkdir -p "$tmp/with_runuser" "$tmp/with_su" "$tmp/no_setsid"
cat >"$tmp/id" <<'EOF'
#!/bin/sh
case "$1" in -u|-g) ;; *) exit 1 ;; esac
case "$2" in
	asterisk) echo 998 ;;
	pbx) echo 1500 ;;
	root|toor) echo 0 ;;
	*) echo "id: $2: no such user" >&2; exit 1 ;;
esac
EOF
printf '#!/bin/sh\nprintf "%%s|" runuser "$@" >>"$STUBLOG"\n' >"$tmp/runuser"
printf '#!/bin/sh\nprintf "%%s|" su "$@" >>"$STUBLOG"\n' >"$tmp/su"
printf '#!/bin/sh\nprintf "%%s|" setsid "$@" >>"$STUBLOG"\n' >"$tmp/setsid"
chmod +x "$tmp/id" "$tmp/runuser" "$tmp/su" "$tmp/setsid"
cp "$tmp/id" "$tmp/runuser" "$tmp/setsid" "$tmp/with_runuser/"
cp "$tmp/id" "$tmp/su" "$tmp/setsid" "$tmp/with_su/"
cp "$tmp/id" "$tmp/runuser" "$tmp/su" "$tmp/no_setsid/"

# --- run_as_asterisk in each script ------------------------------------------
for script in "$amportal" "$engine"; do
	name=$(basename "$script")
	fn="$tmp/raa.$name"
	extract "$script" run_as_asterisk >"$fn"
	[ -s "$fn" ]
	check "$name: run_as_asterisk defined" $?

	# run <PATH dir> <AMPASTERISKUSER or -unset> <command...>: "rc=<n> log=<argv>"
	run() {
		local dir=$1 user=$2
		shift 2
		(
			export STUBLOG="$tmp/log"
			: >"$STUBLOG"
			. "$fn"
			if [ "$user" = -unset ]; then unset AMPASTERISKUSER; else AMPASTERISKUSER=$user; fi
			PATH="$tmp/$dir" run_as_asterisk "$@" 2>"$tmp/err"
			echo "rc=$? log=$(cat "$STUBLOG")"
		)
	}
	got=$(run with_runuser -unset /usr/libexec/issabelpbx/gen_amp_conf.php)
	[ "$got" = "rc=0 log=setsid|-w|runuser|-u|asterisk|--|/usr/libexec/issabelpbx/gen_amp_conf.php|" ]
	check "$name: default user asterisk through setsid -w runuser" $? "got: $got"
	got=$(run with_runuser -unset /var/lib/asterisk/bin/module_admin reload "a b")
	[ "$got" = "rc=0 log=setsid|-w|runuser|-u|asterisk|--|/var/lib/asterisk/bin/module_admin|reload|a b|" ]
	check "$name: arguments kept literally" $? "got: $got"
	if [ ! -e /etc/amportal.conf ]; then
		# AMPASTERISKUSER comes from settings: another account is refused
		got=$(run with_runuser pbx /var/lib/asterisk/bin/module_admin reload)
		[ "$got" = "rc=126 log=" ]
		check "$name: an AMPASTERISKUSER other than asterisk is refused without /etc/amportal.conf" $? "got: $got"
	fi
	got=$(run with_su -unset /usr/libexec/issabelpbx/gen_amp_conf.php x)
	[ "$got" = "rc=0 log=setsid|-w|su|-s|/bin/sh|-c|exec \"\$0\" \"\$@\"|asterisk|/usr/libexec/issabelpbx/gen_amp_conf.php|x|" ]
	check "$name: setsid -w su -s /bin/sh when runuser is missing" $? "got: $got"
	# without setsid the command would keep root's terminal: refused
	got=$(run no_setsid -unset /usr/libexec/issabelpbx/gen_amp_conf.php)
	[ "$got" = "rc=126 log=" ] && [ -s "$tmp/err" ]
	check "$name: refuses to run without setsid (root's terminal), runs nothing" $? "got: $got"
	for bad in root toor 'x;touch y' nosuchuser '-r'; do
		got=$(run with_runuser "$bad" /bin/true)
		[ "$got" = "rc=126 log=" ] && [ -s "$tmp/err" ]
		check "$name: refuses user '$bad' (uid 0, unknown or not a name), runs nothing" $? "got: $got"
	done
done

# the two copies must not drift apart
diff <(extract "$amportal" run_as_asterisk) <(extract "$engine" run_as_asterisk) >/dev/null
check "run_as_asterisk is identical in amportal and issabelpbx_engine" $?

# --- amportal runs only the /usr/libexec copies ------------------------------
# every line that names issabelpbx_engine or gen_amp_conf.php outside comments
lines=$(grep -v '^[[:space:]]*#' "$amportal" | grep -E 'issabelpbx_engine|gen_amp_conf')
! printf '%s\n' "$lines" | grep -qE 'AMPBIN|ASTVARLIBDIR|/var/lib/asterisk'
check "amportal: no issabelpbx_engine/gen_amp_conf path from AMPBIN" $? "$lines"
! grep -q 'gen_amp_conf_dir' "$amportal"
check "amportal: AMPBIN lookup for gen_amp_conf.php removed" $?
grep -qx 'IPBX_LIBEXEC=/usr/libexec/issabelpbx' "$amportal"
check "amportal: IPBX_LIBEXEC is the fixed /usr/libexec/issabelpbx" $?
grep -qE '^[[:space:]]*if ! load_amp_conf_settings run_as_asterisk "\$IPBX_LIBEXEC/gen_amp_conf.php"; then$' "$amportal"
check "amportal: gen_amp_conf.php runs through run_as_asterisk" $?
grep -qE '^[[:space:]]*"\$IPBX_LIBEXEC/issabelpbx_engine" "\$@"$' "$amportal"
check "amportal: runs \$IPBX_LIBEXEC/issabelpbx_engine" $?

# missing engine: clear error, exit != 0, nothing else run
tailfn=$(sed -n '/^# run the root-owned engine$/,$p' "$amportal")
[ -n "$tailfn" ]
check "amportal: engine call block found" $?
got=$(
	exec 2>&1
	IPBX_LIBEXEC="$tmp/nolibexec"
	echotr() { printf '%s' "$1"; }
	eval "$tailfn"
)
rc=$?
[ $rc -ne 0 ] && [[ $got == *"$tmp/nolibexec/issabelpbx_engine"* ]]
check "amportal: missing engine -> error naming the path, exit != 0" $? "rc=$rc got: $got"
mkdir -p "$tmp/libexec"
printf '#!/bin/sh\necho "engine $*"\n' >"$tmp/libexec/issabelpbx_engine"
chmod +x "$tmp/libexec/issabelpbx_engine"
got=$(
	exec 2>&1
	IPBX_LIBEXEC="$tmp/libexec"
	set -- restart now
	echotr() { printf '%s' "$1"; }
	eval "$tailfn"
)
[ "$got" = "engine restart now" ]
check "amportal: runs the libexec engine with the arguments" $? "got: $got"

# --- the engine: nothing from AMPBIN or issabelpbx.conf runs as root ---------
code=$(grep -v '^[[:space:]]*#' "$engine")
bad=$(printf '%s\n' "$code" | grep -E '\$\{?AMPBIN\}?/(module_admin|issabelpbx_setting|retrieve_conf)' | grep -v 'run_as_asterisk "\$AMPBIN/')
[ -z "$bad" ]
check "engine: AMPBIN tools run only through run_as_asterisk" $? "$bad"
unlock=$(printf '%s\n' "$code" | sed -n '/^[[:space:]]*unlock|u)$/,/;;$/p')
printf '%s\n' "$unlock" | grep -qE '^[[:space:]]*run_as_asterisk php -r ' && ! printf '%s\n' "$unlock" | grep -q '`'
check "engine: unlock runs php as the asterisk user, output never executed" $? "$unlock"
mysql_line=$(printf '%s\n' "$code" | grep -E '^[[:space:]]*(run_as_asterisk )?mysql ')
[[ $mysql_line =~ ^[[:space:]]*run_as_asterisk\ mysql\ -u\"\$AMPDBUSER\" ]]
check "engine: admin mysql runs as the asterisk user, quoted arguments" $? "$mysql_line"
! printf '%s\n' "$code" | grep -qE 'mv \$AMPBIN/amportal'
check "engine: no longer installs \$AMPBIN/amportal as root's amportal" $?
grep -qE '^[[:space:]]*if ! load_amp_conf_settings run_as_asterisk "\$gen_path/gen_amp_conf.php"; then$' "$engine"
check "engine: gen_amp_conf.php runs through run_as_asterisk" $?
grep -qx 'PIDOF=pidof' "$engine" && ! grep -q 'if \[ -z \$PIDOF \]' "$engine"
check "engine: PIDOF is not taken from settings" $?

# --- issabelPBX.spec installs both scripts root:root in %{_libexecdir} -------
for f in issabelpbx_engine gen_amp_conf.php; do
	grep -qE "^install -m 0755 framework/amp_conf/bin/$f %\{buildroot\}%\{_libexecdir\}/issabelpbx/$f$" "$spec"
	check "spec: %install copies $f to %{_libexecdir}/issabelpbx" $?
	grep -qxF "%attr(0755,root,root) %{_libexecdir}/issabelpbx/$f" "$spec"
	check "spec: %files lists $f as root:root 0755" $?
done
grep -qxF '%dir %attr(0755,root,root) %{_libexecdir}/issabelpbx' "$spec"
check "spec: %files owns %{_libexecdir}/issabelpbx as root:root" $?

# --- install_amp: no root exec of the AMPBIN engine ---------------------------
! grep -qE 'exec\(\$amp_conf\["AMPBIN"\]\."/issabelpbx_engine' "$installamp"
check "install_amp: does not run the AMPBIN copy of issabelpbx_engine" $?

# --- hooks: as root only root-owned, not group/world-writable files load ---
mkdir -p "$tmp/hooks"
printf 'echo LOADED_A\n' >"$tmp/hooks/issabelpbx_engine_hook_a"
printf 'echo LOADED_B\n' >"$tmp/hooks/issabelpbx_engine_hook_b"
chmod 644 "$tmp/hooks/issabelpbx_engine_hook_a"
chmod 666 "$tmp/hooks/issabelpbx_engine_hook_b"
sed -n '/^CURDIR=/,/^done$/p' "$engine" | sed "s#^CURDIR=.*#CURDIR=$tmp/hooks#" >"$tmp/hooks.sh"
if unshare -r true 2>/dev/null; then
	out=$(unshare -r bash "$tmp/hooks.sh" 2>&1)
	[[ $out == *LOADED_A* && $out != *LOADED_B* && $out == *"not loading"*hook_b* ]]
	check "as root: a world-writable hook is not sourced, a protected one is" $? "$out"
else
	echo "SKIP: unshare -r not available for the hook ownership check"
fi

echo
if [ $failures -gt 0 ]; then
	echo "$failures assertion(s) failed"
	exit 1
fi
echo "all assertions passed"
