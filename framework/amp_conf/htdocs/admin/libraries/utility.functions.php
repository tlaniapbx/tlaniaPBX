<?php

// Sitio público del proyecto (logos, pie de página, bienvenida). Un solo lugar; se fija al publicar la versión.
defined('TLANIAPBX_PROJECT_URL') || define('TLANIAPBX_PROJECT_URL', 'https://github.com/tlaniapbx/tlania-distro');

/** Destino de un logo (BRAND_IMAGE_TLANIAPBX_LINK_LEFT/FOOT): el valor del ajuste, o el sitio del
 *  proyecto cuando está vacío (el valor por defecto).
 */
function ipbx_brand_link($key) {
    global $amp_conf;
    $v = isset($amp_conf[$key]) ? trim((string)$amp_conf[$key]) : '';
    return ($v === '') ? TLANIAPBX_PROJECT_URL : $v;
}

// Sección 13 de la AGPL-3.0. Cinco módulos (callforward, iaxsettings, managersettings,
// sipsettings, userman) son AGPL-3.0 y están modificados, así que cada página ofrece a sus usuarios
// el código fuente correspondiente: el repositorio público y la versión exacta del paquete, en el pie.
defined('TLANIAPBX_SOURCE_URL') || define('TLANIAPBX_SOURCE_URL', 'https://github.com/tlaniapbx/tlaniaPBX');
// Lo escribe el RPM al construirse (%install): "<versión>-<release>" del paquete tlaniaPBX.
defined('TLANIAPBX_PACKAGE_VERSION_FILE') || define('TLANIAPBX_PACKAGE_VERSION_FILE', '/usr/src/tlaniaPBX/PACKAGE-VERSION');

/** Versión del paquete tlaniaPBX instalado ("2.12.0-25"), o '' si no se puede leer. */
function tlaniapbx_package_version() {
    static $version = null;
    if ($version === null) {
        $text = is_readable(TLANIAPBX_PACKAGE_VERSION_FILE) ? trim((string)file_get_contents(TLANIAPBX_PACKAGE_VERSION_FILE)) : '';
        $version = preg_match('/^[0-9A-Za-z][0-9A-Za-z.+~_-]{0,63}$/D', $text) ? $text : '';
    }
    return $version;
}

/** Línea del pie con la oferta de código fuente de la sección 13 de la AGPL-3.0: enlace al
 *  repositorio público y la versión exacta que corre (la del paquete; si no, la del módulo framework). */
function tlaniapbx_source_offer_html($fallback_version = '') {
    $version = tlaniapbx_package_version();
    if ($version === '') $version = trim((string)$fallback_version);
    return '<a id="footer_source" href="' . htmlspecialchars(TLANIAPBX_SOURCE_URL, ENT_QUOTES) . '" target="_blank" rel="noopener">'
        . 'Código fuente / Source code</a>'
        . ($version === '' ? '' : ' (tlaniaPBX ' . htmlspecialchars($version, ENT_QUOTES) . ')');
}

/** Remitente por defecto de los correos de la PBX cuando no hay uno configurado: <usuario>@<este equipo>. */
function ipbx_default_mail_from($user) {
    $host = gethostname();
    return $user.'@'.(($host === false || $host === '') ? 'localhost' : $host);
}

define('EOL', isset($_SERVER['REQUEST_METHOD']) ? "<br />" :  PHP_EOL);

define("IPBX_LOG_FATAL",    "FATAL");
define("IPBX_LOG_CRITICAL", "CRITICAL");
define("IPBX_LOG_SECURITY", "SECURITY");
define("IPBX_LOG_UPDATE",   "UPDATE");
define("IPBX_LOG_ERROR",    "ERROR");
define("IPBX_LOG_WARNING",  "WARNING");
define("IPBX_LOG_NOTICE",   "NOTICE");
define("IPBX_LOG_INFO",     "INFO");
define("IPBX_LOG_PHP",      "PHP");

/**
 * uid efectivo de este proceso; 0 (se trata como root) cuando falta la extensión posix, de modo
 * que un proceso root sin ella nunca abre por sí mismo los archivos de registro.
 */
function tlaniapbx_log_euid() {
    return function_exists('posix_geteuid') ? posix_geteuid() : 0;
}

/**
 * Agrega $txt al archivo de registro $file desde un proceso root (install_amp ejecutado por
 * run-install-amp o tlania-firstboot). Los registros de TlaniaPBX están en /var/log/asterisk,
 * un directorio del usuario asterisk: si root abriera una ruta ahí seguiría un enlace simbólico
 * plantado por ese usuario (y agregaría o crearía cualquier archivo del sistema). Por eso root
 * nunca la abre: el texto pasa por una tubería a "cat >> ARCHIVO" que se ejecuta como el usuario
 * de la instalación ($runas_uid, fijado por root en la línea de comandos de install_amp; por
 * defecto asterisk) con setsid runuser (sin terminal de control) y un entorno mínimo (nunca
 * IPBX_INSTALL_DBPASS). Ese usuario abre la ruta con sus propios permisos, así que un enlace
 * plantado solo alcanza lo que ya podía escribir. Hay un escritor por archivo y proceso, que se
 * cierra al terminar. No se escribe nada cuando el usuario no existe, no es un nombre simple o
 * tiene uid/gid 0, ni cuando el escritor no puede iniciar. Nunca lanza un error (se ejecuta
 * dentro del registrador).
 *
 * @return bool si el texto se entregó al escritor
 */
function tlaniapbx_log_append($file, $txt) {
    static $writers = array();
    global $runas_uid;
    $file = (string) $file;
    if ($file === '' || $txt === '') {
        return $file !== '';
    }
    if (!array_key_exists($file, $writers)) {
        $writers[$file] = false;
        $user = (isset($runas_uid) && (string) $runas_uid !== '') ? (string) $runas_uid : 'asterisk';
        $pw = (preg_match('/^[A-Za-z_][A-Za-z0-9_.-]*$/', $user) && function_exists('posix_getpwnam'))
            ? @posix_getpwnam($user) : false;
        if (is_array($pw) && $pw['uid'] !== 0 && $pw['gid'] !== 0) {
            $proc = @proc_open(
                array('setsid', '-w', 'runuser', '-u', $user, '--', 'sh', '-c', 'exec cat >> "$1"', 'tlaniapbx-log', $file),
                array(0 => array('pipe', 'r'), 1 => array('file', '/dev/null', 'w'), 2 => array('file', '/dev/null', 'w')),
                $pipes, '/', array('PATH' => '/usr/sbin:/usr/bin:/sbin:/bin', 'LC_ALL' => 'C')
            );
            if (is_resource($proc)) {
                $writers[$file] = array($proc, $pipes[0]);
                if (count($writers) === 1) {
                    register_shutdown_function(function () use (&$writers) {
                        foreach ($writers as $f => $w) {
                            if ($w !== false) {
                                @fclose($w[1]);
                                @proc_close($w[0]);
                            }
                            $writers[$f] = false;
                        }
                    });
                }
            }
        }
    }
    if ($writers[$file] === false) {
        return false;
    }
    if (@fwrite($writers[$file][1], $txt) !== strlen($txt)) {
        // el escritor murió (sin permiso, disco lleno): se deja de usar
        @fclose($writers[$file][1]);
        @proc_close($writers[$file][0]);
        $writers[$file] = false;
        return false;
    }
    @fflush($writers[$file][1]);
    return true;
}

/** Facilidad de logging de TlaniaPBX a ARCHIVO o syslog
 * @param string El nivel/severidad del error. Los
 *                  niveles válidos usan constantes: IPBX_LOG_FATAL, IPBX_LOG_CRITICAL,
 *                  IPBX_LOG_SECURITY, IPBX_LOG_UPDATE, IPBX_LOG_ERROR, IPBX_LOG_WARNING, IPBX_LOG_NOTICE, IPBX_LOG_INFO.
 * @param string El mensaje de error
 */
