<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Festival ya no se ofrece en Tlania (release-beta2 S8: «quita festival ya no se usa»), sin borrar datos guardados:
 *  - «Configuración PHPAGI» no muestra la sección ni el campo de Festival (text2wave) y sigue mostrando los demás;
 *  - al guardar la página se conserva el valor de festival_text2wave ya guardado (aunque el formulario mande otro),
 *    y en una instalación nueva se guarda el valor predeterminado de antes;
 *  - el catálogo de órdenes de «Inyección en el plan de marcado» no ofrece Festival aunque la fila siga en la
 *    tabla, y sigue ofreciendo las demás (Flite incluido); install.php ya no la inserta.
 *
 * Uso: php tests/festival_options_hidden_test.php   (termina con código 1 si hay algún FAIL)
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
set_error_handler(function ($errno, $errstr, $errfile, $errline) {
	check('no PHP warnings', false, "$errstr (".basename($errfile).":$errline)");
	return true;
});
define('TLANIAPBX_IS_AUTH', true);
function __($s) { return $s; }
function _dgettext($d, $s) { return $s; }

// dobles de phpagiconf/functions.inc.php
$saved = null;
$calls = array();
function phpagiconf_get() { global $saved; return $saved; }
function phpagiconf_update() { global $calls; $calls[] = array('update', func_get_args()); }
function phpagiconf_add() { global $calls; $calls[] = array('add', func_get_args()); }
function phpagiconf_gen_conf() {}
class Redirected extends Exception {}
function redirect_standard() { throw new Redirected(); }
function js_display_confirmation_toasts() { return ''; }
function form_action_bar($x) { return ''; }

function page(array $request)
{
	global $repo;
	$module_hook = (object)array('hookHtml' => '');
	$_REQUEST = $request;
	$_SESSION = array();
	ob_start();
	try {
		include $repo.'/phpagiconf/page.phpagiconf.php';
	} catch (Redirected $e) {
	}
	return ob_get_clean();
}

$saved = array('phpagiid' => 1, 'debug' => 0, 'error_handler' => 0, 'err_email' => 'a@example.com', 'hostname' => 'pbx.example.com',
	'tempdir' => '/tmp', 'festival_text2wave' => '/opt/legado/text2wave', 'asman_server' => 'localhost', 'asman_port' => '5038',
	'asman_user' => 'u', 'asman_secret' => 's', 'cepstral_swift' => '/opt/swift/bin/swift', 'cepstral_voice' => 'David', 'setuid' => 0,
	'basedir' => '/var/lib/asterisk/agi-bin/');
$html = page(array());
check('the PHPAGI page does not show the Festival section', stripos($html, 'Festival') === false && strpos($html, 'text2wave') === false);
check('the PHPAGI page still shows the other settings', strpos($html, 'name="tempdir"') !== false && strpos($html, 'name="asman_server"') !== false
	&& strpos($html, 'name="cepstral_swift"') !== false && strpos($html, 'Main config') !== false);

page(array('action' => 'edit', 'id' => '1', 'tempdir' => '/var/tmp', 'festival_text2wave' => '/tmp/otro'));
check('saving keeps the stored festival_text2wave', count($calls) === 1 && $calls[0][0] === 'update' && $calls[0][1][6] === '/opt/legado/text2wave'
	&& $calls[0][1][5] === '/var/tmp', json_encode($calls));

$saved = null;
$calls = array();
page(array('action' => 'add', 'tempdir' => '/tmp'));
check('a first save stores the previous default text2wave path', count($calls) === 1 && $calls[0][0] === 'add' && $calls[0][1][5] === '/usr/bin/text2wave', json_encode($calls));

// Inyección en el plan de marcado
class DpiFakeDb {
	function getAll($sql) {
		return array(array('ExecIf(<expr>|<app>|<data>)', 'ExecIf'), array('Festival(text,intkeys)', 'Festival'), array('Flite(text,intkeys)', 'Flite'),
			array('Playback(filename)', 'Playback'));
	}
}
class DB { static function IsError($v) { return false; } }
$db = new DpiFakeDb();
require $repo.'/dialplaninjection/functions.inc.php';
$list = dialplaninjection_commandtypes();
check('the command list does not offer Festival', !in_array('Festival', array_column($list, 1), true), json_encode($list));
check('the command list keeps the other commands (Flite included)', array_column($list, 1) === array('ExecIf', 'Flite', 'Playback'), json_encode($list));
$install = file_get_contents($repo.'/dialplaninjection/install.php');
check('install.php no longer inserts Festival', strpos($install, "VALUES ('Festival'") === false && strpos($install, "VALUES ('Flite'") !== false);

echo $failures ? "FAILED: $failures\n" : "ALL PASS\n";
exit($failures ? 1 : 0);
