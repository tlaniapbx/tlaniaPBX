#!/usr/bin/env bash
# Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
#
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-3.0-or-later
#
# Prueba de regresión del modo de directorio que recursive_copy() (framework/libtlaniapbx.install.php)
# da a los directorios que crea. En Debian, Apache se ejecuta como www-data y PHP-FPM como asterisk:
# Apache debe poder recorrer cada directorio del árbol web, o responde 403 ("search
# permissions are missing on a component of the path"). Eso ocurrió tras una reinstalación después de
# purge, cuando install_amp creó /var/www/html/admin con el antiguo 0750:
#  - un directorio creado bajo AMPWEBROOT es 0755 (los archivos conservan su propio modo);
#  - un directorio creado en cualquier otro lugar (AMPBIN, ASTETCDIR, ...) sigue siendo 0750.
#
# Uso: bash framework/tests/install_web_dir_mode_test.sh
# Imprime una línea PASS/FAIL por cada aserción; termina con código 1 si alguna aserción falla.

here=$(cd "$(dirname "$0")" && pwd)
lib="$here/../libtlaniapbx.install.php"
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

if [ "$(id -u)" = 0 ]; then
	echo "SKIP: runs as a regular user (as root the copy goes through the asterisk worker)"
	exit 0
fi

w="$tmp/w"
mkdir -p "$w/amp_conf/htdocs/admin/assets/js" "$w/amp_conf/astetc/sub" "$w/amp_conf/bin/sub" "$w/out"
echo 'var a;' > "$w/amp_conf/htdocs/admin/assets/js/a.js"
echo '<?php' > "$w/amp_conf/htdocs/admin/config.php"
echo '; x' > "$w/amp_conf/astetc/sub/x.conf"
printf '#!/bin/sh\n' > "$w/amp_conf/bin/sub/tool"

out=$(umask 022; php -d error_reporting=-1 -r '
	function out($m) { echo "out: $m\n"; } function outn($m) { echo "out: $m"; } function debug($m) {}
	require $argv[1];
	chdir($argv[2]);
	$dryrun = false; $install_moh = false; $make_links = false; $check_md5s = false;
	$o = $argv[2]."/out";
	$amp_conf = array("AMPWEBROOT" => "$o/web", "AMPBIN" => "$o/bin", "AMPSBIN" => "$o/sbin");
	$asterisk_conf = array("astetcdir" => "$o/etc", "astvarlibdir" => "$o/varlib", "astdatadir" => "$o/data", "astagidir" => "$o/agi");
	$install_config_md5_prev = array(); $install_config_fresh = true;
	$install_config_md5_new = array(); $install_config_kept = array();
	$md5 = array();
	$r = recursive_copy("amp_conf", "", $md5);
	echo "failed=".$r[2]."\n";
' "$lib" "$w" 2>&1)
grep -q '^failed=0$' <<<"$out"
check "recursive_copy copies the fixture tree without failures" $? "$out"

mode() { stat -c %a "$1" 2>/dev/null; }
for d in web web/admin web/admin/assets web/admin/assets/js; do
	m=$(mode "$w/out/$d")
	[ "$m" = 755 ]
	check "web directory $d created 0755 (Apache, another user, must search it)" $? "mode ${m:-missing}"
done
for d in bin/sub etc/sub; do
	m=$(mode "$w/out/$d")
	[ "$m" = 750 ]
	check "non-web directory $d stays 0750" $? "mode ${m:-missing}"
done
[ -f "$w/out/web/admin/assets/js/a.js" ] && [ -f "$w/out/web/admin/config.php" ]
check "the web files are copied" $?

[ "$failures" -eq 0 ] && echo "ALL PASS" || echo "FAILED: $failures"
exit $((failures > 0))
