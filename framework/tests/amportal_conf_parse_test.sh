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

extract() { # script, function name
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

X=\$(touch $tmp/pwned1)
BT=\`touch $tmp/pwned2\`
SEMI=a; touch $tmp/pwned3
SPACED=a\\ b\\ c
DQ="double \$(touch $tmp/pwned4) quoted"
SQ='single \`touch $tmp/pwned5\` quoted'
CRLF=value$cr
  INDENTED=yes
export EXPORTED=e
PATH=/evil
LD_PRELOAD=x
bash_env=/evil/env
bad key=1
K\$(touch $tmp/pwned6)=1
no equals sign here
LANGUAGE=es_ES
DUP=first
DUP=last
_acp_line=clobber
EMPTY=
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
		for v in X BT SEMI SPACED DQ SQ CRLF INDENTED EXPORTED LANGUAGE DUP EMPTY; do
			printf '%s=[%s]\n' "$v" "${!v}"
		done
		[ "$PATH" = "$path_before" ] && echo "PATH unchanged"
		echo "LD_PRELOAD=${LD_PRELOAD-unset} BASH_ENV=${BASH_ENV-unset} bash_env=${bash_env-unset} _acp_line=${_acp_line-unset}"
		bash -c 'printf "exported=%s\n" "$SPACED"'
	)
	expected="X=[\$(touch $tmp/pwned1)]
BT=[\`touch $tmp/pwned2\`]
SEMI=[a; touch $tmp/pwned3]
SPACED=[a b c]
DQ=[double \$(touch $tmp/pwned4) quoted]
SQ=[single \`touch $tmp/pwned5\` quoted]
CRLF=[value]
INDENTED=[yes]
EXPORTED=[e]
LANGUAGE=[es_ES]
DUP=[last]
EMPTY=[]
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
		echo "LANGUAGE=$LANGUAGE X=${X-unset} DUP=${DUP-unset}"
	)
	[ "$got" = "LANGUAGE=es_ES X=unset DUP=unset" ]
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
printf 'X=[%s] SPACED=[%s] LANGUAGE=[%s] DUP=[%s] LD_PRELOAD=%s\n' "$X" "$SPACED" "$LANGUAGE" "$DUP" "${LD_PRELOAD-unset}"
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
		echo "$out" | grep -qxF "X=[\$(touch $tmp/pwned1)] SPACED=[a b c] LANGUAGE=[es_ES] DUP=[last] LD_PRELOAD=unset"
	check "amportal: settings parsed from amportal.conf reach issabelpbx_engine" $? "$out
  stderr: $(cat "$tmp/e2e.err")"
	ls "$tmp"/pwned* >/dev/null 2>&1
	[ $? -ne 0 ]
	check "amportal: nothing in amportal.conf was executed" $? "$(ls "$tmp"/pwned* 2>/dev/null)"
else
	echo "SKIP: unshare -r (user namespaces) is not available"
fi

# --- long values parse in linear time (root amportal must not hang) ---------
printf 'LONGWS=x%*s\nLONGBS=%s\n' 20000 '' "$(printf '\\\\%.0s' $(seq 5000))" >"$tmp/long.conf"
start=$SECONDS
( eval "$p_amportal"; load_amportal_conf "$tmp/long.conf" && [ "$LONGWS" = x ] && [ ${#LONGBS} -eq 5000 ] )
rc=$?
[ $rc -eq 0 ] && [ $((SECONDS - start)) -le 3 ]
check "20000 trailing blanks and 5000 escaped backslashes parse in <= 3 s" $? "rc=$rc took $((SECONDS - start)) s"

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