function tlaniapbx_log($level, $message) {
    global $amp_conf;
    global $runas_uid;
    global $runas_gid;

    $php_error_handler = false;
    $bt = debug_backtrace();

    /*
    if($bt[0]['args'][0]!='INFO') {
        file_put_contents("/tmp/backtrace.log",print_r($bt,1),FILE_APPEND); // nico
    }
    */

    if (isset($bt[1])) {
        if($bt[1]['function'] == 'tlaniapbx_error_handler') {
            $php_error_handler = true;
        } elseif ($bt[1]['function'] == 'out' || $bt[1]['function'] == 'die_tlaniapbx') {
            $file_full = $bt[1]['file'];
            $line = $bt[1]['line'];
        } elseif (basename($bt[0]['file']) == 'notifications.class.php') {
            $file_full = $bt[2]['file'];
            $line = $bt[2]['line'];
        } else {
            $file_full = $bt[0]['file'];
            $line = $bt[0]['line'];
        }
    } else {
        if (basename($bt[0]['file']) == 'notifications.class.php') {
            $file_full = $bt[2]['file'];
            $line = $bt[2]['line'];
        } else {
            $file_full = $bt[0]['file'];
            $line = $bt[0]['line'];
        }
    }

    if (!$php_error_handler) {
        $file_base = basename($file_full);
        $file_dir  = basename(dirname($file_full));
        $txt = sprintf("[%s] (%s/%s:%s) - %s\n", $level, $file_dir, $file_base, $line, $message);
    } else {
        // El manejador de errores de PHP proporciona su propio formato
        $txt = sprintf("[%s-%s\n", $level, $message);
    }

    // si no está establecido, probablemente es una instalación inicial, así que queremos registrar algo
    if (!isset($amp_conf['AMPDISABLELOG']) || !$amp_conf['AMPDISABLELOG']) {
        $log_type = isset($amp_conf['AMPSYSLOGLEVEL']) ? $amp_conf['AMPSYSLOGLEVEL'] : 'FILE';
        switch ($log_type) {
            case 'LOG_EMERG':
            case 'LOG_ALERT':
            case 'LOG_CRIT':
            case 'LOG_ERR':
            case 'LOG_WARNING':
            case 'LOG_NOTICE':
            case 'LOG_INFO':
            case 'LOG_DEBUG':
                syslog(constant($log_type),"TlaniaPBX - $txt");
                break;
            case 'SQL':     // Core eliminará estos ajustes una vez migrados,
            case 'LOG_SQL': // por defecto ARCHIVO durante cualquier paso intermedio.
            case 'FILE':
            default:
                // durante la instalación inicial puede que no haya un archivo de log porque el script no ha hecho bootstrap por completo, así
                // que usaremos por defecto un nombre de archivo de log de preinstalación. Haremos obligatorio un nombre de archivo con un valor
                // por defecto adecuado en IPBX_LOG_FILE
                $log_file    = isset($amp_conf['IPBX_LOG_FILE']) ? $amp_conf['IPBX_LOG_FILE'] : '/tmp/tlaniapbx_pre_install.log';
        
                // PHP lanza un error al ejecutar install_amp en la instalación porque la zona horaria
                // no está establecida. Esto debería hacerse en el archivo php.ini, pero intentaremos establecer algo
                // si no podemos derivarlo del comando date_default_timezone_get(), que usa heurísticas para adivinar.
                //
                $tz = date_default_timezone_get();
                if (!$tz) {
                    $tz = 'America/Los_Angeles';
                }
                date_default_timezone_set($tz);
                $tstamp        = date("Y-m-d H:i:s");

                // Como root (install_amp, el primer arranque) el archivo nunca se abre aquí: vive
                // en un directorio que pertenece al usuario asterisk (véase tlaniapbx_log_append()).
                if (tlaniapbx_log_euid() === 0) {
                    $size = file_exists($log_file) ? sprintf("%u", filesize($log_file)) + strlen($txt) : 0;
                    if ($size < 2000000000) {
                        tlaniapbx_log_append($log_file, "[$tstamp] $txt");
                    }
                    break;
                }

                $dir = dirname($log_file);
                if(!file_exists($dir)) {
                    if (mkdir($dir, 0777, true)) {
                       chown($dir,'asterisk');
                       chgrp($dir,'asterisk');
                    }
                }

                // Crear el archivo si no existe
                if(!file_exists($log_file)) {
                    file_put_contents($log_file,"");
                    if($runas_uid!='') {
                        chown($log_file,$runas_uid);
                        chgrp($log_file,$runas_gid);
                    }
                }

                // No agregar si el archivo es mayor que ~2G, ya que algunos sistemas fallan
                $size = file_exists($log_file) ? sprintf("%u", filesize($log_file)) + strlen($txt) : 0;
                if ($size < 2000000000 && is_writable($log_file)) {
                    file_put_contents($log_file, "[$tstamp] $txt", FILE_APPEND);
                }
                break;
        }
    }
}

/* version_compare que funciona con los números de versión de TlaniaPBX
*/
function version_compare_tlania($version1, $version2, $op = null) {
    $version1 = str_replace("rc","RC", strtolower($version1));
    $version2 = str_replace("rc","RC", strtolower($version2));
    if (!is_null($op)) {
        return version_compare($version1, $version2, $op);
    } else {
        return version_compare($version1, $version2);
    }
}

function compress_framework_css() {
    global $amp_conf;
    $mainstyle_css      = $amp_conf['BRAND_CSS_ALT_MAINSTYLE']
                        ? $amp_conf['BRAND_CSS_ALT_MAINSTYLE']
                        : 'assets/css/mainstyle.css';
    $wwwroot            = $amp_conf['AMPWEBROOT'] . "/admin";
    $mainstyle_css_gen  = $wwwroot . '/' . $amp_conf['mainstyle_css_generated'];
    $mainstyle_css      = $wwwroot . '/' . $mainstyle_css;
    $new_css            = file_get_contents($mainstyle_css)
                        . file_get_contents($wwwroot . '/' . $amp_conf['JQUERY_CSS']);
    $new_css            = CssMin::minify($new_css);
    $new_md5            = md5($new_css);
    $gen_md5            = file_exists($mainstyle_css_gen) ? md5(file_get_contents($mainstyle_css_gen)) : '';

    //regenerar si los hashes no coinciden
    if ($new_md5 != $gen_md5) {
        $ms_path = dirname($mainstyle_css);

        // es importante que el nombre de archivo sea único
        //porque eso obligará a los navegadores a recargarlo en lugar de usar la caché
        $mainstyle_css_generated = $ms_path.'/mstyle_autogen_' . time() . '.css';
        //eliminar cualquier archivo css generado obsoleto
        exec(ipbx_which('rm') . ' -f ' . $ms_path . '/mstyle_autogen_*');

        $ret = file_put_contents($mainstyle_css_generated, $new_css);

        // Ahora, suponiendo que escribimos algo razonable, necesitamos guardar el nombre del archivo generado y los mtimes para que la próxima
        // vez que pasemos por todo esto veamos que todo está configurado y nos saltemos todo esto.
        //
        // nos saltamos todo esto si recibimos false o 0 (no se escribió nada), en cuyo caso usaremos el original.
        // Necesitamos establecer el valor además de definir el ajuste, ya que
        //si ya está definido el valor no se restablecerá.
        if ($ret) {
            $tlaniapbx_conf =& tlaniapbx_conf::create();
            $val_update['mainstyle_css_generated'] = str_replace($wwwroot . '/', '', $mainstyle_css_generated);

            // Actualizar los valores (por si son nuevos) y confirmar
            $tlaniapbx_conf->set_conf_values($val_update, true, true);


            // Si es un archivo normal (podría haber sido la primera vez y el anterior estaba en blanco), eliminar el antiguo
            if (is_file($mainstyle_css_gen) && !unlink($mainstyle_css_gen)) {
                tlaniapbx_log(IPBX_LOG_WARNING,
                            sprintf(__('failed to delete %s from assets/css directory after '
                                    . 'creating updated CSS file.'),
                                    $mainstyle_css_gen));
            }
        }
    }

}

