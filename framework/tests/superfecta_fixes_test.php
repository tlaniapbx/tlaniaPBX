<?php
/*
 * Regression assertions for the Phase-4 superfecta deep-audit fixes:
 *
 *  f1  options-case source-settings SELECT parameterized (was raw
 *      $_REQUEST['scheme']/['source'] interpolation in includes/ajax.inc.php)
 *  f2  save_options REPLACE/DELETE parameterized (was raw $_POST values)
 *  f3  $_REQUEST['source'] validated against the installed source module
 *      files (basename whitelist + file-exists) before require_once/new
 *  f4  superfecta_getConfig(), superfecta_hook_core() and the single/multi
 *      processors bind scheme/source-derived SQL values with ?
 *  f5  exec()/proc_open() sinks escapeshellarg() every dynamic argument
 *      (agi/superfecta.agi, processors/superfecta_multi.php)
 *  f6  Send_to_YAC sink whitelist-sanitizes the remote-CNAM-derived payload
 *      AND escapeshellarg()s it (superfecta_base::sanitize_yac_cnam)
 *  f7  update_schemes executes $sql2 (the disabled-scheme order query),
 *      not the disabled-scheme list again
 *
 * The pieces that can run standalone (the validators and the whitelist
 * sanitizer from superfecta_base, superfecta_getConfig with a stub DB) are
 * exercised directly; the AGI/processor shell sinks are pinned at source
 * level with the exact fixed strings, like callpath_fixes_test.php.
 *
 * Usage: php framework/tests/superfecta_fixes_test.php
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
$dq = chr(34); // double quote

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

/* extract one top-level switch case block (cases sit in column 0; the
 * inner switch($data['type']) cases are indented, so "\ncase " only
 * matches the outer ones) */
function case_src($rel, $case) {
	global $dq;
	$src = src($rel);
	$start = strpos($src, "\ncase ".$dq.$case.$dq.":");
	if ($start === false) {
		return null;
	}
	$end = strpos($src, "\ncase ", $start + 1);
	return $end === false ? substr($src, $start) : substr($src, $start, $end - $start);
}

/* ---- f3: source-name validator (direct behavior) ---- */
require_once $root.'/superfecta/includes/superfecta_base.php';
check('f3: validator rejects traversal "../../x"',
	superfecta_base::valid_source_name('../../x') === false);
check('f3: validator rejects command injection "a;id"',
	superfecta_base::valid_source_name('a;id') === false);
check('f3: validator rejects the empty string',
	superfecta_base::valid_source_name('') === false);
check('f3: validator accepts a really installed source (Send_to_YAC)',
	superfecta_base::valid_source_name('Send_to_YAC') === 'Send_to_YAC');
check('f3: validator rejects a well-formed but non-existent source (file must exist)',
	superfecta_base::valid_source_name('no_such_source_xyz') === false);

$ajax = src('superfecta/includes/ajax.inc.php');

/* ---- f1/f2: no raw $_REQUEST interpolation left in ajax.inc.php ---- */
check('f1/f2: no raw $_REQUEST concat needles remain in ajax.inc.php',
	strpos($ajax, $sq.'.$'.'_REQUEST') === false);

$opts = case_src('superfecta/includes/ajax.inc.php', 'options');
check('f1: options case block found', $opts !== null);
if ($opts !== null) {
	check('f1: options source-settings SELECT is parameterized',
		strpos($opts, 'SELECT * FROM superfectaconfig WHERE source = ?') !== false
		&& strpos($opts, 'getAll($sql, array($scheme . "_" . $source))') !== false
		&& strpos($opts, 'WHERE source = '.$sq.$dq.' . $scheme') === false);
	check('f1: options still fails loudly on DB errors (IsError -> die_issabelpbx)',
		strpos($opts, 'IsError($settings)') !== false
		&& strpos($opts, 'die_issabelpbx($settings->getDebugInfo())') !== false);
	check('f3: options validates $_REQUEST["source"] before include/instantiation',
		strpos($opts, 'superfecta_base::valid_source_name($_REQUEST['.$sq.'source'.$sq.'])') !== false
		&& strpos($opts, 'require_once($path.'.$sq.'/sources/source-'.$sq.'.$source.'.$sq.'.module'.$sq.')') !== false
		&& strpos($opts, 'new $source;') !== false);
}

