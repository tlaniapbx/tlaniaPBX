<?php
if (!defined('TLANIAPBX_IS_AUTH')) { die('No direct script access allowed'); }

/************************************************************************************************************
 * Engancha Extensions/Users para permitir que una extensión indique si la cola debe ignorar su información de estado
 * cuando actúa como miembro de cola (Agente).
 */
function queues_get_qnostate($exten) {
	global $astman;
	global $amp_conf;

	// Recuperar de ASTDB la configuración qnostate de este usuario
	if ($astman) {
		$qnostate = $astman->database_get("AMPUSER",$exten."/queues/qnostate");
	} else {
		fatal("Cannot connect to Asterisk Manager as user ".$amp_conf["AMPMGRUSER"]." on ".($amp_conf["ASTMANAGERHOST"] ?? "localhost"));
	}

	// Si está en blanco, establecerlo en 'usestate'
	return ($qnostate == 'ignorestate' ? $qnostate : 'usestate');
}

function queues_set_qnostate($exten,$qnostate) {
	global $astman;
	global $amp_conf;
	
	// Actualizar los ajustes en ASTDB
	if ($astman) {
		$astman->database_put("AMPUSER",$exten."/queues/qnostate",$qnostate);
	} else {
		fatal("Cannot connect to Asterisk Manager as user ".$amp_conf["AMPMGRUSER"]." on ".($amp_conf["ASTMANAGERHOST"] ?? "localhost"));
	}
}

function queues_applyhooks() {
	global $currentcomponent;

    $currentcomponent->addoptlistitem('qnostate', 'usestate', _dgettext('queues','Use State'));
    $currentcomponent->addoptlistitem('qnostate', 'ignorestate',_dgettext('queues','Ignore State'));
	$currentcomponent->setoptlistopts('qnostate', 'sort', false);

	// Agregar la función 'process': se invoca cuando se carga la página, para engancharse a
	// la visualización de contenido en la página.
	$currentcomponent->addguifunc('queues_configpageload',9);

}

// Esto se invoca antes de mostrar realmente la página, por lo que podemos usar addguielem().
function queues_configpageload() {
	global $currentcomponent;

	// Inicializar variables desde $_REQUEST[]
	$action = isset($_REQUEST['action'])?$_REQUEST['action']:null;
    $extdisplay = isset($_REQUEST['extdisplay'])?$_REQUEST['extdisplay']:null;
    $display = isset($_REQUEST['display'])?$_REQUEST['display']:null;
	
	// No mostrar esto si está en una página de 'Esta extensión ha sido eliminada'.
	if ($action != 'del' && $display=='extensions') {

		$qnostate = queues_get_qnostate($extdisplay);

		$section = __('Extension Options');
		$currentcomponent->addguielem($section, 
			new gui_selectbox('qnostate', 
				$currentcomponent->getoptlist('qnostate'), 
				$qnostate, 
				__('Queue State Detection'), 
				__("If this extension is part of a Queue then the Queue will "
				. "attempt to use the user's extension state or device state "
				. "information when determining if this queue member should be "
				. "called. In some uncommon situations such as a Follow-Me with no "
				. "physical device, or some virtual extension scenarios, the "
				. "state information will indicate that this member is not "
				. "available when they are. Setting this to 'Ignore State' will "
				. "make the Queue ignore all state information thus always trying "
				. "to contact this member. Certain side affects can occur when "
				. "this route is taken due to the nature of how Queues handle "
				. "Local channels, such as subsequent transfers will continue to "
				. "show the member as busy until the original call is terminated. "
				. "In most cases, this SHOULD BE set to 'Use State'."), false),2);
	}
}

function queues_configprocess() {
	//crear variables a partir del request
	$action = isset($_REQUEST['action'])?$_REQUEST['action']:null;
	$id = isset($_REQUEST['id'])?$_REQUEST['id']:null;
	$ext = isset($_REQUEST['extdisplay'])?$_REQUEST['extdisplay']:null;
	$extn = isset($_REQUEST['extension'])?$_REQUEST['extension']:null;
	$qnostate = isset($_REQUEST['qnostate'])?$_REQUEST['qnostate']:null;
	

	if ($ext==='') { 
		$extdisplay = $extn; 
	} else {
		$extdisplay = $ext;
	} 
	if ($action == "add" || $action == "edit") {
		if (!isset($GLOBALS['abort']) || $GLOBALS['abort'] !== true) {
			queues_set_qnostate($extdisplay, $qnostate);
		}
	} // si es 'del', core eliminará todo el árbol
}

function queues_hook_core($viewing_itemid, $request) {
// Está vacío. Debe estar aquí para que funcione la función queues_hookProcess_core
}

function queues_hookProcess_core($viewing_itemid, $request) {
		global $db;

	if (!isset($request['action']))
		return;
	$action = $request['action'];
	// La barra de acciones envía action=delete al eliminar la extensión.
	if ($action == 'delete' && isset($request['display']) && ($request['display'] == 'extensions' || $request['display'] == 'users')) {
		$action = 'del';
	}
	switch ($action) {
		case 'del':
			// Obtener todos los miembros que existen en alguna cola, si hay
			$members = queues_get_members();
			// Necesitamos llevar el control del índice del arreglo
			$item = 0;
			// Recorrer todos los miembros hasta encontrar una coincidencia
			foreach ($members as $member) {
				preg_match("/^Local\/([\d]+)\@*/",$member,$matches);
				if(isset($matches[1]) && $matches[1] == $viewing_itemid) {
					// Hay coincidencia, ahora eliminar ese miembro de todas las colas
					// Quitar la penalización del miembro
					$member_to_delete = explode(',',$members[$item]);
					$sql = "DELETE FROM queues_details WHERE data LIKE '$member_to_delete[0]%'";
					$result = $db->query($sql);
					if($db->IsError($result)) {
						die_tlaniapbx($result->getMessage().$sql);
					}
					// Ya terminamos, no hace falta recorrer el resto de las entradas
					// Salir del bucle foreach
					// TODO: ¿creo que es necesario ordenar el valor del flag??
					break;
				}
				$item ++;
			}
		break;
	}
}
?>
