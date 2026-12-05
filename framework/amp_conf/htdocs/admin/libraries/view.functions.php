<?php

function frameworkPasswordCheck() {
    global $amp_conf, $db;

    $nt = notifications::create($db);

    // Se movieron la mayoría de las demás comprobaciones a retrieve_conf para evitar ejecutarlas en cada carga de página. Estas se
    // dejaron aquí porque ambos ajustes podrían verse afectados de forma diferente en los ajustes de php relacionados con apache respecto
    // a lo que retrieve_conf vería al ejecutar la versión CLI de php
    //

    // Comprobar y aumentar el memory_limit de php si hace falta y si el sistema lo permite
    //
    $current_memory_limit = rtrim(ini_get('memory_limit'),'M');
    $proper_memory_limit = '100';
    if ($current_memory_limit < $proper_memory_limit) {
        if (ini_set('memory_limit',$proper_memory_limit.'M') !== false) {
            $nt->add_notice('core', 'MEMLIMIT', __("Memory Limit Changed"), sprintf(__("Your memory_limit, %sM, is set too low and has been increased to %sM. You may want to change this in you php.ini config file"),$current_memory_limit,$proper_memory_limit));
        } else {
            $nt->add_warning('core', 'MEMERR', __("Low Memory Limit"), sprintf(__("Your memory_limit, %sM, is set too low and may cause problems. TlaniaPBX is not able to change this on your system. You should increase this to %sM in you php.ini config file"),$current_memory_limit,$proper_memory_limit));
        }
    } else {
        $nt->delete('core', 'MEMLIMIT');
    }

}

// configurar locale
function set_language() {
    global $tlaniapbx_conf;
//    if (extension_loaded('gettext')) {
        if (empty($_COOKIE['lang']) || !preg_match('/^[\w\._@-]+$/', $_COOKIE['lang'])) {
            $_COOKIE['lang'] = 'en_US';
        }
        T_setlocale(LC_MESSAGES, $_COOKIE['lang']);
        putenv("LANGUAGE=".$_COOKIE['lang']);

        _bindtextdomain('amp','./i18n');
        _bind_textdomain_codeset('amp', 'utf8');
        _textdomain('amp');

        if (!$tlaniapbx_conf->conf_setting_exists('LANGUAGE')) {
            $value = $_COOKIE['lang'];
            $set['value'] = $value;
            $set['defaultval'] = 'en_US';
            $set['readonly'] = 0;
            $set['hidden'] = 0;
            $set['level'] = 3;
            $set['module'] = '';
            $set['category'] = 'GUI Behavior';
            $set['emptyok'] = 0;
            $set['sortorder'] = 10;
            $set['name'] = 'Language';
            $set['description'] = 'General Language Setting for Web Admin';
            $set['type'] = CONF_TYPE_TEXT;
            $tlaniapbx_conf->define_conf_setting('LANGUAGE',$set,true);
        } 
//    }
}

