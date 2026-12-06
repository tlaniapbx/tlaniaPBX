<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Filas huérfanas al eliminar rutas (validación manual beta.1, VM 110):
 * la barra de acciones (form_action_bar + pbxlib.js) envía action=delete al eliminar una ruta
 * entrante (display=did) o saliente (display=routing), pero los hooks de los módulos solo
 * reconocían delIncoming / delroute. Al eliminar la ruta quedaban filas en cidlookup_incoming,
 * superfecta_to_incoming, language_incoming, callrecording_module y pinset_usage.
 *
 * La prueba ejecuta las funciones reales de los módulos (cidlookup, superfecta, languages,
 * callrecording, pinsets y fax) con la clase real moduleHook, en el mismo orden que config.php
 * (install_hooks y luego process_hooks), contra una base de datos SQL real:
 *  - alta y edición de rutas con esas secciones siguen guardando sus valores;
 *  - eliminar con action=delete borra las filas de la ruta eliminada y no toca las de otra ruta;
 *  - action=delete en otra página del núcleo no toca la configuración de las rutas entrantes;
 *  - la limpieza de install.php de cada módulo borra solo filas cuya ruta ya no existe, es
 *    idempotente y no borra nada si la tabla de rutas no existe.
 *
 * Base de datos: SQLite en memoria (pdo_sqlite); otra con TLANIA_TEST_PDO_DSN, por ejemplo
 * TLANIA_TEST_PDO_DSN='mysql:unix_socket=/ruta/mysqld.sock;dbname=prueba'.
 * Uso: php tests/route_delete_orphans_test.php   (exit 1 ante cualquier FAIL)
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
set_error_handler(function ($errno, $errstr, $errfile, $errline) {
	check('no PHP warnings', false, "$errstr (".basename($errfile).":$errline)");
	return true;
});

/* ---- base de datos: adaptador mínimo con la interfaz de PEAR DB que usan los módulos ---- */
define('DB_FETCHMODE_ORDERED', 1);
define('DB_FETCHMODE_ASSOC', 2);
define('DB_OK', 1);
class DB_Error {
	private $m;
	function __construct($m) { $this->m = $m; }
	function getMessage() { return $this->m; }
	function getDebugInfo() { return $this->m; }
}
class DB {
	static function IsError($v) { return $v instanceof DB_Error; }
}
class PdoDB {
	public $pdo;
	function __construct($pdo) { $this->pdo = $pdo; }
	private function run($sql, $params) {
		$st = $this->pdo->prepare($sql);
		$st->execute(array_values(is_array($params) ? $params : array()));
		return $st;
	}
	function query($sql, $params = array()) {
		try { $this->run($sql, $params); return DB_OK; } catch (PDOException $e) { return new DB_Error($e->getMessage()); }
	}
	function getOne($sql, $params = array()) {
		try { $v = $this->run($sql, $params)->fetchColumn(); return $v === false ? null : $v; } catch (PDOException $e) { return new DB_Error($e->getMessage()); }
	}
	function getAll($sql, $a = array(), $b = null) {
		$mode = is_int($a) ? $a : (is_int($b) ? $b : DB_FETCHMODE_ORDERED);
		try { return $this->run($sql, is_array($a) ? $a : array())->fetchAll($mode === DB_FETCHMODE_ASSOC ? PDO::FETCH_ASSOC : PDO::FETCH_NUM); } catch (PDOException $e) { return new DB_Error($e->getMessage()); }
	}
	function escapeSimple($s) { return substr($this->pdo->quote((string)$s), 1, -1); }
	function IsError($v) { return DB::IsError($v); }
}
function sql($sql, $type = 'query', $fetchmode = null) {
	global $db;
	$r = $type === 'query' ? $db->query($sql) : $db->$type($sql, $fetchmode);
	if (DB::IsError($r)) {
		die_tlaniapbx($r->getMessage()."\n$sql");
	}
	return $r;
}
function q($s) { global $db; return $db->pdo->quote((string)$s); }
function die_tlaniapbx($m) { throw new RuntimeException($m); }
function __($s) { return $s; }
function _dgettext($d, $s) { return $s; }
function out($s) {}
function outn($s) {}
class modgettext {
	static function push_textdomain($d) {}
	static function pop_textdomain() {}
}

