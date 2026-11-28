<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Regression test of queues_add() (queues/functions.inc/geters_seters.php) with the default
 * $dynmembers = '': on PHP 8 array_unique('') threw a TypeError, so any caller that left the
 * dynamic members out (and the page, which passes null for an empty field) could not add a
 * queue. An array of "member,penalty" lines keeps storing each member in astDB.
 *
 * Usage: php -d error_reporting=-1 framework/tests/queues_add_dynmembers_test.php
 * Prints one PASS/FAIL line per assertion; exits 1 when any assertion fails.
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

/* Stubs of the tlaniaPBX layer queues_add() uses. */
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

/* Adds queue 7100 with $dyn as the dynmembers argument (omitted when $dyn is the string 'omit'). */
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
