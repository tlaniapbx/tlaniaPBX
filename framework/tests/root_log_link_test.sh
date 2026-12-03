#!/usr/bin/env bash
# Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
#
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-3.0-or-later
# Los archivos de bitácora de TlaniaPBX (IPBX_LOG_FILE, /var/log/asterisk/tlaniapbx.log, e IPBXDBUGFILE,
# /var/log/asterisk/tlaniapbx_dbug) viven en un directorio que posee el usuario asterisk. install_amp
# se ejecuta como root (run-install-amp, tlania-firstboot) y registra cada línea de out(): root nunca debe
# abrir esas rutas por sí mismo, o un enlace simbólico que el usuario asterisk haya colocado ahí haría que root escriba al final de
# (o cree) cualquier archivo del sistema. Como root, tlaniapbx_log() y dbug_write() entregan el texto a
# un escritor que se ejecuta como el usuario de instalación ($runas_uid, nunca uid/gid 0), que abre la
# ruta con los derechos de ese usuario; un proceso que no es root escribe directamente, como antes.
# Se ejecuta como root (.github/ci/asroot): necesita runuser y un segundo usuario (nobody hace las veces de
# asterisk). Uso: bash framework/tests/root_log_link_test.sh
set -uo pipefail
here=$(cd "$(dirname "$0")" && pwd)
lib=$here/../amp_conf/htdocs/admin/libraries/utility.functions.php
pass=0; fail=0
ok()  { pass=$((pass+1)); echo "PASS $*"; }
bad() { fail=$((fail+1)); echo "FAIL $*"; }
if [ "$(id -u)" != 0 ]; then echo "FAIL must run as root (see .github/ci/asroot)"; exit 1; fi
user=nobody
getent passwd "$user" >/dev/null || { echo "FAIL no user $user"; exit 1; }
tmp=$(mktemp -d); trap 'rm -rf "$tmp"' EXIT
chmod 0755 "$tmp"
logdir=$tmp/log            # representa /var/log/asterisk: propiedad del usuario sin privilegios
mkdir "$logdir" && chown "$user:" "$logdir" && chmod 0755 "$logdir"
as_user() { runuser -u "$user" -- "$@"; }

# php_log <runas_uid> <archivo de bitácora> <archivo dbug>: out(), error() y dbug_write() como este proceso
php_log() {
    php -d display_errors=stderr -r '
        include $argv[1];
        $runas_uid = $argv[2];
        $amp_conf["IPBX_LOG_FILE"] = $argv[3];
        $amp_conf["IPBXDBUGFILE"] = $argv[4];
        out("probe-out-line");
        error("probe-error-line");
        dbug_write("probe-dbug-line\n");
    ' "$lib" "$@" >/dev/null
}
victim() { printf 'keep\n' > "$1"; chmod 0644 "$1"; }
same() { [ "$(stat -c '%U:%G %a %s' "$1")" = "root:root 644 5" ] && [ "$(cat "$1")" = keep ]; }

# 1. enlaces simbólicos plantados hacia archivos existentes de root: ambos quedan intactos
victim "$tmp/victim-log"; victim "$tmp/victim-dbug"
as_user ln -s "$tmp/victim-log" "$logdir/tlaniapbx.log"
as_user ln -s "$tmp/victim-dbug" "$logdir/tlaniapbx_dbug"
php_log "$user" "$logdir/tlaniapbx.log" "$logdir/tlaniapbx_dbug"
same "$tmp/victim-log" && ok "root logging: a planted tlaniapbx.log link does not reach its root-owned target" \
    || bad "root logging wrote through the planted link: $(stat -c '%U %a %s' "$tmp/victim-log") $(head -c 120 "$tmp/victim-log" | tr '\n' ' ')"
same "$tmp/victim-dbug" && ok "root dbug_write: a planted tlaniapbx_dbug link does not reach its root-owned target" \
    || bad "root dbug_write wrote through the planted link: $(head -c 120 "$tmp/victim-dbug" | tr '\n' ' ')"
[ -L "$logdir/tlaniapbx.log" ] && ok "the planted link itself is left as it is" || bad "planted link replaced"

# 2. dangling links: root never creates their targets
rm -f "$logdir/tlaniapbx.log" "$logdir/tlaniapbx_dbug"
as_user ln -s "$tmp/created-log" "$logdir/tlaniapbx.log"
as_user ln -s "$tmp/created-dbug" "$logdir/tlaniapbx_dbug"
php_log "$user" "$logdir/tlaniapbx.log" "$logdir/tlaniapbx_dbug"
[ ! -e "$tmp/created-log" ] && [ ! -e "$tmp/created-dbug" ] \
    && ok "root logging: dangling planted links do not create files in a root directory" \
    || bad "root created the target of a dangling link: $(ls -l "$tmp"/created-* 2>&1 | tr '\n' ' ')"

