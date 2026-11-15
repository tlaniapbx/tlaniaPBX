<?php
/*
 * Regression tests for the MoH upload filename safety fix (SEC-2, CWE-78 + CWE-22):
 * music_validate_filename() in music/functions.inc.php must reject uploaded file
 * names carrying path traversal, shell metacharacters, control characters or
 * excessive length, and must accept ordinary MoH audio names. page.music.php
 * uses the validated result to build every destination path and every
 * escapeshellarg()-quoted exec() argument.
 *
 * Usage: php framework/tests/music_upload_safety_test.php
 * Prints one PASS/FAIL line per assertion; exits 1 when any assertion fails.
 * Not packaged into the web root: install_amp copies amp_conf/ only.
 */

error_reporting(E_ALL);
ini_set('display_errors', '1');

define('ISSABELPBX_IS_AUTH', true);
require __DIR__.'/../../music/functions.inc.php';

$failures = 0;
function check($name, $ok, $detail = '') {
	global $failures;
	echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
	if (!$ok) {
		$failures++;
	}
}

if (!function_exists('music_validate_filename')) {
	echo "FAIL: music_validate_filename() is not defined in music/functions.inc.php\n";
	exit(1);
}

/*
 * Rejected: path traversal and separators.
 * Choice pinned here: a name containing a path separator is rejected outright,
 * not silently stripped to its basename.
 */
$rejected = array(
	'../../etc/passwd' => 'unix traversal',
	'..\\x'            => 'windows traversal',
	'..'               => 'dot-dot alone',
	'.random'          => 'leading dot (module control/hidden file)',
	'sub/file.wav'     => 'nested path',
	'a\\b.wav'         => 'backslash inside name',
);
foreach ($rejected as $bad => $why) {
	$r = music_validate_filename($bad);
	check("reject $why (".json_encode($bad).')', $r === false, 'returned '.var_export($r, true));
}

/* Rejected: shell metacharacters and other command-injection payloads. */
$rejected_meta = array('a;id', '$(id)', '`id`', 'x&id.wav', 'a|b.wav', 'a b\'c.wav', 'a"b".wav', 'a*b.wav');
foreach ($rejected_meta as $bad) {
	$r = music_validate_filename($bad);
	check('reject shell metacharacters ('.json_encode($bad).')', $r === false, 'returned '.var_export($r, true));
}

/* Rejected: control characters and empty/blank names. */
$rejected_ctl = array("a\nb", "a\rb", "a\tb", '', '   ');
foreach ($rejected_ctl as $bad) {
	$r = music_validate_filename($bad);
	check('reject control/blank name ('.json_encode($bad).')', $r === false, 'returned '.var_export($r, true));
}

/* Rejected: length. The cap is 100 characters total. */
check('reject 300-char name', music_validate_filename(str_repeat('a', 300).'.wav') === false);
check('reject 300-char name (no extension)', music_validate_filename(str_repeat('a', 300)) === false);
check('reject 101-char name', music_validate_filename(str_repeat('a', 96).'.wavx') === false);

/* Rejected: non-string input (forged multipart array name, null). */
check('reject array name', music_validate_filename(array('a.wav')) === false);
check('reject null name', music_validate_filename(null) === false);

/*
 * Accepted: ordinary MoH audio names, returned unchanged.
 * Choice pinned here: spaces ARE allowed by the whitelist.
 */
$accepted = array(
	'jazz_loop.wav',
	'Jazz Loop 01.wav',
	'100-Mix.MP3',
	'a',
	str_repeat('b', 96).'.wav', // exactly at the 100-character cap
);
foreach ($accepted as $good) {
	$r = music_validate_filename($good);
	check('accept ('.json_encode($good).')', $r === $good, 'returned '.var_export($r, true));
}

/* Accepted results must be free of separators and shell metacharacters. */
$r = music_validate_filename('Jazz Loop 01.wav');
check('accepted name has no separators or shell metacharacters',
	strpbrk((string)$r, "/\\\"'`;&|<>()\n\r\t\0") === false);

echo ($failures === 0 ? "ALL PASS\n" : "$failures FAILED\n");
exit($failures === 0 ? 0 : 1);
