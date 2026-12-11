<?php 
if (!defined('TLANIAPBX_IS_AUTH')) { die('No direct script access allowed'); }
/* $Id:$ */

//usado para obtener información del módulo
function customcontexts_getmodulevalue($id) {
    static $moduledisplayname = null;
    static $moduleversion = null;
    global $db;
    switch ($id) {
      case 'moduledisplayname':
      if ($moduledisplayname === null) {
          $module_info = module_getinfo('customcontexts');
          $moduledisplayname = $module_info['customcontexts']['name'];
      }
      return $moduledisplayname;
        break;
      case 'moduleversion':
      if ($moduleversion === null) {
        $moduleversion = modules_getversion('customcontexts');
      }
      return $moduleversion;
        break;
      default:
        $sql = "select value from customcontexts_module where id = '$id'";
        $results = $db->getAll($sql);
        if(DB::IsError($results)) {
            $results = null;
        }
        return isset($results)?$results[0][0]:null;
    }
}

// Texto que se muestra para una descripción guardada (include o contexto). Las de fábrica se
// guardan en inglés o con el nombre del include; se traducen solo con el catálogo de
// customcontexts, así que una descripción escrita por el administrador se muestra tal cual.
// $include distingue los includes que el plan de marcado siembra con la misma descripción:
// ringgroups agrega «ext-group» (marcar el número del grupo) y «grps» (las llamadas a cada
// miembro cuando el grupo pide confirmar la llamada) con el mismo comentario «Ring Groups».
function customcontexts_description_label($stored, $include = null) {
    $stored = (string)$stored;
    if ($stored === '') {
        return '';
    }
    if ($include === 'grps' && ($stored === 'Ring Groups' || $stored === _dgettext('ringgroups', 'Ring Groups'))) {
        return _dgettext('customcontexts', 'Ring Groups (call confirmation)');
    }
    return _dgettext('customcontexts', $stored);
}

// Valor que se guarda de un campo de descripción: si el administrador no lo cambió (llega la
// traducción que se le mostró), se conserva el valor guardado en lugar del texto traducido.
function customcontexts_description_submitted($submitted, $stored, $include = null) {
    if ($stored !== null && (string)$submitted === customcontexts_description_label($stored, $include)) {
        return (string)$stored;
    }
    return $submitted;
}

// Regla de las descripciones (clase e includes). Solo se guardan en la base de datos y se
// muestran en las páginas del módulo; no llegan al plan de marcado. Se admite cualquier texto
// (letras con acento, números, espacios, guiones, puntuación) excepto vacío, comillas, barra
// invertida, < y >, que romperían la consulta SQL o el HTML donde se muestran.
function customcontexts_description_jsvalidation() {
    return 'isWhitespace() || /[\'"\\\\<>\\x00-\\x1f]/.test()';
}

function customcontexts_description_errmsg() {
    return __('Description may not be left blank and may not contain quotes, backslashes or the < and > signs');
}

function customcontexts_description_valid($text) {
    $text = (string)$text;
    return trim($text) !== '' && !preg_match('/[\'"\\\\<>\x00-\x1f]/', $text);
}

// Comprueba la descripción de la clase y las de sus includes; si alguna no es válida deja el
// mensaje para la página y devuelve false (no se guarda nada).
function customcontexts_descriptions_ok($description, $includes = array()) {
    $all = array_merge(array($description), is_array($includes) ? array_values($includes) : array());
    foreach ($all as $text) {
        if (!is_string($text) || !customcontexts_description_valid($text)) {
            $_SESSION['msg'] = base64_encode(customcontexts_description_errmsg());
            $_SESSION['msgtype'] = 'error';
            $_SESSION['msgtstamp'] = time();
            return false;
        }
    }
    return true;
}

//usado para obtener información del módulo
function customcontexts_setmodulevalue($id,$value) {
    global $db;
    $sql = "update customcontexts_module set value = '$value' where id = '$id'";
    $db->query($sql);
}

//después de crear el dialplan y dejarlo listo para inyección, se toman los includes de cualquier contexto que el usuario agregó en admin
function customcontexts_hookGet_config($engine) {
    global $db;
    global $ext;
    switch($engine) {
    case 'asterisk':
        $sql = 'UPDATE customcontexts_includes_list SET missing = 1 WHERE context 
            NOT IN (SELECT context FROM customcontexts_contexts_list WHERE locked = 1)';
        $db->query($sql);
        $sql = 'SELECT context FROM customcontexts_contexts_list';
        $sections = $db->getAll($sql);
        if(DB::IsError($sections)) {
            $sections = null;
        }
        foreach ($sections as $section) {
            $section = $section[0];
            $i = 0;
            if (isset($ext->_includes[$section])) {
                foreach ($ext->_includes[$section] as $include) {
                    $i = $i + 1;
                    if ($section == 'outbound-allroutes') {
                        $sql = 'INSERT INTO customcontexts_includes_list 
                            (context, include, description, missing, sort)
                            VALUES ("'.$section.'", "'.$include['include'].'",
                                "'.$include['comment'].'", "0", "'.($i+100).'") 
                                ON DUPLICATE KEY UPDATE sort = "'.($i+100).'", missing = "0"';
                        $db->query($sql);
                    } else {
                        $sql = 'UPDATE customcontexts_includes_list SET missing = "0", sort = "'.$i.'" 
                            WHERE context = "'.$section.'" and include = "'.$include['include'].'"';
                        $db->query($sql);
                    }
                    $comment = ($include['comment']=='')?$include['include']:$include['comment'];
                    $sql = 'INSERT IGNORE INTO customcontexts_includes_list 
                        (context, include, description, sort) 
                        VALUES ("'.$section.'", "'.$include['include'].'", 
                        "'.$comment.'", "'.$i.'")';
                    $db->query($sql);
                }
            }
        }
        $sql = "delete from  customcontexts_includes_list where missing = 1";
        $db->query($sql);
        break;
    }
}

// proveer hook para el enrutamiento
function customcontexts_hook_core($viewing_itemid, $target_menuid) {
    switch ($target_menuid) {
        // solo mostrar para el enrutamiento saliente
        case 'routing':
            /*$route = substr($viewing_itemid,4);$hookhtml = '';return $hookhtml;*/
            return '';
        break;
        default:
                return false;
        break;
    }
}

//esto lista todos los includes de la base de datos sql (del contexto solicitado) que se extrajeron del dialplan
//de cualquier contexto que el usuario ingresó en admin; la información se guardó en la base de datos en la última recarga

