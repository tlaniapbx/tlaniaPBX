<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Prueba de regresión de la sanitización de argumentos de System() en los módulos callback,
 * dictate y timeconditions (hallazgos de inyección de shell SEC-6, SEC-7
 * y SEC-8): los ayudantes aplican lista blanca a cada valor entregado a un comando System()
 * para que ningún metacarácter de shell o de dialplan sobreviva, los valores legítimos pasan
 * sin cambios, y el dialplan generado envuelve las variables de ejecución
 * en FILTER() con listas blancas equivalentes justo donde se construyen
 * las líneas System(). El seguimiento SEC-12 lo extiende al nombre de archivo/formato de dictate
 * y al nombre de archivo de recordings que alimenta el rm de macro-systemrecording.
 *
 * Uso: php -d error_reporting=-1 framework/tests/syscall_args_safety_test.php
 * Imprime una línea PASS/FAIL por cada aserción; termina con código 1 si alguna aserción falla.
 */

error_reporting(E_ALL);
set_error_handler(function ($errno, $errstr, $errfile, $errline) {
	fwrite(STDERR, "PHP message: $errstr at $errfile:$errline\n");
	$GLOBALS['php_messages']++;
	return true;
});
$php_messages = 0;

define('TLANIAPBX_IS_AUTH', true);
/* recordings/functions.inc.php lee $amp_conf en el momento del include */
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

/* Las cargas hostiles deben perder todo metacarácter de shell (y de dialplan). */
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

	/* Los valores legítimos deben pasar sin modificación. */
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

	/* SLEEP se fuerza a un entero simple. */
	check('sleep 15 stays the integer 15',
		callback_system_safe_sleep('15') === '15' && ctype_digit(callback_system_safe_sleep('15')));
	check('sleep "; rm -rf /" becomes an integer',
		callback_system_safe_sleep('"; rm -rf /') === '0' && ctype_digit(callback_system_safe_sleep('"; rm -rf /')),
		var_export(callback_system_safe_sleep('"; rm -rf /'), true));
}

/* los nombres de archivo de recordings se almacenan mediante
   recordings_safe_filename(): caracteres de nombre de archivo más '/' (subdirectorios
   de archivos de sonido) y '&' (grabaciones compuestas) que el módulo almacena legítimamente,
   eliminando el recorrido de rutas ('..') y cualquier '/' inicial. '&' se
   conserva a propósito (separador de reproducción compuesta); el rm de System() lo elimina
   de nuevo mediante FILTER() en la capa de dialplan. */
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

/* La capa de dialplan: las líneas System() generadas filtran las variables
   de ejecución con listas blancas equivalentes a las de los ayudantes anteriores. */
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

/* FILTER() de Asterisk lee un '-' final en el conjunto permitido como un rango
   sin terminar y elimina el propio guion (verificado en Asterisk 24.0.0:
   FILTER(A-Za-z0-9 ._-,custom/x-1) da customx1). Un '-' que deba ser literal
   debe ir primero. Se recorre cada conjunto FILTER() generado en los módulos. */
$trailing = array();
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__.'/../..', FilesystemIterator::SKIP_DOTS));
foreach ($it as $f) {
	$path = $f->getPathname();
	if (substr($path, -4) !== '.php' || strpos($path, '/framework/tests/') !== false || strpos($path, '/.git/') !== false) {
		continue;
	}
	// el conjunto llega hasta la primera coma no escapada como '\,'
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
