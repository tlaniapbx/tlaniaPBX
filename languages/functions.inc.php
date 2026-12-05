<?php
/*
 * Tlania PBX
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Modified by Tlania: product name changed to Tlania; comments translated to Spanish; ported to PHP 8.5 and Asterisk 24.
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
function languages_destinations() {
	global $module_page;

	// no tiene sentido apuntar a otro queueprio (y puede ser un bucle infinito)
	if ($module_page == 'languages') {
		return false;
	}

	// devuelve un arreglo asociativo con el destino y la descripción
	foreach (languages_list() as $row) {
		$extens[] = array('destination' => 'app-languages,' . $row['language_id'] . ',1', 'description' => $row['description']);
	}
	return isset($extens)?$extens:null;
}

function languages_getdest($exten) {
	return array('app-languages,'.$exten.',1');
}

function languages_getdestinfo($dest) {
	global $active_modules;

	if (substr(trim($dest),0,14) == 'app-languages,') {
		$exten = explode(',',$dest);
		$exten = $exten[1];
		$thisexten = languages_get($exten);
		if (empty($thisexten)) {
			return array();
		} else {
			$type = isset($active_modules['languages']['type'])?$active_modules['languages']['type']:'setup';
			return array('description' => sprintf(__("Language: %s"),$thisexten['description']),
			             'edit_url' => 'config.php?display=languages&type='.$type.'&extdisplay='.urlencode($exten),
								  );
		}
	} else {
		return false;
	}
}

function languages_get_config($engine) {
	global $ext;
	switch ($engine) {
		case 'asterisk':
			foreach (languages_list() as $row) {
					$ext->add('app-languages',$row['language_id'], '', new ext_noop('Changing Channel to language: '.$row['lang_code'].' ('.$row['description'].')'));
					$ext->add('app-languages',$row['language_id'], '', new ext_setlanguage($row['lang_code']));
					$ext->add('app-languages',$row['language_id'], '', new ext_goto($row['dest']));
			}
		
		break;
	}
}

function languages_hookGet_config($engine) {
	global $ext;
	global $version;
	switch($engine) {
		case "asterisk":
			$priority = 'report';
			if (version_compare($version, "1.4", "ge")) { 
				$ext->splice('macro-user-callerid', 's', $priority,new ext_execif('$["${DB(AMPUSER/${AMPUSER}/language)}" != ""]', 'Set', 'CHANNEL(language)=${DB(AMPUSER/${AMPUSER}/language)}'));
			} else {
				$ext->splice('macro-user-callerid', 's', $priority,new ext_execif('$["${DB(AMPUSER/${AMPUSER}/language)}" != ""]', 'Set', 'LANGUAGE()=${DB(AMPUSER/${AMPUSER}/language)}'));
			}
			
			$routes=languages_incoming_get();
			foreach($routes as $current => $route){
				if($route['extension']=='' && $route['cidnum']){//solo callerID
					$extension='s/'.$route['cidnum'];
					$context=$route['pricid']?'ext-did-0001':'ext-did-0002';
				}else{
					if(($route['extension'] && $route['cidnum'])||($route['extension']=='' && $route['cidnum']=='')){//callerid+did / cualquiera/cualquiera
						$context='ext-did-0001';
					}else{//solo did
						$context='ext-did-0002';
					}
					$extension=($route['extension']!=''?$route['extension']:'s').($route['cidnum']==''?'':'/'.$route['cidnum']);
				}
				if(version_compare($version, "1.4", "ge")){ 
					$ext->splice($context, $extension, 1, new ext_setvar('CHANNEL(language)',$route['language']));
				}else{
					$ext->splice($context, $extension, 1, new ext_setvar('LANGUAGE',$route['language']));
				}
		}
		break;
	}
}

/**  Obtiene una lista de todos los idiomas
 */
function languages_list() {
	global $db;
	$sql = "SELECT language_id, description, lang_code, dest FROM languages ORDER BY description ";
	$results = $db->getAll($sql, DB_FETCHMODE_ASSOC);
	if(DB::IsError($results)) {
		die_tlaniapbx($results->getMessage()."<br><br>Error selecting from languages");	
	}
	return $results;
}

function languages_get($language_id) {
	global $db;
	$sql = "SELECT language_id, description, lang_code, dest FROM languages WHERE language_id = ".$db->escapeSimple($language_id);
	$row = $db->getRow($sql, DB_FETCHMODE_ASSOC);
	if(DB::IsError($row)) {
		die_tlaniapbx($row->getMessage()."<br><br>Error selecting row from languages");	
	}
	
	return $row;
}

