#!/usr/bin/env bash
# Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
#
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-3.0-or-later
#
# Prueba determinista del hook del motor de dahdiconfig (I104):
#  - el paquete lo instala con propietario root en /usr/libexec/tlaniapbx, el
#    único directorio desde el que el motor carga hooks como root;
#  - como root, DAHDIEXEC (un ajuste escribible por asterisk) se ejecuta solo cuando él y
#    los directorios que lo contienen son de root y no escribibles por otros;
#  - como root, solo /etc/dahdi/system.conf se entrega a asterisk, con chown -h;
#    /etc/dahdi/modules, modprobe.d/dahdi.conf y wanpipe siguen siendo de root;
#  - sin los ajustes del módulo (módulo no instalado) el hook no
#    hace nada; como usuario normal DAHDIEXEC se ejecuta como antes.
#  - DAHDIEXEC por defecto es /usr/libexec/tlaniapbx/dahdi-service: ejecuta
#    systemctl <verbo> sobre unit.dahdi de la capa de plataforma; acepta solo start, stop,
#    restart, reload y status, rechaza todo lo demás con estado 2 sin ejecutar nada, y como
#    root ignora TLANIA_PLATFORM_FILE. La capa viene del checkout hermano
#    ../tlania-config_helpers (la prueba falla si no está).
# Root se simula con unshare -r; chown es un stub que registra su argv.
#
# Uso: bash framework/tests/dahdiconfig_hook_test.sh
# Imprime una línea PASS/FAIL por cada aserción; termina con código 1 si alguna aserción falla.

here=$(cd "$(dirname "$0")" && pwd)
hook="${IPBX_TEST_HOOK:-$here/../../dahdiconfig/bin/tlaniapbx_engine_hook_dahdiconfig}"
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

# --- paquete .deb ($TLANIA_DEB_DIR; la prueba falla si no está definido) -----------------
# shellcheck source=../../tests/lib/deb.sh
. "$here/../../tests/lib/deb.sh"
if deb_open; then
	for f in tlaniapbx_engine_hook_dahdiconfig dahdi-service; do
		[ "$(deb_entry "/usr/libexec/tlaniapbx/$f")" = "-rwxr-xr-x root/root" ] &&
			deb_cat "/usr/libexec/tlaniapbx/$f" | cmp -s - "$here/../../dahdiconfig/bin/$f"
		check "deb: dahdiconfig/bin/$f installed root:root 0755 as /usr/libexec/tlaniapbx/$f" $? "$(deb_entry "/usr/libexec/tlaniapbx/$f")"
	done
	deb_close
else
	check "deb: built package readable" 1 "$DEB_ERR"
fi

# --- comportamiento del hook -------------------------------------------------------------
stub="$tmp/stub"; mkdir -p "$stub"
printf '#!/bin/sh\nprintf "%%s\\n" "chown $*" >>"$STUBLOG"\n' > "$stub/chown"
chmod +x "$stub/chown"
printf '#!/bin/sh\necho "EXEC-RAN $1"\n' > "$tmp/dahdi"
touch "$tmp/system.conf" "$tmp/modules" "$tmp/modprobe.conf"

# Ya es root (contenedores de CI, un shell de root): los casos de root se ejecutan tal cual y los
# casos de usuario normal pasan a nobody, así que el árbol temporal debe ser legible.
if [ "$(id -u)" = 0 ]; then
	as_root=""
	as_user="setpriv --reuid=65534 --regid=65534 --clear-groups"
	chmod 0755 "$tmp" "$stub"
else
	as_root="unshare -r"
	as_user=""
fi

# run_hook <as_root:0|1> <comando pasado al hook> <código shell> [VAR=valor ...]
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

