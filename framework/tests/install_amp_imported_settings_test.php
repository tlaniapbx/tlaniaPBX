<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * install_amp after tlania-import (T18.5 rehearsal, defect D1): an imported tlaniapbx_settings
 * row can hold an empty value with emptyok=0 (the source kept MODULE_REPO's old emptyok while the
 * migration statement M5p emptied its value). The tlaniapbx_conf constructor validates every stored
 * row, and its validation message calls __(), which only the GUI defines (gettextinc.php through
 * bootstrap.php); install_amp never bootstraps, so the run died with
 * "PHP Fatal error: Call to undefined function __()" and tlania-import failed at its schema step.
 * Now libtlaniapbx.install.php (loaded by install_amp before any class) defines an untranslated
 * __() when none exists, so the validation failure stays a recorded status
 * (last_update_status) and tlaniapbx_settings_init() rewrites the row from initial_settings.csv.
 * The GUI keeps its translating __(): gettextinc.php is loaded first there.
 * This script runs like install_amp: no __() is defined here before the library is loaded.
 * Usage: php -d error_reporting=-1 framework/tests/install_amp_imported_settings_test.php
 */
error_reporting(E_ALL);
$failures = 0;
function check($name, $ok, $detail = '') {
	global $failures;
	echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
	if (!$ok) $failures++;
}
$fw = dirname(__DIR__);
$lib = "$fw/amp_conf/htdocs/admin/libraries";

check('precondition: __() is not defined before the install library is loaded (as in install_amp)', !function_exists('__'));

/* --- minimal PEAR DB over PDO SQLite ------------------------------------------------------ */
define('DB_FETCHMODE_ASSOC', 2);
define('DB_OK', 1);
class DB_Error { public $msg; function __construct($m) { $this->msg = $m; } function getMessage() { return $this->msg; } }
class DB { static function IsError($v) { return $v instanceof DB_Error; } }
class FakeDB {
	public $pdo;
	function __construct() {
		$this->pdo = new PDO('sqlite::memory:');
		$this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	}
	function run($sql, $p = array()) {
		try { $st = $this->pdo->prepare($sql); $st->execute($p); return $st; }
		catch (PDOException $e) { return new DB_Error($e->getMessage()); }
	}
	function query($sql, $p = array()) { $r = $this->run($sql, $p); return DB::IsError($r) ? $r : DB_OK; }
	function getOne($sql) { $r = $this->run($sql); return DB::IsError($r) ? $r : $r->fetchColumn(); }
	function getCol($sql) { $r = $this->run($sql); return DB::IsError($r) ? $r : $r->fetchAll(PDO::FETCH_COLUMN, 0); }
	function getAll($sql, $p = array(), $mode = 0) { $r = $this->run($sql, $p); return DB::IsError($r) ? $r : $r->fetchAll(PDO::FETCH_ASSOC); }
	function tableInfo($t) { return new DB_Error("no table $t"); }
	function prepare($sql) { return $sql; }
	function executeMultiple($sql, $rows) {
		foreach ($rows as $row) { $r = $this->run($sql, $row); if (DB::IsError($r)) return $r; }
		return DB_OK;
	}
	function escapeSimple($s) { return str_replace("'", "''", $s); }
}
function die_tlaniapbx($t, $e = '') { throw new RuntimeException("die_tlaniapbx: $t $e"); }
function out($s) {}
function outn($s) {}

/* install_amp: require_once("libtlaniapbx.install.php") first, then the class from the source tree */
require_once "$fw/libtlaniapbx.install.php";
check('libtlaniapbx.install.php provides __() for the command line', function_exists('__'));
check('the command-line __() returns the message untranslated', function_exists('__') && __('Empty value not allowed for this field') === 'Empty value not allowed for this field');
require_once "$lib/tlaniapbx_conf.class.php";

/* an imported table: every initial_settings.csv default, then MODULE_REPO as M5p leaves it */
$db = new FakeDB();
$db->pdo->exec("CREATE TABLE tlaniapbx_settings (keyword varchar(50) PRIMARY KEY NOT NULL, value varchar(255),
	name varchar(80), level tinyint(1), description TEXT, type varchar(25), options TEXT, defaultval varchar(255),
	readonly tinyint(1), hidden tinyint(1), category varchar(50), module varchar(25), emptyok tinyint(1), sortorder INTEGER)");
$amp_conf = array();
chdir($fw);
tlaniapbx_settings_init(true);
$db->pdo->exec("UPDATE tlaniapbx_settings SET value = '', defaultval = '', emptyok = 0 WHERE keyword = 'MODULE_REPO'");
check('fixture: MODULE_REPO stored empty with emptyok=0',
	$db->getOne("SELECT emptyok || '|' || value FROM tlaniapbx_settings WHERE keyword = 'MODULE_REPO'") === '0|');

/* a new install_amp process over the imported table */
$o =& tlaniapbx_conf::create();
$o->db_conf_store = array();
$o->conf = array();
$err = null;
try { $o->__construct(); } catch (Throwable $e) { $err = get_class($e).': '.$e->getMessage(); }
check('constructor over an empty emptyok=0 row: no fatal error', $err === null, (string)$err);
$st = isset($o->last_update_status['MODULE_REPO']) ? $o->last_update_status['MODULE_REPO'] : null;
check('the validation failure is recorded, not fatal',
	is_array($st) && $st['validated'] === false && $st['msg'] === 'Empty value not allowed for this field', json_encode($st));

$err = null;
try { tlaniapbx_settings_init(true); } catch (Throwable $e) { $err = get_class($e).': '.$e->getMessage(); }
check('tlaniapbx_settings_init() completes over the imported row', $err === null, (string)$err);
check('MODULE_REPO ends empty with emptyok=1 (initial_settings.csv)',
	$db->getOne("SELECT emptyok || '|' || value FROM tlaniapbx_settings WHERE keyword = 'MODULE_REPO'") === '1|',
	(string)$db->getOne("SELECT emptyok || '|' || value FROM tlaniapbx_settings WHERE keyword = 'MODULE_REPO'"));

/* GUI order: gettextinc.php first, then the install library (framework install.php under
   bootstrap): no redeclaration, the translating __() stays */
$php = escapeshellarg(PHP_BINARY);
$code = 'require '.var_export("$lib/gettextinc.php", true).'; require '.var_export("$fw/libtlaniapbx.install.php", true).';'
	.' $f = new ReflectionFunction("__"); echo basename($f->getFileName());';
exec("$php -d error_reporting=-1 -r ".escapeshellarg($code).' 2>&1', $o2, $rc);
check('GUI order (gettextinc.php then the install library): loads, __() is gettextinc.php\'s',
	$rc === 0 && end($o2) === 'gettextinc.php', "rc=$rc ".implode(' | ', $o2));

echo $failures ? "$failures failure(s)\n" : "all passed\n";
exit($failures ? 1 : 0);
