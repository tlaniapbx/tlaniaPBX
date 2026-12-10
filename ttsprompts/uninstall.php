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
 * Al desinstalar se quitan las tablas del módulo y el archivo de la clave de ElevenLabs (un secreto que ya nadie
 * usaría). Las grabaciones del sistema que generó y sus archivos de audio se conservan: otros destinos (IVR,
 * anuncios) pueden seguir usándolos; se eliminan desde «Grabaciones del sistema».
 */
global $db;
global $amp_conf;
$keyfile = !empty($amp_conf['TTSPROMPTS_ELEVENLABS_KEYFILE']) ? $amp_conf['TTSPROMPTS_ELEVENLABS_KEYFILE']
	: rtrim(!empty($amp_conf['ASTETCDIR']) ? $amp_conf['ASTETCDIR'] : '/etc/asterisk', '/').'/ttsprompts_elevenlabs.key';
if (is_file($keyfile) || is_link($keyfile)) {
	@unlink($keyfile);
}
foreach (array('ttsprompts', 'ttsprompts_config') as $table) {
	$result = $db->query('DROP TABLE IF EXISTS '.$table);
	if (DB::IsError($result)) {
		die_tlaniapbx("Can not drop $table table: ".$result->getMessage());
	}
}
