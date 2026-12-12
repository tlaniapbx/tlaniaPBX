#!/usr/bin/env bash
# Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
#
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-3.0-or-later
# Varias pruebas ejecutan el JavaScript real de las páginas con node y, sin node, se saltan esa parte
# («SKIP: … (node not installed)»). El CI (.github/ci/deb13.sh) no instalaba node, así que esas partes
# nunca corrían allí. Esta prueba comprueba:
#  - que .github/ci/deps declara el paquete nodejs (lo instala deb13.sh antes de las pruebas);
#  - en el CI (TLANIA_DEB_DIR definido, lo exporta deb13.sh) o con node instalado: que node está disponible
#    y que ninguna de las pruebas que lo usan se salta su parte de node.
#
# Uso: bash tests/ci_node_available_test.sh   (exit 1 ante cualquier FAIL)
set -uo pipefail
root=$(cd "$(dirname "$0")/.." && pwd)
cd "$root" || { echo "FAIL: cannot enter $root"; exit 2; }
fails=0
check() { if [ "$2" = 0 ]; then echo "PASS: $1"; else echo "FAIL: $1${3:+ -- $3}"; fails=$((fails+1)); fi; }

sed -e 's/#.*//' .github/ci/deps | grep -qw nodejs
check 'the CI test packages (.github/ci/deps) include nodejs' $?

node=$(command -v node || true)
if [ -n "${TLANIA_DEB_DIR:-}" ] || [ -n "$node" ]; then
    [ -n "$node" ]
    check 'node is installed where the tests run' $? 'node not found in PATH'
    if [ -n "$node" ]; then
        echo "node: $("$node" --version)"
        # pruebas con una parte que solo corre con node
        skipped=""
        for t in $(grep -l 'command -v node' tests/*_test.php | grep -v "^tests/ci_node_available_test"); do
            if php -d error_reporting=-1 "$t" 2>&1 | grep -q 'node not installed'; then skipped="$skipped $t"; fi
        done
        [ -z "$skipped" ]
        check 'no test skips its node part' $? "skipped:$skipped"
    fi
else
    echo "SKIP: node checks (node not installed and not in the CI)"
fi

[ "$fails" = 0 ] && echo "RESULT: all passed" || echo "RESULT: $fails failed"
[ "$fails" = 0 ]
