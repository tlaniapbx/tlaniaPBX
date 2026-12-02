<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Prueba de regresión de queues_add() (queues/functions.inc/geters_seters.php) con el valor predeterminado
 * $dynmembers = '': en PHP 8 array_unique('') lanzaba un TypeError, así que cualquier llamador que omitiera los
 * miembros dinámicos (y la página, que pasa null para un campo vacío) no podía agregar una
 * cola. Un arreglo de líneas "miembro,penalización" sigue guardando cada miembro en astDB.
 *
 * Uso: php -d error_reporting=-1 framework/tests/queues_add_dynmembers_test.php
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

/* Sustitutos de la capa de tlaniaPBX que usa queues_add(). */
class FakeDb {
	public $rows = array();
	function prepare($q) { return $q; }
	function executeMultiple($q, $rows) { $this->rows = $rows; return true; }
	function IsError($r) { return false; }
	function escapeSimple($s) { return addslashes($s); }
}
class FakeAstman {
	public $puts = array();
	function database_put($family, $key, $value) { $this->puts[] = "$family/$key=$value"; return true; }
}
$queries = array();
function sql($q, $type = 'query', $mode = null) { $GLOBALS['queries'][] = $q; return array(); }
function __($s) { return $s; }
function die_tlaniapbx($m) { throw new RuntimeException($m); }
function fatal($m) { throw new RuntimeException($m); }

$amp_conf = array('ASTVERSION' => '22.0.0', 'QUEUES_EVENTS_MEMBER_STATUS_DEFAULT' => 'no');
$_REQUEST = array(
	'maxlen' => '0', 'joinempty' => 'yes', 'leavewhenempty' => 'no', 'strategy' => 'ringall',
	'timeout' => '15', 'retry' => '5', 'wrapuptime' => '0', 'announcefreq' => '0',
	'announceholdtime' => 'no', 'announceposition' => 'no', 'pannouncefreq' => '0',
	'monitor-format' => '', 'eventwhencalled' => 'no', 'eventmemberstatus' => 'no',
	'music' => 'default', 'rtone' => '0',
);

define('TLANIAPBX_IS_AUTH', true);
require __DIR__.'/../../queues/functions.inc/geters_seters.php';

/* Agrega la cola 7100 con $dyn como argumento dynmembers (se omite cuando $dyn es la cadena 'omit'). */
function add_queue($dyn) {
	$GLOBALS['db'] = new FakeDb();
	$GLOBALS['astman'] = new FakeAstman();
	$GLOBALS['queries'] = array();
	$args = array('7100', 'Test Queue', '', '', 'app-blackhole,hangup,1', '', '',
		array('Local/7001@from-queue/n,0'), '', '0', '', '0', '', '0', '0');
	if ($dyn !== 'omit') {
		$args[] = $dyn;
	}
	try {
		return array(queues_add(...$args), '');
	} catch (Throwable $e) {
		return array(null, get_class($e).': '.$e->getMessage());
	}
}

foreach (array('omitted (default \'\')' => 'omit', "''" => '', 'null' => null, 'array()' => array()) as $label => $dyn) {
	list($ret, $err) = add_queue($dyn);
	check("dynmembers $label: queue added", $ret === true, $err);
	check("dynmembers $label: queues_config row written", count($GLOBALS['queries']) === 1
		&& strpos($GLOBALS['queries'][0], 'INSERT INTO queues_config') !== false);
	check("dynmembers $label: no agent stored, dynmemberonly stored",
		$GLOBALS['astman']->puts === array('QPENALTY/7100/dynmemberonly=no'), var_export($GLOBALS['astman']->puts, true));
}

list($ret, $err) = add_queue(array("7001,2", "7002", "7001,2", " ", "7003,x"));
check('dynmembers list: queue added', $ret === true, $err);
check('dynmembers list: each member stored once with its penalty (non-numeric penalty -> 0)',
	$GLOBALS['astman']->puts === array('QPENALTY/7100/agents/7001=2', 'QPENALTY/7100/agents/7002=0',
		'QPENALTY/7100/agents/7003=0', 'QPENALTY/7100/dynmemberonly=no'), var_export($GLOBALS['astman']->puts, true));

echo $failures ? "FAILED: $failures\n" : "ALL PASS\n";
exit($failures ? 1 : 0);
