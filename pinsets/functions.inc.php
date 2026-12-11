<?php /* $Id */
/*
 * Tlania PBX
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Modified by Tlania: product name changed to Tlania; comments translated to Spanish; ported to PHP 8.5 and Asterisk 24; bug fixes.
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
// una clase para generar el passwdfile
class pinsets_conf {
	// devuelve un arreglo con los nombres de archivo a escribir
	// archivos con nombre como pinset_N
	var $_pinsets = array();

	private static $obj;

	// Llamada mágica ::create() de TlaniaPBX
	public static function create() {
		if (!isset(self::$obj))
			self::$obj = new pinsets_conf();

		return self::$obj;
	}

	public function __construct() {
		self::$obj = $this;
	}

	function get_filename() {
		$files = array();
		foreach (array_keys($this->_pinsets) as $pinset) {
			$files[] = 'pinset_'.$pinset;
		}
		return $files;
	}

	function addPinsets($setid, $pins) {
		$this->_pinsets[$setid] = $pins;
	}

	// devuelve la salida que va en cada uno de los archivos
	function generateConf($file) {
		$setid = ltrim($file,'pinset_');
		$output = $this->_pinsets[$setid];
		return $output;
	}
}

/* 	Genera los archivos passwd para pinsets
	Lo llamamos con retrieve_conf
 */
function pinsets_get_config($engine) {
	global $ext;  // ¿es esta la mejor forma de pasar esto?
	global $asterisk_conf;

	$pinsets_conf = pinsets_conf::create();

	$allpinsets = pinsets_list(true);
	if(is_array($allpinsets)) {
		foreach($allpinsets as $item) {
			// escribir nuestros propios archivos de lista de pines
			$pinsets_conf->addPinsets($item['pinsets_id'],$item['passwords']);
		}

		// escribir un macro que maneja la autenticación
		$ext->add('macro-pinsets', 's', '', new ext_gotoif('${ARG2} = 1','cdr,1'));
		$ext->add('macro-pinsets', 's', '', new ext_execif('$["${DB(AMPUSER/${AMPUSER}/pinless)}" != "NOPASSWD"]', 'Authenticate',$asterisk_conf['astetcdir'].'/pinset_${ARG1}'));
		$ext->add('macro-pinsets', 's', '', new ext_execif('$["${DB(AMPUSER/${AMPUSER}/pinless)}" != "NOPASSWD"]', 'ResetCDR'));
		// autenticar con la opción de CDR (a)
		$ext->add('macro-pinsets', 'cdr', '', new ext_execif('$["${DB(AMPUSER/${AMPUSER}/pinless)}" != "NOPASSWD"]', 'Authenticate',$asterisk_conf['astetcdir'].'/pinset_${ARG1},a'));
		$ext->add('macro-pinsets', 'cdr', '', new ext_execif('$["${DB(AMPUSER/${AMPUSER}/pinless)}" != "NOPASSWD"]', 'ResetCDR'));
	}

	$usage_list = pinsets_list_usage('routing');
	if (is_array($usage_list) && count($usage_list)) {
		$pinsets = pinsets_list(true) ?: array(); // null cuando no hay PIN sets
		$addtocdr = array();
		foreach ($pinsets as $pinset) {
			$addtocdr[$pinset['pinsets_id']] = $pinset['addtocdr'];
		}
		foreach ($usage_list as $thisroute) {
			$context = 'outrt-'.$thisroute['foreign_id'];
			$patterns = core_routing_getroutepatternsbyid($thisroute['foreign_id']);
			foreach ($patterns as $pattern) {
				$fpattern = core_routing_formatpattern($pattern);
				$exten = $fpattern['dial_pattern'];
				$ext->splice($context, $exten, 1, new ext_macro('pinsets', $thisroute['pinsets_id'].','.($addtocdr[$thisroute['pinsets_id']] ?? '')), 'pinsets');
			}
		}
	}
}

