<?php /* $Id */
/*
 * Tlania PBX
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Modified by Tlania: product name changed to Tlania; comments translated to Spanish; ported to PHP 8.5 and Asterisk 24; security and SQL fixes.
 * Modifications Copyright (c) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: Copyright 2024 Issabel Foundation
 * SPDX-FileCopyrightText: Copyright 2013 Schmooze Com Inc.
 * SPDX-FileCopyrightText: Copyright (C) 2006 WeBRainstorm S.r.l. (ask@webrainstorm.it)
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
if (!defined('TLANIAPBX_IS_AUTH')) { die('No direct script access allowed'); }
//  License for all code of this IssabelPBX module can be found in the license file inside the module directory
//  Copyright 2024 Issabel Foundation
//  Copyright 2013 Schmooze Com Inc.
//  Copyright (C) 2006 WeBRainstorm S.r.l. (ask@webrainstorm.it)

function cidlookup_hook_core($viewing_itemid, $target_menuid) {
    // TODO: agregar una opción para evitar la búsqueda de CallerID si la telco ya suministra un nombre de CallerID (¿casilla Overwrite?)
    $html = '';
    if ($target_menuid == 'did')    {
        $html = '<tr><td colspan="2"><h5>';
        $html .= __("CID Lookup Source");
        $html .= '</h5></td></tr>';
        $html .= '<tr>';
        $html .= '<td><a href="#" class="info">';
        $html .= __("Source").'<span>'.__("Sources can be added in Caller Name Lookup Sources section").'.</span></a></td>';
        $html .= '<script type="text/javascript">';
        $html .= 'function openCNAMNoteDisplay(source, key) {';
        $html .= ' if (source.options[key].text === "OpenCNAM") {';
        $html .= '  document.getElementById("opencnam_hobbyist_note").style.display="";';
        $html .= ' } else {';
        $html .= '  document.getElementById("opencnam_hobbyist_note").style.display="none";';
        $html .= ' }';
        $html .= '}';
        $html .= '</script>';
        $html .= '<td><select name="cidlookup_id" onChange="javascript:openCNAMNoteDisplay(this, this.selectedIndex)" class="componentSelect" tabindex="{tabindex}">';
        $sources = cidlookup_list();
        $current = cidlookup_did_get($viewing_itemid);
        foreach ($sources as $source)
            $html .= sprintf('<option value="%d" %s>%s</option>', $source['cidlookup_id'], ($current == $source['cidlookup_id']?'selected':''), $source['description']);
        $html .= '</select></td></tr>';
        $html .= '<tr style="display:none" id="opencnam_hobbyist_note"><td colspan="2">';
        $html .= '<p style="max-width:345px;max-height:40px;font-style:italic;font-size:12px;margin-bottom:40px;"><b>'._dgettext('cidlookup','NOTE:').'</b> '.__('OpenCNAM\'s Hobbyist Tier only allows you to do 60 cached CID lookups per hour. If you get more than 60 incoming calls per hour, or want real-time CID information (which is more accurate), you should use the Professional Tier, which is configurable via the CallerID Lookup Sources menu.').'</td></p>';
        $html .= '</tr>';

/*
        // Aún no implementado por completo
        $html .= '<tr>';
        $html .= '<td><a href="#" class="info">';
        $html .= __("Overwrite Caller Name").'<span>'.__("This option let the source specified overwrite the caller name if already supplied from telco").'.</span></a></td>';
        $html .= '<td><input type="checkbox" name="overwrite" value="1"></td>';
        $html .= '</tr>';
*/

    }

    return $html;

}

function cidlookup_did_add($cidlookupid, $extension, $cidnum) {
        global $db;
        $results = $db->query('INSERT INTO cidlookup_incoming (cidlookup_id, extension, cidnum) VALUES (?, ?, ?)',
        array($cidlookupid, $extension, $cidnum));
        if ($db->IsError($results)) {
            die_tlaniapbx($results->getDebugInfo());
        }
}

