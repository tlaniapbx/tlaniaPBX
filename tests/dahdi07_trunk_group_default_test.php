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
 * DAHDI-07 (prueba DAHDI/FXO, VM 205): en «Añadir línea troncal DAHDI», la lista «Líneas DAHDI» traía
 * seleccionado «Grupo 0 Round Robin Ascendente» (r0), aunque el módulo genera el grupo 0 y el manual pide
 * «Grupo 0 Ascendente» (g0). La lista no marca ninguna opción en una troncal nueva, así que el navegador
 * toma la primera, y _dahdiconfig_gsort() ordenaba las cuatro variantes de un mismo grupo en orden
 * inverso de cadena (r0, g0, R0, G0).
 *
 * La prueba ejecuta las funciones reales del módulo con una tarjeta falsa de cuatro puertos FXO en el
 * grupo 0: en una troncal nueva la primera opción es g0; en una troncal existente sigue marcada la que
 * tiene guardada; y los grupos siguen ordenados por número.
 *
 * Uso: php tests/dahdi07_trunk_group_default_test.php   (exit 1 ante cualquier FAIL)
 */
error_reporting(-1);
$failures = 0;
function check($name, $ok, $detail = '') {
	global $failures;
	echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
	if (!$ok) {
		$failures++;
	}
}
function __($s) { return $s; }
function snippet($src, $start) {
	$a = strpos($src, $start);
	$b = $a === false ? false : strpos($src, "\n}\n", $a);
	return $b === false ? null : substr($src, $a, $b - $a + 3);
}

class dahdi_cards {
	public static $groups = array(1 => 0, 2 => 0, 3 => 0, 4 => 0);
	public function get_fxo_ports() { return array_keys(self::$groups); }
	public function get_port($p) { return array('port' => $p, 'group' => self::$groups[$p]); }
	public function get_spans() { return array(); }
}
$GLOBALS['trunks'] = array();
function core_trunks_listbyid() { return $GLOBALS['trunks']; }
$amp_conf = array('DAHDISHOWDIGITALCHANS' => false);

$src = file_get_contents(dirname(__DIR__).'/dahdiconfig/functions.inc.php');
foreach (array('function _dahdiconfig_gsort(', 'function dahdiconfig_get_unused_trunk_options(', 'function dahdiconfig_hook_core(') as $fn) {
	$code = snippet($src, $fn);
	check("found $fn", $code !== null);
	eval($code);
}

$opts = dahdiconfig_get_unused_trunk_options('');
$keys = array_keys($opts);
check('new trunk: the first option is group 0 ascending (g0)', $keys[0] === 'g0', implode(',', $keys));
check('new trunk: no option is preselected', count(array_filter($opts, function ($o) { return $o['selected']; })) === 0);
check('the four variants of group 0 and the four channels are offered',
	count(array_intersect(array('g0', 'G0', 'r0', 'R0', '1', '2', '3', '4'), array_map('strval', $keys))) === 8, implode(',', $keys));

$_REQUEST = array('display_dahdi_select' => 'true', 'dahdi_current_channel' => '');
$html = dahdiconfig_hook_core('', 'trunks');
preg_match_all("/<option value='([^']*)'/", $html, $m);
check('the trunk form lists g0 first', isset($m[1][0]) && $m[1][0] === 'g0', implode(',', $m[1]));

// Lo que no cambia: una troncal existente conserva su selección guardada.
$_REQUEST['dahdi_current_channel'] = 'r0';
$html = dahdiconfig_hook_core('', 'trunks');
check('an existing r0 trunk keeps r0 selected', strpos($html, "<option value='r0' SELECTED>") !== false);
$opts = dahdiconfig_get_unused_trunk_options('r0');
check('an existing r0 trunk: r0 is the only selected option',
	array_keys(array_filter($opts, function ($o) { return $o['selected']; })) === array('r0'));

// Lo que no cambia: los grupos se ordenan por número y un grupo usado por otra troncal no se ofrece.
dahdi_cards::$groups = array(1 => 2, 2 => 10, 3 => 1, 4 => 1);
$keys = array_keys(dahdiconfig_get_unused_trunk_options(''));
$g = array_values(array_filter($keys, function ($k) { return is_string($k) && $k[0] === 'g'; }));
check('groups are ordered by number (g1, g2, g10)', $g === array('g1', 'g2', 'g10'), implode(',', $keys));
check('within a group, ascending comes first', array_search('g1', $keys) < array_search('G1', $keys)
	&& array_search('g1', $keys) < array_search('r1', $keys) && array_search('r1', $keys) < array_search('R1', $keys), implode(',', $keys));
$GLOBALS['trunks'] = array(array('tech' => 'dahdi', 'channelid' => 'g1'));
$keys = array_keys(dahdiconfig_get_unused_trunk_options(''));
check('a group already used by another trunk is not offered', !in_array('g1', $keys, true), implode(',', $keys));

exit($failures ? 1 : 0);
