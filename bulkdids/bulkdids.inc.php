<?php
/*
 * Tlania PBX
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Modified by Tlania: product name changed to Tlania; comments translated to Spanish; ported to PHP 8.5 and Asterisk 24.
 * Modifications Copyright (c) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: Copyright 2006 Seth Sargent, Steven Ward
 * SPDX-FileCopyrightText: Portions Copyright 2009, 2011 Mikael Carlsson, mickecamino@gmail.com
 * SPDX-FileCopyrightText: Copyright 2013 Schmooze Com Inc.
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
if (!defined('TLANIAPBX_IS_AUTH')) { die('No direct script access allowed'); }
//	License for all code of this IssabelPBX module can be found in the license file inside the module directory
//  Copyright 2006 Seth Sargent, Steven Ward
//  Portions Copyright 2009, 2011 Mikael Carlsson, mickecamino@gmail.com
//	Copyright 2013 Schmooze Com Inc.
//
/* functions.inc.php - funciones del módulo BulkDIDs. */

$modInstall = module_getinfo();

$bulkdids_lang_exists = false;
if (($modInstall['languages']['status'] ?? null) == MODULE_STATUS_ENABLED && file_exists("modules/languages/functions.inc.php")) {
	include_once("modules/languages/functions.inc.php"); // para usar las funciones de languages y obtener la configuración de idioma

	if (function_exists("languages_incoming_get") && function_exists("languages_incoming_update")) {
		$bulkdids_lang_exists    = true;
	}
}

$bulkdids_cidlookup_exists = false;
if (($modInstall['cidlookup']['status'] ?? null) == MODULE_STATUS_ENABLED && file_exists("modules/cidlookup/functions.inc.php")) {
	include_once("modules/cidlookup/functions.inc.php"); // para usar las funciones de cidlookup y obtener la configuración de cidlookup

	if (function_exists("cidlookup_did_add") && function_exists("cidlookup_did_del")) {
		$bulkdids_cidlookup_exists    = true;
	}
}

$bulkdids_fax_exists = false;
if (($modInstall['fax']['status'] ?? null) == MODULE_STATUS_ENABLED && file_exists("modules/fax/functions.inc.php")) {
	include_once("modules/fax/functions.inc.php"); // para usar las funciones de fax y obtener la configuración de fax

	if (function_exists("fax_save_incoming") && function_exists("fax_delete_incoming")) {
		$bulkdids_fax_exists = true;
	}
}

function bulkdids_exportdids_all() {
	global $db;
	global $bulkdids_lang_exists,$bulkdids_cidlookup_exists,$bulkdids_fax_exists;

	$action		= "edit";
	$fname		= "bulkdids__" .  (string) time() . $_SERVER["SERVER_NAME"] . ".csv";
	$csv_header 	= "action,DID,description,destination,cidnum,pricid,alertinfo,grppre,mohclass,ringing,delay_answer,privacyman,pmmaxretries,pmminlength,cidlookup,langcode,faxdetect,faxdetectiontype,faxdetectiontime,faxdestination\n";
	$data 		= $csv_header;
	$exts 		= bulkdids_get_all_dids();
	foreach ($exts as $ext) {

		$e 	= $ext;
		$did_info = core_did_get($e['extension'],$e['cidnum']);
		if($bulkdids_lang_exists) {
			$lang_info = languages_incoming_get($e['extension'],$e['cidnum']);
		}
		if($bulkdids_cidlookup_exists) {
			$cid_info = cidlookup_did_get($e['extension']."/".$e['cidnum']);
		}
		if($bulkdids_fax_exists) {
			$fax_info = fax_get_incoming($e['extension'],$e['cidnum']);
			$fax_detect = 'no';
			if (!empty($fax_info)) {
				$fax_detect = 'yes';
			}
		}
		$csv_line[0] 	= $action;
		$csv_line[1] 	= isset($did_info["extension"])?$did_info["extension"]:"";
		$csv_line[2] 	= isset($did_info["description"])?$did_info["description"]:"";
		$csv_line[3] 	= isset($did_info["destination"])?$did_info["destination"]:"";
		$csv_line[4] 	= isset($did_info["cidnum"])?$did_info["cidnum"]:"";
		$csv_line[5]	= isset($did_info["pricid"])?$did_info["pricid"]:"";
		$csv_line[6] 	= isset($did_info["alertinfo"])?$did_info["alertinfo"]:"";
		$csv_line[7] 	= isset($did_info["grppre"])?$did_info["grppre"]:"";
		$csv_line[8]	= isset($did_info["mohclass"])?$did_info["mohclass"]:"";
		$csv_line[9]	= isset($did_info["ringing"])?$did_info["ringing"]:"0";
		$csv_line[10]	= isset($did_info["delay_answer"])?$did_info["delay_answer"]:"";
		$csv_line[11]	= isset($did_info["privacyman"])?$did_info["privacyman"]:"";
		$csv_line[12]	= isset($did_info["pmmaxretries"])?$did_info["pmmaxretries"]:"";
		$csv_line[13]	= isset($did_info["pmminlength"])?$did_info["pmminlength"]:"";
		$csv_line[14]	= isset($cid_info)?$cid_info:"";
		$csv_line[15]	= isset($lang_info)?$lang_info:"";
		if (isset($fax_detect)) {
			$csv_line[16]	= $fax_detect;
			$csv_line[17]	= isset($fax_info['detection'])?$fax_info['detection']:"";
			$csv_line[18]	= isset($fax_info['detectionwait'])?$fax_info['detectionwait']:"";
			$csv_line[19]	= isset($fax_info['destination'])?$fax_info['destination']:"";
		}
		for ($i = 0; $i < count($csv_line); $i++) {
			/* Si la cadena contiene una coma, encerrarla entre comillas dobles. */
			if (strpos($csv_line[$i], ",") !== FALSE) {
				$csv_line[$i] = "\"" . $csv_line[$i] . "\"";
			}
			if ($i != count($csv_line) - 1) {
				$data = $data . $csv_line[$i] . ",";
			} else {
				$data = $data . $csv_line[$i];
			}
		}
		$data = $data . "\n";
		unset($csv_line);
	}
	bulkdids_force_download($data, $fname);
	return;
}

