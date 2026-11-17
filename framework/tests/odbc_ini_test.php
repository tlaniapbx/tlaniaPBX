<?php
/*
 * Deterministic test for install_odbc_ini() (libissabelpbx.install.php):
 * result strings, file modes, and the in-place fallback used when the
 * directory of odbc.ini is not writable but the file itself is.
 *
 * Usage: php framework/tests/odbc_ini_test.php
 * Run it as a regular user (root ignores directory permissions).
 * Prints one PASS/FAIL line per assertion; exits 1 when any assertion fails.
 */

error_reporting(E_ALL);
function out($text) { echo "  out: $text\n"; }
require_once __DIR__.'/../libissabelpbx.install.php';

$failures = 0;
function check($name, $ok, $detail = '') {
	global $failures;
	echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
	if (!$ok) {
		$failures++;
	}
}
function mode($file) {
	clearstatcache();
	return decoct(fileperms($file) & 07777);
}

if (posix_geteuid() === 0) {
	echo "SKIP: run as a regular user, root can write to read-only directories\n";
	exit(0);
}

$dir = sys_get_temp_dir().'/odbc_ini_test.'.bin2hex(random_bytes(4));
mkdir($dir, 0700);
$conf = array('AMPDBHOST' => 'db.example', 'AMPDBNAME' => 'asterisk');
umask(022);

$r = install_odbc_ini($conf, "$dir/new.ini");
check("missing file: added, mode 640", $r === 'added' && mode("$dir/new.ini") === '640', "$r ".mode("$dir/new.ini"));
$r = install_odbc_ini($conf, "$dir/new.ini");
check("second run: unchanged", $r === 'unchanged', $r);

// read-only directory, writable existing file (unixODBC ships it 0644)
file_put_contents("$dir/ro.ini", "[custom]\nDriver = x\n");
chmod("$dir/ro.ini", 0664);
chmod($dir, 0500);
$r = install_odbc_ini($conf, "$dir/ro.ini");
$content = file_get_contents("$dir/ro.ini");
check("read-only dir, writable file: added in place", $r === 'added', $r);
check("in place: existing section kept, both DSNs appended",
	strpos($content, "[custom]\nDriver = x\n") === 0
	&& strpos($content, "[asterisk]") !== false
	&& strpos($content, "[MySQL-asteriskcdrdb]") !== false, $content);
check("in place: group write and world bits dropped (664 -> 640)", mode("$dir/ro.ini") === '640', mode("$dir/ro.ini"));
check("in place: no temporary file left", count(glob("$dir/.*.ini.*")) === 0);
$r = install_odbc_ini($conf, "$dir/ro.ini");
check("in place: second run unchanged", $r === 'unchanged', $r);

// read-only directory, missing file / read-only file: nothing can be written
$r = install_odbc_ini($conf, "$dir/absent.ini");
check("read-only dir, missing file: error", $r === 'error' && !file_exists("$dir/absent.ini"), $r);
chmod($dir, 0700);
file_put_contents("$dir/locked.ini", "");
chmod("$dir/locked.ini", 0444);
chmod($dir, 0500);
$r = install_odbc_ini($conf, "$dir/locked.ini");
check("read-only dir, read-only file: error, file untouched", $r === 'error' && file_get_contents("$dir/locked.ini") === '', $r);

// in-place rewrite failure: the original content is written back. A failing
// write cannot be provoked through the filesystem as a regular user, so the
// helper install_odbc_ini() uses is called with failing writers.
chmod($dir, 0700);
$original = "[custom]\nDriver = x\n";
$new = $original."\n[asterisk]\nDriver = y\n";
$writers = array(
	'write reports failure after a partial write' => function ($file, $content) {
		file_put_contents($file, substr($content, 0, 5));
		return false;
	},
	'write claims success but the file differs' => function ($file, $content) {
		file_put_contents($file, '');
		return true;
	},
);
foreach ($writers as $label => $writer) {
	file_put_contents("$dir/fail.ini", $original);
	$ok = function_exists('install_odbc_ini_write_in_place')
		&& install_odbc_ini_write_in_place("$dir/fail.ini", $new, $original, $writer);
	check("in place, $label: reported as failed", function_exists('install_odbc_ini_write_in_place') && $ok === false);
	check("in place, $label: original content restored", file_get_contents("$dir/fail.ini") === $original,
		var_export(file_get_contents("$dir/fail.ini"), true));
}
// a write that fails at open changes nothing: no restore, no "restore failed"
// (the file is read-only here, so an attempted restore would fail and say so)
file_put_contents("$dir/fail.ini", $original);
chmod("$dir/fail.ini", 0444);
ob_start();
$ok = install_odbc_ini_write_in_place("$dir/fail.ini", $new, $original, function ($file, $content) {
	return false; // e.g. fopen() refused
});
$said = ob_get_clean();
chmod("$dir/fail.ini", 0644);
check("in place, failed at open: reported as failed, content untouched",
	$ok === false && file_get_contents("$dir/fail.ini") === $original);
check("in place, failed at open: no restore attempted, no misleading message",
	strpos($said, 'restore') === false, trim($said));

file_put_contents("$dir/fail.ini", $original);
$ok = function_exists('install_odbc_ini_write_in_place')
	&& install_odbc_ini_write_in_place("$dir/fail.ini", $new, $original);
check("in place, default writer: written and verified", $ok === true && file_get_contents("$dir/fail.ini") === $new);

array_map('unlink', glob("$dir/{,.}*.ini*", GLOB_BRACE));
rmdir($dir);

echo "\n";
if ($failures > 0) {
	echo "$failures assertion(s) failed\n";
	exit(1);
}
echo "all assertions passed\n";
