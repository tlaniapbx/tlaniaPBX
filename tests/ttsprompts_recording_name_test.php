<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Mensajes de voz sintetizada (ttsprompts), falla TTS-02 (tts-piper S2): el nombre para mostrar de la grabación del
 * sistema es la descripción del mensaje que la usa (el de id menor si la comparten varios), sin sufijo «(n)» cuando
 * ya no choca con otra grabación, y se mantiene así al compartir el audio, renombrar, cambiar el texto, eliminar y
 * volver a crear. Sigue sin repetir nombres y sin pasar de 50 caracteres. Funciones reales de ttsprompts y
 * recordings contra SQLite en memoria, con Piper y sox falsos.
 *
 * Uso: php tests/ttsprompts_recording_name_test.php   (termina con código 1 si hay algún FAIL; necesita pdo_sqlite)
 */
require __DIR__.'/lib/ttsprompts_fixture.php';
$repo = dirname(__DIR__);
$dir = ttsp_workdir();
$amp_conf = ttsp_amp_conf($dir);
$pdo = ttsp_database();
$active_modules = array('recordings' => array('type' => 'setup'), 'ttsprompts' => array('type' => 'setup'));
require $repo.'/recordings/functions.inc.php';
require $repo.'/ttsprompts/functions.inc.php';

$voice = 'es_MX-claude-high';
$textA = 'Gracias por llamar a Tlania.';
$textB = 'Nuestro horario es de nueve a seis.';
function save($id, $desc, $text)
{
	global $voice;
	try {
		return ttsprompts_save($id, $desc, 'piper', $voice, $text, 'app-blackhole,hangup,1');
	} catch (TtsPromptsError $e) {
		return $e;
	}
}
function rec_of($msgId)
{
	global $pdo;
	$m = ttsprompts_get($msgId);
	$st = $pdo->prepare('SELECT * FROM recordings WHERE id = ?');
	$st->execute(array((int)$m['recording_id']));
	return $st->fetch(PDO::FETCH_ASSOC);
}
function names()
{
	global $pdo;
	return $pdo->query("SELECT displayname FROM recordings WHERE filename LIKE 'custom/ttsp-%' ORDER BY id")->fetchAll(PDO::FETCH_COLUMN);
}
function no_duplicate_names()
{
	global $pdo;
	return (int)$pdo->query('SELECT COUNT(*) FROM (SELECT displayname FROM recordings GROUP BY displayname HAVING COUNT(*) > 1) d')->fetchColumn() === 0;
}

// secuencia de la VM: crear, cambiar el texto, compartir, volver al texto original, borrar el duplicado
$bienvenida = save('', 'Bienvenida QA', $textA);
check('create Bienvenida QA', is_int($bienvenida), is_object($bienvenida) ? $bienvenida->getMessage() : '');
check('its recording is named after it', rec_of($bienvenida)['displayname'] === 'Bienvenida QA');
save($bienvenida, 'Bienvenida QA', $textB);
$duplicado = save('', 'Duplicado QA', $textB);
check('Duplicado QA shares the recording', (int)rec_of($duplicado)['id'] === (int)rec_of($bienvenida)['id']);
check('a shared recording keeps the name of the oldest message', rec_of($duplicado)['displayname'] === 'Bienvenida QA');
save($bienvenida, 'Bienvenida QA', $textA);
check('Bienvenida QA gets its own recording again', (int)rec_of($duplicado)['id'] !== (int)rec_of($bienvenida)['id']);
check('the new recording has no (2) suffix', rec_of($bienvenida)['displayname'] === 'Bienvenida QA', rec_of($bienvenida)['displayname']);
check('the recording left to Duplicado QA takes its name', rec_of($duplicado)['displayname'] === 'Duplicado QA', rec_of($duplicado)['displayname']);
check('names stay unique', no_duplicate_names(), json_encode(names()));
ttsprompts_delete($duplicado);
check('after deleting Duplicado QA the remaining recording is Bienvenida QA', names() === array('Bienvenida QA'), json_encode(names()));

// renombrar uno de los que comparten
$otro = save('', 'Otro QA', $textA);
check('Otro QA shares Bienvenida QA recording', (int)rec_of($otro)['id'] === (int)rec_of($bienvenida)['id']);
save($bienvenida, 'Bienvenida renombrada', $textA);
check('renaming the oldest sharing message renames the recording', rec_of($otro)['displayname'] === 'Bienvenida renombrada', rec_of($otro)['displayname']);
ttsprompts_delete($bienvenida);
check('deleting the oldest gives the recording to the next one', rec_of($otro)['displayname'] === 'Otro QA', json_encode(names()));
save($otro, 'Otro QA cambiado', $textA);
check('renaming the only user renames its recording', rec_of($otro)['displayname'] === 'Otro QA cambiado');

// dos mensajes distintos con la misma descripción: el segundo lleva «(2)» y lo pierde cuando ya no choca
$x1 = save('', 'Mismo nombre', $textB);
$x2 = save('', 'Mismo nombre', 'Otro texto distinto.');
check('the same description on another audio gets a (2) suffix', rec_of($x1)['displayname'] === 'Mismo nombre' && rec_of($x2)['displayname'] === 'Mismo nombre (2)', json_encode(names()));
ttsprompts_delete($x1);
check('the suffix goes away when the name is free again', rec_of($x2)['displayname'] === 'Mismo nombre', json_encode(names()));
$x3 = save('', 'Mismo nombre', $textB);
check('recreating gets the suffix again, deterministically', rec_of($x3)['displayname'] === 'Mismo nombre (2)' && rec_of($x2)['displayname'] === 'Mismo nombre', json_encode(names()));

// otra grabación que no es de ttsprompts conserva su nombre; la del mensaje toma un sufijo
recordings_add('Ajena', 'custom/ajena', 'grabación del administrador');
$aj = save('', 'Ajena', 'Texto para la ajena.');
check('a foreign recording keeps its name', in_array('Ajena', $pdo->query("SELECT displayname FROM recordings WHERE filename = 'custom/ajena'")->fetchAll(PDO::FETCH_COLUMN), true));
check('the message recording takes a suffix next to a foreign one', rec_of($aj)['displayname'] === 'Ajena (2)', rec_of($aj)['displayname']);

// 50 caracteres como máximo, también con sufijo
$long = str_repeat('Descripción muy larga ', 4);
$l1 = save('', $long, 'Largo uno.');
$l2 = save('', $long, 'Largo dos.');
$n1 = rec_of($l1)['displayname'];
$n2 = rec_of($l2)['displayname'];
check('long names are cut to 50 characters', mb_strlen($n1, 'UTF-8') === 50 && mb_strlen($n2, 'UTF-8') <= 50 && substr($n2, -4) === ' (2)', "$n1 | $n2");
ttsprompts_delete($l1);
check('the long name loses its suffix when free', rec_of($l2)['displayname'] === $n1, rec_of($l2)['displayname']);
check('names stay unique at the end', no_duplicate_names(), json_encode(names()));

finish();
