<?php
/*
 * Tlania PBX
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Modified by Tlania: product name changed to Tlania; comments translated to Spanish; ported to PHP 8.5 and Asterisk 24; security and SQL fixes; bug fixes.
 * Modifications Copyright (c) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: Copyright 2013 Schmooze Com Inc.
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/* $Id */
if (!defined('TLANIAPBX_IS_AUTH')) { die('No direct script access allowed'); }
//    License for all code of this IssabelPBX module can be found in the license file inside the module directory
//    Copyright 2013 Schmooze Com Inc.
//
function fax_getdest($exten) {
    return array("ext-fax,$exten,1");
}

function fax_getdestinfo($dest) {
  global $amp_conf;
    if (substr(trim($dest),0,8) == 'ext-fax,') {
        $usr = explode(',',$dest);
        $usr = $usr[1];
        $thisusr = fax_get_user($usr);
        if (empty($thisusr)) {
            return array();
        } else {
            $display = ($amp_conf['AMPEXTENSIONS'] == "deviceanduser")?'users':'extensions';
            return array('description' => sprintf(__("Fax user %s"),$usr),
                         'edit_url' => 'config.php?display='.$display.'&extdisplay='.urlencode($usr),
                                  );
        }
    } else {
        return false;
    }
}

function fax_check_destinations($dest=true) {
    global $active_modules, $version;

    $ast_lt_18 = version_compare((string)$version, '1.8', 'lt');
    $fax=fax_detect();
    if(!$fax['module'] || ($fax['module'] && (!$fax['ffa'] && !$fax['spandsp'])) || !$ast_lt_18){
        return false;
    }elseif($fax['ffa'] && $fax['license'] < 1){//missing license
        return false;
    }

    $destlist = array();
    if (is_array($dest) && empty($dest)) {
        return $destlist;
    }
    $sql = "SELECT a.extension, a.cidnum, b.description, a.destination FROM fax_incoming a JOIN incoming b ";
  $sql .= "WHERE a.extension = b.extension AND a.cidnum = b.cidnum AND a.legacy_email IS NULL ";
    if ($dest !== true) {
        $sql .= "AND a.destination in ('".implode("','",$dest)."') ";
    }
    $sql .= "ORDER BY extension, cidnum";
    $results = sql($sql,"getAll",DB_FETCHMODE_ASSOC);

    //$type = isset($active_modules['announcement']['type'])?$active_modules['announcement']['type']:'setup';

    foreach ($results as $result) {
        $thisdest = $result['destination'];
        $thisid   = $result['extension'].'/'.$result['cidnum'];
        $destlist[] = array(
            'dest' => $thisdest,
            'description' => sprintf(__("Inbound Fax Detection: %s (%s)"),$result['description'],$thisid),
            'edit_url' => 'config.php?display=did&extdisplay='.urlencode($thisid),
        );
    }
    return $destlist;
}

function fax_change_destination($old_dest, $new_dest) {
    $sql = 'UPDATE fax_incoming SET destination = "' . $new_dest . '" WHERE destination = "' . $old_dest . '"';
    sql($sql, "query");
}

function fax_applyhooks() {
    global $currentcomponent;
    // Agrega la función 'process': se llama cuando se carga la página, para engancharse a
    // mostrar cosas en la página.
    $currentcomponent->addguifunc('fax_configpageload');
}

// Se llama antes de mostrar la página, así que podemos usar addguielem(). dibuja el hook en la página de extensions/users
function fax_configpageload() {
    global $currentcomponent, $version;
    global $display;
    $extdisplay=isset($_REQUEST['extdisplay'])?$_REQUEST['extdisplay']:'';
    $extensions=isset($_REQUEST['extensions'])?$_REQUEST['extensions']:'';
    $users=isset($_REQUEST['users'])?$_REQUEST['users']:'';

    $ast_lt_18 = version_compare((string)$version, '1.8', 'lt');

    if ($display == 'extensions' || $display == 'users') {
        if($extdisplay!=''){
            $fax=fax_get_user($extdisplay);
            $faxenabled=isset($fax['faxenabled'])?$fax['faxenabled']:'';
            $faxemail=isset($fax['faxemail'])?$fax['faxemail']:'';
            $faxattachformat=isset($fax['faxattachformat'])?$fax['faxattachformat']:'';
        }//obtiene los ajustes en variables
        $section = __('Fax');
        $toggleemail='if($(this).attr(\'checked\')){$(\'[id^=fax]\').removeAttr(\'disabled\');}else{$(\'[id^=fax]\').attr(\'disabled\',\'true\');$(this).removeAttr(\'disabled\');}';
        //verifica los prerrequisitos de fax y avisa al usuario si algo anda mal
        $fax=fax_detect();
        if(!$fax['module'] || ($fax['module'] && (!$fax['ffa'] && !$fax['spandsp'])) || !$ast_lt_18){//módulos faltantes
            $currentcomponent->addguielem($section, new gui_label('error','<font color="red">'.__('ERROR: No FAX modules detected!<br>Fax-related dialplan will <b>NOT</b> be generated.<br>This module requires Fax for Asterisk (res_fax_digium.so) or spandsp based app_fax (res_fax_spandsp.so) to function.').'</font>'));
        }elseif($fax['ffa'] && $fax['license'] < 1){//missing license
            $currentcomponent->addguielem($section, new gui_label('error','<font color="red">'.__('ERROR: No Fax license detected.<br>Fax-related dialplan will <b>NOT</b> be generated!<br>This module has detected that Fax for Asterisk is installed without a license.<br>At least one license is required (it is available for free) and must be installed.').'</font>'));
        }
        $usage_list = framework_display_destination_usage(fax_getdest($extdisplay));
        if (!empty($usage_list)) {
            $currentcomponent->addguielem('_top', new gui_link_label('faxdests', "&nbsp;Fax".$usage_list['text'], $usage_list['tooltip'], true), 5);
        }

        $currentcomponent->addguielem($section, new gui_checkbox('faxenabled',$faxenabled,__('Enabled'), _dgettext('fax','Enable this user to receive faxes'),'true','',$toggleemail));

        $currentcomponent->addguielem($section, new gui_textbox('faxemail', $faxemail, _dgettext('fax','Fax Email'), _dgettext('fax','Enter an email address where faxes sent to this extension will be delivered.'), '!isEmail()', __('Please Enter a valid email address for fax delivery.'), TRUE, '', ($faxenabled == 'true')?'':'true'));

        $currentcomponent->addoptlist('faxattachformatopts', false);
        $currentcomponent->addoptlistitem('faxattachformatopts', 'pdf', 'pdf');
        $currentcomponent->addoptlistitem('faxattachformatopts', 'tif', 'tif');
        $currentcomponent->addoptlistitem('faxattachformatopts', 'both', _dgettext('fax','both'));

        $currentcomponent->addguielem($section,
            new gui_selectbox(
                'faxattachformat',
                $currentcomponent->getoptlist('faxattachformatopts'),
                $faxattachformat,
                _dgettext('fax','Attachment Format'),
                _dgettext('fax','Formats to convert incoming fax files to before emailing.'),
                false
            )
        );
    }
}

