#!/bin/bash
# Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
#
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-3.0-or-later
# shellcheck disable=SC2015,SC2016,SC2034  # check() evalúa el texto de su condición más tarde, con eval
# Paquetes construidos del motor Piper y de las voces de México ($TLANIA_DEB_DIR, como en
# .github/ci/deb13.sh):
#   tlania-piper (amd64): el lanzador /usr/lib/tlania-piper/bin/piper, la copia privada de Piper y
#     pathvalidate en /usr/lib/tlania-piper/lib (sin las partes omitidas), nada en /usr/bin ni en la ruta
#     de Python del sistema, el código fuente correspondiente con sus sumas y el archivo copyright;
#   tlania-piper-voices-es-mx (all): las dos voces con su configuración y su MODEL_CARD.
# Cuando ambos están instalados (el paso de instalación de la CI los instala), sintetiza con las dos
# voces como usuario sin privilegios y comprueba un WAV mono no vacío.
set -u
top=$(cd "$(dirname "$0")/.." && pwd)
pass=0; fail=0
ok()  { pass=$((pass + 1)); echo "PASS: $*"; }
bad() { fail=$((fail + 1)); echo "FAIL: $*"; }
check() { if eval "$2"; then ok "$1"; else bad "$1"; fi; }
ver=$(dpkg-parsechangelog -l "$top/debian/changelog" -S Version 2>/dev/null)
man=$top/debian/third-party/manifest
voices="es_MX-ald-medium"

if [ -z "${TLANIA_DEB_DIR:-}" ]; then
    echo "NOTE: TLANIA_DEB_DIR is not set; the built packages were not checked"
else
    list() { dpkg-deb -c "$1" | awk '{ print $6 }' | sed 's|^\./|/|; s|/$||'; }
    mode() { dpkg-deb -c "$1" | awk -v p=".$2" '$6 == p { print $1 }'; }
    rels() { dpkg-deb -f "$1" "$2" | tr ',' '\n' | sed 's/^ *//; s/ *$//'; }

    pdeb=$TLANIA_DEB_DIR/tlania-piper_${ver}_amd64.deb
    check "built tlania-piper (amd64) present" '[ -f "$pdeb" ]'
    if [ -f "$pdeb" ]; then
        lib=/usr/lib/tlania-piper/lib
        check "tlania-piper: launcher /usr/lib/tlania-piper/bin/piper, mode 0755" \
            '[ "$(mode "$pdeb" /usr/lib/tlania-piper/bin/piper)" = "-rwxr-xr-x" ]'
        for f in piper_tts/__main__.py piper_tts/voice.py piper_tts/espeakbridge.so piper_tts/espeak-ng-data/phontab \
                 piper_tts/espeak-ng-data/es_dict piper_tts-1.9.0.dist-info/METADATA \
                 piper_tts-1.9.0.dist-info/licenses/COPYING pathvalidate/__init__.py; do
            check "tlania-piper ships $lib/$f" 'list "$pdeb" | grep -qxF "$lib/$f"'
        done
        for f in piper_tts/train piper_tts/http_server.py piper_tts/download_voices.py piper_tts/hebrew \
                 piper_tts/lithuanian piper_tts/rules piper_tts/tashkeel/model.onnx piper_tts-1.9.0.data; do
            check "tlania-piper leaves out $lib/$f" '! list "$pdeb" | grep -qE "^$lib/$f(/|$)"'
        done
        check "tlania-piper: nothing in /usr/bin, /usr/sbin or the system Python path" \
            '! list "$pdeb" | grep -qE "^/usr/(s?bin|lib/python3)(/|$)"'
        check "tlania-piper: no onnxruntime copy (Depends on python3-onnxruntime)" \
            '! list "$pdeb" | grep -qi "onnxruntime" && rels "$pdeb" Depends | grep -q "^python3-onnxruntime"'
        check "tlania-piper: every file root:root" '! dpkg-deb -c "$pdeb" | awk "\$2 != \"root/root\"" | grep -q .'
        check "tlania-piper: copyright file" 'list "$pdeb" | grep -qx /usr/share/doc/tlania-piper/copyright'
        src=/usr/share/tlania-piper/source
        x=$(mktemp -d); trap 'rm -rf "$x"' EXIT
        dpkg-deb -x "$pdeb" "$x"
        for f in piper_tts-1.9.0.tar.gz espeak-ng-724808c5a83f9ef95fdd0db886ba7ba537ff224a.tar.gz; do
            want=$(awk -v f="$f" '$2 == f { print $4 }' "$man")
            check "tlania-piper: $src/$f has the sha256 of the manifest" \
                '[ -n "$want" ] && [ "$(sha256sum "$x$src/$f" 2>/dev/null | cut -d" " -f1)" = "$want" ]'
        done
        check "tlania-piper: $src/SHA256SUMS verifies" '(cd "$x$src" && sha256sum -c --quiet SHA256SUMS)'
        check "tlania-piper: $src/README names the changes of Tlania" 'grep -q "Cambios de Tlania" "$x$src/README"'
        check "tlania-piper: copyright describes Piper, espeak-ng and pathvalidate (not the tlaniapbx tree)" \
            'c=$x/usr/share/doc/tlania-piper/copyright; grep -q "^Upstream-Name: Piper" "$c" && grep -q "Reece H. Dunn" "$c" && grep -q "Tsuyoshi Hombashi" "$c"'
    fi

    vdeb=$TLANIA_DEB_DIR/tlania-piper-voices-es-mx_${ver}_all.deb
    check "built tlania-piper-voices-es-mx (all) present" '[ -f "$vdeb" ]'
    if [ -f "$vdeb" ]; then
        vd=/usr/share/tlania/piper-voices
        expect=$(for v in $voices; do printf '%s\n' "$vd/$v.onnx" "$vd/$v.onnx.json" "$vd/$v.MODEL_CARD"; done | sort)
        check "tlania-piper-voices-es-mx: exactly the two voices with their config and MODEL_CARD" \
            '[ "$(list "$vdeb" | grep "^$vd/." | sort)" = "$expect" ]'
        check "tlania-piper-voices-es-mx: copyright file" 'list "$vdeb" | grep -qx /usr/share/doc/tlania-piper-voices-es-mx/copyright'
        y=$(mktemp -d); dpkg-deb -x "$vdeb" "$y"
        c=$y/usr/share/doc/tlania-piper-voices-es-mx/copyright
        check "tlania-piper-voices-es-mx: copyright quotes the license line of the MODEL_CARD" \
            'grep -qF "«* License: http://unlicense.org»" "$c"'
        check "tlania-piper-voices-es-mx: copyright no longer lists the retired es_MX-claude-high voice" \
            '! grep -q "^Files:.*es_MX-claude-high" "$c" && ! grep -qF "«* License: apache-2.0»" "$c"'
        for v in $voices; do
            check "$v: MODEL_CARD installed unchanged (sha256 of the manifest)" \
                '[ "$(sha256sum "$y/usr/share/tlania/piper-voices/$v.MODEL_CARD" | cut -d" " -f1)" = "$(awk -v f="$v.MODEL_CARD" "\$2 == f {print \$4}" "$man")" ]'
        done
        rm -rf "$y"
        check "tlania-piper-voices-es-mx: every file root:root, mode 0644" \
            '! dpkg-deb -c "$vdeb" | awk "\$1 ~ /^-/ && (\$2 != \"root/root\" || \$1 != \"-rw-r--r--\")" | grep -q .'
    fi
