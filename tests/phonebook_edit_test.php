<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Agenda telefónica (recorrido alpha.6, fallas B-006, C-02 y C-03):
 *
 *  - B-006/C-02: editar una entrada no guardaba. El campo oculto «action» del formulario valía
 *    siempre «add» y el formulario de importación quedaba dentro de la tabla del formulario
 *    principal (formularios mal anidados): la petición llevaba action=add y action=import a la
 *    vez. Además, editar una entrada sin código de marcación rápida leía un índice inexistente.
 *  - C-03: se guardaban entradas sin nombre (dejaban /cidname/<número> vacío en AstDB) y un
 *    código de marcación rápida repetido pasaba sin aviso a la entrada nueva, dejando a la
 *    anterior sin código.
 *
 * La prueba ejecuta page.phonebook.php y phonebook/functions.inc.php reales contra una AstDB en
 * memoria (doble de $astman con database_show/get/put/del/deltree).
 *
 * Uso: php tests/phonebook_edit_test.php   (termina con código 1 si hay algún FAIL)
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
function __($s) { return $s; }
function _dgettext($d, $s) { return $s; }
class Redirected extends Exception { }
function redirect_standard() { throw new Redirected(implode(',', func_get_args())); }
function drawListMenu() { }
function form_action_bar() { return ''; }
function js_display_confirmation_toasts() { return ''; }
function fatal($m) { throw new Exception($m); }

/* AstDB en memoria con la interfaz de php-asmanager que usa el módulo */
class FakeAstman {
	public $db = array();
	function database_show() { return $this->db; }
	function database_get($family, $key) { return isset($this->db["/$family/$key"]) ? $this->db["/$family/$key"] : false; }
	// «database put» de la CLI de Asterisk (php-asmanager) quita las comillas que rodean el valor
	function database_put($family, $key, $value) { $this->db["/$family/$key"] = preg_replace('/^"(.*)"$/s', '$1', (string)$value); }
	function database_del($family, $key) { unset($this->db["/$family/$key"]); }
	function database_deltree($family) {
		foreach (array_keys($this->db) as $k) {
			if (strpos($k, "/$family/") === 0) unset($this->db[$k]);
		}
	}
}
$astman = new FakeAstman();
$amp_conf = array();
$problems = array();
set_error_handler(function ($no, $str, $file, $line) use (&$problems) {
	$problems[] = "$str (".basename($file).":$line)";
	return true;
});
require $root.'/phonebook/functions.inc.php';

/* Ejecuta la página con la petición dada; devuelve [salida, redirigió] */
function run_page($request) {
	global $root, $astman, $amp_conf, $type, $display, $extdisplay;
	$_REQUEST = $request;
	$_POST = $request;
	$type = 'setup';
	$display = 'phonebook';
	$extdisplay = isset($request['extdisplay']) ? $request['extdisplay'] : '';
	$_SESSION = array();
	ob_start();
	$redirected = false;
	try {
		include $root.'/phonebook/page.phonebook.php';
	} catch (Redirected $e) {
		$redirected = true;
	}
	return array(ob_get_clean(), $redirected);
}
function entry($number) {
	global $astman;
	return $astman->database_get('cidname', $number);
}
function code_of($number) {
	global $astman;
	foreach ($astman->db as $k => $v) {
		if (strpos($k, '/sysspeeddials/') === 0 && $v === (string)$number) return substr($k, 15);
	}
	return null;
}
function msg() { return isset($_SESSION['msg']) ? base64_decode($_SESSION['msg']) : ''; }

/* ---- C-02: el formulario de edición ---- */
$astman->db = array('/cidname/7291' => 'Recepcion', '/sysspeeddials/90' => '7291');
list($html) = run_page(array('display' => 'phonebook', 'extdisplay' => '7291'));
$mainStart = strpos($html, 'id="mainform"');
$mainEnd = $mainStart === false ? false : strpos($html, '</form>', $mainStart);
$main = ($mainStart !== false && $mainEnd !== false) ? substr($html, $mainStart, $mainEnd - $mainStart) : '';
check('C-02: editing an entry posts action=edit', strpos($main, '<input type="hidden" name="action" value="edit">') !== false, $main);
check('C-02: the main form closes its table before </form> (no nested forms)',
	$main !== '' && substr_count($main, '<table') === substr_count($main, '</table>') && strpos($main, '<form') === false, $main);
$impStart = strpos($html, 'id="importform"');
$impEnd = $impStart === false ? false : strpos($html, '</form>', $impStart);
$imp = ($impStart !== false && $impEnd !== false) ? substr($html, $impStart, $impEnd - $impStart) : '';
check('C-02: the import form has its own table',
	$imp !== '' && $impStart > $mainEnd && substr_count($imp, '<table') === 1 && substr_count($imp, '</table>') === 1, $imp);
list($html) = run_page(array('display' => 'phonebook'));
check('previous behavior: a new entry still posts action=add', strpos($html, '<input type="hidden" name="action" value="add">') !== false);

/* ---- B-006/C-02: guardar la edición ---- */
$astman->db = array('/cidname/7291' => 'Recepcion', '/sysspeeddials/90' => '7291');
list(, $r) = run_page(array('display' => 'phonebook', 'action' => 'edit', 'editnumber' => '7291', 'extdisplay' => '7291',
	'number' => '7292', 'name' => 'Recepcion 2', 'speeddial' => '91', 'gensd' => 'yes'));
