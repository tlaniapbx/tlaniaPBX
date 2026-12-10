<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Mensajes de voz sintetizada (ttsprompts), guardar = sintetizar una vez + convertir + registrar como grabación del
 * sistema (tts-piper S2, S3, S5, S8). Ejecuta las funciones reales de ttsprompts y de recordings contra SQLite en
 * memoria, con Piper y sox falsos (y con el sox real si está instalado):
 *  - al crear: Piper corre una vez, sox dos (.wav 8 kHz y .sln16 16 kHz con los argumentos de la investigación),
 *    quedan custom/ttsp-<16 hex>.wav y .sln16 (0664), una fila en recordings (filename sin extensión, nombre para
 *    mostrar = descripción en 50 caracteres, sin repetir) y una en ttsprompts;
 *  - caché: guardar otra vez el mismo texto (aunque cambien espacios o saltos de línea) no ejecuta Piper; otro
 *    mensaje con el mismo texto y voz comparte archivos y grabación;
 *  - cambiar el texto regenera, vuelve a apuntar la grabación propia o crea otra si la anterior es compartida, y
 *    borra los archivos huérfanos solo cuando ya nadie los usa;
 *  - eliminar quita la grabación solo si recordings_list_usage() ya no la reporta (otro módulo la usa: se queda);
 *  - ttsprompts_recordings_usage() hace que la página de grabaciones muestre el mensaje que la usa;
 *  - cada error (Piper ausente, salida distinta de cero, WAV vacío, sox ausente o con falla, incluso en el segundo
 *    formato, destino sin permiso de escritura, voz inexistente, texto vacío o largo, falla de la base de datos)
 *    no deja archivos, ni directorios temporales, ni filas nuevas, y al editar deja el mensaje como estaba.
 *
 * Uso: php tests/ttsprompts_save_test.php   (termina con código 1 si hay algún FAIL; necesita pdo_sqlite)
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
$dest = 'app-blackhole,hangup,1';
function files_in($d) { $f = array_values(array_diff(scandir($d), array('.', '..'))); sort($f); return $f; }
function nrows($table) { global $pdo; return (int)$pdo->query("SELECT COUNT(*) FROM $table")->fetchColumn(); }
function rec($id) { global $pdo; $st = $pdo->prepare('SELECT * FROM recordings WHERE id = ?'); $st->execute(array($id)); return $st->fetch(PDO::FETCH_ASSOC); }
function save_kind($id, $desc, $voice, $text, $dest = 'app-blackhole,hangup,1', $engine = 'piper')
{
	try {
		return ttsprompts_save($id, $desc, $engine, $voice, $text, $dest);
	} catch (TtsPromptsError $e) {
		return $e;
	}
}

// 1. crear
$id1 = save_kind('', 'Bienvenida', 'es_MX-claude-high', "Gracias por llamar a Tlania.\nEspere en la línea.");
check('create returns an id', is_int($id1) && $id1 > 0, is_object($id1) ? $id1->getMessage() : '');
$m1 = ttsprompts_get($id1);
$base1 = ttsprompts_base_name($m1['cache_key']);
check('Piper ran once, sox twice', ttsp_count($dir, 'piper') === 1 && ttsp_count($dir, 'sox') === 2);
check('both audio files are in sounds/custom', files_in($custom) === array("$base1.sln16", "$base1.wav"), implode(',', files_in($custom)));
check('audio files are group-writable (0664)', (fileperms("$custom/$base1.wav") & 0777) === 0664 && (fileperms("$custom/$base1.sln16") & 0777) === 0664);
check('no temporary directory is left', array_values(array_diff(files_in("$dir/spool/tmp"), array('ttsprompts.lock'))) === array());
$r1 = rec($m1['recording_id']);
check('a system recording row was created once', nrows('recordings') === 2 && $r1 && $r1['filename'] === "custom/$base1", json_encode($r1));
check('recording display name is the description', $r1['displayname'] === 'Bienvenida');
check('message row stores text, voice, engine, key, recording, destination', $m1['prompt_text'] === 'Gracias por llamar a Tlania. Espere en la línea.'
	&& $m1['voice'] === 'es_MX-claude-high' && $m1['engine'] === 'piper' && strlen($m1['cache_key']) === 64
	&& (int)$m1['recording_id'] === (int)$r1['id'] && $m1['post_dest'] === $dest);
