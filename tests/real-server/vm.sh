#!/bin/bash
# Real-server test battery (telephony, transport, services) for an installed Issabel
# on the Issabel VM itself, never in Docker. Needs sshpass locally and on the VM the files that
# web.sh / credentials.txt of the install procedure leave in /root/issabel-install.
#   SSHPASS=... ./vm.sh [stage ...]      stages: setup 00 01 02 03 04 05 06 09 10 11 (default: all but 11)
#   PSTN=1 PSTN_NUMBER=<number> adds the single real outbound call through $TRUNK (default trunk2)
#   in stage 05; T05="ivr cf ..." limits
#   stage 05 to those scenarios (names in 05_telephony.sh). T11="xmpp_pk mail ..." limits stage 11
#   (T6 services, 11_services.sh); setup also builds portknock/knockgen (needs go locally).
# The SSH/sudo password comes only from $SSHPASS (sshpass -e and sudo -S stdin), never argv.
set -u
VM=${VM:?set VM to the server address}; VMUSER=${VMUSER:-usuario}; H=$(cd "$(dirname "$0")" && pwd)
[ -n "${SSHPASS:-}" ] || { echo "export SSHPASS first"; exit 2; }; export SSHPASS
SSH="sshpass -e ssh -o PubkeyAuthentication=no $VMUSER@$VM"; SCP="sshpass -e scp -q -o PubkeyAuthentication=no"
root() { $SSH "sudo -S -p '' bash -c '$1'" <<< "$SSHPASS"; }
push() {
    local K=""; if command -v go >/dev/null; then # knockgen: Go sample client crypto, see portknock/README
        K=$(mktemp -d); cp "$H/../../../security/setup/usr/src/portknock-client-sample/portknock-client.go" "$K/sample.go" 2>/dev/null &&
        sed -i 's/^func main() {/func sampleMain() {/' "$K/sample.go" && cp "$H/portknock/knockgen.go" "$K/" &&
        printf 'module knockgen\ngo 1.21\n' > "$K/go.mod" && (cd "$K" && CGO_ENABLED=0 go build -o knockgen .) || { rm -rf "$K"; K=""; }; fi
    $SSH 'rm -rf /tmp/t45push; mkdir -p /tmp/t45push' && $SCP -r "$H"/*.sh "$H"/*.py "$H/xml" ${K:+$K/knockgen} "$VMUSER@$VM:/tmp/t45push/" || exit 9
    [ -n "$K" ] && rm -rf "$K"
    root 'mkdir -p /root/issabel-install/t45/xml && cd /tmp/t45push && install -m700 *.sh /root/issabel-install/t45/ && install -m600 *.py /root/issabel-install/t45/ && install -m600 xml/* /root/issabel-install/t45/xml/ && { [ ! -f knockgen ] || install -m700 knockgen /root/issabel-install/t45/; } && rm -rf /tmp/t45push'
}
setup() { # SIPp 3.7.3 (TLS+PCAP) from the release tarball: AlmaLinux 10/EPEL has no sipp package
    root '[ -x /root/issabel-install/t45/sipp-3.7.3/sipp ]' && return 0
    T=$(mktemp -d); curl -sSL -o "$T/sipp.tar.gz" https://github.com/SIPp/sipp/releases/download/v3.7.3/sipp-3.7.3.tar.gz || exit 9
    $SSH 'rm -rf /tmp/t45push; mkdir -p /tmp/t45push' && $SCP "$T/sipp.tar.gz" "$VMUSER@$VM:/tmp/t45push/"; rm -rf "$T"
    root 'set -e; mkdir -p /root/issabel-install/t45; cd /root/issabel-install/t45; dnf -y -q install cmake libpcap-devel openssl-devel ncurses-devel gcc-c++ >/dev/null; tar xzf /tmp/t45push/sipp.tar.gz; rm -rf /tmp/t45push; cd sipp-3.7.3; cmake . -DUSE_SSL=1 -DUSE_PCAP=1 -DUSE_GSL=0 -DUSE_SCTP=0 >cmake.log 2>&1; make -j4 >make.log 2>&1; ./sipp -v | head -1'
}
run() { root "cd /root/issabel-install/t45 && PSTN=${PSTN:-0} PSTN_NUMBER=${PSTN_NUMBER:-5550100} TRUNK=${TRUNK:-trunk2} ./$1"; }
STAGES=${*:-setup 00 01 02 03 04 05 06 09 10}
for s in $STAGES; do
    case $s in
        setup) setup; push ;;
        00) run 00_start.sh ;; 01) run 01_extensions.sh ;; 02) run 02_register.sh ;;
        03) run 03_call_cdr_recording.sh ;; 04) run 04_objects.sh ;; 05) run "05_telephony.sh ${T05:-}" ;;
        06) run 06_transport.sh ;; 09) run 09_cleanup.sh ;; 10) run 10_selinux.sh ;; 11) run "11_services.sh ${T11:-}" ;;
        *) echo "unknown stage $s"; exit 2 ;;
    esac
done
