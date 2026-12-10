<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Despertador (recorrido alpha.6, fallas C-06 y B-015):
 *
 *  - C-06: la configuración del módulo se guardaba sin validar (tiempo de timbre -5).
 *    Ahora tiempo de timbre, tiempo entre reintentos y longitud máxima del destino deben ser
 *    enteros mayores que cero y el número de reintentos un entero desde cero; si no, no se
 *    guarda, se avisa y el formulario conserva lo escrito.
 *  - C-06: al programar un despertador en el pasado salía el aviso pero el formulario quedaba
 *    vacío; ahora conserva el destino y la fecha escritos.
 *  - B-015/C-06: la lista mostraba la fecha en formato corto de EE. UU. («12/20/27»); ahora
 *    la fecha completa sin ambigüedad (AAAA-MM-DD).
 *
 * La prueba ejecuta page.hotelwakeup.php y hotelwakeup/functions.inc.php reales con un doble de
 * la base de datos (registra las consultas) y redirect_standard() que lanza una excepción.
 *
 * Uso: php tests/hotelwakeup_settings_test.php   (termina con código 1 si hay algún FAIL)
 */
error_reporting(E_ALL);
$root = dirname(__DIR__);
$failures = 0;
function check($name, $ok, $detail = '') {
	global $failures;
	echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
	if (!$ok) {
		$failures++;
	}
}

define('TLANIAPBX_IS_AUTH', true);
define('DB_FETCHMODE_ASSOC', 2);
function __($s) { return $s; }
function _dgettext($d, $s) { return $s; }
class Redirected extends Exception { }
function redirect_standard() { throw new Redirected(implode(',', func_get_args())); }
function drawListMenu() { }
function form_action_bar() { return ''; }
function js_display_confirmation_toasts() { return ''; }
function ipbx_radio($name, $opts, $value) { return "<input type='radio' name='$name' value='".htmlspecialchars((string)$value)."' checked>"; }
class StubDB {
	public $queries = array();
	public $row = array('maxretries' => '3', 'waittime' => '60', 'retrytime' => '60', 'extensionlength' => '4',
		'cnam' => 'Wake Up Calls', 'cid' => '*68', 'operator_mode' => '1', 'operator_extensions' => '00 , 01');
	function escapeSimple($s) { return addslashes((string)$s); }
}
$db = new StubDB();
function sql($q, $type = 'query', $mode = null) {
	global $db;
	$db->queries[] = $q;
	return $type === 'getAll' ? array($db->row) : true;
}
$problems = array();
set_error_handler(function ($no, $str, $file, $line) use (&$problems) {
	if (!(error_reporting() & $no)) {
		return true;   // avisos silenciados con @ en el código del módulo
	}
	$problems[] = "$str (".basename($file).":$line)";
	return true;
});
require $root.'/hotelwakeup/functions.inc.php';

function run_page($post, $get = array()) {
	global $root, $db, $type, $display, $extdisplay;
	$_POST = $post;
	$_REQUEST = array_merge($get, $post);
	$type = 'setup';
	$display = 'hotelwakeup';
	$extdisplay = isset($_REQUEST['extdisplay']) ? $_REQUEST['extdisplay'] : '';
	ob_start();
	$redirected = false;
	try {
		include $root.'/hotelwakeup/page.hotelwakeup.php';
	} catch (Redirected $e) {
		$redirected = true;
	}
	return array(ob_get_clean(), $redirected);
}
function updates() {
	global $db;
	return array_values(preg_grep('/^UPDATE/', $db->queries));
}
function input_value($html, $name) {
	return preg_match('/name="'.preg_quote($name, '/').'"[^>]*value="([^"]*)"/', $html, $m) ? $m[1] : null;
}

$valid = array('action' => 'saveconfig', 'operator_mode' => '1', 'extensionlength' => '4', 'operator_extensions' => '00,01',
	'waittime' => '45', 'retrytime' => '60', 'maxretries' => '0', 'calleridtext' => 'Despertador', 'calleridnumber' => '*68');

