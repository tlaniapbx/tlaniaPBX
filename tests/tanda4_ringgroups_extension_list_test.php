<?php
/*
 * Tlania PBX
 * Open Source IP Telephony and Unified Communications
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * ISO 0.1.0-alpha.7, R2-05: «Grupos de extensiones» aceptaba «7103-7104» en una línea de la lista
 * de extensiones y guardaba 71037104 sin avisar (la página quitaba los caracteres inválidos).
 *  - Cada línea debe ser una sola extensión o número, como dice la ayuda del campo: dígitos (y *),
 *    con un # opcional al final. Una línea con otros caracteres se rechaza al guardar, con un aviso
 *    que la nombra, en el navegador (checkGRP, como los demás campos) y en el servidor.
 *  - Una lista válida, una por línea y con un número con # al final, se guarda como antes.
 *  - Con node: la validación de checkGRP() avisa sobre «7103-7104» y acepta la lista válida (SKIP sin node).
 *
 * Uso: php tests/tanda4_ringgroups_extension_list_test.php   (exit 1 ante cualquier FAIL)
 */
error_reporting(-1);
$repo = dirname(__DIR__);
$failures = 0;
function check($name, $ok, $detail = '') {
	global $failures;
	echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
	if (!$ok) {
		$failures++;
	}
}
set_error_handler(function ($errno, $errstr, $errfile, $errline) {
	check('no PHP warnings', false, "$errstr (".basename($errfile).":$errline)");
	return true;
});

define('TLANIAPBX_IS_AUTH', true);
define('DB_FETCHMODE_ASSOC', 2);
function __($s) { return $s; }
function _dgettext($d, $s) { return $s; }
function die_tlaniapbx($m) { throw new RuntimeException($m); }
function checkRange($n) { return true; }
function needreload() {}
class StopPage extends Exception {}
function redirect_standard() { throw new StopPage('redirect'); }
function drawListMenu() { throw new StopPage('render'); }
$sqls = array();
function sql($s, $type = 'query', $mode = null) { global $sqls; $sqls[] = $s; return array(); }
class FakeDB { public function escapeSimple($s) { return addslashes((string)$s); } }
class FakeAstman { public function database_put() { return true; } public function database_deltree() { return true; } }
$db = new FakeDB();
$astman = new FakeAstman();
$amp_conf = array('AMPMGRUSER' => 'admin');
require $repo.'/ringgroups/functions.inc.php';

/* Ejecuta page.ringgroups.php con un POST de edición; devuelve [grplist guardado o null, salida] */
function post_ringgroup($grplist) {
	global $repo, $sqls, $db, $astman, $amp_conf;
	$type = 'setup';
	$display = 'ringgroups';
	$_POST = $_REQUEST = array('action' => 'edtGRP', 'extdisplay' => 'GRP-7600', 'account' => '7600', 'strategy' => 'ringall',
		'grptime' => '20', 'description' => 'ventas', 'grplist' => $grplist);
	$sqls = array();
	$_SESSION = array();
	ob_start();
	try {
		include $repo.'/ringgroups/page.ringgroups.php';
	} catch (StopPage $e) {
	}
	$out = ob_get_clean();
	$stored = null;
	foreach ($sqls as $s) {
		if (preg_match("/^INSERT INTO ringgroups .*? VALUES \('7600', 'ringall', 20, '', '([^']*)'/", $s, $m)) {
			$stored = $m[1];
		}
	}
	return array($stored, $out);
}

/* ---- R2-05: «7103-7104» en una línea ---- */
list($stored, $out) = post_ringgroup("7101\n7103-7104\n");
check('R2-05: a line holding «7103-7104» is not stored (no 71037104)', $stored === null, var_export($stored, true));
check('R2-05: the page explains which line is invalid', strpos($out, '7103-7104') !== false
	&& strpos($out, 'Each line of the extension list must hold a single extension or number') !== false, $out);
list($stored, $out) = post_ringgroup("7103 7104");
check('R2-05: two numbers separated by a space on one line are rejected too', $stored === null, var_export($stored, true));

/* ---- comportamiento previo: lista válida, una por línea, con # al final ---- */
list($stored, $out) = post_ringgroup(" 7101 \r\n7102\n\n2448089#\n7101\n");
check('a valid list (one per line, a number with # suffix, blank and duplicate lines) is stored as before',
	$stored === '7101-7102-2448089#', var_export($stored, true)."\n".$out);
list($stored, $out) = post_ringgroup("7600#\n7101");
check('the group number with # is still stored without the # (previous rule)', $stored === '7600-7101', var_export($stored, true));

/* ---- navegador: checkGRP() avisa como en los demás campos ---- */
$page = file_get_contents($repo.'/ringgroups/page.ringgroups.php');
$js = preg_match('/function checkGRP\(theForm\)\s*\{(.*?)\n\}/s', $page, $m) === 1 ? $m[1] : '';
check('checkGRP() validates each line of the extension list with warnInvalid',
	strpos($js, 'msgInvalidExtLine') !== false && preg_match('/warnInvalid\(theForm\.grplist,\s*msgInvalidExtLine/', $js) === 1);
$po = file_get_contents($repo.'/ringgroups/i18n/es_ES/LC_MESSAGES/ringgroups.po');
check('the new message is translated in the es_ES catalog',
	preg_match('/msgid "Each line of the extension list must hold a single extension or number[^"]*"\nmsgstr "Cada línea[^"]+"/u', $po) === 1);

$node = trim((string)shell_exec('command -v node 2>/dev/null'));
if ($node === '' || $js === '') {
	echo "SKIP: checkGRP() behaviour in JavaScript (node not installed)\n";
} else {
	$re = preg_match('/var grplistLineRe = (\/[^\n]*\/);/', $js, $rm) === 1 ? $rm[1] : 'null';
	$tmpbase = tempnam(sys_get_temp_dir(), 'tanda4_rg_');
	$tmp = $tmpbase.'.js';
	file_put_contents($tmp, 'var re = '.$re.'; var bad = function (t) { return t.split(/\r?\n/).map(function (l) { return l.trim(); })'
		.'.filter(function (l) { return l !== "" && !re.test(l); }); };'
		.'console.log(JSON.stringify([bad("7101\n7103-7104"), bad(" 7101 \r\n7102\n\n2448089#\n*97")]));');
	$res = json_decode((string)shell_exec(escapeshellarg($node).' '.escapeshellarg($tmp).' 2>&1'), true);
	unlink($tmp);
	unlink($tmpbase);
	check('JS: the line rule flags «7103-7104» and accepts the valid list', $res === array(array('7103-7104'), array()), var_export($res, true));
}

echo "\n".($failures ? "$failures failure(s)" : 'all checks passed')."\n";
exit($failures ? 1 : 0);
