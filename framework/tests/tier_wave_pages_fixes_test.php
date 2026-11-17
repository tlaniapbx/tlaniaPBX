<?php
/*
 * Regression assertions for the tier-3 page-audit fixes in the phpagiconf and
 * asternicivr modules:
 *
 *   H1  phpagiconf: GUI save wiped the stored AMI credentials because the form
 *       never sent an asmanager value (preg_split('#/#','') -> asman_user /
 *       asman_secret written as '', then phpagi.conf regenerated with empty
 *       AMI credentials). Fixed by (a) restoring username/secret form fields
 *       and (b) making phpagiconf_update() keep the stored values whenever the
 *       incoming combined string is empty or partial.
 *   M2  phpagiconf: unquoted $p_id / $p_asman_port interpolation in the CRUD
 *       moved to ? placeholders + IsError handling (F4-A/F4-B pattern).
 *   H3  asternicivr: page.asternic.php called asternicivr_get_details(), a
 *       function deleted upstream together with the asternicivr_options table
 *       when the setting moved to Advanced Settings (IVR_REGISTER_OPTIONS_
 *       ASTERNIC) -> PHP 8 fatal on ?display=asternic. The dead form (whose
 *       save processor is equally gone) is replaced by an explicit escaped
 *       admin notice + return.
 *   L4  phpagiconf page: form_action_bar($extdisplay) on an unset variable ->
 *       $extdisplay ?? ''; asternic REQUEST_URI echo removed with the form.
 *
 * The pages need a full IssabelPBX bootstrap, so the fixed shapes are pinned
 * at source level; the phpagiconf CRUD itself is loaded with a stub DB and
 * exercised directly (keep-stored merge, ? binding, add() defaults).
 *
 * Usage: php framework/tests/tier_wave_pages_fixes_test.php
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

/* ---- H3: asternicivr page no longer calls the deleted getter ---- */
$ast = src('asternicivr/page.asternic.php');
check('h3: page.asternic.php has no asternicivr_get_details() call left',
	strpos($ast, 'asternicivr_get_details') === false);
check('h3: page degrades to an explicit admin notice and returns',
	strpos($ast, 'Functionality unavailable') !== false
	&& strpos($ast, 'IVR_REGISTER_OPTIONS_ASTERNIC') !== false
	&& strpos($ast, 'return;') !== false);
check('h3: auth guard still the first statement of the page',
	strpos($ast, "if (!defined('ISSABELPBX_IS_AUTH'))") !== false
	&& strpos($ast, 'asternicivr_get_details') === false);
/* L4b: the dead form went away with its unescaped REQUEST_URI echo */
check('l4: no unescaped $_SERVER[\'REQUEST_URI\'] echo remains in the page',
	strpos($ast, '$_SERVER[\'REQUEST_URI\']') === false);

/* ---- H1: phpagiconf form carries the AMI username/secret fields ---- */
$page = src('phpagiconf/page.phpagiconf.php');
check('h1: form has the restored asman_user input',
	strpos($page, 'name="asman_user"') !== false);
check('h1: form has the restored asman_secret input',
	strpos($page, 'name="asman_secret"') !== false);
check('h1: page folds the form fields into the combined asmanager value',
	strpos($page, "if (\$asmanager === '' && (\$asman_user !== '' || \$asman_secret !== ''))") !== false
	&& strpos($page, "\$asmanager = \$asman_user.'/'.\$asman_secret;") !== false);

/* ---- H1b: phpagiconf_update never wipes stored AMI credentials ---- */
$upd = func_src('phpagiconf/functions.inc.php', 'phpagiconf_update');
check('h1b: phpagiconf_update found in source', $upd !== null);
if ($upd !== null) {
	$guard = strpos($upd, "if (\$p_asmanager !== '')");
	$split = strpos($upd, "preg_split('#/#', \$p_asmanager, 2)");
	check('h1b: preg_split only runs behind an explicit non-empty guard (no split-on-empty path)',
		$guard !== false && $split !== false && $guard < $split);
	check('h1b: keep-stored-values logic reads the current row via phpagiconf_get()',
		strpos($upd, 'phpagiconf_get()') !== false
		&& strpos($upd, '$current[\'asman_user\']') !== false
		&& strpos($upd, '$current[\'asman_secret\']') !== false);
}

