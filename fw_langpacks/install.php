<?php
/*
 * Tlania PBX
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Modified by Tlania: product name changed to Tlania; comments translated to Spanish; security and SQL fixes.
 * Modifications Copyright (c) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: Copyright 2013 Schmooze Com Inc.
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
if (!defined('TLANIAPBX_IS_AUTH')) { die('No direct script access allowed'); }
//	License for all code of this IssabelPBX module can be found in the license file inside the module directory
//	Copyright 2013 Schmooze Com Inc.
//
// FUNCIONES AUXILIARES:

function fw_langpacks_print_errors($src, $dst, $errors) {
	out("error copying files:");
	out(sprintf(__("'cp -ru' from src: '%s' to dst: '%s'...details follow"), $src, $dst));
	tlaniapbx_log(IPBX_LOG_ERROR, sprintf(__("fw_langpacks couldn't copy file to %s"),$dst));
	foreach ($errors as $error) {
		out("$error");
		tlaniapbx_log(IPBX_LOG_ERROR, sprintf(__("cp error output: %s"), $error));
	}
}
global $amp_conf;

$debug = false;
$dryrun = false;

/** version_compare que funciona con los números de versión de TlaniaPBX
 *  incluida aquí porque hay algunas versiones antiguas de functions.inc.php que no la tienen
 *  incluida, ya que se agregó durante 2.3.0beta1
 */
if (!function_exists('version_compare_tlania')) {
	function version_compare_tlania($version1, $version2, $op = null) {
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
 * script de instalación de fw_langpacks
 *
 * para cada componente instalado en el sistema de destino, copia los archivos de localización usando la opción -u
 * de copia, que solo los copia si nuestra copia es más reciente que el destino, lo que protege
 * de sobrescribir archivos de destino que el usuario haya actualizado.
 */
	$htdocs_source = dirname(__FILE__)."/mo";
	$htdocs_dest = $amp_conf['AMPWEBROOT'];

	if (!file_exists($htdocs_source)) {
    out(sprintf(__("No directory %s, install script not needed"),$htdocs_source));
    return true;
  }

	foreach(glob(dirname(__FILE__).'/mo/*',GLOB_ONLYDIR) as $language) {
		$lang = basename($language);
		foreach(glob($language.'/*.mo') as $mo) {
			$modinfo = pathinfo($mo);
			$module = ($modinfo['filename'] == 'amp') ? 'framework' : $modinfo['filename'];
			if($module != 'framework') {
				$i18n = $htdocs_dest."/admin/modules/".$module."/i18n";
				if(!file_exists($htdocs_dest."/admin/modules/".$module)) {
					continue;
				}
			} else {
				$i18n = $htdocs_dest."/admin/i18n";
			}
			if(!file_exists($i18n."/".$lang."/LC_MESSAGES")) {
				mkdir($i18n."/".$lang."/LC_MESSAGES",0777,true);
			}

			// exec() agrega a $out: se reinicia para que un fallo no repita la salida anterior
			$out = array();
			exec("cp -ru ".escapeshellarg($mo)." ".escapeshellarg($i18n."/".$lang."/LC_MESSAGES/".basename($mo))." 2>&1",$out,$ret);
			if ($ret != 0) {
				fw_langpacks_print_errors($mo, $i18n."/".$lang."/LC_MESSAGES/".basename($mo), $out);
			} else {
				out(sprintf(__("Updated %s"),basename($mo)));
			}
		}
	}

	// Ahora eliminamos los archivos; así, si alguien tenía un sistema sin protección donde no habilitó
	// los archivos .htaccess ni permitió de otro modo el acceso directo, estos archivos no quedan por ahí causando posibles problemas
	//
	out(__("fw_langpacks file install done, removing packages from module"));
	unset($out);
	exec("rm -rf ".escapeshellarg($htdocs_source)." 2>&1",$out,$ret);
	if ($ret != 0) {
		out(__("an error occured removing the packaged files"));
	} else {
		out(__("files removed successfully"));
	}
