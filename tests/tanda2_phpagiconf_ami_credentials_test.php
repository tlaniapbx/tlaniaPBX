<?php
/*
 * Tlania PBX
 * Open Source IP Telephony and Unified Communications
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Recorrido alpha.6, segunda tanda, C-17: Configuración PHPAGI tomaba por omisión las
 * credenciales de la base de datos (AMPDBUSER/AMPDBPASS) como usuario AMI de phpagi.conf.
 * Ese usuario no existe en manager.conf, de modo que el inicio de sesión AMI nunca funcionaba,
 * y phpagi.conf conservaba una copia de la contraseña de MariaDB que quedaba vieja al cambiarla.
 *  - phpagiconf_add() sin «usuario/clave» usa ahora AMPMGRUSER/AMPMGRPASS; un valor explícito
 *    sigue igual.
 *  - install.php (instalación y actualización del módulo) corrige la fila que aún tiene el
 *    usuario de la base de datos, deja intacto cualquier otro usuario, es idempotente, no
 *    imprime secretos y regenera phpagi.conf en ASTETCDIR.
 *
 * Uso: php tests/tanda2_phpagiconf_ami_credentials_test.php   (exit 1 ante cualquier FAIL)
 */
error_reporting(-1);
$repo = dirname(__DIR__);
$failures = 0;
function check($name, $ok, $detail = '') {
	global $failures;
	echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
	if (!$ok) {
		$failures++;
	}
}
set_error_handler(function ($errno, $errstr, $errfile, $errline) {
	check('no PHP warnings', false, "$errstr (".basename($errfile).":$errline)");
	return true;
});

define('TLANIAPBX_IS_AUTH', true);
define('DB_FETCHMODE_ASSOC', 2);
function __($s) { return $s; }
function die_tlaniapbx($m) { throw new RuntimeException($m); }
function out($s) { echo "  | $s\n"; }
function outn($s) { echo "  | $s"; }
$created = 0;
function sql($s) { global $created; $created++; return true; }

class FakeErr {}
/* Base simulada con la única fila de phpagiconf; aplica el INSERT de add() y el UPDATE de la migración. */
class FakePhpagiDB {
	public $row = null;
	public $queries = array();
	public $failSelect = false;
	public function getRow($sql, $mode = null) {
		$this->queries[] = array('getRow', $sql);
		return $this->failSelect ? new FakeErr() : $this->row;
	}
	public function query($sql, $params = array()) {
		$this->queries[] = array('query', $sql, $params);
		if (strpos($sql, 'UPDATE phpagiconf SET asman_user = ?, asman_secret = ? WHERE phpagiid = ? AND asman_user = ?') === 0) {
			if (is_array($this->row) && (string)$this->row['phpagiid'] === (string)$params[2] && $this->row['asman_user'] === $params[3]) {
				$this->row['asman_user'] = $params[0];
				$this->row['asman_secret'] = $params[1];
			}
		}
		return null;
	}
	public function IsError($v) { return $v instanceof FakeErr; }
	public function updates() {
		return array_values(array_filter($this->queries, function ($q) { return $q[0] === 'query' && strpos($q[1], 'UPDATE') === 0; }));
	}
}
function base_row($user, $secret) {
	return array('phpagiid' => '1', 'debug' => 0, 'error_handler' => 0, 'err_email' => 'a@b.c', 'hostname' => 'h',
		'tempdir' => '/tmp', 'festival_text2wave' => '/usr/bin/text2wave', 'asman_server' => 'localhost', 'asman_port' => '5038',
		'asman_user' => $user, 'asman_secret' => $secret, 'cepstral_swift' => '/opt/swift/bin/swift', 'cepstral_voice' => 'David',
		'setuid' => 0, 'basedir' => '/var/lib/asterisk/agi-bin/');
}

$tmp = sys_get_temp_dir().'/tanda2_phpagiconf_'.getmypid().'_'.mt_rand();
mkdir($tmp, 0700);
register_shutdown_function(function () use ($tmp) {
	foreach (glob("$tmp/*") ?: array() as $f) { unlink($f); }
	@rmdir($tmp);
});

$db = new FakePhpagiDB();
$amp_conf = array('AMPDBENGINE' => 'mysql', 'AMPDBUSER' => 'asteriskuser', 'AMPDBPASS' => 'dbP4ss-old',
	'AMPMGRUSER' => 'admin', 'AMPMGRPASS' => 'mgr;S3cret"$x', 'ASTETCDIR' => $tmp);
require $repo.'/phpagiconf/functions.inc.php';

/* ---- phpagiconf_add(): valor por omisión ---- */
$db->queries = array();
phpagiconf_add(0, 0, 'a@b.c', 'h', '/tmp', '/usr/bin/text2wave', 'localhost', 5038, '', '/opt/swift/bin/swift', 'David', 0, '/var/lib/asterisk/agi-bin/');
$p = isset($db->queries[0][2]) ? $db->queries[0][2] : array();
check('add() without asmanager defaults to the AMI manager credentials (AMPMGRUSER/AMPMGRPASS)',
	isset($p[8], $p[9]) && $p[8] === 'admin' && $p[9] === 'mgr;S3cret"$x', var_export($p, true));
