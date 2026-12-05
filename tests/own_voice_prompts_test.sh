#!/bin/bash
# Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
#
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-3.0-or-later
# shellcheck disable=SC2016  # check() evalúa el texto de su condición más tarde, con eval
# UL-058, decisión D5 «Reemplazarlas»: las 108 grabaciones de voz de FreePBX sin licencia se retiraron. Los módulos
# llevan mensajes propios de Tlania generados con espeak-ng a partir de docs/sounds/prompts.tsv (docs/sounds/README.md).
#  1. ningún archivo del árbol tiene el SHA-256 de una grabación retirada (tests/own_voice_prompts/removed-sha256.txt);
#  2. todo archivo de sonido de un módulo está en prompts.tsv, y todo renglón de prompts.tsv existe;
#  3. cada archivo tiene el formato que indica su extensión (.wav: PCM 16 bits, mono, 8000 Hz; .sln: lineal de 16 bits
#     a 8000 Hz, tamaño par; .sln16: lo mismo a 16000 Hz; .gsm: tramas GSM 6.10 de 33 bytes) y dura entre 0.3 y 15 s;
#  4. los mensajes que nadie usa no se reemplazaron (dir-intro-*, speed-*-hash de en_GB);
#  5. con espeak-ng y ffmpeg instalados, docs/sounds/generate.sh reproduce los archivos byte a byte.
set -u
top=$(cd "$(dirname "$0")/.." && pwd)
pass=0; fail=0
ok()  { pass=$((pass + 1)); echo "PASS: $*"; }
bad() { fail=$((fail + 1)); echo "FAIL: $*"; }
check() { if eval "$2"; then ok "$1"; else bad "$1"; fi; }
tsv=$top/docs/sounds/prompts.tsv
removed=$top/tests/own_voice_prompts/removed-sha256.txt
sounds() { (cd "$top" && find . \( -path ./tgzassets -o -path ./.git -o -path ./tests -o -path ./docs -o -path ./debian \) -prune -o \
    -type f \( -name '*.sln' -o -name '*.sln16' -o -name '*.gsm' -o -name '*.wav' -o -name '*.ulaw' -o -name '*.alaw' \
    -o -name '*.g722' -o -name '*.mp3' \) -print | sed 's|^\./||' | sort); }
listed() { grep -v '^#' "$tsv" 2>/dev/null | cut -f1 | sort; }

# 1
check "removed-sha256.txt lists the 108 removed recordings" '[ "$(grep -vc "^#" "$removed")" = 108 ]'
hits=$(cd "$top" && sounds | xargs -r sha256sum | awk '{print $1}' | grep -xFf <(grep -v '^#' "$removed" | awk '{print $1}'))
check "no recording in the tree is one of the removed ones" '[ -z "$hits" ]'
# 2
check "docs/sounds/prompts.tsv exists" '[ -f "$tsv" ]'
extra=$(comm -23 <(sounds) <(listed)); missing=$(comm -13 <(sounds) <(listed))
check "every module sound file is listed in prompts.tsv" '[ -z "$extra" ]' ; [ -n "$extra" ] && echo "$extra" | head -5
check "every prompts.tsv file exists" '[ -z "$missing" ]'; [ -n "$missing" ] && echo "$missing" | head -5
check "every prompts.tsv line has a file, a voice and a text" '! grep -v "^#" "$tsv" | awk -F"\t" "NF != 3 || \$2 == \"\" || \$3 == \"\"" | grep -q .'
# 3
fmt_ok() { # fmt_ok RUTA: el formato coincide con la extensión
    local f=$top/$1 size dur
    size=$(stat -c %s "$f")
    case $1 in
        *.wav) [ "$(ffprobe -v error -show_entries stream=codec_name,sample_rate,channels -of csv=p=0 "$f" 2>/dev/null)" = "pcm_s16le,8000,1" ] || return 1
               dur=$(ffprobe -v error -show_entries format=duration -of csv=p=0 "$f") ;;
        *.sln16) [ $((size % 2)) = 0 ] || return 1; dur=$(echo "$size / 32000" | bc -l) ;;
        *.sln) [ $((size % 2)) = 0 ] || return 1; dur=$(echo "$size / 16000" | bc -l) ;;
        *.gsm) [ $((size % 33)) = 0 ] || return 1; dur=$(echo "$size / 33 * 0.02" | bc -l) ;;
        *) return 1 ;;
    esac
    [ "$(echo "$dur >= 0.3 && $dur <= 15" | bc -l)" = 1 ]
}
if command -v ffprobe >/dev/null && command -v bc >/dev/null; then
    for f in $(listed); do
        [ -f "$top/$f" ] || continue
        check "$f: format and duration" 'fmt_ok "$f"'
    done
else
    echo "NOTE: ffprobe or bc not installed; formats not checked"
fi
# 4
for f in framework/amp_conf/sounds/dir-intro-fnln.gsm framework/amp_conf/sounds/dir-intro-fn-oper.gsm \
         speeddial/sounds/en_GB/speed-enterlocation-hash.sln speeddial/sounds/en_GB/speed-enternumber-hash.sln16; do
    check "unused prompt $f not shipped" '[ ! -e "$top/$f" ]'
done
# 5
if command -v espeak-ng >/dev/null && command -v ffmpeg >/dev/null && [ -x "$top/docs/sounds/generate.sh" ]; then
    out=$(mktemp -d); trap 'rm -rf "$out"' EXIT
    "$top/docs/sounds/generate.sh" "$out" >/dev/null 2>&1
    diff=$(for f in $(listed); do cmp -s "$top/$f" "$out/$f" || echo "$f"; done)
    check "generate.sh reproduces every file byte for byte" '[ -z "$diff" ]'; [ -n "$diff" ] && echo "$diff" | head -5
else
    echo "NOTE: espeak-ng or ffmpeg not installed; reproduction not checked"
fi
echo "tests: pass=$pass fail=$fail"
[ "$fail" -eq 0 ]
