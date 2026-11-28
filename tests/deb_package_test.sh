#!/bin/bash
# Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
#
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-3.0-or-later
# shellcheck disable=SC2016,SC2034,SC2317  # check() evaluates its condition text later, in eval
# Built tlaniapbx .deb (T15.4a; R2-R4, R7, R9): control fields, contents, conffiles, modes and
# maintainer scripts read with dpkg-deb from the package itself (no spec parsing). The trigger
# and the install_amp runner: tests/install_amp_posttrans_test.sh; the installed lifecycle:
# tests/upgrade/deb_upgrade_test.sh.
# Packages: $TLANIA_DEB_DIR (exported by .github/ci/deb13.sh). Fails, never skips, when unset.
set -u
top=$(cd "$(dirname "$0")/.." && pwd)
pass=0; fail=0
ok()  { pass=$((pass + 1)); echo "PASS: $*"; }
bad() { fail=$((fail + 1)); echo "FAIL: $*"; }
check() { if eval "$2"; then ok "$1"; else bad "$1"; fi; }
finish() { echo "tests: pass=$pass fail=$fail"; [ "$fail" -eq 0 ]; exit $?; }
# shellcheck source=lib/deb.sh
. "$top/tests/lib/deb.sh"
trap deb_close EXIT

deb_open || { bad "$DEB_ERR"; finish; }
ver=$DEB_VER
field() { dpkg-deb -f "$DEB" "$1"; }
names() { field "$1" | tr ',' '\n' | sed 's/^ *//; s/ *$//'; }
has() { awk '{ print $3 }' "$DEB_LIST" | sed 's|/$||' | grep -qxF "$1"; }
pi=$DEB_CTL/postinst; pr=$DEB_CTL/postrm

# control fields (D24, R1, R2, R3)
check "version continues the RPM line (2.12.0-26 -> 2.12.0.27 or later)" 'dpkg --compare-versions "$ver" ge 2.12.0.27'
check "Version field is the changelog version" '[ "$(field Version)" = "$ver" ]'
check "changelog distribution trixie" '[ "$(dpkg-parsechangelog -l "$top/debian/changelog" -S Distribution)" = trixie ]'
check "source format 3.0 (native)" '[ "$(cat "$top/debian/source/format")" = "3.0 (native)" ]'
check "package name tlaniapbx, Architecture: all" '[ "$(field Package)" = tlaniapbx ] && [ "$(field Architecture)" = all ]'
for d in 'tlania-config-helpers (>= 5.0.0.10)' 'tlania-framework (>= 5.0.0.30)' tlania-asterisk tlania-asterisk-odbc \
         odbc-mariadb unixodbc mariadb-server mariadb-client php-cli php8.4-cli php8.4-mysql php8.4-mbstring \
         php8.4-xml php-pear sox mpg123 gettext psmisc procps sudo cron perl libwww-perl; do
    check "Depends: $d" 'names Depends | grep -qxF "$d"'
done
for r in ghostscript libtiff-tools flite; do
    check "Recommends: $r" 'names Recommends | grep -qxF "$r"'
done
check "R3: no Provides/Replaces/Breaks/Conflicts" '[ -z "$(for f in Provides Replaces Breaks Conflicts; do field $f; done)" ]'
check "R3: no relation names issabel or elastix" '! { field Depends; field Recommends; field Suggests; } | grep -qiE "issabel|elastix"'

# contents (R7, R9)
check "every file root:root in the archive (R7)" '! awk "\$2 != \"root/root\"" "$DEB_LIST" | grep -q .'
check "no world-writable file" '! awk "\$1 ~ /^-.......w/" "$DEB_LIST" | grep -q .'
check "R9: nothing under /usr/local, /tftpboot or /etc/init.d" '! awk "{print \$3}" "$DEB_LIST" | grep -qE "^/(usr/local|tftpboot|etc/init\.d)(/|$)"'
check "source tree /usr/src/tlaniaPBX with an executable install_amp" '[ "$(deb_entry /usr/src/tlaniaPBX/framework/install_amp)" = "-rwxr-xr-x root/root" ]'
check "PACKAGE-VERSION is the package version (AGPL source offer)" '[ "$(deb_cat /usr/src/tlaniaPBX/PACKAGE-VERSION)" = "$ver" ]'
check "per-host install_amp state is not packaged" '! has /usr/src/tlaniaPBX/framework/upgrades/installed-config.md5'
check "no packaging or VCS files in the source tree" '! awk "{print \$3}" "$DEB_LIST" | grep -qE "^/usr/src/tlaniaPBX/(debian|usr|\.github)(/|$)|/\.git(attributes|ignore|keep)?$"'
for f in tlaniapbx_engine gen_amp_conf.php sip2pjsip post-install-amp run-install-amp \
         tlaniapbx_engine_hook_dahdiconfig dahdi-service; do
    check "/usr/libexec/tlaniapbx/$f root:root 0755" '[ "$(deb_entry "/usr/libexec/tlaniapbx/$f")" = "-rwxr-xr-x root/root" ]'
