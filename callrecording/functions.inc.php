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
/* TODO:
 *
 * - Agregar forzar grabación en rutas salientes (ver pinssets para un código similar de ejemplo)
 * - Mover las secciones de Extension Recording de core a aquí y agregarlas como hook
 *   ver languages para un código similar de implementación
 * - Mover los macros comunes de core a aquí
 * - Hacer que la funcionalidad de otros módulos sea condicional a que esto exista o, si no es
 *   demasiado complejo, quizás mover parte de su funcionalidad a hooks provistos desde aquí
 */
function callrecording_destinations() {
	global $module_page;

	// no tiene sentido apuntar a otro queueprio (y puede ser un bucle infinito)
	if ($module_page == 'callrecording') {
		return false;
	}

	// devuelve un arreglo asociativo con el destino y la descripción
	foreach (callrecording_list() as $row) {
		$extens[] = array('destination' => 'ext-callrecording,' . $row['callrecording_id'] . ',1', 'description' => $row['description']);
	}
	return isset($extens)?$extens:null;
}

function callrecording_destination_popovers() {
	global $module_page;
	if ($module_page != 'callrecording') {
		$ret['callrecording'] = _dgettext('callrecording','Call Recording');
	} else {
		$ret = array();
	}
	return $ret;
}

function callrecording_getdest($exten) {
	return array('ext-callrecording,'.$exten.',1');
}

function callrecording_getdestinfo($dest) {
	global $active_modules;

	if (substr(trim($dest),0,18) == 'ext-callrecording,') {
		$exten = explode(',',$dest);
		$exten = $exten[1];
		$thisexten = callrecording_get($exten);
		if (empty($thisexten)) {
			return array();
		} else {
			$type = isset($active_modules['callrecording']['type'])?$active_modules['callrecording']['type']:'setup';
			return array('description' => sprintf(__("Call Recording: %s"),$thisexten['description']),
			             'edit_url' => 'config.php?display=callrecording&type='.$type.'&extdisplay='.urlencode($exten),
								  );
		}
	} else {
		return false;
	}
}

function callrecording_get_config($engine) {
	global $ext;
	switch ($engine) {
		case 'asterisk':
      $context = 'ext-callrecording';
			foreach (callrecording_list() as $row) {
				$ext->add($context, $row['callrecording_id'], '', new ext_noop_trace('Call Recording: [' . $row['callrecording_mode'] . '] Event'));
        switch ($row['callrecording_mode']) {
        case 'force':
          $ext->add($context, $row['callrecording_id'], '', new ext_gosub('1','s','sub-record-check','force,${FROM_DID},always'));
        break;
        case 'delayed':
				  $ext->add($context, $row['callrecording_id'], '', new ext_set('__REC_POLICY_MODE','always'));
        break;
        case 'never':
          $ext->add($context, $row['callrecording_id'], '', new ext_gosub('1','s','sub-record-cancel'));
				  $ext->add($context, $row['callrecording_id'], '', new ext_set('__REC_POLICY_MODE','never'));
        break;
        default: // permitido
          $ext->add($context, $row['callrecording_id'], '', new ext_execif('$["${REC_POLICY_MODE}"="never"]','Set','__REC_POLICY_MODE='));
        break;
        }
				$ext->add($context, $row['callrecording_id'], '', new ext_goto($row['dest']));
			}
		
		break;
	}
}

function callrecording_dpmode_helper($mode, $context, $extension, $pri='1') {
	global $ext;

	// Son splices, por lo que "apilan en reversa" y terminan en orden opuesto
	//
	switch ($mode) {
	case 'force':
		$ext->splice($context, $extension, $pri, new ext_gosub('1','s','sub-record-check','force,${EXTEN},always'));
	break;
	case 'delayed':
		$ext->splice($context, $extension, $pri, new ext_set('__REC_POLICY_MODE','always'));
	break;
	case 'never':
		$ext->splice($context, $extension, $pri, new ext_set('__REC_POLICY_MODE','never'));
		$ext->splice($context, $extension, $pri, new ext_gosub('1','s','sub-record-cancel'));
	break;
	default: // permitido
		// Nada que hacer aquí, ya que es una ruta entrante y es lo primero que se ejecuta
	break;
	}
	$ext->splice($context, $extension, $pri, new ext_noop_trace('Call Recording: [' . $mode . '] Event'));
}

