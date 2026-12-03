#!/usr/bin/env bash
# Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
#
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-3.0-or-later
#
# Prueba de regresión de los hallazgos de ShellCheck corregidos en los scripts de shell entregados:
#  - dahdiconfig/bin/tlaniapbx_engine_hook_dahdiconfig: "[ -f $DAHDIEXEC ]"
#    con un DAHDIEXEC vacío o sin definir es "[ -f ]", que es verdadero, así que el hook
#    ejecutaba "$DAHDIEXEC stop", es decir, un comando literalmente llamado "stop" (SC2086);
#    el hook de chown igualmente cambiaba el propietario de archivos cuyo ajuste *_LOC estaba vacío, y
#    la salida de wanrouter iba a un archivo "wanrouter_tmp" en el directorio actual.
#  - framework/start_asterisk: check_asterisk() probaba la longitud de la salida de pidof
#    == "0", lo cual nunca ocurre (sin asterisk = salida vacía), así que un
#    arranque fallido siempre se informaba como "Asterisk Started".
#  - tests/sipp/mission_scenarios.sh: cd sin "|| exit" (SC2164).
# Las funciones se ejecutan contra comandos simulados que registran su argv.
#
# Uso: bash framework/tests/static_analysis_shell_test.sh [repo-root]
# Imprime una línea PASS/FAIL por cada aserción; termina con código 1 si alguna aserción falla.

here=$(cd "$(dirname "$0")" && pwd)
root=${1:-$here/../..}
hook="$root/dahdiconfig/bin/tlaniapbx_engine_hook_dahdiconfig"
startast="$root/framework/start_asterisk"
sipp="$root/tests/sipp/mission_scenarios.sh"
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
	sed -n "/^$2() {\$/,/^}\$/p;/^function $2() {\$/,/^}\$/p" "$1"
}

# los comandos simulados registran su nombre y argv en $tmp/log
mkdir -p "$tmp/bin" "$tmp/cwd"
for c in start stop chown which killall pidof sleep wanrouter dahdi; do
	cat >"$tmp/bin/$c" <<EOF
#!/bin/sh
echo "$c \$*" >>"$tmp/log"
case "$c" in which) [ "\$1" = wanrouter ] && [ -n "\$STUB_WANROUTER" ] && { echo "$tmp/bin/wanrouter"; exit 0; }; exit 1;; esac
case "$c" in wanrouter) echo "wanrouter output"; exit 0;; esac
exit 0
EOF
	chmod +x "$tmp/bin/$c"
done

run_hook() { # función, asignaciones de entorno...
	local fn=$1; shift
	: >"$tmp/log"
	(cd "$tmp/cwd" && env -i PATH="$tmp/bin:/usr/bin:/bin" "$@" \
		bash -c "$(extract "$hook" dahdiconfig_enabled)
$(extract "$hook" dahdiconfig_trusted_path)
$(extract "$hook" dahdiconfig_run_exec)
$(extract "$hook" dahdiconfig_start_it_up)
$(extract "$hook" "$fn")
$fn" >"$tmp/out" 2>&1)
}

# 1. un DAHDIEXEC vacío no debe ejecutar un comando llamado "stop" / "start"
run_hook stop_asterisk_hook_dahdiconfig DAHDIEXEC=
grep -q '^stop' "$tmp/log"
check "dahdi hook: empty DAHDIEXEC does not run 'stop'" $((! $?)) "$(cat "$tmp/log")"
run_hook dahdiconfig_start_it_up DAHDIEXEC=
grep -q '^start' "$tmp/log"
check "dahdi hook: empty DAHDIEXEC does not run 'start'" $((! $?)) "$(cat "$tmp/log")"

# 2. un DAHDIEXEC real se sigue ejecutando
run_hook stop_asterisk_hook_dahdiconfig DAHDIEXEC="$tmp/bin/dahdi"
grep -qx 'dahdi stop' "$tmp/log"
check "dahdi hook: DAHDIEXEC set runs '\$DAHDIEXEC stop'" $? "$(cat "$tmp/log")"

# 3. los ajustes *_LOC vacíos no cambian el propietario de nada
run_hook chown_asterisk_hook_dahdiconfig DAHDISYSTEMLOC= DAHDIMODPROBELOC= DAHDIMODULESLOC= \
	AMPASTERISKUSER=asterisk AMPASTERISKGROUP=asterisk
grep -q '^chown' "$tmp/log"
check "dahdi hook: empty *_LOC settings chown nothing" $((! $?)) "$(cat "$tmp/log")"
touch "$tmp/system.conf"
# (DAHDIEXEC definido: el módulo está instalado; -h: un enlace en sí, no su destino)
run_hook chown_asterisk_hook_dahdiconfig DAHDISYSTEMLOC="$tmp/system.conf" DAHDIEXEC="$tmp/bin/dahdi" \
	AMPASTERISKUSER=asterisk AMPASTERISKGROUP=asterisk
grep -qx 'chown -h asterisk:asterisk /etc/dahdi/system.conf' "$tmp/log"
check "dahdi hook: existing DAHDISYSTEMLOC is still chowned" $? "$(cat "$tmp/log")"

# 4. la salida de wanrouter se captura sin un archivo temporal en el
# directorio actual, así que funciona desde un cwd no escribible (amportal se ejecuta desde cualquier lugar)
chmod 555 "$tmp/cwd"
run_hook dahdiconfig_start_it_up STUB_WANROUTER=1 DAHDIEXEC="$tmp/bin/dahdi"
chmod 755 "$tmp/cwd"
grep -qx 'wanrouter start' "$tmp/log" && grep -qx 'wanrouter output' "$tmp/out"
check "dahdi hook: wanrouter start works from an unwritable cwd" $? "$(cat "$tmp/log" "$tmp/out")"

# 5. el check_asterisk de start_asterisk informa un arranque fallido (pidof no imprime nada)
: >"$tmp/log"
out=$(env -i PATH="$tmp/bin:/usr/bin:/bin" bash -c "$(extract "$startast" asterisk_running)
$(extract "$startast" check_asterisk)
check_asterisk; echo CONTINUED" 2>&1)
case "$out" in *"Asterisk could not start!"*) r=0 ;; *) r=1 ;; esac
check "start_asterisk: check_asterisk detects asterisk not running" $r "$out"

# 6. ...y permanece en silencio mientras asterisk se ejecuta
printf '#!/bin/sh\necho 1234\n' >"$tmp/bin/pidof"
out=$(env -i PATH="$tmp/bin:/usr/bin:/bin" bash -c "$(extract "$startast" asterisk_running)
$(extract "$startast" check_asterisk)
check_asterisk; echo CONTINUED" 2>&1)
[ "$out" = "CONTINUED" ]
check "start_asterisk: check_asterisk passes while asterisk runs" $? "$out"

# 7. sin cd suelto en el script de misión de SIPp
grep -nE '^[[:space:]]*cd [^|]*$' "$sipp" >"$tmp/cd" 2>/dev/null
check "mission_scenarios.sh: every cd is guarded" $(( $(wc -l <"$tmp/cd") > 0 )) "$(cat "$tmp/cd")"

for f in "$hook" "$startast" "$sipp"; do
	bash -n "$f"
	check "bash -n ${f#"$root"/}" $?
done

[ "$failures" -eq 0 ] || exit 1
exit 0