done
check "L17 G5: dahdi-service is dahdiconfig/bin/dahdi-service" 'deb_cat /usr/libexec/tlaniapbx/dahdi-service | cmp -s - "$top/dahdiconfig/bin/dahdi-service"'
check "/usr/libexec/tlaniapbx holds only the seven root helpers" '[ "$(awk "\$3 ~ \"^/usr/libexec/tlaniapbx/.\"" "$DEB_LIST" | wc -l)" = 7 ]'
# post-install-amp hook: after install_amp, the backup schedules of the kept backup rows come back
# to the asterisk crontab (reinstall after purge)
hook=/usr/share/tlania/post-install-amp.d/20-tlaniapbx-backup-cron
check "$hook root:root 0755 (post-install-amp runs only root-owned hooks)" '[ "$(deb_entry "$hook")" = "-rwxr-xr-x root/root" ]'
check "$hook is usr/share/tlania/post-install-amp.d/20-tlaniapbx-backup-cron" 'deb_cat "$hook" | cmp -s - "$top$hook"'
check "$hook reuses the backup module (backup_cron_present, backup_set_backup_cron) as asterisk" \
    'deb_cat "$hook" | grep -q "setsid -w runuser -u asterisk -- php" && deb_cat "$hook" | grep -q "backup_set_backup_cron()"'
if command -v shellcheck >/dev/null 2>&1; then
    check "$hook: shellcheck -s sh clean" 'shellcheck -s sh "$top$hook" >/dev/null'
fi

# conffiles: logrotate and the hourly cron script
check "conffiles: exactly the logrotate policy and the hourly cron script" \
    '[ "$(sort "$DEB_CTL/conffiles" | tr "\n" " ")" = "/etc/cron.hourly/tlaniaPBX /etc/logrotate.d/tlaniapbx " ]'
check "/etc/logrotate.d/tlaniapbx 0644, debian/tlaniapbx.logrotate" \
    '[ "$(deb_entry /etc/logrotate.d/tlaniapbx)" = "-rw-r--r-- root/root" ] && deb_cat /etc/logrotate.d/tlaniapbx | cmp -s - "$top/debian/tlaniapbx.logrotate"'
check "/etc/cron.hourly/tlaniaPBX 0755 (run-parts accepts the name)" '[ "$(deb_entry /etc/cron.hourly/tlaniaPBX)" = "-rwxr-xr-x root/root" ]'
cron=$(deb_cat /etc/cron.hourly/tlaniaPBX)
check "cron script does nothing once the package is removed (conffile kept until purge)" \
    'grep -qx "\[ -x /usr/libexec/tlaniapbx/tlaniapbx_engine \] || exit 0" <<< "$cron"'
check "cron script runs the scheduler as asterisk" 'grep -qx "exec runuser -u asterisk -- /var/lib/asterisk/bin/tlaniapbx-cron-scheduler.php" <<< "$cron"'
check "no old .logrotate name" '! has /etc/logrotate.d/tlaniapbx.logrotate'