function fax_configpageinit($pagename) {
    global $currentcomponent;
    // En un usuario 'new' tech_hardware está establecido y no hay extensión.
    if (
        isset($_REQUEST['display'])
        && ($_REQUEST['display'] == 'users' || $_REQUEST['display'] == 'extensions')
        && isset($_REQUEST['extdisplay'])
        && $_REQUEST['extdisplay'] != ''
    ) {
        $currentcomponent->addprocessfunc('fax_configpageload', 1);
        $currentcomponent->addprocessfunc('fax_configprocess', 1);
    }
}

//procesa los argumentos recibidos
function fax_configprocess() {
    $action        = isset($_REQUEST['action']) ?$_REQUEST['action']:null;
    $ext        = isset($_REQUEST['extdisplay'])?$_REQUEST['extdisplay']:$_REQUEST['extension'];
    $faxenabled    = isset($_REQUEST['faxenabled'])?$_REQUEST['faxenabled']:null;
    $faxemail    = isset($_REQUEST['faxemail'])?$_REQUEST['faxemail']:null;
    $faxattachformat= isset($_REQUEST['faxattachformat'])?$_REQUEST['faxattachformat']:null;
    // La barra de acciones envía action=delete al eliminar la extensión.
    if ($action == 'delete' && isset($_REQUEST['display']) && ($_REQUEST['display'] == 'extensions' || $_REQUEST['display'] == 'users')) {
        $action = 'del';
    }
    switch ($action) {
        case 'edit':
            fax_save_user($ext,$faxenabled,$faxemail,$faxattachformat);
             break;
        case 'del':
            fax_delete_user($ext);
            break;
        }
}

function fax_dahdi_faxdetect(){
    /*
     * se mantiene siempre en true para tlaniapbx 2.7 porque actualmente no podemos detectarlo correctamente - MB
     *
     */
  return true;
}

function fax_delete_incoming($extdisplay){
    global $db;
    $opts        = explode('/', $extdisplay);
    $extension    = $opts['0'];
    $cidnum        = isset($opts['1']) ? $opts['1'] : ''; //establece las variables
    sql("DELETE FROM fax_incoming WHERE cidnum = '"
        . $db->escapeSimple($cidnum)
        . "' and extension = '"
        . $db->escapeSimple($extension)
        . "'");
}

function fax_delete_user($faxext) {
       global $db;
       $faxext = $db->escapeSimple($faxext);
       sql('DELETE FROM fax_users where user = "' . $faxext . '"');
}

function fax_destinations(){
    global $module_page;

    foreach (fax_get_destinations() as $row) {
        $extens[] = array('destination' => 'ext-fax,' . $row['user'] . ',1', 'description' => $row['name'].' ('.$row['user'].')', 'category' => __('Fax Recipient'));
    }
    return isset($extens)?$extens:null;
}

//check to see if any fax modules and licenses are loaded in to asterisk
/**
 * Capacidades de fax asumidas cuando el Asterisk Manager no es accesible.
 * En Asterisk 18 y posteriores el único stack de fax que queda es res_fax (app_fax está
 * obsoleto en 18 y eliminado en 19; app_rxfax está fuera del árbol), normalmente con
 * res_fax_spandsp, así que se asume ReceiveFAX allí en lugar de descartar ext-fax.
 * Las versiones antiguas o desconocidas mantienen el resultado histórico de "nada detectado", y
 * también un directorio de módulos conocido sin res_fax_spandsp.so.
 *
 * @param string|null $astver Versión de Asterisk, p. ej. "20.5.0"
 * @param string|null $moddir Directorio de módulos de Asterisk (ASTMODDIR); cuando es
 *                            un directorio existente, res_fax_spandsp.so debe estar en él
 * @return array las mismas claves que fax_detect(); 'assumed' => true cuando es una suposición
 */
function fax_detect_without_ami($astver, $moddir = null) {
    $fax = array('module' => null, 'nvfax' => false, 'ffa' => false, 'spandsp' => false, 'receivefax' => 'none', 'license' => '');
    if (is_string($moddir) && $moddir !== '' && is_dir($moddir) && !is_file(rtrim($moddir, '/').'/res_fax_spandsp.so')) {
        return $fax;
    }
    if (is_string($astver) && preg_match('/^\d+(\.\d+)*/', $astver, $m) && version_compare($m[0], '18', 'ge')) {
        $fax['module'] = 'res_fax';
        $fax['spandsp'] = true;
        $fax['receivefax'] = 'receivefax';
        $fax['assumed'] = true;
    }
    return $fax;
}

