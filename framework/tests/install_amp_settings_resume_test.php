<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * install_amp killed partway (power loss, kill -9) can leave tlaniapbx_settings present but empty
 * or only partly filled: commit_conf_settings() writes one REPLACE per setting with autocommit.
 * The old guard (SELECT count(*) < 5) took a partly filled table for an initialized one, so the
 * next run asked tlaniapbx_setting for settings that did not exist yet (7 "Unknown Setting"
 * errors, exit 10) and only the run after that succeeded (T17.3, power-loss test).
 * Now install_amp reads tlaniapbx_settings_state(): the table counts as initialized only when
 * every keyword of initial_settings.csv is present. Otherwise the run takes the "not initialized
 * yet" path (values from amportal.conf), tlaniapbx_settings_init() fills the missing defaults
 * idempotently and keeps every value already stored, and the --set-tlaniapbx-settings import
 * (tlaniapbx_settings_import()) only fills keywords that were missing before the run.
 * The real tlaniapbx_conf class runs over a PDO SQLite stand-in for PEAR DB.
 * Usage: php -d error_reporting=-1 framework/tests/install_amp_settings_resume_test.php
 */
error_reporting(E_ALL);
$failures = 0;
function check($name, $ok, $detail = '') {
	global $failures;
	echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
	if (!$ok) $failures++;
}
$fw = dirname(__DIR__);
function fn_source($file, $name) {
	return preg_match('/^function '.preg_quote($name, '/').'\(.*?^}$/ms', file_get_contents($file), $m) ? $m[0] : '';
}

/* --- minimal PEAR DB over PDO SQLite ------------------------------------------------------ */
define('DB_FETCHMODE_ASSOC', 2);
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
	function tableInfo($t) {
		$r = $this->run("PRAGMA table_info($t)");
		$rows = DB::IsError($r) ? array() : $r->fetchAll(PDO::FETCH_ASSOC);
		return $rows ? $rows : new DB_Error("no table $t");
	}
	function prepare($sql) { return $sql; }
	function executeMultiple($sql, $rows) {
		foreach ($rows as $row) { $r = $this->run($sql, $row); if (DB::IsError($r)) return $r; }
		return DB_OK;
	}
	function escapeSimple($s) { return str_replace("'", "''", $s); }
}
define('DB_OK', 1);
function __($s) { return $s; }
function die_tlaniapbx($t, $e = '') { throw new RuntimeException("die_tlaniapbx: $t $e"); }
function out($s) {}
function outn($s) {}

require_once "$fw/amp_conf/htdocs/admin/libraries/tlaniapbx_conf.class.php";
$lib = "$fw/libtlaniapbx.install.php";
foreach (array('module_repo_points_to_old_upstream', 'tlaniapbx_settings_init', 'tlaniapbx_settings_state', 'tlaniapbx_settings_import') as $f) {
	$src = fn_source($lib, $f);
	check("libtlaniapbx.install.php defines $f()", $src !== '');
	if ($src !== '') eval($src);
}
if (!function_exists('tlaniapbx_settings_state') || !function_exists('tlaniapbx_settings_import')) {
	echo "$failures failure(s)\n";
	exit(1);
}

$csv = array_map(function ($l) { return str_getcsv($l, ',', '"', '\\'); }, file("$fw/initial_settings.csv"));
$defaults = array();
foreach ($csv as $r) $defaults[$r[1]] = $r;
$before_init = array('AMPASTERISKWEBGROUP', 'AMPASTERISKWEBUSER', 'AMPASTERISKGROUP', 'AMPASTERISKUSER',
	'AMPDEVGROUP', 'AMPDEVUSER', 'ASTMANAGERHOST');
foreach ($before_init as $k) check("initial_settings.csv defines $k (install_amp sets it before init)", isset($defaults[$k]));

/* a fresh DB with the newinstall.sql table: the constructor reads it, init commits through it */
function fresh_db() {
	global $db, $amp_conf, $fw;
	$db = new FakeDB();
	$db->pdo->exec("CREATE TABLE tlaniapbx_settings (keyword varchar(50) PRIMARY KEY NOT NULL, value varchar(255),
		name varchar(80), level tinyint(1), description TEXT, type varchar(25), options TEXT, defaultval varchar(255),
		readonly tinyint(1), hidden tinyint(1), category varchar(50), module varchar(25), emptyok tinyint(1), sortorder INTEGER)");
	$amp_conf = array();
	return $db;
}
/* tlaniapbx_conf::create() keeps one object per process: reload it as a new install_amp process would */
function new_process() {
	$o =& tlaniapbx_conf::create();
	$o->db_conf_store = array();
	$o->conf = array();
	$o->__construct();
}
/* a run of install_amp: a new tlaniapbx_conf object (the class keeps one per process), then init */
function run_init() {
	global $fw;
	new_process();
	$cwd = getcwd(); chdir($fw);
	try { tlaniapbx_settings_init(true); } finally { chdir($cwd); }
}
function stored() {
	global $db;
	$out = array();
	foreach ($db->getAll('SELECT keyword, value FROM tlaniapbx_settings') as $r) $out[$r['keyword']] = $r['value'];
	return $out;
}
/* the rows a killed first run left: what tlaniapbx_settings_init() writes, cut after $n rows */
function partial_rows($n) {
	global $db;
	fresh_db();
	run_init();
	$keep = array_slice(array_keys(stored()), 0, $n);
	$db->pdo->exec("DELETE FROM tlaniapbx_settings WHERE keyword NOT IN ('".implode("','", $keep)."')");
	return $keep;
}

