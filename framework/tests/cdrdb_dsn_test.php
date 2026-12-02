<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Prueba determinista de la construcción del DSN de la base de datos CDR compartida por
 * libraries/db_connect.php (AMPDB), bootstrap.php ($cdrdb),
 * backup/bin/restore.php y el módulo cdr (page.cdr.php, install.php):
 * tlaniapbx_db_host_dsn() divide el ajuste de host e tlaniapbx_cdrdb_dsn()
 * construye el DSN en arreglo de bootstrap/restore. Ambos viven en libraries/db_host_dsn.php
 * (solo definiciones de función), que se carga directamente.
 *
 * Uso: php -d error_reporting=-1 framework/tests/cdrdb_dsn_test.php
 * Imprime una línea PASS/FAIL por cada aserción; termina con código 1 si alguna aserción falla.
 */

error_reporting(E_ALL);
$php_messages = array();
set_error_handler(function ($errno, $errstr, $errfile, $errline) {
	$GLOBALS['php_messages'][] = "$errstr at ".basename($errfile).":$errline";
	return true;
});

$repo = dirname(__DIR__, 2);
$helpers = $repo.'/framework/amp_conf/htdocs/admin/libraries/db_host_dsn.php';

$failures = 0;
function check($name, $ok, $detail = '') {
	global $failures;
	echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
	if (!$ok) {
		$failures++;
	}
}

require_once $helpers;
foreach (array('tlaniapbx_db_host_dsn', 'tlaniapbx_cdrdb_dsn') as $fn) {
	check("libraries/db_host_dsn.php defines $fn()", function_exists($fn));
}
if (!function_exists('tlaniapbx_db_host_dsn') || !function_exists('tlaniapbx_cdrdb_dsn')) {
	echo "$failures FAILED\n";
	exit(1);
}

// tlaniapbx_db_host_dsn(): cada forma de host aceptada
$hosts = array(
	'plain host'       => array('db.example.com', array('hostspec' => 'db.example.com')),
	'host:port'        => array('db.example.com:3307', array('hostspec' => 'db.example.com', 'port' => 3307)),
	'[ipv6]:port'      => array('[::1]:3307', array('hostspec' => '::1', 'port' => 3307)),
	'bare [ipv6]'      => array('[::1]', array('hostspec' => '::1')),
	'unbracketed ipv6' => array('fd00::10', array('hostspec' => 'fd00::10')),
	'unix socket'      => array('unix(/var/lib/mysql/mysql.sock)',
		array('protocol' => 'unix', 'hostspec' => 'localhost', 'socket' => '/var/lib/mysql/mysql.sock')),
);
foreach ($hosts as $label => $case) {
	$got = tlaniapbx_db_host_dsn($case[0]);
	check("host $label", $got === $case[1], var_export($got, true));
}

$secret = 'S3cr3t-t16a';
$base = array(
	'AMPDBENGINE' => 'mysql', 'AMPDBHOST' => 'localhost', 'AMPDBUSER' => 'asteriskuser',
	'AMPDBPASS' => $secret, 'CDRDBTYPE' => '', 'CDRDBHOST' => '', 'CDRDBUSER' => '',
	'CDRDBPASS' => '', 'CDRDBPORT' => '', 'CDRDBNAME' => '',
);
function cdrdb($overrides) {
	global $base;
	return tlaniapbx_cdrdb_dsn(array_merge($base, $overrides));
}

// tlaniapbx_cdrdb_dsn(): semántica de bootstrap/restore
$dsn = cdrdb(array());
check('defaults: mysql engine maps to mysqli', $dsn['phptype'] === 'mysqli', var_export($dsn, true));
check('defaults: AMPDB host/user/password, port 3306, asteriskcdrdb',
	$dsn['hostspec'] === 'localhost' && $dsn['username'] === 'asteriskuser' && $dsn['password'] === $secret
	&& (string) $dsn['port'] === '3306' && $dsn['database'] === 'asteriskcdrdb', var_export($dsn, true));
