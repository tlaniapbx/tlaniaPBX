<?php /* $Id */
/*
 * Tlania PBX
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Modified by Tlania: product name changed to Tlania; comments translated to Spanish.
 * Modifications Copyright (c) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: Copyright 2013 Schmooze Com Inc.
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
if (!defined('TLANIAPBX_IS_AUTH')) { die('No direct script access allowed'); }
//    License for all code of this IssabelPBX module can be found in the license file inside the module directory
//    Copyright 2013 Schmooze Com Inc.
//
function queuemetrics_hookGet_config($engine) {
    global $ext;
    global $db;

    switch($engine) {
        case "asterisk":

            $ivr_logging = queuemetrics_get_details('ivr_logging');
            if ($ivr_logging['value'] == 'true') {

                //obtiene todos los ivrs
                $ivrlist = ivr_get_details(); 
                if(is_array($ivrlist)) {

                    foreach($ivrlist as $item) {
                        //inserta en el ivr para establecer la variable de selección del ivr y agrega al valor si ya está definido
                        $context = 'ivr-'.$item['id'];

                        //obtiene la selección del ivr
                        $ivrentrieslist = ivr_get_entries($item['id']);
                        if (is_array($ivrentrieslist)) {

                            foreach($ivrentrieslist as $selection) {
                                //inserta en la selección del ivr
                                $ext->splice($context, $selection['selection'], 'ivrsel-'.$selection['selection'], new ext_setvar("IVRSELECTION", '${EXTEN}|${IVR_CONTEXT}'));
                                $ext->splice($context, $selection['selection'], 'ivrsel-'.$selection['selection'], new ext_queuelog('NONE','${UNIQUEID}','NONE','INFO', 'IVRAPPEND|${IVRSELECTION}'));
                            }
                        }
                    }
                }
            }
        break;
    }
}

function queuemetrics_configpageinit($pagename) {
        global $currentcomponent;

    $action = isset($_REQUEST['action']) ? $_REQUEST['action'] : '';
        $id = isset($_REQUEST['id']) ? $_REQUEST['id'] : '';
    
        if($pagename == 'queuemetrics'){
                $currentcomponent->addprocessfunc('queuemetrics_configprocess');

            return true;
        }
}

//procesa los argumentos recibidos
function queuemetrics_configprocess(){
        if (isset($_REQUEST['display']) && $_REQUEST['display'] == 'queuemetrics'){
                
        //obtiene las variables
        $get_var = array('ivr_logging');
        
        foreach($get_var as $var){
                        $vars[$var] = isset($_REQUEST[$var])    ? $_REQUEST[$var]               : '';
                }

                $action = isset($_REQUEST['action'])    ? $_REQUEST['action']   : '';

                switch ($action) {
                case 'save':
                    queuemetrics_put_details($vars);
                    needreload();
                    $_SESSION['msg']=base64_encode(_dgettext('amp','Item has been saved'));
                    $_SESSION['msgtype']='success';
                    $_SESSION['msgtstamp']=time();
                    $_REQUEST['action']='edit';
                    redirect_standard();
                    break;
                }
        }
}

function queuemetrics_put_details($options) {
    global $db;
    
    foreach ($options as $key => $item) {
        $data[] = array($key, $item); 
    }

    $sql = $db->prepare('REPLACE INTO queuemetrics_options (`keyword`, `value`) VALUES (?, ?)');
    $ret = $db->executeMultiple($sql, $data);
    
    if($db->IsError($ret)) {
            die_tlaniapbx($ret->getDebugInfo()."\n".$ret->getUserInfo()."\n".$db->last_query);
        }
    return TRUE;
}

function queuemetrics_get_details($keyword = '') {
    global $db;

        $sql = "SELECT * FROM queuemetrics_options";

    if (!empty($keyword)) {
        $sql .= " WHERE `keyword` = '" . $keyword . "'";        
    }

    $res = $db->getAll($sql, DB_FETCHMODE_ASSOC);
        if($db->IsError($res)) {
                die_tlaniapbx($res->getDebugInfo());
        }

        return (isset($keyword) && $keyword != '') ? $res[0] : $res;    
}
?>
