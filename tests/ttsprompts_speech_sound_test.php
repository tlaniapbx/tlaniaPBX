<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Texto a voz de ttsprompts para otros módulos (lib/speech.php, release-beta2 S8), con el Piper, el sox y el
 * transporte de ElevenLabs falsos de las demás pruebas de ttsprompts:
 *  - sin clave de ElevenLabs se usa Piper con la voz es_MX-ald-medium y el audio queda en sounds/custom como
 *    custom/ttsp-<16 hex> (.wav y .sln16);
 *  - la segunda vez no vuelve a ejecutar Piper (caché por llave);
 *  - la llave depende del módulo que pide el audio: el mismo texto para otro módulo o para un mensaje de
 *    ttsprompts da otro archivo;
 *  - con clave de ElevenLabs se usa ElevenLabs; si ElevenLabs falla (clave inválida), se usa Piper;
 *  - si Piper falta o falla, flite es el último respaldo (texto en un archivo, nunca en argv);
 *  - sin ningún motor listo, o con el texto vacío, devuelve null sin dejar archivos;
 *  - ttsprompts_speech_wav escribe un WAV a la frecuencia pedida (sox -r) con el mismo orden de motores;
 *  - ttsprompts_default_voice: es_MX-ald-medium si está, si no la primera, '' sin voces;
 *  - ttsprompts_settings($conf) usa las claves recibidas en lugar de $amp_conf.
 *
 * Uso: php tests/ttsprompts_speech_sound_test.php   (termina con código 1 si hay algún FAIL)
 */
require __DIR__.'/lib/ttsprompts_fixture.php';
$repo = dirname(__DIR__);
$dir = ttsp_workdir();
$amp_conf = ttsp_amp_conf($dir, array('TTSPROMPTS_FLITE_BIN' => "$dir/bin/flite"));   // sin flite hasta que se cree
require $repo.'/ttsprompts/lib/speech.php';
require __DIR__.'/lib/ttsprompts_cloud_fake.php';

$custom = "$dir/ast/sounds/custom";
function custom_files() { global $custom; $f = array_values(array_diff(scandir($custom), array('.', '..'))); sort($f); return $f; }

check('default voice is es_MX-ald-medium when installed', ttsprompts_default_voice(array('a' => 1, 'es_MX-ald-medium' => 1)) === 'es_MX-ald-medium');
check('default voice is the first one otherwise', ttsprompts_default_voice(array('x' => 1, 'z' => 1)) === 'x');
check('default voice is empty without voices', ttsprompts_default_voice(array()) === '');
$s = ttsprompts_settings(array('TTSPROMPTS_PIPER_BIN' => '/x/piper', 'ASTDATADIR' => '/d'));
check('ttsprompts_settings($conf) reads the given keys, not $amp_conf', $s['piper_bin'] === '/x/piper' && $s['sounds_dir'] === '/d/sounds' && $s['piper_voices'] === '/usr/share/tlania/piper-voices');
check('ttsprompts_settings() still reads $amp_conf', ttsprompts_settings()['piper_bin'] === "$dir/bin/piper");

$settings = ttsprompts_settings();
check('Piper alone is ready', ttsprompts_speech_ready($settings) && array_keys(ttsprompts_speech_engines($settings)) === array('piper'));

// Piper
$sound = ttsprompts_speech_sound('Gracias por llamar.', 'announcement', $settings, null, $why);
check('Piper gives custom/ttsp-<16 hex>', is_string($sound) && preg_match('/^custom\/ttsp-[0-9a-f]{16}$/', $sound) === 1, var_export($sound, true).' '.json_encode($why));
$base = substr((string)$sound, 7);
check('the .wav and .sln16 are in sounds/custom', custom_files() === array("$base.sln16", "$base.wav"), json_encode(custom_files()));
$argv = json_decode((string)@file_get_contents("$dir/log/piper.argv.1"), true);
check('Piper ran with the es_MX-ald-medium voice', is_array($argv) && $argv[1] === "$dir/voices/es_MX-ald-medium.onnx", json_encode($argv));
check('the text reached Piper on stdin', @file_get_contents("$dir/log/piper.stdin.1") === "Gracias por llamar.\n");
$expect = 'custom/'.ttsprompts_base_name(ttsprompts_cache_key('Gracias por llamar.', 'piper:announcement', 'es_MX-ald-medium',
	(new TtsPromptsPiperEngine($settings))->modelVersion('es_MX-ald-medium')));
