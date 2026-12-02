#!/bin/bash
# Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
#
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-3.0-or-later
# Llamada interna 7901->7902 (dos UA de SIPp), filas de CDR + CEL, grabación de llamada (7901 tiene
# "record internal: always" configurado en la GUI): archivo en /var/spool/asterisk/monitor, MixMonitor en el log.
. ./lib.sh; need_tlania
for e in 7902 7903 7907; do online $e && echo "online $e" || echo "NOT online $e"; done
LOG0=$(logmark); T0=$(date '+%F %T')
rc=$(scall uac_call.xml 7901 7902)
# Asterisk escribe la fila de CDR después de colgar, y más tarde en un equipo cargado: se consulta
# repetidamente (con límite) en lugar de leerla tras una pausa fija
cdr_row() { cdr=$(cdrq "SELECT CONCAT_WS('|',src,dst,disposition,billsec,dstchannel,recordingfile,uniqueid,linkedid) FROM cdr WHERE calldate>='$T0' AND src='7901' AND dst='7902' ORDER BY calldate DESC LIMIT 1"); [ -n "$cdr" ]; }
cdr=""; wait_until 30 cdr_row || echo "no CDR row for 7901->7902 after 30 s"
echo "cdr: $cdr"
IFS='|' read -r _ _ disp bs dch rf _ lid <<< "$cdr"
check "CALL 7901->7902 answered (sipp rc=$rc) CDR ANSWERED billsec>0 dstchannel PJSIP/7902" "$([ "$rc" = 0 ] && [ "$disp" = ANSWERED ] && [ "${bs:-0}" -gt 0 ] && [[ "$dch" == PJSIP/7902-* ]] && echo 0 || echo 1)" "$cdr; $(tail -2 $W/call_7901.log|tr '\n' ' ')"
# LINKEDID_END es el último evento CEL de la llamada: se espera de la misma manera
cel_done() { cel=$(cdrq "SELECT GROUP_CONCAT(DISTINCT eventtype ORDER BY id) FROM cel WHERE linkedid='$lid'"); echo "$cel" | grep -q LINKEDID_END; }
cel=""; [ -n "$lid" ] && wait_until 30 cel_done
check "CEL events for linkedid $lid" "$(echo "$cel" | grep -q CHAN_START && echo "$cel" | grep -q ANSWER && echo "$cel" | grep -q BRIDGE_ENTER && echo "$cel" | grep -q LINKEDID_END && echo 0 || echo 1)" "cel='$cel'"
f=$(find /var/spool/asterisk/monitor -name "$rf" -newermt "$T0" 2>/dev/null | head -1)
sz=$(stat -c %s "$f" 2>/dev/null || echo 0)
check "RECORDING (GUI 'record internal always' on 7901): $rf ${sz}B, MixMonitor in log" "$([ -n "$rf" ] && [ "$sz" -gt 2000 ] && logslice $LOG0 | grep -q "MixMonitor" && echo 0 || echo 1)" "rf='$rf' file='$f' size=$sz"
ls -la "$f" 2>/dev/null; [ "$OS" = el ] && ls -Z "$f" 2>/dev/null | awk '{print $1}'   # SELinux label: EL only
summary
