<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Pruebas deterministas de los globales de dialplan que exporta core y del
 * cargador de amportal.conf que usan los scripts AGI en lugar de los globales de contraseña.
 *
 * Asterisk imprime cada variable de [globals] con su valor en el log completo en
 * cada recarga, así que AMPDBPASS/AMPMGRPASS nunca deben ser globales de dialplan. Los scripts
 * AGI que las necesitan leen /etc/amportal.conf (escrito por retrieve_conf).
 *
 * Uso: php -d error_reporting=-1 framework/tests/core_globals_test.php
 * Imprime una línea PASS/FAIL por cada aserción; termina con código 1 si alguna aserción falla.
 * No se empaqueta en la raíz web: install_amp copia solo amp_conf/.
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

$repo = dirname(__DIR__, 2);

/* 1. core no exporta ninguna contraseña como global de dialplan */
define('TLANIAPBX_IS_AUTH', true);
$version = '24.0.0';
require $repo.'/framework/amp_conf/htdocs/admin/libraries/utility.functions.php';
require $repo.'/framework/amp_conf/htdocs/admin/libraries/extensions.class.php';
require $repo.'/core/functions.inc.php';

check('core_amp_conf_globals() exists', function_exists('core_amp_conf_globals'));
$names = function_exists('core_amp_conf_globals') ? core_amp_conf_globals() : array();
$secret = array_values(preg_grep('/PASS|SECRET/i', $names));
check('no password/secret setting is exported as a global', empty($secret), 'found: '.implode(',', $secret));
check('non-secret globals keep their names and order', $names === array(
	'ASTETCDIR', 'ASTMODDIR', 'ASTVARLIBDIR', 'ASTDATADIR', 'ASTAGIDIR', 'ASTSPOOLDIR',
	'ASTRUNDIR', 'ASTLOGDIR', 'CWINUSEBUSY', 'AMPMGRUSER',
	'AMPDBENGINE', 'AMPDBHOST', 'AMPDBNAME', 'AMPDBUSER', 'AMPDBFILE',
	'VMX_CONTEXT', 'VMX_PRI', 'VMX_TIMEDEST_CONTEXT', 'VMX_TIMEDEST_EXT', 'VMX_TIMEDEST_PRI',
	'VMX_LOOPDEST_CONTEXT', 'VMX_LOOPDEST_EXT', 'VMX_LOOPDEST_PRI',
), 'got: '.implode(',', $names));

$core = file_get_contents($repo.'/core/functions.inc.php');
check('core_do_get_config() builds the globals from core_amp_conf_globals()',
	strpos($core, '$amp_conf_globals = core_amp_conf_globals();') !== false);
check('core/functions.inc.php names no password setting as a global',
	!preg_match('/"AMP(DB|MGR)PASS"/', $core));

/* 2. los lectores AGI cargan las contraseñas desde amportal.conf */
$readers = array(
	'core/agi-bin/dialparties.agi',
	'directory/agi-bin/directory.lib.php',
	'parking/agi-bin/parkfetch.agi',
	'parking/agi-bin/parkuser.php',
	'queues/agi-bin/queue_devstate.agi',
	'trunkbalance/agi-bin/sqltrunkbal.php',
	'pbdirectory/agi-bin/pbdirectory',
	'framework/amp_conf/agi-bin/tlaniapbx-mysql-lookup.php',
);
$block_re = '/^if \(!function_exists\(\'tlaniapbx_amportal_setting\'\)\) \{\n.*?^\}\n/ms';
$blocks = array();
foreach ($readers as $file) {
	$src = file_get_contents($repo.'/'.$file);
	check("$file defines the amportal.conf loader", preg_match($block_re, $src, $m) === 1);
	if (isset($m[0])) {
		$blocks[$file] = $m[0];
	}
	check("$file reads no password from a channel variable",
		!preg_match('/get_var(iable)?\s*\(\s*(\$\w+\s*,\s*)?["\']AMP(DB|MGR)PASS["\']/', $src));
}
check('every loader copy is identical', count(array_unique($blocks)) === 1, implode(', ', array_keys($blocks)));

if (!empty($blocks)) {
	eval('?>'.'<?php '.reset($blocks));
}
check('tlaniapbx_amportal_setting() is defined by the loader', function_exists('tlaniapbx_amportal_setting'));