function fax_detect($astver=null){
    global $amp_conf;
    global $astman;

  if ($astver === null) {
    $engineinfo = engine_getinfo();
    $astver =  $engineinfo['version'];
  }
  $ast_ge_14 = version_compare($astver, '1.4', 'ge');
  $ast_ge_18 = version_compare($astver, '1.8', 'ge');

    // Por defecto no se detecta nada (también cuando Asterisk no es accesible); los llamantes leen estas claves
    // directamente, así que se devuelven en lugar de null. Aquí solo se habilitan las apps que se encuentran cargadas, así que
    // NVFaxDetect/rxfax nunca se emiten donde no existen (Asterisk 21+: res_fax + ReceiveFAX).
    $fax = array('module' => null, 'nvfax' => false, 'ffa' => false, 'spandsp' => false, 'receivefax' => 'none', 'license' => '');
    $appfax = $receivefax = false;//devuelve false por defecto por si asterisk no es accesible
    if ($amp_conf['AMPENGINE'] == 'asterisk' && !(isset($astman) && is_object($astman) && $astman->connected())) {
        // AMI caído (p. ej. durante retrieve_conf al arrancar): no descarta ext-fax, asume lo que
        // incluye todo Asterisk soportado (misma idea que core_chan_sip_available()).
        $fax = fax_detect_without_ami($astver, isset($amp_conf['ASTMODDIR']) ? $amp_conf['ASTMODDIR'] : null);
        // lo indica (una vez por ejecución): ext-fax se genera entonces a partir de una suposición
        static $assumed_logged = false;
        if (!empty($fax['assumed']) && !$assumed_logged && function_exists('tlaniapbx_log')) {
            $assumed_logged = true;
            tlaniapbx_log(IPBX_LOG_NOTICE, sprintf('fax: Asterisk Manager not reachable, assuming %s/ReceiveFAX for Asterisk %s', $fax['module'], $astver));
        }
        return $fax;
    }
    if ($amp_conf['AMPENGINE'] == 'asterisk' && isset($astman) && $astman->connected()) {
        //verifica los módulos de fax
    $module_show_command = $ast_ge_14 ? 'module show like ' : 'show modules like ';
        $app = $astman->send_request('Command', array('Command' => $module_show_command.'res_fax'));
        if (preg_match('/[1-9] modules loaded/', $app['data'])){
      $fax['module']='res_fax';
    } else {
          $receive = $astman->send_request('Command', array('Command' => $module_show_command.'app_fax'));
          if (preg_match('/[1-9] modules loaded/', $receive['data'])){$fax['module']='app_fax';}
    }
    if (!isset($fax['module'])) {
          $app = $astman->send_request('Command', array('Command' => $module_show_command.'app_rxfax'));
      $fax['module'] = preg_match('/[1-9] modules loaded/', $app['data']) ? 'app_rxfax': null;
    }
        $response = $astman->send_request('Command', array('Command' => $module_show_command.'app_nv_faxdetect'));
    $fax['nvfax']= preg_match('/[1-9] modules loaded/', $response['data']) ? true : false;

        $response = $astman->send_request('Command', array('Command' => $module_show_command.'res_fax_digium'));
    $fax['ffa']= preg_match('/[1-9] modules loaded/', $response['data']) ? true : false;

    if ($ast_ge_18) {
      if ($fax['ffa']) {
        $fax['spandsp'] = false;
      } else {
            $response = $astman->send_request('Command', array('Command' => $module_show_command.'res_fax_spandsp'));
        $fax['spandsp'] = preg_match('/[1-9] modules loaded/', $response['data']) ? true : false;
      }
    }

    switch($fax['module']) {
    case 'res_fax':
      $fax['receivefax'] = 'receivefax';
      break;
    case 'app_rxfax':
      $fax['receivefax'] = 'rxfax';
      break;
    case 'app_fax':
      $application_show_command = $ast_ge_14 ? 'core show applications like ' : 'show applications like ';
          $response = $astman->send_request('Command', array('Command' => $application_show_command.'receivefax'));
      if (preg_match('/1 Applications Matching/', $response['data'])) {
        $fax['receivefax'] = 'receivefax';
      } else {
            $response = $astman->send_request('Command', array('Command' => $application_show_command.'rxfax'));
        if (preg_match('/1 Applications Matching/', $response['data'])) {
          $fax['receivefax'] = 'rxfax';
        } else {
          $fax['receivefax'] = 'none';
        }
      }
      break;
    }

        //get license count
        $lic = $astman->send_request('Command', array('Command' => 'fax show stats'));
        foreach(explode("\n",$lic['data']) as $licdata){
        $d=explode(':',$licdata);
        $data[trim($d['0'])]=isset($d['1'])?trim($d['1']):null;
        }
        $fax['license']=isset($data['Licensed Channels']) ? $data['Licensed Channels'] : '';
    }
    return $fax;
}

/* Caracteres que un caller-id puede conservar cuando fax_get_config() pasa CALLERID(all) a
 * fax2mail.php en la línea de comandos System() generada: letras, dígitos, espacio
 * y la puntuación que necesita un caller-id de email/pantalla. Todo lo demás -
 * comillas, dólares, comillas invertidas, punto y coma, pipes, ampersands, saltos de línea - se
 * elimina, porque el callerid lo controla el llamante entrante y termina
 * dentro del comando de shell que ejecuta System() (CWE-78). La misma cadena
 * es un conjunto de caracteres FILTER() de Asterisk en el dialplan y una clase de caracteres preg
 * aquí, así que ambos filtran igual; el guion queda al final porque ahí
 * es donde FILTER() y preg lo leen literalmente en lugar de como un rango.
 */
function fax_callerid_allowed_chars() {
    // '-' primero: el FILTER() de Asterisk lee un '-' final como un rango sin terminar
    return '-A-Za-z0-9 +.():@_<>';
}

/* Caller-id en lista blanca antes de que fax_get_config() lo ponga en la línea de comandos
 * de System(); fax2mail.php solo lo imprime en el asunto y el cuerpo del email,
 * nunca lo ejecuta. */
function fax_sanitize_callerid($callerid) {
    return preg_replace('/[^'.fax_callerid_allowed_chars().']/', '', (string)$callerid);
}

/* E-mail de fax por defecto (fax_details FAX_RX_EMAIL), '' cuando falta la fila:
 * una reinstalación encuentra las columnas legacy ya migradas y nunca lo agrega. */
function fax_default_rx_email() {
    $row = sql('SELECT value FROM fax_details WHERE `key` = \'FAX_RX_EMAIL\'', 'getRow');
    return is_array($row) && isset($row[0]) ? (string)$row[0] : '';
}

