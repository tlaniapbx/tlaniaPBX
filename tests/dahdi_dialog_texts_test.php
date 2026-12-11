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
 * Validación beta.1, pantallas DAHDI (fallas D-03, D-04 y D-05):
 *  - D-03: la ventana «Configuración Sangoma» mostraba sus textos en inglés porque modules/sangoma.module
 *    usaba _() (dominio amp) en vez de __() (catálogo del módulo), y page.dahdi.php le ponía el título
 *    fijo «Global Settings» a las ventanas de los módulos de tarjeta;
 *  - D-04: las ventanas «Modificar» (assets/js/main.js) se titulaban «¿Desea guardar los cambios?» en vez
 *    del título de la ventana de edición, y es_ES traducía «Kewl Start» con comillas literales;
 *  - D-05: en la troncal DAHDI, dahdiconfig_hook_core() escribía un <input type="hidden" id="dahdi_trunks">
 *    además del <select id="dahdi_trunks">: dos elementos con el mismo id.
 *
 * Uso: php tests/dahdi_dialog_texts_test.php   (exit 1 ante cualquier FAIL)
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
// __() de prueba: marca lo que pasa por el catálogo del módulo
function __($s) { return "[$s]"; }
function snippet($src, $start) {
	$a = strpos($src, $start);
	$b = $a === false ? false : strpos($src, "\n}\n", $a);
	return $b === false ? null : substr($src, $a, $b - $a + 3);
}
/* msgid => msgstr de un .po (entradas en singular) */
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
$page = file_get_contents("$root/page.dahdi.php");
$js = file_get_contents("$root/assets/js/main.js");

// D-03: textos de la ventana Sangoma por el catálogo del módulo
function sql($q, $mode) { return false; }
require "$root/modules/sangoma.module";
$sangoma = new dahdi_sangoma();
$out = $sangoma->settings();
check('sangoma: the title goes through __()', $out['title'] === '[Sangoma Settings]', $out['title']);
foreach (array('[This edits all settings in /etc/wanpipe/global.conf]', '>[Run Wanpipe In DAHDI/DIGIUM Mode]<', '>[T1/Mode]<', '>[No]<', '>[Yes]<') as $t) {
	check("sangoma: $t goes through __()", strpos($out['html'], $t) !== false);
}
foreach (array('Sangoma Settings', 'This edits all settings in %s', 'Run Wanpipe In DAHDI/DIGIUM Mode', 'T1/Mode', 'No', 'Yes') as $id) {
	check("es_ES translates «{$id}»", ($es[$id] ?? '') !== '', $es[$id] ?? '(none)');
}
check('the card module dialogs take their own title, not «Global Settings»',
	strpos($page, '<p class="modal-card-title" style="margin-bottom:0;"><?php echo __($out[\'title\'])?></p>') !== false);
// Lo que no cambia: la ventana de configuración global conserva su título.
check('the global settings dialog keeps «Global Settings»',
	strpos(file_get_contents("$root/views/dahdi_global_settings.php"), "<?php echo __('Global Settings')?>") !== false);

// D-04: título de las ventanas «Modificar» y etiqueta Kewl Start
check('main.js no longer titles the Edit dialogs «Do you want to save the changes?»',
	strpos($js, 'dahdisavechanges') === false && strpos($js, 'Do you want to save the changes?') === false);
check('the FXO dialog takes the title of #analog-settings-fxo', strpos($js, "title: $('#analog-settings-fxo').attr('title'),") !== false);
check('the FXS dialog takes the title of #analog-settings-fxs', strpos($js, "title: $('#analog-settings-fxs').attr('title'),") !== false);
check('the span dialog takes the title of its settings div', strpos($js, "title: $('#'+type+'-settings-'+id).attr('title'),") !== false);
check('page.dahdi.php gives the FXO dialog a translated title', strpos($page, 'id="analog-settings-fxo" title="<?php echo __(\'FXO Settings\')?>"') !== false);
check('page.dahdi.php gives the FXS dialog a translated title', strpos($page, 'id="analog-settings-fxs" title="<?php echo __(\'FXS Settings\')?>"') !== false);
check('es_ES: FXO Settings reads «Configuración FXO»', ($es['FXO Settings'] ?? '') === 'Configuración FXO', $es['FXO Settings'] ?? '');
check('es_ES: Kewl Start has no literal quotes', ($es['Kewl Start'] ?? '') === 'Kewl Start', $es['Kewl Start'] ?? '(none)');
check('es_ES: Loop Start is unchanged', ($es['Loop Start'] ?? '') === 'Loop Start', $es['Loop Start'] ?? '(none)');

// D-05: un solo elemento con id dahdi_trunks en la troncal DAHDI
class dahdi_cards {
	public static $ports = array(1, 2);
	public function get_fxo_ports() { return self::$ports; }
	public function get_port($p) { return array('port' => $p, 'group' => 0); }
	public function get_spans() { return array(); }
}
function core_trunks_listbyid() { return array(); }
$amp_conf = array('DAHDISHOWDIGITALCHANS' => false);
$src = file_get_contents("$root/functions.inc.php");
foreach (array('function _dahdiconfig_gsort(', 'function dahdiconfig_get_unused_trunk_options(', 'function dahdiconfig_hook_core(') as $fn) {
	$code = snippet($src, $fn);
	check("found $fn", $code !== null);
	eval($code);
}
$_REQUEST = array('display_dahdi_select' => 'true', 'dahdi_current_channel' => '');
$html = dahdiconfig_hook_core('', 'trunks');
check('with free channels the trunk form has one element with id dahdi_trunks', substr_count($html, 'id="dahdi_trunks"') === 1,
	substr_count($html, 'id="dahdi_trunks"').' found');
check('with free channels the element is the select', strpos($html, '<select name="dahdi_trunks" id="dahdi_trunks"') !== false);
// Lo que no cambia: sin canales libres sigue el campo oculto vacío (el JavaScript de la troncal deja channelid vacío).
dahdi_cards::$ports = array();
$html = dahdiconfig_hook_core('', 'trunks');
check('without free channels the hidden empty dahdi_trunks remains', substr_count($html, 'id="dahdi_trunks"') === 1
	&& strpos($html, '<input type="hidden" id="dahdi_trunks" value="">') !== false);
check('without free channels the form says so', strpos($html, '[No Available Groups or Channels]') !== false);
check('the DAHDI module link is still there', strpos($html, '[Configure/Edit DAHDI Cards]') !== false);

// el catálogo compila
$msgfmt = trim((string)shell_exec('command -v msgfmt 2>/dev/null'));
if ($msgfmt === '') {
	echo "SKIP: msgfmt -c (gettext not installed)\n";
} else {
	$mo = tempnam(sys_get_temp_dir(), 'mo');
	exec(escapeshellarg($msgfmt).' -c -o '.escapeshellarg($mo).' '.escapeshellarg("$root/i18n/es_ES/LC_MESSAGES/dahdiconfig.po").' 2>&1', $o, $rc);
	@unlink($mo);
	check('msgfmt -c es_ES/dahdiconfig.po', $rc === 0, implode("\n", $o));
}

exit($failures ? 1 : 0);