function callrecording_hookGet_config($engine) {
	global $ext;
	global $version;
	switch($engine) {
		case "asterisk":
			
			// Grabaciones forzadas de rutas entrantes
			$routes=callrecording_display_get('did');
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
				callrecording_dpmode_helper($route['callrecording'], $context, $extension, $pri='1');
			}

			// Grabaciones forzadas de rutas salientes
			$routes=callrecording_display_get('routing');
			// obtener el lugar donde hacer el splice
			foreach($routes as $current => $route){
				$context = 'outrt-'.$route['route_id'];
				$patterns = core_routing_getroutepatternsbyid($route['route_id']);
				foreach ($patterns as $pattern) {
					$fpattern = core_routing_formatpattern($pattern);
					$extension = $fpattern['dial_pattern'];
					callrecording_dpmode_helper($route['callrecording'], $context, $extension, $pri='1');
				}
			}
		break;
	}
}

/**  Obtiene una lista de todos los callrecording
 */
function callrecording_list() {
	global $db;
	$sql = "SELECT callrecording_id, description, callrecording_mode, dest FROM callrecording ORDER BY description ";
	$results = $db->getAll($sql, DB_FETCHMODE_ASSOC);
	if(DB::IsError($results)) {
		die_tlaniapbx($results->getMessage()."<br><br>Error selecting from callrecording");	
	}
	return $results;
}

function callrecording_get($callrecording_id) {
	global $db;
	$sql = "SELECT callrecording_id, description, callrecording_mode, dest FROM callrecording WHERE callrecording_id = ".$db->escapeSimple($callrecording_id);
	$row = $db->getRow($sql, DB_FETCHMODE_ASSOC);
	if(DB::IsError($row)) {
		die_tlaniapbx($row->getMessage()."<br><br>Error selecting row from callrecording");	
	}
	
	return $row;
}

function callrecording_add($description, $callrecording_mode, $dest) {
	global $db;
	global $amp_conf;
	$sql = "INSERT INTO callrecording (description, callrecording_mode, dest) VALUES (".
		"'".$db->escapeSimple($description)."', ".
		"'".$db->escapeSimple($callrecording_mode)."', ".
		"'".$db->escapeSimple($dest)."')";
	$result = $db->query($sql);
	if(DB::IsError($result)) {
		die_tlaniapbx($result->getMessage().$sql);
	}
	$id = $db->insert_id();
	return($id);
}

function callrecording_delete($callrecording_id) {
	global $db;
	$sql = "DELETE FROM callrecording WHERE callrecording_id = ".$db->escapeSimple($callrecording_id);
	$result = $db->query($sql);
	if(DB::IsError($result)) {
		die_tlaniapbx($result->getMessage().$sql);
	}
}

function callrecording_edit($callrecording_id, $description, $callrecording_mode, $dest) { 
	global $db;
	$sql = "UPDATE callrecording SET ".
		"description = '".$db->escapeSimple($description)."', ".
		"callrecording_mode = '".$db->escapeSimple($callrecording_mode)."', ".
		"dest = '".$db->escapeSimple($dest)."' ".
		"WHERE callrecording_id = ".$db->escapeSimple($callrecording_id);
	$result = $db->query($sql);
	if(DB::IsError($result)) {
		die_tlaniapbx($result->getMessage().$sql);
	}
}

