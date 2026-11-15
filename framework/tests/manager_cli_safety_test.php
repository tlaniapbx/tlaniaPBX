<?php
/*
 * Deterministic tests for the manager and asterisk-cli security fixes
 * (SEC-4: SQL interpolation + secret reflected into HTML, SEC-5: AMI command
 * injection):
 *  - manager_get()/manager_del() must send the manager name to the DB layer
 *    as a bound parameter (PEAR DB ? placeholders, as manager_add() already
 *    does), never interpolated into the SQL string;
 *  - manager_html_escape() and the phpagiconf hook must HTML-escape the
 *    manager name/secret (ENT_QUOTES) at every echo point;
 *  - cli_sanitize_command()/cli_runcommand() must strip CR/LF so extra AMI
 *    actions cannot be chained through the Command action.
 *
 * The DB and AMI dependencies are replaced with recorders. The fake db
 * renders ? placeholders exactly like PEAR DB's executeEmulateQuery() /
 * quoteSmart() for string parameters (quotes doubled, wrapped in '...'), so
 * the rendered SQL shows what the database would actually run. No database
 * or Asterisk is needed.
 *
 * Usage: php -d error_reporting=-1 framework/tests/manager_cli_safety_test.php
 * Prints one PASS/FAIL line per assertion; exits 1 when any assertion fails.
 */

error_reporting(E_ALL);

$libraries = __DIR__.'/../amp_conf/htdocs/admin/libraries';
set_include_path($libraries.'/pear'.PATH_SEPARATOR.get_include_path());
require_once 'DB.php'; // vendored PEAR DB: DB::IsError(), DB_FETCHMODE_ASSOC

$php_messages = 0;
set_error_handler(function ($errno, $errstr, $errfile, $errline) {
	fwrite(STDERR, "PHP message: $errstr at $errfile:$errline\n");
	$GLOBALS['php_messages']++;
	return true;
});

if (!function_exists('__')) {
	function __($s) { return $s; }
}
// Test double of the framework sql() helper (libraries/sql.functions.php):
// unchanged pass-through so manager_del() can be observed through it.
if (!function_exists('sql')) {
	function sql($sql, $type = 'query', $fetchmode = null) {
		global $db;
		return $db->$type($sql, $fetchmode);
	}
}

define('ISSABELPBX_IS_AUTH', true);
require __DIR__.'/../../manager/functions.inc.php';
require __DIR__.'/../../asterisk-cli/functions.inc.php';

$failures = 0;
function check($name, $ok, $detail = '') {
	global $failures;
	echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
	if (!$ok) {
		$failures++;
	}
}

/* Records every query; render() mirrors PEAR DB placeholder quoting. */
class manager_cli_safety_fake_db {
	public $queries = array();
	public $rows = array(); // rows returned to getAll() (manager_list)
	public $row = array();  // row returned to getRow()

	function quote($value) {
		return "'".str_replace("'", "''", (string)$value)."'";
	}

	function render($sql, $params) {
		$params = is_array($params) ? $params : array();
		foreach ($params as $value) {
			$sql = preg_replace('/\?/', $this->quote($value), $sql, 1);
		}
		return $sql;
	}

	function last_query() {
		return end($this->queries);
	}

	function record($sql, $params) {
		$this->queries[] = array($sql, is_array($params) ? $params : array());
	}

	function getAll($sql, $params = array(), $fetchmode = null) {
		$this->record($sql, $params);
		return $this->rows;
	}

	function getRow($sql, $params = array(), $fetchmode = null) {
		$this->record($sql, $params);
		return $this->row;
	}

	function query($sql, $params = array()) {
		$this->record($sql, $params);
		return true;
	}
}

/* Records AMI requests; answers like the Command action does. */
class manager_cli_safety_fake_astman {
	public $requests = array();
	function send_request($action, $args) {
		$this->requests[] = array($action, $args);
		return array('data' => "Privilege: Command\n output line 1\n output line 2");
	}
}

$sqli = "x' OR '1'='1";

/* ---- SEC-5: asterisk-cli AMI command injection ---- */

check('asterisk-cli defines cli_sanitize_command()',
	function_exists('cli_sanitize_command'),
	'asterisk-cli/functions.inc.php must define the command sanitizer');
if (function_exists('cli_sanitize_command')) {
	$chained = "sip show peers\nAction: command\nCommand: reload";
	$clean = cli_sanitize_command($chained);
	check('cli_sanitize_command makes an injected AMI action chain single-line',
		strpos($clean, "\n") === false && strpos($clean, "\r") === false, var_export($clean, true));
	check('cli_sanitize_command strips CR as well',
		strpos(cli_sanitize_command("core reload\r\nsip show peers"), "\r") === false
		&& strpos(cli_sanitize_command("core reload\r\nsip show peers"), "\n") === false);
	check('cli_sanitize_command keeps the legit command unchanged',
		cli_sanitize_command('sip show peers') === 'sip show peers');
}

