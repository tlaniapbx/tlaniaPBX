<?php
/*
 * Regression assertions for the Phase-4 call-path audit fixes (11 findings
 * + 2 E_ALL guards) across ivr, queues, findmefollow, paging, voicemail,
 * ringgroups and framework extensions.class.php.
 *
 * Most fixes sit inside dialplan/AGI generation paths that need a full
 * IssabelPBX bootstrap (DB, AMI, astdb), so they are pinned at source
 * level with the exact fixed strings; every piece that CAN run standalone
 * (ext_meetme option pruning, voicemail_get_title) is loaded and
 * exercised directly.
 *
 * Usage: php framework/tests/callpath_fixes_test.php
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

/* chr() shorthands so escaped-string needles stay unambiguous */
$bs = chr(92); // backslash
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

/* first file under $dir containing $needle, or null */
function dir_file_contains($dir, $needle) {
	$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
	foreach ($it as $f) {
		if ($f->isFile() && strtolower(substr($f->getFilename(), -4)) === '.php'
			&& strpos(file_get_contents($f->getPathname()), $needle) !== false) {
			return $f->getPathname();
		}
	}
	return null;
}

/* ---- f1: ivr UPDATE table typo ---- */
$ivr = src('ivr/functions.inc.php');
check('f1: zero "ivr_entires" instances anywhere in the ivr module tree',
	dir_file_contains($root.'/ivr', 'ivr_entires') === null);
check('f1: ivr_change_destination UPDATE targets ivr_entries',
	strpos($ivr, 'UPDATE ivr_entries SET dest = '.$sq.'$new_dest'.$sq.' WHERE dest = '.$sq.'$old_dest'.$sq) !== false);

/* ---- f2: queues cron in_array argument order ---- */
$cron = src('queues/functions.inc/cron.php');
check('f2: reversed in_array() (array as needle, string as haystack) gone',
	strpos($cron, 'in_array(array('.$sq.'annually'.$sq.', '.$sq.'monthly'.$sq.'), $q['.$sq.'cron_schedule'.$sq.'])') === false);
check('f2: corrected in_array(needle, haystack) present',
	strpos($cron, 'in_array($q['.$sq.'cron_schedule'.$sq.'], array('.$sq.'annually'.$sq.', '.$sq.'monthly'.$sq.'))') !== false);
$reversed_throws = false;
try {
	in_array(array('annually', 'monthly'), 'weekly');
} catch (TypeError $e) {
	$reversed_throws = true;
}
check('f2 (behavior): reversed in_array is a PHP 8 TypeError (the retrieve_conf fatal)', $reversed_throws);
check('f2 (behavior): weekly gets a dow, monthly/annually do not',
	in_array('weekly', array('annually', 'monthly')) === false
	&& in_array('monthly', array('annually', 'monthly')) === true
	&& in_array('annually', array('annually', 'monthly')) === true);

/* ---- f3: findmefollow GotoIf label ---- */
$fmf = src('findmefollow/functions.inc.php');
check('f3: malformed GotoIf label "$[${PRIORITY}+2])}" gone',
	strpos($fmf, '$[${PRIORITY}+2])}') === false);
check('f3: exact GotoIf label "$[${PRIORITY}+2]" present',
	strpos($fmf, $sq.'$[${PRIORITY}+2]'.$sq) !== false);

/* ---- f4: paging page.agi PJSIP spy branch ---- */
$agi = src('paging/agi-bin/page.agi');
check('f4: SPAGE branch accepts pjsip tech',
	strpos($agi, '$tech = strtolower($type[0])') !== false
	&& strpos($agi, "== 'pjsip'") !== false);
check('f4: PJSIP endpoint existence check done in-AGI (no AMI)',
	strpos($agi, "agi_get_var('PJSIP_ENDPOINT(") !== false);
check('f4: non-sip/non-pjsip techs are still skipped',
	strpos($agi, "\$tech != 'sip'") !== false);

