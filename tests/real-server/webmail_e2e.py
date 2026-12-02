#!/usr/bin/env python3
# Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
#
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-3.0-or-later

"""Webmail Roundcube de extremo a extremo, como lo hace un navegador.

uso: webmail_e2e.py <url-base> <usuario> <archivo-de-contraseña> <asunto>
Inicia sesión en <url-base> (por ejemplo https://127.0.0.1/mail/), lista INBOX mediante la
solicitud AJAX que hace la página, busca <asunto>, cierra sesión; luego prueba una contraseña
incorrecta. La contraseña se lee del archivo, nunca de argv. Imprime una línea por
verificación."""
import http.cookiejar, json, re, ssl, sys, urllib.error, urllib.parse, urllib.request

base, user, pwfile, subject = sys.argv[1], sys.argv[2], sys.argv[3], sys.argv[4]
if not base.endswith('/'):
    base += '/'
pw = open(pwfile).read().rstrip('\r\n')
ctx = ssl.create_default_context()
ctx.check_hostname = False
ctx.verify_mode = ssl.CERT_NONE


def session():
    jar = http.cookiejar.CookieJar()
    return urllib.request.build_opener(urllib.request.HTTPSHandler(context=ctx),
                                       urllib.request.HTTPCookieProcessor(jar))


def get(op, url, headers=None):
    r = op.open(urllib.request.Request(url, headers=headers or {}), timeout=30)
    return r.status, r.read().decode('utf-8', 'replace')


def login(op, password):
    st, page = get(op, base)
    m = re.search(r'name="_token" value="([^"]+)"', page)
    if st != 200 or not m:
        return None, 'no login form (HTTP %s)' % st
    data = urllib.parse.urlencode({'_token': m.group(1), '_task': 'login', '_action': 'login',
                                   '_timezone': 'America/Mexico_City', '_url': '',
                                   '_user': user, '_pass': password}).encode()
    try:
        r = op.open(urllib.request.Request(base + '?_task=login', data=data, headers={'Referer': base}), timeout=30)
    except urllib.error.HTTPError as e:   # un login rechazado responde 401 con la página de login
        r = e
    page = r.read().decode('utf-8', 'replace')
    m = re.search(r'"request_token":"([^"]+)"', page)
    if '"task":"mail"' in page and m:
        return m.group(1), page
    return None, page


op = session()
token, page = login(op, pw)
if not token:
    print('WEBMAIL LOGIN-FAILED', re.sub(r'\s+', ' ', re.sub(r'<[^>]*>', ' ', page))[:200])
    sys.exit(1)
print('WEBMAIL LOGIN-OK')
st, body = get(op, base + '?_task=mail&_action=list&_mbox=INBOX&_page=1&_remote=1',
               {'X-Roundcube-Request': token, 'X-Requested-With': 'XMLHttpRequest'})
try:
    listing = json.loads(body).get('exec', '')
except ValueError:
    listing = ''
print('WEBMAIL INBOX-LIST HTTP=%s inbox-has-subject=%d' % (st, 1 if subject in listing else 0))
get(op, base + '?_task=logout&_token=' + urllib.parse.quote(token))
st, page = get(op, base + '?_task=mail')
print('WEBMAIL LOGOUT', 'OK' if 'name="_token"' in page and '"task":"login"' in page else 'STILL-LOGGED-IN')

bad, page = login(session(), pw + 'x')
print('WEBMAIL WRONG-PASSWORD', 'ACCEPTED' if bad else 'REFUSED')
