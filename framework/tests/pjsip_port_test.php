<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Prueba determinista del puerto UDP de enlace por defecto de PJSIP (S11).
 * - core_pjsip_default_bindport() es 5060 cuando chan_sip no está disponible
 *   (Asterisk 21+, o chan_sip no cargado) y 5066 en caso contrario.
 * - Todo lugar que usaba un valor por defecto '5066' fijo ahora lo usa.
 * Ejecutar: php framework/tests/pjsip_port_test.php  (exit 1 ante cualquier fallo)
 */
error_reporting(E_ALL);
$repo = dirname(__DIR__, 2);
$messages = array();
set_error_handler(function ($errno, $errstr, $errfile, $errline) use (&$messages) {
	$messages[] = "$errstr ($errfile:$errline)";
	return true;
});

$failures = 0;
function check($name, $ok, $detail = '') {
	global $failures;
	echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
	if (!$ok) {
		$failures++;
	}
}

/* engine_getinfo() vive en las funciones de admin del framework: se simula */
$test_astver = '24.0.0';
function engine_getinfo($force_read = false) {
	global $test_astver;
	return array('engine' => 'asterisk', 'version' => $test_astver);
}
class FakeAstman {
	public $loaded;
	public function __construct($loaded) { $this->loaded = $loaded; }
	public function connected() { return true; }
	public function mod_loaded($m) { return $m === 'chan_sip' ? $this->loaded : false; }
}
$astman = null;
$amp_conf = array('AMPENGINE' => 'asterisk');
define('TLANIAPBX_IS_AUTH', true);
require $repo.'/framework/amp_conf/htdocs/admin/libraries/utility.functions.php';
require $repo.'/framework/amp_conf/htdocs/admin/libraries/extensions.class.php';
require $repo.'/core/functions.inc.php';

$fn = 'core_pjsip_default_bindport';
check("$fn() exists", function_exists($fn));
if (function_exists($fn)) {
	$cases = array(
		array('24.0.0', null, '5060', 'Asterisk 24 (no chan_sip)'),
		array('21.5.0', new FakeAstman(true), '5060', 'Asterisk 21 even if AMI claims chan_sip'),
		array('20.10.0', new FakeAstman(true), '5066', 'Asterisk 20 with chan_sip loaded'),
		array('20.10.0', new FakeAstman(false), '5060', 'Asterisk 20 without chan_sip loaded'),
		array('20.10.0', null, '5066', 'Asterisk 20, AMI down (chan_sip assumed)'),
		array('', null, '5066', 'unknown version, AMI down'),
	);
	foreach ($cases as $c) {
		list($test_astver, $astman, $want, $label) = $c;
		$got = $fn(true);
		check("$label: $want", $got === $want, "got ".var_export($got, true));
	}
}

/* los antiguos valores por defecto 5066 fijos desaparecieron del generador, la instalación y la GUI */
$old_defaults = array(
	'core/functions.inc.php' => array("\$bindport_df     = '5066'"),
	'sipsettings/install.php' => array("values ('bindport','5066',1)"),
	'sipsettings/functions.inc.php' => array("\$pjsip_settings['bindport']          = '5066'"),
	'sipsettings/page.pjsipsettings.php' => array("htmlspecialchars(\$_POST['bindport']) : '5066'"),
);
foreach ($old_defaults as $f => $needles) {
	$src = file_get_contents($repo.'/'.$f);
	foreach ($needles as $n) {
		check("$f: hard-coded 5066 default replaced", strpos($src, $n) === false, $n);
	}
	check("$f uses core_pjsip_default_bindport()", strpos($src, 'core_pjsip_default_bindport(') !== false);
}
check('no PHP warnings/notices/deprecations', count($messages) === 0, implode("\n  ", $messages));

echo "\n".($failures ? "$failures FAILED" : 'ALL PASS')."\n";
exit($failures ? 1 : 0);
