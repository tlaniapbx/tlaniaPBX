<?php /* $Id */
/*
 * Tlania PBX
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Modified by Tlania: product name changed to Tlania; comments translated to Spanish; ported to PHP 8.5 and Asterisk 24; security and SQL fixes.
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
function timeconditions_getdest($exten) {
    return array('timeconditions,'.$exten.',1');
}

function timeconditions_getdestinfo($dest) {
    global $active_modules;

    if (substr(trim($dest),0,15) == 'timeconditions,') {
        $exten = explode(',',$dest);
        $exten = $exten[1];
        $thisexten = timeconditions_get($exten);
        if (empty($thisexten)) {
            return array();
        } else {
            //$type = isset($active_modules['announcement']['type'])?$active_modules['announcement']['type']:'setup';
            return array('description' => sprintf(__("Time Condition: %s"),$thisexten['displayname']),
                'edit_url' => 'config.php?display=timeconditions&itemid='.urlencode($exten),
            );
        }
    } else {
        return false;
    }
}

// devuelve un arreglo asociativo con las claves 'destination' y 'description'
function timeconditions_destinations() {
    //obtener la lista de timeconditions
    $results = timeconditions_list(true);

    // devolver un arreglo asociativo con destino y descripción
    if (isset($results)) {
        foreach($results as $result){
            $extens[] = array('destination' => 'timeconditions,'.$result['timeconditions_id'].',1', 'description' => $result['displayname']);
        }
        return $extens;
    } else {
        return null;
    }
}

/* Caracteres permitidos en un número de teléfono entregado a un comando System(): dígitos
   y los símbolos marcables. La llamada System() de schedtc.php más abajo aplica la
   misma lista blanca en tiempo de ejecución del dialplan mediante FILTER(). */
function timeconditions_safe_number($value) {
    return preg_replace('/[^0-9+*#]/', '', (string)$value);
}

