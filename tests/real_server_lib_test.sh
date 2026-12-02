#!/bin/bash
# Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
#
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-3.0-or-later
# tests/real-server/lib.sh elige los nombres específicos de la distribución que usan las etapas de la batería.
# En Debian con Tlania instalado provienen de la capa de plataforma del destino
# (/usr/share/tlania/platform.sh: file.mail_log, file.apache_error_log, las herramientas de Cyrus junto a
# bin.reconstruct, dir.tftp_root, platform_pkg_installed); en un destino Debian sin Tlania (aún sin paquetes de Tlania) y
# en EL conservan los valores que lib.sh tenía antes; una distribución desconocida aborta con código 2.
# La prueba carga una copia de lib.sh cuyas rutas fijas (/etc/os-release, platform.sh) apuntan a
# archivos de prueba y al checkout hermano ../tlania-config_helpers (falla cuando falta).
# Uso: bash tests/real_server_lib_test.sh
top=$(cd "$(dirname "$0")/.." && pwd)
LIB=$top/tests/real-server/lib.sh
LAYER=$(dirname "$top")/tlania-config_helpers
PSH=$LAYER/platform/platform.sh
DATA=$LAYER/platform/platform.d/debian13.conf
fails=0
check() { if [ "$2" = 0 ]; then echo "PASS: $1"; else echo "FAIL: $1${3:+ — $3}"; fails=$((fails + 1)); fi; }
for f in "$PSH" "$DATA"; do
	if [ ! -f "$f" ]; then
		echo "FAIL: platform layer file $f is missing: clone tlania-config_helpers next to tlaniaPBX"
		exit 1
	fi
done
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
printf 'ID=debian\nVERSION_ID="13"\n' > "$tmp/debian"
printf 'ID="almalinux"\nID_LIKE="rhel centos fedora"\n' > "$tmp/el"
printf 'ID=arch\n' > "$tmp/arch"
mkdir -p "$tmp/bin"
# dpkg-query simulado: solo "roundcube" está instalado
printf '#!/bin/sh\nfor a; do p=$a; done\n[ "$p" = roundcube ] && printf installed\nexit 0\n' > "$tmp/bin/dpkg-query"
chmod +x "$tmp/bin/dpkg-query"
sed \
    -e "s#^file.mail_log=.*#file.mail_log=/x/mail.log#" \
    -e "s#^file.apache_error_log=.*#file.apache_error_log=/x/apache/error.log#" \
    -e "s#^bin.reconstruct=.*#bin.reconstruct=/x/cyrus/bin/reconstruct#" \
    -e "s#^dir.tftp_root=.*#dir.tftp_root=/x/tftp#" \
    -e "s#^bin.pkg_query=.*#bin.pkg_query=$tmp/bin/dpkg-query#" "$DATA" > "$tmp/custom.conf"

# show <archivo de prueba de os-release> <ruta de platform.sh> [archivo de datos]: los valores que define lib.sh
show() {
	sed -e "s#/etc/os-release#$1#g" -e "s#/usr/share/tlania/platform.sh#$2#g" "$LIB" > "$tmp/lib.sh"
	( cd "$tmp" || exit 9
	  export TLANIA_INSTALL_DIR=$tmp/iw TLANIA_PLATFORM_FILE=${3:-$DATA} PATH="$tmp/bin:$PATH"
	  # shellcheck source=/dev/null
	  . ./lib.sh
	  printf 'OS=%s\nMAILLOG=%s\nWEBMAIL_PKG=%s\nCYR_MBOXLIST=%s\nCYR_QUOTA=%s\nWEBLOGS=%s\nTFTP_ROOT=%s\n' \
	      "$OS" "$MAILLOG" "$WEBMAIL_PKG" "$CYR_MBOXLIST" "$CYR_QUOTA" "${WEBLOGS[*]}" "${TFTP_ROOT:-}"
	  pkg_has roundcube && echo "roundcube=yes" || echo "roundcube=no"
	  pkg_has tlania-none && echo "none=yes" || echo "none=no" ) 2>&1
}

