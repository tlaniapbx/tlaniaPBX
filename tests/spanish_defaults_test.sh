#!/bin/bash
# Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
#
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-3.0-or-later
# Valores por omisión en español, como asterisk.conf "defaultlanguage = es", encontrados al ilustrar la
# guía de capacitación sobre alpha.4 (registro de fallas PBA-008 y PBA-009):
# - ConfBridge toma el idioma del canal anunciador del perfil de sala ([default_bridge] language),
#   no del canal de quien llama: sin él los avisos salen en inglés.
# - Un anuncio nuevo debe proponer es-ES para Texto a Voz, no el primer valor de la lista (en-US).
# Lee las fuentes; no necesita servidor ni Asterisk.
# Uso: bash tests/spanish_defaults_test.sh
here=$(cd "$(dirname "$0")/.." && pwd)
fails=0 n=0
check() { n=$((n + 1)); if [ "$2" = 0 ]; then echo "PASS: $1"; else echo "FAIL: $1${3:+ — $3}"; fails=$((fails + 1)); fi; }

grep -q "\$this->_confbridge\['bridge'\]\['default_bridge'\] = array('language' => 'es');" "$here/conferences/functions.inc.php"
check "conferences: [default_bridge] sets language=es for the announcer channel" $?
grep -q "^\$tts_lang *= isset(\$_POST\['tts_lang'\]) *? \$_POST\['tts_lang'\] *: 'es-ES';" "$here/announcement/page.announcement.php"
check "announcement: a new announcement proposes es-ES for text to speech" $?
grep -q "\$tts_lang *= \$row\['tts_lang'\];" "$here/announcement/page.announcement.php"
check "announcement: editing keeps the stored language" $?
echo "RESUMEN PASS=$((n - fails)) FAIL=$fails"
[ "$fails" = 0 ]
