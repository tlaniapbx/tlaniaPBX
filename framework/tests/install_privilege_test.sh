#!/usr/bin/env bash
#
# Deterministic test for the root/asterisk boundary at install time and in
# issabelpbx_engine's chown_asterisk:
#  - install_amp (root, RPM %post) runs module_admin, issabelpbx_setting,
#    retrieve_conf and touch only through install_run_as_user (setsid -w
#    runuser), runs the root-owned /usr/libexec engine instead of
#    AMPSBIN/amportal, and loads its classes from the source tree;
#  - module_admin setPerms runs the /usr/libexec engine, only as root;
#  - chown_asterisk only changes paths whose real path is inside the
#    IssabelPBX directories, refuses owner names that are not names, and
#    remove_dangling_links runs find -L as the asterisk user.
# chown_asterisk runs against stub chown/chmod/find/readlink/php commands
# that log their argv (nothing on the host changes).
#
# Usage: bash framework/tests/install_privilege_test.sh
# Prints one PASS/FAIL line per assertion; exits 1 when any assertion fails.

here=$(cd "$(dirname "$0")" && pwd)
engine="$here/../amp_conf/bin/issabelpbx_engine"
installamp="$here/../install_amp"
lib="$here/../libissabelpbx.install.php"
module_admin="$here/../amp_conf/bin/module_admin"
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

# PHP code of install_amp without comment-only lines
code=$(grep -vE '^[[:space:]]*(//|\*|/\*)' "$installamp")

# --- install_amp: AMPBIN tools only as the asterisk user ---------------------
bad=$(printf '%s\n' "$code" | grep -E '(exec|system|passthru)\(' | grep -E 'module_admin|issabelpbx_setting|retrieve_conf')
# the libexec engine's "admin issabelpbx_setting" subcommand drops by itself
bad=$(printf '%s\n' "$bad" | grep -v 'ipbx_libexec."/issabelpbx_engine")." admin issabelpbx_setting' | sed '/^$/d')
[ -z "$bad" ]
check "install_amp: no exec/system/passthru of module_admin, issabelpbx_setting or retrieve_conf as root" $? "$bad"
for tool in module_admin issabelpbx_setting retrieve_conf; do
	# install_step = install_run_as_user plus the exit status check
	# (issabelpbx_setting AMPMGRPASS: install_set_manager_password, the
	# library's install_step_stdin with the password on stdin)
	printf '%s\n' "$code" | grep -qE "install_(run_as_user|step)\(.*AMPBIN.*/$tool|install_set_manager_password\(.*AMPBIN"
	check "install_amp: $tool runs through install_run_as_user/install_step" $?
done
n=$(printf '%s\n' "$code" | grep -cE "install_(run_as_user|step)\(array\(\\\$amp_conf\['AMPBIN'\]\.\"/module_admin\"")
[ "$n" -eq 5 ]
check "install_amp: all 5 module_admin calls (install, checkdepends, -f install x2, -f enable) drop" $? "found $n"
! printf '%s\n' "$code" | grep -qE 'sudo -u \$(runas_uid|asteriskuser)'
check "install_amp: no sudo -u string commands with settings in them" $?
! printf '%s\n' "$code" | grep -qE 'AMPSBIN"\]\."/amportal (chown|a r)'
check "install_amp: never runs AMPSBIN/amportal (path from amportal.conf) as root" $?
n=$(printf '%s\n' "$code" | grep -c 'install_engine_chown();')
[ "$n" -ge 4 ]
check "install_amp: ownership fixed by the libexec engine (install_engine_chown)" $? "found $n"
printf '%s\n' "$code" | grep -qE "exec\(escapeshellarg\(IPBX_LIBEXEC\.'/issabelpbx_engine'\)\.' chown 2>&1'"
check "install_amp: install_engine_chown runs IPBX_LIBEXEC/issabelpbx_engine chown" $?
grep -qF 'define("IPBX_LIBEXEC",  "/usr/libexec/issabelpbx");' "$installamp"
check "install_amp: IPBX_LIBEXEC is the fixed /usr/libexec/issabelpbx" $?
! printf '%s\n' "$code" | grep -qE 'exec\("chmod 755 '
check "install_amp: no shell chmod with AMPBIN/AMPSBIN paths" $?
printf '%s\n' "$code" | grep -qF "install_run_as_user(array('touch', '--', \$target)"
check "install_amp: missing #include files touched as the asterisk user, target as an argument" $?
# install_modules: module_admin install runs after the copy and the chown
im=$(sed -n '/^function install_modules() {$/,/^}$/p' "$installamp")
c=$(printf '%s\n' "$im" | grep -n 'recursive_copy(' | head -1 | cut -d: -f1)
o=$(printf '%s\n' "$im" | grep -n 'install_engine_chown();' | head -1 | cut -d: -f1)
i=$(printf '%s\n' "$im" | grep -n '"/module_admin", .install.' | head -1 | cut -d: -f1)
[ -n "$c" ] && [ -n "$o" ] && [ -n "$i" ] && [ "$c" -lt "$o" ] && [ "$o" -lt "$i" ]
check "install_modules: copy (as asterisk), engine chown, then module_admin install as asterisk" $? "copy=$c chown=$o install=$i"
! printf '%s\n' "$im" | grep -qE '(^|[^a-z_])(chown|chgrp)\('
check "install_modules: root does not chown the module directory (created as asterisk)" $?

