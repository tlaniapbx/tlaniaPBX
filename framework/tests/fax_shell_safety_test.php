<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Prueba de regresión SEC-1 (CWE-78) para la línea System() del módulo fax.
 *
 * ext-fax entrega un fax recibido a
 *   System(fax2mail.php ... --callerid '<CALLERID(all)>')
 * donde CALLERID(all) lo fija quien llama, así que el antiguo STRREPLACE()
 * que alteraba las comillas (solo comillas) dejaba $(), comillas invertidas, ;, |, &, $IFS y saltos de línea
 * vivos dentro de un comando de shell. fax_get_config() ahora filtra el valor con una lista blanca mediante
 * FILTER() de Asterisk, con el mismo conjunto permitido que fax_sanitize_callerid();
 * fax2mail.php solo imprime --callerid en el asunto/cuerpo del correo.
 *
 * Uso: php -d error_reporting=-1 framework/tests/fax_shell_safety_test.php
 * Imprime una línea PASS/FAIL por cada aserción; termina con código 1 si alguna aserción falla.
 * No se empaqueta en la raíz web: install_amp copia solo amp_conf/.
 */

error_reporting(E_ALL);
set_error_handler(function ($errno, $errstr, $errfile, $errline) {
	fwrite(STDERR, "PHP message: $errstr at $errfile:$errline\n");
	$GLOBALS['php_messages']++;
	return true;
});
$php_messages = 0;

if (!function_exists('__')) {
	function __($msgid) {
		return $msgid;
	}
}
define('TLANIAPBX_IS_AUTH', true);
require __DIR__.'/../../fax/functions.inc.php';

$failures = 0;
function check($name, $ok, $detail = '') {
	global $failures;
	echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
	if (!$ok) {
		$failures++;
	}
}

check('fax_sanitize_callerid() exists', function_exists('fax_sanitize_callerid'));
check('fax_callerid_allowed_chars() exists', function_exists('fax_callerid_allowed_chars'));
if (function_exists('fax_callerid_allowed_chars')) {
	check('allowed set is the email/display whitelist (letters, digits, space and + - . ( ) : @ _ < >)',
		fax_callerid_allowed_chars() === '-A-Za-z0-9 +.():@_<>', fax_callerid_allowed_chars());
}

/* Caller-ids hostiles: nada utilizable por el shell debe sobrevivir a la lista blanca. */
$hostile = array(
	'$(id)'                    => 'command substitution',
	'`id`'                     => 'backtick substitution',
	'a;id'                     => 'semicolon',
	'a&&id'                    => 'and list',
	'a|id'                     => 'pipeline',
	'$IFS'                     => 'IFS word splitting',
	"evil\nid"                 => 'newline',
	"evil\r\nid"               => 'CR/LF',
	'"quoted"'                 => 'double quote',
	"O'Brien"                  => 'single quote',
	'"a" $(id) `id`; b|c && d' => 'all of them at once',
);
$forbidden = array('$', '`', ';', '|', '&', "\n", "\r", '"', "'");
foreach ($hostile as $cid => $what) {
	if (!function_exists('fax_sanitize_callerid')) {
		check("hostile callerid ($what): sanitized", false, 'fax_sanitize_callerid() missing');
		continue;
	}
	$clean = fax_sanitize_callerid($cid);
	$left = '';
	foreach ($forbidden as $f) {
		if (strpos($clean, $f) !== false) {
			$left .= ' '.var_export($f, true);
		}
	}
	check("hostile callerid ($what): sanitized", $left === '',
		'fax_sanitize_callerid('.var_export($cid, true).') = '.var_export($clean, true).'; still contains:'.$left);
}

if (function_exists('fax_sanitize_callerid')) {
	/* Un caller-id normal conserva un valor --callerid utilizable. La lista blanca es
	 * ASCII por diseño (FILTER() compara bytes), así que el acento se pierde mientras
	 * el nombre y el número siguen legibles. */
	check('legitimate callerid stays readable',
		fax_sanitize_callerid('"María Pérez" <+5491123344>') === 'Mara Prez <+5491123344>',
		var_export(fax_sanitize_callerid('"María Pérez" <+5491123344>'), true));
	check('numeric callerid is untouched',
		fax_sanitize_callerid('+54911223344') === '+54911223344');
	check('empty callerid stays empty (fax2mail falls back to a generic subject)',
		fax_sanitize_callerid('') === '');
}

/* El dialplan en sí: la línea System() filtra CALLERID(all) mediante el
 * conjunto permitido compartido en lugar del antiguo STRREPLACE()/REPLACE() solo de comillas.
 * Las agujas se construyen con chr() porque el código PHP generado las entrecomilla
 * y les antepone barras invertidas. */
$src = file_get_contents(__DIR__.'/../../fax/functions.inc.php');
$bs = chr(92); /* barra invertida */
$sq = chr(39); /* comilla simple */
$sys_open = '--callerid '.$bs.$sq.'${FILTER(';
$sys_set = '.fax_callerid_allowed_chars().'.$sq.',${CALLERID(all)})}';
check('one --callerid argument is built', substr_count($src, '--callerid') === 1);
check('the System() line opens a single-quoted FILTER() for callerid',
	strpos($src, $sys_open) !== false, 'needle not found: '.$sys_open);
check('the System() line filters CALLERID(all) with the shared allowed set',
	strpos($src, $sys_set) !== false, 'needle not found: '.$sys_set);
check('the quote-only STRREPLACE()/REPLACE() fallbacks are gone',
	strpos($src, 'STRREPLACE(CALLERID') === false && strpos($src, '${REPLACE(CALLERID') === false);

check('no PHP messages', $php_messages === 0, "$php_messages message(s)");

echo ($failures === 0 ? "ALL PASS\n" : "$failures FAILED\n");
exit($failures === 0 ? 0 : 1);
