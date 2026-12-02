<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * core_devices_list() y core_users_list() devuelven null (no un arreglo vacío) cuando no hay
 * dispositivos ni usuarios. En una instalación nueva sin teléfonos, eso hacía que
 * foreach() emitiera "foreach() argument must be of type array|object, null given":
 *  - restart: la página display=restart (restart/page.restart.php);
 *  - accountcodepreserve: en cada recarga (accountcodepreserve_hookGet_config);
 *  - core: core_devices_get_user_mappings() (generación de tech.conf);
 *  - queues: queues_get_config() (bucles de hints; una lista vacía se guarda en caché, no se vuelve a consultar);
 *  - userman: la página de gestión de usuarios y su gancho en la página de extensiones;
 *  - digium_phones: la caché de usuarios del núcleo;
 *  - dashboard: show_aststats() contando usuarios (count(null) es un TypeError).
 * Lo mismo para helpers que devuelven null cuando no hay filas: timeconditions_list() en
 * daynight_checkadd_timecondition() y pinsets_list() en pinsets_get_config().
 *
 * Cada caso se ejecuta en su propio proceso PHP (los sustitutos cambian por módulo) y falla ante
 * cualquier advertencia, aviso o deprecación de PHP que se genere mientras se ejecuta.
 * Uso: php -d error_reporting=-1 tests/null_device_list_test.php
 * Imprime una línea PASS/FAIL por cada aserción; termina con código 1 si alguna aserción falla.
 */
error_reporting(-1);
$repo = dirname(__DIR__);
$mode = $argv[1] ?? '';

if ($mode === '') {
	$failures = 0;
	foreach (array('restart', 'accountcodepreserve', 'core_mappings', 'core_mappings_devices',
		'queues_hints', 'queues_dynamichints', 'userman_page', 'userman_guihook', 'digium_users',
		'dashboard_aststats', 'daynight_checkadd', 'pinsets_orphan_usage') as $case) {
		$cmd = escapeshellarg(PHP_BINARY).' -d error_reporting=-1 -d display_errors=stderr '
			.escapeshellarg(__FILE__).' '.escapeshellarg($case).' 2>&1';
		exec($cmd, $lines, $rc);
		echo implode("\n", $lines)."\n";
		if ($rc !== 0 || !preg_grep('/^PASS: /', $lines) || preg_grep('/^FAIL: /', $lines)) {
			echo "FAIL: case $case exited $rc\n";
			$failures++;
		}
		$lines = array();
	}
	exit($failures ? 1 : 0);
}

$messages = array();
set_error_handler(function ($errno, $errstr, $errfile, $errline) use (&$messages) {
	$messages[] = "$errstr (".basename($errfile).":$errline)";
	return true;
});
$failures = 0;
function check($name, $ok, $detail = '') {
	global $failures;
	echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
	if (!$ok) {
		$failures++;
	}
}
function __($s) { return $s; }
function _dgettext($d, $s) { return $s; }
// Cualquier clase que el código bajo prueba instancie y el caso no defina (ext_*, gui_*,
// DB, ...) se convierte en un sustituto inerte: cada llamada a método devuelve null, las estáticas false.
spl_autoload_register(function ($class) {
	if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $class)) {
		eval("class $class { public function __construct(...\$a) {} "
			."public function __call(\$n, \$a) { return null; } "
			."public static function __callStatic(\$n, \$a) { return false; } }");
	}
});
class StubRecorder {
	public $calls = array();
	public function __call($n, $a) { $this->calls[] = $n; return null; }
}
// Ejecuta $fn y registra un Error no capturado (TypeError, ...) como mensaje.
function run_guarded($fn) {
	global $messages;
	try {
		return $fn();
	} catch (Throwable $e) {
		$messages[] = get_class($e).': '.$e->getMessage().' ('.basename($e->getFile()).':'.$e->getLine().')';
		return null;
	}
}

