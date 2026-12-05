<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Restos al eliminar una extensión, segunda parte (validación manual beta.1, sigue a
 * extension_delete_members_test.php): la barra de acciones envía action=delete al eliminar una
 * extensión (display=extensions o users), pero las funciones process de fax, dictate, languages y
 * digium_phones solo reconocían action=del. Al eliminar la extensión quedaba su fila en fax_users
 * y digium_phones reescribía sus ajustes (con los valores dp_* del formulario) en lugar de
 * borrarlos; dictate y languages no llamaban a su limpieza de ASTDB.
 *
 * La prueba ejecuta las funciones reales de los módulos (fax, dictate, languages y digium_phones,
 * incluido digium_phones::update_extension_settings) contra una base de datos SQL real y un ASTDB
 * en memoria:
 *  - eliminar con action=delete quita la extensión y no toca a las demás;
 *  - action=delete en otra página no quita ni escribe nada;
 *  - el enlace antiguo con action=del sigue funcionando;
 *  - alta y edición siguen guardando los ajustes.
 *
 * Base de datos: SQLite en memoria (pdo_sqlite); otra con TLANIA_TEST_PDO_DSN, por ejemplo
 * TLANIA_TEST_PDO_DSN='mysql:unix_socket=/ruta/mysqld.sock;dbname=tlania_test'
 * (solo bases desechables cuyo nombre empiece con tlania_test: la prueba borra y crea tablas).
 * Uso: php tests/extension_delete_remaining_hooks_test.php   (exit 1 ante cualquier FAIL)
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
function db_e($obj) {
	if (DB::IsError($obj)) {
		die_tlaniapbx($obj->getMessage());
	}
}
function die_tlaniapbx($m) { throw new RuntimeException($m); }
function fatal($m) { throw new RuntimeException($m); }
function __($s) { return $s; }
$reloads = 0;
function needreload() { global $reloads; $reloads++; }

$dsn = getenv('TLANIA_TEST_PDO_DSN');
if ($dsn === false || $dsn === '') {
	if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		check('pdo_sqlite is available (or TLANIA_TEST_PDO_DSN is set)', false);
		exit(1);
	}
	$dsn = 'sqlite::memory:';
} elseif (strpos($dsn, 'sqlite:') !== 0 && preg_match('/(^|;)dbname=tlania_test\w*(;|$)/', $dsn) !== 1) {
	// la prueba borra y vuelve a crear tablas de la central: solo una base desechable tlania_test*
	check('TLANIA_TEST_PDO_DSN names a scratch database (dbname=tlania_test...)', false, $dsn);
	exit(1);
}
$pdo = new PDO($dsn, getenv('TLANIA_TEST_PDO_USER') ?: null, getenv('TLANIA_TEST_PDO_PASS') ?: null);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db = new PdoDB($pdo);

/* ---- ASTDB en memoria con la interfaz de AGI_AsteriskManager que usan los módulos ---- */
class FakeAstman {
	public $db = array();
	function database_put($family, $key, $value) { $this->db["$family/$key"] = (string)$value; return true; }
	function database_get($family, $key) { return isset($this->db["$family/$key"]) ? $this->db["$family/$key"] : false; }
	// Como ast_db_deltree(): borra la clave misma y todo lo que cuelga de ella.
	function database_deltree($tree) {
		foreach (array_keys($this->db) as $k) {
			if ($k === $tree || strpos($k, "$tree/") === 0) {
				unset($this->db[$k]);
			}
		}
		return true;
	}
}
$astman = new FakeAstman;

/* ---- funciones reales de los módulos ---- */
function extract_function($file, $fn, $indent = '') {
	global $repo;
	$src = file_get_contents("$repo/$file");
	if (preg_match('/^'.$indent.'(public )?function '.$fn.'\s*\(.*?^'.$indent.'\}/sm', $src, $m) !== 1) {
		check("$fn found in $file", false);
		exit(1);
	}
	return $m[0];
}
function load_functions($file, $names) {
	foreach ($names as $fn) {
		eval(extract_function($file, $fn));
	}
}
load_functions('fax/functions.inc.php', array('fax_save_user', 'fax_delete_user', 'fax_configprocess'));
load_functions('dictate/functions.inc.php', array('dictate_safe_email', 'dictate_safe_format', 'dictate_update', 'dictate_del', 'dictate_configprocess'));
load_functions('languages/functions.inc.php', array('languages_user_get', 'languages_user_update', 'languages_user_del', 'languages_configprocess'));

