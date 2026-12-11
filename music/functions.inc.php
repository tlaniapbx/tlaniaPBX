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

class music_conf {

	// devuelve el nombre de archivo a escribir
	function get_filename() {
		return "musiconhold_additional.conf";
	}
	// devuelve la salida que va en el archivo
	function generateConf() {
		global $amp_conf;
		global $version; //versión de asterisk
		$path_to_moh_dir = $amp_conf['ASTDATADIR'].'/'.$amp_conf['MOHDIR'];
		$output = "";

		$File_Write="";
		$tresults = music_list();
		if (isset($tresults)) {

			if (version_compare($version, "1.6.0", "ge")) {
				$random = "sort=random\n";
				$alpha = "sort=alpha\n";
			} else {
				$random = "random=yes\n";
				$alpha = "";
			}

			foreach ($tresults as $tresult)  {
				// hack, pero todo esto es un hack hasta que se rehaga, en functions, etc.
				// esto agrega una categoría none para permitir no elegir música
				//
				if ($tresult == "none") {
					$dir = $path_to_moh_dir."/.nomusic_reserved";
					if (!is_dir($dir)) {
						music_makemusiccategory($dir);
					}
					touch($dir."/silence.wav");
				} elseif ($tresult != "default" ) {
					$dir = $path_to_moh_dir."/{$tresult}/";
				} else {
					$dir = $path_to_moh_dir.'/';
				}
				if (file_exists("{$dir}.custom")) {
					$application = file_get_contents("{$dir}.custom");
					$File_Write.="[{$tresult}]\nmode=custom\napplication=$application\n";
				} else if (file_exists("{$dir}.random")) {
					$File_Write.="[{$tresult}]\nmode=files\ndirectory={$dir}\n$random";
				} else {
					$File_Write.="[{$tresult}]\nmode=files\ndirectory={$dir}\n$alpha";
				}
			}
		}
		return $File_Write;
	}
}

function music_makemusiccategory($path_to_dir) {
	mkdir("$path_to_dir", 0755); 
}
 
function music_list($path=null) {
  if ($path === null) {
    global $amp_conf;
    // para sortear posibles problemas de actualización, verificar si está establecido
    if (!isset($amp_conf['MOHDIR'])) {
      $amp_conf['MOHDIR'] = '/mohmp3';
    }
    $path = $amp_conf['ASTDATADIR'].'/'.$amp_conf['MOHDIR'];
  }
	$i = 1;
	$arraycount = 0;
	$filearray = Array("default");

	if (is_dir($path)){
		if ($handle = opendir($path)){
			while (false !== ($file = readdir($handle))){ 
				if ( ($file != ".") && ($file != "..") && ($file != "CVS") && ($file != ".svn") && ($file != ".nomusic_reserved" ) )
				{
					if (is_dir("$path/$file"))
						$filearray[($i++)] = "$file";
				}
			}
		closedir($handle); 
		}
	}
	if (isset($filearray)) {
		sort($filearray);
		// agregar una categoría none para no usar música
		if (!in_array("none",$filearray)) {
			$filearray[($i++)] = "none";
		}
		return ($filearray);
	} else {
		return null;
	}
}

function music_rmdirr($dirname)
{
	// Verificación de coherencia
	if (!file_exists($dirname)) {
		print "$dirname Doesn't exist\n";
		return false;
	}
 
	// Eliminación simple de un archivo
	if (is_file($dirname)) {
		return unlink($dirname);
	}
 
	// Recorrer la carpeta
	$dir = dir($dirname);
	while (false !== $entry = $dir->read()) {
		// Omitir los punteros
		if ($entry == '.' || $entry == '..') {
			continue;
		}
 
		// Recursión
		music_rmdirr("$dirname/$entry");
	}
 
	// Limpiar
	$dir->close();
	return rmdir($dirname);
}

/*
 * Devuelve un nombre de archivo MoH validado, o false cuando $name no puede usarse.
 *
 * Los nombres de archivos subidos son datos influenciables por un atacante: se usan para construir
 * rutas de destino y líneas de comandos (sox/mpg123/lame), por lo que todo lo que
 * no sea un nombre de archivo de audio simple se rechaza aquí en lugar de escaparse al
 * usarse. Reglas:
 *   - debe ser una cadena no vacía (se rechazan nombres de arreglo multipart falsificados)
 *   - sin separadores de ruta ("/" o "\") en ningún lugar: los nombres con recorrido de directorios se rechazan
 *     por completo, no se eliminan en silencio
 *   - solo basename, como defensa en profundidad
 *   - lista blanca: letras, dígitos, espacios, punto, guion y guion bajo; debe empezar
 *     con un carácter alfanumérico (bloquea ".." y archivos ocultos/de control
 *     como .random/.custom que usa este módulo); máximo 100 caracteres
 *   - los caracteres de control y los metacaracteres de shell quedan fuera de la lista blanca
 *
 * La lista blanca también excluye todo metacaracter de shell, por lo que el nombre devuelto
 * es seguro para el entrecomillado con escapeshellarg() en process_mohfile().
 */
function music_validate_filename($name) {
	if (!is_string($name) || $name === '') {
		return false;
	}
	if (strpbrk($name, "/\\") !== false) {
		return false;
	}
	$name = basename($name);
	if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9 ._-]{0,99}$/', $name)) {
		return false;
	}
	return $name;
}

?>