//
function fileRequestHandler($handler, $module = false, $file = false){
    if (empty($_SESSION['AMP_user']) || !is_object($_SESSION['AMP_user'])) {
        header("HTTP/1.0 500 Internal Server Error");
        die();
    }

    global $amp_conf;

    switch ($handler) {
    case 'reload':
        // Manejador AJAX para el evento de recarga
        $response = do_reload();
        header("Content-type: application/json");
        echo json_encode($response);
        break;
    case 'file':
        /** Manejador para pasar peticiones de archivos.
         * Busca las variables "module" y "file", elimina .. y solo permite caracteres normales de nombre de archivo.
         * Acepta solo los archivos de los tipos listados en $allowed_exts más abajo, envía el tipo mime correspondiente
         * y siempre interpreta los archivos con el intérprete de PHP. (¿La mayor parte de?) el entorno de tlaniapbx está
         * disponible, incluidos $db y $astman, y el usuario está autenticado.
         */
        if (!$module || !$file) {
            die_tlaniapbx("unknown");
        }
        //TODO: esto probablemente podría ser más eficiente
        $module = str_replace('..','.', preg_replace('/[^a-zA-Z0-9-\_\.]/','',$module));
        $file = str_replace('..','.', preg_replace('/[^a-zA-Z0-9-\_\.]/','',$file));

        $allowed_exts = array(
            '.js'        => 'text/javascript',
            '.js.php'    => 'text/javascript',
            '.css'        => 'text/css',
            '.css.php'    => 'text/css',
            '.html.php'    => 'text/html',
            '.php'        => 'text/html',
            '.jpg.php'    => 'image/jpeg',
            '.jpeg.php'    => 'image/jpeg',
            '.png.php'    => 'image/png',
            '.gif.php'    => 'image/gif',
        );
        foreach ($allowed_exts as $ext=>$mimetype) {
            if (substr($file, -1*strlen($ext)) == $ext) {
                $paths = array();
                $paths[] = 'modules/'.$module.'/'.$file;
                $paths[] = 'admin/modules/'.$module.'/'.$file;

                foreach($paths as $fullpath) { 
                    if (file_exists($fullpath)) {
                        // el archivo existe y es una extensión permitida

                        // tipos imagen, css, js: establecer Expires con 24 horas de anticipación para
                        // que el cliente no siga comprobándolos. Reemplazar desde header.php
                        if (!$amp_conf['DEVEL']) {
                            header('Expires: '.gmdate('D, d M Y H:i:s', time() + 86400).' GMT', true);
                            header('Cache-Control: max-age=86400, public, must-revalidate',true);
                        }
                        header("Content-type: ".$mimetype);
                        ob_start();
                        include($fullpath);
                        ob_end_flush();
                        exit();
                    }
                }
                break;
            }
        }
        die_tlaniapbx("../view/not allowed");
        break;
    case 'api':
        // Cualquier función a la que se quiera acceder mediante el manejador api debe agregarse al array
        // de abajo. NOTA: si agrega alguna función aquí, compruebe que no haga falta alguna
        //       comprobación de seguridad sobre el argumento para evitar una inyección
        // indirecta. Re: TLANIAPBX-7117
        $allowed_functions = array(
            'framework_get_conflict_url_helper' => 'framework_get_conflict_url_helper',
        );

        $function_key = $_REQUEST['function'];

        //TLANIAPBX-7117 - Permitir ciertas funciones php y verificar que tengamos autenticación antes
        if (!isset($allowed_functions[$function_key]) || !defined('TLANIAPBX_IS_AUTH')) {
            die_tlaniapbx("../view/not allowed");
        }

        if (function_exists($allowed_functions[$function_key])) {

            $args = isset($_REQUEST['args'])?$_REQUEST['args']:'';

            //actualmente funciona para funciones de un argumento; eventualmente hay que limpiar esto para aceptar más args
            $result = call_user_func($allowed_functions[$function_key], $args);

            $jr = json_encode($result);
        } else {
            $jr = json_encode(null);
        }
        header("Content-type: application/json");
        echo $jr;
        break;
    }
    exit();
}

/**
 * Cargar vista
 *
 * Esta función se usa para cargar un archivo de "vista". Tiene dos parámetros:
 *
 * 1. El nombre del archivo de "vista" a incluir.
 * 2. Un array asociativo de datos a extraer para usar en la vista.
 *
 * NOTA: ¡no se puede usar la variable $view_filename_protected en sus vistas!
 *
 * @param    string
 * @param    array
 * @return    string
 *
 */
function load_view($view_filename_protected, $vars = array()) {

    //devolver false si no encontramos el archivo o no podemos abrirlo
    if (!$view_filename_protected || !file_exists($view_filename_protected) || !is_readable($view_filename_protected) ) {
        dbug('load_view failed to load view for inclusion:', $view_filename_protected);
        return false;
    }

    // Importar las variables de la vista al espacio de nombres local
    extract( (array) $vars, EXTR_SKIP);

    // Capturar la salida de la vista
    ob_start();

    // Cargar la vista dentro del ámbito actual
    include($view_filename_protected);

    // Obtener la salida capturada
    $buffer = ob_get_contents();

    //Vaciar y cerrar el búfer
    ob_end_clean();

    // cerrar la sesión para evitar el bloqueo de sesión en sistemas problemáticos
    session_write_close();

    //Devolver la salida capturada
    return $buffer;
}

