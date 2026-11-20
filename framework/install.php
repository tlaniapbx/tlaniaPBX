<?php
if (!defined('ISSABELPBX_IS_AUTH')) { die('No direct script access allowed'); }

// FUNCIONES AUXILIARES:

function framework_print_errors($src, $dst, $errors) {
    out("error copying files:");
    out(sprintf(_("'cp -rf' from src: '%s' to dst: '%s'...details follow"), $src, $dst));
    issabelpbx_log(IPBX_LOG_ERROR, sprintf(_("framework couldn't copy file to %s"),$dst));
    foreach ($errors as $error) {
        out("$error");
        issabelpbx_log(IPBX_LOG_ERROR, _("cp error output: $error"));
    }
}

global $amp_conf;
global $asterisk_conf;

// php por defecto comprobará la ruta local, ¿o deberíamos agregarla?
include "libissabelpbx.install.php";

$debug = false;
$dryrun = false;

/** version_compare que funciona con los números de versión de
 *  IssabelPBX; incluido aquí porque hay algunas versiones antiguas de functions.inc.php que no lo
 *  incluyen, ya que se agregó durante 2.3.0beta1
 */
if (!function_exists('version_compare_issabel')) {
    function version_compare_issabel($version1, $version2, $op = null) {
        $version1 = str_replace("rc","RC", strtolower($version1));
        $version2 = str_replace("rc","RC", strtolower($version2));
        if (!is_null($op)) {
            return version_compare($version1, $version2, $op);
        } else {
            return version_compare($version1, $version2);
        }
    }
}

/*
 * Script de instalación del framework
 */

    $base_source = dirname(__FILE__) . "/amp_conf";
    $htdocs_source = $base_source . "/htdocs/*";
    $bin_source = $base_source . "/bin/*";
    $agibin_source = $base_source . "/agi-bin/*";

    if (!file_exists(dirname($htdocs_source)."/admin/config.php")) {
    out(sprintf(_("No directory %s, install script not needed"),dirname($htdocs_source)));
    return true;
  }

    // Estos son requeridos por la biblioteca libissabelpbx.install.php para las rutinas de actualización
    //
    define("UPGRADE_DIR", dirname(__FILE__)."/upgrades/");
    define("MODULE_DIR",  $amp_conf['AMPWEBROOT'].'/modules/');

    $htdocs_dest = $amp_conf['AMPWEBROOT'];
    $bin_dest    = isset($amp_conf['AMPBIN']) ? $amp_conf['AMPBIN'] : '/var/lib/asterisk/bin';
    $agibin_dest = isset($asterisk_conf['astagidir']) ? $asterisk_conf['astagidir']:'/var/lib/asterisk/agi-bin';

    $msg = _("installing files to %s..");

    $out = array();
    outn(sprintf($msg, $htdocs_dest));
    exec("cp -rf $htdocs_source $htdocs_dest 2>&1",$out,$ret);
    if ($ret != 0) {
        framework_print_errors($htdocs_source, $htdocs_dest, $out);
        out(_("done, see errors below"));
    } else {
        out(_("done"));
    }


    unset($out);
    outn(sprintf($msg, $bin_dest));
    exec("cp -rf $bin_source $bin_dest 2>&1",$out,$ret);
    if ($ret != 0) {
        framework_print_errors($bin_source, $bin_dest, $out);
        out(_("done, see errors below"));
    } else {
        out(_("done"));
    }

    unset($out);
    outn(sprintf($msg, $agibin_dest));
    exec("cp -rf $agibin_source $agibin_dest 2>&1",$out,$ret);
    if ($ret != 0) {
        framework_print_errors($agibin_source, $agibin_dest, $out);
        out(_("done, see errors below"));
    } else {
        out(_("done"));
    }

  /*TODO: (Requisito para #4733)
   *
   * 1. Actualizar publish.pl para obtener una copia de amportal y ponerla en algún lugar.
   * 2. Si tenemos acceso para hacer un md5sum de AMPSBIN/amportal, hacerlo y
   *    compararlo con la copia local.
   * 3. Si el md5sum es diferente o no pudimos comprobarlo, poner amportal en AMPBIN
   * 4. Si decidimos que necesitan uno nuevo, escribir un mensaje indicando que
   *    deben ejecutar amportal para actualizarlo.
   */

    if (function_exists('upgrade_all')) {
        upgrade_all(getversion());
    // Ejecutamos esto cada vez para poder agregar ajustes si hace falta
    // sin requerir un aumento de versión mayor
    //
    issabelpbx_settings_init(true);
    } else {
        out("[ERROR] Function: 'upgrade_all' not present, libissabelpbx.install.php seems not to be installed");
    }

    // Ahora eliminamos los archivos; esto asegura que si alguien tenía un sistema desprotegido donde no habilitó los archivos
    // .htaccess o permitió de otro modo el acceso directo, estos archivos no estén por ahí causando posibles problemas
    //
    out(_("framework file install done, removing packages from module"));

    $rem_files[] = $base_source;
    $rem_files[] = dirname(__FILE__) . "/upgrades";
    $rem_files[] = dirname(__FILE__) . "/libissabelpbx.install.php";
     
    foreach ($rem_files as $target) {
        unset($out);
        exec("rm -rf $target 2>&1",$out,$ret);
        if ($ret != 0) {
            out(sprintf(_("an error occured removing the packaged file/directory: %s"), $target));
        } else {
            out(sprintf(_("file/directory: %s removed successfully"), $target));
        }
    }

    //Esto parece una condición de carrera muy rara porque antes ya llamamos a la función out. Pero
    //divago, simplemente volver a incluir el archivo
    if (!$amp_conf['DISABLE_CSS_AUTOGEN'] && !function_exists('compress_framework_css')) {
        if(!class_exists('compress')) {
            require_once($dirname . '/libraries/compress.class.php');
        }
        compress::web_files();
    }

    if (!$amp_conf['DISABLE_CSS_AUTOGEN'] && function_exists('compress_framework_css')) {
        compress_framework_css(); 
    }