# 3. una ruta de bitácora en un directorio que solo root puede escribir (un ajuste cambiado en la base de datos): no se escribe nada
mkdir "$tmp/rootonly"
php_log "$user" "$tmp/rootonly/x.log" "$tmp/rootonly/x.dbug"
[ -z "$(ls -A "$tmp/rootonly")" ] && ok "root logging never writes where the installation user cannot" \
    || bad "root wrote into a root-only directory: $(ls -A "$tmp/rootonly" | tr "\n" " ")"

# 4. el caso normal: los archivos los crea el usuario de instalación y reciben cada línea
rm -f "$logdir/tlaniapbx.log" "$logdir/tlaniapbx_dbug"
php_log "$user" "$logdir/tlaniapbx.log" "$logdir/tlaniapbx_dbug"
[ "$(stat -c %U "$logdir/tlaniapbx.log" 2>/dev/null)" = "$user" ] && grep -q 'probe-out-line' "$logdir/tlaniapbx.log" \
    && grep -q 'probe-error-line' "$logdir/tlaniapbx.log" \
    && ok "root logging: tlaniapbx.log created by $user with the out() and error() lines" \
    || bad "tlaniapbx.log: $(stat -c '%U %a' "$logdir/tlaniapbx.log" 2>&1) $(cat "$logdir/tlaniapbx.log" 2>&1 | head -3 | tr '\n' ' ')"
[ "$(stat -c %U "$logdir/tlaniapbx_dbug" 2>/dev/null)" = "$user" ] && grep -qx 'probe-dbug-line' "$logdir/tlaniapbx_dbug" \
    && ok "root dbug_write: tlaniapbx_dbug created by $user with the line" \
    || bad "tlaniapbx_dbug: $(stat -c '%U' "$logdir/tlaniapbx_dbug" 2>&1) $(cat "$logdir/tlaniapbx_dbug" 2>&1 | head -2)"
php_log "$user" "$logdir/tlaniapbx.log" "$logdir/tlaniapbx_dbug"
[ "$(grep -c probe-out-line "$logdir/tlaniapbx.log")" = 2 ] && [ "$(grep -c probe-dbug-line "$logdir/tlaniapbx_dbug")" = 2 ] \
    && ok "a second run appends (nothing truncated)" || bad "second run: $(grep -c probe-out-line "$logdir/tlaniapbx.log") out lines"

# 5. un usuario de instalación inutilizable (uid 0, desconocido): no se escribe nada y nada falla
rm -f "$logdir/tlaniapbx.log" "$logdir/tlaniapbx_dbug"
for u in root 'no-such-user-x' 'bad user;id'; do
    php_log "$u" "$logdir/tlaniapbx.log" "$logdir/tlaniapbx_dbug"; rc=$?
    [ "$rc" = 0 ] && [ ! -e "$logdir/tlaniapbx.log" ] && [ ! -e "$logdir/tlaniapbx_dbug" ] \
        && ok "installation user '$u': nothing logged as root, exit 0" || bad "user '$u': rc $rc, $(ls "$logdir" | tr "\n" " ")"
done

# 6. sin ser root: escribe directamente, como antes
rm -f "$logdir/tlaniapbx.log" "$logdir/tlaniapbx_dbug"; as_user touch "$logdir/tlaniapbx.log"
out=$(as_user php -d display_errors=stderr -r '
    include $argv[1];
    $amp_conf["IPBX_LOG_FILE"] = $argv[2];
    $amp_conf["IPBXDBUGFILE"] = $argv[3];
    out("user-out-line"); dbug_write("user-dbug-line\n");' "$lib" "$logdir/tlaniapbx.log" "$logdir/tlaniapbx_dbug" 2>&1)
grep -q 'user-out-line' "$logdir/tlaniapbx.log" && grep -qx 'user-dbug-line' "$logdir/tlaniapbx_dbug" \
    && ok "as the unprivileged user: lines appended directly (behaviour unchanged)" || bad "unprivileged logging: $out"
grep -q 'user-out-line' <<< "$out" && ok "out() still prints the line" || bad "out() output: $out"

echo "pass=$pass fail=$fail"
[ "$fail" = 0 ]
