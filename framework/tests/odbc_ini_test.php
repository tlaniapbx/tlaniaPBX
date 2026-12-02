<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Prueba determinista de install_odbc_ini() (libtlaniapbx.install.php):
 * cadenas de resultado, modos de archivo y el respaldo in situ usado cuando el
 * directorio de odbc.ini no es escribible pero el archivo sí.
 *
 * Controlador y socket: primero se prueban file.odbc_mariadb_driver y
 * file.mariadb_socket de la capa de plataforma, luego los candidatos anteriores; sin ningún archivo de controlador, el
 * DSN nombra la sección de controlador de odbc.mariadb_driver_name ("MariaDB Unicode" en Debian 13,
 * "MariaDB" en el archivo de prueba de EL10). La capa proviene
 * del checkout hermano ../tlania-config_helpers (en el mismo proceso, con valores inyectados mediante
 * $GLOBALS['TLANIA_PLATFORM']); la prueba falla cuando falta ese checkout.
 *
 * Uso: php framework/tests/odbc_ini_test.php
 * Ejecútela como usuario normal (root ignora los permisos de directorio).
 * Imprime una línea PASS/FAIL por cada aserción; termina con código 1 si alguna aserción falla.
 */

error_reporting(E_ALL);
function out($text) { echo "  out: $text\n"; }
$layer = dirname(__DIR__, 3).'/tlania-config_helpers/platform';
if (!is_file("$layer/TlaniaPlatform.class.php") || !is_file("$layer/platform.d/debian13.conf")) {
	echo "FAIL: platform layer missing: clone tlania-config_helpers next to tlaniaPBX ($layer)\n";
	exit(1);
}
require_once "$layer/TlaniaPlatform.class.php";
$GLOBALS['TLANIA_PLATFORM_FILE'] = "$layer/platform.d/debian13.conf";
require_once __DIR__.'/../libtlaniapbx.install.php';

$failures = 0;
function check($name, $ok, $detail = '') {
	global $failures;
	echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
	if (!$ok) {
		$failures++;
	}
}
function mode($file) {
	clearstatcache();
	return decoct(fileperms($file) & 07777);
}

if (posix_geteuid() === 0) {
	echo "SKIP: run as a regular user, root can write to read-only directories\n";
	exit(0);
}

$dir = sys_get_temp_dir().'/odbc_ini_test.'.bin2hex(random_bytes(4));
mkdir($dir, 0700);
$conf = array('AMPDBHOST' => 'db.example', 'AMPDBNAME' => 'asterisk');
umask(022);

$r = install_odbc_ini($conf, "$dir/new.ini");
check("missing file: added, mode 640", $r === 'added' && mode("$dir/new.ini") === '640', "$r ".mode("$dir/new.ini"));
$r = install_odbc_ini($conf, "$dir/new.ini");
check("second run: unchanged", $r === 'unchanged', $r);

// directorio de solo lectura, archivo existente escribible (unixODBC lo entrega con 0644)
file_put_contents("$dir/ro.ini", "[custom]\nDriver = x\n");
chmod("$dir/ro.ini", 0664);
chmod($dir, 0500);
$r = install_odbc_ini($conf, "$dir/ro.ini");
$content = file_get_contents("$dir/ro.ini");
check("read-only dir, writable file: added in place", $r === 'added', $r);
check("in place: existing section kept, both DSNs appended",
	strpos($content, "[custom]\nDriver = x\n") === 0
	&& strpos($content, "[asterisk]") !== false
	&& strpos($content, "[MySQL-asteriskcdrdb]") !== false, $content);
check("in place: group write and world bits dropped (664 -> 640)", mode("$dir/ro.ini") === '640', mode("$dir/ro.ini"));
check("in place: no temporary file left", count(glob("$dir/.*.ini.*")) === 0);
$r = install_odbc_ini($conf, "$dir/ro.ini");
check("in place: second run unchanged", $r === 'unchanged', $r);

// directorio de solo lectura, archivo faltante / archivo de solo lectura: no se puede escribir nada
$r = install_odbc_ini($conf, "$dir/absent.ini");
check("read-only dir, missing file: error", $r === 'error' && !file_exists("$dir/absent.ini"), $r);
chmod($dir, 0700);
file_put_contents("$dir/locked.ini", "");
chmod("$dir/locked.ini", 0444);
chmod($dir, 0500);
$r = install_odbc_ini($conf, "$dir/locked.ini");
check("read-only dir, read-only file: error, file untouched", $r === 'error' && file_get_contents("$dir/locked.ini") === '', $r);

// fallo de reescritura in situ: se vuelve a escribir el contenido original. Un
// fallo de escritura no puede provocarse mediante el sistema de archivos como usuario normal, así que el
// ayudante que usa install_odbc_ini() se invoca con escritores que fallan.
chmod($dir, 0700);
$original = "[custom]\nDriver = x\n";
$new = $original."\n[asterisk]\nDriver = y\n";
$writers = array(
	'write reports failure after a partial write' => function ($file, $content) {
		file_put_contents($file, substr($content, 0, 5));
		return false;
	},
	'write claims success but the file differs' => function ($file, $content) {
		file_put_contents($file, '');
		return true;
	},
);
foreach ($writers as $label => $writer) {
	file_put_contents("$dir/fail.ini", $original);
	$ok = function_exists('install_odbc_ini_write_in_place')
		&& install_odbc_ini_write_in_place("$dir/fail.ini", $new, $original, $writer);
	check("in place, $label: reported as failed", function_exists('install_odbc_ini_write_in_place') && $ok === false);
	check("in place, $label: original content restored", file_get_contents("$dir/fail.ini") === $original,
		var_export(file_get_contents("$dir/fail.ini"), true));
}
// una escritura que falla al abrir no cambia nada: sin restauración, sin "restore failed"
// (el archivo es de solo lectura aquí, así que un intento de restauración fallaría y lo diría)
file_put_contents("$dir/fail.ini", $original);
chmod("$dir/fail.ini", 0444);
ob_start();
$ok = install_odbc_ini_write_in_place("$dir/fail.ini", $new, $original, function ($file, $content) {
	return false; // p. ej. fopen() rechazado
});
$said = ob_get_clean();
chmod("$dir/fail.ini", 0644);
check("in place, failed at open: reported as failed, content untouched",
	$ok === false && file_get_contents("$dir/fail.ini") === $original);
