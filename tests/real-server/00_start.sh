#!/bin/bash
# Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
#
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-3.0-or-later
# Marca el inicio de una ejecución (ventana del conteo de denegaciones MAC de la etapa 10, grabaciones por limpiar) y verifica las herramientas.
# La marca es la época en $T45/start; en Debian también se escribe en el journal (etiqueta tlania-battery), de modo que
# la ventana de la etapa 10 (journalctl --since @mark) se pueda ubicar junto a las denegaciones que cuenta.
. ./lib.sh
date +%s > "$T45/start"
S=$(cat "$T45/start")
[ -x "$SIPP" ] || { echo "ABORT: $SIPP missing (vm.sh setup builds SIPp 3.7.3 from source)"; exit 2; }
audit_count() { if [ -r /var/log/audit/audit.log ]; then grep -c "$1" /var/log/audit/audit.log; else echo "n/a (no readable audit.log)"; fi; }
case $OS in
el) echo "start $(date -d @"$S" '+%F %T') ($OS); denied lines in audit.log so far: $(audit_count denied)" ;;
debian)
  logger -t tlania-battery "stage 00 start mark $S ($(date -d @"$S" '+%F %T'))" || { echo "ABORT: cannot write the start mark to the journal (logger)"; exit 2; }
  echo "start $(date -d @"$S" '+%F %T') ($OS); start mark written to the journal (journalctl -t tlania-battery)"
  echo "AppArmor DENIED so far: kernel journal of this boot $(journalctl -k -b -o cat --no-pager 2>/dev/null | grep -c 'apparmor="DENIED"'); audit.log $(audit_count 'apparmor="DENIED"')" ;;
esac
echo "Tlania installed: $( (need_tlania) >/dev/null && echo yes || echo 'no (stages 01-06, 09 and 11 will stop with ABORT)')"
