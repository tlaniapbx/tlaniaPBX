#!/bin/bash
# Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
#
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-3.0-or-later
# tests/real-server/vm.sh setup installs the battery's build tools with apt-get on the server. Before the
# public Tlania repository is published (T20.7), the online source that tlania-release installs
# (/etc/apt/sources.list.d/tlania.sources, https://tlaniapbx.github.io/tlania-repo/debian) answers 404 and
# a plain "apt-get update" fails on every networked guest. apt_battery (vm.sh) then repeats the update and
# runs the install with that source left out for those calls only (-o Dir::Etc::SourceParts=<copy without
# it>) and logs one INFO line; the server's apt configuration is never changed, and an error of any other
# source stays fatal. The test runs a copy of apt_battery against a fake /etc/apt (T45_APT_ETC) and an
# apt-get stub on PATH that fails "update" for each listed source it is given that is broken.
# Usage: bash tests/real_server_vm_setup_test.sh
top=$(cd "$(dirname "$0")/.." && pwd)
VMSH=$top/tests/real-server/vm.sh
fails=0
check() { if [ "$2" = 0 ]; then echo "PASS: $1"; else echo "FAIL: $1${3:+ — $3}"; fails=$((fails + 1)); fi; }
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
URI=https://tlaniapbx.github.io/tlania-repo/debian

fn=$(sed -n '/^apt_battery() {/,/^}/p' "$VMSH")
check "vm.sh defines apt_battery" "$([ -n "$fn" ] && echo 0 || echo 1)"
check "the setup stage runs apt_battery on the server, not a bare apt-get update" \
    "$(grep -q 'declare -f apt_battery' "$VMSH" && ! grep -qE 'apt-get -qq update$' "$VMSH" && echo 0 || echo 1)"
check "apt_battery has no single quote (it travels inside bash -c '...')" \
    "$(printf '%s' "$fn" | grep -q "'" && echo 1 || echo 0)"

mkdir -p "$tmp/bin"
# apt-get stub: "update" reads every file of the source parts directory it is given (default
# $T45_APT_ETC/sources.list.d) and fails for the online Tlania URI (404, unpublished) and for
# deb.debian.invalid (a broken Debian mirror); every call is appended to $tmp/calls
cat > "$tmp/bin/apt-get" <<'EOF'
#!/bin/bash
echo "apt-get $*" >> "$CALLS"
parts=$T45_APT_ETC/sources.list.d
for a; do case $a in Dir::Etc::SourceParts=*) parts=${a#*=} ;; esac; done
case " $* " in *" update "*) ;; *) exit 0 ;; esac
rc=0
if grep -qsF https://tlaniapbx.github.io/tlania-repo/debian "$parts"/*; then
    echo "Err:3 https://tlaniapbx.github.io/tlania-repo/debian tlania-13-testing InRelease"
    echo "  404  Not Found [IP: 185.199.108.153 443]"
    echo "E: The repository 'https://tlaniapbx.github.io/tlania-repo/debian tlania-13-testing InRelease' is not signed."
    rc=100
