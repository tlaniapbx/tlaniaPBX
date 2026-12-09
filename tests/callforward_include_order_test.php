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
 * PBA-053: cada código de desvío debe llegar a su propio contexto.
 *
 * Asterisk recorre los include de from-internal-additional en orden y se queda con el primer contexto
 * que tenga una extensión que coincida. Si app-cf-on (con su patrón _*72.) se incluye antes que
 * app-cf-prompting-on, el *720 cae en el patrón: guarda el desvío al «0» y no pide nada.
 *
 * La prueba genera el dialplan de callforward con los códigos por omisión, simula esa búsqueda
 * para cada código y comprueba que gana el contexto que lo definió.
 *
 * Uso: php tests/callforward_include_order_test.php (sale con 1 si algo falla).
 */

error_reporting(E_ALL);
$failures = 0;
function check($name, $ok, $detail = '') {
	global $failures;
	echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? " -- $detail" : '')."\n";
	if (!$ok) $failures++;
}

$repo = dirname(__DIR__);
define('TLANIAPBX_IS_AUTH', true);
require $repo.'/framework/amp_conf/htdocs/admin/libraries/extensions.class.php';
if (!function_exists('_dgettext')) { function _dgettext($d, $m) { return $m; } }

// Códigos por omisión, en el orden en que callforward/install.php los registra.
$CODES = array(
	'cfon' => '*72', 'cfpon' => '*720', 'cfoff' => '*73', 'cfoff_any' => '*74',
	'cfbon' => '*90', 'cfbpon' => '*900', 'cfboff' => '*91', 'cfboff_any' => '*92',
	'cfuon' => '*52', 'cfupon' => '*520', 'cfuoff' => '*53', 'cf_toggle' => '*740',
);
function featurecodes_getModuleFeatures($m) {
	global $CODES;
	$r = array();
	foreach (array_keys($CODES) as $f) $r[] = array('featurename' => $f, 'description' => $f);
	return $r;
}
class featurecode {
	private $f;
	function __construct($m, $f) { $this->f = $f; }
	function getCodeActive() { global $CODES; return $CODES[$this->f]; }
}

$amp_conf = array('USEDEVSTATE' => true, 'FCBEEPONLY' => false, 'AST_FUNC_DEVICE_STATE' => 'DEVICE_STATE');
function core_devices_list() { return array(); }
$ext = new extensions();
require $repo.'/callforward/functions.inc.php';
callforward_get_config('asterisk');

// Contexto dueño de cada código: el que tiene la extensión exacta.
$owner = array();
foreach ($CODES as $f => $code) {
	foreach ($ext->_exts as $ctx => $exts) {
		// extensions::add() guarda cada extensión con un espacio a cada lado
		if (strpos($ctx, 'app-cf-') === 0 && (isset($exts[$code]) || isset($exts[" $code "]))) $owner[$code] = $ctx;
	}
}

function matches($pattern, $dialed) {
	if ($pattern === $dialed) return true;
	if ($pattern !== '' && $pattern[0] === '_' && substr($pattern, -1) === '.') {
		$prefix = substr($pattern, 1, -1);
		return strlen($dialed) > strlen($prefix) && strpos($dialed, $prefix) === 0;
	}
	return false;
}

$includes = array();
foreach ($ext->_includes['from-internal-additional'] as $inc) $includes[] = $inc['include'];

foreach ($CODES as $f => $code) {
	if (!isset($owner[$code])) { check("$code ($f) has its own extension", false, 'no context defines it'); continue; }
	$winner = null;
	foreach ($includes as $ctx) {
		foreach (array_keys(isset($ext->_exts[$ctx]) ? $ext->_exts[$ctx] : array()) as $pat) {
			if (matches(trim((string)$pat), $code)) { $winner = $ctx; break 2; }
		}
	}
	check("$code ($f) reaches {$owner[$code]}", $winner === $owner[$code], 'reaches '.var_export($winner, true));
}

// La forma *72<número> sigue llegando al desvío sin preguntas.
foreach (array('*72101' => 'app-cf-on', '*90101' => 'app-cf-busy-on', '*52101' => 'app-cf-unavailable-on') as $dial => $want) {
	$winner = null;
	foreach ($includes as $ctx) {
		foreach (array_keys(isset($ext->_exts[$ctx]) ? $ext->_exts[$ctx] : array()) as $pat) {
			if (matches(trim((string)$pat), $dial)) { $winner = $ctx; break 2; }
		}
	}
	check("$dial reaches $want", $winner === $want, 'reaches '.var_export($winner, true));
}

check('every callforward context is included once', count($includes) === count(array_unique($includes)), implode(',', $includes));

echo "tests: fails=$failures\n";
exit($failures ? 1 : 0);
