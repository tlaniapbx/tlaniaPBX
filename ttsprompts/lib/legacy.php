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
 * Migración desde el módulo anterior «Texto al habla» (tts), en dos pasos que el administrador inicia a mano:
 *
 * 1. Importar: cada mensaje viejo elegido se vuelve a generar con ttsprompts_save() (el mismo camino que un mensaje
 *    nuevo: texto normalizado, caché, sin estados a medias) con el motor y la voz que elija el administrador. El
 *    mensaje nuevo conserva el destino posterior del viejo y guarda su origen en legacy_tts_id.
 * 2. Reapuntar destinos (aparte, reversible): lo que apunta al mensaje viejo (app-tts,<id>,1) pasa a apuntar al
 *    nuevo con framework_change_destination(), el mecanismo del marco que llama a <módulo>_change_destination de
 *    cada módulo. Antes se guarda en legacy_repoint qué se movió, para que «Deshacer» lo regrese tal cual. Lo que
 *    está en un módulo sin <módulo>_change_destination solo se informa: hay que cambiarlo a mano.
 *
 * Nada aquí escribe en las tablas del módulo anterior ni borra datos: solo se leen con SELECT, y el módulo tts se
 * excluye del reapuntado.
 */
if (!defined('TLANIAPBX_IS_AUTH')) { die('No direct script access allowed'); }

function ttsprompts_legacy_dest($ttsId)
{
	return 'app-tts,'.(int)$ttsId.',1';
}

/* Mensajes del módulo anterior, o null si su tabla no existe. Solo lectura. */
function ttsprompts_legacy_list()
{
	global $db;
	if (!is_object($db)) {
		return null;
	}
	$rows = $db->getAll('SELECT tts_id, tts_description, tts_engine, tts_text, dest FROM tts ORDER BY tts_id', array(), DB_FETCHMODE_ASSOC);
	return DB::IsError($rows) || !is_array($rows) ? null : $rows;
}

function ttsprompts_legacy_get($ttsId)
{
	global $db;
	if (!ctype_digit((string)$ttsId)) {
		return null;
	}
	$row = $db->getRow('SELECT tts_id, tts_description, tts_engine, tts_text, dest FROM tts WHERE tts_id = ?', array((int)$ttsId), DB_FETCHMODE_ASSOC);
	return DB::IsError($row) || !is_array($row) || !$row ? null : $row;
}

/* Mensajes importados: tts_id del mensaje viejo => fila (id, description, legacy_tts_id, legacy_repoint). */
function ttsprompts_imported_map()
{
	global $db;
	$rows = $db->getAll('SELECT id, description, legacy_tts_id, legacy_repoint FROM ttsprompts WHERE legacy_tts_id IS NOT NULL ORDER BY id', array(), DB_FETCHMODE_ASSOC);
	$map = array();
	if (DB::IsError($rows) || !is_array($rows)) {
		return $map;
	}
	foreach ($rows as $row) {
		if (!isset($map[(int)$row['legacy_tts_id']])) {
			$map[(int)$row['legacy_tts_id']] = $row;
		}
	}
	return $map;
}

/*
 * Importa los mensajes viejos $legacyIds con el motor y la voz dados. Devuelve una entrada por id:
 * array('legacy_id', 'status' => imported|skipped|failed, 'id' => id del mensaje nuevo o null, 'error' => TtsPromptsError
 * o null). Un mensaje que falla no detiene a los demás y, como pasa por ttsprompts_save(), no deja archivo ni fila.
 */