# maintainer scripts (R4)
check "no preinst or prerm (nothing to do before unpack or removal)" '[ ! -e "$DEB_CTL/preinst" ] && [ ! -e "$DEB_CTL/prerm" ]'
for s in postinst postrm; do
    f=$DEB_CTL/$s
    check "$s present" '[ -f "$f" ]'
    if command -v shellcheck >/dev/null 2>&1; then
        check "$s: shellcheck -s sh clean" 'shellcheck -s sh "$f" >/dev/null'
    else
        bad "$s: shellcheck not installed (.github/ci/deps)"
    fi
    check "$s: #!/bin/sh and set -e" '[ "$(head -1 "$f")" = "#!/bin/sh" ] && grep -qx "set -e" "$f"'
    check "$s: #DEBHELPER# expanded" '! grep -q "#DEBHELPER#" "$f"'
    check "$s: an unknown action exits 1" '! sh "$f" bogus-action >/dev/null 2>&1'
    check "$s: never edits another file in place (R6)" '! grep -qE "sed -i|>> */etc/" "$f"'
done
for a in configure triggered abort-upgrade abort-remove abort-deconfigure; do
    check "postinst handles $a" 'grep -qE "(^|[ |])$a([ |)])" "$pi"'
done
for a in remove purge upgrade failed-upgrade abort-install abort-upgrade disappear; do
    check "postrm handles $a" 'grep -qE "(^|[ |])$a([ |)])" "$pr"'
done
for a in remove upgrade failed-upgrade abort-install abort-upgrade disappear; do
    check "postrm $a: does nothing, exit 0" 'sh "$pr" "$a" >/dev/null 2>&1'
done
purge=$(awk '/^ *purge\)/,/;;/' "$pr")
code() { cat "$@" | grep -vE "^ *#"; }
check "postrm: rm only under purge (D40)" '[ "$(code "$pr" | grep -cE "(^|[ ;(])rm ")" = "$(code <<< "$purge" | grep -cE "(^|[ ;(])rm ")" ]'
check "postrm purge removes the /installamp marker" 'grep -q "rm -f /installamp" <<< "$purge"'
check "postrm purge never drops a database or touches /etc/asterisk or the data directories" \
    '! grep -qiE "drop (database|table)|mysql|mariadb|/etc/asterisk|/var/spool/asterisk|/var/lib/asterisk/(sounds|moh|astdb)|/var/lib/mysql" <<< "$(grep -v "^ *#\|echo" <<< "$purge")"'
check "postrm purge deletes a generated path only when no package owns it" 'grep -q "dpkg-query -S" "$pr"'
# T15.2 verifier finding: root never walks an asterisk-writable tree (a planted link would
# redirect it); asterisk empties it, root only removes the empty directory or a root-only file
check "postrm: no recursive delete, chown or chmod as root" '! grep -vE "^ *#" "$pr" | grep -qE "rm -[a-zA-Z]*r|chown|chmod|xargs"'
check "postrm: asterisk-writable trees emptied as asterisk (runuser -u asterisk -- find ... -delete)" \
    'grep -q "runuser -u asterisk -- find \"\$1\" -xdev -mindepth 1 -delete" "$pr" && grep -q "rmdir \"\$1\"" "$pr"'
check "postrm: a symlink in place of a deployed tree is never followed" 'grep -q "if \[ -L \"\$1\" \]" "$pr"'
# T15.2 verifier findings: no secret in argv, no lock in /run/lock
check "maintainer scripts: no password on a command line and no lock under /run/lock" \
    '! code "$pi" "$pr" | grep -qE -- " -p[^ ]| --password|/run/lock"'
# a conffile a helper rewrote would stop the next non-interactive upgrade (T15.2 verifier, guide 5.13):
# nothing in the tree writes the logrotate policy, and retrieve_conf only creates the cron script
# when it is missing (it never rewrites the shipped file)
check "no helper writes /etc/logrotate.d/tlaniapbx" '! grep -rlE "logrotate\.d/tlaniapbx" "$top" --include=*.php --include=install_amp --include=retrieve_conf --include=tlaniapbx_engine --include=amportal --exclude-dir=tests --exclude-dir=debian -q'
check "retrieve_conf writes /etc/cron.hourly/tlaniaPBX only when it is missing" \
    'grep -A3 "\$cron_file = \"/etc/cron.hourly/tlaniaPBX\";" "$top/framework/amp_conf/bin/retrieve_conf" | grep -q "if (file_exists(\$cron_file))"'

check "postrm purge says where the databases and the configuration stay" 'grep -q "asteriskcdrdb" <<< "$purge"'
check "R5: no menu/DB tools of the framework in the scripts" '! grep -qE "tlania-(menumerge|menuremove|dbprocess)" "$pi" "$pr"'
finish
