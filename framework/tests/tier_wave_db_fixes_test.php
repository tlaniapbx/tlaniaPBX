<?php
/*
 * Regression assertions for the tier-3 customerdb/inventorydb audit fixes:
 *
 *  HIGH   - drawListMenu() call sites remapped to the modernized framework
 *           signature drawListMenu($results, $type, $dispnum, $extdisplay)
 *           (framework functions.inc.php), dropping the legacy $skip
 *           argument that shifted every parameter, left $skip undefined,
 *           suppressed the Add button and broke every rnav link.
 *  MEDIUM - extract($_REQUEST) removed from both pages; the request
 *           variables the pages use (extdisplay included) are defined
 *           explicitly through isset() ternaries.
 *  MEDIUM - every CRUD query in customerdb/inventorydb functions.inc.php is
 *           parameterized (? placeholders + bound params, IsError ->
 *           die_issabelpbx), matching the F4-A/F4-B ivr pattern.
 *  LOW    - null-row $customerInfo/$inventoryInfo reads get ?? defaults,
 *           and the echoed name / delete-link URL pass through
 *           htmlspecialchars(..., ENT_QUOTES).
 *
 * Source-level pins (src()/func_src() helpers, callpath_fixes_test.php
 * style) plus stub-$db helper runs proving the CRUD functions bind values
 * instead of interpolating them.
 *
 * Usage: php framework/tests/tier_wave_db_fixes_test.php
 * Prints one PASS/FAIL line per assertion; exits 1 when any fails.
 */

