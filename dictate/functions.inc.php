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
/* Email entregado al comando System() de audio-email.pl: se reduce a un
   conjunto de caracteres conservador y solo se conserva si sigue siendo una dirección válida;
   de lo contrario devuelve una cadena vacía (audio-email.pl usa entonces su valor por defecto).
   El dialplan aplica la misma lista blanca mediante FILTER(), y
   dictate_update() guarda solo direcciones saneadas. */
function dictate_safe_email($value) {
	$value = preg_replace('/[^A-Za-z0-9._%+\-@]/', '', (string)$value);
	return filter_var($value, FILTER_VALIDATE_EMAIL) ? $value : '';
}

/* Nombre usado en el asunto de System() de audio-email.pl: solo letras, dígitos, espacios
   y puntuación básica, de modo que no sobreviva ningún metacarácter de shell ni de dialplan.
   El dialplan aplica la misma lista blanca mediante FILTER(). */
function dictate_safe_name($value) {
	return preg_replace('/[^A-Za-z0-9 .,\-]/', '', (string)$value);
}

/* Nombre de archivo que el llamante tecleó con Read() y que el comando System()
   entrega a audio-email.pl (que lo pasa por sox): solo letras, dígitos,
   espacios y puntuación básica de nombres de archivo, de modo que no sobreviva ningún
   metacarácter de shell ni de dialplan ni separador de ruta. El dialplan aplica la misma
   lista blanca mediante FILTER(). */
function dictate_safe_filename($value) {
	return preg_replace('/[^A-Za-z0-9 ._\-]/', '', (string)$value);
}

/* Formato entregado a audio-email.pl (gsm|wav|ogg, pasado a sox -t): conserva
   solo alfanuméricos en minúsculas. dictate_update() guarda solo formatos
   saneados y el dialplan aplica la misma lista blanca mediante FILTER(). */
function dictate_safe_format($value) {
	return preg_replace('/[^a-z0-9]/', '', strtolower((string)$value));
}

function dictate_get_config($engine) {
	$modulename = 'dictate';
	
	// Esto genera el dialplan
	global $ext;  
	global $asterisk_conf;
	switch($engine) {
		case "asterisk":
			if (is_array($featurelist = featurecodes_getModuleFeatures($modulename))) {
				foreach($featurelist as $item) {
					$featurename = $item['featurename'];
					$fname = $modulename.'_'.$featurename;
					if (function_exists($fname)) {
						$fcc = new featurecode($modulename, $featurename);
						$fc = $fcc->getCodeActive();
						unset($fcc);
						
						if ($fc != '')
							$fname($fc);
					} else {
						$ext->add('from-internal-additional', 'debug', '', new ext_noop($modulename.": No func $fname"));
					}	
				}
			}
		break;
	}
}

function dictate_dodictate($c) {
	global $ext;
	global $asterisk_conf;

	$id = "app-dictate-record"; // El contexto a incluir

	$ext->addInclude('from-internal-additional', $id); // Agrega el include desde from-internal
	$ext->add($id, $c, '', new ext_answer(''));
	$ext->add($id, $c, '', new ext_macro('user-callerid'));
	$ext->add($id, $c, '', new ext_NoOp('CallerID is ${AMPUSER}'));
	$ext->add($id, $c, '', new ext_setvar('DICTENABLED','${DB(AMPUSER/${AMPUSER}/dictate/enabled)}'));
	$ext->add($id, $c, '', new ext_gotoif('$[$["x${DICTENABLED}"="x"]|$["x${DICTENABLED}"="xdisabled"]]','nodict', 'dictok'));
	$ext->add($id, $c, 'nodict', new ext_playback('feature-not-avail-line'));
	$ext->add($id, $c, '', new ext_hangup(''));
	$ext->add($id, $c, 'dictok', new ext_dictate($asterisk_conf['astdatadir'].'/sounds/dictate/${AMPUSER}'));
	$ext->add($id, $c, '', new ext_macro('hangupcall'));
}

