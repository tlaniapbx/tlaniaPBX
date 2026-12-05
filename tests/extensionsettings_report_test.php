<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * UL-058 (decisión D3 «Mixto»): extensionsettings/page.extensionsettings.php era GPL-2.0-only y se reescribió como
 * código original de Tlania (GPL-3.0-or-later). Esta prueba fija el comportamiento de la página, que es su
 * especificación (el caso sin extensiones está en tests/extensionsettings_empty_test.php):
 *  - Informe de solo lectura de las extensiones del módulo core (framework_check_extension_usage(true)); las de
 *    otros módulos no aparecen. Título «TlaniaPBX Extension Settings» cuando no hay $extdisplay.
 *  - Una tabla id="set_table" con dos filas de encabezado: «Extension», «VmX Locator» (7 columnas), «Follow-Me» (2),
 *    «Call status» (5); después Status, Busy, Unavail, Operator, Press 0, Press 1, Press 2, FM, FM-list, CW, DND,
 *    CF, CFB, CFU. Los textos pasan por __() (mismos msgid que los catálogos existentes).
 *  - Una fila por extensión: enlace a edit_url con el número y, como data-tooltip, el nombre (la parte después de
 *    «:» en la descripción; el número si está vacío). Los valores de AstDB (familias AMPUSER, CW, CF, CFB, CFU, DND,
 *    leídas una vez cada una con database_show) se muestran así:
 *      VmX Status: marcado si existe vmx/busy/state y no es «blocked»; Busy: busy/state = enabled;
 *      Unavail: unavail/state = enabled; Operator: marcado cuando VmX existe y no hay vmx/busy/0/ext;
 *      Press 0: vmx/busy/0/ext, o el texto «Operator» si VmX existe sin él; Press 1/2: vmx/busy/1|2/ext;
 *      FM: followme/ddial es DIRECT o EXTENSION; FM-list: followme/grplist con «-» como saltos de línea, solo si FM;
 *      CW: CW/<ext> = ENABLED; DND: DND/<ext> = YES; CF/CFB/CFU: el número de desvío.
 *    Marcado = <i class='fa fa-check-square-o'></i>; sin marcar = <i class='fa fa-square-o'></i>.
 *  - Todo valor que viene de AstDB o de la descripción se escapa para HTML.
 *  - El archivo declara GPL-3.0-or-later.
 *
 * Usage: php tests/extensionsettings_report_test.php   (exit 1 on any FAIL)
 */
$fails = 0;
function check($name, $ok, $detail = '') { global $fails; echo ($ok ? 'PASS' : 'FAIL').": $name".($ok || $detail === '' ? '' : " -- $detail")."\n"; if (!$ok) $fails++; }
$root = dirname(__DIR__);
$page = $root.'/extensionsettings/page.extensionsettings.php';

if (!isset($argv[1])) {
	check('page.extensionsettings.php exists', is_file($page));
	$out = shell_exec(escapeshellarg(PHP_BINARY).' -d error_reporting=-1 -d display_errors=1 '.escapeshellarg(__FILE__).' child 2>&1');
	echo $out;
	$fails += preg_match_all('/^FAIL: /m', $out);
	check('child finished', strpos($out, "CASE DONE\n") !== false, substr($out, -400));
	$src = (string)@file_get_contents($page);
	check('page declares GPL-3.0-or-later', strpos($src, 'SPDX-' . 'License-Identifier: GPL-3.0-or-later') !== false);
	check('page has no GPL-2.0-only grant', strpos($src, 'GPL-2.0-only') === false && stripos($src, 'version 2') === false);
	$x = simplexml_load_file($root.'/extensionsettings/module.xml');
	check('module.xml license is GPLv3+', $x !== false && (string)$x->license === 'GPLv3+');
	check('module.xml version bumped so upgrades reinstall it', $x !== false && version_compare((string)$x->version, '2.12.0.0', '>'));
	// Los metadatos de licencia ya no registran la página como GPL-2.0-only.
	check('REUSE.toml does not annotate the page', strpos((string)@file_get_contents($root.'/REUSE.toml'), '"extensionsettings/page.extensionsettings.php"') === false);
	check('debian/copyright does not list the page', strpos((string)@file_get_contents($root.'/debian/copyright'), 'extensionsettings/page.extensionsettings.php') === false);
	echo $fails ? "$fails FAILED\n" : "ALL PASS\n";
	exit($fails ? 1 : 0);
}

