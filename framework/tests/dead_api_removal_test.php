<?php
/*
 * Regression test for the TD-11 dead-code removal in extensions.class.php:
 * the ext_deadagi, ext_mysql_* (x5), ext_meetmeadmin and ext_sipremoveheader
 * classes were deleted after a zero-caller audit; DeadAGI() (removed in
 * Asterisk 23) and MYSQL() (removed in Asterisk 20) must never come back as
 * dialplan emitters, while ext_meetme, ext_execif::modernApp() and the
 * Gosub-based macro emission must stay intact (conferences and the whole
 * dialplan engine depend on them).
 *
 * The phpagi SIPAddHeader helper is NOT removed: it stays as the chan_sip-only
 * legacy API. TD-30 moved the live callers (core/agi-bin/dialparties.agi, and
 * directory/agi-bin/directory.agi through set_alertinfo()) onto
 * set_sipheader()/HASH(__SIPHEADERS), so no live caller remains, but both
 * phpagi copies must keep the helper; this test pins that (the
 * "(live caller: ...)" check labels below are pre-TD-30 wording).
 *
 * Usage: php framework/tests/dead_api_removal_test.php
 * Prints one PASS/FAIL line per assertion; exits 1 when any assertion fails.
 * Not packaged into the web root: install_amp copies amp_conf/ only.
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

$libDir = __DIR__.'/../amp_conf/htdocs/admin/libraries';
$ext = file_get_contents($libDir.'/extensions.class.php');
check('read extensions.class.php', $ext !== false && $ext !== '');
if ($ext === false || $ext === '') {
	exit(1);
}

/* 1. Removed class declarations must be gone from extensions.class.php. */
$removedClasses = array(
	'ext_deadagi',
	'ext_mysql_connect',
	'ext_mysql_query',
	'ext_mysql_fetch',
	'ext_mysql_clear',
	'ext_mysql_disconnect',
	'ext_meetmeadmin',
	'ext_sipremoveheader',
);
foreach ($removedClasses as $class) {
	check("removed class $class is no longer declared",
		strpos($ext, 'class '.$class.' ') === false
		&& strpos($ext, 'class '.$class."\n") === false
		&& strpos($ext, 'class '.$class."\r") === false
		&& strpos($ext, 'class '.$class."\t") === false);
}

/* 2. Hostile-token scan: no DeadAGI( or MYSQL( emission anywhere in the file. */
check('no DeadAGI( emission left in extensions.class.php', strpos($ext, 'DeadAGI(') === false);
check('no MYSQL( emission left in extensions.class.php', strpos($ext, 'MYSQL(') === false);
check('no lowercase deadagi reference left', stripos($ext, 'deadagi') === false);
check('no ext_mysql_ reference left', strpos($ext, 'ext_mysql_') === false);

/* 3. Preservation spot checks: the live emitters must be intact. */
check('class ext_meetme is still declared (conferences depends on it)',
	strpos($ext, 'class ext_meetme ') !== false);
check("ext_meetme still selects ConfBridge (ASTCONFAPP=app_confbridge)",
	strpos($ext, "\$this->app = 'ConfBridge';") !== false);
check("ext_meetme still selects MeetMe (ASTCONFAPP=app_meetme)",
	strpos($ext, "\$this->app = 'MeetMe';") !== false);
check('ext_meetme still emits through $this->app(...)',
	strpos($ext, '$this->app . "("') !== false);
check('ext_execif::modernApp() is still declared',
	strpos($ext, 'function modernApp(') !== false);
check('ext_execif still routes apps through modernApp()',
	strpos($ext, 'self::modernApp(') !== false);
check('macro emission still Gosub-based (Gosub(macro-...',
	strpos($ext, '"Gosub(macro-"') !== false);
check('generateConf() still appends Return()',
	strpos($ext, 'Return()') !== false);

/* 4. phpagi SIPAddHeader helper must stay: chan_sip-only legacy API (TD-30). */
foreach (array(
	__DIR__.'/../amp_conf/agi-bin/phpagi.php' => 'framework/amp_conf/agi-bin/phpagi.php',
	dirname(dirname(__DIR__)).'/superfecta/agi/phpagi.php' => 'superfecta/agi/phpagi.php',
) as $path => $label) {
	$src = @file_get_contents($path);
	if ($src === false) {
		check("phpagi copy readable: $label", false, "cannot read $path");
		continue;
	}
	check("exec_sipaddheader() kept in $label (live caller: dialparties.agi)",
		strpos($src, 'function exec_sipaddheader(') !== false);
	check("set_alertinfo() kept in $label (wraps exec_sipaddheader)",
		strpos($src, 'function set_alertinfo(') !== false);
}

exit($failures > 0 ? 1 : 0);
