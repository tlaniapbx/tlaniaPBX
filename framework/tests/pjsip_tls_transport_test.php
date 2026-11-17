<?php
/*
 * PJSIP TLS transport generation (core_conf::generate_pjsip_transport_additional),
 * defects found by tests/sipp/transport_scenarios.sh on Asterisk 24 / EL10:
 *  - with no `method` row nothing was written and pjproject's default method
 *    is refused by OpenSSL 3 ("no protocols available"): tlsv1_2 by default;
 *  - installs seeded the certificate as `certtfile` (typo): it is read too;
 *  - with no certificate row the key defaulted to a separate asterisk.key and
 *    the transport was dropped when only the combined asterisk.pem exists.
 * Usage: php -d error_reporting=-1 framework/tests/pjsip_tls_transport_test.php
 */
error_reporting(E_ALL);
$php_messages = 0;
set_error_handler(function ($errno, $errstr, $errfile, $errline) {
	if (!(error_reporting() & $errno)) { return true; }
	fwrite(STDERR, "PHP message: $errstr at $errfile:$errline\n");
	$GLOBALS['php_messages']++;
	return true;
});
$failures = 0;
function check($name, $ok, $detail = '') {
	global $failures;
	echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
	if (!$ok) { $failures++; }
}
$repo = dirname(__DIR__, 2);
define('ISSABELPBX_IS_AUTH', true);
function engine_getinfo($force_read = false) { return array('engine' => 'asterisk', 'version' => '24.0.0'); }
require $repo.'/framework/amp_conf/htdocs/admin/libraries/utility.functions.php';
require $repo.'/framework/amp_conf/htdocs/admin/libraries/extensions.class.php';
require $repo.'/core/functions.inc.php';
if (!defined('DB_FETCHMODE_ASSOC')) { define('DB_FETCHMODE_ASSOC', 2); }
if (!class_exists('DB')) { class DB { public static function IsError($r) { return false; } } }
class FakeSettingsDb {
	public function getAll($sql, $mode = null) { return strpos($sql, 'pjsipsettings') !== false ? $GLOBALS['rows'] : array(); }
	public function getOne($sql) { return null; }
	public function getRow($sql, $mode = null) { return array(); }
	public function getCol($sql, $col = 0) { return array(); }
	public function query($sql) { return true; }
	public function IsError($r) { return false; }
	public function escapeSimple($s) { return addslashes($s); }
}
function sql($q, $type = 'query', $mode = null) { return $type === 'getOne' ? null : array(); }
$db = new FakeSettingsDb();
$tmp = sys_get_temp_dir().'/pjsip_tls_'.getmypid();
@mkdir($tmp, 0700, true);
register_shutdown_function(function () use ($tmp) { exec('rm -rf '.escapeshellarg($tmp)); });
file_put_contents("$tmp/ca.crt", "ca");
file_put_contents("$tmp/asterisk.pem", "cert+key");
$amp_conf = array('AMPDBENGINE' => 'mysql', 'CERTLISTFILE' => "$tmp/ca.crt");

function tls_section(array $kv) {
	$GLOBALS['rows'] = array();
	foreach ($kv as $k => $v) { $GLOBALS['rows'][] = array('keyword' => $k, 'data' => $v); }
	$c = new core_conf();
	$out = $c->generate_pjsip_transport_additional('24.0.0');
	return preg_match('/^\[transport-tls\]\n(.*?)\n\n/ms', $out, $m) ? $m[1] : '';
}
$base = array('bindport' => '5060', 'tlsbindport' => '5067');

$t = tls_section($base + array('certfile' => "$tmp/asterisk.pem"));
check('transport-tls generated with a combined certificate', $t !== '', $t);
check('no method row: method=tlsv1_2 is written', preg_match('/^method=tlsv1_2$/m', $t) === 1, $t);
check('certificate used as cert and key', strpos($t, "cert_file=$tmp/asterisk.pem") !== false && strpos($t, "priv_key_file=$tmp/asterisk.pem") !== false, $t);

$t = tls_section($base + array('certfile' => "$tmp/asterisk.pem", 'method' => 'tlsv1_3'));
check('a stored method is used once', preg_match_all('/^method=/m', $t) === 1 && strpos($t, 'method=tlsv1_3') !== false, $t);

$t = tls_section($base + array('certfile' => "$tmp/asterisk.pem", 'method' => ''));
check('an empty method row also falls back to tlsv1_2 (never "method=")', preg_match('/^method=tlsv1_2$/m', $t) === 1, $t);

$t = tls_section($base + array('certtfile' => "$tmp/asterisk.pem"));
check('a legacy certtfile row still enables TLS with its path', strpos($t, "cert_file=$tmp/asterisk.pem") !== false, $t);

check('no PHP warnings/notices/deprecations', $php_messages === 0, "$php_messages message(s)");
echo $failures ? "FAILED: $failures\n" : "ALL PASS\n";
exit($failures ? 1 : 0);
