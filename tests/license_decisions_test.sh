#!/usr/bin/env bash
# Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
#
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-3.0-or-later
# Compuerta de las decisiones de licencia del titular del 2026-12-04 (UL-058 / R-010; tlania-distro,
# docs/legal/AUDIT-REPORT.md, sección 14). Resuelve la licencia de cada archivo como REUSE: la
# etiqueta SPDX dentro del archivo gana; si no hay, gana la última anotación de REUSE.toml que
# coincide. Comprueba:
#   D1     digium_phones: los 10 PHP con aviso de Digium y functions.inc.php son GPL-2.0-only.
#   D2/D3  los 17 PHP GPL-2.0-only (digium_phones 10, tts 3, accountcodepreserve, extensionsettings,
#          phpinfo, php-asmanager.php) se registran como GPL-2.0-only.
#   D4     un archivo sin aviso solo toma la licencia del módulo cuando el módulo tiene module.xml y
#          LICENSE coherentes; los módulos sin licencia de módulo siguen con el marcador.
#   D5     las 108 grabaciones de voz son NOASSERTION en REUSE.toml y en debian/copyright (nunca GPL).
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
gpl2only += ['tts/functions.inc.php', 'tts/page.tts.php', 'tts/page.ttsadmin.php',
             'accountcodepreserve/functions.inc.php', 'extensionsettings/page.extensionsettings.php',
             'phpinfo/page.phpinfo.php', 'framework/amp_conf/htdocs/admin/libraries/php-asmanager.php']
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

# D5: the 108 voice prompts.
sound_dirs = ('core/sounds/', 'dictate/sounds/', 'directory/sounds/', 'findmefollow/sounds/',
              'framework/amp_conf/sounds/', 'ivr/sounds/', 'paging/sounds/', 'pbdirectory/sounds/',
              'speeddial/sounds/')
sounds = [f for f in tracked if f.startswith(sound_dirs)]
for f in sounds:
    lic, holders = reuse(f)
    if lic != UNRESOLVED or holders != ['NOASSERTION']:
        fail(f'{f}: REUSE.toml says {lic} / {holders}, expected NOASSERTION (D5)')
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


for f in sounds:
    if deb_license(f) != UNRESOLVED:
        fail(f'{f}: debian/copyright says {deb_license(f)}, expected {UNRESOLVED} (D5)')
if not re.search(r'^License: ' + re.escape(UNRESOLVED) + r'\n ', deb, re.M):
    fail('debian/copyright has no stand-alone License paragraph for the placeholder')
for f in gpl2only[:13]:
    if deb_license(f) != 'GPL-2.0-only':
        fail(f'{f}: debian/copyright says {deb_license(f)}, expected GPL-2.0-only (D1/D2)')
ok(f'{len(sounds)} voice prompts are NOASSERTION in REUSE.toml and debian/copyright (D5)')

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
    echo "FAIL: the license decisions of 2026-12-04 are not applied"
    exit 1
fi
echo "PASS: the license decisions of 2026-12-04 are applied"
