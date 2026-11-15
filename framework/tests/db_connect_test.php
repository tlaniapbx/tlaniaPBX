<?php
/*
 * Deterministic test for issabelpbx_db::connect() error reporting
 * (libraries/issabelpbx_DB.php) with the vendored PEAR DB: a DSN naming a
 * driver that is not installed must give a DB_Error without PHP messages and
 * without printing the password, for array and string DSNs.
 *
 * Usage: php -d error_reporting=-1 framework/tests/db_connect_test.php
 * Prints one PASS/FAIL line per assertion; exits 1 when any assertion fails.
 */

error_reporting(E_ALL);
$php_messages = array();
set_error_handler(function ($errno, $errstr, $errfile, $errline) {
	if (!(error_reporting() & $errno)) {
		return false; // silenced with @, as the driver include is
	}
	$GLOBALS['php_messages'][] = "$errstr at ".basename($errfile).":$errline";
	return true;
});

$libraries = __DIR__.'/../amp_conf/htdocs/admin/libraries';
set_include_path($libraries.'/pear'.PATH_SEPARATOR.get_include_path());
require_once 'DB.php';
require_once $libraries.'/issabelpbx_DB.php';

$failures = 0;
function check($name, $ok, $detail = '') {
	global $failures;
	echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
	if (!$ok) {
		$failures++;
	}
}

$secret = 'S3cr3t-w16';
$dsns = array(
	'array DSN' => array(
		'phptype' => 'nosuchdriver',
		'username' => 'asteriskuser',
		'password' => $secret,
		'hostspec' => 'localhost',
		'database' => 'asterisk',
	),
	'string DSN' => "nosuchdriver://asteriskuser:$secret@localhost/asterisk",
);

foreach ($dsns as $label => $dsn) {
	$php_messages = array();
	$db = issabelpbx_db::connect($dsn);
	$is_error = is_object($db) && DB::isError($db);
	check("$label: missing driver returns DB_Error", $is_error, is_object($db) ? get_class($db) : gettype($db));
	$text = $is_error ? $db->getMessage().' '.$db->getUserInfo().' '.$db->getDebugInfo() : '';
	check("$label: no PHP messages", empty($php_messages), implode(' | ', $php_messages));
	check("$label: message names the driver file", strpos($text, 'DB/nosuchdriver.php') !== false, $text);
	check("$label: message names the DSN without the password",
		strpos($text, 'asteriskuser') !== false && strpos($text, 'localhost') !== false, $text);
	check("$label: password not shown", strpos($text, $secret) === false, $text);
}

// A failed connection (nothing listens on 127.0.0.1:1) must not show the
// password of a string DSN in the error user info either.
if (extension_loaded('mysqli')) {
	$php_messages = array();
	$db = issabelpbx_db::connect("mysqli://asteriskuser:$secret@127.0.0.1:1/asterisk");
	$is_error = is_object($db) && DB::isError($db);
	check('string DSN: refused connection returns DB_Error', $is_error, is_object($db) ? get_class($db) : gettype($db));
	$text = $is_error ? $db->getMessage().' '.$db->getUserInfo().' '.$db->getDebugInfo() : '';
	check('string DSN: refused connection names the DSN', strpos($text, 'asteriskuser') !== false, $text);
	check('string DSN: refused connection hides the password', strpos($text, $secret) === false, $text);
} else {
	echo "SKIP: mysqli extension not loaded, refused-connection case not run\n";
}

echo ($failures === 0 ? "ALL PASS\n" : "$failures FAILED\n");
exit($failures === 0 ? 0 : 1);