function languages_add($description, $lang_code, $dest) {
	global $db, $amp_conf;
	$sql = "INSERT INTO languages (description, lang_code, dest) VALUES (".
		"'".$db->escapeSimple($description)."', ".
		"'".$db->escapeSimple($lang_code)."', ".
		"'".$db->escapeSimple($dest)."')";
	$result = $db->query($sql);
	if(DB::IsError($result)) {
		die_tlaniapbx($result->getMessage().$sql);
	}
	$id = $db->insert_id();
	return($id);
}

function languages_delete($language_id) {
	global $db;
	$sql = "DELETE FROM languages WHERE language_id = ".$db->escapeSimple($language_id);
	$result = $db->query($sql);
	if(DB::IsError($result)) {
		die_tlaniapbx($result->getMessage().$sql);
	}
}

function languages_edit($language_id, $description, $lang_code, $dest) { 
	global $db;
	$sql = "UPDATE languages SET ".
		"description = '".$db->escapeSimple($description)."', ".
		"lang_code = '".$db->escapeSimple($lang_code)."', ".
		"dest = '".$db->escapeSimple($dest)."' ".
		"WHERE language_id = ".$db->escapeSimple($language_id);
	$result = $db->query($sql);
	if(DB::IsError($result)) {
		die_tlaniapbx($result->getMessage().$sql);
	}
}

function languages_configpageinit($pagename) {
	global $currentcomponent;

	$action = isset($_REQUEST['action'])?$_REQUEST['action']:null;
	$extdisplay = isset($_REQUEST['extdisplay'])?$_REQUEST['extdisplay']:null;
	$extension = isset($_REQUEST['extension'])?$_REQUEST['extension']:null;
	$tech_hardware = isset($_REQUEST['tech_hardware'])?$_REQUEST['tech_hardware']:null;

	// Solo queremos enganchar las páginas 'users' o 'extensions'.
	if ($pagename != 'users' && $pagename != 'extensions') 
		return true;
	// En un usuario 'nuevo', 'tech_hardware' está establecido y no hay extensión. Engancharse a la página.
	if ($tech_hardware != null || $pagename == 'users') {
		language_applyhooks();
		$currentcomponent->addprocessfunc('languages_configprocess', 8);
	} elseif ($action=="add") {
		// No necesitamos mostrar nada en un 'add', pero sí manejar los datos devueltos.
		$currentcomponent->addprocessfunc('languages_configprocess', 8);
	} elseif ($extdisplay != '') {
		// Ahora estamos viendo una extensión, así que hay que mostrar _y_ procesar.
		language_applyhooks();
		$currentcomponent->addprocessfunc('languages_configprocess', 8);
	}
}

function language_applyhooks() {
	global $currentcomponent;

	// Agregar la función 'process': se llama cuando se carga la página, para engancharse a 
	// mostrar cosas en la página.
	$currentcomponent->addguifunc('languages_configpageload');
}

// Esto se llama antes de mostrar realmente la página, así que podemos usar addguielem().
function languages_configpageload() {
	global $currentcomponent;

	// Inicializar variables desde $_REQUEST[]
	$action = isset($_REQUEST['action'])?$_REQUEST['action']:null;
	$extdisplay = isset($_REQUEST['extdisplay'])?$_REQUEST['extdisplay']:null;
	
	// No mostrar esto si está en una página de 'Esta extensión ha sido eliminada'.
	if ($action != 'del') {
		$langcode = languages_user_get($extdisplay);

		$section = __('Language');
		$msgInvalidLanguage = __('Please enter a valid Language Code');
		$currentcomponent->addguielem($section, new gui_textbox('langcode', $langcode, __('Language Code'), __('This will cause all messages and voice prompts to use the selected language if installed.'), "!isFilename()", $msgInvalidLanguage, true));
	}
}

function languages_configprocess() {
	//crear variables a partir de la solicitud
	$action = isset($_REQUEST['action'])?$_REQUEST['action']:null;
	$ext = isset($_REQUEST['extdisplay'])?$_REQUEST['extdisplay']:null;
	$extn = isset($_REQUEST['extension'])?$_REQUEST['extension']:null;
	$langcode = isset($_REQUEST['langcode'])?$_REQUEST['langcode']:null;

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
			languages_user_update($extdisplay, $langcode);
		}
	} elseif ($action == "del") {
		languages_user_del($extdisplay);
	}
}

function languages_user_get($xtn) {
	global $astman;

	// Recuperar de ASTDB la configuración de idioma de este usuario
	$langcode = $astman->database_get("AMPUSER",$xtn."/language");

	return $langcode;
}

function languages_user_update($ext, $langcode) {
	global $astman;
	// Actualizar las configuraciones en ASTDB
	$astman->database_put("AMPUSER",$ext."/language",$langcode);
}

function languages_user_del($ext) {
	global $astman;

	// Limpiar el árbol cuando se elimina el usuario
	$astman->database_deltree("AMPUSER/$ext/language");
}

	//configuración de idioma de la ruta entrante
