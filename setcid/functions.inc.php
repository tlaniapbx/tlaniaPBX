<?php
/*
 * Tlania PBX
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Modified by Tlania: product name changed to Tlania; comments translated to Spanish; ported to PHP 8.5 and Asterisk 24.
 * Modifications Copyright (c) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: Copyright 2018 Issabel Foundation
 * SPDX-FileCopyrightText: Copyright 2013 Schmooze Com Inc.
 * SPDX-FileCopyrightText: Copyright 2008 by Moshe Brevda mbrevda=>gmail[com]
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
if (!defined('TLANIAPBX_IS_AUTH')) { die('No direct script access allowed'); }
//    License for all code of this IssabelPBX module can be found in the license file inside the module directory
//    Copyright 2018 Issabel Foundation
//    Copyright 2013 Schmooze Com Inc.
//    Copyright 2008 by Moshe Brevda mbrevda=>gmail[com]

function setcid_get_config($engine) {
    global $ext;
    switch ($engine) {
        case 'asterisk':
            //Lo de abajo se quitó en TLANIAPBX-6740; consultar antes de volver a agregarlo
            //$ext->addInclude('from-internal-additional', 'app-setcid');
            foreach (setcid_list() as $row) {
                    $ext->add('app-setcid',$row['cid_id'], '', new ext_noop('('.$row['description'].') Changing cid to '.$row['cid_name'].' <'. $row['cid_num'].'>'));
                    $ext->add('app-setcid',$row['cid_id'], '', new ext_set('CALLERID(name)', $row['cid_name']));
                    $ext->add('app-setcid',$row['cid_id'], '', new ext_set('CALLERID(num)', $row['cid_num']));

                    $vars = explode(",",$row['variables']);
                    foreach($vars as $setvar) {
                        // sin variables: explode() da una entrada '', lo que hacía
                        // una advertencia de clave no definida y un Set(=) inútil
                        if (trim($setvar) === '') {
                            continue;
                        }
                        list ($key, $val) = array_pad(preg_split("/=/",$setvar), 2, '');
                        $ext->add('app-setcid',$row['cid_id'], '', new ext_set($key,$val));
                    }

                    $ext->add('app-setcid',$row['cid_id'], '', new ext_goto($row['dest']));
            }
        break;
    }
}

/**  Obtiene una lista de todos los cid
 */
function setcid_list() {
    global $db;

    // verificar si el campo variables está en la bd; si no, crearlo
    $sql = "SELECT `variables` FROM setcid";
    $check = $db->getRow($sql, DB_FETCHMODE_ASSOC);
    if(DB::IsError($check)) {
        $sql = "ALTER TABLE setcid ADD `variables` TEXT NOT NULL DEFAULT ''";
        $result = $db->query($sql);
    }

    $sql = "SELECT cid_id, description, cid_name, cid_num, dest, variables FROM setcid ORDER BY description ";
    $results = $db->getAll($sql, DB_FETCHMODE_ASSOC);
    if($db->IsError($results)) {
        die_tlaniapbx($results->getMessage()."<br><br>Error selecting from setcid");
    }
    return $results;
}

function setcid_destinations() {
    global $module_page;
    $extens = array();

    // no tiene sentido apuntar a otro callerid (y puede ser un bucle infinito)
    if ($module_page == 'setcid') {
        return false;
    }

    // devuelve un arreglo asociativo con el destino y la descripción
    foreach (setcid_list() as $row) {
        $extens[] = array('destination' => 'app-setcid,' . $row['cid_id'] . ',1', 'description' => $row['description']);
    }
    return $extens;
}

function setcid_get($cid_id) {
    global $db;
    $sql = "SELECT cid_id, description, cid_name, cid_num, dest, variables FROM setcid WHERE cid_id = ".$db->escapeSimple($cid_id);
    $row = $db->getRow($sql, DB_FETCHMODE_ASSOC);
    if($db->IsError($row)) {
        die_tlaniapbx($row->getMessage()."<br><br>Error selecting row from setcid");
    }

    return $row;
}

function setcid_add($description, $cid_name, $cid_num, $dest, $variables) {
    global $db;
    $sql = "INSERT INTO setcid (description, cid_name, cid_num, variables, dest) VALUES (".
        "'".$db->escapeSimple($description)."', ".
        "'".$db->escapeSimple($cid_name)."', ".
        "'".$db->escapeSimple($cid_num)."', ".
        "'".$db->escapeSimple($variables)."',".
        "'".$db->escapeSimple($dest)."')";
    $result = $db->query($sql);
    if($db->IsError($result)) {
        die_tlaniapbx($result->getMessage().$sql);
    }
}

function setcid_delete($cid_id) {
    global $db;
    $sql = "DELETE FROM setcid WHERE cid_id = ".$db->escapeSimple($cid_id);
    $result = $db->query($sql);
    if($db->IsError($result)) {
        die_tlaniapbx($result->getMessage().$sql);
    }
}

function setcid_edit($cid_id, $description, $cid_name, $cid_num, $dest, $variables) {
    global $db;
    $sql = "UPDATE setcid SET ".
        "description = '".$db->escapeSimple($description)."', ".
        "cid_name = '".$db->escapeSimple($cid_name)."', ".
        "cid_num = '".$db->escapeSimple($cid_num)."', ".
        "variables = '".$db->escapeSimple($variables)."', ".
        "dest = '".$db->escapeSimple($dest)."' ".
        "WHERE cid_id = ".$db->escapeSimple($cid_id);
    $result = $db->query($sql);
    if($db->IsError($result)) {
        die_tlaniapbx($result->getMessage().$sql);
    }
}



//----------------------------------------------------------------------------
// Funciones del Registro de Destinos Dinámicos y del Registro de Grabaciones

function setcid_check_destinations($dest=true) {
    global $active_modules;

    $destlist = array();
    if (is_array($dest) && empty($dest)) {
        return $destlist;
    }
    $sql = "SELECT cid_id, description, dest FROM setcid ";
    if ($dest !== true) {
        $sql .= "WHERE dest in ('".implode("','",$dest)."')";
    }
    $results = sql($sql,"getAll",DB_FETCHMODE_ASSOC);

    $type = isset($active_modules['setcid']['type'])?$active_modules['setcid']['type']:'setup';

    foreach ($results as $result) {
        $thisdest = $result['dest'];
        $thisid   = $result['cid_id'];
        $destlist[] = array(
            'dest' => $thisdest,
            'description' => 'Set CallerID: '.$result['description'],
            'edit_url' => 'config.php?display=setcid&type=tool&extdisplay='.urlencode($thisid),
        );
    }
    return $destlist;
}

function setcid_getdest($id) {
    return array("app-setcid,$id,1");
}

function setcid_getdestinfo($dest) {
    if (substr(trim($dest),0,11) == 'app-setcid,') {
        $grp = explode(',',$dest);
        $id = $grp[1];
        $thiscid = setcid_get($id);
        if (empty($thiscid)) {
            return array();
        } else {
            return array('description' => sprintf(__("Set CallerID %s: "),$thiscid['description']),
                         'edit_url' => 'config.php?display=setcid&extdisplay='.urlencode($id),
                                  );
        }
    } else {
        return false;
    }
}

?>
