#!/usr/bin/env bash
# Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
#
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-3.0-or-later
# /usr/libexec/tlaniapbx/post-install-amp (F1): after every successful install_amp (the
# trigger of the tlaniapbx package, run-install-amp, and the install_amp deferred to the first
# boot by tlania-firstboot)
# it runs, as root, every executable hook in /usr/share/tlania/post-install-amp.d in lexical
# order. A hook (or the directory) that is not owned by root or is group/world writable is
# skipped and logged; so are names outside [A-Za-z0-9_-] (*.dpkg-new, *.rpmnew, editor
# backups) and symlinks. A failing hook is logged and never fails the caller (exit 0).
# The seams (TLANIA_POST_INSTALL_AMP_DIR, TLANIA_POST_INSTALL_AMP_UID: the "root" uid) are
# honoured only with TLANIA_SCRIPTLET_TEST=1. The last part reads the built .deb
# ($TLANIA_DEB_DIR; fails when it is unset). Runs as any user.
set -uo pipefail
here=$(cd "$(dirname "$0")" && pwd)
runner=$here/../usr/libexec/tlaniapbx/post-install-amp
tmp=$(mktemp -d); trap 'chmod -R u+w "$tmp" 2>/dev/null; rm -rf "$tmp"; deb_close' EXIT
# shellcheck source=lib/deb.sh
. "$here/lib/deb.sh"
pass=0; fail=0
ok()  { pass=$((pass+1)); echo "PASS $*"; }
bad() { fail=$((fail+1)); echo "FAIL $*"; }
uid=$(id -u)

[ -f "$runner" ] && ok "runner exists" || bad "no $runner"
mkdir -p "$tmp/bin" "$tmp/d"
printf '#!/bin/bash\necho "logger $*" >> "$LOG"\n' > "$tmp/bin/logger"; chmod +x "$tmp/bin/logger"
hook() { # <name> [exit code]
    printf '#!/bin/bash\necho "%s" >> "$LOG"\nexit %s\n' "$1" "${2:-0}" > "$tmp/d/$1"
    chmod 0755 "$tmp/d/$1"
}
run() { # [uid seam]
    : > "$tmp/log"
    out=$(LOG="$tmp/log" PATH="$tmp/bin:$PATH" TLANIA_SCRIPTLET_TEST=1 TLANIA_POST_INSTALL_AMP_DIR="$tmp/d" \
        TLANIA_POST_INSTALL_AMP_UID="${1:-$uid}" bash "$runner" 2>&1 < /dev/null)
    rc=$?
    log=$(cat "$tmp/log")
}
chmod 0755 "$tmp/d"
hook 50-pbx-sso; hook 10-first; hook 90-last
run
[ "$rc" = 0 ] && ok "runner exits 0" || bad "rc $rc: $out"
[ "$(grep -v '^logger' <<< "$log" | tr '\n' ' ')" = "10-first 50-pbx-sso 90-last " ] \
    && ok "every hook runs once, in lexical order" || bad "order: $log"

hook 20-fails 3
run
[ "$rc" = 0 ] && ok "a failing hook does not fail the runner" || bad "rc $rc with a failing hook"
grep -q '^90-last' <<< "$log" && ok "hooks after a failing one still run" || bad "stopped after a failure: $log"
grep -q '20-fails.*failed.*3' <<< "$out" && grep -q '^logger .*20-fails.*failed' <<< "$log" \
    && ok "a failing hook is reported (output and journal)" || bad "failure not reported: $out / $log"
rm -f "$tmp/d/20-fails"

hook 30-gw; chmod 0775 "$tmp/d/30-gw"; hook 31-ow; chmod 0757 "$tmp/d/31-ow"
run
grep -q '^30-gw\|^31-ow' <<< "$log" && bad "group/world writable hook ran: $log" || ok "group/world writable hooks skipped"
grep -q '30-gw.*writable' <<< "$out" && grep -q '31-ow.*writable' <<< "$out" && grep -q '^logger .*30-gw' <<< "$log" \
    && ok "writable hooks are logged" || bad "writable not logged: $out"
grep -q '^90-last' <<< "$log" && ok "safe hooks still run" || bad "safe hooks: $log"
rm -f "$tmp/d/30-gw" "$tmp/d/31-ow"

run $((uid + 1))
grep -v '^logger' <<< "$log" | grep -q . && bad "hooks not owned by the expected uid ran: $log" \
    || ok "hooks (and directory) not owned by root are skipped"