$dsn = getenv('TLANIA_TEST_PDO_DSN');
if ($dsn === false || $dsn === '') {
	if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		check('pdo_sqlite is available (or TLANIA_TEST_PDO_DSN is set)', false);
		exit(1);
	}
	$dsn = 'sqlite::memory:';
} elseif (strpos($dsn, 'sqlite:') !== 0 && preg_match('/(^|;)dbname=tlania_test\w*(;|$)/', $dsn) !== 1) {
	// la prueba borra y vuelve a crear incoming, outbound_routes y las tablas de los módulos: solo
	// se permite una base desechable cuyo nombre empiece con tlania_test, nunca la de una central
	check('TLANIA_TEST_PDO_DSN names a scratch database (dbname=tlania_test...)', false, $dsn);
	exit(1);
}
$pdo = new PDO($dsn, getenv('TLANIA_TEST_PDO_USER') ?: null, getenv('TLANIA_TEST_PDO_PASS') ?: null);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db = new PdoDB($pdo);
$sqlite = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';

function create_tables() {
	global $pdo, $sqlite;
	$auto = $sqlite ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'INTEGER PRIMARY KEY AUTO_INCREMENT';
	$tables = array(
		'incoming' => 'cidnum varchar(20), extension varchar(50) NOT NULL, destination varchar(50)',
		'outbound_routes' => "route_id $auto, name varchar(40)",
		'cidlookup_incoming' => 'cidlookup_id INT NOT NULL, extension VARCHAR(50), cidnum VARCHAR(30)',
		'superfecta_to_incoming' => "superfecta_to_incoming_id $auto, extension VARCHAR(50) DEFAULT NULL, cidnum VARCHAR(50) DEFAULT NULL, scheme VARCHAR(50) NOT NULL, UNIQUE (extension, cidnum)",
		'language_incoming' => 'extension varchar(50), cidnum varchar(50), language varchar(10)',
		'callrecording_module' => "extension varchar(50), cidnum varchar(50) default '', callrecording varchar(10), display varchar(20)",
		'pinset_usage' => 'pinsets_id INTEGER NOT NULL, dispname VARCHAR(30), foreign_id VARCHAR(30), PRIMARY KEY (dispname, foreign_id)',
		'fax_incoming' => 'cidnum varchar(20), extension varchar(50), detection varchar(20), detectionwait varchar(5), destination varchar(50), legacy_email varchar(50)',
	);
	foreach ($tables as $t => $cols) {
		$pdo->exec("DROP TABLE IF EXISTS $t");
		$pdo->exec("CREATE TABLE $t ($cols)");
	}
}
function rows($sql) {
	global $pdo;
	return $pdo->query($sql)->fetchAll(PDO::FETCH_NUM);
}
function count_rows($table, $where) {
	global $pdo;
	return (int)$pdo->query("SELECT COUNT(*) FROM $table WHERE $where")->fetchColumn();
}

/* ---- funciones reales de los módulos ---- */
function load_functions($file, $names) {
	global $repo;
	$src = file_get_contents("$repo/$file");
	foreach ($names as $fn) {
		if (preg_match('/^function '.$fn.'\s*\(.*?^\}/sm', $src, $m) !== 1) {
			check("$fn found in $file", false);
			exit(1);
		}
		eval($m[0]);
	}
}
load_functions('cidlookup/functions.inc.php', array('cidlookup_did_add', 'cidlookup_did_del', 'cidlookup_hookProcess_core'));
load_functions('superfecta/functions.inc.php', array('superfecta_hookProcess_core'));
load_functions('languages/functions.inc.php', array('languages_hook_core', 'languages_incoming_get', 'languages_incoming_update', 'languages_incoming_delete'));
load_functions('callrecording/functions.inc.php', array('callrecording_hook_core', 'callrecording_hookProcess_core', 'callrecording_adjustroute',
	'callrecording_display_get', 'callrecording_display_update', 'callrecording_display_delete'));
