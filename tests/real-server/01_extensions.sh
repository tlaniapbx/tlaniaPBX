#!/bin/bash
# T4/T5 stage 1: GUITEST extensions 7901-7903 and 7905-7907 created through the issabelPBX GUI form
# (display=extensions, Issabel admin session from web.sh). Secrets are random, kept in the
# 0600 file $T45/secrets and injected into the POST body from that file, never through argv.
#   7901/7902 voicemail (7901 records internal calls), 7903/7907 plain,
#   7905 transport-tls + SDES SRTP, 7906 "PJSIP WebRTC" device (WSS, DTLS).
# 7904 is left alone: it is the lab's physical phone (PHONE_EXT, not a GUITEST user).
. ./lib.sh
touch $SEC; chmod 600 $SEC
for n in 7901 7902 7903 7905 7906 7907; do grep -q "^$n=" $SEC || echo "$n=Gt$(od -An -N8 -tx1 /dev/urandom | tr -d ' \n')" >> $SEC; done
n=$(mx "SELECT COUNT(*) FROM users WHERE extension BETWEEN '7900' AND '7999' AND name NOT LIKE 'GUITEST%' AND extension <> '$PHONE_EXT'")
[ "$n" = 0 ] || { echo "ABORT: foreign 79xx users"; exit 2; }
mkext() { # ext hardware [form overrides...]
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
