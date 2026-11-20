<?php /* $id$ */
//    License for all code of this IssabelPBX module can be found in the license file inside the module directory
//    Copyright 2013 Schmooze Com Inc.
//

$dirname = $amp_conf['AMPWEBROOT'] . '/admin';
define('MODULE_STATUS_NOTINSTALLED', 0);
define('MODULE_STATUS_DISABLED', 1);
define('MODULE_STATUS_ENABLED', 2);
define('MODULE_STATUS_NEEDUPGRADE', 3);
define('MODULE_STATUS_BROKEN', -1);

//http://php.net/manual/en/function.phpversion.php
if (!defined('PHP_VERSION_ID')) {
    $version = explode('.', PHP_VERSION);
    define('PHP_VERSION_ID', ($version[0] * 10000 + $version[1] * 100 + $version[2]));
}

spl_autoload_register('ipbx_framework_autoloader');

//clase que maneja el ajuste global de issabelpbx. No cargar automáticamente: SIEMPRE la necesitamos de todos modos
require_once($dirname . '/libraries/issabelpbx_conf.class.php');

//----------incluir archivos de funciones----------

//helpers de issabelpbx para depuración/registro/comparación
require_once($dirname . '/libraries/utility.functions.php');

//funciones de manipulación del estado de los módulos
require_once($dirname . '/libraries/module.functions.php');

//registro dinámico de qué extensiones están en uso y por quién
require_once($dirname . '/libraries/usage_registry.functions.php');

//compatibilidad emulada para versiones anteriores de issabelpbx
require_once($dirname . '/libraries/php-upgrade.functions.php');

//Biblioteca PHP Restful
require_once($dirname . '/libraries/pest.functions.php');

//funciones de consulta ligeras
require_once($dirname . '/libraries/sql.functions.php');

//funciones para actividades relacionadas con las vistas
require_once($dirname . '/libraries/view.functions.php');

//funciones para leer y escribir archivos de voicemail
require_once($dirname . '/libraries/voicemail.function.php');

//funciones heredadas
require_once($dirname . '/libraries/legacy.functions.php');

//funciones relacionadas con feature codes: no está claro por qué no son parte de la clase
require_once($dirname . '/libraries/featurecodes.functions.php');

//----------incluir helpers----------

//helpers de GUI específicos de issabelpbx
require_once($dirname . '/helpers/issabelpbx_helpers.php');

//helpers html generales
require_once($dirname . '/helpers/html_helper.php');

//generación de formularios
if (!defined('BASEPATH')){define('BASEPATH', '');}
if (!function_exists('get_instance')) {
    //function get_instance(){return new ci_def();}
    function &get_instance(){$def = new ci_def(); return $def;}
}
if (!class_exists('ci_def')) {
    class ci_def {public $lang; public $config; public $uri; function __construct(){$this->lang = new ci_lan_def(); $this->config = new ci_config(); $this->uri = new ci_uri_string();}}
}
if (!class_exists('ci_lan_def')) {
    class ci_lan_def {function load(){return false;} function line(){return false;}}
}
if (!class_exists('ci_config')) {
    class ci_config {function __construct(){return false;} function site_url($v){return $v;} function item(){return false;}}
}
if (!class_exists('ci_uri_string')) {
    class ci_uri_string {function  uri_string(){return false;}}
}
if (!function_exists('config_item')) {
    function config_item(){}
}
require_once($dirname . '/helpers/form_helper.php');

