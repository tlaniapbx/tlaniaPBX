<?php
/*
 * XSS regression test for the customerdb and inventorydb pages (R6 of the
 * 2026-11-16 review). SEC-17 escaped only the name inside the <h2>; the
 * same <h2> still echoed $extdisplay raw (MySQL coerces "1<script>" to 1,
 * so the record loads), and every value="..." input, the hidden extdisplay
 * field, the <option> lists and the right-nav labels were raw.
 *
 * Each page is rendered for real with stubbed module/framework functions:
 * every stored field and the request's extdisplay carry an HTML payload,
 * and the output must never contain it unescaped.
 *
 * Usage: php -d error_reporting=-1 framework/tests/customer_inventory_xss_test.php
 * Prints one PASS/FAIL line per assertion; exits 1 when any assertion fails.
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

$page = isset($argv[1]) ? $argv[1] : null;
$payload = '"><script>alert(1)</script>';

if ($page === null) {
	/* Parent: render each page in a child process (both define globals). */
	foreach (array('customerdb', 'inventorydb') as $mod) {
		$out = shell_exec(escapeshellarg(PHP_BINARY).' -d error_reporting=-1 '
			.escapeshellarg(__FILE__).' '.$mod.' 2>&1');
		check("$mod: page renders the edit form", strpos($out, 'name="addNew"') !== false, substr($out, 0, 400));
		check("$mod: no raw <script> anywhere in the output", strpos($out, '<script>alert(1)</script>') === false,
			implode("\n  ", array_slice(array_filter(explode("\n", $out), function ($l) {
				return strpos($l, '<script>alert(1)</script>') !== false;
			}), 0, 6)));
		check("$mod: payload is rendered escaped", strpos($out, '&quot;&gt;&lt;script&gt;alert(1)&lt;/script&gt;') !== false);
		check("$mod: no PHP warnings/notices/deprecations",
			!preg_match('/(Warning|Notice|Deprecated|Fatal error):/', $out),
			implode("\n  ", array_slice(preg_grep('/(Warning|Notice|Deprecated|Fatal error):/', explode("\n", $out)), 0, 5)));
	}
	echo $failures ? "FAILED: $failures\n" : "ALL PASS\n";
	exit($failures ? 1 : 0);
}

/* Child: stubs, then include the page. */
define('ISSABELPBX_IS_AUTH', true);
function __($s) { return $s; }
function _dgettext($d, $s) { return $s; }
function redirect_standard() { }
function drawListMenu($results, $type, $dispnum, $extdisplay) {
	foreach ($results as $r) {
		echo '<li>'.(isset($r[2]) ? $r[2] : $r[0]).': '.$r[1]."</li>\n";
	}
}
$fields = array(
	'customerdb'  => array('name', 'addr1', 'addr2', 'city', 'state', 'zip', 'sip', 'did', 'device', 'serial',
		'ip', 'account', 'email', 'username', 'password'),
	'inventorydb' => array('empnum', 'empname', 'building', 'floor', 'room', 'section', 'cubicle', 'desk', 'exten',
		'phusername', 'phpassword', 'mac', 'serial', 'device', 'distdate', 'ip', 'pbxbox', 'extrainfo'),
);
$row = array_fill_keys($fields[$page], $payload);
$GLOBALS['stub_row'] = $row;
$GLOBALS['stub_payload'] = $payload;
function customerdb_get($id) { return $GLOBALS['stub_row']; }
function customerdb_list() { return array(array('1', $GLOBALS['stub_payload'])); }
function customerdb_getsip() { return array(array($GLOBALS['stub_payload'])); }
function customerdb_getdid() { return array(array($GLOBALS['stub_payload'])); }
function inventorydb_get($id) { return $GLOBALS['stub_row']; }
function inventorydb_list() { return array(array('1', $GLOBALS['stub_payload'])); }

$_REQUEST = array('display' => $page, 'type' => 'tool', 'extdisplay' => '1'.$payload);
$_SERVER['PHP_SELF'] = '/admin/config.php';
$_SERVER['QUERY_STRING'] = 'display='.$page;
$tabindex = 0;
include __DIR__.'/../../'.$page.'/page.'.$page.'.php';