function pinsets_list_usage($dispname=true) {
  $sql = 'SELECT * FROM `pinset_usage`';
  if ($dispname !== true) {
    $sql .= " WHERE `dispname` = '$dispname'";
  }
  return sql($sql,'getAll',DB_FETCHMODE_ASSOC);
}

//obtener las extensiones meetme existentes
function pinsets_list($getAll=false) {
	$results = sql("SELECT * FROM pinsets","getAll",DB_FETCHMODE_ASSOC);
	if(is_array($results)){
		foreach($results as $result){
			// verificar si hay una coincidencia de departamento para el usuario AMP actual.
			if ($getAll || checkDept($result['deptname'])){
				// devolver el destino de dialplan de este elemento y la descripción
				$allowed[] = $result;
			}
		}
	}
	if (isset($allowed)) {
		return $allowed;
	} else {
		return null;
	}
}

function pinsets_get($id){
	$results = sql("SELECT * FROM pinsets WHERE pinsets_id = '$id'","getRow",DB_FETCHMODE_ASSOC);
	return $results;
}

function pinsets_del($id){
	global $amp_conf;

	$filename = $amp_conf['ASTETCDIR'].'/pinset_'.$id;
	if (file_exists($filename)) {
		unlink($filename);
	}
	$results = sql("DELETE FROM pinsets WHERE pinsets_id = '$id'","query");
	$results = sql("DELETE FROM pinset_usage WHERE pinsets_id = '$id'","query");
}

function pinsets_add($post){
	if(!pinsets_chk($post))
		return false;
	extract($post);
	$passwords = pinsets_clean($passwords);
    if(empty($description)) $description = __('Unnamed');
    if(empty($addtocdr)) $addtocdr = 0;
	$results = sql("INSERT INTO pinsets (description,passwords,addtocdr,deptname) values (\"$description\",\"$passwords\",\"$addtocdr\",\"$deptname\")");
}

function pinsets_edit($id,$post){
	if(!pinsets_chk($post))
		return false;
	extract($post);
	$passwords = pinsets_clean($passwords);
    if(empty($description)) $description = __('Unnamed');
    if(empty($addtocdr)) $addtocdr = 0;
	$results = sql("UPDATE pinsets SET description = \"$description\", passwords = \"$passwords\", addtocdr = \"$addtocdr\", deptname = \"$deptname\" WHERE pinsets_id = \"$id\"");
}

// limpiar y eliminar duplicados
function pinsets_clean($passwords) {

	$passwords = explode("\n",$passwords);

	if (!$passwords) {
		$passwords = null;
	}

	foreach (array_keys($passwords) as $key) {
		//recortar
		$passwords[$key] = trim($passwords[$key]);

		// quitar los caracteres inválidos
		$passwords[$key] = preg_replace("/[^0-9#*]/", "", $passwords[$key]);

		// quitar los espacios en blanco
		if ($passwords[$key] == "") unset($passwords[$key]);
	}

	// verificar duplicados y volver a secuenciar
	$passwords = array_values(array_unique($passwords));

	if (is_array($passwords))
		return implode("\n",$passwords);
	else
		return "";
}

// asegura que las variables post sean válidas
function pinsets_chk($post){
	return true;
}

