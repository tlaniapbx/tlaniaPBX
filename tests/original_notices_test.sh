#!/usr/bin/env bash
# Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
#
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-3.0-or-later
# Compuerta: los avisos de licencia originales y el <publisher> de module.xml que el renombrado
# mecánico (commit 8bfeeeba) alteró quedan restaurados byte por byte (UL-058, decisión D6; regla
# «el aviso original nunca se edita» de AGENTS.md). tests/lib/original_notices.tsv guarda, por
# archivo, el SHA-256 de cada línea original tomada del blob anterior al renombrado; la prueba
# exige que el archivo contenga esa línea exacta. Cuando la tercera columna dice «yes», el archivo
# fue modificado por Tlania y debe llevar el bloque 1.1 de HEADER-STANDARD antes del aviso.
#
# Uso: bash tests/original_notices_test.sh [raíz-del-repositorio]
# Termina con 0 cuando todo está limpio; de lo contrario, 1 y una línea por cada problema.
set -uo pipefail
root=${1:-$(cd "$(dirname "$0")/.." && pwd)}
fixture=$(cd "$(dirname "$0")" && pwd)/lib/original_notices.tsv
[ -f "$fixture" ] || { echo "FAIL: $fixture missing"; exit 2; }
cd "$root" || { echo "FAIL: cannot enter $root"; exit 2; }

python3 -I - "$fixture" <<'PY'
import collections, hashlib, re, sys

want = collections.defaultdict(list)
block = {}
for row in open(sys.argv[1], encoding='utf-8'):
    row = row.rstrip('\n')
    if not row or row.startswith('#'):
        continue
    path, digest, tlania_block = row.split('\t')
    want[path].append(digest)
    block[path] = tlania_block == 'yes'

bad = 0
for path, digests in sorted(want.items()):
    try:
        lines = open(path, 'rb').read().split(b'\n')
    except OSError:
        print(f'FAIL: {path}: missing')
        bad = 1
        continue
    have = collections.Counter(hashlib.sha256(l).hexdigest() for l in lines)
    for digest, n in collections.Counter(digests).items():
        if have[digest] < n:
            print(f'FAIL: {path}: original notice line {digest[:12]} not restored')
            bad = 1
    if block[path]:
        first = next((i for i, l in enumerate(lines) if hashlib.sha256(l).hexdigest() in digests), len(lines))
        head = b'\n'.join(lines[:first])
        if not (b'Tlania PBX' in head and re.search(rb'SPDX-' rb'License-Identifier: \S+', head)):
            print(f'FAIL: {path}: no Tlania 1.1 block before the original notice')
            bad = 1

print(f'checked {sum(len(d) for d in want.values())} lines in {len(want)} files')
sys.exit(bad)
PY
rc=$?
if [ "$rc" -ne 0 ]; then
    echo "FAIL: original notices altered by the rename are not restored"
    exit 1
fi
echo "PASS: every original notice and module publisher altered by the rename is restored verbatim"
