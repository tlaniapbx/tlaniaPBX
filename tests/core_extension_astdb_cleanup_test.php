<?php
/*
 * Tlania PBX
 * Open Source IP Telephony and Unified Communications
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Recorrido alpha.6, núcleo de extensiones:
 *  - A-19: al eliminar una extensión quedaban en ASTDB las claves CustomDevstate de No molestar y
 *    desvío (DND<ext>, DEVDND<ext>, CF<ext>, DEVCF<ext>); una extensión nueva con el mismo número
 *    nacía con el indicador de «No molestar». core_users_cleanastdb() ahora las borra.
 *  - B-003: al guardar una extensión cuyo estado de llamada en espera o de marcación sin PIN no es
 *    «enabled» ni «disabled» (por ejemplo, vacío en un CSV de extensiones a granel) se imprimía
 *    «ERROR: this state should not exist» en inglés. Ya no se imprime y los estados válidos
 *    siguen escribiendo lo mismo en ASTDB.
 *
 * La prueba ejecuta el código real de core/functions.inc.php contra un ASTDB en memoria.
 * Uso: php tests/core_extension_astdb_cleanup_test.php   (exit 1 ante cualquier FAIL)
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
function die_tlaniapbx($m) { throw new RuntimeException($m); }

class FakeAstman {
	public $db = array();
	function database_put($family, $key, $value) { $this->db["$family/$key"] = (string)$value; return true; }
	function database_get($family, $key) { return isset($this->db["$family/$key"]) ? $this->db["$family/$key"] : false; }
	function database_del($family, $key) { unset($this->db["$family/$key"]); return true; }
}
$astman = new FakeAstman;
$amp_conf = array('AMPMGRUSER' => 'admin', 'USEDEVSTATE' => true);

$core = file_get_contents("$repo/core/functions.inc.php");
if (preg_match('/^function core_users_cleanastdb\s*\(.*?^\}/sm', $core, $m) !== 1) {
	check('core_users_cleanastdb found', false);
	exit(1);
}
eval($m[0]);

/* ---- A-19 ---- */
function seed_ext($ext) {
	global $astman;
	foreach (array('CW' => 'ENABLED', 'CF' => '5551234', 'CFB' => '5551235', 'CFU' => '5551236', 'DND' => 'YES') as $fam => $v) {
		$astman->db["$fam/$ext"] = $v;
	}
	foreach (array('DND', 'DEVDND', 'CF', 'DEVCF') as $p) {
		$astman->db["CustomDevstate/$p$ext"] = 'BUSY';
	}
}
seed_ext('7901');
seed_ext('79010');
$astman->db['AMPUSER/7902/cidname'] = 'Otra';
core_users_cleanastdb('7901');

$left = array_filter(array_keys($astman->db), function ($k) { return preg_match('#(^|/)(\D*)7901$#', $k) === 1; });
check('A-19: no CustomDevstate DND/CF key of the deleted extension remains',
	!array_filter($left, function ($k) { return strpos($k, 'CustomDevstate/') === 0; }), implode(', ', $left));
$families = array_filter($left, function ($k) { return strpos($k, 'CustomDevstate/') !== 0; });
check('previous behaviour: CW, CF, CFB, CFU and DND of the deleted extension are removed', !$families, implode(', ', $families));
$kept = 0;
foreach (array_keys($astman->db) as $k) {
	if (substr($k, -5) === '79010') $kept++;
}
check('another extension sharing the prefix (79010) keeps its 9 keys', $kept === 9, "kept $kept");
check('unrelated AMPUSER data is untouched', isset($astman->db['AMPUSER/7902/cidname']));

/* ---- B-003 ---- */
$ok = preg_match('/^(\s*)if \(trim\(\$callwaiting\) == \'enabled\'\).*?(?=^\s*if\s*\(isset\(\$parkinglot\)\))/sm', $core, $b);
check('B-003: call waiting / pinless block found in core_users_add', $ok === 1);
if ($ok === 1) {
	$run = function ($callwaiting, $pinless) use ($b) {
		global $astman;
		$astman->db = array('CW/300' => 'ENABLED', 'AMPUSER/300/pinless' => 'NOPASSWD');
		$extension = '300';
		ob_start();
		eval($b[0]);
		return array(ob_get_clean(), $astman->db);
	};
	list($out, $db) = $run('enabled', 'enabled');
	check('enabled/enabled stores CW and pinless', $out === '' && $db['CW/300'] === '"ENABLED"' && $db['AMPUSER/300/pinless'] === '"NOPASSWD"', $out.json_encode($db));
	list($out, $db) = $run('disabled', 'disabled');
	check('disabled/disabled removes CW and pinless', $out === '' && !isset($db['CW/300']) && !isset($db['AMPUSER/300/pinless']), $out.json_encode($db));
	list($out, $db) = $run('', '');
	check('B-003: an empty state prints nothing', strpos($out, 'should not exist') === false && $out === '', $out);
	check('an empty state leaves ASTDB unchanged', $db === array('CW/300' => 'ENABLED', 'AMPUSER/300/pinless' => 'NOPASSWD'), json_encode($db));
}
check('B-003: the English «this state should not exist» text is gone from core', strpos($core, 'this state should not exist') === false);

exit($failures ? 1 : 0);
