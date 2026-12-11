<?php
if (!defined('TLANIAPBX_IS_AUTH')) { die('No direct script access allowed'); }

// El lote predeterminado se guarda como «Default Lot» (install.php); solo se traduce al mostrarlo.
function parking_lot_label($name) {
	return $name === 'Default Lot' ? _dgettext('parking', 'Default Lot') : $name;
}

/** parking_check_extensions
 * Short callback del registro de extensiones
 * Long callback que comprueba conflictos en las extensiones que se le pasan
 * o, si se le pasa true booleano, lista todas las extensiones generadas por este módulo.
 */
function parking_check_extensions($exten=true) {
	$extenlist = array();
	if (is_array($exten) && empty($exten)) {
		return $extenlist;
	}

	$lots = parking_get('all');
	foreach ($lots as $id => $lot) {
		$parkext 	= $lot['parkext'];
		// (int): un lote guardado con parkpos vacío o no numérico hacía que PHP 8 lanzara
		// un TypeError aquí y abortara retrieve_conf (Apply Config)
		$parkpos1	= (int)$lot['parkpos'];
		$parkpos2	= $parkpos1 + (int)$lot['numslots'] - 1;

		if (!is_array($exten) || in_array($parkext, $exten)) {
			$extenlist[$parkext]['description'] = sprintf(__("ParkPlus: ParkCall %s"), parking_lot_label($lot['name']));
			$extenlist[$parkext]['status'] = __('INUSE');
			$extenlist[$parkext]['edit_url'] = 'config.php?display=parking&extdisplay=' . $id;
		}

		for($thisexten = $parkpos1; $thisexten <= $parkpos2; $thisexten++) {
			if (is_array($exten) && !in_array($thisexten, $exten)) {
				continue;
			}
			$extenlist[$thisexten]['description'] = sprintf(__("ParkPlus: PickupSlot %s"),parking_lot_label($lot['name']));
			$extenlist[$thisexten]['status'] = __('INUSE');
			$extenlist[$thisexten]['edit_url'] = 'config.php?display=parking&extdisplay=' . $id;
		}
	}
	return $extenlist;
}

/** parking_recordings_usage
 * Short callback de uso de grabaciones de este módulo
 * Long callback al módulo recordings que proporciona una lista de URLs y descripciones
 * de las configuraciones que usan el ID de grabación dado, o un arreglo vacío si el ID
 * no lo usa este módulo.
 *
 * @author Philippe Lindheimer
 * @param int
 * @return array
 */
function parking_recordings_usage($recording_id) {
	global $active_modules;

	$results = sql("SELECT `id`, `parkext`, `name` FROM `parkplus` WHERE `announcement_id` = '$recording_id'","getAll",DB_FETCHMODE_ASSOC);
	if (empty($results)) {
		return array();
	} else {
		foreach ($results as $result) {
			$usage_arr[] = array(
				'url_query' => 'config.php?display=parking&extdisplay='.urlencode($result['id']),
				'description' => sprintf(__("Parking Lot: %s (%s)"),parking_lot_label($result['name']), $result['parkext']),
			);
		}
		return $usage_arr;
	}
}

/** parking_check_destinations
 * Short callback del registro de destinos
 * Long callback que lista todas las configuraciones de este módulo que usan cualquiera de los destinos
 * que se le pasan, que puede ser un destino o un arreglo de destinos, o, si es true
 * booleano, devuelve todas las instancias del módulo que usan algún destino y cuáles.
 *
 * @author Philippe Lindheimer
 * @param mixed
 * @return array
 */
function parking_check_destinations($dest=true) {
	global $active_modules;

	$destlist = array();
	if (is_array($dest) && empty($dest)) {
		return $destlist;
	}
	$sql = "SELECT id, parkext, dest, name FROM parkplus ";
	if ($dest !== true) {
		$sql .= "WHERE dest in ('".implode("','",$dest)."')";
	}
	$results = sql($sql,"getAll",DB_FETCHMODE_ASSOC);

	foreach ($results as $result) {
		$thisdest = $result['dest'];
		$thisid   = $result['id'];
		$destlist[] = array(
			'dest' => $thisdest,
			'description' => sprintf(__("Parking Lot: %s (%s)"),parking_lot_label($result['name']),$result['parkext']),
			'edit_url' => 'config.php?display=parking&extdisplay='.urlencode($thisid),
		);
	}
	return $destlist;
}

/** parking_change_destinations
 * Short callback para actualizar un destino
 * Long callback que, dados dos destinos, reemplaza todas las instancias
 * del primero por el segundo que se usen en este módulo.
 *
 * @author Philippe Lindheimer
 * @param string
 * @param string
 */
function parking_change_destination($old_dest, $new_dest) {
	$sql = 'UPDATE parkplus SET dest = "' . $new_dest . '" WHERE dest = "' . $old_dest . '"';
	sql($sql, "query");
}
