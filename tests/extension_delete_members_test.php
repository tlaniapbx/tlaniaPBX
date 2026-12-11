<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Restos al eliminar una extensión (validación manual beta.1):
 * la barra de acciones (form_action_bar + pbxlib.js) envía action=delete al eliminar una
 * extensión (display=extensions o users; dispositivo: display=devices), pero los hooks de varios
 * módulos solo reconocían action=del. Al eliminar la extensión quedaba como agente estático de las
 * colas, en la lista de los grupos de timbrado, con su buzón en voicemail.conf, en los grupos de
 * difusión de buzón, en el directorio, en los grupos de voceo y como extensión de su usuario de
 * userman.
 *
 * La prueba ejecuta las funciones reales de los módulos (queues, ringgroups, voicemail, vmblast,
 * directory, paging y userman); los hooks del núcleo pasan por la clase real moduleHook, en el
 * mismo orden que config.php (install_hooks y luego process_hooks), contra una base de datos SQL
 * real:
 *  - eliminar con action=delete quita la extensión y no toca a las demás;
 *  - action=delete en otra página del núcleo (una ruta con el mismo número) no quita nada;
 *  - el enlace antiguo con action=del sigue funcionando;
 *  - alta y edición siguen guardando la pertenencia a los grupos predeterminados.
 *
 * Base de datos: SQLite en memoria (pdo_sqlite); otra con TLANIA_TEST_PDO_DSN, por ejemplo
 * TLANIA_TEST_PDO_DSN='mysql:unix_socket=/ruta/mysqld.sock;dbname=tlania_test'
 * (solo bases desechables cuyo nombre empiece con tlania_test: la prueba borra y crea tablas).
 * Uso: php tests/extension_delete_members_test.php   (exit 1 ante cualquier FAIL)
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
	function getRow($sql, $a = array(), $b = null) {
		$mode = is_int($a) ? $a : (is_int($b) ? $b : DB_FETCHMODE_ORDERED);
		try { $r = $this->run($sql, is_array($a) ? $a : array())->fetch($mode === DB_FETCHMODE_ASSOC ? PDO::FETCH_ASSOC : PDO::FETCH_NUM); return $r === false ? null : $r; } catch (PDOException $e) { return new DB_Error($e->getMessage()); }
	}
	function getAll($sql, $a = array(), $b = null) {
		$mode = is_int($a) ? $a : (is_int($b) ? $b : DB_FETCHMODE_ORDERED);
		try { return $this->run($sql, is_array($a) ? $a : array())->fetchAll($mode === DB_FETCHMODE_ASSOC ? PDO::FETCH_ASSOC : PDO::FETCH_NUM); } catch (PDOException $e) { return new DB_Error($e->getMessage()); }
	}
	function getCol($sql, $col = 0, $params = array()) {
		try { return $this->run($sql, $params)->fetchAll(PDO::FETCH_COLUMN, $col); } catch (PDOException $e) { return new DB_Error($e->getMessage()); }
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
function die_tlaniapbx($m) { throw new RuntimeException($m); }
function __($s) { return $s; }
function _dgettext($d, $s) { return $s; }
function needreload() {}
function checkRange($extension) { return true; }
function framework_check_extension_usage($ext) { return array(); }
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
	// la prueba borra y vuelve a crear tablas de la central: solo una base desechable tlania_test*
	check('TLANIA_TEST_PDO_DSN names a scratch database (dbname=tlania_test...)', false, $dsn);
	exit(1);
}
$pdo = new PDO($dsn, getenv('TLANIA_TEST_PDO_USER') ?: null, getenv('TLANIA_TEST_PDO_PASS') ?: null);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db = new PdoDB($pdo);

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
load_functions('queues/functions.inc.php', array('queues_get_members'));
load_functions('queues/functions.inc/hook_core.php', array('queues_hook_core', 'queues_hookProcess_core'));
load_functions('ringgroups/functions.inc.php', array('ringgroups_list', 'ringgroups_get_extensions', 'ringgroups_update_extensions',
	'ringgroups_hook_core', 'ringgroups_hookProcess_core'));
load_functions('voicemail/functions.inc.php', array('voicemail_configprocess'));
load_functions('vmblast/functions.inc.php', array('vmblast_set_default', 'vmblast_configprocess'));
load_functions('directory/functions.inc.php', array('directory_get_default_dir', 'directory_set_default', 'directory_configprocess_exten'));
load_functions('paging/functions.inc.php', array('paging_set_default', 'paging_configprocess'));
load_functions('userman/functions.inc/guihooks.php', array('userman_configprocess'));
require "$repo/framework/amp_conf/htdocs/admin/libraries/moduleHook.class.php";

// voicemail.conf y el directorio de mensajes viven fuera de la base de datos: se anotan las llamadas.
$vm_calls = array();
function voicemail_mailbox_remove($mbox) { global $vm_calls; $vm_calls[] = "remove $mbox"; return true; }
function voicemail_mailbox_del($mbox) { global $vm_calls; $vm_calls[] = "del $mbox"; return true; }
function voicemail_mailbox_add($mbox, $opts) { global $vm_calls; $vm_calls[] = "add $mbox"; return true; }