/* ---- M2: phpagiconf CRUD fully parameterized ---- */
check('m2: update binds asman_port and phpagiid with ? placeholders',
	$upd !== null
	&& strpos($upd, 'asman_port = ?') !== false
	&& strpos($upd, 'WHERE phpagiid = ?') !== false);
check('m2: update no longer interpolates $p_asman_port / $p_id into SQL',
	$upd !== null
	&& strpos($upd, 'asman_port=$p_asman_port') === false
	&& strpos($upd, 'phpagiid=$p_id') === false);
$add = func_src('phpagiconf/functions.inc.php', 'phpagiconf_add');
check('m2: phpagiconf_add found in source', $add !== null);
if ($add !== null) {
	check('m2: add uses 14 ? placeholders instead of interpolated values',
		strpos($add, 'VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)') !== false
		&& strpos($add, 'VALUES ($p_debug') === false);
	check('m2: add guards its preg_split and the AMPDB* fallback reads',
		strpos($add, '!empty($p_asmanager)') !== false
		&& strpos($add, "preg_split('#/#', \$p_asmanager, 2)") !== false
		&& strpos($add, 'isset($parts[1]') !== false
		&& strpos($add, 'isset($amp_conf[\'AMPDBUSER\']') !== false);
}
check('m2: both CRUD helpers go through $db->query with IsError handling',
	$upd !== null && $add !== null
	&& strpos($upd, '$db->query(') !== false && strpos($upd, 'IsError') !== false && strpos($upd, 'die_issabelpbx') !== false
	&& strpos($add, '$db->query(') !== false && strpos($add, 'IsError') !== false && strpos($add, 'die_issabelpbx') !== false);

/* ---- L4a: phpagiconf page defaults $extdisplay ---- */
check('l4: form_action_bar receives a defaulted $extdisplay',
	strpos($page, 'form_action_bar($extdisplay ?? \'\')') !== false);

/* ---- behavior: exercise the CRUD through a stub DB ---- */
class twp_stub_db {
	public $queries = array();
	public $row = array('asman_user' => 'storeduser', 'asman_secret' => 'storedsecret');
	public function getRow($sql, $fetchmode = null) { $this->queries[] = array('getRow', $sql); return $this->row; }
	public function query($sql, $params = array()) { $this->queries[] = array('query', $sql, $params); return null; }
	public function IsError($obj) { return false; }
}
$db = new twp_stub_db();
$amp_conf = array('AMPDBUSER' => 'ampuser', 'AMPDBPASS' => 'amppass');
define('ISSABELPBX_IS_AUTH', true);
if (!defined('DB_FETCHMODE_ASSOC')) {
	define('DB_FETCHMODE_ASSOC', 2);
}
require $root.'/phpagiconf/functions.inc.php';

$update_sql = 'UPDATE phpagiconf SET `debug` = ?, error_handler = ?, err_email = ?, hostname = ?, tempdir = ?, festival_text2wave = ?, asman_server = ?, asman_port = ?, asman_user = ?, asman_secret = ?, cepstral_swift = ?, cepstral_voice = ?, setuid = ?, basedir = ? WHERE phpagiid = ?';

/* column order of the bound params array (indexes 8/9 = asman_user/secret, 14 = id) */
$db->queries = array();
phpagiconf_update(1, 0, 1, 'a@b.c', 'host', '/tmp', '/usr/bin/text2wave', 'localhost', 5038, '', '/opt/swift/bin/swift', 'David', 0, '/var/lib/asterisk/agi-bin/');
check('b1: empty asmanager keeps the stored AMI credentials (no wipe)',
	count($db->queries) === 2
	&& $db->queries[0][0] === 'getRow'
	&& $db->queries[1] === array('query', $update_sql,
		array(0, 1, 'a@b.c', 'host', '/tmp', '/usr/bin/text2wave', 'localhost', 5038, 'storeduser', 'storedsecret', '/opt/swift/bin/swift', 'David', 0, '/var/lib/asterisk/agi-bin/', 1)),
	'queries: '.var_export($db->queries, true));

