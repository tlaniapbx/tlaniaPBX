<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * PBA-002: sin extensiones, la página Configuración de extensiones solo mostraba el título (la tabla se armaba dentro
 * del bucle de extensiones del módulo core). Ahora muestra un aviso traducido. Con extensiones, la tabla sigue igual.
 * Cada caso corre en su propio proceso hijo (la página define funciones).
 *
 * Usage: php tests/extensionsettings_empty_test.php   (exit 1 on any FAIL)
 */
$fails = 0;
function check($name, $ok, $detail = '') { global $fails; echo ($ok ? 'PASS' : 'FAIL').": $name".($ok || $detail === '' ? '' : " -- $detail")."\n"; if (!$ok) $fails++; }

$root = dirname(__DIR__);
$msgid = 'There are no extensions yet.';
$case = isset($argv[1]) ? $argv[1] : null;

if ($case === null) {
	foreach (array('empty', 'one') as $c) {
		$out = shell_exec(escapeshellarg(PHP_BINARY).' -d error_reporting=-1 -d display_errors=1 '.escapeshellarg(__FILE__).' '.$c.' 2>&1');
		echo $out;
		$fails += preg_match_all('/^FAIL: /m', $out);
		check("$c: child finished", strpos($out, "CASE DONE\n") !== false, substr($out, -300));
	}
	// el aviso está en el catálogo es_ES y el catálogo compila
	$po = "$root/extensionsettings/i18n/es_ES/LC_MESSAGES/extensionsettings.po";
	$cat = file_get_contents($po);
	check('es_ES catalog translates the empty-state message',
		preg_match('/^msgid "'.preg_quote($msgid, '/').'"\nmsgstr "([^"]+)"/m', $cat, $m) === 1, '');
	$tmp = tempnam(sys_get_temp_dir(), 'mo');
	exec('msgfmt -c -o '.escapeshellarg($tmp).' '.escapeshellarg($po).' 2>&1', $o, $rc);
	@unlink($tmp);
	check('es_ES catalog compiles with msgfmt -c', $rc === 0, implode("\n", $o));
	echo $fails === 0 ? "RESULT: all passed\n" : "RESULT: $fails failed\n";
	exit($fails === 0 ? 0 : 1);
}

define('TLANIAPBX_IS_AUTH', true);
function __($s) { return $s; }
class modgettext { static function _($s, $d = null) { return $s; } }
class StubAstman { function database_show($f) { return array(); } }
function framework_check_extension_usage($a) {
	global $extensions;
	return $extensions;
}
$extensions = $case === 'one'
	? array('core' => array('2001' => array('description' => 'User Extension: A', 'edit_url' => 'config.php?display=extensions&extdisplay=2001')))
	: array();
$active_modules = array('core' => array('rawname' => 'core', 'name' => 'Core'));
$_REQUEST = array();
$extdisplay = '';
$quietmode = false;
$astman = new StubAstman();
ob_start();
include $root.'/extensionsettings/page.extensionsettings.php';
$out = ob_get_clean();
$notices = preg_match('/(Warning|Notice|Deprecated|Fatal error)/', $out);
if ($case === 'empty') {
	check('empty: the page shows the empty-state message', strpos($out, $msgid) !== false, substr($out, 0, 300));
	check('empty: no PHP warnings', !$notices, substr($out, 0, 300));
} else {
	check('one: the table with its headers is still drawn', strpos($out, '<table id="set_table"') !== false && strpos($out, '<strong>Extension</strong>') !== false);
	check('one: row for 2001 rendered', strpos($out, '>2001</a>') !== false);
	check('one: no empty-state message', strpos($out, $msgid) === false);
	check('one: no PHP warnings', !$notices, substr($out, 0, 300));
}
echo "CASE DONE\n";
