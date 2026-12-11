<?php
/*
 * Tlania PBX
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Modified by Tlania: product name changed to Tlania; comments translated to Spanish; security and SQL fixes; bug fixes.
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
// Directorios de origen y destino de las grabaciones
global $recordings_astsnd_path; // PHP5 necesita más convencimiento con un global
global $amp_conf;
$recordings_save_path = $amp_conf['ASTSPOOLDIR']."/tmp/";
$recordings_astsnd_path = isset($asterisk_conf['astdatadir'])?$asterisk_conf['astdatadir']:'/var/lib/asterisk';
$recordings_astsnd_path .= "/sounds/";

/* Nombre de archivo guardado en la tabla recordings e interpolado por el
   dialplan de macro-systemrecording, incluido el comando System() que
   elimina versiones antiguas de una grabación: conservar los caracteres de nombre de archivo más
   '/' (subdirectorios de archivos de sonido) y '&' (grabaciones compuestas) que el
   módulo almacena legítimamente, y descartar el path traversal ('..') y
   las barras iniciales/finales para que el valor solo pueda direccionar archivos dentro del
   directorio de sonidos. recordings_add() y recordings_set_file() almacenan solo
   nombres de archivo saneados, y la línea System() vuelve a filtrar ${RECFILE}. */
function recordings_safe_filename($value) {
	$value = (string)$value;
	// conservar las letras no ASCII (Menú, Atención): el archivo en disco las conserva,
	// así que el nombre almacenado debe coincidir; los bytes UTF-8 inválidos se descartan
	$value = mb_convert_encoding($value, 'UTF-8', 'UTF-8');
	$value = preg_replace('/[^\p{L}\p{N} .\/_&\-]/u', '', $value);
	$value = str_replace('..', '', $value);
	return trim($value, '/');
}

