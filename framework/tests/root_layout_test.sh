#!/usr/bin/env bash
# Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
#
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-3.0-or-later
#
# Prueba determinista de lo que root ejecuta desde amp_conf/sbin/amportal y
# amp_conf/bin/tlaniapbx_engine. AMPBIN (/var/lib/asterisk/bin), AMPWEBROOT
# y /etc/tlaniapbx.conf son escribibles por el usuario asterisk, por lo que:
#  - amportal ejecuta solo el /usr/libexec/tlaniapbx/tlaniapbx_engine propiedad de root
#    y ejecuta /usr/libexec/tlaniapbx/gen_amp_conf.php como el usuario asterisk;
#  - el motor ejecuta las herramientas de AMPBIN y el PHP que incluye tlaniapbx.conf como el
#    usuario asterisk (run_as_asterisk), nunca como root;
#  - el paquete .deb ($TLANIA_DEB_DIR; la prueba falla si no está definido) instala ambos
#    scripts root:root 0755 en /usr/libexec/tlaniapbx.
# run_as_asterisk se extrae de cada script y se ejecuta contra comandos simulados runuser,
# su, setsid e id que registran su argv.
#
# Uso: bash framework/tests/root_layout_test.sh
# Imprime una línea PASS/FAIL por cada aserción; termina con código 1 si alguna aserción falla.

here=$(cd "$(dirname "$0")" && pwd)
amportal="$here/../amp_conf/sbin/amportal"
engine="$here/../amp_conf/bin/tlaniapbx_engine"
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

# comandos simulados: id conoce a asterisk (998), pbx (1500) y root (0). En un sistema
# instalado, run_as_asterisk exige que asterisk sea el dueño de /etc/amportal.conf: el uid
# simulado de asterisk es entonces el del dueño de ese archivo
ast_uid=998
[ -e /etc/amportal.conf ] && ast_uid=$(stat -c %u /etc/amportal.conf)
mkdir -p "$tmp/with_runuser" "$tmp/with_su" "$tmp/no_setsid"
cat >"$tmp/id" <<EOF
#!/bin/sh
case "\$1" in -u|-g) ;; *) exit 1 ;; esac
case "\$2" in
	asterisk) echo $ast_uid ;;
	pbx) echo 1500 ;;
	root|toor) echo 0 ;;
	*) echo "id: \$2: no such user" >&2; exit 1 ;;
esac
EOF
printf '#!/bin/sh\nprintf "%%s|" runuser "$@" >>"$STUBLOG"\n' >"$tmp/runuser"
printf '#!/bin/sh\nprintf "%%s|" su "$@" >>"$STUBLOG"\n' >"$tmp/su"
printf '#!/bin/sh\nprintf "%%s|" setsid "$@" >>"$STUBLOG"\n' >"$tmp/setsid"
chmod +x "$tmp/id" "$tmp/runuser" "$tmp/su" "$tmp/setsid"
cp "$tmp/id" "$tmp/runuser" "$tmp/setsid" "$tmp/with_runuser/"
cp "$tmp/id" "$tmp/su" "$tmp/setsid" "$tmp/with_su/"
cp "$tmp/id" "$tmp/runuser" "$tmp/su" "$tmp/no_setsid/"
# el stat real: run_as_asterisk lee el dueño de /etc/amportal.conf cuando existe
for d in with_runuser with_su no_setsid; do ln -s "$(command -v stat)" "$tmp/$d/stat"; done

# --- run_as_asterisk en cada script ------------------------------------------
for script in "$amportal" "$engine"; do
	name=$(basename "$script")
	fn="$tmp/raa.$name"
	extract "$script" run_as_asterisk >"$fn"
	[ -s "$fn" ]
	check "$name: run_as_asterisk defined" $?

	# run <dir PATH> <AMPASTERISKUSER o -unset> <comando...>: "rc=<n> log=<argv>"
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
	got=$(run with_runuser -unset /usr/libexec/tlaniapbx/gen_amp_conf.php)
	[ "$got" = "rc=0 log=setsid|-w|runuser|-u|asterisk|--|/usr/libexec/tlaniapbx/gen_amp_conf.php|" ]
	check "$name: default user asterisk through setsid -w runuser" $? "got: $got"
	got=$(run with_runuser -unset /var/lib/asterisk/bin/module_admin reload "a b")
	[ "$got" = "rc=0 log=setsid|-w|runuser|-u|asterisk|--|/var/lib/asterisk/bin/module_admin|reload|a b|" ]
	check "$name: arguments kept literally" $? "got: $got"
	if [ ! -e /etc/amportal.conf ]; then
		# AMPASTERISKUSER viene de los ajustes: otra cuenta se rechaza
		got=$(run with_runuser pbx /var/lib/asterisk/bin/module_admin reload)
		[ "$got" = "rc=126 log=" ]
		check "$name: an AMPASTERISKUSER other than asterisk is refused without /etc/amportal.conf" $? "got: $got"
	fi
	got=$(run with_su -unset /usr/libexec/tlaniapbx/gen_amp_conf.php x)
	[ "$got" = "rc=0 log=setsid|-w|su|-s|/bin/sh|-c|exec \"\$0\" \"\$@\"|asterisk|/usr/libexec/tlaniapbx/gen_amp_conf.php|x|" ]
	check "$name: setsid -w su -s /bin/sh when runuser is missing" $? "got: $got"
	# sin setsid el comando conservaría la terminal de root: se rechaza
	got=$(run no_setsid -unset /usr/libexec/tlaniapbx/gen_amp_conf.php)
	[ "$got" = "rc=126 log=" ] && [ -s "$tmp/err" ]
	check "$name: refuses to run without setsid (root's terminal), runs nothing" $? "got: $got"
	for bad in root toor 'x;touch y' nosuchuser '-r'; do
		got=$(run with_runuser "$bad" /bin/true)
		[ "$got" = "rc=126 log=" ] && [ -s "$tmp/err" ]
		check "$name: refuses user '$bad' (uid 0, unknown or not a name), runs nothing" $? "got: $got"
	done