// userman guarda sus usuarios en su propia tabla; basta un usuario con extensión predeterminada.
class FakeUserman {
	public $users = array();
	public $assigned = array();
	function getUserByDefaultExtension($ext) {
		foreach ($this->users as $id => $u) {
			if ($u['default_extension'] === (string)$ext) {
				return array('id' => $id, 'username' => $u['username']);
			}
		}
		return false;
	}
	function getGlobalSettingByID($id, $key) { return $this->assigned[$id]; }
	function setGlobalSettingByID($id, $key, $value) { $this->assigned[$id] = array_values($value); }
	function updateUser($old, $new, $ext) {
		foreach ($this->users as $id => $u) {
			if ($u['username'] === $old) {
				$this->users[$id]['default_extension'] = (string)$ext;
			}
		}
	}
}
$userman = new FakeUserman;
function setup_userman() { global $userman; return $userman; }

$active_modules = array();
foreach (array('core', 'queues', 'ringgroups') as $m) {
	$active_modules[$m] = array('rawname' => $m);
}
$_SESSION = array();

function create_tables() {
	global $pdo;
	$tables = array(
		'queues_details' => "id varchar(45) NOT NULL default '-1', keyword varchar(30) NOT NULL default '', data varchar(150) NOT NULL default '', flags int(1) NOT NULL default '0'",
		'ringgroups' => "grpnum varchar(20) NOT NULL, strategy varchar(50) NOT NULL default '', grplist varchar(255) NOT NULL default '', description varchar(35) NOT NULL default ''",
		'admin' => 'variable varchar(20) NOT NULL, value varchar(80) NOT NULL',
		'vmblast_groups' => 'grpnum varchar(50) NOT NULL, ext varchar(25) NOT NULL',
		'directory_entries' => "id int NOT NULL, foreign_id varchar(25), type varchar(25) default 'user'",
		'paging_groups' => 'page_number varchar(50) NOT NULL, ext varchar(25) NOT NULL',
	);
	foreach ($tables as $t => $cols) {
		$pdo->exec("DROP TABLE IF EXISTS $t");
		$pdo->exec("CREATE TABLE $t ($cols)");
	}
}
function seed() {
	global $pdo, $userman, $vm_calls;
	create_tables();
	$pdo->exec("INSERT INTO queues_details (id, keyword, data, flags) VALUES
		('400', 'member', 'Local/101@from-queue/n,0', 0), ('400', 'member', 'Local/102@from-queue/n,0', 1),
		('401', 'member', 'Local/101@from-queue/n,2', 0), ('401', 'member', 'Local/1010@from-queue/n,0', 1),
		('401', 'member', 'Local/5551234@from-queue/n,0', 2), ('400', 'strategy', 'ringall', 0)");
	$pdo->exec("INSERT INTO ringgroups (grpnum, grplist, description) VALUES ('600', '101-102', 'ventas'), ('601', '1010-101-5551234#', 'soporte')");
	$pdo->exec("INSERT INTO admin (variable, value) VALUES ('default_vmblast_grp', '700'), ('default_directory', '1'), ('default_page_grp', '800')");
	foreach (array('101', '102', '1010') as $ext) {
		$pdo->exec("INSERT INTO vmblast_groups (grpnum, ext) VALUES ('700', '$ext')");
		$pdo->exec("INSERT INTO directory_entries (id, foreign_id) VALUES (1, '$ext')");
		$pdo->exec("INSERT INTO paging_groups (page_number, ext) VALUES ('800', '$ext')");
	}
	$userman->users = array(1 => array('username' => 'ana', 'default_extension' => '101'), 2 => array('username' => 'beto', 'default_extension' => '102'));
	$userman->assigned = array(1 => array('101'), 2 => array('102'));
	$vm_calls = array();
}
function col($sql) {
	global $pdo;
	$out = $pdo->query($sql)->fetchAll(PDO::FETCH_COLUMN, 0);
	sort($out);
	return $out;
}
// Dónde aparece cada extensión después de la petición.
function state() {
	global $userman, $vm_calls;
	return array(
		'queues' => col("SELECT id || ':' || data FROM queues_details WHERE keyword = 'member'"),
		'ringgroups' => col("SELECT grpnum || ':' || grplist FROM ringgroups"),
		'vmblast' => col('SELECT ext FROM vmblast_groups'),
		'directory' => col('SELECT foreign_id FROM directory_entries'),
		'paging' => col('SELECT ext FROM paging_groups'),
		'userman' => array_map(function ($u) { return $u['default_extension']; }, $userman->users),
		'userman_assigned' => $userman->assigned,
		'voicemail' => $vm_calls,
	);
}
$initial = null;

// Una petición a config.php: hooks del núcleo y luego las funciones process que el módulo registra
// para esa página (configpageinit), por prioridad: voicemail y userman (1), las demás (8).
function post($request) {
	$_REQUEST = $request;
	$itemid = isset($request['extdisplay']) ? htmlspecialchars($request['extdisplay'], ENT_QUOTES) : '';
	$hook = new moduleHook;
	$hook->install_hooks($request['display'], 'core', $itemid);
	$hook->process_hooks($itemid, 'core', $request['display'], $request);
	$display = $request['display'];
	$process = array();
	if ($display == 'users' || $display == 'extensions') {
		$process = array('voicemail_configprocess', 'userman_configprocess', 'vmblast_configprocess', 'directory_configprocess_exten');
	}
	if ($display == 'devices' || $display == 'extensions') {
		$process[] = 'paging_configprocess';
	}
	foreach ($process as $fn) {
		$fn();
	}
}
// El formulario completo de la extensión, tal como lo envía la barra de acciones.
function ext_form($display, $ext, $action) {
	return array('display' => $display, 'type' => 'setup', 'action' => $action, 'extdisplay' => $ext, 'extension' => $ext,
		'name' => 'Ana', 'tech' => 'pjsip', 'vm' => 'enabled', 'in_default_vmblast_grp' => '1', 'in_default_directory' => '1',
		'in_default_page_grp' => '1');
}
$without_101 = array(
	'queues' => array('400:Local/102@from-queue/n,0', '401:Local/1010@from-queue/n,0', '401:Local/5551234@from-queue/n,0'),
	'ringgroups' => array('600:102', '601:1010-5551234#'),
	'vmblast' => array('102', '1010'),
	'directory' => array('102', '1010'),
	'paging' => array('102', '1010'),
	'userman' => array(1 => 'none', 2 => '102'),
	'userman_assigned' => array(1 => array(), 2 => array('102')),
	'voicemail' => array('remove 101', 'del 101'),
);

/* ---- eliminar la extensión 101 con la barra de acciones ---- */
foreach (array('extensions', 'users') as $display) {
	seed();
	post(ext_form($display, '101', 'delete'));
	$got = state();
	foreach ($without_101 as $k => $want) {
		if ($display == 'users' && $k == 'paging') {
			continue; // la página de usuarios no engancha el voceo (los grupos de voceo guardan dispositivos)
		}
		check("action=delete on display=$display removes extension 101 from $k", $got[$k] === $want, json_encode($got[$k]));
	}
}

// Modo dispositivo y usuario: eliminar el dispositivo lo quita de los grupos de voceo.
seed();
post(array('display' => 'devices', 'action' => 'delete', 'extdisplay' => '101', 'deviceid' => '101'));
check('action=delete on display=devices removes device 101 from paging groups', state()['paging'] === array('102', '1010'), json_encode(state()['paging']));

/* ---- action=delete en otra página del núcleo ---- */
seed();
$initial = state();
foreach (array('routing', 'did', 'trunks') as $display) {
	post(array('display' => $display, 'type' => 'setup', 'action' => 'delete', 'extdisplay' => '101'));
	// Las funciones process solo se registran en sus páginas; aun así no actúan en otra.
	foreach (array('voicemail_configprocess', 'userman_configprocess', 'vmblast_configprocess', 'directory_configprocess_exten', 'paging_configprocess') as $fn) {
		$fn();
	}
	check("action=delete on display=$display keeps extension 101 everywhere", state() === $initial, json_encode(state()));
}

/* ---- el enlace antiguo con action=del ---- */
seed();
post(ext_form('extensions', '101', 'del'));
check('legacy action=del still removes extension 101 everywhere', state() === $without_101, json_encode(state()));

/* ---- alta y edición siguen funcionando ---- */
seed();
$pdo->exec("DELETE FROM vmblast_groups WHERE ext = '102'");
$pdo->exec("DELETE FROM directory_entries WHERE foreign_id = '102'");
$pdo->exec("DELETE FROM paging_groups WHERE ext = '102'");
post(ext_form('extensions', '102', 'edit'));
$got = state();
check('editing an extension keeps it in queues and ring groups', $got['queues'] === $initial['queues'] && $got['ringgroups'] === $initial['ringgroups'], json_encode($got));
check('editing an extension adds it to the default groups', $got['vmblast'] === array('101', '102', '1010')
	&& $got['directory'] === array('101', '102', '1010') && $got['paging'] === array('101', '102', '1010'), json_encode($got));
check('editing an extension rewrites its mailbox', $got['voicemail'] === array('del 102', 'add 102'), json_encode($got['voicemail']));

$form = ext_form('extensions', '', 'add');
$form['extension'] = '103';
post($form);
$got = state();
check('adding an extension adds it to the default groups', in_array('103', $got['vmblast'], true)
	&& in_array('103', $got['directory'], true) && in_array('103', $got['paging'], true), json_encode($got));

echo $failures ? "RESULT: $failures failed\n" : "RESULT: all passed\n";
exit($failures ? 1 : 0);