/* ---- C-06: configuración no válida ---- */
foreach (array(
	array('waittime', '-5', 'Ring Time must be a whole number of seconds greater than zero.'),
	array('waittime', 'abc', 'Ring Time must be a whole number of seconds greater than zero.'),
	array('waittime', '0', 'Ring Time must be a whole number of seconds greater than zero.'),
	array('retrytime', '-1', 'Retry Time must be a whole number of seconds greater than zero.'),
	array('maxretries', '-2', 'Max Retries must be a whole number, zero or greater.'),
	array('extensionlength', '0', 'Max Dest. Length must be a whole number greater than zero.'),
) as $case) {
	list($field, $value, $message) = $case;
	$_SESSION = array();
	$db->queries = array();
	$post = $valid;
	$post[$field] = $value;
	list(, $r) = run_page($post, array('extdisplay' => 'config'));
	check("C-06: $field=$value is not saved", $r && !updates(), implode("\n", $db->queries));
	check("C-06: $field=$value shows an error message",
		isset($_SESSION['msgtype']) && $_SESSION['msgtype'] === 'error' && base64_decode($_SESSION['msg']) === $message,
		isset($_SESSION['msg']) ? base64_decode($_SESSION['msg']) : '(none)');
	// la página siguiente (tras la redirección) muestra lo escrito
	$db->queries = array();
	list($html) = run_page(array(), array('extdisplay' => 'config'));
	check("C-06: $field=$value: the form keeps what was typed",
		input_value($html, $field) === $value && input_value($html, 'calleridtext') === 'Despertador', $html);
	list($html) = run_page(array(), array('extdisplay' => 'config'));
	check("C-06: $field=$value: the typed values are shown only once",
		input_value($html, $field) === $db->row[$field], (string)input_value($html, $field));
}

/* ---- comportamiento previo: configuración válida ---- */
$_SESSION = array();
$db->queries = array();
list(, $r) = run_page($valid, array('extdisplay' => 'config'));
$u = updates();
check('previous behavior: a valid configuration is saved', $r && count($u) === 1
	&& strpos($u[0], "`waittime`='45'") !== false && strpos($u[0], "`maxretries`='0'") !== false
	&& strpos($u[0], "`cnam`='Despertador'") !== false, implode("\n", $db->queries));
check('previous behavior: a valid configuration reports success', $_SESSION['msgtype'] === 'success');

/* ---- C-06: despertador en el pasado conserva lo escrito ---- */
$_SESSION = array();
$past = date('Y-m-d\TH:i', time() - 86400);
list(, $r) = run_page(array('action' => 'add', 'ExtBox' => '7201', 'datetime' => $past));
check('C-06: a wake up call in the past is refused with the error message', $r && $_SESSION['msgtype'] === 'error');
list($html) = run_page(array());
check('C-06: the add form keeps the destination typed', input_value($html, 'ExtBox') === '7201', (string)input_value($html, 'ExtBox'));
check('C-06: the add form keeps the date typed', input_value($html, 'datetime') === $past, (string)input_value($html, 'datetime'));
list($html) = run_page(array());
check('C-06: the next visit shows an empty form again', input_value($html, 'ExtBox') === '', (string)input_value($html, 'ExtBox'));

/* ---- B-015/C-06: fecha sin ambigüedad ---- */
$ts = mktime(8, 0, 0, 12, 20, 2027);
foreach (array('C', 'en_US.UTF-8', 'es_MX.UTF-8') as $loc) {
	setlocale(LC_TIME, $loc);
	check("B-015: list date is the full unambiguous date (LC_TIME=$loc)", hotelwakeup_format_date($ts) === '2027-12-20', hotelwakeup_format_date($ts));
}
setlocale(LC_TIME, 'C');

check('no PHP warnings', !$problems, implode("\n  ", array_slice($problems, 0, 8)));
$po = $root.'/hotelwakeup/i18n/es_ES/LC_MESSAGES/hotelwakeup.po';
$poText = file_get_contents($po);
foreach (array('Ring Time must be a whole number of seconds greater than zero.', 'Retry Time must be a whole number of seconds greater than zero.',
	'Max Retries must be a whole number, zero or greater.', 'Max Dest. Length must be a whole number greater than zero.') as $s) {
	check("translated: $s", (bool)preg_match('/^msgid "'.preg_quote($s, '/').'"\nmsgstr "[^"]+"/m', $poText));
}
$msgfmt = trim((string)shell_exec('command -v msgfmt'));
if ($msgfmt === '') {
	echo "SKIP: msgfmt not installed\n";
} else {
	exec(escapeshellarg($msgfmt).' -c -o /dev/null '.escapeshellarg($po).' 2>&1', $o, $rc);
	check('hotelwakeup.po compiles with msgfmt -c', $rc === 0, implode("\n", $o));
}

echo $failures ? "FAILED: $failures\n" : "ALL PASS\n";
exit($failures ? 1 : 0);