/* ---- f5: findmefollow fmf-toggle hints for pjsip ---- */
check('f5: fmf-toggle hints generated for sip/iax2/pjsip devices',
	strpos($fmf, "\$device['tech'] == 'pjsip'") !== false);
check('f5: the full tech condition matches the queues hint pattern',
	strpos($fmf, "\$device['tech'] == 'sip' || \$device['tech'] == 'iax2' || \$device['tech'] == 'pjsip'") !== false);

/* ---- f6: queue_conf member display names escaped AND assigned ---- */
$qconf = src('queues/functions.inc/queue_conf.php');
$f6_assigned = '$name = str_replace(' . $sq . ',' . $sq . ',' . $sq . $bs . ',' . $sq . ',$name);';
$assigned_count = substr_count($qconf, $f6_assigned);
check('f6: comma-escaped name ASSIGNED at BOTH member sites (ast_ge_18 + ast_ge_14_25)',
	$assigned_count === 2, "found $assigned_count");
$qconf_stripped = str_replace($f6_assigned, '', $qconf);
check('f6: no discarded (unassigned) comma escape left in queue_conf',
	strpos($qconf_stripped, substr($f6_assigned, 8)) === false);

/* ---- f7: queues dialplan qregex escape assigned ---- */
$qdp = src('queues/functions.inc/dialplan.php');
$f7_assigned = '$qregex = str_replace('.$sq.';'.$sq.','.$sq.$bs.';'.$sq.',$qregex);';
check('f7: "$qregex = str_replace(...)" assigned',
	strpos($qdp, $f7_assigned) !== false);
$qdp_stripped = str_replace($f7_assigned, '', $qdp);
check('f7: no discarded (unassigned) qregex escape left in dialplan.php',
	strpos($qdp_stripped, substr($f7_assigned, 10)) === false);

/* ---- f8: voicemail IMAP guard ---- */
$vm = src('voicemail/functions.inc.php');
check('f8: duplicated "$imapuser" condition gone',
	strpos($vm, 'if ($imapuser!='.$sq.$sq.' && $imapuser!='.$sq.$sq.')') === false);
check('f8: guard tests the IMAP password before writing it',
	strpos($vm, "if (\$imapuser != '' && \$imappassword != '')") !== false);
check('f8: $imappassword defaulted like $imapuser (no undefined variable)',
	strpos($vm, '$imappassword = isset($imappassword) ? $imappassword : '.$sq.$sq.';') !== false);

/* ---- f9: voicemail_get_title dead switch deleted ---- */
$vt = func_src('voicemail/functions.inc.php', 'voicemail_get_title');
check('f9: voicemail_get_title found in source', $vt !== null);
if ($vt !== null) {
	check('f9: unreachable switch after the early return deleted',
		strpos($vt, 'switch') === false
		&& strpos($vt, 'Timezone Definitions') === false
		&& strpos($vt, 'Invalid Action') === false
		&& strpos($vt, 'return $title;') !== false);
}