check('add() without asmanager never stores the database credentials',
	!in_array('asteriskuser', $p, true) && !in_array('dbP4ss-old', $p, true));

$db->queries = array();
phpagiconf_add(0, 0, 'a@b.c', 'h', '/tmp', '/usr/bin/text2wave', 'localhost', 5038, 'agiuser/agi/pass', '/opt/swift/bin/swift', 'David', 0, '/var/lib/asterisk/agi-bin/');
$p = isset($db->queries[0][2]) ? $db->queries[0][2] : array();
check('add() with explicit "user/secret" keeps them unchanged (split at the first /)',
	isset($p[8], $p[9]) && $p[8] === 'agiuser' && $p[9] === 'agi/pass');

$fn = 'phpagiconf_migrate_ami_credentials';
check("$fn() exists", function_exists($fn));
if (!function_exists($fn)) {
	echo "\n$failures failure(s)\n";
	exit(1);
}

/* ---- migración: fila con el usuario de la base de datos ---- */
$db->row = base_row('asteriskuser', 'dbP4ss-old');
$db->queries = array();
ob_start();
$changed = $fn($tmp);
$printed = ob_get_clean();
$u = $db->updates();
check('migration rewrites a row still holding AMPDBUSER', $changed === true
	&& $db->row['asman_user'] === 'admin' && $db->row['asman_secret'] === 'mgr;S3cret"$x');
check('migration uses one bound UPDATE guarded by phpagiid and the old user',
	count($u) === 1 && $u[0][2] === array('admin', 'mgr;S3cret"$x', '1', 'asteriskuser')
	&& strpos($u[0][1], 'mgr') === false && strpos($u[0][1], "'") === false, var_export($u, true));
$conf = is_file("$tmp/phpagi.conf") ? file_get_contents("$tmp/phpagi.conf") : '';
$ini = $conf !== '' ? parse_ini_string($conf, true) : array();
check('migration regenerates phpagi.conf with the manager credentials',
	isset($ini['asmanager']['username'], $ini['asmanager']['secret'])
	&& $ini['asmanager']['username'] === 'admin' && $ini['asmanager']['secret'] === 'mgr;S3cret"$x', $conf);
check('regenerated phpagi.conf no longer holds the database password', $conf !== '' && strpos($conf, 'dbP4ss-old') === false && strpos($conf, 'asteriskuser') === false);
check('migration prints no secret', strpos($printed, 'mgr;S3cret') === false && strpos($printed, 'dbP4ss-old') === false, $printed);

/* idempotente: una segunda ejecución no escribe nada */
unlink("$tmp/phpagi.conf");
$db->queries = array();
$again = $fn($tmp);
check('migration is idempotent (second run: no UPDATE, no rewrite)', $again === false && count($db->updates()) === 0 && !is_file("$tmp/phpagi.conf"));

/* otro usuario: intacto */
$db->row = base_row('agicustom', 'custom-secret');
$db->queries = array();
$r = $fn($tmp);
check('migration leaves a row with any other user untouched', $r === false && count($db->updates()) === 0
	&& $db->row['asman_user'] === 'agicustom' && $db->row['asman_secret'] === 'custom-secret' && !is_file("$tmp/phpagi.conf"));

/* sin fila, tabla con error o sin AMPMGRUSER: nada que hacer, sin avisos */
$db->row = null;
check('migration tolerates a missing row', $fn($tmp) === false && count($db->updates()) === 0);
$db->failSelect = true;
check('migration tolerates a failing SELECT (missing table)', $fn($tmp) === false && count($db->updates()) === 0);
$db->failSelect = false;
$db->row = base_row('asteriskuser', 'dbP4ss-old');
$saved = $amp_conf;
unset($amp_conf['AMPMGRUSER']);
check('migration does nothing without AMPMGRUSER', $fn($tmp) === false && count($db->updates()) === 0 && $db->row['asman_user'] === 'asteriskuser');
$amp_conf = $saved;

/* ---- install.php real: crea la tabla, migra y regenera en ASTETCDIR ---- */
$db->row = base_row('asteriskuser', 'dbP4ss-old');
$db->queries = array();
ob_start();
include $repo.'/phpagiconf/install.php';
$printed = ob_get_clean();
check('install.php still creates the table', $created === 1);
check('install.php migrates the row and regenerates phpagi.conf in ASTETCDIR',
	$db->row['asman_user'] === 'admin' && is_file("$tmp/phpagi.conf")
	&& strpos(file_get_contents("$tmp/phpagi.conf"), 'username="admin"') !== false);
check('install.php prints no secret', strpos($printed, 'mgr;S3cret') === false && strpos($printed, 'dbP4ss-old') === false, $printed);

/* ---- versión del módulo: una actualización ejecuta install.php ---- */
$xml = simplexml_load_file($repo.'/phpagiconf/module.xml');
check('phpagiconf module version bumped so upgrades run install.php', version_compare((string)$xml->version, '2.12.0.0', '>'));

echo "\n".($failures ? "$failures failure(s)" : 'all checks passed')."\n";
exit($failures ? 1 : 0);