function cidlookup_did_del($extension, $cidnum) {
        global $db;
        $results = $db->query('DELETE FROM cidlookup_incoming WHERE extension = ? AND cidnum = ?',
        array($extension, $cidnum));
        if ($db->IsError($results)) {
            die_tlaniapbx($results->getDebugInfo());
        }
}

function cidlookup_hookProcess_core($viewing_itemid, $request) {

        if (!isset($request['action']))
            return;
        switch ($request['action']) {
            case 'addIncoming':
                cidlookup_did_add($request['cidlookup_id'], $request['extension'], $request['cidnum']);
                break;
            case 'delIncoming':
                $extarray = explode('/', $request['extdisplay'], 2);
                cidlookup_did_del($extarray[0], $extarray[1]);
                break;
            case 'edtIncoming':     // eliminar y agregar como en el módulo core
                $extarray = explode('/', $request['extdisplay'], 2);
                cidlookup_did_del($extarray[0], $extarray[1]);
                cidlookup_did_add($request['cidlookup_id'], $request['extension'], $request['cidnum']);
                break;
        }
}

function cidlookup_hookGet_config($engine) {
    // TODO: integrar con la asociación directa extensión <-> DID
    // TODO: agregar una opción para evitar la búsqueda de CallerID si la telco ya suministra un nombre de CallerID (GosubIf)
    global $ext;  // ¿es esta la mejor forma de pasar esto?

    switch($engine) {
        case "asterisk":
            $pairing = cidlookup_did_list();
            if(is_array($pairing)) {
                foreach($pairing as $item) {
                    if ($item['cidlookup_id'] != 0) {

                        // Código de modules/core/functions.inc.php core_get_config, rutas entrantes
                        $exten = trim($item['extension']);
                        $cidnum = trim($item['cidnum']);

                        if ($cidnum != '' && $exten == '') {
                            $exten = 's';
                            $pricid = ($item['pricid']) ? true:false;
                        } else if (($cidnum != '' && $exten != '') || ($cidnum == '' && $exten == '')) {
                            $pricid = true;
                        } else {
                            $pricid = false;
                        }
                        $context = ($pricid) ? "ext-did-0001":"ext-did-0002";

                        if (function_exists('empty_tlaniapbx')) {
                            $exten = (empty_tlaniapbx($exten)?"s":$exten);
                        } else {
                            $exten = (empty($exten)?"s":$exten);
                        }
                        $exten = $exten.(empty($cidnum)?"":"/".$cidnum); //si hay un número de CID definido, agregarlo

                        $ext->splice($context, $exten, 2, new ext_gosub('1', 'cidlookup_'.$item['cidlookup_id'], 'cidlookup'));

                    }
                }
            }

        break;
    }

}

/*

//     Genera el dialplan para cidlookup
//    Lo llamamos con retrieve_conf

*/