$a1 = json_decode(file_get_contents("$dir/log/sox.argv.1"), true);
$a2 = json_decode(file_get_contents("$dir/log/sox.argv.2"), true);
check('sox .wav arguments: 8 kHz mono 16-bit signed, gain -n -3', is_array($a1) && array_slice($a1, 1) === array('-r', '8000', '-c', '1', '-b', '16', '-e', 'signed-integer', $a1[9], 'gain', '-n', '-3')
	&& substr($a1[9], -8) === '/out.wav', json_encode($a1));
check('sox .sln16 arguments: raw 16 kHz mono 16-bit signed little-endian, gain -n -3', is_array($a2) && array_slice($a2, 1) === array('-t', 'raw', '-r', '16000', '-c', '1', '-b', '16', '-e', 'signed-integer', '-L', $a2[12], 'gain', '-n', '-3')
	&& substr($a2[12], -10) === '/out.sln16', json_encode($a2));
check('sox converts the engine output, never the user text', $a1[0] === $a2[0] && substr($a1[0], -11) === '/engine.wav');
check('recordings page shows the message as a usage', count(recordings_list_usage($r1['id'])) === 1
	&& strpos(recordings_list_usage($r1['id'])[0]['url_query'], 'display=ttsprompts') !== false);

// 2. caché: mismo texto con otros espacios
$same = save_kind($id1, 'Bienvenida', 'es_MX-claude-high', "  Gracias por llamar a Tlania.   Espere\n en la línea. ");
check('saving the same text again keeps the id', $same === $id1, is_object($same) ? $same->getMessage() : '');
check('saving the same text again does not run Piper', ttsp_count($dir, 'piper') === 1 && ttsp_count($dir, 'sox') === 2);
check('saving the same text again keeps one recording', nrows('recordings') === 2 && (int)ttsprompts_get($id1)['recording_id'] === (int)$r1['id']);

// 3. otro mensaje con el mismo texto y voz comparte
$id2 = save_kind('', 'Bienvenida copia', 'es_MX-claude-high', 'Gracias por llamar a Tlania. Espere en la línea.');
$m2 = ttsprompts_get($id2);
check('second message with the same text does not run Piper', ttsp_count($dir, 'piper') === 1);
check('second message shares the recording', (int)$m2['recording_id'] === (int)$r1['id'] && nrows('recordings') === 2);
check('two messages are listed as usages of the shared recording', count(ttsprompts_recordings_usage($r1['id'])) === 2);

// 4. cambiar el texto del mensaje 1 (la grabación es compartida: se crea otra)
$e = save_kind($id1, 'Bienvenida', 'es_MX-claude-high', 'Horario: lunes a viernes.');
$m1 = ttsprompts_get($id1);
$base1b = ttsprompts_base_name($m1['cache_key']);
check('changing the text regenerates (Piper ran again)', $e === $id1 && ttsp_count($dir, 'piper') === 2);
check('the shared recording is kept for the other message', (int)$m1['recording_id'] !== (int)$r1['id'] && rec($r1['id'])['filename'] === "custom/$base1");
check('old files stay while another message uses them', files_in($custom) === array("$base1.sln16", "$base1.wav", "$base1b.sln16", "$base1b.wav") || files_in($custom) === array("$base1b.sln16", "$base1b.wav", "$base1.sln16", "$base1.wav"), implode(',', files_in($custom)));
$r1b = rec($m1['recording_id']);
check('the new recording gets a unique display name', $r1b['displayname'] === 'Bienvenida' || $r1b['displayname'] === 'Bienvenida (2)');

// 5. cambiar el texto del mensaje 2 (ahora dueño único de la grabación): se vuelve a apuntar y se borran los huérfanos
$e = save_kind($id2, 'Bienvenida copia', 'es_MX-claude-high', 'Gracias por su preferencia.');
$m2 = ttsprompts_get($id2);
$base2 = ttsprompts_base_name($m2['cache_key']);
check('own recording is repointed (same id)', $e === $id2 && (int)$m2['recording_id'] === (int)$r1['id'] && rec($r1['id'])['filename'] === "custom/$base2");
check('orphan files of the old text are removed', !file_exists("$custom/$base1.wav") && !file_exists("$custom/$base1.sln16")
	&& is_file("$custom/$base2.wav") && is_file("$custom/$base1b.wav"), implode(',', files_in($custom)));
check('no recording row was added for a repoint', nrows('recordings') === 3);

// 6. solo cambia la descripción: no se sintetiza, se actualiza el nombre para mostrar
$n = ttsp_count($dir, 'piper');
save_kind($id2, 'Despedida', 'es_MX-claude-high', 'Gracias por su preferencia.');
check('changing only the description does not run Piper', ttsp_count($dir, 'piper') === $n);
check('changing the description renames the own recording', rec($r1['id'])['displayname'] === 'Despedida');

