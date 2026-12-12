#!/usr/bin/env bash
# Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
#
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-3.0-or-later
# Compuerta de las decisiones de licencia del titular del 2026-12-04 y del 2026-12-11 (UL-058 / R-010; tlania-distro,
# docs/legal/AUDIT-REPORT.md, sección 14). Resuelve la licencia de cada archivo como REUSE: la
# etiqueta SPDX dentro del archivo gana; si no hay, gana la última anotación de REUSE.toml que
# coincide. Comprueba:
#   D1     digium_phones: los 10 PHP con aviso de Digium y functions.inc.php son GPL-2.0-only.
#   D2/D3  los 17 PHP GPL-2.0-only (digium_phones 10, tts 3, accountcodepreserve, extensionsettings,
#          phpinfo, php-asmanager.php) se registran como GPL-2.0-only. Los cuatro últimos se reescriben
#          (GPL-3.0-or-later) o se retiran en otros PR: solo se revisan mientras exista el original.
#   D4     un archivo sin aviso solo toma la licencia del módulo cuando el módulo tiene module.xml y
#          LICENSE coherentes; los módulos sin licencia de módulo siguen con el marcador.
#   D4 (extensión del 2026-12-11) los archivos heredados cuyo único aviso es una línea de copyright
#          sin licencia, que existen en issabelPBX 0f77edaa en un módulo cuyos module.xml y LICENSE
#          dicen GPLv3, son GPL-3.0-or-later y conservan su línea de copyright original.
#   D4 (extensión a framework, 2026-12-11) components.class.php, views/header.php y views/menu.php
#          de framework, sin aviso en el origen, son GPL-3.0-or-later; el resto de framework sigue
#          excluido de D4.
#   D5     («Reemplazarlas») no se comprueba aquí: los metadatos de las grabaciones van con el PR que
#          las reemplaza (tests/own_voice_prompts_test.sh).
#   D7     iaxsettings y managersettings son AGPL-3.0-only (salvo un archivo con aviso propio, como las
#          traducciones sv_SE, que conservan el suyo) y LICENSES/ trae su texto.
#
# Uso: bash tests/license_decisions_test.sh [raíz-del-repositorio]
# Termina con 0 cuando todo está limpio; de lo contrario, 1 y una línea por cada problema.
set -uo pipefail
root=${1:-$(cd "$(dirname "$0")/.." && pwd)}
cd "$root" || { echo "FAIL: cannot enter $root"; exit 2; }

python3 -I - <<'PY'
import os, re, subprocess, sys, tomllib

TAG = 'SPDX-' 'License-Identifier:'
UNRESOLVED = 'LicenseRef-Tlania-Unresolved'
bad = 0


def fail(msg):
    global bad
    print('FAIL: ' + msg)
    bad = 1


def ok(msg):
    print('PASS: ' + msg)


def glob_re(g):
    out, i = [], 0
    while i < len(g):
        if g.startswith('**', i):
            out.append('.*'); i += 2
        elif g[i] == '*':
            out.append('[^/]*'); i += 1
        elif g[i] == '?':
            out.append('[^/]'); i += 1
        else:
            out.append(re.escape(g[i])); i += 1
    return re.compile(''.join(out) + r'\Z')


ann = []
for a in tomllib.load(open('REUSE.toml', 'rb'))['annotations']:
    paths = a['path'] if isinstance(a['path'], list) else [a['path']]
    holders = a['SPDX-FileCopyrightText']
    ann.append(([glob_re(p) for p in paths], a['SPDX-License-Identifier'],
                holders if isinstance(holders, list) else [holders]))

tracked = subprocess.run(['git', 'ls-files', '-z'], capture_output=True, check=True).stdout.decode().split('\0')
tracked = [f for f in tracked if f and os.path.isfile(f)]


def reuse(path):
    """(license, holders) of REUSE.toml for path: the last matching annotation."""
    hit = (None, [])
    for pats, lic, holders in ann:
        if any(p.match(path) for p in pats):
            hit = (lic, holders)
    return hit


def license_of(path):
    with open(path, 'rb') as fh:
        m = re.search(re.escape(TAG.encode()) + rb'\s*([^\s*]+)', fh.read())
    return m.group(1).decode() if m else reuse(path)[0]


# D1 and D2/D3: the 17 GPL-2.0-only PHP files.
gpl2only = sorted(f for f in tracked if re.match(r'digium_phones/(classes|conf)/[^/]+\.php\Z', f))
if len(gpl2only) != 10:
    fail(f'expected 10 digium_phones classes/conf PHP files, found {len(gpl2only)}')
gpl2only += ['tts/functions.inc.php', 'tts/page.tts.php', 'tts/page.ttsadmin.php']
# Rewritten as GPL-3.0-or-later (own SPDX tag) or removed by other pull requests: only the
# original counts.
for f in ('accountcodepreserve/functions.inc.php', 'extensionsettings/page.extensionsettings.php',
          'phpinfo/page.phpinfo.php', 'framework/amp_conf/htdocs/admin/libraries/php-asmanager.php'):
    if os.path.isfile(f) and license_of(f) != 'GPL-3.0-or-later':
        gpl2only.append(f)
for f in gpl2only:
    if license_of(f) != 'GPL-2.0-only':
        fail(f'{f}: {license_of(f)}, expected GPL-2.0-only (D1/D2/D3)')
for f in gpl2only[:10]:
    if '2011 Digium, Inc.' not in reuse(f)[1]:
        fail(f'{f}: holder Digium, Inc. not recorded (D1)')
if license_of('digium_phones/functions.inc.php') != 'GPL-2.0-only':
    fail('digium_phones/functions.inc.php is not GPL-2.0-only (D1)')
