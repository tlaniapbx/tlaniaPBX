<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Mensajes de voz sintetizada (ttsprompts), motor Piper sin shell (tts-piper S2, S4, S5, S6, S8), con un Piper
 * falso que registra su argv y su entrada estándar:
 *  - argv es exactamente [-m, <directorio de voces>/<voz>.onnx, -f, <wav temporal>]; nada sale del texto;
 *  - el texto llega por la entrada estándar idéntico byte a byte al texto normalizado (más un salto de línea final);
 *  - textos hostiles («"; touch X; "», «$(touch X)», comillas invertidas, comillas, saltos de línea, «-m /etc/passwd»,
 *    un texto que empieza con «-») no crean el archivo marcador y nunca aparecen en argv;
 *  - las voces se leen de los *.onnx.json del directorio (idioma, nombre, calidad); una voz que no está en esa lista
 *    («../../x», una ruta absoluta, un nombre sin .onnx) se rechaza con voice_missing sin ejecutar Piper;
 *  - errores: programa ausente o no ejecutable (engine_missing), salida distinta de cero (engine_failed con el código
 *    de salida y la salida de error recortada), WAV vacío o no escrito (engine_empty);
 *  - la costura de motores: el registro entrega un TtsPromptsEngine por identificador y rechaza uno desconocido;
 *  - el código del módulo no usa exec/system/shell_exec/passthru/popen ni comillas invertidas.
 *
 * Uso: php tests/ttsprompts_piper_engine_test.php   (termina con código 1 si hay algún FAIL)
 */
require __DIR__.'/lib/ttsprompts_fixture.php';
$repo = dirname(__DIR__);
require $repo.'/ttsprompts/lib/engine.php';
require $repo.'/ttsprompts/lib/audio.php';
require $repo.'/ttsprompts/lib/PiperEngine.php';

$dir = ttsp_workdir();
$amp_conf = ttsp_amp_conf($dir);
$settings = ttsprompts_settings();
check('settings come from amp_conf', $settings['piper_bin'] === "$dir/bin/piper" && $settings['piper_voices'] === "$dir/voices");
$defaults = (function () { global $amp_conf; $save = $amp_conf; $amp_conf = array(); $s = ttsprompts_settings(); $amp_conf = $save; return $s; })();
check('default Piper binary is /usr/lib/tlania-piper/bin/piper', $defaults['piper_bin'] === '/usr/lib/tlania-piper/bin/piper');
check('default voices directory is /usr/share/tlania/piper-voices', $defaults['piper_voices'] === '/usr/share/tlania/piper-voices');
check('default sounds directory is ASTDATADIR/sounds', $defaults['sounds_dir'] === '/var/lib/asterisk/sounds');

$engine = new TtsPromptsPiperEngine($settings);
check('PiperEngine implements TtsPromptsEngine', $engine instanceof TtsPromptsEngine && $engine->id() === 'piper');
check('engine is available with the fake binary and voices', $engine->available() === null, var_export($engine->available(), true));

// voces
file_put_contents("$dir/voices/orphan.onnx.json", '{}');          // sin .onnx: no es una voz
file_put_contents("$dir/voices/.hidden.onnx.json", '{}');
file_put_contents("$dir/voices/.hidden.onnx", 'x');
$voices = $engine->voices();
check('voices are the *.onnx.json with their .onnx', array_keys($voices) === array('es_MX-ald-medium', 'es_MX-claude-high'), implode(',', array_keys($voices)));
check('voice shows language, name and quality', $voices['es_MX-claude-high']['quality'] === 'high' && $voices['es_MX-claude-high']['name'] === 'claude'
	&& strpos($voices['es_MX-claude-high']['label'], 'Mexico') !== false, json_encode($voices['es_MX-claude-high']));
check('model version is size-mtime of the .onnx', $engine->modelVersion('es_MX-claude-high') === filesize("$dir/voices/es_MX-claude-high.onnx").'-'.filemtime("$dir/voices/es_MX-claude-high.onnx"));
$v1 = $engine->modelVersion('es_MX-claude-high');
touch("$dir/voices/es_MX-claude-high.onnx", filemtime("$dir/voices/es_MX-claude-high.onnx") + 5);
check('replacing the model changes its version', $engine->modelVersion('es_MX-claude-high') !== $v1);

function synth_kind($engine, $text, $voice, $out)
{
	try {
		$engine->synthesize($text, $voice, $out);
		return 'ok';
	} catch (TtsPromptsError $e) {
		return $e;
	}
}

// invocación segura
$out = "$dir/spool/tmp/a.wav";
$text = ttsprompts_prepare_text("Gracias por llamar.\nSu llamada es importante.");
$r = synth_kind($engine, $text, 'es_MX-claude-high', $out);
check('synthesize succeeds', $r === 'ok', is_object($r) ? $r->getMessage() : '');
$argv = json_decode(file_get_contents("$dir/log/piper.argv.1"), true);
check('argv is exactly [-m, <voice>.onnx, -f, <tmp wav>]', $argv === array('-m', "$dir/voices/es_MX-claude-high.onnx", '-f', $out), json_encode($argv));
check('text arrives on stdin byte-identical after normalization', file_get_contents("$dir/log/piper.stdin.1") === $text."\n");
check('a WAV was written', is_file($out) && substr(file_get_contents($out), 0, 4) === 'RIFF');

