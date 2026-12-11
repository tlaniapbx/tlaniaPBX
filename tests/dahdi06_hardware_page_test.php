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
 * DAHDI-06 y DAHDI-09 (prueba DAHDI/FXO, VM 205), pantalla «Config Hardware DAHDi»:
 *  - En la ventana que pregunta si se habilitan las escrituras, el botón con el foco era «Habilitar»: un
 *    Enter reemplazaba chan_dahdi.conf, system.conf y modprobe.d/dahdi.conf de fábrica. El foco va ahora a
 *    «Deshabilitar», que deja la configuración como está.
 *  - La caja «Hardware digital» se mostraba siempre, vacía y con el encabezado cortado, en un equipo que
 *    solo tiene tarjetas analógicas. Ahora solo aparece cuando hay al menos un span digital.
 *
 * Uso: php tests/dahdi06_hardware_page_test.php   (exit 1 ante cualquier FAIL)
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

$root = dirname(__DIR__).'/dahdiconfig';
$page = file_get_contents("$root/page.dahdi.php");
$ok = preg_match('/Swal\.fire\(\{\s*title: \'<\?php echo __\("Do you want to enable configuration writes\?"\)\?>\'.*?\}\)\.then/s', $page, $m) === 1;
check('the configuration writes dialog is found', $ok);
$dialog = $ok ? $m[0] : '';
check('the writes dialog focuses Disable (focusDeny: true)', preg_match('/\bfocusDeny:\s*true\b/', $dialog) === 1);
check('the writes dialog does not focus Enable', preg_match('/\bfocusConfirm:\s*true\b/', $dialog) === 0);
check('the writes dialog still offers Enable and Disable',
	strpos($dialog, "confirmButtonText: '<?php echo _dgettext('amp','Enable')?>'") !== false
	&& strpos($dialog, "denyButtonText: '<?php echo _dgettext('amp','Disable')?>'") !== false);
check('Enable still sends mode=enable and Disable mode=disable',
	strpos($page, "if (result.isConfirmed) {\n    $.getJSON(\"config.php?quietmode=1&handler=file&module=dahdiconfig&file=ajax.html.php\",{mode: 'enable', type: 'write'}") !== false
	&& strpos($page, "} else if (result.isDenied) {\n    $.getJSON(\"config.php?quietmode=1&handler=file&module=dahdiconfig&file=ajax.html.php\",{mode: 'disable', type: 'write'}") !== false);

class FakeCards {
	public $spans = array();
	public function get_spans() { return $this->spans; }
}
function render($spans) {
	$dahdi_cards = new FakeCards();
	$dahdi_cards->spans = $spans;
	ob_start();
	include dirname(__DIR__).'/dahdiconfig/views/dahdi_digital_hardware.php';
	return ob_get_clean();
}
$html = render(array());
check('without digital spans the Digital Hardware box is not shown', trim($html) === '', substr($html, 0, 120));

// Lo que no cambia: con un span digital la caja y su fila siguen ahí.
$html = render(array(1 => array('name' => 'TE121/0', 'devicetype' => 'Digium TE121', 'manufacturer' => 'Digium',
	'description' => 'T1/E1 Card', 'dsid' => '1', 'alarms' => 'OK', 'framing' => 'CCS', 'coding' => 'HDB3',
	'totchans' => 31, 'reserved_ch' => 16, 'signalling' => 'pri_cpe')));
check('with a digital span the box is shown', strpos($html, 'Digital Hardware') !== false && strpos($html, 'id="digital_cards_table"') !== false);
check('with a digital span its row is listed', strpos($html, 'Digium - T1/E1 Card [1]') !== false);

exit($failures ? 1 : 0);
