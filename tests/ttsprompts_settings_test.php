<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Mensajes de voz sintetizada (ttsprompts), ajustes del motor local (tts-piper S2, S4, S5): en esta central
 * $amp_conf sale de la tabla de ajustes del marco (tlaniapbx_conf), no de /etc/amportal.conf, así que una línea
 * TTSPROMPTS_PIPER_BIN=… en ese archivo no surtía efecto (verificación en la VM). install.php registra los cuatro
 * ajustes (programa Piper, directorio de voces, programa sox, tiempo máximo) con define_conf_setting(), visibles en
 * «Configuración avanzada», con los mismos valores predeterminados que usa el módulo, nombre, descripción y
 * categoría traducidos en el catálogo es_ES; el valor que ponga el administrador es el que usa el módulo y el que
 * muestra la página, que además dice dónde cambiarlo.
 *
 * Uso: php tests/ttsprompts_settings_test.php   (termina con código 1 si hay algún FAIL; necesita pdo_sqlite)
 */
require __DIR__.'/lib/ttsprompts_fixture.php';
$repo = dirname(__DIR__);
$dir = ttsp_workdir();
$amp_conf = array('AMPDBENGINE' => 'sqlite3', 'ASTDATADIR' => "$dir/ast", 'ASTSPOOLDIR' => "$dir/spool", 'ASTETCDIR' => "$dir/etc");
$pdo = ttsp_database();
$active_modules = array('recordings' => array('type' => 'setup'), 'ttsprompts' => array('type' => 'setup'));
require $repo.'/recordings/functions.inc.php';
require $repo.'/ttsprompts/functions.inc.php';

$defaults = ttsprompts_settings();
function run_install() { global $db, $amp_conf, $repo; include $repo.'/ttsprompts/install.php'; }

try {
	run_install();
	run_install();
	$ok = true;
} catch (Throwable $e) {
	$ok = $e->getMessage();
}
check('install runs twice with the settings API', $ok === true, (string)$ok);

$want = array(
	'TTSPROMPTS_PIPER_BIN'    => array(CONF_TYPE_TEXT, $defaults['piper_bin']),
	'TTSPROMPTS_PIPER_VOICES' => array(CONF_TYPE_DIR, $defaults['piper_voices']),
	'TTSPROMPTS_SOX_BIN'      => array(CONF_TYPE_TEXT, $defaults['sox_bin']),
	'TTSPROMPTS_TIMEOUT'      => array(CONF_TYPE_INT, $defaults['timeout']),
);
check('the defaults are the packaged paths', $defaults['piper_bin'] === '/usr/lib/tlania-piper/bin/piper' && $defaults['piper_voices'] === '/usr/share/tlania/piper-voices'
	&& $defaults['sox_bin'] === '/usr/bin/sox' && $defaults['timeout'] === 120, json_encode($defaults));
$def = tlaniapbx_conf::$defined;
check('exactly the four engine settings are registered', array_keys($def) === array_keys($want), json_encode(array_keys($def)));

// catálogo es_ES (msgid => msgstr)
function po_entries($file)
{
	$out = array();
	$cur = null;
	$id = $str = '';
	foreach (file($file, FILE_IGNORE_NEW_LINES) as $line) {
		if (preg_match('/^msgid "(.*)"$/', $line, $m)) {
			if ($cur === 'str') { $out[stripcslashes($id)] = stripcslashes($str); }
			$cur = 'id'; $id = $m[1]; $str = '';
		} elseif (preg_match('/^msgstr "(.*)"$/', $line, $m)) {
			$cur = 'str'; $str = $m[1];
		} elseif (preg_match('/^"(.*)"$/', $line, $m) && $cur !== null) {
			if ($cur === 'id') { $id .= $m[1]; } else { $str .= $m[1]; }
		}
	}
	if ($cur === 'str') { $out[stripcslashes($id)] = stripcslashes($str); }
	return $out;
}
$po = po_entries($repo.'/ttsprompts/i18n/es_ES/LC_MESSAGES/ttsprompts.po');
$pot = po_entries($repo.'/ttsprompts/i18n/ttsprompts.pot');

foreach ($want as $k => $w) {
	$s = isset($def[$k]) ? $def[$k] : array();
	check("$k is a ttsprompts setting", isset($s['module']) && $s['module'] === 'ttsprompts');
	check("$k has type and default of the module", isset($s['type']) && $s['type'] === $w[0] && (string)$s['value'] === (string)$w[1] && (string)$s['defaultval'] === (string)$w[1], json_encode($s));
	check("$k is visible and editable in Advanced Settings", isset($s['hidden'], $s['readonly']) && !$s['hidden'] && !$s['readonly'] && isset($s['emptyok']) && !$s['emptyok']);
	check("$k is saved (commit)", !empty($s['commit']));
	check("$k is in the Synthesized Voice Messages category", isset($s['category']) && $s['category'] === 'Synthesized Voice Messages');
	foreach (array('name', 'description', 'category') as $f) {
		$msgid = isset($s[$f]) ? (string)$s[$f] : '';
		check("$k $f is in the template and translated to Spanish", $msgid !== '' && array_key_exists($msgid, $pot) && isset($po[$msgid]) && $po[$msgid] !== '' && $po[$msgid] !== $msgid, $msgid);
	}
}
check('the timeout accepts 1 to 3600 seconds', isset($def['TTSPROMPTS_TIMEOUT']['options']) && (string)$def['TTSPROMPTS_TIMEOUT']['options'] === '1,3600');

// el valor que pone el administrador (tabla de ajustes => $amp_conf) es el que usa el módulo
$amp_conf['TTSPROMPTS_PIPER_BIN'] = '/ruta/falsa/piper';
$amp_conf['TTSPROMPTS_PIPER_VOICES'] = "$dir/voices";
$amp_conf['TTSPROMPTS_SOX_BIN'] = '/ruta/falsa/sox';
$amp_conf['TTSPROMPTS_TIMEOUT'] = '45';
$s = ttsprompts_settings();
check('the module uses the values from the settings table', $s['piper_bin'] === '/ruta/falsa/piper' && $s['piper_voices'] === "$dir/voices" && $s['sox_bin'] === '/ruta/falsa/sox' && $s['timeout'] === 45, json_encode($s));

// la página muestra las rutas en uso y dónde se cambian
$type = 'setup'; $display = 'ttsprompts'; $extdisplay = '';
function drawListMenu($r) {}
function drawselects($goto, $i) { return ''; }
function form_action_bar($x) { return ''; }
function js_display_confirmation_toasts() { return ''; }
function framework_display_destination_usage($d) { return array(); }
$_POST = $_REQUEST = array();
ob_start();
include $repo.'/ttsprompts/page.ttsprompts.php';
$html = ob_get_clean();
check('the page shows the configured Piper program', strpos($html, '/ruta/falsa/piper') !== false);
check('the page shows the configured sox program', strpos($html, '/ruta/falsa/sox') !== false);
check('the page links to Advanced Settings', strpos($html, 'config.php?display=advancedsettings') !== false, '');
check('the page says where the paths are changed', strpos($html, 'Advanced Settings') !== false && strpos($html, 'amportal.conf') === false);

finish();