function die_tlaniapbx($text, $extended_text="", $type="FATAL") {
    global $amp_conf;

    if(!isset($amp_conf['DIE_TLANIAPBX_VERBOSE'])) {
        $amp_conf['DIE_TLANIAPBX_VERBOSE'] = true;
    }

    $bt = debug_backtrace();
    tlaniapbx_log(IPBX_LOG_FATAL, "die_tlaniapbx(): ".$text);

    if (isset($_SERVER['REQUEST_METHOD'])) {

    $head='<!DOCTYPE html><html lang="en">
    <head>
    <link rel="stylesheet" href="assets/css/bulma.min.css">
    </head>
    <body>
    <div class="container content mt-3"><div class="box">';
    $foot='</div></div></body></html';


        // ejecutándose en el servidor web
        $trace =  $head."<h1>".$type." ERROR</h1>\n";
        $trace .= "<h3>".$text."</h3>\n";
        if (!empty($extended_text)) {
            $trace .= "<p>".$extended_text."</p>\n";
        }
        $trace .= "<h4>".__("Trace Back")."</h4>";

        $main_fmt = "%s:%s %s()<br />\n";
        $arg_fmt = "&nbsp;&nbsp;[%s]: %s<br />\n";
        $separator = "<br />\n";
        $tail = "<br />\n";
        $f = 'htmlspecialchars';
    } else {
         // CLI
        $trace =  "[$type] ".$text." ".$extended_text."\n\n";
        $trace .= "Trace Back:\n\n";

        $main_fmt = "%s:%s %s()\n";
        $arg_fmt = " [%s]: %s\n";
        $separator = "\n";
        $tail = "";
        $f = 'trim';
    }

    // los args de frame pueden ser arrays u objetos: trim()/htmlspecialchars() necesitan una cadena
    // en PHP 8 (un TypeError aquí solía ocultar el error real)
    $arg_str = function ($a) {
        if (is_string($a)) {
            return $a;
        }
        if (is_scalar($a) || $a === null) {
            return var_export($a, true);
        }
        return is_object($a) ? 'object('.get_class($a).')' : gettype($a);
    };
    foreach ($bt as $l) {
        $cl = isset($l['class']) ? $f($l['class']) : '';
        $ty = isset($l['type']) ? $f($l['type']) : '';
        $func = $f($cl . $ty . $l['function']);
        $trace .= sprintf($main_fmt, $l['file'] ?? '', $l['line'] ?? '', $func);
        if (isset($l['args'])) foreach ($l['args'] as $i => $a) {
            $trace .= sprintf($arg_fmt, $i, $f($arg_str($a)));
        }
        $trace .= $separator;
    }
    echo $trace . $tail;

    if ($amp_conf['DIE_TLANIAPBX_VERBOSE']) {
        $trace = print_r($bt,true);
        if (isset($_SERVER['REQUEST_METHOD'])) {
            echo '<pre>' .$trace. '</pre>';
        } else {
            echo $trace;
        }
    }

    if (isset($_SERVER['REQUEST_METHOD'])) {
        echo $foot;
    }
    // ¡Ahora morir!
    exit(1);
}

//obtener el número de versión
function getversion($cached=true) {
    global $db;
    static $version;
    if (isset($version) && $version && $cached) {
        return $version;
    }
    $sql        = "SELECT value FROM admin WHERE variable = 'version'";
    $results    = $db->getRow($sql);
    if($db->IsError($results)) {
        die_tlaniapbx($sql."<br>\n".$results->getMessage());
    }
    return $results[0];
}

//obtener el número de versión
function get_framework_version($cached=true) {
    global $db;
    static $version;
    if (isset($version) && $version && $cached) {
        return $version;
    }
    $sql        = "SELECT version FROM modules WHERE modulename = 'framework' AND enabled = 1";
    $version    = $db->getOne($sql);
    if($db->IsError($version)) {
        die_tlaniapbx($sql."<br>\n".$version->getMessage());
    }
    return $version;
}

//decirle a la aplicación que necesitamos recargar asterisk
function needreload() {
    global $db;
    $sql    = "UPDATE admin SET value = 'true' WHERE variable = 'need_reload'";
    $result    = $db->query($sql);
    if($db->IsError($result)) {
        die_tlaniapbx($sql.$result->getMessage());
    }
}

function check_reload_needed() {
    global $db;
    global $amp_conf;
    $sql = "SELECT value FROM admin WHERE variable = 'need_reload'";
    $row = $db->getRow($sql);
    if($db->IsError($row)) {
        die_tlaniapbx($sql.$row->getMessage());
    }
    //comprobar desde el usuario amp si se nos permite ejecutar aplicar cambios
    if(!isset($_SESSION["AMP_user"]) || !is_object($_SESSION["AMP_user"]) || !(get_class($_SESSION["AMP_user"]) == 'ampuser') || !$_SESSION["AMP_user"]->checkSection(99)) {
        return false;
    }
    return ($row[0] == 'true' || $amp_conf['DEVELRELOAD']);
}

/** Registrar un mensaje de depuración en un archivo de depuración
 * @param string mensaje de depuración a imprimir
 * @param string obsoleto
 * @param string obsoleto
 */
function tlaniapbx_debug($string, $option='', $filename='') {
    dbug($string);
}

/**
 * Función de depuración de TlaniaPBX.
 * Esta función se puede llamar así:
 * dbug() - solo imprimirá una marca de tiempo en el archivo de log de depuración ($amp_conf['IPBXDBUGFILE'])
 * dbug('string') - igual que arriba + imprimirá la cadena
 * dbug('string',$array) - igual que arriba + hará print_r del array después del mensaje
 * dbug($array) - hará print_r del array sin mensaje (solo una marca de tiempo)
 * dbug('string',$array,1) - igual que arriba + hará var_dump del array
 * dbug($array,1) - hará var_dump del array sin mensaje (solo una marca de tiempo)
 *
 * @author Moshe Brevda mbrevda => gmail ~ com
 */
function dbug(){
    global $amp_conf;

    $opts = func_get_args();
    $disc = $msg = $dump = null;

    // Comprobar si está establecido para evitar errores de variable no definida si se usa en partes de
    // código que aún no tienen bootstrap. Por defecto, habilitarlo.
    //
    if (isset($amp_conf['IPBXDBUGDISABLE']) && $amp_conf['IPBXDBUGDISABLE']) {
        return;
    }

    $dump = 0;
    //ordenar argumentos
    switch (count($opts)) {
        case 1:
            $msg        = $opts[0];
            break;
        case 2:
            if ( is_array($opts[0]) || is_object($opts[0]) ) {
                $msg    = $opts[0];
                $dump    = $opts[1];
            } else {
                $disc    = $opts[0];
                $msg    = $opts[1];
            }
            break;
        case 3:
            $disc        = $opts[0];
            $msg        = $opts[1];
            $dump        = $opts[2];
            break;
    }

    if (isset($disc) && $disc) {
        $disc = ' \'' . $disc . '\':';
    } else {
        $disc = '';
    }

    $bt = debug_backtrace();
    $txt = date("Y-M-d H:i:s")
        . "\t" . $bt[0]['file'] . ':' . $bt[0]['line']
        . "\n\n"
        . $disc
        . "\n"; //agregar marca de tiempo + información del archivo
    dbug_write($txt, true);
    if ($dump==1) {//forzar la salida mediante var_dump
        ob_start();
        var_dump($msg);
        $msg=ob_get_contents();
        ob_end_clean();
        dbug_write($msg."\n\n\n");
    } elseif(is_array($msg) || is_object($msg)) {
        dbug_write(print_r($msg,true)."\n\n\n");
    } else {
        dbug_write($msg."\n\n\n");
    }
}

