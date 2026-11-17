#!/usr/bin/env bash
#
# Deterministic test for the /etc/amportal.conf parser (load_amportal_conf)
# in amp_conf/sbin/amportal and amp_conf/bin/issabelpbx_engine. The file is
# writable by the asterisk user, so root must read it as KEY=value data and
# never source or evaluate it.
#
# The parser is extracted from each script and run against a hostile
# fixture; amportal itself is then run end to end (as root inside a user
# namespace, unshare -r) with its paths pointed at the fixture and a stub
# issabelpbx_engine (in place of /usr/libexec/issabelpbx) that prints what it
# received; a stub engine in AMPBIN must not run.
#
# Usage: bash framework/tests/amportal_conf_parse_test.sh
# Prints one PASS/FAIL line per assertion; exits 1 when any assertion fails.

here=$(cd "$(dirname "$0")" && pwd)
amportal="$here/../amp_conf/sbin/amportal"
engine="$here/../amp_conf/bin/issabelpbx_engine"
gen="$here/../amp_conf/bin/gen_amp_conf.php"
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

extract() { # script, function name (load_amportal_conf also gets its name allowlist)
	[ "$2" = load_amportal_conf ] && sed -n '/^ipbx_setting_name_allowed() {$/,/^}$/p' "$1"
	sed -n "/^$2() {\$/,/^}\$/p" "$1"
}

# --- nothing sources or evaluates amportal.conf ---------------------------
for script in "$amportal" "$engine"; do
	name=$(basename "$script")
	hits=$(grep -nE '(^|[[:space:];&|])(\.|source)[[:space:]]+[^[:space:]]*amportal\.conf|eval.*amportal\.conf' "$script")
	[ -z "$hits" ]
	check "$name: amportal.conf is never sourced or evaluated" $? "$hits"
done

# --- one parser, the same copy in both scripts ------------------------------
p_amportal=$(extract "$amportal" load_amportal_conf)
p_engine=$(extract "$engine" load_amportal_conf)
[ -n "$p_amportal" ] && [ -n "$p_engine" ]
check "load_amportal_conf defined in both scripts" $?
[ -n "$p_amportal" ] && [ "$p_amportal" = "$p_engine" ]
check "load_amportal_conf is identical in both scripts" $? "$(diff <(echo "$p_amportal") <(echo "$p_engine"))"

# --- the skipped names are the same as in gen_amp_conf.php ------------------
php_names=$(sed -n "s#.*preg_match('/^(\(PATH|[^)]*\))\\\$/i'.*#\1#p" "$gen")
sh_names=$(printf '%s\n' "$p_amportal" | sed -n "s#^[[:space:]]*local _acp_deny='\([^']*\)'\$#\1#p")
[ -n "$php_names" ] && [ "$php_names" = "$sh_names" ]
check "skipped names: shell list equals the gen_amp_conf.php regex" $? "php: $php_names
  sh:  $sh_names"

# --- unit_restart is local ---------------------------------------------------
extract "$engine" asterisk_unit_restarts_on_clean_exit | grep -qE '^[[:space:]]*local[[:space:]]+unit_restart'
check "issabelpbx_engine: unit_restart is local" $?

# --- hostile fixture -----------------------------------------------------------
cr=$'\r'
cat >"$tmp/amportal.conf" <<EOF
#;-------------------------------------------------------------------------
# generated header comment
; legacy comment