$db->queries = array();
phpagiconf_update(1, 0, 1, 'a@b.c', 'host', '/tmp', '/usr/bin/text2wave', 'localhost', 5038, 'admin/s3cret', '/opt/swift/bin/swift', 'David', 0, '/var/lib/asterisk/agi-bin/');
check('b2: combined "user/secret" from the API module is split and bound',
	count($db->queries) === 2
	&& $db->queries[1][2][8] === 'admin' && $db->queries[1][2][9] === 's3cret');

$db->queries = array();
phpagiconf_update(1, 0, 1, 'a@b.c', 'host', '/tmp', '/usr/bin/text2wave', 'localhost', 5038, 'admin/', '/opt/swift/bin/swift', 'David', 0, '/var/lib/asterisk/agi-bin/');
check('b3: partial "user/" keeps the stored secret instead of writing \'\'',
	count($db->queries) === 2
	&& $db->queries[1][2][8] === 'admin' && $db->queries[1][2][9] === 'storedsecret');

$db->queries = array();
phpagiconf_update(1, 0, 1, 'a@b.c', 'host', '/tmp', '/usr/bin/text2wave', 'localhost', 5038, "x'; DROP TABLE phpagiconf;--/y", '/opt/swift/bin/swift', 'David', 0, '/var/lib/asterisk/agi-bin/');
check('b4: hostile asmanager value stays one bound parameter (CWE-89)',
	count($db->queries) === 2
	&& $db->queries[1][2][8] === "x'; DROP TABLE phpagiconf;--"
	&& substr_count($db->queries[1][1], "'") === 0);

$insert_sql = 'INSERT INTO phpagiconf
(`debug`, error_handler, err_email, hostname, tempdir, festival_text2wave, asman_server, asman_port, asman_user, asman_secret, cepstral_swift, cepstral_voice, setuid, basedir)
VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)';

$db->queries = array();
phpagiconf_add(0, 1, 'a@b.c', 'host', '/tmp', '/usr/bin/text2wave', 'localhost', 5038, '', '/opt/swift/bin/swift', 'David', 0, '/var/lib/asterisk/agi-bin/');
check('b5: add() without asmanager still defaults to AMPDBUSER/AMPDBPASS, now bound',
	count($db->queries) === 1
	&& $db->queries[1 - 1] === array('query', $insert_sql,
		array(0, 1, 'a@b.c', 'host', '/tmp', '/usr/bin/text2wave', 'localhost', 5038, 'ampuser', 'amppass', '/opt/swift/bin/swift', 'David', 0, '/var/lib/asterisk/agi-bin/')),
	'queries: '.var_export($db->queries, true));

$db->queries = array();
phpagiconf_add(0, 1, 'a@b.c', 'host', '/tmp', '/usr/bin/text2wave', 'localhost', 5038, 'plainuser/nopass', '/opt/swift/bin/swift', 'David', 0, '/var/lib/asterisk/agi-bin/');
check('b6: add() with combined "user/secret" splits (limit 2) and binds both parts',
	count($db->queries) === 1
	&& $db->queries[0][2][8] === 'plainuser' && $db->queries[0][2][9] === 'nopass');

/* R9 (2026-11-16 review): every phpagiconf input value is HTML-escaped
 * (DB values after extract(), or the request when no row exists), and the
 * AMI secret is a password field instead of clear text. */
$pg = file_get_contents($root.'/phpagiconf/page.phpagiconf.php');
check('R9: no raw value="<?php echo $var ?>" left in phpagiconf',
	!preg_match('/value="<\?php echo \$\w+;?\s*\?>"/', $pg));
check('R9: phpagiconf AMI secret is a password input',
	preg_match('/type="password"[^>]*name="asman_secret"/', $pg) === 1);

check('no unexpected PHP diagnostics during the test', $php_messages === 0);

exit($failures === 0 ? 0 : 1);
