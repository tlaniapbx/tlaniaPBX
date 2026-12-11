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
if (!defined('TLANIAPBX_IS_AUTH')) { die('No direct script access allowed'); }
/*
 * Tabla de «Mensajes de voz sintetizada». El audio y su nombre para mostrar viven en la tabla recordings
 * (Grabaciones del sistema); aquí solo se guarda lo que recordings no tiene.
 */
global $db;
global $amp_conf;

$autoincrement = (preg_match("/qlite/", $amp_conf["AMPDBENGINE"])) ? "AUTOINCREMENT" : "AUTO_INCREMENT";
$sql = "CREATE TABLE IF NOT EXISTS ttsprompts (
	id INTEGER NOT NULL PRIMARY KEY $autoincrement,
	description VARCHAR(100) NOT NULL DEFAULT '',
	engine VARCHAR(30) NOT NULL DEFAULT 'piper',
	voice VARCHAR(100) NOT NULL DEFAULT '',
	prompt_text TEXT NOT NULL,
	cache_key CHAR(64) NOT NULL DEFAULT '',
	recording_id INTEGER NOT NULL DEFAULT 0,
	post_dest VARCHAR(255) NOT NULL DEFAULT '',
	legacy_tts_id INTEGER NULL,
	legacy_repoint TEXT NULL
)";
$check = $db->query($sql);
if (DB::IsError($check)) {
	die_tlaniapbx("Can not create ttsprompts table: ".$check->getMessage());
}

// Columnas de la importación del módulo anterior (tts): id del mensaje viejo de origen y el registro de
// «Reapuntar destinos» para poder deshacerlo. Se agregan solo si faltan, sin tocar las filas existentes. La
// instalación nunca importa mensajes: eso lo hace el administrador desde la página.
foreach (array('legacy_tts_id' => 'INTEGER NULL', 'legacy_repoint' => 'TEXT NULL') as $column => $definition) {
	$check = $db->getRow("SELECT $column FROM ttsprompts", DB_FETCHMODE_ASSOC);
	if (DB::IsError($check)) {
		$result = $db->query("ALTER TABLE ttsprompts ADD $column $definition");
		if (DB::IsError($result)) {
			die_tlaniapbx("Can not add column $column to ttsprompts: ".$result->getMessage());
		}
	}
}

// Ajustes de la página (voz y modelo predeterminados del motor en la nube). La clave de API no va aquí.
$sql = "CREATE TABLE IF NOT EXISTS ttsprompts_config (
	keyword VARCHAR(50) NOT NULL PRIMARY KEY,
	value VARCHAR(255) NOT NULL DEFAULT ''
)";
$check = $db->query($sql);
if (DB::IsError($check)) {
	die_tlaniapbx("Can not create ttsprompts_config table: ".$check->getMessage());
}