for f in ('tts/functions.inc.php', 'tts/page.tts.php', 'tts/page.ttsadmin.php'):
    if '2021 Issabel Foundation' not in reuse(f)[1]:
        fail(f'{f}: holder of the 2021 notice not recorded (D2)')
ok(f'{len(gpl2only)} GPL-2.0-only files registered (D1, D2/D3)')

# D4: modules with no module-level license never lend one; coherent modules do.
for mod in ('bosssecretary', 'customerdb', 'dialplaninjection', 'inventorydb'):
    for f in tracked:
        if f.startswith(mod + '/') and reuse(f)[0] not in (None, UNRESOLVED) and TAG not in open(f, 'rb').read().decode('latin-1'):
            lic = reuse(f)[0]
            if lic.startswith(('GPL-3.0', 'AGPL')):
                fail(f'{f}: {lic} given by REUSE.toml in a module without a module license (D4)')
samples = {'voicemail/assets/js/voicemail.js': 'GPL-3.0-or-later',
           'queues/assets/js/queues.js': 'GPL-2.0-or-later',
           'userman/assets/js/userman.js': 'AGPL-3.0-or-later',
           'bosssecretary/install.php': UNRESOLVED,
           'hotelwakeup/install.php': UNRESOLVED,
           'backup/assets/js/Sortable.min.js': 'MIT'}
for f, want in samples.items():
    if os.path.isfile(f) and license_of(f) != want:
        fail(f'{f}: {license_of(f)}, expected {want} (D4)')
ok('module licenses are lent only by coherent modules (D4)')

# D4 extension (2026-12-11): copyright-only inherited files of GPLv3 modules.
copyright_only = {'daynight/page.daynight.php': 'Copyright 2022 Issabel Foundation',
                  'vmblast/page.vmblast.php': 'Copyright 2022 Issabel Foundation',
                  'core/page.trunks.php': 'Copyright 2006-2014 Schmooze Com Inc.',
                  'recordings/page.recordings.php': 'Copyright (C) 2023 Issabel Foundation.'}
for f, notice in copyright_only.items():
    if license_of(f) != 'GPL-3.0-or-later':
        fail(f'{f}: {license_of(f)}, expected GPL-3.0-or-later (D4 extension)')
    # The "**" catch-all lends the placeholder to every file; only an annotation naming the file counts.
    if any(lic == UNRESOLVED and any(p.pattern == re.escape(f) + r'\Z' for p in pats) for pats, lic, _ in ann):
        fail(f'{f}: REUSE.toml still annotates it as {UNRESOLVED} (D4 extension)')
    if notice not in open(f, encoding='utf-8').read():
        fail(f'{f}: original notice "{notice}" missing (D4 extension)')
ok(f'{len(copyright_only)} copyright-only files of GPLv3 modules are GPL-3.0-or-later (D4 extension)')

# D4 extension to framework (2026-12-11): only these three files with no upstream notice.
framework_d4 = ['framework/amp_conf/htdocs/admin/libraries/components.class.php',
                'framework/amp_conf/htdocs/admin/views/header.php',
                'framework/amp_conf/htdocs/admin/views/menu.php']
for f in framework_d4:
    if license_of(f) != 'GPL-3.0-or-later':
        fail(f'{f}: {license_of(f)}, expected GPL-3.0-or-later (D4 extension to framework)')
    if any(lic == UNRESOLVED and any(p.pattern == re.escape(f) + r'\Z' for p in pats) for pats, lic, _ in ann):
        fail(f'{f}: REUSE.toml still annotates it as {UNRESOLVED} (D4 extension to framework)')
ok(f'{len(framework_d4)} framework files of the D4 extension are GPL-3.0-or-later')

deb = open('debian/copyright', encoding='utf-8').read()
paras = [p for p in deb.split('\n\n') if p.startswith('Files:')]


def deb_license(path):
    hit = None
    for p in paras:
        files = re.match(r'Files:((?:.*\n?)(?:[ \t].*\n?)*)', p).group(1).split()
        # DEP-5: '*' also matches '/'.
        if any(re.compile(re.escape(g).replace(r'\*', '.*').replace(r'\?', '.') + r'\Z').match(path) for g in files):
            hit = re.search(r'^License: (.+)$', p, re.M).group(1)
    return hit


for f in gpl2only[:13]:
    if deb_license(f) != 'GPL-2.0-only':
        fail(f'{f}: debian/copyright says {deb_license(f)}, expected GPL-2.0-only (D1/D2)')
ok('digium_phones and the three tts files are GPL-2.0-only in debian/copyright (D1/D2)')

# D7: AGPLv3 without "+" is AGPL-3.0-only.
if not os.path.isfile('LICENSES/AGPL-3.0-only.txt'):
    fail('LICENSES/AGPL-3.0-only.txt missing (D7)')
for f in tracked:
    # A file with its own notice keeps it (the sv_SE translations say "or later").
    if f.startswith(('iaxsettings/', 'managersettings/')) and TAG not in open(f, 'rb').read().decode('latin-1'):
        lic = reuse(f)[0]
        if lic and lic.startswith('AGPL') and lic != 'AGPL-3.0-only':
            fail(f'{f}: {lic}, expected AGPL-3.0-only (D7)')
for f in ('iaxsettings/functions.inc.php', 'managersettings/functions.inc.php'):
    if license_of(f) != 'AGPL-3.0-only':
        fail(f'{f}: {license_of(f)}, expected AGPL-3.0-only (D7)')
ok('iaxsettings and managersettings are AGPL-3.0-only (D7)')
sys.exit(bad)
PY
rc=$?
if [ "$rc" -ne 0 ]; then
    echo "FAIL: the license decisions of 2026-12-04 and 2026-12-11 are not applied"
    exit 1
fi
echo "PASS: the license decisions of 2026-12-04 and 2026-12-11 are applied"