/*
Genera el dialplan de las condiciones de tiempo
Lo invocamos con retrieve_conf
*/
function timeconditions_get_config($engine) {
    global $ext;  // ¿es esta la mejor forma de pasar esto?
    global $conferences_conf;
    global $amp_conf;

    switch($engine) {
    case "asterisk":
        $DEVSTATE = $amp_conf['AST_FUNC_DEVICE_STATE'];
        $timelist = timeconditions_list(true);
        if(is_array($timelist)) {
            $context = 'timeconditions';
            $fc_context = 'timeconditions-toggles';
            $got_code_autoreset = false;
            $need_maint = false;
            $interval = isset($amp_conf['TCINTERVAL']) && ctype_digit($amp_conf['TCINTERVAL']) ? $amp_conf['TCINTERVAL'] : '60';

            if ($amp_conf['TCMAINT']) {
                $maint_context = 'tc-maint';
                $ext->add($maint_context, 's', '', new ext_set('CDR_PROP(disable)', '1'));
                $ext->add($maint_context, 's', '', new ext_set("TCMAINT",'RETURN'));
            }

            foreach($timelist as $item) {
                // agregar dialplan
                // nótese que no hace falta agregar la 2.ª opción opcional true; gotoiftime convertirá '|' en ',' para 1.6+
                $times = timeconditions_timegroups_get_times($item['time']);
                $time_id = $item['timeconditions_id'];

                if (is_array($times)) {
                    foreach ($times as $time) {
                        $ext->add($context, $time_id, '', new ext_gotoiftime($time[1],'truestate'));
                    }
                }
                $ext->add($context, $time_id, 'falsestate', new ext_gotoif('$["${DB(TC/'.$time_id.'):0:4}" = "true"]','truegoto'));
                $ext->add($context, $time_id, '', new ext_execif('$["${DB(TC/'.$time_id.')}" = "false"]','Set',"DB(TC/$time_id)="));
                $skip_dest = 'falsegoto';
                if ($amp_conf['USEDEVSTATE']) {
                    $ext->add($context, $time_id, $skip_dest, new ext_set("$DEVSTATE(Custom:TC$time_id)",'INUSE'));
                    $ext->add($context, $time_id, '', new ext_execif('$["${DB(TC/'.$time_id.')}" = "false_sticky"]','Set',$DEVSTATE.'(Custom:TCSTICKY${ARG1})=INUSE'));
                    $skip_dest = '';
                }
                $ext->add($context, $time_id, $skip_dest, new ext_gotoif('$["${TCMAINT}"!="RETURN"]',$item['falsegoto']));
                $ext->add($context, $time_id, '', new ext_set("TCSTATE",'false'));
                $ext->add($context, $time_id, '', new ext_set("TCOVERRIDE",'${IF($["${DB(TC/'.$time_id.'):0:5}" = "false"]?true:false)}'));
                $ext->add($context, $time_id, '', new ext_return(''));

                $ext->add($context, $time_id, 'truestate', new ext_gotoif('$["${DB(TC/'.$time_id.'):0:5}" = "false"]','falsegoto'));
                $ext->add($context, $time_id, '', new ext_execif('$["${DB(TC/'.$time_id.')}" = "true"]','Set',"DB(TC/$time_id)="));
                $skip_dest = 'truegoto';
                if ($amp_conf['USEDEVSTATE']) {
                    $ext->add($context, $time_id, $skip_dest, new ext_set("$DEVSTATE(Custom:TC$time_id)",'NOT_INUSE'));
                    $ext->add($context, $time_id, '', new ext_execif('$["${DB(TC/'.$time_id.')}" = "true_sticky"]','Set',$DEVSTATE.'(Custom:TCSTICKY${ARG1})=INUSE'));
                    $skip_dest = '';
                }
                $ext->add($context, $time_id, $skip_dest, new ext_gotoif('$["${TCMAINT}"!="RETURN"]',$item['truegoto']));
                $ext->add($context, $time_id, '', new ext_set("TCSTATE",'true'));
                $ext->add($context, $time_id, '', new ext_set("TCOVERRIDE",'${IF($["${DB(TC/'.$time_id.'):0:4}" = "true"]?true:false)}'));
                $ext->add($context, $time_id, '', new ext_return(''));

                $fcc = new featurecode('timeconditions', 'toggle-mode-'.$time_id);
                $c = $fcc->getCodeActive();
                unset($fcc);
                if ($c != '') {
                    $got_code_autoreset = true;
                    if ($amp_conf['USEDEVSTATE']) {
                        $ext->addHint($fc_context, $c, 'Custom:TC'.$time_id);
                    }
                    $ext->add($fc_context, $c, '', new ext_macro('user-callerid'));
                    $ext->add($fc_context, $c, '', new ext_macro('toggle-tc', $time_id));
                    $ext->add($fc_context, $c, '', new ext_hangup());

                    // Si se usan hints queremos conservar el actual; si no, solo hay que actualizar si está
                    // actualmente anulado
                    //
                    // Si no hay horarios esto es puramente manual y no necesita actualizarse
                    //
                    if ($amp_conf['TCMAINT'] && is_array($times) && count($times)) {
                        $need_maint = true;
                        if ($amp_conf['USEDEVSTATE']) {
                            $ext->add($maint_context, 's', '', new ext_gosub('1', $time_id, $context));
                        } else {
                            $ext->add($maint_context, 's', '', new ext_gosubif('$["${DB(TC/'.$time_id.')}" != ""]',"$context,$time_id,1"));
                        }
                    }

                }
            }

            $fcc = new featurecode('timeconditions', 'toggle-mode-all');
            $c = $fcc->getCodeActive();
            unset($fcc);
            if ($c) {
                $ext->add($fc_context, $c, '', new ext_goto($fc_context.',${EXTEN}*${AMPUSER},1'));

                $userFCs = array();
                /*
                if ($bmo && $bmo->Cos && $bmo->Cos->isLicensed()) {
                    $cos = $bmo->Cos;
                } else if (function_exists('cos_islicenced') && cos_islicenced()) {
                    $cos = Cos::create();
                }

                if ($cos) {
                    $allCos = $cos->getAllCos();
                    foreach ($allCos as $cos_name) {
                        $all = $cos->getAll($cos_name);

                        foreach ($all['members'] as $key => $val) {
                            $userFCs[$key] = array_merge(($userFCs[$key] ? $userFCs[$key] : array()), $all['fcallow']);
                        }
                    }
                }
                 */

                $users = core_users_list() ?: array();
                foreach ($users as $user) {
                    $exten = $user[0];

                    $indexes = '';
                    $hint = '';
                    foreach ($timelist as $item) {
                        $time_id = $item['timeconditions_id'];

                        if (count($userFCs) > 1 && (!isset($userFCs[$exten]) || !isset($userFCs[$exten]['toggle-mode-' . $time_id]))) {
                            continue;
                        }
                        $indexes.= '&' . $time_id;
                        $hint.= '&Custom:TC' . $time_id;
                    }
                    $indexes = ltrim($indexes, '&');
                    $hint = ltrim($hint, '&');

                    if ($amp_conf['USEDEVSTATE']) {
                        $ext->addHint($fc_context, $c . '*' . $exten, $hint);
                    }

                    if (strlen($indexes) == 0) {
                        $ext->add($fc_context, $c . '*' . $exten, '', new ext_hangup(''));
                        continue;
                    }

                    $ext->add($fc_context, $c . '*' . $exten, '', new ext_macro('toggle-tc', $indexes));
                }
            }

            if ($amp_conf['TCMAINT']) {

                // Si no hubo mantenimiento que hacer, no reprogramar el archivo de llamada
                //
                if ($need_maint) {
                    // CALLERID(number) lo controla el llamante: limitarlo a la
                    // lista blanca de timeconditions_safe_number() antes de que schedtc.php
                    // se ejecute mediante System()
                    $ext->add($maint_context, 's', '', new ext_system($amp_conf['ASTVARLIBDIR']."/bin/schedtc.php $interval ".$amp_conf['ASTSPOOLDIR'].'/outgoing ${FILTER(0-9+*#,${CALLERID(number)})}'));
                }
                $ext->add($maint_context, 's', '', new ext_answer());
                $ext->add($maint_context, 's', '', new ext_hangup());
            }

            if ($got_code_autoreset) {
                $ext->add($fc_context, 'h', '', new ext_hangup());

                $ext->addInclude('from-internal-additional', $fc_context, _dgettext('timeconditions','Time Conditions')); // Agregar el include desde from-internal
                $m_context = 'macro-toggle-tc';

                $ext->add($m_context, 's', '', new ext_setvar('INDEXES', '${ARG1}'));
                $ext->add($m_context, 's', '', new ext_setvar('TCMAINT','RETURN'));
                $ext->add($m_context, 's', '', new ext_setvar('TCSTATE', 'false'));

                $ext->add($m_context, 's', '', new ext_setvar('LOOPCNT', '${FIELDQTY(INDEXES,&)}'));
                $ext->add($m_context, 's', '', new ext_setvar('ITER', '1'));
                $ext->add($m_context, 's', 'begin1', new ext_setvar('INDEX', '${CUT(INDEXES,&,${ITER})}'));

                $ext->add($m_context, 's', '', new ext_gosub('1', '${INDEX}', $context));
                $ext->add($m_context, 's', '', new ext_setvar('TCSTATE_${INDEX}', '${TCSTATE}'));
                $ext->add($m_context, 's', '', new ext_execif('$["${TCOVERRIDE}" = "true"]','Set','OVERRIDE=true'));

                $ext->add($m_context, 's', 'end1', new ext_setvar('ITER', '$[${ITER} + 1]'));
                $ext->add($m_context, 's', '', new ext_gotoif('$[${ITER} <= ${LOOPCNT}]', 'begin1'));

                $ext->add($m_context, 's', '', new ext_setvar('LOOPCNT', '${FIELDQTY(INDEXES,&)}'));
                $ext->add($m_context, 's', '', new ext_setvar('ITER', '1'));
                $ext->add($m_context, 's', 'begin2', new ext_setvar('INDEX', '${CUT(INDEXES,&,${ITER})}'));

                $ext->add($m_context, 's', '', new ext_set('DB(TC/${INDEX})', '${IF($["${OVERRIDE}" = "true"]?:${IF($["${TCSTATE_${INDEX}}" == "true"]?false:true)})}'));
                $ext->add($m_context, 's', '', new ext_gosub('1', '${INDEX}', $context));

                $ext->add($m_context, 's', 'end2', new ext_setvar('ITER', '$[${ITER} + 1]'));
                $ext->add($m_context, 's', '', new ext_gotoif('$[${ITER} <= ${LOOPCNT}]', 'begin2'));

                if ($amp_conf['TCMAINT']) {
                    $ext->add($m_context, 's', '', new ext_gotoif('$["${STAT(e,'.$amp_conf['ASTSPOOLDIR'].'/outgoing/schedtc.0.call)}"="1" | "${STAT(e,'.$amp_conf['ASTSPOOLDIR'].'/outgoing/schedtc.1.call)}"="1"]','playback'));
                    $ext->add($m_context, 's', '', new ext_system($amp_conf['ASTVARLIBDIR']."/bin/schedtc.php $interval ".$amp_conf['ASTSPOOLDIR'].'/outgoing 0'));
                }

                if ($amp_conf['FCBEEPONLY']) {
                    $ext->add($m_context, 's', 'playback', new ext_playback('beep'));
                } else {
                    $ext->add($m_context, 's', 'playback', new ext_playback('beep&silence/1&time&${IF($["${TCSTATE}" = "true"]?de-activated:activated)}'));
                }
            }
            if ($need_maint) {
                    /* 
                    Ahora hay que asegurar que haya un archivo de llamada activo y, si no, lanzar uno.
                    Habilitar el feature code también lo hace, pero esto asegura que si
                    se usan hints, los hints se mantengan. (Así, si no se usan hints, esto no se
                    ejecuta hasta que un feature code lo requiere).

                    Si need_maint es false, no hay nada que actualizar, así que no iniciar
                    */
                if ($amp_conf['USEDEVSTATE'] && $amp_conf['TCMAINT']) {
                    $cf_0 = $amp_conf['ASTSPOOLDIR'].'/outgoing/schedtc.0.call';
                    $cf_1 = $amp_conf['ASTSPOOLDIR'].'/outgoing/schedtc.1.call';
                    if (!file_exists($cf_0) && !file_exists($cf_1)) {
                        exec($amp_conf['ASTVARLIBDIR'] . '/bin/schedtc.php 60 ' . $amp_conf['ASTSPOOLDIR'] . '/outgoing 0',$output,$ret_code);
                        if ($ret_code != 0) {
                            error(__("Unable to initiate Time Conditions call file with schedtc.php: $ret_code"));
                        }
                    }
                }
            }
        }
        break;
    }
}

function timeconditions_check_destinations($dest=true) {
    global $active_modules;

    $destlist = array();
    if (is_array($dest) && empty($dest)) {
        return $destlist;
    }
    $sql = "SELECT timeconditions_id, displayname, truegoto, falsegoto FROM timeconditions ";
    if ($dest !== true) {
        $sql .= "WHERE (truegoto in ('".implode("','",$dest)."') ) OR (falsegoto in ('".implode("','",$dest)."') )";
    }
    $results = sql($sql,"getAll",DB_FETCHMODE_ASSOC);

    $type = isset($active_modules['timeconditions']['type'])?$active_modules['timeconditions']['type']:'setup';

    foreach ($results as $result) {
        $thisdest    = $result['truegoto'];
        $thisid      = $result['timeconditions_id'];
        $description = sprintf(__("Time Condition: %s"),$result['displayname']);
        $thisurl     = 'config.php?display=timeconditions&itemid='.urlencode($thisid);
        if ($dest === true || $dest[0] == $thisdest) {
            $destlist[] = array(
                'dest' => $thisdest,
                'description' => $description . '('.__('true goto').')',
                'edit_url' => $thisurl,
            );
        }
        $thisdest = $result['falsegoto'];
        if ($dest === true || $dest[0] == $thisdest) {
            $destlist[] = array(
                'dest' => $thisdest,
                'description' => $description . '('.__('false goto').')',
                'edit_url' => $thisurl,
            );
        }
    }
    return $destlist;
}

function timeconditions_change_destination($old_dest, $new_dest) {
    $sql = 'UPDATE timeconditions SET truegoto = "' . $new_dest . '" WHERE truegoto = "' . $old_dest . '"';
    sql($sql, "query");

    $sql = 'UPDATE timeconditions SET falsegoto = "' . $new_dest . '" WHERE falsegoto = "' . $old_dest . '"';
    sql($sql, "query");
}


