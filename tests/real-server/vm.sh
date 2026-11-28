#!/bin/bash
# Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
#
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-3.0-or-later
# Real-server battery (telephony, transport, services) for an installed Tlania server: Debian 13 (the target)
# or AlmaLinux 10 (the EL baseline). It runs from another machine over SSH; on the server everything lives in
# $TLANIA_INSTALL_DIR/t45 (default /root/tlania-install/t45), next to the web.sh / credentials files that the
# install procedure leaves there. The platform layer (package manager, log paths, MAC system) is chosen on the
# server from /etc/os-release (lib.sh); nothing here is specific to a lab.
#
# Target and credentials come from the environment only, never from argv or the repository:
#   VM=<address> VMUSER=<sudo user> SSHPASS_FILE=<0600 file with the ssh/sudo password> ./vm.sh [stage ...]
#   (SSHPASS=... exported works too; VMPORT=<port> for a non-default ssh port; VMSSHOPTS="-o ..." adds ssh options)
# Stages, in battery order: setup 00 01 02 03 04 05 06 11 10 09 (the default runs all of them in that order).
#   PSTN=1 PSTN_NUMBER=<number> adds the only real outbound call through $TRUNK in stage 05;
#   T05="ivr cf ..." limits stage 05 to those scenarios (names in 05_telephony.sh); T11="xmpp_pk mail ..."
#   limits stage 11 (11_services.sh). setup also builds portknock/knockgen when go is installed locally.
# The password reaches ssh through sshpass -e and sudo through stdin (sudo -S), never through argv.
# Exit code: 0 only when every stage ran and passed; a summary table lists each stage's exit code.
set -u
LAB=${TLANIA_INSTALL_DIR:-/root/tlania-install}
case $LAB in /*) ;; *) echo "TLANIA_INSTALL_DIR must be an absolute path"; exit 2;; esac
case $LAB in *[!A-Za-z0-9/._-]*) echo "TLANIA_INSTALL_DIR: only letters, digits and / . _ -"; exit 2;; esac
VM=${VM:?set VM to the server address}; VMUSER=${VMUSER:?set VMUSER to a sudo-capable user on the server}
H=$(cd "$(dirname "$0")" && pwd)
if [ -n "${SSHPASS_FILE:-}" ]; then
    [ -r "$SSHPASS_FILE" ] || { echo "SSHPASS_FILE is not readable"; exit 2; }
    SSHPASS=$(head -n1 "$SSHPASS_FILE")
fi
[ -n "${SSHPASS:-}" ] || { echo "set SSHPASS_FILE (or export SSHPASS) first"; exit 2; }; export SSHPASS
# SIPp is built from this pinned release on both platforms: Debian 13's sip-tester (1:3.7.3-2) has PCAP but its TLS
# is wolfSSL (libwolfssl42t64), whose client fails the handshake against an OpenSSL server (Asterisk), which
# stage 06 needs; EL has no package at all.
SIPP_VER=3.7.3; SIPP_SHA256=f7cf9ced5e2915c6aa8d88b48a32869ce5bc1f23b0b8da0de4df928db4925bf7
# shellcheck disable=SC2206  # VMSSHOPTS is a list of ssh options on purpose
SSHO=(-o PubkeyAuthentication=no ${VMSSHOPTS:-})
[ -n "${VMPORT:-}" ] && SSHO+=(-o "Port=$VMPORT")
rsh() { sshpass -e ssh "${SSHO[@]}" "$VMUSER@$VM" "$@"; }
rcp() { sshpass -e scp -q "${SSHO[@]}" "$@"; }
root() { rsh "sudo -S -p '' bash -c '$1'" <<< "$SSHPASS"; }
push() {
    local K=""; if command -v go >/dev/null; then # knockgen: Go sample client crypto, see portknock/README
        K=$(mktemp -d); cp "$H/../../../tlania-security/setup/usr/src/portknock-client-sample/portknock-client.go" "$K/sample.go" 2>/dev/null &&
        sed -i 's/^func main() {/func sampleMain() {/' "$K/sample.go" && cp "$H/portknock/knockgen.go" "$K/" &&
        printf 'module knockgen\ngo 1.21\n' > "$K/go.mod" && (cd "$K" && CGO_ENABLED=0 go build -o knockgen .) || { rm -rf "$K"; K=""; }; fi
    # the stage 03 call scenario uac_call.xml is shared with tests/sipp/ and lives there
    rsh 'rm -rf /tmp/t45push; mkdir -p /tmp/t45push' && rcp -r "$H"/*.sh "$H"/*.py "$H/xml" "$H/../sipp/uac_call.xml" ${K:+$K/knockgen} "$VMUSER@$VM:/tmp/t45push/" || return 9
    [ -n "$K" ] && rm -rf "$K"
    root "mkdir -p $LAB/t45/xml && cd /tmp/t45push && install -m700 *.sh $LAB/t45/ && install -m600 *.py $LAB/t45/ && install -m600 xml/* uac_call.xml $LAB/t45/xml/ && { [ ! -f knockgen ] || install -m700 knockgen $LAB/t45/; } && rm -rf /tmp/t45push"
}
# apt_battery PKG...: on the server, as root, inside bash -c '...' (so no single quote in its body): apt-get
# update, then install PKG. Until the public Tlania repository is published (T20.7) the online source that
# tlania-release installs in sources.list.d answers 404 and fails the update: when every error of the update
# names that source (apt's closing "Some index files failed to download" line names none), the update is repeated and the install run with it left out for these two calls only
# (a temporary copy of sources.list.d without it, -o Dir::Etc::SourceParts), and one INFO line says so. The
# server's apt configuration is never changed; an error of any other source stays fatal. T45_APT_ETC (the
# test, tests/real_server_vm_setup_test.sh) replaces /etc/apt.
apt_battery() {
    local etc=${T45_APT_ETC:-/etc/apt} uri=https://tlaniapbx.github.io/tlania-repo/debian log parts="" f rc=0
    local -a o=()
    log=$(mktemp)
    if ! apt-get -qq update > "$log" 2>&1; then
        if ! grep -E "^(E|Err):" "$log" | grep -qF "$uri" ||
            grep -E "^E:" "$log" | grep -vF "E: Some index files failed to download." | grep -vqF "$uri"; then
            cat "$log" >&2; rm -f "$log"; return 1
        fi
        parts=$(mktemp -d)
        for f in "$etc"/sources.list.d/*; do
            if [ -f "$f" ] && ! grep -qF "$uri" "$f"; then cp -p "$f" "$parts/"; fi
        done
        o=(-o "Dir::Etc::SourceParts=$parts")
        if ! apt-get -qq "${o[@]}" update > "$log" 2>&1; then
            cat "$log" >&2; rm -rf "$log" "$parts"; return 1
        fi
        echo "INFO: online Tlania repository $uri unreachable or unpublished: left out of the battery setup apt calls only (the server apt sources are unchanged)"
    fi
    apt-get -y -qq "${o[@]}" install --no-install-recommends "$@" > /dev/null || rc=$?
    rm -rf "$log" ${parts:+"$parts"}
    return $rc
}
setup() { # build dependencies and the tools the stages call, from the server's own package manager
    root "[ -x $LAB/t45/sipp-$SIPP_VER/sipp ]" && return 0
    local T; T=$(mktemp -d)
    curl -sSL -o "$T/sipp.tar.gz" "https://github.com/SIPp/sipp/releases/download/v$SIPP_VER/sipp-$SIPP_VER.tar.gz" || { rm -rf "$T"; return 9; }
    echo "$SIPP_SHA256  $T/sipp.tar.gz" | sha256sum -c --quiet - || { echo "sipp tarball: SHA-256 mismatch"; rm -rf "$T"; return 9; }
    rsh 'rm -rf /tmp/t45push; mkdir -p /tmp/t45push' && rcp "$T/sipp.tar.gz" "$VMUSER@$VM:/tmp/t45push/" || { rm -rf "$T"; return 9; }; rm -rf "$T"
    root "set -e; mkdir -p $LAB/t45; cd $LAB/t45
$(declare -f apt_battery)
if command -v apt-get >/dev/null; then export DEBIAN_FRONTEND=noninteractive
  apt_battery cmake make g++ libssl-dev libpcap-dev libncurses-dev python3 sqlite3 curl openssl iproute2 procps
else dnf -y -q install cmake libpcap-devel openssl-devel ncurses-devel gcc-c++ >/dev/null; fi
tar xzf /tmp/t45push/sipp.tar.gz; rm -rf /tmp/t45push; cd sipp-$SIPP_VER
cmake . -DUSE_SSL=1 -DUSE_PCAP=1 -DUSE_GSL=0 -DUSE_SCTP=0 >cmake.log 2>&1; make -j4 >make.log 2>&1; ./sipp -v | grep -m1 SIPp"
}
run() { root "cd $LAB/t45 && TLANIA_INSTALL_DIR=$LAB PSTN=${PSTN:-0} PSTN_NUMBER=${PSTN_NUMBER:-5550100} TRUNK=${TRUNK:-trunk2} ./$1"; }
STAGES=${*:-setup 00 01 02 03 04 05 06 11 10 09}
RESULTS=(); BAD=0
for s in $STAGES; do
    case $s in
        setup) setup && push ;;
        00) run 00_start.sh ;; 01) run 01_extensions.sh ;; 02) run 02_register.sh ;;
        03) run 03_call_cdr_recording.sh ;; 04) run 04_objects.sh ;; 05) run "05_telephony.sh ${T05:-}" ;;
        06) run 06_transport.sh ;; 09) run 09_cleanup.sh ;; 10) run 10_platform.sh ;; 11) run "11_services.sh ${T11:-}" ;;
        *) echo "unknown stage $s"; exit 2 ;;
    esac
    rc=$?; RESULTS+=("$s=$rc"); [ $rc = 0 ] || BAD=1
done
echo "== stages (exit code; 0 = passed, 3 = Tlania not installed): ${RESULTS[*]}"
exit $BAD
