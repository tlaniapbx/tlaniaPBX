#!/bin/bash
# Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
#
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-3.0-or-later
# generate.sh [DESTINO]: genera los mensajes de voz de docs/sounds/prompts.tsv con espeak-ng y ffmpeg, en DESTINO
# (por omisión, la raíz del repositorio: reemplaza los archivos de los módulos). El formato sale de la extensión:
#   .wav PCM 16 bits mono 8000 Hz · .sln lineal 16 bits 8000 Hz · .sln16 lineal 16 bits 16000 Hz · .gsm GSM 6.10 8000 Hz
# La salida es reproducible byte a byte con las mismas versiones de espeak-ng y ffmpeg (README.md).
set -euo pipefail
here=$(cd "$(dirname "$0")" && pwd)
top=$(cd "$here/../.." && pwd)
dest=${1:-$top}
command -v espeak-ng >/dev/null || { echo "generate.sh: espeak-ng is not installed" >&2; exit 1; }
command -v ffmpeg >/dev/null || { echo "generate.sh: ffmpeg is not installed" >&2; exit 1; }
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
n=0
while IFS=$'\t' read -r file voice text; do
    case $file in ''|'#'*) continue ;; esac
    out=$dest/$file
    mkdir -p "$(dirname "$out")"
    # 150 palabras por minuto: un poco más lento que el valor por omisión, más claro por teléfono
    espeak-ng -v "$voice" -s 150 -w "$work/voice.wav" -- "$text"
    ff=(ffmpeg -nostdin -hide_banner -loglevel error -y -i "$work/voice.wav" -map_metadata -1 -fflags +bitexact -ac 1)
    case $file in
        *.wav)   "${ff[@]}" -ar 8000 -c:a pcm_s16le -flags +bitexact "$out" ;;
        *.sln16) "${ff[@]}" -ar 16000 -f s16le -c:a pcm_s16le "$out" ;;
        *.sln)   "${ff[@]}" -ar 8000 -f s16le -c:a pcm_s16le "$out" ;;
        *.gsm)   "${ff[@]}" -ar 8000 -f gsm -c:a libgsm "$out" ;;
        *) echo "generate.sh: unknown format: $file" >&2; exit 1 ;;
    esac
    n=$((n + 1))
done < "$here/prompts.tsv"
echo "generate.sh: $n files in $dest"