# DAHDIEXEC escribible por el grupo: root lo rechaza
chmod 0775 "$tmp/dahdi"
out=$(run_hook 1 stop stop_asterisk_hook_dahdiconfig DAHDIEXEC="$tmp/dahdi")
[[ $out != *EXEC-RAN* ]] && [[ $out == *"not running DAHDIEXEC"* ]]
check "root: group-writable DAHDIEXEC is not run" $? "$out"
# archivo 0755 pero en una cadena de directorios escribible por todos (/tmp): también se rechaza
chmod 0755 "$tmp/dahdi"
out=$(run_hook 1 stop stop_asterisk_hook_dahdiconfig DAHDIEXEC="$tmp/dahdi")
[[ $out != *EXEC-RAN* ]]
check "root: DAHDIEXEC under a directory others can write is not run" $? "$out"
# root ejecuta la ruta que resolvió la comprobación de confianza, nunca el propio DAHDIEXEC: un
# enlace simbólico que asterisk cambie tras la comprobación no debe alterar lo que ejecuta root
printf '#!/bin/sh\necho "SWAPPED-RAN $1"\n' > "$tmp/swapped"; chmod 0755 "$tmp/swapped"
ln -sfn "$tmp/swapped" "$tmp/link"
out=$(run_hook 1 stop "dahdiconfig_trusted_path() { echo \"$tmp/dahdi\"; }; stop_asterisk_hook_dahdiconfig" DAHDIEXEC="$tmp/link")
[[ $out == *"EXEC-RAN stop"* ]] && [[ $out != *SWAPPED-RAN* ]]
check "root: runs the resolved trusted path, not the DAHDIEXEC symlink" $? "$out"
# usuario normal: se ejecuta como antes (con sus propios permisos)
out=$(run_hook 0 stop stop_asterisk_hook_dahdiconfig DAHDIEXEC="$tmp/dahdi")
[[ $out == *"EXEC-RAN stop"* ]]
check "normal user: DAHDIEXEC stop still runs" $? "$out"
out=$(run_hook 0 start true DAHDIEXEC="$tmp/dahdi")
[[ $out == *"EXEC-RAN start"* ]]
check "normal user: sourcing with 'start' still starts DAHDI" $? "$out"

# chown como root
rm -f "$tmp/chown.log"
out=$(run_hook 1 chown chown_asterisk_hook_dahdiconfig DAHDIEXEC="$tmp/dahdi" DAHDISYSTEMLOC="$tmp/system.conf" DAHDIMODULESLOC="$tmp/modules" DAHDIMODPROBELOC="$tmp/modprobe.conf")
log=$(cat "$tmp/chown.log" 2>/dev/null)
[ "$log" = "chown -h asterisk:asterisk /etc/dahdi/system.conf" ]
check "root chown: only system.conf, with -h (modules/modprobe.d/wanpipe stay root's)" $? "log: $log
  $out"

# módulo no instalado (sin ajustes de DAHDI): no ocurre nada
rm -f "$tmp/chown.log"
out=$(run_hook 1 start 'stop_asterisk_hook_dahdiconfig; chown_asterisk_hook_dahdiconfig' DAHDISYSTEMLOC="$tmp/system.conf")
[ -z "$out" ] && [ ! -e "$tmp/chown.log" ]
check "module not installed (no DAHDIEXEC): start/stop/chown do nothing" $? "out: $out
  log: $(cat "$tmp/chown.log" 2>&1)"

# --- chown_asterisk del motor con el hook real: /etc/dahdi y /etc/wanpipe siguen siendo de root
# Se ejecuta chown_asterisk de tlaniapbx_engine (funciones extraídas, como en
# install_privilege_test.sh) con el hook cargado, comandos chown/chmod/find simulados y un
# /etc/dahdi y /etc/wanpipe que existen: como root (CI) se crean de verdad si faltan y se
# borran después; como usuario normal, en un espacio de nombres de usuario y montaje con /etc
# cubierto por un overlay. Ninguna llamada puede tocar /etc/dahdi, /etc/wanpipe ni nada debajo,
# salvo el "chown -h asterisk:asterisk /etc/dahdi/system.conf" del hook.
engine="${IPBX_TEST_ENGINE:-$here/../amp_conf/bin/tlaniapbx_engine}"
fns="$tmp/fns.sh"; : >"$fns"
for f in ipbx_owned_path ipbx_owner_name_ok ipbx_chown_r ipbx_chmod_r ipbx_chown_h chown_asterisk call_hook; do
	sed -n "/^$f() {\$/,/^}\$/p" "$engine" >>"$fns"