function cidlookup_get_config($engine) {
    // TODO: discutir si la búsqueda por mysql y http debe implementarse en el dialplan o en un AGI externo
    global $ext;  // ¿es esta la mejor forma de pasar esto?
    global $asterisk_conf;
    global $version;
    switch($engine) {
        case "asterisk":
            $sources = cidlookup_list(true);
            if(is_array($sources)) {
                $ast_ge_162 = version_compare($version,'1.6.2','ge');
                foreach($sources as $item) {

                    // Buscar el número en el caché; si se encuentra, lookupcidnum y retornar
                    if ($item['cidlookup_id'] != 0)    {
                        if ($item['cache'] == 1 && $item['sourcetype'] != 'internal' && $item['sourcetype'] != 'opencnam') {
                            $ext->add('cidlookup', 'cidlookup_'.$item['cidlookup_id'], '', new ext_gotoif('$[${DB_EXISTS(cidname/${CALLERID(num)})} = 1]', 'cidlookup,cidlookup_return,1'));
                        }
                    }

                    switch($item['sourcetype']) {

                        case "internal":
                            if($item['setvariable']=='cidname') {
                                $ext->add('cidlookup', 'cidlookup_'.$item['cidlookup_id'], '', new ext_lookupcidname(''));
                            } else {
                                $ext->add('cidlookup', 'cidlookup_'.$item['cidlookup_id'], '', new ext_execif('$["${DB(cidname/${CALLERID(num)})}" != ""]', 'Set', 'CDR(userfield)=${DB(cidname/${CALLERID(num)})}'));
                            }
                        break;

                        case "enum":
                            if($item['setvariable']=='cidname') {
                                $ext->add('cidlookup', 'cidlookup_'.$item['cidlookup_id'], '', new ext_setvar('CALLERID(name)', '${TXTCIDNAME(${CALLERID(num)})}'));
                            } else {
                                $ext->add('cidlookup', 'cidlookup_'.$item['cidlookup_id'], '', new ext_setvar('CDR(userfield)', '${TXTCIDNAME(${CALLERID(num)})}'));
                            }
                        break;

                        case "opencnam":
                            if (!empty($item['opencnam_account_sid']) && !empty($item['opencnam_auth_token'])) {
                                $auth = sprintf('%s:%s@', urlencode($item['opencnam_account_sid']), urlencode($item['opencnam_auth_token']));
                            } else {
                                $auth = '';
                            }

                            $url = sprintf('https://%sapi.opencnam.com/v2/phone/${CALLERID(num)}?format=pbx&ref=tlaniapbx', $auth);
                            $curl = sprintf('${CURL(%s)}', $url);

                            // Fijo por ahora, agregar una opción de configuración en el futuro. Valor 7 =~ 1 timbre
                            //
                            if ($ast_ge_162) {
                                $ext->add('cidlookup', 'cidlookup_'.$item['cidlookup_id'], '', new ext_set('CURLOPT(httptimeout)', '7'));
                            }
                            if($item['setvariable']=='cidname') {
                                $ext->add('cidlookup', 'cidlookup_'.$item['cidlookup_id'], '', new ext_set('CALLERID(name)', $curl));
                            } else {
                                $ext->add('cidlookup', 'cidlookup_'.$item['cidlookup_id'], '', new ext_set('CDR(e)', $curl));
                            }

                            // Si el usuario usa el nivel Hobbyist de OpenCNAM,
                            // llevar estadísticas de consultas por hora; esto permite avisar
                            // al usuario si supera sus límites de uso gratuito
                            // y necesita actualizar su plan de OpenCNAM.
                            if (!$auth) {
                                $ext->add('cidlookup', 'cidlookup_'.$item['cidlookup_id'], '', new ext_set('current_hour', '${STRFTIME(,,%Y-%m-%d %H)}'));
                                $ext->add('cidlookup', 'cidlookup_'.$item['cidlookup_id'], '', new ext_set('last_query_hour', '${DB(cidlookup/opencnam_last_query_hour)}'));
                                $ext->add('cidlookup', 'cidlookup_'.$item['cidlookup_id'], '', new ext_set('total_hourly_queries', '${DB(cidlookup/opencnam_total_hourly_queries)}'));
                                $ext->add('cidlookup', 'cidlookup_'.$item['cidlookup_id'], '', new ext_execif('$["${last_query_hour}" != "${current_hour}"]', 'Set', 'DB(cidlookup/opencnam_total_hourly_queries)=0'));
                                $ext->add('cidlookup', 'cidlookup_'.$item['cidlookup_id'], '', new ext_execif('$["${total_hourly_queries}" = ""]', 'Set', 'DB(cidlookup/opencnam_total_hourly_queries)=0'));
                                $ext->add('cidlookup', 'cidlookup_'.$item['cidlookup_id'], '', new ext_set('DB(cidlookup/opencnam_total_hourly_queries)', '${MATH(${DB(cidlookup/opencnam_total_hourly_queries)}+1,i)}'));
                                $ext->add('cidlookup', 'cidlookup_'.$item['cidlookup_id'], '', new ext_execif('$[${DB(cidlookup/opencnam_total_hourly_queries)} >= 60]', 'System', '${ASTVARLIBDIR}/bin/opencnam-alert.php'));
                                $ext->add('cidlookup', 'cidlookup_'.$item['cidlookup_id'], '', new ext_set('DB(cidlookup/opencnam_last_query_hour)', '${current_hour}'));
                            }

                        break;

                        case "https":
                        case "http":
                            if (!empty($item['http_username']) && !empty($item['http_password']))
                                $auth = sprintf('%s:%s@', $item['http_username'], urlencode($item['http_password']));
                            else
                                $auth = '';

                            if (!empty($item['http_port']))
                                $host = sprintf('%s:%d', $item['http_host'], $item['http_port']);
                            else
                                $host = $item['http_host'].':80';

                            if (substr($item['http_path'], 0, 1) == '/')
                                $path = substr($item['http_path'], 1);
                            else
                                $path = $item['http_path'];

                            $query = str_replace('[NUMBER]', '${CALLERID(num)}', $item['http_query']);
                            $url = sprintf('%s://%s%s/%s?%s', $item['sourcetype'],$auth, $host, $path, $query);
                            $curl = sprintf('${CURL(%s)}', $url);

                            // Fijo por ahora, agregar una opción de configuración en el futuro. Valor 7 =~ 1 timbre
                            //
                            if ($ast_ge_162) {
                                $ext->add('cidlookup', 'cidlookup_'.$item['cidlookup_id'], '', new ext_set('CURLOPT(httptimeout)', '7'));
                                if($item['sourcetype']=='https') {
                                    $ext->add('cidlookup', 'cidlookup_'.$item['cidlookup_id'], '', new ext_set('CURLOPT(ssl_verifypeer)', 'false'));
                                }
                            }
                            if($item['setvariable']=='cidname') {
                                $ext->add('cidlookup', 'cidlookup_'.$item['cidlookup_id'], '', new ext_set('CALLERID(name)', $curl));
                            } else {
                                $ext->add('cidlookup', 'cidlookup_'.$item['cidlookup_id'], '', new ext_set('CDR(userfield)', $curl));
                            }
                        break;

                        case "mysql":
                            // MYSQL() (app_mysql) ya no existe desde Asterisk 21: el AGI lee esta
                            // fuente por id, así que sus credenciales quedan fuera del dialplan
                            $target = ($item['setvariable']=='cidname') ? 'CALLERID(name)' : 'CDR(userfield)';
                            $ext->add('cidlookup', 'cidlookup_'.$item['cidlookup_id'], '', new ext_agi('tlaniapbx-mysql-lookup.php,cidlookup,'.$item['cidlookup_id'].','.$target));
                        break;

                        // TODO: implementar la búsqueda en SugarCRM; ver el fragmento de código en http://nerdvittles.com/index.php?p=82
                        case "sugarcrm":
                            $ext->add('cidlookup', 'cidlookup_'.$item['cidlookup_id'], '', new ext_noop('SugarCRM not yet implemented'));
                            $ext->add('cidlookup', 'cidlookup_'.$item['cidlookup_id'], '', new ext_return(''));
                        break;
                    }

                    // Guardar los números en el caché
                    if ($item['cidlookup_id'] != 0)    {
                        if ($item['cache'] == 1 && $item['sourcetype'] != 'internal') {
                            $ext->add('cidlookup', 'cidlookup_'.$item['cidlookup_id'], '', new ext_db_put('cidname', '${CALLERID(num)}', '${CALLERID(name)}' ));
                        }
                        $ext->add('cidlookup', 'cidlookup_'.$item['cidlookup_id'], '', new ext_return(''));
                    }
                }

                $ext->add('cidlookup', 'cidlookup_return', '', new ext_lookupcidname(''));
                $ext->add('cidlookup', 'cidlookup_return', '', new ext_return(''));
            }
        break;
    }
}


