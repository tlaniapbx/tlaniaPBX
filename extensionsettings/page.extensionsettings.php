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
if (!defined('TLANIAPBX_IS_AUTH')) { die('No direct script access allowed'); }

/*
 * Informe de solo lectura: estado de VmX Locator, Follow-Me y de los servicios de llamada (CW, DND, CF, CFB, CFU)
 * de cada extensión del módulo core, tomado de AstDB.
 */

// Lee cada familia de AstDB una sola vez y la indexa por la ruta sin el prefijo «/FAMILIA/».
$extset_db = array();
foreach (array('AMPUSER', 'CW', 'CF', 'CFB', 'CFU', 'DND') as $extset_family) {
	$extset_db[$extset_family] = array();
	$extset_rows = $astman ? $astman->database_show($extset_family) : array();
	foreach (is_array($extset_rows) ? $extset_rows : array() as $extset_key => $extset_value) {
		$extset_prefix = '/'.$extset_family.'/';
		if (strpos($extset_key, $extset_prefix) === 0) {
			$extset_db[$extset_family][substr($extset_key, strlen($extset_prefix))] = (string) $extset_value;
		}
	}
}

// Devuelve el valor de AstDB o null si no existe.
$extset_get = function ($family, $key) use ($extset_db) {
	return isset($extset_db[$family][$key]) ? $extset_db[$family][$key] : null;
};
$extset_box = function ($on) {
	return $on ? "<i class='fa fa-check-square-o'></i>" : "<i class='fa fa-square-o'></i>";
};
$extset_esc = function ($value) {
	return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
};

$extset_usage = framework_check_extension_usage(true);
$extset_core = (is_array($extset_usage) && isset($extset_usage['core']) && is_array($extset_usage['core']))
	? $extset_usage['core'] : array();

echo "<div class='content'>\n";
if (empty($extdisplay)) {
	echo '<h2>'.__('TlaniaPBX Extension Settings')."</h2>\n";
}

if (empty($extset_core)) {
	echo '<article class="message is-info"><div class="message-body">'.__('There are no extensions yet.')."</div></article>\n</div>\n";
	return;
}
?>
<table id="set_table" class="table is-borderless is-narrow is-striped">
<thead>
<tr>
	<th rowspan="2"><strong><?php echo __('Extension'); ?></strong></th>
	<th colspan="7"><strong><?php echo __('VmX Locator'); ?></strong></th>
	<th colspan="2"><strong><?php echo __('Follow-Me'); ?></strong></th>
	<th colspan="5"><strong><?php echo __('Call status'); ?></strong></th>
</tr>
<tr>
<?php
foreach (array('Status', 'Busy', 'Unavail', 'Operator', 'Press 0', 'Press 1', 'Press 2',
	'FM', 'FM-list', 'CW', 'DND', 'CF', 'CFB', 'CFU') as $extset_head) {
	echo "\t<th><strong>".__($extset_head)."</strong></th>\n";
}
?>
</tr>
</thead>
<tbody>
<?php
foreach ($extset_core as $extset_exten => $extset_info) {
	$extset_exten = (string) $extset_exten;
	$extset_desc = isset($extset_info['description']) ? (string) $extset_info['description'] : '';
	$extset_colon = strpos($extset_desc, ':');
	$extset_name = trim($extset_colon === false ? $extset_desc : substr($extset_desc, $extset_colon + 1));
	if ($extset_name === '') {
		$extset_name = $extset_exten;
	}
	$extset_url = isset($extset_info['edit_url']) ? (string) $extset_info['edit_url'] : '';
	$extset_user = $extset_exten.'/';

	// VmX Locator: existe cuando hay vmx/busy/state.
	$extset_vmx = $extset_get('AMPUSER', $extset_user.'vmx/busy/state');
	$extset_has_vmx = $extset_vmx !== null;
	$extset_press0 = $extset_get('AMPUSER', $extset_user.'vmx/busy/0/ext');
	$extset_operator = $extset_has_vmx && $extset_press0 === null;
	if ($extset_press0 !== null) {
		$extset_press0_cell = $extset_esc($extset_press0);
	} else {
		$extset_press0_cell = $extset_operator ? __('Operator') : '';
	}

	// Follow-Me: activo con ddial DIRECT o EXTENSION; la lista solo se muestra si está activo.
	$extset_ddial = $extset_get('AMPUSER', $extset_user.'followme/ddial');
	$extset_fm = $extset_ddial === 'DIRECT' || $extset_ddial === 'EXTENSION';
	$extset_list = $extset_fm ? str_replace('-', '<br>', $extset_esc($extset_get('AMPUSER', $extset_user.'followme/grplist'))) : '';

	$extset_cells = array(
		$extset_box($extset_has_vmx && $extset_vmx !== 'blocked'),
		$extset_box($extset_get('AMPUSER', $extset_user.'vmx/busy/state') === 'enabled'),
		$extset_box($extset_get('AMPUSER', $extset_user.'vmx/unavail/state') === 'enabled'),
		$extset_box($extset_operator),
		$extset_press0_cell,
		$extset_esc($extset_get('AMPUSER', $extset_user.'vmx/busy/1/ext')),
		$extset_esc($extset_get('AMPUSER', $extset_user.'vmx/busy/2/ext')),
		$extset_box($extset_fm),
		$extset_list,
		$extset_box($extset_get('CW', $extset_exten) === 'ENABLED'),
		$extset_box($extset_get('DND', $extset_exten) === 'YES'),
		$extset_esc($extset_get('CF', $extset_exten)),
		$extset_esc($extset_get('CFB', $extset_exten)),
		$extset_esc($extset_get('CFU', $extset_exten)),
	);

	echo "<tr>\n\t<td><a class='has-tooltip-right' href=\"".$extset_esc($extset_url).'" data-tooltip="'
		.$extset_esc($extset_name).'">'.$extset_esc($extset_exten)."</a></td>\n";
	foreach ($extset_cells as $extset_cell) {
		echo "\t<td>".$extset_cell."</td>\n";
	}
	echo "</tr>\n";
}
?>
</tbody>
</table>
</div>