# lib.sh lista la bitácora del maestro FPM con un patrón (php*-fpm.log): se expande en un equipo que tenga una
phpfpm=$(printf '%s ' /var/log/php*-fpm.log); phpfpm=${phpfpm% }
out=$(show "$tmp/debian" "$PSH" "$tmp/custom.conf")
want="OS=debian
MAILLOG=/x/mail.log
WEBMAIL_PKG=roundcube
CYR_MBOXLIST=/x/cyrus/bin/ctl_mboxlist
CYR_QUOTA=/x/cyrus/bin/quota
WEBLOGS=/var/log/tlania-php/error.log $phpfpm /x/apache/error.log /var/log/asterisk/tlaniapbx.log
TFTP_ROOT=/x/tftp
roundcube=yes
none=no"
[ "$out" = "$want" ] && rc_check=0 || rc_check=1
check "Debian with the platform layer: names come from the layer data" "$rc_check" "$out"

out=$(show "$tmp/debian" "$PSH")
want="OS=debian
MAILLOG=/var/log/mail.log
WEBMAIL_PKG=roundcube
CYR_MBOXLIST=/usr/lib/cyrus/bin/ctl_mboxlist
CYR_QUOTA=/usr/lib/cyrus/bin/quota
WEBLOGS=/var/log/tlania-php/error.log $phpfpm /var/log/apache2/error.log /var/log/asterisk/tlaniapbx.log
TFTP_ROOT=/srv/tftp"
[ "$(printf '%s\n' "$out" | head -7)" = "$want" ] && rc_check=0 || rc_check=1
check "Debian with the shipped debian13.conf: the same values as before" "$rc_check" "$out"

# sin la capa (destino Debian sin Tlania): los valores anteriores, pkg_has mediante dpkg-query
out=$(show "$tmp/debian" "$tmp/absent-platform.sh")
want="$want
roundcube=yes
none=no"
[ "$out" = "$want" ] && rc_check=0 || rc_check=1
check "Debian without the platform layer: previous values kept" "$rc_check" "$out"

printf '#!/bin/sh\nexit 1\n' > "$tmp/bin/rpm"; chmod +x "$tmp/bin/rpm"
out=$(show "$tmp/el" "$PSH")
want="OS=el
MAILLOG=/var/log/maillog
WEBMAIL_PKG=roundcubemail
CYR_MBOXLIST=ctl_mboxlist
CYR_QUOTA=cyr_quota
WEBLOGS=/var/log/php-fpm/www-error.log /var/log/php-fpm/error.log /var/log/httpd/ssl_error_log /var/log/asterisk/tlaniapbx.log
TFTP_ROOT=/tftpboot
roundcube=no
none=no"
[ "$out" = "$want" ] && rc_check=0 || rc_check=1
check "EL: previous values kept (the layer is not read)" "$rc_check" "$out"

out=$(show "$tmp/arch" "$PSH"); rc=$?
[[ $out == *"ABORT: unsupported target"* ]] && rc_check=0 || rc_check=1
check "unknown distribution: ABORT" "$rc_check" "$out"
sed -e "s#/etc/os-release#$tmp/arch#g" -e "s#/usr/share/tlania/platform.sh#$PSH#g" "$LIB" > "$tmp/lib.sh"
(cd "$tmp" && TLANIA_INSTALL_DIR=$tmp/iw bash -c '. ./lib.sh' >/dev/null 2>&1); rc=$?
[ "$rc" = 2 ] && rc_check=0 || rc_check=1
check "unknown distribution: exit 2" "$rc_check" "rc=$rc"

sed 's#^file.mail_log=.*#file.mail_log=#' "$DATA" > "$tmp/broken.conf"
out=$(show "$tmp/debian" "$PSH" "$tmp/broken.conf")
[[ $out == *"ABORT"* ]] && [[ $out != *MAILLOG=* ]] && rc_check=0 || rc_check=1
check "Debian with a broken platform layer: ABORT, never a guess" "$rc_check" "$out"