/* --- 1. a table that is missing, empty, partial or complete ----------------------------------- */
$db = new FakeDB();
$amp_conf = array();
check('missing table: state is false (not initialized)', tlaniapbx_settings_state() === false);

fresh_db();
chdir($fw);
$s = tlaniapbx_settings_state();
check('empty table: not initialized, every csv keyword missing',
	is_array($s) && $s['initialized'] === false && $s['present'] === array() && count($s['missing']) == count($defaults),
	json_encode($s === false ? false : array($s['initialized'], count($s['present']), count($s['missing']))));

/* the T17.3 state: more than 5 rows (the old guard said "initialized") but not the user settings */
$keep = partial_rows(40);
$db->pdo->exec("DELETE FROM tlaniapbx_settings WHERE keyword IN ('".implode("','", $before_init)."')");
$admin_key = $db->getOne("SELECT keyword FROM tlaniapbx_settings WHERE type = 'text' ORDER BY keyword LIMIT 1");
$db->pdo->exec("UPDATE tlaniapbx_settings SET value = 'kept-by-admin' WHERE keyword = '$admin_key'");
$present = array_keys(stored());
check('partial table holds more than 5 rows (old count(*) >= 5 guard would skip init)', count($present) > 5, count($present));
$s = tlaniapbx_settings_state();
check('partial table: not initialized', is_array($s) && $s['initialized'] === false);
check('partial table: the user/group settings install_amp needs are reported missing',
	is_array($s) && !array_diff($before_init, $s['missing']), json_encode($s ? $s['missing'] : null));
check('partial table: present lists exactly the stored keywords',
	is_array($s) && !array_diff($present, $s['present']) && !array_diff($s['present'], $present));

/* --- 2. the next run fills every default and keeps every stored value ------------------------- */
$prev = stored();
run_init();
$after = stored();
$missing = array_diff(array_keys($defaults), array_keys($after));
check('resumed run: every initial_settings.csv keyword present after init', !$missing, implode(',', $missing));
$changed = array();
foreach ($prev as $k => $v) if ($after[$k] !== $v) $changed[] = "$k: $v -> {$after[$k]}";
check('resumed run: no stored value changed', !$changed, implode('; ', $changed));
check('resumed run: an administrator value in a partial table is kept', $after[$admin_key] === 'kept-by-admin');
$s = tlaniapbx_settings_state();
check('resumed run: the table now counts as initialized', is_array($s) && $s['initialized'] === true && !$s['missing']);

/* a second run over the complete table changes nothing (idempotent) */
run_init();
$again = stored(); ksort($again); ksort($after);
check('second run over a complete table: same rows and values', $again === $after, json_encode(array_diff_assoc($again, $after)).json_encode(array_diff_assoc($after, $again)));

/* an empty table (first run killed before any row) also ends complete */
fresh_db();
run_init();
check('empty table: init writes every csv default', !array_diff(array_keys($defaults), array_keys(stored())));

/* a partial table of fewer than 5 rows */
partial_rows(3);
$s = tlaniapbx_settings_state();
check('3-row table: not initialized', is_array($s) && $s['initialized'] === false);
run_init();
check('3-row table: init completes it', !array_diff(array_keys($defaults), array_keys(stored())));

/* --- 3. --set-tlaniapbx-settings import: fills what was missing, never overwrites ------------- */
fresh_db();
run_init();
$db->pdo->exec("UPDATE tlaniapbx_settings SET value = 'admin-value' WHERE keyword = 'AMPASTERISKUSER'");
$db->pdo->exec("DELETE FROM tlaniapbx_settings WHERE keyword = 'AMPDEVUSER'");
$s = tlaniapbx_settings_state();
check('complete table minus one keyword: not initialized', is_array($s) && $s['initialized'] === false && $s['missing'] === array('AMPDEVUSER'));
run_init();
new_process();
$set = tlaniapbx_settings_import(array('AMPASTERISKUSER' => 'from-amportal', 'AMPDEVUSER' => 'devuser', 'NOSUCHSETTING' => 'x'), $s['present']);
$now = stored();
check('import: a value stored before the run is kept', $now['AMPASTERISKUSER'] === 'admin-value', $now['AMPASTERISKUSER']);
check('import: a keyword missing before the run takes the amportal.conf value', $now['AMPDEVUSER'] === 'devuser', $now['AMPDEVUSER']);
check('import: reports what it set', $set === array('AMPDEVUSER'), json_encode($set));
check('import: an unknown keyword is not created', !isset($now['NOSUCHSETTING']));
$fresh = tlaniapbx_settings_import(array('AMPASTERISKUSER' => 'from-amportal'), array());
check('import on a fresh install (nothing present before): amportal.conf value applied',
	stored()['AMPASTERISKUSER'] === 'from-amportal' && $fresh === array('AMPASTERISKUSER'));

/* --- 4. install_amp uses the state, not count(*) ---------------------------------------------- */
$ia = file_get_contents("$fw/install_amp");
check('install_amp: no count(*) < 5 guard any more', strpos($ia, '$num_settings < 5') === false);
check('install_amp: the guard reads tlaniapbx_settings_state()',
	preg_match('/\$settings_state = tlaniapbx_settings_state\(\);\s*\n\s*\$force_amportal_conf = \$settings_state === false \|\| !\$settings_state\[\'initialized\'\];/', $ia) === 1);
check('install_amp: the amportal.conf import goes through tlaniapbx_settings_import() with the keywords present before the run',
	preg_match('/tlaniapbx_settings_import\(\$amp_conf_file, \$settings_state === false \? array\(\) : \$settings_state\[\'present\'\]\)/', $ia) === 1);

echo $failures ? "$failures failure(s)\n" : "all passed\n";
exit($failures ? 1 : 0);
