<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * PBA-005 (QA beta.1): se reportó que la edición de los controles de flujo de índice 0 y 1 no tenía botón Eliminar.
 * Esta prueba dibuja la página real (daynight/page.daynight.php) con el ayudante real form_action_bar() y el menú
 * lateral real drawListMenu(), y comprueba lo que recibe el navegador:
 *  - al abrir los índices 0 y 1 desde el panel lateral (extdisplay=0 / 1, sin action) sale «Edit…» y el botón Delete;
 *  - la página de alta (sin extdisplay) sigue mostrando Reset y no Delete;
 *  - los enlaces del panel lateral llevan extdisplay=0 y extdisplay=1.
 *
 * Uso: php tests/daynight_page_delete_test.php   (exit 1 ante cualquier FAIL)
 */
$fails = 0;
function check($name, $ok, $detail = '') { global $fails; echo ($ok ? 'PASS' : 'FAIL').": $name".($ok || $detail === '' ? '' : " -- $detail")."\n"; if (!$ok) $fails++; }

$root = dirname(__DIR__);
$case = isset($argv[1]) ? $argv[1] : null;

if ($case === null) {
	$cases = array('0' => 'extdisplay=0', '1' => 'extdisplay=1', 'new' => '');
	foreach ($cases as $label => $query) {
		$html = shell_exec(escapeshellarg(PHP_BINARY).' -d display_errors=1 -d error_reporting=-1 '
			.escapeshellarg(__FILE__).' '.escapeshellarg('q='.$query).' 2>&1');
		$html = (string)$html;
		$noProblems = !preg_match('/(Warning|Notice|Deprecated|Fatal error|Uncaught)\b.*:/', $html);
		check("page renders without PHP problems ($label)", $noProblems, substr($html, 0, 300));
		if ($label === 'new') {
			check('new item: Add heading', strpos($html, '<h2>Add Call Flow Toggle Control</h2>') !== false);
			check('new item: Reset button and no Delete button', strpos($html, "name='reset'") !== false && strpos($html, "name='delete'") === false);
			check('side menu links open index 0 and 1', strpos($html, 'extdisplay=0"') !== false && strpos($html, 'extdisplay=1"') !== false);
		} else {
			check("index $label: Edit heading", strpos($html, '<h2>Edit Call Flow Toggle Control: qa-'.$label.'</h2>') !== false);
			check("index $label: Delete button and no Reset button", strpos($html, "name='delete'") !== false && strpos($html, "name='reset'") === false);
			check("index $label: read-only index field with value $label", strpos($html, 'name="extdisplay" value="'.$label.'"') !== false);
		}
	}
	echo $fails === 0 ? "RESULT: all passed\n" : "RESULT: $fails failed\n";
	exit($fails === 0 ? 0 : 1);
}

/* ---- hijo: dibuja la página con stubs de base de datos y de featurecode ---- */
parse_str(substr($case, 2), $_GET);
$_REQUEST = $_GET;
$_POST = array();
define('TLANIAPBX_IS_AUTH', true);
function __($s) { return $s; }
function _dgettext($d, $s) { return $s; }
class featurecode { function __construct($m, $f) {} function getCode() { return '*28'; } function getCodeActive() { return '*28'; } }
class StubDB { function escapeSimple($s) { return $s; } }
$db = new StubDB();
function daynight_list() { return array(array('ext' => '0', 'dest' => 'qa-0'), array('ext' => '1', 'dest' => 'qa-1')); }
function daynight_get_obj($e) { return ($e === '' || $e === null) ? array() : array('state' => 'DAY', 'fc_description' => 'qa-'.$e, 'day' => '', 'night' => ''); }
function daynight_get_avail() { return array(2, 3); }
function daynight_getdest($e) { return array(); }
function daynight_list_timecondition($e) { return array(); }
function framework_display_destination_usage($d) { return array(); }
function drawselects($dest, $i) { return ''; }
function js_display_confirmation_toasts() { return ''; }
foreach (array(
	'/framework/amp_conf/htdocs/admin/functions.inc.php' => 'drawListMenu',
	'/framework/amp_conf/htdocs/admin/helpers/tlaniapbx_helpers.php' => 'form_action_bar',
	'/daynight/functions.inc.php' => 'daynight_actionbar_key',
) as $file => $fn) {
	if (preg_match('/function '.$fn.'\s*\(.*?\n\}/s', file_get_contents($root.$file), $m) !== 1) {
		echo "Fatal error: $fn not found in $file\n";
		exit(1);
	}
	eval($m[0]);
}
$type = 'setup';
$display = 'daynight';
include $root.'/daynight/page.daynight.php';