//autoloader de issabelpbx
function ipbx_framework_autoloader($class) {
    global $amp_conf;
    $dirname = $amp_conf['AMPWEBROOT'] . '/admin';
    if (substr($class, 0, 3) == 'gui') {
        $class = 'component';
    }

    /* El caso especial TRUE fuerza la carga de todas las clases. Asegurarse de agregar las clases nuevas a
     * este array a medida que se agreguen al autoloader. Esto se agregó porque la presencia de módulos habilitados
     * con Zend puede hacer fallar la función del autoloader.
     *
     * Sin embargo, no forzar ampuser aunque siempre se carga por adelantado
     *
     * Básicamente, cada 'case' de abajo debería tener su entrada correspondiente en el array $class de abajo.
     */
    if ($class === true) {
        $class = array(
                'CI_Email',
                'CI_Table',
                'CssMin',
                'component',
                'featurecode',
                'cronmanager',
                'moduleHook',
                'modulelist',
                'notifications',
                'xml2Array',
                'modgettext',
                'fwmsg'
            );
    } else {
        $class = array($class);
    }

    foreach ($class as $this_class) {
        if (class_exists($this_class)) {
            continue;
        }
        switch($this_class){
            case 'ampuser':
                require_once($dirname . '/libraries/ampuser.class.php');
                break;
            case 'CI_Email':
                //contentar a los scripts upstream - para $CI_Email->_set_error_message()
                if (!function_exists('log_message')) {
                    function log_message(){};
                }
                if (!function_exists('get_instance')) {
                    function get_instance(){return new ci_def();}
                }
                if (!class_exists('ci_def')) {
                    class ci_def {public $lang; function __construct(){
                        $this->lang = new ci_lan_def();}}
                }
                if (!class_exists('ci_lan_def')) {
                    class ci_lan_def {function load(){return false;}
                        function line(){return false;}}
                }
                if (!defined('BASEPATH')){
                    define('BASEPATH', '');
                }
                if (!defined('FOPEN_READ')) {
                    define('FOPEN_READ', 'rb');
                }
                require_once($dirname . '/helpers/Email.php');
                break;
            case 'CI_Table':
                //contentar a los scripts upstream
                if (!function_exists('log_message')) {
                    function log_message(){};
                }
                if (!defined('BASEPATH')){define('BASEPATH', '');}
                require_once($dirname . '/helpers/Table.php');
                break;
            case 'CssMin':
                require_once($dirname . '/libraries/cssmin.class.php');
                break;
            case 'component':
                require_once($dirname . '/libraries/components.class.php');
                break;
            case 'featurecode':
                require_once($dirname . '/libraries/featurecodes.class.php');
                break;
            case 'cronmanager':
                require_once($dirname . '/libraries/cronmanager.class.php');
                break;
            case 'moduleHook':
                require_once($dirname . '/libraries/moduleHook.class.php');
                break;
            case 'modulelist':
                require_once($dirname . '/libraries/modulelist.class.php');
                break;
            case 'modgettext':
                require_once($dirname . '/libraries/modgettext.class.php');
                break;
            case 'notifications':
                require_once($dirname . '/libraries/notifications.class.php');
                break;
            case 'xml2Array':
                require_once($dirname . '/libraries/xml2Array.class.php');
                break;
            case 'fwmsg':
                require_once($dirname . '/libraries/fwmsg.class.php');
                break;
            default:
                //TODO: habilitar algo de logging aquí
                break;
        }
    }
}
/**
 * devuelve true si asterisk se ejecuta con chan_dahdi
 *
 * @return bool
 */
function ast_with_dahdi() {
    global $version;
    global $astman;
    global $amp_conf;
    global $chan_dahdi_loaded;

  // determinar una vez; las llamadas posteriores usarán este valor
  global $ast_with_dahdi;

  if (isset($ast_with_dahdi)) {
    return $ast_with_dahdi;
  }
    if (!isset($version) || !$version || !is_string($version)) {
        $engine_info = engine_getinfo();
        $version = $engine_info['version'];
    }

    if ($amp_conf['ZAP2DAHDICOMPAT']) {
        $ast_with_dahdi = true;
        $chan_dahdi_loaded = true;
        return true;
    } elseif (version_compare($version,'1.4.21','ge')) {
        // solo teníamos dahdi en este punto, así que forzar el ajuste
        //
        $issabelpbx_conf =& issabelpbx_conf::create();
        if ($issabelpbx_conf->conf_setting_exists('ZAP2DAHDICOMPAT')) {
            $issabelpbx_conf->set_conf_values(array('ZAP2DAHDICOMPAT' => true), true, true);
            issabelpbx_log(IPBX_LOG_NOTICE, __("Auto set ZAP2DAHDICOMPAT to true because we are running a version of Asterisk greater than 1.4.21"));
        } else {
            issabelpbx_log(IPBX_LOG_ERROR, __("issabelpbx setting  ZAP2DAHDICOMPAT not found, somethng is corrupt in the conf database?"));
        }

        $ast_with_dahdi = true;
        $chan_dahdi_loaded = true;
        return true;
    }
  $ast_with_dahdi = false;
  return $ast_with_dahdi;
}

