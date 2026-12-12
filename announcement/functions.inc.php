<?php
/*
 * Tlania PBX
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Modified by Tlania: product name changed to Tlania; comments translated to Spanish; ported to PHP 8.5 and Asterisk 24; text to speech through tlania-tts.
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
function announcement_destinations() {
	// devuelve un arreglo asociativo con el destino y la descripción
	$extens = array();
	foreach (announcement_list() as $row) {
		$extens[] = array('destination' => 'app-announcement-'.$row['announcement_id'].',s,1', 'description' => $row[1]);
	}
	return $extens;
}

function announcement_getdest($exten) {
	return array('app-announcement-'.$exten.',s,1');
}

function announcement_getdestinfo($dest) {
	global $active_modules;

	if (substr(trim($dest),0,17) == 'app-announcement-') {
		$exten = explode(',',$dest);
		$exten = substr($exten[0],17);

		$thisexten = announcement_get($exten);
		if (empty($thisexten)) {
			return array();
		} else {
			$type = isset($active_modules['announcement']['type'])?$active_modules['announcement']['type']:'setup';
			return array('description' => sprintf(__("Announcement: %s"),$thisexten['description']),
			             'edit_url' => 'config.php?display=announcement&type='.$type.'&extdisplay='.urlencode($exten),
								  );
		}
	} else {
		return false;
	}
}

function announcement_recordings_usage($recording_id) {
	global $active_modules;

	$results = sql("SELECT announcement_id, description FROM announcement WHERE recording_id = '$recording_id'","getAll",DB_FETCHMODE_ASSOC);
	if (empty($results)) {
		return array();
	} else {
		$type = isset($active_modules['announcement']['type'])?$active_modules['announcement']['type']:'setup';
		foreach ($results as $result) {
			$usage_arr[] = array(
				'url_query' => 'config.php?display=announcement&type='.$type.'&extdisplay='.urlencode($result['announcement_id']),
				'description' => sprintf(__("Announcement: %s"),$result['description']),
			);
		}
		return $usage_arr;
	}
}

function announcement_get_config($engine) {
    global $ext;
    switch ($engine) {
        case 'asterisk':
            foreach (announcement_list() as $row) {
                $recording = recordings_get_file($row['recording_id']);
                // Texto a voz: se sintetiza una vez aquí con tlania-tts y se reproduce como una grabación; si no está
                // instalado o ningún motor da audio, queda el AGI anterior (picotts.agi).
                $tts_sound = null;
                if ($row['tts_text']<>'' && $row['recording_id']==0) {
                    $tts_sound = announcement_tts_sound($row['tts_text']);
                    if ($tts_sound !== null) {
                        $recording = $tts_sound;
                    }
                }
                if (! $row['noanswer']) {
                    $ext->add('app-announcement-'.$row['announcement_id'], 's', '', new ext_gotoif('$["${CDR(disposition)}" = "ANSWERED"]','begin'));
                    $ext->add('app-announcement-'.$row['announcement_id'], 's', '', new ext_answer(''));
                    $ext->add('app-announcement-'.$row['announcement_id'], 's', '', new ext_wait('1'));
                } else {
                    $ext->add('app-announcement-'.$row['announcement_id'], 's', '', new ext_progress());
                }
                $ext->add('app-announcement-'.$row['announcement_id'], 's', 'begin', new ext_noop('Playing announcement '.$row['description']));
              
                if ($row['tts_text']<>'' && $row['recording_id']==0 && $tts_sound === null) {
                    $text = $row['tts_text'];
                    $text = preg_replace("/\"/","",$text);
                    if($row['repeat_msg']) {
                        $ext->add('app-announcement-'.$row['announcement_id'], 's', 'play', new ext_agi('picotts.agi,"'.$text.'",'.$row['tts_lang'].','.$row['repeat_msg']));
                    } else {
                        $ext->add('app-announcement-'.$row['announcement_id'], 's', 'play', new ext_agi('picotts.agi,"'.$text.'",'.$row['tts_lang']));
                    }
                    $ext->add('app-announcement-'.$row['announcement_id'], 's', '', new ext_goto($row['post_dest']));

                    if ($row['repeat_msg']) {
                        $ext->add('app-announcement-'.$row['announcement_id'], $row['repeat_msg'], '', new ext_goto('s,play'));
                    }
                } else {

                if ($row['allow_skip'] || $row['repeat_msg']) {
                    // permitir omitir
                    if ($row['repeat_msg']) {
                        $ext->add('app-announcement-'.$row['announcement_id'], 's', '', new ext_responsetimeout(1));
                    }
                    $ext->add('app-announcement-'.$row['announcement_id'], 's', 'play', new ext_background($recording.',nm'));
                    if ($row['repeat_msg']) {
                        $ext->add('app-announcement-'.$row['announcement_id'], 's', '', new ext_waitexten(''));
                    }
                    if ($row['allow_skip']) {
                        $skip = "_[0-9*#]";
                        $ext->add('app-announcement-'.$row['announcement_id'], $skip, '', new ext_noop('User skipped announcement'));
                        if ($row['return_ivr']) {
                            $ext->add('app-announcement-'.$row['announcement_id'], $skip, '', new ext_gotoif('$["x${IVR_CONTEXT}" = "x"]', $row['post_dest'].':${IVR_CONTEXT},return,1'));
                        } else {
                            $ext->add('app-announcement-'.$row['announcement_id'], $skip, '', new ext_goto($row['post_dest']));
                        }
                    }
                    if ($row['repeat_msg']) {
                        $ext->add('app-announcement-'.$row['announcement_id'], $row['repeat_msg'], '', new ext_goto('s,play'));
                    }
                } else {
                    $ext->add('app-announcement-'.$row['announcement_id'], 's', '', new ext_playback($recording.',noanswer'));
                }

                }

                // si repeat_msg está habilitado, establece la extensión en t para permitir pulsar la tecla; de lo contrario reproduce el mensaje y continúa
                $exten = $row['repeat_msg'] ? 't':'s';
                if ($row['return_ivr']) {
                    $ext->add('app-announcement-'.$row['announcement_id'], $exten, '', new ext_gotoif('$["x${IVR_CONTEXT}" = "x"]', $row['post_dest'].':${IVR_CONTEXT},return,1'));
                    if ($row['allow_skip'] || $row['repeat_msg'])
                        $ext->add('app-announcement-'.$row['announcement_id'], 'i', '', new ext_gotoif('$["x${IVR_CONTEXT}" = "x"]', $row['post_dest'].':${IVR_CONTEXT},return,1'));
                } else {
                    $ext->add('app-announcement-'.$row['announcement_id'], $exten, '', new ext_goto($row['post_dest']));
                    if ($row['allow_skip'] || $row['repeat_msg'])
                        $ext->add('app-announcement-'.$row['announcement_id'], 'i', '', new ext_goto($row['post_dest']));
                }

            }
            break;
    }
}

function announcement_list() {
	global $db;
	$sql = "SELECT announcement_id, description, recording_id, allow_skip, post_dest, return_ivr, noanswer, repeat_msg, tts_lang, tts_text FROM announcement ORDER BY description ";
	$results = $db->getAll($sql, DB_FETCHMODE_ASSOC);
	if(DB::IsError($results)) {
		die_tlaniapbx($results->getMessage()."<br><br>Error selecting from announcement");	
	}

	// Hacer el arreglo compatible hacia atrás.
	$count = 0;
	foreach($results as $item) {
		$results[$count][0] = $item['announcement_id'];
		$results[$count][1] = $item['description'];
		$results[$count][2] = $item['recording_id'];
		$results[$count][3] = $item['allow_skip'];
		$results[$count][4] = $item['post_dest'];
		$results[$count][5] = $item['return_ivr'];
		$results[$count][6] = $item['noanswer'];
		$results[$count][7] = $item['repeat_msg'];
		$count++;
	}
	return $results;
}

function announcement_get($announcement_id) {
    global $db;

    check_alter_table();

    $sql = "SELECT announcement_id, description, recording_id, allow_skip, post_dest, return_ivr, noanswer, repeat_msg, tts_lang, tts_text FROM announcement WHERE announcement_id = '".$db->escapeSimple($announcement_id)."'";
    $row = $db->getRow($sql,DB_FETCHMODE_ASSOC);
    if(DB::IsError($row)) {
        die_tlaniapbx($row->getMessage()."<br><br>Error selecting row from announcement");    
    }
    // Se agregó la consulta asociativa arriba, pero se restauraron los índices posicionales para mantener la compatibilidad hacia atrás
    //
    $i = 0;
    foreach ($row as $item) {
        $row[$i] = $item;
        $i++;
    }
    return $row;
}

function check_alter_table() {
    global $db;

    $sql = "SELECT `tts_lang` FROM announcement";
    $check = $db->getRow($sql, DB_FETCHMODE_ASSOC);
    if(DB::IsError($check)) {
        $sql = "ALTER TABLE announcement ADD `tts_lang` VARCHAR( 10 ) NOT NULL DEFAULT 'en-US'";
        $result = $db->query($sql);
        $sql = "ALTER TABLE announcement ADD `tts_text` TEXT NOT NULL DEFAULT ''";
        $result = $db->query($sql);
    }

}
function announcement_add($description, $recording_id, $allow_skip, $post_dest, $return_ivr, $noanswer, $repeat_msg, $tts_lang, $tts_text) {
    global $db;
    global $amp_conf;

    check_alter_table();
    $sql = "INSERT INTO announcement (description, recording_id, allow_skip, post_dest, return_ivr, noanswer, repeat_msg, tts_lang, tts_text) VALUES (".
        "'".$db->escapeSimple($description)."', ".
        "".intval($recording_id).", ".
        "'".($allow_skip ? 1 : 0)."', ".
        "'".$db->escapeSimple($post_dest)."', ".
        "'".($return_ivr ? 1 : 0)."', ".
        "'".($noanswer ? 1 : 0)."', ".
        "'".$db->escapeSimple($repeat_msg)."',".
        "'".$db->escapeSimple($tts_lang)."',".
        "'".$db->escapeSimple($tts_text)."'".
        ")";
    $result = $db->query($sql);
    if(DB::IsError($result)) {
        die_tlaniapbx($result->getMessage().$sql);
    }
    $id = $db->insert_id();
    return $id;
}

function announcement_delete($announcement_id) {
    global $db;
    $sql = "DELETE FROM announcement WHERE announcement_id = ".$db->escapeSimple($announcement_id);
    $result = $db->query($sql);
    if(DB::IsError($result)) {
        die_tlaniapbx($result->getMessage().$sql);
    }
    
}

function announcement_edit($announcement_id, $description, $recording_id, $allow_skip, $post_dest, $return_ivr, $noanswer, $repeat_msg, $tts_lang, $tts_text) { 
    global $db;
    check_alter_table();
    $recording_id = intval($recording_id);
    $sql = "UPDATE announcement SET ".
        "description = '".$db->escapeSimple($description)."', ".
        "recording_id = ".$recording_id.", ".
        "allow_skip = '".($allow_skip ? 1 : 0)."', ".
        "post_dest = '".$db->escapeSimple($post_dest)."', ".
        "return_ivr = '".($return_ivr ? 1 : 0)."', ".
        "noanswer = '".($noanswer ? 1 : 0)."', ".
        "repeat_msg = '".$db->escapeSimple($repeat_msg)."', ".
        "tts_lang = '".$db->escapeSimple($tts_lang)."', ".
        "tts_text = '".$db->escapeSimple($tts_text)."' ".
        "WHERE announcement_id = ".$db->escapeSimple($announcement_id);
    $result = $db->query($sql);
    if(DB::IsError($result)) {
        die_tlaniapbx($result->getMessage().$sql);
    }
}

function announcement_check_destinations($dest=true) {
	global $active_modules;

	$destlist = array();
	if (is_array($dest) && empty($dest)) {
		return $destlist;
	}
	$sql = "SELECT announcement_id, post_dest, description FROM announcement ";
	if ($dest !== true) {
		$sql .= "WHERE post_dest in ('".implode("','",$dest)."')";
	}
	$results = sql($sql,"getAll",DB_FETCHMODE_ASSOC);

	$type = isset($active_modules['announcement']['type'])?$active_modules['announcement']['type']:'setup';

	foreach ($results as $result) {
		$thisdest = $result['post_dest'];
		$thisid   = $result['announcement_id'];
		$destlist[] = array(
			'dest' => $thisdest,
			'description' => sprintf(__("Announcement: %s"),$result['description']),
			'edit_url' => 'config.php?display=announcement&type='.$type.'&extdisplay='.urlencode($thisid),
		);
	}
	return $destlist;
}

function announcement_change_destination($old_dest, $new_dest) {
	$sql = 'UPDATE announcement SET post_dest = "' . $new_dest . '" WHERE post_dest= "' . $old_dest . '"';
	sql($sql, "query");
}

/* Programa de texto a voz que instala tlaniapbx-module-ttsprompts: la interfaz estable entre paquetes (README del
   módulo ttsprompts). TLANIA_TTS_BIN solo lo cambian las pruebas. */