/**
 * Mostrar vista
 *
 * Esta función se usa para mostrar un archivo de "vista". Tiene dos parámetros:
 *
 * 1. El nombre del archivo de "vista" a incluir.
 * 2. Un array asociativo de datos a extraer para usar en la vista.
 *
 * Esto simplemente hace echo de la salida de load_view() si no es false.
 *
 * NOTA: ¡no se puede usar la variable $view_filename_protected en sus vistas!
 *
 * @param    string
 * @param    array
 * @return    string
 *
 */
function show_view($view_filename_protected, $vars = array()) {
    $buffer = load_view($view_filename_protected, $vars);
    if ($buffer !== false) {
        echo $buffer;
    }
}

/** Abortar toda la salida y redirigir la ubicación del navegador.
 *
 * Útil para devolver al usuario a una ubicación GET inmediatamente después de una
 * operación POST exitosa. Esto evita el mensaje "esta página se envió por POST, ¿reenviar?" en
 * el navegador del usuario, y también sobrescribe la página POST como ubicación en el historial
 * de URL del navegador (p. ej., no pueden presionar el botón atrás y terminar reenviando
 * la página).
 *
 * @param string La url a la que ir
 * @param bool Si la ejecución debe detenerse después de la función. Por defecto true
 */
function redirect($url, $stop_processing = true) {
    // TODO: si no llamo a ob_end_clean(), ¿sigue activo el output buffering? ¿Todavía necesito desactivarlo?
    //       (nota: ob_end_flush() produce el mismo NOTICE de php, así que no sé cómo desactivarlo. (¿?ob_implicit_flush(true)?)
    //
    if (!empty($res)) {
        @ob_end_clean();
    }
    @header('Location: '.$url);
    if ($stop_processing) exit;
}

/** Abortar toda la salida y redirigir la ubicación del navegador usando las variables
 * estándar de la interfaz de usuario de TlaniaPBX. Por defecto tomará las variables POST/GET
 * 'type' y 'display' y las pasará en la URL.
 * También acepta un número variable de parámetros, cada uno con el nombre de una variable
 * a pasar.
 *
 * Por ejemplo, llamar a redirect_standard('extdisplay','test'); tomará $_REQUEST['type'],
 * $_REQUEST['display'], $_REQUEST['extdisplay'] y $_REQUEST['test'],
 * y, si hay alguna presente, la usará para construir una cadena GET
 * (p. ej., "config.php?type=setup& display=somemodule&extdisplay=53&test=yes", que luego se pasa a redirect() para enviar al navegador
 * allí.
 *
 * redirect_standard_continue hace exactamente lo mismo pero NO aborta el procesamiento. Se usa cuando se desea
 * hacer una redirección pero existe la posibilidad de que otros hooks aún necesiten continuar el procesamiento.
 * Tenga en cuenta que esto se usa en core en modo 'extensions', ya que tanto los
 * módulos users como devices necesitan engancharse a él juntos.
 *
 * @param string (opcional, número variable) El nombre de una variable de $_REQUEST a pasar
 *                a una URL GET.
 *
 */
function redirect_standard( /* Nota. Leer la línea siguiente. Número variable de parámetros */ ) {
    $args = func_get_Args();
    $url = _redirect_standard_helper($args);
    redirect($url);
}

function redirect_standard_continue( /* Nota. Leer la línea siguiente. Número variable de parámetros */ ) {
    $args = func_get_Args();
    $url = _redirect_standard_helper($args);
    redirect($url, false);
}

function _redirect_standard_helper($args) {
    global $module_name, $fw_popover_process;
    $getdest = $module_name . '_getdest';

    // si se procesa un postback de popOver y el módulo no ha establecido explícitamente el destino, intentar derivarlo
    // aquí. Esto evita que la mayoría de los módulos tengan que hacer una llamada explícita a set_dest()
    //
    if ($fw_popover_process && !empty($args) && !fwmsg::is_dest_set() && $module_name && function_exists($getdest)) {
        foreach (array_intersect($args, array('extdisplay', 'id', 'account','itemid','extension')) as $arg) {
            if (isset($_REQUEST[$arg]) && trim($_REQUEST[$arg]) != '') {
                $dest = $getdest($_REQUEST[$arg]);
                fwmsg::set_dest($dest[0]);
                break;
            }
        }
    }
    foreach (array_merge(array('type','display','fw_popover_process'),$args) as $arg) {
        if (isset($_REQUEST[$arg])) {
            $urlopts[] = $arg.'='.urlencode($_REQUEST[$arg]);
        }
    }
    $url = _redirect_self_path().'?'.implode('&',$urlopts);
    return $url;
}

