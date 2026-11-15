<?php
/*
 * SEC-1 (CWE-78) regression test for the fax module's System() line.
 *
 * ext-fax hands a received fax to
 *   System(fax2mail.php ... --callerid '<CALLERID(all)>')
 * where CALLERID(all) is set by the inbound caller, so the old STRREPLACE()
 * quote mangling (quotes only) left $(), backticks, ;, |, &, $IFS and newlines
 * alive inside a shell command. fax_get_config() now whitelists the value with
 * Asterisk's FILTER() using the same allowed set as fax_sanitize_callerid();
 * fax2mail.php itself only prints --callerid in the email subject/body.
 *
 * Usage: php -d error_reporting=-1 framework/tests/fax_shell_safety_test.php
 * Prints one PASS/FAIL line per assertion; exits 1 when any assertion fails.
 * Not packaged into the web root: install_amp copies amp_conf/ only.
 */

error_reporting(E_ALL);
set_error_handler(function ($errno, $errstr, $errfile, $errline) {
	fwrite(STDERR, "PHP message: $errstr at $errfile:$errline\n");
	$GLOBALS['php_messages']++;
	return true;
});
$php_messages = 0;

if (!function_exists('__')) {
	function __($msgid) {
		return $msgid;
	}
}
define('ISSABELPBX_IS_AUTH', true);
require __DIR__.'/../../fax/functions.inc.php';

$failures = 0;
function check($name, $ok, $detail = '') {
	global $failures;
	echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
	if (!$ok) {
		$failures++;
	}
}

check('fax_sanitize_callerid() exists', function_exists('fax_sanitize_callerid'));
check('fax_callerid_allowed_chars() exists', function_exists('fax_callerid_allowed_chars'));
if (function_exists('fax_callerid_allowed_chars')) {
	check('allowed set is the email/display whitelist (letters, digits, space and + - . ( ) : @ _ < >)',
		fax_callerid_allowed_chars() === 'A-Za-z0-9 +.():@_<>-', fax_callerid_allowed_chars());
}

/* Hostile caller-ids: nothing shell-usable may survive the whitelist. */
$hostile = array(
	'$(id)'                    => 'command substitution',
	'`id`'                     => 'backtick substitution',
	'a;id'                     => 'semicolon',
	'a&&id'                    => 'and list',
	'a|id'                     => 'pipeline',
	'$IFS'                     => 'IFS word splitting',
	"evil\nid"                 => 'newline',
	"evil\r\nid"               => 'CR/LF',
	'"quoted"'                 => 'double quote',
	"O'Brien"                  => 'single quote',
	'"a" $(id) `id`; b|c && d' => 'all of them at once',
);
$forbidden = array('$', '`', ';', '|', '&', "\n", "\r", '"', "'");
foreach ($hostile as $cid => $what) {
	if (!function_exists('fax_sanitize_callerid')) {
		check("hostile callerid ($what): sanitized", false, 'fax_sanitize_callerid() missing');
		continue;
	}
	$clean = fax_sanitize_callerid($cid);
	$left = '';
	foreach ($forbidden as $f) {
		if (strpos($clean, $f) !== false) {
			$left .= ' '.var_export($f, true);
		}
	}
	check("hostile callerid ($what): sanitized", $left === '',
		'fax_sanitize_callerid('.var_export($cid, true).') = '.var_export($clean, true).'; still contains:'.$left);
}

if (function_exists('fax_sanitize_callerid')) {
	/* A normal caller-id keeps a usable --callerid value. The whitelist is
	 * ASCII by design (FILTER() matches bytes), so the accent goes while
	 * name and number stay readable. */
	check('legitimate callerid stays readable',
		fax_sanitize_callerid('"María Pérez" <+5491123344>') === 'Mara Prez <+5491123344>',
		var_export(fax_sanitize_callerid('"María Pérez" <+5491123344>'), true));
	check('numeric callerid is untouched',
		fax_sanitize_callerid('+54911223344') === '+54911223344');
	check('empty callerid stays empty (fax2mail falls back to a generic subject)',
		fax_sanitize_callerid('') === '');
}

/* The dialplan itself: the System() line filters CALLERID(all) through the
 * shared allowed set instead of the old quote-only STRREPLACE()/REPLACE().
 * The needles are built with chr() because the generated PHP source quotes
 * and backslashes them. */
$src = file_get_contents(__DIR__.'/../../fax/functions.inc.php');
$bs = chr(92); /* backslash */
$sq = chr(39); /* single quote */
$sys_open = '--callerid '.$bs.$sq.'${FILTER(';
$sys_set = '.fax_callerid_allowed_chars().'.$sq.',${CALLERID(all)})}';
check('one --callerid argument is built', substr_count($src, '--callerid') === 1);
check('the System() line opens a single-quoted FILTER() for callerid',
	strpos($src, $sys_open) !== false, 'needle not found: '.$sys_open);
check('the System() line filters CALLERID(all) with the shared allowed set',
	strpos($src, $sys_set) !== false, 'needle not found: '.$sys_set);
check('the quote-only STRREPLACE()/REPLACE() fallbacks are gone',
	strpos($src, 'STRREPLACE(CALLERID') === false && strpos($src, '${REPLACE(CALLERID') === false);

check('no PHP messages', $php_messages === 0, "$php_messages message(s)");

echo ($failures === 0 ? "ALL PASS\n" : "$failures FAILED\n");
exit($failures === 0 ? 0 : 1);
