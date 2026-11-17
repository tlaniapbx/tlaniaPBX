<?php
/*
 * Regression test for recordings filename handling (R3 of the 2026-11-16 review).
 *
 *  - recordings_safe_filename() must keep non-ASCII letters: Issabel is used
 *    mostly in Spanish, and a recording named "Menú" was saved on disk as
 *    custom/Menú.wav but looked up as custom/Men.wav ("Can not read file!").
 *  - The macro-systemrecording re-record path removes the old versions with
 *    System(rm ...). Its FILTER() set dropped '/' (custom/welcome became
 *    customwelcome, so the old audio survived) and, because Asterisk reads a
 *    trailing '-' as an unfinished range, '-' as well. The set now starts
 *    with '-', keeps '/' and UTF-8 bytes (\x80-\xff), the argument is
 *    double-quoted for the shell, and a '..' in the name skips the rm.
 *    (FILTER behavior with this set verified on Asterisk 24.0.0: hostile
 *    "$(id)`id`\"'|&>\" are removed, "custom/Ñu principal-1" is kept.)
 *
 * Usage: php -d error_reporting=-1 framework/tests/recordings_filename_test.php
 * Prints one PASS/FAIL line per assertion; exits 1 when any assertion fails.
 */

error_reporting(E_ALL);
set_error_handler(function ($errno, $errstr, $errfile, $errline) {
	fwrite(STDERR, "PHP message: $errstr at $errfile:$errline\n");
	$GLOBALS['php_messages']++;
	return true;
});
$php_messages = 0;

$failures = 0;
function check($name, $ok, $detail = '') {
	global $failures;
	echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
	if (!$ok) {
		$failures++;
	}
}

$src = file_get_contents(__DIR__.'/../../recordings/functions.inc.php');
if (preg_match('/function recordings_safe_filename\(.*?\n}\n/s', $src, $m)) {
	eval($m[0]);
}
check('recordings_safe_filename() found', function_exists('recordings_safe_filename'));

if (function_exists('recordings_safe_filename')) {
	$keep = array(
		'custom/Menú principal'   => 'custom/Menú principal',
		'custom/Atención-cliente' => 'custom/Atención-cliente',
		'custom/Año_2026.wav'     => 'custom/Año_2026.wav',
		'intro&outro'             => 'intro&outro',
		'200-ivrrecording'        => '200-ivrrecording',
		'custom/meeting1'         => 'custom/meeting1',
	);
	foreach ($keep as $in => $want) {
		$got = recordings_safe_filename($in);
		check("kept: $in", $got === $want, var_export($got, true));
	}
	$strip = array(
		'../../etc/passwd'       => 'etc/passwd',
		'custom/$(id)`id`;x|y'   => 'custom/ididxy',
		"custom/a\"b'c\nd"       => 'custom/abcd',
		'/custom/x/'             => 'custom/x',
	);
	foreach ($strip as $in => $want) {
		$got = recordings_safe_filename($in);
		check('stripped: '.addcslashes($in, "\n"), $got === $want, var_export($got, true));
	}
	$got = recordings_safe_filename("custom/bad\xffbyte");
	check('invalid UTF-8 does not empty the name', $got === 'custom/badbyte', var_export($got, true));
}

/* Generated re-record removal line. */
check("re-record rm keeps '/', '-' and UTF-8 bytes (FILTER set starts with '-')",
	strpos($src, '${FILTER(-A-Za-z0-9 ._/\\x80-\\xff,${RECFILE})}') !== false);
check('re-record rm argument is double-quoted for the shell, glob outside the quotes',
	strpos($src, "'rm \"\${ASTDATADIR}/sounds/\${RECRM}\".*'") !== false);
check("re-record skips the rm when the name contains '..'",
	strpos($src, '${REGEX("[.][.]" ${RECRM})}') !== false);
check('old FILTER set (drops / and -) is gone', strpos($src, 'FILTER(A-Za-z0-9 ._-,${RECFILE})') === false);

check('no PHP warnings/notices/deprecations', $php_messages === 0, "$php_messages message(s)");
echo $failures ? "FAILED: $failures\n" : "ALL PASS\n";
exit($failures ? 1 : 0);
