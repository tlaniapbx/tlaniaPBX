<?php
//    License for all code of this IssabelPBX module can be found in the license file inside the module directory
//    Copyright 2018 Issabel Foundation
//    Copyright 2013 Schmooze Com Inc.
//

/* 
 * Ajustes de bootstrap:
 *
 * bootstrap_settings['skip_astman']           - legacy $skip_astman, default false
 *
 * bootstrap_settings['astman_config']: por defecto null, argumento de configuración al crear un nuevo Astman;
 * bootstrap_settings['astman_options']: por defecto array(), opciones de configuración al crear un nuevo Astman
 *                                               e.g. array('cachemode' => true), see astman documentation
 * bootstrap_settings['astman_events']         - por defecto 'off' al conectar; Astman usa 'on' por defecto
 *
 * bootstrap_settings['issabelpbx_error_handler'] - false no establecerlo, true usar el valor por defecto, un nombre usa lo que se pase
 *
 * bootstrap_settings['issabelpbx_auth']          - true (default) - authorize, false - bypass authentication
 *
 * $restrict_mods: false significa incluir los functions.inc.php de todos los módulos, true omite todos los módulos
 *                 un array de hashes significa cada módulo donde hay un hash
 *                 e.g. $restrict_mods = array('core' => true, 'dashboard' => true)
 *
 * Ajustes que establece bootstrap para indicar los resultados de lo que se configuró y lo que no:
 *
 * $bootstrap_settings['framework_functions_included'] = true/false;
 * $bootstrap_settings['amportal_conf_initialized'] = true/false;
 * $bootstrap_settings['astman_connected'] = false/false;
 * $bootstrap_settings['function_modules_included'] = true/false: true si se incluyeron uno o más, false si se omitieron todos;
 */

// nunca deberíamos volver a ejecutar este archivo; algo va mal si lo hacemos.
//
//habilitar el reporte de errores e iniciar el benchmarking
error_reporting(E_ALL); 
require_once(dirname(__FILE__) . '/libraries/gettextinc.php');
date_default_timezone_set(@date_default_timezone_get());
function microtime_float() { list($usec,$sec) = explode(' ',microtime()); return ((float)$usec+(float)$sec); } 
$benchmark_starttime = microtime_float();

global $amp_conf;
if (empty($amp_conf['AMPWEBROOT'])) {
    $amp_conf['AMPWEBROOT'] = dirname(dirname(__FILE__));
}
$dirname = $amp_conf['AMPWEBROOT'] . '/admin';


if (isset($bootstrap_settings['bootstrapped'])) {
  issabelpbx_log(IPBX_LOG_ERROR,"Bootstrap has already been called once, bad code somewhere");
  return;
} else {
  $bootstrap_settings['bootstrapped'] = true;
}

if (!isset($bootstrap_settings['skip_astman'])) {
  $bootstrap_settings['skip_astman'] = isset($skip_astman) ? $skip_astman : false;
}
$bootstrap_settings['astman_config'] = isset($bootstrap_settings['astman_config']) ? $bootstrap_settings['astman_config'] : null;
$bootstrap_settings['astman_options'] = isset($bootstrap_settings['astman_options']) && is_array($bootstrap_settings['astman_options']) ? $bootstrap_settings['astman_options'] : array();
$bootstrap_settings['astman_events'] = isset($bootstrap_settings['astman_events']) ? $bootstrap_settings['astman_events'] : 'off';

$bootstrap_settings['issabelpbx_error_handler'] = isset($bootstrap_settings['issabelpbx_error_handler']) ? $bootstrap_settings['issabelpbx_error_handler'] : true;
$bootstrap_settings['issabelpbx_auth'] = isset($bootstrap_settings['issabelpbx_auth']) ? $bootstrap_settings['issabelpbx_auth'] : true;
$bootstrap_settings['cdrdb'] = isset($bootstrap_settings['cdrdb']) ? $bootstrap_settings['cdrdb'] : false;

$restrict_mods = isset($restrict_mods) ? $restrict_mods : false;

          
// incluir las funciones base
require_once($dirname . '/libraries/utility.functions.php'); 
$bootstrap_settings['framework_functions_included'] = false; 
require_once($dirname . '/functions.inc.php'); 
$bootstrap_settings['framework_functions_included'] = true; 
          
//ahora que se incluyó, usar nuestro propio manejador de errores, ya que suele ser mucho más detallado.
if ($bootstrap_settings['issabelpbx_error_handler']) {
  $error_handler = $bootstrap_settings['issabelpbx_error_handler'] === true ? 'issabelpbx_error_handler' : $bootstrap_settings['issabelpbx_error_handler'];
  if (function_exists($error_handler)) {
    set_error_handler($error_handler, E_ALL);
  }
}

// bootstrap.php siempre debe llamarse desde issabelpbx.conf, por lo que la configuración de la
// base de datos ya está incluida; conectar a la base de datos:
//
require_once($dirname . '/libraries/db_host_dsn.php');
require_once($dirname . '/libraries/db_connect.php'); //PEAR debe estar instalado

// obtener los ajustes
$issabelpbx_conf =& issabelpbx_conf::create();

$bootstrap_settings['amportal_conf_initialized'] = false;
$amp_conf = $issabelpbx_conf->parse_amportal_conf("/etc/amportal.conf",$amp_conf);
$asterisk_conf = $issabelpbx_conf->get_asterisk_conf();
$bootstrap_settings['amportal_conf_initialized'] = true;

//conectar a cdrdb si se solicita
if ($bootstrap_settings['cdrdb']) {
    $cdrdb = DB::connect(issabelpbx_cdrdb_dsn($amp_conf));
}