AMPX=\$(touch $tmp/pwned1)
AMPBT=\`touch $tmp/pwned2\`
AMPSEMI=a; touch $tmp/pwned3
AMPSPACED=a\\ b\\ c
AMPDQ="double \$(touch $tmp/pwned4) quoted"
AMPSQ='single \`touch $tmp/pwned5\` quoted'
AMPCRLF=value$cr
  AMPINDENTED=yes
export AMPEXPORTED=e
PATH=/evil
LD_PRELOAD=x
bash_env=/evil/env
bad key=1
K\$(touch $tmp/pwned6)=1
no equals sign here
LANGUAGE=es_ES
AMPDUP=first
AMPDUP=last
_acp_line=clobber
AMPEMPTY=
EOF

for script in "$amportal" "$engine"; do
	name=$(basename "$script")
	parser="$tmp/parser.$name"
	extract "$script" load_amportal_conf >"$parser"
	[ -s "$parser" ] || { check "$name: parser extracted" 1; continue; }
	rm -f "$tmp"/pwned*
	got=$(
		. "$parser"
		unset LD_PRELOAD BASH_ENV
		path_before=$PATH
		load_amportal_conf "$tmp/amportal.conf" 2>"$tmp/err.$name" || echo "rc=$?"
		for v in AMPX AMPBT AMPSEMI AMPSPACED AMPDQ AMPSQ AMPCRLF AMPINDENTED AMPEXPORTED LANGUAGE AMPDUP AMPEMPTY; do
			printf '%s=[%s]\n' "$v" "${!v}"
		done
		[ "$PATH" = "$path_before" ] && echo "PATH unchanged"
		echo "LD_PRELOAD=${LD_PRELOAD-unset} BASH_ENV=${BASH_ENV-unset} bash_env=${bash_env-unset} _acp_line=${_acp_line-unset}"
		bash -c 'printf "exported=%s\n" "$AMPSPACED"'
	)
	expected="AMPX=[\$(touch $tmp/pwned1)]
AMPBT=[\`touch $tmp/pwned2\`]
AMPSEMI=[a; touch $tmp/pwned3]
AMPSPACED=[a b c]
AMPDQ=[double \$(touch $tmp/pwned4) quoted]
AMPSQ=[single \`touch $tmp/pwned5\` quoted]
AMPCRLF=[value]
AMPINDENTED=[yes]
AMPEXPORTED=[e]
LANGUAGE=[es_ES]
AMPDUP=[last]
AMPEMPTY=[]
PATH unchanged
LD_PRELOAD=unset BASH_ENV=unset bash_env=unset _acp_line=unset
exported=a b c"
	[ "$got" = "$expected" ]
	check "$name: values literal, quotes/escapes/CRLF handled, last duplicate wins, exported" $? "$(diff <(echo "$expected") <(echo "$got"))"
	ls "$tmp"/pwned* >/dev/null 2>&1
	[ $? -ne 0 ]
	check "$name: nothing in the file was executed" $? "$(ls "$tmp"/pwned* 2>/dev/null)"
	# reported by line number only: a line may hold a password
	want=$(grep -nE '^(bad key|K\$|no equals|_acp_line)' "$tmp/amportal.conf" | cut -d: -f1 | tr '\n' ' ')
	reported=$(sed -n 's/^WARNING: .* line \([0-9]*\) .*/\1/p' "$tmp/err.$name" | tr '\n' ' ')
	[ -n "$want" ] && [ "$reported" = "$want" ] && ! grep -q 'bad key' "$tmp/err.$name"
	check "$name: invalid lines (and only those) reported on stderr by number" $? "want: $want got: $reported"

	got=$(
		. "$parser"
		load_amportal_conf "$tmp/amportal.conf" LANGUAGE 2>/dev/null
		echo "LANGUAGE=$LANGUAGE AMPX=${AMPX-unset} AMPDUP=${AMPDUP-unset}"
	)
	[ "$got" = "LANGUAGE=es_ES AMPX=unset AMPDUP=unset" ]
	check "$name: only the requested names are loaded" $? "got: $got"

	got=$(
		. "$parser"
		CANARY=kept
		load_amportal_conf "$tmp/missing.conf" 2>"$tmp/err2.$name"
		echo "rc=$? CANARY=$CANARY"
	)
	[ "$got" = "rc=1 CANARY=kept" ] && [ -s "$tmp/err2.$name" ]
	check "$name: unreadable file returns 1 with an error" $? "got: $got"
done

# --- amportal end to end (fallback branch: no issabelpbx.conf) -------------
if unshare -r true 2>/dev/null; then
	mkdir -p "$tmp/bin"
	cat >"$tmp/bin/issabelpbx_engine" <<'EOF'
#!/usr/bin/env bash
printf 'engine args=%s\n' "$*"
printf 'AMPX=[%s] AMPSPACED=[%s] LANGUAGE=[%s] AMPDUP=[%s] LD_PRELOAD=%s\n' "$AMPX" "$AMPSPACED" "$LANGUAGE" "$AMPDUP" "${LD_PRELOAD-unset}"
EOF
	chmod +x "$tmp/bin/issabelpbx_engine"
	# an engine in AMPBIN (writable by asterisk) must never be run by root
	mkdir -p "$tmp/ampbin"
	printf '#!/bin/sh\ntouch %s\n' "$tmp/pwned_ampbin" >"$tmp/ampbin/issabelpbx_engine"
	chmod +x "$tmp/ampbin/issabelpbx_engine"
	cp "$tmp/amportal.conf" "$tmp/e2e.conf"
	echo "AMPBIN=$tmp/ampbin" >>"$tmp/e2e.conf"
	sed -e "s#/etc/amportal.conf#$tmp/e2e.conf#g" -e "s#^IPBX_LIBEXEC=.*#IPBX_LIBEXEC=$tmp/bin#" "$amportal" >"$tmp/amportal.sh"
	rm -f "$tmp"/pwned*
	out=$(env -u LD_PRELOAD ISSABELPBX_CONF="$tmp/none.conf" unshare -r bash "$tmp/amportal.sh" status 2>"$tmp/e2e.err")
	echo "$out" | grep -qxF "engine args=status" &&
		echo "$out" | grep -qxF "AMPX=[\$(touch $tmp/pwned1)] AMPSPACED=[a b c] LANGUAGE=[es_ES] AMPDUP=[last] LD_PRELOAD=unset"
	check "amportal: settings parsed from amportal.conf reach issabelpbx_engine" $? "$out
  stderr: $(cat "$tmp/e2e.err")"
	ls "$tmp"/pwned* >/dev/null 2>&1
	[ $? -ne 0 ]
	check "amportal: nothing in amportal.conf was executed" $? "$(ls "$tmp"/pwned* 2>/dev/null)"
else
	echo "SKIP: unshare -r (user namespaces) is not available"
fi

# --- only allowed names reach the root shell ---------------------------------
printf 'ISSABELPBX_CONF=/etc/profile.d/x.sh\nPIDOF=/tmp/evil\nFORCE_AMPORTAL_CONF=1\nFOO=1\nAMPOK=1\nASTOK=2\nampLower=3\nDAHDIEXEC=/usr/sbin/dahdi\n' >"$tmp/names.conf"
got=$( eval "$p_amportal"; unset ISSABELPBX_CONF PIDOF FORCE_AMPORTAL_CONF FOO AMPOK ASTOK ampLower DAHDIEXEC
	load_amportal_conf "$tmp/names.conf" 2>/dev/null
	echo "${ISSABELPBX_CONF-u} ${PIDOF-u} ${FORCE_AMPORTAL_CONF-u} ${FOO-u} ${AMPOK-u} ${ASTOK-u} ${ampLower-u} ${DAHDIEXEC-u}" )
[ "$got" = "u u u u 1 2 u /usr/sbin/dahdi" ]
check "only AMP*/AST* and the listed names are loaded (ISSABELPBX_CONF, PIDOF, FOO never)" $? "got: $got"

# --- long values parse in linear time (root amportal must not hang) ---------
printf 'AMPLONGWS=x%*s\nAMPLONGBS=%s\n' 20000 '' "$(printf '\\\\%.0s' $(seq 5000))" >"$tmp/long.conf"
start=$SECONDS
( eval "$p_amportal"; load_amportal_conf "$tmp/long.conf" && [ "$AMPLONGWS" = x ] && [ ${#AMPLONGBS} -eq 5000 ] )
rc=$?
[ $rc -eq 0 ] && [ $((SECONDS - start)) -le 3 ]
check "20000 trailing blanks and 5000 escaped backslashes parse in <= 3 s" $? "rc=$rc took $((SECONDS - start)) s"

# --- comment after a closing quote; size caps (both copies) ----------------
{
	printf '%s\n' 'AMPCDQ="dq value" # a note' "AMPCSQ='sq value'	# note" 'AMPCIN="a # b"' \
		'AMPCHASH=p#x' 'AMPCNOSP="v"#x' 'AMPCMIX="a"b" # n'
	printf 'AMPHUGE=%s\n' "$(printf 'x%.0s' $(seq 8193))"
	printf 'AMPMAXOK=%s\n' "$(printf 'y%.0s' $(seq 8192))"
	echo 'AMPAFTER=kept'
} >"$tmp/cmt.conf"
for i in $(seq 40); do printf 'AMPBULK%s=%s\n' "$i" "$(printf 'z%.0s' $(seq 8000))"; done >"$tmp/bulk.conf"
for script in "$amportal" "$engine"; do
	name=$(basename "$script")
	got=$(
		eval "$(extract "$script" load_amportal_conf)"
		load_amportal_conf "$tmp/cmt.conf" 2>"$tmp/cmt.err"
		printf '%s\n' "AMPCDQ=[$AMPCDQ] AMPCSQ=[$AMPCSQ] AMPCIN=[$AMPCIN] AMPCHASH=[$AMPCHASH] AMPCNOSP=[$AMPCNOSP] AMPCMIX=[$AMPCMIX]"
		printf '%s\n' "AMPHUGE=${AMPHUGE-unset} AMPMAXOK=${#AMPMAXOK} AMPAFTER=$AMPAFTER"
	)
	want='AMPCDQ=[dq value] AMPCSQ=[sq value] AMPCIN=[a # b] AMPCHASH=[p#x] AMPCNOSP=["v"#x] AMPCMIX=["a"b" # n]
AMPHUGE=unset AMPMAXOK=8192 AMPAFTER=kept'
	[ "$got" = "$want" ]
	check "$name: KEY=\"v\" # note drops the comment; '#' inside quotes or unquoted kept" $? "$(diff <(echo "$want") <(echo "$got"))"
	grep -q 'line 7: AMPHUGE is too long' "$tmp/cmt.err" && ! grep -q xxxx "$tmp/cmt.err"
	check "$name: a value over 8192 characters is skipped with a warning (no value printed)" $? "$(cut -c1-200 "$tmp/cmt.err")"
	got=$(
		eval "$(extract "$script" load_amportal_conf)"
		load_amportal_conf "$tmp/bulk.conf" 2>"$tmp/bulk.err"
		n=0; for i in $(seq 40); do v=AMPBULK$i; [ -n "${!v}" ] && n=$((n + 1)); done
		echo "loaded=$n"
		env true && echo "exec ok"
	)
	[ "$got" = "loaded=32
exec ok" ] && [ "$(grep -c 'too long' "$tmp/bulk.err")" -eq 8 ]
	check "$name: values loaded (and exported) stop at 256 KiB in total" $? "$got / $(grep -c 'too long' "$tmp/bulk.err") warnings"
done

# --- issabelpbx.conf written by the engine: values stay PHP string data ----
wfn=$(sed -n '/^php_single_quoted() {$/,/^}$/p;/^write_issabelpbxconf() {$/,/^}$/p' "$engine")
(
	eval "$wfn"
	ISSABELPBX_CONF="$tmp/ipbx.conf" AMPDBUSER="u'x" \
	AMPDBPASS="p'; touch('$tmp/pwned_php'); \$x='\\" \
	AMPDBHOST=localhost AMPDBNAME=asterisk AMPDBENGINE=mysql AMPWEBROOT=/nonexistent \
	write_issabelpbxconf
) >/dev/null 2>&1
sed 's/^require_once.*$//' "$tmp/ipbx.conf" >"$tmp/ipbx_noboot.php"
got=$(php -r 'include $argv[1]; echo $amp_conf["AMPDBUSER"], "|", $amp_conf["AMPDBPASS"];' "$tmp/ipbx_noboot.php" 2>&1)
[ "$got" = "u'x|p'; touch('$tmp/pwned_php'); \$x='\\" ] && [ ! -e "$tmp/pwned_php" ]
check "write_issabelpbxconf keeps quotes/backslashes as PHP string data" $? "$got"

echo
if [ $failures -gt 0 ]; then
	echo "$failures assertion(s) failed"
	exit 1
fi
echo "all assertions passed"
