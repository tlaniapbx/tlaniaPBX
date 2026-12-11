<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Validación beta.1 (F-04): en Administración › Destinos personalizados, al enviar un destino que ya
 * ofrece otro módulo (por ejemplo «from-did-direct,7402,1», que es la extensión 7402) la página se
 * rechazaba con «Destino duplicado; esta extensión ya está en uso», sin decir quién lo usa, y el
 * campo «Destino personalizado» volvía vacío: se perdía lo escrito.
 *
 * Esta prueba ejecuta la página real (customappsreg/page.customdests.php) y las funciones reales del
 * módulo con el framework simulado, y comprueba:
 *  - el aviso de destino duplicado nombra el elemento que ya ofrece ese destino;
 *  - el formulario conserva el destino, la descripción y las notas que se escribieron;
 *  - el destino conservado se escapa al volver a mostrarse;
 *  - comportamiento previo: un destino nuevo se guarda y redirige, y uno con formato inválido se
 *    rechaza con su propio aviso.
 *
 * Uso: php tests/customappsreg_duplicate_dest_test.php   (exit 1 ante cualquier FAIL)
 */
$fails = 0;
function check($name, $ok, $detail = '') { global $fails; echo ($ok ? 'PASS' : 'FAIL').": $name".($ok || $detail === '' ? '' : " -- $detail")."\n"; if (!$ok) $fails++; }

$root = dirname(__DIR__);
define('TLANIAPBX_IS_AUTH', true);
define('DB_ERROR_ALREADY_EXISTS', -5);
define('DB_FETCHMODE_ASSOC', 2);

function __($s) { return $s; }
function _dgettext($d, $s) { return $s; }
function sql_formattext($s) { return "'".addslashes((string)$s)."'"; }
function q($s) { return "'".addslashes((string)$s)."'"; }
function die_tlaniapbx($m) { throw new RuntimeException('die_tlaniapbx: '.$m); }
class DB { static function IsError($r) { return false; } }
class StubDB {
	public $inserts = array();
	function query($sql) { $this->inserts[] = $sql; return true; }
	function getAll($sql, $mode = null) { return array(); }
	function getRow($sql, $mode = null) { return array('custom_dest' => '', 'description' => '', 'notes' => ''); }
}
class Redirected extends Exception {}

// Registro de destinos simulado: «from-did-direct,7402,1» lo ofrece la extensión 7402.
$owned = array('from-did-direct,7402,1' => array('core' => array('description' => 'User Extension 7402: RX Ana', 'edit_url' => 'config.php?display=extensions')));
function framework_identify_destinations($dest, $module_hash = false) {
	global $owned;
	return array($dest => isset($owned[$dest]) ? $owned[$dest] : false);
}
function framework_list_problem_destinations($m = '', $f = false) { return array(); }
function framework_display_destination_usage($d) { return array(); }
function ipbx_usage_info($t, $tt) { return ''; }
function needreload() {}
function redirect_standard() { throw new Redirected(); }
function drawListMenu() {}
function js_display_confirmation_toasts() { return ''; }
function form_action_bar($x) { return ''; }

require $root.'/customappsreg/functions.inc.php';

/* Ejecuta la página como un POST del formulario y devuelve [html, redirigió] */
function post_page($request) {
	global $db, $_REQUEST, $_SESSION;
	$db = new StubDB();
	$_REQUEST = $request;
	$_SESSION = array();
	$redirected = false;
	ob_start();
	try { include dirname(__DIR__).'/customappsreg/page.customdests.php'; }
	catch (Redirected $e) { $redirected = true; }
	return array(ob_get_clean(), $redirected);
}
function field($html, $name) {
	if ($name === 'notes') { return preg_match('/<textarea[^>]*name="notes"[^>]*>(.*?)<\/textarea>/s', $html, $m) ? $m[1] : null; }
	$re = '/<input[^>]*name="'.$name.'"[^>]*value="([^"]*)"/';
	return preg_match_all($re, $html, $m) ? end($m[1]) : null;
}

/* 1. destino que ya ofrece otro módulo */
list($html, $redirected) = post_page(array('action' => 'add', 'extdisplay' => 'from-did-direct,7402,1', 'description' => 'RX-DestPers', 'notes' => 'RX nota'));
check('a destination owned by another module is not saved', !$redirected && count($db->inserts) === 0);
check('the duplicate warning names the item that already provides the destination',
	strpos($html, 'User Extension 7402: RX Ana') !== false, substr(strip_tags($html), 0, 200));
check('the form keeps the typed custom destination', field($html, 'extdisplay') === 'from-did-direct,7402,1', var_export(field($html, 'extdisplay'), true));
check('the form keeps the typed description and notes', field($html, 'description') === 'RX-DestPers' && field($html, 'notes') === 'RX nota');
check('the rejected form is still an add form, not an edit form', field($html, 'action') === 'add', var_export(field($html, 'action'), true));

/* 2. el destino conservado se escapa */
$owned['x"><script>alert(1)</script>,s,1'] = array('core' => array('description' => 'Owned', 'edit_url' => ''));
list($html) = post_page(array('action' => 'add', 'extdisplay' => 'x"><script>alert(1)</script>,s,1', 'description' => 'RX-Esc', 'notes' => ''));
check('the kept destination is escaped in the form', strpos($html, '"><script>alert(1)</script>') === false && field($html, 'extdisplay') === 'x&quot;&gt;&lt;script&gt;alert(1)&lt;/script&gt;,s,1',
	var_export(field($html, 'extdisplay'), true));

/* 3. comportamiento previo: un destino nuevo se guarda */
list($html, $redirected) = post_page(array('action' => 'add', 'extdisplay' => 'rx-custom,s,1', 'description' => 'RX-Nuevo', 'notes' => ''));
check('a new custom destination is saved and redirects', $redirected && count($db->inserts) === 1 && strpos($db->inserts[0], "'rx-custom,s,1'") !== false, json_encode($db->inserts));

/* 4. comportamiento previo: formato inválido */
list($html, $redirected) = post_page(array('action' => 'add', 'extdisplay' => 'solo-contexto', 'description' => 'RX-Malo', 'notes' => ''));
check('an invalid format is still rejected with its own warning', !$redirected && count($db->inserts) === 0
	&& strpos($html, 'Invalid Destination, must not be blank, must be formatted as: context,exten,pri') !== false);

echo $fails === 0 ? "RESULT: all passed\n" : "RESULT: $fails failed\n";
exit($fails === 0 ? 0 : 1);