function languages_hook_core($viewing_itemid, $target_menuid){
	$extension	= isset($_REQUEST['extension'])		? $_REQUEST['extension']	:'';
	$cidnum		= isset($_REQUEST['cidnum'])		? $_REQUEST['cidnum']		:'';
	$extdisplay	= isset($_REQUEST['extdisplay'])	? $_REQUEST['extdisplay']	:'';
	$action		= isset($_REQUEST['action'])		? $_REQUEST['action']		:'';
	$language	= isset($_REQUEST['language'])		? $_REQUEST['language']		:'';
	//establecer $extension, $cidnum si aún no los tenemos
	if(!$extension && !$cidnum){
		$opts		= explode('/', $extdisplay);
		$extension	= $opts['0'];
		$cidnum		= isset($opts['1']) ? $opts['1'] : '';
	}else{
		$extension 	= $extension;
		$cidnum		= $cidnum;
	}
	
	// La barra de acciones envía action=delete al eliminar la ruta entrante.
	if($action == 'delete' && $target_menuid == 'did'){
		$action = 'delIncoming';
	}
	if($action=='delIncoming'){
		// se borra la ruta eliminada (extdisplay), no los campos del formulario enviado
		$opts = explode('/', $extdisplay, 2);
		languages_incoming_delete($opts[0], isset($opts[1]) ? $opts[1] : '');
	//actualizar si tenemos información suficiente
	}elseif($action == 'edtIncoming' || ( $extension != '' || $cidnum != '') && $language != ''){
		languages_incoming_update($language=$language,$extension,$cidnum);
	}
	$html = '';
	if ($target_menuid == 'did'){
		$html.='<tr><td colspan="2"><h5>'.__("Language").'</h5></td></tr>';
		$html.='<tr><td><a href="#" class="info">'.__('Language').'<span>'.__("Allows you to set the language for this DID.").'</span></a></td>';
		$html.='<td><input type="text" tabindex="{tabindex}" class="input w100" name="language" value="'.languages_incoming_get($extension,$cidnum).'"></td></tr>';
	}
	return $html;
}

function languages_incoming_get($extension=null,$cidnum=null){
	global $db;
	if($extension || $cidnum || (isset($_REQUEST['extdisplay']) && $_REQUEST['extdisplay']=='/') || (isset($_REQUEST['display']) && $_REQUEST['display']=='did')){
		$sql='SELECT language FROM language_incoming WHERE extension = ? AND cidnum = ?';
		$lang=$db->getOne($sql, array($extension, $cidnum));
	}else{
		$sql='SELECT language_incoming.*,incoming.pricid FROM language_incoming, incoming WHERE language_incoming.cidnum=incoming.cidnum and language_incoming.extension=incoming.extension';
		$lang=$db->getAll($sql, DB_FETCHMODE_ASSOC);
	}
	return $lang;
}

function languages_incoming_update($language=null,$extension=null,$cidnum=null){
	global $db;
	$sql='DELETE FROM language_incoming WHERE extension = ? AND cidnum = ?';
	$db->query($sql,array($extension,$cidnum));
	if(isset($language) && $language!=''){//no hace falta guardar un registro si no se está estableciendo el idioma
		$sql='INSERT INTO language_incoming (extension,cidnum,language) VALUES (?, ?, ?)';
		$db->query($sql,array($extension,$cidnum,$language));
	};
}

function languages_incoming_delete($extension=null,$cidnum=null){
	global $db;
	$sql='DELETE FROM language_incoming WHERE extension = ? AND cidnum = ?';
	$db->query($sql,array($extension,$cidnum));
}

function languages_check_destinations($dest=true) {
	global $active_modules;

	$destlist = array();
	if (is_array($dest) && empty($dest)) {
		return $destlist;
	}
	$sql = "SELECT language_id, dest, description FROM languages ";
	if ($dest !== true) {
		$sql .= "WHERE dest in ('".implode("','",$dest)."')";
	}
	$results = sql($sql,"getAll",DB_FETCHMODE_ASSOC);

	$type = isset($active_modules['languages']['type'])?$active_modules['languages']['type']:'setup';

	foreach ($results as $result) {
		$thisdest = $result['dest'];
		$thisid   = $result['language_id'];
		$destlist[] = array(
			'dest' => $thisdest,
			'description' => sprintf(__("Language Change: %s"),$result['description']),
			'edit_url' => 'config.php?display=languages&type='.$type.'&extdisplay='.urlencode($thisid),
		);
	}
	return $destlist;
}

function languages_change_destination($old_dest, $new_dest) {
	$sql = 'UPDATE languages SET dest = "' . $new_dest . '" WHERE dest = "' . $old_dest . '"';
	sql($sql, "query");
}
?>
