#!/usr/bin/env bash
# Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
#
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-3.0-or-later
#
# Prueba determinista de stop_asterisk() en amp_conf/bin/tlaniapbx_engine.
# Las funciones se extraen del script y se ejecutan contra stubs de
# pidof, asterisk, systemctl, killall y sleep, un escenario por subshell.
#
# Uso: bash framework/tests/engine_stop_test.sh
# Imprime una línea PASS/FAIL por cada aserción; termina con código 1 si alguna aserción falla.

here=$(cd "$(dirname "$0")" && pwd)
engine="$here/../amp_conf/bin/tlaniapbx_engine"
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

funcs="$tmp/funcs.sh"
for f in asterisk_systemd_unit asterisk_unit_restarts_on_clean_exit asterisk_running wait_asterisk_stop stop_asterisk; do
	sed -n "/^$f() {\$/,/^}\$/p" "$engine" >>"$funcs"
done

# run_scenario <nombre> [ASTSTOPTIMEOUT]: imprime "rc=<n> log=<log único ordenado>"
#   graceful    "core stop gracefully" detiene Asterisk
#   now         solo "core stop now" lo detiene
#   killable    solo killall lo detiene
#   unkillable  nada lo detiene
#   sysd        unidad systemd (Restart=no), la detención graceful funciona
#   sysdstuck   unidad systemd, solo "systemctl stop" lo detiene
#   sysdalways  unidad systemd con Restart=always, solo "systemctl stop" lo detiene
#   sysdsuccess unidad systemd con Restart=on-success, igual que sysdalways
#   sysdfailure unidad systemd con Restart=on-failure, la detención graceful funciona
run_scenario() {
	(
		SC=$1
		ST="$tmp/state.$SC"
		LOG="$tmp/log.$SC"
		: >"$LOG"
		echo running >"$ST"
		. "$funcs"
		PIDOF=pidof_stub
		ASTSTOPTIMEOUT=${2-6}
		ASTSTOPPOLLINT=2
		is_sysd() { case "$SC" in sysd*) return 0 ;; esac; return 1; }
		pidof_stub() { [ "$(cat "$ST")" = running ] && echo 1234; }
		sleep() { :; }
		call_hook() { echo "hook $1" >>"$LOG"; return 1; } # sin hooks: devuelve 1
		killall() { echo "killall $*" >>"$LOG"; [ "$SC" = unkillable ] || echo stopped >"$ST"; }
		systemctl() {
			echo "systemctl $*" >>"$LOG"
			case "$1" in
			cat) is_sysd ;;
			show)
				case "$SC" in
				sysdalways) echo Restart=always ;;
				sysdsuccess) echo Restart=on-success ;;
				sysdfailure) echo Restart=on-failure ;;
				sysd*) echo Restart=no ;;
				esac
				;;
			stop) echo stopped >"$ST"; return 0 ;;
			esac
		}
		command() { [ "$2" = systemctl ] && { is_sysd; return; }; builtin command "$@"; }
		asterisk_cmd() {
			echo "ast $*" >>"$LOG"
			case "$SC:$2" in
			graceful:"core stop gracefully" | sysd:"core stop gracefully" | sysdfailure:"core stop gracefully") echo stopped >"$ST" ;;
			now:"core stop now") echo stopped >"$ST" ;;
			esac
		}
		eval "$(declare -f stop_asterisk | sed 's#/usr/sbin/asterisk#asterisk_cmd#g')"
		eval "$(declare -f asterisk_systemd_unit | sed 's#\[ -d /run/systemd/system \] || return 1#true#')"
		(stop_asterisk) >/dev/null 2>&1
		rc=$?
		echo "rc=$rc log=$(sort -u "$LOG" | grep -v '^systemctl \(cat\|show\)' | tr '\n' ' ')"
	)
}

[ -s "$funcs" ] && grep -q '^stop_asterisk() {$' "$funcs"
check "stop_asterisk extracted from tlaniapbx_engine" $?
grep -q '^asterisk_unit_restarts_on_clean_exit() {$' "$funcs"
check "asterisk_unit_restarts_on_clean_exit defined" $?

expect() { # nombre, subcadena(s) esperada(s) separadas por |, subcadena prohibida
	local got
	got=$(run_scenario "$1" "${4-6}")
	local ok=0 want
	IFS='|' read -ra want <<<"$2"
	for w in "${want[@]}"; do
		[[ $got == *"$w"* ]] || ok=1
	done
	if [ -n "$3" ] && [[ $got == *"$3"* ]]; then
		ok=1
	fi
	check "$1${4+ (ASTSTOPTIMEOUT='$4')}: ${2//|/, }${3:+, no '$3'}" $ok "got: $got"
}

expect graceful    "rc=0 |ast -rx core stop gracefully|hook stop_asterisk" "core stop now"
expect now         "rc=0 |ast -rx core stop now|hook stop_asterisk" "killall"
expect killable    "rc=0 |killall -9 asterisk|hook stop_asterisk"
expect unkillable  "rc=1 |killall -9 asterisk" "hook"
expect sysd        "rc=0 |ast -rx core stop gracefully|systemctl stop asterisk.service|hook stop_asterisk" "core stop now"
expect sysdstuck   "rc=0 |ast -rx core stop now|systemctl stop asterisk.service|hook stop_asterisk" "killall"
expect sysdfailure "rc=0 |ast -rx core stop gracefully|systemctl stop asterisk.service|hook stop_asterisk"
expect sysdalways  "rc=0 |systemctl stop asterisk.service|hook stop_asterisk" "ast -rx"
expect sysdsuccess "rc=0 |systemctl stop asterisk.service|hook stop_asterisk" "ast -rx"
# un tiempo de espera vacío (amportal.conf editado a mano) vuelve a 120 s, nunca entra en un bucle infinito
expect unkillable  "rc=1 |killall -9 asterisk" "hook" ""

echo
if [ $failures -gt 0 ]; then
	echo "$failures assertion(s) failed"
	exit 1
fi
echo "all assertions passed"