//http://php.net/manual/en/function.set-error-handler.php
function tlaniapbx_error_handler($errno, $errstr, $errfile, $errline,  $errcontext=array()) {
        global $amp_conf;

        // Respetar error_reporting(): en PHP 8 el operador @ ya no lo establece en 0,
        // lo enmascara, así que los mensajes silenciados con @ deben omitirse explícitamente.
        if (!(error_reporting() & $errno)) {
                return false;
        }

        $errortype = array (
                E_ERROR                                 => 'ERROR',
                E_WARNING                               => 'WARNING',
                E_PARSE                                 => 'PARSE_ERROR',
                E_NOTICE                                => 'NOTICE',
                E_CORE_ERROR                    => 'CORE_ERROR',
                E_CORE_WARNING                  => 'CORE_WARNING',
                E_COMPILE_ERROR                 => 'COMPILE_ERROR',
                E_COMPILE_WARNING               => 'COMPILE_WARNING',
                E_USER_ERROR                    => 'USER_ERROR',
                E_USER_WARNING                  => 'USER_WARNING',
                E_USER_NOTICE                   => 'USER_NOTICE',
                E_RECOVERABLE_ERROR     => 'CATCHABLE_FATAL_ERROR',
                E_DEPRECATED            => 'DEPRECATED',
                E_USER_DEPRECATED       => 'USER_DEPRECATED',
                );

        if (!isset($amp_conf['PHP_ERROR_HANDLER_OUTPUT'])) {
                $amp_conf['PHP_ERROR_HANDLER_OUTPUT'] = 'dbug';
        }

        $errormsg = isset($errortype[$errno])?$errortype[$errno]:'Undefined Error';

        switch($amp_conf['PHP_ERROR_HANDLER_OUTPUT']) {
                case 'tlaniapbxlog':
                        $txt = sprintf("%s] (%s:%s) - %s", $errormsg, $errfile, $errline, $errstr);
                        tlaniapbx_log(IPBX_LOG_PHP,$txt);
                        break;
                case 'off':
                        break;
                case 'dbug':
                        default:
                        $txt = date("Y-M-d H:i:s")
                                . "\t" . $errfile . ':' . $errline
                                . "\n"
                                . '[' . $errormsg . ']: '
                                . $errstr
                                . "\n\n";
                                dbug_write($txt, $check='');
                                break;
                        }
}


global $outn_function_buffer;
$outn_function_buffer='';
function out($text,$log=true) {
    global $outn_function_buffer;
    global $amp_conf;
    echo $text.EOL;
    // si no está establecido, podría estar en bootstrap, así que por defecto true
    if ($log && (!isset($amp_conf['LOG_OUT_MESSAGES']) || $amp_conf['LOG_OUT_MESSAGES'])) {
        $outn_function_buffer .= $text;
        tlaniapbx_log(IPBX_LOG_INFO,$outn_function_buffer);
        $outn_function_buffer = '';
     }
}

function outn($text,$log=true) {
    global $outn_function_buffer;
    global $amp_conf;
    echo $text;
    // si no está establecido, podría estar en bootstrap, así que por defecto true
    if ($log && (!isset($amp_conf['LOG_OUT_MESSAGES']) || $amp_conf['LOG_OUT_MESSAGES'])) {
        // No registrar, solo acumular hasta que el out() correspondiente vuelque el texto acumulado
        $outn_function_buffer .= $text;
    }
}

function error($text,$log=true) {
    echo "[ERROR] ".$text.EOL;
    if ($log) {
        tlaniapbx_log(IPBX_LOG_ERROR,$text);
    }
}

// TODO: se usa en retrieve_conf; revisar la base de código y eliminar
//       si corresponde, reemplazándolo con logging y die_tlaniapbx (que también debería registrar)
//
function fatal($text,$log=true) {
    echo "[FATAL] ".$text.EOL;
    if ($log) {
        tlaniapbx_log(IPBX_LOG_FATAL,$text);
    }
    exit(1);
}

// TODO: se usa en retrieve_conf; revisar la base de código y eliminar si corresponde
//
function debug($text,$log=true) {
    global $debug;

    if ($debug) echo "[DEBUG-preDB] ".$text.EOL;
    if ($log) {
        dbug($text);
    }
}

/** como file_get_contents, diseñado para funcionar solo con url; probará wget
 * si falla o si MODULEADMINWGET está en true. Si
 * detecta un fallo, establecerá MODULEADMINWGET en true para mejoras futuras.
 *
 * @param mixed url a obtener o array de varias urls a probar
 * @return mixed contenido de la primera url exitosa, false (booleano) si falló.
 */
function file_get_contents_url($file_url) {
    global $amp_conf;
    $contents = '';

    if (!is_array($file_url)) {
        $file_url = array($file_url);
    }

    foreach ($file_url as $fn) {
        if (!$amp_conf['MODULEADMINWGET']) {
            ini_set('user_agent','Wget/1.10.2 (Red Hat modified)');
            $contents = @ file_get_contents($fn);
        }
        if (empty($contents)) {
            $fn2 = str_replace('&','\\&',$fn);
            exec("wget --tries=1 --timeout=30 -O - $fn2 2>> /dev/null", $data_arr, $retcode);
            if ($retcode) {
                // si el servidor no está disponible por alguna razón, debe devolver distinto de cero
                // para que retornemos y no establezcamos la marca de abajo
                tlaniapbx_log(IPBX_LOG_ERROR,sprintf(__('Failed to get remote file, mirror site may be down: %s'),$fn));
                continue;

                // Llegamos aquí si el contenido estaba en blanco. Es posible que lo que obteníamos debiera estar en blanco,
                // así que solo establecemos automáticamente la variable WGET si recibimos algo, para no activarla falsamente. Si hay problemas
                // con filtros de contenido que esto está diseñado para sortear, eventualmente obtendremos un archivo no vacío que lo
                // activará, por ahora y en el futuro.
            } elseif (!empty($data_arr) && !$amp_conf['MODULEADMINWGET']) {
                $tlaniapbx_conf =& tlaniapbx_conf::create();
                $tlaniapbx_conf->set_conf_values(array('MODULEADMINWGET' => true),true);

                $nt =& notifications::create($db);
                $text = sprintf(__("Forced %s to true"),'MODULEADMINWGET');
                $extext = sprintf(__("The system detected a problem trying to access external server data and changed internal setting %s (Use wget For Module Admin) to true, see the tooltip in Advanced Settings for more details."),'MODULEADMINWGET');
                $nt->add_warning('tlaniapbx', 'MODULEADMINWGET', $text, $extext, '', false, true);
            }
            $contents = implode("\n",$data_arr);
            return $contents;
        } else {
            return $contents;
        }
        // llegamos aquí si todos los wget fallan
        return false;
    }
}

/**
 * function generate_module_repo_url. short crea un array
 * de URLs completas para obtener un archivo del repositorio; use
 * esta función para generar un array de URLs para todos los REPOs configurados
 * (MODULE_REPO, separados por comas). Sin repositorio configurado (el valor por
 * defecto en Tlania: los módulos se actualizan con apt) devuelve un array vacío.
 * Ya no se agregan parámetros de identificación (installid,
 * firstinstall, type, brandid, versiones, cantidad de usuarios); $add_options se
 * conserva solo por compatibilidad de la firma.
 * @author Philippe Lindheimer
 *
 * @pram string
 * @returns array
 */
function generate_module_repo_url($path, $add_options=false) {
    global $amp_conf;
    $urls = array();
    foreach (explode(',', (string)$amp_conf['MODULE_REPO']) as $repo) {
        $repo = trim($repo);
        if ($repo !== '') {
            $urls[] = $repo . $path;
        }
    }
    return $urls;
}

/**
 * function edit crontab.
 * short agrega/elimina cosas del crontab. long
 * Use esta función para agregar/eliminar datos del crontab de forma programática; siempre
 * se ejecutará como el usuario asterisk
 * @author Moshe Brevda mbrevda => gmail ~ com
 *
 * @pram string
 * @pram mixed
 * @returns bool
 */