function callrecording_hook_core($viewing_itemid, $target_menuid){
    global $tabindex;

	switch ($target_menuid) {
	case 'did':
		$extension	= isset($_REQUEST['extension'])		? $_REQUEST['extension']	:'';
		$cidnum		= isset($_REQUEST['cidnum'])		? $_REQUEST['cidnum']		:'';
		$extdisplay	= isset($_REQUEST['extdisplay'])	? $_REQUEST['extdisplay']	:'';
		$action		= isset($_REQUEST['action'])		? $_REQUEST['action']		:'';
		$callrecording	= isset($_REQUEST['callrecording'])		? $_REQUEST['callrecording']		:'';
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
		if($action == 'delete'){
			$action = 'delIncoming';
		}
		if($action=='delIncoming'){
			// se borra la ruta eliminada (extdisplay), no los campos del formulario enviado
			$opts = explode('/', $extdisplay, 2);
			callrecording_display_delete('did', $opts[0], isset($opts[1]) ? $opts[1] : '');
		//actualizar si tenemos información suficiente
		}elseif($action == 'edtIncoming' || ( $extension != '' || $cidnum != '') && $callrecording != ''){
			callrecording_display_update('did',$callrecording,$extension,$cidnum);
		}
		$callrecording = callrecording_display_get($target_menuid, $extension,$cidnum);
	break;

	case 'routing':
		$route_id	= isset($_REQUEST['route_id']) ? $_REQUEST['route_id'] : (isset($_REQUEST['extdisplay']) ? $_REQUEST['extdisplay'] : '');
		if (!empty($_SESSION['callrecordingAddRoute'])) {
			$callrecording = $_SESSION['callrecordingAddRoute'];
		} else {
			$callrecording = callrecording_display_get($target_menuid, $route_id);
		}
	break;
	}
	$html = '';
	if ($target_menuid == 'did' || $target_menuid == 'routing') {
        global $tabindex;
		if ($target_menuid == 'did') {
			$html.='<tr><td colspan="2"><h5>'.__("Call Recording").'</h5></td></tr>';
		}
        $html.='<tr><td><a href="#" class="info">'.__('Call Recording').'<span>'.__("Controls or overrides the call recording behavior for calls coming into this DID. Allow will honor the normal downstream call recording settings. Record on Answer starts recording when the call would otherwise be recorded ignoring any settings that say otherwise. Record Immediately will start recording right away capturing ringing, announcements, MoH, etc. Never will disallow recording regardless of downstream settings.").'</span></a></td>';
        if($tabindex=='') {
		    $html.='<td><select name="callrecording" tabindex="{tabindex}" class="componentSelect">'."\n";
        } else {
		    $html.='<td><select name="callrecording" tabindex="' . ++$tabindex . '" class="componentSelect">'."\n";
        }
        $html.= '<option value=""' . ($callrecording == ''  ? ' SELECTED' : '').'>'.__("Allow")."\n";
        $html.= '<option value="delayed"'. ($callrecording == 'delayed' ? ' SELECTED' : '').'>'.__("Record on Answer")."\n";
        $html.= '<option value="force"'  . ($callrecording == 'force'   ? ' SELECTED' : '').'>'.__("Record Immediately")."\n";
        $html.= '<option value="never"' . ($callrecording == 'never'  ? ' SELECTED' : '').'>'.__("Never")."\n";
        $html.= "</select></td></tr>\n";
	}
	return $html;
}

function callrecording_hookProcess_core($viewing_itemid, $request) {
	switch ($request['display']) {
  case 'routing':
    $action = (isset($request['action']))?$request['action']:null;
    $route_id = $viewing_itemid;
		//dbug("got request for callrecording process for route: $route_id action: $action");
    if (isset($request['Submit']) ) {
      $action = (isset($action))?$action:'editroute';
    }
    // La barra de acciones envía action=delete al eliminar la ruta saliente.
    if ($action == 'delete') {
      $action = 'delroute';
    }
    
    // $action no estará definida en la redirección, pero callrecordingAddRoute sí estará en la sesión
    //
    if (!$action && !empty($_SESSION['callrecordingAddRoute'])) {
      callrecording_adjustroute($route_id,'delayed_insert_route',$_SESSION['callrecordingAddRoute']);
      unset($_SESSION['callrecordingAddRoute']);
    } elseif ($action){
      callrecording_adjustroute($route_id,$action,$request['callrecording']);
    }
    break;
	}
}

function callrecording_adjustroute($route_id,$action,$callrecording='') {
  global $db;
  $dispname = 'routing';
  $route_id = $db->escapeSimple($route_id);
  $callrecording = $db->escapeSimple($callrecording);

	//dbug("in adjustroute with route_id: $route_id, action: $action, callrecording: $callrecording"); 
  switch ($action) {
  case 'delroute':
		callrecording_display_delete($dispname,$route_id);
    break;
  case 'addroute':
    if ($callrecording != '') {
      // aún no tenemos el route_id, todavía no se ha insertado :(, guardarlo en la sesión 
      // y cuando regrese estará disponible en redirect_standard
      $_SESSION['callrecordingAddRoute'] = $callrecording;
    }
    break;
  case 'delayed_insert_route':
		callrecording_display_update($dispname, $callrecording, $route_id);
    break;
  case 'editroute':
		//dbug("in editroute ready to insert dispnam: $dispname, route: $route_id, mode $callrecording");
    if ($callrecording != '') {
			callrecording_display_update($dispname, $callrecording, $route_id);
    } else {
			callrecording_display_delete($dispname,$route_id);
    }
    break;
  }
}

