#!/usr/bin/env python3
# Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
#
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-3.0-or-later

"""ami.py ACTION [Key=Value ...] | ami.py --badlogin | ami.py --events SECONDS
Credenciales: AMPMGRUSER/AMPMGRPASS de /etc/amportal.conf (nunca se imprimen).
Imprime las claves del paquete de respuesta (sin secretos)."""
import os, socket, sys, time, re
conf = open('/etc/amportal.conf').read()
user = re.search(r'^AMPMGRUSER=(.*)$', conf, re.M).group(1).strip()
pw = re.search(r'^AMPMGRPASS=(.*)$', conf, re.M).group(1).strip()
s = socket.create_connection(('127.0.0.1', 5038), timeout=10); f = s.makefile('rwb')
banner = f.readline().decode().strip()
def send(d):
    f.write((''.join('%s: %s\r\n' % kv for kv in d) + '\r\n').encode()); f.flush()
def pkt():
    p = {}
    while True:
        l = f.readline().decode(errors='replace')
        if not l: return p
        l = l.rstrip('\r\n')
        if not l:
            if p: return p
            continue
        k, _, v = l.partition(':'); p.setdefault(k.strip(), v.strip())
def resp(aid):
    while True:
        p = pkt()
        if not p or p.get('ActionID') == aid: return p
args = sys.argv[1:]
if args[0] == '--badlogin':
    send([('Action', 'Login'), ('Username', user), ('Secret', 'wrong' + pw), ('ActionID', 'b1')])
    p = resp('b1'); print('BANNER', banner); print('LOGIN-BAD', p.get('Response'), '|', p.get('Message')); sys.exit(0)
ev = '--events' in args
send([('Action', 'Login'), ('Username', user), ('Secret', pw), ('Events', 'on' if ev else 'off'), ('ActionID', 'l1')])
p = resp('l1'); print('LOGIN', p.get('Response'), '|', p.get('Message'))
if p.get('Response') != 'Success': sys.exit(1)
if ev:
    secs = int(args[args.index('--events') + 1]); end = time.time() + secs; names = {}
    open(os.environ.get('TLANIA_INSTALL_DIR', '/root/tlania-install') + '/t45/w/ami_ready', 'w').close()
    while time.time() < end:
        s.settimeout(max(0.2, end - time.time()))
        try: q = pkt()
        except (socket.timeout, OSError): break
        if 'Event' in q: names[q['Event']] = names.get(q['Event'], 0) + 1
    print('EVENTS', sum(names.values()), ','.join('%s=%d' % kv for kv in sorted(names.items())))
    sys.exit(0)
kv = [a.split('=', 1) for a in args[1:]]
send([('Action', args[0])] + [(k, v) for k, v in kv] + [('ActionID', 'a1')])
p = resp('a1'); print('RESP', ' | '.join('%s=%s' % (k, v) for k, v in p.items() if k not in ('ActionID',))[:400])
send([('Action', 'Logoff'), ('ActionID', 'o1')]); resp('o1')
