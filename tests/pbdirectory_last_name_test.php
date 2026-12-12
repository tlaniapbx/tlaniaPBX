<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Validación beta.1 (pendientes del 411): el directorio de la agenda telefónica (pbdirectory) solo
 * guardaba cada entrada bajo las teclas de la primera palabra del nombre, así que buscar por el
 * apellido respondía «no hay coincidencias»; y say_alpha() se saltaba las letras acentuadas y la Ñ
 * al deletrear el nombre encontrado («RP Ángel Núñez» se oía «r p ngel nez»).
 *
 * Esta prueba ejecuta las funciones reales del AGI (pbdirectory/agi-bin/pbdirectory) y comprueba:
 *  - sin argumentos (como lo llama el plan de marcado) cada palabra del nombre es una clave de búsqueda;
 *  - una entrada aparece una sola vez por clave aunque dos palabras den las mismas teclas;
 *  - con la opción «f» se conserva la búsqueda solo por la primera palabra (comportamiento previo);
 *  - say_alpha() deletrea las letras acentuadas y la Ñ como su letra base;
 *  - comportamiento previo: letras sin acento, signos y espacios se deletrean igual que antes.
 *
 * Uso: php tests/pbdirectory_last_name_test.php   (exit 1 ante cualquier FAIL)
 */
$fails = 0;
function check($name, $ok, $detail = '') { global $fails; echo ($ok ? 'PASS' : 'FAIL').": $name".($ok || $detail === '' ? '' : " -- $detail")."\n"; if (!$ok) $fails++; }

$src = file_get_contents(dirname(__DIR__).'/pbdirectory/agi-bin/pbdirectory');
foreach (array('SAY_ZED', 'NUM_DIGITS', 'DIR_LAST', 'DIR_FIRST', 'DIR_ANY') as $const) {
	if (preg_match('/^define\("'.$const.'",\s*\d+\);/m', $src, $d) !== 1) { echo "FAIL: $const not found\n"; exit(1); }
	eval($d[0]);
}
// Funciones del AGI que usa la prueba; base_letters() es opcional para poder ver la prueba en rojo antes del arreglo.
foreach (array('base_letters' => false, 'string_to_digits' => true, 'say_alpha' => true, 'build_directory' => false, 'parse_options' => false) as $fn => $required) {
	if (preg_match('/^function '.$fn.'\b.*?^\}/sm', $src, $m) === 1) { eval($m[0]); }
	elseif ($required) { echo "FAIL: $fn() not found\n"; exit(1); }
}
// say_alpha() entrega a stream_multiple() la lista de archivos de sonido; aquí se devuelve esa lista.
function stream_multiple($files, $escape_digits = '') { return $files; }

/* Directorio que arma el AGI a partir de la agenda; antes del arreglo ese código estaba suelto en el
 * cuerpo del script y solo existía la búsqueda por la primera palabra cuando no hay argumentos. */
function directory_for($phonebook, $type) {
	return function_exists('build_directory') ? build_directory($phonebook, $type) : null;
}
function numbers_under($directory, $digits) {
	if (!is_array($directory) || !isset($directory[$digits])) return array();
	return array_map(function ($m) { return (string)$m['number']; }, $directory[$digits]);
}

$phonebook = array('7404' => 'RP Ángel Núñez', '7405' => 'Juan Juárez', '7406' => 'VGPapel');

$type = function_exists('parse_options') ? parse_options('')[0] : DIR_FIRST;
check('without arguments the directory searches every word of the name', $type === DIR_ANY, "type $type");
$any = directory_for($phonebook, $type);
check('the last name finds the entry (686 = Núñ)', numbers_under($any, '686') === array('7404'), json_encode(numbers_under($any, '686')));
check('a middle word finds the entry (264 = Áng)', numbers_under($any, '264') === array('7404'), json_encode(numbers_under($any, '264')));
check('the first word still finds the entry (77 = RP)', numbers_under($any, '77') === array('7404'), json_encode(numbers_under($any, '77')));
check('an entry is listed once when two words give the same keys (582 = Juan, Juá)', numbers_under($any, '582') === array('7405'), json_encode(numbers_under($any, '582')));

$typeF = function_exists('parse_options') ? parse_options('f')[0] : DIR_FIRST;
$first = directory_for($phonebook, $typeF);
check('option f keeps the first word only', $typeF === DIR_FIRST && numbers_under($first, '77') === array('7404') && numbers_under($first, '686') === array() && numbers_under($first, '847') === array('7406'),
	json_encode(array($typeF, numbers_under($first, '77'), numbers_under($first, '686'))));

function spelled($name) {
	return implode(' ', array_map(function ($f) { return preg_replace('#^letters/#', '', $f); }, say_alpha($name, '1*')));
}
$got = spelled('RP Ángel Núñez');
check('say_alpha spells accented letters and Ñ as their base letter', $got === 'r p space a n g e l space n u n e z', $got);
$got = spelled('Óscar Íñigo Élida Úrsula güe');
check('say_alpha spells every accented vowel, upper and lower case', $got === 'o s c a r space i n i g o space e l i d a space u r s u l a space g u e', $got);
$got = spelled('Ana-Ma. J@b');
check('letters without accent, signs and spaces are spelled as before', $got === 'a n a dash m a dot space j at b', $got);

echo $fails === 0 ? "RESULT: all passed\n" : "RESULT: $fails failed\n";
exit($fails === 0 ? 0 : 1);