fi

# síntesis con los paquetes instalados
piper=/usr/lib/tlania-piper/bin/piper
if [ -x "$piper" ] && [ -f /usr/share/tlania/piper-voices/es_MX-ald-medium.onnx ]; then
    out=$(mktemp -d); trap 'rm -rf "$out" ${x:+"$x"}' EXIT
    for v in $voices; do
        printf '%s\n' 'Hola, esta es una prueba.' | "$piper" -m "/usr/share/tlania/piper-voices/$v.onnx" -f "$out/$v.wav" 2> "$out/$v.err"
        rc=$?
        check "installed Piper synthesizes with $v (exit 0)" '[ "$rc" = 0 ]'
        read -r ch rate frames < <(python3 -I -c 'import sys, wave; w = wave.open(sys.argv[1]); print(w.getnchannels(), w.getframerate(), w.getnframes())' "$out/$v.wav" 2>/dev/null)
        check "$v: mono WAV at 22050 Hz with at least half a second of audio (${ch:-?} ch, ${rate:-?} Hz, ${frames:-?} frames)" \
            '[ "${ch:-}" = 1 ] && [ "${rate:-}" = 22050 ] && [ "${frames:-0}" -gt 11025 ]'
        check "$v: no ONNX schema noise on stderr" '! grep -q "Schema error" "$out/$v.err"'
    done
    printf '%s\n' 'Hola' | "$piper" -m /nonexistent/voz.onnx -f "$out/x.wav" 2> "$out/missing.err"
    rc=$?
    check "missing voice: exit not 0 and the reason on stderr" '[ "$rc" != 0 ] && grep -q "Unable to find voice" "$out/missing.err"'
else
    echo "NOTE: tlania-piper and tlania-piper-voices-es-mx are not installed; no synthesis"
fi
echo "tests: pass=$pass fail=$fail"
[ "$fail" -eq 0 ]
