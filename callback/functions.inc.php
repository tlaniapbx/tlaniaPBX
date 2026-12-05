<?php /* $Id */
/*
 * Tlania PBX
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Modified by Tlania: product name changed to Tlania; comments translated to Spanish; ported to PHP 8.5 and Asterisk 24; security and SQL fixes.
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
// devuelve un arreglo asociativo con las claves 'destination' y 'description'
function callback_destinations() {
	//obtener la lista de meetmes
	$results = callback_list();

	// devuelve un arreglo asociativo con el destino y la descripción
	if (isset($results)) {
		foreach($results as $result){
				$extens[] = array('destination' => 'callback,'.$result['callback_id'].',1', 'description' => $result['description']);
		}
		return $extens;
	} else {
		return null;
	}
}

function callback_getdest($exten) {
	return array('callback,'.$exten.',1');
}

function callback_getdestinfo($dest) {
	global $active_modules;
	if (substr(trim($dest),0,9) == 'callback,') {
		$exten = explode(',',$dest);
		$exten = $exten[1];
		$thisexten = callback_get($exten);
		if (empty($thisexten)) {
			return array();
		} else {
			//$type = isset($active_modules['announcement']['type'])?$active_modules['announcement']['type']:'setup';
			return array('description' => sprintf(__("Callback: %s"),$thisexten['description']),
			             'edit_url' => 'config.php?display=callback&itemid='.urlencode($exten),
								  );
		}
	} else {
		return false;
	}
}

function callback_check_destinations($dest=true) {
	global $active_modules, $db;

	$destlist = array();
	if (is_array($dest) && empty($dest)) {
		return $destlist;
	}
	$sql = "SELECT callback_id, destination, description FROM callback ";
	if ($dest !== true) {
		$sql .= "WHERE destination in ('".implode("','",array_map(array($db,'escapeSimple'),(array)$dest))."')";
	}
	$results = sql($sql,"getAll",DB_FETCHMODE_ASSOC);

	$type = isset($active_modules['callback']['type'])?$active_modules['callback']['type']:'setup';

	foreach ($results as $result) {
		$thisdest = $result['destination'];
		$thisid   = $result['callback_id'];
		$destlist[] = array(
			'dest' => $thisdest,
			'description' => sprintf(__("Callback: %s"),$result['description']),
			'edit_url' => 'config.php?display=callback&type='.$type.'&itemid='.urlencode($thisid),
		);
	}
	return $destlist;
}

function callback_change_destination($old_dest, $new_dest) {
	callback_db_query('UPDATE callback SET destination = ? WHERE destination = ?', array($new_dest, $old_dest));
}

/* Ejecuta una sentencia parametrizada (marcadores "?" de PEAR DB) y se detiene ante errores
   como lo hace sql(). $type es "query" o "getRow". */
function callback_db_query($sql, $params, $type = 'query') {
	global $db;
	if ($type == 'getRow') {
		$results = $db->getRow($sql, $params, DB_FETCHMODE_ASSOC);
	} else {
		$results = $db->query($sql, $params);
	}
	if (DB::IsError($results)) {
		die_tlaniapbx($results->getDebugInfo() . "SQL - <br /> $sql");
	}
	return $results;
}

/* Valores de columna de un POST del formulario de callback. El destino es el campo llamado
   goto0 (convención de drawselects); una descripción vacía toma ese valor. */
function callback_post_values($post) {
	$vals = array();
	foreach (array('description', 'callbacknum', 'deptname', 'sleep') as $key) {
		$vals[$key] = isset($post[$key]) ? $post[$key] : '';
	}
	// sleep es una columna INT: un retraso vacío o no numérico es 0 (el STRICT_TRANS_TABLES
	// predeterminado de MariaDB rechaza '' en lugar de guardar 0)
	$vals['sleep'] = callback_system_safe_sleep($vals['sleep']);
	$goto = isset($post['goto0']) ? $post['goto0'] : '';
	$vals['destination'] = ($goto != '' && isset($post[$goto])) ? $post[$goto] : '';
	if (empty($vals['description'])) {
		$vals['description'] = $vals['destination'];
	}
	return $vals;
}


/* Caracteres permitidos en los valores que se pasan al comando System() del callback:
   dígitos, letras y los símbolos marcables para el número a llamar, puntos
   para el destino contexto.extensión.prioridad. Todo lo demás, incluidos los
   metacaracteres de shell y de dialplan, se elimina. El dialplan filtra los
   valores en tiempo de ejecución con la misma lista blanca mediante FILTER(). */
