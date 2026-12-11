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
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Módulo «Mensajes de voz sintetizada» (ttsprompts): el administrador escribe un texto, el módulo lo sintetiza
 * una sola vez al guardar (motor local Piper u, opcionalmente, ElevenLabs en la nube), lo registra como grabación
 * del sistema con las funciones del módulo recordings y el plan de marcado solo reproduce esa grabación con
 * Playback(). No hay AGI ni síntesis durante la llamada; ElevenLabs solo usa la red al guardar.
 *
 * La tabla ttsprompts guarda solo lo que recordings no guarda: descripción, motor, voz, texto, llave de caché,
 * id de la grabación y destino.
 */
if (!defined('TLANIAPBX_IS_AUTH')) { die('No direct script access allowed'); }

require_once __DIR__.'/lib/engine.php';
require_once __DIR__.'/lib/audio.php';
require_once __DIR__.'/lib/PiperEngine.php';
require_once __DIR__.'/lib/http.php';
require_once __DIR__.'/lib/ElevenLabsEngine.php';
require_once __DIR__.'/lib/legacy.php';

if (!TtsPromptsEngines::has('piper')) {
	TtsPromptsEngines::register('piper', function (array $settings) {
		return new TtsPromptsPiperEngine($settings);
	});
}
if (!TtsPromptsEngines::has('elevenlabs')) {
	TtsPromptsEngines::register('elevenlabs', function (array $settings) {
		return new TtsPromptsElevenLabsEngine($settings + ttsprompts_config_all());
	});
}

/* ---------------------------------------------------------------- base de datos */

function ttsprompts_db_check($result)
{
	if (DB::IsError($result)) {
		throw new TtsPromptsError('db_error', $result->getMessage());
	}
	return $result;
}

function ttsprompts_list()
{
	global $db;
	$rows = ttsprompts_db_check($db->getAll('SELECT id, description, engine, voice, prompt_text, cache_key, recording_id, post_dest FROM ttsprompts ORDER BY description, id', array(), DB_FETCHMODE_ASSOC));
	return is_array($rows) ? $rows : array();
}

function ttsprompts_get($id)
{
	global $db;
	if (!ctype_digit((string)$id)) {
		return null;
	}
	$row = ttsprompts_db_check($db->getRow('SELECT id, description, engine, voice, prompt_text, cache_key, recording_id, post_dest FROM ttsprompts WHERE id = ?', array((int)$id), DB_FETCHMODE_ASSOC));
	return is_array($row) && $row ? $row : null;
}

/* Otros mensajes (distintos de $exceptId) que usan la grabación $rid. */
function ttsprompts_others_using_recording($rid, $exceptId)
{
	global $db;
	return (int)ttsprompts_db_check($db->getOne('SELECT COUNT(*) FROM ttsprompts WHERE recording_id = ? AND id <> ?', array((int)$rid, (int)$exceptId)));
}

/* ¿Algún mensaje usa todavía el nombre base $base? */
function ttsprompts_base_in_use($base)
{
	foreach (ttsprompts_list() as $row) {
		if (ttsprompts_base_name($row['cache_key']) === $base) {
			return true;
		}
	}
	return false;
}

/* ---------------------------------------------------------------- ajustes del motor en la nube */

/* Ajustes que el administrador cambia en la página (tabla ttsprompts_config): voz y modelo predeterminados de
   ElevenLabs. La clave de API no se guarda aquí sino en su archivo (ttsprompts_cloud_key_write). Si la tabla aún
   no existe se usan los valores predeterminados. */
function ttsprompts_config_all()
{
	global $db;
	$config = array('elevenlabs_voice' => TTSPROMPTS_ELEVENLABS_VOICE, 'elevenlabs_model' => TTSPROMPTS_ELEVENLABS_MODEL);
	if (!is_object($db)) {
		return $config;
	}
	$rows = $db->getAll('SELECT keyword, value FROM ttsprompts_config', array(), DB_FETCHMODE_ASSOC);
	if (!is_array($rows)) {
		return $config;
	}
	foreach ($rows as $row) {
		if (array_key_exists($row['keyword'], $config) && (string)$row['value'] !== '') {
			$config[$row['keyword']] = (string)$row['value'];
		}
	}
	return $config;
}

