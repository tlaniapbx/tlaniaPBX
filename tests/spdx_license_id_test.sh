#!/usr/bin/env bash
# Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
#
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-3.0-or-later
# Compuerta: un archivo versionado que declara su titular con una etiqueta SPDX de copyright en
# su cabecera también debe declarar su licencia con la etiqueta SPDX de licencia. Sin ella, REUSE
# lo deja en la licencia provisional sin resolver (incidentes UL-048..UL-051 del registro de
# licencias de tlania-distro).
#
# Uso: bash tests/spdx_license_id_test.sh [raíz-del-repositorio]
# Termina con 0 cuando todo está limpio; de lo contrario, 1 y una línea por archivo sin licencia.
set -uo pipefail
root=${1:-$(cd "$(dirname "$0")/.." && pwd)}
cd "$root" || { echo "FAIL: cannot enter $root"; exit 2; }

# Las etiquetas se arman por partes para que este archivo no las contenga literalmente.
copyright_tag='SPDX-''FileCopyrightText:'
license_tag='SPDX-''License-Identifier:'

fail=0
while IFS= read -r -d '' f; do
    case "$f" in
        *.md|*.csv|*.txt|LICENSES/*|REUSE.toml) continue ;;
    esac
    [ -f "$f" ] || continue
    head -n 40 -- "$f" | grep -q -- "$copyright_tag" || continue
    if ! head -n 60 -- "$f" | grep -q -- "$license_tag"; then
        echo "FAIL: $f: copyright tag without a license identifier"
        fail=1
    fi
done < <(git ls-files -z)

if [ "$fail" -ne 0 ]; then
    exit 1
fi
echo "PASS: every SPDX copyright tag comes with a license identifier"