function cidlookup_did_get($did){
    global $db;
    $extarray = explode('/', $did, 2);
    if(count($extarray) == 2)    { // diferenciar entre '//' (cualquier did / cualquier cid) y '' (cadena vacía)
        $sql = "SELECT cidlookup_id FROM cidlookup_incoming WHERE extension = ? AND cidnum = ?";
        $result = $db->getRow($sql, array($extarray[0], $extarray[1]), DB_FETCHMODE_ASSOC);
        if($db->IsError($result)) {
            die_tlaniapbx($result->getDebugInfo());
        }
        if(is_array($result)){
            return $result['cidlookup_id'];
        } else
            return null;
    } else { // $did es una cadena vacía (por ejemplo al agregar un did nuevo)
        return 0;
    }
}

function cidlookup_did_list($id=false) {
    $sql = "
    SELECT cidlookup_id, a.extension extension, a.cidnum cidnum, pricid FROM cidlookup_incoming a
    INNER JOIN incoming b
    ON a.extension = b.extension AND a.cidnum = b.cidnum
    ";
  if ($id !== false) {
    // un id no numérico no coincide con ninguna fuente; no debe listar todos los emparejamientos
    if (!ctype_digit((string)$id)) {
      return array();
    }
    $sql .= " WHERE cidlookup_id = '$id'";
  }

    $results = sql($sql,"getAll",DB_FETCHMODE_ASSOC);
    return is_array($results)?$results:array();
}

