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
 * Recorrido alpha.6, formularios y textos del núcleo:
 *  - B-007: activar el buzón de una extensión daba «$(...).buttonset is not a function».
 *  - B-008: BBDD de clientes mostraba entidades HTML y tuteaba en sus avisos; borrar no pedía
 *    confirmación.
 *  - B-009: Inventario creaba un registro vacío al enviar el formulario sin datos.
 *  - B-010 (BBDD de clientes e Inventario): guardar no daba ningún mensaje.
 *  - B-011, B-012, B-013: erratas y textos sin traducir en amp.po y en el formulario de extensiones.
 *  - C-04: Parqueo aceptaba 0 posiciones y avisaba «no puede quedar vacío» con una extensión no numérica.
 *  - C-07: Sígueme descartaba en silencio una entrada no válida, Reinicio de teléfonos no avisaba
 *    sin selección y CID Superfecta quitaba los guiones del nombre del esquema sin avisar.
 *
 * Uso: php tests/core_alpha6_forms_test.php   (exit 1 ante cualquier FAIL)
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
function po_entries($file) {
	$out = array(); $id = null; $str = null; $mode = '';
	$flush = function () use (&$out, &$id, &$str) { if ($id !== null && $id !== '' && $str !== null) $out[$id] = $str; $id = null; $str = null; };
	foreach (file($file, FILE_IGNORE_NEW_LINES) as $line) {
		if (preg_match('/^msgid "(.*)"$/', $line, $m)) { $flush(); $id = stripcslashes($m[1]); $mode = 'id'; }
		elseif (preg_match('/^msgstr "(.*)"$/', $line, $m)) { $str = stripcslashes($m[1]); $mode = 'str'; }
		elseif (preg_match('/^"(.*)"$/', $line, $m)) { if ($mode === 'id') $id .= stripcslashes($m[1]); elseif ($mode === 'str') $str .= stripcslashes($m[1]); }
		else { $mode = ''; }
	}
	$flush();
	return $out;
}
function po($module) {
	global $repo;
	return po_entries($module === 'amp' ? "$repo/framework/amp_conf/htdocs/admin/i18n/es_ES/LC_MESSAGES/amp.po" : "$repo/$module/i18n/es_ES/LC_MESSAGES/$module.po");
}
function translated($po, $id) { return isset($po[$id]) && $po[$id] !== '' && $po[$id] !== $id; }
function src($f) { global $repo; return file_get_contents("$repo/$f"); }
function load_fn($file, $fn) {
	if (preg_match('/^function '.$fn.'\s*\(.*?^\}/sm', src($file), $m) !== 1) {
		check("$fn() exists in $file", false);
		return false;
	}
	eval($m[0]);
	return true;
}

/* ---- B-007 ---- */
$vm = src('voicemail/functions.inc.php');
preg_match_all('/(.{0,40})\.buttonset\(/', $vm, $mm);
$unguarded = array_filter($mm[1], function ($before) { return strpos($before, '$.fn.buttonset') === false; });
check('B-007: voicemail only calls buttonset() when jQuery UI provides it', count($mm[1]) > 0 && !$unguarded, implode(' | ', $unguarded));

/* ---- B-008 ---- */
$cdb = po('customerdb');
foreach (array('Please enter a name for this customer', 'Please enter an address for this customer', 'Pleast enter a city for this customer', 'Please enter a zip for this customer', 'You must choose either a sip or did number for this customer.') as $id) {
	$t = isset($cdb[$id]) ? $cdb[$id] : '';
	check("B-008: customerdb «{$id}» is plain text with «usted»", $t !== '' && strpos($t, '&') === false && !preg_match('/\bintroduce\b/u', $t), $t);
}
check('B-008: «introduzca una dirección»', isset($cdb['Please enter an address for this customer']) && $cdb['Please enter an address for this customer'] === 'Por favor, introduzca una dirección para este cliente');
$cpage = src('customerdb/page.customerdb.php');
check('B-008: «Delete Customer» asks for confirmation', preg_match('/Delete Customer.{0,10}"\)\."<\/a>|onclick=\\\\"return confirm\(/s', $cpage) === 1 && strpos($cpage, 'Are you sure you want to delete this customer?') !== false);
check('B-008: the confirmation is translated', translated($cdb, 'Are you sure you want to delete this customer?'));

