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
 * DAHDI-05 (prueba DAHDI/FXO, VM 205): la primera troncal que se creaba quedaba atada a la ruta de
 * fábrica 9_outside (patrón 9 + «.»), así que cualquier número marcado con 9 por delante salía por esa
 * troncal aunque el administrador nunca la hubiera puesto en la ruta. Causa: newinstall.sql sembraba
 * outbound_route_trunks (ruta 1, troncal 1) para la troncal DAHDI/g0 que traía la base inicial; esa
 * troncal se quitó del volcado (commit 533c5e54) pero la fila de la ruta se quedó apuntando a un id
 * que no existe, y core_trunks_add() le da ese id 1 a la primera troncal nueva.
 *
 * La prueba lee el volcado real: ninguna fila de outbound_route_trunks puede apuntar a una troncal que
 * el volcado no crea. También comprueba que la ruta 9_outside, su patrón y su secuencia siguen ahí.
 *
 * Uso: php tests/dahdi05_route_seed_test.php   (exit 1 ante cualquier FAIL)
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

$sql = file_get_contents(dirname(__DIR__).'/framework/SQL/newinstall.sql');
function seeded_rows($sql, $table) {
	preg_match_all('/^INSERT INTO `'.preg_quote($table, '/').'` VALUES\s*\((.*)\);\s*$/m', $sql, $m);
	$rows = array();
	foreach ($m[1] as $values) {
		$rows[] = str_getcsv($values, ',', '"', '\\');
	}
	return $rows;
}

$trunk_ids = array();
foreach (seeded_rows($sql, 'trunks') as $row) {
	$trunk_ids[] = $row[0];
}
$dangling = array();
foreach (seeded_rows($sql, 'outbound_route_trunks') as $row) {
	if (!in_array($row[1], $trunk_ids, true)) {
		$dangling[] = 'route '.$row[0].' -> trunk '.$row[1];
	}
}
check('no seeded route is bound to a trunk the dump does not create', $dangling === array(), implode('; ', $dangling));

// Lo que no cambia: la ruta de fábrica sigue sembrada con su patrón y su posición.
$routes = seeded_rows($sql, 'outbound_routes');
check('the factory route 9_outside is still seeded as route 1', count($routes) === 1 && $routes[0][0] === '1' && $routes[0][1] === '9_outside',
	json_encode($routes));
check('route 1 keeps its dial pattern 9 + .', seeded_rows($sql, 'outbound_route_patterns') === array(array('1', '9', '.', '', '')));
check('route 1 keeps its position in outbound_route_sequence', seeded_rows($sql, 'outbound_route_sequence') === array(array('1', '0')));
check('the outbound_route_trunks table is still created', strpos($sql, 'CREATE TABLE `outbound_route_trunks`') !== false);

exit($failures ? 1 : 0);
