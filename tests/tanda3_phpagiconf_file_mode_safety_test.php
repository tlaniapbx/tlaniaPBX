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
 * Recorrido alpha.6, tercera tanda (B-010, nota de seguridad): al guardar Configuración PHPAGI
 * desde la web, phpagiconf_gen_conf() reescribía /etc/asterisk/phpagi.conf mediante un archivo
 * temporal y rename(), de modo que el archivo final quedaba con el modo que daba la umask del
 * proceso (0644): la clave del AMI quedaba legible por cualquier usuario local.
 *  - El archivo generado termina siempre en modo 0640, con cualquier umask.
 *  - El contenido no cambia respecto del formato anterior.
 *  - No queda ningún archivo temporal, ni cuando todo sale bien ni cuando falla la escritura.
 *
 * Uso: php tests/tanda3_phpagiconf_file_mode_safety_test.php   (exit 1 ante cualquier FAIL)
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
		return true; // aviso silenciado a propósito con @
	}
	check('no PHP warnings', false, "$errstr (".basename($errfile).":$errline)");
	return true;
});

define('TLANIAPBX_IS_AUTH', true);
define('DB_FETCHMODE_ASSOC', 2);
function __($s) { return $s; }
function die_tlaniapbx($m) { throw new RuntimeException($m); }

class FakePhpagiDB {
	public $row = null;
	public function getRow($sql, $mode = null) { return $this->row; }
	public function query($sql, $params = array()) { return null; }
	public function IsError($v) { return false; }
}
$db = new FakePhpagiDB();
$db->row = array('phpagiid' => '1', 'debug' => 0, 'error_handler' => 1, 'err_email' => 'a@b.c', 'hostname' => 'pbx',
	'tempdir' => '/tmp', 'festival_text2wave' => '/usr/bin/text2wave', 'asman_server' => 'localhost', 'asman_port' => '5038',
	'asman_user' => 'admin', 'asman_secret' => 'mgr;S3cret"$x', 'cepstral_swift' => '/opt/swift/bin/swift',
	'cepstral_voice' => 'David', 'setuid' => 0, 'basedir' => '/var/lib/asterisk/agi-bin/');
$amp_conf = array();
require $repo.'/phpagiconf/functions.inc.php';

/* Formato anterior de phpagi.conf, tal cual lo escribía la versión previa. */
$expected = "[phpagi]\ndebug=false\nerror_handler=true\nadmin=\"a@b.c\"\nhostname=\"pbx\"\ntempdir=\"/tmp\"\n\n"
	."[asmanager]\nserver=\"localhost\"\nport=\"5038\"\nusername=\"admin\"\nsecret=\"mgr;S3cret\\\"\\\$x\"\n\n"
	."[fastagi]\nsetuid=false\nbasedir=\"/var/lib/asterisk/agi-bin/\"\n\n"
	."[festival]\ntext2wave=\"/usr/bin/text2wave\"\n\n"
	."[cepstral]\nswift=\"/opt/swift/bin/swift\"\nvoice=\"David\"\n";

$tmp = trim((string) shell_exec('mktemp -d'));
register_shutdown_function(function () use ($tmp) {
	exec('rm -rf '.escapeshellarg($tmp));
});

$oldUmask = umask();
foreach (array(0022, 0000) as $mask) {
	$label = sprintf('umask %04o', $mask);
	$dir = "$tmp/".sprintf('u%04o', $mask);
	mkdir($dir, 0755);
	/* un phpagi.conf previo con otro modo, como el que deja install_amp */
	file_put_contents("$dir/phpagi.conf", "old\n");
	chmod("$dir/phpagi.conf", 0660);
	umask($mask);
	ob_start();
	phpagiconf_gen_conf($dir);
	$printed = ob_get_clean();
	umask($oldUmask);
	clearstatcache();
	$mode = is_file("$dir/phpagi.conf") ? fileperms("$dir/phpagi.conf") & 0777 : -1;
	check("$label: phpagi.conf ends with mode 0640", $mode === 0640, sprintf('mode %o', $mode));
	check("$label: content unchanged versus the previous format",
		is_file("$dir/phpagi.conf") && file_get_contents("$dir/phpagi.conf") === $expected);
	check("$label: no leftover temporary file", glob("$dir/phpagi_*") === array(), implode(', ', glob("$dir/phpagi_*") ?: array()));
	check("$label: nothing printed on success", $printed === '', $printed);
}

/* Directorio inexistente: fopen() falla; aviso de error, sin temporales ni avisos de PHP. */
$missing = "$tmp/missing";
ob_start();
phpagiconf_gen_conf($missing);
$printed = ob_get_clean();
check('unwritable directory: the error alert is shown', strpos($printed, 'Error writing the phpagi.conf file.') !== false, $printed);
check('unwritable directory: no file created', !file_exists($missing));

/* rename() falla (phpagi.conf es un directorio): conserva el aviso y no deja el temporal. */
$dir = "$tmp/renamefail";
mkdir($dir, 0755);
mkdir("$dir/phpagi.conf");
file_put_contents("$dir/phpagi.conf/keep", 'x');
ob_start();
@phpagiconf_gen_conf($dir);
$printed = ob_get_clean();
check('rename failure: keeps the existing error alert', strpos($printed, "alert('Error writing the phpagi.conf file.')") !== false, $printed);
check('rename failure: no leftover temporary file', glob("$dir/phpagi_*") === array());

echo "\n".($failures ? "$failures failure(s)" : 'all checks passed')."\n";
exit($failures ? 1 : 0);
