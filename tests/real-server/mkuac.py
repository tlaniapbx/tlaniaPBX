#!/usr/bin/env python3
# Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
#
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-3.0-or-later

"""mkuac.py OUT.xml SCRIPT [--wait200 MS] [--pcap] [--cancel]
UAC de [caller] a [service] con autenticación digest ([authentication] se completa después por extensión).
Tokens de SCRIPT tras el ACK, separados por comas: pN = pausa de N ms, dX = dígito X de dtmf-relay por SIP INFO,
dS:DIGITOS = varios dígitos con pausas de 250 ms. Termina con BYE. --pcap reproduce g711a tras el ACK
(solo oferta PCMA). --cancel: si no llega un 200 dentro de --wait200, envía CANCEL y termina (la llamada cuenta como fallida)."""
import os, sys
LAB = os.environ.get('TLANIA_INSTALL_DIR', '/root/tlania-install')  # directorio de trabajo del servidor
out, script = sys.argv[1], sys.argv[2]
wait = 15000; pcap = '--pcap' in sys.argv; cancel = '--cancel' in sys.argv
if '--wait200' in sys.argv: wait = int(sys.argv[sys.argv.index('--wait200') + 1])
codecs = "m=audio [media_port] RTP/AVP 8 101\na=rtpmap:8 PCMA/8000\na=rtpmap:101 telephone-event/8000" if pcap else \
         "m=audio [media_port] RTP/AVP 8 0 101\na=rtpmap:8 PCMA/8000\na=rtpmap:0 PCMU/8000\na=rtpmap:101 telephone-event/8000"
def invite(cseq, auth):
    return f"""  <send retrans="500"><![CDATA[
INVITE sip:[service]@[remote_ip]:[remote_port] SIP/2.0
Via: SIP/2.0/UDP [local_ip]:[local_port];branch=z9hG4bK{cseq}x[pid]x[call_number]
From: "gt [caller]" <sip:[caller]@[remote_ip]:[remote_port]>;tag=gt[pid]x[call_number]
To: <sip:[service]@[remote_ip]:[remote_port]>
Call-ID: [call_id]
CSeq: {cseq} INVITE
Contact: <sip:[caller]@[local_ip]:[local_port]>
{'[authentication]' if auth else ''}
Max-Forwards: 70
Allow: INVITE, ACK, BYE, CANCEL, OPTIONS, INFO, NOTIFY
Content-Type: application/sdp
Content-Length: [len]

v=0
o=sipp 536876303 536876303 IN IP[local_ip_type] [local_ip]
s=-
c=IN IP[local_ip_type] [local_ip]
t=0 0
{codecs}
]]></send>
"""
def indialog(method, cseq, body=None, ctype=None):
    b = f"Content-Type: {ctype}\nContent-Length: [len]\n\n{body}" if body else "Content-Length: 0\n"
    return f"""  <send retrans="500"><![CDATA[
{method} sip:[service]@[remote_ip]:[remote_port] SIP/2.0
Via: SIP/2.0/UDP [local_ip]:[local_port];branch=z9hG4bK{method[0]}{cseq}x[pid]x[call_number]
From: "gt [caller]" <sip:[caller]@[remote_ip]:[remote_port]>;tag=gt[pid]x[call_number]
[last_To:]
Call-ID: [call_id]
CSeq: {cseq} {method}
Max-Forwards: 70
{b}]]></send>
"""
x = ['<?xml version="1.0" encoding="ISO-8859-1"?>', '<scenario name="gt_uac">']
x.append(invite(1, False))
x.append('  <recv response="100" optional="true"/>\n  <recv response="401" auth="true"/>')
x.append("""  <send><![CDATA[
ACK sip:[service]@[remote_ip]:[remote_port] SIP/2.0
Via: SIP/2.0/UDP [local_ip]:[local_port];branch=z9hG4bK1x[pid]x[call_number]
From: "gt [caller]" <sip:[caller]@[remote_ip]:[remote_port]>;tag=gt[pid]x[call_number]
[last_To:]
Call-ID: [call_id]
CSeq: 1 ACK
Content-Length: 0
]]></send>""")
x.append(invite(2, True))
x.append('  <recv response="100" optional="true"/>\n  <recv response="180" optional="true"/>\n  <recv response="183" optional="true"/>')
if cancel:
    x.append(f'  <recv response="200" rtd="true" timeout="{wait}" ontimeout="cancel"/>')
else:
    x.append(f'  <recv response="200" rtd="true" timeout="{wait}"/>')
x.append("""  <send><![CDATA[
ACK sip:[service]@[remote_ip]:[remote_port] SIP/2.0
Via: SIP/2.0/UDP [local_ip]:[local_port];branch=z9hG4bKa2x[pid]x[call_number]
From: "gt [caller]" <sip:[caller]@[remote_ip]:[remote_port]>;tag=gt[pid]x[call_number]
[last_To:]
Call-ID: [call_id]
CSeq: 2 ACK
Content-Length: 0
]]>""" + ("\n    <action><exec play_pcap_audio=\"" + LAB + "/t45/sipp-3.7.3/pcap/g711a.pcap\"/></action>" if pcap else "") + "\n  </send>")
cseq = 3
for tok in [t for t in script.split(',') if t]:
    if tok[0] == 'p':
        x.append(f'  <pause milliseconds="{int(tok[1:])}"/>')
    elif tok[0] == 'd':
        digits = tok[3:] if tok.startswith('dS:') else tok[1:]
        for i, dg in enumerate(digits):
            x.append(indialog('INFO', cseq, f"Signal={dg}\nDuration=160\n", 'application/dtmf-relay'))
            x.append('  <recv response="200" timeout="5000"/>')
            x.append('  <pause milliseconds="250"/>')
            cseq += 1
x.append(indialog('BYE', cseq))
x.append('  <recv response="200" timeout="5000"/>')
if cancel:
    x.append('  <nop next="end"/>')
    x.append('  <label id="cancel"/>')
    x.append("""  <send><![CDATA[
CANCEL sip:[service]@[remote_ip]:[remote_port] SIP/2.0
Via: SIP/2.0/UDP [local_ip]:[local_port];branch=z9hG4bK2x[pid]x[call_number]
From: "gt [caller]" <sip:[caller]@[remote_ip]:[remote_port]>;tag=gt[pid]x[call_number]
To: <sip:[service]@[remote_ip]:[remote_port]>
Call-ID: [call_id]
CSeq: 2 CANCEL
Content-Length: 0
]]></send>
  <recv response="200" timeout="5000"/>
  <recv response="487" timeout="5000"/>""")
    x.append("""  <send><![CDATA[
ACK sip:[service]@[remote_ip]:[remote_port] SIP/2.0
Via: SIP/2.0/UDP [local_ip]:[local_port];branch=z9hG4bK2x[pid]x[call_number]
From: "gt [caller]" <sip:[caller]@[remote_ip]:[remote_port]>;tag=gt[pid]x[call_number]
[last_To:]
Call-ID: [call_id]
CSeq: 2 ACK
Content-Length: 0
]]></send>
  <label id="end"/>""")
x.append('</scenario>')
open(out, 'w').write('\n'.join(x) + '\n')