/** Ruta del script para la cabecera Location de redirect_standard().
 * PHP_SELF incluye la ruta adicional (PATH_INFO) que escribe el navegador. La URL va en una
 * cabecera, no en HTML: no se escapa para HTML, pero se descarta si trae caracteres de
 * control (CR/LF, NUL) o una barra invertida, si no empieza con «/» o si empieza con «//»
 * (URL relativa al esquema, que apuntaría a otro servidor; los navegadores leen «\» como
 * «/»). En ese caso se usa SCRIPT_NAME, que no incluye la ruta adicional.
 */
function _redirect_self_path() {
    foreach (array('PHP_SELF', 'SCRIPT_NAME') as $key) {
        $path = isset($_SERVER[$key]) ? (string) $_SERVER[$key] : '';
        if (strpos($path, '/') === 0 && strpos($path, '//') !== 0
            && !preg_match('/[\x00-\x1F\x7F\\\\]/', $path)) {
            return $path;
        }
    }
    return 'config.php';
}

/** HTML de un texto de notificación (display_text o extended_text) guardado en la base de datos.
 * Los módulos lo escriben con notifications::add_*() como texto plano con saltos <br>, <br/> o
 * <br /> y, en el aviso de OpenCNAM, un enlace https; algunos incluyen datos que escribe el
 * usuario (p. ej. el nombre de un dispositivo en weakpasswords). Se escapa todo y solo se
 * conservan, tal como venían, esos saltos y los enlaces https sencillos sin otros atributos.
 */
function notification_text_html($text) {
    $html = htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
    $html = preg_replace_callback('#&lt;br ?/?&gt;#i', function ($m) {
        return htmlspecialchars_decode($m[0], ENT_QUOTES);
    }, $html);
    return preg_replace('#&lt;a href=&quot;(https://[A-Za-z0-9._~:/?\#@!$()*+,;=%-]+)&quot;&gt;([^&<>]*)&lt;/a&gt;#',
        '<a href="$1">$2</a>', $html);
}

function framework_include_css() {
    global $active_modules, $module_name, $module_page, $amp_conf;

    $version            = get_framework_version();
    $version_tag        = '?load_version=' . urlencode($version);
    if ($amp_conf['FORCE_JS_CSS_IMG_DOWNLOAD']) {
        $this_time_append    = '.' . time();
        $version_tag         .= $this_time_append;
    } else {
        $this_time_append = '';
    }

    $html = '';
    $view_module_version    = isset($active_modules[$module_name]['version'])
        ? $active_modules[$module_name]['version']
        : $version_tag;
    $mod_version_tag        = '&load_version=' . urlencode($view_module_version);
    if ($amp_conf['FORCE_JS_CSS_IMG_DOWNLOAD']) {
        $mod_version_tag    .= $this_time_append;
    }

    // OBSOLETO pero aún soportado por un tiempo; el directorio assets es el nuevo modo preferido
    if (is_file('modules/' . $module_name . '/' . $module_name . '.css')) {
        $html .= '<link href="' . htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES, 'UTF-8')
            . '?handler=file&amp;module=' . $module_name
            . '&amp;file=' . $module_name . '.css' . $mod_version_tag
            . '" rel="stylesheet" type="text/css" />';
    }
    if (isset($module_page)
        && ($module_page != $module_name)
        && is_file('modules/' . $module_name . '/' . $module_page . '.css')
    ) {
        $html .= '<link href="' . htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES, 'UTF-8')
            . '?handler=file&amp;module=' . $module_name
            . '&amp;file=' . $module_page . '.css' . $mod_version_tag
            . '" rel="stylesheet" type="text/css" />';
    }


    // Comprobar assets/css y luego assets/css/page_name en busca de archivos css que se habrán enlazado
    // simbólicamente a assets/module_name/css/*
    $css_dir = 'modules/' . $module_name . '/assets/css';
    if (is_dir($css_dir)) {
        $d = opendir($css_dir);
        $file_list = array();
        while ($file = readdir($d)) {
            $file_list[] = $file;
        }
        sort($file_list);
        foreach ($file_list as $file) {
            if (substr($file,-4) == '.css' && is_file($css_dir . '/' . $file)) {
                $html .= '<link href="assets/' . $module_name . '/css/' . $file
                    . '" rel="stylesheet" type="text/css" />';
            }
        }
        unset($file_list);
        $css_subdir = $css_dir . '/' . $module_page;
        if ($module_page != '' && is_dir($css_subdir)) {
            $sd = opendir($css_subdir);

            $file_list = array();
            while ($p_file = readdir($sd)) {
                $file_list[] = $p_file;
            }
            sort($file_list);
            foreach ($file_list as $p_file) {
                if (substr($p_file,-4) == '.css' && is_file($css_subdir . '/' . $p_file)) {
                    $html .= '<link href="assets/' . $module_name . '/css/' . $module_page . '/' . $p_file . '" rel="stylesheet" type="text/css" />';
                }
            }
        }
    }

    return $html;
}

