<?php
/*
 * Tlania PBX
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Modified by Tlania: product name changed to Tlania; comments translated to Spanish; security and SQL fixes; bug fixes.
 * Modifications Copyright (c) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: Copyright 2018 Issabel Foundation
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
if (!defined('TLANIAPBX_IS_AUTH')) { die('No direct script access allowed'); }

//    License for all code of this IssabelPBX module can be found in the license file inside the module directory
//    Copyright 2018 Issabel Foundation

/**
 * Hace que un valor guardado en la tabla writequeuelog sea seguro como argumento de aplicación
 * del dialplan (NoOp()/QueueLog()).
 *
 * Las referencias simples a variables de canal como ${UNIQUEID}, ${QUEUENUM} o
 * ${EXTEN:1} son la entrada prevista del módulo (la página rellena previamente las dos
 * primeras) y se conservan. Todo lo demás es texto literal: una coma desplazaría los
 * argumentos de QueueLog(), las comillas cambian cómo Asterisk analiza la lista de
 * argumentos, ';'/pipe son caracteres de comentario y de separador heredado, y cualquier otro
 * ${...}/$[...] (llamadas a función como ${SHELL(...)}, expresiones) se
 * evaluaría, por lo que esos caracteres se reemplazan por un espacio.
 */
function writequeuelog_sanitize_dialplan_arg($value) {
    $parts = preg_split('/(\$\{[A-Za-z_][A-Za-z0-9_]*(?::-?[0-9]+(?::-?[0-9]+)?)?\})/',
        (string) $value, -1, PREG_SPLIT_DELIM_CAPTURE);
    foreach ($parts as $i => $part) {
        if ($i % 2) {
            continue; // referencia simple a variable capturada
        }
        $parts[$i] = strtr($part, array(
            ','  => ' ', '"'  => ' ', "'"  => ' ', '|'  => ' ',
            ';'  => ' ', '\\' => ' ', '$'  => ' ', '{'  => ' ',
            '}'  => ' ', '['  => ' ', ']'  => ' ', "\n" => ' ', "\r" => ' ',
        ));
    }
    return trim(preg_replace('/\s+/', ' ', implode('', $parts)));
}

function writequeuelog_get_config($engine) {
    global $ext;
    switch ($engine) {
        case 'asterisk':
            foreach (writequeuelog_list() as $row) {
                // Los valores de la BD se sanean: las comas/comillas guardadas no deben
                // llegar al dialplan como separadores de argumentos ni inyecciones
                $description = writequeuelog_sanitize_dialplan_arg($row['description']);
                $qlog_uniqueid = writequeuelog_sanitize_dialplan_arg($row['qlog_uniqueid']);
                $qlog_queue = writequeuelog_sanitize_dialplan_arg($row['qlog_queue']);
                $qlog_agent = writequeuelog_sanitize_dialplan_arg($row['qlog_agent']);
                $qlog_event = writequeuelog_sanitize_dialplan_arg($row['qlog_event']);
                $qlog_extra = writequeuelog_sanitize_dialplan_arg($row['qlog_extra']);
                $ext->add('app-writequeuelog',$row['qlog_id'], '', new ext_noop('('.$description.') Writing queue_log '.$qlog_uniqueid.', '. $qlog_queue.', '.$qlog_agent.', '.$qlog_event));
                $ext->add('app-writequeuelog',$row['qlog_id'], '', new ext_queuelog($qlog_queue,$qlog_uniqueid,$qlog_agent,$qlog_event,$qlog_extra));
                $ext->add('app-writequeuelog',$row['qlog_id'], '', new ext_goto($row['dest']));
            }
        break;
    }
}

/**  Obtiene una lista de todas las entradas de write queuelog */
function writequeuelog_list() {
    global $db;
    $sql = "SELECT qlog_id, description, qlog_uniqueid, qlog_queue, qlog_agent, qlog_event, qlog_extra, dest FROM writequeuelog ORDER BY description ";
    $results = $db->getAll($sql, DB_FETCHMODE_ASSOC);
    if($db->IsError($results)) {
        die_tlaniapbx($results->getMessage()."<br><br>Error selecting from writequeuelog");
    }
    return $results;
}

function writequeuelog_destinations() {
    global $module_page;
    $extens = array();

    // no tiene sentido apuntar a otro write queue log (y puede ser un bucle infinito)
    if ($module_page == 'writequeuelog') {
        //return false;
    }

    // devuelve un arreglo asociativo con el destino y la descripción
    foreach (writequeuelog_list() as $row) {
        $extens[] = array('destination' => 'app-writequeuelog,' . $row['qlog_id'] . ',1', 'description' => $row['description']);
    }
    return $extens;
}