switch ($mode) {
case 'restart':
	define('TLANIAPBX_IS_AUTH', true);
	function core_devices_list($tech = 'all', $detail = false, $get_all = false) { return null; }
	function get_device_useragent($id) { return 'aastra'; }
	function restart_device($id) {}
	$_SERVER['PHP_SELF'] = '/admin/config.php';
	$_REQUEST = array('display' => 'restart');
	$module_hook = new stdClass();
	$module_hook->hookHtml = '';
	ob_start();
	include $repo.'/restart/page.restart.php';
	$html = ob_get_clean();
	check('restart page renders with no devices', strpos($html, 'id="xtnlist"') !== false);
	check('restart page raises no PHP warning with no devices', $messages === array(), implode("\n  ", $messages));
	break;

case 'accountcodepreserve':
	class StubExt {
		public $spliced = 0;
		public function splice($c, $e, $p, $o) { $this->spliced++; }
	}
	class ext_execif { public function __construct(...$a) {} }
	class StubAstman {
		public $puts = array();
		public function database_put($f, $k, $v) { $this->puts[] = "$f/$k=$v"; }
	}
	function core_routing_list() { return array(); }
	function core_routing_getroutepatternsbyid($id) { return array(); }
	function core_devices_list($tech = 'all', $detail = false, $get_all = false) { return null; }
	function core_devices_get($id) { return array(); }
	$ext = new StubExt();
	$astman = new StubAstman();
	$active_modules = array();
	include $repo.'/accountcodepreserve/functions.inc.php';
	accountcodepreserve_hookGet_config('asterisk');
	check('accountcodepreserve still splices macro-user-callerid', $ext->spliced === 1);
	check('accountcodepreserve writes no AMPUSER accountcode with no devices', $astman->puts === array());
	check('accountcodepreserve raises no PHP warning with no devices', $messages === array(), implode("\n  ", $messages));
	break;

case 'core_mappings':
case 'core_mappings_devices':
	define('TLANIAPBX_IS_AUTH', true);
	if (!defined('DB_FETCHMODE_ASSOC')) {
		define('DB_FETCHMODE_ASSOC', 2);
	}
	$with = ($mode === 'core_mappings_devices');
	function sql($q, $type = 'query', $fetchmode = null) {
		if (!$GLOBALS['with']) {
			return array();
		}
		if (strpos($q, 'FROM devices') !== false) {
			return array(array('id' => '100', 'description' => 'Desk', 'devicetype' => 'fixed', 'user' => '100', 'tech' => 'pjsip'));
		}
		return array(array('100', 'Alice', 'default'));
	}
	function checkRange($id) { return true; }
	include $repo.'/core/functions.inc.php';
	$messages = array(); // solo cuenta lo que genera core_devices_get_user_mappings()
	$map = core_devices_get_user_mappings();
	if ($with) {
		check('core_devices_get_user_mappings() maps a fixed device to its user',
			isset($map['100']) && $map['100']['description'] === 'Alice' && $map['100']['vmcontext'] === 'default',
			var_export($map, true));
	} else {
		check('core_devices_get_user_mappings() returns an empty array with no devices', $map === array(), var_export($map, true));
	}
	check('core_devices_get_user_mappings() raises no PHP warning', $messages === array(), implode("\n  ", $messages));
	break;

case 'queues_hints':
case 'queues_dynamichints':
	define('TLANIAPBX_IS_AUTH', true);
	$dyn = ($mode === 'queues_dynamichints');
	$ext = new StubRecorder();
	$version = '22.0.0';
	$amp_conf = array('USEDEVSTATE' => true, 'DYNAMICHINTS' => $dyn, 'AST_FUNC_SHARED' => true,
		'GENERATE_LEGACY_QUEUE_CODES' => false, 'QUEUES_MIX_MONITOR' => true, 'AST_FUNC_DEVICE_STATE' => true, 'AMPBIN' => '/var/lib/asterisk/bin',
		'AMPMGRUSER' => 'admin');
	class featurecode {
		private $f;
		public function __construct($m, $f) { $this->f = $f; }
		public function getCodeActive() {
			return array('que_toggle' => '*45', 'que_pause_toggle' => '*46', 'que_callers' => '*47')[$this->f] ?? '';
		}
	}
	class StubQueueAstman {
		public function database_get($f, $k) { return ''; }
		public function database_show($f) { return array(); }
	}
	$astman = new StubQueueAstman();
	$GLOBALS['devices_list_calls'] = 0;
	function core_devices_list($tech = 'all', $detail = false, $get_all = false) { $GLOBALS['devices_list_calls']++; return null; }
	function core_users_list() { return null; }
	function queues_set_backup_cron() {}
	function queues_list($all = false) { return array(array('400', 'Sales'), array('401', 'Support')); }
	function queues_get($exten) {
		$q = array();
		foreach (array('agentannounce_id', 'alertinfo', 'answered_elsewhere', 'callconfirm', 'callconfirm_id',
			'cwignore', 'goto', 'gotocontinue', 'joinannounce_id', 'maxwait', 'monitor-format', 'monitor_heard',
			'monitor_spoken', 'monitor_type', 'music', 'password', 'prefix', 'qnoanswer', 'qregex', 'queuewait',
			'retry', 'rtone', 'skip_joinannounce', 'use_queue_context', 'name', 'destcontinue', 'ringing') as $k) {
			$q[$k] = '';
		}
		$q['togglehint'] = $GLOBALS['dyn'] ? 0 : 1;
		$q['member'] = array();
		return $q;
	}
	function recordings_get_file($id) { return ''; }
	include $repo.'/queues/functions.inc/dialplan.php';
	run_guarded(function () { queues_get_config('asterisk'); });
	if (!$dyn) {
		check('queues_get_config() queries the device list once and caches the empty result',
			$GLOBALS['devices_list_calls'] === 1, 'calls: '.$GLOBALS['devices_list_calls']);
	}
	check('queues_get_config() generates the queue dialplan with no devices', in_array('addHint', $ext->calls, true) || in_array('add', $ext->calls, true));
	check('queues_get_config() raises no PHP warning with no devices ('.($dyn ? 'DYNAMICHINTS' : 'static hints').')',
		$messages === array(), implode("\n  ", $messages));
	break;

case 'userman_page':
	define('TLANIAPBX_IS_AUTH', true);
	function core_users_list() { return null; }
	function load_view($file, $vars = array()) { return basename($file).':'.count($vars['ipbxusers'] ?? array()).';'; }
	$module_hook = new stdClass();
	$module_hook->hookHtml = '';
	$pdo = new PDO('sqlite::memory:');
	$pdo->exec("CREATE TABLE tlaniapbx_users (id INTEGER PRIMARY KEY, username TEXT, default_extension TEXT)");
	$tlaniapbx = new stdClass();
	$tlaniapbx->Database = $pdo;
	include $repo.'/userman/BMO.class.php';
	include $repo.'/userman/Userman.class.php';
	$_REQUEST = array('action' => 'adduser');
	$userman = new Userman($tlaniapbx);
	$html = run_guarded(function () use ($userman) { return $userman->myShowPage(); });
	check('User Management add-user page renders with no extensions', is_string($html) && strpos($html, 'users.php:0;') !== false, var_export($html, true));
	check('User Management page raises no PHP warning with no extensions', $messages === array(), implode("\n  ", $messages));
	break;

case 'userman_guihook':
	function core_users_list() { return null; }
	class StubUserman {
		public function getUserByDefaultExtension($e) { return false; }
		public function getAllUsers() { return array(array('id' => 1, 'username' => 'alice', 'default_extension' => '100')); }
	}
	function setup_userman() { return new StubUserman(); }
	$currentcomponent = new StubRecorder();
	$amp_conf = array();
	$_REQUEST = array('display' => 'extensions', 'extdisplay' => '', 'extension' => '');
	include $repo.'/userman/functions.inc/guihooks.php';
	run_guarded(function () { userman_configpageload(); });
	check('userman extension hook still offers the existing users', in_array('addguielem', $currentcomponent->calls, true));
	check('userman extension hook raises no PHP warning with no extensions', $messages === array(), implode("\n  ", $messages));
	break;

case 'digium_users':
	function core_users_list() { return null; }
	include $repo.'/digium_phones/classes/digium_phones.php';
	$dp = (new ReflectionClass('digium_phones'))->newInstanceWithoutConstructor();
	run_guarded(function () use ($dp) { $dp->cache_core_users_list(); });
	check('digium_phones users cache is empty with no users', $dp->get_core_users() === array(), var_export($dp->get_core_users(), true));
	check('digium_phones users cache raises no PHP warning with no users', $messages === array(), implode("\n  ", $messages));
	break;

case 'dashboard_aststats':
	define('DASHBOARD_TLANIAPBX_BRAND', 'TlaniaPBX');
	define('BAR_WIDTH_LEFT', 400);
	function core_users_list() { return null; }
	function draw_graph(...$a) { return ''; }
	class StubAstinfo {
		public function get_channel_totals() { return array('total_calls' => 0, 'internal_calls' => 0, 'external_calls' => 0, 'total_channels' => 0); }
		public function get_connections($d) { return array('users_total' => 0, 'trunks_total' => 0, 'registrations_total' => 0); }
	}
	class StubDashDb { public function getCol($sql) { return array(); } }
	$astinfo = new StubAstinfo();
	$db = new StubDashDb();
	$amp_conf = array();
	$_SESSION = array();
	// show_aststats() vive en una página con código de nivel superior: se carga solo esa función.
	$src = file_get_contents($repo.'/dashboard/page.index.php');
	$start = strpos($src, 'function show_aststats()');
	$end = strpos($src, "\nfunction ", $start + 1);
	eval(substr($src, $start, $end - $start));
	$out = run_guarded(function () { return show_aststats(); });
	check('dashboard statistics render with no users', is_string($out) && $_SESSION['calculated_max_calls'] === 0,
		var_export($_SESSION['calculated_max_calls'] ?? null, true));
	check('dashboard statistics raise no PHP error with no users', $messages === array(), implode("\n  ", $messages));
	break;

case 'daynight_checkadd':
	define('TLANIAPBX_IS_AUTH', true);
	function timeconditions_list($getall = false) { return null; }
	$GLOBALS['sql_log'] = array();
	function sql($q, $type = 'query', $fetchmode = null) { $GLOBALS['sql_log'][] = $q; return array(); }
	class StubDaynightDb { public function getAll($q, $m = null) { return array(array('ext' => '1')); } }
	$db = new StubDaynightDb();
	if (!defined('DB_FETCHMODE_ASSOC')) {
		define('DB_FETCHMODE_ASSOC', 2);
	}
	include $repo.'/daynight/functions.inc.php';
	run_guarded(function () { daynight_checkadd_timecondition(); });
	check('daynight leaves the pending time condition untouched with no time conditions', $GLOBALS['sql_log'] === array(),
		implode("\n  ", $GLOBALS['sql_log']));
	check('daynight raises no PHP error with no time conditions', $messages === array(), implode("\n  ", $messages));
	break;

case 'pinsets_orphan_usage':
	define('TLANIAPBX_IS_AUTH', true);
	if (!defined('DB_FETCHMODE_ASSOC')) {
		define('DB_FETCHMODE_ASSOC', 2);
	}
	function sql($q, $type = 'query', $fetchmode = null) {
		if (strpos($q, 'pinset_usage') !== false) {
			return array(array('pinsets_id' => '3', 'dispname' => 'routing', 'foreign_id' => '7'));
		}
		return array();
	}
	function checkDept($d) { return true; }
	function core_routing_getroutepatternsbyid($id) { return array(array('match_pattern_pass' => '9')); }
	function core_routing_formatpattern($p) { return array('dial_pattern' => '_9.'); }
	$ext = new StubRecorder();
	$asterisk_conf = array('astetcdir' => '/etc/asterisk');
	include $repo.'/pinsets/functions.inc.php';
	run_guarded(function () { pinsets_get_config('asterisk'); });
	check('pinsets still splices the route using a deleted PIN set', $ext->calls === array('splice'), implode(',', $ext->calls));
	check('pinsets raises no PHP warning with no PIN sets', $messages === array(), implode("\n  ", $messages));
	break;

default:
	fwrite(STDERR, "unknown case $mode\n");
	exit(2);
}
exit($failures ? 1 : 0);
