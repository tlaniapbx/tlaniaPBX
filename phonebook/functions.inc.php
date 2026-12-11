<?php /* $Id */
/*
 * Tlania PBX
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Modified by Tlania: product name changed to Tlania; comments translated to Spanish; security and SQL fixes; bug fixes.
 * Modifications Copyright (c) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: Copyright 2013 Schmooze Com Inc.
 * SPDX-FileCopyrightText: Copyright (C) 2006 WeBRainstorm S.r.l. (ask@webrainstorm.it)
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
if (!defined('TLANIAPBX_IS_AUTH')) { die('No direct script access allowed'); }
//	License for all code of this IssabelPBX module can be found in the license file inside the module directory
//	Copyright 2013 Schmooze Com Inc.
//  Copyright (C) 2006 WeBRainstorm S.r.l. (ask@webrainstorm.it)
//
function phonebook_list() {
	global $amp_conf;
	global $astman;

	if ($astman) {
		$list = $astman->database_show();
		foreach ($list as $k => $v) {
			if (isset($v)) { // De alguna manera se está filtrando un valor 'null' hacia astdb.
				if (substr($k, 1, 7) == 'cidname')
					$numbers['foo'.substr($k, 9)]['name'] = $v ;
				if (substr($k, 1, 13) == 'sysspeeddials')
					$numbers['foo'.$v]['speeddial'] = substr($k, 15) ;
			}
		}

		if (isset($numbers) && is_array($numbers)) {
			foreach ($numbers as $key => $row) {
				$names[$key]  = strtolower($row['name']);
			}
			// Array multisort renumera las claves si son numéricas (el cast no funciona); por eso se agregó 'foo' delante de la clave
			// Bastante feo, lo sé... habría que reescribirlo
			array_multisort($names, SORT_ASC, SORT_STRING, $numbers);
			foreach ($numbers as $key => $value) {
				$retnumbers[substr($key, 3)] = $value;
			}
		}

		return isset($retnumbers)?$retnumbers:array();
	} else {
		fatal("Cannot connect to Asterisk Manager as user ".$amp_conf["AMPMGRUSER"]." on ".($amp_conf["ASTMANAGERHOST"] ?? "localhost"));
	}
}

function phonebook_del($number, $speeddial){
	global $amp_conf;
	global $astman;

	if ($astman) {
		$astman->database_del("cidname",trim($number));
		if ($speeddial != '')
			$astman->database_del("sysspeeddials",$speeddial);
	} else {
		fatal("Cannot connect to Asterisk Manager as user ".$amp_conf["AMPMGRUSER"]." on ".($amp_conf["ASTMANAGERHOST"] ?? "localhost"));
	}
}

function phonebook_empty(){
	global $amp_conf;
	global $astman;

	if ($astman) {
		$astman->database_deltree("cidname");
		$astman->database_deltree("sysspeeddials");
	} else {
		fatal("Cannot connect to Asterisk Manager as user ".$amp_conf["AMPMGRUSER"]." on ".($amp_conf["ASTMANAGERHOST"] ?? "localhost"));
	}
}

function phonebook_add($number, $name, $speeddial, $gensd){
	global $amp_conf;
	global $astman;

	if(!phonebook_chk($number))
		return false;

	if ($astman) {
		// ¿El usuario no especificó un speeddial por descuido?
		// ¿Realmente deberíamos generar un speeddial automáticamente? Definitivamente solo cuando gensd esté marcado
		// Si es así, creo que deberíamos empezar desde 99 hacia abajo y dejar los speeddials más fáciles para los usuarios 

		if ($gensd == "yes"){
      if (empty($speeddial)) { 
			  for ($nbr = 99; $nbr > 0; $nbr--) { 
				  if ($astman->database_get("sysspeeddials",sprintf("%02d",$nbr))===false) {
					  $speeddial = sprintf("%02d", $nbr);
					  break;
				  }
			  }
		  }
		}
		$astman->database_put("cidname",$number, '"'.$name.'"');
		if ($speeddial != '')
			$astman->database_put("sysspeeddials",$speeddial, '"'.$number.'"');
	} else {
		fatal("Cannot connect to Asterisk Manager as user ".$amp_conf["AMPMGRUSER"]." on ".($amp_conf["ASTMANAGERHOST"] ?? "localhost"));

	}
}


// TODO: asegura que las variables post sean válidas
function phonebook_chk($post){
	return true;
}

/* Valida una entrada del formulario antes de guardarla: número con dígitos, nombre obligatorio
 * y código de marcación rápida numérico que no use otra entrada (si no, el código pasaba sin
 * aviso a la entrada nueva y la anterior quedaba sin código). $editnumber es el número original
 * al editar: la entrada puede conservar su propio código. Devuelve el mensaje de error o ''. */
