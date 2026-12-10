<?php 
/*
 * Tlania PBX
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Modified by Tlania: extdisplay values that are not text are treated as absent instead of failing the page;
 * a session without any PBX section gets no page, dashboard or handler.
 * Modifications Copyright (c) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: Copyright 2013 Schmooze Com Inc.
 * SPDX-FileCopyrightText: Copyright 2022 Issabel Foundation
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
//  License for all code of this module can be found in the license file inside the module directory
//  Copyright 2013 Schmooze Com Inc.
//  Copyright 2022 Issabel Foundation

if(is_file("tlania_tlaniapbx_auth.php")) {
    require_once("tlania_tlaniapbx_auth.php");
}

//establecer variables
$vars = array(
        'action'             => null,
        'confirm_email'      => '',
        'confirm_password'   => '',
        'display'            => '',
        'extdisplay'         => null,
        'email_address'      => '',
        'fw_popover'         => '',
        'fw_popover_process' => '',
        'logout'             => false,
        'password'           => '',
        'quietmode'          => '',
        'restrictmods'       => false,
        'skip'               => 0,
        'skip_astman'        => false,
        'type'               => '',
        'username'           => '',
        );

foreach ($vars as $k => $v) {
    //se usa config_vars en lugar de, por ejemplo, vars, para
    // no contaminar page.<some_module>.php (que normalmente usa $var o $vars)
    $config_vars[$k] = $$k = isset($_REQUEST[$k]) ? $_REQUEST[$k] : $v;

    //manejo especial
    switch ($k) {
        case 'extdisplay':
            // Tlania: un extdisplay que no es texto (p. ej. extdisplay[]=3) se trata como ausente;
            // urldecode() con un arreglo lanzaba TypeError y la página respondía 500
            $extdisplay = (isset($extdisplay) && $extdisplay !== false && is_scalar($extdisplay))
                    ? htmlspecialchars(urldecode((string)$extdisplay), ENT_QUOTES)
                    : false;
            $_REQUEST['extdisplay'] = $extdisplay;
            break;

        case 'restrictmods':
            $restrict_mods = $restrictmods 
                ? array_flip(explode('/', $restrictmods)) 
                : false;
            break;

        case 'skip_astman':
            $bootstrap_settings['skip_astman']    = $skip_astman;
            break;
    }
}

header('Last-Modified: '.gmdate('D, d M Y H:i:s').' GMT');
header('Expires: Sat, 01 Jan 2000 00:00:00 GMT');
header('Cache-Control: post-check=0, pre-check=0',false);
header('Pragma: no-cache');
header('Content-Type: text/html; charset=utf-8');

// Esto debe incluirse ANTES de session_start o fallamos, así que no
// podemos hacerlo en bootstrap y por eso dependemos aquí de
// la ruta __FILE__.
require_once(dirname(__FILE__) . '/libraries/ampuser.class.php');

$php_missing_module = array();

if (!isset($_SESSION)) {
    //iniciar una sesión si hace falta
    session_set_cookie_params(60 * 60 * 24 * 30);//(re)establecer la cookie de sesión a 30 días
    ini_set('session.gc_maxlifetime', 60 * 60 * 24 * 30);//(re)establecer la sesión a 30 días
    session_start();
}

//quitar ampuser si el usuario cerró sesión
if ($logout == 'true') {
    unset($_SESSION['AMP_user']);
    exit();
}

//session_cache_limiter('public, no-store');
if (isset($_REQUEST['handler'])) {
    if ($restrict_mods === false) {
        $restrict_mods = true;
    }
    // Creo que reload es el único manejador que requiere astman, así que omitirlo para
    //los demás
    switch ($_REQUEST['handler']) {
        case 'api':
            break;
        case 'reload':
            break;
        default:
            // Si no pasamos skip_astman en el array $_REQUEST[] será booleano false y, para los manejadores, esto debería ser true
            // por defecto; si lo pasamos, NO será booleano (podría ser 0), así que respetaremos el ajuste
            //
            $bootstrap_settings['skip_astman'] = $bootstrap_settings['skip_astman'] === false ? true : $bootstrap_settings['skip_astman'];
            break;
    }
}

// llamar a bootstrap.php a través de tlaniapbx.conf
if (!@include_once(getenv('TLANIAPBX_CONF') ? getenv('TLANIAPBX_CONF') : '/etc/tlaniapbx.conf')) {
           include_once('/etc/asterisk/tlaniapbx.conf');
}

// Tlania: una sesión sin ninguna sección de la PBX (el puente de Tlania solo concede las del grupo
// del usuario) no recibe ninguna página ni manejador; tampoco el tablero, que se declara access="all".
// Las secciones 99 (aplicar cambios) y 999 (agregar dispositivos) son auxiliares y no cuentan.
if (isset($_SESSION['AMP_user']) && is_object($_SESSION['AMP_user'])) {
    $pbx_sections = isset($_SESSION['AMP_user']->_sections) && is_array($_SESSION['AMP_user']->_sections)
        ? array_diff(array_map('strval', $_SESSION['AMP_user']->_sections), array('', '99', '999'))
        : array();
    if (!count($pbx_sections)) {
        if (isset($_REQUEST['handler'])) {
            http_response_code(403);
            exit();
        }
        $display = 'noaccess';
        $pbx_no_access = true;
    }
}

/* Si hay una petición de acción, normalmente se está haciendo algún tipo de actualización.
   Esto puede proteger contra cross site request forgeries a menos que esté deshabilitado.
 */

