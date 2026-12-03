<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Prueba de regresión de la eliminación de código muerto en extensions.class.php:
 * las clases ext_deadagi, ext_mysql_* (x5), ext_meetmeadmin y ext_sipremoveheader
 * se eliminaron tras una auditoría de cero llamadores; DeadAGI() (eliminado en
 * Asterisk 23) y MYSQL() (eliminado en Asterisk 20) nunca deben volver como
 * emisores de dialplan, mientras que ext_meetme, ext_execif::modernApp() y la
 * emisión de macros basada en Gosub deben permanecer intactos (las conferencias y todo el
 * motor de dialplan dependen de ellos).
 *
 * El ayudante SIPAddHeader de phpagi NO se elimina: permanece como la API heredada
 * exclusiva de chan_sip. Los llamadores activos (core/agi-bin/dialparties.agi, y
 * directory/agi-bin/directory.agi mediante set_alertinfo()) se migraron a
 * set_sipheader()/HASH(__SIPHEADERS), así que no queda ningún llamador activo, pero ambas
 * copias de phpagi deben conservar el ayudante; esta prueba lo fija (las
 * etiquetas de verificación "(live caller: ...)" de abajo son texto anterior a esa migración).
 *
 * Uso: php framework/tests/dead_api_removal_test.php
 * Imprime una línea PASS/FAIL por cada aserción; termina con código 1 si alguna aserción falla.
 * No se empaqueta en la raíz web: install_amp copia solo amp_conf/.
 */

error_reporting(E_ALL);

$failures = 0;
function check($name, $ok, $detail = '') {
	global $failures;
	echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
	if (!$ok) {
		$failures++;
	}
}

$libDir = __DIR__.'/../amp_conf/htdocs/admin/libraries';
$ext = file_get_contents($libDir.'/extensions.class.php');
check('read extensions.class.php', $ext !== false && $ext !== '');
if ($ext === false || $ext === '') {
	exit(1);
}

/* 1. Las declaraciones de clase eliminadas deben haber desaparecido de extensions.class.php. */
$removedClasses = array(
	'ext_deadagi',
	'ext_mysql_connect',
	'ext_mysql_query',
	'ext_mysql_fetch',
	'ext_mysql_clear',
	'ext_mysql_disconnect',
	'ext_meetmeadmin',
	'ext_sipremoveheader',
);
foreach ($removedClasses as $class) {
	check("removed class $class is no longer declared",
		strpos($ext, 'class '.$class.' ') === false
		&& strpos($ext, 'class '.$class."\n") === false
		&& strpos($ext, 'class '.$class."\r") === false
		&& strpos($ext, 'class '.$class."\t") === false);
}

/* 2. Escaneo de tokens hostiles: ninguna emisión de DeadAGI( o MYSQL( en todo el archivo. */
check('no DeadAGI( emission left in extensions.class.php', strpos($ext, 'DeadAGI(') === false);
check('no MYSQL( emission left in extensions.class.php', strpos($ext, 'MYSQL(') === false);
check('no lowercase deadagi reference left', stripos($ext, 'deadagi') === false);
check('no ext_mysql_ reference left', strpos($ext, 'ext_mysql_') === false);

/* 3. Comprobaciones puntuales de preservación: los emisores activos deben estar intactos. */
check('class ext_meetme is still declared (conferences depends on it)',
	strpos($ext, 'class ext_meetme ') !== false);
check("ext_meetme still selects ConfBridge (ASTCONFAPP=app_confbridge)",
	strpos($ext, "\$this->app = 'ConfBridge';") !== false);
check("ext_meetme still selects MeetMe (ASTCONFAPP=app_meetme)",
	strpos($ext, "\$this->app = 'MeetMe';") !== false);
check('ext_meetme still emits through $this->app(...)',
	strpos($ext, '$this->app . "("') !== false);
check('ext_execif::modernApp() is still declared',
	strpos($ext, 'function modernApp(') !== false);
check('ext_execif still routes apps through modernApp()',
	strpos($ext, 'self::modernApp(') !== false);
check('macro emission still Gosub-based (Gosub(macro-...',
	strpos($ext, '"Gosub(macro-"') !== false);
check('generateConf() still appends Return()',
	strpos($ext, 'Return()') !== false);

/* 4. El ayudante SIPAddHeader de phpagi debe permanecer: API heredada exclusiva de chan_sip. */
foreach (array(
	__DIR__.'/../amp_conf/agi-bin/phpagi.php' => 'framework/amp_conf/agi-bin/phpagi.php',
	dirname(dirname(__DIR__)).'/superfecta/agi/phpagi.php' => 'superfecta/agi/phpagi.php',
) as $path => $label) {
	$src = @file_get_contents($path);
	if ($src === false) {
		check("phpagi copy readable: $label", false, "cannot read $path");
		continue;
	}
	check("exec_sipaddheader() kept in $label (live caller: dialparties.agi)",
		strpos($src, 'function exec_sipaddheader(') !== false);
	check("set_alertinfo() kept in $label (wraps exec_sipaddheader)",
		strpos($src, 'function set_alertinfo(') !== false);
}

exit($failures > 0 ? 1 : 0);
