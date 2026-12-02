#!/usr/bin/python3 -I
# Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
#
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-3.0-or-later

"""Correo de extremo a extremo contra el servidor local.
  mail_e2e.py smtp ADDRESS SUBJECT          envía un mensaje a ADDRESS por 127.0.0.1:25
  mail_e2e.py imap ADDRESS PASSWORD_FILE SUBJECT
        inicia sesión por IMAP 143 (STARTTLS) e IMAPS 993 y busca SUBJECT en INBOX
  mail_e2e.py imapbad ADDRESS PASSWORD_FILE  una contraseña incorrecta debe rechazarse en 143/STARTTLS
La contraseña se lee del archivo, nunca de argv. Imprime una línea por verificación."""
import imaplib, smtplib, ssl, sys
from email.message import EmailMessage

mode = sys.argv[1]
ctx = ssl.create_default_context(); ctx.check_hostname = False; ctx.verify_mode = ssl.CERT_NONE
rc = 0
if mode == 'smtp':
    m = EmailMessage(); m['From'] = 'root@localhost'; m['To'] = sys.argv[2]; m['Subject'] = sys.argv[3]
    m.set_content('GUITEST body\n')
    with smtplib.SMTP('127.0.0.1', 25, timeout=15) as s:
        refused = s.send_message(m)
        print('SMTP sent, refused=%r' % refused)
        rc = 1 if refused else 0
elif mode in ('imap', 'imapbad'):
    user = sys.argv[2]; pw = open(sys.argv[3]).read().rstrip('\r\n')
    if mode == 'imapbad':
        pw = 'wrong' + pw
    subj = sys.argv[4] if mode == 'imap' else None
    for name in ('143-starttls', '993-ssl'):
        try:
            if name.startswith('143'):
                c = imaplib.IMAP4('127.0.0.1', 143, timeout=15); c.starttls(ssl_context=ctx)
            else:
                c = imaplib.IMAP4_SSL('127.0.0.1', 993, ssl_context=ctx, timeout=15)
            c.login(user, pw)
        except imaplib.IMAP4.error as e:
            print('%s LOGIN-REFUSED %s' % (name, str(e)[:80]))
            rc |= 0 if mode == 'imapbad' else 1
            continue
        except OSError as e:
            print('%s ERROR %r' % (name, e)); rc = 2; continue
        if mode == 'imapbad':
            print('%s LOGIN-ACCEPTED-WITH-WRONG-PASSWORD' % name); rc = 1; c.logout(); continue
        c.select('INBOX', readonly=True)
        typ, data = c.search(None, 'SUBJECT', '"%s"' % subj)
        ids = data[0].split()
        print('%s LOGIN-OK messages-with-subject=%d' % (name, len(ids)))
        if not ids:
            rc |= 1
        c.logout()
sys.exit(rc)
