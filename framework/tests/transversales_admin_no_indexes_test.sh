#!/usr/bin/env bash
# Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
#
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-3.0-or-later
#
# Recorrido alpha.6, revisión transversal T6-02: sin sesión, /admin/modules/ (y /admin/assets/)
# respondían 200 «Index of /admin/modules» con los módulos instalados. apache2.conf de Debian da
# «Options Indexes» a /var/www y nada lo quitaba bajo /admin. El .htaccess de /admin (AllowOverride All
# en tlania-htaccess.conf) debe quitar el listado sin bloquear los recursos estáticos.
#
#  - estático: framework/amp_conf/htdocs/admin/.htaccess declara «Options -Indexes» y conserva sus reglas;
#  - con Apache (si /usr/sbin/apache2 existe): un Apache de prueba con «Options Indexes» como Debian y el
#    .htaccess real responde 403 a /admin/modules/ y /admin/assets/, y sigue sirviendo .js, .css y .png.
#
# Uso: bash framework/tests/transversales_admin_no_indexes_test.sh   (exit 1 ante cualquier FAIL)

here=$(cd "$(dirname "$0")" && pwd)
admin="$here/../amp_conf/htdocs/admin"
hta="$admin/.htaccess"
tmp=$(mktemp -d)
apache_pid=''
cleanup() { [ -n "$apache_pid" ] && kill "$apache_pid" 2>/dev/null; wait 2>/dev/null; rm -rf "$tmp"; }
trap cleanup EXIT

failures=0
check() { # nombre, resultado (0 = bien), detalle
	if [ "$2" -eq 0 ]; then
		echo "PASS: $1"
	else
		echo "FAIL: $1"
		[ -n "$3" ] && echo "  $3"
		failures=$((failures + 1))
	fi
}

grep -qE '^[[:space:]]*Options[[:space:]]+-Indexes[[:space:]]*$' "$hta"
check "admin/.htaccess turns off directory listing (Options -Indexes)" $?
grep -q 'Deny from all' "$hta" && grep -q 'config\\.php' "$hta"
check "admin/.htaccess keeps its file rules" $?

apache=/usr/sbin/apache2
mods=/usr/lib/apache2/modules
if [ ! -x "$apache" ] || [ ! -f "$mods/mod_autoindex.so" ] || ! command -v curl >/dev/null || ! command -v setsid >/dev/null; then
	echo "SKIP: Apache, curl or setsid not available; only the static checks ran"
elif [ "$(id -u)" -eq 0 ]; then
	echo "SKIP: as root Apache would drop to another user; run it as a regular user for the HTTP checks"
else
	www="$tmp/www"
	mkdir -p "$www/admin/modules/core/assets/js" "$www/admin/assets/css" "$www/admin/images"
	cp "$hta" "$www/admin/.htaccess"
	echo 'x' > "$www/admin/modules/core/assets/js/core.js"
	echo 'x' > "$www/admin/assets/css/main.css"
	printf '\x89PNG' > "$www/admin/images/logo.png"
	echo '<?php' > "$www/admin/modules/core/functions.inc.php"
	port=$(php -r '$s = stream_socket_server("tcp://127.0.0.1:0"); $n = stream_socket_get_name($s, false); echo substr($n, strrpos($n, ":") + 1);')
	cat > "$tmp/httpd.conf" <<EOF
ServerRoot "$tmp"
ServerName localhost
Listen 127.0.0.1:$port
PidFile "$tmp/httpd.pid"
ErrorLog "$tmp/error.log"
LoadModule mpm_prefork_module $mods/mod_mpm_prefork.so
LoadModule authz_core_module $mods/mod_authz_core.so
LoadModule authz_host_module $mods/mod_authz_host.so
LoadModule access_compat_module $mods/mod_access_compat.so
LoadModule dir_module $mods/mod_dir.so
LoadModule autoindex_module $mods/mod_autoindex.so
LoadModule mime_module $mods/mod_mime.so
TypesConfig /etc/mime.types
DocumentRoot "$www"
AccessFileName .htaccess
# como /etc/apache2/apache2.conf de Debian para /var/www
<Directory "$www">
    Options Indexes FollowSymLinks
    AllowOverride None
    Require all granted
</Directory>
# como tlania-htaccess.conf (tlania-framework)
<Directory "$www/admin">
    AllowOverride All
</Directory>
EOF
	# grupo de procesos propio: al detenerse, Apache envía SIGTERM a su grupo
	setsid "$apache" -f "$tmp/httpd.conf" -DFOREGROUND >"$tmp/stdout.log" 2>&1 &
	apache_pid=$!
	for _ in $(seq 1 50); do
		curl -s -o /dev/null "http://127.0.0.1:$port/" && break
		sleep 0.1
	done
	code() { curl -s -o /dev/null -w '%{http_code}' "http://127.0.0.1:$port$1"; }
	for d in /admin/modules/ /admin/modules/core/ /admin/assets/ /admin/images/; do
		c=$(code "$d")
		check "no listing without session: $d -> 403" "$([ "$c" = 403 ]; echo $?)" "got $c; $(tail -n 3 "$tmp/error.log" 2>/dev/null)"
	done
	for f in /admin/modules/core/assets/js/core.js /admin/assets/css/main.css /admin/images/logo.png; do
		c=$(code "$f")
		check "static asset still served: $f -> 200" "$([ "$c" = 200 ]; echo $?)" "got $c; $(tail -n 3 "$tmp/error.log" 2>/dev/null)"
	done
	c=$(code /admin/modules/core/functions.inc.php)
	check "PHP sources stay denied: functions.inc.php -> 403 (as before)" "$([ "$c" = 403 ]; echo $?)" "got $c"
fi

[ "$failures" -eq 0 ] && echo "all passed" || echo "$failures failure(s)"
exit $((failures > 0))
