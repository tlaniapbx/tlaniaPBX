<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Prueba de regresión de XSS almacenado para las etiquetas de la navegación derecha dibujadas por drawListMenu().
 *
 * drawListMenu() (functions.inc.php del framework) imprime "{$result[2]}: {$result[1]}"
 * como HTML a propósito (los llamadores pasan marcado como <br /> y <span>), así que cada
 * llamador debe escapar una sola vez las partes derivadas de datos de [1] y [2] donde se
 * construye la fila.
 *
 * Parte de comportamiento: para un conjunto de módulos el código real de construcción de filas (un archivo
 * de vista completo, o el fragmento de página que termina en la llamada a drawListMenu()) se ejecuta en un proceso
 * hijo con datos simulados que llevan una carga HTML, y el drawListMenu()
 * real (extraído del framework) la renderiza. Las etiquetas renderizadas
 * deben mostrar la carga escapada una sola vez, nunca cruda, y conservar el marcado que
 * el llamador añade a propósito. Phonebook y Custom Destinations guardan algunos valores
 * codificados con htmlentities(); esos no deben salir con doble escape.
 *
 * Parte estática: todo llamador de drawListMenu() escapa las filas que construye.
 *
 * Uso: php framework/tests/drawlistmenu_labels_test.php (desde la raíz del repositorio)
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

$root    = dirname(__DIR__, 2);
$fwfile  = "$root/framework/amp_conf/htdocs/admin/functions.inc.php";
$payload = '"><script>alert(1)</script>';
$escaped = '&quot;&gt;&lt;script&gt;alert(1)&lt;/script&gt;';
$case    = isset($argv[1]) ? $argv[1] : null;

/* Código fuente de una página desde el inicio de la línea que contiene $marker hasta el final de la
 * primera línea drawListMenu() posterior. */
function snippet($file, $marker) {
	$src = file_get_contents($file);
	$pos = strpos($src, $marker);
	if ($pos === false) {
		throw new RuntimeException("marker not found in $file: $marker");
	}
	$start = strrpos(substr($src, 0, $pos), "\n");
	$start = $start === false ? 0 : $start + 1;
	if (!preg_match('/^[ \t]*drawListMenu\(/m', $src, $m, PREG_OFFSET_CAPTURE, $pos)) {
		throw new RuntimeException("no drawListMenu() call after the marker in $file");
	}
	$end   = strpos($src, "\n", $m[0][1]);
	return substr($src, $start, $end - $start)."\n";
}

if ($case === null) {
	/* ---- Padre ---------------------------------------------------------- */
	$cases = array(
		'core_did'       => array('markup' => array("<br />", "<span class='is-size-7'>", "<span class='is-hidden'>")),
		'core_devices'   => array('markup' => array('<span class="tag is-white tagfixed">')),
		'ringgroups'     => array(),
		'queues'         => array(),
		'timeconditions' => array(),
		'timegroups'     => array(),
		'recordings'     => array(),
		'ivr'            => array(),
		'phonebook'      => array(),
		'customdests'    => array(),
		'conferences'    => array(),
		'parking'        => array('markup' => array('<span class="tag is-info">')),
	);
	foreach ($cases as $c => $opt) {
		$out = (string)shell_exec(escapeshellarg(PHP_BINARY).' -d error_reporting=-1 '
			.escapeshellarg(__FILE__).' '.escapeshellarg($c).' 2>&1');
		preg_match_all('#<li><a [^>]*>(.*?)</a></li>#s', $out, $m);
		$labels = implode("\n", $m[1]);
		check("$c: rows rendered", count($m[1]) > 0, substr($out, 0, 400));
		check("$c: no raw payload in the labels", strpos($labels, '<script>alert(1)</script>') === false, $labels);
		check("$c: payload label escaped exactly once",
			strpos($labels, $escaped) !== false && strpos($labels, '&amp;quot;') === false
			&& strpos($labels, '&amp;lt;') === false, $labels);
		foreach (isset($opt['markup']) ? $opt['markup'] : array() as $mk) {
			check("$c: intentional markup kept: $mk", strpos($labels, $mk) !== false, $labels);
		}
		if ($c === 'phonebook' || $c === 'customdests') {
			check("$c: stored-encoded value not double-escaped",
				strpos($labels, 'Smith &amp; Co') !== false && strpos($labels, '&amp;amp;') === false, $labels);
		}
		check("$c: no PHP warnings/notices/deprecations",
			!preg_match('/(Warning|Notice|Deprecated|Fatal error|Parse error):/', $out),
			implode("\n  ", array_slice(preg_grep('/(Warning|Notice|Deprecated|Fatal error|Parse error):/', explode("\n", $out)), 0, 5)));
	}

	/* El contrato del framework sigue siendo "las etiquetas son HTML" (el escape vive en los llamadores). */
	$fw = file_get_contents($fwfile);
	check('framework: drawListMenu() label is printed as given (caller-escaped contract)',
		strpos($fw, '$label = ($result[2]!="")?"{$result[2]}: {$result[1]}":"{$result[1]}";') !== false);

	/* Estático: todo llamador escapa las filas que construye (el código desde la llamada anterior). */
	$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
	$callers = 0;
	foreach ($files as $f) {
		$path = $f->getPathname();
		$rel  = substr($path, strlen($root) + 1);
		if (substr($path, -4) !== '.php' || strpos($rel, 'framework/') === 0 || strpos($rel, 'tests/') === 0) {
			continue;
		}
		$lines = file($path);
		$from  = 0;
		foreach ($lines as $i => $line) {
			if (strpos($line, 'drawListMenu(') === false || preg_match('#^\s*(//|\*|function )#', $line)) {
				continue;
			}
			$callers++;
			$before = implode('', array_slice($lines, $from, $i - $from + 1));
			$from   = $i + 1;
			check("static: $rel:".($i + 1)." escapes its rows",
				preg_match('/htmlspecialchars\(|\$esc\(|\$pbesc\(/', $before) === 1);
		}
	}
	check('static: found the module callers', $callers >= 55, "found $callers");

	echo $failures ? "FAILED: $failures\n" : "ALL PASS\n";
	exit($failures ? 1 : 0);
}

