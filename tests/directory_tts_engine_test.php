<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Directorio, decir el nombre con texto a voz (directory.agi, release-beta2 S8), con el Piper y el sox falsos de
 * ttsprompts, un flite falso en PATH y un doble del AGI:
 *  - con tlania-tts instalado (el comando real de ttsprompts, con un amportal.conf de prueba) y Piper listo,
 *    Dir::readContact() con audio «tts» reproduce custom/ttsp-<16 hex> de «tlania-tts --sound directory» (voz
 *    es_MX-claude-high, nombre por la entrada estándar) y no ejecuta el flite propio; la segunda vez usa la caché;
 *  - la tecla pulsada durante el nombre se devuelve como antes (chr del resultado);
 *  - sin tlania-tts, o con tlania-tts sin motor, se usa el flite propio como antes: un .wav temporal en
 *    ASTSPOOLDIR/tmp que se reproduce y se borra; el nombre llega a flite como un solo argumento (un nombre con
 *    comillas y «; touch» no ejecuta nada).
 *
 * Uso: php tests/directory_tts_engine_test.php   (termina con código 1 si hay algún FAIL)
 */
require __DIR__.'/lib/ttsprompts_fixture.php';
$repo = dirname(__DIR__);
$dir = ttsp_workdir();
function dbug() {}

// flite falso: registra su argv y escribe el .wav de -o
file_put_contents("$dir/bin/flite", "#!".PHP_BINARY."\n".'<?php
file_put_contents(getenv("TTSP_FAKE_LOG")."/flite.argv", json_encode(array_slice($argv, 1)));
$o = array_search("-o", $argv, true);
file_put_contents($argv[$o + 1], "RIFF");
');
chmod("$dir/bin/flite", 0755);
putenv("PATH=$dir/bin:".getenv('PATH'));

class DirFakeAgi {
	public $vars = array();
	public $streamed = array();
	public $result = 0;
	function get_variable($v) { return isset($this->vars[$v]) ? array('result' => 1, 'data' => $this->vars[$v]) : array('result' => 0, 'data' => ''); }
	function stream_file($f, $keys = '') { $this->streamed[] = array($f, $keys, is_file("$f.wav")); return array('code' => 200, 'result' => $this->result); }
}
require $repo.'/directory/agi-bin/directory.lib.php';

function make_dir()
{
	global $dir, $agi_cache;
	$agi_cache = array();
	$d = (new ReflectionClass('Dir'))->newInstanceWithoutConstructor();
	$d->agi = new DirFakeAgi();
	$d->agi->vars = array('ASTSPOOLDIR' => "$dir/spool");
	return $d;
}
/* tlania-tts: el comando real con un amportal.conf de prueba ($extra cambia sus ajustes) */
function install_tts($extra = array())
{
	global $dir, $repo;
	$conf = '';
	foreach (ttsp_amp_conf($dir, $extra + array('TTSPROMPTS_FLITE_BIN' => "$dir/bin/no-flite-for-tlania-tts")) as $k => $v) {
		$conf .= "$k=$v\n";
	}
	file_put_contents("$dir/amportal.conf", $conf);
	file_put_contents("$dir/bin/tlania-tts", "#!/bin/sh\nexec ".escapeshellarg(PHP_BINARY).' '.escapeshellarg("$repo/ttsprompts/cli/tlania-tts").' "$@" --conf '.escapeshellarg("$dir/amportal.conf")."\n");
	chmod("$dir/bin/tlania-tts", 0755);
	putenv("TLANIA_TTS_BIN=$dir/bin/tlania-tts");
}
$con = array('audio' => 'tts', 'name' => 'Ana "Zyxw"; touch '.$dir.'/marker', 'dial' => '599');

// sin tlania-tts: flite como antes
putenv("TLANIA_TTS_BIN=$dir/bin/not-installed");
$d = make_dir();
$ret = $d->readContact($con, '#');
$argv = json_decode((string)@file_get_contents("$dir/log/flite.argv"), true);
check('without tlania-tts: flite says the name', is_array($argv) && $argv[0] === '-t' && $argv[1] === $con['name'] && $argv[2] === '-o', json_encode($argv));
check('without tlania-tts: the name is one argument and runs nothing', !file_exists("$dir/marker"));
check('without tlania-tts: the flite file in ASTSPOOLDIR/tmp is played and removed',
	count($d->agi->streamed) === 1 && strpos($d->agi->streamed[0][0], "$dir/spool/tmp/directory-tts-") === 0 && $d->agi->streamed[0][2] === true
	&& $d->agi->streamed[0][1] === '#' && !is_file($d->agi->streamed[0][0].'.wav'), json_encode($d->agi->streamed));
check('without tlania-tts: Piper did not run', ttsp_count($dir, 'piper') === 0);
unlink("$dir/log/flite.argv");

// tlania-tts con Piper
install_tts();
$d = make_dir();
$d->agi->result = ord('1');
$ret = $d->readContact($con, '#');
$sound = $d->agi->streamed[0][0] ?? '';
check('Piper: the name is played from custom/ttsp-<16 hex>', count($d->agi->streamed) === 1 && preg_match('/^custom\/ttsp-[0-9a-f]{16}$/', $sound) === 1, json_encode($d->agi->streamed));
check('Piper: the files are in ASTDATADIR/sounds/custom', is_file("$dir/ast/sounds/$sound.wav") && is_file("$dir/ast/sounds/$sound.sln16"));
$pargv = json_decode((string)@file_get_contents("$dir/log/piper.argv.1"), true);
check('Piper: the voice is es_MX-claude-high',
	is_array($pargv) && $pargv[1] === "$dir/voices/es_MX-claude-high.onnx" && ttsp_count($dir, 'piper') === 1, json_encode($pargv));
check('Piper: the name reached Piper on stdin', @file_get_contents("$dir/log/piper.stdin.1") === $con['name']."\n");
check('Piper: flite did not run', !file_exists("$dir/log/flite.argv"));
check('Piper: the key pressed during the name is returned', $ret['result'] === '1', json_encode($ret));
$d = make_dir();
$d->readContact($con, '#');
check('Piper: the second time uses the cache', ttsp_count($dir, 'piper') === 1 && ($d->agi->streamed[0][0] ?? '') === $sound);

// tlania-tts sin motor: flite propio
install_tts(array('TTSPROMPTS_PIPER_BIN' => "$dir/bin/missing"));
$d = make_dir();
$d->readContact(array('name' => 'Beto Zyxw') + $con, '#');
$argv = json_decode((string)@file_get_contents("$dir/log/flite.argv"), true);
check('tlania-tts without engine: the own flite is the fallback', is_array($argv) && $argv[1] === 'Beto Zyxw' && strpos($d->agi->streamed[0][0] ?? '', "$dir/spool/tmp/directory-tts-") === 0,
	json_encode(array($argv, $d->agi->streamed)));
finish();