function dictate_senddictate($c) {
	global $ext;
	global $asterisk_conf;

	$id = "app-dictate-send"; // El contexto a incluir
	$ext->addInclude('from-internal-additional', $id); // Agrega el include desde from-internal
	$ext->add($id, $c, '', new ext_answer(''));
	$ext->add($id, $c, '', new ext_macro('user-callerid'));
	$ext->add($id, $c, '', new ext_NoOp('CallerID is ${AMPUSER}'));
	$ext->add($id, $c, '', new ext_setvar('DICTENABLED','${DB(AMPUSER/${AMPUSER}/dictate/enabled)}'));
	$ext->add($id, $c, '', new ext_gotoif('$[$["x${DICTENABLED}"="x"]|$["x${DICTENABLED}"="xdisabled"]]','nodict', 'dictok'));
	$ext->add($id, $c, 'nodict', new ext_playback('feature-not-avail-line'));
	$ext->add($id, $c, '', new ext_hangup(''));
	$ext->add($id, $c, 'dictok', new ext_read('DICTFILE','enter-filename-short'));
	$ext->add($id, $c, '', new ext_setvar('DICTEMAIL','${DB(AMPUSER/${AMPUSER}/dictate/email)}'));
	$ext->add($id, $c, '', new ext_setvar('DICTFMT','${DB(AMPUSER/${AMPUSER}/dictate/format)}'));
	$ext->add($id, $c, '', new ext_setvar('NAME','${DB(AMPUSER/${AMPUSER}/cidname)}'));
	$ext->add($id, $c, '', new ext_playback('dictation-being-processed'));
	// DICTFILE lo teclea el llamante con Read(); DICTFMT/DICTEMAIL/NAME
	// vienen de ASTDB (formato, email y nombre CID definidos por el usuario), así que se filtran
	// con las listas blancas dictate_safe_*() justo donde se construyen
	// los argumentos de System()
	$ext->add($id, $c, '', new ext_system($asterisk_conf['astvarlibdir'].'/bin/audio-email.pl --file '.$asterisk_conf['astdatadir'].'/sounds/dictate/${AMPUSER}/${FILTER(A-Za-z0-9 ._-,${DICTFILE})}.raw --attachment dict-${FILTER(A-Za-z0-9 ._-,${DICTFILE})} --format ${FILTER(a-z0-9,${DICTFMT})} --to ${FILTER(-A-Za-z0-9._%+@,${DICTEMAIL})} --subject "Dictation from ${FILTER(-A-Za-z0-9 .\,(),${NAME})} Attached"'));
	$ext->add($id, $c, '', new ext_playback('dictation-sent'));
	$ext->add($id, $c, '', new ext_macro('hangupcall'));
}

function dictate_configpageinit($pagename) {
	global $currentcomponent;

	$action = isset($_REQUEST['action'])?$_REQUEST['action']:null;
	$extdisplay = isset($_REQUEST['extdisplay'])?$_REQUEST['extdisplay']:null;
	$extension = isset($_REQUEST['extension'])?$_REQUEST['extension']:null;
	$tech_hardware = isset($_REQUEST['tech_hardware'])?$_REQUEST['tech_hardware']:null;

	// Solo queremos enganchar las páginas 'users' o 'extensions'.
	if ($pagename != 'users' && $pagename != 'extensions') 
		return true;
	// En un usuario 'new' tech_hardware está establecido y no hay extensión. Engancha la página.
	if ($tech_hardware != null || $pagename == 'users') {
		dictation_applyhooks();
		$currentcomponent->addprocessfunc('dictate_configprocess', 8);
	} elseif ($action=="add") {
		// No necesitamos mostrar nada en un 'add', pero sí manejar los datos devueltos.
		$currentcomponent->addprocessfunc('dictate_configprocess', 8);
	} elseif ($extdisplay != '') {
		// Ahora estamos viendo una extensión, así que hay que mostrar _y_ procesar.
		dictation_applyhooks();
		$currentcomponent->addprocessfunc('dictate_configprocess', 8);
	}
}


function dictation_applyhooks() {
	global $currentcomponent;

	$currentcomponent->addoptlistitem('dictena', 'enabled', __('Enabled'));
	$currentcomponent->addoptlistitem('dictena', 'disabled',__('Disabled'));
	$currentcomponent->setoptlistopts('dictena', 'sort', false);

	$currentcomponent->addoptlistitem('dictfmt', 'ogg', 'Ogg Vorbis');
	$currentcomponent->addoptlistitem('dictfmt', 'gsm', 'GSM');
	$currentcomponent->addoptlistitem('dictfmt', 'wav', 'WAV');
	$currentcomponent->setoptlistopts('dictfmt', 'sort', false);
	// Agrega la función 'process': se llama cuando se carga la página, para engancharse a
	// mostrar cosas en la página.
	$currentcomponent->addguifunc('dictate_configpageload');

}

