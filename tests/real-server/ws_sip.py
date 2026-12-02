#!/usr/bin/env python3
# Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
#
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-3.0-or-later

"""ws_sip.py EXT URL SECRETFILE [DIAL]
Cliente SIP sobre WebSocket (RFC 7118), solo biblioteca estándar: TLS (sin verificación: certificado autofirmado de laboratorio),
handshake RFC 6455 con Sec-WebSocket-Protocol: sip, REGISTER con autenticación digest; con DIAL, un INVITE
con una oferta WebRTC (UDP/TLS/RTP/SAVPF, huella DTLS, ICE), verifica la respuesta 200, ACK, 4 s, BYE.
El secreto se lee de SECRETFILE (líneas EXT=secreto), nunca de argv. Imprime una línea por paso."""
import base64, hashlib, os, random, re, socket, ssl, struct, sys, time, urllib.parse
ext, url, secf = sys.argv[1:4]; dial = sys.argv[4] if len(sys.argv) > 4 else None
pw = [l.split('=', 1)[1].strip() for l in open(secf) if l.startswith(ext + '=')][0]
u = urllib.parse.urlparse(url); host, port = u.hostname, u.port
raw = socket.create_connection((host, port), timeout=10)
if u.scheme == 'wss':
    ctx = ssl.create_default_context(); ctx.check_hostname = False; ctx.verify_mode = ssl.CERT_NONE
    s = ctx.wrap_socket(raw, server_hostname=host); print('TLS', s.version())
else: s = raw
key = base64.b64encode(os.urandom(16)).decode()
s.sendall(f"GET {u.path} HTTP/1.1\r\nHost: {host}:{port}\r\nUpgrade: websocket\r\nConnection: Upgrade\r\nSec-WebSocket-Key: {key}\r\nSec-WebSocket-Version: 13\r\nSec-WebSocket-Protocol: sip\r\n\r\n".encode())
hdr = b''
while b'\r\n\r\n' not in hdr: hdr += s.recv(1)
h = hdr.decode(); acc = base64.b64encode(hashlib.sha1((key + '258EAFA5-E914-47DA-95CA-C5AB0DC85B11').encode()).digest()).decode()
print('WS-HANDSHAKE', h.split('\r\n')[0], '| protocol sip' if re.search(r'(?i)sec-websocket-protocol:\s*sip', h) else '| NO sip protocol', '| accept ok' if acc in h else '| BAD accept')
def wsend(t):
    d = t.encode(); m = os.urandom(4); n = len(d)
    hd = bytes([0x81]) + (bytes([0x80 | n]) if n < 126 else bytes([0x80 | 126]) + struct.pack('>H', n))
    s.sendall(hd + m + bytes(b ^ m[i % 4] for i, b in enumerate(d)))
def rx(k):
    b = b''
    while len(b) < k:
        c = s.recv(k - len(b))
        if not c: raise EOFError
        b += c
    return b
def wrecv(timeout=8):
    s.settimeout(timeout)
    while True:
        a, b = rx(2); n = b & 0x7f
        if n == 126: n = struct.unpack('>H', rx(2))[0]
        elif n == 127: n = struct.unpack('>Q', rx(8))[0]
        p = rx(n); op = a & 0x0f
        if op == 1: return p.decode(errors='replace')
        if op == 9: s.sendall(bytes([0x8a, 0x80]) + os.urandom(4))
def recv_resp(cseq_method, num=r'\d+'):
    while True:
        m = wrecv()
        if not m.strip(): continue   # keepalive "\r\n\r\n" de PJSIP (keep_alive_interval en transportes WS)
        first = m.split('\r\n', 1)[0]
        if first.startswith('SIP/2.0') and re.search(r'(?im)^CSeq:\s*' + str(num) + r'\s+' + cseq_method, m):
            if first.split()[1] in ('100', '180', '183'): continue
            return m
        if not first.startswith('SIP/2.0'):   # petición del servidor (OPTIONS/NOTIFY): responder 200
            def hv(n):
                h = re.search(r'(?im)^' + n + r':[^\r\n]*', m)
                if not h: raise ValueError(f'server request without {n} header: {first!r}')
                return h.group(0)
            wsend('SIP/2.0 200 OK\r\n' + '\r\n'.join(hv(n) for n in ('Via', 'From', 'To', 'Call-ID', 'CSeq')) + '\r\nContent-Length: 0\r\n\r\n')