function engine_getinfo($force_read=false) {
    global $amp_conf;
    global $astman;
    static $engine_info;

    $gotinfo = false;

    if (!$force_read && isset($engine_info) && $engine_info != '') {
        return $engine_info;
    }

    switch ($amp_conf['AMPENGINE']) {
    case 'asterisk':
        if (isset($astman) && $astman->connected()) {
            //obtener la versión (1.4)
            $response = $astman->send_request('Command', array('Command'=>'core show version'));
            if (preg_match('/No such command/',$response['data'])) {
                // obtener la versión (1.2)
                $response = $astman->send_request('Command', array('Command'=>'show version'));
            }

            $verinfo = $response['data'];

            // quizá aún no ha terminado de arrancar
            if (preg_match('/No such command/',$response['data'])) {
                $verinfo = exec('asterisk -V');
            }

            if(isset($response['Response'])) {
                if ($response['Response']=='Error' ) {
                    $verinfo = exec('asterisk -V');
                }
            }

        } else {
            // no se pudo conectar al asterisk manager, probar la consola
            $verinfo = exec('asterisk -V');
        }

        if (preg_match('/Asterisk (\d+(\.\d+)*)(-?(\S*))/', $verinfo, $matches)) {
            $engine_info = array('engine'=>'asterisk', 'version' => $matches[1], 'additional' => $matches[4], 'raw' => $verinfo);
            $gotinfo = true;
        } elseif (preg_match('/Asterisk SVN-(\d+(\.\d+)*)(-?(\S*))/', $verinfo, $matches)) {
            $engine_info = array('engine'=>'asterisk', 'version' => $matches[1], 'additional' => $matches[4], 'raw' => $verinfo);
            $gotinfo = true;
         } elseif (preg_match('/Asterisk certified\/(\d+(\.\d+)*)(-?(.*))$/', $verinfo, $matches)) {
            $engine_info = array('engine'=>'asterisk', 'version' => $matches[1], 'additional' => $matches[4], 'raw' => $verinfo);
            $gotinfo = true;
        } elseif (preg_match('/Asterisk SVN-branch-(\d+(\.\d+)*)-r(-?(\S*))/', $verinfo, $matches)) {
            $engine_info = array('engine'=>'asterisk', 'version' => $matches[1].'.'.$matches[4], 'additional' => $matches[4], 'raw' => $verinfo);
            $gotinfo = true;
        } elseif (preg_match('/Asterisk SVN-trunk-r(-?(\S*))/', $verinfo, $matches)) {
            $engine_info = array('engine'=>'asterisk', 'version' => '1.8', 'additional' => $matches[1], 'raw' => $verinfo);
            $gotinfo = true;
        } elseif (preg_match('/Asterisk SVN-.+-(\d+(\.\d+)*)-r(-?(\S*))-(.+)/', $verinfo, $matches)) {
            $engine_info = array('engine'=>'asterisk', 'version' => $matches[1], 'additional' => $matches[3], 'raw' => $verinfo);
            $gotinfo = true;
        } elseif (preg_match('/Asterisk [B].(\d+(\.\d+)*)(-?(\S*))/', $verinfo, $matches)) {
            $engine_info = array('engine'=>'asterisk', 'version' => '1.2', 'additional' => $matches[3], 'raw' => $verinfo);
            $gotinfo = true;
        } elseif (preg_match('/Asterisk [C].(\d+(\.\d+)*)(-?(\S*))/', $verinfo, $matches)) {
            $engine_info = array('engine'=>'asterisk', 'version' => '1.4', 'additional' => $matches[3], 'raw' => $verinfo);
            $gotinfo = true;
        }

        if (!$gotinfo) {
            $engine_info = array('engine'=>'ERROR-UNABLE-TO-PARSE', 'version'=>'0', 'additional' => '0', 'raw' => $verinfo);
        }
        if ($amp_conf['FORCED_ASTVERSION']) {
            $engine_info['engine'] = $amp_conf['AMPENGINE'];
            $engine_info['version'] = $amp_conf['FORCED_ASTVERSION'];
        }

        // Ahora nos aseguramos de que el valor ASTVERSION de issabelpbx_setting/amp_conf esté definido y establecido

        // esto no se inicializa en el instalador porque creo que hay escenarios donde Asterisk puede no
        // estar en ejecución y algún día podríamos no necesitar que lo esté, así que simplemente
        // se resuelve aquí.
        //
        $issabelpbx_conf =& issabelpbx_conf::create();
        if (!$issabelpbx_conf->conf_setting_exists('ASTVERSION')) {
            // ASTVERSION
            //
            $set['value'] = $engine_info['version'];
            $set['defaultval'] = '';
            $set['options'] = '';
            $set['readonly'] = 1;
            $set['hidden'] = 1;
            $set['level'] = 10;
            $set['module'] = '';
            $set['category'] = 'Internal Use';
            $set['emptyok'] = 1;
            $set['name'] = 'Asterisk Version';
            $set['description'] = "Last Asterisk Version detected (or forced)";
            $set['type'] = CONF_TYPE_TEXT;
            $issabelpbx_conf->define_conf_setting('ASTVERSION',$set,true);
            unset($set);
            $amp_conf['ASTVERSION'] = $engine_info['version'];
        }

        if ($engine_info['version'] != $amp_conf['ASTVERSION']) {
            $issabelpbx_conf->set_conf_values(array('ASTVERSION' => $engine_info['version']), true, true);
        }

        return $engine_info;
        break;
    }
    $engine_info = array('engine'=>'ERROR-UNSUPPORTED-ENGINE-'.$amp_conf['AMPENGINE'], 'version'=>'0', 'additional' => '0', 'raw' => $verinfo);
    return $engine_info;
}

