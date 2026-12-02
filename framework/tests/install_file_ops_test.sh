#!/usr/bin/env bash
# Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
#
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-3.0-or-later
#
# Prueba determinista de las escrituras de archivos del instalador en directorios que el
# usuario asterisk controla (AMPWEBROOT, AMPBIN, ASTETCDIR, ASTVARLIBDIR ...):
#  - recursive_copy, amp_mkdir, el archivo ASTETCDIR/version y manager.conf
#    pasan por install_file_ops(), que los ejecuta como el usuario asterisk cuando
#    quien llama es root y nunca escribe a través de un enlace simbólico plantado en el
#    destino (el archivo temporal + rename reemplaza el propio enlace);
#  - los scripts de actualización de versiones antiguas cargan tlaniapbx_conf.class.php desde el
#    árbol fuente propiedad de root, nunca desde AMPWEBROOT;
#  - los pasos fallidos de tlaniapbx_setting / module_admin / cp y los cambios de
#    privilegios rechazados se informan como ERROR y hacen que install_amp termine con 1.
# Root se simula con unshare -r (uid 0 en un espacio de nombres de usuario, donde el
# cambio a otro usuario no puede ocurrir): la escritura debe fallar entonces, no caer
# fuera del destino.
#
# Uso: bash framework/tests/install_file_ops_test.sh
# Imprime una línea PASS/FAIL por cada aserción; termina con código 1 si alguna aserción falla.

here=$(cd "$(dirname "$0")" && pwd)
installamp="$here/../install_amp"
lib="$here/../libtlaniapbx.install.php"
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

# código PHP sin líneas que sean solo comentarios
code=$(grep -vE '^[[:space:]]*(//|\*|/\*)' "$installamp")
libcode=$(grep -vE '^[[:space:]]*(//|\*|/\*)' "$lib")

# php_copy <origen> <destino> [make_links]: recursive_copy origen -> destino, imprime el
# valor devuelto; se ejecuta como el usuario que llama (o como root bajo unshare -r)
php_copy='
	$runas_uid = "nobody"; $runas_gid = "nobody";
	function out($m) { echo "out: $m\n"; } function outn($m) { echo "out: $m"; } function debug($m) {}
	require $argv[1];
	$dryrun = false; $check_md5s = false; $install_moh = false;
	$make_links = !empty($argv[4]);
	$amp_conf = array("AMPWEBROOT" => "/x", "AMPBIN" => "/x", "AMPSBIN" => "/x");
	$asterisk_conf = array("astetcdir" => "/astetc", "astvarlibdir" => "/astvarlib", "astdatadir" => "/x", "astagidir" => "/x");
	$md5 = array();
	$r = recursive_copy($argv[2], $argv[3], $md5);
	echo "copied=".$r[1]." errors=".count(isset($install_errors) ? $install_errors : array())."\n";
'

# --- recursive_copy nunca escribe a través de un enlace simbólico plantado -------------------
mk_tree() { # dir: árbol de origen, destino con enlaces plantados, víctimas externas
	mkdir -p "$1/src/sub" "$1/dst/sub" "$1/outside"
	echo new-a > "$1/src/a.txt"
	echo new-b > "$1/src/sub/b.conf"
	echo victim-a > "$1/outside/a"
	echo victim-b > "$1/outside/b"
	ln -s "$1/outside/a" "$1/dst/a.txt"
	ln -s "$1/outside/b" "$1/dst/sub/b.conf"
}
t="$tmp/user"; mk_tree "$t"
out=$(php -r "$php_copy" "$lib" "$t/src" "$t/dst" 2>&1)
[ "$(cat "$t/outside/a")" = victim-a ] && [ "$(cat "$t/outside/b")" = victim-b ]
check "recursive_copy: a symlink at the destination is not followed (outside files unchanged)" $? "$out
  outside/a: $(cat "$t/outside/a") outside/b: $(cat "$t/outside/b")"
[ ! -L "$t/dst/a.txt" ] && [ "$(cat "$t/dst/a.txt")" = new-a ]
check "recursive_copy: the planted link is replaced by the copied file" $? "$(ls -l "$t/dst")"
! ls "$t/dst/sub/" | grep -q '\.old_' && [ "$(cat "$t/dst/sub/b.conf")" = new-b ]
check "recursive_copy: an existing .conf (not ASTETCDIR config) is replaced, no .old_<date> backup" $? "$(ls -l "$t/dst/sub")"