function recordings_get_config($engine) {
	global $ext;  // ¿es esta la mejor forma de pasar esto?
	global $recordings_save_path;
	global $version;

  $ast_ge_14 = version_compare($version, '1.4', 'ge');
  $ast_ge_16 = version_compare($version, '1.6', 'ge');
	
	$modulename = "recordings";
	$appcontext = "app-recordings";
	
	switch($engine) {
		case "asterisk":
			// FeatureCodes para guardar / comprobar
			$fcc = new featurecode($modulename, 'record_save');
			$fc_save = $fcc->getCodeActive();
			unset($fcc);

			$fcc = new featurecode($modulename, 'record_check');
			$fc_check = $fcc->getCodeActive();
			unset($fcc);

			if ($fc_save != '' || $fc_check != '') {
				$ext->addInclude('from-internal-additional', 'app-recordings', _dgettext('recordings','Recordings')); // Agregar el include desde from-internal
				
				if ($fc_save != '') {
					$ext->add($appcontext, $fc_save, '', new ext_macro('user-callerid'));
					$ext->add($appcontext, $fc_save, '', new ext_wait('2'));
					$ext->add($appcontext, $fc_save, '', new ext_macro('systemrecording', 'dorecord'));
				}

				if ($fc_check != '') {
					$ext->add($appcontext, $fc_check, '', new ext_macro('user-callerid'));
					$ext->add($appcontext, $fc_check, '', new ext_wait('2'));
					$ext->add($appcontext, $fc_check, '', new ext_macro('systemrecording', 'docheck'));
				}
			}

			// Ahora generar los Feature Codes para editar grabaciones
			//
			$recordings = recordings_list();
			foreach ($recordings as $item) {

				// Obtener el feature code y hacer una comprobación de validez por si no debe estar activo y eliminarlo
				//
				if ($item['fcode'] != 0) {
					$fcc = new featurecode($modulename, 'edit-recording-'.$item['id']);
					$fcode = $fcc->getCodeActive();
					unset($fcc);
				} else {
					$fcc = new featurecode('recordings', 'edit-recording-'.$item['id']);
					$fcc->delete();
					unset($fcc);	
					continue; // volver al foreach
				}

				if ($fcode != '') {
					// Hacer una comprobación de validez, no debería haber archivos compuestos
					//
					if (strpos($item['filename'], '&') === false && trim($item['filename']) != '') {
						$fcode_pass = (trim($item['fcode_pass']) != '') ? ','.$item['fcode_pass'] : '';
						$ext->add($appcontext, $fcode, '', new ext_macro('user-callerid'));
						$ext->add($appcontext, $fcode, '', new ext_wait('2'));
						$ext->add($appcontext, $fcode, '', new ext_macro('systemrecording', 'docheck,'.$item['filename'].$fcode_pass));
						//$ext->add($appcontext, $fcode, '', new ext_macro('hangup'));
					}
				}
			}

			// movido de modules/core a modules/recordings
			// ya que realmente pertenece aquí y no allá
			// también proporciona acceso directo a $recordings_save_path
			// lo que elimina un valor fijo en la macro

			$context = 'macro-systemrecording';
			
			$ext->add($context, 's', '', new ext_setvar('RECFILE','${IF($["${ARG2}" = ""]?'.$recordings_save_path.'${AMPUSER}-ivrrecording:${ARG2})}'));
			$ext->add($context, 's', '', new ext_execif('$["${ARG3}" != ""]','Authenticate','${ARG3}'));
			$ext->add($context, 's', '', new ext_goto(1, '${ARG1}'));
			
			$exten = 'dorecord';
			
			// Eliminar todas las versiones del archivo de sonido actual (aunque no considera los idiomas,
			// de lo contrario podrían quedar versiones que no se vuelvan a grabar
			//
			// Si llegamos aquí desde *77 no tenemos ARG2, así que simplemente omitir el borrado; de lo contrario tenemos dos rutas
			$ext->add($context, $exten, '', new ext_gotoif('$["${ARG2}" = ""]','skipremove'));
			// RECFILE aquí es el nombre de archivo de la tabla recordings proveniente de ${ARG2}.
			// FILTER conserva solo los caracteres de nombre de archivo: '-' va primero porque
			// Asterisk interpreta un '-' final como un rango sin terminar, '/' conserva los
			// subdirectorios de sonidos (custom/...) y \x80-\xff conserva los nombres UTF-8.
			// No sobrevive ningún metacaracter de shell, la ruta va entre comillas dobles por
			// los espacios, y un '..' omite el rm en lugar de escapar de sounds/.
			$ext->add($context, $exten, '', new ext_setvar('RECRM', '${FILTER(-A-Za-z0-9 ._/\x80-\xff,${RECFILE})}'));
			$ext->add($context, $exten, '', new ext_gotoif('$[${REGEX("[.][.]" ${RECRM})}]', 'skipremove'));
			$ext->add($context, $exten, '', new ext_system('rm "${ASTDATADIR}/sounds/${RECRM}".*'));
			if ($ast_ge_16) {
				// Agregado en Asterisk 1.6: "If the user hangs up during a recording, all data is lost".
				// Tercera opción - k: conservar el archivo grabado al colgar.
				$ext->add($context, $exten, 'skipremove', new ext_record('${RECFILE}.wav,,,k'));
			} else {
				$ext->add($context, $exten, 'skipremove', new ext_record('${RECFILE}.wav'));
			}
			$ext->add($context, $exten, '', new ext_wait(1));
			$ext->add($context, $exten, '', new ext_goto(1, 'confmenu'));

			$exten = 'docheck';
			
			$ext->add($context, $exten, '', new ext_playback('beep'));
			if ($ast_ge_14) {
				$ext->add($context, $exten, 'dc_start', new ext_background('${RECFILE},m,${CHANNEL(language)},macro-systemrecording'));
			} else {
				$ext->add($context, $exten, 'dc_start', new ext_background('${RECFILE},m,${LANGUAGE},macro-systemrecording'));
			}
			$ext->add($context, $exten, '', new ext_wait(1));
			$ext->add($context, $exten, '', new ext_goto(1, 'confmenu'));

			$exten = 'confmenu';
			if ($ast_ge_14) {
				$ext->add($context, $exten, '', new ext_background('to-listen-to-it&press-1&to-rerecord-it&press-star&astcc-followed-by-pound,m,${CHANNEL(language)},macro-systemrecording'));
			} else {
				$ext->add($context, $exten, '', new ext_background('to-listen-to-it&press-1&to-rerecord-it&press-star&astcc-followed-by-pound,m,${LANGUAGE},macro-systemrecording'));
			}
			$ext->add($context, $exten, '', new ext_read('RECRESULT', '', 1, '', '', 4));
			$ext->add($context, $exten, '', new ext_gotoif('$["x${RECRESULT}"="x*"]', 'dorecord,1'));
			$ext->add($context, $exten, '', new ext_gotoif('$["x${RECRESULT}"="x1"]', 'docheck,2'));
			$ext->add($context, $exten, '', new ext_goto(1));
			
			$ext->add($context, '1', '', new ext_goto('dc_start', 'docheck'));
			$ext->add($context, '*', '', new ext_goto(1, 'dorecord'));
			
			$ext->add($context, 't', '', new ext_playback('goodbye'));
			$ext->add($context, 't', '', new ext_hangup());
			
			$ext->add($context, 'i', '', new ext_playback('pm-invalid-option'));
			$ext->add($context, 'i', '', new ext_goto(1, 'confmenu'));

			$ext->add($context, 'h', '', new ext_hangup());

		break;
	}
}