function ttsprompts_import_legacy(array $legacyIds, $engineId, $voice)
{
	$results = array();
	$seen = array();
	foreach ($legacyIds as $lid) {
		$lid = is_scalar($lid) ? (string)$lid : '';
		if (isset($seen[$lid])) {
			continue;
		}
		$seen[$lid] = true;
		$result = array('legacy_id' => (int)$lid, 'description' => '', 'status' => 'failed', 'id' => null, 'error' => null);
		$row = ttsprompts_legacy_get($lid);
		if (!$row) {
			$result['error'] = new TtsPromptsError('not_found', $lid);
			$results[] = $result;
			continue;
		}
		$result['description'] = (string)$row['tts_description'];
		$map = ttsprompts_imported_map();
		if (isset($map[(int)$lid])) {
			$result['status'] = 'skipped';
			$result['id'] = (int)$map[(int)$lid]['id'];
			$results[] = $result;
			continue;
		}
		$description = trim((string)$row['tts_description']) !== '' ? (string)$row['tts_description'] : sprintf(__("Imported message %s"), (int)$lid);
		try {
			$result['id'] = ttsprompts_save('', $description, (string)$engineId, $voice, (string)$row['tts_text'], (string)$row['dest'], (int)$lid);
			$result['status'] = 'imported';
		} catch (TtsPromptsError $e) {
			if ($e->kind === 'already_imported') {
				$result['status'] = 'skipped';
				$map = ttsprompts_imported_map();
				$result['id'] = isset($map[(int)$lid]) ? (int)$map[(int)$lid]['id'] : null;
			} else {
				$result['error'] = $e;
			}
		} catch (Throwable $e) {
			$result['error'] = new TtsPromptsError('db_error', $e->getMessage());
		}
		$results[] = $result;
	}
	return $results;
}

/* ---------------------------------------------------------------- reapuntar destinos */

/* Módulos que saben reapuntar (tienen <módulo>_check_destinations y <módulo>_change_destination), sin el módulo
   anterior. Incluye la clave framework porque framework_change_destination() la quita del arreglo: si no
   estuviera, quitaría el primer módulo. */
function ttsprompts_repoint_modules()
{
	global $active_modules;
	$hash = array('framework' => array());
	foreach (array_keys(is_array($active_modules) ? $active_modules : array()) as $mod) {
		if ($mod !== 'framework' && $mod !== 'tts' && function_exists($mod.'_check_destinations') && function_exists($mod.'_change_destination')) {
			$hash[$mod] = $active_modules[$mod];
		}
	}
	return $hash;
}

/* Quién apunta a $dest, según el registro de destinos del marco: module, description, edit_url y auto (se puede
   reapuntar solo; si no, hay que cambiarlo a mano). Solo lectura. */
function ttsprompts_dest_usage($dest)
{
	if (!function_exists('framework_check_destination_usage')) {
		return array();
	}
	$auto = ttsprompts_repoint_modules();
	$out = array();
	foreach (framework_check_destination_usage(array((string)$dest)) as $mod => $items) {
		foreach ((array)$items as $item) {
			$out[] = array(
				'module' => (string)$mod,
				'description' => isset($item['description']) ? (string)$item['description'] : '',
				'edit_url' => isset($item['edit_url']) ? (string)$item['edit_url'] : '',
				'auto' => $mod !== 'framework' && isset($auto[$mod]),
			);
		}
	}
	return $out;
}

function ttsprompts_legacy_usage($ttsId)
{
	return ttsprompts_dest_usage(ttsprompts_legacy_dest($ttsId));
}

function ttsprompts_usage_signature($usage)
{
	return $usage['module']."\n".$usage['description']."\n".$usage['edit_url'];
}

/* Fila de un mensaje importado; lanza not_found o not_imported. */
function ttsprompts_imported_row($promptId)
{
	global $db;
	if (!ctype_digit((string)$promptId)) {
		throw new TtsPromptsError('not_found', (string)$promptId);
	}
	$row = ttsprompts_db_check($db->getRow('SELECT id, legacy_tts_id, legacy_repoint FROM ttsprompts WHERE id = ?', array((int)$promptId), DB_FETCHMODE_ASSOC));
	if (!is_array($row) || !$row) {
		throw new TtsPromptsError('not_found', (string)$promptId);
	}
	if ($row['legacy_tts_id'] === null || $row['legacy_tts_id'] === '') {
		throw new TtsPromptsError('not_imported');
	}
	return $row;
}

