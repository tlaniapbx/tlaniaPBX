<?php
/*
 * core_devices_list() and core_users_list() return null (not an empty array) when
 * there are no devices/users. On a fresh install with no phones that made
 * foreach() emit "foreach() argument must be of type array|object, null given":
 *  - restart: the display=restart page (restart/page.restart.php);
 *  - accountcodepreserve: on every reload (accountcodepreserve_hookGet_config);
 *  - core: core_devices_get_user_mappings() (tech.conf generation).
 *
 * Each case runs in its own PHP process (the stubs differ per module) and fails on
 * any PHP warning/notice/deprecation raised while it runs.
 * Usage: php -d error_reporting=-1 tests/null_device_list_test.php
 * Prints one PASS/FAIL line per assertion; exits 1 when any assertion fails.
 */
error_reporting(-1);
$repo = dirname(__DIR__);
$mode = $argv[1] ?? '';

if ($mode === '') {
	$failures = 0;
	foreach (array('restart', 'accountcodepreserve', 'core_mappings', 'core_mappings_devices') as $case) {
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
	$messages = array(); // only what core_devices_get_user_mappings() raises counts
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

default:
	fwrite(STDERR, "unknown case $mode\n");
	exit(2);
}
exit($failures ? 1 : 0);