function fax_get_config($engine){
  global $version;
  global $ext;
  global $amp_conf;
  global $core_conf;

    $ast_ge_11 = version_compare($version, '11', 'ge');
  $ast_lt_18 = version_compare($version, '1.8', 'lt');
  $ast_ge_16 = version_compare($version, '1.6', 'ge');
    $fax=fax_detect($version);
    if($fax['module'] && ($ast_lt_18 || $fax['ffa'] || $fax['spandsp'])){ //no continuar a menos que tengamos un módulo de fax en asterisk

    $t38_fb = $ast_ge_16 ? ',f' : '';
        $context='ext-fax';
        $dests=fax_get_destinations();
        if($dests){
            foreach ($dests as $row) {
                $exten=$row['user'];
                $ext->add($context, $exten, '', new ext_set('FAX_FOR',$row['name'].' ('.$row['user'].')'));
                $ext->add($context, $exten, '', new ext_noop('Receiving Fax for: ${FAX_FOR}, From: ${CALLERID(all)}'));
                $ext->add($context, $exten, '', new ext_set('FAX_ATTACH_FORMAT', $row['faxattachformat']));
                $ext->add($context, $exten, '', new ext_set('FAX_RX_EMAIL', $row['faxemail']));
                $ext->add($context, $exten, 'receivefax', new ext_goto('receivefax','s'));
            }
        }
    /*
      Al momento de escribir esto, ReceiveFAX no maneja bien las fallas de fax. Si hay una licencia disponible, proporciona
      información. Si no, no se proporciona nada. FAXSTATUS se admite en 1.4 para manejar lo heredado con RxFax(). Para crear
      un dialplan que intente manejar todos los casos, usamos FAXSTATUS y lo establecemos nosotros cuando haga falta. Parece que si un fax falla con
      ReceiveFAX siempre podemos continuar la ejecución y, si tiene éxito, la ejecución pasa a hangup. Con esa información
      intentamos capturar y reportar todos los casos.
    */
    $exten = 's';
      $ext->add($context, $exten, '', new ext_macro('user-callerid')); // Gosub(macro-user-callerid,s,1)
    $ext->add($context, $exten, '', new ext_noop('Receiving Fax for: ${FAX_RX_EMAIL} , From: ${CALLERID(all)}'));
    $ext->add($context, $exten, 'receivefax', new ext_stopplaytones(''));
    switch ($fax['module']) {
    case 'app_rxfax':
      $ext->add($context, $exten, '', new ext_rxfax('${ASTSPOOLDIR}/fax/${UNIQUEID}.tif')); //recibe el fax y luego lo envía por email
    break;
    case 'app_fax':
      // $fax['receivefax'] debería ser rxfax o receivefax; podría ser none, en cuyo caso no sabemos. Simplemente lo dejamos como
      // ReceiveFAX en ese caso, ya que fallará de todos modos.
      if ($fax['receivefax'] == 'rxfax') {
        $ext->add($context, $exten, '', new ext_rxfax('${ASTSPOOLDIR}/fax/${UNIQUEID}.tif')); //recibe el fax y luego lo envía por email
      } elseif ($fax['receivefax'] == 'receivefax') {
        $ext->add($context, $exten, '', new ext_receivefax('${ASTSPOOLDIR}/fax/${UNIQUEID}.tif'.$t38_fb)); //recibe el fax y luego lo envía por email
      } else {
        $ext->add($context, $exten, '', new ext_noop('ERROR: NO Receive FAX application detected, putting in dialplan for ReceiveFAX as default'));
        $ext->add($context, $exten, '', new ext_receivefax('${ASTSPOOLDIR}/fax/${UNIQUEID}.tif'.$t38_fb)); //recibe el fax y luego lo envía por email
              $ext->add($context, $exten, '', new ext_execif('$["${FAXSTATUS}" = ""]','Set','FAXSTATUS=${IF($["${FAXOPT(error)}" = ""]?"FAILED LICENSE EXCEEDED":"FAILED FAXOPT: error: ${FAXOPT(error)} status: ${FAXOPT(status)} statusstr: ${FAXOPT(statusstr)}")}'));
      }
    break;
    case 'res_fax':
      $ext->add($context, $exten, '', new ext_receivefax('${ASTSPOOLDIR}/fax/${UNIQUEID}.tif'.$t38_fb)); //recibe el fax y luego lo envía por email
      if ($ast_ge_16) {
        if ($fax['ffa']) {
          $ext->add($context, $exten, '', new ext_execif('$["${FAXSTATUS}"="" | "${FAXSTATUS}" = "FAILED" & "${FAXERROR}" = "INIT_ERROR"]','Set','FAXSTATUS=FAILED LICENSE MAY BE EXCEEDED check log errors'));
        }
        $ext->add($context, $exten, '', new ext_execif('$["${FAXSTATUS:0:6}"="FAILED" && "${FAXERROR}"!="INIT_ERROR"]','Set','FAXSTATUS="FAILED: error: ${FAXERROR} statusstr: ${FAXOPT(statusstr)}"'));
      } else {
        // Algunas versiones o ajustes parecen continuar tras finalizaciones exitosas, así que verifica el estado y salta al código de hangup
        if ($fax['ffa']) {
          $ext->add($context, $exten, '', new ext_execif('$["${FAXOPT(error)}"=""]','Set','FAXSTATUS=FAILED LICENSE MAY BE EXCEEDED'));
        }
        $ext->add($context, $exten, '', new ext_execif('$["${FAXOPT(error)}"!="" && "${FAXOPT(error)}"!="NO_ERROR"]','Set','FAXSTATUS="FAILED FAXOPT: error: ${FAXOPT(error)} status: ${FAXOPT(status)} statusstr: ${FAXOPT(statusstr)}"'));
      }
          $ext->add($context, $exten, '', new ext_hangup());

    break;
    default: // desconocido
      $ext->add($context, $exten, '', new ext_noop('No Known FAX Technology installed to receive a fax, aborting'));
            $ext->add($context, $exten, '', new ext_set('FAXSTATUS','FAILED No Known Fax Reception Apps available to process'));
            $ext->add($context, $exten, '', new ext_hangup());
    }
    $exten = 'h';

    // si hay un archivo allí, lo envía por email aunque haya fallado:
    $ext->add($context, $exten, '', new ext_gotoif('$[${STAT(e,${ASTSPOOLDIR}/fax/${UNIQUEID}.tif)} = 0]','failed'));
    $ext->add($context, $exten, '', new ext_noop_trace('PROCESSING FAX with status: [${FAXSTATUS}] for: [${FAX_RX_EMAIL}], From: [${CALLERID(all)}]'));
    $ext->add($context, $exten, 'process', new ext_gotoif('$[${LEN(${FAX_RX_EMAIL})} = 0]','noemail'));
    //delete es una variable para que otros módulos puedan impedirlo si necesitan procesar más el archivo
    $ext->add($context, $exten, 'delete_opt', new ext_set('DELETE_AFTER_SEND', 'true'));

    //CALLERID(all) lo establece el llamante entrante, así que solo fax_callerid_allowed_chars()
    //puede llegar a la línea de comandos de System() (CWE-78): el antiguo STRREPLACE()/REPLACE()
    //solo alteraba las comillas y dejaba pasar $(), comillas invertidas, ;, |, &, $IFS y saltos de línea.
    //FILTER() es el equivalente en dialplan de fax_sanitize_callerid() y se incluye con
    //asterisk desde 1.4, así que tampoco hace falta la antigua separación de versiones con STRREPLACE.
    $ext->add($context, $exten, '', new ext_system('${ASTVARLIBDIR}/bin/fax2mail.php --to "${FAX_RX_EMAIL}" --dest "${FROM_DID}" --callerid \'${FILTER('.fax_callerid_allowed_chars().',${CALLERID(all)})}\' --file ${ASTSPOOLDIR}/fax/${UNIQUEID}.tif --exten "${FAX_FOR}" --delete "${DELETE_AFTER_SEND}" --attachformat "${FAX_ATTACH_FORMAT}"'));

      $ext->add($context, $exten, 'end', new ext_macro('hangupcall'));

    $ext->add($context, $exten, 'noemail', new ext_noop('ERROR: No Email Address to send FAX: status: [${FAXSTATUS}],  From: [${CALLERID(all)}]'));
      $ext->add($context, $exten, '', new ext_macro('hangupcall'));

    $ext->add($context, $exten, 'failed', new ext_noop('FAX ${FAXSTATUS} for: ${FAX_RX_EMAIL} , From: ${CALLERID(all)}'),'process',101);
      $ext->add($context, $exten, '', new ext_macro('hangupcall'));


        //escribe res_fax.conf y res_fax_digium.conf
        fax_write_conf();

    $modulename = 'fax';
    $fcc = new featurecode($modulename, 'simu_fax');
    $fc_simu_fax = $fcc->getCodeActive();
    unset($fcc);

    if ($fc_simu_fax != '') {
      $ext->addInclude('from-internal-additional', 'app-fax'); // Agrega el include desde from-internal
      $ext->add('app-fax', $fc_simu_fax, '', new ext_setvar('FAX_RX_EMAIL', fax_default_rx_email()));
      $ext->add('app-fax', $fc_simu_fax, '', new ext_goto('1', 's', 'ext-fax'));
      $ext->add('app-fax', 'h', '', new ext_macro('hangupcall'));
    }
    // Esto no hace realmente falta, pero se pone aquí por si alguien cambia accidentalmente el orden de abajo al
    // verificar este ajuste, ya que $fax['module'] se establecerá allí y la 2ª parte nunca se revisa
    $fax_settings['force_detection'] = 'yes';
    } else {
    $fax_settings=fax_get_settings();
  }
    if (($fax['module'] && ($ast_lt_18 || $fax['ffa'] || $fax['spandsp'])) || $fax_settings['force_detection'] == 'yes') {
        if ($ast_ge_11 && isset($core_conf) && is_a($core_conf, "core_conf")) {
            $core_conf->addSipGeneral('faxdetect','no');
        } else if ($ast_ge_16 && isset($core_conf) && is_a($core_conf, "core_conf")) {
            $core_conf->addSipGeneral('faxdetect','yes');
      }
        $ext->add('ext-did-0001', 'fax', '', new ext_setvar('__DIRECTION',($amp_conf['INBOUND_NOTRANS'] ? 'INBOUND' : '')));
        $ext->add('ext-did-0001', 'fax', '', new ext_goto('${CUT(FAX_DEST,^,1)},${CUT(FAX_DEST,^,2)},${CUT(FAX_DEST,^,3)}'));
        $ext->add('ext-did-0002', 'fax', '', new ext_setvar('__DIRECTION',($amp_conf['INBOUND_NOTRANS'] ? 'INBOUND' : '')));
        $ext->add('ext-did-0002', 'fax', '', new ext_goto('${CUT(FAX_DEST,^,1)},${CUT(FAX_DEST,^,2)},${CUT(FAX_DEST,^,3)}'));

    // Agrega la extensión de fax al ivr y al announcement, ya que el control de entrada puede pasarse rápido a ellos y aun así se desea la detección
    if (function_exists('ivr_list')) {
            $ivrlist = ivr_list();
            if(is_array($ivrlist)) foreach($ivrlist as $item) {
            $ext->add("ivr-".$item['ivr_id'], 'fax', '', new ext_goto('${CUT(FAX_DEST,^,1)},${CUT(FAX_DEST,^,2)},${CUT(FAX_DEST,^,3)}'));
      }
    }
    if (function_exists('announcement_list')) foreach (announcement_list() as $row) {
      $ext->add('app-announcement-'.$row['announcement_id'], 'fax', '', new ext_goto('${CUT(FAX_DEST,^,1)},${CUT(FAX_DEST,^,2)},${CUT(FAX_DEST,^,3)}'));
    }
    }
}

