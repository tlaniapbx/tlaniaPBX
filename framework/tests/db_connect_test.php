<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Prueba determinista del reporte de errores de tlaniapbx_db::connect()
 * (libraries/tlaniapbx_DB.php) con PEAR DB incluido: un DSN que nombra un
 * driver no instalado debe dar un DB_Error sin mensajes de PHP y
 * sin imprimir la contraseña, tanto para DSN en arreglo como en cadena.
 *
 * Uso: php -d error_reporting=-1 framework/tests/db_connect_test.php
 * Imprime una línea PASS/FAIL por cada aserción; termina con código 1 si alguna aserción falla.
 */

error_reporting(E_ALL);
$php_messages = array();
set_error_handler(function ($errno, $errstr, $errfile, $errline) {
	if (!(error_reporting() & $errno)) {
		return false; // silenciado con @, igual que el include del driver
	}
	$GLOBALS['php_messages'][] = "$errstr at ".basename($errfile).":$errline";
	return true;
});

$libraries = __DIR__.'/../amp_conf/htdocs/admin/libraries';
set_include_path($libraries.'/pear'.PATH_SEPARATOR.get_include_path());
require_once 'DB.php';
require_once $libraries.'/tlaniapbx_DB.php';

$failures = 0;
function check($name, $ok, $detail = '') {
	global $failures;
	echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
	if (!$ok) {
		$failures++;
	}
}

$secret = 'S3cr3t-w16';
$dsns = array(
	'array DSN' => array(
		'phptype' => 'nosuchdriver',
		'username' => 'asteriskuser',
		'password' => $secret,
		'hostspec' => 'localhost',
		'database' => 'asterisk',
	),
	'string DSN' => "nosuchdriver://asteriskuser:$secret@localhost/asterisk",
);

foreach ($dsns as $label => $dsn) {
	$php_messages = array();
	$db = tlaniapbx_db::connect($dsn);
	$is_error = is_object($db) && DB::isError($db);
	check("$label: missing driver returns DB_Error", $is_error, is_object($db) ? get_class($db) : gettype($db));
	$text = $is_error ? $db->getMessage().' '.$db->getUserInfo().' '.$db->getDebugInfo() : '';
	check("$label: no PHP messages", empty($php_messages), implode(' | ', $php_messages));
	check("$label: message names the driver file", strpos($text, 'DB/nosuchdriver.php') !== false, $text);
	check("$label: message names the DSN without the password",
		strpos($text, 'asteriskuser') !== false && strpos($text, 'localhost') !== false, $text);
	check("$label: password not shown", strpos($text, $secret) === false, $text);
}

// Una conexión fallida (nada escucha en 127.0.0.1:1) tampoco debe mostrar la
// contraseña de un DSN en cadena en la información de usuario del error.
if (extension_loaded('mysqli')) {
	$php_messages = array();
	$db = tlaniapbx_db::connect("mysqli://asteriskuser:$secret@127.0.0.1:1/asterisk");
	$is_error = is_object($db) && DB::isError($db);
	check('string DSN: refused connection returns DB_Error', $is_error, is_object($db) ? get_class($db) : gettype($db));
	$text = $is_error ? $db->getMessage().' '.$db->getUserInfo().' '.$db->getDebugInfo() : '';
	check('string DSN: refused connection names the DSN', strpos($text, 'asteriskuser') !== false, $text);
	check('string DSN: refused connection hides the password', strpos($text, $secret) === false, $text);
} else {
	echo "SKIP: mysqli extension not loaded, refused-connection case not run\n";
}

// db_connect.php debe dividir AMPDBHOST con tlaniapbx_db_host_dsn() (compartido
// con la conexión CDR): unix(socket), [ipv6]:puerto, [ipv6], host:puerto y
// un host simple. Nada escucha en las direcciones usadas, la conexión falla
// y die_tlaniapbx() (simulado para lanzar excepción) detiene el include; se inspecciona el DSN
// en arreglo que construyó.
if (extension_loaded('mysqli')) {
	if (!function_exists('die_tlaniapbx')) {
		function die_tlaniapbx($text) { throw new RuntimeException((string) $text); }
	}
	function db_connect_datasource($host, &$died) {
		global $libraries, $secret;
		$amp_conf = array('AMPDBENGINE' => 'mysqli', 'AMPDBUSER' => 'asteriskuser',
			'AMPDBPASS' => $secret, 'AMPDBHOST' => $host, 'AMPDBNAME' => 'asterisk');
		$datasource = null;
		$died = '';
		try {
			include $libraries.'/db_connect.php';
		} catch (RuntimeException $e) {
			$died = $e->getMessage();
		}
		return $datasource;
	}
	$hosts = array(
		'unix(socket)' => array('unix(/nonexistent/tlaniapbx-test.sock)',
			array('protocol' => 'unix', 'hostspec' => 'localhost', 'socket' => '/nonexistent/tlaniapbx-test.sock')),
		'[ipv6]:port'  => array('[::1]:1', array('hostspec' => '::1', 'port' => 1)),
		'bare [ipv6]'  => array('[::1]', array('hostspec' => '::1')),
		'host:port'    => array('127.0.0.1:1', array('hostspec' => '127.0.0.1', 'port' => 1)),
		'plain host'   => array('127.0.0.1', array('hostspec' => '127.0.0.1')),
	);
	foreach ($hosts as $label => $case) {
		$ds = db_connect_datasource($case[0], $died);
		$got = is_array($ds) ? array_intersect_key($ds, array_flip(array('protocol', 'hostspec', 'socket', 'port'))) : $ds;
		check("db_connect AMPDBHOST $label", is_array($got) && $got == $case[1] && $ds['username'] === 'asteriskuser'
			&& $ds['password'] === $secret && $ds['database'] === 'asterisk', var_export($ds, true));
		check("db_connect AMPDBHOST $label: failure reported without the password",
			$died !== '' && strpos($died, $secret) === false, $died);
	}
} else {
	echo "SKIP: mysqli extension not loaded, AMPDBHOST cases not run\n";
}

echo ($failures === 0 ? "ALL PASS\n" : "$failures FAILED\n");
exit($failures === 0 ? 0 : 1);
