<?php
/*
 * PJSIP trunk "SIP Server Port" regression test (found by mission scenario I,
 * 2026-11-16). The trunk form stores a `port` keyword, but
 * core_conf::generate_pjsip_additional() ignored it, so every PJSIP trunk was
 * dialed on 5060: a trunk with server=172.31.0.50 port=15070 produced
 * "contact=sip:172.31.0.50".
 *
 * Usage: php -d error_reporting=-1 framework/tests/pjsip_trunk_port_test.php
 * Prints one PASS/FAIL line per assertion; exits 1 when any assertion fails.
 */
error_reporting(E_ALL);
$php_messages = 0;
set_error_handler(function ($errno, $errstr, $errfile, $errline) {
	fwrite(STDERR, "PHP message: $errstr at $errfile:$errline\n");
	$GLOBALS['php_messages']++;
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
$repo = dirname(__DIR__, 2);
define('ISSABELPBX_IS_AUTH', true);
function engine_getinfo($force_read = false) { return array('engine' => 'asterisk', 'version' => '24.0.0'); }
require $repo.'/framework/amp_conf/htdocs/admin/libraries/utility.functions.php';
require $repo.'/framework/amp_conf/htdocs/admin/libraries/extensions.class.php';
require $repo.'/core/functions.inc.php';
if (!defined('DB_FETCHMODE_ASSOC')) {
	define('DB_FETCHMODE_ASSOC', 2);
}
if (!class_exists('DB')) {
	class DB { public static function IsError($r) { return false; } }
}

/* Fake PEAR DB: the trunk query returns the keyword rows of $GLOBALS['rows']. */
class FakeTrunkDb {
	public function getAll($sql, $mode = null) {
		// only the trunk keyword query; device/endpoint queries get no rows
		return strpos($sql, 'FROM trunks') !== false ? $GLOBALS['rows'] : array();
	}
	public function getOne($sql) { return null; }
	public function getRow($sql, $mode = null) { return array(); }
	public function getCol($sql, $col = 0) { return array(); }
	public function query($sql) { return true; }
	public function IsError($r) { return false; }
	public function escapeSimple($s) { return addslashes($s); }
}
$db = new FakeTrunkDb();
function sql($q, $type = 'query', $mode = null) { return $type === 'getOne' ? null : array(); }
$amp_conf = array('AMPDBENGINE' => 'mysql');

function trunk_conf($id, array $kv) {
	$GLOBALS['rows'] = array();
	foreach ($kv as $k => $v) {
		$GLOBALS['rows'][] = array('channelid' => $id, 'keyword' => $k, 'data' => $v);
	}
	$c = new core_conf();
	return $c->generate_pjsip_additional('24.0.0');
}
function section($conf, $name, $type) {
	return preg_match('/^\['.preg_quote($name, '/').'\]\ntype='.$type.'\n(.*?)\n\n/ms', $conf, $m) ? $m[1] : '';
}

$base = array('authentication' => 'none', 'registration' => 'none', 'server' => '172.31.0.50', 'context' => 'from-trunk');

$conf = trunk_conf('t1', $base + array('port' => '15070'));
check('aor contact uses the configured port', strpos(section($conf, 't1', 'aor'), 'contact=sip:172.31.0.50:15070') !== false, section($conf, 't1', 'aor'));
check('identify still matches the bare host (no port)', strpos(section($conf, 't1', 'identify'), 'match=172.31.0.50') !== false
	&& strpos(section($conf, 't1', 'identify'), ':15070') === false, section($conf, 't1', 'identify'));

$conf = trunk_conf('t2', $base + array('port' => '5060'));
check('default port 5060 leaves the contact unchanged', strpos(section($conf, 't2', 'aor'), "contact=sip:172.31.0.50\n") !== false
	|| preg_match('/contact=sip:172\.31\.0\.50$/m', section($conf, 't2', 'aor')), section($conf, 't2', 'aor'));

$conf = trunk_conf('t3', $base);
check('no port keyword keeps the old contact', preg_match('/contact=sip:172\.31\.0\.50$/m', section($conf, 't3', 'aor')) === 1, section($conf, 't3', 'aor'));

$conf = trunk_conf('t4', array('server' => '172.31.0.50:15070', 'port' => '9999') + $base);
check('a port already written in server wins (no double port)', preg_match('/contact=sip:172\.31\.0\.50:15070$/m', section($conf, 't4', 'aor')) === 1, section($conf, 't4', 'aor'));

$conf = trunk_conf('t5', array('registration' => 'send', 'authentication' => 'outbound', 'username' => 'acct', 'secret' => 'x',
	'server' => 'sip.example.com', 'port' => '5080', 'context' => 'from-trunk'));
$reg = section($conf, 't5', 'registration');
check('registration server_uri uses the port', strpos($reg, 'server_uri=sip:sip.example.com:5080') !== false, $reg);
check('registration client_uri keeps the bare domain', strpos($reg, 'client_uri=sip:acct@sip.example.com') !== false
	&& strpos($reg, 'client_uri=sip:acct@sip.example.com:') === false, $reg);
check('outbound contact with user uses the port', strpos(section($conf, 't5', 'aor'), 'contact=sip:acct@sip.example.com:5080') !== false, section($conf, 't5', 'aor'));

$conf = trunk_conf('t6', array('server' => '2001:db8::10', 'port' => '5070') + $base);
check('bare IPv6 server gets brackets before the port', preg_match('/contact=sip:\[2001:db8::10\]:5070$/m', section($conf, 't6', 'aor')) === 1, section($conf, 't6', 'aor'));

$conf = trunk_conf('t7', $base + array('port' => '15070;x'));
check('a non-numeric port is ignored', preg_match('/contact=sip:172\.31\.0\.50$/m', section($conf, 't7', 'aor')) === 1, section($conf, 't7', 'aor'));

/* Hardening (2026-11-16, approved by the user): a trunk endpoint without inbound
 * auth was also identified by username (endpoint_identifier_order
 * ip,username,anonymous), so an INVITE from any IP with From: <trunk name>
 * entered from-trunk (mission scenario J). Such endpoints are identified by IP only. */
foreach (array('none', 'outbound') as $a) {
	$conf = trunk_conf("ta-$a", array('authentication' => $a, 'registration' => 'none', 'server' => '198.51.100.7', 'context' => 'from-trunk'));
	check("authentication=$a: endpoint identified by IP only", strpos(section($conf, "ta-$a", 'endpoint'), 'identify_by=ip') !== false, section($conf, "ta-$a", 'endpoint'));
}
foreach (array('inbound', 'both') as $a) {
	$conf = trunk_conf("ta-$a", array('authentication' => $a, 'registration' => 'none', 'server' => '198.51.100.7', 'context' => 'from-trunk', 'secret' => 'x'));
	check("authentication=$a: identification unchanged (inbound auth required)", strpos(section($conf, "ta-$a", 'endpoint'), 'identify_by') === false, section($conf, "ta-$a", 'endpoint'));
}

/* A trunk the device registers to (registration=receive, authentication=inbound,
 * e.g. a Grandstream GXW410x) has no server: no empty identify section, which
 * Asterisk refuses ("Identify 'x' is not configured to match anything"). */
$conf = trunk_conf('gw', array('authentication' => 'inbound', 'registration' => 'receive', 'server' => '',
	'username' => 'gw', 'secret' => 'x', 'context' => 'from-pstn'));
check('receive trunk without server: no identify section', strpos($conf, "[gw]\ntype=identify") === false, $conf);
check('receive trunk without server: endpoint, aor and auth still generated',
	section($conf, 'gw', 'endpoint') !== '' && section($conf, 'gw', 'aor') !== '' && section($conf, 'gw', 'auth') !== '', $conf);
$conf = trunk_conf('gw2', array('authentication' => 'inbound', 'registration' => 'receive', 'server' => '',
	'match' => '172.16.20.160', 'username' => 'gw2', 'secret' => 'x', 'context' => 'from-pstn'));
check('receive trunk with an explicit match keeps its identify', strpos(section($conf, 'gw2', 'identify'), 'match=172.16.20.160') !== false, $conf);

check('no PHP warnings/notices/deprecations', $php_messages === 0, "$php_messages message(s)");
echo $failures ? "FAILED: $failures\n" : "ALL PASS\n";
exit($failures ? 1 : 0);