function customcontexts_getincludeslist($context) {
	global $db;
	$tmparray=array();
//    $sql = "select include, description from customcontexts_includes_list where context = '".$context."' order by description";
    $sql = "SELECT include, customcontexts_includes_list.description, 
                    COUNT(customcontexts_contexts_list.context) AS preemptcount  
                    FROM customcontexts_includes_list 
                    LEFT OUTER JOIN customcontexts_contexts_list 
                    ON include = customcontexts_contexts_list.context 
                    WHERE customcontexts_includes_list.context = '$context' 
                    GROUP BY include, customcontexts_includes_list.description 
                    ORDER BY customcontexts_includes_list.sort,
                    customcontexts_includes_list.description";
    $results = $db->getAll($sql);
    if(DB::IsError($results)) {
        $results = null;
    }
    foreach ($results as $val) {
        $tmparray[] = array($val[0], $val[1], $val[2]);
    }
    return $tmparray;
}

//lista los contextos que el usuario ingresó en admin para que los analicemos en busca de includes disponibles para sus contextos personalizados
function customcontexts_getcontextslist() {
    global $db;
    $sql = "select context, description from customcontexts_contexts_list order by description";
    $results = $db->getAll($sql);
    if(DB::IsError($results)) {
        $results = null;
    }
    foreach ($results as $val) {
        $tmparray[] = array($val[0], $val[1]);
    }
    return $tmparray;
}

//estas son las selecciones de includes del usuario para el contexto personalizado elegido
function customcontexts_getincludes($context) {
	global $db, $amp_conf;
//    $sql = "select customcontexts_contexts_list.context, customcontexts_contexts_list.description as contextdescription, customcontexts_includes_list.include, customcontexts_includes_list.description, if(saved.include is null, 'no', if(saved.timegroupid is null, 'yes', saved.timegroupid)) as allow, saved.sort from customcontexts_contexts_list inner join customcontexts_includes_list on customcontexts_contexts_list.context = customcontexts_includes_list.context left outer join (select * from customcontexts_includes where context = '$context') saved on customcontexts_includes_list.include = saved.include order by customcontexts_contexts_list.description, customcontexts_includes_list.description";
    $sql = "SELECT customcontexts_contexts_list.context, 
                    customcontexts_contexts_list.description AS contextdescription, 
                    customcontexts_includes_list.include, 
                    customcontexts_includes_list.description, 
                    IF(saved.include is null, 'no', 
                        IF(saved.timegroupid is null, IF(saved.userules is null, 'yes', saved.userules),
                    saved.timegroupid)) AS allow, 
                    IF(saved.sort is null,customcontexts_includes_list.sort,saved.sort) AS sort, 
                    COUNT(preemptcheck.context) AS preemptcount FROM customcontexts_contexts_list 
                    INNER JOIN customcontexts_includes_list 
                    ON customcontexts_contexts_list.context = customcontexts_includes_list.context 
                    LEFT OUTER JOIN (SELECT * from customcontexts_includes WHERE context = '$context')  AS saved 
                    ON customcontexts_includes_list.include = saved.include 
                    LEFT OUTER JOIN customcontexts_contexts_list preemptcheck 
                    ON customcontexts_includes_list.include = preemptcheck.context 
                    LEFT OUTER JOIN  outbound_route_sequence 
                    ON REPLACE(customcontexts_includes_list.include,'outrt-','') = outbound_route_sequence.route_id
                    GROUP BY customcontexts_contexts_list.context, 
                    customcontexts_contexts_list.description, 
                    customcontexts_includes_list.include, 
                    customcontexts_includes_list.description, 
                    IF(saved.include is null, 'no', 
                        IF(saved.timegroupid is null, 'yes', saved.timegroupid)), 
                    saved.sort,  
                    customcontexts_contexts_list.description
                    ORDER BY 
                    IF(saved.sort is null,201,saved.sort), 
                    customcontexts_includes_list.sort,
          outbound_route_sequence.seq,
                    customcontexts_contexts_list.description, 
		    customcontexts_includes_list.description";

	if(preg_match("/qlite/i",$amp_conf['AMPDBENGINE'])) {
	    $sql = str_replace("IF(","IIF(",$sql);
        }
    $results = sql($sql,'getAll');
    foreach ($results as $val){
        $tmparray[] = array($val[0], $val[1], $val[2], $val[3], $val[4], $val[5], $val[6]);
    }
    //0-context 1-contextdescription  2-include  3-description 4-allow 5-sort    6-preemptcount
    return $tmparray;
}

//estos son los contextos personalizados del usuario
function customcontexts_getcontexts() {
    global $db;
    $tmparray = array();
    $sql = "select context, description from customcontexts_contexts order by description";
    $results = $db->getAll($sql);
    if(DB::IsError($results)) {
        $results = array();
    }
    foreach ($results as $val) {
        $tmparray[] = array($val[0], $val[1]);
    }
    return $tmparray;
}

/* 
 * permitir que la recarga obtenga nuestra configuración
 * agregamos todos los contextos personalizados del usuario e incluimos los includes que seleccionó
 * quizás también permitir que el usuario especifique un destino no válido
 */ 