function fax_get_destinations(){
    global $db;
    $sql = "SELECT fax_users.user,fax_users.faxemail,users.name,fax_users.faxattachformat FROM fax_users, users where fax_users.faxenabled = 'true' and users.extension = fax_users.user ORDER BY fax_users.user";
    $results = $db->getAll($sql, DB_FETCHMODE_ASSOC);
    if(DB::IsError($results)) {
        die_tlaniapbx($results->getMessage()."<br><br>Error selecting from fax");
    }
    return $results;
}

function fax_get_incoming($extension=null,$cidnum=null){
    global $db;
    if($extension !== null || $cidnum !== null){
        $sql="SELECT * FROM fax_incoming WHERE extension = ? AND cidnum = ?";
        $settings = $db->getRow($sql, array($extension, $cidnum), DB_FETCHMODE_ASSOC);
        if(isset($settings['legacy_email'])&&$settings['legacy_email']=='NULL'){$settings['legacy_email']=null;}//convierte la cadena a un valor real
    }else{
        $sql="SELECT fax_incoming.*, incoming.pricid FROM fax_incoming, incoming where fax_incoming.cidnum=incoming.cidnum and fax_incoming.extension=incoming.extension;";
        $settings=$db->getAll($sql, DB_FETCHMODE_ASSOC);
    }
    return $settings;
}

function fax_get_user($faxext = ''){
    global $db;
    if ($faxext) {
        $sql        = "SELECT * FROM fax_users WHERE user = ?";
        $settings    = $db->getRow($sql, array($faxext), DB_FETCHMODE_ASSOC);
    } else {
        $sql        = "SELECT * FROM fax_users";
        $settings    = $db->getAll($sql, DB_FETCHMODE_ASSOC);
    }
    db_e($settings);

    //asegura que devolvemos un arreglo (aunque esté vacío)
    if (!is_array($settings)) {
        $settings = array();
    }

    return $settings;
}

function fax_get_settings(){
    $settings = sql('SELECT * FROM fax_details', 'getAssoc', 'DB_FETCHMODE_ASSOC');
    foreach($settings as $setting => $value){
        $set[$setting]=$value['0'];
    }
    if(!is_array($set)){$set=array();}//nunca devuelve un valor null
    return $set;
}


