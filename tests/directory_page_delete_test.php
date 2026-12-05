<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Eliminar un directorio desde su propia página (validación manual beta.1):
 * el botón «Eliminar» de la barra de acciones (form_action_bar + pbxlib.js) envía
 * action=delete, pero directory_configprocess solo leía el parámetro id; si la petición
 * no lo traía con valor (la página identifica el directorio con extdisplay, como la lista
 * lateral y los enlaces de uso), directory_delete ejecutaba
 * «DELETE FROM directory_entries WHERE id = » y la página terminaba en FATAL.
 *
 * La prueba ejecuta las funciones reales del módulo directory contra una base de datos SQL real:
 *  - action=delete con id o solo con extdisplay quita el directorio y sus entradas, y no toca otro;
 *  - si era el directorio predeterminado, se quita esa preferencia; si no, se conserva;
 *  - un id vacío o no numérico no ejecuta ninguna consulta ni borra nada;
 *  - guardar (action=edit) sigue funcionando como antes.
 *
 * Base de datos: SQLite en memoria (pdo_sqlite); otra con TLANIA_TEST_PDO_DSN, por ejemplo
 * TLANIA_TEST_PDO_DSN='mysql:unix_socket=/ruta/mysqld.sock;dbname=tlania_test'
 * (solo bases desechables cuyo nombre empiece con tlania_test: la prueba borra y crea tablas).
 * Uso: php tests/directory_page_delete_test.php   (exit 1 ante cualquier FAIL)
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
	public $log = array();
	function __construct($pdo) { $this->pdo = $pdo; }
	private function run($sql, $params) {
		$this->log[] = $sql;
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
	function getRow($sql, $a = array(), $b = null) {
		$mode = is_int($a) ? $a : (is_int($b) ? $b : DB_FETCHMODE_ORDERED);
		try { $r = $this->run($sql, is_array($a) ? $a : array())->fetch($mode === DB_FETCHMODE_ASSOC ? PDO::FETCH_ASSOC : PDO::FETCH_NUM); return $r === false ? null : $r; } catch (PDOException $e) { return new DB_Error($e->getMessage()); }
	}
	function getAll($sql, $a = array(), $b = null) {
		$mode = is_int($a) ? $a : (is_int($b) ? $b : DB_FETCHMODE_ORDERED);
		try { return $this->run($sql, is_array($a) ? $a : array())->fetchAll($mode === DB_FETCHMODE_ASSOC ? PDO::FETCH_ASSOC : PDO::FETCH_NUM); } catch (PDOException $e) { return new DB_Error($e->getMessage()); }
	}
	function escapeSimple($s) { return substr($this->pdo->quote((string)$s), 1, -1); }
	function insert_id() { return $this->pdo->lastInsertId(); }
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
function die_tlaniapbx($m) { throw new RuntimeException($m); }
function __($s) { return $s; }
function _dgettext($d, $s) { return $s; }
$reloads = 0;
function needreload() { global $reloads; $reloads++; }
$redirects = array();
function redirect_standard_continue() { global $redirects; $redirects[] = 'continue'; }
function redirect_standard() { global $redirects; $redirects[] = 'standard'; }
class fwmsg {
	static function set_dest($d) {}
}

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
$amp_conf = array('AMPDBENGINE' => 'sqlite3');

/* ---- funciones reales del módulo ---- */
$src = file_get_contents("$repo/directory/functions.inc.php");
foreach (array('directory_configprocess', 'directory_delete', 'directory_get_default_dir', 'directory_save_default_dir',
	'directory_save_dir_details', 'directory_save_dir_entries', 'directory_getdest',
	'directory_get_dir_entries', 'directory_get_dir_details', 'directory_clean_id') as $fn) {
	if (preg_match('/^function '.$fn.'\s*\(.*?^\}/sm', $src, $m) !== 1) {
		check("$fn found in directory/functions.inc.php", false);
		exit(1);
	}
	eval($m[0]);
}

function seed($default_dir) {
	global $pdo, $db, $reloads, $redirects, $_SESSION;
	$tables = array(
		'directory_details' => 'id INTEGER PRIMARY KEY NOT NULL, dirname varchar(50), description varchar(150), announcement INT,
			callid_prefix varchar(10), alert_info varchar(50), repeat_loops varchar(3), repeat_recording INT,
			invalid_recording INT, invalid_destination varchar(50), retivr varchar(5), say_extension varchar(5)',
		'directory_entries' => "id INT NOT NULL, e_id INTEGER, name varchar(50), type varchar(25), foreign_id varchar(25),
			audio varchar(50), dial varchar(50) default ''",
		'admin' => 'variable varchar(20) NOT NULL PRIMARY KEY, value varchar(80) NOT NULL',
	);
	foreach ($tables as $t => $cols) {
		$pdo->exec("DROP TABLE IF EXISTS $t");
		$pdo->exec("CREATE TABLE $t ($cols)");
	}
	$pdo->exec("INSERT INTO directory_details (id, dirname) VALUES (1, 'Ventas'), (2, 'Soporte')");
	$pdo->exec("INSERT INTO directory_entries (id, e_id, name, type, foreign_id, audio) VALUES
		(1, 1, '', 'user', '101', 'vm'), (1, 2, 'Caja', 'custom', '', 'tts'), (2, 1, '', 'user', '102', 'vm')");
	if ($default_dir !== '') {
		$pdo->exec("INSERT INTO admin (variable, value) VALUES ('default_directory', '$default_dir')");
	}
	$db->log = array();
	$reloads = 0;
	$redirects = array();
	$_SESSION = array();
}
function count_rows($table, $id) {
	global $pdo;
	return (int)$pdo->query("SELECT COUNT(*) FROM $table WHERE id = ".(int)$id)->fetchColumn();
}
function default_dir() {
	global $pdo;
	$v = $pdo->query("SELECT value FROM admin WHERE variable = 'default_directory'")->fetchColumn();
	return $v === false ? '' : $v;
}
// Simula la petición POST del formulario de la página del directorio.
function post($request) {
	global $db;
	$_REQUEST = array_merge(array('display' => 'directory', 'type' => 'setup'), $request);
	try {
		directory_configprocess();
		return '';
	} catch (RuntimeException $e) {
		return $e->getMessage();
	}
}
function data_deletes() {
	global $db;
	return array_values(array_filter($db->log, function ($s) { return stripos($s, 'DELETE FROM directory_') === 0; }));
}

/* ---- action=delete desde la barra de acciones, identificado por extdisplay ---- */
seed('1');
$err = post(array('action' => 'delete', 'extdisplay' => '1', 'id' => ''));
check('delete with extdisplay=1 and empty id runs no failing query', $err === '', $err);
check('delete with extdisplay: directory 1 removed from directory_details', count_rows('directory_details', 1) === 0);
check('delete with extdisplay: entries of directory 1 removed', count_rows('directory_entries', 1) === 0);
check('delete with extdisplay: directory 2 and its entries intact',
	count_rows('directory_details', 2) === 1 && count_rows('directory_entries', 2) === 1);
check('delete of the default directory clears the default_directory setting', default_dir() === '', default_dir());
check('delete with extdisplay asks for a reload and shows the deleted message',
	$reloads === 1 && isset($_SESSION['msg']) && base64_decode($_SESSION['msg']) === 'Item has been deleted');

seed('2');
$err = post(array('action' => 'delete', 'extdisplay' => '1'));
check('delete with only extdisplay (no id parameter) removes directory 1',
	$err === '' && count_rows('directory_details', 1) === 0 && count_rows('directory_entries', 1) === 0, $err);
check('delete of another directory keeps the default_directory setting', default_dir() === '2', default_dir());

/* ---- el formulario completo (id y extdisplay) sigue funcionando ---- */
seed('');
$err = post(array('action' => 'delete', 'extdisplay' => '2', 'id' => '2'));
check('delete with id=2 and extdisplay=2 removes directory 2 and its entries',
	$err === '' && count_rows('directory_details', 2) === 0 && count_rows('directory_entries', 2) === 0, $err);
check('delete with id=2 leaves directory 1 and its two entries',
	count_rows('directory_details', 1) === 1 && count_rows('directory_entries', 1) === 2);
check('delete always redirects back to the module page', $redirects === array('continue'), json_encode($redirects));

/* ---- id vacío o no numérico: ninguna consulta, nada borrado ---- */
foreach (array(
	'empty id and extdisplay' => array('action' => 'delete', 'id' => '', 'extdisplay' => ''),
	'no id parameters' => array('action' => 'delete'),
	'non-numeric id' => array('action' => 'delete', 'id' => '1 OR 1=1', 'extdisplay' => ''),
	'non-numeric extdisplay' => array('action' => 'delete', 'extdisplay' => '1 OR 1=1'),
) as $case => $request) {
	seed('1');
	$err = post($request);
	check("$case: no exception", $err === '', $err);
	check("$case: no DELETE query is run", data_deletes() === array(), json_encode(data_deletes()));
	check("$case: both directories and their entries intact",
		count_rows('directory_details', 1) === 1 && count_rows('directory_entries', 1) === 2
		&& count_rows('directory_details', 2) === 1 && count_rows('directory_entries', 2) === 1);
	check("$case: default directory kept and no reload", default_dir() === '1' && $reloads === 0);
	check("$case: still redirects back to the module page", $redirects === array('continue'), json_encode($redirects));
}

seed('');
$err = '';
try {
	directory_delete('');
} catch (RuntimeException $e) {
	$err = $e->getMessage();
}
check('directory_delete with an empty id runs no query', $err === '' && data_deletes() === array(), $err);

/* ---- guardar (action=edit) se comporta como antes ---- */
seed('');
$err = post(array('action' => 'edit', 'id' => '2', 'extdisplay' => '2', 'dirname' => 'Soporte técnico',
	'description' => '', 'announcement' => '0', 'callid_prefix' => '', 'alert_info' => '', 'repeat_loops' => '2',
	'repeat_recording' => '0', 'invalid_recording' => '0', 'invalid_destination' => 'goto0', 'goto0' => '',
	'retivr' => '', 'say_extension' => '', 'def_dir' => '1',
	'entries' => array(1 => array('foreign_id' => '103', 'name' => '', 'audio' => 'vm', 'num' => ''))));
check('edit still saves the directory name', $err === ''
	&& $pdo->query('SELECT dirname FROM directory_details WHERE id = 2')->fetchColumn() === 'Soporte técnico', $err);
check('edit still replaces the entries', $pdo->query('SELECT foreign_id FROM directory_entries WHERE id = 2')->fetchAll(PDO::FETCH_COLUMN) === array('103'));
check('edit with def_dir=1 still makes it the default directory', default_dir() === '2', default_dir());
check('edit leaves directory 1 intact', count_rows('directory_details', 1) === 1 && count_rows('directory_entries', 1) === 2);

/* ---- ids no numéricos en guardar y leer: nunca llegan al SQL ---- */
seed('');
$pdo->exec('CREATE TABLE IF NOT EXISTS users (extension varchar(20), name varchar(50))');
$err = '';
try {
	directory_save_dir_entries('1 OR 1=1', array(1 => array('foreign_id' => '103', 'name' => '', 'audio' => 'vm', 'num' => '')));
} catch (RuntimeException $e) {
	$err = $e->getMessage();
}
check('saving entries with a non-numeric id deletes no entries', $err === ''
	&& count_rows('directory_entries', 1) === 2 && count_rows('directory_entries', 2) > 0, $err);
check('reading entries with a non-numeric id returns nothing', directory_get_dir_entries('1 OR 1=1') === array());
check('reading details with a non-numeric id returns nothing', empty(directory_get_dir_details('0 OR 1=1')));
check('reading details and entries of directory 1 still works',
	(string)(directory_get_dir_details('1')['id'] ?? '') === '1' && count(directory_get_dir_entries('1')) === 2);

echo $failures === 0 ? "OK\n" : "$failures failure(s)\n";
exit($failures === 0 ? 0 : 1);