function writequeuelog_get($qlog_id) {
    global $db;
    $sql = "SELECT qlog_id, description, qlog_uniqueid, qlog_event, qlog_queue, qlog_agent, qlog_extra, dest FROM writequeuelog WHERE qlog_id = ".$db->escapeSimple($qlog_id);
    $row = $db->getRow($sql, DB_FETCHMODE_ASSOC);
    if($db->IsError($row)) {
        die_tlaniapbx($row->getMessage()."<br><br>Error selecting row from writequeuelog");
    }

    return $row;
}

function writequeuelog_add($description, $qlog_uniqueid, $qlog_queue, $qlog_agent, $qlog_event, $qlog_extra, $dest) {
    global $db;
    $sql = "INSERT INTO writequeuelog (description, qlog_uniqueid, qlog_queue, qlog_agent, qlog_event, qlog_extra, dest) VALUES (".
        "'".$db->escapeSimple($description)."', ".
        "'".$db->escapeSimple($qlog_uniqueid)."', ".
        "'".$db->escapeSimple($qlog_queue)."', ".
        "'".$db->escapeSimple($qlog_agent)."',".
        "'".$db->escapeSimple($qlog_event)."',".
        "'".$db->escapeSimple($qlog_extra)."',".
        "'".$db->escapeSimple($dest)."')";
    $result = $db->query($sql);
    if($db->IsError($result)) {
        die_tlaniapbx($result->getMessage().$sql);
    }
}

function writequeuelog_delete($qlog_id) {
    global $db;
    $sql = "DELETE FROM writequeuelog WHERE qlog_id = ".$db->escapeSimple($qlog_id);
    $result = $db->query($sql);
    if($db->IsError($result)) {
        die_tlaniapbx($result->getMessage().$sql);
    }
}

function writequeuelog_edit($qlog_id, $description, $qlog_uniqueid, $qlog_queue, $qlog_agent, $qlog_event, $qlog_extra, $dest) {
    global $db;
    $sql = "UPDATE writequeuelog SET ".
        "description = '".$db->escapeSimple($description)."', ".
        "qlog_uniqueid = '".$db->escapeSimple($qlog_uniqueid)."', ".
        "qlog_queue = '".$db->escapeSimple($qlog_queue)."', ".
        "qlog_agent = '".$db->escapeSimple($qlog_agent)."', ".
        "qlog_event = '".$db->escapeSimple($qlog_event)."', ".
        "qlog_extra = '".$db->escapeSimple($qlog_extra)."', ".
        "dest = '".$db->escapeSimple($dest)."' ".
        "WHERE qlog_id = ".$db->escapeSimple($qlog_id);
    $result = $db->query($sql);
    if($db->IsError($result)) {
        die_tlaniapbx($result->getMessage().$sql);
    }
}

//-----------------------------
// Registro de Destinos Dinámicos 

function writequeuelog_check_destinations($dest=true) {
    global $active_modules;

    $destlist = array();
    if (is_array($dest) && empty($dest)) {
        return $destlist;
    }
    $sql = "SELECT qlog_id, description, dest FROM writequeuelog ";
    if ($dest !== true) {
        $sql .= "WHERE dest in ('".implode("','",$dest)."')";
    }
    $results = sql($sql,"getAll",DB_FETCHMODE_ASSOC);

    $type = isset($active_modules['writequeuelog']['type'])?$active_modules['writequeuelog']['type']:'setup';

    foreach ($results as $result) {
        $thisdest = $result['dest'];
        $thisid   = $result['qlog_id'];
        $destlist[] = array(
            'dest' => $thisdest,
            'description' => 'Write Queue Log: '.$result['description'],
            'edit_url' => 'config.php?display=writequeuelog&type=tool&extdisplay='.urlencode($thisid),
        );
    }
    return $destlist;
}

function writequeuelog_getdest($id) {
    return array("app-writequeuelog,$id,1");
}

function writequeuelog_getdestinfo($dest) {
    if (substr(trim($dest),0,11) == 'app-writequeuelog,') {
        $grp = explode(',',$dest);
        $id = $grp[1];
        $thisqid = writequeuelog_get($id);
        if (empty($thisqid)) {
            return array();
        } else {
            return array('description' => sprintf(__("Write Queue Log %s: "),$thisqid['description']),
                         'edit_url'    => 'config.php?display=writequeuelog&extdisplay='.urlencode($id),
                        );
        }
    } else {
        return false;
    }
}

