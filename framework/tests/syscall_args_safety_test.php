<?php
/*
 * Regression test for the System() argument sanitization in the callback,
 * dictate and timeconditions modules (shell injection findings SEC-6, SEC-7
 * and SEC-8): the helpers whitelist each value handed to a System() command
 * so no shell or dialplan metacharacter survives, legitimate values pass
 * through unchanged, and the generated dialplan wraps the runtime variables
 * in FILTER() with matching whitelists right where the System() lines are
 * built.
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
require __DIR__.'/../../callback/functions.inc.php';
require __DIR__.'/../../dictate/functions.inc.php';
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

	/* SLEEP is forced to a plain integer. */
	check('sleep 15 stays the integer 15',
		callback_system_safe_sleep('15') === '15' && ctype_digit(callback_system_safe_sleep('15')));
	check('sleep "; rm -rf /" becomes an integer',
		callback_system_safe_sleep('"; rm -rf /') === '0' && ctype_digit(callback_system_safe_sleep('"; rm -rf /')),
		var_export(callback_system_safe_sleep('"; rm -rf /'), true));
}

/* The dialplan layer: the generated System() lines filter the runtime
   variables with whitelists matching the helpers above. */
$src = file_get_contents(__DIR__.'/../../callback/functions.inc.php');
check('callback System() filters ${CALL} where the command is built',
	strpos($src, '/bin/callback ${FILTER(0-9a-zA-Z+*#,${CALL})}') !== false);
$src = file_get_contents(__DIR__.'/../../dictate/functions.inc.php');
check('dictate System() filters ${DICTEMAIL} where the command is built',
	strpos($src, '--to ${FILTER(A-Za-z0-9._%+@-,${DICTEMAIL})}') !== false);
check('dictate System() filters ${NAME} where the command is built',
	strpos($src, '${FILTER(A-Za-z0-9 .\,()-,${NAME})}') !== false);
check('dictate_update() stores a sanitized dictation email',
	strpos($src, 'database_put("AMPUSER",$ext."/dictate/email",dictate_safe_email($email))') !== false);
$src = file_get_contents(__DIR__.'/../../timeconditions/functions.inc.php');
check('timeconditions System() filters ${CALLERID(number)} where the command is built',
	strpos($src, '${FILTER(0-9+*#,${CALLERID(number)})}') !== false);

check('no PHP messages', $php_messages === 0, "$php_messages message(s)");

echo ($failures === 0 ? "ALL PASS\n" : "$failures FAILED\n");
exit($failures === 0 ? 0 : 1);
