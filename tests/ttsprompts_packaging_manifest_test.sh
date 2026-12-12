#!/bin/bash
# Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
#
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-3.0-or-later
# shellcheck disable=SC2015,SC2016,SC2034  # check() evalúa el texto de su condición más tarde, con eval
# Archivos de terceros de tlania-piper y tlania-piper-voices-es-mx: el manifiesto fijado
# (debian/third-party/manifest) y el script que los descarga durante la construcción
# (debian/fetch-third-party). Nada de esto usa la red: la descarga se prueba con URL file://
# locales (TLANIA_FETCH_ALLOW_FILE=1, que solo existe para esta prueba).
#   - cada entrada tiene paquete, nombre, versión, sha256 de 64 hexadecimales y una URL https en un
#     servidor permitido, fijada (sin main, master, latest ni HEAD);
#   - solo las dos voces de México que decidió el titular, sin es_MX-ald-x_low ni voces de España;
#   - el script copia un archivo con la suma correcta, se niega (código distinto de 0, sin dejar el
#     archivo) ante una suma incorrecta, y rechaza URL que no sean https.
set -u
top=$(cd "$(dirname "$0")/.." && pwd)
pass=0; fail=0
ok()  { pass=$((pass + 1)); echo "PASS: $*"; }
bad() { fail=$((fail + 1)); echo "FAIL: $*"; }
check() { if eval "$2"; then ok "$1"; else bad "$1"; fi; }
man=$top/debian/third-party/manifest
fetch=$top/debian/fetch-third-party
entries() { sed -e 's/#.*//' "$man" | awk 'NF'; }

check "manifest exists" '[ -f "$man" ]'
check "fetch script exists and is executable" '[ -x "$fetch" ]'
[ -f "$man" ] && [ -x "$fetch" ] || { echo "tests: pass=$pass fail=$fail"; exit 1; }

allowed='files\.pythonhosted\.org|github\.com|huggingface\.co'
n=0
while read -r pkg file version sha url extra; do
    n=$((n + 1))
    check "$file: five fields" '[ -n "$url" ] && [ -z "$extra" ]'
    check "$file: package is tlania-piper or tlania-piper-voices-es-mx" \
        '[ "$pkg" = tlania-piper ] || [ "$pkg" = tlania-piper-voices-es-mx ]'
    check "$file: plain file name" 'printf "%s\n" "$file" | grep -Eqx "[A-Za-z0-9][A-Za-z0-9._+-]*"'
    check "$file: version set" 'printf "%s\n" "$version" | grep -Eqx "[0-9a-f]{40}|[0-9]+(\.[0-9]+)+"'
    check "$file: sha256 of 64 hex" 'printf "%s\n" "$sha" | grep -Eqx "[0-9a-f]{64}"'
    check "$file: https URL on an allowed host" 'printf "%s\n" "$url" | grep -Eq "^https://($allowed)/"'
    check "$file: pinned URL (no main, master, latest or HEAD)" \
        '! printf "%s\n" "$url" | grep -Eqi "/(main|master|latest|head)(/|$)"'
    check "$file: URL names the pinned version" 'case $url in *"$version"*) true ;; *) false ;; esac'
done < <(entries)
check "manifest has entries" '[ "$n" -gt 0 ]'
check "no file listed twice" '[ "$(entries | awk "{print \$2}" | sort | uniq -d | wc -l)" = 0 ]'
check "no checksum listed twice" '[ "$(entries | awk "{print \$4}" | sort | uniq -d | wc -l)" = 0 ]'

# las voces: solo es_MX-ald-medium (la voz claude se retiró el 2026-12-11), con su configuración y su MODEL_CARD
voices=$(entries | awk '$1 == "tlania-piper-voices-es-mx" {print $2}' | sort | xargs)
expect="es_MX-ald-medium.MODEL_CARD es_MX-ald-medium.onnx es_MX-ald-medium.onnx.json"
check "voices package carries only es_MX-ald-medium with its MODEL_CARD" '[ "$voices" = "$expect" ]'
check "no es_MX-ald-x_low and no voice from Spain" '! entries | grep -Eq "x_low|es_ES"'
check "no es_MX-claude-high anywhere in debian/" '! grep -rq "claude-high" "$top/debian/control" "$top/debian/rules" "$top/debian/third-party"'
check "voices come from one pinned revision of rhasspy/piper-voices" \
    '[ "$(entries | awk "\$1 == \"tlania-piper-voices-es-mx\" {print \$3}" | sort -u | wc -l)" = 1 ] &&
     ! entries | awk "\$1 == \"tlania-piper-voices-es-mx\"" | grep -vq "https://huggingface.co/rhasspy/piper-voices/resolve/"'
