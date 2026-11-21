#!/bin/bash
# Batería de pruebas en servidor real (telefonía, transporte, servicios) para un Tlania instalado
# en la propia VM de Tlania, nunca en Docker. Necesita sshpass en local y en la VM los archivos que
# web.sh / credentials.txt del procedimiento de instalación dejan en el directorio de trabajo del servidor,
# $TLANIA_INSTALL_DIR (por defecto /root/tlania-install; en un servidor instalado antes del cambio de nombre
# y aún no migrado, apúntela al directorio de trabajo anterior).
#   SSHPASS=... ./vm.sh [etapa ...]      etapas: setup 00 01 02 03 04 05 06 09 10 11 (por defecto: todas menos 11)
#   PSTN=1 PSTN_NUMBER=<número> añade la única llamada saliente real mediante $TRUNK (troncal por defecto trunk2)
#   en la etapa 05; T05="ivr cf ..." limita
#   la etapa 05 a esos escenarios (nombres en 05_telephony.sh). T11="xmpp_pk mail ..." limita la etapa 11
#   (servicios T6, 11_services.sh); setup también compila portknock/knockgen (necesita go en local).
# La contraseña de SSH/sudo viene solo de $SSHPASS (sshpass -e y stdin de sudo -S), nunca por argv.
set -u
LAB=${TLANIA_INSTALL_DIR:-/root/tlania-install}
case $LAB in /*) ;; *) echo "TLANIA_INSTALL_DIR must be an absolute path"; exit 2;; esac
case $LAB in *[!A-Za-z0-9/._-]*) echo "TLANIA_INSTALL_DIR: only letters, digits and / . _ -"; exit 2;; esac
VM=${VM:?set VM to the server address}; VMUSER=${VMUSER:-usuario}; H=$(cd "$(dirname "$0")" && pwd)
[ -n "${SSHPASS:-}" ] || { echo "export SSHPASS first"; exit 2; }; export SSHPASS
SSH="sshpass -e ssh -o PubkeyAuthentication=no $VMUSER@$VM"; SCP="sshpass -e scp -q -o PubkeyAuthentication=no"
root() { $SSH "sudo -S -p '' bash -c '$1'" <<< "$SSHPASS"; }
push() {
    local K=""; if command -v go >/dev/null; then # knockgen: Go sample client crypto, see portknock/README
        K=$(mktemp -d); cp "$H/../../../tlania-security/setup/usr/src/portknock-client-sample/portknock-client.go" "$K/sample.go" 2>/dev/null &&
        sed -i 's/^func main() {/func sampleMain() {/' "$K/sample.go" && cp "$H/portknock/knockgen.go" "$K/" &&
        printf 'module knockgen\ngo 1.21\n' > "$K/go.mod" && (cd "$K" && CGO_ENABLED=0 go build -o knockgen .) || { rm -rf "$K"; K=""; }; fi
    $SSH 'rm -rf /tmp/t45push; mkdir -p /tmp/t45push' && $SCP -r "$H"/*.sh "$H"/*.py "$H/xml" ${K:+$K/knockgen} "$VMUSER@$VM:/tmp/t45push/" || exit 9
    [ -n "$K" ] && rm -rf "$K"
    root "mkdir -p $LAB/t45/xml && cd /tmp/t45push && install -m700 *.sh $LAB/t45/ && install -m600 *.py $LAB/t45/ && install -m600 xml/* $LAB/t45/xml/ && { [ ! -f knockgen ] || install -m700 knockgen $LAB/t45/; } && rm -rf /tmp/t45push"
}
setup() { # SIPp 3.7.3 (TLS+PCAP) from the release tarball: AlmaLinux 10/EPEL has no sipp package
    root "[ -x $LAB/t45/sipp-3.7.3/sipp ]" && return 0
    T=$(mktemp -d); curl -sSL -o "$T/sipp.tar.gz" https://github.com/SIPp/sipp/releases/download/v3.7.3/sipp-3.7.3.tar.gz || exit 9
    $SSH 'rm -rf /tmp/t45push; mkdir -p /tmp/t45push' && $SCP "$T/sipp.tar.gz" "$VMUSER@$VM:/tmp/t45push/"; rm -rf "$T"
    root "set -e; mkdir -p $LAB/t45; cd $LAB/t45; dnf -y -q install cmake libpcap-devel openssl-devel ncurses-devel gcc-c++ >/dev/null; tar xzf /tmp/t45push/sipp.tar.gz; rm -rf /tmp/t45push; cd sipp-3.7.3; cmake . -DUSE_SSL=1 -DUSE_PCAP=1 -DUSE_GSL=0 -DUSE_SCTP=0 >cmake.log 2>&1; make -j4 >make.log 2>&1; ./sipp -v | head -1"
}
run() { root "cd $LAB/t45 && TLANIA_INSTALL_DIR=$LAB PSTN=${PSTN:-0} PSTN_NUMBER=${PSTN_NUMBER:-5550100} TRUNK=${TRUNK:-trunk2} ./$1"; }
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