if (!isset($no_auth) && $action != '' && $amp_conf['CHECKREFERER']) {
    if (isset($_SERVER['HTTP_REFERER'])) {
        $referer = parse_url($_SERVER['HTTP_REFERER']);
        $refererok = (trim($referer['host']) == trim($_SERVER['SERVER_NAME'])) 
            ? true : false;
    } else {
        $refererok = false;
    }
    if (!$refererok) {
        $display = 'badrefer';
    }
}
if (isset($no_auth) && empty($display)) {
    $display = 'noauth';
}
// manejar peticiones especiales
if (!in_array($display, array('noauth', 'badrefer')) 
    && isset($_REQUEST['handler'])
) {
    $module = isset($_REQUEST['module']) ? $_REQUEST['module'] : '';
    $file   = isset($_REQUEST['file'])   ? $_REQUEST['file']   : '';
    fileRequestHandler($_REQUEST['handler'], $module, $file);
    exit();
}


if (!$quietmode) {
    module_run_notification_checks();
}

//dibujar el menú
$ipbx_menu = array();

// puntero al elemento actual de $ipbx_menu, si aplica
$cur_menuitem = null;

// agregar secciones de módulos a $ipbx_menu
if(is_array($active_modules)) {
    foreach($active_modules as $key => $module) {

        //crear un array de secciones de
        // módulos a mostrar, almacenado como [items][$type][$category][$name] = $displayvalue
        if (isset($module['items']) && is_array($module['items'])) {
            // recorrer los tipos
            foreach($module['items'] as $itemKey => $item) {

                // comprobar el acceso, a menos que module.xml defina que todos tienen
                //acceso. TODO: mover esto a bootstrap y hacer
                //que funcione: el módulo está restringido al administrador con permiso explícito
                $needs_perms = !isset($item['access']) 
                        || strtolower($item['access']) != 'all'
                    ? true : false;
                
                //comprobar si hemos iniciado sesión
                $admin_auth = isset($_SESSION["AMP_user"]) 
                    && is_object($_SESSION["AMP_user"]);

                //según las reglas de acceso por administrador
                $has_perms = $admin_auth
                    && $_SESSION["AMP_user"]->checkSection($itemKey);

                //requiere autenticación
                $needs_auth = isset($item['requires_auth']) 
                    && strtolower($item['requires_auth']) == 'false'
                        ? false
                        : true;

                //omitir este módulo si no tenemos el
                //acceso adecuado. Prueba: si exigimos autenticación para este
                //            módulo y el usuario no está
                //            autenticado, o está autenticado y requiere permisos
                //                específicos de sección pero no los tiene
                if ($needs_auth 
                    && (!$admin_auth || ($needs_perms && !$has_perms))
                ) {
                    //limpiar display si intentaban obtener acceso no autorizado a
                    //$itemKey. Si están conectados pero no tienen permisos para
                    //ver esta página específica, mostrarles un mensaje; de lo
                    //contrario, mostrarles la página de login
                    if($display == $itemKey){ 
                        if ($admin_auth) {
                            $display = 'noaccess';    
                        } else {
                            $display = 'noauth';
                        }
                    }
                    continue;
                }
                
                if (!isset($item['display'])) {
                    $item['display'] = $itemKey;
                }

                // referencia al módulo real
                $item['module'] =& $active_modules[$key];

                // item es un array asociativo, con al menos
                //array(module=> name=>, category=>, type=>, display=>)
                $ipbx_menu[$itemKey] = $item;
                
                // permitir que un módulo reemplace nuestra página índice principal
                if (($item['display'] == 'index') && ($display == '')) {
                    $display = 'index';
                }
                
                // comprobar el elemento actual
                if ($display == $item['display']) {
                    // se encontró el menuitem actual, crear una referencia a él
                    $cur_menuitem =& $ipbx_menu[$itemKey];
                }
            }
        }
    }
}

