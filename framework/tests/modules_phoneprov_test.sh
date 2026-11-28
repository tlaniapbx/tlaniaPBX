#!/bin/bash
# Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
#
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-3.0-or-later
# res_phoneprov avisaba en cada carga de Asterisk "Unable to find a valid server address or name" (la
# plantilla no define serveraddr y ningún módulo usa el provisionamiento de Asterisk). La plantilla de
# modules.conf lo descarga junto con su proveedor PJSIP, que depende de él, y deja el include de
# modules_custom.conf al final para que un sitio pueda reactivarlo con "load =>".
# Uso: bash framework/tests/modules_phoneprov_test.sh   (exit 1 si falla)
f=$(dirname "$0")/../amp_conf/astetc/modules.conf; fail=0
check() { if eval "$2"; then echo "PASS: $1"; else echo "FAIL: $1"; fail=1; fi; }
check "res_phoneprov.so is not loaded" "grep -q '^noload => res_phoneprov.so' $f"
check "its PJSIP provider (it depends on res_phoneprov) is not loaded either" "grep -q '^noload => res_pjsip_phoneprov_provider.so' $f"
check "modules_custom.conf is still included after the noload lines (a site can re-enable them)" \
  "[ \$(grep -n '^noload => res_phoneprov.so' $f | cut -d: -f1) -lt \$(grep -n '^#include modules_custom.conf' $f | cut -d: -f1) ]"
check "nothing in the repo depends on Asterisk phoneprov" "! grep -rIl --include=*.php --include=*.conf -e 'phoneprov_users' -e 'res_phoneprov' $(dirname "$0")/../../*/ 2>/dev/null | grep -v -e tests/ -e docs/ -e astetc/modules.conf | grep -q ."
[ $fail = 0 ] && echo "ALL PASS" || echo "FAILED"; exit $fail