def digest(m, method, uri):
    ch = re.search(r'(?im)^WWW-Authenticate:\s*Digest\s+(.*)$', m).group(1)
    f = dict(re.findall(r'(\w+)="?([^",]*)"?', ch))
    ha1 = hashlib.md5(f"{ext}:{f['realm']}:{pw}".encode()).hexdigest(); ha2 = hashlib.md5(f"{method}:{uri}".encode()).hexdigest()
    if 'qop' in f:
        nc, cn = '00000001', os.urandom(8).hex()
        r = hashlib.md5(f"{ha1}:{f['nonce']}:{nc}:{cn}:auth:{ha2}".encode()).hexdigest()
        return f'Authorization: Digest username="{ext}", realm="{f["realm"]}", nonce="{f["nonce"]}", uri="{uri}", response="{r}", algorithm=MD5, qop=auth, nc={nc}, cnonce="{cn}"' + (f', opaque="{f["opaque"]}"' if 'opaque' in f else '')
    r = hashlib.md5(f"{ha1}:{f['nonce']}:{ha2}".encode()).hexdigest()
    return f'Authorization: Digest username="{ext}", realm="{f["realm"]}", nonce="{f["nonce"]}", uri="{uri}", response="{r}", algorithm=MD5' + (f', opaque="{f["opaque"]}"' if 'opaque' in f else '')
lh = 'gt%04x.invalid' % random.randrange(65536); tp = 'WSS' if u.scheme == 'wss' else 'WS'
tag = os.urandom(4).hex(); cid = os.urandom(8).hex()
def req(method, ruri, cseq, extra='', body='', to=None):
    br = 'z9hG4bK' + os.urandom(6).hex()
    return (f"{method} {ruri} SIP/2.0\r\nVia: SIP/2.0/{tp} {lh};branch={br}\r\nMax-Forwards: 70\r\n"
            f"From: <sip:{ext}@{host}>;tag={tag}\r\nTo: {to or '<' + ruri + '>'}\r\nCall-ID: {cid}\r\nCSeq: {cseq} {method}\r\n"
            f"Contact: <sip:{ext}@{lh};transport=ws>\r\n{extra}"
            + (f"Content-Type: application/sdp\r\nContent-Length: {len(body)}\r\n\r\n{body}" if body else "Content-Length: 0\r\n\r\n"))
ruri = f"sip:{host}"
wsend(req('REGISTER', ruri, 1, 'Expires: 300\r\n', to=f'<sip:{ext}@{host}>')); m = recv_resp('REGISTER', 1); print('REGISTER-1', m.split('\r\n')[0])
if m.split()[1] == '401':
    wsend(req('REGISTER', ruri, 2, 'Expires: 300\r\n' + digest(m, 'REGISTER', ruri) + '\r\n', to=f'<sip:{ext}@{host}>')); m = recv_resp('REGISTER', 2)
print('REGISTER-2', m.split('\r\n')[0])
if not dial:
    time.sleep(float(os.environ.get('WS_HOLD', '3'))); sys.exit(0 if ' 200 ' in m.split('\r\n')[0] + ' ' else 1)
cid = os.urandom(8).hex(); tag = os.urandom(4).hex(); ruri = f"sip:{dial}@{host}"
sdp = ("v=0\r\no=- 1 1 IN IP4 127.0.0.1\r\ns=-\r\nc=IN IP4 127.0.0.1\r\nt=0 0\r\na=group:BUNDLE 0\r\n"
       "m=audio 40000 UDP/TLS/RTP/SAVPF 0 8\r\na=mid:0\r\na=rtpmap:0 PCMU/8000\r\na=rtpmap:8 PCMA/8000\r\na=rtcp-mux\r\na=setup:actpass\r\n"
       "a=fingerprint:sha-256 4A:AD:B9:B1:3F:82:18:3B:54:02:12:DF:3E:5D:49:6B:19:E5:7C:AB:3E:4B:65:FC:7C:12:E4:E2:B2:E3:A8:7D\r\n"
       "a=ice-ufrag:gtws0001\r\na=ice-pwd:gtwspassword0123456789ab\r\na=candidate:1 1 udp 2130706431 127.0.0.1 40000 typ host\r\na=sendrecv\r\n")
wsend(req('INVITE', ruri, 1, body=sdp)); m = recv_resp('INVITE', 1); print('INVITE-1', m.split('\r\n')[0])
wsend(req('ACK', ruri, 1, to=re.search(r'(?im)^To:\s*(.*)$', m).group(1).strip()))
wsend(req('INVITE', ruri, 2, digest(m, 'INVITE', ruri) + '\r\n', body=sdp)); m = recv_resp('INVITE', 2)
st = m.split('\r\n')[0]; print('INVITE-2', st)
to = re.search(r'(?im)^To:\s*(.*)$', m).group(1).strip()
body = m.split('\r\n\r\n', 1)[1] if '\r\n\r\n' in m else ''
print('ANSWER', 'SAVPF' if 'UDP/TLS/RTP/SAVPF' in body else 'no-SAVPF', '| fingerprint' if re.search(r'(?i)a=fingerprint:sha-256 [0-9A-F:]+', body) else '| no-fingerprint',
      '| ice' if 'a=ice-ufrag' in body else '| no-ice', '| setup=' + (re.search(r'a=setup:(\w+)', body).group(1) if 'a=setup' in body else '-'))
if ' 200 ' in st + ' ':
    wsend(req('ACK', ruri, 2, to=to)); time.sleep(4); wsend(req('BYE', ruri, 3, to=to)); print('BYE', recv_resp('BYE', 3).split('\r\n')[0])
