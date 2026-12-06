<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Logotipo de la barra de menú de /admin/ (BRAND_IMAGE_TANGO_LEFT) tras quitar los temas tania, tania2 y tania3:
 *  - una instalación nueva nace con el emblema del tema tlania (initial_settings.csv);
 *  - un sistema actualizado guarda el valor anterior ../themes/tania3/images/tania/tania-mark.png (ya no existe);
 *    tlaniapbx_settings_init(), que install_amp ejecuta en cada actualización, lo cambia por el emblema;
 *  - el cambio es idempotente y un logotipo propio del administrador se respeta.
 * Uso: php -d error_reporting=-1 framework/tests/brand_logo_upgrade_test.php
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
$OLD = '../themes/tania3/images/tania/tania-mark.png';
$NEW = '../themes/tlania/images/tlania/logo/emblema.svg';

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

require_once "$fw/libtlaniapbx.install.php";
require_once "$lib/tlaniapbx_conf.class.php";

$db = new FakeDB();
$db->pdo->exec("CREATE TABLE tlaniapbx_settings (keyword varchar(50) PRIMARY KEY NOT NULL, value varchar(255),
	name varchar(80), level tinyint(1), description TEXT, type varchar(25), options TEXT, defaultval varchar(255),
	readonly tinyint(1), hidden tinyint(1), category varchar(50), module varchar(25), emptyok tinyint(1), sortorder INTEGER)");
$amp_conf = array();
chdir($fw);

/* un proceso nuevo de install_amp: la clase vuelve a leer la tabla */
function run_install_amp() {
	$o =& tlaniapbx_conf::create();
	$o->db_conf_store = array();
	$o->conf = array();
	$o->__construct();
	tlaniapbx_settings_init(true);
}
function logo() { global $db; return $db->getOne("SELECT value FROM tlaniapbx_settings WHERE keyword = 'BRAND_IMAGE_TANGO_LEFT'"); }

tlaniapbx_settings_init(true);
check('new install: BRAND_IMAGE_TANGO_LEFT is the tlania emblem', logo() === $NEW, (string)logo());

$db->pdo->exec("UPDATE tlaniapbx_settings SET value = '$OLD', defaultval = '$OLD' WHERE keyword = 'BRAND_IMAGE_TANGO_LEFT'");
check('fixture: upgraded system keeps the removed tania3 mark', logo() === $OLD);
run_install_amp();
check('upgrade: the removed tania3 mark becomes the tlania emblem', logo() === $NEW, (string)logo());
check('upgrade: the default value is the tlania emblem too',
	$db->getOne("SELECT defaultval FROM tlaniapbx_settings WHERE keyword = 'BRAND_IMAGE_TANGO_LEFT'") === $NEW);
run_install_amp();
check('upgrade again: the value stays the tlania emblem (idempotent)', logo() === $NEW, (string)logo());

$db->pdo->exec("UPDATE tlaniapbx_settings SET value = 'custom/logo.png' WHERE keyword = 'BRAND_IMAGE_TANGO_LEFT'");
run_install_amp();
check('upgrade: an administrator logo is kept', logo() === 'custom/logo.png', (string)logo());

echo $failures ? "$failures failure(s)\n" : "all passed\n";
exit($failures ? 1 : 0);
