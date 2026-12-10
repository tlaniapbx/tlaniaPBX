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
 * ISO 0.1.0-alpha.7, R2-01: en una instalación de fábrica /etc/asterisk/phpagi.conf es el de
 * amp_conf/astetc (solo [festival]) y la tabla phpagiconf está vacía; la sección [asmanager] con
 * el usuario AMI solo aparecía después de guardar una vez la página «Configuración PHPAGI».
 *  - install.php (instalación y cada actualización del módulo) crea la fila con los valores por
 *    omisión del formulario y el usuario AMI (AMPMGRUSER/AMPMGRPASS), y genera phpagi.conf con
 *    [asmanager] en modo 0640, sin imprimir el secreto.
 *  - Un phpagi.conf que ya tiene [asmanager] con usuario no se reescribe, ni una fila existente
 *    se cambia (comportamiento previo).
 *
 * Uso: php tests/tanda4_phpagiconf_factory_asmanager_test.php   (exit 1 ante cualquier FAIL)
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
	if (!(error_reporting() & $errno)) {
		return true;
	}
	check('no PHP warnings', false, "$errstr (".basename($errfile).":$errline)");
	return true;
});

define('TLANIAPBX_IS_AUTH', true);
define('DB_FETCHMODE_ASSOC', 2);
function __($s) { return $s; }
function die_tlaniapbx($m) { throw new RuntimeException($m); }
function sql($s) { return true; }

class FakeErr {}
/* Base simulada: la única fila de phpagiconf; aplica el INSERT de phpagiconf_add(). */
class FakePhpagiDB {
	public $row = null;
	public $writes = array();
	public function getRow($sql, $mode = null) { return $this->row; }
	public function query($sql, $params = array()) {
		$this->writes[] = array($sql, $params);
		if (strpos(ltrim($sql), 'INSERT INTO phpagiconf') === 0) {
			$cols = array('debug', 'error_handler', 'err_email', 'hostname', 'tempdir', 'festival_text2wave', 'asman_server',
				'asman_port', 'asman_user', 'asman_secret', 'cepstral_swift', 'cepstral_voice', 'setuid', 'basedir');
			$this->row = array_merge(array('phpagiid' => '1'), array_combine($cols, $params));
		}
		return null;
	}
	public function IsError($v) { return $v instanceof FakeErr; }
}

$tmp = sys_get_temp_dir().'/tanda4_phpagiconf_'.getmypid().'_'.mt_rand();
mkdir($tmp, 0700);
register_shutdown_function(function () use ($tmp) {
	foreach (glob("$tmp/*") ?: array() as $f) { unlink($f); }
	@rmdir($tmp);
});

$db = new FakePhpagiDB();
$amp_conf = array('AMPDBENGINE' => 'mysql', 'AMPDBUSER' => 'asteriskuser', 'AMPDBPASS' => 'dbP4ss',
	'AMPMGRUSER' => 'admin', 'AMPMGRPASS' => 'mgr;S3cret"$x', 'ASTETCDIR' => $tmp);
function run_install() {
	global $repo, $db, $amp_conf;
	ob_start();
	include $repo.'/phpagiconf/install.php';
	return ob_get_clean();
}
function conf_ini($file) {
	return is_file($file) ? parse_ini_file($file, true) : false;
}

/* ---- R2-01: estado de fábrica ---- */
umask(022);
copy($repo.'/framework/amp_conf/astetc/phpagi.conf', "$tmp/phpagi.conf");
$printed = run_install();
$ini = conf_ini("$tmp/phpagi.conf");
check('R2-01: factory install creates the phpagiconf row with the AMI manager user',
	is_array($db->row) && $db->row['asman_user'] === 'admin' && $db->row['asman_secret'] === 'mgr;S3cret"$x', var_export($db->row, true));