function do_reload($passthru=false) {
    global $amp_conf, $asterisk_conf, $db, $astman, $version;
    $issabelpbx_conf =& issabelpbx_conf::create();

    $setting_pre_reload = $issabelpbx_conf->get_conf_setting('PRE_RELOAD', $passthru);
    $setting_ampbin = $issabelpbx_conf->get_conf_setting('AMPBIN', $passthru);
    $setting_post_reload = $issabelpbx_conf->get_conf_setting('POST_RELOAD', $passthru);

    if (empty($version)) {
        $engine_info = engine_getinfo();
        $version = $engine_info['version'];
    }

    $notify =& notifications::create($db);

    $return = array('num_errors'=>0,'test'=>'abc');
    $exit_val = null;

    if ($setting_pre_reload)  {
        exec( $setting_pre_reload, $output, $exit_val );

        if ($exit_val != 0) {
            $desc = sprintf(__("Exit code was %s and output was: %s"), $exit_val, "\n\n".implode("\n",$output));
            $notify->add_error('issabelpbx','reload_pre_script', sprintf(__('Could not run %s script.'), $setting_pre_reload), $desc);

            $return['num_errors']++;
        } else {
            $notify->delete('issabelpbx', 'reload_pre_script');
        }
    }

    $retrieve = $setting_ampbin . '/retrieve_conf 2>&1';
    //exec($retrieve.'&>'.$asterisk_conf['astlogdir'].'/issabelpbx-retrieve.log', $output, $exit_val);
    exec($retrieve, $output, $exit_val);

    // salida html de retrieve_conf
    $return['retrieve_conf'] = 'exit: '.$exit_val.'<br/>'.implode('<br/>',$output);

    if ($exit_val != 0) {
        $return['status'] = false;
        $return['message'] = sprintf(__('Reload failed because retrieve_conf encountered an error: %s'),$exit_val);
        $return['num_errors']++;
        $notify->add_critical('issabelpbx','RCONFFAIL', __("retrieve_conf failed, config not applied"), $return['message']);
        return $return;
    }

    if (!isset($astman) || !$astman) {
        $return['status'] = false;
        $return['message'] = __('Reload failed because IssabelPBX could not connect to the asterisk manager interface.');
        $return['num_errors']++;
        $notify->add_critical('issabelpbx','RCONFFAIL', __("retrieve_conf failed, config not applied"), $return['message']);
        return $return;
    }
    $notify->delete('issabelpbx', 'RCONFFAIL');

    //recargar MOH para sortear que 'reload' en realidad no lo hace.

    //recargar asterisk
  if (version_compare($version,'1.4','lt')) {
        $astman->send_request('Command', array('Command'=>'moh reload'));
      $astman->send_request('Command', array('Command'=>'reload'));
  } else {
      $astman->Reload();
  }

    $return['status'] = true;
    $return['message'] = __('Successfully reloaded');
  $return['retrieve_conf'] = '';

    //guardar el estado de recarga de asterisk
    $sql = "UPDATE admin SET value = 'false' WHERE variable = 'need_reload'";
    $result = $db->query($sql);
    if(DB::IsError($result)) {
        $return['message'] = __('Successful reload, but could not clear reload flag due to a database error: ').$db->getMessage();
        $return['num_errors']++;
    }

    if ($setting_post_reload)  {
        exec( $setting_post_reload, $output, $exit_val );

        if ($exit_val != 0) {
            $desc = sprintf(__("Exit code was %s and output was: %s"), $exit_val, "\n\n".implode("\n",$output));
            $notify->add_error('issabelpbx','reload_post_script', sprintf(__('Could not run %s script.'), $setting_post_reload), $desc);

            $return['num_errors']++;
        } else {
            $notify->delete('issabelpbx', 'reload_post_script');
        }
    }

    return $return;
}


