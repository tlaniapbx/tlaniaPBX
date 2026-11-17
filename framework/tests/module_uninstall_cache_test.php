<?php
/*
 * TD-56 regression test (reproduced on Asterisk 24 / PHP 8.5: uninstalling
 * `queues` and running retrieve_conf died).
 *  1. module_uninstall() deleted the module's row but did not invalidate the
 *     cached module list (module_xml mod_serialized), unlike module_install()
 *     and _module_setenabled(): module_getinfo(false, MODULE_STATUS_ENABLED)
 *     still returned the module, so retrieve_conf ran its *_check_extensions()
 *     against dropped tables.
 *  2. die_issabelpbx() formatted every backtrace argument with trim()/
 *     htmlspecialchars(); an array or object argument threw a TypeError on
 *     PHP 8 and hid the real error message.
 *
 * Usage: php -d error_reporting=-1 framework/tests/module_uninstall_cache_test.php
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
$lib = dirname(__DIR__).'/amp_conf/htdocs/admin/libraries';

if (($argv[1] ?? '') === 'die') {
	/* child: die_issabelpbx() reached through frames whose args are an array and an object */
	$amp_conf = array('DIE_ISSABELPBX_VERBOSE' => false);
	function __($s) { return $s; }
	require $lib.'/utility.functions.php';
	function failing_lookup(array $rows, $obj) { die_issabelpbx('Table asterisk.queues_config doesn\'t exist'); }
	failing_lookup(array('a' => 1), new ArrayObject(array()));
	exit(0);
}

$out = shell_exec(escapeshellarg(PHP_BINARY).' -d error_reporting=-1 '.escapeshellarg(__FILE__).' die 2>&1');
check('die_issabelpbx() with array/object frame args shows the real message',
	strpos($out, "Table asterisk.queues_config doesn't exist") !== false, substr($out, 0, 300));
check('die_issabelpbx() does not throw a TypeError while formatting the trace',
	strpos($out, 'TypeError') === false && strpos($out, 'Uncaught') === false, substr($out, 0, 300));

$src = file_get_contents($lib.'/module.functions.php');
$body = preg_match('/^function module_uninstall\(.*?^}$/ms', $src, $m) ? $m[0] : '';
check('module_uninstall() found', $body !== '');
check('module_uninstall() invalidates the cached module list after deleting the row',
	preg_match('/DELETE FROM modules.*modulelist::create\(\$db\);\s*\$modulelist->invalidate\(\);/s', $body) === 1);

echo $failures ? "FAILED: $failures\n" : "ALL PASS\n";
exit($failures ? 1 : 0);