// digium_phones carga su clase con require_once relativo a su archivo; la clase completa lee
// trece tablas al construirse, así que se arma una con el método real que escribe los ajustes.
$dp_src = extract_function('digium_phones/functions.inc.php', 'digium_phones_configprocess');
$dp_require = "require_once dirname(__FILE__).'/classes/digium_phones.php';";
check('digium_phones_configprocess loads its class as expected', strpos($dp_src, $dp_require) !== false);
eval(str_replace($dp_require, '', $dp_src));
eval('class digium_phones {
	function get_extension_settings($extension) {
		global $db;
		$rows = $db->getAll("SELECT keyword, val FROM digium_phones_extension_settings WHERE extension = ?", array($extension), DB_FETCHMODE_ASSOC);
		if (!$rows) {
			return null;
		}
		$line = array("extension" => $extension, "settings" => array());
		foreach ($rows as $r) {
			$line["settings"][$r["keyword"]] = $r["val"];
		}
		return $line;
	}
	'.extract_function('digium_phones/classes/digium_phones.php', 'update_extension_settings', "\t").'
}');

function create_tables() {
	global $pdo;
	$tables = array(
		'fax_users' => "user varchar(15) NOT NULL PRIMARY KEY, faxenabled varchar(10), faxemail text, faxattachformat varchar(10)",
		'digium_phones_extension_settings' => 'extension INT NOT NULL, keyword VARCHAR(30), val VARCHAR(255), PRIMARY KEY (extension, keyword)',
	);
	foreach ($tables as $t => $cols) {
		$pdo->exec("DROP TABLE IF EXISTS $t");
		$pdo->exec("CREATE TABLE $t ($cols)");
	}
}
function seed() {
	global $pdo, $astman, $reloads;
	create_tables();
	foreach (array('101', '102', '1010') as $ext) {
		$pdo->exec("INSERT INTO fax_users (user, faxenabled, faxemail, faxattachformat) VALUES ('$ext', 'true', 'fax$ext@ejemplo.mx', 'pdf')");
		$pdo->exec("INSERT INTO digium_phones_extension_settings (extension, keyword, val) VALUES ($ext, 'first_name', 'Nombre$ext'), ($ext, 'line_label', 'Linea$ext')");
		$astman->db["AMPUSER/$ext/dictate/enabled"] = 'enabled';
		$astman->db["AMPUSER/$ext/dictate/format"] = 'ogg';
		$astman->db["AMPUSER/$ext/dictate/email"] = "dict$ext@ejemplo.mx";
		$astman->db["AMPUSER/$ext/language"] = 'es';
	}
	$reloads = 0;
}
function col($sql) {
	global $pdo;
	$out = $pdo->query($sql)->fetchAll(PDO::FETCH_COLUMN, 0);
	sort($out);
	return $out;
}
// Dónde aparece cada extensión después de la petición.
function state() {
	global $astman;
	$keys = array_keys($astman->db);
	sort($keys);
	$astdb = array();
	foreach ($keys as $k) {
		$astdb[$k] = $astman->db[$k];
	}
	return array(
		'fax' => col("SELECT user || ':' || faxenabled || ':' || faxemail FROM fax_users"),
		'digium_phones' => col("SELECT extension || ':' || keyword || '=' || val FROM digium_phones_extension_settings"),
		'astdb' => $astdb,
	);
}