function callrecording_display_get($display, $extension=null,$cidnum=null){
	global $db;

	//dbug("display_get with display: $display, exten $extension, cid $cidnum", $_REQUEST);
	switch ($display) {
	case 'did':
		if($extension || $cidnum || (isset($_REQUEST['extdisplay']) && $_REQUEST['extdisplay']=='/') || (isset($_REQUEST['display']) && $_REQUEST['display']=='did')){
			$sql='SELECT callrecording FROM callrecording_module WHERE display = ? AND extension ';
			$sql .= $extension === null ? "IS NULL" : "= ?";
			$sql .= " AND cidnum ";
			$sql .= $cidnum === null ? "IS NULL" : "= ?";
			$params[] = $display;
			if ($extension !== null) {
				$params[] = $extension;
			}
			if ($cidnum !== null) {
				$params[] = $cidnum;
			}
			//dbug("executing getOne code: $sql", $params);
			$mode=$db->getOne($sql, $params);
			//$mode=$db->getOne($sql, array($display, $extension, $cidnum));
		}else{
			$sql="SELECT callrecording_module.*,incoming.pricid FROM callrecording_module, incoming WHERE callrecording_module.cidnum=incoming.cidnum AND callrecording_module.extension=incoming.extension AND callrecording_module.display = '$display'";
			$mode=$db->getAll($sql, DB_FETCHMODE_ASSOC);
		}
		break;
	case 'routing':
		if($extension) {
			$sql='SELECT callrecording FROM callrecording_module WHERE display = ? AND extension ';
			$sql .= $extension === null ? "IS NULL" : "= ?";
			$params[] = $display;
			if ($extension !== null) {
				$params[] = $extension;
			}
			//dbug("executing getOne code: $sql", $params);
			$mode=$db->getOne($sql, $params);
			//$mode=$db->getOne($sql, array($display, $extension, $cidnum));
		} else {
			$sql="SELECT extension as route_id, callrecording FROM callrecording_module WHERE display = '$display'";
			$mode=$db->getAll($sql, DB_FETCHMODE_ASSOC);
		}
		break;
	}
	return $mode;
}

function callrecording_display_update($display,$recording_code=null,$extension=null,$cidnum=null){
	global $db;
	$sql="DELETE FROM callrecording_module WHERE display = ? AND extension ";
	$sql .= $extension === null ? "IS NULL" : "= ?";
	$sql .= " AND cidnum ";
	$sql .= $cidnum === null ? "IS NULL" : "= ?";
	$params[] = $display;
	if ($extension !== null) {
		$params[] = $extension;
	}
	if ($cidnum !== null) {
		$params[] = $cidnum;
	}
	//dbug("executing delete code: $sql", $params);
	//$db->query($sql,array($display,$extension,$cidnum));
	$db->query($sql, $params);
	if(isset($recording_code) && $recording_code!=''){
		$sql="INSERT INTO callrecording_module (display,extension,cidnum,callrecording) VALUES (?, ?, ?,?)";
		$db->query($sql,array($display,$extension,$cidnum,$recording_code));
	};
}

//NULL se trata aquí como comodín. Por ejemplo, si pasamos un espacio, solo 
//	queremos el que tiene un espacio
function callrecording_display_delete($display,$extension=null,$cidnum=null){
	global $db;
	
	$sql="DELETE FROM callrecording_module WHERE display = ?";
	$data[] = $display;
	
	if ($extension !== null) {
		$sql .= " AND extension = ?";
		$data[] = $extension;
	}
	if ($cidnum !== null) {
		$sql .= " AND cidnum = ?";
		$data[] = $cidnum;
	}
	$db->query($sql,$data);
}

function callrecording_check_destinations($dest=true) {
	global $active_modules;

	$destlist = array();
	if (is_array($dest) && empty($dest)) {
		return $destlist;
	}
	$sql = "SELECT callrecording_id, dest, description FROM callrecording ";
	if ($dest !== true) {
		$sql .= "WHERE dest in ('".implode("','",$dest)."')";
	}
	$results = sql($sql,"getAll",DB_FETCHMODE_ASSOC);

	$type = isset($active_modules['callrecording']['type'])?$active_modules['callrecording']['type']:'setup';

	foreach ($results as $result) {
		$thisdest = $result['dest'];
		$thisid   = $result['callrecording_id'];
		$destlist[] = array(
			'dest' => $thisdest,
			'description' => sprintf(__("Call Recording: %s"),$result['description']),
			'edit_url' => 'config.php?display=callrecording&type='.$type.'&extdisplay='.urlencode($thisid),
		);
	}
	return $destlist;
}

function callrecording_change_destination($old_dest, $new_dest) {
	$sql = 'UPDATE callrecording SET dest = "' . $new_dest . '" WHERE dest = "' . $old_dest . '"';
	sql($sql, "query");
}
?>
