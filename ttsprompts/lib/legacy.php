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
