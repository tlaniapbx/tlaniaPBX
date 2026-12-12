<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Comando tlania-tts con la base de datos de la central (release-beta2 S8): fuera del marco (sin PEAR DB) lee la voz
 * y el modelo de ElevenLabs de ttsprompts_config con los datos de amportal.conf (aquí SQLite, AMPDBENGINE=sqlite3 y
 * AMPDBFILE), sin errores de PHP:
 *  - --check con la base de datos sale con 0 y lista piper;
 *  - con clave y un servidor de ElevenLabs inalcanzable, --sound lee esos ajustes, cae a Piper y no muestra errores
 *    de PHP.
 *
 * Uso: php tests/ttsprompts_tts_command_db_test.php   (termina con código 1 si hay algún FAIL; necesita pdo_sqlite)
 */
require __DIR__.'/lib/ttsprompts_fixture.php';
$repo = dirname(__DIR__);
$dir = ttsp_workdir();
$cmd = "$repo/ttsprompts/cli/tlania-tts";
if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
	check('pdo_sqlite is available', false);
	finish();
}
$pdo = new PDO("sqlite:$dir/asterisk.sqlite");
$pdo->exec('CREATE TABLE ttsprompts_config (keyword VARCHAR(50), value VARCHAR(255))');
$pdo->exec("INSERT INTO ttsprompts_config VALUES ('elevenlabs_voice', 'JBFqnCBsd6RMkjVDRZzb')");
$pdo = null;

function tts(array $args, $stdin = '')
{
	global $cmd;
	$proc = proc_open(array_merge(array(PHP_BINARY, $cmd), $args), array(0 => array('pipe', 'r'), 1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes);
	fwrite($pipes[0], $stdin);
	fclose($pipes[0]);
	$out = stream_get_contents($pipes[1]);
	$err = stream_get_contents($pipes[2]);
	fclose($pipes[1]);
	fclose($pipes[2]);
	return array(proc_close($proc), $out, $err);
}
$conf = '';
foreach (ttsp_amp_conf($dir, array('AMPDBENGINE' => 'sqlite3', 'AMPDBFILE' => "$dir/asterisk.sqlite", 'TTSPROMPTS_FLITE_BIN' => "$dir/bin/flite",
	'TTSPROMPTS_ELEVENLABS_URL' => 'https://127.0.0.1:9', 'TTSPROMPTS_TIMEOUT' => '5')) as $k => $v) {
	$conf .= "$k=$v\n";
}
file_put_contents("$dir/amportal.conf", $conf);
$c = array('--conf', "$dir/amportal.conf");

$r = tts(array_merge(array('--check'), $c));
check('--check with the database exits 0 without PHP errors', $r[0] === 0 && $r[1] === "piper\n" && $r[2] === '', json_encode($r));

file_put_contents("$dir/etc/ttsprompts_elevenlabs.key", 'sk_'.str_repeat('b', 40));
$r = tts(array_merge(array('--sound', 'announcement'), $c), 'Voz guardada.');
check('with a key and an unreachable server it falls back to Piper', $r[0] === 0 && preg_match('/^custom\/ttsp-[0-9a-f]{16}$/', trim($r[1])) === 1
	&& strpos($r[2], 'tlania-tts: elevenlabs: cloud_') !== false && strpos($r[2], 'PHP') === false, json_encode($r));
finish();
