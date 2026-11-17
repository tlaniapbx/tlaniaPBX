<?php
/*
 * Regression assertions for the Phase-4 deep-audit fixes in the tts, cidlookup
 * and digium_phones modules:
 *   f1 (HIGH): issabel-tts.agi engine switch fall-through — every case must
 *      end with break so exactly one engine command executes per call (the
 *      old elevenlabs→azure→google→polly→custom chain ran up to five
 *      synthesis commands and finally a bare $cmd without --text).
 *   f2: the elevenlabs/azure/google/polly exec sites must escapeshellarg()
 *      dynamic arguments (text, parameter values) and whitelist option names,
 *      following the piper/flite escaping pattern.
 *   f3: tts dialplan text sanitized for the AGI argument context (CR/LF
 *      folded, " and , neutralized) and tts_getdestinfo reading the real
 *      tts_description key.
 *   f4: cidlookup did add/del/get and get/del SQL parameterized (? + bound
 *      params + IsError->die_issabelpbx, no quoted interpolation).
 *   f5: digium res_digium_phone*.conf writes sanitized against CR/LF/#/;
 *      leading-[ config injection at the conf-generation point.
 *
 * Usage: php framework/tests/tts_cid_digium_fixes_test.php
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

/* chr() shorthand so escaped-string needles stay unambiguous */
$sq = chr(39); // single quote
$dl = chr(36); // dollar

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

/* ---- f1 + f2: the tts AGI engine switch ---- */
$agi = src('tts/agi-bin/issabel-tts.agi');
$sw_start = strpos($agi, 'switch ($engine) {');
$sw_end = strpos($agi, 'if(file_exists($tmpwavefile))');
check('f1: engine switch located in issabel-tts.agi', $sw_start !== false && $sw_end !== false && $sw_end > $sw_start);

$case_bodies = array();
if ($sw_start !== false && $sw_end > $sw_start) {
	$switch = substr($agi, $sw_start, $sw_end - $sw_start);
	preg_match_all("/case\s+'([a-z0-9_]+)'\s*:|default\s*:/", $switch, $m, PREG_OFFSET_CAPTURE);
	$labels = array();
	for ($i = 0; $i < count($m[0]); $i++) {
		$label = ($m[1][$i][0] !== '') ? $m[1][$i][0] : 'default';
		$labels[] = $label;
		$body_start = $m[0][$i][1] + strlen($m[0][$i][0]);
		$body_end = ($i + 1 < count($m[0])) ? $m[0][$i + 1][1] : strlen($switch);
		$case_bodies[$label] = substr($switch, $body_start, $body_end - $body_start);
	}
	check('f1: switch covers the 8 engines plus default, in order',
		$labels === array('flite', 'pico', 'piper', 'elevenlabs', 'azure', 'google', 'polly', 'custom', 'default'),
		'labels: '.implode(',', $labels));
}

/* f1: every case (including default) must end with its own break */
foreach ($case_bodies as $label => $body) {
	check("f1: case '$label' ends with break (no fall-through to the next engine)",
		strpos($body, 'break;') !== false);
}

/* f2: the four billable exec sites escape dynamic arguments */
foreach (array('elevenlabs', 'azure', 'google', 'polly') as $engine_case) {
	$body = isset($case_bodies[$engine_case]) ? $case_bodies[$engine_case] : '';
	$found = $body !== '';
	check("f2: $engine_case case found in the switch", $found);
	if ($found) {
		check("f2: $engine_case escapeshellarg()s the --text argument",
			strpos($body, 'escapeshellarg($text)') !== false,
			'body: '.trim($body));
		check("f2: $engine_case has no raw quoted '--text' interpolation left",
			strpos($body, "--text '".$dl."text'") === false && strpos($body, "--text='".$dl."text'") === false);
		check("f2: $engine_case escapeshellarg()s parameter values",
			strpos($body, 'escapeshellarg($val)') !== false);
		check("f2: $engine_case whitelists option names before '--'",
			strpos($body, "preg_replace('/[^A-Za-z0-9_.-]/','',\$key)") !== false);
	}
}

/* f4: the custom engine and pico pass caller-reachable text to a shell.
 * TTS text may hold ${...} that Asterisk expands at call time (e.g. the
 * caller's name), so {TEXT} must be shell-quoted, substituted literally
 * (str_replace: preg_replace would expand $1 in the text), and a template
 * that already quoted the placeholder must not end up double-quoted. */
$custom = isset($case_bodies['custom']) ? $case_bodies['custom'] : '';
check('f4: custom engine shell-quotes {TEXT}', strpos($custom, "str_replace('{TEXT}', escapeshellarg(\$text)") !== false, trim($custom));
check('f4: custom engine shell-quotes {OUTPUTFILE}', strpos($custom, "str_replace('{OUTPUTFILE}', escapeshellarg(") !== false);
check('f4: custom engine drops quotes the template put around a placeholder',
	strpos($custom, "preg_replace('/([\\'\"])\\{(TEXT|OUTPUTFILE)\\}\\1/', '{\$2}'") !== false);