function edit_crontab($remove = '', $add = array()) {
    global $amp_conf;
    $cron_out = array();
    $cron_add = array();  // se llena como array más abajo (false -> array está obsoleto en PHP 8.1+)

    //si se ejecuta como root (es decir, uid === 0), usar el crontab del usuario asterisk. Si se ejecuta como el usuario asterisk,
    //eso ocurrirá automáticamente. Si se ejecuta como cualquier otro usuario, esta entrada de cron irá al usuario actual y se
    //ejecutará como él
    $current_user = posix_getpwuid(posix_geteuid());
    if ($current_user['uid'] === 0) {
        $cron_user = '-u' . $amp_conf['AMPASTERISKWEBUSER'] . ' ';
    } else {
        $cron_user = '';
    }

    //obtener todos los crontabs
    $exec = '/usr/bin/crontab -l ' . $cron_user. ' 2>&1';
    exec($exec, $cron_out, $ret);

    // un crontab vacío está bien
    if(preg_match("/no crontab for/",implode(" ",$cron_out))) {
        $cron_out=array();
        $ret=0;
    }

    //asegurar que el comando se ejecutó correctamente antes de continuar
    if ($ret > 0) {
        return false;
    }

    //eliminar lo que haya que eliminar
    foreach ($cron_out as $my => $c) {
        //ignorar comentarios
        if (substr($c, 0, 1) == '#') {
            continue;
        }

        //eliminar líneas en blanco
        if (!$c) {
            unset($cron_out[$my]);
        }

        //eliminar $remove
        if ($remove) {
            if (strpos($c, $remove)) {
                unset($cron_out[$my]);
            }
        }
    }

    //si tenemos $add y es un array, analizarlo y completar las opciones faltantes; si
    //es una cadena, agregarla tal cual

    if($add) {
        if (is_array($add)) {
            if (isset($add['command'])) {
                //ver si tenemos un evento de una palabra como daily, weekly, anually, etc.
                if (isset($add['event'])) {
                    $cron_add['event'] = '@' . trim($add['event'], '@');
                } else {
                    $cron_add['minute']        = isset($add['minute']) && $add['minute'] !== ''
                                                ? $add['minute']
                                                : '*';
                    $cron_add['hour']        = isset($add['hour']) && $add['hour'] !== ''
                                                ? $add['hour']
                                                : '*';
                    $cron_add['dom']        = isset($add['dom']) && $add['dom'] !== ''
                                                ? $add['dom']
                                                : '*';
                    $cron_add['month']        = isset($add['month']) && $add['month']    !== ''
                                                ? $add['month']
                                                : '*';
                    $cron_add['dow']        = isset($add['dow']) && $add['dow'] !== ''
                                                ? $add['dow']
                                                : '*';
                }
                $cron_add['command']    = $add['command'];
                $cron_add = implode(' ', $cron_add);
            } else {
                //¿sin comando? ¡Sin cron!
                $cron_add = '';
            }
        } else {
            //¿sin array? Simplemente usar la cadena
            $cron_add = $add;
        }
    }

    //si tenemos algo que agregar
    if ($cron_add) {
        $cron_out[] = $cron_add;
    }

    //escribir el crontab
    $exec = '/bin/echo "' . implode("\n", $cron_out) . '" | /usr/bin/crontab ' . $cron_user . '-';
    //dbug('writing crontab', $exec);
    exec($exec, $out_arr, $ret);

    return ($ret > 0 ? false : true);
}

/**
 *
 * @author Moshe Brevda mbrevda => gmail ~ com
 */
function dbug_write($txt, $check = false){
    global $amp_conf;

    // dbug puede usarse antes del bootstrap y la inicialización, así que si no está definido,
    // se establece aquí con un valor por defecto.
    //
    if (!isset($amp_conf['IPBXDBUGFILE'])) {
        $amp_conf['IPBXDBUGFILE'] = '/var/log/asterisk/tlaniapbx_dbug';
    }

// Si no se comprueba, establecer el tamaño máximo justo por debajo de 2G, que es el límite de php antes de que se queje
    if($check) { $max_size = 52428800; } else { $max_size = 2000000000; }
    //opcionalmente asegurar que el archivo de dbug sea menor que $max_size
    $size = file_exists($amp_conf['IPBXDBUGFILE']) ? sprintf("%u", filesize($amp_conf['IPBXDBUGFILE'])) + strlen($txt) : 0;
    if (tlaniapbx_log_euid() === 0) {
        // root nunca abre el archivo (directorio propiedad de asterisk): lo agrega el
        // usuario de instalación, nada cuando se supera el límite
        if ($size <= $max_size) {
            tlaniapbx_log_append($amp_conf['IPBXDBUGFILE'], $txt);
        }
        return;
    }
    if ($size > $max_size) {
        file_put_contents($amp_conf['IPBXDBUGFILE'], $txt);
    } else {
        file_put_contents($amp_conf['IPBXDBUGFILE'], $txt, FILE_APPEND);
    }
}

/**
 * esta función puede imprimir un objeto json en un formato "bonito" (es decir, legible para humanos)
 * @author Moshe Brevda mbrevda => gmail ~ com
 *
 * @pram string - cadena json
 * @pram string - cadena a usar para la indentación
 *
 */
function json_print_pretty($json, $indent = "\t") {
    $f            = '';
    $len        = strlen($json);
    $depth        = 0;
    $newline    = false;

    for ($i = 0; $i < $len; ++$i) {
        if ($newline) {
            $f .= "\n";
            $f .= str_repeat($indent, $depth);
            $newline = false;
        }

        $c = $json[$i];
        if ($c == '{' || $c == '[') {
            $f .= $c;
            $depth++;
            $newline = true;
        } else if ($c == '}' || $c == ']') {
            $depth--;
            $f .= "\n";
            $f .= str_repeat($indent, $depth);
            $f .= $c;
        } else if ($c == '"') {
            $s = $i;
            do {
                $c = $json[++$i];
                if ($c == '\\') {
                    $i += 2;
                    $c = $json[$i];
                }
            } while ($c != '"');
            $f .= substr($json, $s, $i-$s+1);
        } else if ($c == ':') {
            $f .= ': ';
        } else if ($c == ',') {
            $f .= ',';
            $newline = true;
        } else {
            $f .= $c;
        }
    }
    return $f;
}

/**
 *
 * @author Moshe Brevda mbrevda => gmail ~ com
 */
function astdb_get($exclude = array()) {
    global $astman;
    $db            = $astman->database_show();
    $astdb        = array();

    foreach ($db as $k => $v) {
        if (!in_array($k, $exclude)) {
            $key = explode('/', trim($k, '/'), 2);
            //dbug($k, $key[1]);
            $astdb[$key[0]][$key[1]] = $v;
        }
    }

    return $astdb;
}

/**
 *
 * @author Moshe Brevda mbrevda => gmail ~ com
 */
function astdb_put($astdb, $exclude = array()) {
    global $astman;
    $db    = $astman->database_show();

    foreach ($astdb as $family => $key) {

        if ($family && !in_array($family, $exclude)) {
            $astman->database_deltree($family);
        }

        foreach($key as $k => $v) {
            //if ($k == 'Array' && $v == '<bad value>') continue;
            $astman->database_put($family, $k, $v);
        }

    }
    return true;
}

/**
 * function scandirr. escanea
 * un directorio igual que scandir(), solo que de forma
 * recursiva; devuelve un array jerárquico que representa la estructura de directorios
 *
 * @pram string - directorio a escanear
 * @pram string - devolver rutas absolutas
 * @returns array
 *
 * @author Moshe Brevda mbrevda => gmail ~ com
 */
function scandirr($dir, $absolute = false) {
    $list = array();
    if ($absolute) {
        global $list;
    }


    //obtener el contenido del directorio
    foreach (scandir($dir) as $d) {

        //ignorar cualquiera de los archivos del array
        if (in_array($d, array('.', '..'))) {
            continue;
        }

        //si el archivo actual ($d) es un directorio, llamar a scandirr
        if (is_dir($dir . '/' . $d)) {
            if ($absolute) {
                scandirr($dir . '/' . $d, $absolute);
            } else {
                $list[$d] = scandirr($dir . '/' . $d, $absolute);
            }


            //de lo contrario, agregar el archivo a la lista
        } elseif (is_file($dir . '/' . $d) || is_link($dir . '/' . $d)) {
            if ($absolute) {
                $list[] = $dir . '/' . $d;
            } else {
                $list[] = $d;
            }

        }
    }

    return $list;
}

/**
 * Imprime un array como un "árbol" de datos
 */
function dbug_printtree($dir, $indent = "\t") {
    static $t = 0;
    $foo = '';
    foreach ($dir as $key => $val) {
        //si este elemento es un array, probablemente es un directorio
        if (is_array($val)) {
            for ($i = 0; $i < $t; $i++) {
                $foo .= $indent;
            }
            //devolver el nombre del directorio
            $foo .= '[' . $key . ']' . "\n";
            ++$t;
            dbug_printtree($val, $indent);
            --$t;
        } else {
            for ($i = 0; $i < $t; $i++) {
                $foo .= $indent;
            }
            //devolver el nombre del archivo
            $foo .= $val . "\n";
        }
    }
}

/**
 * devuelve la ruta absoluta de una aplicación del sistema
 *
 * @author Moshe Brevda mbrevda => gmail ~ com
 * @pram string
 * @retruns string
 */