function timeconditions_list($getall=false) {
    $results = sql("SELECT * FROM timeconditions ORDER BY priority ASC","getAll",DB_FETCHMODE_ASSOC);
    if(is_array($results)){
        foreach($results as $result){
            // comprobar si hay una coincidencia de departamento para el usuario AMP actual.
            if ($getall || checkDept($result['deptname'])){
                // devolver el destino del dialplan de este elemento y la descripción
                $allowed[] = $result;
            }
        }
    }
    if (isset($allowed)) {
        return $allowed;
    } else {
        return null;
    }
}

function timeconditions_get($id){
    global $astman;
    //obtener todas las variables de la timecondition
    $results = sql("SELECT * FROM timeconditions WHERE timeconditions_id = '$id'","getRow",DB_FETCHMODE_ASSOC);

    $fcc = new featurecode('timeconditions', 'toggle-mode-'.$id);
    $c = $fcc->getCodeActive();
    $results['tcval'] = $fcc->getCode();
    unset($fcc);
    if ($c == '') {
        $results['tcstate'] = false;
        $results['tccode'] = false;
    } else {
        $results['tccode'] = $c;
        if ($astman != null) {
            $results['tcstate'] = timeconditions_get_state($id);
        } else {
            die_tlaniapbx("No manager connection, can't get Time Condition State");
        }
    }
    return $results;
}

function timeconditions_del($id){
    global $astman,$amp_conf;

    // eliminar todos los feature codes del eliminado y de todo lo que esté por encima
    $results = sql("SELECT timeconditions_id FROM timeconditions WHERE timeconditions_id>=\"$id\"","getAll",DB_FETCHMODE_ASSOC);
    if(is_array($results)){
        foreach($results as $result){
            $subid   = $result['timeconditions_id'];
            $fcc  = new featurecode('timeconditions', 'toggle-mode-'.$subid);
            $fcc->delete();
            unset($fcc);
            if ($astman != null) {
                $astman->database_del("TC",$subid);
            }
        }
    }

    // eliminar la entrada real de la bd
    $results = sql("DELETE FROM timeconditions WHERE timeconditions_id = \"$id\"","query");

    // reindexar tras eliminar la entrada de la BD 
    $results = sql("UPDATE timeconditions SET timeconditions_id=timeconditions_id-1 WHERE timeconditions_id>\"$id\"","query");

    // recrear los feature codes
    $autoincrement=1;
    $results = sql("SELECT timeconditions_id,displayname FROM timeconditions","getAll",DB_FETCHMODE_ASSOC);
    if(is_array($results)){
        foreach($results as $result){
            $autoincrement++;
            $id   = $result['timeconditions_id'];
            $name = $result['displayname'];
            $fcc  = new featurecode('timeconditions', 'toggle-mode-'.$id);
            $fcc->delete();
            unset($fcc);
            if ($astman != null) {
                $astman->database_del("TC",$id);
            }
            timeconditions_create_fc($id, $name);
        }
    }
    // establecer autoincrement
    if(preg_match("/qlite/",$amp_conf["AMPDBENGINE"]))  {
        $autoincrement--;
        $results = sql("UPDATE sqlite_sequence SET seq=$autoincrement WHERE name='timeconditions'");
    } else {
        $results = sql("ALTER TABLE timeconditions AUTO_INCREMENT=$autoincrement");
    }
}

//obsoleto, manejado en el módulo timegroups
function timeconditions_get_time( $hour_start, $minute_start, $hour_finish, $minute_finish, $wday_start, $wday_finish, $mday_start, $mday_finish, $month_start, $month_finish) {

    //----- Proceso del intervalo de hora ----
    //
    if ($minute_start == '-') {
        $time_minute_start = "*";
    } else {
        $time_minute_start = sprintf("%02d",$minute_start);
    }
    if ($minute_finish == '-') {
        $time_minute_finish = "*";
    } else {
        $time_minute_finish = sprintf("%02d",$minute_finish);
    }
    if ($hour_start == '-') {
        $time_hour_start = '*';
    } else {
        $time_hour_start = sprintf("%02d",$hour_start) . ':' . $time_minute_start;
    }
    if ($hour_finish == '-') {
        $time_hour_finish = '*';
    } else {
        $time_hour_finish = sprintf("%02d",$hour_finish) . ':' . $time_minute_finish;
    }
    if ($time_hour_start == $time_hour_finish) {
        $time_hour = $time_hour_start;
    } else {
        $time_hour = $time_hour_start . '-' . $time_hour_finish;
    }

    //----- Proceso del intervalo de día de la semana -----
    //
    if ($wday_start == '-') {
        $time_wday_start = '*';
    } else {
        $time_wday_start = $wday_start;
    }
    if ($wday_finish == '-') {
        $time_wday_finish = '*';
    } else {
        $time_wday_finish = $wday_finish;
    }
    if ($time_wday_start == $time_wday_finish) {
        $time_wday = $time_wday_start;
    } else {
        $time_wday = $time_wday_start . '-' . $time_wday_finish;
    }

    //----- Proceso del intervalo de día del mes -----
    //
    if ($mday_start == '-') {
        $time_mday_start = '*';
    } else {
        $time_mday_start = $mday_start;
    }
    if ($mday_finish == '-') {
        $time_mday_finish = '*';
    } else {
        $time_mday_finish = $mday_finish;
    }
    if ($time_mday_start == $time_mday_finish) {
        $time_mday = $time_mday_start;
    } else {
        $time_mday = $time_mday_start . '-' . $time_mday_finish;
    }

    //----- Proceso del intervalo de mes -----
    //
    if ($month_start == '-') {
        $time_month_start = '*';
    } else {
        $time_month_start = $month_start;
    }
    if ($month_finish == '-') {
        $time_month_finish = '*';
    } else {
        $time_month_finish = $month_finish;
    }
    if ($time_month_start == $time_month_finish) {
        $time_month = $time_month_start;
    } else {
        $time_month = $time_month_start . '-' . $time_month_finish;
    }
    $time = $time_hour . '|' . $time_wday . '|' . $time_mday . '|' . $time_month;
    return $time;
}

function timeconditions_get_state($id) {
    global $astman;

    return $astman->database_get("TC", $id);
}

function timeconditions_set_state($id, $state) {
    global $astman;
    global $amp_conf;

    if ($astman != null) {
        switch ($state) {
        case 'auto':
        case '':
            $state = '';
            $blf = 'NOT_INUSE';
            $sticky = 'NOT_INUSE';
            break;
        case 'true':
            $blf = 'NOT_INUSE';
            $sticky = 'NOT_INUSE';
            break;
        case 'true_sticky':
            $blf = 'NOT_INUSE';
            $sticky = 'INUSE';
            break;
        case 'false':
            $blf = 'INUSE';
            $sticky = 'NOT_INUSE';
            break;
        case 'false_sticky':
            $blf = 'INUSE';
            $sticky = 'INUSE';
            break;
        default:
            $state = false;
            break;
        }

        if ($state !== false) {
            $astman->database_put("TC", $id, $state);

            $DEVSTATE = $amp_conf['AST_FUNC_DEVICE_STATE'];
            if ($DEVSTATE) {
                $astman->set_global($DEVSTATE . "(Custom:TC" . $id . ")", $blf);
                $astman->set_global($DEVSTATE . "(Custom:TCSTICKY" . $id . ")", $sticky);
            }
        }
    } else {
        die_tlaniapbx("No manager connection, can't update Time Condition State");
    }
}

/*
 */
function timeconditions_create_fc($id, $displayname='') {
    $fcc = new featurecode('timeconditions', 'toggle-mode-'.$id);
    if ($displayname) {
        $fcc->setDescription("$id: $displayname");
    } else {
        $fcc->setDescription($id.__(": Time Condition Override"));
    }
    $fcc->setDefault('*27'.$id);
    $fcc->setProvideDest();
    $fcc->update();
    unset($fcc);

    timeconditions_set_state($id, '');
}

