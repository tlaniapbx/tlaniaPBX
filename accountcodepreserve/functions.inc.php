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
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Módulo «Preserve Accountcode»: conserva el accountcode del primer destinatario que lo tenga y lo aplica
 * como CDR(accountcode) en las llamadas salientes que resulten de un desvío (CF, VmX, Follow-Me, etc.).
 */

/**
 * Gancho de retrieve_conf: agrega al plan de marcado las líneas que guardan y aplican el accountcode,
 * y publica en AstDB el accountcode de cada usuario según la configuración de su dispositivo.
 */
function accountcodepreserve_hookGet_config($engine) {
	global $ext, $astman;

	if ($engine !== 'asterisk') {
		return;
	}

	// Destinatario de la llamada: si quien llamó es macro-exten-vm, su ARG2; si no, la extensión del marco anterior.
	$callee = '${IF($["${STACK_PEEK(1,c,1)}"="macro-exten-vm"]?${LOCAL_PEEK(1,ARG2)}:${STACK_PEEK(1,e,1)})}';

	// Guarda (heredable) el accountcode del primer destinatario que lo tenga, justo antes de la etiqueta report2.
	// El nombre CALLEE_ACCOUNCODE, tal cual, es el contrato con el resto del plan de marcado.
	$ext->splice('macro-user-callerid', 's', 'report2', new ext_execif(
		'$["${CALLEE_ACCOUNCODE}" = ""]',
		'Set',
		'__CALLEE_ACCOUNCODE=${DB(AMPUSER/'.$callee.'/accountcode)}'
	));

	// En cada patrón de cada ruta saliente, después de las dos primeras prioridades, aplica el valor conservado.
	$routes = core_routing_list();
	foreach (is_array($routes) ? $routes : array() as $route) {
		$patterns = core_routing_getroutepatternsbyid($route['route_id']);
		foreach (is_array($patterns) ? $patterns : array() as $pattern) {
			$formatted = core_routing_formatpattern($pattern);
			$ext->splice('outrt-'.$route['route_id'], $formatted['dial_pattern'], 2, new ext_execif(
				'$[ "${CALLEE_ACCOUNCODE}" != "" ] ',
				'Set',
				'CDR(accountcode)=${CALLEE_ACCOUNCODE}'
			));
		}
	}

	// Publica AMPUSER/<usuario>/accountcode para cada dispositivo con usuario, no custom y con accountcode.
	$devices = core_devices_list('all', 'full', true);
	foreach (is_array($devices) ? $devices : array() as $device) {
		$user = isset($device['user']) ? (string) $device['user'] : '';
		$tech = isset($device['tech']) ? strtolower((string) $device['tech']) : '';
		if ($user === '' || $user === 'none' || $tech === 'custom') {
			continue;
		}
		$props = core_devices_get($device['id']);
		$code = (is_array($props) && isset($props['accountcode'])) ? trim((string) $props['accountcode']) : '';
		if ($code !== '') {
			$astman->database_put('AMPUSER', $user.'/accountcode', $code);
		}
	}
}