# --make-links (instalaciones de desarrollo): los enlaces se siguen creando, los plantados se reemplazan
t="$tmp/links"; mk_tree "$t"
out=$(cd "$t" && php -r "$php_copy" "$lib" "src" "$t/dst" 1 2>&1)
# (los enlaces apuntan a dirname(libtlaniapbx.install.php)/<origen>, ya que install_amp
# se ejecuta desde su propio directorio)
[ "$(cat "$t/outside/a")" = victim-a ] && [ -L "$t/dst/a.txt" ] &&
	[ "$(readlink "$t/dst/a.txt")" = "$(cd "$here/.." && pwd -P)/src/a.txt" ]
check "recursive_copy --make-links: links to the source tree, planted link replaced" $? "$out
  $(ls -l "$t/dst")"

# como root (espacio de nombres de usuario): la copia se ejecuta como otro usuario o no se ejecuta
if unshare -r true 2>/dev/null; then
	t="$tmp/root"; mk_tree "$t"
	out=$(unshare -r php -r "$php_copy" "$lib" "$t/src" "$t/dst" 2>&1)
	[ "$(cat "$t/outside/a")" = victim-a ] && [ "$(cat "$t/outside/b")" = victim-b ]
	check "recursive_copy as root: no write through the planted symlinks" $? "$out
  outside/a: $(cat "$t/outside/a")"
	[[ $out == *ERROR* && $out != *errors=0* ]]
	check "recursive_copy as root: a failed drop is reported as ERROR and counted" $? "$out"
	# amp_mkdir como root: lo crea el ayudante de cambio de privilegios, así que no queda bajo un enlace
	mkdir -p "$tmp/mk/outside"; ln -s "$tmp/mk/outside" "$tmp/mk/link"
	out=$(unshare -r php -r '
		$runas_uid = "nobody"; $runas_gid = "nobody";
		function out($m) { echo "out: $m\n"; } function outn($m) {} function debug($m) {}
		require $argv[1];
		amp_mkdir($argv[2]."/link/monitor", "0766", true);
	' "$lib" "$tmp/mk" 2>&1)
	[ ! -e "$tmp/mk/outside/monitor" ]
	check "amp_mkdir as root: no directory created through a planted symlink" $? "$out"
else
	echo "SKIP: unshare -r not available (root probes)"
fi

# --- el propio ayudante de cambio de privilegios --------------------------------------------------
printf '%s\n' "$libcode" | grep -q "function install_file_ops(array \$ops)" &&
	printf '%s\n' "$libcode" | grep -qF 'install_run_as_user_stdin('
check "lib: install_file_ops() runs the operations through the privilege drop as root" $?
! printf '%s\n' "$libcode" | sed -n '/^function recursive_copy(/,/^}$/p' | grep -qE '(^|[^a-z_])(copy|chmod|unlink|symlink|rename|mkdir|amp_mkdir)\('
check "recursive_copy: no direct copy/chmod/unlink/symlink/rename/mkdir (queued for install_file_ops)" $?

# --- ASTETCDIR/version, manager.conf, asterisk.conf ---------------------------
! printf '%s\n' "$code" | grep -qE "fopen\(\\\$amp_conf\['ASTETCDIR'\]|chmod\(\\\$amp_conf\['ASTETCDIR'\]"
check "install_amp: ASTETCDIR/version not opened/chmod'ed by root" $?
printf '%s\n' "$code" | grep -qF "install_write_file_as_user(\$amp_conf['ASTETCDIR'].'/version', \$tmpout, 0444)"
check "install_amp: ASTETCDIR/version written 0444 through the drop helper" $?
cap=$(sed -n '/^function change_ami_password(/,/^}$/p' "$installamp")
! printf '%s\n' "$cap" | grep -qE '(^|[^a-z_])(file|file_put_contents|fopen)\(' &&
	printf '%s\n' "$cap" | grep -q 'install_read_file_as_user(' &&
	printf '%s\n' "$cap" | grep -q 'install_write_file_as_user('
check "install_amp: manager.conf read and written through the drop helper" $? "$cap"
# en vivo: change_ami_password sobre un manager.conf que es un enlace simbólico plantado
mkdir -p "$tmp/mgr"
printf '[general]\nenabled = yes\n[admin]\nsecret = old\n' > "$tmp/mgr/victim"
ln -s "$tmp/mgr/victim" "$tmp/mgr/manager.conf"
out=$(php -r '
	function out($m) { echo "out: $m\n"; } function outn($m) { echo "out: $m\n"; } function fatal($m) { echo "fatal: $m\n"; exit(1); }
	require $argv[1];
	eval($argv[2]);
	change_ami_password("n3w", $argv[3]);
' "$lib" "$cap" "$tmp/mgr/manager.conf" 2>&1)
grep -q 'secret = old' "$tmp/mgr/victim" && [ ! -L "$tmp/mgr/manager.conf" ] && grep -q '^secret = n3w$' "$tmp/mgr/manager.conf" &&
	grep -q '^enabled = yes$' "$tmp/mgr/manager.conf"
check "change_ami_password: secret set, planted link replaced, its target unchanged" $? "$out
  $(ls -l "$tmp/mgr"; cat "$tmp/mgr/manager.conf")"
! printf '%s\n' "$code" | grep -qE '^[[:space:]]*copy\("asterisk.conf", ASTERISK_CONF\)'
check "install_amp: asterisk.conf (asterisk-owned dir) not copied by root" $?

# --- compile_gettext ---------------------------------------------------------
cg=$(sed -n '/^function compile_gettext(/,/^}$/p' "$installamp")
! printf '%s\n' "$cg" | grep -qE 'sudo|system\(' && printf '%s\n' "$cg" | grep -qE "install_(run_as_user|step)\(array\('find'"
check "compile_gettext: find/msgfmt run through install_run_as_user, no sudo string" $? "$cg"

# --- apply_conf.sh / escaneo de #include como el usuario asterisk -------------------------
! printf '%s\n' "$code" | grep -qE 'exec\(dirname\(__FILE__\)\."/apply_conf.sh'
check "install_amp: apply_conf.sh (it loads the AMPWEBROOT bootstrap) not run as root" $?
! printf '%s\n' "$code" | grep -qE 'exec\("grep .#include'
check "install_amp: the #include scan does not read ASTETCDIR as root" $?

# --- actualizaciones desde < 2.12.0.0 ------------------------------------------------
bad=$(grep -nE "(include|require)(_once)? ?\(? ?\\\$amp_conf\['AMPWEBROOT'\]" "$here"/../upgrades/*/*.php)
[ -z "$bad" ]
check "upgrades: no include from AMPWEBROOT" $? "$bad"
for v in 2.10.1 2.11.0.47 2.12.0.0; do
	f="$here/../upgrades/$v/migration.php"
	grep -qF "__DIR__.'/../../amp_conf/htdocs/admin/libraries/tlaniapbx_conf.class.php'" "$f" &&
		[ -f "$here/../upgrades/$v/../../amp_conf/htdocs/admin/libraries/tlaniapbx_conf.class.php" ]
	check "upgrades/$v: tlaniapbx_conf.class.php from the source tree" $?
done
! grep -qE 'file_put_contents\(\$amp_conf\[.ASTETCDIR.\]' "$here/../upgrades/2.10.1/migration.php" &&
	grep -q 'install_write_file_as_user(' "$here/../upgrades/2.10.1/migration.php"
check "upgrades/2.10.1: manager.conf written through the drop helper" $?

# --- códigos de retorno --------------------------------------------------------------
out=$(php -r '
	function out($m) { echo "out: $m\n"; } function outn($m) { echo "out: $m"; }
	require $argv[1];
	$runas_uid = "root";
	$rc = install_run_as_user(array("/bin/true"));
	echo "rc=$rc errors=".count($install_errors)."\n";
' "$lib" 2>&1)
[[ $out == *"rc=126 errors=1"* ]]
check "lib: a refused privilege drop (126) is recorded as an install error" $? "$out"
out=$(php -r '
	function out($m) { echo "out: $m\n"; } function outn($m) { echo "out: $m"; }
	require $argv[1];
	$runas_uid = "nobody";
	$rc = install_step(array("/bin/false"), "tlaniapbx_setting X");
	echo "rc=$rc errors=".count($install_errors)."\n";
' "$lib" 2>&1)
[[ $out == *"ERROR: tlaniapbx_setting X failed"* && $out == *"errors=1"* && $out != *"rc=0"* ]]
check "lib: install_step reports a failing step as ERROR and records it" $? "$out"
n=$(printf '%s\n' "$code" | grep -cE "install_step\(array\(\\\$ipbx_setting, \\\$setting, \\\$value\)|install_set_manager_password\(\\\$amp_conf\[\"AMPBIN\"\], \\\$manager_pass\)")
[ "$n" -eq 2 ]
check "install_amp: tlaniapbx_setting calls checked (install_step)" $? "found $n"
loop=$(sed -n '/^function install_modules() {$/,/^}$/p' "$installamp" | sed -n '/Los módulos de framework no se pueden habilitar/,/unset(\$included_modules/p')
# la instalación pasa por install_step (2 sitios); enable lee la salida de
# module_admin para que "Module X is already enabled" (salida 2 tras -f install) no sea un
# fallo: install_run_as_user + install_module_enable_status + install_error
n=$(printf '%s\n' "$loop" | grep -c 'install_step(array($amp_conf\[.AMPBIN.\]\."/module_admin", .--no-warnings., .-f., .install.')
en=$(printf '%s\n' "$loop" | grep -c "install_run_as_user(array(\$amp_conf\['AMPBIN'\]\.\"/module_admin\", '--no-warnings', '-f', 'enable'")
printf '%s\n' "$loop" | grep -q 'install_module_enable_status(' && printf '%s\n' "$loop" | grep -q 'install_error("module_admin enable' \
    && [ "$n" -eq 2 ] && [ "$en" -eq 1 ]
check "install_amp: second-loop module_admin install/enable checked" $? "install_step=$n enable=$en"
n=$(printf '%s\n' "$code" | grep -c "install_step(array('/usr/bin/cp', '--remove-destination', '--', '/etc/asterisk/voicemail.conf.template'")
[ "$n" -eq 2 ]
check "install_amp: voicemail.conf cp results checked" $? "found $n"
printf '%s\n' "$code" | grep -qF 'install_engine_admin_setting(' || printf '%s\n' "$code" | grep -qE 'admin tlaniapbx_setting AMPASTERISKWEBGROUP .*\$retval'
check "install_amp: the engine's AMPASTERISKWEBGROUP setting result checked" $?
tail -40 "$installamp" | grep -q 'install_finish();'
check "install_amp: the final status reflects recorded errors (install_finish)" $?
out=$(php -r '
	function out($m) { echo "out: $m\n"; } function outn($m) {}
	require $argv[1];
	install_error("boom");
	install_finish();
	echo "not reached\n";
' "$lib" 2>&1); rc=$?
[ $rc -eq 1 ] && [[ $out == *"1 error"* && $out != *"not reached"* ]]
check "lib: install_finish exits 1 and lists the errors when any was recorded" $? "rc=$rc $out"

# --- root escribe solo amportal, solo en el AMPSBIN real (T22v verificador N1)
grep -qF "if (\$as_root && preg_match('#(^|/)amp_conf/sbin/amportal\$#', \$source)) {" "$lib" &&
	grep -qF 'if ($root_dir !== false && $root_dir !== $real_sbin) {' "$lib"
check "recursive_copy: the root write path is limited to amportal into the real AMPSBIN" $?
! grep -qE 'die\("We were not able to create the (local|web) modules directory' "$here/../install_amp"
check "install_amp: module dir failures go through install_error/install_finish (no exit-0 die)" $?

# --- instalación nueva: root crea solo el primer directorio bajo un padre exclusivo de root
if unshare -r true 2>/dev/null; then
	pp=$(mktemp -d)
	mkdir "$pp/rootonly" "$pp/shared"; chmod 0755 "$pp/rootonly"; chmod 0777 "$pp/shared"
	mkdir "$pp/real"; ln -s "$pp/real" "$pp/link"
	# uid/gid 0 del espacio de nombres (el usuario de la prueba): la transferencia tiene éxito
	unshare -r php -r '
		$runas_uid = 0; $runas_gid = 0;
		function out($m) {} function outn($m) {} function debug($m) {}
		require $argv[1];
		install_root_prepare_parent($argv[2]."/rootonly/admin/modules/x");
		install_root_prepare_parent($argv[2]."/shared/admin/modules");
		install_root_prepare_parent($argv[2]."/link/admin");
	' "$lib" "$pp" >/dev/null 2>&1
	[ -d "$pp/rootonly/admin" ] && [ ! -e "$pp/rootonly/admin/modules" ] && [ ! -e "$pp/shared/admin" ] && [ ! -e "$pp/real/admin" ]
	check "install_root_prepare_parent: one level under a root-only parent only (not shared, not via a symlink)" $? "$(find "$pp" | sed "s#$pp##")"
	rm -rf "$pp"
else
	echo "SKIP: unshare -r not available for install_root_prepare_parent"
fi

echo
if [ $failures -gt 0 ]; then
	echo "$failures assertion(s) failed"
	exit 1
fi
echo "all assertions passed"