function framework_include_js($module_name, $module_page) {
    global $amp_conf, $active_modules;
    $version            = get_framework_version();
    $version_tag        = '?load_version=' . urlencode($version);
    if ($amp_conf['FORCE_JS_CSS_IMG_DOWNLOAD']) {
        $this_time_append    = '.' . time();
        $version_tag         .= $this_time_append;
    } else {
        $this_time_append = '';
    }

    $html = '';
    // Versionado de los archivos del módulo, igual que en framework_include_css()
    $view_module_version    = isset($active_modules[$module_name]['version'])
        ? $active_modules[$module_name]['version']
        : $version_tag;
    $mod_version_tag        = '&load_version=' . urlencode($view_module_version);
    if ($amp_conf['FORCE_JS_CSS_IMG_DOWNLOAD']) {
        $mod_version_tag    .= $this_time_append;
    }

    if (is_file('modules/' . $module_name . '/' . $module_name . '.js')) {
        $html .= '<script src="'
            . htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES, 'UTF-8') . '?handler=file&amp;module='
            . $module_name . '&amp;file=' . $module_name . '.js'
            . $mod_version_tag . '"></script>';
    }
    if (isset($module_page)
        && ($module_page != $module_name)
        && is_file('modules/' . $module_name . '/' . $module_page . '.js')
    ) {
        $html .= '<script src="'
            . htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES, 'UTF-8') . '?handler=file&amp;module='
            . $module_name . '&amp;file=' . $module_page . '.js'
            . $mod_version_tag . '"></script>';
    }

    // Comprobar assets/js y luego assets/js/page_name en busca de archivos js que se habrán enlazado
    // simbólicamente a assets/module_name/js/*
    //
    $js_dir = 'modules/' . $module_name . '/assets/js';
    if (is_dir($js_dir)) {
        $file_list = scandir($js_dir);
        foreach ($file_list as $file) {
            if (substr($file,-3) == '.js' && is_file("$js_dir/$file")) {
                $html .= '<script '
                    . ' src="assets/' . $module_name . '/js/' . $file . '"></script>';
            }
        }
        unset($file_list);
        $js_subdir ="$js_dir/$module_page";
        if ($module_page != '' && is_dir($js_subdir)) {
            $file_list = scandir($js_subdir);
            foreach ($file_list as $p_file) {
                if (substr($p_file,-3) == '.js' && is_file("$js_subdir/$p_file")) {
                    $html .= '<script '
                        . ' src="assets/' . $module_name . '/js/'
                        . $module_page . '/' . $p_file
                        . '"></script>';
                }
            }
        }
    }

    // OBSOLETO pero aún soportado: Nota - incluir
    // primero todos los archivos js del módulo, luego los archivos específicos de la página, por si
    //un archivo específico de la página requiere uno a nivel de módulo
    $js_dir = "modules/$module_name/js";
    if (is_dir($js_dir)) {
        $file_list = scandir($js_dir);
        foreach ($file_list as $file) {
            if (substr($file,-3) == '.js' && is_file("$js_dir/$file")) {
                $html .= '<script '
                    . ' src="' . htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES, 'UTF-8') . '?handler=file&module='
                    . $module_name . '&file='
                    . $js_dir . '/' . $file . $mod_version_tag
                    . '"></script>';
            }
        }
        unset($file_list);
        $js_subdir ="$js_dir/$module_page";
        if ($module_page != '' && is_dir($js_subdir)) {
            $sd = opendir($js_subdir);

            $file_list = array();
            while ($p_file = readdir($sd)) {
                $file_list[] = $p_file;
            }
            sort($file_list);
            foreach ($file_list as $p_file) {
                if (substr($p_file,-3) == '.js' && is_file("$js_subdir/$p_file")) {
                    $html .= '<script src="'
                        . htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES, 'UTF-8') . '?handler=file&module='
                        . $module_name . '&file='
                        . $js_subdir . '/' . $p_file . $mod_version_tag
                        . '"></script>';
                }
            }
        }
    }

    return $html;

}