# --- libissabelpbx.install.php: classes from the source tree -----------------
libcode=$(grep -vE '^[[:space:]]*(//|\*|/\*)' "$lib")
! printf '%s\n' "$libcode" | grep -qE "(include|require)(_once)? ?\(\\\$amp_conf\[.AMPWEBROOT.\]"
check "lib: install never includes PHP from AMPWEBROOT" $?
printf '%s\n' "$libcode" | grep -qF "include_once (__DIR__.'/amp_conf/htdocs/admin/libraries/issabelpbx_conf.class.php');"
check "lib: issabelpbx_conf.class.php from the root-owned source tree" $?

# --- install_as_user_command -------------------------------------------------
if command -v php >/dev/null 2>&1; then
	got=$(php -r 'function out($t) {} require $argv[1]; echo install_as_user_command("asterisk", array("/var/lib/asterisk/bin/module_admin", "install", "a b;id"));' "$lib")
	want="setsid -w runuser -u 'asterisk' -- '/var/lib/asterisk/bin/module_admin' 'install' 'a b;id'"
	[ "$got" = "$want" ]
	check "lib: install_as_user_command = setsid -w runuser -u user -- quoted argv" $? "got:  $got
  want: $want"
	# the command really runs the argv literally (sh parses it back)
	cmd=$(php -r 'function out($t) {} require $argv[1]; echo install_as_user_command("asterisk", array("printf", "[%s]", "a b;id", "x'"'"'y", "\$HOME"));' "$lib")
	cmd=${cmd#'setsid -w runuser -u '\''asterisk'\'' -- '}
	got=$(sh -c "$cmd")
	[ "$got" = "[a b;id][x'y][\$HOME]" ]
	check "lib: install_as_user_command arguments reach the command literally" $? "got: $got"
	for bad in root\;id '-r' 'a b' ''; do
		got=$(php -r 'function out($t) {} require $argv[1]; var_export(install_as_user_command($argv[2], array("/bin/true")));' "$lib" "$bad")
		[ "$got" = false ]
		check "lib: install_as_user_command refuses user '$bad'" $? "got: $got"
	done
	got=$(php -r 'function out($t) { echo "out: $t\n"; } require $argv[1]; $runas_uid = "root"; echo "rc=".install_run_as_user(array("/bin/echo", "RAN"));' "$lib")
	[[ $got == *"rc=126"* && $got != *RAN* ]]
	check "lib: install_run_as_user refuses uid 0, runs nothing (126)" $? "got: $got"
else
	echo "SKIP: php not available for install_as_user_command"
fi

# --- module_admin setPerms ---------------------------------------------------
sp=$(sed -n '/^function setPerms() {$/,/^}$/p' "$module_admin" | grep -vE '^[[:space:]]*//')
printf '%s\n' "$sp" | grep -qF "system('/usr/libexec/issabelpbx/issabelpbx_engine chown');" &&
	! printf '%s\n' "$sp" | grep -q 'AMPBIN' &&
	printf '%s\n' "$sp" | grep -qF 'if (posix_geteuid() === 0) {'
check "module_admin: setPerms runs the /usr/libexec engine chown, only as root" $? "$sp"

# --- chown_asterisk / remove_dangling_links with stubs -----------------------
fns="$tmp/fns.sh"
for f in ipbx_owned_path ipbx_owner_name_ok ipbx_cd_real ipbx_chown_r ipbx_chmod_r ipbx_chown_h chown_asterisk remove_dangling_links; do
	extract "$engine" "$f" >>"$fns"
done
grep -q '^chown_asterisk() {$' "$fns" && grep -q '^ipbx_owned_path() {$' "$fns"
check "engine: chown_asterisk and ipbx_owned_path defined" $?

mkdir -p "$tmp/bin"
for c in chown chmod find mv mkdir; do
	printf '#!/bin/sh\nprintf "%%s|" %s "$@" >>"$STUBLOG"\necho >>"$STUBLOG"\n' "$c" >"$tmp/bin/$c"
done
# readlink -f: path from $READLINK_MAP ("from to" lines), else the path
# without trailing slashes
cat >"$tmp/bin/readlink" <<'EOF'
#!/bin/bash
p=${!#}
if [ -n "$READLINK_MAP" ]; then
	while read -r from to; do
		[ "$from" = "$p" ] && { echo "$to"; exit 0; }
	done <"$READLINK_MAP"
fi
while [ "${#p}" -gt 1 ] && [ "${p%/}" != "$p" ]; do p=${p%/}; done
echo "$p"
EOF
printf '#!/bin/sh\necho /var/lib/php/session\n' >"$tmp/bin/php"
chmod +x "$tmp/bin/"*

# run_chown <settings...>: run chown_asterisk with the default settings
# overridden by NAME=value arguments; prints the stub log
run_engine() { # function, settings...
	local fn=$1
	shift
	(
		export STUBLOG="$tmp/log" READLINK_MAP="$tmp/map"
		: >"$STUBLOG"
		. "$fns"
		run_as_asterisk() { printf '%s|' run_as_asterisk "$@" >>"$STUBLOG"; echo >>"$STUBLOG"; }
		# the paths do not exist here: log the directory entered
		ipbx_cd_real() { printf 'cd|%s|' "$1" >>"$STUBLOG"; }
		call_hook() { return 1; }
		AMPASTERISKUSER=asterisk AMPASTERISKGROUP=asterisk
		AMPASTERISKWEBUSER=asterisk AMPASTERISKWEBGROUP=asterisk
		AMPDEVUSER=asterisk AMPDEVGROUP=asterisk
		ISSABELPBX_CONF=/etc/issabelpbx.conf
		ASTRUNDIR=/var/run/asterisk ASTETCDIR=/etc/asterisk ASTVARLIBDIR=/var/lib/asterisk
		ASTDATADIR=/var/lib/asterisk ASTLOGDIR=/var/log/asterisk ASTSPOOLDIR=/var/spool/asterisk/
		AMPWEBROOT=/var/www/html AMPBIN=/var/lib/asterisk/bin ASTAGIDIR=/var/lib/asterisk/agi-bin
		IPBXDBUGFILE= IPBX_LOG_FILE= MOHDIR=mohmp3
		local kv
		for kv in "$@"; do
			printf -v "${kv%%=*}" '%s' "${kv#*=}"
		done
		PATH="$tmp/bin:$PATH" "$fn" >/dev/null 2>"$tmp/err"
		echo "rc=$?"
		# "cd|DIR|chown|-R|-P|--|OWNER|.|" (chown -R run inside DIR) is
		# shown as "chown|-R|-P|--|OWNER|DIR|"
		sed 's#^cd|\([^|]*\)|\(chown|-R|-P|--|[^|]*|\)\.|$#\2\1|#' "$STUBLOG"
	)
}
: >"$tmp/map"

got=$(run_engine chown_asterisk)
for want in \
	'chown|-R|-P|--|asterisk:asterisk|/var/run/asterisk|' \
	'chown|-R|-P|--|asterisk:asterisk|/etc/asterisk|' \
	'run_as_asterisk|chmod|-R|--|g+w|/etc/asterisk|' \
	'chown|-R|-P|--|asterisk:asterisk|/var/lib/asterisk|' \
	'chown|-R|-P|--|asterisk:asterisk|/var/log/asterisk|' \
	'chown|-R|-P|--|asterisk:asterisk|/var/spool/asterisk|' \
	'chown|-R|-P|--|asterisk:asterisk|/var/www/html/admin|' \
	'chown|-R|-P|--|asterisk:asterisk|/var/lib/asterisk/bin|' \
	'chown|-R|-P|--|asterisk:asterisk|/var/lib/asterisk/agi-bin|' \
	'chown|-R|-P|--|asterisk:asterisk|/var/lib/php/session|' \
	'chown|-h|--|asterisk:asterisk|/var/www/html|' \
	'chown|-h|--|asterisk:asterisk|/etc/amportal.conf|' \
	'run_as_asterisk|find|/var/lib/asterisk/agi-bin/|-maxdepth|1|-type|f|-exec|chmod|u+x|{}|+|' \
	'run_as_asterisk|chmod|u+x|/var/lib/asterisk/mohmp3|'; do
	printf '%s\n' "$got" | grep -qxF -- "$want"
	check "chown_asterisk defaults: $want" $? "$got"
done
[[ $got == rc=0* ]]
check "chown_asterisk defaults: returns 0" $? "$got"

# hostile settings: nothing outside the IssabelPBX directories changes
printf '%s\n' '/var/www/html/admin /etc' '/var/lib/asterisk/agi-bin /usr/bin' >"$tmp/map"
got=$(run_engine chown_asterisk ASTETCDIR=/etc AMPWEBROOT=/ ASTVARLIBDIR=/var ASTDATADIR=/usr \
	ASTLOGDIR=/var/log ASTSPOOLDIR=/var/spool/../.. AMPBIN=/usr/bin ASTRUNDIR=/run \
	IPBXDBUGFILE=/etc/passwd MOHDIR=../../../etc/shadow)
outside=$(printf '%s\n' "$got" | grep -E '^(chown|chmod)\|' | grep -vE '\|(/etc/amportal\.conf|/etc/issabelpbx\.conf|/var/lib/php/session|/dev/[A-Za-z0-9]+)\|$')
[ -z "$outside" ]
check "chown_asterisk: ASTETCDIR=/etc, AMPWEBROOT=/, /var, /usr, symlinked admin -> /etc: no chown/chmod as root" $? "$outside"
grep -q "outside the IssabelPBX directories" "$tmp/err"
check "chown_asterisk: refused paths are reported on stderr" $?
: >"$tmp/map"
got=$(run_engine chown_asterisk AMPWEBROOT=/var/www)
! printf '%s\n' "$got" | grep -qE '\|/var/www\|$'
check "chown_asterisk: AMPWEBROOT=/var/www itself is not handed over" $? "$got"

for bad in 'asterisk /etc' 'x:y' '-R' '' '../root'; do
	got=$(run_engine chown_asterisk "AMPASTERISKGROUP=$bad")
	[ "$got" = "rc=1" ]
	check "chown_asterisk: owner '$bad' refused before any chown" $? "$got"
done

got=$(run_engine remove_dangling_links)
! printf '%s\n' "$got" | grep -q '^find|'
check "remove_dangling_links: find never runs as root" $? "$got"
printf '%s\n' "$got" | grep -qxF 'run_as_asterisk|find|-L|/etc/asterisk|-type|l|-delete|' &&
	printf '%s\n' "$got" | grep -qxF 'run_as_asterisk|find|-L|/var/www/html|-type|l|-delete|'
check "remove_dangling_links: find -L ... -delete as the asterisk user" $? "$got"

# --- chown -R on the real tree: a middle directory swapped for a symlink ----
# (ipbx_owned_path resolved the path before the swap) is never walked
sw="$tmp/swap"
mkdir -p "$sw/tree/mid/leaf/sub" "$sw/outside/leaf/sub" "$sw/bin"
printf '#!/bin/sh\nfor a; do :; done\nprintf "%%s %%s\\n" "$*" "$(readlink -f -- "$a")" >>"$STUBLOG"\n' >"$sw/bin/chown"
chmod +x "$sw/bin/chown"
swap_run() { # resolved path
	(
		export STUBLOG="$sw/log"
		: >"$STUBLOG"
		eval "$(extract "$engine" ipbx_cd_real)"
		eval "$(extract "$engine" ipbx_chown_r)"
		ipbx_owned_path() { printf '%s\n' "$1"; }
		PATH="$sw/bin:$PATH" ipbx_chown_r asterisk:asterisk "$1" 2>"$sw/err"
		echo "rc=$?"
		cat "$STUBLOG"
	)
}
got=$(swap_run "$sw/tree/mid/leaf")
[ "$got" = "rc=0
-R -P -- asterisk:asterisk . $sw/tree/mid/leaf" ]
check "ipbx_chown_r: a normal tree is walked from inside it (chown -R -P .)" $? "$got"
mv "$sw/tree/mid" "$sw/tree/mid.real" && ln -s "$sw/outside" "$sw/tree/mid"
got=$(swap_run "$sw/tree/mid/leaf")
[[ $got == rc=1 ]] && grep -q "not a directory, or not that one any more" "$sw/err"
check "ipbx_chown_r: middle directory swapped for a symlink after the check: nothing changed" $? "$got / $(cat "$sw/err")"
got=$(swap_run "$sw/tree/mid.real/leaf/missing")
[[ $got == rc=1 ]]
check "ipbx_chown_r: a missing directory is skipped with a warning, no chown" $? "$got"

# --- the engine keeps chown -R off symlinks ----------------------------------
! grep -vE '^[[:space:]]*#' "$engine" | grep -E 'chown[^|]*-[A-Za-z]*[LH]' | grep -q .
check "engine: no chown -L/-H (no symlink traversal)" $?

# --- amp_mkdir, voicemail.conf and the modules dir (T21v verifier P1-P3) -----
inj_dir=$(mktemp -d)
php -r '
	$runas_uid = "nobody"; $runas_gid = "nobody";
	function out($m) {} function outn($m) {} function debug($m) {}
	require $argv[1];
	amp_mkdir($argv[2]."/spool;touch ".$argv[2]."/pwned_mkdir", "0755", true);
' "$lib" "$inj_dir" >/dev/null 2>&1
[ ! -e "$inj_dir/pwned_mkdir" ]
check "amp_mkdir: a directory name with ;touch is never run by a shell" $?
rm -rf "$inj_dir"
! grep -qE 'exec\("chown -R \$runas_uid' "$lib"
check "amp_mkdir: no unescaped chown -R shell string left" $?
grep -qE "install_(run_as_user|step)\(array\('/usr/bin/cp', '--remove-destination', '--', '/etc/asterisk/voicemail.conf.template'" "$here/../install_amp" &&
	! grep -qE '^[[:space:]]*copy\("/etc/asterisk/voicemail.conf.template"' "$here/../install_amp"
check "install_amp: voicemail.conf is copied as asterisk, not by root copy()" $?
grep -qF "amp_mkdir(\$amp_conf['AMPWEBROOT'].'/admin/modules/_cache',\"0777\",true);" "$here/../install_amp" &&
	! grep -qE "^[[:space:]]*l?chown\(\\\$amp_conf\['AMPWEBROOT'\]\.'/admin/modules'" "$here/../install_amp"
check "install_amp: the web modules dir is created as asterisk, never chown'ed by root" $?

# --- framework PHP session dir allowed; %post keeps the DB password off argv -
# (the path does not exist on a build host, so check the allowlist itself)
grep -qF '/var/lib/php/session-asterisk | /var/lib/php/session-asterisk/* |' "$engine"
check "allowlist: the Issabel framework session dir /var/lib/php/session-asterisk" $?
! grep -qE 'install_amp[^#]*--dbpass=' "$here/../../issabelPBX.spec" &&
	grep -q 'IPBX_INSTALL_DBPASS="$MYSQL_ROOTPWD"' "$here/../../issabelPBX.spec" &&
	grep -q "getenv('IPBX_INSTALL_DBPASS')" "$installamp"
check "spec %post passes the MariaDB root password in the environment, not argv" $?

echo
if [ $failures -gt 0 ]; then
	echo "$failures assertion(s) failed"
	exit 1
fi
echo "all assertions passed"