$marker = "$dir/marker";
$hostile = array(
	'"; touch '.$marker.'; "',
	'$(touch '.$marker.')',
	'`touch '.$marker.'`',
	"'; touch $marker; '",
	"línea uno\n; touch $marker\nlínea dos",
	'-m /etc/passwd',
	'--output-file /tmp/x.wav',
	'-f '.$marker,
	'| touch '.$marker.' && echo "x" > '.$marker,
);
$n = ttsp_count($dir, 'piper');
foreach ($hostile as $i => $raw) {
	$t = ttsprompts_prepare_text($raw);
	@unlink($out);
	$r = synth_kind($engine, $t, 'es_MX-ald-medium', $out);
	$n++;
	$label = 'hostile text #'.($i + 1).' ('.addcslashes($raw, "\n").')';
	check("$label: synthesized", $r === 'ok', is_object($r) ? $r->getMessage() : '');
	check("$label: no marker file", !file_exists($marker));
	$argv = json_decode((string)@file_get_contents("$dir/log/piper.argv.$n"), true);
	check("$label: argv unchanged", $argv === array('-m', "$dir/voices/es_MX-ald-medium.onnx", '-f', $out), json_encode($argv));
	check("$label: stdin carries the normalized text", @file_get_contents("$dir/log/piper.stdin.$n") === $t."\n");
}

// voces inválidas: no se ejecuta Piper
$n = ttsp_count($dir, 'piper');
foreach (array('../../x', '/etc/passwd', "$dir/voices/es_MX-claude-high", 'es_MX-claude-high.onnx', 'orphan', '.hidden', '', 'es_MX-claude-high/../es_MX-ald-medium') as $bad) {
	$r = synth_kind($engine, 'hola', $bad, $out);
	check("voice '$bad' is refused (voice_missing)", is_object($r) && $r->kind === 'voice_missing');
	$mv = null;
	try { $engine->modelVersion($bad); } catch (TtsPromptsError $e) { $mv = $e->kind; }
	check("voice '$bad' has no model version", $mv === 'voice_missing');
}
check('Piper never ran for an invalid voice', ttsp_count($dir, 'piper') === $n);

// errores del motor
@unlink($out);
putenv('TTSP_FAKE_MODE=fail');
$r = synth_kind($engine, 'hola', 'es_MX-claude-high', $out);
check('non-zero exit is engine_failed with the exit code', is_object($r) && $r->kind === 'engine_failed' && $r->exitCode === 3, is_object($r) ? $r->getMessage() : '');
check('engine_failed carries the stderr text', is_object($r) && strpos($r->detail, 'model error') !== false);
putenv('TTSP_FAKE_MODE=empty');
$r = synth_kind($engine, 'hola', 'es_MX-claude-high', $out);
check('an empty WAV is engine_empty', is_object($r) && $r->kind === 'engine_empty');
@unlink($out);
putenv('TTSP_FAKE_MODE=nowrite');
$r = synth_kind($engine, 'hola', 'es_MX-claude-high', $out);
check('no WAV written is engine_empty', is_object($r) && $r->kind === 'engine_empty');
putenv('TTSP_FAKE_MODE');

$missing = new TtsPromptsPiperEngine(array_merge($settings, array('piper_bin' => "$dir/bin/nope")));
check('missing binary: available() is engine_missing', $missing->available() === 'engine_missing');
$r = synth_kind($missing, 'hola', 'es_MX-claude-high', $out);
check('missing binary: synthesize is engine_missing', is_object($r) && $r->kind === 'engine_missing');
copy("$dir/bin/piper", "$dir/bin/noexec");
chmod("$dir/bin/noexec", 0644);
$noexec = new TtsPromptsPiperEngine(array_merge($settings, array('piper_bin' => "$dir/bin/noexec")));
check('non-executable binary is engine_missing', $noexec->available() === 'engine_missing');
$novoices = new TtsPromptsPiperEngine(array_merge($settings, array('piper_voices' => "$dir/none")));
check('no voices directory: available() is voice_missing', $novoices->available() === 'voice_missing' && $novoices->voices() === array());

// tiempo límite
file_put_contents("$dir/bin/slow", "#!/bin/sh\nsleep 30\n");
chmod("$dir/bin/slow", 0755);
$slow = new TtsPromptsPiperEngine(array_merge($settings, array('piper_bin' => "$dir/bin/slow", 'timeout' => 1)));
$t0 = microtime(true);
$r = synth_kind($slow, 'hola', 'es_MX-claude-high', $out);
check('a hung engine is stopped after the timeout (engine_timeout)', is_object($r) && $r->kind === 'engine_timeout' && microtime(true) - $t0 < 10);

// registro de motores
TtsPromptsEngines::register('piper', function (array $s) { return new TtsPromptsPiperEngine($s); });
check('registry returns the engine by id', TtsPromptsEngines::get('piper', $settings) instanceof TtsPromptsPiperEngine);
$k = null;
try { TtsPromptsEngines::get('cloud', $settings); } catch (TtsPromptsError $e) { $k = $e->kind; }
check('unknown engine id is engine_unknown', $k === 'engine_unknown');

// sin shell en el código del módulo
foreach (array_merge(glob("$repo/ttsprompts/*.php"), glob("$repo/ttsprompts/lib/*.php")) as $f) {
	$code = '';
	foreach (token_get_all(file_get_contents($f)) as $tok) {
		if (is_array($tok) && in_array($tok[0], array(T_COMMENT, T_DOC_COMMENT, T_CONSTANT_ENCAPSED_STRING, T_INLINE_HTML), true)) {
			continue;
		}
		$code .= is_array($tok) ? $tok[1] : $tok;
	}
	check(basename($f).': no exec/system/shell_exec/passthru/popen/backticks',
		preg_match('/\b(exec|system|shell_exec|passthru|popen|pcntl_exec)\s*\(|`/', $code) !== 1);
}
finish();