/* ---- Hijo: stubs, el drawListMenu() real y luego el código de construcción de filas ---- */
define('TLANIAPBX_IS_AUTH', true);
function __($s) { return $s; }
function _dgettext($d, $s) { return $s; }

$fw    = file_get_contents($fwfile);
$start = strpos($fw, 'function drawListMenu(');
$end   = strpos($fw, "\n}\n", $start);
eval(substr($fw, $start, $end - $start + 3));

$type = ''; $display = 'test'; $extdisplay = '';
$P = $payload;

switch ($case) {
case 'core_did':
	$inroutes = array(
		array('extension' => $P, 'cidnum' => $P, 'description' => $P, 'destination' => 'app-blackhole,hangup,1'),
	);
	eval(snippet("$root/core/page.did.php", 'if (isset($inroutes)) {'));
	break;
case 'core_devices':
	function core_devices_list() { global $P; return array(array($P, $P)); }
	function core_devices_get($id) { global $P; return array('tech' => $P); }
	function core_chan_sip_available() { return true; }
	include "$root/core/page.devices.php";
	break;
case 'ringgroups':
	function ringgroups_list() { global $P; return array(array($P, $P)); }
	eval(snippet("$root/ringgroups/page.ringgroups.php", 'ringgroups_list();'));
	break;
case 'queues':
	function queues_list() { global $P; return array(array($P, $P)); }
	eval(snippet("$root/queues/page.queues.php", 'queues_list();'));
	break;
case 'timeconditions':
	function timeconditions_list() { global $P; return array(array('timeconditions_id' => 7, 'displayname' => $P)); }
	eval(snippet("$root/timeconditions/page.timeconditions.php", '$data = timeconditions_list()'));
	break;
case 'timegroups':
	function timeconditions_timegroups_list_groups() { global $P; return array(array(3, $P, 'value' => 3, 'text' => $P)); }
	eval(snippet("$root/timeconditions/page.timegroups.php", '$groups = timeconditions_timegroups_list_groups();'));
	break;
case 'recordings':
	function recordings_list() { global $P; return array(array(5, $P)); }
	eval(snippet("$root/recordings/page.recordings.php", 'function recording_sidebar(')."}\n");
	recording_sidebar(5, '100');
	break;
case 'ivr':
	$ivr_results = array(array('id' => 2, 'name' => $P));
	$id = '';
	include "$root/ivr/views/rnav.php";
	break;
case 'phonebook':
	// una entrada tal como la guarda el formulario (cruda), otra como la guarda la importación CSV (htmlentities)
	function phonebook_list() {
		global $P;
		return array(
			'100' => array('name' => $P, 'speeddial' => $P),
			'200' => array('name' => htmlentities('Smith & Co', ENT_QUOTES, 'UTF-8'), 'speeddial' => '12'),
		);
	}
	eval(snippet("$root/phonebook/page.phonebook.php", '$rnavitems = array();'));
	break;
case 'customdests':
	// la página guarda la descripción codificada con htmlentities(); custom_dest es crudo
	function customappsreg_customdests_list() {
		global $P;
		return array(
			array('custom_dest' => 'a,b,1', 'description' => htmlentities($P)),
			array('custom_dest' => 'c,d,1', 'description' => htmlentities('Smith & Co')),
			array('custom_dest' => $P, 'description' => ''),
		);
	}
	eval(snippet("$root/customappsreg/page.customdests.php", 'customappsreg_customdests_list();'));
	break;
case 'conferences':
	function conferences_list() { global $P; return array(array($P, $P)); }
	eval(snippet("$root/conferences/page.conferences.php", '$meetmes = conferences_list();'));
	break;
case 'parking':
	function parking_lot_label($name) { return $name; }
	$lots = array(array('id' => 1, 'name' => $P, 'parkext' => $P, 'defaultlot' => 'yes'));
	include "$root/parking/views/header.php";
	break;
default:
	echo "unknown case $case\n";
}
