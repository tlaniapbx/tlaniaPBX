#!/bin/bash
# Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
#
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-3.0-or-later
# shellcheck disable=SC2319,SC2034  # check toma el estado de la prueba inmediata anterior; el límite lo leen los helpers evaluados con eval
# La prueba de cola de la etapa 05 (tests/real-server/05_telephony.sh, QUEUE 7920) mide el tiempo
# desde ENTERQUEUE hasta CONNECT en queue_log y falla por encima de QUEUE_CONNECT_MAX segundos (3 por
# omisión), de modo que se reporta una detención del lado de la PBX en lugar de quedar absorbida por
# la espera más larga de quien llama (e208761c, 12 s). Los helpers se leen del propio 05_telephony.sh
# (sin servidor ni Asterisk).
# Uso: bash tests/real-server/queue_wait_test.sh
here=$(cd "$(dirname "$0")" && pwd)
S=$here/real-server/05_telephony.sh
fails=0 n=0
check() { n=$((n + 1)); if [ "$2" = 0 ]; then echo "PASS: $1"; else echo "FAIL: $1${3:+ — $3}"; fails=$((fails + 1)); fi; }
fn=$(sed -n '/^queue_wait()/,/^}/p; /^queue_verdict()/,/^}/p' "$S")
[ -n "$fn" ] && eval "$fn"
type queue_wait >/dev/null 2>&1 && type queue_verdict >/dev/null 2>&1
check "05_telephony.sh defines queue_wait and queue_verdict" $? "$fn"
grep -q '^QUEUE_CONNECT_MAX=\${QUEUE_CONNECT_MAX:-3}$' "$S"
check "the limit is QUEUE_CONNECT_MAX, default 3 s" $?
grep -q 'queue_verdict "\$rc" "\$ql"' "$S"
check "the QUEUE 7920 check uses queue_verdict" $?

# queue_log lines: epoch|callid|queue|agent|event|data...
t=1764300000
ok_log="$t|1764300000.11|7920|NONE|ENTERQUEUE||7901|1
$t|1764300000.11|7920|Local/7903@from-queue/n|CONNECT|0|1764300000.12|0"
stall_log="$t|1764300000.11|7920|NONE|ENTERQUEUE||7901|1
$((t + 5))|1764300000.11|7920|Local/7903@from-queue/n|CONNECT|5|1764300000.12|2"
# rc2 VM 202 red pass 2: the member rang late and the caller hung up (no CONNECT)
abandon_log="$t|1764300000.11|7920|NONE|ENTERQUEUE||7901|1
$((t + 6))|1764300000.11|7920|Local/7903@from-queue/n|RINGCANCELED|3488
$((t + 6))|1764300000.11|7920|NONE|ABANDON|1|1|6"
edge_log="$t|1764300000.11|7920|NONE|ENTERQUEUE||7901|1
$((t + 3))|1764300000.11|7920|Local/7903@from-queue/n|CONNECT|3|1764300000.12|1"

QUEUE_CONNECT_MAX=3
[ "$(queue_wait <<< "$ok_log")" = 0 ] && [ "$(queue_verdict 0 "$ok_log")" = 0 ]
check "member answered in the same second: wait 0, PASS" $?
[ "$(queue_wait <<< "$stall_log")" = 5 ] && [ "$(queue_verdict 0 "$stall_log")" = 1 ]
check "CONNECT 5 s after ENTERQUEUE (a PBX stall the 12 s hold would hide): FAIL" $? "$(queue_wait <<< "$stall_log")"
[ "$(queue_verdict 0 "$edge_log")" = 0 ]
check "exactly the limit (3 s): PASS" $?
[ -z "$(queue_wait <<< "$abandon_log")" ] && [ "$(queue_verdict 0 "$abandon_log")" = 1 ]
check "ENTERQUEUE without CONNECT (abandoned): no wait, FAIL" $?
[ "$(queue_verdict 1 "$ok_log")" = 1 ]
check "the caller's SIPp failed (rc 1): FAIL" $?
QUEUE_CONNECT_MAX=6
[ "$(queue_verdict 0 "$stall_log")" = 0 ]
check "QUEUE_CONNECT_MAX=6 overrides the limit: the 5 s wait passes" $?
echo "RESUMEN PASS=$((n - fails)) FAIL=$fails"
[ "$fails" = 0 ]