function timeconditions_add($post){
    global $db;
    global $amp_conf;

    $displayname = $db->escapeSimple($post['displayname']);
    $time = $db->escapeSimple($post['time']);
    $falsegoto = $db->escapeSimple($post[$post['goto1']]);
    $truegoto = $db->escapeSimple($post[$post['goto0']]);
    $deptname = $db->escapeSimple($post['deptname']);
    $generate_hint = '1';

    if($displayname == '') {
        $displayname = "unnamed";
    }
    $results = sql("INSERT INTO timeconditions (displayname,time,truegoto,falsegoto,deptname,generate_hint) values (\"$displayname\",\"$time\",\"$truegoto\",\"$falsegoto\",\"$deptname\",\"$generate_hint\")");
    $id = $db->insert_id();
    timeconditions_create_fc($id, $displayname);
    return $id;
}

function timeconditions_edit($id,$post){
    global $db;

    $id = $db->escapeSimple($id);
    $displayname = $db->escapeSimple($post['displayname']);
    $time = $db->escapeSimple($post['time']);
    $falsegoto = $db->escapeSimple($post[$post['goto1']]);
    $truegoto = $db->escapeSimple($post[$post['goto0']]);
    $deptname = $db->escapeSimple($post['deptname']);
    $generate_hint = '1';

    if(empty($displayname)) {
        $displayname = "unnamed";
    }
    $results = sql("UPDATE timeconditions SET displayname = \"$displayname\", time = \"$time\", truegoto = \"$truegoto\", falsegoto = \"$falsegoto\", deptname = \"$deptname\", generate_hint = \"$generate_hint\"  WHERE timeconditions_id = \"$id\"");

    if (isset($post['tcstate_new']) && $post['tcstate_new'] != 'unchanged') {
        timeconditions_set_state($id, $post['tcstate_new']);
    }

    $fcc = new featurecode('timeconditions', 'toggle-mode-'.$id);
    if ($displayname) {
        $fcc->setDescription("$id: $displayname");
    } else {
        $fcc->setDescription($id.__(": Time Condition Override"));
    }
    $fcc->update();
    unset($fcc);
}

function timeconditions_timegroups_usage($group_id) {

    $results = sql("SELECT timeconditions_id, displayname FROM timeconditions WHERE time = '$group_id'","getAll",DB_FETCHMODE_ASSOC);
    if (empty($results)) {
        return array();
    } else {
        foreach ($results as $result) {
            $usage_arr[] = array(
                "url_query" => "display=timeconditions&extdisplay=".$result['timeconditions_id'],
                "description" => $result['displayname'],
            );
        }
        return $usage_arr;
    }
}


function timeconditions_timegroups_list_usage($timegroup_id) {
    global $active_modules;
    $full_usage_arr = array();

    foreach(array_keys($active_modules) as $mod) {
        $function = $mod."_timegroups_usage";
        if (function_exists($function)) {
            $timegroup_usage = $function($timegroup_id);
            if (!empty($timegroup_usage)) {
                $full_usage_arr = array_merge($full_usage_arr, $timegroup_usage);
            }
        }
    }
    return $full_usage_arr;
}

/*
Las siguientes funciones están disponibles para otros módulos.

function timeconditions_timegroups_add_group($description,$times=null) devuelve el id insertado
    espera un arreglo de horarios, cada uno un arreglo asociativo
    Array ( [0] => Array ( [hour_start] => - [minute_start] => - [hour_finish] => -
    [minute_finish] => - [wday_start] => - [wday_finish] => - [mday_start] => -
    [mday_finish] => - [month_start] => - [month_finish] => - ) )

function timeconditions_timegroups_add_group_timestrings($description,$times=null) devuelve el id insertado
    alternativa a la anterior. espera un arreglo de cadenas de tiempo en lugar de un arreglo asociativo de horas, minutos, etc.

function timeconditions_timegroups_list_groups()
    devuelve un arreglo de id y descripciones de los grupos de tiempo definidos por el usuario
    el arreglo contiene los índices 0 y 1 para el rnav y valor y texto asociativos para los select

function timeconditions_timegroups_get_times($timegroup)
    devuelve un arreglo de id y cadena de tiempo de las selecciones de horario del usuario para el timegroup seleccionado

function timeconditions_timegroups_buildtime( $hour_start, $minute_start, $hour_finish, $minute_finish, $wday_start, $wday_finish, $mday_start, $mday_finish, $month_start, $month_finish)
    nunca debería ser necesaria en otro módulo, ya que este módulo debe ser el único lugar que crea la cadena de tiempo, pues devuelve la cadena a otros módulos.

function timeconditions_timegroups_drawtimeselects($name, $time, $displayname)
    nunca debería ser necesaria en otro módulo, ya que este módulo debe ser el único lugar que dibuja los select de tiempo
 */

//lista los grupos de tiempo definidos por el usuario
function timeconditions_timegroups_list_groups() {
    global $db;
    $tmparray = array();

    $sql = "SELECT id, description FROM timegroups_groups ORDER BY description";
    $results = $db->getAll($sql);
    if(DB::IsError($results)) {
        $results = null;
    }
    foreach ($results as $val) {
        $tmparray[] = array($val[0], $val[1], "value" => $val[0], "text" => $val[1]);
    }
    return $tmparray;
}

//---------------------------------------------

//auxiliar de la página timegroups
//usamos estilos gui, por lo que hay muy poco en la página
//la página timegroups se usa para crear la cadena de tiempo
//que usarán otros módulos para gotoif, includes o la función IFTIME
function timeconditions_timegroups_configpageinit($dispnum) {
    global $currentcomponent;

    switch ($dispnum) {
    case 'timegroups':
        $currentcomponent->addguifunc('timeconditions_timegroups_configpageload');
        $currentcomponent->addprocessfunc('timeconditions_timegroups_configprocess', 5);
        break;
    }
}