function ipbx_which($app) {
    // no sé si siempre tendremos una clase abierta y ni siquiera estoy seguro de si
    // $amp_conf estará establecido, así que por seguridad se trata todo aquí.
    //
    $tlaniapbx_conf =& tlaniapbx_conf::create();
     $which = $tlaniapbx_conf->get_conf_setting('WHICH_' . $app);

    //si tenemos la ubicación en caché, devolverla
    if ($which) {
        return $which;

        //de lo contrario, buscarla
    } else {
        //lista de posibles lugares donde encontrar which

        $which = array(
                'which',
                '/usr/bin/which' //centos/mac osx
        );

        $path = array();
        foreach ($which as $w) {
            $path = array();
            exec($w . ' ' . escapeshellarg($app) . ' 2>/dev/null', $path, $ret);

            //salir si hay un resultado positivo
            if ($ret === 0) {
                break;
            }
        }

        if(!empty($path[0])) {
            //si tenemos una ruta, agregarla a los ajustes de tlaniapbx
            $set = array(
                    'value'            => $path[0],
                    'defaultval'    => $path[0],
                    'readonly'        => 1,
                    'hidden'        => 0,
                    'level'            => 2,
                    'module'        => '',
                    'category'        => 'System Apps',
                    'emptyok'        => 1,
                    'name'            => 'Path for ' . $app,
                    'description'    => 'The path to ' . $app
                                    . ' as auto-determined by the system.'
                                    . ' Overwrite as necessary.',
                    'type'            => CONF_TYPE_TEXT
            );
            $tlaniapbx_conf->define_conf_setting('WHICH_' . $app, $set);
            $tlaniapbx_conf->commit_conf_settings();

            //devolver la ruta
            return $path[0];
        } else {
            return false;
        }
    }
}


/**
 * http://php.net/manual/en/function.getopt.php polyfill temporal para el funcionamiento
 * correcto de getopt(); volverá a la
 * función nativa si php >= 5.3.0
 *
 *
 * ===============================================================
 * NO SE DEBE CONFIAR EN ESTA FUNCIÓN, YA QUE SE ELIMINARÁ
 * CUANDO EL PROYECTO REQUIERA PHP 5.3.0. Si
 * es necesario, llamar así:
 * $getopts = (function_exists('_getopt') ? '_' : '') . 'getopt';
 * $vars = $getopts($short = '', $long = array('id::'));
 * ===============================================================
 *
 *
 * http://www.ntu.beautifulworldco.com/weblog/?p=526
 */
function _getopt() {
    if (func_num_args() == 1) {
        $flag = $flag_array = $GLOBALS['argv'];
        $short_option        = func_get_arg(0);
        $long_option        = array();
    } elseif (func_num_args() == 2) {
        if (is_array(func_get_arg(1))) {
            $flag = $GLOBALS['argv'];
            $short_option    = func_get_arg(0);
            $long_option    = func_get_arg(1);
        } else {
            $flag            = func_get_arg(0);
            $short_option    = func_get_arg(1);
            $long_option    = array ();
        }
    } else if ( func_num_args() == 3 ) {
        $flag                = func_get_arg(0);
        $short_option        = func_get_arg(1);
        $long_option        = func_get_arg(2);
    } else {
        exit ( "wrong options\n" );
    }
    if (PHP_VERSION_ID >= 50300) {
        return getopt($short_option, $long_option);
    }
    $short_option            = trim ( $short_option );
    $short_no_value            = array();
    $short_required_value    = array();
    $short_optional_value    = array();
    $long_no_value            = array();
    $long_required_value    = array();
    $long_optional_value    = array();
    $options                = array();

    for ($i = 0; $i < strlen ($short_option);) {
        if ($short_option[$i] != ":") {
            if ($i == strlen ($short_option) - 1) {
                $short_no_value[] = $short_option[$i];
                break;
            } else if ($short_option[$i+1] != ":") {
                $short_no_value[] = $short_option[$i];
                $i++;
                continue;
            } elseif ($short_option[$i+1] == ":" && $short_option[$i+2] != ":") {
                $short_required_value[] = $short_option[$i];
                $i += 2;
                continue;
                } elseif ($short_option[$i+1] == ":" && $short_option[$i+2] == ":") {
                $short_optional_value[] = $short_option[$i];
                $i += 3;
                continue;
            }
        } else {
            continue;
        }
    }

    foreach ($long_option as $a) {
        if ( substr( $a, -2 ) == "::" ) {
            $long_optional_value[] = substr($a, 0, -2);
            continue;
        } elseif (substr( $a, -1 ) == ":") {
            $long_required_value[] = substr($a, 0, -1 );
            continue;
        } else {
            $long_no_value[] = $a;
            continue;
        }
    }

    if (is_array ($flag)) {
        $flag_array = $flag;
    } else {
        $flag = "- $flag";
        $flag_array = split_para($flag);
    }

    for ($i = 0; $i < count($flag_array);) {

        if ($i >= count ($flag_array) )
            break;

        if (!$flag_array[$i] || $flag_array[$i] == "-") {
            $i++;
            continue;
        }

        if ($flag_array[$i][0] != "-") {
            $i++;
            continue;
        }

        if (substr( $flag_array[$i], 0, 2 ) == "--") {
            if (strpos($flag_array[$i], '=') != false) {
                list($key, $value) = explode('=', substr($flag_array[$i], 2), 2);
                if (in_array($key, $long_required_value) || in_array($key, $long_optional_value)) {
                    $options[$key][] = $value;
                }
                $i++;
                continue;
            }
            if (strpos($flag_array[$i], '=') == false) {
                $key = substr( $flag_array[$i], 2 );
                if ( in_array( substr( $flag_array[$i], 2 ), $long_required_value ) ) {
                    $options[$key][] = $flag_array[$i+1];
                    $i += 2;
                    continue;
                } elseif (in_array(substr($flag_array[$i], 2), $long_optional_value)) {
                    if ($flag_array[$i+1] != "" && $flag_array[$i+1][0] != "-") {
                        $options[$key][] = $flag_array[$i+1];
                        $i += 2;
                    } else {
                        $options[$key][] = FALSE;
                        $i ++;
                    }
                    continue;
                } else if (in_array(substr( $flag_array[$i], 2 ), $long_no_value ) ) {
                    $options[$key][] = FALSE;
                    $i++;
                    continue;
                } else {
                    $i++;
                    continue;
                }
            }
        } else if ( $flag_array[$i][0] == "-" && $flag_array[$i][1] != "-" ) {
            for ( $j=1; $j < strlen($flag_array[$i]); $j++ ) {
                if ( in_array( $flag_array[$i][$j], $short_required_value ) || in_array( $flag_array[$i][$j], $short_optional_value )) {

                    if ( $j == strlen($flag_array[$i]) - 1  ) {
                        if ( in_array( $flag_array[$i][$j], $short_required_value ) ) {
                            $options[$flag_array[$i][$j]][] = $flag_array[$i+1];
                            $i += 2;
                        } else if (in_array($flag_array[$i][$j], $short_optional_value ) && $flag_array[$i+1] != "" && $flag_array[$i+1][0] != "-" ) {
                            $options[$flag_array[$i][$j]][] = $flag_array[$i+1];
                            $i += 2;
                        } else {
                            $options[$flag_array[$i][$j]][] = FALSE;
                            $i ++;
                        }
                        $plus_i = 0;
                        break;
                    } else {
                        $options[$flag_array[$i][$j]][] = substr ( $flag_array[$i], $j + 1 );
                            $i ++;
                        $plus_i = 0;
                        break;
                    }
                } else if(in_array($flag_array[$i][$j], $short_no_value)) {
                    $options[$flag_array[$i][$j]][] = FALSE;
                    $plus_i = 1;
                    continue;
                }
            }
            $i += $plus_i;
            continue;
        }
        $i++;
        continue;
    }

    foreach ($options as $key => $value) {
        if (count ( $value ) == 1) {
            $options[ $key ] = $value[0];
        }
    }

    return $options;

}

/**
 * devuelve una representación en cadena, redondeada, de un tamaño en bytes
 *
 * @author http://us2.php.net/manual/en/function.memory-get-usage.php#96280
 * @pram int
 * @retruns string
 */
function bytes2string($size){
    $unit = array('b', 'kb', 'mb', 'gb', 'tb', 'pb');
    return round($size / pow(1024, ($i = floor(log($size, 1024))))) . ' ' . $unit[$i];
 }

