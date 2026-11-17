<?php
/*
 * Regression test for the System() argument sanitization in the callback,
 * dictate and timeconditions modules (shell injection findings SEC-6, SEC-7
 * and SEC-8): the helpers whitelist each value handed to a System() command
 * so no shell or dialplan metacharacter survives, legitimate values pass
 * through unchanged, and the generated dialplan wraps the runtime variables
 * in FILTER() with matching whitelists right where the System() lines are
 * built. The SEC-12 follow-up extends this to the dictate filename/format
 * and to the recordings filename feeding the macro-systemrecording rm.
 *
 * Usage: php -d error_reporting=-1 framework/tests/syscall_args_safety_test.php
 * Prints one PASS/FAIL line per assertion; exits 1 when any assertion fails.
 */

error_reporting(E_ALL);
set_error_handler(function ($errno, $errstr, $errfile, $errline) {
	fwrite(STDERR, "PHP message: $errstr at $errfile:$errline\n");
	$GLOBALS['php_messages']++;
	return true;
});
$php_messages = 0;

define('ISSABELPBX_IS_AUTH', true);
/* recordings/functions.inc.php reads $amp_conf at include time */
$amp_conf = array('ASTSPOOLDIR' => '/var/spool/asterisk');
require __DIR__.'/../../callback/functions.inc.php';
require __DIR__.'/../../dictate/functions.inc.php';
require __DIR__.'/../../recordings/functions.inc.php';
require __DIR__.'/../../timeconditions/functions.inc.php';

$failures = 0;
function check($name, $ok, $detail = '') {
	global $failures;
	echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
	if (!$ok) {
		$failures++;
	}
}

/* Hostile payloads must lose every shell (and dialplan) metacharacter. */
$hostile = array('$(id)', '`id`', 'a;id', 'a&&b', 'a|b', '$IFS', "a\nb", "a\rb",
	'a"b', "a'b", "'; rm -rf /", '<$(reboot)>');
$forbidden = array('$', '`', ';', '|', '&', "\r", "\n", '"', "'");

$helpers = array(
	'callback_system_safe_chars' => 'callback/functions.inc.php',
	'callback_system_safe_sleep' => 'callback/functions.inc.php',
	'dictate_safe_email' => 'dictate/functions.inc.php',
	'dictate_safe_name' => 'dictate/functions.inc.php',
	'dictate_safe_filename' => 'dictate/functions.inc.php',
	'dictate_safe_format' => 'dictate/functions.inc.php',
	'timeconditions_safe_number' => 'timeconditions/functions.inc.php',
);

$missing = array();
foreach ($helpers as $fn => $file) {
	if (!function_exists($fn)) {
		$missing[] = "$fn() in $file";
	}
}
check('sanitization helpers exist in the module functions.inc.php files',
	count($missing) === 0, implode(', ', $missing));

if (count($missing) === 0) {
	foreach ($helpers as $fn => $file) {
		$bad = array();
		foreach ($hostile as $payload) {
			$out = $fn($payload);
			foreach ($forbidden as $ch) {
				if (strpos($out, $ch) !== false) {
					$bad[] = $fn.'('.var_export($payload, true).') => '.var_export($out, true);
					break;
				}
			}
		}
		check("$fn() strips shell metacharacters from hostile input", count($bad) === 0, implode('; ', $bad));
	}

	/* Legitimate values must pass through untouched. */
	check('callback number survives whitelisting',
		callback_system_safe_chars('+54911223344') === '+54911223344',
		var_export(callback_system_safe_chars('+54911223344'), true));
	check('callback destination survives whitelisting',
		callback_system_safe_chars('ext-local.200.1') === 'ext-local.200.1'
		&& callback_system_safe_chars('from-trunk-sip-provider.100.1') === 'from-trunk-sip-provider.100.1',
		var_export(callback_system_safe_chars('from-trunk-sip-provider.100.1'), true));
	check('dictate email survives whitelisting',
		dictate_safe_email('user@example.com') === 'user@example.com'
		&& dictate_safe_email('first.last+tag@example-domain.com') === 'first.last+tag@example-domain.com',
		var_export(dictate_safe_email('user@example.com'), true));
	check('dictate name survives whitelisting',
		dictate_safe_name('John Doe') === 'John Doe'
		&& dictate_safe_name('Smith, J. R.') === 'Smith, J. R.',
		var_export(dictate_safe_name('John Doe'), true));
	check('timeconditions number survives whitelisting',
		timeconditions_safe_number('+54911223344') === '+54911223344',
		var_export(timeconditions_safe_number('+54911223344'), true));
	check('dictate filename survives whitelisting',
		dictate_safe_filename('recording1.wav') === 'recording1.wav'
		&& dictate_safe_filename('VarTosterb') === 'VarTosterb'
		&& dictate_safe_filename('my dictation-2_v3') === 'my dictation-2_v3',
		var_export(dictate_safe_filename('recording1.wav'), true));
	check('dictate filename neutralizes path traversal',
		strpos(dictate_safe_filename('../../etc/x'), '/') === false
		&& dictate_safe_filename('../../etc/x') === '....etcx',
		var_export(dictate_safe_filename('../../etc/x'), true));
	check('dictate format survives whitelisting',
		dictate_safe_format('gsm') === 'gsm'
		&& dictate_safe_format('wav') === 'wav'
		&& dictate_safe_format('ogg') === 'ogg',
		var_export(dictate_safe_format('gsm'), true));
	check('dictate format neutralizes hostile format strings',
		preg_match('/^[a-z0-9]*$/', dictate_safe_format('gsm; rm -rf /')) === 1
		&& dictate_safe_format('$(id)') === 'id'
		&& preg_match('/^[a-z0-9]*$/', dictate_safe_format('wav"; touch /tmp/x')) === 1,
		var_export(dictate_safe_format('gsm; rm -rf /'), true));

	/* SLEEP is forced to a plain integer. */
	check('sleep 15 stays the integer 15',
		callback_system_safe_sleep('15') === '15' && ctype_digit(callback_system_safe_sleep('15')));
	check('sleep "; rm -rf /" becomes an integer',
		callback_system_safe_sleep('"; rm -rf /') === '0' && ctype_digit(callback_system_safe_sleep('"; rm -rf /')),
		var_export(callback_system_safe_sleep('"; rm -rf /'), true));
}

