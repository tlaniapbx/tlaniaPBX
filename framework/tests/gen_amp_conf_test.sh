#!/usr/bin/env bash
# Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
#
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-3.0-or-later
#
# Prueba determinista de amp_conf/bin/gen_amp_conf.php y del cargador de shell
# (load_amp_conf_settings) que amp_conf/sbin/amportal y
# amp_conf/bin/tlaniapbx_engine usan para importar su salida.
#
# gen_amp_conf.php se ejecuta como root o como el usuario asterisk (AMPASTERISKUSER,
# por defecto asterisk): se ejecuta dentro de un espacio de nombres de usuario (unshare -r) y como el
# usuario actual nombrado en AMPASTERISKUSER, contra una configuración simulada dada en
# TLANIAPBX_CONF. El cargador se
# extrae de cada script y se alimenta con la salida real y con salidas contaminadas.
#
# Uso: bash framework/tests/gen_amp_conf_test.sh
# Imprime una línea PASS/FAIL por cada aserción; termina con código 1 si alguna aserción falla.

here=$(cd "$(dirname "$0")" && pwd)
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

if ! unshare -r true 2>/dev/null; then
	echo "SKIP: unshare -r (user namespaces) is not available"
	exit 0
fi

# configuración simulada: valores que ejecutarían código o perderían datos si se trataran como shell
cat >"$tmp/conf.php" <<EOF
<?php
\$amp_conf = array(
	'AMPINJECT' => "it's \\\$(touch $tmp/pwned1) \`touch $tmp/pwned2\` ; touch $tmp/pwned3 & echo",
	'AMPPADDED' => "  padded value \\n\\t",
	'AMPMULTI' => "line1\\nline2 'q'\\n\\nline4",
	'AMPQUOTE' => "'",
	'AMPDOLLAR' => '\$HOME \${PATH}',
	'AMPYES' => true,
	'AMPNO' => false,
	'AMPNOTHING' => null,
	'AMPNUMBER' => 42,
	'LIST' => array('x'),
	'bad key' => 'x',
	'K\$(touch $tmp/pwned4)' => 'x',
	'NULBYTE' => "a\\0b",
	'AMPEMPTY' => '',
	'PATH' => '/evil',
	'BASH_ENV' => '/evil/env',
	'LD_PRELOAD' => '/evil.so',
	'PERL5OPT' => '-Mevil',
);
EOF

printf '#!/bin/sh\nTLANIAPBX_CONF=%s exec unshare -r php %s\n' "$tmp/conf.php" "$gen" >"$tmp/gen_ok"
printf '#!/bin/sh\necho "PHP Notice:  Undefined variable in x.php on line 3"\nexec %s\n' "$tmp/gen_ok" >"$tmp/gen_notice"
printf '#!/bin/sh\necho "Forbidden - must be root"\nexit 0\n' >"$tmp/gen_die"
printf '#!/bin/sh\n%s | head -n 3\n' "$tmp/gen_ok" >"$tmp/gen_truncated"
printf '#!/bin/sh\necho "export X='"'"'a'"'"'; touch %s"\necho "# gen_amp_conf.php: end of settings"\n' "$tmp/pwned5" >"$tmp/gen_inject"
printf '#!/bin/sh\n%s\nexit 3\n' "$tmp/gen_ok" >"$tmp/gen_fail"
printf '#!/bin/sh\nunset AMPASTERISKUSER\nTLANIAPBX_CONF=%s exec php %s\n' "$tmp/conf.php" "$gen" >"$tmp/gen_notroot"
chmod +x "$tmp"/gen_*

# --- salida de gen_amp_conf.php ---------------------------------------------
out=$("$tmp/gen_ok" 2>"$tmp/gen.err")
rc=$?
check "gen_amp_conf.php exits 0 as root" $rc "$(cat "$tmp/gen.err")"
[ "$(printf '%s\n' "$out" | tail -n 1)" = "# gen_amp_conf.php: end of settings" ]
check "output ends with the end marker" $?
n=$(printf '%s\n' "$out" | grep -c '^export ')
[ "$n" -eq 10 ] && [ "$(printf '%s\n' "$out" | wc -l)" -eq 11 ]
check "one line per exported setting (10), arrays/bad keys/NUL values skipped" $? "$out"
[ ! -e "$tmp/pwned4" ]
check "invalid keys are never printed as code" $?
! printf '%s\n' "$out" | grep -qE '^export (PATH|BASH_ENV|LD_PRELOAD|PERL5OPT)='
check "shell-control names (PATH, BASH_ENV, LD_*) are never exported" $? "$out"

me=$(id -un)
out_root=$("$tmp/gen_ok" 2>/dev/null)
out=$(AMPASTERISKUSER=$me TLANIAPBX_CONF="$tmp/conf.php" php "$gen" 2>"$tmp/gen.err")
rc=$?
[ $rc -eq 0 ] && [ "$out" = "$out_root" ]
check "as the asterisk user (AMPASTERISKUSER=$me): exit 0, same output as root" $? "rc=$rc $(cat "$tmp/gen.err")"

if [ "$(id -u)" -ne 0 ] && ! id -u asterisk >/dev/null 2>&1; then
	out=$("$tmp/gen_notroot" 2>"$tmp/gen.err")
	rc=$?
	[ $rc -ne 0 ] && [ -z "$out" ] && grep -q Forbidden "$tmp/gen.err"
	check "other user (not root, not asterisk): exit != 0, nothing on stdout, error on stderr" $? "rc=$rc out=$out"