$dsn = cdrdb(array('CDRDBTYPE' => 'mysqli'));
check('CDRDBTYPE mysqli kept', $dsn['phptype'] === 'mysqli', $dsn['phptype']);
$dsn = cdrdb(array('CDRDBHOST' => 'db.example.com'));
check('plain CDRDBHOST', $dsn['hostspec'] === 'db.example.com' && (string) $dsn['port'] === '3306', var_export($dsn, true));
$dsn = cdrdb(array('CDRDBHOST' => 'db.example.com:3307'));
check('host:port split', $dsn['hostspec'] === 'db.example.com' && (string) $dsn['port'] === '3307', var_export($dsn, true));
$dsn = cdrdb(array('CDRDBHOST' => '[::1]:3307'));
check('[::1]:3307 split', $dsn['hostspec'] === '::1' && (string) $dsn['port'] === '3307', var_export($dsn, true));
$dsn = cdrdb(array('CDRDBHOST' => '[::1]'));
check('[::1] unbracketed, default port', $dsn['hostspec'] === '::1' && (string) $dsn['port'] === '3306', var_export($dsn, true));
$dsn = cdrdb(array('CDRDBHOST' => 'unix(/var/lib/mysql/mysql.sock)'));
check('unix(socket) host', isset($dsn['protocol'], $dsn['socket']) && $dsn['protocol'] === 'unix'
	&& $dsn['socket'] === '/var/lib/mysql/mysql.sock' && $dsn['hostspec'] === 'localhost', var_export($dsn, true));
$dsn = cdrdb(array('AMPDBHOST' => 'unix(/run/mysqld/mysqld.sock)'));
check('AMPDBHOST fallback is split too', isset($dsn['socket']) && $dsn['socket'] === '/run/mysqld/mysqld.sock', var_export($dsn, true));
$dsn = cdrdb(array('CDRDBHOST' => 'db.example.com:3307', 'CDRDBPORT' => '3310'));
check('explicit CDRDBPORT wins over host:port', $dsn['hostspec'] === 'db.example.com' && (string) $dsn['port'] === '3310', var_export($dsn, true));
$dsn = cdrdb(array('CDRDBHOST' => '[::1]:3307', 'CDRDBPORT' => '3310'));
check('explicit CDRDBPORT wins over [ipv6]:port', $dsn['hostspec'] === '::1' && (string) $dsn['port'] === '3310', var_export($dsn, true));
$dsn = cdrdb(array('CDRDBUSER' => 'cdruser', 'CDRDBPASS' => 'cdrpass', 'CDRDBNAME' => 'cdrs'));
check('CDRDB user/password/name win', $dsn['username'] === 'cdruser' && $dsn['password'] === 'cdrpass'
	&& $dsn['database'] === 'cdrs', var_export($dsn, true));
check('no PHP messages', empty($php_messages), implode(' | ', $php_messages));

// Todo llamador pasa por los ayudantes compartidos, ninguno conserva su propia expresión regular
// host:puerto; db_connect.php y bootstrap.php cargan primero el archivo del ayudante.
$callers = array(
	'framework/amp_conf/htdocs/admin/libraries/db_connect.php' => 'tlaniapbx_db_host_dsn(',
	'framework/amp_conf/htdocs/admin/bootstrap.php' => 'tlaniapbx_cdrdb_dsn(',
	'backup/bin/restore.php' => 'tlaniapbx_cdrdb_dsn(',
	'cdr/page.cdr.php' => 'tlaniapbx_db_host_dsn(',
	'cdr/install.php' => 'tlaniapbx_db_host_dsn(',
);
foreach ($callers as $file => $call) {
	$src = file_get_contents($repo.'/'.$file);
	check("$file calls $call...)", substr_count($src, $call) >= 1);
	check("$file has no own host:port regex", strpos($src, "'/^([^:]+):(\\d+)$/'") === false);
	check("$file defines no helper of its own", strpos($src, 'function tlaniapbx_db_host_dsn') === false
		&& strpos($src, 'function tlaniapbx_cdrdb_dsn') === false);
}
foreach (array('framework/amp_conf/htdocs/admin/libraries/db_connect.php', 'framework/amp_conf/htdocs/admin/bootstrap.php') as $file) {
	$src = file_get_contents($repo.'/'.$file);
	$load = strpos($src, "/db_host_dsn.php');");
	$connect = strpos($src, 'tlaniapbx_db_host_dsn(') !== false ? strpos($src, 'tlaniapbx_db_host_dsn(') : strpos($src, 'db_connect.php\');');
	check("$file loads db_host_dsn.php before using it", $load !== false && $connect !== false && $load < $connect);
}

echo ($failures === 0 ? "ALL PASS\n" : "$failures FAILED\n");
exit($failures === 0 ? 0 : 1);