load_functions('pinsets/functions.inc.php', array('pinsets_hookProcess_core', 'pinsets_adjustroute'));
load_functions('fax/functions.inc.php', array('fax_hookProcess_core', 'fax_delete_incoming', 'fax_save_incoming'));
// Los formularios de estos módulos solo leen; la prueba no los dibuja.
function cidlookup_hook_core($itemid, $menuid) { return ''; }
function superfecta_hook_core($itemid, $menuid) { return ''; }
function pinsets_hook_core($itemid, $menuid) { return ''; }
function fax_hook_core($itemid, $menuid) { return ''; }
require "$repo/framework/amp_conf/htdocs/admin/libraries/moduleHook.class.php";

$active_modules = array();
foreach (array('core', 'callrecording', 'cidlookup', 'fax', 'languages', 'pinsets', 'superfecta') as $m) {
	$active_modules[$m] = array('rawname' => $m);
}
$_SESSION = array();
$tabindex = '';

// Una petición a config.php: los hooks se instalan y procesan antes de incluir la página del núcleo.
function post($request) {
	$_REQUEST = $request;
	$itemid = isset($request['extdisplay']) ? htmlspecialchars($request['extdisplay'], ENT_QUOTES) : '';
	$hook = new moduleHook;
	$hook->install_hooks($request['display'], 'core', $itemid);
	$hook->process_hooks($itemid, 'core', $request['display'], $request);
}
function did_form($ext, $action, $extra = array()) {
	return array_merge(array(
		'display' => 'did', 'action' => $action, 'extension' => $ext, 'cidnum' => '',
		'cidlookup_id' => '1', 'enable_superfecta' => 'yes', 'superfecta_scheme' => 'base',
		'language' => 'es', 'callrecording' => 'force', 'faxenabled' => 'true', 'faxdetection' => 'dahdi',
		'faxdetectionwait' => '4', 'Submit' => 'Submit',
	), $extra);
}
function did_settings($ext) {
	$w = "extension = '$ext' AND cidnum = ''";
	return array(
		'cidlookup' => rows("SELECT cidlookup_id FROM cidlookup_incoming WHERE $w"),
		'superfecta' => rows("SELECT scheme FROM superfecta_to_incoming WHERE $w"),
		'language' => rows("SELECT language FROM language_incoming WHERE $w"),
		'callrecording' => rows("SELECT callrecording FROM callrecording_module WHERE display = 'did' AND $w"),
		'fax' => rows("SELECT detection FROM fax_incoming WHERE $w"),
	);
}
function route_settings($id) {
	return array(
		'callrecording' => rows("SELECT callrecording FROM callrecording_module WHERE display = 'routing' AND extension = '$id'"),
		'pinsets' => rows("SELECT pinsets_id FROM pinset_usage WHERE dispname = 'routing' AND foreign_id = '$id'"),
	);
}

create_tables();

/* ---- rutas entrantes ---- */
post(did_form('5551000', 'addIncoming'));
post(did_form('5552000', 'addIncoming'));
check('adding an inbound route saves every section', did_settings('5551000') === array(
	'cidlookup' => array(array(1)), 'superfecta' => array(array('base')), 'language' => array(array('es')),
	'callrecording' => array(array('force')), 'fax' => array(array('dahdi'))), json_encode(did_settings('5551000')));

post(did_form('5551000', 'edtIncoming', array('extdisplay' => '5551000/', 'cidlookup_id' => '2', 'superfecta_scheme' => 'other',
	'language' => 'en', 'callrecording' => 'never', 'faxdetection' => 'sip')));