function customcontexts_get_config($engine) {
  global $ext;
  switch($engine) {
    case 'asterisk':
    global $db;
    $sql = "SELECT context, dialrules, faildestination, featurefaildestination, 
                    failpin, featurefailpin FROM customcontexts_contexts";
    $results = $db->getAll($sql);
    if(DB::IsError($results)) { 
        $results = null;
    }
    foreach ($results as $val) {
        $context = $val[0];
        //$ext->_exts[$context][] = null;
        //parcialmente tomado del enrutamiento saliente
        $dialpattern = explode("\n",$val[1]);
        if (!$dialpattern) {
            $dialpattern = array();
        }
        foreach (array_keys($dialpattern) as $key) {
            //recortar
            $dialpattern[$key] = trim($dialpattern[$key]);
            
            // quitar los espacios en blanco
            if ($dialpattern[$key] == "") {
                unset($dialpattern[$key]);
            } else {
            
	    // quitar los guiones bajos iniciales (eso se hace en el backend)
            if ($dialpattern[$key][0] == "_") {
                $dialpattern[$key] = substr($dialpattern[$key],1);
            }
            }
        }
        // verificar duplicados y volver a secuenciar
        $dialpattern = array_values(array_unique($dialpattern));
        if (is_array($dialpattern)) {
            foreach ($dialpattern as $pattern) {
                if (false !== ($pos = strpos($pattern,"|"))) {
                    // tenemos un | que significa no pasar los dígitos
                    // (es decir, 9|NXXXXXX debe usar el patrón _9NXXXXXX pero pasar solo NXXXXXX, sin el 9 inicial)
                    
                    $pattern = str_replace("|","",$pattern); // quitar todos los |
                    $exten = "EXTEN:".$pos; // cortar el dígito inicial
                } else {
                    // pasamos el número marcado completo tal cual
                    $exten = "EXTEN"; 
                }
                
                if (!preg_match("/^[0-9*]+$/",$pattern)) { 
                    // nota: # no está aquí, ya que asterisk no lo reconoce como un dígito normal, por lo que requiere coincidencia con patrón _
                    
                    // no son estrictamente dígitos, así que debe tener patrones; anteponer _
                    $pattern = "_".$pattern;
                }
                $ext->add($context,$pattern, '', new ext_goto('1','${'.$exten.'}',$context.'_rulematch')); 
            }
        }
        //cambiar a la primera línea para denegar todo acceso cuando se elimina el grupo de tiempo
        //$sql = "select include, time from customcontexts_includes left outer join customcontexts_timegroups_detail on  customcontexts_includes.timegroupid = customcontexts_timegroups_detail.timegroupid where context = '".$context."' and (customcontexts_includes.timegroupid is null or customcontexts_timegroups_detail.timegroupid is not null) order by sort";
        $sql  = "SELECT include, time, userules, seq FROM customcontexts_includes 
                        LEFT OUTER JOIN timegroups_details
                        ON  customcontexts_includes.timegroupid = timegroups_details.timegroupid 
                        LEFT OUTER JOIN  outbound_route_sequence 
                        ON REPLACE(include,'outrt-','') = outbound_route_sequence.route_id
                        WHERE context = '$context' ORDER BY sort, seq";
        $results2 = $db->getAll($sql);
        if(DB::IsError($results2)) {
            $results2 = null;
        }
        foreach ($results2 as $inc) {
            $time = isset($inc[1])?','.$inc[1]:'';
            $time = str_replace("|", ",", $time);
            switch ($inc[2]) {
                case 'allowmatch':
                    if (is_array($dialpattern)) {
                        $ext->addInclude($context.'_rulematch',$inc[0].$time);
                    }
                break;
                case 'denymatch':
                    $ext->addInclude($context,$inc[0].$time);
                break;
                default:
                    $ext->addInclude($context,$inc[0].$time);
                    if (is_array($dialpattern)) {
                        $ext->addInclude($context.'_rulematch',$inc[0].$time);
                    }
                break;
            }
        }
        //estos van en un formato extraño "exten => s,1,Macro(hangupcall,)"
        //preferiría usar la clase base de extensiones para escribirlo normalmente, pero hay un bug en la clase (ticket 1453 del trac de Tlania)
        $ext->add($context,'s', '', new ext_macro('hangupcall')); 
        $ext->add($context,'h', '', new ext_macro('hangupcall'));
        $ext->addInclude($context,$context.'_bad-number');
        $ext->addInclude($context,'bad-number');
        if (is_array($dialpattern)) {
            $ext->add($context.'_rulematch','s', '', new ext_macro('hangupcall')); 
            $ext->add($context.'_rulematch','h', '', new ext_macro('hangupcall'));
            $ext->addInclude($context.'_rulematch',$context.'_bad-number');
            $ext->addInclude($context.'_rulematch','bad-number');
        }
        $ext->_exts[$context.'_bad-number'][] = null;
        if (isset($val[2]) && (!$val[2] == '')) {
            $goto = explode(',',$val[2]);
            if (isset($val[4]) && ($val[4] <> '')) {
                $ext->add($context.'_bad-number', '_X.', '', new ext_authenticate($val[4]));
            }
            $ext->add($context.'_bad-number', '_X.', '', new ext_goto($goto[2],$goto[1],$goto[0]));
        }
        if (isset($val[3]) && (!$val[3] == '')) {
            $goto = explode(',',$val[3]);
            if (isset($val[5]) && ($val[5] <> '')) {
                $ext->add($context.'_bad-number', '_*.', '', new ext_authenticate($val[5]));
            }
            $ext->add($context.'_bad-number', '_*.', '', new ext_goto($goto[2],$goto[1],$goto[0]));
        }
    }
  break;
  }
}

// devuelve un arreglo asociativo con las claves 'destination' y 'description'
// permite elegir contextos personalizados como destinos
//esto puede parecer extraño, pero funciona: simplemente envía al usuario a la EXTEN que marcó (u opción de IVR) dentro del contexto seleccionado
function customcontexts_destinations() {
    $contexts =  customcontexts_getcontexts();
    $extens[] = array('destination' => 'from-internal,${EXTEN},1', 'description' => _dgettext('customcontexts','Full Internal Access'));
    if (is_array($contexts)) {
        foreach ($contexts as $r) {
            $extens[] = array('destination' => $r[0].',${EXTEN},1', 'description' => $r[1]);
        }
    }

    return $extens;
}

//hook por fuerza bruta a las páginas de dispositivos y extensiones para informar al usuario que puede colocar estos dispositivos en sus contextos personalizados
function customcontexts_configpageinit($dispnum) {

  global $currentcomponent;
  $extdisplay = isset($_REQUEST['extdisplay'])?$_REQUEST['extdisplay']:null;
  if ($extdisplay == '') {
    return true;
  }

  if ($dispnum == 'devices' || $dispnum == 'extensions') {
    $device_info = core_devices_get($extdisplay);
    if (empty($device_info)) {
        return true;
    } else {
      $tech = $device_info['tech'];
      switch ($tech) {
        case 'iax2':
        case 'iax':
        case 'sip':
        case 'pjsip':
        case 'dahdi':
        case 'zap':
          $_REQUEST['tech'] = $tech;
          $_REQUEST['customcontext'] = $device_info['context'];
        break;
        default:
          return true;
      }
    }
  } else {
    return true;
  }

    $contextssel  = customcontexts_getcontexts();
    $currentcomponent->addoptlistitem('contextssel', 'from-internal', _dgettext('customcontexts','ALLOW ALL (Default)'));
    foreach ($contextssel as $val) {
        $currentcomponent->addoptlistitem('contextssel', $val[0], $val[1]);
    }
    $currentcomponent->setoptlistopts('contextssel', 'sort', false);

    switch ($dispnum) {
        case 'devices':
            $currentcomponent->addguifunc('customcontexts_devices_configpageload');
        break;
        case 'extensions':
          $currentcomponent->addguifunc('customcontexts_extensions_configpageload');
        break;
    }
}

//función de hook de la GUI
function customcontexts_devices_configpageload() {
  global $currentcomponent;

    $extdisplay = isset($_REQUEST['extdisplay'])?$_REQUEST['extdisplay']:null;
  $tech = $_REQUEST['tech'];
  $curcontext = $_REQUEST['customcontext'];

    $hlp = _dgettext('customcontexts','You have the %s  Module installed! You can select a class of service from this list to limit this user to portions of the dialplan you defined in the %s module.');

    $currentcomponent->addguielem(__('Extension Options'), new gui_selectbox('customcontext', $currentcomponent->getoptlist('contextssel'), $curcontext, __('Class of Service'), sprintf($hlp,customcontexts_getmodulevalue('moduledisplayname'),customcontexts_getmodulevalue('moduledisplayname')),true, "javascript:if (document.frm_devices.customcontext.value) {document.frm_devices.devinfo_context.value = document.frm_devices.customcontext.value} else {document.frm_devices.devinfo_context.value = 'from-internal'}"),2);

  $js = '<script>$(document).ready(function(){$("#devinfo_context").parent().parent().hide();});</script>';
  $currentcomponent->addguielem(__('Extension Options'), new guielement('test-html', $js, ''));
}

