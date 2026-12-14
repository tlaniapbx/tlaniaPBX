#!/usr/bin/env bash
# Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
#
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-3.0-or-later
# política de logrotate distribuida por tlaniapbx (/etc/logrotate.d/tlaniapbx, fuente debian/tlaniapbx.logrotate).
#
# En el servidor de referencia /var/log/asterisk es 0775 asterisk:asterisk (escribible por un grupo
# distinto de root): sin una directiva "su", logrotate rechaza todas las bitácoras de ese directorio
# ("parent directory has insecure permissions"), por lo que tlaniapbx.log nunca se rotaba.
# La prueba ejecuta "logrotate -d" sobre un árbol simulado con los mismos permisos. Con el checkout
# hermano de tlania-asterisk presente, también carga en la misma ejecución la política de Asterisk,
# que no debe listar tlaniapbx.log por segunda vez ("duplicate log entry").
# Se ejecuta como cualquier usuario (la verificación del directorio requiere root: listada en
# .github/ci/asroot); OMITE la ejecución de logrotate cuando no está instalado, salvo en CI (con CI
# definido), donde eso es un fallo.
set -uo pipefail
here=$(cd "$(dirname "$0")" && pwd)
lr=$here/../debian/tlaniapbx.logrotate
ast=${TLANIA_ASTERISK_LOGROTATE:-$here/../../tlania-asterisk/sources/asterisk.logrotate}
tmp=$(mktemp -d); trap 'rm -rf "$tmp"' EXIT
pass=0; fail=0
ok()  { pass=$((pass+1)); echo "PASS $*"; }
bad() { fail=$((fail+1)); echo "FAIL $*"; }

grep -qE '^[[:space:]]*su asterisk asterisk$' "$lr" && ok "su asterisk asterisk" || bad "no su asterisk asterisk"
grep -qE '^[[:space:]]*create 0640 asterisk asterisk$' "$lr" && ok "create 0640 asterisk asterisk kept" \
    || bad "create line changed"
grep -qx '/var/log/asterisk/tlaniapbx.log {' "$lr" && ok "rotates /var/log/asterisk/tlaniapbx.log" \
    || bad "log path changed"

# CI (con CI o GITHUB_ACTIONS definidos; .github/ci/deps instala logrotate) debe ejecutarla, nunca omitirla
in_ci() { [ -n "${CI:-}" ] || [ -n "${GITHUB_ACTIONS:-}" ]; }
if ! command -v logrotate >/dev/null 2>&1; then
    if in_ci; then bad "logrotate not installed in CI (.github/ci/deps)"; else echo "SKIP logrotate not installed"; fi
    echo "pass=$pass fail=$fail"; [ "$fail" = 0 ]; exit
fi

# /var/log/asterisk simulado como en un servidor de prueba: 0775 y un grupo distinto de root
d=$tmp/var/log/asterisk; mkdir -p "$d"; chmod 0755 "$tmp" "$tmp/var" "$tmp/var/log"; chmod 0775 "$d"
for f in tlaniapbx.log full messages messages.log security queue_log mmlog; do echo x > "$d/$f"; done
user=asterisk; group=asterisk
# como root, la cuenta real cuando existe; cualquier otro usuario solo puede hacer "su" a sí mismo
[ "$(id -u)" = 0 ] && getent passwd asterisk >/dev/null || { user=$(id -un); group=$(id -gn); }
if [ "$(id -u)" = 0 ]; then
    if getent passwd asterisk >/dev/null; then chown -R asterisk:asterisk "$d"; else chgrp daemon "$d"; fi
fi
fake() { # <src> <dst>: la misma política apuntando al árbol simulado y a una cuenta existente
    sed -e "s|/var/log/asterisk|$d|g" -e "s|su asterisk asterisk|su $user $group|" \
        -e "s|create 0640 asterisk asterisk|create 0640 $user $group|" "$1" > "$2"
}
mkdir "$tmp/conf"; fake "$lr" "$tmp/conf/tlaniapbx.logrotate"

out=$(logrotate -d -s "$tmp/state" "$tmp/conf/tlaniapbx.logrotate" 2>&1)
if printf '%s\n' "$out" | grep -q 'error:'; then
    bad "logrotate -d: $(printf '%s\n' "$out" | grep 'error:' | head -3)"
else
    ok "logrotate -d without errors (user $user)"
fi
printf '%s\n' "$out" | grep -q "considering log $d/tlaniapbx.log" && ok "tlaniapbx.log considered" \
    || bad "tlaniapbx.log not considered"

# control: el mismo archivo sin su reproduce el error visto en un servidor de prueba. logrotate verifica el
# directorio solo cuando se ejecuta como root (como lo hace logrotate.service): esta prueba está
# listada en .github/ci/asroot.
if [ "$(id -u)" = 0 ]; then
    sed '/^[[:space:]]*su /d' "$tmp/conf/tlaniapbx.logrotate" > "$tmp/nosu"
    ctl=$(logrotate -d -s "$tmp/state2" "$tmp/nosu" 2>&1)
    printf '%s\n' "$ctl" | grep -q 'insecure permissions' && ok "control: without su the 0775 directory is refused" \
        || bad "control did not reproduce the insecure permissions error"
else
    if in_ci; then bad "control needs root: list the test in .github/ci/asroot"
    else echo "SKIP control needs root (logrotate checks directory permissions only as root)"; fi
fi

# junto con la política de Asterisk de tlania-asterisk (como en /etc/logrotate.d)
if [ -f "$ast" ]; then
    fake "$ast" "$tmp/conf/asterisk"
    both=$(logrotate -d -s "$tmp/state3" "$tmp/conf" 2>&1)
    if printf '%s\n' "$both" | grep -q 'error:'; then
        bad "with asterisk policy: $(printf '%s\n' "$both" | grep 'error:' | head -3)"
    else
        ok "tlaniapbx and asterisk policies together without errors (no duplicate entry)"
    fi
else
    echo "SKIP tlania-asterisk policy not found ($ast)"
fi
echo "pass=$pass fail=$fail"
[ "$fail" = 0 ]