check('the key is namespaced by engine and module (piper:announcement)', $sound === $expect, "$sound vs $expect");
check('the same text again does not run Piper (cache)', ttsprompts_speech_sound('Gracias por llamar.', 'announcement', $settings) === $sound && ttsp_count($dir, 'piper') === 1);
$other = ttsprompts_speech_sound('Gracias por llamar.', 'directory', $settings);
check('another module gets another file', is_string($other) && $other !== $sound && ttsp_count($dir, 'piper') === 2);
$plain = 'custom/'.ttsprompts_base_name(ttsprompts_cache_key('Gracias por llamar.', 'piper', 'es_MX-ald-medium',
	(new TtsPromptsPiperEngine($settings))->modelVersion('es_MX-ald-medium')));
check('a ttsprompts message with the same text has another file', $plain !== $sound && $plain !== $other);

// texto vacío
$before = custom_files();
check('empty text gives null', ttsprompts_speech_sound("  \n ", 'announcement', $settings, null, $why) === null && $why === array('text: text_empty'), json_encode($why));
check('empty text leaves no file', custom_files() === $before);

// ElevenLabs con clave
$keyfile = "$dir/etc/ttsprompts_elevenlabs.key";
file_put_contents($keyfile, 'sk_'.str_repeat('a', 40));
chmod($keyfile, 0640);
$fake = new TtspFakeTransport();
$fake->reply('/v1/text-to-speech/', 200, 'audio/pcm', ttsp_fake_pcm());
TtsPromptsEngines::register('elevenlabs', function (array $s) use (&$fake) {
	return new TtsPromptsElevenLabsEngine($s + ttsprompts_config_all(), $fake);
});
check('with a key but no voice, ElevenLabs is not used', array_keys(ttsprompts_speech_engines($settings)) === array('piper') && !$fake->calls);
$settings['elevenlabs_voice'] = 'RPvozFicticia0001';   // la voz que escribe el administrador
check('with a key and a voice, ElevenLabs comes first', array_keys(ttsprompts_speech_engines($settings)) === array('elevenlabs', 'piper'));
$n = ttsp_count($dir, 'piper');
$cloud = ttsprompts_speech_sound('Bienvenido al directorio.', 'announcement', $settings, null, $why);
check('ElevenLabs gives the sound', is_string($cloud) && preg_match('/^custom\/ttsp-[0-9a-f]{16}$/', $cloud) === 1, json_encode($why));
check('ElevenLabs was called once with the default voice and Piper did not run',
	count($fake->calls) === 1 && strpos($fake->calls[0]['url'], '/v1/text-to-speech/RPvozFicticia0001') !== false && ttsp_count($dir, 'piper') === $n,
	json_encode(array_column($fake->calls, 'url')));
$expect = 'custom/'.ttsprompts_base_name(ttsprompts_cache_key('Bienvenido al directorio.', 'elevenlabs:announcement', 'RPvozFicticia0001', 'eleven_v4'));
check('the ElevenLabs key is elevenlabs:announcement with voice and model', $cloud === $expect);

// ElevenLabs falla: Piper
$fake->replies = array();
$fake->reply('/v1/text-to-speech/', 401, 'application/json', '{"detail":{"status":"invalid_api_key","message":"Invalid API key"}}');
$calls = count($fake->calls);
$fallback = ttsprompts_speech_sound('Su llamada es importante.', 'announcement', $settings, null, $why);
check('a failing ElevenLabs falls back to Piper', is_string($fallback) && ttsp_count($dir, 'piper') === $n + 1 && count($fake->calls) === $calls + 1, json_encode($why));
check('the failure is reported', count($why) === 1 && strpos($why[0], 'elevenlabs: cloud_') === 0, json_encode($why));
$expect = 'custom/'.ttsprompts_base_name(ttsprompts_cache_key('Su llamada es importante.', 'piper:announcement', 'es_MX-ald-medium',
	(new TtsPromptsPiperEngine($settings))->modelVersion('es_MX-ald-medium')));
check('the fallback sound is the Piper one', $fallback === $expect);
// en una llamada en curso (directorio) no se espera a ElevenLabs otra vez: audio ya hecho por cualquier motor y
// pausa de la nube tras una falla
$calls = count($fake->calls);
$n = ttsp_count($dir, 'piper');
check('the same text again reuses the Piper audio without calling ElevenLabs',
	ttsprompts_speech_sound('Su llamada es importante.', 'announcement', $settings) === $fallback && count($fake->calls) === $calls && ttsp_count($dir, 'piper') === $n,
	json_encode(array_column($fake->calls, 'url')));
$pause = $settings['tmp_dir'].'/ttsprompts-cloud-pause';
check('an ElevenLabs failure starts the cloud pause', is_file($pause));
$next = ttsprompts_speech_sound('Marque la extension.', 'directory', $settings, null, $why);
check('during the pause a new text skips ElevenLabs and uses Piper',
	is_string($next) && count($fake->calls) === $calls && ttsp_count($dir, 'piper') === $n + 1 && $why === array(), json_encode($why));