//renderizar realmente la página timegroups
function timeconditions_timegroups_configpageload() {
    global $currentcomponent;

    $helptext = __("Creates a group of different date/times that can be used to match on a specific time condition");
    $help = '<div class="infohelp">?<span style="display:none;">'.$helptext.'</span></div>';

    $descerr = __("Description must be alpha-numeric, and may not be left blank");
    $extdisplay = isset($_REQUEST['extdisplay'])?$_REQUEST['extdisplay']:null;
    $action= isset($_REQUEST['action'])?$_REQUEST['action']:null;
    if ($action == 'del') {
        $currentcomponent->addguielem('_top', new gui_pageheading('title', __("Time Group").": $extdisplay".__(" deleted!"), false), 0);
        unset($extdisplay);
    }
    //hay que obtener el nombre/tipo de página dinámicamente
    $query = ($_SERVER['QUERY_STRING'])?$_SERVER['QUERY_STRING']:'type=setup&display=timegroups&extdisplay='.$extdisplay;
    $delURL = $_SERVER['PHP_SELF'].'?'.$query.'&action=del';
    $info = '';
    if (!$extdisplay) {
        $currentcomponent->addguielem('_top', new gui_pageheading('title', __("Add Time Group"), false, $help), 0);
        $currentcomponent->addguielem(__("Time Group"), new gui_textbox('description', '', __("Description"), __("This will display as the name of this Time Group."), '!isAlphanumeric() || isWhitespace()', $descerr, false), 3);
    } else {

        $langparts = preg_split("/_/",$_COOKIE['lang']);
        $curlang = strtolower($langparts[0]);

        $countries=array();
        if(($fp = fopen("countries.csv","r",TRUE)) !== FALSE) {
            while (($data = fgetcsv($fp, 1000, ",", "\"", "\\")) !== FALSE) {
                if($data[0]=='Name') { continue; }
                $iso = $curlang.".".strtolower($data[1]);
                $countries[]=array('value'=>$iso,'text'=>$data[0]);
            }
            fclose($fp);
        } 

        $savedtimegroup= timeconditions_timegroups_get_group($extdisplay);
        $timegroup = $savedtimegroup[0];
        $description = $savedtimegroup[1];
        $currentcomponent->addguielem('_top', new gui_hidden('extdisplay', $extdisplay));
        $currentcomponent->addguielem('_top', new gui_pageheading('title', __("Edit Time Group").": $description", false, $help), 0);
        //$tlabel = sprintf(__("Delete Time Group %s"),$extdisplay);
        //$label = '<span><img width="16" height="16" border="0" title="'.$tlabel.'" alt="" src="images/core_delete.png"/>&nbsp;'.$tlabel.'</span>';
        //$currentcomponent->addguielem('_top', new gui_link('del', $label, $delURL, true, false), 0);

        $usage_list = timeconditions_timegroups_list_usage($extdisplay);
        $count = 0;
        $alllinks = '';
        foreach ($usage_list as $link) {
            $label = '<span><i class="fa fa-clock-o mr-1"></i>'.$link['description'].'</span>';
            $timegroup_link = htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES, 'UTF-8').'?'.$link['url_query'];
            $currentcomponent->addguielem(__("Used By"), new gui_link('link'.$count++, $label, $timegroup_link, true, false), 4);
        }

        $fill = new gui_selectbox('countries', $countries, '', __('Country'), __('Select country to retrieve holiday information.'), false, '', false, 'componentSelectSearch');
        $filltext = "<tr><td>".__('Country')."</td><td>".$fill->html_input."</td></tr>";
        $filltext .= '<tr><td colspan="2"><input type="button" id="autofill" class="autofill button is-rounded is-small" value="'.__("Autofill Holiday").'"/></td></tr>';
        $currentcomponent->addguielem(__('Autofill Holiday'), new guielement('test0', $filltext, ''),3);

        $currentcomponent->addguielem(__("Time Group"), new gui_textbox('description', $description, __("Description"), __("This will display as the name of this Time Group."), '', '', false), 4);
        $timelist = timeconditions_timegroups_get_times($extdisplay);
        foreach ($timelist as $val) {
            $timehtml = timeconditions_timegroups_drawtimeselects('times['.$val[0].']',$val[1],$val[2]);
            $timehtml = '<tr><td colspan="2"><table>'.$timehtml.'</table></td></tr>';
            $timehtml .= '<tr><td colspan="2"><input type="button" class="remove_section button is-rounded is-small is-danger" value="'.__("Remove Section and Submit Current Settings").'"/></td></tr>';
            $currentcomponent->addguielem($val[2].' - '.$val[1], new guielement('dest0', $timehtml, ''),5);
        }
    }
    $timehtml = timeconditions_timegroups_drawtimeselects('times[new]',null,'');
    $timehtml = '<tr><td colspan="2"><table>'.$timehtml.'</table></td></tr>';
    $currentcomponent->addguielem(__("New Time"), new guielement('dest0', $timehtml, ''),6);
    $currentcomponent->addguielem('_top', new gui_hidden('action', ($extdisplay ? 'edit' : 'add')));
}

//manejar el botón de envío de la página timegroups
function timeconditions_timegroups_configprocess() {
    $action= isset($_REQUEST['action'])?$_REQUEST['action']:null;
    $timegroup= isset($_REQUEST['extdisplay'])?$_REQUEST['extdisplay']:null;
    $description= isset($_REQUEST['description'])?$_REQUEST['description']:null;
    $times = isset($_REQUEST['times'])?$_REQUEST['times']:null;

    switch ($action) {
    case 'add':
        timeconditions_timegroups_add_group($description,$times);
        $_SESSION['msg']=base64_encode(_dgettext('amp','Item has been added'));
        $_SESSION['msgtype']='success';
        $_SESSION['msgtstamp']=time();
        redirect_standard();
        break;
    case 'edit':
        timeconditions_timegroups_edit_group($timegroup,$description);
        timeconditions_timegroups_edit_times($timegroup,$times);
        $_SESSION['msg']=base64_encode(_dgettext('amp','Item has been saved'));
        $_SESSION['msgtype']='success';
        $_SESSION['msgtstamp']=time();
        redirect_standard('extdisplay');
        break;
    case 'delete':
    case 'del':
        timeconditions_timegroups_del_group($timegroup);
        $_SESSION['msg']=base64_encode(_dgettext('amp','Item has been deleted'));
        $_SESSION['msgtype']='warning';
        $_SESSION['msgtstamp']=time();
        redirect_standard();
        break;
    }
}

//estas son las selecciones de horario del usuario para el timegroup actual
function timeconditions_timegroups_get_times($timegroup, $convert=false) {
    global $db, $version;
    $tmparray = array();

    if ($convert && (!isset($version) || $version == '')) {
        $engineinfo = engine_getinfo();
        $version =  $engineinfo['version'];
    }
    if ($convert) {
        $ast_ge_16 = version_compare($version,'1.6','ge');
    }

    $sql = "SELECT `name` FROM timegroups_details";
    $check = $db->getRow($sql, DB_FETCHMODE_ASSOC);
    if(DB::IsError($check)) {
        $sql = "ALTER TABLE timegroups_details ADD `name` VARCHAR( 100 ) NOT NULL DEFAULT ''";
        $result = $db->query($sql);
    }

    $sql = "SELECT id, time, name FROM timegroups_details WHERE timegroupid = $timegroup";
    $results = $db->getAll($sql);
    if(DB::IsError($results)) {
        $results = array();
    }
    foreach ($results as $val) {
        $times = ($convert && $ast_ge_16) ? strtr($val[1],'|',',') : $val[1];
        $tmparray[] = array($val[0], $times, $val[2]);
    }
    return $tmparray;
}

//recuperar un solo timegroup para la página timegroups
function timeconditions_timegroups_get_group($timegroup) {
    global $db;

    $sql = "SELECT id, description FROM timegroups_groups WHERE id = $timegroup";
    $results = $db->getAll($sql);
    if(DB::IsError($results)) {
        $results = null;
    }
    $tmparray = array($results[0][0], $results[0][1]);
    return $tmparray;
}

//agregar un nuevo timegroup para la página timegroups
//espera un arreglo de horarios, cada uno un arreglo asociativo
//Array ( [0] => Array ( [hour_start] => - [minute_start] => - [hour_finish] => -
//[minute_finish] => - [wday_start] => - [wday_finish] => - [mday_start] => -
//[mday_finish] => - [month_start] => - [month_finish] => - ) )
function timeconditions_timegroups_add_group($description,$times=null) {
    global $db;
    global $amp_conf;

    $sql = "INSERT INTO timegroups_groups(description) VALUES ('$description')";
    $db->query($sql);
    $timegroup = $db->insert_id();
    if (isset($times)) {
        timeconditions_timegroups_edit_times($timegroup,$times);
    }
    needreload();
    return $timegroup;
}

function timeconditions_timegroups_add_group_timestrings($description,$timestrings) {
    global $db;
    global $amp_conf;

    $sql = "insert timegroups_groups(description) VALUES ('$description')";
    $db->query($sql);
    $timegroup = $db->insert_id();
    timeconditions_timegroups_edit_timestrings($timegroup,$timestrings);
    needreload();
    return $timegroup;
}

//eliminar un solo timegroup desde la página timegroups
function timeconditions_timegroups_del_group($timegroup) {
    global $db;

    $sql = "delete from timegroups_details where timegroupid = $timegroup";
    $db->query($sql);
    $sql = "delete from timegroups_groups where id = $timegroup";
    $db->query($sql);
    needreload();
}

//actualizar un solo timegroup desde la página timegroups
function timeconditions_timegroups_edit_group($timegroup,$description) {
    global $db;

    $sql = "UPDATE timegroups_groups SET description = '$description' WHERE id = $timegroup";
    $db->query($sql);
    needreload();
}

//actualizar el timegroup_detail de un solo timegroup desde la página timegroups
function timeconditions_timegroups_edit_times($timegroup,$times) {
    global $db;
    $sql = "delete from timegroups_details where timegroupid = $timegroup";
    $db->query($sql);
    foreach ($times as $key=>$val) {
        extract($val);
        $time = timeconditions_timegroups_buildtime( $hour_start, $minute_start, $hour_finish, $minute_finish, $wday_start, $wday_finish, $mday_start, $mday_finish, $month_start, $month_finish);
        if (isset($time) && $time != '' && $time <> '*|*|*|*') {
            $sql = "INSERT INTO timegroups_details (timegroupid, time, name ) VALUES ($timegroup, '$time', '$display_name')";
            $db->query($sql);
        }
    }
    needreload();
}