// Se llama antes de mostrar la página, así que podemos usar addguielem().
function dictate_configpageload() {
	global $currentcomponent;

	// Inicializa las variables desde $_REQUEST[]
	$action = isset($_REQUEST['action'])?$_REQUEST['action']:null;
	$extdisplay = isset($_REQUEST['extdisplay'])?$_REQUEST['extdisplay']:null;
	
	// No mostrar esto si es una página de 'Esta extensión ha sido eliminada'.
	if ($action != 'del') {
		$dibox = dictate_get($extdisplay);
		// Los valores por defecto están en dictate_get, si no están establecidos.
		$dodict = $dibox['enabled'];
		$email = $dibox['email'];
		$format = $dibox['format'];

		$section = __('Dictation Services');
		$msgInvalidEmail = __('Please enter a valid Email Address');
		$currentcomponent->addguielem($section, new gui_selectbox('dictenabled', $currentcomponent->getoptlist('dictena'), $dodict, __('Dictation Service'), '', false));
		$currentcomponent->addguielem($section, new gui_selectbox('dictformat', $currentcomponent->getoptlist('dictfmt'), $format, __('Dictation Format'), '', false));
		$currentcomponent->addguielem($section, new gui_textbox('dictemail', $email, __('Email Address'), __('The email address that completed dictations are sent to.'), "!isEmail()", $msgInvalidEmail, true));
	}
}

function dictate_configprocess() {
	//crea variables a partir del request
	$action = isset($_REQUEST['action'])?$_REQUEST['action']:null;
	$ext = isset($_REQUEST['extdisplay'])?$_REQUEST['extdisplay']:null;
	$extn = isset($_REQUEST['extension'])?$_REQUEST['extension']:null;
	$dictenabled = isset($_REQUEST['dictenabled'])?$_REQUEST['dictenabled']:null;
	$dictemail = isset($_REQUEST['dictemail'])?$_REQUEST['dictemail']:null;
	$dictformat = isset($_REQUEST['dictformat'])?$_REQUEST['dictformat']:null;

	if ($ext==='') { 
		$extdisplay = $extn; 
	} else {
		$extdisplay = $ext;
	} 
	// La barra de acciones envía action=delete al eliminar la extensión.
	if ($action == 'delete' && isset($_REQUEST['display']) && ($_REQUEST['display'] == 'extensions' || $_REQUEST['display'] == 'users')) {
		$action = 'del';
	}
	if ($action == "add" || $action == "edit") {
		if (!isset($GLOBALS['abort']) || $GLOBALS['abort'] !== true) {
			dictate_update($extdisplay, $dictenabled, $dictformat, $dictemail);
		}
	} elseif ($action == "del") {
		dictate_del($extdisplay);
	}
}

function dictate_get($xtn) {
	global $astman;
	global $amp_conf;

	// Obtiene de ASTDB la configuración de dictado de este usuario
	if ($astman) {
    $ena = $astman->database_get("AMPUSER",$xtn."/dictate/enabled");
    $format = $astman->database_get("AMPUSER",$xtn."/dictate/format");
    $email = $astman->database_get("AMPUSER",$xtn."/dictate/email");
	} else {
		fatal("Cannot connect to Asterisk Manager as user ".$amp_conf["AMPMGRUSER"]." on ".($amp_conf["ASTMANAGERHOST"] ?? "localhost"));
	}
	// Si está en blanco, lo establece como deshabilitado
	if (!$ena) { $ena = "disabled"; }
	// El formato por defecto es ogg
	if (!$format) { $format = "ogg"; }

	return array('enabled' => $ena, 'format' => $format, 'email' => $email);
}

function dictate_update($ext, $ena, $fmt, $email) {
	global $astman;
	global $amp_conf;
	
	if ($ena === 'disabled') {
		dictate_del($ext);
	} else {
		// Actualiza los ajustes en ASTDB
	  if ($astman) {
		  $astman->database_put("AMPUSER",$ext."/dictate/enabled",$ena);
		  $astman->database_put("AMPUSER",$ext."/dictate/format",dictate_safe_format($fmt));
		  $astman->database_put("AMPUSER",$ext."/dictate/email",dictate_safe_email($email));
	  } else {
		  fatal("Cannot connect to Asterisk Manager as user ".$amp_conf["AMPMGRUSER"]." on ".($amp_conf["ASTMANAGERHOST"] ?? "localhost"));
	  }
	}
}

function dictate_del($ext) {
	global $astman;
	global $amp_conf;

	// Limpia el árbol cuando se elimina el usuario
  if ($astman) {
    $astman->database_deltree("AMPUSER/$ext/dictate");
  } else {
    fatal("Cannot connect to Asterisk Manager as user ".$amp_conf["AMPMGRUSER"]." on ".($amp_conf["ASTMANAGERHOST"] ?? "localhost"));
  }
}

?>