/*
 * Reapunta al mensaje importado $promptId lo que apunta a su mensaje viejo. Se niega si ya está reapuntado, si el
 * mensaje viejo ya no existe, si el mensaje nuevo ya se usa como destino (así «Deshacer» sabe que todo lo que
 * apunta al nuevo vino de aquí) o si no hay nada que se pueda reapuntar solo. Devuelve array('moved', 'manual').
 */
function ttsprompts_repoint($promptId)
{
	global $db;
	$lock = ttsprompts_lock(ttsprompts_settings());
	try {
		$row = ttsprompts_imported_row($promptId);
		if ((string)$row['legacy_repoint'] !== '') {
			throw new TtsPromptsError('repoint_active');
		}
		if (!ttsprompts_legacy_get($row['legacy_tts_id'])) {
			throw new TtsPromptsError('legacy_missing');
		}
		$old = ttsprompts_legacy_dest($row['legacy_tts_id']);
		$new = 'app-ttsprompts,'.(int)$row['id'].',1';
		if (ttsprompts_dest_usage($new)) {
			throw new TtsPromptsError('repoint_new_in_use');
		}
		$moved = $manual = array();
		foreach (ttsprompts_legacy_usage($row['legacy_tts_id']) as $usage) {
			if ($usage['auto']) {
				$moved[] = $usage;
			} else {
				$manual[] = $usage;
			}
		}
		if (!$moved) {
			throw new TtsPromptsError('repoint_nothing');
		}
		// primero el registro: si el cambio queda a medias, «Deshacer» todavía puede regresarlo
		$state = json_encode(array('old' => $old, 'new' => $new, 'moved' => $moved));
		ttsprompts_db_check($db->query('UPDATE ttsprompts SET legacy_repoint = ? WHERE id = ?', array($state, (int)$row['id'])));
		framework_change_destination($old, $new, ttsprompts_repoint_modules());
	} finally {
		ttsprompts_unlock($lock);
	}
	return array('moved' => $moved, 'manual' => $manual);
}

/* Lo que se movió al reapuntar el mensaje de la fila $row (vacío si no está reapuntado). */
function ttsprompts_repoint_state($row)
{
	$state = json_decode((string)$row['legacy_repoint'], true);
	return is_array($state) && isset($state['moved']) && is_array($state['moved']) ? $state['moved'] : array();
}

/*
 * Deshace ttsprompts_repoint(): lo que apunta al mensaje nuevo vuelve al mensaje viejo. Se niega si algo que no se
 * movió al reapuntar apunta ahora al mensaje nuevo (se regresaría también) o si el mensaje viejo ya no existe.
 */
function ttsprompts_repoint_undo($promptId)
{
	global $db;
	$lock = ttsprompts_lock(ttsprompts_settings());
	try {
		$row = ttsprompts_imported_row($promptId);
		if ((string)$row['legacy_repoint'] === '') {
			throw new TtsPromptsError('undo_none');
		}
		if (!ttsprompts_legacy_get($row['legacy_tts_id'])) {
			throw new TtsPromptsError('legacy_missing');
		}
		$old = ttsprompts_legacy_dest($row['legacy_tts_id']);
		$new = 'app-ttsprompts,'.(int)$row['id'].',1';
		$moved = array_map('ttsprompts_usage_signature', ttsprompts_repoint_state($row));
		foreach (ttsprompts_dest_usage($new) as $usage) {
			if (!$usage['auto'] || !in_array(ttsprompts_usage_signature($usage), $moved, true)) {
				throw new TtsPromptsError('undo_conflict');
			}
		}
		framework_change_destination($new, $old, ttsprompts_repoint_modules());
		ttsprompts_db_check($db->query('UPDATE ttsprompts SET legacy_repoint = NULL WHERE id = ?', array((int)$row['id'])));
	} finally {
		ttsprompts_unlock($lock);
	}
}
