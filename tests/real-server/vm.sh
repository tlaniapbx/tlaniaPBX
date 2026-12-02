#!/bin/bash
# Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
#
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-3.0-or-later
# Batería de servidor real (telefonía, transporte, servicios) para un servidor Tlania instalado: Debian 13 (el destino)
# o AlmaLinux 10 (la línea base EL). Se ejecuta desde otra máquina por SSH; en el servidor todo vive en
# $TLANIA_INSTALL_DIR/t45 (por omisión /root/tlania-install/t45), junto a los archivos web.sh y de credenciales que deja
# allí el procedimiento de instalación. La capa de plataforma (administrador de paquetes, rutas de bitácoras, sistema MAC) se elige en el
# servidor a partir de /etc/os-release (lib.sh); nada de esto es específico de un laboratorio.
#
# El destino y las credenciales provienen solo del entorno, nunca de argv ni del repositorio:
#   VM=<dirección> VMUSER=<usuario sudo> SSHPASS_FILE=<archivo 0600 con la contraseña de ssh/sudo> ./vm.sh [etapa ...]
#   (también sirve exportar SSHPASS=...; VMPORT=<puerto> para un puerto ssh distinto del predeterminado; VMSSHOPTS="-o ..." agrega opciones de ssh)
# Etapas, en el orden de la batería: setup 00 01 02 03 04 05 06 11 10 09 (por omisión se ejecutan todas en ese orden).
#   PSTN=1 PSTN_NUMBER=<número> agrega la única llamada saliente real por $TRUNK en la etapa 05;
#   T05="ivr cf ..." limita la etapa 05 a esos escenarios (nombres en 05_telephony.sh); T11="xmpp_pk mail ..."
#   limita la etapa 11 (11_services.sh). setup también construye portknock/knockgen cuando go está instalado localmente.
# La contraseña llega a ssh mediante sshpass -e y a sudo por la entrada estándar (sudo -S), nunca por argv.
# Código de salida: 0 solo cuando todas las etapas se ejecutaron y pasaron; una tabla resumen lista el código de salida de cada etapa.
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
# SIPp se construye a partir de esta versión fija en ambas plataformas: el sip-tester de Debian 13 (1:3.7.3-2) tiene PCAP pero su TLS
# es wolfSSL (libwolfssl42t64), cuyo cliente falla el handshake contra un servidor OpenSSL (Asterisk), que
# la etapa 06 necesita; EL no tiene ningún paquete.
SIPP_VER=3.7.3; SIPP_SHA256=f7cf9ced5e2915c6aa8d88b48a32869ce5bc1f23b0b8da0de4df928db4925bf7
# shellcheck disable=SC2206  # VMSSHOPTS es una lista de opciones de ssh a propósito
SSHO=(-o PubkeyAuthentication=no ${VMSSHOPTS:-})
[ -n "${VMPORT:-}" ] && SSHO+=(-o "Port=$VMPORT")
rsh() { sshpass -e ssh "${SSHO[@]}" "$VMUSER@$VM" "$@"; }
rcp() { sshpass -e scp -q "${SSHO[@]}" "$@"; }
root() { rsh "sudo -S -p '' bash -c '$1'" <<< "$SSHPASS"; }
push() {
    local K=""; if command -v go >/dev/null; then # knockgen: criptografía del cliente de ejemplo en Go, véase portknock/README
        K=$(mktemp -d); cp "$H/../../../tlania-security/setup/usr/src/portknock-client-sample/portknock-client.go" "$K/sample.go" 2>/dev/null &&
        sed -i 's/^func main() {/func sampleMain() {/' "$K/sample.go" && cp "$H/portknock/knockgen.go" "$K/" &&
        printf 'module knockgen\ngo 1.21\n' > "$K/go.mod" && (cd "$K" && CGO_ENABLED=0 go build -o knockgen .) || { rm -rf "$K"; K=""; }; fi
    # el escenario de llamada de la etapa 03, uac_call.xml, se comparte con tests/sipp/ y vive allí
    rsh 'rm -rf /tmp/t45push; mkdir -p /tmp/t45push' && rcp -r "$H"/*.sh "$H"/*.py "$H/xml" "$H/../sipp/uac_call.xml" ${K:+$K/knockgen} "$VMUSER@$VM:/tmp/t45push/" || return 9
    [ -n "$K" ] && rm -rf "$K"
    root "mkdir -p $LAB/t45/xml && cd /tmp/t45push && install -m700 *.sh $LAB/t45/ && install -m600 *.py $LAB/t45/ && install -m600 xml/* uac_call.xml $LAB/t45/xml/ && { [ ! -f knockgen ] || install -m700 knockgen $LAB/t45/; } && rm -rf /tmp/t45push"
}
# apt_battery PAQ...: en el servidor, como root, dentro de bash -c '...' (sin comillas simples en su cuerpo): apt-get
# update y luego install PAQ. Mientras el repositorio público de Tlania no esté publicado, la fuente en línea que
# tlania-release instala en sources.list.d responde 404 y hace fallar el update: cuando todos los errores del update
# nombran esa fuente (la línea final de apt "Some index files failed to download" no nombra ninguna), el update se repite y la instalación se ejecuta sin ella solo en estas dos llamadas
# (una copia temporal de sources.list.d sin ella, -o Dir::Etc::SourceParts), y una línea INFO lo indica. La
# configuración de apt del servidor nunca se modifica; un error de cualquier otra fuente sigue siendo fatal. T45_APT_ETC (la
# prueba, tests/real_server_vm_setup_test.sh) reemplaza /etc/apt.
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
setup() { # dependencias de construcción y herramientas que invocan las etapas, desde el administrador de paquetes del propio servidor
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