function fax_hook_core($viewing_itemid, $target_menuid){
    //mmm, no sé por qué no se llama a engine_getinfo() aquí?! probablemente debería leer: $info=engine_getinfo();
    //esto es lo que sirve el código de fax al enrutamiento de entrada
    $tabindex=null;
    $type=isset($_REQUEST['type'])?$_REQUEST['type']:'';
    $extension=isset($_REQUEST['extension'])?$_REQUEST['extension']:'';
    $cidnum=isset($_REQUEST['cidnum'])?$_REQUEST['cidnum']:'';
    $extdisplay=isset($_REQUEST['extdisplay'])?$_REQUEST['extdisplay']:'';

    //si estamos editando, obtiene los parámetros de guardado. Obtiene los parámetros

    if(!$extension && !$cidnum){//establece $extension,$cidnum si todavía no los tenemos
        if ($extdisplay) {
            $opts        = explode('/', $extdisplay);
            $extension    = $opts['0'];
            $cidnum        = isset($opts['1']) ? $opts['1'] : '';
        } else {
            $extension = $cidnum = '';
        }

    }

    $fax=fax_get_incoming($extension,$cidnum);
    if(!isset($fax['legacy_email'])) { $fax['legacy_email']='';}
    if(!isset($fax['detection'])) { $fax['detection']='';}
    if(!isset($fax['detectionwait'])) { $fax['detectionwait']='';}
    $html='';
    if($target_menuid == 'did'){
    $fax_dahdi_faxdetect=fax_dahdi_faxdetect();
    $fax_sip_faxdetect=fax_sip_faxdetect();
    $dahdi=ast_with_dahdi()?__('Dahdi'):__('Zaptel');
    $fax_detect=fax_detect();
    $fax_settings=fax_get_settings();
    //asegura que usamos el destino tanto para la detección de fax como para las llamadas normales
        $html='<script type="text/javascript">$(document).ready(function(){
        $("input[name=Submit]").on("click",function(){
            if($("input[name=faxenabled]:checked").val()=="true" && !$("[name=gotoFAX]").val()){//ensure the user selected a fax destination
            sweet_alert('.__('"You have selected Fax Detection on this route. Please select a valid destination to route calls detected as faxes to."').');return false; }    }) });</script>';
        $html .= '<tr><td colspan="2"><h5>';
        $html.=__('Fax Detect');
        $html.='</h5></td></tr>';
        $html.='<tr>';
        $html.='<td><a href="#" class="info">';
        $html.=__("Detect Faxes").'<span>'.__("Attempt to detect faxes on this DID.")."<ul><li>".__("No: No attempts are made to auto-determine the call type; all calls sent to destination below. Use this option if this DID is used exclusively for voice OR fax.")."</li><li>".__("Yes: try to auto determine the type of call; route to the fax destination if call is a fax, otherwise send to regular destination. Use this option if you receive both voice and fax calls on this line")."</li>";
        if($fax_settings['legacy_mode'] == 'yes' || $fax['legacy_email']!==null){
        $html.='<li>'.__('Legacy: Same as YES, only you can enter an email address as the destination. This option is ONLY for supporting migrated legacy fax routes. You should upgrade this route by choosing YES, and selecting a valid destination!').'</li>';
        }
        $html.='</ul></span></a></td>';

        //no permite establecer la detección si no hay tipos de detección válidos
        if(!$fax_dahdi_faxdetect && !$fax_sip_faxdetect && !$fax_detect['nvfax']){
            $js="if ($(this).val() == 'true'){sweet_alert('".__('No fax detection methods found or no valid license. Faxing cannot be enabled.')."');return false;}";
            $html.='<td>';
            $html.='<fieldset class="radio">';
            $html.='<div class="radiotoggle">';
            $html.='<input type="radio" id="faxenabled_yes" name="faxenabled" value="false" CHECKED /><label for="faxenabled_no">No</label>';
            $html.='<input type="radio" name="faxenabled" id="faxenabled_no" value="true"  onclick="'.$js.'"/><label for="faxenabled_yes">Yes</label>';
            $html.="</div>";
            $html.="</fieldset>";
            $html.='</td></tr>';
        }else{
            /*
             * muestra las opciones de detección
             *
             * js para mostrar/ocultar los ajustes de detección. La segunda animación siempre va en un
             * callback para esperar a que termine la primera animación antes de
             * reproducir la segunda
             */
            if($fax['legacy_email']===null && $fax_settings['legacy_mode'] == 'no'){
                $jsno="$('.faxdetect').slideUp();";
                $jsyes="$('.faxdetect').slideDown();";
            }else{
                $jsno="$('.faxdetect').slideUp();$('.legacyemail').slideUp();";
                $jsyes="$('.legacyemail').slideUp('400',function(){
                            $('.faxdetect').slideDown()
                        });";
                $jslegacy="$('.faxdest27').slideUp('400',function(){
                                $('.faxdetect, .legacyemail').not($('.faxdest27')).slideDown();
                        });";
            }

            $legacy_checked='';
            if($fax['legacy_email'] !== null) {
                if($fax['legacy_email']!='') {
                    $legacy_checked=' CHECKED ';
                }
            }
            $html.='<td>';
            $html.='<fieldset class="radio">';
            $html.='<div class="radiotoggle">';
            $html.='<input type="radio" name="faxenabled" id="faxenabled_no" value="false" '.($fax['detection']!=''?'':'CHECKED').' onclick="'.$jsno.'"/><label for="faxenabled_no">' . __('No') . '</label>';
            $html.='<input type="radio" name="faxenabled" id="faxenabled_yes" value="true" '.($fax['detection']!=''?'CHECKED':'').' onclick="'.$jsyes.'"/><label for="faxenabled_yes">' . __('Yes') . '</label>';
            if($fax['legacy_email']!==null || $fax_settings['legacy_mode'] == 'yes'){
                $html.='<input type="radio" name="faxenabled" id="faxenabled_legacy" value="legacy" '.$legacy_checked.' onclick="'.$jslegacy.'"/><label for="faxenabled_legacy">' . __('Legacy');
            }

            $html.="</div>";
            $html.="</fieldset>";

            $html.='</td></tr>';
        }
        //detección de fax + destinos, ocultos si el fax está deshabilitado
        $info=engine_getinfo();
        $html.='<tr class=faxdetect '.($fax['detection']==''?'style="display: none;"':'').'><td><a href="#" class="info">'.__('Fax Detection type').'<span>'.__("Type of fax detection to use.")."<ul><li>".$dahdi.": ".__("use ").$dahdi.__(" fax detection; requires 'faxdetect=' to be set to 'incoming' or 'both' in ").$dahdi.".conf</li><li>".__("SIP: use sip fax detection (t38). Requires asterisk 1.6.2 or greater and 'faxdetect=yes' in the sip config files")."</li><li>".__("NV Fax Detect: Use NV Fax Detection; Requires NV Fax Detect to be installed and recognized by asterisk")."</li></ul>".'.</span></a></td>';
        $html.='<td><select name="faxdetection" tabindex="'.++$tabindex.'" class="componentSelect">';
        //$html.='<option value="Auto"'.($faxdetection == 'auto' ? 'SELECTED' : '').'>'. __("Auto").'</option>';<li>Auto: allow the system to chose the best fax detection method</li>
        $html.='<option value="dahdi" '.($fax['detection'] == 'dahdi' ? 'SELECTED' : '').' '.($fax_dahdi_faxdetect?'':'disabled').'>'.$dahdi.'</option>';
        $html.='<option value="nvfax"'.($fax['detection'] == 'nvfax' ? 'SELECTED' : '').($fax_detect['nvfax']?'':'disabled').'>'. __("NVFax").'</option>';
        $html.='<option value="sip" '.($fax['detection'] == 'sip' ? 'SELECTED' : '').' '.((($info['version'] >= "1.6.2") && $fax_sip_faxdetect)?'':'disabled').'>'. __("SIP").'</option>';
        $html.='</select></td></tr>';

        $html.='<tr class="faxdetect" '.($fax['detection']==''?'style="display: none;"':'').'><td><a href="#" class="info">'.__("Fax Detection Time").'<span>'._dgettext('fax','How long to wait and try to detect fax. Please note that callers to a ').$dahdi._dgettext('fax',' channel will hear ringing for this amount of time (i.e. the system wont "answer" the call, it will just play ringing)').'.</span></a></td>';
        $html.='<td><select name="faxdetectionwait" tabindex="'.++$tabindex.'" class="componentSelect">';
        if(!$fax['detectionwait']){$fax['detectionwait']=4;}//el tiempo de espera por defecto es de 4 segundos
        for($i=2;$i < 11; $i++){
            $html.='<option value="'.$i.'" '.($fax['detectionwait']==$i?'SELECTED':'').'>'.$i.'</option>';
        }
        $html.='</select></td></tr>';
        if($fax['legacy_email']!==null || $fax_settings['legacy_mode'] == 'yes'){
            $html.='<tr class="legacyemail"'.($legacy_checked=='' ? ' style="display: none;"':'').'><td><a href="#" class="info">'.__("Fax Email Destination").'<span>'.__('Address to email faxes to on fax detection.<br />PLEASE NOTE: In this version of TlaniaPBX, you can now set the fax destination from a list of destinations. Extensions/Users can be fax enabled in the user/extension screen and set an email address there. This will create a new destination type that can be selected. To upgrade this option to the full destination list, select YES to Detect Faxes and select a destination. After clicking submit, this route will be upgraded. This Legacy option will no longer be available after the change, it is provided to handle legacy migrations from previous versions of TlaniaPBX only.').'.</span></a></td>';
            $html.='<td><input name="legacy_email" value="'.$fax['legacy_email'].'" class="w100 input"></td></tr>';
    }
        $html.='<tr class="faxdest27 faxdetect faxdest" '.($fax['detection']!='' && $legacy_checked==''?'':'style="display: none;"').'><td><a href="#" class="info">'.__("Fax Destination").'<span>'.__('Where to send the call if we detect that its a fax').'.</span></a></td>';
        $html.='<td>';
        $html.=$fax_detect?drawselects(isset($fax['destination'])?$fax['destination']:null,'FAX',false,false):'';
        $html.='</td></tr>';
    }
    return $html;

}