function callback_system_safe_chars($value) {
	return preg_replace('/[^0-9A-Za-z+*#.\-]/', '', (string)$value);
}

/* Retraso del callback en segundos tal como se pasa al comando System() del callback:
   solo dígitos; los valores vacíos o hostiles se convierten en 0. */
function callback_system_safe_sleep($value) {
	$sleep = preg_replace('/[^0-9]/', '', (string)$value);
	return ($sleep === '') ? '0' : $sleep;
}

/* 	Genera el dialplan del callback
	Lo llamamos con retrieve_conf
*/
function callback_get_config($engine) {
	global $ext;  // ¿es esta la mejor forma de pasar esto?
	global $amp_conf;
	switch($engine) {
		case "asterisk":
			$timelist = callback_list();
			if(is_array($timelist)) {
				foreach($timelist as $item) {
					//$thisitem = callback_get(ltrim($item['callback_id']));
					// agregar dialplan
					
					// usar callbacknum si está disponible; de lo contrario usar cidnum
					$callback_num = (empty($item['callbacknum']) ? '${CALLERID(number)}' : callback_system_safe_chars($item['callbacknum']));
					$ext->add('callback', $item['callback_id'], '', new ext_setvar("CALL",$callback_num));
					
					//sustituir las comas por puntos para que las variables del dialplan de asterisk funcionen
					$callback_destination = callback_system_safe_chars(str_replace(",",".",$item['destination']));
					$ext->add('callback', $item['callback_id'], '', new ext_setvar("DESTINATION",$callback_destination));
					
					// establecer el tiempo de espera
					$sleep = callback_system_safe_sleep(empty($item['sleep']) ? '0' : $item['sleep']);
					$ext->add('callback', $item['callback_id'], '', new ext_setvar("SLEEP",$sleep));
					
					// lanzar el script de callback; se ejecuta en segundo plano (&) para poder colgar
					// CALL puede contener en tiempo de ejecución el número de CID dado por quien llama, por lo que se filtra
					// con la lista blanca de callback_system_safe_chars() justo donde se construyen
					// los argumentos de System() (mismo enfoque que usa el módulo fax)
					$ext->add('callback', $item['callback_id'], '', new ext_system((empty($amp_conf['ASTVARLIBDIR']) ? '/var/lib/asterisk' : $amp_conf['ASTVARLIBDIR']).'/bin/callback ${FILTER(0-9a-zA-Z+*#,${CALL})} ${DESTINATION} ${SLEEP} &'));
					
					//colgar
					$ext->add('callback', $item['callback_id'], '', new ext_hangup(''));
				}
				
			}
		break;
	}
}

//obtener las extensiones meetme existentes
function callback_list() {
	$results = sql("SELECT * FROM callback","getAll",DB_FETCHMODE_ASSOC);
	if(is_array($results)){
		foreach($results as $result){
			// verificar si hay una coincidencia de departamento para el usuario AMP actual.
			if (checkDept($result['deptname'])){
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

function callback_get($id){
	//obtener todas las variables del meetme
	$results = callback_db_query('SELECT * FROM callback WHERE callback_id = ?', array($id), 'getRow');
	return $results;
}

function callback_del($id){
	$results = callback_db_query('DELETE FROM callback WHERE callback_id = ?', array($id));
}

function callback_add($post){
	global $db, $amp_conf;
	if(!callback_chk($post))
		return false;
	$v = callback_post_values($post);
	$results = callback_db_query('INSERT INTO callback (description,callbacknum,destination,deptname,sleep) values (?,?,?,?,?)',
		array($v['description'], $v['callbacknum'], $v['destination'], $v['deptname'], $v['sleep']));
	$id = $db->insert_id();
	return($id);
}

function callback_edit($id,$post){
	if(!callback_chk($post))
		return false;
	$v = callback_post_values($post);
	$results = callback_db_query('UPDATE callback SET description = ?, callbacknum = ?, destination = ?, deptname = ?, sleep = ? WHERE callback_id = ?',
		array($v['description'], $v['callbacknum'], $v['destination'], $v['deptname'], $v['sleep'], $id));
}

// asegura que las variables post sean válidas
function callback_chk($post){
	return true;
}
?>