fi
if grep -qsF deb.debian.invalid "$parts"/*; then
    echo "Err:1 http://deb.debian.invalid/debian trixie InRelease"
    echo "  Could not resolve 'deb.debian.invalid'"
    echo "E: Failed to fetch http://deb.debian.invalid/debian/dists/trixie/InRelease"
    rc=100
fi
# real apt (trixie) closes a failed update with this generic line, which names no source
[ $rc = 0 ] || echo "E: Some index files failed to download. They have been ignored, or old ones used instead."
exit $rc
EOF
chmod +x "$tmp/bin/apt-get"
printf '%s\n' "$fn" > "$tmp/fn.sh"

# run CASE SOURCES...: a fake /etc/apt with those sources.list.d files, then apt_battery PKG...
run() {
    local c=$1 s; shift
    rm -rf "$tmp/$c"; mkdir -p "$tmp/$c/etc/sources.list.d"; : > "$tmp/$c/calls"
    printf 'deb [trusted=yes] file:/var/lib/tlania/pool/tlania tlania-13-testing main\n' > "$tmp/$c/etc/sources.list"
    for s; do
        case $s in
            tlania) printf 'Types: deb\nURIs: %s\nSuites: tlania-13-testing\nComponents: main\nEnabled: yes\n' "$URI" \
                        > "$tmp/$c/etc/sources.list.d/tlania.sources" ;;
            debian) printf 'Types: deb\nURIs: http://deb.debian.org/debian\nSuites: trixie\nComponents: main\n' \
                        > "$tmp/$c/etc/sources.list.d/debian.sources" ;;
            broken) printf 'Types: deb\nURIs: http://deb.debian.invalid/debian\nSuites: trixie\nComponents: main\n' \
                        > "$tmp/$c/etc/sources.list.d/debian.sources" ;;
        esac
    done
    (cd "$tmp/$c/etc" && find . -type f -exec sha256sum {} + | sort) > "$tmp/$c/before"
    ( export T45_APT_ETC=$tmp/$c/etc CALLS=$tmp/$c/calls PATH="$tmp/bin:$PATH" DEBIAN_FRONTEND=noninteractive
      # shellcheck source=/dev/null
      . "$tmp/fn.sh"
      set -e
      apt_battery cmake make ) > "$tmp/$c/out" 2>&1
    echo $? > "$tmp/$c/rc"
    (cd "$tmp/$c/etc" && find . -type f -exec sha256sum {} + | sort) > "$tmp/$c/after"
}
rc() { cat "$tmp/$1/rc"; }
unchanged() { cmp -s "$tmp/$1/before" "$tmp/$1/after" && echo 0 || echo 1; }
infos() { grep -c '^INFO: online Tlania repository' "$tmp/$1/out"; }

# 1. unpublished online Tlania source: skipped for these calls, one INFO line, install without it
run unpub tlania debian
check "unpublished Tlania source: apt_battery succeeds" "$([ "$(rc unpub)" = 0 ] && echo 0 || echo 1)" "$(cat "$tmp/unpub/out")"
check "unpublished Tlania source: exactly one INFO line naming $URI" \
    "$([ "$(infos unpub)" = 1 ] && grep -qF "$URI" "$tmp/unpub/out" && echo 0 || echo 1)" "$(cat "$tmp/unpub/out")"
check "unpublished Tlania source: the install runs without it (SourceParts override) and installs the packages" \
    "$(grep -E '^apt-get .*install' "$tmp/unpub/calls" | grep -q 'Dir::Etc::SourceParts=.* cmake make$' && echo 0 || echo 1)" \
    "$(cat "$tmp/unpub/calls" 2>/dev/null)"
check "unpublished Tlania source: the server's apt configuration is unchanged" "$(unchanged unpub)"
check "unpublished Tlania source: no temporary source directory is left behind" \
    "$(od=$(grep -o 'Dir::Etc::SourceParts=[^ ]*' "$tmp/unpub/calls" | head -1); [ -n "$od" ] && [ ! -e "${od#*=}" ] && echo 0 || echo 1)"

# 2. every source answers: plain update and install, no INFO, no override
run ok debian
check "all sources reachable: apt_battery succeeds" "$([ "$(rc ok)" = 0 ] && echo 0 || echo 1)" "$(cat "$tmp/ok/out")"
check "all sources reachable: no INFO line and no SourceParts override" \
    "$([ "$(infos ok)" = 0 ] && ! grep -q SourceParts "$tmp/ok/calls" && grep -q '^apt-get .*install.* cmake make$' "$tmp/ok/calls" && echo 0 || echo 1)" \
    "$(cat "$tmp/ok/calls" 2>/dev/null)"

# 3. another source broken as well: fatal, nothing installed
run both tlania broken
check "Tlania unpublished and Debian mirror broken: apt_battery fails" "$([ "$(rc both)" != 0 ] && echo 0 || echo 1)"
check "Tlania unpublished and Debian mirror broken: nothing is installed" \
    "$(grep -q install "$tmp/both/calls" && echo 1 || echo 0)"
check "Tlania unpublished and Debian mirror broken: the Debian error is shown" \
    "$(grep -q 'deb.debian.invalid' "$tmp/both/out" && echo 0 || echo 1)"

# 4. only a non-Tlania source broken: fatal, no INFO, no retry without the Tlania source
run deb broken
check "only the Debian mirror broken: apt_battery fails without an INFO line" \
    "$([ "$(rc deb)" != 0 ] && [ "$(infos deb)" = 0 ] && ! grep -q install "$tmp/deb/calls" && echo 0 || echo 1)" "$(cat "$tmp/deb/out")"
check "configuration unchanged in every case" \
    "$(for c in ok both deb; do [ "$(unchanged $c)" = 0 ] || echo x; done | grep -q x && echo 1 || echo 0)"

if [ "$fails" = 0 ]; then echo "real_server_vm_setup_test: all checks passed"; exit 0; fi
echo "real_server_vm_setup_test: $fails check(s) failed"; exit 1