done

# las dos copias no deben divergir
diff <(extract "$amportal" run_as_asterisk) <(extract "$engine" run_as_asterisk) >/dev/null
check "run_as_asterisk is identical in amportal and tlaniapbx_engine" $?

# --- amportal ejecuta solo las copias de /usr/libexec ------------------------------
# toda línea que nombra tlaniapbx_engine o gen_amp_conf.php fuera de los comentarios
lines=$(grep -v '^[[:space:]]*#' "$amportal" | grep -E 'tlaniapbx_engine|gen_amp_conf')
! printf '%s\n' "$lines" | grep -qE 'AMPBIN|ASTVARLIBDIR|/var/lib/asterisk'
check "amportal: no tlaniapbx_engine/gen_amp_conf path from AMPBIN" $? "$lines"
! grep -q 'gen_amp_conf_dir' "$amportal"
check "amportal: AMPBIN lookup for gen_amp_conf.php removed" $?
grep -qx 'IPBX_LIBEXEC=/usr/libexec/tlaniapbx' "$amportal"
check "amportal: IPBX_LIBEXEC is the fixed /usr/libexec/tlaniapbx" $?
grep -qE '^[[:space:]]*if ! load_amp_conf_settings run_as_asterisk "\$IPBX_LIBEXEC/gen_amp_conf.php"; then$' "$amportal"
check "amportal: gen_amp_conf.php runs through run_as_asterisk" $?
grep -qE '^[[:space:]]*"\$IPBX_LIBEXEC/tlaniapbx_engine" "\$@"$' "$amportal"
check "amportal: runs \$IPBX_LIBEXEC/tlaniapbx_engine" $?

# motor ausente: error claro, salida != 0, no se ejecuta nada más
tailfn=$(sed -n '/^# ejecutar el engine propiedad de root$/,$p' "$amportal")
[ -n "$tailfn" ]
check "amportal: engine call block found" $?
got=$(
	exec 2>&1
	IPBX_LIBEXEC="$tmp/nolibexec"
	echotr() { printf '%s' "$1"; }
	eval "$tailfn"
)
rc=$?
[ $rc -ne 0 ] && [[ $got == *"$tmp/nolibexec/tlaniapbx_engine"* ]]
check "amportal: missing engine -> error naming the path, exit != 0" $? "rc=$rc got: $got"
mkdir -p "$tmp/libexec"
printf '#!/bin/sh\necho "engine $*"\n' >"$tmp/libexec/tlaniapbx_engine"
chmod +x "$tmp/libexec/tlaniapbx_engine"
got=$(
	exec 2>&1
	IPBX_LIBEXEC="$tmp/libexec"
	set -- restart now
	echotr() { printf '%s' "$1"; }
	eval "$tailfn"
)
[ "$got" = "engine restart now" ]
check "amportal: runs the libexec engine with the arguments" $? "got: $got"

# --- el motor: nada de AMPBIN ni de tlaniapbx.conf se ejecuta como root ---------
code=$(grep -v '^[[:space:]]*#' "$engine")
bad=$(printf '%s\n' "$code" | grep -E '\$\{?AMPBIN\}?/(module_admin|tlaniapbx_setting|retrieve_conf)' | grep -v 'run_as_asterisk "\$AMPBIN/')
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

# --- el paquete .deb instala ambos scripts root:root en /usr/libexec/tlaniapbx ---------
# shellcheck source=../../tests/lib/deb.sh
. "$here/../../tests/lib/deb.sh"
if deb_open; then
	for f in tlaniapbx_engine gen_amp_conf.php; do
		[ "$(deb_entry "/usr/libexec/tlaniapbx/$f")" = "-rwxr-xr-x root/root" ]
		check "deb: /usr/libexec/tlaniapbx/$f is root:root 0755" $? "$(deb_entry "/usr/libexec/tlaniapbx/$f")"
		deb_cat "/usr/libexec/tlaniapbx/$f" | cmp -s - "$here/../amp_conf/bin/$f"
		check "deb: /usr/libexec/tlaniapbx/$f is amp_conf/bin/$f" $?
	done
	[ "$(deb_entry /usr/libexec/tlaniapbx)" = "drwxr-xr-x root/root" ]
	check "deb: /usr/libexec/tlaniapbx is root:root 0755" $? "$(deb_entry /usr/libexec/tlaniapbx)"
	deb_close
else
	check "deb: built package readable" 1 "$DEB_ERR"
fi

# --- install_amp: sin ejecución como root del motor de AMPBIN ---------------------------
! grep -qE 'exec\(\$amp_conf\["AMPBIN"\]\."/tlaniapbx_engine' "$installamp"
check "install_amp: does not run the AMPBIN copy of tlaniapbx_engine" $?

# --- hooks: como root solo cargan archivos propiedad de root, no escribibles por grupo/otros ---
mkdir -p "$tmp/hooks"
printf 'echo LOADED_A\n' >"$tmp/hooks/tlaniapbx_engine_hook_a"
printf 'echo LOADED_B\n' >"$tmp/hooks/tlaniapbx_engine_hook_b"
chmod 644 "$tmp/hooks/tlaniapbx_engine_hook_a"
chmod 666 "$tmp/hooks/tlaniapbx_engine_hook_b"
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