function framework_server_name() {
    global $amp_conf;
    if ($amp_conf['SERVERINTITLE']) {
        // establecer el servername
        $server_hostname                     = '';
        if (isset($_SESSION['session_hostname'])){
            $server_hostname = $_SESSION['session_hostname'];
        } else {
            $server_hostname = trim(gethostname());
            if ($server_hostname) {
                $server_hostname = ' (' . substr($server_hostname, 0, 30) . ')';
            }
            $_SESSION['session_hostname'] = $server_hostname;
        }

        $title = $_SERVER['SERVER_NAME'] . $server_hostname . ' - ' . $amp_conf['BRAND_TITLE'];
    } else {
        $title = $amp_conf['BRAND_TITLE'];
    }

    return $title;
}


function framework_add_amp_admin($username, $password, $extension_low = '', $extension_high = '', $deptname = '', $sections = array('*')) {
    global $db;
    //aplicar hash a la contraseña si tiene menos de 40 caracteres o tiene algo
    //además de a-f y 0-9 (hexadecimal). Esto no es infalible, pero es lo mejor que podemos hacer
    $password = preg_match('/^[a-f0-9]{40}$/', $password)
        ? $password
        : sha1($password);
    $sections = is_array($sections) ? implode(";", $sections) : $sections;
    $values = array(
        $username,
        $password,
        $extension_low,
        $extension_high,
        $deptname,
        $sections
    );
    $sql = 'REPLACE INTO ampusers '
        . '(username, password_sha1, extension_low, extension_high, '
        . 'deptname, sections) VALUES (?, ?, ?, ?, ?, ?)';
    $res = $db->query($sql, $values);
    db_e($res);

    return true;
}

function framework_obe_intialize_validate($username, $password, $confirm_password, $email, $confirm_email) {
    $errors = array();
    if (!$username){
        $errors[] = __('Please enter a username');
    }
    if (!$password) {
        $errors[] = __('Please enter a password');
    } elseif ($password != $confirm_password) {
        $errors[] = __('Passwords dont match');
    }
    if ($email && $email != $confirm_email) {
        $errors[] = __('Emaill addresses dont match');
    }

    return $errors;
}

/**
 * Crear usuario admin y dirección de correo
 *
 */
function framework_obe_intialize_admin($username, $password, $confirm_password, $email, $confirm_email) {
    $tlaniapbx_conf =& tlaniapbx_conf::create();

    //crear usuario admin
    framework_add_amp_admin($username, $password);

    //establecer la contraseña de ari
    if ($tlaniapbx_conf->conf_setting_exists('ARI_ADMIN_USERNAME')
        && $tlaniapbx_conf->conf_setting_exists('ARI_ADMIN_PASSWORD')
    ) {
        $tlaniapbx_conf->set_conf_values(
            array('ARI_ADMIN_USERNAME' => $username,
            'ARI_ADMIN_PASSWORD' => $password),
            true);
        if ($tlaniapbx_conf->get_last_update_status
            != $tlaniapbx_conf->get_conf_default_setting('ARI_ADMIN_PASSWORD')) {
                $nt = notifications::create($db);
                $nt->delete('ari', 'ARI_ADMIN_PASSWORD');
            }
        $nt->delete('tlaniapbx', 'NEWMODS');
    }

    //establecer la dirección de correo
    $cm =& cronmanager::create($db);
    $cm->save_email($email);
}