check("in place, failed at open: no restore attempted, no misleading message",
	strpos($said, 'restore') === false, trim($said));

file_put_contents("$dir/fail.ini", $original);
$ok = function_exists('install_odbc_ini_write_in_place')
	&& install_odbc_ini_write_in_place("$dir/fail.ini", $new, $original);
check("in place, default writer: written and verified", $ok === true && file_get_contents("$dir/fail.ini") === $new);

// controlador y socket de la capa de plataforma primero
$legacy = array_filter(array('/usr/lib64/libmaodbc.so', '/usr/lib/libmaodbc.so', '/usr/lib64/mariadb/libmaodbc.so'), 'file_exists');
$layerdrv = TlaniaPlatform::get('file.odbc_mariadb_driver');
check("layer: Debian driver path is the odbc-mariadb one", $layerdrv === '/usr/lib/x86_64-linux-gnu/odbc/libmaodbc.so', $layerdrv);
touch("$dir/libmaodbc.so");
touch("$dir/mysqld.sock");
$GLOBALS['TLANIA_PLATFORM'] = array('file.odbc_mariadb_driver' => "$dir/libmaodbc.so", 'file.mariadb_socket' => "$dir/mysqld.sock");
$local = array('AMPDBHOST' => 'localhost', 'AMPDBNAME' => 'asterisk');
$r = install_odbc_ini($local, "$dir/layer.ini");
$content = (string)@file_get_contents("$dir/layer.ini");
check("layer driver present: Driver = the layer path", $r === 'added' && substr_count($content, "Driver = $dir/libmaodbc.so\n") === 2, $content);
check("layer socket present: Socket = the layer path", substr_count($content, "Socket = $dir/mysqld.sock\n") === 2, $content);
unlink("$dir/libmaodbc.so");
unlink("$dir/mysqld.sock");
$r = install_odbc_ini($local, "$dir/fallback.ini");
$content = (string)@file_get_contents("$dir/fallback.ini");
if ($legacy) {
	$first = reset($legacy);
	check("layer driver absent: the first existing former candidate", strpos($content, "Driver = $first\n") !== false, $content);
} else {
	check("no driver file at all: Driver = MariaDB Unicode (the name odbc-mariadb registers)",
		$r === 'added' && substr_count($content, "Driver = MariaDB Unicode\n") === 2, $content);
}
// el nombre de controlador que se usa sin archivo de controlador proviene de odbc.mariadb_driver_name de la capa
if (!$legacy) {
	$GLOBALS['TLANIA_PLATFORM']['odbc.mariadb_driver_name'] = 'Test ODBC Driver';
	$r = install_odbc_ini($local, "$dir/drvname.ini");
	$content = (string)@file_get_contents("$dir/drvname.ini");
	check("no driver file: Driver = odbc.mariadb_driver_name of the layer",
		$r === 'added' && substr_count($content, "Driver = Test ODBC Driver\n") === 2, $content);
	unset($GLOBALS['TLANIA_PLATFORM']['odbc.mariadb_driver_name']);
	$GLOBALS['TLANIA_PLATFORM_FILE'] = dirname($layer).'/tests/fixtures/platform.d/test-el10.conf';
	$GLOBALS['TLANIA_PLATFORM']['file.odbc_mariadb_driver'] = "$dir/absent-libmaodbc.so";
	$r = install_odbc_ini($local, "$dir/el10.ini");
	$content = (string)@file_get_contents("$dir/el10.ini");
	check("EL10 data, no driver file: Driver = MariaDB (the EL10 odbcinst.ini name)",
		$r === 'added' && substr_count($content, "Driver = MariaDB\n") === 2, $content);
	$GLOBALS['TLANIA_PLATFORM_FILE'] = "$layer/platform.d/debian13.conf";
	$GLOBALS['TLANIA_PLATFORM']['file.odbc_mariadb_driver'] = "$dir/libmaodbc.so";
} else {
	echo "SKIP: driver name cases (a former driver candidate exists on this host: ".implode(' ', $legacy).")\n";
}
$r = install_odbc_ini($conf, "$dir/remote.ini");
$content = (string)@file_get_contents("$dir/remote.ini");
check("remote host: Port = 3306, no Socket line (unchanged)", strpos($content, "Port = 3306\n") !== false && strpos($content, 'Socket') === false, $content);
unset($GLOBALS['TLANIA_PLATFORM']);

array_map('unlink', glob("$dir/{,.}*.ini*", GLOB_BRACE));
rmdir($dir);

echo "\n";
if ($failures > 0) {
	echo "$failures assertion(s) failed\n";
	exit(1);
}
echo "all assertions passed\n";
