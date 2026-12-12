<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Comando tlania-tts (ttsprompts/cli/tlania-tts, release-beta2 S8), la interfaz estable de texto a voz para otros
 * paquetes, ejecutado como programa con un amportal.conf de prueba y el Piper y el sox falsos de ttsprompts:
 *  - --help sale con 0 y explica las opciones; una opción desconocida, dos modos o una frecuencia inválida salen con 2;
 *  - --check imprime los motores listos (piper) y sale con 0; sin motores sale con 1;
 *  - --sound announcement (texto por la entrada estándar) imprime custom/ttsp-<16 hex> y deja el audio en
 *    ASTDATADIR/sounds/custom;
 *  - --text-file y --out con --rate 16000 escriben el WAV e imprimen el motor usado;
 *  - texto vacío sale con 2; ningún motor que dé audio sale con 1 y lo explica en la salida de error;
 *  - con una clave de ElevenLabs que no funciona (servidor inalcanzable) cae a Piper, y la clave nunca aparece en la
 *    salida estándar ni en la de error;
 *  - el programa es ejecutable y empieza con #!/usr/bin/php.
 *
 * Uso: php tests/ttsprompts_tts_command_test.php   (termina con código 1 si hay algún FAIL)
 */
require __DIR__.'/lib/ttsprompts_fixture.php';
$repo = dirname(__DIR__);
$dir = ttsp_workdir();
$cmd = "$repo/ttsprompts/cli/tlania-tts";

function write_conf($file, array $conf)
{
	$s = '';
	foreach ($conf as $k => $v) {
		$s .= "$k=$v\n";
	}
	file_put_contents($file, $s);
}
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
$conf = "$dir/amportal.conf";
write_conf($conf, ttsp_amp_conf($dir, array('TTSPROMPTS_FLITE_BIN' => "$dir/bin/flite", 'AMPDBENGINE' => 'mysqli')));
$c = array('--conf', $conf);

check('the command is executable with a php shebang', is_executable($cmd) && strpos(file_get_contents($cmd), "#!/usr/bin/php\n<?php\n") === 0);
$r = tts(array('--help'));
check('--help exits 0 and shows the options', $r[0] === 0 && strpos($r[1], '--out WAV') !== false && strpos($r[1], '--sound') !== false && strpos($r[1], '--check') !== false, $r[1]);
foreach (array(array('--bogus'), array('--check', '--sound', 'x'), array('--out', "$dir/a.wav", '--rate', 'abc'), array('--out', "$dir/a.wav", '--rate', '100'),
	array('--sound', '../x'), array()) as $bad) {
	$r = tts(array_merge($bad, $c), 'hola');
	check('bad usage exits 2: '.implode(' ', $bad), $r[0] === 2 && strpos($r[2], 'Uso: tlania-tts') !== false, json_encode($r));
}

$r = tts(array_merge(array('--check'), $c));
check('--check lists piper and exits 0', $r[0] === 0 && $r[1] === "piper\n", json_encode($r));

$r = tts(array_merge(array('--sound', 'announcement'), $c), 'Gracias por llamar.');
$sound = trim($r[1]);
check('--sound prints custom/ttsp-<16 hex>', $r[0] === 0 && preg_match('/^custom\/ttsp-[0-9a-f]{16}$/', $sound) === 1, json_encode($r));
check('--sound leaves the .wav and .sln16 in ASTDATADIR/sounds/custom', is_file("$dir/ast/sounds/$sound.wav") && is_file("$dir/ast/sounds/$sound.sln16"));
check('--sound read the text from stdin', @file_get_contents("$dir/log/piper.stdin.1") === "Gracias por llamar.\n");

file_put_contents("$dir/text.txt", "Recordatorio de su cita.");
$r = tts(array_merge(array('--text-file', "$dir/text.txt", '--out', "$dir/cita.wav", '--rate', '16000'), $c));
$n = ttsp_count($dir, 'sox');
$sargv = json_decode((string)@file_get_contents("$dir/log/sox.argv.$n"), true);
check('--out prints the engine and writes the WAV', $r[0] === 0 && $r[1] === "piper\n" && is_file("$dir/cita.wav") && filesize("$dir/cita.wav") > 44, json_encode($r));
check('--out converts at --rate', is_array($sargv) && $sargv[1] === '-r' && $sargv[2] === '16000', json_encode($sargv));
check('--text-file read the text', @file_get_contents("$dir/log/piper.stdin.".ttsp_count($dir, 'piper')) === "Recordatorio de su cita.\n");

$r = tts(array_merge(array('--out', "$dir/vacio.wav"), $c), "  \n");
check('empty text exits 2 and writes nothing', $r[0] === 2 && !file_exists("$dir/vacio.wav") && strpos($r[2], 'text_empty') !== false, json_encode($r));

// ElevenLabs con clave pero sin voz (sin base de datos no hay voz guardada): no se usa, va a Piper sin pedir nada
$secret = 'sk_'.bin2hex(random_bytes(20));
file_put_contents("$dir/etc/ttsprompts_elevenlabs.key", $secret);
chmod("$dir/etc/ttsprompts_elevenlabs.key", 0640);
write_conf($conf, ttsp_amp_conf($dir, array('TTSPROMPTS_FLITE_BIN' => "$dir/bin/flite", 'TTSPROMPTS_ELEVENLABS_URL' => 'https://127.0.0.1:9', 'TTSPROMPTS_TIMEOUT' => '5')));
$r = tts(array_merge(array('--check'), $c));
check('with a key but no voice, --check lists only piper', $r[0] === 0 && $r[1] === "piper\n", json_encode($r));
$runs = ttsp_count($dir, 'piper');
$r = tts(array_merge(array('--sound', 'announcement'), $c), 'Llave que no funciona.');
check('without a voice, Piper gives the sound', $r[0] === 0 && preg_match('/^custom\/ttsp-[0-9a-f]{16}$/', trim($r[1])) === 1 && ttsp_count($dir, 'piper') === $runs + 1, json_encode($r));
check('without a voice, ElevenLabs is not tried', strpos($r[2], 'elevenlabs') === false, $r[2]);
check('the key never appears in the output', strpos($r[1].$r[2], $secret) === false && strpos($r[1].$r[2], substr($secret, 3, 12)) === false);
unlink("$dir/etc/ttsprompts_elevenlabs.key");

// ningún motor
write_conf($conf, ttsp_amp_conf($dir, array('TTSPROMPTS_PIPER_BIN' => "$dir/bin/missing", 'TTSPROMPTS_FLITE_BIN' => "$dir/bin/flite")));
$r = tts(array_merge(array('--check'), $c));
check('no engine: --check exits 1 and prints nothing', $r[0] === 1 && $r[1] === '', json_encode($r));
$r = tts(array_merge(array('--out', "$dir/nada.wav"), $c), 'Hola.');
check('no engine: exits 1, writes nothing and says so', $r[0] === 1 && !file_exists("$dir/nada.wav") && strpos($r[2], 'ningún motor dio audio') !== false, json_encode($r));
finish();
