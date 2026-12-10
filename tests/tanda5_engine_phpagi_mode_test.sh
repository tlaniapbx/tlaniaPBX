#!/usr/bin/env bash
# Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
#
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-3.0-or-later
#
# T4-01: phpagi.conf guarda el secreto del AMI y phpagiconf_gen_conf() lo escribe 0640 a propósito.
# El paso de permisos del motor (chown_asterisk de tlaniapbx_engine, que corre en cada
# install_amp) aplica «chmod -R g+w» a /etc/asterisk y lo dejaba 0660. Esta prueba ejecuta
# chown_asterisk sobre un ASTETCDIR temporal con chmod real (los chown de root y las rutas del
# sistema van a comandos simulados) y comprueba:
#  - phpagi.conf termina 0640 (también si llegaba 0660 o 0664);
#  - el resto de los archivos sigue recibiendo g+w y o-rwx como antes (0640 -> 0660, 0644 -> 0660);
#  - un enlace simbólico llamado phpagi.conf no se sigue (su destino conserva el modo).
#
# Uso: bash tests/tanda5_engine_phpagi_mode_test.sh   (exit 1 ante cualquier FAIL)
here=$(cd "$(dirname "$0")" && pwd)
engine="$here/../framework/amp_conf/bin/tlaniapbx_engine"
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT

failures=0
check() { # nombre, resultado (0 = ok), detalle
	if [ "$2" -eq 0 ]; then
		echo "PASS: $1"
	else
		echo "FAIL: $1"
		[ -n "$3" ] && echo "  $3"
		failures=$((failures + 1))
	fi
}
extract() { sed -n "/^$2() {\$/,/^}\$/p" "$1"; }

fns="$tmp/fns.sh"
for f in ipbx_chmod_r chown_asterisk; do
	extract "$engine" "$f" >>"$fns"
done
grep -q '^chown_asterisk() {$' "$fns" && grep -q '^ipbx_chmod_r() {$' "$fns"
check "engine: chown_asterisk and ipbx_chmod_r defined" $?

# comandos de root simulados (chown, chmod directos, php, mv, mkdir): nada del sistema cambia
mkdir -p "$tmp/bin"
for c in chown chmod mv mkdir; do
	printf '#!/bin/sh\nprintf "%%s|" %s "$@" >>"$STUBLOG"\necho >>"$STUBLOG"\n' "$c" >"$tmp/bin/$c"
done
printf '#!/bin/sh\necho "%s"\n' "$tmp/sess" >"$tmp/bin/php"
/bin/chmod +x "$tmp/bin/"*
mkdir -p "$tmp/sess"

# run_etc <modo phpagi.conf>: prepara $tmp/etc y ejecuta chown_asterisk sobre él
run_etc() {
	rm -rf "$tmp/etc" "$tmp/outside"
	mkdir -p "$tmp/etc" "$tmp/outside"
	printf '[asmanager]\nsecret=x\n' >"$tmp/etc/phpagi.conf"
	: >"$tmp/etc/manager.conf"
	: >"$tmp/etc/extensions.conf"
	/bin/chmod "$1" "$tmp/etc/phpagi.conf"
	/bin/chmod 0640 "$tmp/etc/manager.conf"
	/bin/chmod 0644 "$tmp/etc/extensions.conf"
	(
		export STUBLOG="$tmp/log"
		: >"$STUBLOG"
		realpath=$PATH
		. "$fns"
		# run_as_asterisk ejecuta el comando real (chmod de verdad sobre el árbol temporal)
		run_as_asterisk() { PATH=$realpath "$@"; }
		ipbx_owned_path() { printf '%s\n' "$1"; }
		ipbx_owner_name_ok() { return 0; }
		ipbx_chown_r() { :; }
		ipbx_chown_h() { :; }
		call_hook() { return 1; }
		AMPASTERISKUSER=asterisk AMPASTERISKGROUP=asterisk
		AMPASTERISKWEBUSER=asterisk AMPASTERISKWEBGROUP=asterisk
		AMPDEVUSER=asterisk AMPDEVGROUP=asterisk
		TLANIAPBX_CONF=$tmp/tlaniapbx.conf
		ASTETCDIR=$tmp/etc ASTRUNDIR=$tmp/run ASTVARLIBDIR=$tmp/varlib ASTDATADIR=$tmp/varlib
		ASTLOGDIR=$tmp/log.d ASTSPOOLDIR=$tmp/spool AMPWEBROOT=$tmp/www AMPBIN=$tmp/varlib/bin
		ASTAGIDIR= IPBXDBUGFILE= IPBX_LOG_FILE= MOHDIR=
		PATH="$tmp/bin:$PATH" chown_asterisk >/dev/null 2>"$tmp/err"
	)
}
mode() { stat -c %a "$1"; }

for start in 640 660 664; do
	run_etc "$start"
	got=$(mode "$tmp/etc/phpagi.conf")
	[ "$got" = 640 ]
	check "T4-01: phpagi.conf $start before the engine permissions step ends 640" $? "mode $got"
done

# comportamiento previo: los demás archivos de ASTETCDIR siguen con g+w y sin acceso para otros
run_etc 640
got=$(mode "$tmp/etc/manager.conf")
[ "$got" = 660 ]
check "engine: other ASTETCDIR files still get g+w (manager.conf 640 -> 660)" $? "mode $got"
got=$(mode "$tmp/etc/extensions.conf")
[ "$got" = 660 ]
check "engine: other ASTETCDIR files still lose o-rwx (extensions.conf 644 -> 660)" $? "mode $got"

# un enlace simbólico phpagi.conf no se sigue: su destino (fuera del árbol) conserva el modo
rm -rf "$tmp/etc" "$tmp/outside"
mkdir -p "$tmp/etc" "$tmp/outside"
: >"$tmp/outside/target"
/bin/chmod 0664 "$tmp/outside/target"
ln -s "$tmp/outside/target" "$tmp/etc/phpagi.conf"
(
	export STUBLOG="$tmp/log"; : >"$STUBLOG"; realpath=$PATH
	. "$fns"
	run_as_asterisk() { PATH=$realpath "$@"; }
	ipbx_owned_path() { printf '%s\n' "$1"; }
	ipbx_owner_name_ok() { return 0; }
	ipbx_chown_r() { :; }; ipbx_chown_h() { :; }; call_hook() { return 1; }
	AMPASTERISKUSER=asterisk AMPASTERISKGROUP=asterisk AMPASTERISKWEBUSER=asterisk AMPASTERISKWEBGROUP=asterisk
	AMPDEVUSER=asterisk AMPDEVGROUP=asterisk TLANIAPBX_CONF=$tmp/tlaniapbx.conf
	ASTETCDIR=$tmp/etc ASTRUNDIR=$tmp/run ASTVARLIBDIR=$tmp/varlib ASTDATADIR=$tmp/varlib
	ASTLOGDIR=$tmp/log.d ASTSPOOLDIR=$tmp/spool AMPWEBROOT=$tmp/www AMPBIN=$tmp/varlib/bin
	ASTAGIDIR= IPBXDBUGFILE= IPBX_LOG_FILE= MOHDIR=
	PATH="$tmp/bin:$PATH" chown_asterisk >/dev/null 2>"$tmp/err"
)
got=$(mode "$tmp/outside/target")
[ "$got" = 664 ]
check "T4-01: a phpagi.conf symlink is not followed (target keeps 664)" $? "mode $got"

[ "$failures" -eq 0 ] || exit 1
echo "OK"