//actualizar el timegroup_detail de un solo timegroup
function timeconditions_timegroups_edit_timestrings($timegroup,$timestrings) {
    global $db;

    $sql = "DELETE FROM timegroups_details WHERE timegroupid = $timegroup";
    $db->query($sql);
    foreach ($timestrings as $key=>$val) {
        $time = $val;
        if (isset($time) && $time != '' && $time <> '*|*|*|*') {
            $sql = "INSERT INTO timegroups_details (timegroupid, time) VALUES ($timegroup, '$time')";
            $db->query($sql);
        }
    }
    needreload();
}

function timeconditions_timegroups_drawgroupselect($elemname, $currentvalue = '', $canbeempty = true, $onchange = '', $default_option = '') {
    global $tabindex;
    $output = '';
    $onchange = ($onchange != '') ? " onchange=\"$onchange\"" : '';

    $output .= "\n\t\t\t<select class='componentSelect100' name=\"$elemname\" tabindex=\"".++$tabindex."\" id=\"$elemname\"$onchange>\n";
    // incluir opción en blanco si hace falta
    if ($canbeempty) {
        $output .= '<option value="">'.($default_option == '' ? __("--Select a Group--") : $default_option).'</option>';
    }
    // construir las opciones
    $valarray = timeconditions_timegroups_list_groups();
    foreach ($valarray as $item) {
        $itemvalue = (isset($item['value']) ? $item['value'] : '');
        $itemtext = (isset($item['text']) ? __($item['text']) : '');
        $itemselected = ($currentvalue == $itemvalue) ? ' selected' : '';

        $output .= "\t\t\t\t<option value=\"$itemvalue\"$itemselected>$itemtext</option>\n";
    }
    $output .= "\t\t\t</select>\n\t\t";
    return $output;
}

//---------------------------------tomado de time conditions y muy modificado------------------------------------------