function cidlookup_list($all=false) {
    $allowed = array(array('cidlookup_id' => 0, 'description' => __("None"), 'sourcetype' => null));
    $results = sql("SELECT * FROM cidlookup","getAll",DB_FETCHMODE_ASSOC);
    if(is_array($results)){
        foreach($results as $result){
            // verificar si hay una coincidencia de departamento para el usuario AMP actual.
            if ($all || checkDept($result['deptname'])){
                // devolver este elemento
                $allowed[] = $result;
            }
        }
    }
    return isset($allowed)?$allowed:null;
}

function cidlookup_get($id){
    global $db;
    $results = $db->getRow("SELECT * FROM cidlookup WHERE cidlookup_id = ?", array($id), DB_FETCHMODE_ASSOC);
    if($db->IsError($results)) {
        die_tlaniapbx($results->getDebugInfo());
    }
    return isset($results)?$results:null;
}

function cidlookup_del($id){
    // Eliminando la fuente y sus asociaciones
    global $db;
    $results = $db->query("DELETE FROM cidlookup WHERE cidlookup_id = ?", array($id));
    if($db->IsError($results)) {
        die_tlaniapbx($results->getDebugInfo());
    }
    $results = $db->query("DELETE FROM cidlookup_incoming WHERE cidlookup_id = ?", array($id));
    if($db->IsError($results)) {
        die_tlaniapbx($results->getDebugInfo());
    }
}