//quita un pinset de una ruta y desplaza la prioridad de todos los pinsets de rutas salientes
function pinsets_adjustroute($route_id,$action,$routepinset='') {
  global $db;
  $dispname = 'routing';
  $route_id = $db->escapeSimple($route_id);
  $routepinset = $db->escapeSimple($routepinset);

  switch ($action) {
  case 'delroute':
    sql('DELETE FROM pinset_usage WHERE foreign_id ='.q($route_id)." AND dispname = '$dispname'");
    break;
  case 'addroute':
    if ($routepinset != '') {
      // aún no tenemos el route_id, todavía no se ha insertado :(, guardarlo en la sesión
      // y cuando regrese estará disponible en redirect_standard
      $_SESSION['pinsetsAddRoute'] = $routepinset;
    }
    break;
  case 'delayed_insert_route':
    if ($routepinset != '') {
		sql("INSERT INTO pinset_usage (pinsets_id, dispname, foreign_id) VALUES ($routepinset, '$dispname', '$route_id')");
    }
    break;
  case 'editroute':
    if ($routepinset != '') {
      sql("REPLACE INTO pinset_usage (pinsets_id, dispname, foreign_id) VALUES ($routepinset, '$dispname', '$route_id')");
    } else {
      sql('DELETE FROM pinset_usage WHERE foreign_id ='.q($route_id)." AND dispname = '$dispname'");
    }
    break;
  }
}

// proveer hook para el enrutamiento
function pinsets_hook_core($viewing_itemid, $target_menuid) {
  global $db;

	switch ($target_menuid) {
		case 'routing':
			//crear una selección de pinsets disponibles
			$pinsets = pinsets_list();
      if ($viewing_itemid == '') {
        $selected_pinset = '';
      } else {
        // si esto está establecido, se acaba de agregar, así que sacarlo de la sesión
        if (isset($_SESSION['pinsetsAddRoute']) && $_SESSION['pinsetsAddRoute'] != '') {
          $selected_pinset = $_SESSION['pinsetsAddRoute'];
        } else {
          $selected_pinset = $db->getOne("SELECT pinsets_id FROM pinset_usage WHERE dispname='routing' AND foreign_id='".$db->escapeSimple($viewing_itemid)."'");
          if(DB::IsError($selected_pinset)) {
            die_tlaniapbx($selected_pinset->getMessage());
          }
        }
      }

			$hookhtml = '
        <tr>
          <td><a href="#" class="info">'.__("PIN Set").'<span>'.__('Optional: Select a PIN set to use. If using this option, leave the Route Password field blank.').'</span></a></td>
          <td>
            <select name="pinsets" class="componentSelect" tabindex="{tabindex}">
              <option value="">'.__('None').'</option>
      ';
      if (is_array($pinsets)) {
        foreach($pinsets as $item) {
          $selected = $selected_pinset == $item['pinsets_id'] ? 'selected' : '';
          $hookhtml .= "<option value={$item['pinsets_id']} ".$selected.">{$item['description']}</option>";
        }
      }
      $hookhtml .= '
						</select>
					</td>
				</tr>
			';
      return $hookhtml;
    break;
    default:
      return false;
    break;
  }
}

function pinsets_hookProcess_core($viewing_itemid, $request) {

	// Registrar las selecciones de hook hechas por los módulos destino
	// Los agregaremos a la columna "used_by" del pinset con el formato <targetmodule>_<viewing_itemid>
	// varios destinos podrían seleccionar un solo pinset, así que se separan con coma

	// esta es realmente una pésima forma de guardar las cosas.
	// Cualquier módulo enganchado por pinsets al enviarse hará que se reescriban todos los campos "used_by"
	switch ($request['display']) {
  case 'routing':
    $action = (isset($request['action']))?$request['action']:null;
    $route_id = $viewing_itemid;
    if (isset($request['Submit']) ) {
      $action = (isset($action))?$action:'editroute';
    }
    // La barra de acciones envía action=delete al eliminar la ruta saliente.
    if ($action == 'delete') {
      $action = 'delroute';
    }

    // $action no estará definida en la redirección, pero pinsetsAddRoute sí estará en la sesión
    //
    if (!$action && isset($_SESSION['pinsetsAddRoute']) && $_SESSION['pinsetsAddRoute'] != '') {
      pinsets_adjustroute($route_id,'delayed_insert_route',$_SESSION['pinsetsAddRoute']);
      unset($_SESSION['pinsetsAddRoute']);
    } elseif ($action){
      pinsets_adjustroute($route_id,$action,$request['pinsets']);
    }
    break;
	}
}
?>