// sin secciones de la PBX: tampoco se dibuja el menú (solo quedaría el tablero)
if (!empty($pbx_no_access)) {
    $ipbx_menu = array();
    $cur_menuitem = null;
}

if(!$admin_auth && $display=='modules') {
    $display='noauth';
} else {
    if ($cur_menuitem === null && !in_array($display, array('noauth', 'badrefer','noaccess',''))) {
        $display = 'noaccess';
    }
}


// No se permite el acceso directo si no lo permite la seguridad de tlania
if(isset($allow_direct_access)) {
    if($allow_direct_access==0) {
        $display = 'noaccess';
    }
}

// nuevos hooks de GUI
if(!$quietmode && is_array($active_modules)){
    foreach($active_modules as $key => $module) {
        modgettext::push_textdomain($module['rawname']);
        if (isset($module['items']) && is_array($module['items'])) {
            foreach($module['items'] as $itemKey => $itemName) {
                //lista de posibles funciones _configpageinit
                $initfuncname = $key . '_' . $itemKey . '_configpageinit';
                if ( function_exists($initfuncname) ) {
                    $configpageinits[] = $initfuncname;
                }
            }
        }
        //comprobar si existe la función _configpageinit a nivel de módulo (en lugar de elemento, como arriba)
        $initfuncname = $key . '_configpageinit';
        if ( function_exists($initfuncname) ) {
            $configpageinits[] = $initfuncname;
        }
        modgettext::pop_textdomain();
    }
}

// extensions vs device/users ... este es un mal diseño, pero funciona
if (!$quietmode && isset($ipbx_menu["extensions"])) {
    if (isset($amp_conf["AMPEXTENSIONS"]) 
        && ($amp_conf["AMPEXTENSIONS"] == "deviceanduser")) {
        unset($ipbx_menu["extensions"]);
    } else {
        unset($ipbx_menu["devices"]);
        unset($ipbx_menu["users"]);
    }
}

unset($ipbx_menu["wiki"]);