function recordings_get_or_create_id($fn, $module) {
	global $db;
	$id = recordings_get_id($fn);
	if ($id != null) {
		return $id;
	} else {
		// Crear el id, nombrarlo con el nombre de archivo o, si son varias partes ...
		//
		$dname = explode('&',$fn);
		$displayname = 'auto-created: ';
		$displayname .= count($dname) == 1 ? $fn : $dname[0]."&...";
		$description = sprintf(__("Missing Sound file auto-created from migration of %s module"),$module);
		recordings_add($displayname, $fn, $description='');

		// obtener el id que acabamos de crear
		//
		$id = recordings_get_id($fn);

		// Notificar el problema
		//
		$nt =& notifications::create($db);
		$text = sprintf(__("Non-Existent Recording in module %s"),$module);
		$extext = sprintf(__("The %s referenced a recording file listed below that does not exists. An entry has been generated, named %s, with the referenced file(s) but you should confirm that it really works and the real files exist. The file(s) referenced: %s "),$module, $displayname, $fn);
		$nt->add_error('recordings', 'NEWREC-'.$id, $text, $extext, '', true, true);
		unset($nt);

		// devolver el id recién creado
		return $id;
	}
}

function recordings_get_id($fn) {
	global $db;
	
	$sql = "SELECT id FROM recordings WHERE filename='$fn'";
        $results = $db->getRow($sql, DB_FETCHMODE_ASSOC);
	if (isset($results['id'])) {
		return $results['id'];
	} else {
		return null;
	}
}

function recordings_get_file($id) {
	$res = recordings_get($id);
	if (empty($res)) {
		return '';
	}
	return $res['filename'];
}
	

function recordings_list($compound=true) {

  static $initialized=false;
  static $full_list;
  static $filter_list=array();

  if ($initialized) {
    return ($compound ? $full_list : $filter_list);
  }
  $initialized=true;

	$sql = "SELECT * FROM recordings where displayname <> '__invalid' ORDER BY displayname";
	$full_list = sql($sql,'getAll',DB_FETCHMODE_ASSOC);

	// Hacer el arreglo retrocompatible, poniendo las primeras 4 columnas como numéricas
	$count = 0;
	foreach($full_list as $item) {
		$full_list[$count][0] = $item['id'];
		$full_list[$count][1] = $item['displayname'];
		$full_list[$count][2] = $item['filename'];
		$full_list[$count][3] = $item['description'];
		if (strstr($item['filename'],'&') === false) {
      $filter_list[] = $full_list[$count];
		}
		$count++;
	}
  return ($compound ? $full_list : $filter_list);
}