$tmp = rtrim(sys_get_temp_dir(), '/').'/core_globals_test.'.getmypid().'.'.mt_rand();
mkdir($tmp, 0700);
$conf = $tmp.'/amportal.conf';
file_put_contents($conf, implode("\n", array(
	'#;-----------------',
	'# AMPDBPASS: comment lines are ignored',
	'#AMPDBPASS=commented',
	'',
	'AMPDBUSER=asteriskuser',
	'AMPDBPASS=first',
	'AMPDBPASS=s3cr#t=x;y\\ z',
	'AMPMGRPASS=mgr pass',
	'EMPTYKEY=',
	'',
)));
if (function_exists('tlaniapbx_amportal_setting')) {
	check('loader returns the last AMPDBPASS, keeping # = ; and unescaping "\\ "',
		tlaniapbx_amportal_setting('AMPDBPASS', $conf) === 's3cr#t=x;y z');
	check('loader returns AMPMGRPASS', tlaniapbx_amportal_setting('AMPMGRPASS', $conf) === 'mgr pass');
	check('loader returns a non-secret setting', tlaniapbx_amportal_setting('AMPDBUSER', $conf) === 'asteriskuser');
	check('loader returns "" for an empty value', tlaniapbx_amportal_setting('EMPTYKEY', $conf) === '');
	check('loader returns "" for a missing key', tlaniapbx_amportal_setting('NOPE', $conf) === '');
	$before = $php_messages;
	check('loader returns "" for a missing file', tlaniapbx_amportal_setting('AMPDBPASS', $tmp.'/missing.conf') === '');
	check('missing file raises no PHP message', $php_messages === $before);
}

/* Un resultado vacío se informa una vez por clave y archivo en stderr (el log de Asterisk
 * para un AGI), nombrando la clave y el archivo, nunca un valor. Se ejecuta en un proceso
 * hijo para poder leer su stderr. */
if (!empty($blocks) && function_exists('proc_open')) {
	$script = $tmp.'/loader.php';
	file_put_contents($script, '<?php '.reset($blocks).'
$conf = $argv[1];
foreach (array("NOPE", "NOPE", "EMPTYKEY", "AMPDBPASS") as $k) {
	echo $k."=[".tlaniapbx_amportal_setting($k, $conf)."]\n";
}
echo "MISSINGFILE=[".tlaniapbx_amportal_setting("AMPMGRPASS", $conf.".missing")."]\n";
echo "MISSINGFILE=[".tlaniapbx_amportal_setting("AMPMGRPASS", $conf.".missing")."]\n";
');
	$proc = proc_open(array(PHP_BINARY, '-d', 'display_errors=stderr', $script, $conf),
		array(1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes);
	$out = stream_get_contents($pipes[1]);
	$err = stream_get_contents($pipes[2]);
	fclose($pipes[1]);
	fclose($pipes[2]);
	$rc = proc_close($proc);
	$lines = $err === '' ? array() : explode("\n", rtrim($err, "\n"));
	check('child loader run: rc 0, values unchanged', $rc === 0
		&& $out === "NOPE=[]\nNOPE=[]\nEMPTYKEY=[]\nAMPDBPASS=[s3cr#t=x;y z]\nMISSINGFILE=[]\nMISSINGFILE=[]\n", "rc $rc: $out");
	check('missing key reported once, naming key and file',
		count(preg_grep('/\bNOPE\b.*'.preg_quote($conf, '/').'/', $lines)) === 1, $err);
	check('empty value reported once, naming key and file',
		count(preg_grep('/\bEMPTYKEY\b.*'.preg_quote($conf, '/').'/', $lines)) === 1, $err);
	check('unreadable file reported once, naming key and file',
		count(preg_grep('/\bAMPMGRPASS\b.*'.preg_quote($conf.'.missing', '/').'/', $lines)) === 1, $err);
	check('a found setting is not reported', count(preg_grep('/AMPDBPASS/', $lines)) === 0, $err);
	check('exactly three diagnostics, no PHP message, no value',
		count($lines) === 3 && strpos($err, 'PHP ') === false && strpos($err, 's3cr') === false
		&& strpos($err, 'mgr pass') === false, $err);
	unlink($script);
} else {
	echo "SKIP: proc_open unavailable, loader diagnostics not run\n";
}
unlink($conf);
rmdir($tmp);

/* 3. nada en el repositorio sigue leyendo los globales de contraseña */
$hits = array();
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($repo, FilesystemIterator::SKIP_DOTS));
foreach ($it as $f) {
	$path = $f->getPathname();
	if (strpos($path, '/.git/') !== false || !$f->isFile() || $f->getSize() > 2000000) {
		continue;
	}
	$src = file_get_contents($path);
	if (preg_match_all('/(get_var(iable)?\s*\(\s*(\$\w+\s*,\s*)?["\']AMP(DB|MGR)PASS["\']|\$\{AMP(DB|MGR)PASS\}|GLOBAL\(AMP(DB|MGR)PASS\))/', $src, $mm)) {
		$hits[] = substr($path, strlen($repo) + 1);
	}
}
check('no AGI or dialplan reader of the AMPDBPASS/AMPMGRPASS globals remains', empty($hits), implode(', ', $hits));

check('no PHP warnings/notices/deprecations', $php_messages === 0, "$php_messages message(s)");
echo $failures ? "FAILED: $failures\n" : "ALL PASS\n";
exit($failures ? 1 : 0);