check('f4: no preg_replace substitution of the raw text remains', strpos($custom, 'preg_replace("/{TEXT}/",$text') === false);
$pico = isset($case_bodies['pico']) ? $case_bodies['pico'] : '';
check('f4: pico shell-quotes the language value', strpos($pico, '"-$key ".escapeshellarg($val)') !== false, trim($pico));

/* ---- f3: tts dialplan text sanitizer + tts_description key ---- */
if (!defined('ISSABELPBX_IS_AUTH')) {
	define('ISSABELPBX_IS_AUTH', true);
}
require $root.'/tts/functions.inc.php';

$has_san = function_exists('tts_sanitize_dialplan_text');
check('f3: tts_sanitize_dialplan_text() exists', $has_san);
if ($has_san) {
	// Inside the quoted AGI argument a comma is literal (verified on Asterisk
	// 24.0.0: Gosub(x,s,1("Hola, buen día\; adiós",google)) gives ARGC=2), so
	// commas stay (they are the speech pauses); ';' would start a comment in
	// extensions_additional.conf and is escaped as '\;'.
	$hostile_in = "line1\nline2, \"quoted\"; \\\$(id)";
	$hostile_out = tts_sanitize_dialplan_text($hostile_in);
	check('f3: hostile text: no CR/LF, double quote, backslash-escape or bare ";" survive',
		strpos($hostile_out, "\n") === false && strpos($hostile_out, "\r") === false
		&& strpos($hostile_out, '"') === false && !preg_match('/(?<!\\\\);/', $hostile_out)
		&& strpos($hostile_out, '\\$') === false,
		'got: '.var_export($hostile_out, true));
	check('f3: hostile text stays one AGI argument keeping words and pauses',
		$hostile_out === 'line1. line2, quoted\; $(id)',
		'got: '.var_export($hostile_out, true));
	check('f3: commas (speech pauses) are kept',
		tts_sanitize_dialplan_text('Hola, bienvenido') === 'Hola, bienvenido');
	check('f3: legit text passes through unchanged',
		tts_sanitize_dialplan_text('Hola mundo') === 'Hola mundo');
	check('f3: CRLF still folds to ". " (previous behavior)',
		tts_sanitize_dialplan_text("a\r\nb") === 'a. b');
}

$tgc = func_src('tts/functions.inc.php', 'tts_get_config');
check('f3: tts_get_config found in source', $tgc !== null);
if ($tgc !== null) {
	check('f3: dialplan generation routes the text through the sanitizer',
		strpos($tgc, 'tts_sanitize_dialplan_text($text)') !== false);
	check('f3: the old CRLF-only str_replace is gone from tts_get_config',
		strpos($tgc, 'str_replace(array("\\r\\n")') === false);
}

$tgd = func_src('tts/functions.inc.php', 'tts_getdestinfo');
check('f3: tts_getdestinfo found in source', $tgd !== null);
if ($tgd !== null) {
	check('f3: tts_getdestinfo reads the tts_description key',
		strpos($tgd, '$thisqid['.$sq.'tts_description'.$sq.']') !== false);
	check('f3: the undefined $thisqid[description] index is gone',
		strpos($tgd, '$thisqid['.$sq.'description'.$sq.']') === false);
}

/* ---- f4: cidlookup CRUD parameterized ---- */
$cid_funcs = array('cidlookup_did_add', 'cidlookup_did_del', 'cidlookup_did_get', 'cidlookup_get', 'cidlookup_del');
foreach ($cid_funcs as $fn) {
	$f = func_src('cidlookup/functions.inc.php', $fn);
	check("f4: $fn found in source", $f !== null);
	if ($f !== null) {
		check("f4: $fn keeps no quoted interpolation ('%s' or \$var inside quotes)",
			strpos($f, '%s') === false
			&& strpos($f, $sq.'$') === false && strpos($f, '"$') === false,
			'body: '.trim($f));
		check("f4: $fn binds ? placeholders and dies on DB error",
			strpos($f, '?') !== false && strpos($f, 'die_issabelpbx(') !== false);
	}
}

/* f4 helpers: capture SQL + bound params through a stub $db */
if (!defined('DB_FETCHMODE_ASSOC')) {
	define('DB_FETCHMODE_ASSOC', 2);
}
if (!function_exists('sql')) {
	function sql($sql, $type = 'query', $fetchmode = null) {
		global $db;
		return $db->$type($sql, $fetchmode);
	}
}
class tcd_stub_db {
	public $queries = array();
	public $next_row = null;
	public function query($sql, $params = array()) { $this->queries[] = array('query', $sql, $params); return null; }
	public function getRow($sql, $params = array(), $fetchmode = null) { $this->queries[] = array('getRow', $sql, $params, $fetchmode); return $this->next_row; }
	public function IsError($obj) { return false; }
}
$db = new tcd_stub_db();
require $root.'/cidlookup/functions.inc.php';

$db->queries = array();
cidlookup_did_add(3, '5551000', '12345678');
check('f4 (helper): cidlookup_did_add binds all three values, never interpolates',
	$db->queries === array(array('query', 'INSERT INTO cidlookup_incoming (cidlookup_id, extension, cidnum) VALUES (?, ?, ?)', array(3, '5551000', '12345678'))),
	'got: '.var_export($db->queries, true));