function recordings_get($id) {
	global $db;
        $sql = "SELECT * FROM recordings where id='$id'";
        $results = $db->getRow($sql, DB_FETCHMODE_ASSOC);
        if(DB::IsError($results)) {
                $results = null;
        }
	return $results;
}

function recordings_add($displayname, $filename, $description='') {
	global $db;
	global $recordings_astsnd_path;

	$filename = recordings_safe_filename($filename);

	// Comprobar que realmente podemos leer el archivo si tiene extensión (si no la tiene,
	// lo puso aquí system recordings, así que sabemos que está.
	if (preg_match("/\.(au|g723|g723sf|g726-\d\d|g729|gsm|h263|ilbc|mp3|ogg|pcm|[au]law|[au]l|mu|sln|raw|vox|WAV|wav|wav49)$/", $filename)) {
		if (!is_readable($recordings_astsnd_path.$filename)) {
			print "<p>Unable to add ".$recordings_astsnd_path.$filename." - Can not read file!</p>";
			return false;
		}
		$fname = preg_replace("/\.(au|g723|g723sf|g726-\d\d|g729|gsm|h263|ilbc|mp3|ogg|pcm|[au]law|[au]l|mu|sln|raw|vox|WAV|wav|wav49)$/", "", $filename);

	} else {
		$fname = $filename;
	}
	$description = ($description != '') ? $db->escapeSimple($description) : __("No long description available");
	$displayname = $db->escapeSimple($displayname);
	sql("INSERT INTO recordings (displayname, filename, description) VALUES ( '$displayname', '$fname', '$description')");

	return true;
	
}

function recordings_update($id, $rname, $descr, $request, $fcode=0, $fcode_pass='') {
	global $db;
	global $asterisk_conf;

	// Actualizar los campos descriptivos
	$fcode_pass = preg_replace("/[^0-9*]/" ,"", trim($fcode_pass));
	$results = sql("UPDATE recordings SET displayname = '".$db->escapeSimple($rname)."', description = '".$db->escapeSimple($descr)."', fcode='".(int)$fcode."', fcode_pass='".$db->escapeSimple((string)$fcode_pass)."' WHERE id = '".(int)$id."'");
	
	// Construir la lista de archivos desde el request
        $astsnd = isset($asterisk_conf['astvarlibdir'])?$asterisk_conf['astvarlibdir']:'/var/lib/asterisk';
        $astsnd .= "/sounds/";
	$recordings = Array();

	// Establecer los nombres de archivo desde la página enviada, sysrec[N]
	// No se establece si se seleccionó feature code, se usa lo que ya había
	// porque los campos estarán deshabilitados y no serán accesibles en el
	// arreglo $request de todos modos
	//
	if ($fcode != 1) {
		// eliminar el feature code si existía
		//
		$fcc = new featurecode('recordings', 'edit-recording-'.$id);
		$fcc->delete();
		unset($fcc);	
		foreach ($request as $key => $val) {
			$res = strpos($key, 'sysrec');
			if ($res !== false) {
				// quitar cualquier ruta relativa, ya que esto viene de una URL
				$val = recordings_safe_filename($val);

				$recordings[substr($key,6)]=$val;
			}
		}

		// Poner el nombre de archivo en la base de datos
		recordings_set_file($id, implode('&', $recordings));
	} else {
		// Agregar el feature code si hace falta
		//
		$fcc = new featurecode('recordings', 'edit-recording-'.$id);
		$fcc->setDescription("Edit Recording: $rname");
		$fcc->setDefault('*29'.$id);
    $fcc->setProvideDest();
		$fcc->update();
		unset($fcc);	
	}

	// En el request también hay varias acciones (posiblemente) 
	// up[N] - mover el archivo con id N una posición hacia arriba
	// down[N] - mover el fid N una posición hacia abajo
	// del[N] - eliminar el fid N
	
	foreach ($request as $key => $val) {
		if (strpos($key,"_") == 0) {
	      		$up = strpos($key, "up");

			$down = strpos($key, "down");
			$del = strpos($key, "del");
		}
		if ( $up !== false ) {
			$up = substr($key, 2);
			recordings_move_file_up($id, $up);
		}
		if ($del !== false ) {
			$del = substr($key,3);
			recordings_delete_file($id, $del);
		}
		if ($down !== false ) {
			$down = substr($key,4);
			recordings_move_file_down($id, $down);
		}
	}
}

