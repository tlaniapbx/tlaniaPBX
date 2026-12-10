<?php
/*
 * Tlania PBX
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Modified by Tlania: product name changed to Tlania.
 * Modifications Copyright (c) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: Copyright 2013 Schmooze Com Inc.
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
if (!defined('TLANIAPBX_IS_AUTH')) { die('No direct script access allowed');}
//	License for all code of this IssabelPBX module can be found in the license file inside the module directory
//	Copyright 2013 Schmooze Com Inc.
//

include_once(dirname(__FILE__) . '/functions.inc/registries.php');
include_once(dirname(__FILE__) . '/functions.inc/geters_seters.php');
include_once(dirname(__FILE__) . '/functions.inc/dialplan.php');
    
/**
 * Errores de captura de un lote de parqueo antes de guardarlo. Revisa solo los campos recibidos.
 * Devuelve la lista de mensajes (vacía si el lote es válido).
 */
function parking_lot_input_errors($vars) {
    $errors = array();
    if (isset($vars['parkext']) && !ctype_digit(trim((string)$vars['parkext']))) {
        $errors[] = __('Parking Lot Extension must be a number.');
    }
    if (isset($vars['parkpos']) && !ctype_digit(trim((string)$vars['parkpos']))) {
        $errors[] = __('Parking Lot Starting Position must be a number.');
    }
    if (isset($vars['numslots']) && (!ctype_digit(trim((string)$vars['numslots'])) || (int)$vars['numslots'] < 1)) {
        $errors[] = __('Number of Slots must be a whole number of 1 or more.');
    }
    return $errors;
}

function parking_views($view,$data) {
    return load_view(dirname(__FILE__).'/views/'.$view.'.php',$data);
}

function parking_delete($id) {
    global $db;
    $sql = "DELETE FROM parkplus WHERE id = ".$db->escapeSimple($id);
    $result = $db->query($sql);
    if($db->IsError($result)) {
        die_tlaniapbx($result->getMessage().$sql);
    }
}