// 7. nombre para mostrar: 50 caracteres y único
$long = str_repeat('Atención a clientes ', 4);
$id3 = save_kind('', $long, 'es_MX-ald-medium', 'Uno.');
$r3 = rec(ttsprompts_get($id3)['recording_id']);
check('display name is cut to 50 characters', mb_strlen($r3['displayname']) === 50, $r3['displayname']);
$id4 = save_kind('', 'Despedida', 'es_MX-ald-medium', 'Dos.');
$r4 = rec(ttsprompts_get($id4)['recording_id']);
check('display name does not repeat another recording', $r4['displayname'] === 'Despedida (2)', $r4['displayname']);
$id5 = save_kind('', $long, 'es_MX-ald-medium', 'Tres.');
$r5 = rec(ttsprompts_get($id5)['recording_id']);
check('a unique long display name still fits 50 characters', mb_strlen($r5['displayname']) <= 50 && substr($r5['displayname'], -4) === ' (2)', $r5['displayname']);

$idX = save_kind('', '<img src=x onerror=alert(1)>Menú', 'es_MX-ald-medium', 'Cuatro.');
check('description is stored without markup characters', ttsprompts_get($idX)['description'] === 'img src=x onerror=alert(1) Menú', ttsprompts_get($idX)['description']);
ttsprompts_delete($idX);

// 8. eliminar
$before = nrows('recordings');
ttsprompts_delete($id4);
check('deleting a message removes its unused recording', nrows('recordings') === $before - 1 && !rec($r4['id']));
check('deleting a message removes its unused files', !file_exists("$custom/".substr($r4['filename'], 7).'.wav'));
check('deleting a message removes its row', ttsprompts_get($id4) === null);
// otro módulo usa la grabación del mensaje 3: eliminar el mensaje conserva grabación y archivos
function fakeivr_recordings_usage($rid) { global $r3; return (int)$rid === (int)$r3['id'] ? array(array('url_query' => 'x', 'description' => 'IVR')) : array(); }
$active_modules['fakeivr'] = array();
ttsprompts_delete($id3);
check('a recording another module uses is kept on delete', (bool)rec($r3['id']) && is_file("$dir/ast/sounds/".$r3['filename'].'.wav'));
unset($active_modules['fakeivr']);

