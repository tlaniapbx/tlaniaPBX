#!/usr/bin/python3 -I
# Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
#
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-3.0-or-later

"""Raw XMPP c2s login: stream, STARTTLS, SASL PLAIN. No external modules (no slixmpp on EL10).
Usage: xmpp_sasl.py HOST PORT DOMAIN USER PASSWORD_FILE
Prints the offered mechanisms and SUCCESS or FAILURE(<condition>); exit 0 on SUCCESS, 1 on
FAILURE, 2 on a protocol error. The password is read from the file, never from argv."""
import base64, re, socket, ssl, sys

host, port, domain, user, pwfile = sys.argv[1], int(sys.argv[2]), sys.argv[3], sys.argv[4], sys.argv[5]
pw = open(pwfile).read().rstrip('\r\n')


def opener(s):
    s.sendall(("<?xml version='1.0'?><stream:stream to='%s' version='1.0' xmlns='jabber:client' "
               "xmlns:stream='http://etherx.jabber.org/streams'>" % domain).encode())


def read_until(s, pat, limit=65536):
    buf = b''
    while not re.search(pat, buf):
        chunk = s.recv(4096)
        if not chunk:
            raise EOFError(buf[-300:])
        buf += chunk
        if len(buf) > limit:
            raise EOFError('too much data')
    return buf.decode('utf-8', 'replace')


try:
    raw = socket.create_connection((host, port), timeout=10)
    opener(raw)
    feats = read_until(raw, rb'</stream:features>')
    if 'urn:ietf:params:xml:ns:xmpp-tls' not in feats:
        print('NO-STARTTLS offered'); sys.exit(2)
    raw.sendall(b"<starttls xmlns='urn:ietf:params:xml:ns:xmpp-tls'/>")
    if '<proceed' not in read_until(raw, rb'<proceed[^>]*/>|<failure'):
        print('STARTTLS refused'); sys.exit(2)
    ctx = ssl.create_default_context(); ctx.check_hostname = False; ctx.verify_mode = ssl.CERT_NONE
    s = ctx.wrap_socket(raw, server_hostname=domain)
    opener(s)
    feats = read_until(s, rb'</stream:features>')
    mechs = re.findall(r'<mechanism>([^<]+)</mechanism>', feats)
    print('TLS %s mechanisms: %s' % (s.version(), ' '.join(mechs)))
    tok = base64.b64encode(b'\0' + user.encode() + b'\0' + pw.encode()).decode()
    s.sendall(("<auth xmlns='urn:ietf:params:xml:ns:xmpp-sasl' mechanism='PLAIN'>%s</auth>" % tok).encode())
    ans = read_until(s, rb'<success[^>]*(/>|</success>)|</failure>')
    if '<success' in ans:
        print('SUCCESS'); s.sendall(b'</stream:stream>'); sys.exit(0)
    m = re.search(r'<failure[^>]*><([a-z-]+)', ans)
    print('FAILURE(%s)' % (m.group(1) if m else '?')); sys.exit(1)
except (OSError, EOFError) as e:
    print('ERROR %r' % (e,)); sys.exit(2)
