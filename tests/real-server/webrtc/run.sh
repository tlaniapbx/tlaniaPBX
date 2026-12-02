#!/bin/bash
# Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
#
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-3.0-or-later
# Prueba de WebRTC con un navegador real contra la VM: registra la extensión 7906 ("PJSIP WebRTC" que crea
# la etapa 01 de la batería) por WSS y llama al *43 (eco), comprobando ICE y DTLS-SRTP.
# Corre en ESTA máquina (necesita chromium y node), no en la VM. Uso:
#   VM=<servidor> VMUSER=<usuario-con-sudo> SSHPASS_FILE=<archivo 0600> ./vm.sh setup 00 01   # una vez, crea las extensiones
#   VM=<servidor> VMUSER=<usuario-con-sudo> SSHPASS_FILE=<archivo 0600> ./webrtc/run.sh        # la prueba
#   VM=... ./vm.sh setup 09                                            # limpieza
# La clave de la 7906 se lee de la VM a un archivo 0600 y de ahí a una variable de entorno: nunca va por argv.
set -u
cd "$(dirname "$0")" || exit 1
[ -n "${SSHPASS_FILE:-}" ] && { SSHPASS=$(head -n1 "$SSHPASS_FILE") || exit 2; export SSHPASS; }   # contraseña desde un archivo 0600
: "${VM:?falta VM}" "${VMUSER:?falta VMUSER}" "${SSHPASS:?falta SSHPASS}"
command -v chromium >/dev/null || { echo "falta chromium"; exit 2; }
[ -d node_modules ] || npm ci --no-audit --no-fund --ignore-scripts || exit 2
[ -f jssip.bundle.js ] || npm run build || exit 2
umask 077
sshpass -e ssh -o PubkeyAuthentication=no "$VMUSER@$VM" "sudo -S -p '' sed -n 's/^7906=//p' ${TLANIA_INSTALL_DIR:-/root/tlania-install}/t45/secrets" <<< "$SSHPASS" 2>/dev/null | tr -d '\n' > .s7906
[ -s .s7906 ] || { echo "no se pudo leer la clave de la 7906 (¿corrió la etapa 01?)"; exit 2; }
WS_EXT=7906 WS_SECRET=$(cat .s7906) node test.js "$VM"
rc=$?
rm -f .s7906
exit $rc