function cidlookup_add($post){
    global $db;

    $description = $db->escapeSimple($post['description']);
    $sourcetype = $db->escapeSimple($post['sourcetype']);
    $deptname = $db->escapeSimple($post['deptname']);
    $http_host = $db->escapeSimple($post['http_host']);
    $http_port = $db->escapeSimple($post['http_port']);
    $http_username = $db->escapeSimple($post['http_username']);
    $http_password = $db->escapeSimple($post['http_password']);
    $http_path = $db->escapeSimple($post['http_path']);
    $http_query = $db->escapeSimple($post['http_query']);
    $mysql_host = $db->escapeSimple($post['mysql_host']);
    $mysql_dbname = $db->escapeSimple($post['mysql_dbname']);
    $mysql_query = $db->escapeSimple($post['mysql_query']);
    $mysql_username = $db->escapeSimple($post['mysql_username']);
    $mysql_password = $db->escapeSimple($post['mysql_password']);
    $mysql_charset = $db->escapeSimple($post['mysql_charset']);
    $opencnam_account_sid = $db->escapeSimple($post['opencnam_account_sid']);
    $opencnam_auth_token = $db->escapeSimple($post['opencnam_auth_token']);
    $setvariable = $db->escapeSimple($post['setvariable']);

    //$cache = isset($post['cache']) ? $db->escapeSimple($post['cache']) : 0;
    $cache = $db->escapeSimple($post['cache']);

    $results = sql("
        INSERT INTO cidlookup
            (description, sourcetype, cache, deptname, http_host, http_port, http_username, http_password, http_path, http_query, mysql_host, mysql_dbname, mysql_query, mysql_username, mysql_password, mysql_charset, opencnam_account_sid, opencnam_auth_token, setvariable)
        VALUES
            ('$description', '$sourcetype', '$cache', '$deptname', '$http_host', '$http_port', '$http_username', '$http_password', '$http_path', '$http_query', '$mysql_host', '$mysql_dbname', '$mysql_query', '$mysql_username', '$mysql_password', '$mysql_charset', '$opencnam_account_sid', '$opencnam_auth_token', '$setvariable')
        ");
}

function cidlookup_edit($id,$post){
    global $db;

    $description = $db->escapeSimple($post['description']);
    $sourcetype = $db->escapeSimple($post['sourcetype']);
    $deptname = $db->escapeSimple($post['deptname']);
    $http_host = $db->escapeSimple($post['http_host']);
    $http_port = $db->escapeSimple($post['http_port']);
    $http_username = $db->escapeSimple($post['http_username']);
    $http_password = $db->escapeSimple($post['http_password'] ?? '');
    $http_path = $db->escapeSimple($post['http_path']);
    $http_query = $db->escapeSimple($post['http_query']);
    $mysql_host = $db->escapeSimple($post['mysql_host']);
    $mysql_dbname = $db->escapeSimple($post['mysql_dbname']);
    $mysql_query = $db->escapeSimple($post['mysql_query']);
    $mysql_username = $db->escapeSimple($post['mysql_username']);
    $mysql_password = $db->escapeSimple($post['mysql_password'] ?? '');
    $mysql_charset = $db->escapeSimple($post['mysql_charset']);
    $opencnam_account_sid = !empty($post['opencnam_professional_tier']) ? $db->escapeSimple($post['opencnam_account_sid']) : '';   // una casilla sin marcar no se envía
    $opencnam_auth_token = !empty($post['opencnam_professional_tier']) ? $db->escapeSimple($post['opencnam_auth_token']) : '';   // una casilla sin marcar no se envía
    $setvariable = $db->escapeSimple($post['setvariable']);
    $cache = $db->escapeSimple($post['cache']);
    // el formulario de edición nunca muestra las contraseñas guardadas: en blanco se conservan
    $mysql_password_set = (isset($post['mysql_password']) && $post['mysql_password'] !== '')
        ? "mysql_password  = '$mysql_password',"
        : '';
    $http_password_set = (isset($post['http_password']) && $post['http_password'] !== '')
        ? "http_password = '$http_password',"
        : '';

    /*
  if (!isset($post['cache'])) {
   $cache = 0;
  }
  else {
   if($sourcetype != "internal" || $sourcetype != "opencnam") {
         $cache = 1;
     }
  }*/


    $results = sql("
        UPDATE cidlookup
        SET
            description = '$description',
            deptname = '$deptname',
            sourcetype = '$sourcetype' ,
            cache = '$cache',
            http_host = '$http_host',
            http_port = '$http_port',
            http_username = '$http_username',
            $http_password_set
            http_path = '$http_path',
            http_query = '$http_query',
            mysql_host = '$mysql_host',
            mysql_dbname = '$mysql_dbname',
            mysql_query = '$mysql_query',
            mysql_username = '$mysql_username',
            $mysql_password_set
            mysql_charset = '$mysql_charset',
            opencnam_account_sid = '$opencnam_account_sid',
            opencnam_auth_token = '$opencnam_auth_token',
                        setvariable = '$setvariable' 
        WHERE cidlookup_id = '$id'");
}