function timeconditions_timegroups_drawtimeselects($name, $time, $displayname) {
    global $currentcomponent;

    $html = '';
    // ----- Cargar variables del patrón de tiempo -----
    if (isset($time)) {
        list($time_hour, $time_wday, $time_mday, $time_month) = explode('|', $time);
    } else {
        list($time_hour, $time_wday, $time_mday, $time_month) = Array('*','-','-','-');
    }
    $html = $html.'<tr>';
    $html = $html.'<td>'.__('Name').'</td>';
    $html = $html.'<td><input type="text" class="input" name="'.$name.'[display_name]" id="displayname_'.$name.'" size="35" tabindex="" value="'.$displayname.'"></td>';
    $html = $html.'</tr>';
    $html = $html.'<tr>';
    $html = $html.'<td>'.__("Time to start").'</td>';
    $html = $html.'<td>';
    // Hour puede ser *, hh:mm, hh:mm-hhmm
    if ( $time_hour === '*' ) {
        $hour_start = $hour_finish = '-';
        $minute_start = $minute_finish = '-';
    } else {
        list($hour_start_string, $hour_finish_string) = array_pad(explode('-', $time_hour), 2, null);   // un valor único no tiene '-'
        if ($hour_start_string === '*') {
            $hour_start_string = $hour_finish_string;
        }
        if ($hour_finish_string === '*') {
            $hour_finish_string = $hour_start_string;
        }
        list($hour_start, $minute_start) = array_pad(explode( ':', (string)$hour_start_string), 2, null);
        list($hour_finish, $minute_finish) = array_pad(explode( ':', (string)$hour_finish_string), 2, null);
        if ( !$hour_finish) {
            $hour_finish = $hour_start;
        }
        if ( !$minute_finish) {
            $minute_finish = $minute_start;
        }
    }
    $html = $html.'<select class="componentSelect100" name="'.$name.'[hour_start]">';
    $default = '';
    if ( $hour_start === '-' ) {
        $default = ' selected';
    }
    $html = $html."<option value=\"-\" $default>-";
    for ($i = 0 ; $i < 24 ; $i++) {
        $default = "";
        if ( sprintf("%02d", $i) === $hour_start ) {
            $default = ' selected';
        }
        $html = $html."<option value=\"$i\" $default> ".sprintf("%02d", $i);
    }
    $html = $html.'</select>';
    $html = $html.'<nbsp>:<nbsp>';
    $html = $html.'<select class="componentSelect100" name="'.$name.'[minute_start]">';
    $default = '';
    if ( $minute_start === '-' ) {
        $default = ' selected';
    }
    $html = $html."<option value=\"-\" $default>-";
    for ($i = 0 ; $i < 60 ; $i++) {
        $default = "";
        if ( sprintf("%02d", $i) === $minute_start ) {
            $default = ' selected';
        }
        $html = $html."<option value=\"$i\" $default> ".sprintf("%02d", $i);
    }
    $html = $html.'</select>';
    $html = $html.'</td>';
    $html = $html.'</tr>';
    $html = $html.'<tr>';
    $html = $html.'<td>'.__("Time to finish").'</td>';
    $html = $html.'<td>';
    $html = $html.'<select class="componentSelect100" name="'.$name.'[hour_finish]">';
    $default = '';
    if ( $hour_finish === '-' ) {
        $default = ' selected';
    }
    $html = $html."<option value=\"-\" $default>-";
    for ($i = 0 ; $i < 24 ; $i++) {
        $default = "";
        if ( sprintf("%02d", $i) === $hour_finish) {
            $default = ' selected';
        }
        $html = $html."<option value=\"$i\" $default> ".sprintf("%02d", $i);
    }
    $html = $html.'</select>';
    $html = $html.'<nbsp>:<nbsp>';
    $html = $html.'<select class="componentSelect100" name="'.$name.'[minute_finish]">';
    $default = '';
    if ( $minute_finish === '-' ) {
        $default = ' selected';
    }
    $html = $html."<option value=\"-\" $default>-";
    for ($i = 0 ; $i < 60 ; $i++) {
        $default = '';
        if ( sprintf("%02d", $i) === $minute_finish ) {
            $default = ' selected';
        }
        $html = $html."<option value=\"$i\" $default> ".sprintf("%02d", $i);
    }
    $html = $html.'</select>';
    $html = $html.'</td>';
    $html = $html.'</tr>';
    $html = $html.'<tr>';

    // WDay puede ser *, día, día1-día2
    if ( $time_wday != '*' ) {
        list($wday_start, $wday_finish) = array_pad(explode('-', $time_wday), 2, null);   // un solo día no tiene '-'
        if ($wday_start === '*') {
            $wday_start = $wday_finish;
        }
        if ($wday_finish === '*') {
            $wday_finish = $wday_start;
        }
        if ( !$wday_finish) {
            $wday_finish = $wday_start;
        }
    } else {
        $wday_start = $wday_finish = '-';
    }
    $html = $html.'<td>'.__("Week Day start").'</td>';
    $html = $html.'<td>';
    $html = $html.'<select class="componentSelect200" name="'.$name.'[wday_start]">';
    if ( $wday_start == '-' ) {
        $default = ' selected';
    } else {
        $default = '';
    }
    $html = $html."<option value=\"-\" $default>-";

    if ( $wday_start == 'mon' ) {
        $default = ' selected';
    } else {
        $default = '';
    }
    $html = $html."<option value=\"mon\" $default>" . __("Monday");

    if ( $wday_start == 'tue' ) {
        $default = ' selected';
    } else {
        $default = '';
    }
    $html = $html."<option value=\"tue\" $default>" . __("Tuesday");

    if ( $wday_start == 'wed' ) {
        $default = ' selected';
    } else {
        $default = '';
    }
    $html = $html."<option value=\"wed\" $default>" . __("Wednesday");

    if ( $wday_start == 'thu' ) {
        $default = ' selected';
    } else {
        $default = '';
    }
    $html = $html."<option value=\"thu\" $default>" . __("Thursday");

    if ( $wday_start == 'fri' ) {
        $default = ' selected';
    } else {
        $default = '';
    }
    $html = $html."<option value=\"fri\" $default>" . __("Friday");

    if ( $wday_start == 'sat' ) {
        $default = ' selected';
    } else {
        $default = '';
    }
    $html = $html."<option value=\"sat\" $default>" . __("Saturday");

    if ( $wday_start == 'sun' ) {
        $default = ' selected';
    } else {
        $default = '';
    }
    $html = $html."<option value=\"sun\" $default>" . __("Sunday");
    $html = $html.'</select>';

    $html = $html.'</td>';
    $html = $html.'</tr>';
    $html = $html.'<tr>';
    $html = $html.'<td>'.__("Week Day finish").'</td>';
    $html = $html.'<td>';
    $html = $html.'<select class="componentSelect200" name="'.$name.'[wday_finish]">';

    if ( $wday_finish == '-' ) {
        $default = ' selected';
    } else {
        $default = '';
    }
    $html = $html."<option value=\"-\" $default>-";

    if ( $wday_finish == 'mon' ) {
        $default = ' selected';
    } else {
        $default = '';
    }
    $html = $html."<option value=\"mon\" $default>" . __("Monday");

    if ( $wday_finish == 'tue' ) {
        $default = ' selected';
    } else {
        $default = '';
    }
    $html = $html."<option value=\"tue\" $default>" . __("Tuesday");

    if ( $wday_finish == 'wed' ) {
        $default = ' selected';
    } else {
        $default = '';
    }
    $html = $html."<option value=\"wed\" $default>" . __("Wednesday");

    if ( $wday_finish == 'thu' ) {
        $default = ' selected';
    } else {
        $default = '';
    }
    $html = $html."<option value=\"thu\" $default>" . __("Thursday");

    if ( $wday_finish == 'fri' ) {
        $default = ' selected';
    } else {
        $default = '';
    }
    $html = $html."<option value=\"fri\" $default>" . __("Friday");

    if ( $wday_finish == 'sat' ) {
        $default = ' selected';
    } else {
        $default = '';
    }
    $html = $html."<option value=\"sat\" $default>" . __("Saturday");

    if ( $wday_finish == 'sun' ) {
        $default = ' selected';
    } else {
        $default = '';
    }
    $html = $html."<option value=\"sun\" $default>" . __("Sunday");
    $html = $html.'</select>';

    $html = $html.'</td>';
    $html = $html.'</tr>';
    $html = $html.'<tr>';
    $html = $html.'<td>'.__("Month Day start").'</td>';

    // MDay puede ser *, día, día1-día2
    if ( $time_mday != '*' ) {
        list($mday_start, $mday_finish) = array_pad(explode('-', $time_mday), 2, null);
        if ($mday_start === '*') {
            $mday_start = $mday_finish;
        }
        if ($mday_finish === '*') {
            $mday_finish = $mday_start;
        }
        if ( !$mday_finish) {
            $mday_finish = $mday_start;
        }
    } else {
        $mday_start = $mday_finish = '-';
    }

    $html = $html.'<td>';
    $html = $html.'<select class="componentSelect100" name="'.$name.'[mday_start]">';
    $default = '';
    if ( $mday_start == '-' ) {
        $default = ' selected';
    }
    $html = $html."<option value=\"-\" $default>-";
    for ($i = 1 ; $i < 32 ; $i++) {
        $default = '';
        if ( $i == $mday_start ) {
            $default = ' selected';
        }
        $html = $html."<option value=\"$i\" $default> $i";
    }
    $html = $html.'</select>';
    $html = $html.'</td>';
    $html = $html.'<tr>';
    $html = $html.'<td>'.__("Month Day finish").'</td>';
    $html = $html.'<td>';
    $html = $html.'<select class="componentSelect100" name="'.$name.'[mday_finish]">';
    $default = '';
    if ( $mday_finish == '-' ) {
        $default = ' selected';
    }
    $html = $html."<option value=\"-\" $default>-";
    for ($i = 1 ; $i < 32 ; $i++) {
        $default = '';
        if ( $i == $mday_finish ) {
            $default = ' selected';
        }
        $html = $html."<option value=\"$i\" $default> $i";
    }
    $html = $html.'</select>';
    $html = $html.'</td>';
    $html = $html.'</tr>';
    $html = $html.'<tr>';
    $html = $html.'<td>'.__("Month start").'</td>';

    // Month puede ser *, mes, mes1-mes2
    if ( $time_month != '*' ) {
        list($month_start, $month_finish) = array_pad(explode('-', $time_month), 2, null);
        if ($month_start === '*') {
            $month_start = $month_finish;
        }
        if ($month_finish === '*') {
            $month_finish = $month_start;
        }
        if ( !$month_finish) {
            $month_finish = $month_start;
        }
    } else {
        $month_start = $month_finish = '-';
    }
    $html = $html.'<td>';
    $html = $html.'<select class="componentSelect200" name="'.$name.'[month_start]">';

    if ( $month_start == '-' ) {
        $default = ' selected';
    } else {
        $default = '';
    }
    $html = $html."<option value=\"-\" $default>-";

    if ( $month_start == 'jan' ) {
        $default = ' selected';
    } else {
        $default = '';
    }
    $html = $html."<option value=\"jan\" $default>" . __("January");

    if ( $month_start == 'feb' ) {
        $default = ' selected';
    } else {
        $default = '';
    }
    $html = $html."<option value=\"feb\" $default>" . __("February");

    if ( $month_start == 'mar' ) {
        $default = ' selected';
    } else {
        $default = '';
    }
    $html = $html."<option value=\"mar\" $default>" . __("March");

    if ( $month_start == 'apr' ) {
        $default = ' selected';
    } else {
        $default = '';
    }
    $html = $html."<option value=\"apr\" $default>" . __("April");

    if ( $month_start == 'may' ) {
        $default = ' selected';
    } else {
        $default = '';
    }
    $html = $html."<option value=\"may\" $default>" . __("May");

    if ( $month_start == 'jun' ) {
        $default = ' selected';
    } else {
        $default = '';
    }
    $html = $html."<option value=\"jun\" $default>" . __("June");

    if ( $month_start == 'jul' ) {
        $default = ' selected';
    } else {
        $default = '';
    }
    $html = $html."<option value=\"jul\" $default>" . __("July");

    if ( $month_start == 'aug' ) {
        $default = ' selected';
    } else {
        $default = '';
    }
    $html = $html."<option value=\"aug\" $default>" . __("August");

    if ( $month_start == 'sep' ) {
        $default = ' selected';
    } else {
        $default = '';
    }
    $html = $html."<option value=\"sep\" $default>" . __("September");

    if ( $month_start == 'oct' ) {
        $default = ' selected';
    } else {
        $default = '';
    }
    $html = $html."<option value=\"oct\" $default>" . __("October");

    if ( $month_start == 'nov' ) {
        $default = ' selected';
    } else {
        $default = '';
    }
    $html = $html."<option value=\"nov\" $default>" . __("November");

    if ( $month_start == 'dec' ) {
        $default = ' selected';
    } else {
        $default = '';
    }
    $html = $html."<option value=\"dec\" $default>" . __("December");

    $html = $html.'</select>';
    $html = $html.'</td>';
    $html = $html.'</tr>';
    $html = $html.'<tr>';
    $html = $html.'<td>'.__("Month finish").'</td>';
    $html = $html.'<td>';
    $html = $html.'<select class="componentSelect200" name="'.$name.'[month_finish]">';

    if ( $month_finish == '-' ) {
        $default = ' selected';
    } else {
        $default = '';
    }
    $html = $html."<option value=\"-\" $default>-";

    if ( $month_finish == 'jan' ) {
        $default = ' selected';
    } else {
        $default = '';
    }
    $html = $html."<option value=\"jan\" $default>" . __("January");

    if ( $month_finish == 'feb' ) {
        $default = ' selected';
    } else {
        $default = '';
    }
    $html = $html."<option value=\"feb\" $default>" . __("February");

    if ( $month_finish == 'mar' ) {
        $default = ' selected';
    } else {
        $default = '';
    }
    $html = $html."<option value=\"mar\" $default>" . __("March");

    if ( $month_finish == 'apr' ) {
        $default = ' selected';
    } else {
        $default = '';
    }
    $html = $html."<option value=\"apr\" $default>" . __("April");

    if ( $month_finish == 'may' ) {
        $default = ' selected';
    } else {
        $default = '';
    }
    $html = $html."<option value=\"may\" $default>" . __("May");

    if ( $month_finish == 'jun' ) {
        $default = ' selected';
    } else {
        $default = '';
    }
    $html = $html."<option value=\"jun\" $default>" . __("June");

    if ( $month_finish == 'jul' ) {
        $default = ' selected';
    } else {
        $default = '';
    }
    $html = $html."<option value=\"jul\" $default>" . __("July");

    if ( $month_finish == 'aug' ) {
        $default = ' selected';
    } else {
        $default = '';
    }
    $html = $html."<option value=\"aug\" $default>" . __("August");

    if ( $month_finish == 'sep' ) {
        $default = ' selected';
    } else {
        $default = '';
    }
    $html = $html."<option value=\"sep\" $default>" . __("September");

    if ( $month_finish == 'oct' ) {
        $default = ' selected';
    } else {
        $default = '';
    }
    $html = $html."<option value=\"oct\" $default>" . __("October");

    if ( $month_finish == 'nov' ) {
        $default = ' selected';
    } else {
        $default = '';
    }
    $html = $html."<option value=\"nov\" $default>" . __("November");

    if ( $month_finish == 'dec' ) {
        $default = ' selected';
    } else {
        $default = '';
    }
    $html = $html."<option value=\"dec\" $default>" . __("December");

    $html = $html.'</select>';
    $html = $html.'</td>';
    $html = $html.'</tr>';
    $html = $html.'</tr>';
    return $html;
}