check('editing an inbound route updates every section', did_settings('5551000') === array(
	'cidlookup' => array(array(2)), 'superfecta' => array(array('other')), 'language' => array(array('en')),
	'callrecording' => array(array('never')), 'fax' => array(array('sip'))), json_encode(did_settings('5551000')));

// La barra de acciones envía el formulario completo con action=delete.
post(did_form('5551000', 'delete', array('extdisplay' => '5551000/', 'cidlookup_id' => '2', 'language' => 'en', 'callrecording' => 'never')));
$left = array_filter(did_settings('5551000'));
check('deleting an inbound route (action=delete) leaves no orphan rows', $left === array(), json_encode($left));
check('deleting an inbound route keeps the other route settings', count(array_filter(did_settings('5552000'))) === 5, json_encode(did_settings('5552000')));

// La misma clave enviada desde otra página del núcleo no es una ruta entrante.
post(array('display' => 'extensions', 'action' => 'delete', 'extdisplay' => '5552000/'));
check('action=delete on another core page keeps inbound route settings', count(array_filter(did_settings('5552000'))) === 5, json_encode(did_settings('5552000')));

// El enlace antiguo con action=delIncoming sigue funcionando.
post(array('display' => 'did', 'action' => 'delIncoming', 'extdisplay' => '5552000/'));
$left = array_filter(did_settings('5552000'));
unset($left['fax']); // fax solo borra al recibir el formulario de la ruta (sin cambios)
check('legacy action=delIncoming still deletes the module rows', $left === array(), json_encode($left));

/* ---- rutas salientes ---- */
// Alta: el route_id aún no existe; se guarda en la sesión y se inserta al volver de la redirección.
post(array('display' => 'routing', 'action' => 'addroute', 'extdisplay' => '', 'callrecording' => 'force', 'pinsets' => '1', 'Submit' => 'Submit'));
post(array('display' => 'routing', 'extdisplay' => '7'));
post(array('display' => 'routing', 'action' => 'addroute', 'extdisplay' => '', 'callrecording' => 'force', 'pinsets' => '1', 'Submit' => 'Submit'));
post(array('display' => 'routing', 'extdisplay' => '8'));
check('adding an outbound route saves call recording and PIN set', route_settings('7') === array(
	'callrecording' => array(array('force')), 'pinsets' => array(array(1))), json_encode(route_settings('7')));

post(array('display' => 'routing', 'action' => 'editroute', 'extdisplay' => '7', 'callrecording' => 'never', 'pinsets' => '2', 'Submit' => 'Submit'));
check('editing an outbound route updates call recording and PIN set', route_settings('7') === array(
	'callrecording' => array(array('never')), 'pinsets' => array(array(2))), json_encode(route_settings('7')));

post(array('display' => 'routing', 'action' => 'delete', 'extdisplay' => '7', 'callrecording' => 'never', 'pinsets' => '2'));
$left = array_filter(route_settings('7'));
check('deleting an outbound route (action=delete) leaves no orphan rows', $left === array(), json_encode($left));
check('deleting an outbound route keeps the other route settings', count(array_filter(route_settings('8'))) === 2, json_encode(route_settings('8')));

post(array('display' => 'routing', 'action' => 'delroute', 'extdisplay' => '8', 'callrecording' => 'force', 'pinsets' => '1'));
check('legacy action=delroute still deletes the module rows', array_filter(route_settings('8')) === array(), json_encode(route_settings('8')));

