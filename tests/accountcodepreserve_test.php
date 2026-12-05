<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * UL-058 (decisión D3 «Mixto»): accountcodepreserve/functions.inc.php era GPL-2.0-only y se reescribió como código
 * original de Tlania (GPL-3.0-or-later). Esta prueba fija el comportamiento del módulo, que es su especificación:
 *  1. accountcodepreserve_hookGet_config('asterisk') inserta en macro-user-callerid, extensión s, en la etiqueta
 *     report2, un ExecIf que guarda en la variable heredable __CALLEE_ACCOUNCODE (el nombre, con su error de
 *     ortografía, es el contrato del plan de marcado) el accountcode de AstDB AMPUSER/<destinatario>/accountcode,
 *     solo si la variable aún está vacía. El destinatario es ARG2 del marco de macro-exten-vm (LOCAL_PEEK) cuando
 *     quien llamó es macro-exten-vm; si no, la extensión del marco que llamó (STACK_PEEK).
 *     La línea queda justo antes de la que lleva la etiqueta report2.
 *  2. En cada patrón de cada ruta saliente (contexto outrt-<route_id>, extensión = dial_pattern formateado), insertado
 *     con splice en la posición 2 (después de las dos primeras prioridades), un ExecIf que fija CDR(accountcode) al valor conservado cuando no está vacío.
 *  3. Por cada dispositivo con usuario (no «none») que no sea de tecnología custom y tenga accountcode, escribe
 *     AMPUSER/<usuario>/accountcode en AstDB; core_devices_list() puede devolver null (sin dispositivos).
 *  4. Con otro motor no hace nada.
 *  5. El archivo y el módulo declaran GPL-3.0-or-later.
 *
 * Usage: php tests/accountcodepreserve_test.php   (exit 1 on any FAIL)
 */
error_reporting(E_ALL);
$fails = 0;
function check($name, $ok, $detail = '') { global $fails; echo ($ok ? 'PASS' : 'FAIL').": $name".($ok || $detail === '' ? '' : " -- $detail")."\n"; if (!$ok) $fails++; }
set_error_handler(function ($no, $str, $file, $line) { throw new ErrorException("$str ($file:$line)"); });

$root = dirname(__DIR__);
$version = '24.0.0'; // versión de Asterisk que lee ext_execif::output()
require_once $root.'/framework/amp_conf/htdocs/admin/libraries/extensions.class.php';

// dobles del núcleo
$GLOBALS['routes'] = array(array('route_id' => 1), array('route_id' => 7));
$GLOBALS['patterns'] = array(1 => array(array('p' => '_NXXNXXXXXX')), 7 => array(array('p' => '_011.'), array('p' => '_00.')));
$GLOBALS['devices'] = array();
$GLOBALS['devprops'] = array();
function core_routing_list() { return $GLOBALS['routes']; }
function core_routing_getroutepatternsbyid($id) { return $GLOBALS['patterns'][$id]; }
function core_routing_formatpattern($pattern) { return array('dial_pattern' => $pattern['p']); }
function core_devices_list($tech = 'all', $detail = false, $get_all = false) { return $GLOBALS['devices']; }
function core_devices_get($id) { return isset($GLOBALS['devprops'][$id]) ? $GLOBALS['devprops'][$id] : array(); }
class StubAstman {
	public $puts = array();
	function database_put($family, $key, $value) { $this->puts[] = array($family, $key, $value); return true; }
}

function base_ext() {
	$ext = new extensions();
	$ext->add('macro-user-callerid', 's', '', new ext_noop('start'));
	$ext->add('macro-user-callerid', 's', 'report', new ext_noop('report'));
	$ext->add('macro-user-callerid', 's', 'report2', new ext_noop('report2'));
	$ext->add('macro-user-callerid', 's', '', new ext_noop('end'));
	foreach ($GLOBALS['routes'] as $r) {
		foreach ($GLOBALS['patterns'][$r['route_id']] as $p) {
			$ext->add('outrt-'.$r['route_id'], $p['p'], '', new ext_noop('first'));
			$ext->add('outrt-'.$r['route_id'], $p['p'], '', new ext_noop('second'));
		}
	}
	return $ext;
}
// líneas exten => de un contexto del plan generado
function lines($conf, $context) {
	$out = array(); $in = false;
	foreach (explode("\n", $conf) as $l) {
		if (preg_match('/^\[(.+)\]/', $l, $m)) { $in = ($m[1] === $context); continue; }
		if ($in && preg_match('/^exten => (.*)$/', trim($l), $m)) $out[] = $m[1];
	}
	return $out;
}

$file = $root.'/accountcodepreserve/functions.inc.php';
check('functions.inc.php exists', is_file($file));
if (!is_file($file)) { echo "$fails FAILED\n"; exit(1); }
require $file;
check('accountcodepreserve_hookGet_config() is defined', function_exists('accountcodepreserve_hookGet_config'));

$callee = '${DB(AMPUSER/${IF($["${STACK_PEEK(1,c,1)}"="macro-exten-vm"]?${LOCAL_PEEK(1,ARG2)}:${STACK_PEEK(1,e,1)})}/accountcode)}';
$keep = 'ExecIf($["${CALLEE_ACCOUNCODE}" = ""]?Set(__CALLEE_ACCOUNCODE='.$callee.'))';
$cdr = 'ExecIf($[ "${CALLEE_ACCOUNCODE}" != "" ] ?Set(CDR(accountcode)=${CALLEE_ACCOUNCODE}))';