ob_start();
// cargar el componente desde los módulos cargados
if (!in_array($display, array('', 'badrefer')) 
    && isset($configpageinits) && is_array($configpageinits) 
) {

    $CC = $currentcomponent = new component($display,$type);
    // llamar a la función _configpageinit de cada módulo, que solo debería
    // registrar las funciones gui y process de cada módulo, si son relevantes
    // para este $display
    foreach ($configpageinits as $func) {
        $func($display);
    }

    // ahora ejecutar cada función 'process' y 'gui'
    $currentcomponent->processconfigpage();
    $currentcomponent->buildconfigpage();
}
$module_name = "";
$module_page = "";
$module_file = "";

// truco para que nuestro manejador de display por defecto muestre la
// vista "welcome". Nota: probablemente no hace falta realmente si no hay elemento de menú
// para "Welcome", pero no hace daño y ofrece un manejador por si alguna página
// enlaza a "?display=index".
 //TODO: contemplar un refer incorrecto
if ($display == 'index' && ($cur_menuitem['module']['rawname'] == 'builtin')) {
    $display = '';
}

// mostrar la página apropiada
switch($display) {
    case 'modules':
        // establecer esto para evitar advertencias de variables no definidas más adelante
        //
        $module_name = 'modules';
        $module_page = $cur_menuitem['display'];
        include 'page.modules.php';
        break;
    case 'noaccess':
        show_view($amp_conf['VIEW_NOACCESS'], array('amp_conf' => &$amp_conf));
        break;
    case 'noauth':
        $config_vars['obe_error_msg'] = array();
        if ($config_vars['action'] == 'setup_admin'){
            $config_vars['obe_error_msg'] = framework_obe_intialize_validate(
                $config_vars['username'],
                $config_vars['password'],
                $config_vars['confirm_password'],
                $config_vars['email_address'],
                $config_vars['confirm_email']);
        }
        //si no hay usuarios administradores Y se intenta crear uno
        if (!count(getAmpAdminUsers()) 
            && $action == 'setup_admin'
            && !$config_vars['obe_error_msg']
        ) {
            //validar las entradas
            framework_obe_intialize_admin(
                $config_vars['username'],
                $config_vars['password'],
                $config_vars['confirm_password'],
                $config_vars['email_address'],
                $config_vars['confirm_email']
            );
        }

        //si (todavía) no hay usuarios administradores
        if (!count(getAmpAdminUsers())) {
            $login = $config_vars;
            $login['amp_conf'] = $amp_conf;
            $login['errors'] = $config_vars['obe_error_msg'];
            echo load_view($amp_conf['VIEW_OBE'], $login);
            unset($_SESSION['AMP_user']);
        }
        
        //pedir una contraseña si hay usuarios
        if (count(getAmpAdminUsers())) {
            //mensaje de error
            $login['errors'] = array();
            if ($config_vars['username'] && $action !== 'setup_admin') {
                $login['errors'][] = __('Invalid Username or Password');
            }

	    if($username != '' || $password != '') {
            $ip = whatsMyIP();
            if($ip!='') {
	            tlaniapbx_log(IPBX_LOG_SECURITY, "Invalid Login ($username) from $ip");
            }
	    }

            //mostrar la opción de fop si está habilitada; probablemente no pertenece a la página
            //de login
	    $login['panel'] = false;
            if (!empty($amp_conf['FOPWEBROOT']) 
                && is_dir($amp_conf['FOPWEBROOT'])
            ){
                $login['panel'] = str_replace($amp_conf['AMPWEBROOT'] ,
			'', $amp_conf['FOPWEBROOT']);

            }
        
        
            $login['amp_conf'] = $amp_conf;
            echo load_view($amp_conf['VIEW_LOGIN'], $login);
        }
        break;
    case 'badrefer':
        echo load_view($amp_conf['VIEW_BAD_REFFERER'], $amp_conf);
        break;
    case '':
        if ($astman) {
            show_view($amp_conf['VIEW_WELCOME'], array('AMP_CONF' => &$amp_conf));
        } else {
            // sin manager, sin conexión a asterisk
            show_view($amp_conf['VIEW_WELCOME_NOMANAGER'], 
                array('mgruser' => $amp_conf["AMPMGRUSER"]));
        }
        break;
    default:
        //mostrar la página del módulo apropiada
        $module_name = $cur_menuitem['module']['rawname'];
        $module_page = $cur_menuitem['display'];
        $module_file = 'modules/'.$module_name.'/page.'.$module_page.'.php';

        if($action=='resetnotifications') {
            // Restablecer las notificaciones de agregar/editar/eliminar usuario; se llama mediante fetch cuando se destruye el toast
            unset($_SESSION['msg']);
            unset($_SESSION['msgtype']);
            unset($_SESSION['msgtimer']);
            die();
        } 
        //TODO: determinar qué elemento muestra este módulo. Actualmente
        //está por todos lados; deberíamos estandarizar en una variable
        //de petición "itemid"; por ahora cubriremos todas las posibilidades :-(
        $possibilites = array(
            'userdisplay',
            'extdisplay',
            'id',
            'itemid',
            'selection'
        );
        $itemid = '';
        foreach($possibilites as $possibility) {
            if (isset($_REQUEST[$possibility]) && $_REQUEST[$possibility] != '' ) {
                $itemid = htmlspecialchars($_REQUEST[$possibility], ENT_QUOTES);
                $_REQUEST[$possibility] = $itemid;
            }
        }

        // crear un objeto module_hook para la página de este módulo
        $module_hook = new moduleHook;

        // poblar las variables del objeto
        $module_hook->install_hooks($module_page,$module_name,$itemid);

        // dejar que los módulos con hooks procesen $_REQUEST
        $module_hook->process_hooks($itemid, 
            $module_name, 
            $module_page, 
            $_REQUEST);


        // incluir la página del módulo
        if (isset($cur_menuitem['disabled']) && $cur_menuitem['disabled']) {
            show_view($amp_conf['VIEW_MENUITEM_DISABLED'], $cur_menuitem);
            break; // hacemos break aquí para evitar el generateconfigpage() de abajo
        } else if (file_exists($module_file)) {
            // cargar la información de idioma si está disponible
            modgettext::textdomain($module_name);
            include($module_file);
        } else {
            echo "404 Not found (" . $module_file  . ')';
        }

        // componente global
        if ( isset($currentcomponent) ) {
            modgettext::textdomain($module_name);
            echo  $currentcomponent->generateconfigpage($itemid);
        }

        break;
}