touch($pause, time() - 3600);
$fake->replies = array();
$fake->reply('/v1/text-to-speech/', 200, 'audio/pcm', ttsp_fake_pcm());
$back = ttsprompts_speech_sound('Gracias por esperar.', 'directory', $settings, null, $why);
check('after the pause ElevenLabs is tried again and a success ends the pause',
	is_string($back) && count($fake->calls) === $calls + 1 && !file_exists($pause), json_encode($why));
unlink($keyfile);
unset($settings['elevenlabs_voice']);

// WAV a la frecuencia pedida
$wav = "$dir/out16k.wav";
$engine = ttsprompts_speech_wav('Texto para la agenda.', $wav, 16000, $settings, null, $why);
$n = ttsp_count($dir, 'sox');
$sargv = json_decode((string)@file_get_contents("$dir/log/sox.argv.$n"), true);
check('speech_wav: Piper writes the WAV', $engine === 'piper' && is_file($wav) && filesize($wav) > 44, json_encode($why));
check('speech_wav: sox converts at the requested rate', is_array($sargv) && $sargv[1] === '-r' && $sargv[2] === '16000' && $sargv[3] === '-c' && $sargv[4] === '1', json_encode($sargv));
check('speech_wav: no cache files are added', count(preg_grep('/Texto/', custom_files())) === 0);

// flite como último respaldo
$noPiper = ttsprompts_settings(ttsp_amp_conf($dir, array('TTSPROMPTS_PIPER_BIN' => "$dir/bin/missing", 'TTSPROMPTS_FLITE_BIN' => "$dir/bin/flite")));
file_put_contents("$dir/bin/flite", "#!".PHP_BINARY."\n".'<?php
$log = getenv("TTSP_FAKE_LOG");
file_put_contents("$log/flite.argv", json_encode(array_slice($argv, 1)));
$f = array_search("-f", $argv, true);
file_put_contents("$log/flite.text", file_get_contents($argv[$f + 1]));
$o = array_search("-o", $argv, true);
$data = str_repeat("\x01\x00", 800);
file_put_contents($argv[$o + 1], "RIFF".pack("V", 36 + strlen($data))."WAVEfmt ".pack("VvvVVvv", 16, 1, 1, 8000, 16000, 2, 16)."data".pack("V", strlen($data)).$data);
');
chmod("$dir/bin/flite", 0755);
check('without Piper, flite is the only engine', array_keys(ttsprompts_speech_engines($noPiper)) === array('flite'));
$hostile = 'Ana "x"; touch '.$dir.'/marker';
$fl = ttsprompts_speech_sound($hostile, 'directory', $noPiper, null, $why);
$fargv = json_decode((string)@file_get_contents("$dir/log/flite.argv"), true);
check('flite gives custom/ttsp-<16 hex>', is_string($fl) && preg_match('/^custom\/ttsp-[0-9a-f]{16}$/', $fl) === 1, json_encode($why));
check('flite reads the text from a file, never from argv', is_array($fargv) && $fargv[0] === '-f' && $fargv[2] === '-o' && count($fargv) === 4
	&& @file_get_contents("$dir/log/flite.text") === $hostile."\n" && strpos(json_encode($fargv), 'touch') === false && !file_exists("$dir/marker"), json_encode($fargv));
putenv('TTSP_FAKE_MODE=fail');
$fl2 = ttsprompts_speech_sound('Piper falla aqui.', 'directory', ttsprompts_settings(ttsp_amp_conf($dir, array('TTSPROMPTS_FLITE_BIN' => "$dir/bin/flite"))), null, $why);
putenv('TTSP_FAKE_MODE');
check('a failing Piper falls back to flite', is_string($fl2) && $why === array('piper: engine_failed'), json_encode($why));
unlink("$dir/bin/flite");

// ningún motor
$none = ttsprompts_settings(ttsp_amp_conf($dir, array('TTSPROMPTS_PIPER_BIN' => "$dir/bin/missing", 'TTSPROMPTS_FLITE_BIN' => "$dir/bin/flite")));
$before = custom_files();
check('no engine: not ready', !ttsprompts_speech_ready($none));
check('no engine: null and no file', ttsprompts_speech_sound('Hola de nuevo.', 'announcement', $none) === null && custom_files() === $before);
putenv('TTSP_FAKE_MODE=fail');
check('Piper failing: null', ttsprompts_speech_sound('Otro texto.', 'announcement', $settings, null, $why) === null && $why === array('piper: engine_failed'), json_encode($why));
putenv('TTSP_FAKE_MODE');
finish();