function bulkdids_get_all_dids() {
	$sql 	= "SELECT extension,cidnum FROM incoming ORDER BY extension";
	//$extens = sql($sql,"getAll");
	$extens = sql($sql,"getAll",DB_FETCHMODE_ASSOC);
	if (isset($extens)) {
		return $extens;
	} else {
		return null;
	}
}

function bulkdids_force_download ($data, $name, $mimetype="", $filesize=false) {
    // ¿Tamaño de archivo no definido?
    if ($filesize == false OR !is_numeric($filesize)) {
        $filesize = strlen($data);
    }
    // ¿Mimetype no definido?
    if (empty($mimetype)) {
        $mimetype = "application/octet-stream";
    }
    // Asegurarse de que no quede nada más
    bulkdids_ob_clean_all();
    // Empezar a enviar los encabezados
    header("Pragma: public"); // requerido
    header("Expires: 0");
    header("Cache-Control: must-revalidate, post-check=0, pre-check=0");
    header("Cache-Control: private",false); // requerido por ciertos navegadores
    header("Content-Transfer-Encoding: binary");
    header("Content-Type: " . $mimetype);
    header("Content-Length: " . $filesize);
    header("Content-Disposition: attachment; filename=\"" . $name . "\";" );
    // Enviar los datos
    echo $data;
    die();
}

function bulkdids_ob_clean_all () {
    $ob_active = ob_get_length () !== false;
    while($ob_active) {
        ob_end_clean();
        $ob_active = ob_get_length () !== false;
    }
    return true;
}

function bulkdids_generate_table_rows() {
	$fh = fopen("modules/bulkdids/table.csv", "r");
	if ($fh == NULL) {
		return NULL;
	}
	$k = 0;
	$table = array();
	while (($csv_data = fgetcsv($fh, 1000, ",", "\"", "\\")) !== FALSE) {
		$k++;
		for ($i = 0; $i < 5; $i++) {
			if (isset($csv_data[$i])) {
				$table[$k][$i] = $csv_data[$i];
			} else {
				$table[$k][$i] = "";
			}
		}
	}
	fclose($fh);
	return $table;
}
/* Valida una fila de la carga (acciones add y edit) antes de crear la ruta de entrada:
 *  - el DID usa los caracteres de un número o patrón de marcado (como en el alta de usuarios);
 *  - el DID solo puede quedar vacío en una ruta que filtre por número de identificador de
 *    llamadas: sin DID ni cidnum la ruta sería un comodín que atrapa todas las llamadas;
 *  - el destino es obligatorio, con formato contexto,extensión,prioridad, y debe existir en el
 *    sistema según los módulos activos ($identify: framework_identify_destinations()).
 * Devuelve la lista de errores (texto HTML ya escapado); vacía si la fila puede procesarse. */
function bulkdids_row_errors(array $vars, $identify = 'framework_identify_destinations') {
	$esc = function ($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); };
	$errors = array();
	$did = isset($vars['extension']) ? trim((string)$vars['extension']) : '';
	$cid = isset($vars['cidnum']) ? trim((string)$vars['cidnum']) : '';
	if ($did === '') {
		if ($cid === '') {
			$errors[] = __('Empty DID: enter the DID number. It may be empty only in a route that matches a caller ID number (cidnum).');
		}
	} elseif (!preg_match('/^[0-9._XxNnZz\[\]\-\+]+$/', $did)) {
		$errors[] = sprintf(__('Invalid DID "%s": use digits or a dial pattern.'), $esc($did));
	}
	$dest = isset($vars['destination']) ? trim((string)$vars['destination']) : '';
	if ($dest === '') {
		$errors[] = __('Missing destination: use the format context,extension,priority, for example app-daynight,0,1.');
	} else {
		$found = false;
		if (preg_match('/^[^,\s]+,[^,\s]+,[^,\s]+$/', $dest)) {
			$found = true;
			if (is_callable($identify)) {
				$info = call_user_func($identify, array($dest));
				$owner = isset($info[$dest]) ? $info[$dest] : false;
				// false: ningún módulo reconoce el destino; detalle vacío: el objeto ya no existe
				$found = is_array($owner) && !empty($owner) && !empty(reset($owner));
			}
		}
		if (!$found) {
			$errors[] = sprintf(__('The destination "%s" does not exist on this system.'), $esc($dest));
		}
	}
	return $errors;
}
?>