check('R2-01: factory phpagi.conf gets [asmanager] with the manager user and its secret',
	is_array($ini) && isset($ini['asmanager']['username'], $ini['asmanager']['secret'])
	&& $ini['asmanager']['username'] === 'admin' && $ini['asmanager']['secret'] === 'mgr;S3cret"$x',
	is_file("$tmp/phpagi.conf") ? file_get_contents("$tmp/phpagi.conf") : 'missing');
check('R2-01: generated phpagi.conf has mode 0640', is_file("$tmp/phpagi.conf") && (fileperms("$tmp/phpagi.conf") & 0777) === 0640,
	is_file("$tmp/phpagi.conf") ? sprintf('%o', fileperms("$tmp/phpagi.conf") & 0777) : 'missing');
check('R2-01: the row uses the same defaults as the page form',
	is_array($db->row) && $db->row['asman_server'] === 'localhost' && (string)$db->row['asman_port'] === '5038'
	&& $db->row['basedir'] === '/var/lib/asterisk/agi-bin/' && $db->row['tempdir'] === '/tmp');
check('R2-01: install prints no secret', strpos($printed, 'mgr;S3cret') === false, $printed);
check('R2-01: no temporary file left', count(glob("$tmp/*")) === 1, implode(', ', glob("$tmp/*")));

/* ---- idempotente: un archivo correcto no se reescribe y la fila no se duplica ---- */
clearstatcache();
$before = array(fileinode("$tmp/phpagi.conf"), file_get_contents("$tmp/phpagi.conf"));
$db->writes = array();
run_install();
clearstatcache();
check('R2-01: second run leaves the correct file untouched (same inode and content) and writes nothing',
	array(fileinode("$tmp/phpagi.conf"), file_get_contents("$tmp/phpagi.conf")) === $before && count($db->writes) === 0);

/* ---- comportamiento previo: un archivo con [asmanager] propio y una fila existente no cambian ---- */
$custom = "[asmanager]\nserver=\"localhost\"\nport=\"5038\"\nusername=\"agicustom\"\nsecret=\"custom\"\n";
file_put_contents("$tmp/phpagi.conf", $custom);
chmod("$tmp/phpagi.conf", 0640);
$db->row = array('phpagiid' => '7', 'asman_user' => 'agicustom', 'asman_secret' => 'custom');
$db->writes = array();
run_install();
check('existing row and file with their own [asmanager] stay unchanged',
	file_get_contents("$tmp/phpagi.conf") === $custom && count($db->writes) === 0 && $db->row['asman_user'] === 'agicustom');

/* ---- fila existente, archivo de fábrica: se regenera desde la fila guardada ---- */
copy($repo.'/framework/amp_conf/astetc/phpagi.conf', "$tmp/phpagi.conf");
$db->row = array('phpagiid' => '7', 'debug' => 0, 'error_handler' => 0, 'err_email' => 'a@b.c', 'hostname' => 'h',
	'tempdir' => '/tmp', 'festival_text2wave' => '/usr/bin/text2wave', 'asman_server' => 'localhost', 'asman_port' => '5038',
	'asman_user' => 'agicustom', 'asman_secret' => 'custom', 'cepstral_swift' => '/opt/swift/bin/swift', 'cepstral_voice' => 'David',
	'setuid' => 0, 'basedir' => '/var/lib/asterisk/agi-bin/');
$db->writes = array();
run_install();
$ini = conf_ini("$tmp/phpagi.conf");
check('a saved row is kept and phpagi.conf without [asmanager] is regenerated from it',
	count($db->writes) === 0 && is_array($ini) && isset($ini['asmanager']['username']) && $ini['asmanager']['username'] === 'agicustom');

/* ---- versión del módulo: una actualización vuelve a ejecutar install.php ---- */
$xml = simplexml_load_file($repo.'/phpagiconf/module.xml');
check('phpagiconf module version bumped past 2.12.0.1 so upgrades run install.php', version_compare((string)$xml->version, '2.12.0.1', '>'));

echo "\n".($failures ? "$failures failure(s)" : 'all checks passed')."\n";
exit($failures ? 1 : 0);
