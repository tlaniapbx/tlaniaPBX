<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Prueba de regresión de seguridad de shell para los comandos ssh del módulo backup
 * (R1/R8 de la revisión del 2026-11-16).
 *
 * ssh une todos los argumentos tras el host con espacios y entrega el resultado
 * al shell REMOTO, así que un comando remoto debe entrecomillarse dos veces: una para
 * el shell remoto (cada ruta) y otra para el shell local (el comando
 * remoto completo). backup_ssh_command() construye esa cadena; esta prueba la ejecuta
 * contra un ssh falso que se comporta como el real (reúne los argumentos
 * y los ejecuta con sh -c), de modo que ambos shells analizan realmente entrada hostil.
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

/* ssh falso: descarta las opciones -o/-i/-p y el host, y luego hace lo que hace sshd
 * con el resto: unir con espacios y ejecutar mediante el shell remoto. */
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
/* Cargar solo el ayudante: el archivo del módulo también incluye clases que necesitan el framework completo. */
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

	/* Una ruta legítima con espacios y comillas sobrevive intacta a ambos shells. */
	$legit = "$tmp/remote/Backups Daily/O'Brien";
	exec(backup_ssh_command('/k', 'u', 'h', '22', 'mkdir -p '.escapeshellarg($legit)), $o, $rc);
	check('legit path with space and quote created as-is', is_dir($legit) && $rc === 0);
	$ls = array();
	exec(backup_ssh_command('/k', 'u', 'h', '22', 'ls -1 '.escapeshellarg("$tmp/remote/Backups Daily")), $ls, $rc);
	check('ls through the helper returns the remote entry', $ls === array("O'Brien"), var_export($ls, true));

	/* clave/puerto/usuario@host se entrecomillan para el shell local. */
	$cmd = backup_ssh_command("/k'ey", '22', 'h', 'u', 'true');
	check('key with a quote stays one local argument', strpos($cmd, escapeshellarg("/k'ey")) !== false, $cmd);
}

/* Todo punto de llamada ssh del módulo pasa por el ayudante. */
foreach (array('functions.inc/restore.php', 'functions.inc/class.backup.php') as $f) {
	$code = file_get_contents(__DIR__.'/../../backup/'.$f);
	check("$f builds no raw ssh command", !preg_match("/\\\$cmd\\[\\]\\s*=\\s*(ipbx_which\\('ssh'\\)|'ssh')/", $code));
	check("$f uses backup_ssh_command()", strpos($code, 'backup_ssh_command(') !== false);
}

/* restore.php: los nombres de archivo y de miembros de la petición/manifiesto se entrecomillan para el shell. */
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
