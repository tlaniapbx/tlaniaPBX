<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Prueba de regresión del filtro de informes CDR: un cliente podía enviar <campo>_mod =
 * asterisk-regexp y enviar cualquier expresión regular (por ejemplo (a+)+$) al RLIKE de MariaDB
 * sobre toda la tabla CDR, y el conversor de patrones de Asterisk copiaba los
 * caracteres literales sin escapar y no ponía límite a los comodines "." (.+).
 *
 * Ejecuta el bloque real de construcción de filtros de cdr/page.cdr.php (desde "Build the
 * filter part of the WHERE clause" hasta "ORDER BY / sort / group by") con un
 * $_POST simulado y captura el SQL ($where_sql) y los parámetros enlazados
 * ($where_params). Cada expresión regular también se compila con PCRE, la biblioteca de
 * expresiones regulares de MariaDB >= 10.0.5.
 *
 * Uso: php -d error_reporting=-1 framework/tests/cdr_filter_regex_test.php
 * Imprime una línea PASS/FAIL por cada aserción; termina con código 1 si alguna aserción falla.
 */
error_reporting(E_ALL);
$failures = 0;
function check($name, $ok, $detail = '') {
	global $failures;
	echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
	if (!$ok) {
		$failures++;
	}
}
define('TLANIAPBX_IS_AUTH', true);
if (!function_exists('__')) {
	function __($s) { return $s; }
}
$action = '';
require __DIR__.'/../../cdr/functions.inc.php';

$page = file_get_contents(__DIR__.'/../../cdr/page.cdr.php');
$from = strpos($page, '// Construir la parte de filtro de la cláusula WHERE.');
$to = strpos($page, '// ORDER BY / sort / group by');
check('filter block found in page.cdr.php', $from !== false && $to !== false && $to > $from);
$cdr_filter_block = substr($page, $from, $to - $from);

// Ejecuta el bloque de la página para una petición; devuelve array(sql, params, output).
function cdr_filter($post) {
	global $cdr_filter_block;
	$_POST = $post;
	ob_start();
	try {
		eval($cdr_filter_block);
	} catch (Throwable $e) {
		echo 'EXCEPTION: '.$e->getMessage();
		$where_sql = isset($where_sql) ? $where_sql : '';
		$where_params = isset($where_params) ? $where_params : array();
	}
	$out = ob_get_clean();
	return array($where_sql, $where_params, $out);
}

function pcre_ok($re) {
	return @preg_match('/'.$re.'/', '') !== false;
}

// --- Los patrones legítimos de Asterisk se convierten en expresiones regulares ancladas y válidas -----------------
$cases = array(
	'_52XXXXXXXX'  => array('^52'.str_repeat('[0-9]', 8).'$', '5255123456', '525512345'),
	'_1NXXNXXXXXX' => array('^1[2-9][0-9][0-9][2-9][0-9][0-9][0-9][0-9][0-9][0-9]$', '12125551234', '11125551234'),
	'_X.'          => array('^[0-9].+$', '5551234', '5'),
	'_00Z!'        => array('^00[1-9]$', '001', '000'),
);
foreach ($cases as $pattern => $c) {
	list($sql, $params) = cdr_filter(array('cnum' => $pattern));
	list($expected, $match, $nomatch) = $c;
	$op = ($pattern === '_00Z!') ? 'NOT RLIKE' : 'RLIKE';
	check("$pattern: SQL is $op on cnum and src", $sql === " AND ((cnum $op ?) OR (src $op ?))", $sql);
	check("$pattern: regexp is $expected", $params === array($expected, $expected), var_export($params, true));
	check("$pattern: regexp compiles with PCRE", isset($params[0]) && pcre_ok($params[0]));
	check("$pattern: matches $match, not $nomatch", isset($params[0]) && pcre_ok($params[0])
		&& preg_match('/'.$params[0].'/', $match) === 1 && preg_match('/'.$params[0].'/', $nomatch) === 0);
}

list($sql, $params) = cdr_filter(array('dst' => '_2XXN, _562., _.0075'));
check('several patterns: one RLIKE per pattern and column', substr_count($sql, 'RLIKE ?') === 6, $sql);
check('several patterns: each one anchored', array_slice($params, 0, 3) === array('^2[0-9][0-9][2-9]$', '^562.+$', '^.+0075$'), var_export($params, true));

list($sql, $params) = cdr_filter(array('cnum' => '_[1237-9]XX'));
check('[1237-9] list is kept', $params === array('^[1237-9][0-9][0-9]$', '^[1237-9][0-9][0-9]$'), var_export($params, true));

// --- Un cliente no puede elegir RLIKE para texto libre ---------------------------
foreach (array('cnum', 'dst', 'cnam', 'did', 'userfield', 'accountcode') as $field) {
	list($sql, $params) = cdr_filter(array($field => '(a+)+$', $field.'_mod' => 'asterisk-regexp'));
	check("$field: client asterisk-regexp mode with (a+)+\$ is not RLIKE", strpos($sql, 'RLIKE') === false, $sql);
	check("$field: it falls back to a LIKE begins-with search", strpos($sql, "$field LIKE ?") !== false && $params[0] === '(a+)+$%', $sql.' '.var_export($params, true));
}

// --- Los comodines consecutivos se colapsan; demasiados / demasiado largos se rechazan -------
list($sql, $params) = cdr_filter(array('cnum' => '_X......'));
check('consecutive "." collapse into one .+', $params === array('^[0-9].+$', '^[0-9].+$'), var_export($params, true));
list($sql, $params) = cdr_filter(array('cnum' => '_5.!.X'));
check('"." separated by "!" collapse too', isset($params[0]) && $params[0] === '^5.+[0-9]$', var_export($params, true));

$rejected = array(
	'many wildcards'       => '_1.2.3.4',
	'long pattern'         => '_'.str_repeat('X', 41),
	'too many patterns'    => '_'.implode(',_', array_fill(0, 11, '5X')),
	'reversed range'       => '_[9-1]X',
	'negated list'         => '_[^1]X',
	'unterminated list'    => '_[12X',
	'bracket inside a list' => '_[1[2]X',
);
foreach ($rejected as $name => $pattern) {
	list($sql, $params, $out) = cdr_filter(array('cnum' => $pattern, 'cnam' => 'Bob'));
	check("$name ($pattern): no RLIKE", strpos($sql, 'RLIKE') === false, $sql);
	check("$name: the search returns no rows (AND 1=0)", strpos($sql, ' AND 1=0') !== false, $sql);
	check("$name: a message is shown, not a fatal error", strpos($out, '<p class="center title">') !== false && strpos($out, 'EXCEPTION') === false, $out);
}
list($sql, $params) = cdr_filter(array('cnum' => '_1.2.3'));
check('two wildcards are still accepted', $params === array('^1.+2.+3$', '^1.+2.+3$'), var_export($params, true));
list($sql, $params) = cdr_filter(array('cnum' => '_'.str_repeat('X', 40)));
check('a 40 character pattern is still accepted', count($params) === 2 && strpos($sql, ' AND 1=0') === false, $sql);

// --- Los caracteres literales se escapan -----------------------------------------
$literals = array(
	'_+52X.'  => '^\\+52[0-9].+$',
	'_5(2)X'  => '^5\\(2\\)[0-9]$',
	'_5|1X'   => '^5\\|1[0-9]$',
	'_*67X$'  => '^\\*67[0-9]\\$$',
	'_5?{3}'  => '^5\\?\\{3\\}$',
	'_5\\d'   => '^5\\\\d$',
	'_[1-9]{9}' => '^[1-9]\\{9\\}$',
);
foreach ($literals as $pattern => $expected) {
	list($sql, $params) = cdr_filter(array('cnum' => $pattern));
	check("$pattern: literal characters escaped as $expected", isset($params[0]) && $params[0] === $expected, var_export($params, true));
	check("$pattern: regexp compiles with PCRE", isset($params[0]) && pcre_ok($params[0]));
}
list($sql, $params) = cdr_filter(array('cnum' => '_+52X.'));
check('_+52X. matches +525512345', isset($params[0]) && pcre_ok($params[0]) && preg_match('/'.$params[0].'/', '+525512345') === 1);

// --- Los modos LIKE siguen funcionando y escapan % y _ -----------------------------
$like = array(
	array(array('cnum' => '5%_1'), 'cnum LIKE ?', '5\\%\\_1%'),
	array(array('cnam' => 'a_b', 'cnam_mod' => 'contains'), 'cnam LIKE ?', '%a\\_b%'),
	array(array('did' => '1%', 'did_mod' => 'ends_with'), 'did LIKE ?', '%1\\%'),
	array(array('userfield' => 'x_y', 'userfield_mod' => 'exact'), 'userfield = ?', 'x_y'),
	array(array('dst' => '__abc'), 'dst LIKE ?', '\\_abc%'),
	array(array('accountcode' => 'z', 'accountcode_mod' => 'contains', 'accountcode_neg' => 'true'), 'accountcode NOT LIKE ?', '%z%'),
);
foreach ($like as $l) {
	list($post, $frag, $param) = $l;
	list($sql, $params) = cdr_filter($post);
	check("$frag with ".json_encode($post).' binds '.$param, strpos($sql, $frag) !== false && $params[0] === $param, $sql.' '.var_export($params, true));
}
list($sql, $params) = cdr_filter(array('cnum' => '5,6'));
check('several plain numbers still OR together', $params === array('5%', '6%', '5%', '6%'), var_export($params, true));
list($sql, $params) = cdr_filter(array('cnum' => '_', 'dst' => ''));
check('a blank pattern adds no filter', $sql === '' && $params === array(), $sql);

echo $failures ? "FAILED: $failures\n" : "ALL PASS\n";
exit($failures ? 1 : 0);
