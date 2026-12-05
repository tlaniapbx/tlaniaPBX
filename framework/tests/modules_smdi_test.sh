#!/bin/bash
# Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
#
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-3.0-or-later
# NUEVA-11: res_smdi avisaba en cada recarga de Asterisk "No SMDI interfaces were specified to listen on"
# (SMDI necesita un puerto serie hacia un sistema de mensajería externo; ninguna instalación de Tlania lo
# trae configurado y no hay un smdi.conf válido sin ese puerto). app_voicemail y chan_dahdi lo declaran
# opcional, así que la plantilla de modules.conf lo descarga. Como "noload" gana sobre cualquier "load"
# (también el de modules_custom.conf), el comentario debe explicar que para usar SMDI se comenta esa línea.
# Uso: bash framework/tests/modules_smdi_test.sh   (exit 1 si falla)
f=$(dirname "$0")/../amp_conf/astetc/modules.conf; fail=0
check() { if eval "$2"; then echo "PASS: $1"; else echo "FAIL: $1"; fail=1; fi; }
check "res_smdi.so is not loaded" "grep -q '^noload => res_smdi.so' $f"
check "the comment explains how to enable SMDI (comment out the noload line, smdi.conf)" \
  "grep -B8 '^noload => res_smdi.so' $f | grep -q 'smdi.conf' && grep -B8 '^noload => res_smdi.so' $f | grep -qi 'comente'"
check "the previously unloaded modules are still unloaded" \
  "grep -q '^noload => res_phoneprov.so' $f && grep -q '^noload => chan_skinny.so' $f"
check "modules_custom.conf is still included last" "[ \"\$(grep -v '^\s*\(;\|\$\)' $f | tail -1)\" = '#include modules_custom.conf' ]"
[ $fail = 0 ] && echo "ALL PASS" || echo "FAILED"; exit $fail
