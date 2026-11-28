#!/bin/bash
# Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
#
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-3.0-or-later
# T5 transporte: TLS en el puerto transport-tls (pjsipsettings tlsbindport), SDES-SRTP sobre TLS,
# WebRTC sobre WSS :8089/ws (ws_sip.py, cliente WebSocket de la biblioteca estándar), AMI (ami.py, AMPMGRUSER desde
# /etc/amportal.conf, nunca impreso), loopback IAX2 mediante un par [gtiaxloop] temporal en
# iax_custom.conf (solo host=127.0.0.1; el archivo se restaura después).
. ./lib.sh; need_tlania
TLSP=$(mx "SELECT data FROM pjsipsettings WHERE keyword='tlsbindport'"); TLSP=${TLSP:-5067}
cd $W || exit 2; [ -s tlsc.pem ] || openssl req -x509 -newkey rsa:2048 -nodes -keyout tlsc.key -out tlsc.pem -days 2 -subj '/CN=guitest-sipp-client' 2>/dev/null
echo "== TLS listener: $(ss -lnt | grep -c ":$TLSP ") on :$TLSP; firewall SIP-TLS rule port: $(sqlite3 /var/www/db/iptables.db "select details from port where name='SIP-TLS'" 2>/dev/null)"
hs=$(timeout 6 openssl s_client -connect 127.0.0.1:$TLSP </dev/null 2>&1 | grep -E '^ *Protocol *:|^subject=|New, ' | tr -s ' ' | tr '\n' ' ')
check "TLS handshake on transport-tls :$TLSP ($hs)" "$(grep -qE 'TLSv1\.[23]' <<< "$hs" && echo 0 || echo 1)" "$hs"
TLSA="-t l1 -tls_cert $W/tlsc.pem -tls_key $W/tlsc.key"
x=$(xmlfor tls_register.xml 7905); rc=$(timeout 30 $SIPP -sf $x $TLSA -inf "$(infof 7905)" -i 127.0.0.1 -p "$(sport 7905)" -m 1 -timeout 15s 127.0.0.1:$TLSP >$W/tlsreg.log 2>&1; echo $?)
ct=$(ast "pjsip show contacts" | grep -oE "7905/sip:7905@127.0.0.1:[0-9]+;transport=[A-Za-z]+")
check "TLS REGISTER 7905 (GUI endpoint transport-tls, digest) → contact over TLS" "$([ $rc = 0 ] && grep -qi 'transport=tls' <<< "$ct" && echo 0 || echo 1)" "rc=$rc contact='$ct' $(tail -2 $W/tlsreg.log | tr '\n' ' ')"
LOG0=$(logmark)
x=$(xmlfor srtp_call.xml 7905); (timeout 40 $SIPP -sf $x $TLSA -i 127.0.0.1 -p "$(sport 7905 2)" -mp "$(mport 7905 2)" -m 1 -timeout 25s -s '*43' -key caller 7905 127.0.0.1:$TLSP >$W/srtp.log 2>&1; echo $? > $W/srtp.rc) &
sleep 4; ch=$(ours | grep '^PJSIP/7905-' | head -1); sec=$(python3 $T45/ami.py Getvar Channel=$ch 'Variable=CHANNEL(rtp,secure,audio)' | grep -o 'Value=[^ |]*'); wait; rc=$(cat $W/srtp.rc)
check "SRTP (SDES) call over TLS 7905→*43: 200 with RTP/SAVP + a=crypto, CHANNEL(rtp,secure,audio)=1" "$([ "$rc" = 0 ] && [ "$sec" = Value=1 ] && echo 0 || echo 1)" "sipp rc=$rc channel=$ch $sec $(grep -m1 -i 'unexpected\|failed' $W/srtp.log)"
x=$(xmlfor tls_call.xml 7905); rc=$(timeout 30 $SIPP -sf $x $TLSA -i 127.0.0.1 -p "$(sport 7905 3)" -mp "$(mport 7905 3)" -m 1 -timeout 15s -s '*43' -key caller 7905 -trace_err -error_file $W/tlsplain.err 127.0.0.1:$TLSP >$W/tlsplain.log 2>&1; echo $?)
r488=$(grep -c 'SIP/2.0 488' $W/tlsplain.err 2>/dev/null)
check "SRTP required: plain RTP/AVP offer from 7905 rejected (488)" "$([ $rc != 0 ] && [ "${r488:-0}" -ge 1 ] && echo 0 || echo 1)" "rc=$rc 488=$r488"
# WebRTC sobre WSS
hs=$(ast "http show status" | grep -E "HTTPS Server Enabled|/ws " | tr -s ' ' | tr '\n' ' ')
check "HTTPS :8089 with /ws (WebSocket) served by Asterisk" "$(grep -q 'Bound to 0.0.0.0:8089' <<< "$hs" && grep -q '/ws' <<< "$hs" && echo 0 || echo 1)" "$hs"
out=$(WS_HOLD=3 python3 $T45/ws_sip.py 7906 wss://127.0.0.1:8089/ws $SEC 2>&1 & sleep 2; ast "pjsip show contacts" | grep -E "7906/" > $W/wsct; wait); ct=$(cat $W/wsct)
echo "$out" | sed 's/^/  ws: /'
check "WSS REGISTER 7906 (GUI 'PJSIP WebRTC' device) over wss://:8089/ws → 200 + contact transport=ws" "$(grep -q 'REGISTER-2 SIP/2.0 200' <<< "$out" && grep -qi 'transport=ws' <<< "$ct" && echo 0 || echo 1)" "contact='$ct'"
out=$(python3 $T45/ws_sip.py 7906 wss://127.0.0.1:8089/ws $SEC '*43' 2>&1); echo "$out" | grep -E 'INVITE|ANSWER|BYE' | sed 's/^/  ws: /'
check "WebRTC INVITE over WSS 7906→*43: 200 with UDP/TLS/RTP/SAVPF + DTLS fingerprint + ICE" "$(grep -q 'INVITE-2 SIP/2.0 200' <<< "$out" && grep -q 'ANSWER SAVPF | fingerprint | ice' <<< "$out" && echo 0 || echo 1)" "$(echo "$out" | tail -3 | tr '\n' ' ')"
# AMI
b=$(python3 $T45/ami.py --badlogin); check "AMI :5038 wrong secret rejected" "$(grep -q 'LOGIN-BAD Error | Authentication failed' <<< "$b" && echo 0 || echo 1)" "$b"
p=$(python3 $T45/ami.py Ping); check "AMI login + Ping → Pong" "$(grep -q 'LOGIN Success' <<< "$p" && grep -q 'Ping=Pong' <<< "$p" && echo 0 || echo 1)" "$p"
c=$(python3 $T45/ami.py CoreStatus); check "AMI CoreStatus action" "$(grep -q 'CoreCurrentCalls=' <<< "$c" && echo 0 || echo 1)" "$(echo $c | cut -c1-160)"
rm -f $W/ami_ready; (python3 $T45/ami.py --events 10 > $W/ami_ev.out 2>&1 &); wait_until 5 test -f $W/ami_ready
ucall 7901 7902 gen_hold4.xml >/dev/null; wait_until 15 grep -q EVENTS $W/ami_ev.out; ev=$(cat $W/ami_ev.out | grep EVENTS)
check "AMI events during a call (Newchannel, DialBegin, Hangup)" "$(grep -q 'Newchannel=' <<< "$ev" && grep -q 'DialBegin=' <<< "$ev" && grep -q 'Hangup=' <<< "$ev" && echo 0 || echo 1)" "$(echo $ev | cut -c1-200)"
echo "  $ev" | cut -c1-260
# loopback IAX2 (par [gtiaxloop] temporal en iax_custom.conf, restaurado después)
check "chan_iax2 loaded and UDP 4569 bound" "$(ast 'module show like chan_iax2' | grep -q 'Running' && ss -lun | grep -q ':4569 ' && echo 0 || echo 1)" ""
IC=/etc/asterisk/iax_custom.conf; cp -p $IC $W/iax_custom.bak 2>/dev/null || touch $W/iax_custom.none
printf '\n[gtiaxloop]\ntype=friend\nhost=127.0.0.1\ncontext=from-internal\nrequirecalltoken=no\ndisallow=all\nallow=ulaw\n' >> $IC
ast 'iax2 reload' >/dev/null; sleep 1; LOG0=$(logmark)
ast 'channel originate IAX2/gtiaxloop/7902 application Wait 5' >/dev/null & sleep 3
ich=$(ast 'iax2 show channels' | grep -c '127.0.0.1'); wait; sleep 1
check "IAX2 loopback call IAX2/gtiaxloop/7902 → from-internal → 7902 answered" "$([ "$ich" -ge 1 ] && logslice $LOG0 | grep -qE 'IAX2/gtiaxloop-[0-9]+' && logslice $LOG0 | grep -qE 'PJSIP/7902-[0-9a-f]+ answered IAX2/' && echo 0 || echo 1)" "iaxchans=$ich $(logslice $LOG0 | grep -m2 -E 'answered|Dial\(' | cut -c60-180 | tr '\n' ' ')"
if [ -f $W/iax_custom.none ]; then rm -f $IC $W/iax_custom.none; else cp -p $W/iax_custom.bak $IC; fi; ast 'iax2 reload' >/dev/null
hangup_ours
summary