//función de hook de la GUI
function customcontexts_extensions_configpageload() {
  global $currentcomponent;

    $extdisplay = isset($_REQUEST['extdisplay'])?$_REQUEST['extdisplay']:null;
  $tech = $_REQUEST['tech'];
  $curcontext = $_REQUEST['customcontext'];

    $hlp = _dgettext('customcontexts','You have the %s  Module installed! You can select a class of service from this list to limit this user to portions of the dialplan you defined in the %s module.');

    $currentcomponent->addguielem(__('Extension Options'), new gui_selectbox('customcontext', $currentcomponent->getoptlist('contextssel'), $curcontext, __('Class of Service'), sprintf($hlp,customcontexts_getmodulevalue('moduledisplayname'),customcontexts_getmodulevalue('moduledisplayname')) ,true, "javascript:if (document.frm_extensions.customcontext.value) {document.frm_extensions.devinfo_context.value = document.frm_extensions.customcontext.value} else {document.frm_extensions.devinfo_context.value = 'from-internal'}"),2);

  $js = '<script>$(document).ready(function(){$("#devinfo_context").parent().parent().hide();});</script>';
  $currentcomponent->addguielem(__('Extension Options'), new guielement('test-html', $js, ''));
}

/*
 * auxiliar de la página admin
 * usamos estilos de la gui, por lo que hay muy poco en la página
 * la página admin sirve para listar los contextos _existentes_ y analizarlos en busca de includes
 * estos contextos/includes pueden etiquetarse con una descripción para que el usuario los seleccione en la página de contextos personalizados
 */ 
function customcontexts_customcontextsadmin_configpageinit($dispnum) {
global $currentcomponent;
    switch ($dispnum) {
        case 'customcontextsadmin':
            $currentcomponent->addguifunc('customcontexts_customcontextsadmin_configpageload');
            $currentcomponent->addprocessfunc('customcontexts_customcontextsadmin_configprocess', 5);  
        break;
    }
}

//este es el trabajo pesado de mostrar la página admin
function customcontexts_customcontextsadmin_configpageload() {
    global $currentcomponent;
    $contexterr = __('Class may not be left blank and must contain only letters, numbers and a few select characters!');
    $descerr = customcontexts_description_errmsg();
    $descrule = customcontexts_description_jsvalidation();
    $extdisplay = isset($_REQUEST['extdisplay'])?$_REQUEST['extdisplay']:null;
    $action= isset($_REQUEST['action'])?$_REQUEST['action']:null;
    if ($action == 'del') {
        $currentcomponent->addguielem('_top', new gui_pageheading('title', sprintf(__("Class %s deleted"),$extdisplay), false), 0);
    } else {
        //es necesario obtener el nombre/tipo del módulo dinámicamente
        $query = ($_SERVER['QUERY_STRING'])?$_SERVER['QUERY_STRING']:'type=tool&display=customcontextsadmin&extdisplay='.$extdisplay;
        $delURL = $_SERVER['PHP_SELF'].'?'.$query.'&action=del';
        $info = sprintf(__('The context which contains includes which you would like to make available to %s. Any context you enter here will be parsed for includes and you can then include them in your own %s. Removing them here does NOT delete the context, rather makes them unavailable to your %s.'),customcontexts_getmodulevalue('moduledisplayname'),customcontexts_getmodulevalue('moduledisplayname'),customcontexts_getmodulevalue('moduledisplayname'));
      $currentcomponent->addguielem('_top', new gui_hidden('action', ($extdisplay ? 'edit' : 'add')));
        if (!$extdisplay) {
            $currentcomponent->addguielem('_top', new gui_pageheading('title', __("Add Class"), false), 0);
            $currentcomponent->addguielem('Class', new gui_textbox('extdisplay', '', __('Class'), $info, 'isWhitespace() || !isFilename()', $contexterr, false), 3);
            $currentcomponent->addguielem('Class', new gui_textbox('description', '', __('Description'), sprintf(__('This will display as a heading for the available includes on the %s page'),__(customcontexts_getmodulevalue('moduledisplayname'))), $descrule, $descerr, false), 3);
        }    else {
            $savedcontext = customcontexts_customcontextsadmin_get($extdisplay);
            $context = $savedcontext[0];
            $description = customcontexts_description_label($savedcontext[1]);   // las clases de fábrica se guardan en inglés al instalar
            $locked = $savedcontext[2];
            $currentcomponent->addguielem('_top', new gui_hidden('extdisplay', $extdisplay));
            $currentcomponent->addguielem('_top', new gui_pageheading('title', __("Edit Class").": $description", false), 0);
            if ($locked == false) {            
                //$currentcomponent->addguielem('_top', new gui_link('del', __("Remove Class").": $context", $delURL, true, false), 0);
            }
            else
            {
                $currentcomponent->disableDelete();
                $currentcomponent->addguielem('_top', new gui_label('del', sprintf(__("Class %s cannot be removed"),$context), true, 'has-background-warning'), 0);
            }
            $currentcomponent->addguielem('Class', new gui_textbox('description', $description, __('Description'), sprintf(__('This will display as a heading for the available includes on the %s page'),__(customcontexts_getmodulevalue('moduledisplayname'))), $descrule, $descerr, false), 3);
            $inclist = customcontexts_getincludeslist($extdisplay);
            foreach ($inclist as $val) {
                if ($val[2] > 0) {
                    $currentcomponent->addguielem('Includes Descriptions', new gui_textbox('includes['.$val[0].']', customcontexts_description_label($val[1], $val[0]), '<font color="red"><strong>'.$val[0].'</strong></font>', sprintf(__('This will display as the name of the include on the %s page'),__(customcontexts_getmodulevalue('moduledisplayname'))).'<BR><font color="red"><strong>'.__('NOTE: This include should have a description denoting the fact that allowing it may allow another ENTIRE context!').'</strong></font>', $descrule, $descerr, false), 3);
                } else {
                    $currentcomponent->addguielem('Includes Descriptions', new gui_textbox('includes['.$val[0].']', customcontexts_description_label($val[1], $val[0]), $val[0], sprintf(__('This will display as the name of the include on the %s page'),__(customcontexts_getmodulevalue('moduledisplayname'))), $descrule, $descerr, false), 3);
                }

            }
        }
    }
}