$evil = "x'; DROP TABLE cidlookup_incoming; --";
$db->queries = array();
cidlookup_did_del($evil, $evil);
check('f4 (helper): cidlookup_did_del binds extension/cidnum values',
	$db->queries === array(array('query', 'DELETE FROM cidlookup_incoming WHERE extension = ? AND cidnum = ?', array($evil, $evil))),
	'got: '.var_export($db->queries, true));

$db->queries = array();
$db->next_row = array('cidlookup_id' => 7);
$got_id = cidlookup_did_get('5551000/12345678');
check('f4 (helper): cidlookup_did_get binds the exploded did and returns the id',
	$got_id === 7
	&& $db->queries === array(array('getRow', 'SELECT cidlookup_id FROM cidlookup_incoming WHERE extension = ? AND cidnum = ?', array('5551000', '12345678'), DB_FETCHMODE_ASSOC)),
	'got: '.var_export(array($got_id, $db->queries), true));

$db->queries = array();
check('f4 (helper): cidlookup_did_get with an empty did still returns 0 without querying (previous behavior)',
	cidlookup_did_get('') === 0 && $db->queries === array());

$db->queries = array();
$db->next_row = array('cidlookup_id' => 5, 'description' => 'src');
$got_row = cidlookup_get(5);
check('f4 (helper): cidlookup_get binds the id and still returns the row',
	$db->queries === array(array('getRow', 'SELECT * FROM cidlookup WHERE cidlookup_id = ?', array(5), DB_FETCHMODE_ASSOC))
	&& $got_row === $db->next_row,
	'got: '.var_export(array($got_row, $db->queries), true));

$db->queries = array();
cidlookup_del(5);
check('f4 (helper): cidlookup_del binds the id at both DELETEs',
	$db->queries === array(
		array('query', 'DELETE FROM cidlookup WHERE cidlookup_id = ?', array(5)),
		array('query', 'DELETE FROM cidlookup_incoming WHERE cidlookup_id = ?', array(5)),
	),
	'got: '.var_export($db->queries, true));

/* ---- f5: digium conf writes sanitized ---- */
require $root.'/digium_phones/conf/res_digium_phone_devices.php';

$has_conf_val = function_exists('res_digium_phone_conf_value');
check('f5: res_digium_phone_conf_value() exists', $has_conf_val);
if ($has_conf_val) {
	$conf_out = res_digium_phone_conf_value("Name\n# comment");
	check('f5: "Name\\n# comment" becomes a single line (mid-line # is data, not a comment)',
		$conf_out === 'Name # comment', 'got: '.var_export($conf_out, true));
	// Asterisk's config parser: ';' starts a comment anywhere (literal as '\;'),
	// '#' only at line start (#include/#exec). Verified on Asterisk 24.0.0.
	check('f5: "#" inside a secret is kept (Pa#ss123)',
		res_digium_phone_conf_value('Pa#ss123') === 'Pa#ss123', var_export(res_digium_phone_conf_value('Pa#ss123'), true));
	check('f5: ";" is escaped as a literal, not stripped (a;b -> a\\;b)',
		res_digium_phone_conf_value('a;b') === 'a\\;b', var_export(res_digium_phone_conf_value('a;b'), true));
	check('f5: mixed leading "# [" markers are all dropped',
		res_digium_phone_conf_value('# [evil] x') === 'evil] x', var_export(res_digium_phone_conf_value('# [evil] x'), true));
	check('f5: a key cannot become a #exec/#include directive',
		res_digium_phone_conf_value('#exec /bin/sh') === 'exec /bin/sh', var_export(res_digium_phone_conf_value('#exec /bin/sh'), true));
	check('f5: normal names pass through unchanged (UTF-8 kept)',
		res_digium_phone_conf_value('Recepción 200') === 'Recepción 200');
	check('f5: a leading "[" cannot open a new section',
		substr(res_digium_phone_conf_value('[evil] sect'), 0, 1) !== '[');
}

$dsrc = src('digium_phones/conf/res_digium_phone_devices.php');
check('f5: the full_name write goes through the sanitizer',
	strpos($dsrc, 'full_name=".res_digium_phone_conf_value($device['.$sq.'name'.$sq.'])') !== false);
check('f5: no raw {$key}={$val} settings writes remain',
	strpos($dsrc, '"{$key}={$val}"') === false);
check('f5: all four generic settings loops sanitize key and value',
	substr_count($dsrc, 'res_digium_phone_conf_value($key)."=".res_digium_phone_conf_value($val)') === 4);
check('f5: admin names in alias/alert_info writes are sanitized too',
	strpos($dsrc, 'alias=".res_digium_phone_conf_value') !== false
	&& strpos($dsrc, 'alert_info=".res_digium_phone_conf_value') !== false);

check('no unexpected PHP diagnostics during the test', $php_messages === 0);

exit($failures === 0 ? 0 : 1);
