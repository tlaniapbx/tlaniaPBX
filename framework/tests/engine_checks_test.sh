#!/bin/bash
# Comprobaciones de issabelpbx_engine halladas por ShellCheck (2026-11-17):
#  - check_asterisk(): `pid_length == "0" -a != ""` nunca podía ser verdadero, así que un
#    arranque fallido nunca se informaba; pidof no imprime nada cuando no está en ejecución.
#  - cd "$progdir"/"$sv_pwd" entrecomillado con || exit; los argumentos de module_admin y el
#    glob extensions* entrecomillados.
# Usage: bash framework/tests/engine_checks_test.sh
fails=0
check() { if [ "$2" = 0 ]; then echo "PASS: $1"; else echo "FAIL: $1${3:+ — $3}"; fails=$((fails+1)); fi; }
ENGINE="${ENGINE:-$(cd "$(dirname "$0")/../amp_conf/bin" && pwd)/issabelpbx_engine}"
tmp=$(mktemp -d "${TMPDIR:-/tmp}/engine_checks.XXXXXX"); trap 'rm -rf "$tmp"' EXIT
fn=$(sed -n '/^check_asterisk() {$/,/^}$/p' "$ENGINE")
[ -n "$fn" ]; check "check_asterisk() found" $?
mkdir -p "$tmp/bin"
printf '#!/bin/sh\nexit 1\n' > "$tmp/bin/pidof"           # asterisk no está en ejecución: sin salida
printf '#!/bin/sh\necho "killall $*" >> "%s/killall.log"\n' "$tmp" > "$tmp/bin/killall"
chmod +x "$tmp/bin/pidof" "$tmp/bin/killall"
out=$(PATH="$tmp/bin:$PATH" PIDOF="$tmp/bin/pidof" ASTLOGDIR=/var/log/asterisk bash -c "$fn"'
check_asterisk; echo "AFTER-CHECK"' 2>&1)
[[ $out == *"Asterisk could not start!"* && $out != *"AFTER-CHECK"* ]]
check "check_asterisk reports a failed start (pidof prints nothing)" $? "$out"
printf '#!/bin/sh\necho 4242\n' > "$tmp/bin/pidof"
out=$(PATH="$tmp/bin:$PATH" PIDOF="$tmp/bin/pidof" bash -c "$fn"'
check_asterisk; echo "AFTER-CHECK"' 2>&1)
[[ $out == *"AFTER-CHECK"* && $out != *"could not start"* ]]
check "check_asterisk stays quiet when asterisk runs" $? "$out"
grep -q 'cd "\$progdir" || exit 1' "$ENGINE" && grep -q 'cd "\$sv_pwd" || exit 1' "$ENGINE"
check "cd to progdir/sv_pwd quoted with || exit" $?
grep -q 'module_admin" "\$3" \${4:+"\$4"}' "$ENGINE" && grep -q 'for i in "\$ASTETCDIR"/extensions\*' "$ENGINE"
check "module_admin args and extensions* glob quoted" $?
# externalip: solo se imprime un token con forma de dirección; el fallo termina con 1
ext=$(sed -n '/^[[:space:]]*externalip|extip)$/,/^[[:space:]]*;;$/p' "$ENGINE")
for reply in '<html><body>203.0.113.7</body></html>' '$(id)<b>evil</b>' ''; do
	printf '#!/bin/sh\nprintf "%%s" %q\n' "$reply" > "$tmp/bin/curl"; chmod +x "$tmp/bin/curl"
	printf '#!/bin/sh\nexit 1\n' > "$tmp/bin/wget"; chmod +x "$tmp/bin/wget"
	body=$(printf '%s\n' "$ext" | sed '1d;$d')
	out=$(PATH="$tmp/bin:$PATH" NAT_IP_DETECTION_URL=https://ip.example.net/ bash -c "$body" 2>/dev/null); rc=$?
	case "$reply" in
		*203.0.113.7*) [ "$out" = "203.0.113.7" ] && [ $rc = 0 ]; check "externalip prints the address from an HTML reply" $? "out=$out rc=$rc";;
		*) [ -z "$out" ] && [ $rc != 0 ]; check "externalip refuses a reply without an address ($reply)" $? "out=$out rc=$rc";;
	esac
done
# Tlania T3.6: sin NAT_IP_DETECTION_URL no se consulta ningún servicio (vacío por defecto)
printf '#!/bin/sh\necho "curl $*" >> "%s/curl.log"; echo 203.0.113.7\n' "$tmp" > "$tmp/bin/curl"; chmod +x "$tmp/bin/curl"
body=$(printf '%s\n' "$ext" | sed '1d;$d')
for u in '' 'file:///etc/passwd'; do
	rm -f "$tmp/curl.log"
	err=$(PATH="$tmp/bin:$PATH" NAT_IP_DETECTION_URL="$u" bash -c "$body" 2>&1 >/dev/null); rc=$?
	[ $rc != 0 ] && [ ! -e "$tmp/curl.log" ] && [[ $err == *NAT_IP_DETECTION_URL* ]]
	check "externalip without a usable NAT_IP_DETECTION_URL (\"$u\") fails without a request" $? "rc=$rc err=$err"
done
rm -f "$tmp/curl.log"
out=$(PATH="$tmp/bin:$PATH" NAT_IP_DETECTION_URL=https://ip.example.net/ bash -c "$body" 2>/dev/null)
[ "$out" = 203.0.113.7 ] && grep -q 'https://ip.example.net/' "$tmp/curl.log"
check "externalip asks the configured NAT_IP_DETECTION_URL" $? "out=$out"
grep -q 'touch "\$IPBXDBUGFILE"' "$ENGINE" && ! grep -q 'touch tail -f' "$ENGINE"
check "dbug: touches the debug file, not files named tail/-f" $?

[ "$fails" = 0 ] && echo "ALL PASS" || echo "FAILED: $fails"
exit $([ "$fails" = 0 ] && echo 0 || echo 1)