grep -q 'not owned by' <<< "$out" && ok "foreign owner is logged" || bad "owner not logged: $out"

hook 40-x; mv "$tmp/d/40-x" "$tmp/d/40-x.dpkg-new"; hook 41-y; mv "$tmp/d/41-y" "$tmp/d/41-y~"
ln -s "$tmp/d/90-last" "$tmp/d/45-link"
printf '#!/bin/bash\necho noexec >> "$LOG"\n' > "$tmp/d/46-noexec"; chmod 0644 "$tmp/d/46-noexec"
run
grep -q '^40-x\|^41-y\|^noexec' <<< "$log" && bad "dpkg-new/backup/non-executable ran: $log" \
    || ok "*.dpkg-new, backups and non-executable files are not run"
[ "$(grep -c '^90-last' <<< "$log")" = 1 ] && ok "a symlinked hook is not run" || bad "symlink ran: $log"
rm -f "$tmp/d/40-x.dpkg-new" "$tmp/d/41-y~" "$tmp/d/45-link" "$tmp/d/46-noexec"

chmod 0777 "$tmp/d"; run; chmod 0755 "$tmp/d"
grep -v '^logger' <<< "$log" | grep -q . && bad "hooks ran from a world-writable directory" \
    || ok "world-writable hook directory: nothing runs"
[ "$rc" = 0 ] && grep -q 'writable' <<< "$out" && ok "unsafe directory logged, exit 0" || bad "unsafe dir rc $rc $out"

rm -rf "$tmp/d"; run
[ "$rc" = 0 ] && [ -z "$out" ] && ok "no hook directory: nothing to do, silent, exit 0" || bad "no dir rc $rc: $out"

out=$(env -u TLANIA_SCRIPTLET_TEST TLANIA_POST_INSTALL_AMP_DIR=/evil TLANIA_POST_INSTALL_AMP_UID="$uid" \
    PATH="$tmp/bin:$PATH" LOG=/dev/null bash -c "$(sed 's/^main "\$@"$/echo "DIR=$HOOK_DIR UID=$OWNER_UID"/' "$runner")" 2>&1 | tail -1)
[ "$out" = "DIR=/usr/share/tlania/post-install-amp.d UID=0" ] \
    && ok "seams ignored without TLANIA_SCRIPTLET_TEST=1" || bad "seams leak: $out"

# --- the hook of this package: 20-tlaniapbx-backup-cron (m1) ---
# Its PHP runs as asterisk from the asterisk-writable web root, detached from the caller's
# controlling terminal (setsid -w runuser: no TIOCSTI into root's terminal). Stubs: getent,
# php and runuser (records its arguments and whether /dev/tty is reachable); the hook runs on
# a pseudo terminal (script). TLANIA_BACKUP_CRON_CONF is a seam honoured only with
# TLANIA_SCRIPTLET_TEST=1.
# 90-tlania-module-sync: a module whose SQL needs an account install_amp creates (asteriskuser)
# stays pending in the framework pass of the same dpkg run; this hook runs the pass again after
# install_amp (T15.2c). It calls tlania-module-sync when installed and is silent otherwise.
mhook=$here/../usr/share/tlania/post-install-amp.d/90-tlania-module-sync
mkdir -p "$tmp/mbin"
printf '#!/bin/sh\necho "sync $*" >> "%s/msync.log"\nexit 1\n' "$tmp" > "$tmp/mbin/tlania-module-sync"
chmod +x "$tmp/mbin/tlania-module-sync"
rm -f "$tmp/msync.log"
out=$(PATH="$tmp/mbin:$PATH" TLANIA_SCRIPTLET_TEST=1 TLANIA_MODULE_SYNC="$tmp/mbin/tlania-module-sync" sh "$mhook" 2>&1); rc=$?
[ "$rc" = 0 ] && [ "$(cat "$tmp/msync.log" 2>/dev/null)" = "sync " ] \
    && ok "module-sync hook: runs the framework pass once, never fails the caller" || bad "module-sync hook rc $rc: $out / $(cat "$tmp/msync.log" 2>/dev/null)"