//manejar el botón de envío de admin
function customcontexts_customcontextsadmin_configprocess() {
    $action      = isset($_REQUEST['action'])      ? $_REQUEST['action']      : null;
    $context     = isset($_REQUEST['extdisplay'])  ? $_REQUEST['extdisplay']  : null;
    $description = isset($_REQUEST['description']) ? $_REQUEST['description'] : null;

    switch ($action) {
    case 'add':
        if (!customcontexts_descriptions_ok($description)) {
            return;
        }
        customcontexts_customcontextsadmin_add($context,$description);
        $_SESSION['msg']=base64_encode(_dgettext('amp','Item has been added'));
        $_SESSION['msgtype']='success';
        $_SESSION['msgtstamp']=time();
        redirect_standard();
    break;
    case 'edit':
        $includes = isset($_REQUEST['includes'])?$_REQUEST['includes']:null;
        if (!customcontexts_descriptions_ok($description, $includes)) {
            return;
        }
        $saved = customcontexts_customcontextsadmin_get($context);
        $description = customcontexts_description_submitted($description, $saved[1]);
        customcontexts_customcontextsadmin_edit($context,$description);
        customcontexts_customcontextsadmin_editincludes($context,$includes);
        $_SESSION['msg']=base64_encode(_dgettext('amp','Item has been saved'));
        $_SESSION['msgtype']='success';
        $_SESSION['msgtstamp']=time();
        redirect_standard('extdisplay');
    break;
    case 'del':
    case 'delete':
        customcontexts_customcontextsadmin_del($context);
        $_SESSION['msg']=base64_encode(_dgettext('amp','Item has been deleted'));
        $_SESSION['msgtype']='warning';
        $_SESSION['msgtstamp']=time();
        redirect_standard();
    break;
    }
}


//recuperar un solo contexto para la página admin
function customcontexts_customcontextsadmin_get($context) {
    global $db;
    $sql = "select context, description, locked from customcontexts_contexts_list where context = '$context'";
    $results = $db->getAll($sql);
    if(DB::IsError($results)) {
         $results = null;
    }
    $tmparray = array($results[0][0], $results[0][1], $results[0][2]);
    return $tmparray;
}

//agregar un solo contexto para admin
function customcontexts_customcontextsadmin_add($context,$description) {
    global $db;
    $sql = "insert into customcontexts_contexts_list (context, description) VALUES ('$context','$description')";
    $db->query($sql);
    needreload();
}

//eliminar un solo contexto de admin
function customcontexts_customcontextsadmin_del($context) {
    global $db;
    $sql = "delete from customcontexts_includes_list where context = '$context'";
    $db->query($sql);
    $sql = "delete from customcontexts_contexts_list where context = '$context'";
    $db->query($sql);
    needreload();
}

//actualizar un solo contexto para admin
function customcontexts_customcontextsadmin_edit($context,$description) {
    global $db;
    $sql = "update customcontexts_contexts_list set description = '$description' where context = '$context'";
    $db->query($sql);
    needreload();
}

//editar los includes de un solo contexto de admin
function customcontexts_customcontextsadmin_editincludes($context,$includes) {
    global $db;
    // descripciones guardadas, para no reemplazarlas por su traducción si no cambiaron
    $old = array();
    $rows = $db->getAll("select include, description from customcontexts_includes_list where context = '$context'");
    if (!DB::IsError($rows) && is_array($rows)) {
        foreach ($rows as $row) {
            $old[$row[0]] = $row[1];
        }
    }
    // solo se toca la descripción: borrar y reinsertar la fila dejaba en 0 las columnas sort y
    // missing, y el orden del plan de marcado se perdía hasta el siguiente «Aplicar Cambios»
    foreach (array_keys($old) as $key) {
        if (!array_key_exists($key, $includes)) {
            $db->query("delete from customcontexts_includes_list where context = '$context' and include = '$key'");
        }
    }
    foreach ($includes as $key=>$val) {
        $val = customcontexts_description_submitted($val, isset($old[$key]) ? $old[$key] : null, $key);
        if (!array_key_exists($key, $old)) {
            $db->query("insert into customcontexts_includes_list (context, include, description) values ('$context','$key','$val')");
        } elseif ($val !== $old[$key]) {
            $db->query("update customcontexts_includes_list set description = '$val' where context = '$context' and include = '$key'");
        }
    }
    needreload();
}

//---------------------------------------------

/* auxiliar de la página de contextos personalizados
 * usamos estilos de la gui, por lo que hay muy poco en la página
 * la página de contextos personalizados sirve para crear _nuevos_ contextos para usar en el dialplan
 * estos contextos pueden incluir cualquier include que se haya puesto a disposición desde admin
 */ 
function customcontexts_customcontexts_configpageinit($dispnum) {
    global $currentcomponent;
    switch ($dispnum) {
    case 'customcontexts':
            $currentcomponent->addoptlistitem('includeyn', 'yes', _dgettext('customcontexts','Allow'));
            $currentcomponent->addoptlistitem('includeyn', 'no', _dgettext('customcontexts','Deny'));
            $currentcomponent->addoptlistitem('includeyn', 'allowmatch', _dgettext('customcontexts','Allow Rules'));
            $currentcomponent->addoptlistitem('includeyn', 'denymatch', _dgettext('customcontexts','Deny Rules'));
            $timegroups = timeconditions_timegroups_list_groups();
            foreach ($timegroups as $val) {
                $currentcomponent->addoptlistitem('includeyn', $val[0], $val[1]);
            }
            $currentcomponent->setoptlistopts('includeyn', 'sort', false);
            for($i = 0; $i <= 300; $i++) { 
                $currentcomponent->addoptlistitem('includesort', $i - 50, $i);
            }
            $currentcomponent->addguifunc('customcontexts_customcontexts_configpageload');
            $currentcomponent->addprocessfunc('customcontexts_customcontexts_configprocess', 5);  
        break;
    }
}

