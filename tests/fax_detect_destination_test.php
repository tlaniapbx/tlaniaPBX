<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Destino de «Detección de fax» en una ruta entrante (falla vista en la VM, lote 4).
 * drawselects() (framework/.../helpers/tlaniapbx_helpers.php) ya agrega el índice ($i = 'FAX') al valor de la
 * opción del selector padre (gotoFAX) y al nombre del selector hijo, así que el destino elegido llega en
 * $_REQUEST[$_REQUEST['gotoFAX']], igual que los demás módulos leen $_REQUEST[$_REQUEST['goto0']].
 * Esta prueba simula el envío del formulario que genera drawselects() y comprueba:
 *  1. Que fax_hookProcess_core() guarda en fax_incoming.destination el destino elegido.
 *  2. Que un destino ya guardado se vuelve a mostrar seleccionado (compatibilidad con datos existentes).
 *  3. Que con la detección desactivada no se inserta nada y se sigue borrando la entrada anterior.
 *  4. Que el selector compartido con índice 0 (otros módulos) sigue entregando el destino en goto0.
 *
 * Usage: php tests/fax_detect_destination_test.php   (exit 1 on any FAIL)
 */
error_reporting(E_ALL);
$fails = 0;
function check($name, $ok, $detail = '') { global $fails; echo ($ok ? 'PASS' : 'FAIL').": $name".($ok || $detail === '' ? '' : " -- $detail")."\n"; if (!$ok) $fails++; }
set_error_handler(function ($no, $str, $file, $line) { throw new ErrorException("$str ($file:$line)"); });

$root = dirname(__DIR__);
define('TLANIAPBX_IS_AUTH', true);

// dobles del framework
class modgettext { static function push_textdomain($d) {} static function pop_textdomain() {} }
function _dgettext($domain, $text) { return $text; }
class StubDb { function escapeSimple($s) { return addslashes($s); } }
$db = new StubDb();
$GLOBALS['queries'] = array();
function sql($q, $type = 'query') { $GLOBALS['queries'][] = $q; return array(); }
$active_modules = array(
	'core' => array('displayname' => 'Extensions'),
	'ringgroups' => array('displayname' => 'Ring Groups'),
);
function core_destinations() {
	return array(
		array('destination' => 'from-did-direct,100,1', 'description' => '<100> Uno'),
		array('destination' => 'from-did-direct,200,1', 'description' => '<200> Dos'),
	);
}
function ringgroups_destinations() {
	return array(array('destination' => 'ext-group,600,1', 'description' => 'Grupo 600'));
}

require $root.'/framework/amp_conf/htdocs/admin/helpers/tlaniapbx_helpers.php';
require $root.'/fax/functions.inc.php';

// Simula lo que el navegador envía al elegir $dest en el selector generado con índice $i.
function post_for($html, $i, $category, $dest) {
	if (!preg_match('/<select[^>]*name="goto'.preg_quote($i, '/').'"[^>]*>(.*?)<\/select>/s', $html, $parent)) return null;
	if (!preg_match('/<option value="([^"]*)"[^>]*>'.preg_quote($category, '/').'<\/option>/', $parent[1], $opt)) return null;
	$catvalue = $opt[1];
	if (!preg_match('/<select[^>]*name="'.preg_quote($catvalue, '/').'"[^>]*>(.*?)<\/select>/s', $html, $child)) return null;
	if (strpos($child[1], 'value="'.$dest.'"') === false) return null;
	return array('goto'.$i => $catvalue, $catvalue => $dest);
}
function inserts() { return array_values(array_filter($GLOBALS['queries'], function ($q) { return stripos($q, 'INSERT INTO fax_incoming') === 0; })); }
function deletes() { return array_values(array_filter($GLOBALS['queries'], function ($q) { return stripos($q, 'DELETE FROM fax_incoming') === 0; })); }

// 1. guardar el destino de detección de fax
$html = drawselects(null, 'FAX', false, false);
$post = post_for($html, 'FAX', 'Extensions', 'from-did-direct,200,1');
check('drawselects(FAX) renders a gotoFAX parent and a matching child select', $post !== null);
$_REQUEST = array_merge(array(
	'display' => 'did', 'action' => 'addIncoming', 'extension' => '5551234', 'cidnum' => '', 'extdisplay' => '5551234/',
	'faxenabled' => 'true', 'faxdetection' => 'dahdi', 'faxdetectionwait' => '4',
), (array)$post);
fax_hookProcess_core();
$ins = inserts();
check('fax_hookProcess_core inserts one fax_incoming row', count($ins) === 1, count($ins).' inserts');
check('saved fax_incoming.destination is the chosen destination',
	isset($ins[0]) && strpos($ins[0], "'from-did-direct,200,1'") !== false, isset($ins[0]) ? $ins[0] : '');
check('old row is deleted before saving', count(deletes()) === 1);

// edición: también se guarda
$GLOBALS['queries'] = array();
$_REQUEST['action'] = 'edtIncoming';
$_REQUEST = array_merge($_REQUEST, (array)post_for($html, 'FAX', 'Ring Groups', 'ext-group,600,1'));
fax_hookProcess_core();
$ins = inserts();
check('edtIncoming saves the newly chosen destination',
	isset($ins[0]) && strpos($ins[0], "'ext-group,600,1'") !== false, isset($ins[0]) ? $ins[0] : '');

// 2. un destino ya guardado aparece seleccionado al editar
$html2 = drawselects('from-did-direct,100,1', 'FAX', false, false);
check('existing saved destination is shown selected',
	preg_match('/<option value="from-did-direct,100,1" SELECTED /', $html2) === 1);
check('existing saved destination is not flagged as a bad destination', strpos($html2, 'Bad Dest') === false);

// 3. detección desactivada: solo borra
$GLOBALS['queries'] = array();
$_REQUEST['faxenabled'] = 'false';
fax_hookProcess_core();
check('disabled fax detection inserts nothing', count(inserts()) === 0);
check('disabled fax detection still deletes the old row', count(deletes()) === 1);

// sin destino enviado: no hay aviso y se guarda vacío como antes
$GLOBALS['queries'] = array();
$_REQUEST = array('display' => 'did', 'action' => 'addIncoming', 'extension' => '1', 'cidnum' => '', 'extdisplay' => '1/',
	'faxenabled' => 'true', 'faxdetection' => 'dahdi', 'faxdetectionwait' => '4');
fax_hookProcess_core();
$ins = inserts();
check('missing gotoFAX saves an empty destination without warnings',
	isset($ins[0]) && strpos($ins[0], "'4', '',") !== false, isset($ins[0]) ? $ins[0] : '');

// 4. otros módulos (índice 0) siguen leyendo $_REQUEST[$_REQUEST['goto0']]
$html0 = drawselects(null, 0, false, false);
$post0 = post_for($html0, 0, 'Ring Groups', 'ext-group,600,1');
check('drawselects(0) still posts the destination under $_REQUEST[$_REQUEST[goto0]]',
	$post0 !== null && $post0[$post0['goto0']] === 'ext-group,600,1');

echo $fails ? "$fails FAILED\n" : "ALL PASS\n";
exit($fails ? 1 : 0);
