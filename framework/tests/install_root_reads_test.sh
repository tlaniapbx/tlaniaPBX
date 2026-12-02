#!/usr/bin/env bash
# Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
#
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-3.0-or-later
#
# Prueba determinista de las lecturas del instalador de archivos en directorios que el
# usuario asterisk controla (I118):
#  - checkDiff() (la doble comprobación de discrepancia md5 y el diff de ask_overwrite)
#    ejecuta diff como el usuario de instalación cuando el instalador es root, acotado por
#    timeout(1); como usuario normal ejecuta diff directamente, como antes;
#  - recursive_copy() toma el md5 de un archivo instalado que no es de configuración mediante
#    install_file_md5_as_user() (el worker asterisk), nunca md5_file() como
#    root: un FIFO plantado en el destino no cuelga el instalador y
#    simplemente se reemplaza; un archivo que difiere solo en espacios en blanco se sigue
#    sobrescribiendo sin preguntar, uno cambiado sigue yendo a ask_overwrite;
#  - install_amp lee voicemail.conf (comprobación de vm_email) y muestra el
#    diff interactivo mediante install_read_as_user().
# Root se simula con unshare -r; los stubs setsid/runuser registran el comando y
# lo ejecutan (nada se ejecuta realmente como otro usuario).
#
# Uso: bash framework/tests/install_root_reads_test.sh
# Imprime una línea PASS/FAIL por cada aserción; termina con código 1 si alguna aserción falla.

here=$(cd "$(dirname "$0")" && pwd)
installamp="${IPBX_TEST_INSTALL_AMP:-$here/../install_amp}"
lib="${IPBX_TEST_LIB:-$here/../libtlaniapbx.install.php}"
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT

failures=0
check() { # name, condition result (0 = ok), detail
	if [ "$2" -eq 0 ]; then
		echo "PASS: $1"
	else
		echo "FAIL: $1"
		[ -n "$3" ] && echo "  $3"
		failures=$((failures + 1))
	fi
}

if ! unshare -r true 2>/dev/null; then
	echo "SKIP: unshare -r is not available (user namespaces disabled)"
	exit 0
fi

stub="$tmp/stub"; mkdir -p "$stub"
cat > "$stub/setsid" <<'EOF'
#!/bin/bash
[ "$1" = -w ] && shift
exec "$@"
EOF
cat > "$stub/runuser" <<'EOF'
#!/bin/bash
printf '%s\n' "$*" >> "$STUBLOG.argv"
[ "$1" = -u ] && shift 2
[ "$1" = -- ] && shift
tee -a "$STUBLOG.stdin" | "$@"
exit "${PIPESTATUS[1]}"
EOF
chmod +x "$stub/setsid" "$stub/runuser"

# php_diff <as_root:0|1> <archivo1 (nuevo)> <archivo2 (instalado)>: imprime D=<0|1>
php_diff() {
	local code='function out($m) {} function outn($m) {} function debug($m) {}
		require $argv[1];
		$runas_uid = "nobody"; $runas_gid = "nobody";
		echo "D=", checkDiff($argv[2], $argv[3]) ? 1 : 0, "\n";'
	if [ "$1" = 1 ]; then
		PATH="$stub:$PATH" STUBLOG="$tmp/log" timeout 30 unshare -r php -r "$code" "$lib" "$2" "$3" 2>&1 </dev/null
	else
		PATH="$stub:$PATH" STUBLOG="$tmp/log" timeout 30 php -r "$code" "$lib" "$2" "$3" 2>&1 </dev/null
	fi
}

d="$tmp/diff"; mkdir -p "$d"
printf 'a b\nc\n' > "$d/new"
printf 'a  b\nc\n' > "$d/ws"
printf 'a b\nchanged\n' > "$d/changed"

# --- checkDiff como root: diff se ejecuta como el usuario de instalación ---------------------------
rm -f "$tmp/log.argv"
out=$(php_diff 1 "$d/new" "$d/changed")
[[ $out == *D=1* ]] && grep -qx -- "-u nobody -- timeout 60 diff -wq -- $d/changed $d/new" "$tmp/log.argv" 2>/dev/null
check "checkDiff as root: diff -wq runs as the install user under timeout, change detected" $? "$out
  argv: $(cat "$tmp/log.argv" 2>&1)"
rm -f "$tmp/log.argv"
out=$(php_diff 1 "$d/new" "$d/ws")
[[ $out == *D=0* ]] && grep -q 'diff -wq' "$tmp/log.argv" 2>/dev/null
check "checkDiff as root: whitespace-only difference is still no difference" $? "$out"

# --- checkDiff como usuario normal: sin cambios, sin runuser -----------------------
rm -f "$tmp/log.argv"
out=$(php_diff 0 "$d/new" "$d/changed")
[[ $out == *D=1* ]] && [ ! -e "$tmp/log.argv" ]
check "checkDiff as a normal user: diff runs directly, change detected" $? "$out"
out=$(php_diff 0 "$d/new" "$d/ws")
[[ $out == *D=0* ]] && [ ! -e "$tmp/log.argv" ]
check "checkDiff as a normal user: whitespace-only difference is no difference" $? "$out"