//renderizar realmente la página de contextos personalizados
function customcontexts_customcontexts_configpageload() {
global $currentcomponent;
    $contexterr = __('Class may not be left blank and must contain only letters, numbers and a few select characters!');
    $descerr = customcontexts_description_errmsg();
    $extdisplay = isset($_REQUEST['extdisplay'])?$_REQUEST['extdisplay']:null;
    $action= isset($_REQUEST['action'])?$_REQUEST['action']:null;
    $showsort = isset($_REQUEST['showsort'])?$_REQUEST['showsort']:null;
    if (isset($showsort) && $showsort <> customcontexts_getmodulevalue('displaysortforincludes')) {
        customcontexts_setmodulevalue('displaysortforincludes', $showsort);
    }
    if ($action == 'del') {
        $currentcomponent->addguielem('_top', new gui_pageheading('title', sprintf(__("Class %s deleted"),$extdisplay), false), 0);
    } else {
        //es necesario obtener el nombre/tipo de la página dinámicamente
        //causaba problemas al duplicar o eliminar después de duplicar o renombrar
        //$query = ($_SERVER['QUERY_STRING'])?$_SERVER['QUERY_STRING']:'type=setup&display=customcontexts&extdisplay='.$extdisplay;
        $query = 'type=setup&display=customcontexts&extdisplay='.$extdisplay;
        $delURL = $_SERVER['PHP_SELF'].'?'.$query.'&action=del';
        $dupURL = htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES, 'UTF-8').'?'.$query.'&action=dup';
        $info = __('Class of service name. It will be available in your dialplan. These classes of service can be used as a context for a device/extension to allow them limited access to your dialplan.');
        if (!$extdisplay) {
            $currentcomponent->addguielem('_top', new gui_pageheading('title', __("Add Class"), false), 0);
            $currentcomponent->addguielem('Class', new gui_textbox('extdisplay', '', __('Class'), $info, 'isWhitespace() || !isFilename()', $contexterr, false), 3);
            $currentcomponent->addguielem('Class', new gui_textbox('description', '', __('Description'), __('This will display as the name of this class of service.'), customcontexts_description_jsvalidation(), $descerr, false), 3);
        }    else {
            $savedcontext = customcontexts_customcontexts_get($extdisplay);
            $context = $savedcontext[0];
            $description = $savedcontext[1];
            $rulestext = $savedcontext[2];
            $faildest  = $savedcontext[3];
            $featurefaildest  = $savedcontext[4];
            $failpin  = $savedcontext[5];
            $featurefailpin  = $savedcontext[6];
            $currentcomponent->addguielem('_top', new gui_hidden('extdisplay', $extdisplay));
            $currentcomponent->addguielem('_top', new gui_pageheading('title', __("Edit Class").": $description", false), 0);
            //$currentcomponent->addguielem('_top', new gui_link('del', __("Delete Class")." $context", $delURL, true, false), 0);

//            $confirm_msg = sprintf(__('Are you sure you want to delete %s ?'),$context);
            //            $currentcomponent->addguielem('_top', new guielement('del', '<tr><td colspan ="2"><a href="'.$delURL.'" onclick="return confirm(\''.$confirm_msg.'\')"> <span><img width="16" height="16" border="0" title="'.__('Delete Class').' '.$context.'" alt="" src="images/core_delete.png"></span> '.__('Delete Class').' '.$context.'</a></td></tr>', ''),3);
            //
            //
            //
            //
            $label="<span class='icon is-small is-left'><i class='fa fa-plus'></i></span>";
            $label .='<span>'.__('Duplicate Class').'</span>';
            //echo "<a href='".$trunk['url']."'><button class='button is-link is-light'>".$label."</button></a><br /><br />";


            //$currentcomponent->addguielem('_top', new gui_link('dup', '<span><img width="16" height="16" border="0" title="'.__('Duplicate Class').' '.$description.'" alt="" src="images/core_add.png"></span> '.__("Duplicate Class")." $context", $dupURL, true, false), 3);
            $currentcomponent->addguielem('_top', new gui_link('dup', $label, $dupURL, false), 3);
            $showsort = customcontexts_getmodulevalue('displaysortforincludes');
            if ($showsort == 1) {
            //$sortURL = $_SERVER['PHP_SELF'].'?'.$query.'&showsort=0';
            //$currentcomponent->addguielem('_top', new gui_link('showsort', "Hide Sort Option", $sortURL, true, false), 0);
            } else {
                $sortURL = htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES, 'UTF-8').'?'.$query.'&showsort=1';
                $currentcomponent->addguielem('_top', new gui_link('showsort', "Show Sort Option", $sortURL, true, false), 0);
            }
            $currentcomponent->addguielem('Class', new gui_textbox('newcontext', $extdisplay, __('Class'), $info, 'isWhitespace() || !isFilename()', $contexterr, false), 2);
            $currentcomponent->addguielem('Class', new gui_textbox('description', $description, __('Description'), __('This will display as the name of this class of service.'), '', '', false), 2);
            $ruledesc = __('If defined, you will have the option for each portion of the dialplan to Allow Rule, and that include will only be available if the number dialed matches these rules, or Deny Rule, and that include will only be available if the dialed number does NOT match these rules. You may use a pipe | to strip the preceeding digits.');
            $ruleshtml = '<tr><td valign="top"><a href="#" class="info">'.__('Dial Rules').'<span>'.$ruledesc.'</span></a></td><td><textarea style="width:100%; height: 3em;" id="dialpattern" name="dialpattern">'.$rulestext.'</textarea></td></tr>';
            $currentcomponent->addguielem('Class', new guielement('rulesbox',$ruleshtml,''), 3);

            $currentcomponent->addguielem('Failover Destination', new gui_textbox('failpin', $failpin, 'PIN', __('Enter a numeric PIN to require authentication before continuing to destination.'), '!isPINList()', __('PIN must be numeric!'), true), 4);
            $currentcomponent->addguielem('Feature Code Failover Destination', new gui_textbox('featurefailpin', $featurefailpin, 'PIN', __('Enter a numeric PIN to require authentication before continuing to destination.'), '!isPINList()', __('PIN must be numeric!'), true), 4);
            $currentcomponent->addguielem('Failover Destination', new gui_drawselects('dest0', 0, $faildest, __('Failover Destination')));
            $currentcomponent->addguielem('Feature Code Failover Destination', new gui_drawselects('dest1', 1, $featurefaildest, __('Failover Destination')));
            $currentcomponent->addguielem('Set All', new gui_selectbox('setall', $currentcomponent->getoptlist('includeyn'), '', __('Set All To'), __('Choose allow to allow access to all includes, choose deny to deny access.'),true,'javascript:for (i=0;i<document.forms[\'frm_customcontexts\'].length;i++) {if(document.forms[\'frm_customcontexts\'][i].type==\'select-one\' && document.forms[\'frm_customcontexts\'][i].name.indexOf(\'[allow]\') >= 0 ) {document.forms[\'frm_customcontexts\'][i].selectedIndex = document.forms[\'frm_customcontexts\'][\'setall\'].selectedIndex-1;}};$(\'.componentSelect\').trigger(\'chosen:updated\');'),2);
            $inclist = customcontexts_getincludes($extdisplay);
            foreach ($inclist as $val) {
                if ($showsort == 1) {
                    if ($val[6] > 0) {
                        //$currentcomponent->addguielem($val[1], new gui_selectbox('includes['.$val[2].'][allow]', $currentcomponent->getoptlist('includeyn'), $val[4], '<font color="red"><strong>'.$val[3].'</strong></font>', $val[2].': Choose allow to allow access to this include, choose deny to deny access.<BR><font color="red"><strong>NOTE: Allowing this include may automatically allow another ENTIRE context!</strong></font>',false));
                        $gui1 = new gui_selectbox('includes['.$val[2].'][allow]', 
                        $currentcomponent->getoptlist('includeyn'), $val[4], 
                        '<font color="red"><strong>'.customcontexts_description_label($val[3], $val[2]).'</strong></font>', 
                        $val[2].__(': Choose allow to allow access to this include, choose deny to deny access.').'<BR><font color="red"><strong>'.__('NOTE: Allowing this include may automatically allow another ENTIRE context!').'</strong></font>',false);
                    } else {
                        //$currentcomponent->addguielem($val[1], new gui_selectbox('includes['.$val[2].'][allow]', $currentcomponent->getoptlist('includeyn'), $val[4], $val[3], $val[2].': Choose allow to allow access to this include, choose deny to deny access.',false));
                        $gui1 = new gui_selectbox('includes['.$val[2].'][allow]', 
                        $currentcomponent->getoptlist('includeyn'), $val[4], customcontexts_description_label($val[3], $val[2]), 
                        $val[2].__(': Choose allow to allow access to this include, choose deny to deny access.'),false);
                    }
                    //$currentcomponent->addguielem($val[1], new gui_selectbox('includes['.$val[2].'][sort]', $currentcomponent->getoptlist('includesort'), $val[5], '<div align="right">Priority</div>', 'Choose a priority with which to sort this option. Lower numbers have a higher priority.',false));
                    $guisort = new gui_selectbox('includes['.$val[2].'][sort]', $currentcomponent->getoptlist('includesort'), $val[5], '<div style="float:left; margin-left:10px;">'.__('Priority').'</div>', __('Choose a priority with which to sort this option. Lower numbers have a higher priority.'),false);
                    $inchtml = '<tr><td><table class="table notfixed"><tr><td></td><td width="50"></td></tr>'.$gui1->generatehtml().'</table></td><td><table style="width:100%; padding: 5px;">'.$guisort->generatehtml().'</table></td></tr>';
                    $currentcomponent->addguielem($val[1], new guielement('$val[0]',$inchtml,''),3);
                } else {
                    if ($val[6] > 0) {
                        $currentcomponent->addguielem($val[1], new gui_selectbox('includes['.$val[2].'][allow]', 
                        $currentcomponent->getoptlist('includeyn'), $val[4], 
                        '<font color="red"><strong>'.customcontexts_description_label($val[3], $val[2]).'</strong></font>', $val[2].': Choose allow to allow access to this include, choose deny to deny access.<BR><font color="red"><strong>NOTE: Allowing this include may automatically allow another ENTIRE context!</strong></font>',false));
                    } else {
                        $currentcomponent->addguielem($val[1], new gui_selectbox('includes['.$val[2].'][allow]', 
                        $currentcomponent->getoptlist('includeyn'), $val[4], 
                        customcontexts_description_label($val[3], $val[2]), $val[2].__(': Choose allow to allow access to this include, choose deny to deny access.'),false));
                    }
                }
            }
        }
    }
       $currentcomponent->addguielem('_top', new gui_hidden('action', ($extdisplay ? 'edit' : 'add')));
}

