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
 * Recorrido alpha.6, C-05: Rutas salientes guardaba una ruta con solo el nombre, sin patrón de
 * marcado ni troncal; llegaba a la base de datos y a extensions_additional.conf.
 *
 * Ahora page.routing.php valida con core_routing_input_errors() antes de agregar, copiar o editar
 * una ruta: exige al menos un patrón y una troncal, y si falta algo no guarda y muestra el motivo
 * en español. La prueba ejecuta la función real y revisa que la página y el formulario la usen.
 * También comprueba que lo que antes se guardaba (patrón y troncal, o patrones importados de un
 * CSV) se sigue guardando, y que core_routing_addbyid(), que usan otros caminos de alta, no cambia.
 *
 * Uso: php tests/core_alpha6_routing_validation_test.php   (exit 1 ante cualquier FAIL)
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
function __($s) { return $s; }

$core = file_get_contents("$repo/core/functions.inc.php");
$page = file_get_contents("$repo/core/page.routing.php");
$has_fn = preg_match('/^function core_routing_input_errors\s*\(.*?^\}/sm', $core, $m) === 1;
check('core_routing_input_errors() exists in core/functions.inc.php', $has_fn);
if ($has_fn) {
	eval($m[0]);
	$pattern = array(array('prepend_digits' => '', 'match_pattern_prefix' => '9', 'match_pattern_pass' => 'NXXXXXX', 'match_cid' => ''));
	$csv = array(array('prepend_digits' => '', 'match_pattern_prefix' => '', 'match_pattern_pass' => '55XXXXXXXX', 'match_cid' => ''));
	$e = core_routing_input_errors(array(), array());
	check('a route with only a name gets two errors (pattern and trunk)', count($e) === 2, json_encode($e));
	$e = core_routing_input_errors($pattern, array());
	check('a pattern without a trunk is rejected', count($e) === 1 && stripos($e[0], 'trunk') !== false, json_encode($e));
	$e = core_routing_input_errors(array(), array('1'));
	check('a trunk without a pattern is rejected', count($e) === 1 && stripos($e[0], 'pattern') !== false, json_encode($e));
	check('previous behaviour: a pattern and a trunk are accepted', core_routing_input_errors($pattern, array('1', '3')) === array());
	check('previous behaviour: patterns imported from a CSV and a trunk are accepted', core_routing_input_errors($csv, array('2')) === array());
}

/* La página valida antes de guardar en las tres acciones que guardan la ruta. */
$switch = substr($page, strpos($page, 'switch ($action)'));
foreach (array('addroute' => 'core_routing_addbyid', 'editroute' => 'core_routing_editbyid') as $case => $save) {
	$ok = preg_match('/case "'.$case.'":(.*?)'.$save.'\(/s', $switch, $mm) === 1;
	check("page.routing.php validates before $save ($case)", $ok && strpos($mm[1], 'core_routing_input_errors(') !== false && strpos($mm[1], 'break;') !== false);
}
check('copyroute still falls through to addroute', preg_match('/case "copyroute":[^}]*?\$route_seq\+\+;\s*(\/\/[^\n]*\n\s*)*case "addroute":/s', $switch) === 1);
check('the page shows the errors when the route is not saved', preg_match('/if \(!empty\(\$route_errors\)\)/', $page) === 1);
check('the form checks that a trunk is selected', strpos($page, "select[name^='trunkpriority']") !== false);
check('core_routing_addbyid() is not changed by the page validation', preg_match('/^function core_routing_addbyid\s*\(.*?^\}/sm', $core, $mm) === 1 && strpos($mm[0], 'core_routing_input_errors') === false);

/* Mensajes en español. */
$po = file_get_contents("$repo/framework/amp_conf/htdocs/admin/i18n/es_ES/LC_MESSAGES/amp.po");
foreach (array('The route was not saved:', 'Add at least one dial pattern to the route.', 'Select at least one trunk for the route.') as $id) {
	check("amp.po translates «{$id}»", preg_match('/^msgid "'.preg_quote($id, '/').'"\nmsgstr "[^"]+"/m', $po) === 1);
}

exit($failures ? 1 : 0);
