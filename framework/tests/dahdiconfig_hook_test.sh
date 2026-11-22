#!/usr/bin/env bash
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
#  - DAHDIEXEC por defecto (T14.7, D33) es /usr/libexec/tlaniapbx/dahdi-service: ejecuta
#    systemctl <verbo> sobre unit.dahdi de la capa de plataforma; acepta solo start, stop,
#    restart, reload y status, rechaza todo lo demás con estado 2 sin ejecutar nada, y como
#    root ignora TLANIA_PLATFORM_FILE. La capa viene del checkout hermano
#    ../tlania-config_helpers (la prueba falla si no está).
# Root se simula con unshare -r; chown es un stub que registra su argv.
#
# Usage: bash framework/tests/dahdiconfig_hook_test.sh
# Prints one PASS/FAIL line per assertion; exits 1 when any assertion fails.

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

# --- envoltorio dahdi-service (DAHDIEXEC por defecto, T14.7) ------------------------------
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
	run_wrap() { # <as_root:0|1> <data file> args...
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
		[ "$got" = "0|systemctl $v dahdi.service" ]
		check "dahdi-service $v: systemctl $v dahdi.service" $? "$got $(cat "$tmp/wrap.err")"
	done
	got=$(run_wrap 0 "$tmp/el.conf" stop)
	[ "$got" = "0|systemctl stop dahdi.service" ]
	check "dahdi-service: EL10 platform data, same unit" $? "$got"
	got=$(run_wrap 0 "$tmp/evil.conf" start)
	[ "$got" = "0|systemctl start evil.service" ]
	check "dahdi-service: the unit comes from unit.dahdi of the platform data" $? "$got"
	for bad in '' enable disable mask --help -h 'start;id' 'start stop' 'status x'; do
		# shellcheck disable=SC2086  # word splitting gives the extra-argument cases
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