# las etapas usan la raíz de TFTP que define lib.sh (dir.tftp_root), nunca un /tftpboot fijo
! grep -n '/tftpboot' "$top/tests/real-server/11_services.sh" && rc_check=0 || rc_check=1
check "11_services.sh has no fixed /tftpboot path" "$rc_check"

# Los puertos SIPp de las etapas (sport: señalización, mport: medios, ext 79xx, desplazamientos 0-9) quedan fuera del
# rango RTP de Asterisk de tlaniaPBX (rtpstart=10000, rtpend=20000 en rtp_additional.conf): un bind de SIPp
# dentro de él puede chocar con un puerto RTP que Asterisk acaba de tomar para una llamada concurrente (conferencia de la etapa 05,
# "Unable to bind main socket, errno = 98")
printf 'ID=debian\n' > "$tmp/debian-ports"
sed -e "s#/etc/os-release#$tmp/debian-ports#g" -e "s#/usr/share/tlania/platform.sh#$tmp/absent-platform.sh#g" "$LIB" > "$tmp/lib.sh"
out=$(cd "$tmp" && TLANIA_INSTALL_DIR=$tmp/iw bash -c '. ./lib.sh
    for e in 7900 7999; do for o in 0 9; do echo "$(sport $e $o) $(mport $e $o)"; done; done' 2>&1)
bad=$(printf '%s\n' "$out" | tr ' ' '\n' | awk '!/^[0-9]+$/ || ($1 >= 10000 && $1 <= 20000)' | paste -sd' ')
[ -n "$out" ] && [ -z "$bad" ] && rc_check=0 || rc_check=1
check "SIPp signalling and media ports outside the Asterisk RTP range 10000-20000" "$rc_check" "in range: $bad"

# La etapa 09 detiene todos los SIPp de la batería. uas_start ejecuta el UAS desde $W/uas_media.xml
# (-bg, -timeout 1200s), fuera de $X, así que matar solo las líneas de comando "$X/" lo dejaba ligado a su
# puerto: una segunda ejecución dentro de 20 minutos hacía fallar la etapa 02 con "Unable to bind main socket, errno = 98".
mkdir -p "$tmp/iw/t45/sipp-3.7.3"
printf '#!/bin/bash\nsleep 60\n' > "$tmp/iw/t45/sipp-3.7.3/sipp"; chmod +x "$tmp/iw/t45/sipp-3.7.3/sipp"
"$tmp/iw/t45/sipp-3.7.3/sipp" -aa -sf "$tmp/iw/t45/w/uas_media.xml" -i 127.0.0.1 -p 27020 -timeout 1200s > /dev/null 2>&1 &
uas=$!
out=$(cd "$tmp" && TLANIA_INSTALL_DIR=$tmp/iw bash -c '. ./lib.sh; sipp_stop_all' 2>&1)
for _ in 1 2 3 4 5 6 7 8 9 10; do kill -0 "$uas" 2>/dev/null || break; sleep 0.2; done
kill -0 "$uas" 2>/dev/null && rc_check=1 || rc_check=0
kill "$uas" 2>/dev/null; wait "$uas" 2>/dev/null
check "sipp_stop_all stops a UAS started from \$W (outside \$X)" "$rc_check" "$out"
grep -qE '(^|[;&|] *)sipp_stop_all' "$top/tests/real-server/09_cleanup.sh" && rc_check=0 || rc_check=1
check "09_cleanup.sh calls sipp_stop_all" "$rc_check"

# Controles negativos de las etapas 00 y 10 en Debian: una etapa que no puede fallar no prueba nada.
# Las etapas se ejecutan sobre archivos de prueba: sus rutas fijas (/etc/os-release, platform.sh, los archivos
# securityfs de AppArmor, /var/log/audit/audit.log) apuntan dentro de $tmp, y systemctl, journalctl,
# systemd-detect-virt, aa-status y logger son simulados. El journalctl simulado conserva los registros "EPOCH línea"
# de $tmp/kjournal iguales o posteriores a --since @EPOCH, como hace journald; el logger simulado agrega
# su etiqueta y mensaje a $tmp/logger.out.
SB=$tmp/s10; mkdir -p "$SB/bin"
printf 'ID=debian\nVERSION_ID="13"\n' > "$SB/os-release"
for f in 00_start.sh 10_platform.sh lib.sh; do
	sed -e "s#/etc/os-release#$SB/os-release#g" -e "s#/usr/share/tlania/platform.sh#$SB/absent-platform.sh#g" \
	    -e "s#/sys/module/apparmor/parameters/enabled#$SB/aa-enabled#g" \
	    -e "s#/sys/kernel/security/apparmor/profiles#$SB/aa-profiles#g" \
	    -e "s#/var/log/audit/audit.log#$SB/audit/audit.log#g" "$top/tests/real-server/$f" > "$SB/$f"
done
cat > "$SB/bin/systemctl" <<'EOF'
#!/bin/sh
case "$*" in
*--failed*) [ -n "${STUB_FAILED:-}" ] && printf '%s loaded failed failed stub\n' $STUB_FAILED; exit 0 ;;
is-system-running*) if [ -n "${STUB_FAILED:-}" ]; then echo degraded; exit 1; fi; echo running ;;
esac
EOF
cat > "$SB/bin/journalctl" <<'EOF'
#!/bin/sh
since=0
while [ $# -gt 0 ]; do case $1 in --since) since=${2#@}; shift ;; esac; shift; done
[ -f "$STUB_KJOURNAL" ] || exit 0
awk -v s="$since" '$1 + 0 >= s { sub(/^[0-9]+ /, ""); print }' "$STUB_KJOURNAL"
EOF
printf '#!/bin/sh\necho none\n' > "$SB/bin/systemd-detect-virt"
printf '#!/bin/sh\necho "38 profiles are loaded."\necho "36 profiles are in enforce mode."\necho "2 processes are in enforce mode."\n' > "$SB/bin/aa-status"
printf '#!/bin/sh\necho "$*" >> "$STUB_LOGGER"\n' > "$SB/bin/logger"
chmod +x "$SB/bin/"*
# stage NOMBRE: ejecuta esa etapa sobre los archivos de prueba; imprime su salida y "rc=N"
stage() {
	( cd "$SB" || exit 9
	  export TLANIA_INSTALL_DIR=$SB/iw PATH="$SB/bin:$PATH" STUB_KJOURNAL=$SB/kjournal STUB_LOGGER=$SB/logger.out
	  bash "./$1"; echo "rc=$?" ) 2>&1
}
# reset_s10: un servidor sano: AppArmor habilitado, sin denegaciones, sin unidades fallidas, sin auditd, con la marca de inicio de una ejecución
reset_s10() {
	echo Y > "$SB/aa-enabled"; rm -rf "$SB/audit" "$SB/kjournal" "$SB/logger.out"; unset STUB_FAILED
	mkdir -p "$SB/iw/t45/sipp-3.7.3"; MARK=$(( $(date +%s) - 100 )); echo "$MARK" > "$SB/iw/t45/start"
}
DENIAL='apparmor="DENIED" operation="open" class="file" profile="/usr/sbin/prueba" name="/etc/shadow" pid=4242 comm="prueba"'

# la etapa 00 escribe la marca de inicio en el journal (etiqueta tlania-battery) con la época de t45/start
reset_s10; printf '#!/bin/sh\n' > "$SB/iw/t45/sipp-3.7.3/sipp"; chmod +x "$SB/iw/t45/sipp-3.7.3/sipp"
out=$(stage 00_start.sh); m=$(cat "$SB/iw/t45/start")
[[ $out == *rc=0 ]] && grep -qx -- "-t tlania-battery stage 00 start mark $m (.*)" "$SB/logger.out" && rc_check=0 || rc_check=1
check "stage 00 (Debian): start mark $m written to the journal with tag tlania-battery" "$rc_check" "$out | logger: $(cat "$SB/logger.out" 2>/dev/null)"

reset_s10
out=$(stage 10_platform.sh)
[[ $out == *"RESUMEN PASS=4 FAIL=0 SKIP=0"* ]] && [[ $out == *rc=0 ]] && [[ $out == *"aa-status: 36 profiles are in enforce mode."* ]] &&
	[[ $out == *"0 new DENIED records since stage 00 (sources: kernel-journal)"* ]] && rc_check=0 || rc_check=1
check "stage 10 (Debian): healthy server passes 4/4 with the aa-status mode summary" "$rc_check" "$out"

# una denegación anterior a la marca no cuenta (es de otra ejecución), una posterior sí
reset_s10; printf '%s %s\n' $((MARK - 5)) "$DENIAL" > "$SB/kjournal"
out=$(stage 10_platform.sh)
[[ $out == *"RESUMEN PASS=4 FAIL=0"* ]] && [[ $out == *rc=0 ]] && rc_check=0 || rc_check=1
check "stage 10: a kernel-journal denial before the start mark is not counted" "$rc_check" "$out"

reset_s10; printf '%s %s\n' $((MARK - 5)) "$DENIAL" $((MARK + 10)) "audit: type=1400 audit(1.2:3): $DENIAL" > "$SB/kjournal"
out=$(stage 10_platform.sh)
[[ $out == *"FAIL: AppArmor: 0 new DENIED records since stage 00 (sources: kernel-journal) — 1 denials"* ]] &&
	[[ $out == *'1 profile="/usr/sbin/prueba" operation="open"'* ]] && [[ $out == *"FAIL=1"* ]] && [[ $out != *rc=0 ]] && rc_check=0 || rc_check=1
check "stage 10: a kernel-journal denial injected after the start mark: count 1, its profile/operation group, FAIL" "$rc_check" "$out"

# auditd instalado: los registros van a audit.log (msg=audit(EPOCH.ms:serial)), acotados por la marca
reset_s10; mkdir -p "$SB/audit"
printf 'type=AVC msg=audit(%s.100:7): %s\n' $((MARK - 5)) "$DENIAL" $((MARK + 10)) "$DENIAL" $((MARK + 11)) "$DENIAL" > "$SB/audit/audit.log"
out=$(stage 10_platform.sh)
[[ $out == *"(sources: kernel-journal audit.log) — 2 denials"* ]] && [[ $out == *'2 profile="/usr/sbin/prueba" operation="open"'* ]] &&
	[[ $out == *"FAIL=1"* ]] && [[ $out != *rc=0 ]] && rc_check=0 || rc_check=1
check "stage 10: audit.log denials after the start mark counted (2), the one before it not, FAIL" "$rc_check" "$out"

reset_s10; STUB_FAILED=prueba-fallida.service; export STUB_FAILED
out=$(stage 10_platform.sh)
[[ $out == *"systemctl --failed: prueba-fallida.service; is-system-running: degraded"* ]] &&
	[[ $out == *"FAIL: systemd: 0 failed units, system running — failed: prueba-fallida.service; state 'degraded'"* ]] &&
	[[ $out == *"FAIL=1"* ]] && [[ $out != *rc=0 ]] && rc_check=0 || rc_check=1
check "stage 10: a failed transient unit makes it FAIL" "$rc_check" "$out"

reset_s10; echo N > "$SB/aa-enabled"
out=$(stage 10_platform.sh)
[[ $out == *"FAIL: AppArmor not enabled on this kernel"* ]] && [[ $out != *rc=0 ]] && rc_check=0 || rc_check=1
check "stage 10: AppArmor disabled on a server (not a container): FAIL" "$rc_check" "$out"

reset_s10; rm -f "$SB/iw/t45/start"
out=$(stage 10_platform.sh)
[[ $out == *"FAIL: no start mark"* ]] && [[ $out != *rc=0 ]] && rc_check=0 || rc_check=1
check "stage 10: no start mark of stage 00: FAIL, never a pass on missing evidence" "$rc_check" "$out"

[ "$fails" = 0 ] && echo "ALL PASS" || echo "FAILED: $fails"
[ "$fails" = 0 ]
