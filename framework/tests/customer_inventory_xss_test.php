<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Prueba de regresión XSS para las páginas de customerdb e inventorydb
 * (revisión de seguridad). Una corrección previa escapó solo el nombre dentro del <h2>; el
 * mismo <h2> aún imprimía $extdisplay sin escapar (MySQL convierte "1<script>" en 1,
 * así que el registro carga), y cada input value="...", el campo oculto extdisplay,
 * las listas <option> y las etiquetas de la navegación derecha iban sin escapar.
 *
 * Cada página se renderiza de verdad con funciones de módulo/framework simuladas:
 * cada campo almacenado y el extdisplay de la petición llevan una carga HTML,
 * y la salida nunca debe contenerla sin escapar.
 *
 * Uso: php -d error_reporting=-1 framework/tests/customer_inventory_xss_test.php
 * Imprime una línea PASS/FAIL por cada aserción; termina con código 1 si alguna aserción falla.
 */

error_reporting(E_ALL);
$failures = 0;
function check($name, $ok, $detail = '') {
	global $failures;
	echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
	if (!$ok) {
		$failures++;
	}
}

$page = isset($argv[1]) ? $argv[1] : null;
$payload = '"><script>alert(1)</script>';

if ($page === null) {
	/* Padre: renderiza cada página en un proceso hijo (ambas definen globales). */
	foreach (array('customerdb', 'inventorydb') as $mod) {
		$out = shell_exec(escapeshellarg(PHP_BINARY).' -d error_reporting=-1 '
			.escapeshellarg(__FILE__).' '.$mod.' 2>&1');
		check("$mod: page renders the edit form", strpos($out, 'name="addNew"') !== false, substr($out, 0, 400));
		check("$mod: no raw <script> anywhere in the output", strpos($out, '<script>alert(1)</script>') === false,
			implode("\n  ", array_slice(array_filter(explode("\n", $out), function ($l) {
				return strpos($l, '<script>alert(1)</script>') !== false;
			}), 0, 6)));
		check("$mod: payload is rendered escaped", strpos($out, '&quot;&gt;&lt;script&gt;alert(1)&lt;/script&gt;') !== false);
		check("$mod: no PHP warnings/notices/deprecations",
			!preg_match('/(Warning|Notice|Deprecated|Fatal error):/', $out),
			implode("\n  ", array_slice(preg_grep('/(Warning|Notice|Deprecated|Fatal error):/', explode("\n", $out)), 0, 5)));
	}
	echo $failures ? "FAILED: $failures\n" : "ALL PASS\n";
	exit($failures ? 1 : 0);
}

/* Hijo: stubs, y luego incluye la página. */
define('TLANIAPBX_IS_AUTH', true);
function __($s) { return $s; }
function _dgettext($d, $s) { return $s; }
function redirect_standard() { }
function js_display_confirmation_toasts() { return ''; }
function drawListMenu($results, $type, $dispnum, $extdisplay) {
	foreach ($results as $r) {
		echo '<li>'.(isset($r[2]) ? $r[2] : $r[0]).': '.$r[1]."</li>\n";
	}
}
$fields = array(
	'customerdb'  => array('name', 'addr1', 'addr2', 'city', 'state', 'zip', 'sip', 'did', 'device', 'serial',
		'ip', 'account', 'email', 'username', 'password'),
	'inventorydb' => array('empnum', 'empname', 'building', 'floor', 'room', 'section', 'cubicle', 'desk', 'exten',
		'phusername', 'phpassword', 'mac', 'serial', 'device', 'distdate', 'ip', 'pbxbox', 'extrainfo'),
);
$row = array_fill_keys($fields[$page], $payload);
$GLOBALS['stub_row'] = $row;
$GLOBALS['stub_payload'] = $payload;
function customerdb_get($id) { return $GLOBALS['stub_row']; }
function customerdb_list() { return array(array('1', $GLOBALS['stub_payload'])); }
function customerdb_getsip() { return array(array($GLOBALS['stub_payload'])); }
function customerdb_getdid() { return array(array($GLOBALS['stub_payload'])); }
function inventorydb_get($id) { return $GLOBALS['stub_row']; }
function inventorydb_list() { return array(array('1', $GLOBALS['stub_payload'])); }

$_REQUEST = array('display' => $page, 'type' => 'tool', 'extdisplay' => '1'.$payload);
$_SERVER['PHP_SELF'] = '/admin/config.php';
$_SERVER['QUERY_STRING'] = 'display='.$page;
$tabindex = 0;
include __DIR__.'/../../'.$page.'/page.'.$page.'.php';