// 9. errores: nada a medias
function snapshot() { global $custom, $dir; return array(files_in($custom), files_in("$dir/spool/tmp"), nrows('recordings'), nrows('ttsprompts')); }
function expect_error($label, $kind, $id, $desc, $voice, $text, $dest = 'app-blackhole,hangup,1', $engine = 'piper')
{
	$before = snapshot();
	$row = $id ? ttsprompts_get($id) : null;
	$r = save_kind($id, $desc, $voice, $text, $dest, $engine);
	check("$label: error $kind", is_object($r) && $r->kind === $kind, is_object($r) ? $r->getMessage() : var_export($r, true));
	$after = snapshot();
	check("$label: no file, temporary directory or row left", $after === $before, json_encode(array($before, $after)));
	if ($id) {
		check("$label: the edited message is unchanged", ttsprompts_get($id) === $row);
	}
}
$idE = $id1;
$amp_conf['TTSPROMPTS_PIPER_BIN'] = "$dir/bin/nope";
expect_error('engine missing', 'engine_missing', '', 'E1', 'es_MX-claude-high', 'Texto nuevo uno.');
expect_error('engine missing (edit)', 'engine_missing', $idE, 'E1', 'es_MX-claude-high', 'Texto nuevo uno.');
$amp_conf['TTSPROMPTS_PIPER_BIN'] = "$dir/bin/piper";
putenv('TTSP_FAKE_MODE=fail');
expect_error('engine exits non-zero', 'engine_failed', '', 'E2', 'es_MX-claude-high', 'Texto nuevo dos.');
expect_error('engine exits non-zero (edit)', 'engine_failed', $idE, 'E2', 'es_MX-claude-high', 'Texto nuevo dos.');
putenv('TTSP_FAKE_MODE=empty');
expect_error('engine writes an empty file', 'engine_empty', '', 'E3', 'es_MX-claude-high', 'Texto nuevo tres.');
putenv('TTSP_FAKE_MODE');
putenv('TTSP_FAKE_SOX=fail');
expect_error('sox fails', 'sox_failed', '', 'E4', 'es_MX-claude-high', 'Texto nuevo cuatro.');
putenv('TTSP_FAKE_SOX=fail-sln16');
expect_error('sox fails on the second format', 'sox_failed', '', 'E5', 'es_MX-claude-high', 'Texto nuevo cinco.');
putenv('TTSP_FAKE_SOX');
$amp_conf['TTSPROMPTS_SOX_BIN'] = "$dir/bin/nosox";
expect_error('sox missing', 'sox_missing', '', 'E6', 'es_MX-claude-high', 'Texto nuevo seis.');
$amp_conf['TTSPROMPTS_SOX_BIN'] = "$dir/bin/sox";
expect_error('voice outside the voices directory', 'voice_missing', '', 'E7', '../../x', 'Texto nuevo siete.');
expect_error('absolute voice path', 'voice_missing', '', 'E7', "$dir/voices/es_MX-claude-high", 'Texto nuevo siete.');
expect_error('empty text', 'text_empty', '', 'E8', 'es_MX-claude-high', " \n ");
expect_error('text too long', 'text_too_long', '', 'E9', 'es_MX-claude-high', str_repeat('x', 2001));
expect_error('empty description', 'description_empty', '', '  ', 'es_MX-claude-high', 'Hola.');
expect_error('destination with a newline', 'dest_missing', '', 'E10', 'es_MX-claude-high', 'Hola.', "app-blackhole,hangup,1\n[evil]");
expect_error('no destination', 'dest_missing', '', 'E10', 'es_MX-claude-high', 'Hola.', '');
expect_error('unknown engine', 'engine_unknown', '', 'E11', 'es_MX-claude-high', 'Hola.', $dest, 'cloud');
$db->failOn = 'INSERT INTO ttsprompts';
expect_error('database failure after the audio was made', 'db_error', '', 'E12', 'es_MX-claude-high', 'Texto nuevo doce.');
$db->failOn = 'UPDATE ttsprompts';
expect_error('database failure while editing', 'db_error', $id2, 'Despedida', 'es_MX-claude-high', 'Texto nuevo trece.');
check('database failure while editing: the repointed recording is restored', rec($r1['id'])['filename'] === 'custom/'.ttsprompts_base_name(ttsprompts_get($id2)['cache_key']));
$db->failOn = null;
if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
	echo "SKIP: running as root, the not-writable destination case cannot be tested\n";
} else {
	chmod($custom, 0555);
	expect_error('destination not writable', 'dest_unwritable', '', 'E14', 'es_MX-claude-high', 'Texto nuevo catorce.');
	chmod($custom, 0755);
}
$amp_conf['ASTDATADIR'] = "$dir/nonexistent";
expect_error('destination directory missing', 'dest_unwritable', '', 'E15', 'es_MX-claude-high', 'Texto nuevo quince.');
$amp_conf['ASTDATADIR'] = "$dir/ast";

// 10. sox real (si está instalado): formatos que reproduce Asterisk
$realsox = is_executable('/usr/bin/sox') ? '/usr/bin/sox' : '';
if ($realsox === '') {
	echo "SKIP: sox not installed (real conversion)\n";
} else {
	$amp_conf['TTSPROMPTS_SOX_BIN'] = $realsox;
	$idR = save_kind('', 'Real', 'es_MX-claude-high', 'Prueba con sox real.');
	check('real sox: message created', is_int($idR), is_object($idR) ? $idR->getMessage() : '');
	if (is_int($idR)) {
		$b = ttsprompts_base_name(ttsprompts_get($idR)['cache_key']);
		$wav = file_get_contents("$custom/$b.wav");
		$fmt = unpack('vfmt/vch/Vrate/Vbyterate/valign/vbits', substr($wav, 20, 16));
		check('real sox: .wav is PCM 8000 Hz mono 16-bit', substr($wav, 0, 4) === 'RIFF' && $fmt['fmt'] === 1 && $fmt['ch'] === 1 && $fmt['rate'] === 8000 && $fmt['bits'] === 16, json_encode($fmt));
		$sz = filesize("$custom/$b.sln16");
		// el WAV falso dura 0.2 s: 3200 muestras de 2 bytes a 16 kHz
		check('real sox: .sln16 is raw 16 kHz 16-bit (0.2 s = 6400 bytes)', $sz % 2 === 0 && abs($sz - 6400) <= 64, (string)$sz);
	}
	$amp_conf['TTSPROMPTS_SOX_BIN'] = "$dir/bin/sox";
}
check('no temporary directory is left at the end', array_values(array_diff(files_in("$dir/spool/tmp"), array('ttsprompts.lock'))) === array());
finish();