function recordings_move_file_up($id, $src) {
	$files = recordings_get_file($id);
	if ($src === 0 || $src < 0) { return false; } // Nunca debería ocurrir, up no debería aparecer cuando fid=0
	$tmparr = explode('&', $files);
	$tmp = $tmparr[$src-1];
	$tmparr[$src-1] = $tmparr[$src];
	$tmparr[$src] = $tmp;
	recordings_set_file($id, implode('&', $tmparr));
}
function recordings_move_file_down($id, $src) {
	$files = recordings_get_file($id);
	$tmparr = explode('&', $files);
	$tmp = $tmparr[$src+1];
	$tmparr[$src+1] = $tmparr[$src];
	$tmparr[$src] = $tmp;
	recordings_set_file($id, implode('&', $tmparr));
}
function recordings_delete_file($id, $src) {
	$files = recordings_get_file($id);
	$tmparr = explode('&', $files);
	$tmp = Array();
	$counter = 0;
	foreach ($tmparr as $file) {
		if ($counter != $src) { $tmp[] = $file; }
		$counter++;
	}
	recordings_set_file($id, implode('&', $tmp));
}
	

function recordings_del($id) {
	$results = sql("DELETE FROM recordings WHERE id = '".(int)$id."'");

	// eliminar el feature code si existía
	$fcc = new featurecode('recordings', 'edit-recording-'.$id);
	$fcc->delete();
	unset($fcc);	
}

/* Baja pedida en la página de Grabaciones del sistema: borra la grabación y luego los archivos que
   solo ella usaba. recordings_del() no toca el disco: otros módulos (ttsprompts) la llaman y
   administran sus propios archivos. */
function recordings_delete_with_files($id) {
	$filename = recordings_get_file((int)$id);
	recordings_del($id);
	recordings_delete_unused_files($filename);
}

/* Borra del disco los archivos de una grabación ya eliminada, solo si el módulo los escribió
   (subidos o grabados: van directamente en custom/, ver el caso "recorded" de page.recordings.php)
   y ninguna otra grabación los usa, sola o dentro de una compuesta. No se tocan los sonidos del
   sistema, los archivos de subcarpetas de custom/ (p. ej. custom/tts/, del módulo tts) ni los
   custom/ttsp-<16 hex> que administra el módulo ttsprompts (su caché de mensajes sintetizados). */
function recordings_delete_unused_files($filename) {
	global $recordings_astsnd_path;

	$in_use = array();
	foreach ((array)sql("SELECT filename FROM recordings", 'getAll', DB_FETCHMODE_ASSOC) as $row) {
		foreach (explode('&', (string)$row['filename']) as $part) {
			$in_use[$part] = true;
		}
	}
	$formats = array("au","g723","g723sf","g729","gsm","h263","ilbc","mp3","ogg","pcm","alaw","ulaw","al","ul","mu","sln","raw","vox","WAV","wav","wav49");
	foreach (array_unique(explode('&', (string)$filename)) as $part) {
		if (!preg_match('#^custom/[^/]+$#', $part) || strpos($part, '..') !== false || isset($in_use[$part])
			|| preg_match('#^custom/ttsp-[0-9a-f]{16}$#', $part)) {
			continue;
		}
		foreach ($formats as $xtn) {
			$file = $recordings_astsnd_path.$part.'.'.$xtn;
			if (is_file($file)) {
				@unlink($file);
			}
		}
	}
}