function phonebook_entry_error($number, $name, $speeddial, $editnumber = '') {
	global $astman;

	$number = trim((string)$number);
	if (!ctype_digit($number)) {
		return __("Please enter a valid Number");
	}
	if (trim((string)$name) === '') {
		return __("Please enter a valid Name");
	}
	$speeddial = trim((string)$speeddial);
	if ($speeddial === '') {
		return '';
	}
	if (!ctype_digit($speeddial)) {
		return __("Please enter a valid Speeddial code or leave it empty");
	}
	$owner = $astman ? $astman->database_get("sysspeeddials", $speeddial) : false;
	$owner = ($owner === false || $owner === null) ? '' : trim((string)$owner, " \"");
	if ($owner !== '' && $owner !== $number && $owner !== trim((string)$editnumber)) {
		$owner_name = $astman->database_get("cidname", $owner);
		$owner_name = ($owner_name === false || $owner_name === null) ? '' : trim((string)$owner_name, " \"");
		$esc = function ($v) { return htmlspecialchars(html_entity_decode($v, ENT_QUOTES, 'UTF-8'), ENT_QUOTES, 'UTF-8'); };
		return sprintf(__("The speed dial code %s is already used by %s (%s)."), $esc($speeddial), $esc($owner), $esc($owner_name));
	}
	return '';
}

/*
* @version V1.01 16 June 2004 (c) Petar Nedyalkov (bu@orbitel.bg). All rights reserved.
* Released under the GPL license.
* http://bu.orbitel.bg/fgetcsvfromline.php
*/

function phonebook_fgetcsvfromline ($line, $columnCount, $delimiterChar = ';', $enclosureChar = '"') {
    $regExpSpecialChars = array (
        "|" => "\\|",
        "&" => "\\&",
        "$" => "\\$",
        "(" => "\\(",
        ")" => "\\)",
        "^" => "\\^",
        "[" => "\\[",
        "]" => "\\]",
        "{" => "\\{",
        "}" => "\\}",
        "." => "\\.",
        "*" => "\\*",
        "\\" => "\\\\",
        "/" => "\\/"
    );

    $matches = array();
    $delimiterChar = strtr($delimiterChar, $regExpSpecialChars);
    $enclosureChar = strtr($enclosureChar, $regExpSpecialChars);

    $regExp = "/^";
    for ($i = 0; $i < $columnCount; $i++) {
        $regExp .= '('.$enclosureChar.'?)(.*)\\'.(2*$i + 1).$delimiterChar; // construir la expresión regular
    }
    $regExp = substr($regExp, 0, (strlen($regExp) - strlen($delimiterChar)))."/"; // dar formato a la expresión regular

    if (preg_match($regExp, $line, $matches)) {
        $result = array();
        for ($i = 1; $i < count($matches)/2; $i++) {
            if (strlen($matches[2*$i]) < 1)
              $matches[2*$i] = "";
            $result[$i] = $matches[2*$i]; // obtener solo los campos, no los delimitadores
        }
        return $result;
    }
    return FALSE;
}

?>
