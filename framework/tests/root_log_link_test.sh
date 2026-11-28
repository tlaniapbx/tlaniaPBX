#!/usr/bin/env bash
# Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
#
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-3.0-or-later
# The TlaniaPBX log files (IPBX_LOG_FILE, /var/log/asterisk/tlaniapbx.log, and IPBXDBUGFILE,
# /var/log/asterisk/tlaniapbx_dbug) live in a directory the asterisk user owns. install_amp
# runs as root (run-install-amp, tlania-firstboot) and logs every out() line: root must never
# open those paths itself, or a symlink the asterisk user planted there makes root append to
# (or create) any file of the system. As root, tlaniapbx_log() and dbug_write() hand the text to
# a writer running as the installation user ($runas_uid, never uid/gid 0), which opens the
# path with that user's rights; a process that is not root appends directly, as before.
# Runs as root (.github/ci/asroot): it needs runuser and a second user (nobody stands in for
# asterisk). Usage: bash framework/tests/root_log_link_test.sh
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
logdir=$tmp/log            # stands for /var/log/asterisk: owned by the unprivileged user
mkdir "$logdir" && chown "$user:" "$logdir" && chmod 0755 "$logdir"
as_user() { runuser -u "$user" -- "$@"; }

# php_log <runas_uid> <log file> <dbug file>: out(), error() and dbug_write() as this process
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

# 1. planted symlinks to existing root files: both untouched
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

# 3. a log path in a directory only root can write (a setting changed in the database): nothing
mkdir "$tmp/rootonly"
php_log "$user" "$tmp/rootonly/x.log" "$tmp/rootonly/x.dbug"
[ -z "$(ls -A "$tmp/rootonly")" ] && ok "root logging never writes where the installation user cannot" \
    || bad "root wrote into a root-only directory: $(ls -A "$tmp/rootonly" | tr "\n" " ")"

# 4. the ordinary case: the files are created by the installation user and get every line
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

# 5. an unusable installation user (uid 0, unknown): nothing is written, nothing fails
rm -f "$logdir/tlaniapbx.log" "$logdir/tlaniapbx_dbug"
for u in root 'no-such-user-x' 'bad user;id'; do
    php_log "$u" "$logdir/tlaniapbx.log" "$logdir/tlaniapbx_dbug"; rc=$?
    [ "$rc" = 0 ] && [ ! -e "$logdir/tlaniapbx.log" ] && [ ! -e "$logdir/tlaniapbx_dbug" ] \
        && ok "installation user '$u': nothing logged as root, exit 0" || bad "user '$u': rc $rc, $(ls "$logdir" | tr "\n" " ")"
done

# 6. not root: appends directly, as before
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