function timeconditions_timegroups_buildtime( $hour_start, $minute_start, $hour_finish, $minute_finish, $wday_start, $wday_finish, $mday_start, $mday_finish, $month_start, $month_finish) {

    //----- Proceso del intervalo de hora ----
    //
    if ($minute_start == '-') {
        $time_minute_start = "00";
    } else {
        $time_minute_start = sprintf("%02d",$minute_start);
    }
    if ($minute_finish == '-') {
        $time_minute_finish = "00";
    } else {
        $time_minute_finish = sprintf("%02d",$minute_finish);
    }
    if ($hour_start == '-') {
        $time_hour_start = '*';
    } else {
        $time_hour_start = sprintf("%02d",$hour_start) . ':' . $time_minute_start;
    }
    if ($hour_finish == '-') {
        $time_hour_finish = '*';
    } else {
        $time_hour_finish = sprintf("%02d",$hour_finish) . ':' . $time_minute_finish;
    }
    if ($time_hour_start === '*') {
        $time_hour_start = $time_hour_finish;
    }
    if ($time_hour_finish === '*') {$time_hour_finish = $time_hour_start;}
    if ($time_hour_start == $time_hour_finish) {
        $time_hour = $time_hour_start;
    } else {
        $time_hour = $time_hour_start . '-' . $time_hour_finish;
    }

    //----- Proceso del intervalo de día de la semana -----
    //
    if ($wday_start == '-') {
        $time_wday_start = '*';
    } else {
        $time_wday_start = $wday_start;
    }
    if ($wday_finish == '-') {
        $time_wday_finish = '*';
    } else {
        $time_wday_finish = $wday_finish;
    }
    if ($time_wday_start === '*') {
        $time_wday_start = $time_wday_finish;
    }
    if ($time_wday_finish === '*') {
        $time_wday_finish = $time_wday_start;
    }
    if ($time_wday_start == $time_wday_finish) {
        $time_wday = $time_wday_start;
    } else {
        $time_wday = $time_wday_start . '-' . $time_wday_finish;
    }

    //----- Proceso del intervalo de día del mes -----
    //
    if ($mday_start == '-') {
        $time_mday_start = '*';
    } else {
        $time_mday_start = $mday_start;
    }
    if ($mday_finish == '-') {
        $time_mday_finish = '*';
    } else {
        $time_mday_finish = $mday_finish;
    }
    if ($time_mday_start === '*') {
        $time_mday_start = $time_mday_finish;
    }
    if ($time_mday_finish === '*') {
        $time_mday_finish = $time_mday_start;
    }
    if ($time_mday_start == $time_mday_finish) {
        $time_mday = $time_mday_start;
    } else {
        $time_mday = $time_mday_start . '-' . $time_mday_finish;
    }

    //----- Proceso del intervalo de mes -----
    //
    if ($month_start == '-') {
        $time_month_start = '*';
    } else {
        $time_month_start = $month_start;
    }
    if ($month_finish == '-') {
        $time_month_finish = '*';
    } else {
        $time_month_finish = $month_finish;
    }
    if ($time_month_start === '*') {
        $time_month_start = $time_month_finish;
    }
    if ($time_month_finish === '*') {
        $time_month_finish = $time_month_start;
    }
    if ($time_month_start == $time_month_finish) {
        $time_month = $time_month_start;
    } else {
        $time_month = $time_month_start . '-' . $time_month_finish;
    }
    $time = $time_hour . '|' . $time_wday . '|' . $time_mday . '|' . $time_month;
    return $time;
}

//---------------------------fin de lo tomado de timeconditions-------------------------------------

function get_http_response_code($url) {
    $headers = get_headers($url);
    return substr($headers[0], 9, 3);
}

function curl_get_contents($url) {
    $curl = curl_init();
    curl_setopt($curl, CURLOPT_URL, $url);
    curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($curl, CURLOPT_HEADER, false);
    $data = curl_exec($curl);
    return $data;
}

function fill_holidays($timegroup,$country) {

    $timegroup = intval($timegroup);
    $country = preg_replace("/[^A-Za-z\.]/",'',$country);

    $partes = preg_split("/\./",$country);
    $isocountry = $partes[1];
    $countryname = '';

    $mes = array();
    $mes[1]='jan';
    $mes[2]='feb';
    $mes[3]='mar';
    $mes[4]='apr';
    $mes[5]='may';
    $mes[6]='jul';
    $mes[7]='jul';
    $mes[8]='aug';
    $mes[9]='sep';
    $mes[10]='oct';
    $mes[11]='nov';
    $mes[12]='dec';

    if(($fp = fopen("countries.csv","r",TRUE)) !== FALSE) {
        while (($data = fgetcsv($fp, 1000, ",", "\"", "\\")) !== FALSE) {
            if($data[0]=='Name') { continue; }
            if($isocountry==strtolower($data[1])) {
                $countryname = strtolower($data[0]);
                $countryname = strtok($countryname,' ');
                break;
            }
        }
        fclose($fp);
    }

    $urls = array();
    $urls[] = "https://calendar.google.com/calendar/ical/$country%23holiday%40group.v.calendar.google.com/public/basic.ics";
    $urls[] = "https://www.officeholidays.com/ics-clean/$countryname";

    $url = "";
    foreach($urls as $url) {

        $resp = get_http_response_code($url);
        if($resp == '200' || $resp == '301') {

            $lines = explode("\n",curl_get_contents($url));
            if(count($lines)>8) {
                break;
            }
        }
        $url='';
    }

    $feriado=array();
    $cnt=0;
    foreach($lines as $line) {
        $line=trim($line);

        if(preg_match("/^BEGIN:VEVENT/",$line)) {
            $cnt++;
        }
        if(preg_match("/^END:VEVENT/",$line)) {
            $year = substr($start,0,4);
            $curyear = date('Y');
            if($curyear == $year) {
                $feriado[$cnt][$desc]="$start";
            }
        }
        if($cnt>0) {

            if(preg_match("/^DTSTART/",$line)) {
                $partes = preg_split("/:/",$line);
                $start = $partes[1];
            }
            if(preg_match("/^SUMMARY/",$line)) {
                $partes = preg_split("/:/",$line);
                $desc = $partes[1];
            }
        }
    }

    $times=array();
    foreach($feriado as $idx=>$data) {
        foreach($data as $name=>$dia) {
            $year  = substr($dia,0,4);
            $month = $mes[intval(substr($dia,4,2))];
            $day   = intval(substr($dia,6,2));

            $newtime = array ( 
                'display_name'  => $name, 
                'minute_start'  => '-', 
                'minute_finish' => '-', 
                'hour_start'    => '-', 
                'hour_finish'   => '-', 
                'wday_start'    => '-', 
                'wday_finish'   => '-',
                'mday_start'    => $day,
                'mday_finish'   => $day,
                'month_start'   => $month,
                'month_finish'  => $month
            );
            $times[$dia] = $newtime;
        }
    }
    ksort($times);
    timeconditions_timegroups_edit_times($timegroup,$times);
    return;
}
?>