/**
 * devuelve la ruta absoluta de una aplicación del sistema
 *
 * @author Moshe Brevda mbrevda => gmail ~ com
 * @pram string
 * @pram string, optional
 * @returns string
 */
function string2bytes($str, $type = ''){
    if (!$type) {
        $str    = explode(' ', $str);
        $type    = strtolower($str[1]);
        $str    = $str[0];
    }

    $units    = array(
                    'b'        => 1,
                    'kb'    => 1024,
                    'mb'    => 1024 * 1024,
                    'gb'    => 1024 * 1024 * 1024,
                    'tb'    => 1024 * 1024 * 1024 * 1024,
                    'pb'    => 1024 * 1024 * 1024 * 1024 * 1024
            );

    return isset($str, $units[$type])
            ? round($str * $units[$type])
            : false;
 }

/**
 * descarga un archivo al navegador (es decir, envía el archivo al navegador)
 *
 * @author Moshe Brevda mbrevda => gmail ~ com
 * @pram string - ruta absoluta al archivo
 * @pram string, opcional - nombre del archivo tal como se descargará
 * @pram string, opcional - tipo mime del contenido
 * @pram bool, opcional - true forzará la descarga del archivo.
 *                        False permite que el navegador intente mostrarlo. ¡El tipo
 *                         mime correcto ($type) es necesario para una interpretación correcta del navegador!
 *
 */
function download_file($file, $name = '', $type = '', $force_download = false) {
    if (file_exists($file)) {
        //establecer el nombre de archivo al nombre de archivo actual si no se especifica ninguno
        $name = $name ? $name : basename($file);

        //sanear el nombre de archivo
        $name = preg_replace('/[^A-Za-z0-9_\.-]/', '', $name);

        //intentar establecer el tipo mime del archivo si aún no está establecido
        if (!$type) {
            if (class_exists('finfo')) {
                $finfo = new finfo(FILEINFO_MIME);
                $type = $finfo->file($file);
            } else {
                exec(ipbx_which('file') . ' -ib ' . $file, $res);
                $type = $res[0];
            }
        }

        //salvaguarda para resultados false o en blanco
        $type = $type ? $type : 'application/octet-stream';

        $disposition = $force_download ? 'attachment' : 'inline';

        //enviar encabezados
        header('Content-Description: File Transfer');
        header('Content-Type: ' . $type);
        header('Content-Disposition: ' . $disposition . '; filename=' . $name);
        header('Content-Transfer-Encoding: binary');
        header('Expires: 0');
        header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
        header('Pragma: public');
        header('Content-Length: ' . filesize($file));

        //limpiar todos los búferes
        while (ob_get_level()) {
            ob_end_clean();
        }
        flush();

        //¡enviar el archivo!
        readfile($file);

        //retornar de inmediato
        exit;
    } else {
        return false;
    }
}

/**
 * Actualizar las credenciales AMI en manager.conf
 *
 * @author Philippe Lindheimer
 * @pram mixed $user false significa no cambiar
 * @pram mixed $pass contraseña; false significa no cambiar
 * @pram mixed $writetimeout false significa no cambiar
 * @returns boolean
 *
 * permite a TlaniaPBX actualizar las credenciales del manager, usadas principalmente por Advanced Settings y Backup and Restore.
 */
/**
 * Reescribir manager.conf línea por línea con $edit (un callable que devuelve la línea nueva), conservando una
 * copia .bak como hacía `sed -i.bak`. El valor nuevo nunca pasa por un shell. Devuelve 0
 * si tiene éxito y 1 si falla (como el estado de salida de un comando) y
 * agrega los detalles del fallo a $output.
 */
function ipbx_manager_conf_edit($conf_file, $value, $edit, &$output) {
    // Un salto de línea partiría la configuración; ';' inicia un comentario de
    // Asterisk y truncaría el valor silenciosamente.
    if (preg_match('/[\r\n;]/', (string)$value)) {
        $output[] = 'value contains a line break or a semicolon';
        return 1;
    }
    $lines = @file($conf_file);
    if ($lines === false) {
        $output[] = "cannot read $conf_file";
        return 1;
    }
    if (!@copy($conf_file, $conf_file . '.bak')) {
        $output[] = "cannot write $conf_file.bak";
        return 1;
    }
    $new = '';
    foreach ($lines as $line) {
        $eol = '';
        if (preg_match('/(\r?\n)$/', $line, $m)) {
            $eol = $m[1];
            $line = substr($line, 0, -strlen($eol));
        }
        $new .= $edit($line) . $eol;
    }
    if (@file_put_contents($conf_file, $new) === false) {
        $output[] = "cannot write $conf_file";
        return 1;
    }
    return 0;
}

/**
 * Una línea de log "AMI failure details:" para ipbx_ami_update(). El detalle se
 * agrega a la etiqueta traducida (cuyo msgid no tiene marcador) con cualquier
 * valor secreto/contraseña y la propia contraseña de AMI enmascarados.
 *
 * @param string $line detalle producido por ipbx_manager_conf_edit()
 * @return string
 */
function ipbx_ami_failure_detail($line) {
    global $amp_conf;
    $line = preg_replace('/\b(secret|password|passwd|pass)(\s*[=:]\s*)\S.*$/i', '$1$2********', (string)$line);
    $pass = isset($amp_conf['AMPMGRPASS']) ? (string)$amp_conf['AMPMGRPASS'] : '';
    if (strlen($pass) >= 4) {
        $line = str_replace($pass, '********', $line);
    } elseif ($pass !== '') {
        // una contraseña muy corta coincidiría dentro de palabras no relacionadas: enmascararla
        // solo como token completo (entre espacios, comillas, '=' o ':')
        $line = preg_replace('/(?<=^|[\s=:"\'])'.preg_quote($pass, '/').'(?=$|[\s"\',;.])/', '********', $line);
    }
    return __("AMI failure details:") . ' ' . $line;
}

