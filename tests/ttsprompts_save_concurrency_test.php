<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Mensajes de voz sintetizada (ttsprompts), dos guardados simultáneos del mismo mensaje (tts-piper S3, S5): antes
 * los dos podían no ver la grabación del otro y crear dos filas de recordings para el mismo archivo.
 *  - generar el audio, buscar o registrar la grabación y escribir la fila ocurre con un candado (flock) en
 *    ASTSPOOLDIR/tmp/ttsprompts.lock; el Piper falso comprueba que el candado está tomado mientras corre;
 *  - si otro proceso tiene el candado, el guardado espera a que lo suelte y después termina bien;
 *  - el segundo guardado que encuentra los archivos y la grabación ya hechos por el primero no ejecuta Piper ni
 *    agrega otra fila de recordings: reutiliza la grabación; si solo encuentra los archivos, registra una sola;
 *  - eliminar un mensaje también toma el candado.
 *
 * Uso: php tests/ttsprompts_save_concurrency_test.php   (termina con código 1 si hay algún FAIL; necesita pdo_sqlite)
 */
require __DIR__.'/lib/ttsprompts_fixture.php';
$repo = dirname(__DIR__);
$dir = ttsp_workdir();
$amp_conf = ttsp_amp_conf($dir);
$pdo = ttsp_database();
$active_modules = array('recordings' => array('type' => 'setup'), 'ttsprompts' => array('type' => 'setup'));
require $repo.'/recordings/functions.inc.php';
require $repo.'/ttsprompts/functions.inc.php';

$custom = "$dir/ast/sounds/custom";
$lock = "$dir/spool/tmp/ttsprompts.lock";
function nrows($table) { global $pdo; return (int)$pdo->query("SELECT COUNT(*) FROM $table")->fetchColumn(); }
function save($desc, $text)
{
	try {
		return ttsprompts_save('', $desc, 'piper', 'es_MX-claude-high', $text, 'app-blackhole,hangup,1');
	} catch (TtsPromptsError $e) {
		return $e;
	}
}
/* Otro proceso toma el candado durante $seconds segundos. */
function hold_lock($path, $seconds)
{
	global $dir;
	$code = '$f = fopen($argv[1], "c"); flock($f, LOCK_EX); touch($argv[2]); usleep((int)($argv[3] * 1000000)); flock($f, LOCK_UN);';
	@unlink("$dir/held");
	$p = proc_open(array(PHP_BINARY, '-r', $code, $path, "$dir/held", (string)$seconds), array(), $pipes);
	for ($i = 0; $i < 100 && !file_exists("$dir/held"); $i++) { usleep(20000); }
	return $p;
}

// el candado está tomado mientras Piper corre
putenv("TTSP_FAKE_LOCK=$lock");
$id1 = save('Uno', 'Primer mensaje.');
check('save works with the lock', is_int($id1), is_object($id1) ? $id1->getMessage() : '');
check('the lock is held while the engine runs', @file_get_contents("$dir/log/piper.lock.1") === 'held', (string)@file_get_contents("$dir/log/piper.lock.1"));
putenv('TTSP_FAKE_LOCK');
check('the lock file lives in the spool tmp directory', is_file($lock));
$f = fopen($lock, 'c');
check('the lock is released after saving', flock($f, LOCK_EX | LOCK_NB));
flock($f, LOCK_UN);
fclose($f);

// otro proceso tiene el candado: el guardado espera y luego termina
$p = hold_lock($lock, 1.5);
$start = microtime(true);
$id2 = save('Dos', 'Segundo mensaje.');
$waited = microtime(true) - $start;
proc_close($p);
check('a save waits while another process holds the lock', is_int($id2) && $waited >= 1.0, sprintf('%.2f s', $waited));

// el segundo guardado encuentra los archivos y la grabación del primero
$text = 'Mensaje que otro proceso ya guardó.';
$key = ttsprompts_cache_key(ttsprompts_prepare_text($text), 'piper', 'es_MX-claude-high', (new TtsPromptsPiperEngine(ttsprompts_settings()))->modelVersion('es_MX-claude-high'));
$base = ttsprompts_base_name($key);
file_put_contents("$custom/$base.wav", 'RIFF-made-by-the-first-save');
file_put_contents("$custom/$base.sln16", 'raw-made-by-the-first-save');
recordings_add('Otro proceso', "custom/$base", 'Synthesized voice message');
$rid = recordings_get_id("custom/$base");
$piper = ttsp_count($dir, 'piper');
$recs = nrows('recordings');
$id3 = save('Tres', $text);
check('the second save succeeds', is_int($id3), is_object($id3) ? $id3->getMessage() : '');
check('the second save does not run the engine again', ttsp_count($dir, 'piper') === $piper);
check('the second save adds no recording row', nrows('recordings') === $recs);
check('the second save reuses the recording', (int)ttsprompts_get($id3)['recording_id'] === (int)$rid);
check('one recording row per file', (int)$pdo->query("SELECT COUNT(*) FROM recordings WHERE filename = 'custom/$base'")->fetchColumn() === 1);

// solo los archivos existen (sin fila): se registra una sola grabación
$text = 'Archivos sin grabación.';
$key = ttsprompts_cache_key(ttsprompts_prepare_text($text), 'piper', 'es_MX-claude-high', (new TtsPromptsPiperEngine(ttsprompts_settings()))->modelVersion('es_MX-claude-high'));
$base = ttsprompts_base_name($key);
file_put_contents("$custom/$base.wav", 'RIFF');
file_put_contents("$custom/$base.sln16", 'raw');
$recs = nrows('recordings');
$id4 = save('Cuatro', $text);
$id5 = save('Cinco', $text);
check('files without a recording: one recording row is added', is_int($id4) && is_int($id5) && nrows('recordings') === $recs + 1
	&& (int)$pdo->query("SELECT COUNT(*) FROM recordings WHERE filename = 'custom/$base'")->fetchColumn() === 1);
check('files without a recording: the engine does not run', ttsp_count($dir, 'piper') === $piper);

// eliminar también espera el candado
$p = hold_lock($lock, 1.0);
$start = microtime(true);
ttsprompts_delete($id5);
$waited = microtime(true) - $start;
proc_close($p);
check('delete waits for the lock', $waited >= 0.6 && ttsprompts_get($id5) === null, sprintf('%.2f s', $waited));
finish();