# el motor: la rueda de Piper, la de pathvalidate y el código fuente correspondiente de las partes GPL
for f in piper_tts-1.9.0-cp39-abi3-manylinux_2_17_x86_64.manylinux2014_x86_64.manylinux_2_28_x86_64.whl \
         pathvalidate-3.3.1-py3-none-any.whl piper_tts-1.9.0.tar.gz; do
    check "tlania-piper lists $f" 'entries | awk "\$1 == \"tlania-piper\" {print \$2}" | grep -qxF "$f"'
done
check "tlania-piper lists the espeak-ng source at the commit the Piper wheel builds" \
    'entries | awk "\$1 == \"tlania-piper\" {print \$2}" | grep -Eqx "espeak-ng-[0-9a-f]{40}\.tar\.gz"'
check "onnxruntime is not vendored (python3-onnxruntime of Debian)" '! entries | grep -qi onnxruntime'

# el script de descarga, con un servidor file:// local
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
mkdir -p "$tmp/srv" "$tmp/out"
printf 'contenido de prueba\n' > "$tmp/srv/good.bin"
good=$(sha256sum "$tmp/srv/good.bin" | awk '{print $1}')
wrong=$(printf '%064d' 0)
printf 'tlania-piper good.bin 1.0 %s file://%s/srv/good.bin\n' "$good" "$tmp" > "$tmp/ok.manifest"
printf 'tlania-piper good.bin 1.0 %s file://%s/srv/good.bin\n' "$wrong" "$tmp" > "$tmp/bad.manifest"
printf 'tlania-piper good.bin 1.0 %s http://files.pythonhosted.org/good.bin\n' "$good" > "$tmp/http.manifest"

TLANIA_FETCH_ALLOW_FILE=1 "$fetch" "$tmp/ok.manifest" tlania-piper "$tmp/out" > "$tmp/log" 2>&1; rc=$?
check "right checksum: exit 0" '[ "$rc" = 0 ]'
check "right checksum: file in place with the same bytes" 'cmp -s "$tmp/srv/good.bin" "$tmp/out/good.bin"'
check "other packages of the manifest are not fetched" \
    'TLANIA_FETCH_ALLOW_FILE=1 "$fetch" "$tmp/ok.manifest" tlania-piper-voices-es-mx "$tmp/none" >/dev/null 2>&1 && [ -z "$(ls -A "$tmp/none" 2>/dev/null)" ]'

rm -rf "$tmp/out"; mkdir -p "$tmp/out"
TLANIA_FETCH_ALLOW_FILE=1 "$fetch" "$tmp/bad.manifest" tlania-piper "$tmp/out" > "$tmp/log" 2>&1; rc=$?
check "wrong checksum: refused (exit not 0)" '[ "$rc" != 0 ]'
check "wrong checksum: message names the file and the mismatch" 'grep -q "good.bin" "$tmp/log" && grep -qi "sha256" "$tmp/log"'
check "wrong checksum: nothing left in the destination" '[ -z "$(ls -A "$tmp/out")" ]'

# un archivo previo en el destino o en la caché solo se usa si su suma coincide
rm -rf "$tmp/out"; mkdir -p "$tmp/out" "$tmp/cache"
printf 'otro contenido\n' > "$tmp/cache/good.bin"
TLANIA_FETCH_ALLOW_FILE=1 TLANIA_FETCH_CACHE=$tmp/cache "$fetch" "$tmp/ok.manifest" tlania-piper "$tmp/out" > "$tmp/log" 2>&1; rc=$?
check "cached file with a wrong checksum: refused" '[ "$rc" != 0 ] && [ -z "$(ls -A "$tmp/out")" ]'
cp "$tmp/srv/good.bin" "$tmp/cache/good.bin"
printf 'tlania-piper good.bin 1.0 %s file://%s/srv/missing.bin\n' "$good" "$tmp" > "$tmp/cache.manifest"
TLANIA_FETCH_ALLOW_FILE=1 TLANIA_FETCH_CACHE=$tmp/cache "$fetch" "$tmp/cache.manifest" tlania-piper "$tmp/out" > "$tmp/log" 2>&1; rc=$?
check "cached file with the right checksum: used without downloading" '[ "$rc" = 0 ] && cmp -s "$tmp/srv/good.bin" "$tmp/out/good.bin"'

rm -rf "$tmp/out"; mkdir -p "$tmp/out"
"$fetch" "$tmp/ok.manifest" tlania-piper "$tmp/out" > "$tmp/log" 2>&1; rc=$?
check "file:// refused without TLANIA_FETCH_ALLOW_FILE" '[ "$rc" != 0 ] && [ -z "$(ls -A "$tmp/out")" ]'
"$fetch" "$tmp/http.manifest" tlania-piper "$tmp/out" > "$tmp/log" 2>&1; rc=$?
check "plain http refused" '[ "$rc" != 0 ] && [ -z "$(ls -A "$tmp/out")" ]'

echo "tests: pass=$pass fail=$fail"
[ "$fail" -eq 0 ]
