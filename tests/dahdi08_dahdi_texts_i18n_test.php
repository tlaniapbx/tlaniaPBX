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
 * DAHDI-08 (prueba DAHDI/FXO, VM 205): textos de la configuración DAHDI que la interfaz en español
 * mostraba en inglés o mal traducidos:
 *  - el título «Do you want to save the changes?» de las ventanas «Modificar» (assets/js/main.js, fijo en
 *    el JavaScript); ahora lo escribe page.dahdi.php con __() y main.js lo lee de ipbx.msg;
 *  - «Análogo FXO Ports» (views/dahdi_analog_settings.php traducía «Analog %s» y dejaba « Ports» fijo);
 *    ahora usa el msgid completo «Analog %s Ports»;
 *  - «Canales 3 Análogos» para «Analog Channel %s» en la lista de la troncal; ahora «Canal analógico 3»;
 *  - el enlace «Edit» de la tabla de hardware digital, fijo en la vista.
 *
 * Uso: php tests/dahdi08_dahdi_texts_i18n_test.php   (exit 1 ante cualquier FAIL)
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
// __() de prueba: marca lo que pasa por el catálogo
function __($s) { return "[$s]"; }

/* msgid => msgstr de un .po/.pot (entradas en singular) */
function po_entries($file) {
	$out = array(); $cur = null; $id = null; $str = '';
	$flush = function () use (&$out, &$id, &$str) {
		if ($id !== null && $id !== '') $out[$id] = $str;
		$id = null; $str = '';
	};
	foreach (file($file) as $l) {
		$l = trim($l);
		if ($l === '' || $l[0] === '#') continue;
		if (preg_match('/^msgid\s+"(.*)"$/', $l, $m)) { $flush(); $cur = 'id'; $id = stripcslashes($m[1]); }
		elseif (preg_match('/^msgstr\s+"(.*)"$/', $l, $m)) { $cur = 'str'; $str = stripcslashes($m[1]); }
		elseif ($l[0] === '"' && $cur === 'id') $id .= stripcslashes(substr($l, 1, -1));
		elseif ($l[0] === '"' && $cur === 'str') $str .= stripcslashes(substr($l, 1, -1));
	}
	$flush();
	return $out;
}

$root = dirname(__DIR__).'/dahdiconfig';
$es = po_entries("$root/i18n/es_ES/LC_MESSAGES/dahdiconfig.po");
$pot = po_entries("$root/i18n/dahdiconfig.pot");

// 1. título de la ventana «Modificar»
$js = file_get_contents("$root/assets/js/main.js");
$page = file_get_contents("$root/page.dahdi.php");
check('main.js has no hard-coded English save title', strpos($js, 'Do you want to save the changes?') === false);
check('main.js takes the save title from ipbx.msg.framework.dahdisavechanges',
	substr_count($js, 'title: ipbx.msg.framework.dahdisavechanges,') === 3);
check('page.dahdi.php sets the save title through __()',
	strpos($page, "ipbx.msg.framework.dahdisavechanges = <?php echo json_encode(__('Do you want to save the changes?'))?>;") !== false);
$id = 'Do you want to save the changes?';
check('pot has the save title', array_key_exists($id, $pot));
check('es_ES translates the save title', ($es[$id] ?? '') === '¿Desea guardar los cambios?', $es[$id] ?? '(none)');

// 2. encabezado de la ventana de puertos analógicos
$dahdi_cards = new class {
	public function get_fxo_ports() { return array(1); }
	public function get_fxs_ports() { return array(); }
	public function get_ls_ports() { return array(); }
	public function get_port($p) { return array('group' => '0', 'context' => 'from-analog', 'signalling' => 'ks'); }
};
$analog_type = 'fxo';
ob_start();
include "$root/views/dahdi_analog_settings.php";
$html = ob_get_clean();
check('the analog ports header is one translated text', strpos($html, '<h2>[Analog FXO Ports]</h2>') !== false,
	preg_match('/<h2>.*?<\/h2>/', $html, $h) ? $h[0] : '');
check('es_ES: Analog %s Ports reads «Puertos %s analógicos»', ($es['Analog %s Ports'] ?? '') === 'Puertos %s analógicos', $es['Analog %s Ports'] ?? '');

// 3. canal analógico en la lista de la troncal
check('es_ES: Analog Channel %s reads «Canal analógico %s»', ($es['Analog Channel %s'] ?? '') === 'Canal analógico %s', $es['Analog Channel %s'] ?? '');

// 4. enlace «Edit» de la tabla digital
$dahdi_cards = new class {
	public function get_spans() {
		return array(1 => array('name' => 'TE121/0', 'devicetype' => 'TE121', 'manufacturer' => 'Digium', 'description' => 'T1/E1',
			'dsid' => '1', 'alarms' => 'OK', 'framing' => 'CCS', 'coding' => 'HDB3', 'totchans' => 31, 'reserved_ch' => 16, 'signalling' => 'pri_cpe'));
	}
};
ob_start();
include "$root/views/dahdi_digital_hardware.php";
$html = ob_get_clean();
check('the digital Edit link goes through __()', strpos($html, '>[Edit]</a>') !== false && strpos($html, '>Edit</a>') === false);
check('es_ES translates Edit', ($es['Edit'] ?? '') !== '');

// el catálogo compila
$msgfmt = trim((string)shell_exec('command -v msgfmt 2>/dev/null'));
if ($msgfmt === '') {
	echo "SKIP: msgfmt -c (gettext not installed)\n";
} else {
	$mo = tempnam(sys_get_temp_dir(), 'mo');
	exec(escapeshellarg($msgfmt).' -c -o '.escapeshellarg($mo).' '.escapeshellarg("$root/i18n/es_ES/LC_MESSAGES/dahdiconfig.po").' 2>&1', $out, $rc);
	@unlink($mo);
	check('msgfmt -c es_ES/dahdiconfig.po', $rc === 0, implode("\n", $out));
}

exit($failures ? 1 : 0);
