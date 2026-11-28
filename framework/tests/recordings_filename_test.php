<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Prueba de regresión del manejo de nombres de archivo de recordings (R3 de la revisión del 2026-11-16).
 *
 *  - recordings_safe_filename() debe conservar las letras no ASCII: Tlania se usa
 *    sobre todo en español, y una grabación llamada "Menú" se guardaba en disco como
 *    custom/Menú.wav pero se buscaba como custom/Men.wav ("Can not read file!").
 *  - La ruta de re-grabación de macro-systemrecording elimina las versiones antiguas con
 *    System(rm ...). Su conjunto FILTER() omitía '/' (custom/welcome se volvía
 *    customwelcome, así que el audio antiguo sobrevivía) y, como Asterisk lee un
 *    '-' final como un rango sin terminar, también '-'. El conjunto ahora empieza
 *    con '-', conserva '/' y los bytes UTF-8 (\x80-\xff), el argumento va
 *    entre comillas dobles para el shell, y un '..' en el nombre omite el rm.
 *    (Comportamiento de FILTER con este conjunto verificado en Asterisk 24.0.0: los
 *    "$(id)`id`\"'|&>\" hostiles se eliminan, "custom/Ñu principal-1" se conserva.)
 *
 * Usage: php -d error_reporting=-1 framework/tests/recordings_filename_test.php
 * Prints one PASS/FAIL line per assertion; exits 1 when any assertion fails.
 */

error_reporting(E_ALL);
set_error_handler(function ($errno, $errstr, $errfile, $errline) {
	fwrite(STDERR, "PHP message: $errstr at $errfile:$errline\n");
	$GLOBALS['php_messages']++;
	return true;
});
$php_messages = 0;

$failures = 0;
function check($name, $ok, $detail = '') {
	global $failures;
	echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
	if (!$ok) {
		$failures++;
	}
}

$src = file_get_contents(__DIR__.'/../../recordings/functions.inc.php');
if (preg_match('/function recordings_safe_filename\(.*?\n}\n/s', $src, $m)) {
	eval($m[0]);
}
check('recordings_safe_filename() found', function_exists('recordings_safe_filename'));

if (function_exists('recordings_safe_filename')) {
	$keep = array(
		'custom/Menú principal'   => 'custom/Menú principal',
		'custom/Atención-cliente' => 'custom/Atención-cliente',
		'custom/Año_2026.wav'     => 'custom/Año_2026.wav',
		'intro&outro'             => 'intro&outro',
		'200-ivrrecording'        => '200-ivrrecording',
		'custom/meeting1'         => 'custom/meeting1',
	);
	foreach ($keep as $in => $want) {
		$got = recordings_safe_filename($in);
		check("kept: $in", $got === $want, var_export($got, true));
	}
	$strip = array(
		'../../etc/passwd'       => 'etc/passwd',
		'custom/$(id)`id`;x|y'   => 'custom/ididxy',
		"custom/a\"b'c\nd"       => 'custom/abcd',
		'/custom/x/'             => 'custom/x',
	);
	foreach ($strip as $in => $want) {
		$got = recordings_safe_filename($in);
		check('stripped: '.addcslashes($in, "\n"), $got === $want, var_export($got, true));
	}
	$got = recordings_safe_filename("custom/bad\xffbyte");
	check('invalid UTF-8 does not empty the name', $got === 'custom/badbyte', var_export($got, true));
}

/* Línea generada de eliminación por re-grabación. */
check("re-record rm keeps '/', '-' and UTF-8 bytes (FILTER set starts with '-')",
	strpos($src, '${FILTER(-A-Za-z0-9 ._/\\x80-\\xff,${RECFILE})}') !== false);
check('re-record rm argument is double-quoted for the shell, glob outside the quotes',
	strpos($src, "'rm \"\${ASTDATADIR}/sounds/\${RECRM}\".*'") !== false);
check("re-record skips the rm when the name contains '..'",
	strpos($src, '${REGEX("[.][.]" ${RECRM})}') !== false);
check('old FILTER set (drops / and -) is gone', strpos($src, 'FILTER(A-Za-z0-9 ._-,${RECFILE})') === false);

check('no PHP warnings/notices/deprecations', $php_messages === 0, "$php_messages message(s)");
echo $failures ? "FAILED: $failures\n" : "ALL PASS\n";
exit($failures ? 1 : 0);