error_reporting(E_ALL);
$php_messages = 0;
set_error_handler(function ($errno, $errstr, $errfile, $errline) {
	if (!(error_reporting() & $errno)) {
		return false;
	}
	$GLOBALS['php_messages']++;
	fwrite(STDERR, "PHP message: $errstr at $errfile:$errline\n");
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

$root = dirname(__DIR__, 2);

$sq = chr(39); // single quote

function src($rel) {
	global $root;
	static $cache = array();
	if (!isset($cache[$rel])) {
		$cache[$rel] = file_get_contents($root.'/'.$rel);
		if ($cache[$rel] === false) {
			fwrite(STDERR, "cannot read $rel\n");
			exit(2);
		}
	}
	return $cache[$rel];
}

/* extract one top-level function body ('}' in column 0 ends it: module style) */
function func_src($rel, $func) {
	$src = src($rel);
	if (!preg_match('/function\s+'.preg_quote($func, '/').'\s*\(/', $src, $m, PREG_OFFSET_CAPTURE)) {
		return null;
	}
	$end = strpos($src, "\n}", $m[0][1]);
	return $end === false ? null : substr($src, $m[0][1], $end - $m[0][1] + 2);
}

/* ---- HIGH: drawListMenu remapped to the new-signature arity ---- */
$cpage = src('customerdb/page.customerdb.php');
$ipage = src('inventorydb/page.inventorydb.php');

check('t3: customerdb calls drawListMenu with the new-signature 4-arg form (no $skip)',
	strpos($cpage, 'drawListMenu($customers, $type, $dispnum, $extdisplay)') !== false);
check('t3: customerdb legacy shifted-arg call and $skip gone entirely',
	strpos($cpage, 'drawListMenu($customers, $skip') === false
	&& strpos($cpage, '$skip') === false);
check('t3: inventorydb calls drawListMenu with the new-signature 4-arg form (no $skip)',
	strpos($ipage, 'drawListMenu($inventorys, $type, $dispnum, $extdisplay)') !== false);
check('t3: inventorydb legacy shifted-arg call and $skip gone entirely',
	strpos($ipage, 'drawListMenu($inventorys, $skip') === false
	&& strpos($ipage, '$skip') === false);

/* ---- MEDIUM: extract($_REQUEST) removed, vars defined explicitly ---- */
$ext_def = '$extdisplay = isset($_REQUEST['.$sq.'extdisplay'.$sq.'])?$_REQUEST['.$sq.'extdisplay'.$sq.']:'.$sq.$sq.';';
check('t3: extract($_REQUEST) gone from the customerdb page',
	strpos($cpage, 'extract($_REQUEST') === false);
check('t3: extract($_REQUEST) gone from the inventorydb page',
	strpos($ipage, 'extract($_REQUEST') === false);
check('t3: customerdb defines $extdisplay explicitly (previously extract-only)',
	strpos($cpage, $ext_def) !== false);
check('t3: inventorydb still defines $extdisplay explicitly',
	strpos($ipage, $ext_def) !== false);

/* ---- MEDIUM: CRUD queries parameterized (F4-A style) ---- */
$crud = array(
	array('customerdb/functions.inc.php', 'customerdb_get',   1),
	array('customerdb/functions.inc.php', 'customerdb_add',  15),
	array('customerdb/functions.inc.php', 'customerdb_del',   1),
	array('customerdb/functions.inc.php', 'customerdb_edit', 30), // 15 updates x 2 marks
	array('inventorydb/functions.inc.php', 'inventorydb_get',  1),
	array('inventorydb/functions.inc.php', 'inventorydb_add', 18),
	array('inventorydb/functions.inc.php', 'inventorydb_del',  1),
	array('inventorydb/functions.inc.php', 'inventorydb_edit', 36), // 18 updates x 2 marks
);
foreach ($crud as $spec) {
	list($rel, $func, $want_marks) = $spec;
	$f = func_src($rel, $func);
	check("t3: $func found in source", $f !== null);
	if ($f === null) {
		continue;
	}
	$marks = 0;
	foreach (preg_match_all('/(?:\'[^\']*\'|"[^"]*")/', $f, $strs) ? $strs[0] : array() as $s) {
		$marks += substr_count($s, '?');
	}
	check("t3: $func carries exactly $want_marks ? placeholders in its SQL (found $marks)",
		$marks === $want_marks);
	check("t3: $func keeps no quoted-variable SQL interpolation",
		strpos($f, $sq.'$') === false && strpos($f, '"$') === false);
	check("t3: $func binds params through the db call and dies on DB errors",
		preg_match('/\$db->(?:query|getRow|getAll)\(\$sql, array\(/', $f) === 1
		&& strpos($f, 'IsError') !== false
		&& strpos($f, 'die_issabelpbx(') !== false);
}

/* ---- LOW: null-row guards + htmlspecialchars on echoed values ---- */
$name_guard = '$customerInfo['.$sq.'name'.$sq.'] ?? '.$sq.$sq;
$pw_guard = '$customerInfo['.$sq.'password'.$sq.'] ?? '.$sq.$sq;
check('t3: customerdb guards all 15 null-row reads with ?? defaults',
	substr_count($cpage, '] ?? '.$sq.$sq) === 15
	&& strpos($cpage, $name_guard) !== false
	&& strpos($cpage, $pw_guard) !== false);
$emp_guard = '$inventoryInfo['.$sq.'empname'.$sq.'] ?? '.$sq.$sq;
$phpass_guard = '$inventoryInfo['.$sq.'phpassword'.$sq.'] ?? '.$sq.$sq;
check('t3: inventorydb guards all 18 null-row reads with ?? defaults',
	substr_count($ipage, '] ?? '.$sq.$sq) === 18
	&& strpos($ipage, $emp_guard) !== false
	&& strpos($ipage, $phpass_guard) !== false);
check('t3: customerdb escapes the echoed name and delete URL',
	strpos($cpage, 'htmlspecialchars($name, ENT_QUOTES)') !== false
	&& strpos($cpage, 'htmlspecialchars($delURL, ENT_QUOTES)') !== false);
check('t3: inventorydb escapes the echoed name and delete URL',
	strpos($ipage, 'htmlspecialchars($empname, ENT_QUOTES)') !== false
	&& strpos($ipage, 'htmlspecialchars($delURL, ENT_QUOTES)') !== false);

/* ---- helpers: capture SQL + bound params through a stub $db ---- */
if (!defined('DB_FETCHMODE_ASSOC')) {
	define('DB_FETCHMODE_ASSOC', 2);
}
if (!function_exists('sql')) {
	function sql($sql, $type = 'query', $fetchmode = null) {
		global $db;
		return $db->$type($sql, $fetchmode);
	}
}
class t3_stub_db {
	public $queries = array();
	public function query($sql, $params = array()) { $this->queries[] = array('query', $sql, $params); return null; }
	public function getRow($sql, $params = array(), $fetchmode = null) { $this->queries[] = array('getRow', $sql, $params); return array(); }
	public function getAll($sql, $params = array(), $fetchmode = null) { $this->queries[] = array('getAll', $sql, $params); return array(); }
	public function IsError($obj) { return false; }
}
$db = new t3_stub_db();
require $root.'/customerdb/functions.inc.php';
require $root.'/inventorydb/functions.inc.php';

$evil = "7'; DROP TABLE customerdb; --";

$db->queries = array();
customerdb_del($evil);
check('t3 (helper): customerdb_del binds the id instead of interpolating it',
	count($db->queries) === 1
	&& $db->queries[0] === array('query', 'DELETE FROM customerdb where id=?', array($evil)));

$db->queries = array();
$row = customerdb_get($evil);
check('t3 (helper): customerdb_get binds the id and still returns the row',
	count($db->queries) === 1
	&& $db->queries[0] === array('getRow', 'SELECT * FROM customerdb where id=?', array($evil))
	&& $row === array());

$db->queries = array();
customerdb_add("O''Brien, Jr.", $sq, 'a2', '&<city>', 'LA', '70118', '100', '200', 'PAP2', '10.0.0.5', 'SN1', 'AC1', 'a@b.c', 'u1', 'p'.$sq.'w');
check('t3 (helper): customerdb_add binds all 15 values, quotes stay data',
	count($db->queries) === 1
	&& $db->queries[0][1] === 'INSERT INTO customerdb (name, addr1, addr2, city, state, zip, sip, did, device, ip, serial, account, email, username, password) values (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
	&& $db->queries[0][2] === array("O''Brien, Jr.", $sq, 'a2', '&<city>', 'LA', '70118', '100', '200', 'PAP2', '10.0.0.5', 'SN1', 'AC1', 'a@b.c', 'u1', "p'w"));

$db->queries = array();
customerdb_edit(7, "O'Brien, Jr.", 'a1', 'a2', 'City', 'LA', '70118', '100', '200', 'PAP2', '10.0.0.5', 'SN1', 'AC1', 'a@b.c', 'u1', "p'w");
check('t3 (helper): customerdb_edit binds every column update (15 statements)',
	count($db->queries) === 15
	&& $db->queries[0] === array('query', 'UPDATE customerdb set name=? where id=?', array("O'Brien, Jr.", 7))
	&& $db->queries[14] === array('query', 'UPDATE customerdb set password=? where id=?', array("p'w", 7)));

$db->queries = array();
inventorydb_add('E1', "O'Brien", 'B1', '2', 'R3', 'S4', 'C5', 'D6', '200', "u'; --", "p'w", 'AA:BB', 'SN1', 'PAP2', '2024-01-01', '10.0.0.9', 'PBX1', '&<extra>');
$inv_add_sql = 'INSERT INTO inventorydb(empnum, empname, building, floor, room, section,'
	.'cubicle, desk, exten, phusername, phpassword, mac, serial, device,'
	.'distdate, ip, pbxbox, extrainfo)'
	.'VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)';
check('t3 (helper): inventorydb_add binds all 18 values, quotes stay data',
	count($db->queries) === 1
	&& $db->queries[0][1] === $inv_add_sql
	&& $db->queries[0][2] === array('E1', "O'Brien", 'B1', '2', 'R3', 'S4', 'C5', 'D6', '200', "u'; --", "p'w", 'AA:BB', 'SN1', 'PAP2', '2024-01-01', '10.0.0.9', 'PBX1', '&<extra>'));

$db->queries = array();
inventorydb_del($evil);
check('t3 (helper): inventorydb_del binds the id instead of interpolating it',
	count($db->queries) === 1
	&& $db->queries[0] === array('query', 'DELETE FROM inventorydb where id=?', array($evil)));

check('no unexpected PHP diagnostics during the test', $php_messages === 0);

exit($failures === 0 ? 0 : 1);