// dibujar la lista de usuarios y dispositivos con paginación
// $skip está obsoleto, se usaba para paginar
// $description también está obsoleto, no es amigable con i18n, no hace falta

function drawListMenu($results, $type, $dispnum, $extdisplay, $add_extra_param='', $disable_add_button=false) {

    echo '<nav class="rnav" up-nav>';
    if($disable_add_button==false) {
        echo "\t<a class='button is-small mt-2 is-link' id='rnavadd' href='javascript:void(0)' data-href=\"config.php?type=".$type."&display=".$dispnum.$add_extra_param."\" >"._dgettext('amp','Add')."</a>\n";
    }
    echo "<div class='field has-addons mb0'><div class='control has-icons-left' style='width:100%;'>";
    echo "<input type='search' id='rnavsearch' class='input is-rounded is-small mt-1 mb-1' name='search' onkeyup='filter_rnav()' placeholder='"._dgettext('amp','Search')."' autocomplete='off' role='presentation'/>";
    echo "<span class='icon is-medium is-left'><i class='fa fa-search'></i></span>";
    echo "</div></div>";

    echo "<ul id='rnavul'>\n";
    if (isset($results)) {
        foreach ($results as $key=>$result) {
            // result[0] = id del
            // registro, result[1] = nombre del
            // registro, result[2] = id a
            // imprimir, result[3] = clase css
            // extra, result[4] = parámetro personalizado
            if(!isset($result[2])) $result[2]=$result[0];
            if(!isset($result[3])) $result[3]="";
            if(!isset($result[4])) { $extraparam=''; } else { $extraparam=$result[4]; }
            if(!isset($result[5])) { $enable_unpoly=true; } else { $enable_unpoly=$result[5]; }
            $extracss = (isset($result[3]))?$result[3]:"";
            $label = ($result[2]!="")?"{$result[2]}: {$result[1]}":"{$result[1]}";
            echo "\t<li>";
            if($enable_unpoly==1) {
                $unpoly_attributes = "up-transition='move-left' up-navigate=true up-cache=false up-follow up-target='.content, #action-bar'";
            } else {
                $unpoly_attributes = '';
            }
            // las etiquetas son HTML (quien llama escapa sus datos, algunos agregan
            // marcado): el tooltip muestra el texto, sin recodificar las entidades
            $tooltipcontent = htmlspecialchars(strip_tags((string)$result[1]), ENT_QUOTES, 'UTF-8', false);
            $tooltip = " data-title=\"{$tooltipcontent}\" ";

            $extencoded = urlencode($result[0]);
            echo "<a".(($extdisplay==$extencoded) ? " class='current $extracss'":" class='$extracss'"). " {$tooltip} href=\"config.php?type=".$type."&display=".$dispnum."&extdisplay={$extencoded}{$extraparam}\" $unpoly_attributes>{$label}</a></li>\n";
        }
    }
    echo "</ul>\n";
    echo "</nav>\n";
}

// esta función devuelve true si $astman está definido y establecido con algo (lo que implica una conexión actual), false en caso
// contrario. Esta función ya no muestra un mensaje de error; le corresponde al llamador manejar la situación.
// Probablemente debería cambiarse (al menos el nombre) para comprobar si hay una conexión disponible con el motor actual
//
function checkAstMan() {
    global $astman;

    return ($astman)?true:false;
}

/* merge_ext_followme($dest) {
 *
 * El propósito de esta función es tomar un destino que
 * era una extensión core O un destino de findmefollow y convertirlo
 * para que se fusionen y se manejen igual que el enrutamiento
 * directo por DID
 *
 * Suponiendo un número de extensión 222:
 *
 * Los dos formatos que existían para findmefollow eran:
 *
 * ext-findmefollow,222,1
 * ext-findmefollow,FM222,1
 *
 * El único formato que existía para core era:
 *
 * ext-local,222,1
 *
 * En todos esos casos deben convertirse a:
 *
 * from-did-direct,222,1
 *
 */
function merge_ext_followme($dest) {

    if (preg_match("/^\s*ext-findmefollow,(FM)?(\d+),(\d+)/",$dest,$matches) ||
        preg_match("/^\s*ext-local,(FM)?(\d+),(\d+)/",$dest,$matches) ) {
                // matches[2] => extn
                // matches[3] => priority
        return "from-did-direct,".$matches[2].",".$matches[3];
    } else {
        return $dest;
    }
}

