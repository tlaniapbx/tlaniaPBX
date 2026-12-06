<?php
/*
 * Tlania PBX
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Modified by Tlania: product name changed to Tlania; comments translated to Spanish.
 * Modifications Copyright (c) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: Copyright 2006-2014 Schmooze Com Inc.
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
if (!defined('TLANIAPBX_IS_AUTH')) { die('No direct script access allowed'); }
//	License for all code of this IssabelPBX module can be found in the license file inside the module directory
//	Copyright 2006-2014 Schmooze Com Inc.
//
global $db;
global $amp_conf;

$autoincrement=(preg_match("/qlite/",$amp_conf["AMPDBENGINE"])) ? "AUTOINCREMENT":"AUTO_INCREMENT";
$sql = "CREATE TABLE IF NOT EXISTS announcement (
	announcement_id integer NOT NULL PRIMARY KEY $autoincrement,
	description VARCHAR( 50 ),
	recording_id INTEGER,
	allow_skip INT,
	post_dest VARCHAR( 255 ),
	return_ivr TINYINT(1) NOT NULL DEFAULT 0,
	noanswer TINYINT(1) NOT NULL DEFAULT 0,
	repeat_msg VARCHAR(2) NOT NULL DEFAULT ''
)";
$check = $db->query($sql);
if(DB::IsError($check)) {
	die_tlaniapbx("Can not create announcement table");
}

// La versión 0.3 agrega retorno automático al IVR
$sql = "SELECT return_ivr FROM announcement";
$check = $db->getRow($sql, DB_FETCHMODE_ASSOC);
if(DB::IsError($check)) {
	// agregar nuevo campo
    $sql = "ALTER TABLE announcement ADD return_ivr TINYINT(1) NOT NULL DEFAULT 0;";
    $result = $db->query($sql);
    if(DB::IsError($result)) { die_tlaniapbx($result->getDebugInfo()); }
}

// La versión 0.4 agrega retorno automático al IVR
$sql = "SELECT noanswer FROM announcement";
$check = $db->getRow($sql, DB_FETCHMODE_ASSOC);
if(DB::IsError($check)) {
	// agregar nuevo campo
    $sql = "ALTER TABLE announcement ADD noanswer TINYINT(1) NOT NULL DEFAULT 0;";
    $result = $db->query($sql);
    if(DB::IsError($result)) { die_tlaniapbx($result->getDebugInfo()); }
}

// Actualización a la versión 0.8
$repeat = (($amp_conf["AMPDBENGINE"] == "sqlite") || ($amp_conf["AMPDBENGINE"] == "sqlite3")) ? "repeat":"`repeat`";
$sql = "SELECT $repeat FROM announcement";
$check = @$db->getRow($sql, DB_FETCHMODE_ASSOC);
if(! DB::IsError($check)) {
    // Se cambia el nombre del campo porque php5 no aceptaba repeat
    //
    $sql = "ALTER TABLE announcement CHANGE $repeat repeat_msg VARCHAR( 2 ) NOT NULL DEFAULT '' ;"; 
    $result = $db->query($sql);
    if(DB::IsError($result)) {
            die_tlaniapbx($result->getDebugInfo());
    }
}

// La versión 0.6 agrega repeat_msg
$sql = "SELECT repeat_msg FROM announcement";
$check = $db->getRow($sql, DB_FETCHMODE_ASSOC);
if(DB::IsError($check)) {
	// agregar nuevo campo
    $sql = "ALTER TABLE announcement ADD repeat_msg VARCHAR(2) NOT NULL DEFAULT '';";
    $result = $db->query($sql);
    if(DB::IsError($result)) { die_tlaniapbx($result->getDebugInfo()); }
}

$results = array();
$sql = "SELECT announcement_id, post_dest FROM announcement";
$results = $db->getAll($sql, DB_FETCHMODE_ASSOC);
if (!DB::IsError($results)) { // error: la tabla no debe existir
	foreach ($results as $result) {
		$old_dest  = $result['post_dest'];
		$announcement_id    = $result['announcement_id'];

		$new_dest = merge_ext_followme(trim($old_dest));
		if ($new_dest != $old_dest) {
			$sql = "UPDATE announcement SET post_dest = '$new_dest' WHERE announcement_id = $announcement_id  AND post_dest = '$old_dest'";
			$results = $db->query($sql);
			if(DB::IsError($results)) {
				die_tlaniapbx($results->getMessage());
			}
		}
	}
}

// Versión 2.5: migrar a ids de grabaciones
//
outn(__("Checking if recordings need migration.."));
$sql = "SELECT recording_id FROM announcement";
$check = $db->getRow($sql, DB_FETCHMODE_ASSOC);
if(DB::IsError($check)) {
	//  Agregar el campo recording_id
	//
	out(__("migrating"));
	outn(__("adding recording_id field.."));
  $sql = "ALTER TABLE announcement ADD recording_id INTEGER";
  $result = $db->query($sql);
  if(DB::IsError($result)) {
		out(__("fatal error"));
		die_tlaniapbx($result->getDebugInfo()); 
	} else {
		out(__("ok"));
	}

	// Obtener todos los valores y reemplazarlos por recording_id
	//
	outn(__("migrate to recording ids.."));
  $sql = "SELECT `announcement_id`, `recording` FROM `announcement`";
	$results = $db->getAll($sql, DB_FETCHMODE_ASSOC);
	if(DB::IsError($results)) {
		out(__("fatal error"));
		die_tlaniapbx($results->getDebugInfo());	
	}
	$migrate_arr = array();
	$count = 0;
	foreach ($results as $row) {
		if (trim($row['recording']) != '') {
			$rec_id = recordings_get_or_create_id($row['recording'], 'announcement');
			$migrate_arr[] = array($rec_id, $row['announcement_id']);
			$count++;
		}
	}
	if ($count) {
		$compiled = $db->prepare('UPDATE `announcement` SET `recording_id` = ? WHERE `announcement_id` = ?');
		$result = $db->executeMultiple($compiled,$migrate_arr);
		if(DB::IsError($result)) {
			out(__("fatal error"));
			die_tlaniapbx($result->getDebugInfo());	
		}
	}
	out(sprintf(__("migrated %s entries"),$count));

	// Ahora eliminar el campo recording anterior, reemplazado por el nuevo campo id
	//
	outn(__("dropping recording field.."));
  $sql = "ALTER TABLE `announcement` DROP `recording`";
  $result = $db->query($sql);
  if(DB::IsError($result)) { 
		out(__("no recording field???"));
	} else {
		out(__("ok"));
	}

} else {
	out(__("already migrated"));
}

// Version 2.11.0.5 adds tts options por picoTTS
$sql = "SELECT tts_lang FROM announcement";
$check = $db->getRow($sql, DB_FETCHMODE_ASSOC);
if(DB::IsError($check)) {
	// agregar nuevo campo
	outn(__("adding tts_lang and tts_text fields.."));
    $sql = "ALTER TABLE announcement ADD `tts_lang` VARCHAR( 10 ) NOT NULL DEFAULT 'en-US'";
    $result = $db->query($sql);
    if(DB::IsError($result)) { die_tlaniapbx($result->getDebugInfo()); }

    $sql = "ALTER TABLE announcement ADD `tts_text` TEXT NOT NULL DEFAULT ('')";
    $result = $db->query($sql);
    if(DB::IsError($result)) { die_tlaniapbx($result->getDebugInfo()); }
}



?>