out=$(TLANIA_SCRIPTLET_TEST=1 TLANIA_MODULE_SYNC="$tmp/none/tlania-module-sync" sh "$mhook" 2>&1); rc=$?
[ "$rc" = 0 ] && [ -z "$out" ] && ok "module-sync hook: framework not installed: silent, exit 0" || bad "module-sync hook without the tool rc $rc: $out"
bhook=$here/../usr/share/tlania/post-install-amp.d/20-tlaniapbx-backup-cron
mkdir -p "$tmp/hbin"
printf '#!/bin/sh\nexit 0\n' > "$tmp/hbin/getent"
printf '#!/bin/sh\nexit 0\n' > "$tmp/hbin/php"
cat > "$tmp/hbin/runuser" <<'EOF2'
#!/bin/bash
printf '%s\n' "${@:1:4}" > "$HCALLS.argv"
{ (: </dev/tty) 2>/dev/null && echo tty || echo notty; } > "$HCALLS.tty"
exit 0
EOF2
chmod +x "$tmp/hbin/getent" "$tmp/hbin/php" "$tmp/hbin/runuser"
: > "$tmp/tlaniapbx.conf"
if command -v script >/dev/null 2>&1; then
    rm -f "$tmp/h.argv" "$tmp/h.tty"
    HCALLS=$tmp/h PATH="$tmp/hbin:$PATH" TLANIA_SCRIPTLET_TEST=1 TLANIA_BACKUP_CRON_CONF="$tmp/tlaniapbx.conf" \
        script -qec "sh '$bhook'" /dev/null >/dev/null 2>&1 < /dev/null
    [ "$(tr '\n' ' ' < "$tmp/h.argv" 2>/dev/null)" = "-u asterisk -- php " ] \
        && ok "backup-cron hook: its PHP runs through runuser -u asterisk" || bad "backup-cron hook runuser argv: $(cat "$tmp/h.argv" 2>/dev/null)"
    [ "$(cat "$tmp/h.tty" 2>/dev/null)" = notty ] \
        && ok "backup-cron hook: the asterisk PHP has no controlling terminal (setsid)" \
        || bad "backup-cron hook: the asterisk PHP reaches the controlling terminal: $(cat "$tmp/h.tty" 2>/dev/null)"
    rm -f "$tmp/h.argv"
    HCALLS=$tmp/h PATH="$tmp/hbin:$PATH" TLANIA_BACKUP_CRON_CONF="$tmp/tlaniapbx.conf" sh "$bhook" >/dev/null 2>&1 < /dev/null
    [ ! -e "$tmp/h.argv" ] || [ -r /etc/tlaniapbx.conf ] \
        && ok "backup-cron hook: TLANIA_BACKUP_CRON_CONF ignored without TLANIA_SCRIPTLET_TEST=1" \
        || bad "backup-cron hook: the configuration seam leaks"
else
    bad "script (util-linux) not installed: the controlling-terminal check cannot run"
fi

# --- the built package ---
if deb_open; then
    [ "$(deb_entry /usr/libexec/tlaniapbx/post-install-amp)" = "-rwxr-xr-x root/root" ] \
        && deb_cat /usr/libexec/tlaniapbx/post-install-amp | cmp -s - "$runner" \
        && ok "deb: runner shipped root:root 0755 in /usr/libexec/tlaniapbx" \
        || bad "deb: runner entry: $(deb_entry /usr/libexec/tlaniapbx/post-install-amp)"
    [ "$(deb_entry /usr/share/tlania/post-install-amp.d)" = "drwxr-xr-x root/root" ] \
        && ok "deb: hook directory root:root 0755" || bad "deb: hook directory: $(deb_entry /usr/share/tlania/post-install-amp.d)"
    # exactly its own hooks (backup cron restore, module pass after install_amp); the others
    # belong to other packages
    hooks=$(awk '$3 ~ "^/usr/share/tlania/post-install-amp.d/." { print $1, $2, $3 }' "$DEB_LIST")
    [ "$hooks" = "-rwxr-xr-x root/root /usr/share/tlania/post-install-amp.d/20-tlaniapbx-backup-cron
-rwxr-xr-x root/root /usr/share/tlania/post-install-amp.d/90-tlania-module-sync" ] \
        && ok "deb: the directory ships exactly its hooks 20-tlaniapbx-backup-cron and 90-tlania-module-sync root:root 0755" \
        || bad "deb: hook directory content: ${hooks:-(empty)}"
    deb_cat /usr/share/tlania/post-install-amp.d/20-tlaniapbx-backup-cron \
        | cmp -s - "$here/../usr/share/tlania/post-install-amp.d/20-tlaniapbx-backup-cron" \
        && ok "deb: shipped hook is the source file" || bad "deb: shipped 20-tlaniapbx-backup-cron differs from the source"
else
    bad "$DEB_ERR"
fi

echo "pass=$pass fail=$fail"
[ "$fail" = 0 ]