done
grep -q '^chown_asterisk() {$' "$fns" && grep -q '^call_hook() {$' "$fns"
check "engine: chown_asterisk and call_hook defined" $?
estub="$tmp/estub"; mkdir -p "$estub"
for c in chown chmod find mv mkdir; do
	printf '#!/bin/sh\nprintf "%%s|" %s "$@" >>"$STUBLOG"\necho >>"$STUBLOG"\n' "$c" >"$estub/$c"
done
printf '#!/bin/sh\necho /var/lib/php/session\n' >"$estub/php"
# readlink -f de las rutas de los ajustes: la ruta sin barras finales (no existen aquí)
printf '#!/bin/bash\np=${!#}\nwhile [ "${#p}" -gt 1 ] && [ "${p%%/}" != "$p" ]; do p=${p%%/}; done\necho "$p"\n' >"$estub/readlink"
chmod 0755 "$estub"/*
cat >"$tmp/engine_run.sh" <<'EOF'
# $1: ns (usuario normal: overlay sobre /etc) | root (crea lo que falte y lo borra después)
if [ "$1" = ns ]; then
	mkdir -p "$T/up" "$T/work"
	mount -t overlay overlay -o "lowerdir=/etc,upperdir=$T/up,workdir=$T/work" /etc || { echo "setup: overlay on /etc failed"; exit 3; }
fi
dirs="" files=""
for d in /etc/dahdi /etc/wanpipe; do
	[ -e "$d" ] || { mkdir "$d" && dirs="$d $dirs"; }
done
for f in /etc/dahdi/system.conf /etc/dahdi/modules /etc/dahdi/init.conf /etc/wanpipe/global.conf; do
	[ -e "$f" ] || { : >"$f" && files="$files $f"; }
done
: >"$STUBLOG"
. "$FNS"
platform_get() { echo /var/lib/php/session; }
run_as_asterisk() { printf '%s|' run_as_asterisk "$@" >>"$STUBLOG"; echo >>"$STUBLOG"; }
ipbx_cd_real() { printf 'cd|%s|' "$1" >>"$STUBLOG"; }
AMPASTERISKUSER=asterisk AMPASTERISKGROUP=asterisk AMPASTERISKWEBUSER=asterisk AMPASTERISKWEBGROUP=asterisk
AMPDEVUSER=asterisk AMPDEVGROUP=asterisk TLANIAPBX_CONF=/etc/tlaniapbx.conf
ASTRUNDIR=/var/run/asterisk ASTETCDIR=/etc/asterisk ASTVARLIBDIR=/var/lib/asterisk ASTDATADIR=/var/lib/asterisk
ASTLOGDIR=/var/log/asterisk ASTSPOOLDIR=/var/spool/asterisk AMPWEBROOT=/var/www/html AMPBIN=/var/lib/asterisk/bin
ASTAGIDIR=/var/lib/asterisk/agi-bin IPBXDBUGFILE= IPBX_LOG_FILE= MOHDIR=mohmp3
DAHDIEXEC=$T/dahdi DAHDISYSTEMLOC=/etc/dahdi/system.conf
. "$HOOK" chown
PATH="$T/estub:$PATH" chown_asterisk >/dev/null 2>"$T/engine.err"
echo "rc=$?"
# shellcheck disable=SC2086
{ [ -z "$files" ] || rm -f $files; [ -z "$dirs" ] || rmdir $dirs; }
cat "$STUBLOG"
EOF
if [ "$(id -u)" = 0 ]; then
	got=$(env T="$tmp" FNS="$fns" HOOK="$hook" STUBLOG="$tmp/engine.log" bash "$tmp/engine_run.sh" root 2>&1)
else
	got=$(env T="$tmp" FNS="$fns" HOOK="$hook" STUBLOG="$tmp/engine.log" unshare -r -m bash "$tmp/engine_run.sh" ns 2>&1)
fi
[[ $got == rc=0* ]]
check "engine chown_asterisk with the dahdiconfig hook and an existing /etc/dahdi, /etc/wanpipe: runs (rc=0)" $? "$got"
printf '%s\n' "$got" | grep -qxF 'chown|-h|asterisk:asterisk|/etc/dahdi/system.conf|'
check "engine chown_asterisk: the hook hands /etc/dahdi/system.conf to asterisk with chown -h" $? "$got"
etc_hits=$(printf '%s\n' "$got" | grep -E '\|/etc/(dahdi|wanpipe)(/[^|]*)?\|' |
	grep -vxF 'chown|-h|asterisk:asterisk|/etc/dahdi/system.conf|')
[ -z "$etc_hits" ]
check "engine chown_asterisk: nothing else under /etc/dahdi or /etc/wanpipe changes (root reads them)" $? "$etc_hits"

# --- postinst configure: los sistemas actualizados devuelven /etc/dahdi y /etc/wanpipe a root
# Hasta 2.12.0.34 el motor daba ambos árboles al usuario web. Un root falso (TLANIA_TEST_ROOT,
# solo con TLANIA_SCRIPTLET_TEST=1) donde todo es de un usuario no root (uid 1000, "asterisk")
# debe acabar de root, salvo system.conf; los enlaces cambian ellos mismos, nunca su destino.
# Como root (CI) se ejecuta directo; como usuario normal con unshare -r --map-auto (necesita
# /etc/subuid), que da los uid 1.. al espacio de nombres.
postinst="${IPBX_TEST_POSTINST:-$here/../../debian/tlaniapbx.postinst}"
cat >"$tmp/postinst_run.sh" <<'EOF'
set -u
r=$T/root
rm -rf "$r"; mkdir -p "$r/etc/dahdi/sub" "$r/etc/wanpipe" "$r/outside" "$T/pbin"
for f in system.conf init.conf modules sub/x; do echo x >"$r/etc/dahdi/$f"; done
echo x >"$r/etc/wanpipe/global.conf"; echo x >"$r/outside/target"
ln -s ../../outside/target "$r/etc/dahdi/link"
chown -hR 1000:1000 "$r/etc/dahdi" "$r/etc/wanpipe" "$r/outside"
printf '#!/bin/sh\nexit 0\n' >"$T/pbin/dpkg-trigger"; chmod 0755 "$T/pbin/dpkg-trigger"
run() { env TLANIA_SCRIPTLET_TEST=1 TLANIA_TEST_ROOT="$r" PATH="$T/pbin:$PATH" sh "$POSTINST" configure 2.12.0.35 2>&1; echo "rc=$?"; }
echo "== first"; run
echo "== owners"
(cd "$r" && find -P etc/dahdi etc/wanpipe outside -printf '%U:%G %p\n' | sort)
echo "== second"; run
# los uid del espacio de nombres no son del usuario que borra $tmp
rm -rf "$r"
EOF
if [ "$(id -u)" = 0 ]; then
	got=$(env T="$tmp" POSTINST="$postinst" bash "$tmp/postinst_run.sh" 2>&1)
else
	got=$(env T="$tmp" POSTINST="$postinst" unshare -r --map-auto bash "$tmp/postinst_run.sh" 2>&1)
fi
owners=$(printf '%s\n' "$got" | sed -n '/^== owners$/,/^== second$/p' | sed '1d;$d')
want='0:0 etc/dahdi
0:0 etc/dahdi/init.conf
0:0 etc/dahdi/link
0:0 etc/dahdi/modules
0:0 etc/dahdi/sub
0:0 etc/dahdi/sub/x
0:0 etc/wanpipe
0:0 etc/wanpipe/global.conf
1000:1000 etc/dahdi/system.conf
1000:1000 outside
1000:1000 outside/target'
[ "$owners" = "$want" ]
check "postinst configure: /etc/dahdi and /etc/wanpipe end root's except system.conf; a link's target is not touched" $? "$got"
first=$(printf '%s\n' "$got" | sed -n '/^== first$/,/^== owners$/p' | sed '1d;$d')
[ "$(printf '%s\n' "$first" | grep -c .)" = 2 ] && [[ $first == *"given back to root"* ]] && [[ $first == *rc=0 ]]
check "postinst configure: one log line when it changes something, exit 0" $? "$first"
second=$(printf '%s\n' "$got" | sed -n '/^== second$/,$p' | sed '1d')
[ "$second" = rc=0 ]
check "postinst configure again: nothing to change, silent, exit 0 (idempotent)" $? "$second"
got=$(env TLANIA_SCRIPTLET_TEST=1 TLANIA_TEST_ROOT="$tmp/empty" PATH="$tmp/pbin:$PATH" sh "$postinst" configure 2.12.0.35 2>&1; echo "rc=$?")
[ "$got" = rc=0 ]
check "postinst configure: no /etc/dahdi or /etc/wanpipe, nothing happens" $? "$got"

# --- envoltorio dahdi-service (DAHDIEXEC por defecto) ------------------------------
wrapper="${IPBX_TEST_DAHDI_SERVICE:-$here/../../dahdiconfig/bin/dahdi-service}"
layer=$(cd "$here/../../.." && pwd)/tlania-config_helpers
PSH=$layer/platform/platform.sh
DATA=$layer/platform/platform.d/debian13.conf
EL10=$layer/tests/fixtures/platform.d/test-el10.conf
if [ ! -f "$PSH" ] || [ ! -f "$DATA" ] || [ ! -f "$EL10" ]; then
	check "platform layer present: clone tlania-config_helpers next to tlaniaPBX ($layer)" 1
elif [ ! -f "$wrapper" ]; then
	check "dahdiconfig/bin/dahdi-service exists" 1
else
	printf '#!/bin/sh\necho "systemctl $*"\n' > "$stub/systemctl"; chmod 0755 "$stub/systemctl"
	sed -e "s#/usr/share/tlania/platform.sh#$PSH#g" -e "s#/usr/bin/systemctl#$stub/systemctl#g" "$wrapper" > "$tmp/dahdi-service"
	chmod 0755 "$tmp/dahdi-service"
	cp "$DATA" "$tmp/deb.conf"; cp "$EL10" "$tmp/el.conf"
	sed 's/^unit.dahdi=.*/unit.dahdi=evil/' "$DATA" > "$tmp/evil.conf"
	chmod 0644 "$tmp/deb.conf" "$tmp/el.conf" "$tmp/evil.conf"
	run_wrap() { # <como_root:0|1> <archivo de datos> args...
		local r=$1 f=$2 o rc
		shift 2
		if [ "$r" = 1 ]; then
			o=$(env TLANIA_PLATFORM_FILE="$f" $as_root sh "$tmp/dahdi-service" "$@" 2>"$tmp/wrap.err")
		else
			o=$(env TLANIA_PLATFORM_FILE="$f" $as_user sh "$tmp/dahdi-service" "$@" 2>"$tmp/wrap.err")
		fi
		rc=$?
		printf '%s|%s' "$rc" "$o"
	}
	for v in start stop restart reload status; do
		got=$(run_wrap 0 "$tmp/deb.conf" "$v")
		[ "$got" = "0|systemctl $v tlania-dahdi.service" ]
		check "dahdi-service $v: systemctl $v tlania-dahdi.service" $? "$got $(cat "$tmp/wrap.err")"
	done
	got=$(run_wrap 0 "$tmp/el.conf" stop)
	[ "$got" = "0|systemctl stop dahdi.service" ]
	check "dahdi-service: EL10 platform data, its own unit (dahdi.service)" $? "$got"
	got=$(run_wrap 0 "$tmp/evil.conf" start)
	[ "$got" = "0|systemctl start evil.service" ]
	check "dahdi-service: the unit comes from unit.dahdi of the platform data" $? "$got"
	for bad in '' enable disable mask --help -h 'start;id' 'start stop' 'status x'; do
		# shellcheck disable=SC2086  # la división de palabras produce los casos de argumentos adicionales
		got=$(run_wrap 0 "$tmp/deb.conf" $bad)
		[ "$got" = "2|" ] && grep -q 'usage' "$tmp/wrap.err"
		check "dahdi-service refuses '$bad' (exit 2, usage, systemctl not run)" $? "$got $(cat "$tmp/wrap.err")"
	done
	got=$(run_wrap 0 "$tmp/missing.conf" start)
	[[ $got == 2\|* ]] && [[ $got != *systemctl* ]]
	check "dahdi-service: no platform data, exit 2 and systemctl not run" $? "$got"
	got=$(run_wrap 1 "$tmp/evil.conf" start)
	[[ $got != *evil* ]]
	check "dahdi-service as root ignores TLANIA_PLATFORM_FILE" $? "$got"
fi

echo
if [ $failures -gt 0 ]; then
	echo "$failures assertion(s) failed"
	exit 1
fi
echo "all assertions passed"
