<?php
/*
 * Shell-safety regression test for the backup module's ssh commands
 * (R1/R8 of the 2026-11-16 review).
 *
 * ssh joins every argument after the host with spaces and hands the result
 * to the REMOTE shell, so a remote command must be quoted twice: once for
 * the remote shell (each path) and once for the local shell (the whole
 * remote command). backup_ssh_command() builds that string; this test runs
 * it against a fake ssh that behaves like the real one (re-joins the args
 * and runs them with sh -c), so both shells really parse hostile input.
 *
 * Usage: php -d error_reporting=-1 framework/tests/backup_ssh_safety_test.php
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

$tmp = rtrim(sys_get_temp_dir(), '/').'/backup_ssh_test_'.getmypid();
@mkdir($tmp, 0700, true);
register_shutdown_function(function () use ($tmp) {
	exec('rm -rf '.escapeshellarg($tmp));
});

/* Fake ssh: drop -o/-i/-p options and the host, then do what sshd does
 * with the rest: join with spaces and run through the remote shell. */
$fake_ssh = "$tmp/ssh";
file_put_contents($fake_ssh, <<<'SH'
#!/bin/sh
while [ $# -gt 0 ]; do
	case "$1" in
		-o|-i|-p) shift 2 ;;
		*) break ;;
	esac
done
shift   # user@host
exec sh -c "$*"
SH
);
chmod($fake_ssh, 0700);

function ipbx_which($cmd) {
	return $GLOBALS['tmp'].'/'.$cmd;
}

$src = file_get_contents(__DIR__.'/../../backup/functions.inc.php');
check('backup_ssh_command() is defined in backup/functions.inc.php',
	strpos($src, 'function backup_ssh_command(') !== false);
/* Load only the helper: the module file also pulls classes that need the full framework. */
if (preg_match('/function backup_ssh_command\(.*?\n}\n/s', $src, $m)) {
	eval($m[0]);
}

if (function_exists('backup_ssh_command')) {
	$marker = "$tmp/pwned";
	$hostile = array(
		'$(touch '.$marker.')'   => 'command substitution',
		'`touch '.$marker.'`'    => 'backticks',
		'x; touch '.$marker      => 'semicolon',
		"x'; touch $marker; '"   => 'single-quote breakout',
		'x" ; touch '.$marker.' ; "' => 'double-quote breakout',
	);
	foreach ($hostile as $path => $label) {
		if (file_exists($marker)) {
			unlink($marker);
		}
		$cmd = backup_ssh_command('/k', 'u', 'h', '22', 'mkdir -p '.escapeshellarg("$tmp/remote/$path"));
		exec($cmd.' 2>&1', $out, $rc);
		check("hostile path ($label) runs nothing on either shell", !file_exists($marker), $cmd);
		check("hostile path ($label) is created literally on the remote side",
			is_dir("$tmp/remote/$path"), $cmd);
	}

	/* A legitimate path with spaces and quotes survives both shells intact. */
	$legit = "$tmp/remote/Backups Daily/O'Brien";
	exec(backup_ssh_command('/k', 'u', 'h', '22', 'mkdir -p '.escapeshellarg($legit)), $o, $rc);
	check('legit path with space and quote created as-is', is_dir($legit) && $rc === 0);
	$ls = array();
	exec(backup_ssh_command('/k', 'u', 'h', '22', 'ls -1 '.escapeshellarg("$tmp/remote/Backups Daily")), $ls, $rc);
	check('ls through the helper returns the remote entry', $ls === array("O'Brien"), var_export($ls, true));

	/* key/port/user@host are quoted for the local shell. */
	$cmd = backup_ssh_command("/k'ey", '22', 'h', 'u', 'true');
	check('key with a quote stays one local argument', strpos($cmd, escapeshellarg("/k'ey")) !== false, $cmd);
}

/* Every ssh call site in the module goes through the helper. */
foreach (array('functions.inc/restore.php', 'functions.inc/class.backup.php') as $f) {
	$code = file_get_contents(__DIR__.'/../../backup/'.$f);
	check("$f builds no raw ssh command", !preg_match("/\\\$cmd\\[\\]\\s*=\\s*(ipbx_which\\('ssh'\\)|'ssh')/", $code));
	check("$f uses backup_ssh_command()", strpos($code, 'backup_ssh_command(') !== false);
}

/* restore.php: archive and member names from the request/manifest are shell-quoted. */
$restore = file_get_contents(__DIR__.'/../../backup/bin/restore.php');
check('bin/restore.php: no unquoted $vars[\'restore\'] in a command',
	!preg_match("/\\\$cmd\\[\\]\\s*=\\s*\\\$vars\\['restore'\\]/", $restore));
check("bin/restore.php: no unquoted './' . \$file member",
	!preg_match("/\\\$cmd\\[\\]\\s*=\\s*'\\.\\/'\\s*\\.\\s*\\\$file/", $restore));
$page = file_get_contents(__DIR__.'/../../backup/page.backup_restore.php');
check('page.backup_restore.php: --restore path is shell-quoted',
	strpos($page, "'/restore.php --restore=' . escapeshellarg(") !== false);

check('no PHP warnings/notices/deprecations', $php_messages === 0, "$php_messages message(s)");
echo $failures ? "FAILED: $failures\n" : "ALL PASS\n";
exit($failures ? 1 : 0);