if ($quietmode) {
    // enviar el búfer de salida, que debería enviar solo el contenido de la página
    ob_end_flush();
} elseif ($fw_popover || $fw_popover_process) {
    $admin_template = $template = array();
    //obtener el contenido de la página del búfer
    $content = ob_get_contents();
    ob_end_clean();
     $fw_gui_html = '';
     
     // agregar encabezado.
     // Tomado tal cual del else justo debajo de este elseif.
     // Estamos enviando el popover, necesita un encabezado aunque solo sea por jQuery. Ya
     // se puede pasar al encabezado el reconocimiento de popover para que se agregue popover.css
     $header['title']    = framework_server_name();
     $header['amp_conf']    = $amp_conf;
     $header['use_popover_css'] = ($fw_popover || $fw_popover_process);
     show_view($amp_conf['VIEW_HEADER'], $header);
     
    //si hay un módulo cargado, cargar su css
    if (isset($module_name)) {
        $fw_gui_html .= framework_include_css();
    }

    // establecer el idioma para que se apliquen los idiomas locales del módulo
    set_language();

    // Si se está procesando un postback (fw_popover_process) y hay errores, se muestra de
    // nuevo; de lo contrario, se ignora $content y se prepara el procesamiento
    //
    $show_normal = $fw_popover_process ? fwmsg::errors() : true;
    if ($show_normal) {
        // indicar el estado beta
        if (isset($ipbx_menu[$display]['beta']) && strtolower($ipbx_menu[$display]['beta']) == 'yes') {
            $fw_gui_html .= load_view($amp_conf['VIEW_BETA_NOTICE']);
        }
        $fw_gui_html .= $content;
        $popover_args['popover_mode'] = 'display';
    } else {
        $popover_args['popover_mode'] = 'process';
    }

    //enviar el pie de página
    $footer['js_content'] = load_view($amp_conf['VIEW_POPOVER_JS'], $popover_args);

    $footer['extmap']                 = !$footer['covert']
                                    ? framework_get_extmap(true) 
                                    : json_encode(array());
    $footer['module_name'] = $module_name;
    $footer['module_page'] = $module_page;
    $footer['benchmark_starttime'] = $benchmark_starttime;
    $footer['reload_needed'] = false; //no mostramos el menú en esta vista, así que es irrelevante
    $footer['footer_content'] = '';
    $footer['remove_rnav'] = true;
    $footer['php_missing_module'] = $php_missing_module;
    $fw_gui_html .= load_view($amp_conf['VIEW_FOOTER'], $footer);
    echo $fw_gui_html;

} else {
    // Guardar en la sesión la última página de módulo en vista normal. Esto hace falta
    // en algunos escenarios, como un postback dentro de un cuadro de destino popOver, para que
    // drawselects() se genere correctamente en el contexto de la ventana padre donde se volverá a
    // rellenar.
    //
    $_SESSION['module_name']            = $module_name;
    $_SESSION['module_page']            = $module_page;

    $admin_template = $template = array();
    //obtener el contenido de la página del búfer
    $page_content        = ob_get_contents();
    ob_end_clean();
    
    //agregar encabezado
    $header['title']    = framework_server_name();
    $header['amp_conf']    = $amp_conf;
    $header['use_popover_css'] = ($fw_popover || $fw_popover_process);
    echo load_view($amp_conf['VIEW_HEADER'], $header);
    
    //si hay un módulo cargado, cargar su css
    if (isset($module_name)) {
        echo framework_include_css();
    }

    // establecer el idioma para que se apliquen los idiomas locales del módulo
    set_language();

    // Comprobar los módulos de PHP requeridos
    if (!extension_loaded('mbstring')) {
        $php_missing_module[] = __('PHP mbstring module is not installed. Please install it to avoid issues with language/localization.');
    }

    // enviar el menú
    $menu['ipbx_menu']        = $ipbx_menu; //array de módulos y ajustes
    $menu['display']        = $display; //elemento mostrado actualmente
    $menu['authtype']        = $amp_conf['AUTHTYPE'];
    $menu['reload_confirm']    = $amp_conf['RELOADCONFIRM'];

    //agregar el menú a la salida final
    echo load_view($amp_conf['VIEW_MENU'], $menu);

    // indicar el estado beta
    if (isset($ipbx_menu[$display]['beta']) && strtolower($ipbx_menu[$display]['beta']) == 'yes') {
        echo load_view($amp_conf['VIEW_BETA_NOTICE']);
    }



    //enviar el contenido real de la página
    echo $page_content;

    //enviar el pie de página
    $footer['covert']         = in_array($display, array('noauth', 'badrefer'))
        ? true : false;
    $footer['extmap']                 = !$footer['covert']
                                    ? framework_get_extmap(true) 
                                    : json_encode(array());
    $footer['module_name']            = $module_name;
    $footer['module_page']            = $module_page;
    $footer['benchmark_starttime']    = $benchmark_starttime;
    $footer['reload_needed']        = $footer['covert'] 
                                    ? false : check_reload_needed();
    $footer['footer_content']        = load_view($amp_conf['VIEW_FOOTER_CONTENT'], 
                                        $footer);
    $footer['covert'] ? $footer['no_auth']     = true : '';
    $footer['php_missing_module'] = $php_missing_module;
    echo load_view($amp_conf['VIEW_FOOTER'], $footer);
}
?>