/* ---- limpieza en install.php ---- */
function run_cleanup($module) {
	global $repo, $db;
	$src = file_get_contents("$repo/$module/install.php");
	if (preg_match('#^// Inicio: limpieza de filas huérfanas.*?^// Fin: limpieza de filas huérfanas$#sm', $src, $m) !== 1) {
		check("$module/install.php has the orphan cleanup block", false);
		return;
	}
	eval($m[0]);
}
function seed() {
	global $pdo;
	create_tables();
	$pdo->exec("INSERT INTO incoming (extension, cidnum) VALUES ('5551000', ''), ('5553000', '777'), ('5554000', NULL)");
	$pdo->exec("INSERT INTO outbound_routes (route_id, name) VALUES (3, 'live')");
	foreach (array(array('5551000', "''"), array('5553000', "'777'"), array('5554000', "''"), array('9990000', "''"), array('5553000', "''")) as $k) {
		// vivas: 5551000/, 5553000/777, 5554000/ (NULL en incoming); huérfanas: 9990000/, 5553000/
		$pdo->exec("INSERT INTO cidlookup_incoming (cidlookup_id, extension, cidnum) VALUES (1, '$k[0]', $k[1])");
		$pdo->exec("INSERT INTO superfecta_to_incoming (extension, cidnum, scheme) VALUES ('$k[0]', $k[1], 'base')");
		$pdo->exec("INSERT INTO language_incoming (extension, cidnum, language) VALUES ('$k[0]', $k[1], 'es')");
		$pdo->exec("INSERT INTO callrecording_module (extension, cidnum, callrecording, display) VALUES ('$k[0]', $k[1], 'force', 'did')");
	}
	$pdo->exec("INSERT INTO callrecording_module (extension, cidnum, callrecording, display) VALUES ('3', '', 'force', 'routing'), ('4', '', 'force', 'routing'), ('4', '', 'force', 'other')");
	$pdo->exec("INSERT INTO pinset_usage (pinsets_id, dispname, foreign_id) VALUES (1, 'routing', '3'), (1, 'routing', '4'), (1, 'other', '4')");
}
function keys($sql) {
	$out = array();
	foreach (rows($sql) as $r) {
		$out[] = implode('/', $r);
	}
	sort($out);
	return $out;
}
$live = array('5551000/', '5553000/777', '5554000/');
$expected = array(
	'cidlookup' => array('cidlookup_incoming', "SELECT extension, cidnum FROM cidlookup_incoming", $live),
	'superfecta' => array('superfecta_to_incoming', "SELECT extension, cidnum FROM superfecta_to_incoming", $live),
	'languages' => array('language_incoming', "SELECT extension, cidnum FROM language_incoming", $live),
	'callrecording' => array('callrecording_module', "SELECT display, extension, cidnum FROM callrecording_module",
		array('did/5551000/', 'did/5553000/777', 'did/5554000/', 'other/4/', 'routing/3/')),
	'pinsets' => array('pinset_usage', "SELECT dispname, foreign_id FROM pinset_usage", array('other/4', 'routing/3')),
);
foreach ($expected as $module => $e) {
	list($table, $sql, $want) = $e;
	seed();
	run_cleanup($module);
	check("$module install deletes only orphan rows of $table", keys($sql) === $want, json_encode(keys($sql)));
	run_cleanup($module);
	check("$module install cleanup is idempotent", keys($sql) === $want, json_encode(keys($sql)));

	seed();
	$before = keys($sql);
	$pdo->exec('DROP TABLE incoming');
	$pdo->exec('DROP TABLE outbound_routes');
	run_cleanup($module);
	check("$module install deletes nothing when the route tables are missing", keys($sql) === $before, json_encode(keys($sql)));

	// tablas de rutas presentes pero vacías (p. ej. durante una restauración): no se borra nada
	seed();
	$before = keys($sql);
	$pdo->exec('DELETE FROM incoming');
	$pdo->exec('DELETE FROM outbound_routes');
	run_cleanup($module);
	check("$module install deletes nothing when the route tables are empty", keys($sql) === $before, json_encode(keys($sql)));
}

echo $failures ? "RESULT: $failures failed\n" : "RESULT: all passed\n";
exit($failures ? 1 : 0);
