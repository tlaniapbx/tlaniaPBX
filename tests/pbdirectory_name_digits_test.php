<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Validación beta.1 (F-08): el directorio de la agenda telefónica (411, pbdirectory) guarda cada nombre
 * bajo las teclas de sus tres primeras letras. string_to_digits() contaba caracteres y no dígitos, y no
 * reconocía las letras acentuadas (UTF-8): «O'Brien» quedaba en 62, «Óscar» en 7 y «Ángel» en 6, de modo
 * que al marcar las tres primeras letras el directorio respondía «no hay coincidencias».
 *
 * Esta prueba ejecuta la función real del AGI (pbdirectory/agi-bin/pbdirectory) y comprueba:
 *  - las tres primeras letras dan los tres dígitos, saltando signos y espacios;
 *  - las letras acentuadas, la Ü y la Ñ cuentan como su letra base, en mayúsculas y minúsculas;
 *  - comportamiento previo: los nombres que ya funcionaban y los de menos de tres letras no cambian.
 *
 * Uso: php tests/pbdirectory_name_digits_test.php   (exit 1 ante cualquier FAIL)
 */
$fails = 0;
function check($name, $ok, $detail = '') { global $fails; echo ($ok ? 'PASS' : 'FAIL').": $name".($ok || $detail === '' ? '' : " -- $detail")."\n"; if (!$ok) $fails++; }

$src = file_get_contents(dirname(__DIR__).'/pbdirectory/agi-bin/pbdirectory');
if (preg_match('/^define\("NUM_DIGITS",\s*\d+\);/m', $src, $d) !== 1) { echo "FAIL: NUM_DIGITS not found\n"; exit(1); }
eval($d[0]);
// string_to_digits() usa base_letters() para pasar las letras acentuadas a su letra base
foreach (array('base_letters', 'string_to_digits') as $fn) {
	if (preg_match('/^function '.$fn.'\b.*?^\}/sm', $src, $m) !== 1) { echo "FAIL: $fn() not found\n"; exit(1); }
	eval($m[0]);
}

function digits_case($label, $cases) {
	$bad = array();
	foreach ($cases as $name => $want) {
		$got = string_to_digits($name);
		if ($got !== $want) { $bad[] = "$name => '$got' (expected '$want')"; }
	}
	check($label, count($bad) === 0, implode('; ', $bad));
}

digits_case('the first three letters give three digits, skipping signs and spaces', array(
	"O'Brien" => '627', 'Ma. José' => '625', 'RX-Juan' => '795', 'VG-Juan' => '845', 'De la Cruz' => '335',
));
digits_case('accented capital letters count as their base letter', array(
	'Óscar' => '672', 'Ángel' => '264', 'Ñandú' => '626', 'Úrsula' => '877', 'Íñigo' => '464', 'Élida' => '354', 'Ürsel' => '877',
));
digits_case('accented lowercase letters count as their base letter', array(
	'óscar' => '672', 'ángel' => '264', 'ñandú' => '626', 'aúl' => '285', 'güe' => '483', 'mía' => '642',
));
digits_case('names that already worked keep their digits', array(
	'Ana-María' => '262', 'Juan' => '582', 'VGPapel' => '847', 'juan' => '582', '123 Taxi' => '123',
));
digits_case('names shorter than three letters behave as before', array(
	'Al' => '25', 'X' => '9', '' => '', '--' => '',
));

echo $fails === 0 ? "RESULT: all passed\n" : "RESULT: $fails failed\n";
exit($fails === 0 ? 0 : 1);