function recordings_set_file($id, $filename) {
	global $db;
	// Quitar los & sobrantes al final y almacenar solo los caracteres
	// de nombre de archivo en lista blanca (recordings_safe_filename también descarta el traversal)
	$filename = rtrim(recordings_safe_filename($filename), '&');
	$results = sql("UPDATE recordings SET filename = '".$db->escapeSimple($filename)."' WHERE id = '".(int)$id."'");
}



function recordings_readdir($snddir) {
	$files = recordings_getdir($snddir);
	$ptr = 0;
	foreach ($files as $fnam) {
		$files[$ptr] = substr($fnam, strlen($snddir)+1);
		$ptr++;
	}
	// Quitar toda posible extensión de archivo
	$flist = preg_replace("/\.(au|g723|g723sf|g726-\d\d|g729|gsm|h263|ilbc|mp3|ogg|pcm|[au]law|[au]l|mu|sln|raw|vox|WAV|wav|wav49)$/", "", $files);
	sort($flist);
	return array_unique($flist);
}
	
function recordings_getdir($snddir) {
	$dir = opendir($snddir);
	$files = Array();
	while ($fn = readdir($dir)) {
		if ($fn == '.' || $fn == '..') { continue; }
		if (is_dir($snddir.'/'.$fn)) {
			$files = array_merge(recordings_getdir($snddir.'/'.$fn), $files);
			continue;
		}
		$files[] = $snddir.'/'.$fn;
	}
	return $files;
}

function recordings_list_usage($id) {
	global $active_modules;
	$full_usage_arr = array();

	foreach(array_keys($active_modules) as $mod) {
		$function = $mod."_recordings_usage";
		if (function_exists($function)) {
			modgettext::push_textdomain($mod);
			$recordings_usage = $function($id);
			modgettext::pop_textdomain();
			if (!empty($recordings_usage)) {
				$full_usage_arr = array_merge($full_usage_arr, $recordings_usage);
			}
		}
	}
	return $full_usage_arr;
}

function ttsengines_list() {
    global $active_modules;
    if(isset($active_modules['tts'])) {
        require_once("modules/tts/functions.inc.php");
        $engines = ttsengine_list();
        return $engines;
    } else {
        return array();
    }
}

/* Nombre de una grabación subida desde la pestaña «Subir grabación»: el que escribió el usuario en la pestaña o,
   si lo dejó vacío, el nombre del archivo sin su extensión. */
function recordings_upload_name($typed, $filename, $suffix)
{
    $typed = trim((string)$typed);
    if ($typed !== '') {
        return $typed;
    }
    return rtrim(basename((string)$filename, (string)$suffix), '.');
}

/* Motivo por el que no llegó el archivo de la pestaña «Subir grabación», o '' si no hubo subida fallida.
   Si el cuerpo supera post_max_size, PHP vacía $_POST y $_FILES: sin este aviso la página volvía al paso 1
   sin decir nada. */
function recordings_upload_error($files, $server, $post)
{
    if (!isset($server['REQUEST_METHOD']) || $server['REQUEST_METHOD'] !== 'POST') {
        return '';
    }
    if (empty($post) && empty($files) && !empty($server['CONTENT_LENGTH'])) {
        return sprintf(__("The file could not be uploaded: it is larger than the server allows (%s)."), ini_get('post_max_size'));
    }
    if (!isset($files['ivrfile']['error'])) {
        return '';
    }
    $err = (int)$files['ivrfile']['error'];
    if ($err === UPLOAD_ERR_OK) {
        return '';
    }
    if ($err === UPLOAD_ERR_NO_FILE) {
        return __("Please choose a file to upload");
    }
    if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
        return sprintf(__("The file could not be uploaded: it is larger than the server allows (%s)."), ini_get('upload_max_filesize'));
    }
    return sprintf(__("The file could not be uploaded (error %s). Please try again."), $err);
}

?>
