#!/bin/bash
# tests/real-server/lib.sh picks the distribution-specific names the battery stages use (T14.9).
# On Debian with Tlania installed they come from the platform layer of the target
# (/usr/share/tlania/platform.sh: file.mail_log, file.apache_error_log, the Cyrus tools beside
# bin.reconstruct, dir.tftp_root, platform_pkg_installed); on a bare Debian target (no Tlania packages yet) and
# on EL they stay the values lib.sh had before; an unknown distribution aborts with exit 2.
# The test sources a copy of lib.sh whose fixed paths (/etc/os-release, platform.sh) point at
# fixtures and at the sibling checkout ../tlania-config_helpers (it fails when that is missing).
# Usage: bash tests/real_server_lib_test.sh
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
# dpkg-query stub: only "roundcube" is installed
printf '#!/bin/sh\nfor a; do p=$a; done\n[ "$p" = roundcube ] && printf installed\nexit 0\n' > "$tmp/bin/dpkg-query"
chmod +x "$tmp/bin/dpkg-query"
sed \
    -e "s#^file.mail_log=.*#file.mail_log=/x/mail.log#" \
    -e "s#^file.apache_error_log=.*#file.apache_error_log=/x/apache/error.log#" \
    -e "s#^bin.reconstruct=.*#bin.reconstruct=/x/cyrus/bin/reconstruct#" \
    -e "s#^dir.tftp_root=.*#dir.tftp_root=/x/tftp#" \
    -e "s#^bin.pkg_query=.*#bin.pkg_query=$tmp/bin/dpkg-query#" "$DATA" > "$tmp/custom.conf"

# show <os-release fixture> <platform.sh path> [data file]: the values lib.sh sets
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

out=$(show "$tmp/debian" "$PSH" "$tmp/custom.conf")
want="OS=debian
MAILLOG=/x/mail.log
WEBMAIL_PKG=roundcube
CYR_MBOXLIST=/x/cyrus/bin/ctl_mboxlist
CYR_QUOTA=/x/cyrus/bin/quota
WEBLOGS=/var/log/tlania-php/error.log /var/log/php*-fpm.log /x/apache/error.log /var/log/asterisk/tlaniapbx.log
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
WEBLOGS=/var/log/tlania-php/error.log /var/log/php*-fpm.log /var/log/apache2/error.log /var/log/asterisk/tlaniapbx.log
TFTP_ROOT=/srv/tftp"
[ "$(printf '%s\n' "$out" | head -7)" = "$want" ] && rc_check=0 || rc_check=1
check "Debian with the shipped debian13.conf: the same values as before" "$rc_check" "$out"

# without the layer (bare Debian target): the previous values, pkg_has through dpkg-query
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

# the stages use the TFTP root lib.sh sets (dir.tftp_root), never a fixed /tftpboot (FX-47)
! grep -n '/tftpboot' "$top/tests/real-server/11_services.sh" && rc_check=0 || rc_check=1
check "11_services.sh has no fixed /tftpboot path" "$rc_check"

# SIPp ports of the stages (sport: signalling, mport: media, ext 79xx, offsets 0-9) stay outside the
# Asterisk RTP range of tlaniaPBX (rtpstart=10000, rtpend=20000 in rtp_additional.conf): a SIPp bind
# inside it can collide with an RTP port Asterisk just took for a concurrent call (stage 05 conference,
# "Unable to bind main socket, errno = 98")
printf 'ID=debian\n' > "$tmp/debian-ports"
sed -e "s#/etc/os-release#$tmp/debian-ports#g" -e "s#/usr/share/tlania/platform.sh#$tmp/absent-platform.sh#g" "$LIB" > "$tmp/lib.sh"
out=$(cd "$tmp" && TLANIA_INSTALL_DIR=$tmp/iw bash -c '. ./lib.sh
    for e in 7900 7999; do for o in 0 9; do echo "$(sport $e $o) $(mport $e $o)"; done; done' 2>&1)
bad=$(printf '%s\n' "$out" | tr ' ' '\n' | awk '!/^[0-9]+$/ || ($1 >= 10000 && $1 <= 20000)' | paste -sd' ')
[ -n "$out" ] && [ -z "$bad" ] && rc_check=0 || rc_check=1
check "SIPp signalling and media ports outside the Asterisk RTP range 10000-20000" "$rc_check" "in range: $bad"

[ "$fails" = 0 ] && echo "ALL PASS" || echo "FAILED: $fails"
[ "$fails" = 0 ]