$GLOBALS['astman'] = $astman = new manager_cli_safety_fake_astman();
$html = cli_runcommand("sip show peers\nAction: command\nCommand: reload");
$cmd = isset($astman->requests[0][1]['Command']) ? $astman->requests[0][1]['Command'] : null;
check('cli_runcommand sends a single-line Command to AMI',
	is_string($cmd) && strpos($cmd, "\n") === false && strpos($cmd, "\r") === false, var_export($cmd, true));
check('cli_runcommand keeps its response formatting',
	$html === "<pre class='mb-3'>".htmlspecialchars(" output line 1\n output line 2")."</pre>", var_export($html, true));

$GLOBALS['astman'] = null;
check('cli_runcommand without an AMI connection still returns null',
	cli_runcommand('sip show peers') === null);

/* ---- SEC-4: manager SQL injection ---- */

$GLOBALS['db'] = $db = new manager_cli_safety_fake_db();

manager_get($sqli);
list($sql, $params) = $db->last_query();
$rendered = $db->render($sql, $params);
$expected_tail = "name = 'x'' OR ''1''=''1'";
check('manager_get does not interpolate the name into the SQL',
	strpos($sql, $sqli) === false && strpos($sql, '?') !== false, $sql);
check('manager_get passes the name as one bound parameter',
	$params === array($sqli), var_export($params, true));
check('manager_get SQLi payload stays inside one quoted literal',
	substr($rendered, -strlen($expected_tail)) === $expected_tail, $rendered);

manager_get('mymanager');
list($sql, $params) = $db->last_query();
check('manager_get keeps the legit name unchanged',
	$params === array('mymanager')
	&& strpos($db->render($sql, $params), "name = 'mymanager'") !== false, $sql);

manager_del($sqli);
list($sql, $params) = $db->last_query();
$rendered = $db->render($sql, $params);
check('manager_del does not interpolate the name into the SQL',
	strpos($sql, $sqli) === false && strpos($sql, '?') !== false, $sql);
check('manager_del passes the name as one bound parameter',
	$params === array($sqli), var_export($params, true));
check('manager_del SQLi payload stays inside one quoted literal',
	substr($rendered, -strlen($expected_tail)) === $expected_tail, $rendered);

manager_del('mymanager');
list($sql, $params) = $db->last_query();
check('manager_del keeps the legit name unchanged',
	$params === array('mymanager')
	&& strpos($db->render($sql, $params), "name = 'mymanager'") !== false, $sql);

/* ---- SEC-4: manager secret/name output escaping ---- */

check('manager defines manager_html_escape()',
	function_exists('manager_html_escape'),
	'manager/functions.inc.php must define the HTML escape helper');
if (function_exists('manager_html_escape')) {
	check('manager_html_escape neutralizes the payload quotes (ENT_QUOTES)',
		manager_html_escape($sqli) === 'x&#039; OR &#039;1&#039;=&#039;1', manager_html_escape($sqli));
	check('manager_html_escape neutralizes tags and double quotes',
		manager_html_escape('<b>"a"</b>') === '&lt;b&gt;&quot;a&quot;&lt;/b&gt;', manager_html_escape('<b>"a"</b>'));
	check('manager_html_escape keeps a legit name unchanged',
		manager_html_escape('mymanager') === 'mymanager');
}

$db->rows = array(
	array('name' => 'admin', 'secret' => 's\'"<b>'),
	array('name' => 'n\'"<script>alert(1)</script>', 'secret' => 'p2'),
);
$db->row = array('asman_user' => 'admin');
$html = manager_hook_phpagiconf('x', 'phpagiconf');
check('phpagiconf hook escapes name and secret in the option value',
	strpos($html, 'value="admin/s&#039;&quot;&lt;b&gt;"') !== false, $html);
check('phpagiconf hook escapes the option text',
	strpos($html, 'n&#039;&quot;&lt;script&gt;alert(1)&lt;/script&gt;') !== false, $html);
check('phpagiconf hook output carries no raw payload markup',
	strpos($html, '<b>') === false && strpos($html, '<script>') === false
	&& strpos($html, 's\'"<b>') === false, $html);

check('no PHP messages', $php_messages === 0, "$php_messages message(s)");

echo ($failures === 0 ? "ALL PASS\n" : "$failures FAILED\n");
exit($failures === 0 ? 0 : 1);