function ttsprompts_config_set($keyword, $value)
{
	global $db;
	ttsprompts_db_check($db->query('DELETE FROM ttsprompts_config WHERE keyword = ?', array((string)$keyword)));
	ttsprompts_db_check($db->query('INSERT INTO ttsprompts_config (keyword, value) VALUES (?, ?)', array((string)$keyword, (string)$value)));
}

/* Guarda los ajustes de ElevenLabs. Valida todo antes de escribir; una clave vacía conserva la guardada y
   $deleteKey la elimina. */
function ttsprompts_cloud_save_settings(#[\SensitiveParameter] $key, $deleteKey, $voice, $model)
{
	$voice = trim((string)$voice);
	$model = trim((string)$model);
	$key = trim((string)$key);
	if (!ttsprompts_cloud_valid_voice($voice)) {
		throw new TtsPromptsError('cloud_voice_invalid');
	}
	if (!ttsprompts_cloud_valid_model($model)) {
		throw new TtsPromptsError('cloud_model_invalid');
	}
	if (!$deleteKey && $key !== '' && !ttsprompts_cloud_valid_key($key)) {
		throw new TtsPromptsError('cloud_key_invalid');
	}
	$keyfile = ttsprompts_settings()['elevenlabs_keyfile'];
	if ($deleteKey) {
		ttsprompts_cloud_key_delete($keyfile);
	} elseif ($key !== '') {
		ttsprompts_cloud_key_write($keyfile, $key);
	}
	ttsprompts_config_set('elevenlabs_voice', $voice);
	ttsprompts_config_set('elevenlabs_model', $model);
	TtsPromptsElevenLabsEngine::clearCache();
}

/* ---------------------------------------------------------------- validación */

/* Destino tal como lo arma drawselects(): «contexto,extensión,prioridad», sin caracteres que permitan
   inyectar directivas en extensions_additional.conf. */
function ttsprompts_valid_dest($dest)
{
	$dest = (string)$dest;
	return $dest !== '' && preg_match('/[;\[\]\r\n\s]/', $dest) !== 1 && substr_count($dest, ',') === 2;
}

/* Descripción sin caracteres de control ni «<» «>»: el marco imprime las descripciones de destinos en varios
   lugares sin escaparlas (drawselects, uso de destinos), así que no se guarda marcado. */
function ttsprompts_clean_description($description)
{
	$description = trim(preg_replace('/[\x00-\x1F\x7F<>]+/', ' ', (string)$description));
	return function_exists('mb_substr') ? mb_substr($description, 0, 100, 'UTF-8') : substr($description, 0, 100);
}

/* Nombre para mostrar de la grabación: la descripción en 50 caracteres (displayname es VARCHAR(50)) y sin
   repetir el de otra grabación. */
function ttsprompts_display_name($description, $exceptRid)
{
	global $db;
	$base = ttsprompts_display_base($description);
	$name = $base;
	for ($i = 2; $i < 1000; $i++) {
		$taken = ttsprompts_db_check($db->getOne('SELECT COUNT(*) FROM recordings WHERE displayname = ? AND id <> ?', array($name, (int)$exceptRid)));
		if (!(int)$taken) {
			return $name;
		}
		$suffix = ' ('.$i.')';
		$name = ttsprompts_cut($base, 50 - strlen($suffix)).$suffix;
	}
	return $name;
}

/*
 * Vuelve a nombrar las grabaciones de los mensajes para que cada una lleve la descripción del mensaje de id menor
 * que la usa, sin sufijo «(n)» cuando ese nombre está libre. Revisa las grabaciones $rids (las que acaban de
 * cambiar de dueño) y las que llevan un sufijo que pudo quedar de más. Las grabaciones que no son de un mensaje
 * nunca se renombran. Es solo cosmético: si la base de datos falla aquí, el mensaje ya quedó guardado y el nombre
 * se corrige en el siguiente guardado.
 */
function ttsprompts_sync_recording_names(array $rids)
{
	global $db;
	if (!function_exists('recordings_get') || !function_exists('recordings_update')) {
		return;
	}
	try {
		$rows = ttsprompts_db_check($db->getAll('SELECT recording_id, description FROM ttsprompts WHERE recording_id > 0 ORDER BY id', array(), DB_FETCHMODE_ASSOC));
		$wanted = array();   // id de la grabación => descripción del mensaje de id menor, en ese orden
		foreach (is_array($rows) ? $rows : array() as $row) {
			if (!isset($wanted[(int)$row['recording_id']])) {
				$wanted[(int)$row['recording_id']] = (string)$row['description'];
			}
		}
		$rids = array_map('intval', $rids);
		$current = array();
		foreach ($wanted as $rid => $description) {
			$rec = recordings_get($rid);
			if (!$rec) {
				continue;
			}
			$base = ttsprompts_display_base($description);
			// «<inicio de la descripción> (n)»: sufijo puesto por un choque que quizá ya no existe
			$suffixed = preg_match('/^(.+) \(\d+\)$/su', (string)$rec['displayname'], $m) === 1 && strpos($base, $m[1]) === 0;
			if (in_array($rid, $rids, true) || ($rec['displayname'] !== $base && $suffixed)) {
				$current[$rid] = $rec;
			}
		}
		// primero cada grabación toma su nombre sin sufijo si está libre (otra puede liberarlo en la misma
		// vuelta), después las que siguen chocando toman el primer sufijo libre
		for ($pass = 0, $changed = true; $changed && $pass <= count($current); $pass++) {
			$changed = false;
			foreach ($current as $rid => $rec) {
				$base = ttsprompts_display_base($wanted[$rid]);
				if ($rec['displayname'] !== $base && ttsprompts_display_name($wanted[$rid], $rid) === $base) {
					$current[$rid] = ttsprompts_rename_recording($rec, $base);
					$changed = true;
				}
			}
		}
		foreach ($current as $rid => $rec) {
			$name = ttsprompts_display_name($wanted[$rid], $rid);
			if ($rec['displayname'] !== $name) {
				ttsprompts_rename_recording($rec, $name);
			}
		}
	} catch (TtsPromptsError $e) {
		// cosmético: el mensaje ya está guardado
	}
}

function ttsprompts_cut($s, $n)
{
	return function_exists('mb_substr') ? mb_substr($s, 0, $n, 'UTF-8') : substr($s, 0, $n);
}

/* Nombre sin sufijo que corresponde a una descripción: sus primeros 50 caracteres. */
function ttsprompts_display_base($description)
{
	return ttsprompts_cut((string)$description, 50);
}

/* Cambia solo el nombre para mostrar de una grabación; conserva descripción, archivos y código de función. */
function ttsprompts_rename_recording(array $rec, $name)
{
	$files = array();
	foreach (explode('&', (string)$rec['filename']) as $i => $f) {
		$files['sysrec'.$i] = $f;
	}
	recordings_update((int)$rec['id'], $name, (string)$rec['description'], $files, (int)$rec['fcode'], (string)$rec['fcode_pass']);
	$rec['displayname'] = $name;
	return $rec;
}

/* ---------------------------------------------------------------- guardar y eliminar */

/*
 * Crea ($id vacío) o edita un mensaje. Devuelve el id. Ante cualquier falla lanza TtsPromptsError y no deja
 * archivos nuevos, grabaciones nuevas ni filas: primero se genera el audio (o se reutiliza si la llave ya
 * existe), después se registra la grabación y al final se escribe la fila. Al editar, los archivos y la
 * grabación anteriores se quitan solo si ya nadie los usa.
 *
 * $legacyId (solo al crear) es el tts_id del mensaje del módulo anterior del que viene esta importación: se guarda
 * en legacy_tts_id en la misma inserción y, si ya hay un mensaje importado de ese origen, falla con
 * already_imported antes de generar audio.
 */
function ttsprompts_save($id, $description, $engineId, $voice, $text, $post_dest, $legacyId = null)
{
	$description = ttsprompts_clean_description($description);
	if ($description === '') {
		throw new TtsPromptsError('description_empty');
	}
	$text = ttsprompts_prepare_text($text);
	if (!ttsprompts_valid_dest($post_dest)) {
		throw new TtsPromptsError('dest_missing');
	}
	$old = null;
	if ((string)$id !== '' && $id !== null && $id !== false) {
		$old = ttsprompts_get($id);
		if (!$old) {
			throw new TtsPromptsError('not_found', (string)$id);
		}
	}
	if (!function_exists('recordings_add') || !function_exists('recordings_get_id') || !function_exists('recordings_update')) {
		throw new TtsPromptsError('recordings_unavailable');
	}
	$settings = ttsprompts_settings();
	$engine = TtsPromptsEngines::get((string)$engineId, $settings);
	if (!is_string($voice)) {
		throw new TtsPromptsError('voice_missing');
	}
	$engine->checkVoice($voice);
	$key = ttsprompts_cache_key($text, $engine->id(), $voice, $engine->modelVersion($voice));

	$lock = ttsprompts_lock($settings);
	try {
		$id = ttsprompts_save_locked($old, $description, $engine, $voice, $text, $post_dest, $key, $settings, $old ? null : $legacyId);
	} finally {
		ttsprompts_unlock($lock);
	}
	return $id;
}

/* Parte de ttsprompts_save() que corre con el candado del módulo: genera o reutiliza el audio, busca la grabación
   de ese archivo antes de registrar otra y escribe la fila. */
function ttsprompts_save_locked($old, $description, TtsPromptsEngine $engine, $voice, $text, $post_dest, $key, $settings, $legacyId = null)
{
	global $db;
	if ($old) {
		// otra sesión pudo editar o eliminar el mensaje mientras se esperaba el candado
		$old = ttsprompts_get($old['id']);
		if (!$old) {
			throw new TtsPromptsError('not_found');
		}
	}
	if ($legacyId !== null && (int)ttsprompts_db_check($db->getOne('SELECT COUNT(*) FROM ttsprompts WHERE legacy_tts_id = ?', array((int)$legacyId)))) {
		// otra sesión ya lo importó mientras se esperaba el candado
		throw new TtsPromptsError('already_imported', (string)$legacyId);
	}
	$base = ttsprompts_base_name($key);
	$file = 'custom/'.$base;
	$placed = ttsprompts_render_audio($engine, $text, $voice, $base, $settings);

	$recDescription = sprintf(__("Synthesized voice message (%s, %s)"), $engine->label(), $voice);
	$createdRid = 0;
	$repointed = null;
	$rid = 0;
	try {
		$existing = recordings_get_id($file);
		$oldRid = $old ? (int)$old['recording_id'] : 0;
		$oldRec = $oldRid ? recordings_get($oldRid) : null;
		$ownsOld = $oldRec && !ttsprompts_others_using_recording($oldRid, (int)$old['id']);
		if ($existing !== null && (!$ownsOld || (int)$existing !== $oldRid)) {
			// otro mensaje (u otra grabación) ya tiene este audio: se comparte
			$rid = (int)$existing;
		} elseif ($ownsOld) {
			// la grabación es solo de este mensaje: se apunta al audio nuevo y conserva su id
			$rid = $oldRid;
			$display = ttsprompts_display_name($description, $rid);
			if ($oldRec['filename'] !== $file || $oldRec['displayname'] !== $display) {
				$repointed = $oldRec;
				recordings_update($rid, $display, $recDescription, array('sysrec0' => $file), 0, '');
			}
		} else {
			recordings_add(ttsprompts_display_name($description, 0), $file, $recDescription);
			$new = recordings_get_id($file);
			if ($new === null) {
				throw new TtsPromptsError('recordings_failed', $file);
			}
			$rid = $createdRid = (int)$new;
		}

		$params = array($description, $engine->id(), $voice, $text, $key, $rid, (string)$post_dest);
		if ($old) {
			$params[] = (int)$old['id'];
			ttsprompts_db_check($db->query('UPDATE ttsprompts SET description = ?, engine = ?, voice = ?, prompt_text = ?, cache_key = ?, recording_id = ?, post_dest = ? WHERE id = ?', $params));
			$id = (int)$old['id'];
		} else {
			if ($legacyId !== null) {
				$params[] = (int)$legacyId;
				ttsprompts_db_check($db->query('INSERT INTO ttsprompts (description, engine, voice, prompt_text, cache_key, recording_id, post_dest, legacy_tts_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', $params));
			} else {
				ttsprompts_db_check($db->query('INSERT INTO ttsprompts (description, engine, voice, prompt_text, cache_key, recording_id, post_dest) VALUES (?, ?, ?, ?, ?, ?, ?)', $params));
			}
			$id = (int)$db->insert_id();
			if ($id <= 0) {
				$id = (int)ttsprompts_db_check($db->getOne('SELECT MAX(id) FROM ttsprompts WHERE cache_key = ?', array($key)));
			}
		}
	} catch (Throwable $e) {
		if ($createdRid) {
			recordings_del($createdRid);
		}
		if ($repointed) {
			recordings_update((int)$repointed['id'], $repointed['displayname'], (string)$repointed['description'], array('sysrec0' => $repointed['filename']), 0, '');
		}
		foreach ($placed as $path) {
			@unlink($path);
		}
		throw $e;
	}

	if ($old) {
		ttsprompts_release((int)$old['recording_id'], ttsprompts_base_name($old['cache_key']), $rid, $base, $settings);
	}
	ttsprompts_sync_recording_names($old ? array((int)$old['recording_id'], $rid) : array($rid));
	return $id;
}

/* Quita la grabación $oldRid si ya nadie la usa y los archivos de $oldBase si ninguna grabación ni mensaje
   los usa. */
function ttsprompts_release($oldRid, $oldBase, $keepRid, $keepBase, $settings)
{
	if ($oldRid && $oldRid !== $keepRid && function_exists('recordings_list_usage') && recordings_get($oldRid)) {
		if (!recordings_list_usage($oldRid)) {
			recordings_del($oldRid);
		}
	}
	if ($oldBase !== $keepBase && ttsprompts_valid_base($oldBase)
		&& recordings_get_id('custom/'.$oldBase) === null && !ttsprompts_base_in_use($oldBase)) {
		ttsprompts_remove_audio($oldBase, $settings);
	}
}

function ttsprompts_delete($id)
{
	global $db;
	$row = ttsprompts_get($id);
	if (!$row) {
		return false;
	}
	$settings = ttsprompts_settings();
	$lock = ttsprompts_lock($settings);
	try {
		ttsprompts_db_check($db->query('DELETE FROM ttsprompts WHERE id = ?', array((int)$row['id'])));
		ttsprompts_release((int)$row['recording_id'], ttsprompts_base_name($row['cache_key']), 0, '', $settings);
		ttsprompts_sync_recording_names(array((int)$row['recording_id']));
	} finally {
		ttsprompts_unlock($lock);
	}
	return true;
}

/* ---------------------------------------------------------------- destinos y grabaciones */

function ttsprompts_destinations()
{
	$extens = array();
	foreach (ttsprompts_list() as $row) {
		$extens[] = array('destination' => 'app-ttsprompts,'.(int)$row['id'].',1', 'description' => $row['description']);
	}
	return $extens;
}

function ttsprompts_getdest($id)
{
	return array('app-ttsprompts,'.(int)$id.',1');
}

function ttsprompts_getdestinfo($dest)
{
	global $active_modules;
	if (strpos(trim((string)$dest), 'app-ttsprompts,') !== 0) {
		return false;
	}
	$parts = explode(',', trim((string)$dest));
	$row = isset($parts[1]) ? ttsprompts_get($parts[1]) : null;
	if (!$row) {
		return array();
	}
	$type = isset($active_modules['ttsprompts']['type']) ? $active_modules['ttsprompts']['type'] : 'setup';
	return array(
		'description' => sprintf(__("Synthesized voice message: %s"), $row['description']),
		'edit_url' => 'config.php?display=ttsprompts&type='.urlencode($type).'&extdisplay='.urlencode($row['id']),
	);
}

function ttsprompts_check_destinations($dest = true)
{
	global $active_modules, $db;
	$destlist = array();
	if (is_array($dest) && empty($dest)) {
		return $destlist;
	}
	if ($dest === true) {
		$rows = ttsprompts_db_check($db->getAll('SELECT id, description, post_dest FROM ttsprompts', array(), DB_FETCHMODE_ASSOC));
	} else {
		$dest = array_values((array)$dest);
		$marks = implode(',', array_fill(0, count($dest), '?'));
		$rows = ttsprompts_db_check($db->getAll("SELECT id, description, post_dest FROM ttsprompts WHERE post_dest IN ($marks)", $dest, DB_FETCHMODE_ASSOC));
	}
	$type = isset($active_modules['ttsprompts']['type']) ? $active_modules['ttsprompts']['type'] : 'setup';
	foreach ($rows as $row) {
		$destlist[] = array(
			'dest' => $row['post_dest'],
			'description' => sprintf(__("Synthesized voice message: %s"), $row['description']),
			'edit_url' => 'config.php?display=ttsprompts&type='.urlencode($type).'&extdisplay='.urlencode($row['id']),
		);
	}
	return $destlist;
}

function ttsprompts_change_destination($old_dest, $new_dest)
{
	global $db;
	ttsprompts_db_check($db->query('UPDATE ttsprompts SET post_dest = ? WHERE post_dest = ?', array((string)$new_dest, (string)$old_dest)));
}

function ttsprompts_recordings_usage($recording_id)
{
	global $active_modules, $db;
	$rows = ttsprompts_db_check($db->getAll('SELECT id, description FROM ttsprompts WHERE recording_id = ?', array((int)$recording_id), DB_FETCHMODE_ASSOC));
	$type = isset($active_modules['ttsprompts']['type']) ? $active_modules['ttsprompts']['type'] : 'setup';
	$usage = array();
	foreach ($rows as $row) {
		$usage[] = array(
			'url_query' => 'config.php?display=ttsprompts&type='.urlencode($type).'&extdisplay='.urlencode($row['id']),
			'description' => sprintf(__("Synthesized voice message: %s"), htmlspecialchars($row['description'], ENT_QUOTES, 'UTF-8')),
		);
	}
	return $usage;
}

/* ---------------------------------------------------------------- plan de marcado */

/* Contexto app-ttsprompts: una extensión por mensaje con Answer (no hace nada si el canal ya contestó),
   Playback(custom/<base>) sin extensión y Goto al destino. Sin AGI ni síntesis durante la llamada. */
function ttsprompts_get_config($engine)
{
	global $ext;
	if ($engine !== 'asterisk') {
		return;
	}
	foreach (ttsprompts_list() as $row) {
		$file = function_exists('recordings_get_file') ? recordings_get_file($row['recording_id']) : '';
		if (preg_match('/^custom\/ttsp-[0-9a-f]{16}$/', (string)$file) !== 1) {
			continue;
		}
		$id = (int)$row['id'];
		$ext->add('app-ttsprompts', $id, '', new ext_answer(''));
		$ext->add('app-ttsprompts', $id, '', new ext_playback($file));
		if (ttsprompts_valid_dest($row['post_dest'])) {
			$ext->add('app-ttsprompts', $id, '', new ext_goto($row['post_dest']));
		} else {
			$ext->add('app-ttsprompts', $id, '', new ext_hangup(''));
		}
	}
}

/* ---------------------------------------------------------------- mensajes de error */

/* Mensaje en español (vía i18n) para cada clave de TtsPromptsError. */
function ttsprompts_error_message(TtsPromptsError $e)
{
	switch ($e->kind) {
		case 'engine_missing':
			return __("The speech engine program is not installed or is not executable.");
		case 'engine_unknown':
			return __("The selected speech engine does not exist.");
		case 'voice_missing':
			return __("The selected voice is not installed.");
		case 'text_empty':
			return __("Please write the text of the message.");
		case 'text_too_long':
			return sprintf(__("The text is too long: the maximum is %s characters."), $e->detail);
		case 'engine_failed':
			return sprintf(__("The speech engine failed (exit code %s)."), (string)$e->exitCode);
		case 'engine_timeout':
			return __("The speech engine took too long and was stopped.");
		case 'engine_empty':
			return __("The speech engine did not produce any audio.");
		case 'sox_missing':
			return __("The sox audio converter is not installed.");
		case 'sox_failed':
			return sprintf(__("The audio conversion with sox failed (exit code %s)."), (string)$e->exitCode);
		case 'dest_unwritable':
			return __("The audio file could not be written to the system recordings directory.");
		case 'tmp_unwritable':
			return __("A temporary directory for the audio could not be created.");
		case 'description_empty':
			return __("Please write a description.");
		case 'dest_missing':
			return __("Please choose a valid destination after playback.");
		case 'not_found':
			return __("The message does not exist.");
		case 'cloud_no_key':
			return __("No ElevenLabs API key is saved. Save one in the ElevenLabs settings.");
		case 'cloud_no_curl':
			return __("The PHP curl extension is not installed.");
		case 'cloud_bad_url':
			return __("The ElevenLabs address (TTSPROMPTS_ELEVENLABS_URL) must start with https://.");
		case 'cloud_connect':
			return __("Could not connect to ElevenLabs. Check the internet connection and the DNS of this server.");
		case 'cloud_timeout':
			return __("ElevenLabs took too long to answer and the request was stopped.");
		case 'cloud_tls':
			return __("The secure connection to ElevenLabs failed: the server certificate could not be verified.");
		case 'cloud_too_large':
			return __("The answer from ElevenLabs is too large.");
		case 'cloud_bad_key':
			return __("ElevenLabs rejected the API key. Check that it is correct and active.");
		case 'cloud_permission':
			return sprintf(__("The ElevenLabs API key lacks a permission: %s."), $e->detail);
		case 'cloud_plan':
			return sprintf(__("ElevenLabs does not allow this request with the current plan or voice: %s"), $e->detail);
		case 'cloud_quota':
			return __("The ElevenLabs account has no characters or credits left.");
		case 'cloud_voice_not_found':
			return __("ElevenLabs could not find that voice. Check the voice ID.");
		case 'cloud_invalid':
			return sprintf(__("ElevenLabs rejected the request data: %s"), $e->detail);
		case 'cloud_rate_limit':
			return __("Too many requests to ElevenLabs right now. Wait a moment and try again.");
		case 'cloud_server':
			return sprintf(__("ElevenLabs had an internal error (HTTP %s). Try again later."), $e->detail);
		case 'cloud_rejected':
			return sprintf(__("ElevenLabs rejected the request (HTTP %s)."), $e->detail);
		case 'cloud_bad_response':
			return __("The answer from ElevenLabs is not valid audio.");
		case 'cloud_voice_invalid':
			return __("The voice ID is not valid: it must have 10 to 40 letters and digits.");
		case 'cloud_model_invalid':
			return __("The model ID is not valid: use lowercase letters, digits, «_» and «.» (3 to 40).");
		case 'cloud_key_invalid':
			return __("The API key has invalid characters (spaces or line breaks are not allowed).");
		case 'cloud_key_unwritable':
			return __("The API key file could not be written.");
		case 'already_imported':
			return __("Already imported");
		case 'import_none':
			return __("Select at least one message to import.");
		case 'not_imported':
			return __("This message was not imported from the previous module.");
		case 'legacy_missing':
			return __("The message of the previous module no longer exists.");
		case 'repoint_active':
			return __("The destinations of this message were already re-pointed. Undo it first.");
		case 'repoint_new_in_use':
			return __("The new message is already used as a destination. Change those destinations by hand.");
		case 'repoint_nothing':
			return __("Nothing points to the message of the previous module that can be re-pointed automatically.");
		case 'undo_none':
			return __("There is no re-pointing to undo for this message.");
		case 'undo_conflict':
			return __("Something else now points to the new message, so the re-pointing cannot be undone automatically. Change those destinations by hand.");
		case 'busy':
			return __("Another message is being saved right now. Try again in a moment.");
		case 'recordings_unavailable':
		case 'recordings_failed':
			return __("The audio could not be registered as a system recording.");
		default:
			return __("The message could not be saved because of a database error.");
	}
}