function announcement_tts_command() {
    $bin = getenv('TLANIA_TTS_BIN');
    return is_string($bin) && $bin !== '' ? $bin : '/usr/bin/tlania-tts';
}

/* Ejecuta tlania-tts sin shell con $stdin en la entrada estándar (su salida de error se hereda: ahí explica qué
   motor falló, nunca la clave). Devuelve array(código de salida, salida estándar), o null si no está instalado. */
function announcement_tts_run(array $args, $stdin = '') {
    $bin = announcement_tts_command();
    if (!is_file($bin) || !is_executable($bin)) {
        return null;
    }
    $proc = proc_open(array_merge(array($bin), $args), array(0 => array('pipe', 'r'), 1 => array('pipe', 'w')), $pipes);
    if (!is_resource($proc)) {
        return null;
    }
    fwrite($pipes[0], (string)$stdin);
    fclose($pipes[0]);
    $out = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    return array(proc_close($proc), (string)$out);
}

/* Sonido sintetizado (custom/ttsp-<16 hex>, en caché en sounds/custom) para el texto de un anuncio con el motor
   configurado en «Mensajes de voz sintetizada», o null si tlania-tts no está o ningún motor dio audio. */
function announcement_tts_sound($text) {
    $res = announcement_tts_run(array('--sound', 'announcement'), $text);
    if ($res === null || $res[0] !== 0 || !preg_match('#^custom/ttsp-[0-9a-f]{16}$#', trim($res[1]))) {
        return null;
    }
    return trim($res[1]);
}

/* El texto a voz se ofrece si tlania-tts tiene un motor listo o, como antes, si existe picotts.agi. */
function tts_enabled() {
    global $amp_conf;
    $res = announcement_tts_run(array('--check'));
    if ($res !== null && $res[0] === 0) {
        return true;
    }
    if(file_exists($amp_conf['ASTDATADIR'].'/agi-bin/picotts.agi')) {
        return true;
    } else {
        return false;
    }
}
?>