else
	echo "SKIP: other-user refusal (running as root or as a user named asterisk exists)"
fi
for who in root nosuchuser_t20; do
	out=$(AMPASTERISKUSER=$who TLANIAPBX_CONF="$tmp/conf.php" php "$gen" 2>"$tmp/gen.err")
	rc=$?
	[ $rc -ne 0 ] && [ -z "$out" ] && grep -q Forbidden "$tmp/gen.err"
	check "AMPASTERISKUSER=$who as $me: refused, nothing on stdout" $? "rc=$rc out=$out"
done

# --- el cargador en cada script --------------------------------------------
for script in amp_conf/sbin/amportal amp_conf/bin/tlaniapbx_engine; do
	name=$(basename "$script")
	loader="$tmp/loader.$name"
	sed -n '/^ipbx_setting_name_allowed() {$/,/^}$/p;/^load_amp_conf_settings() {$/,/^}$/p' "$here/../$script" >"$loader"
	[ -s "$loader" ]
	check "$name: load_amp_conf_settings defined" $?

	got=$(
		. "$loader"
		load_amp_conf_settings "$tmp/gen_ok" || exit 1
		for v in AMPINJECT AMPPADDED AMPMULTI AMPQUOTE AMPDOLLAR AMPYES AMPNO AMPNOTHING AMPNUMBER AMPEMPTY; do
			printf '%s=[%s]\n' "$v" "${!v}"
		done
		printf 'LIST=%s NULBYTE=%s\n' "${LIST-unset}" "${NULBYTE-unset}"
		bash -c 'printf "exported=%s\n" "$AMPPADDED"'
	)
	check "$name: real output accepted" $?
	expected="AMPINJECT=[it's \$(touch $tmp/pwned1) \`touch $tmp/pwned2\` ; touch $tmp/pwned3 & echo]
AMPPADDED=[padded value]
AMPMULTI=[line1
line2 'q'

line4]
AMPQUOTE=[']
AMPDOLLAR=[\$HOME \${PATH}]
AMPYES=[TRUE]
AMPNO=[FALSE]
AMPNOTHING=[]
AMPNUMBER=[42]
AMPEMPTY=[]
LIST=unset NULBYTE=unset
exported=padded value"
	[ "$got" = "$expected" ]
	check "$name: values literal, trimmed, multi-line kept, exported" $? "$(diff <(echo "$expected") <(echo "$got"))"
	[ ! -e "$tmp/pwned1" ] && [ ! -e "$tmp/pwned2" ] && [ ! -e "$tmp/pwned3" ]
	check "$name: nothing in the values was executed" $?

	for bad in notice die truncated inject fail notroot; do
		got=$(
			. "$loader"
			CANARY=kept
			load_amp_conf_settings "$tmp/gen_$bad" 2>"$tmp/err.$bad"
			echo "rc=$? CANARY=$CANARY AMPINJECT=${AMPINJECT-unset} X=${X-unset}"
		)
		[ "$got" = "rc=1 CANARY=kept AMPINJECT=unset X=unset" ] && [ -s "$tmp/err.$bad" ] && [ ! -e "$tmp/pwned5" ]
		check "$name: $bad output rejected with an error, nothing loaded" $? "got: $got, stderr: $(cat "$tmp/err.$bad")"
	done

	# salida bien formada pero hostil (gen_amp_conf se ejecuta como asterisk e
	# incluye archivos que asterisk puede escribir): solo se asignan los nombres permitidos
	printf '#!/bin/sh\nprintf "%%s\\n" "export LD_PRELOAD='"'"'/tmp/evil.so'"'"'" "export BASH_ENV='"'"'/tmp/evil'"'"'" "export PATH='"'"'/tmp/evil'"'"'" "export TLANIAPBX_CONF='"'"'/etc/profile.d/x.sh'"'"'" "export PIDOF='"'"'/tmp/evil'"'"'" "export AMPOK='"'"'yes'"'"'" "# gen_amp_conf.php: end of settings"\n' >"$tmp/gen_hostile"
	chmod +x "$tmp/gen_hostile"
	got=$(
		. "$loader"
		unset LD_PRELOAD BASH_ENV TLANIAPBX_CONF PIDOF AMPOK
		path_before=$PATH
		load_amp_conf_settings "$tmp/gen_hostile" 2>/dev/null
		echo "rc=$? LD_PRELOAD=${LD_PRELOAD-unset} BASH_ENV=${BASH_ENV-unset} TLANIAPBX_CONF=${TLANIAPBX_CONF-unset} PIDOF=${PIDOF-unset} AMPOK=${AMPOK-unset} PATH=$([ "$PATH" = "$path_before" ] && echo kept || echo changed)"
	)
	[ "$got" = "rc=0 LD_PRELOAD=unset BASH_ENV=unset TLANIAPBX_CONF=unset PIDOF=unset AMPOK=yes PATH=kept" ]
	check "$name: well-formed hostile output sets only allowed names" $? "got: $got"
done

echo
if [ $failures -gt 0 ]; then
	echo "$failures assertion(s) failed"
	exit 1
fi
echo "all assertions passed"