/* ---- f10: ivr parameterized queries ---- */
$gd = func_src('ivr/functions.inc.php', 'ivr_get_details');
check('f10: ivr_get_details found in source', $gd !== null);
if ($gd !== null) {
	check('f10: ivr_get_details has no interpolated "$id"',
		strpos($gd, '" . $id') === false && strpos($gd, '$id . "') === false
		&& strpos($gd, $sq.'$id'.$sq) === false && strpos($gd, '"$id') === false);
	check('f10: ivr_get_details uses a ? placeholder with a params array',
		strpos($gd, 'id = ?') !== false && strpos($gd, 'getAll($sql, $params, DB_FETCHMODE_ASSOC)') !== false);
}
$ru = func_src('ivr/functions.inc.php', 'ivr_recordings_usage');
check('f10: ivr_recordings_usage found in source', $ru !== null);
if ($ru !== null) {
	check('f10: ivr_recordings_usage has no interpolated "$recording_id"',
		strpos($ru, $sq.'$recording_id'.$sq) === false && strpos($ru, '" . $recording_id') === false);
	check('f10: ivr_recordings_usage passes 5 ? placeholders as params',
		substr_count($ru, '= ?') === 5 && strpos($ru, 'getAll($sql, array(') !== false);
}
$cd = func_src('ivr/functions.inc.php', 'ivr_check_destinations');
check('f10: ivr_check_destinations found in source', $cd !== null);
if ($cd !== null) {
	check('f10: ivr_check_destinations no longer implodes $dest into quotes',
		strpos($cd, 'implode("'.$sq.$sq.'", $dest)') === false);
	check('f10: ivr_check_destinations uses ? placeholders for the IN() list',
		strpos($cd, 'array_fill(0, count($dest), "?")') !== false
		&& strpos($cd, 'getAll($sql, $params, DB_FETCHMODE_ASSOC)') !== false);
}

/* ---- f11: ext_meetme confbridge option pruning ---- */
if (!function_exists('__')) {
	function __($msgid) {
		return $msgid;
	}
}
define('ISSABELPBX_IS_AUTH', true);
require $root.'/framework/amp_conf/htdocs/admin/libraries/extensions.class.php';
check('f11: "$stra[$i]" typo gone from extensions.class.php',
	strpos(src('framework/amp_conf/htdocs/admin/libraries/extensions.class.php'), '$stra[$i]') === false);

$amp_conf['ASTCONFAPP'] = 'app_confbridge';
$m = new ext_meetme('777', 'abc${PIN}tx');
check('f11 (helper): mixed var+literal options keep literals and strip meetme-only chars',
	$m->output() === 'ConfBridge(777,ac${PIN},,)', 'got: '.$m->output());
$m2 = new ext_meetme('888', 'bwtX');
check('f11 (helper): pure-literal options still pruned (previous behavior)',
	$m2->output() === 'ConfBridge(888,w,,)', 'got: '.$m2->output());
$amp_conf['ASTCONFAPP'] = 'app_meetme';
$m3 = new ext_meetme('999', 'abc');
check('f11 (helper): app_meetme options untouched (previous behavior)',
	$m3->output() === 'MeetMe(999,abc,,)', 'got: '.$m3->output());

/* ---- f9 helper: voicemail_get_title callable for every action ---- */
require $root.'/voicemail/functions.inc.php';
check('f9 (helper): voicemail_get_title returns the h2 title for every action',
	voicemail_get_title('tz', 'default', '100') === '<h2>Voicemail Administration</h2>'
	&& voicemail_get_title('bsettings') === '<h2>Voicemail Administration</h2>');

/* ---- f12/f13: E_ALL isset guards ---- */
check('f12: FOLLOWME_AUTO_CREATE read through an isset guard',
	strpos($fmf, "isset(\$amp_conf['FOLLOWME_AUTO_CREATE']) && \$amp_conf['FOLLOWME_AUTO_CREATE']") !== false);
check('f12: unguarded top-level raw read gone (the include-time one)',
	preg_match('/^if \(\$amp_conf\[.FOLLOWME_AUTO_CREATE.\]\) \{$/m', $fmf) === 0);
$rg = src('ringgroups/functions.inc.php');
check('f13: EXTENSION_LIST_RINGGROUPS read through an isset guard',
	strpos($rg, "isset(\$amp_conf['EXTENSION_LIST_RINGGROUPS']) && \$amp_conf['EXTENSION_LIST_RINGGROUPS']") !== false);
check('f13: unguarded raw read gone',
	strpos($rg, 'if ($amp_conf['.$sq.'EXTENSION_LIST_RINGGROUPS'.$sq.']) {') === false);

check('no unexpected PHP diagnostics during the test', $php_messages === 0);

exit($failures === 0 ? 0 : 1);
