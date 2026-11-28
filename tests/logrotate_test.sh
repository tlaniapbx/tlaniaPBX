#!/usr/bin/env bash
# Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
#
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-3.0-or-later
# logrotate policy shipped by tlaniapbx (/etc/logrotate.d/tlaniapbx, source debian/tlaniapbx.logrotate).
#
# On the reference server /var/log/asterisk is 0775 asterisk:asterisk (group writable by a
# group other than root): without a "su" directive logrotate refuses every log in it
# ("parent directory has insecure permissions"), so tlaniapbx.log was never rotated.
# The test runs "logrotate -d" against a fake tree with the same permissions. With the
# sibling tlania-asterisk checkout present it also loads the Asterisk policy in the same
# run, which must not list tlaniapbx.log a second time ("duplicate log entry").
# Runs as any user (the directory check needs root: listed in .github/ci/asroot); SKIPs the
# logrotate run when logrotate is not installed, except in CI (CI set), where that fails.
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

# CI (CI or GITHUB_ACTIONS set; .github/ci/deps installs logrotate) must run it, never skip
in_ci() { [ -n "${CI:-}" ] || [ -n "${GITHUB_ACTIONS:-}" ]; }
if ! command -v logrotate >/dev/null 2>&1; then
    if in_ci; then bad "logrotate not installed in CI (.github/ci/deps)"; else echo "SKIP logrotate not installed"; fi
    echo "pass=$pass fail=$fail"; [ "$fail" = 0 ]; exit
fi

# fake /var/log/asterisk like the VM: 0775 and a non-root group
d=$tmp/var/log/asterisk; mkdir -p "$d"; chmod 0755 "$tmp" "$tmp/var" "$tmp/var/log"; chmod 0775 "$d"
for f in tlaniapbx.log full messages messages.log security queue_log mmlog; do echo x > "$d/$f"; done
user=asterisk; group=asterisk
# as root the real account when it exists; any other user can only "su" to itself
[ "$(id -u)" = 0 ] && getent passwd asterisk >/dev/null || { user=$(id -un); group=$(id -gn); }
if [ "$(id -u)" = 0 ]; then
    if getent passwd asterisk >/dev/null; then chown -R asterisk:asterisk "$d"; else chgrp daemon "$d"; fi
fi
fake() { # <src> <dst>: same policy pointed at the fake tree and at an existing account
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

# control: the same file without su reproduces the error seen on the VM. logrotate checks
# the directory only when it runs as root (as logrotate.service does): this test is listed
# in .github/ci/asroot.
if [ "$(id -u)" = 0 ]; then
    sed '/^[[:space:]]*su /d' "$tmp/conf/tlaniapbx.logrotate" > "$tmp/nosu"
    ctl=$(logrotate -d -s "$tmp/state2" "$tmp/nosu" 2>&1)
    printf '%s\n' "$ctl" | grep -q 'insecure permissions' && ok "control: without su the 0775 directory is refused" \
        || bad "control did not reproduce the insecure permissions error"
else
    if in_ci; then bad "control needs root: list the test in .github/ci/asroot"
    else echo "SKIP control needs root (logrotate checks directory permissions only as root)"; fi
fi

# together with the Asterisk policy of tlania-asterisk (as in /etc/logrotate.d)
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