/* ---- B-009 / B-010 ---- */
$ipage = src('inventorydb/page.inventorydb.php');
check('B-009: inventorydb defines the addNew_onsubmit() its form calls', preg_match('/function addNew_onsubmit\s*\(/', $ipage) === 1);
check('B-009: inventorydb refuses an empty employee name on the server', preg_match('/trim\(\$empname\)\s*===\s*\'\'/', $ipage) === 1);
check('B-009: the message is translated', translated(po('inventorydb'), 'Please enter the employee name.'));
foreach (array('customerdb/page.customerdb.php' => 'customerdb', 'inventorydb/page.inventorydb.php' => 'inventorydb') as $f => $mod) {
	$p = src($f);
	check("B-010: $mod shows the stored message", strpos($p, 'echo js_display_confirmation_toasts();') !== false);
	foreach (array('add' => 'Item has been added', 'edit' => 'Item has been saved', 'del' => 'Item has been deleted') as $case => $msg) {
		check("B-010: $mod confirms «{$msg}» on $case", preg_match('/case "'.$case.'":(?:(?!case ").)*_dgettext\(\'amp\',\s*\''.$msg.'\'\)/s', $p) === 1);
	}
}

/* ---- B-011 / B-012 / B-013 ---- */
$amp = po('amp');
check('B-011: «enlaces simbólicos»', isset($amp['Symlink Conflict Resolved']) && strpos($amp['Symlink Conflict Resolved'], 'enlaces simbólicos') !== false, $amp['Symlink Conflict Resolved'] ?? '');
check('B-012: «en espera por siempre»', isset($amp['Put caller on hold forever']) && strpos($amp['Put caller on hold forever'], 'en espera') !== false, $amp['Put caller on hold forever'] ?? '');
check('B-012: dtls and sdes have a Spanish label', translated($amp, 'dtls') && translated($amp, 'sdes'));
$core = src('core/functions.inc.php');
check('B-012: the STIR/SHAKEN options use the translating __()', preg_match('/\'value\' => \'(on|off|attest|verify)\', \'text\' => _\(/', $core) === 0);
foreach (array('Crypt key used by this recordings module when accessing the recording files. Change from the default of "moufdsuu3nma0" if desired.', 'The From: field for emails when using the user management email feature.') as $id) {
	check('B-013: Advanced Settings help «'.substr($id, 0, 30).'…» is translated', translated($amp, $id));
}

/* ---- C-04 ---- */
if (load_fn('parking/functions.inc.php', 'parking_lot_input_errors')) {
	$ok = array('parkext' => '70', 'parkpos' => '71', 'numslots' => '8', 'name' => 'Lote');
	check('C-04: a valid lot is accepted (previous behaviour)', parking_lot_input_errors($ok) === array());
	$e = parking_lot_input_errors(array('numslots' => '0') + $ok);
	check('C-04: 0 slots is rejected', count($e) === 1 && strpos($e[0], 'Number of Slots') !== false, json_encode($e));
	$e = parking_lot_input_errors(array('parkext' => 'abc') + $ok);
	check('C-04: a non-numeric extension names the field', count($e) === 1 && strpos($e[0], 'Parking Lot Extension') !== false, json_encode($e));
}
$pp = src('parking/page.parking.php');
check('C-04: the page validates before parking_save()', preg_match('/parking_lot_input_errors\(\$vars\).*?parking_save\(/s', $pp) === 1);
$pjs = src('parking/assets/js/park.js');
check('C-04: the form checks the number of slots', strpos($pjs, 'parkingMsg.numslots') !== false && strpos($pjs, 'parkingMsg.parkext') !== false);
$ppo = po('parking');
foreach (array('Parking Lot Extension must be a number.', 'Parking Lot Starting Position must be a number.', 'Number of Slots must be a whole number of 1 or more.') as $id) {
	check("C-04: parking translates «{$id}»", translated($ppo, $id));
}

/* ---- C-07 ---- */
if (load_fn('findmefollow/functions.inc.php', 'findmefollow_clean_grplist')) {
	list($list, $bad) = findmefollow_clean_grplist("101\n 102 \n(55) 1234-5678\nabc\n101\n200#\n", 'GRP-200');
	check('C-07: valid entries are kept as before (formatting stripped, duplicates and own # removed)', $list === array('101', '102', '5512345678', '200'), json_encode($list));
	check('C-07: the discarded entry is reported', $bad === array('abc'), json_encode($bad));
}
$fpage = src('findmefollow/page.findmefollow.php');
check('C-07: findmefollow tells the user about discarded entries', strpos($fpage, 'findmefollow_clean_grplist(') !== false && strpos($fpage, 'were not valid and were removed') !== false);
check('C-07: findmefollow message translated', translated(po('findmefollow'), 'These entries of the follow-me list were not valid and were removed: %s'));
$rpage = src('restart/page.restart.php');
check('C-07: restart warns when no device is selected', strpos($rpage, 'No phone was selected') !== false);
check('C-07: restart message translated', translated(po('restart'), 'No phone was selected. Select at least one device to restart.'));
$sf = src('superfecta/views/sources.html');
check('C-07: superfecta explains which characters the scheme name accepts', strpos($sf, 'Only letters and numbers are allowed; other characters, such as hyphens or spaces, are removed.') !== false);
check('C-07: superfecta hint translated', translated(po('superfecta'), 'Only letters and numbers are allowed; other characters, such as hyphens or spaces, are removed.'));

exit($failures ? 1 : 0);