//manejar el botón de envío de la página de contextos personalizados
function customcontexts_customcontexts_configprocess() {
    $action          = isset($_REQUEST['action'])         ? $_REQUEST['action']         : null;
    $context         = isset($_REQUEST['extdisplay'])     ? $_REQUEST['extdisplay']     : null;
    $newcontext      = isset($_REQUEST['newcontext'])     ? $_REQUEST['newcontext']     : null;
    $description     = isset($_REQUEST['description'])    ? $_REQUEST['description']    : null;
    $dialrules       = isset($_REQUEST['dialpattern'])    ? $_REQUEST['dialpattern']    : null;
    $failpin         = isset($_REQUEST['failpin'])        ? $_REQUEST['failpin']        : null;
    $featurefailpin  = isset($_REQUEST['featurefailpin']) ? $_REQUEST['featurefailpin'] : null;
    $faildest        = isset($_REQUEST["goto0"])          ? isset($_REQUEST[$_REQUEST['goto0']])?$_REQUEST[$_REQUEST['goto0']]:null:null;
    $featurefaildest = isset($_REQUEST["goto1"])          ? isset($_REQUEST[$_REQUEST['goto1']])?$_REQUEST[$_REQUEST['goto1']]:null:null;

    switch ($action) {
    case 'add':
        if (!customcontexts_descriptions_ok($description)) {
            return;
        }
        customcontexts_customcontexts_add($context,$description,$dialrules,$faildest,$featurefaildest,$failpin,$featurefailpin);
        $_SESSION['msg']=base64_encode(_dgettext('amp','Item has been added'));
        $_SESSION['msgtype']='success';
        redirect_standard();
    break;
    case 'edit':
        if ($context <> $newcontext) {
            $_REQUEST['extdisplay'] = isset($_REQUEST['extdisplay'])?$newcontext:null;
        }
        customcontexts_customcontexts_edit($context,$newcontext,$description,$dialrules,$faildest,$featurefaildest,$failpin,$featurefailpin);
        $includes = isset($_REQUEST['includes'])?$_REQUEST['includes']:null;
        customcontexts_customcontexts_editincludes($context,$includes,$newcontext);
        $_SESSION['msg']=base64_encode(_dgettext('amp','Item has been saved'));
        $_SESSION['msgtype']='success';
        redirect_standard('extdisplay');
    break;
    case 'del':
    case 'delete':
        customcontexts_customcontexts_del($context);
        $_SESSION['msg']=base64_encode(_dgettext('amp','Item has been deleted'));
        $_SESSION['msgtype']='warning';
        $_REQUEST['extdisplay'] = null;
        redirect_standard();
    break;
    case 'dup':
        $newcontext = customcontexts_customcontexts_duplicatecontext($context);
        if ($context <> $newcontext) {
            $_REQUEST['extdisplay'] = isset($_REQUEST['extdisplay'])?$newcontext:null;
        }
    break;
    }
}

//recuperar un solo contexto personalizado para la página de contextos personalizados
function customcontexts_customcontexts_get($context) {
    global $db;
    $sql = "select context, description, dialrules, faildestination, featurefaildestination, failpin, featurefailpin from customcontexts_contexts where context = '$context'";
    $results = $db->getAll($sql);
    if(DB::IsError($results)) {
         $results = null;
    }
    $tmparray = array($results[0][0], $results[0][1], $results[0][2], $results[0][3], $results[0][4], $results[0][5], $results[0][6]);
    return $tmparray;
}