$save = case_src('superfecta/includes/ajax.inc.php', 'save_options');
check('f2: save_options case block found', $save !== null);
if ($save !== null) {
	check('f2: save_options REPLACE is parameterized with three ? placeholders',
		strpos($save, 'REPLACE INTO superfectaconfig (source,field,value) VALUES (?, ?, ?)') !== false
		&& strpos($save, '$db->query($sql, array($scheme . "_" . $source, $key, (string)$_REQUEST[$key]))') !== false);
	check('f2: save_options DELETE is parameterized',
		strpos($save, 'DELETE FROM superfectaconfig WHERE source = ? AND field = ?') !== false);
	check('f2: save_options fails loudly on DB errors (IsError -> die_issabelpbx)',
		strpos($save, 'IsError($result)') !== false
		&& strpos($save, 'die_issabelpbx($result->getDebugInfo())') !== false);
	check('f3: save_options validates $_REQUEST["source"] before include/instantiation',
		strpos($save, 'superfecta_base::valid_source_name($_REQUEST['.$sq.'source'.$sq.'])') !== false
		&& strpos($save, 'new $_REQUEST[') === false);
}
check('f3: no dynamic include of a raw $_REQUEST source path remains in ajax.inc.php',
	strpos($ajax, '/sources/source-'.$sq.'.$_REQUEST') === false
	&& strpos($ajax, 'new $_REQUEST') === false);

/* ---- f7: $sql2 execution bug ---- */
$us = case_src('superfecta/includes/ajax.inc.php', 'update_schemes');
check('f7: update_schemes case block found', $us !== null);
if ($us !== null) {
	check('f7: disabled-scheme block executes $sql2 (the order query), not $sql again',
		strpos($us, '$results2 = $db->getAll($sql2, DB_FETCHMODE_ASSOC)') !== false
		&& strpos($us, '$results2 = $db->getAll($sql, DB_FETCHMODE_ASSOC)') === false);
	check('f7: the order negation UPDATE still runs for the disabled scheme',
		strpos($us, "UPDATE superfectaconfig SET value=value*-1 WHERE source=") !== false);
}

/* ---- f4: parameterized SQL in functions.inc.php and processors ---- */
$gc = func_src('superfecta/functions.inc.php', 'superfecta_getConfig');
check('f4: superfecta_getConfig found in source', $gc !== null);
if ($gc !== null) {
	check('f4: superfecta_getConfig binds $scheme with a ? placeholder',
		strpos($gc, 'SELECT * FROM superfectaconfig WHERE source = ?') !== false
		&& strpos($gc, 'getAll($sql, array($scheme))') !== false
		&& strpos($gc, 'source='.$sq.'$scheme'.$sq) === false);
	check('f4: superfecta_getConfig fails loudly on DB errors (IsError -> die_issabelpbx)',
		strpos($gc, 'IsError($results)') !== false
		&& strpos($gc, 'die_issabelpbx($results->getDebugInfo())') !== false);
}

$hc = func_src('superfecta/functions.inc.php', 'superfecta_hook_core');
check('f4: superfecta_hook_core found in source', $hc !== null);
if ($hc !== null) {
	check('f4: superfecta_hook_core binds the incoming extension',
		strpos($hc, 'SELECT scheme FROM superfecta_to_incoming WHERE extension = ?') !== false
		&& strpos($hc, 'getOne($sql, array($info[0]))') !== false
		&& strpos($hc, $sq.' . $info[0] . '.$sq) === false);
}

$single = src('superfecta/includes/processors/superfecta_single.php');
check('f4: single processor binds BOTH source lookups (get_results + send_results)',
	substr_count($single, 'SELECT field,value FROM superfectaconfig WHERE source = ?') === 2
	&& substr_count($single, 'getAssoc($sql, false, array(') === 2
	&& strpos($single, $dq.' . $this->scheme_name') === false);

$multi = src('superfecta/includes/processors/superfecta_multi.php');
check('f4: multi processor binds BOTH source lookups (run_child + send_results)',
	substr_count($multi, 'SELECT field,value FROM superfectaconfig WHERE source = ?') === 2
	&& substr_count($multi, 'getAssoc($sql, false, array(') === 2
	&& strpos($multi, $dq.' . $this->scheme_name') === false);

/* f4 behavior: superfecta_getConfig binds a hostile scheme instead of
 * interpolating it (stub DB, no bootstrap needed) */
class superfecta_stub_db {
	public $queries = array();
	public function getAll($sql, $params = array(), $fetchmode = null) {
		$this->queries[] = array('getAll', $sql, $params);
		return array(
			array('base_X', 'Curl_Timeout', '3'),
			array('base_X', 'status', 'enabled'),
		);
	}
	public function IsError($x) { return false; }
}
function die_issabelpbx($msg) { throw new Exception($msg); }
$GLOBALS['db'] = new superfecta_stub_db();
require_once $root.'/superfecta/functions.inc.php';
$hostile = "base_X' OR '1'='1";
$sf_conf = superfecta_getConfig($hostile);
check('f4 (behavior): superfecta_getConfig binds the hostile scheme value',
	$GLOBALS['db']->queries[0] === array('getAll', 'SELECT * FROM superfectaconfig WHERE source = ?', array($hostile)),
	print_r($GLOBALS['db']->queries[0], true));