function fax_hookGet_config($engine){
  global $version;

    $ast_ge_11 = version_compare($version, '11', 'ge');

    $fax=fax_detect($version);
  if ($fax['module']) {
      $fax_settings['force_detection'] = 'yes';
  } else {
    $fax_settings=fax_get_settings();
  }
    if($fax_settings['force_detection'] == 'yes'){ //no continuar a menos que tengamos un módulo de fax en asterisk
        global $ext;
        global $engine;
        $routes=fax_get_incoming();
        foreach($routes as $current => $route){
      if ($route['detection'] == 'nvfax' && !$fax['nvfax']) {
        //TODO: agregar una notificación al panel de notificaciones de que esto se omitió porque NVFaxdetect no está presente
        continue; // omite este si no hay NVFaxdetect instalado en este sistema
      }
            if($route['extension']=='' && $route['cidnum']){//solo callerID
                $extension='s/'.$route['cidnum'];
                $context=($route['pricid']=='CHECKED')?'ext-did-0001':'ext-did-0002';
            }else{
                if(($route['extension'] && $route['cidnum'])||($route['extension']=='' && $route['cidnum']=='')){//callerid+did / cualquiera/cualquiera
                    $context='ext-did-0001';
                }else{//solo did
                    $context='ext-did-0002';
                }
                $extension=($route['extension']!=''?$route['extension']:'s').($route['cidnum']==''?'':'/'.$route['cidnum']);
            }
      if ($route['legacy_email'] === null) {
              $ext->splice($context, $extension, 'dest-ext', new ext_setvar('FAX_DEST',str_replace(',','^',$route['destination'])));
      } else {
              $ext->splice($context, $extension, 'dest-ext', new ext_setvar('FAX_DEST','ext-fax^s^1'));
        if ($route['legacy_email']) {
                $fax_rx_email = $route['legacy_email'];
        } else {
          if (!isset($default_fax_rx_email)) {
                  $default_address = sql('SELECT value FROM fax_details WHERE `key` = \'fax_rx_email\'','getRow');
            $default_fax_rx_email = $default_address[0];
          }
          $fax_rx_email = $default_fax_rx_email;
        }
              $ext->splice($context, $extension, 'dest-ext', new ext_setvar('FAX_RX_EMAIL',$fax_rx_email));
      }
            //Si hay fax entrante, hay que establecer la detección de fax en yes si estamos en Asterisk 11 o más reciente
            if ($ast_ge_11) {
                $ext->splice($context, $extension, 'dest-ext', new ext_setvar('FAXOPT(faxdetect)', 'yes'));
            }
          $ext->splice($context, $extension, 'dest-ext', new ext_answer(''));
      if ($route['detection'] == 'nvfax') {
            $ext->splice($context, $extension, 'dest-ext', new ext_playtones('ring'));
            $ext->splice($context, $extension, 'dest-ext', new ext_nvfaxdetect($route['detectionwait'].",t"));
      } else {
            $ext->splice($context, $extension, 'dest-ext', new ext_wait($route['detectionwait']));
      }
        }
    }
}

function fax_hookProcess_core(){
    $display=isset($_REQUEST['display'])?$_REQUEST['display']:'';
    $action=isset($_REQUEST['action'])?$_REQUEST['action']:'';
    if ($display == 'did' && $action!=''){

      $cidnum=isset($_REQUEST['cidnum'])?$_REQUEST['cidnum']:'';
      $extension=isset($_REQUEST['extension'])?$_REQUEST['extension']:'';
      $extdisplay=isset($_REQUEST['extdisplay'])?$_REQUEST['extdisplay']:'';
      $enabled=isset($_REQUEST['faxenabled'])?$_REQUEST['faxenabled']:'false';
      $detection=isset($_REQUEST['faxdetection'])?$_REQUEST['faxdetection']:'';
      $detectionwait=isset($_REQUEST['faxdetectionwait'])?$_REQUEST['faxdetectionwait']:'';
      // drawselects() ya agrega el índice «FAX» al valor de gotoFAX y al nombre del selector hijo:
      // el destino llega en $_REQUEST[$_REQUEST['gotoFAX']], como goto0 en los demás módulos.
      $dest=isset($_REQUEST['gotoFAX'])?$_REQUEST['gotoFAX']:null;
      $dest=(is_string($dest) && isset($_REQUEST[$dest]))?$_REQUEST[$dest]:'';
    if ($enabled != 'legacy') {
      $legacy_email = null;
    } else {
        $legacy_email=isset($_REQUEST['legacy_email'])?$_REQUEST['legacy_email']:'';
    }
        fax_delete_incoming($extdisplay);    //elimina la entrada obsoleta al editar o eliminar
        if (($action == 'edtIncoming' || $action == 'addIncoming') && $enabled != 'false'){
            fax_save_incoming($cidnum,$extension,$enabled,$detection,$detectionwait,$dest,$legacy_email);
        }
    }
}