check('B-006: edit saves the new number and name', $r && entry('7292') === 'Recepcion 2' && entry('7291') === false, json_encode($astman->db));
check('B-006: edit moves the speed dial code', code_of('7292') === '91' && !isset($astman->db['/sysspeeddials/90']), json_encode($astman->db));
check('B-006: edit reports success', $_SESSION['msgtype'] === 'success' && msg() === 'Item has been saved', msg());
check('B-006: after saving, the page shows the edited number', $_REQUEST['extdisplay'] === '7292', (string)$_REQUEST['extdisplay']);

$problems = array();
$astman->db = array('/cidname/7300' => 'Sin codigo');
list(, $r) = run_page(array('display' => 'phonebook', 'action' => 'edit', 'editnumber' => '7300', 'extdisplay' => '7300',
	'number' => '7300', 'name' => 'Con nombre nuevo', 'speeddial' => ''));
check('B-006: editing an entry without speed dial code saves without PHP warnings',
	entry('7300') === 'Con nombre nuevo' && !$problems, implode(' | ', $problems));

/* ---- C-03: nombre vacío y código repetido ---- */
$astman->db = array('/cidname/7280' => 'Ventas', '/sysspeeddials/99' => '7280');
list(, $r) = run_page(array('display' => 'phonebook', 'action' => 'add', 'number' => '7291', 'name' => '  ', 'speeddial' => ''));
check('C-03: an entry without name is not saved', entry('7291') === false, json_encode($astman->db));
check('C-03: an entry without name gets an error message', $_SESSION['msgtype'] === 'error' && msg() === 'Please enter a valid Name', msg());

list(, $r) = run_page(array('display' => 'phonebook', 'action' => 'add', 'number' => '7293', 'name' => 'Nueva', 'speeddial' => '99'));
check('C-03: a repeated speed dial code is rejected', entry('7293') === false && code_of('7280') === '99', json_encode($astman->db));
check('C-03: the repeated code message names the code and the entry using it',
	$_SESSION['msgtype'] === 'error' && msg() === 'The speed dial code 99 is already used by 7280 (Ventas).', msg());

list(, $r) = run_page(array('display' => 'phonebook', 'action' => 'edit', 'editnumber' => '7280', 'extdisplay' => '7280',
	'number' => '7280', 'name' => 'Ventas MX', 'speeddial' => '99'));
check('C-03: an entry keeps its own speed dial code when edited',
	entry('7280') === 'Ventas MX' && code_of('7280') === '99' && $_SESSION['msgtype'] === 'success', json_encode($astman->db).' '.msg());

$astman->db = array('/cidname/7280' => 'Ventas', '/sysspeeddials/99' => '7280');
list(, $r) = run_page(array('display' => 'phonebook', 'action' => 'edit', 'editnumber' => '7280', 'extdisplay' => '7280',
	'number' => '7280', 'name' => '', 'speeddial' => '99'));
check('C-03: an edit that empties the name keeps the original entry', entry('7280') === 'Ventas' && code_of('7280') === '99', json_encode($astman->db));

list(, $r) = run_page(array('display' => 'phonebook', 'action' => 'add', 'number' => '72a9', 'name' => 'Letras', 'speeddial' => ''));
check('C-03: a non numeric number is rejected', entry('72a9') === false && $_SESSION['msgtype'] === 'error' && msg() === 'Please enter a valid Number', msg());

/* ---- comportamiento previo ---- */
$astman->db = array('/sysspeeddials/99' => '7000');
list(, $r) = run_page(array('display' => 'phonebook', 'action' => 'add', 'number' => '7294', 'name' => 'Nuevo', 'speeddial' => '', 'gensd' => 'yes'));
check('previous behavior: add with automatic speed dial takes the next free code from 99 down',
	entry('7294') === 'Nuevo' && code_of('7294') === '98' && $_SESSION['msgtype'] === 'success', json_encode($astman->db));
list(, $r) = run_page(array('display' => 'phonebook', 'action' => 'delete', 'number' => '7294'));
check('previous behavior: delete removes the entry and its code', entry('7294') === false && code_of('7294') === null, json_encode($astman->db));

$page = file_get_contents($root.'/phonebook/page.phonebook.php');
check('C-03: the form checks the name in the browser too',
	(bool)preg_match('/isWhitespace\(theForm\.name\.value\)\)\s*return warnInvalid\(theForm\.name, msgInvalidName\)/', $page));
$po = $root.'/phonebook/i18n/es_ES/LC_MESSAGES/phonebook.po';
check('C-03: the repeated code message is translated',
	(bool)preg_match('/^msgid "The speed dial code %s is already used by %s \(%s\)\."\nmsgstr "[^"]+"/m', file_get_contents($po)));
$msgfmt = trim((string)shell_exec('command -v msgfmt'));
if ($msgfmt === '') {
	echo "SKIP: msgfmt not installed\n";
} else {
	exec(escapeshellarg($msgfmt).' -c -o /dev/null '.escapeshellarg($po).' 2>&1', $o, $rc);
	check('phonebook.po compiles with msgfmt -c', $rc === 0, implode("\n", $o));
}

echo $failures ? "FAILED: $failures\n" : "ALL PASS\n";
exit($failures ? 1 : 0);