function get_headers_assoc($url) {
    $url_info=parse_url($url);
  $host = isset($url_info['host']) ? $url_info['host'] : '';
    if (isset($url_info['scheme']) && $url_info['scheme'] == 'https') {
        $port = isset($url_info['port']) ? $url_info['port'] : 443;
        @$fp=fsockopen('ssl://'.$host, $port, $errno, $errstr, 10);
    } else {
        $port = isset($url_info['port']) ? $url_info['port'] : 80;
        @$fp=fsockopen($host, $port, $errno, $errstr, 10);
    }
    if ($fp) {
        stream_set_timeout($fp, 10);
    $query = isset($url_info['query']) ? $url_info['query'] : '';
        $head = "HEAD ".@$url_info['path']."?".$query;
        $head .= " HTTP/1.0\r\nHost: ".$host."\r\n\r\n";
        fputs($fp, $head);
        while(!feof($fp)) {
            if($header=trim(fgets($fp, 1024))) {
                $sc_pos = strpos($header, ':');
                if ($sc_pos === false) {
                    $headers['status'] = $header;
                } else {
                    $label = substr( $header, 0, $sc_pos );
                    $value = substr( $header, $sc_pos+1 );
                    $headers[strtolower($label)] = trim($value);
                }
            }
        }
        return $headers;
    } else {
        return false;
    }
}


// Traído desde page.modules.php, para que pueda usarlo install_amp.
function runModuleSQL($moddir,$type){
    trigger_error("runModuleSQL() is depreciated - please use _module_runscripts(), or preferably module_install() or module_enable() instead", E_USER_WARNING);
    _module_runscripts($moddir, $type);
}

//Esta función llama a modulename_contexts() y espera
//un array devuelto que incluya como mínimo 'context' => el contexto real a incluir; también
//puede definir 'description' => el display de este contexto (si no se define, se establece a 'context'),
//'module' => el display de la sección bajo la cual se listará (por defecto el display del módulo; se puede usar para agrupar subconjuntos
//dentro de un módulo), 'parent' => si incluir otro contexto incluye automáticamente este, listar el contexto
//padre, 'priority' => orden por defecto de los includes, rango -50 a +50,
//0 es el valor por defecto, 'enabled' => sirve para marcar un contexto como deshabilitado, no se incluirá pero no
//se eliminarán sus ajustes, 'extension' => sirve para etiquetar con una extensión para
//checkRange($extension), 'dept' => sirve para etiquetar con un departamento para checkDept($dept);
//    por defecto es false para módulos deshabilitados.
function issabelpbx_get_contexts() {
    $modules = module_getinfo(false, array(MODULE_STATUS_ENABLED, MODULE_STATUS_DISABLED, MODULE_STATUS_NEEDUPGRADE));

    $contexts = array();

    foreach ($modules as $modname => $mod) {
                $funct = strtolower($modname.'_contexts');
        if (function_exists($funct)) {
            // llamar a la función modulename_contexts()
            $contextArray = $funct();
            if (is_array($contextArray)) {
                foreach ($contextArray as $con) {
                    if (isset($con['context'])) {
                        if (!isset($con['description'])) {
                            $con['description'] = $con['context'];
                        }
                        if (!isset($con['module'])) {
                            $con['module'] = $mod['displayName'];
                        }
                        if (!isset($con['priority'])) {
                            $con['priority'] = 0;
                        }
                        if (!isset($con['parent'])) {
                            $con['parent'] = '';
                        }
                        if (!isset($con['extension'])) {
                            $con['extension'] = null;
                        }
                        if (!isset($con['dept'])) {
                            $con['dept'] = null;
                        }
                        if ($mod['status'] == MODULE_STATUS_ENABLED) {
                            if (!isset($con['enabled'])) {
                                $con['enabled'] = true;
                            }
                        } else {
                            $con['enabled'] = false;
                        }
                        $contexts[ $con['context'] ] = $con;
                    }
                }
            }
        }
    }
    return $contexts;
}

function process_tabindex($html,&$tabindex) {
    do {
        $pos = strpos($html, '{tabindex}');
        if ($pos !== false) {
            $tabindex++;
            $html = substr_replace($html, $tabindex, $pos, 10);
        }
    } while($pos!==false);
    return $html;
}

if(!function_exists('mb_strtolower')) {
    function mb_strtolower($text) {
        return strtolower($text);
    }
}
?>
