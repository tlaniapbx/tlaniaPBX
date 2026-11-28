#!/bin/bash
# Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
#
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-3.0-or-later
# T4/T5 etapa 1: extensiones GUITEST 7901-7903 y 7905-7907 creadas mediante el formulario de la GUI de tlaniaPBX
# (display=extensions, sesión de admin de Tlania desde web.sh). Los secretos son aleatorios, se guardan en el
# archivo 0600 $T45/secrets y se inyectan en el cuerpo del POST desde ese archivo, nunca por argv.
#   7901/7902 con buzón de voz (7901 graba llamadas internas), 7903/7907 simples,
#   7905 transport-tls + SRTP SDES, 7906 dispositivo "PJSIP WebRTC" (WSS, DTLS).
# 7904 se deja intacta: es el teléfono físico del laboratorio (PHONE_EXT, no un usuario GUITEST).
. ./lib.sh; need_tlania
touch $SEC; chmod 600 $SEC
for n in 7901 7902 7903 7905 7906 7907; do grep -q "^$n=" $SEC || echo "$n=Gt$(od -An -N8 -tx1 /dev/urandom | tr -d ' \n')" >> $SEC; done
n=$(mx "SELECT COUNT(*) FROM users WHERE extension BETWEEN '7900' AND '7999' AND name NOT LIKE 'GUITEST%' AND extension <> '$PHONE_EXT'")
[ "$n" = 0 ] || { echo "ABORT: foreign 79xx users"; exit 2; }
mkext() { # ext hardware [anulaciones del formulario...]
    local e=$1 hw=$2; shift 2
    [ -n "$(mx "SELECT 1 FROM users WHERE extension='$e'")" ] && { echo "exists $e"; return; }
    local Q="display=extensions&tech_hardware=$hw"
    web $W/en_$e.html "/admin/config.php?$Q" >/dev/null
    python3 $FP $W/en_$e.html frm_extensions extension=$e name="GUITEST $e" "$@" > $W/body
    python3 -c '
import sys, urllib.parse
b = open(sys.argv[1]).read(); s = open(sys.argv[2]).read().strip().split("=", 1)[1]
q = [(k, v) for k, v in urllib.parse.parse_qsl(b, keep_blank_values=True) if k != "devinfo_secret"]
open(sys.argv[1], "w").write(urllib.parse.urlencode(q + [("devinfo_secret", s)]))' $W/body <(grep "^$e=" $SEC)
    local code; code=$(web $W/ea_$e.html "/admin/config.php" -e "$U?$Q" -H 'Content-Type: application/x-www-form-urlencoded' --data-binary @$W/body)
    echo "add $e HTTP $code row=$(mx "SELECT CONCAT_WS('|',u.name,u.voicemail,d.tech) FROM users u JOIN devices d ON d.id=u.extension WHERE u.extension='$e'")"
}
VM="vm=enabled vmcontext=default attach=attach=no saycid=saycid=no envelope=envelope=no delete=delete=no"
mkext 7901 pjsip_generic $VM vmpwd=79011 recording_in_internal=recording_in_internal=always recording_out_internal=recording_out_internal=always
mkext 7902 pjsip_generic $VM vmpwd=79022
mkext 7903 pjsip_generic
mkext 7907 pjsip_generic
mkext 7905 pjsip_generic devinfo_transport=transport-tls devinfo_media_encryption=sdes
mkext 7906 webrtcpjsip_generic
apply && echo APPLIED
for e in 7901 7902 7903 7905 7906 7907; do
    echo "$e: $(ast "pjsip show endpoint $e" | grep -E "^ (transport|media_encryption|mailboxes|dtls_cert_file|context) " | tr -s ' ' | tr '\n' ';')"
done
ast "voicemail show users" | grep 79