function fax_save_incoming($cidnum,$extension,$enabled,$detection,$detectionwait,$dest,$legacy_email){
    global $db;
  $legacy_email =  $legacy_email === null ? 'NULL' : "'".$db->escapeSimple("$legacy_email")."'";
    sql("INSERT INTO fax_incoming (cidnum, extension, detection, detectionwait, destination, legacy_email) VALUES ('".$db->escapeSimple($cidnum)."', '".$db->escapeSimple($extension)."', '".$db->escapeSimple($detection)."', '".$db->escapeSimple($detectionwait)."', '".$db->escapeSimple($dest)."',".$legacy_email.")");
}

function fax_save_settings($settings){
    global $db;
    if (is_array($settings)) foreach($settings as $key => $value){
        sql("REPLACE INTO fax_details (`key`, `value`) VALUES ('".$key."','".$db->escapeSimple($value)."')");
    }

    needreload();
}

function fax_save_user($faxext,$faxenabled,$faxemail = '',$faxattachformat = 'pdf') {
    global $db;
    $sql = 'REPLACE INTO fax_users (user, faxenabled, faxemail, faxattachformat) VALUES (?, ?, ?, ?)';
    $ret = $db->query($sql, array($faxext, $faxenabled, $faxemail, $faxattachformat));
    db_e($ret);

    return true;
}

function fax_sip_faxdetect(){
    global $asterisk_conf;
     return true;
}

//escribe res_fax.conf y res_fax_digium.conf
function fax_write_conf(){
    global $amp_conf, $WARNING_BANNER;
    $set=fax_get_settings();
    //res_fax.conf
    $data=$WARNING_BANNER;
    $data.="[general]\n";
    $data.="#include res_fax_custom.conf\n";
    $data.='minrate='.$set['minrate']."\n";
    $data.='maxrate='.$set['maxrate']."\n";
    $file=fopen($amp_conf['ASTETCDIR'].'/res_fax.conf','w');
    fwrite($file, $data);
    fclose($file);

    //res_fax_digium.conf
    $data=$WARNING_BANNER;
    $data.="[general]\n";
    $data.="#include res_fax_digium_custom.conf\n";
    $data.='ecm='.$set['ecm']."\n";
    $file=fopen($amp_conf['ASTETCDIR'].'/res_fax_digium.conf','w');
    fwrite($file, $data);
    fclose($file);

    chown($amp_conf['ASTETCDIR'].'/res_fax.conf','asterisk');
    chgrp($amp_conf['ASTETCDIR'].'/res_fax.conf','asterisk');
    chown($amp_conf['ASTETCDIR'].'/res_fax_digium.conf','asterisk');
    chgrp($amp_conf['ASTETCDIR'].'/res_fax_digium.conf','asterisk');
}

/**
 * Convierte un archivo a un formato distinto
 * @param string - tipo de conversión en el formato 'from2to'
 * @param string - ruta al archivo original
 * @param string - ruta donde guardar el archivo nuevo
 * @param bool - si se conserva o se elimina el archivo original
 *
 * @return string - ruta al pdf nuevo
 *
 * Conversiones soportadas:
 *    - pdf2tif
 *    - tif2pdf
 *    - ps2tif
 */
function fax_file_convert($type, $in, $out = '', $keep_orig = false, $opts = array()) {
    global $amp_conf;
    //asegura que el archivo exista
    if (!is_file($in)) {
        return false;
    }

    //establece el nombre del archivo de salida si no se especificó
    if (!$out) {
        switch ($type) {
            case 'pdf2tif':
            case 'ps2tif':
                $ext = '.tif';
                break;
            case 'tif2pdf':
                $ext = '.pdf';
                break;
        }
        $pathinfo = pathinfo($in);

        //php < 5.2 no proporciona filename
        if (!isset($pathinfo['filename'])) {
            $pathinfo['filename']
                = substr($pathinfo['basename'], 0,
                        strrpos($pathinfo['basename'],
                            '.' . $pathinfo['extension']
                        )
                );
        }

        $out = $pathinfo['dirname']
                    . '/'
                    . $pathinfo['filename']
                    . $ext;
    }

    //si el archivo existe, asume que ya fue convertido
    if (file_exists($out)) {
        return $out;
    }

    //asegura que el comando cli exista
    switch ($type) {
        case 'pdf2tif':
        case 'ps2tif':
            $gs = ipbx_which('gs');
            if (!$gs) {
                dbug('gs not found, not converting ' . $in);
                return $in;
            }
            $gs = $gs . ' -q -dNOPAUSE -dBATCH -sPAPERSIZE=letter ';
            break;
        case 'tif2pdf':
            $tiff2pdf = ipbx_which('tiff2pdf');
            if (!$tiff2pdf) {
                dbug('tiff2pdf not found, not converting ' . $in);
                return $in;
            }
            break;
    }

    //¡convierte!
    switch ($type) {
        case 'pdf2tif':
        case 'ps2tif':
            $cmd = $gs
                . '-sDEVICE=tiffg4 '
                . '-sOutputFile=' . $out . ' ' . $in;
            break;
        case 'tif2pdf':
            $cmd = $tiff2pdf
                    . ' -z '
                    . '-c "TlaniaPBX" '
                    . '-a "' . $amp_conf['PDFAUTHOR'] . '" '
                    . (isset($opts['title']) ? '-t "' . $opts['title'] . '" ' : '')
                    . '-o ' . $out . ' ' . $in;
            break;
        default:
            break;
    }

    exec($cmd, $ret, $status);

    //elimina el original
    if ($status === 0 && !$keep_orig) {
        unlink($in);
    }

    return $status === 0 ? $out : $in;
}

/**
 * Obtiene información de un archivo tiff. Requiere tiffinfo
 * @param string - ruta absoluta al archivo
 * @param string - opción específica a recibir
 *
 * @return mixed - si $opt existe devuelve una cadena, de lo contrario false bool,
 * en otro caso un arreglo de detalles
 */
function fax_tiffinfo($file, $opt = '') {
    //asegura que el archivo exista
    if (!is_file($file)) {
        return false;
    }

    $tiffinfo    = ipbx_which('tiffinfo');
    $info        = array();

    if (!$tiffinfo) {
        return false;
    }
    exec($tiffinfo . ' ' . $file, $output);

    if ($output && strpos($output[0], 'Not a TIFF or MDI file') === 0) {
        return false;
    }

    foreach ($output as $out) {
        $o = explode(':', $out, 2);
        $info[trim($o[0])] = isset($o[1]) ? trim($o[1]) : '';
    }

    if (!$info) {
        return false;
    }

    //procesamiento de casos especiales
    //Page Number: formato por defecto = 0-0. Usa solo el primer grupo de dígitos, incrementado en 1
    $info['Page Number'] = explode('-', $info['Page Number']);
    $info['Page Number'] = $info['Page Number'][0] + 1;

    if ($opt) {
        return isset($info[$opt]) ? $info[$opt] : false;
    }

    return $info;
}
?>