function ipbx_ami_update($user=false, $pass=false, $writetimeout = false) {
    global $amp_conf, $astman, $db;
    $conf_file = $amp_conf['ASTETCDIR'] . '/manager.conf';
    $ret = $ret2 = $ret3 = 0;
    $output = array();

    if ($user !== false && $user != '') {
        // Renombrar cada sección excepto [general] al nuevo usuario (lo que hacía el antiguo sed),
        // sin pasar el valor por un shell.
        $new_user = $amp_conf['AMPMGRUSER'];
        $ret = ipbx_manager_conf_edit($conf_file, $new_user, function ($line) use ($new_user) {
            if (preg_match('/^\s*secret\s*=/', $line)) {
                return $line; // un secret puede contener [..]; solo se renombran los encabezados de sección
            }
            if (preg_match('/\s*\[general\].*$/', $line)) {
                return preg_replace('/\s*\[general\].*$/', '[general]', $line);
            }
            return preg_replace_callback('/\[.*\]/', function () use ($new_user) { return '[' . $new_user . ']'; }, $line, 1);
        }, $output);
        if ($ret) {
            dbug($output);
            dbug($ret);
            tlaniapbx_log(IPBX_LOG_ERROR,sprintf(__("Failed changing AMI user to [%s], internal failure details follow:"),$amp_conf['AMPMGRUSER']));
            foreach ($output as $line) {
                tlaniapbx_log(IPBX_LOG_ERROR,ipbx_ami_failure_detail($line));
            }
        }
    }

    if ($pass !== false && $pass != '') {
        unset($output);
        $new_pass = $amp_conf['AMPMGRPASS'];
        $ret2 = ipbx_manager_conf_edit($conf_file, $new_pass, function ($line) use ($new_pass) {
            return preg_replace_callback('/secret\s*=.*$/', function () use ($new_pass) { return 'secret = ' . $new_pass; }, $line, 1);
        }, $output);
        if ($ret2) {
            dbug($output);
            dbug($ret2);
            tlaniapbx_log(IPBX_LOG_ERROR,__("Failed changing AMI password, internal failure details follow:"));
            foreach ($output as $line) {
                tlaniapbx_log(IPBX_LOG_ERROR,ipbx_ami_failure_detail($line));
            }
        }

        if(!is_array($db->tableInfo('tlaniapbx_settings'))) {
            // Cambiamos la contraseña, actualicemos la notificación
            //
            require_once $amp_conf['AMPWEBROOT'] . '/admin/libraries/notifications.class.php';
            $nt = notifications::create($db);
            $tlaniapbx_conf =& tlaniapbx_conf::create();
            if ($amp_conf['AMPMGRPASS'] == $tlaniapbx_conf->get_conf_default_setting('AMPMGRPASS')) {
                if (!$nt->exists('core', 'AMPMGRPASS')) {
                    $nt->add_warning('core', 'AMPMGRPASS', __("Default Asterisk Manager Password Used"), __("You are using the default Asterisk Manager password that is widely known, you should set a secure password"));
                }
            } else {
                $nt->delete('core', 'AMPMGRPASS');
            }
        }
    }

    //intentar establecer writetimeout
    unset($output);
    if ($writetimeout) {
        $new_wt = (string)(int)$amp_conf['ASTMGRWRITETIMEOUT'];
        $ret3 = ipbx_manager_conf_edit($conf_file, $new_wt, function ($line) use ($new_wt) {
            return preg_replace_callback('/writetimeout\s*=.*$/', function () use ($new_wt) { return 'writetimeout = ' . $new_wt; }, $line, 1);
        }, $output);
        if ($ret3) {
            dbug($output);
            dbug($ret3);
            tlaniapbx_log(IPBX_LOG_ERROR,sprintf(__("Failed changing AMI writetimout to [%s], internal failure details follow:"),$amp_conf['ASTMGRWRITETIMEOUT']));
            foreach ($output as $line) {
                tlaniapbx_log(IPBX_LOG_ERROR,ipbx_ami_failure_detail($line));
            }
        }
    }
    if ($ret || $ret2 || $ret3) {
        dbug("aborting early because previous errors");
        return false;
    }
    if (!empty($astman)) {
        $ast_ret = $astman->Command('module reload manager');
    } else {
        unset($output);
        dbug("no astman connection so trying to force through linux command line");
        exec(ipbx_which('asterisk') . " -rx 'module reload manager'", $output, $ret2);
        if ($ret2) {
            dbug($output);
            dbug($ret2);
            tlaniapbx_log(IPBX_LOG_ERROR,__("Failed to reload AMI, manual reload will be necessary, try: [asterisk -rx 'module reload manager']"));
        }
    }
    return true;
}

/**
 * Saneador del Callerid saliente
 * @author mbrevda@gmail.com
 * @param string
 * @return string
 *
 * Bell Canada BID-0011, Enhanced Call Management Service, mayo de
 * 1992, 5.2.7: "The field can contain any displayable
 * ASCII character" http://www.bell.cdn-telco.com/bid/bid-0011.pdf, que hace referencia
 * a Bellcore TR-TSY-000031, que no pude encontrar -MB
 *
 * Nota: en lugar de usar esto por todas partes, tendría mucho más
 * sentido hacer la sanitización una sola vez en el dialplan justo
 * antes de enviar una llamada por un trunk. Sin embargo, no parece
 * haber una forma sencilla de hacerlo en asterisk.
 *
 */
function sanitize_outbound_callerid($cid) {
    return preg_replace('/[^[:print:]]/', '', $cid);
}

/**
 * Eliminar un directorio de forma recursiva
 * @param string - nombre del directorio
 *
 * @return bool
 */
function rrmdir($dir) {
    foreach(glob($dir . '/*') as $file) {
        if(is_dir($file))
            rrmdir($file);
        else
            unlink($file);
    }
    rmdir($dir);

    return !is_dir($dir);
}

/**
 * Ejecutar los hooks de bootstrap proporcionados por module.xml
 *
 * Actualmente se admite enganchar en dos puntos: antes de cargar los módulos y después de
 * cargarlos. Antes de cargar CUALQUIER módulo, incluiremos todos los hooks
 * "all_mods". Antes de cargar un módulo individual, cargaremos su hook específico
 *
 * @param string - tipo de hook
 * @param string - nombre del módulo
 *
 */
function bootstrap_include_hooks($hook_type, $module) {
    global $amp_conf;
    //analizar y cargar toda la información de hooks en cada llamada (como siempre se comportó: el
    //la antigua variable static se declaraba dentro de una prueba !isset() que siempre era true);
    //sin caché, para que se vean los módulos instalados antes en el mismo proceso
    $hooks = _bootstrap_parse_hooks();

    if (isset($hooks[$hook_type][$module])) {
        foreach ($hooks[$hook_type][$module] as $hook) {
            if (file_exists($hook)) {
                require_once($hook);
            } elseif(file_exists($amp_conf['AMPWEBROOT'] . '/admin/' . $hook)) {
                require_once($amp_conf['AMPWEBROOT'] . '/admin/' . $hook);
            }

        }
    }

    return true;
}

/**
 * Función auxiliar para cargar hooks para bootstrap_include_hooks()
 */
function _bootstrap_parse_hooks() {
    $hooks        = array();

    $modules    = module_getinfo(false, MODULE_STATUS_ENABLED);
    foreach ($modules as $mymod => $mod) {
        if (isset($mod['bootstrap_hooks'])) {
            foreach ($mod['bootstrap_hooks'] as $type => $type_mods) {
                switch ($type) {
                    case 'pre_module_load':
                    case 'post_module_load':
                        //primero obtener all_mods
                        if (isset($type_mods['all_mods'])) {

                            $hooks[$type]['all_mods'] = isset($hooks[$type]['all_mods'])
                                                        ? array_merge($hooks[$type]['all_mods'],
                                                         (array)$type_mods['all_mods'])
                                                        : (array)$type_mods['all_mods'];
                            unset($type_mods['all_mods']);
                        }
                        if (!isset($type_mods)) {
                            break;//salir si no hay más hooks que incluir
                        }
                        //ahora cargar todos los módulos restantes
                        foreach ($type_mods as $type_mod) {
                            $hooks[$type][$mymod] = isset($hooks[$type][$mymod])
                                                    ? array_merge($hooks[$type][$mymod],
                                                    (array)$type_mod)
                                                    : (array)$type_mod;
                        }
                        break;
                    default:
                        break;
                }
            }
        }
    }
    return $hooks;
}

/**
 * hacer sustitución de variables
 * @param string - cadena en la que comprobar reemplazos
 * @param string - delimitador de opción, por defecto $
 * @returns string - la nueva cadena, con los reemplazos, si los hay
 * @auther Moshe Brevda mbrevda => gmail ! com
 */
function varsub($string, $del = '$') {
    global $amp_conf;
    /*
     * substitution string can look like: $delSTRING$del
     */
    $regex = '/'
        . preg_quote($del)
        . '([a-zA-Z0-9_-]*)'
        . preg_quote($del)
        .  '/';

    //si hay coincidencias
    if (preg_match_all($regex, $string, $matches)) {
        $vars = $matches[1];
        $find = $matches[0];
        //iterar sobre ellas
        foreach ($vars as $count => $var) {
            if (isset($amp_conf[$var])) {
                $once = 1;
                //y reemplazarlas, una a la vez
                $string = str_replace($find[$count],
                    $amp_conf[$var],
                    $string,
                    $once);
            }
        }
    }

    return $string;
}

/**
 * Función empty de TlaniaPBX que comprueba si el valor es numérico para determinar
 *      con qué profundidad hay que comprobarlo. Surgió por la necesidad de
 *      permitir extensiones que sean 0
 * @author Bryan Walters
 * @param string
 * @return boolean
 */
function empty_tlaniapbx($var) {
        if (!is_numeric($var)) {
                return empty($var);
        } else if (!isset($var) || $var === false) {
                return true;
        }
        return false;
}
/**
 * Devuelve la dirección IP del cliente/petición
 */
function whatsMyIP() {
    foreach ( array( 'HTTP_CLIENT_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_FORWARDED', 'HTTP_X_CLUSTER_CLIENT_IP', 'HTTP_FORWARDED_FOR', 'HTTP_FORWARDED', 'REMOTE_ADDR') as $key) {
        if (array_key_exists($key, $_SERVER) === true) {
            foreach (array_map('trim', explode(',', $_SERVER[$key])) as $ip) {
                if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_RES_RANGE) !== false) {
                    return $ip;
                }
            }
        }
    }
}