// 1 y 2: plan de marcado, con dispositivos
$GLOBALS['devices'] = array(
	array('id' => '2001', 'user' => '2001', 'tech' => 'pjsip'),
	array('id' => '2002', 'user' => '2002', 'tech' => 'pjsip'),
	array('id' => '2003', 'user' => '2003', 'tech' => 'custom'),
	array('id' => '2004', 'user' => 'none', 'tech' => 'pjsip'),
	array('id' => '2005', 'user' => '2005', 'tech' => 'iax2'),
);
$GLOBALS['devprops'] = array(
	'2001' => array('accountcode' => 'SALES'),
	'2002' => array('accountcode' => ''),
	'2003' => array('accountcode' => 'CUSTOM'),
	'none' => array('accountcode' => 'NOBODY'),
	'2005' => array('accountcode' => 'SUPPORT'),
);
$ext = base_ext();
$GLOBALS['ext'] = $ext;
$astman = new StubAstman();
$GLOBALS['astman'] = $astman;
accountcodepreserve_hookGet_config('asterisk');
$conf = $ext->generateConf();
$mac = lines($conf, 'macro-user-callerid');
$i = array_search('s,n(report2),Noop(report2)', $mac, true);
check('macro-user-callerid keeps its report2 label', $i !== false, implode(' | ', $mac));
check('the callee accountcode is kept on the line right before report2',
	$i !== false && $i > 0 && $mac[$i - 1] === 's,n,'.$keep, implode(' | ', $mac));
check('exactly one line stores __CALLEE_ACCOUNCODE in the macro', count(preg_grep('/__CALLEE_ACCOUNCODE=/', $mac)) === 1, implode(' | ', $mac));
foreach (array('outrt-1' => array('_NXXNXXXXXX'), 'outrt-7' => array('_011.', '_00.')) as $ctx => $pats) {
	$l = lines($conf, $ctx);
	foreach ($pats as $p) {
		$mine = array_values(array_filter($l, function ($x) use ($p) { return strpos($x, $p.',') === 0; }));
		check("$ctx $p: CDR(accountcode) spliced at index 2 (after the first two priorities)",
			count($mine) === 3 && $mine[2] === "$p,n,$cdr", implode(' | ', $mine));
		check("$ctx $p: the existing priorities keep their order", isset($mine[1]) && $mine[0] === "$p,1,Noop(first)" && $mine[1] === "$p,n,Noop(second)", implode(' | ', $mine));
	}
}
sort($astman->puts);
check('AstDB: one accountcode per user with a non-custom device and a code',
	$astman->puts === array(array('AMPUSER', '2001/accountcode', 'SALES'), array('AMPUSER', '2005/accountcode', 'SUPPORT')),
	var_export($astman->puts, true));

// 3: sin dispositivos (core_devices_list devuelve null)
$GLOBALS['devices'] = null;
$GLOBALS['ext'] = base_ext();
$astman = new StubAstman(); $GLOBALS['astman'] = $astman;
try { accountcodepreserve_hookGet_config('asterisk'); $err = ''; } catch (Throwable $e) { $err = $e->getMessage(); }
check('no devices (null list): no error and nothing written to AstDB', $err === '' && $astman->puts === array(), $err);

// 4: otro motor
$GLOBALS['devices'] = array(array('id' => '2001', 'user' => '2001', 'tech' => 'pjsip'));
$e2 = base_ext(); $GLOBALS['ext'] = $e2;
$before = $e2->generateConf();
$astman = new StubAstman(); $GLOBALS['astman'] = $astman;
accountcodepreserve_hookGet_config('other');
check('another engine: dialplan unchanged and nothing written', $e2->generateConf() === $before && $astman->puts === array());

// 5: licencia
$src = file_get_contents($file);
check('functions.inc.php declares GPL-3.0-or-later', strpos($src, 'SPDX-' . 'License-Identifier: GPL-3.0-or-later') !== false);
check('functions.inc.php has no GPL-2.0-only grant', stripos($src, 'version 2.') === false && strpos($src, 'GPL-2.0') === false);
$x = simplexml_load_file($root.'/accountcodepreserve/module.xml');
check('module.xml license is GPLv3+', $x !== false && (string)$x->license === 'GPLv3+');
check('module.xml version bumped so upgrades reinstall it', $x !== false && version_compare((string)$x->version, '2.12.0.0', '>'));
// Los metadatos de licencia ya no registran el archivo como GPL-2.0-only.
check('REUSE.toml does not annotate functions.inc.php', strpos((string)@file_get_contents($root.'/REUSE.toml'), '"accountcodepreserve/functions.inc.php"') === false);
check('debian/copyright does not list functions.inc.php', strpos((string)@file_get_contents($root.'/debian/copyright'), 'accountcodepreserve/functions.inc.php') === false);

echo $fails ? "$fails FAILED\n" : "ALL PASS\n";
exit($fails ? 1 : 0);