# --- recursive_copy como root: md5 instalado leído como el usuario de instalación ---------
# php_copy <origen> <destino> <clave md5> <md5>: copia como root (simulado); el stub de
# ask_overwrite registra y conserva el archivo instalado
php_copy() {
	PATH="$stub:$PATH" STUBLOG="$tmp/log" timeout 30 unshare -r php -r '
		function out($m) { echo "out: $m\n"; } function outn($m) {} function debug($m) {}
		function ask_overwrite($a, $b) { echo "ASKED $b\n"; return false; }
		require $argv[1];
		$runas_uid = "nobody"; $runas_gid = "nobody";
		$dryrun = false; $check_md5s = true; $install_moh = false; $make_links = false;
		$amp_conf = array("AMPWEBROOT" => "/x", "AMPBIN" => "/x", "AMPSBIN" => "/x");
		$asterisk_conf = array("astetcdir" => "/astetc", "astvarlibdir" => "/astvarlib", "astdatadir" => "/x", "astagidir" => "/x");
		$md5 = array($argv[4] => $argv[5]);
		$r = recursive_copy($argv[2], $argv[3], $md5);
		echo "R=", json_encode($r), "\n";
	' "$lib" "$1" "$2" "$3" "$4" 2>&1 </dev/null
}

w="$tmp/rc"; mkdir -p "$w/src" "$w/dst"
printf 'a b\nc\n' > "$w/src/f.php"
oldmd5=$(printf 'old\n' | md5sum | cut -d' ' -f1)

# cambio solo de espacios en blanco: el md5 difiere del registrado, diff no ve ninguno
printf 'a  b\nc\n' > "$w/dst/f.php"
rm -f "$tmp/log.argv" "$tmp/log.stdin"
out=$(php_copy "$w/src" "$w/dst" "$w/src/f.php" "$oldmd5")
grep -qF "\"op\":\"md5\",\"path\":\"$w/dst/f.php\"" "$tmp/log.stdin" 2>/dev/null
check "recursive_copy as root: installed file md5 taken by the install user's worker" $? "$out
  stdin: $(cat "$tmp/log.stdin" 2>&1)"
[ "$(cat "$w/dst/f.php")" = "$(cat "$w/src/f.php")" ] && [[ $out != *ASKED* ]]
check "recursive_copy as root: whitespace-only change overwritten without asking" $? "$out"

# cambio real: sigue preguntando (el stub conserva el archivo)
printf 'a b\nchanged\n' > "$w/dst/f.php"
out=$(php_copy "$w/src" "$w/dst" "$w/src/f.php" "$oldmd5")
[[ $out == *"ASKED $w/dst/f.php"* ]] && [ "$(sed -n 2p "$w/dst/f.php")" = changed ]
check "recursive_copy as root: changed installed file still goes to ask_overwrite" $? "$out"

# un FIFO en el destino: nunca lo abre root, sin cuelgue, se reemplaza
rm -f "$w/dst/f.php"; mkfifo "$w/dst/f.php"
out=$(php_copy "$w/src" "$w/dst" "$w/src/f.php" "$oldmd5"); rc=$?
[ $rc -ne 124 ] && [ -f "$w/dst/f.php" ] && [ ! -p "$w/dst/f.php" ] && [[ $out != *ASKED* ]]
check "recursive_copy as root: FIFO at the destination does not hang and is replaced" $? "rc=$rc $out"

# --- install_amp ------------------------------------------------------------
code=$(grep -vE '^[[:space:]]*(//|\*|/\*)' "$installamp")
printf '%s\n' "$code" | grep -q "install_read_as_user(array('grep', '-q', '-D', 'skip', '-e', 'vm_email', '--', '/etc/asterisk/voicemail.conf')" &&
	! printf '%s\n' "$code" | grep -qE 'exec\("grep '
check "install_amp: vm_email check reads voicemail.conf as the install user" $? "$(printf '%s\n' "$code" | grep -n vm_email)"
printf '%s\n' "$code" | grep -q "install_read_as_user(array('diff', '-wu', '--', \$file2, \$file1), 'passthru')" &&
	! printf '%s\n' "$code" | grep -qE 'passthru\("diff '
check "install_amp: ask_overwrite shows the diff as the install user" $?

# ask_overwrite sin respuesta (stdin al final, p. ej. el %post del RPM): antes
# entraba en un bucle infinito; ahora se conserva el archivo instalado, con una advertencia
fn=$(sed -n '/^function ask_overwrite(/,/^}/p' "$installamp")
out=$(timeout 10 php -r 'function out($m) { echo "out: $m\n"; } function outn($m) { echo $m; }
	'"$fn"'
	var_dump(ask_overwrite("/new/f.php", "/installed/f.php"));' 2>&1 </dev/null | head -c 2000); rc=${PIPESTATUS[0]}
[ "$rc" -eq 0 ] && [[ $out == *"bool(false)"* ]] && [[ $out == *"keeping /installed/f.php"* ]]
check "ask_overwrite: end of input keeps the installed file (no endless loop)" $? "rc=$rc $(printf '%s' "$out" | head -c 300)"
out=$(printf 'y\n' | timeout 10 php -r 'function out($m) {} function outn($m) {}
	'"$fn"'
	var_dump(ask_overwrite("/new/f.php", "/installed/f.php"));' 2>&1)
[[ $out == *"bool(true)"* ]]
check "ask_overwrite: answer y still overwrites" $? "$out"

echo
if [ $failures -gt 0 ]; then
	echo "$failures assertion(s) failed"
	exit 1
fi
echo "all assertions passed"