define('TLANIAPBX_IS_AUTH', true);
function __($s) { return $s; }
class modgettext { static function _($s, $d = null) { return $s; } }
$db_reads = array();
class StubAstman {
	function database_show($family) {
		$GLOBALS['db_reads'][] = $family;
		$all = array(
			'AMPUSER' => array(
				'/AMPUSER/2001/vmx/busy/state' => 'enabled', '/AMPUSER/2001/vmx/unavail/state' => 'enabled',
				'/AMPUSER/2001/vmx/busy/0/ext' => '300', '/AMPUSER/2001/vmx/busy/1/ext' => '301', '/AMPUSER/2001/vmx/busy/2/ext' => '302',
				'/AMPUSER/2001/followme/ddial' => 'DIRECT', '/AMPUSER/2001/followme/grplist' => '2001-5551234',
				'/AMPUSER/2002/vmx/busy/state' => 'blocked', '/AMPUSER/2002/vmx/unavail/state' => 'disabled',
				'/AMPUSER/2002/followme/ddial' => 'CHECKED', '/AMPUSER/2002/followme/grplist' => '2002-777',
				'/AMPUSER/2004/vmx/busy/state' => 'disabled', '/AMPUSER/2004/vmx/busy/1/ext' => '<b>x</b>',
			),
			'CW' => array('/CW/2001' => 'ENABLED', '/CW/2002' => 'DISABLED'),
			'CF' => array('/CF/2001' => '5550001'),
			'CFB' => array('/CFB/2002' => '5550002'),
			'CFU' => array('/CFU/2001' => '5550003'),
			'DND' => array('/DND/2002' => 'YES'),
		);
		return isset($all[$family]) ? $all[$family] : array();
	}
}
function framework_check_extension_usage($a) {
	return array(
		'core' => array(
			'2001' => array('description' => 'User Extension: Ana', 'edit_url' => 'config.php?display=extensions&extdisplay=2001'),
			'2002' => array('description' => 'User Extension: ', 'edit_url' => 'config.php?display=extensions&extdisplay=2002'),
			'2003' => array('description' => 'User Extension: Luis', 'edit_url' => 'config.php?display=extensions&extdisplay=2003'),
			'2004' => array('description' => 'User Extension: <script>x</script>', 'edit_url' => 'config.php?display=extensions&extdisplay=2004'),
		),
		'ringgroups' => array('600' => array('description' => 'Ring Group: Ventas', 'edit_url' => 'config.php?display=ringgroups&extdisplay=GRP-600')),
	);
}
$active_modules = array('core' => array('rawname' => 'core', 'name' => 'Core'), 'ringgroups' => array('rawname' => 'ringgroups', 'name' => 'Ring Groups'));
$_REQUEST = array();
$extdisplay = '';
$quietmode = false;
$astman = new StubAstman();
ob_start();
include $page;
$out = ob_get_clean();
const ON = "<i class='fa fa-check-square-o'></i>";
const OFF = "<i class='fa fa-square-o'></i>";

check('no PHP warnings or notices', !preg_match('/(Warning|Notice|Deprecated|Fatal error)/', $out), substr($out, 0, 400));
check('title', strpos($out, 'TlaniaPBX Extension Settings') !== false);
check('one table set_table', substr_count($out, 'id="set_table"') === 1);
// encabezados en orden
$heads = array();
preg_match_all('#<(?:td|th)([^>]*)>\s*<strong>(.*?)</strong>#s', $out, $hm, PREG_SET_ORDER);
foreach ($hm as $h) { $span = preg_match('/colspan=["\']?(\d+)/', $h[1], $c) ? (int)$c[1] : 1; $heads[] = $h[2].($span > 1 ? "/$span" : ''); }
$want = array('Extension', 'VmX Locator/7', 'Follow-Me/2', 'Call status/5', 'Status', 'Busy', 'Unavail', 'Operator',
	'Press 0', 'Press 1', 'Press 2', 'FM', 'FM-list', 'CW', 'DND', 'CF', 'CFB', 'CFU');
check('header cells in order (with spans)', $heads === $want, implode(' | ', $heads));
check('each AstDB family read once', ($r = $GLOBALS['db_reads']) && (sort($r) || true) && $r === array('AMPUSER', 'CF', 'CFB', 'CFU', 'CW', 'DND'), implode(' ', $GLOBALS['db_reads']));
check('only core extensions are listed', strpos($out, 'GRP-600') === false && strpos($out, '>600<') === false);

// celdas por fila
function row($out, $exten) {
	if (!preg_match('#<tr>\s*<td>\s*<a [^>]*href="[^"]*extdisplay='.$exten.'"[^>]*>'.$exten.'</a>\s*</td>(.*?)</tr>#s', $out, $m)) return null;
	preg_match_all('#<td[^>]*>(.*?)</td>#s', $m[1], $c);
	return array_map('trim', $c[1]);
}
$r = row($out, '2001');
check('2001: row with link to its edit page', $r !== null);
check('2001: tooltip is the name', preg_match("#data-tooltip=['\"]Ana['\"][^>]*>2001</a>#", $out) === 1);
check('2001: cells', $r === array(ON, ON, ON, OFF, '300', '301', '302', ON, '2001<br>5551234', ON, OFF, '5550001', '', '5550003'), var_export($r, true));
$r = row($out, '2002');
check('2002: tooltip falls back to the number', preg_match("#data-tooltip=['\"]2002['\"][^>]*>2002</a>#", $out) === 1);
check('2002: cells (VmX blocked, follow-me off, DND on, CFB)', $r === array(OFF, OFF, OFF, ON, 'Operator', '', '', OFF, '', OFF, ON, '', '5550002', ''), var_export($r, true));
$r = row($out, '2003');
check('2003: cells (nothing set)', $r === array(OFF, OFF, OFF, OFF, '', '', '', OFF, '', OFF, OFF, '', '', ''), var_export($r, true));
$r = row($out, '2004');
check('2004: AstDB value is HTML-escaped', $r !== null && $r[5] === '&lt;b&gt;x&lt;/b&gt;', var_export($r, true));
check('2004: name from the description is escaped', strpos($out, '<script>x</script>') === false);
check('no empty-state message', strpos($out, 'There are no extensions yet.') === false);
echo "CASE DONE\n";