//agregar un nuevo contexto personalizado para la página de contextos personalizados
function customcontexts_customcontexts_add($context,$description,$dialrules,$faildest,$featurefaildest,$failpin,$featurefailpin) {
    global $db;
    $sql = "insert into customcontexts_contexts (context, description, dialrules, faildestination, featurefaildestination, failpin, featurefailpin) VALUES ('$context','$description','$dialrules','$faildest','$featurefaildest','$failpin','$featurefailpin')";
    $db->query($sql);
    needreload();
}

//eliminar un solo contexto personalizado desde la página de contextos personalizados
function customcontexts_customcontexts_del($context) {
    global $db;
    $sql = "delete from customcontexts_includes where context = '$context'";
    $db->query($sql);
    $sql = "delete from customcontexts_contexts where context = '$context'";
    $db->query($sql);
    needreload();
}

//actualizar un solo contexto personalizado desde la página de contextos personalizados
function customcontexts_customcontexts_edit($context,$newcontext,$description,$dialrules,$faildest,$featurefaildest,$failpin,$featurefailpin) {
    global $db;
    if (!isset($newcontext) || ($newcontext == '')) {
        $newcontext = $context;
    }
    $sql = "update customcontexts_contexts set context = '$newcontext', description = '$description', dialrules = '$dialrules', faildestination = '$faildest', featurefaildestination = '$featurefaildest', failpin = '$failpin', featurefailpin = '$featurefailpin' where context = '$context'";
    $db->query($sql);

    if($newcontext != $context) {
        // Actualizar el contexto en las extensiones sip/pjsip si se renombró
        $sql = "UPDATE sip SET data='".$db->escapeSimple($newcontext)."' WHERE keyword='context' AND data='".$db->escapeSimple($context)."'";
        $db->query($sql);
    }
    needreload();
}

//actualizar los includes de un solo contexto personalizado desde la página de contextos personalizados
function customcontexts_customcontexts_editincludes($context,$includes,$newcontext) {
    global $db;
    $sql = "delete from customcontexts_includes  where context = '$context'";
    $db->query($sql);
    if (!isset($newcontext) || ($newcontext == '')) {
        $newcontext = $context;
    }
    foreach ($includes as $key=>$val) {
        if ($val['allow'] <> 'no') {
            $timegroup = 'null';
            $sort = 0;
            $userules = null;
            if (is_numeric($val['allow'])) {
                $timegroup = $val['allow'];
            } else {
                if ($val['allow'] <> 'yes') {
                    $userules = $val['allow'];
                }
            }
            if (is_numeric($val['sort'])) {
                $sort = $val['sort'];
            }
            $sql = "insert into customcontexts_includes (context, include, timegroupid, sort, userules) values ('$newcontext','$key', $timegroup, $sort, '$userules')";
            $db->query($sql);
        }
    }
    needreload();
}

function customcontexts_customcontexts_duplicatecontext($context) {
    global $db;
    $suffix = '_2';
    $counter = 2;
    $sql = "select description, dialrules, faildestination, featurefaildestination, failpin, featurefailpin from customcontexts_contexts  where context = '$context'";
    $results = $db->getAll($sql);
    if(DB::IsError($results)) {
         $results = null;
        return;
    }
    $description = $results[0][0];
    $dialrules = $results[0][1];
    $faildest = $results[0][2];
    $featurefaildest = $results[0][3];
    $failpin = $results[0][4];
    $featurefailpin = $results[0][5];
    $sql = "select count(*) from customcontexts_contexts  where context = '".$context.$suffix."' or description = '".$description.$suffix."'";
    $results = $db->getAll($sql);
    if(DB::IsError($results)) {
         $results = null;
    }
    while ($results[0][0] > 0) {
        $counter = $counter + 1;
        $suffix = '_'.$counter;
        $sql = "select count(*) from customcontexts_contexts  where context = '".$context.$suffix."' or description = '".$description.$suffix."'";
        $results = $db->getAll($sql);
        if(DB::IsError($results)) {
             $results = null;
        }
    }
    customcontexts_customcontexts_add($context.$suffix,$description.$suffix,$dialrules,$faildest,$featurefaildest,$failpin,$featurefailpin);
    $includes = customcontexts_getincludes($context);
    foreach ($includes as $val) {
        $newincludes[$val[2]] = array("allow"=>"$val[4]", "sort"=>"$val[5]");
    }
    customcontexts_customcontexts_editincludes($context.$suffix,$newincludes,$context.$suffix);
    needreload();
    return $context.$suffix;
}

/* callback al módulo Time Groups para que pueda mostrar información de uso
   de grupos específicos
 */
function customcontexts_timegroups_usage($group_id) {

  $group_id = q($group_id);
  $results = sql("SELECT DISTINCT context, timegroupid FROM customcontexts_includes WHERE timegroupid = $group_id","getAll",DB_FETCHMODE_ASSOC);
  if (empty($results)) {
    return array();
  } else {
    foreach ($results as $result) {
      $usage_arr[] = array(
        "url_query" => "display=customcontexts&extdisplay=".$result['context'],
        "description" => sprintf(__("Class of Service: %s"),$result['context']),
      );
    }
    return $usage_arr;
  }
}

function customcontexts_check_destinations($dest=true) {
    global $active_modules;

    $destlist = array();
    if (is_array($dest) && empty($dest)) {
        return $destlist;
    }
    $sql = "SELECT context, description, faildestination, featurefaildestination FROM customcontexts_contexts";
    if ($dest !== true) {
        $sql .= " WHERE (faildestination in ('".implode("','",$dest)."') ) OR (featurefaildestination in ('".implode("','",$dest)."') )";
    }
    $results = sql($sql,"getAll",DB_FETCHMODE_ASSOC);

    $type = isset($active_modules['customcontexts']['type'])?$active_modules['customcontexts']['type']:'setup';

    foreach ($results as $result) {
        $thisdest    = $result['faildestination'];
    // los destinos en blanco en un contexto personalizado son válidos
    if (!$thisdest) {
      continue;
    }
        $thisid      = $result['context'];
        $description = sprintf(__("Class of Service: %s (%s)"),$result['description'],$result['context']);
        $thisurl     = 'config.php?display=customcontexts&extdisplay='.urlencode($thisid);
        if ($dest === true || $dest = $thisdest) {
            $destlist[] = array(
                'dest' => $thisdest,
                'description' => $description,
                'edit_url' => $thisurl,
            );
        }
        $thisdest = $result['featurefaildestination'];
        if ($dest === true || $dest = $thisdest) {
            $destlist[] = array(
                'dest' => $thisdest,
                'description' => $description,
                'edit_url' => $thisurl,
            );
        }
    }
    return $destlist;
}
?>
