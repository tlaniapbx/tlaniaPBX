<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Pruebas de regresión de la corrección de seguridad del nombre de archivo en la subida de MoH (SEC-2, CWE-78 + CWE-22):
 * music_validate_filename() en music/functions.inc.php debe rechazar nombres de archivo
 * subidos que lleven recorrido de rutas, metacaracteres de shell, caracteres de control o
 * longitud excesiva, y debe aceptar nombres ordinarios de audio de MoH. page.music.php
 * usa el resultado validado para construir cada ruta de destino y cada
 * argumento de exec() entrecomillado con escapeshellarg().
 *
 * Uso: php framework/tests/music_upload_safety_test.php
 * Imprime una línea PASS/FAIL por cada aserción; termina con código 1 si alguna aserción falla.
 * No se empaqueta en la raíz web: install_amp copia solo amp_conf/.
 */

error_reporting(E_ALL);
ini_set('display_errors', '1');

define('TLANIAPBX_IS_AUTH', true);
require __DIR__.'/../../music/functions.inc.php';

$failures = 0;
function check($name, $ok, $detail = '') {
	global $failures;
	echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
	if (!$ok) {
		$failures++;
	}
}

if (!function_exists('music_validate_filename')) {
	echo "FAIL: music_validate_filename() is not defined in music/functions.inc.php\n";
	exit(1);
}

/*
 * Rechazado: recorrido de rutas y separadores.
 * Decisión fijada aquí: un nombre que contiene un separador de ruta se rechaza de plano,
 * no se recorta silenciosamente a su basename.
 */
$rejected = array(
	'../../etc/passwd' => 'unix traversal',
	'..\\x'            => 'windows traversal',
	'..'               => 'dot-dot alone',
	'.random'          => 'leading dot (module control/hidden file)',
	'sub/file.wav'     => 'nested path',
	'a\\b.wav'         => 'backslash inside name',
);
foreach ($rejected as $bad => $why) {
	$r = music_validate_filename($bad);
	check("reject $why (".json_encode($bad).')', $r === false, 'returned '.var_export($r, true));
}

/* Rechazado: metacaracteres de shell y otras cargas de inyección de comandos. */
$rejected_meta = array('a;id', '$(id)', '`id`', 'x&id.wav', 'a|b.wav', 'a b\'c.wav', 'a"b".wav', 'a*b.wav');
foreach ($rejected_meta as $bad) {
	$r = music_validate_filename($bad);
	check('reject shell metacharacters ('.json_encode($bad).')', $r === false, 'returned '.var_export($r, true));
}

/* Rechazado: caracteres de control y nombres vacíos/en blanco. */
$rejected_ctl = array("a\nb", "a\rb", "a\tb", '', '   ');
foreach ($rejected_ctl as $bad) {
	$r = music_validate_filename($bad);
	check('reject control/blank name ('.json_encode($bad).')', $r === false, 'returned '.var_export($r, true));
}

/* Rechazado: longitud. El límite es de 100 caracteres en total. */
check('reject 300-char name', music_validate_filename(str_repeat('a', 300).'.wav') === false);
check('reject 300-char name (no extension)', music_validate_filename(str_repeat('a', 300)) === false);
check('reject 101-char name', music_validate_filename(str_repeat('a', 96).'.wavx') === false);

/* Rechazado: entrada que no es cadena (nombre de arreglo multipart falsificado, null). */
check('reject array name', music_validate_filename(array('a.wav')) === false);
check('reject null name', music_validate_filename(null) === false);

/*
 * Aceptado: nombres ordinarios de audio de MoH, devueltos sin cambios.
 * Decisión fijada aquí: los espacios SÍ están permitidos por la lista blanca.
 */
$accepted = array(
	'jazz_loop.wav',
	'Jazz Loop 01.wav',
	'100-Mix.MP3',
	'a',
	str_repeat('b', 96).'.wav', // exactamente en el límite de 100 caracteres
);
foreach ($accepted as $good) {
	$r = music_validate_filename($good);
	check('accept ('.json_encode($good).')', $r === $good, 'returned '.var_export($r, true));
}

/* Los resultados aceptados deben estar libres de separadores y metacaracteres de shell. */
$r = music_validate_filename('Jazz Loop 01.wav');
check('accepted name has no separators or shell metacharacters',
	strpbrk((string)$r, "/\\\"'`;&|<>()\n\r\t\0") === false);

echo ($failures === 0 ? "ALL PASS\n" : "$failures FAILED\n");
exit($failures === 0 ? 0 : 1);