check('f4 (behavior): superfecta_getConfig still maps field=>value and defaults',
	$sf_conf['Curl_Timeout'] === '3'
	&& $sf_conf['multifecta_timeout'] === '1.5'
	&& $sf_conf['SPAM_threshold'] === '3'
	&& $sf_conf['status'] === 'enabled');

/* ---- f5: exec/proc_open sinks escapeshellarg every dynamic argument ---- */
$agi = src('superfecta/agi/superfecta.agi');
check('f5: superfecta.agi proc_open escapeshellargs script path, scheme and trunk info',
	strpos($agi, 'proc_open('.$sq.'/usr/bin/php '.$sq.' . escapeshellarg($base_dir . '.$sq.'/includes/callerid.php'.$sq.')') !== false
	&& strpos($agi, 'escapeshellarg($sn[1])') !== false
	&& strpos($agi, 'escapeshellarg($trunk_info)') !== false);
check('f5: superfecta.agi no raw scheme on the command line',
	strpos($agi, $sq.' -s '.$sq.' . $sn[1] . '.$sq.' -t '.$sq) === false);

check('f5: multifecta exec escapeshellargs scheme, child id, trunk info and source in BOTH branches',
	substr_count($multi, 'exec('.$sq.'/usr/bin/php '.$sq.' . escapeshellarg(') === 2
	&& substr_count($multi, 'escapeshellarg($this->scheme_name)') === 2
	&& substr_count($multi, 'escapeshellarg($trunk_info)') === 2
	&& substr_count($multi, 'escapeshellarg($data)') === 2
	&& substr_count($multi, 'escapeshellarg((string)$superfecta_mf_child_id)') === 2);
check('f5: multifecta exec no raw scheme/source/child-id interpolation remains',
	strpos($multi, $sq.' -s '.$sq.' . $this->scheme_name') === false
	&& strpos($multi, $sq.' -r '.$sq.' . $data') === false
	&& strpos($multi, $sq.' -m '.$sq.' . $superfecta_mf_child_id') === false);

/* ---- f6: YAC sink whitelist + escapeshellarg ---- */
check('f6: sanitize_yac_cnam strips $() command substitution',
	strpos(superfecta_base::sanitize_yac_cnam('$(reboot)'), '$') === false
	&& strpos(superfecta_base::sanitize_yac_cnam('$(reboot)'), '(') === false);
check('f6: sanitize_yac_cnam strips backticks',
	strpos(superfecta_base::sanitize_yac_cnam('`id`'), '`') === false);
check('f6: sanitize_yac_cnam strips semicolons',
	strpos(superfecta_base::sanitize_yac_cnam('; id'), ';') === false);
check('f6: sanitize_yac_cnam keeps a legit CNAM "JOHN DOE 555-1234" intact',
	superfecta_base::sanitize_yac_cnam('JOHN DOE 555-1234') === 'JOHN DOE 555-1234');
check('f6: sanitize_yac_cnam caps hostile length',
	strlen(superfecta_base::sanitize_yac_cnam(str_repeat('A', 500))) <= 40);
$hostile_cnam = '$(reboot) `id`; JOHN "DOE" & 555-1234';
$yac_payload = superfecta_base::sanitize_yac_cnam($hostile_cnam).'~5551234567';
check('f6: full YAC payload stays inside the whitelist charset after sanitizing',
	preg_match('/^[A-Za-z0-9 .:+@_~-]*$/', $yac_payload) === 1, $yac_payload);
check('f6: the legit caller-id still survives the hostile mix',
	strpos($yac_payload, 'JOHN DOE') !== false && strpos($yac_payload, '555-1234') !== false);

$yac = src('superfecta/sources/source-Send_to_YAC.module');
check('f6: YAC sink sanitizes the CNAM through superfecta_base::sanitize_yac_cnam',
	strpos($yac, 'self::sanitize_yac_cnam($yac_cnam)') !== false);
check('f6: YAC sink escapeshellargs the echo payload, server and port',
	strpos($yac, 'escapeshellarg('.$sq.'@CALL'.$sq.' . $yac_text)') !== false
	&& strpos($yac, 'escapeshellarg($run_param['.$sq.'Server_address'.$sq.'])') !== false
	&& strpos($yac, 'escapeshellarg((string)$run_param['.$sq.'Server_TCP_Port'.$sq.'])') !== false);
check('f6: YAC raw quoted-payload shell_exec is gone',
	strpos($yac, $dq.'@CALL'.$sq.' . $yac_text . '.$sq.$dq) === false
	&& strpos($yac, 'shell_exec('.$sq.'/bin/echo -e -n '.$dq) === false);
check('f6: YAC notification stays functional (protocol ~ separator and number kept)',
	strpos($yac, $sq.'~'.$sq) !== false
	&& strpos($yac, 'preg_replace('.$sq.'/\D/'.$sq) !== false);

check('no unexpected PHP diagnostics during the test', $php_messages === 0);

exit($failures === 0 ? 0 : 1);