// Una petición a config.php: las funciones process que cada módulo registra para las páginas
// users y extensions (configpageinit), por prioridad: fax y digium_phones (1), dictate y languages (8).
$process = array('fax_configprocess', 'digium_phones_configprocess', 'dictate_configprocess', 'languages_configprocess');
function post($request) {
	global $process;
	$_REQUEST = $request;
	foreach ($process as $fn) {
		$fn();
	}
}
// El formulario completo de la extensión, tal como lo envía la barra de acciones.
function ext_form($display, $ext, $action) {
	return array('display' => $display, 'type' => 'setup', 'action' => $action, 'extdisplay' => $ext, 'extension' => $ext,
		'name' => 'Ana', 'tech' => 'pjsip', 'faxenabled' => 'true', 'faxemail' => "nuevo$ext@ejemplo.mx", 'faxattachformat' => 'pdf',
		'dictenabled' => 'enabled', 'dictformat' => 'wav', 'dictemail' => "nuevo$ext@ejemplo.mx", 'langcode' => 'en',
		'dp_first_name' => "Nombre$ext", 'dp_line_label' => "Linea$ext", 'dp_location' => 'Oficina');
}
seed();
$initial = state();
$without_101 = $initial;
$without_101['fax'] = array_values(array_filter($initial['fax'], function ($r) { return strpos($r, '101:') !== 0; }));
$without_101['digium_phones'] = array_values(array_filter($initial['digium_phones'], function ($r) { return strpos($r, '101:') !== 0; }));
foreach (array_keys($without_101['astdb']) as $k) {
	if (strpos($k, 'AMPUSER/101/') === 0) {
		unset($without_101['astdb'][$k]);
	}
}

/* ---- eliminar la extensión 101 con la barra de acciones ---- */
foreach (array('extensions', 'users') as $display) {
	seed();
	post(ext_form($display, '101', 'delete'));
	$got = state();
	foreach ($without_101 as $k => $want) {
		check("action=delete on display=$display removes extension 101 from $k", $got[$k] === $want, json_encode($got[$k]));
	}
}

/* ---- action=delete en otra página ---- */
foreach (array('routing', 'did', 'trunks', 'devices') as $display) {
	seed();
	// Las funciones process solo se registran en users y extensions; aun así no actúan en otra.
	post(ext_form($display, '101', 'delete'));
	check("action=delete on display=$display keeps extension 101 everywhere", state() === $initial, json_encode(state()));
}

/* ---- el enlace antiguo con action=del ---- */
seed();
post(array('display' => 'extensions', 'type' => 'setup', 'action' => 'del', 'extdisplay' => '101'));
check('legacy action=del still removes extension 101 everywhere', state() === $without_101, json_encode(state()));

/* ---- alta y edición siguen funcionando ---- */
seed();
post(ext_form('extensions', '102', 'edit'));
$got = state();
check('editing an extension saves its fax settings', in_array('102:true:nuevo102@ejemplo.mx', $got['fax'], true), json_encode($got['fax']));
check('editing an extension saves its dictation and language settings', $got['astdb']['AMPUSER/102/dictate/format'] === 'wav'
	&& $got['astdb']['AMPUSER/102/dictate/email'] === 'nuevo102@ejemplo.mx' && $got['astdb']['AMPUSER/102/language'] === 'en', json_encode($got['astdb']));
check('editing an extension saves its Digium phone settings', array_values(preg_grep('/^102:/', $got['digium_phones']))
	=== array('102:first_name=Nombre102', '102:line_label=Linea102', '102:location=Oficina'), json_encode($got['digium_phones']));
check('editing an extension keeps the other extensions', array_values(preg_grep('/^10(1|10):/', $got['digium_phones']))
	=== array_values(preg_grep('/^10(1|10):/', $initial['digium_phones'])), json_encode($got['digium_phones']));

$form = ext_form('extensions', '', 'add');
$form['extension'] = '103';
post($form);
$got = state();
check('adding an extension saves its dictation, language and Digium phone settings', $got['astdb']['AMPUSER/103/language'] === 'en'
	&& $got['astdb']['AMPUSER/103/dictate/enabled'] === 'enabled' && in_array('103:location=Oficina', $got['digium_phones'], true), json_encode($got));

echo $failures ? "RESULT: $failures failed\n" : "RESULT: all passed\n";
exit($failures ? 1 : 0);
