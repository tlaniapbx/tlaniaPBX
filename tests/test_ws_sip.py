#!/usr/bin/env python3
# Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
#
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-3.0-or-later

"""Prueba unitaria de recv_resp en tests/real-server/ws_sip.py, sin red.

ws_sip.py es un script que se conecta al importarse, por lo que esta prueba extrae con ast su lector
de tramas (rx, wrecv) y recv_resp, y los ejecuta contra un socket simulado que
reproduce tramas WebSocket del servidor. Cubre:
- una trama keepalive solo con CRLF (Asterisk PJSIP envía "\\r\\n\\r\\n" cada
  keep_alive_interval en transportes WebSocket) se omite y se devuelve la siguiente
  respuesta "SIP/2.0 200 OK";
- un OPTIONS del servidor recibe una respuesta 200 con fines de línea \\r\\n simples, con Via y
  CSeq copiados sin un \\r sobrante;
- una solicitud del servidor sin encabezado Via falla con un error claro que nombra el encabezado.
"""
import ast, os, re, struct, sys

SRC = os.path.join(os.path.dirname(os.path.abspath(__file__)), 'real-server', 'ws_sip.py')
fails = 0


def check(name, cond, detail=''):
    global fails
    if cond:
        print('ok  ', name)
    else:
        fails += 1
        print('FAIL', name, detail)


class FakeSock:
    def __init__(self, data):
        self.data = data
        self.sent = []

    def settimeout(self, t):
        pass

    def recv(self, k):
        c, self.data = self.data[:k], self.data[k:]
        return c

    def sendall(self, b):
        self.sent.append(b)


def frame(text):
    """Unmasked server text frame (opcode 1)."""
    d = text.encode()
    n = len(d)
    hd = bytes([0x81]) + (bytes([n]) if n < 126 else bytes([126]) + struct.pack('>H', n))
    return hd + d


def load(frames):
    """recv_resp ligado a un socket simulado que reproduce tramas; devuelve (recv_resp, textos enviados)."""
    tree = ast.parse(open(SRC).read(), SRC)
    defs = [n for n in tree.body if isinstance(n, ast.FunctionDef) and n.name in ('rx', 'wrecv', 'recv_resp')]
    sent = []
    ns = {'re': re, 'struct': struct, 'os': os, 's': FakeSock(b''.join(frame(f) for f in frames)),
          'wsend': sent.append}
    exec(compile(ast.Module(body=defs, type_ignores=[]), SRC, 'exec'), ns)
    return ns['recv_resp'], sent


OK = ('SIP/2.0 200 OK\r\nVia: SIP/2.0/WSS gt0001.invalid;branch=z9hG4bKaa\r\nFrom: <sip:1001@pbx>;tag=a\r\n'
      'To: <sip:1001@pbx>;tag=b\r\nCall-ID: c1\r\nCSeq: 2 REGISTER\r\nContent-Length: 0\r\n\r\n')
OPTIONS = ('OPTIONS sip:1001@gt0001.invalid;transport=ws SIP/2.0\r\n'
           'Via: SIP/2.0/WS 10.0.0.1:8088;rport;branch=z9hG4bKPjopt\r\nFrom: <sip:1001@10.0.0.1>;tag=srv\r\n'
           'To: <sip:1001@gt0001.invalid>\r\nCall-ID: opt-1\r\nCSeq: 17 OPTIONS\r\nContent-Length: 0\r\n\r\n')

# 1. las tramas keepalive se omiten, se devuelve la siguiente respuesta
recv_resp, sent = load(['\r\n\r\n', '\r\n', OK])
try:
    m = recv_resp('REGISTER', 2)
    check('keepalive skipped, 200 returned', m == OK, repr(m))
except Exception as e:
    check('keepalive skipped, 200 returned', False, '%s: %s' % (type(e).__name__, e))
check('no reply sent to a keepalive', sent == [], repr(sent))

# 2. OPTIONS del servidor: respuesta 200 con CRLF simple y encabezados copiados sin \r
recv_resp, sent = load([OPTIONS, OK])
try:
    recv_resp('REGISTER', 2)
except Exception as e:
    check('OPTIONS answered', False, '%s: %s' % (type(e).__name__, e))
check('one reply to OPTIONS', len(sent) == 1, repr(sent))
r = sent[0] if sent else ''
check('reply status line', r.startswith('SIP/2.0 200 OK\r\n'), repr(r))
check('reply has no \\r\\r', '\r\r' not in r, repr(r))
check('reply has no bare \\r', re.search(r'\r(?!\n)', r) is None, repr(r))
check('reply ends with blank line', r.endswith('Content-Length: 0\r\n\r\n'), repr(r))
check('Via copied', '\r\nVia: SIP/2.0/WS 10.0.0.1:8088;rport;branch=z9hG4bKPjopt\r\n' in r, repr(r))
check('CSeq copied', '\r\nCSeq: 17 OPTIONS\r\n' in r, repr(r))
for h in ('From: <sip:1001@10.0.0.1>;tag=srv', 'To: <sip:1001@gt0001.invalid>', 'Call-ID: opt-1'):
    check('%s copied' % h.split(':')[0], '\r\n' + h + '\r\n' in r, repr(r))

# 3. una solicitud del servidor sin Via: error claro, no un AttributeError
recv_resp, sent = load([re.sub(r'Via: [^\r]*\r\n', '', OPTIONS), OK])
try:
    recv_resp('REGISTER', 2)
    check('missing Via raises', False, 'no exception')
except AttributeError as e:
    check('missing Via is not an AttributeError', False, repr(e))
except Exception as e:
    check('missing Via error names the header', 'Via' in str(e), repr(e))
check('no reply to a request without Via', sent == [], repr(sent))

print('FAILED %d check(s)' % fails if fails else 'all checks passed')
sys.exit(1 if fails else 0)