$bootstrap_settings['astman_connected'] = false;
if (!$bootstrap_settings['skip_astman']) {
    require_once($dirname . '/libraries/php-asmanager.php');
    $astman = new AGI_AsteriskManager($bootstrap_settings['astman_config'], $bootstrap_settings['astman_options']);
    // intentar conectar al proxy del asterisk manager
    if (!$amp_conf["ASTMANAGERPROXYPORT"] || !$res = $astman->connect($amp_conf["ASTMANAGERHOST"] . ":" . $amp_conf["ASTMANAGERPROXYPORT"], $amp_conf["AMPMGRUSER"] , $amp_conf["AMPMGRPASS"], $bootstrap_settings['astman_events'])) {
        // intentar conectar directamente a asterisk, si no hay proxy o si el proxy falló
        $i=0;
        do {
            $i++; 
            if (!$res = $astman->connect($amp_conf["ASTMANAGERHOST"] . ":" . $amp_conf["ASTMANAGERPORT"], $amp_conf["AMPMGRUSER"] , $amp_conf["AMPMGRPASS"], $bootstrap_settings['astman_events'])) {
                // no se pudo conectar en absoluto
                sleep(2);
            } else {
                $bootstrap_settings['astman_connected'] = true;
                $i=10;
            }
        } while ($i < 5);

        if($i<10) {
            unset( $astman );
            // Nunca registrar AMPMGRPASS: el usuario y host:port bastan para diagnosticar.
            issabelpbx_log(IPBX_LOG_CRITICAL,"Connection attempt to AMI failed: ".$amp_conf["ASTMANAGERHOST"].":".$amp_conf["ASTMANAGERPORT"]." user ".$amp_conf["AMPMGRUSER"]);
        }
    }
} else {
    $bootstrap_settings['astman_connected'] = true;
}

//incluir las funciones de la GUI +
// auth si es necesario. Si se establece issabelpbx_auth pero estamos en modo cli, no molestarse en autenticar de
// ninguna forma. TODO: ¿es posible alguna vez, mediante una configuración de apache o httplite, ejecutar como 'cli' un
//       script php lanzado por web? Además, desde la perspectiva de seguridad, ¿deberíamos exigir que esto siempre esté en
//       false si queremos omitir la autenticación y no intentar ser automáticos al respecto?
//
if (!$bootstrap_settings['issabelpbx_auth'] || (php_sapi_name() == 'cli')) {
    if (!defined('ISSABELPBX_IS_AUTH')) {
        define('ISSABELPBX_IS_AUTH', 'TRUE');
    }
} else {
    require($dirname . '/libraries/gui_auth.php');
    frameworkPasswordCheck();
}
if (!isset($no_auth) && !defined('ISSABELPBX_IS_AUTH')) { die('No direct script access allowed'); }//nunca deberíamos necesitar esto, solo es otra línea de defensa

if($restrict_mods != false) {
    bootstrap_include_hooks('pre_module_load', 'all_mods');
    $bootstrap_settings['function_modules_included'] = false;
}

$restrict_mods_local = $restrict_mods;
//Estoy bastante seguro de que si esto es == true no hace falta ni siquiera obtener
//toda la información de los módulos, ya que vamos por una ruta como la de
//ajax en la que esto es solo sobrecarga. (Pronto sabremos si esto es demasiado restrictivo).
if ($restrict_mods_local !== true) {
    $isauth = !isset($no_auth);
    $active_modules = module_getinfo(false, MODULE_STATUS_ENABLED);
    $modpath = $amp_conf['AMPWEBROOT'] . '/admin/modules/';

    if(is_array($active_modules)){
        $force_autoload = false;
        foreach($active_modules as $key => $module) {
            //comprobar si este módulo fue excluido
            $is_selected = is_array($restrict_mods_local) 
                && isset($restrict_mods_local[$key]);

            //obtener la ruta del archivo
            $file = $modpath . $key .'/functions.inc.php';
            $file_exists = is_file($file);
            
            //comprobar la autenticación, omitir este módulo si no tenemos autorización
            $needs_auth = isset($module['requires_auth']) 
                && $module['requires_auth'] == 'false'
                ? false : true;
            if (!$isauth && $needs_auth) {
                continue;
            }

            // Zend parece romper la carga automática de clases. Por lo
            //tanto, si detectamos que hay un módulo que
            // requiere Zend, incluiremos todas las clases potenciales en este punto.
            $needs_zend = isset($module['depends']['phpcomponent']) 
                && stristr($module['depends']['phpcomponent'], 'zend');
            if (!$force_autoload && $needs_zend) {
                ipbx_framework_autoloader(true);
                $force_autoload = true;
            }

            //cargar realmente el módulo
            if ((!$restrict_mods_local || $is_selected) && $file_exists) {
                bootstrap_include_hooks('pre_module_load', $key);
                require_once($file);
                bootstrap_include_hooks('post_module_load', $key);
            } 
            //crear un array de secciones de
            //módulos a mostrar, almacenado como [items][$type][$category][$name] = $displayvalue
            if (isset($module['items']) && is_array($module['items'])) {
                //si asterisk no está en ejecución, marcar como deshabilitados los módulos
                //que dependen de asterisk
                foreach($module['items'] as $itemKey => $item) {
                    $needs_edb = isset($item['needsenginedb']) 
                            && strtolower($item['needsenginedb']) == 'yes';
                    $needs_running = isset($item['needsenginerunning']) 
                            && strtolower($item['needsenginerunning']) == 'yes';
                    $needs_astman = $needs_edb || $needs_running;
                    if ((!isset($astman) || !$astman) && $needs_astman) {
                        $active_modules[$key]['items'][$itemKey]['disabled'] 
                            = true;
                    }
                }
            }
        }
    }
    bootstrap_include_hooks('post_module_load', 'all_mods');
    $bootstrap_settings['function_modules_included'] = true;
}
?>