/* SEC-12: recordings filenames are stored through
   recordings_safe_filename(): filename characters plus the '/' (sound-file
   subdirectories) and '&' (compound recordings) the module legitimately
   stores, with path traversal ('..') and any leading '/' dropped. '&' is
   kept on purpose (compound playback separator); the System() rm strips
   it again through FILTER() at the dialplan layer. */
if (function_exists('recordings_safe_filename')) {
	$rec_bad = array();
	foreach (array_merge($hostile, array('../../etc/x', '/etc/cron.d/x', 'custom/../../etc/x')) as $payload) {
		$out = recordings_safe_filename($payload);
		if (!preg_match('/^[A-Za-z0-9 .\/_&\-]*$/', $out)
			|| strpos($out, '..') !== false
			|| strpos($out, '/') === 0) {
			$rec_bad[] = var_export($payload, true).' => '.var_export($out, true);
		}
	}
	check('recordings_safe_filename() strips traversal and shell metacharacters',
		count($rec_bad) === 0, implode('; ', $rec_bad));
	check('recordings filename survives whitelisting',
		recordings_safe_filename('custom/meeting1') === 'custom/meeting1'
		&& recordings_safe_filename('intro&outro') === 'intro&outro'
		&& recordings_safe_filename('200-ivrrecording') === '200-ivrrecording',
		var_export(recordings_safe_filename('custom/meeting1'), true));
} else {
	check('recordings_safe_filename() exists in recordings/functions.inc.php', false);
}

/* The dialplan layer: the generated System() lines filter the runtime
   variables with whitelists matching the helpers above. */
$src = file_get_contents(__DIR__.'/../../callback/functions.inc.php');
check('callback System() filters ${CALL} where the command is built',
	strpos($src, '/bin/callback ${FILTER(0-9a-zA-Z+*#,${CALL})}') !== false);
$src = file_get_contents(__DIR__.'/../../dictate/functions.inc.php');
check('dictate System() filters ${DICTEMAIL} where the command is built',
	strpos($src, '--to ${FILTER(-A-Za-z0-9._%+@,${DICTEMAIL})}') !== false);
check('dictate System() filters ${NAME} where the command is built',
	strpos($src, '${FILTER(-A-Za-z0-9 .\,(),${NAME})}') !== false);
check('dictate_update() stores a sanitized dictation email',
	strpos($src, 'database_put("AMPUSER",$ext."/dictate/email",dictate_safe_email($email))') !== false);
check('dictate System() filters ${DICTFILE} where the command is built',
	strpos($src, '/${FILTER(A-Za-z0-9 ._-,${DICTFILE})}.raw') !== false);
check('dictate System() filters ${DICTFMT} where the command is built',
	strpos($src, '--format ${FILTER(a-z0-9,${DICTFMT})}') !== false);
check('dictate_update() stores a sanitized dictation format',
	strpos($src, 'database_put("AMPUSER",$ext."/dictate/format",dictate_safe_format($fmt))') !== false);
$src = file_get_contents(__DIR__.'/../../timeconditions/functions.inc.php');
check('timeconditions System() filters ${CALLERID(number)} where the command is built',
	strpos($src, '${FILTER(0-9+*#,${CALLERID(number)})}') !== false);
$src = file_get_contents(__DIR__.'/../../recordings/functions.inc.php');
check('recordings System() filters ${RECFILE} where the command is built',
	strpos($src, '${FILTER(-A-Za-z0-9 ._/\x80-\xff,${RECFILE})}') !== false
	&& strpos($src, 'rm "${ASTDATADIR}/sounds/${RECRM}".*') !== false);

/* Asterisk's FILTER() reads a trailing '-' in the allowed set as an
   unfinished range and drops the hyphen itself (verified on Asterisk 24.0.0:
   FILTER(A-Za-z0-9 ._-,custom/x-1) gives customx1). A '-' meant literally
   must come first. Scan every generated FILTER() set in the modules. */
$trailing = array();
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__.'/../..', FilesystemIterator::SKIP_DOTS));
foreach ($it as $f) {
	$path = $f->getPathname();
	if (substr($path, -4) !== '.php' || strpos($path, '/framework/tests/') !== false || strpos($path, '/.git/') !== false) {
		continue;
	}
	// the set runs to the first comma not escaped as '\,'
	if (preg_match_all('/FILTER\(((?:\\\\,|[^,])*)-,/', file_get_contents($path), $mm)) {
		foreach ($mm[1] as $set) {
			$trailing[] = str_replace(realpath(__DIR__.'/../..').'/', '', realpath($path)).": FILTER($set-,";
		}
	}
}
check("no FILTER() set ends with a literal '-' (Asterisk drops it)", $trailing === array(), implode("\n  ", $trailing));
check('recordings_add() and recordings_set_file() store sanitized filenames',
	strpos($src, '$filename = recordings_safe_filename($filename);') !== false
	&& strpos($src, "rtrim(recordings_safe_filename(\$filename), '&')") !== false);

check('no PHP messages', $php_messages === 0, "$php_messages message(s)");

echo ($failures === 0 ? "ALL PASS\n" : "$failures FAILED\n");
exit($failures === 0 ? 0 : 1);
