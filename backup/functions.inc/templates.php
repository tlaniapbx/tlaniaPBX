<?php

function backup_del_template($id) {
	global $db;
	$data = backup_get_template($id);
	
	//no eliminar si la eliminación ha sido bloqueada
	if ($data['immortal'] == 'true') {
		return $id;
	}
	
	$sql = 'DELETE FROM backup_templates WHERE id = ?';
	$ret = $db->query($sql, $id);
	db_e($ret);
	
	$sql = 'DELETE FROM backup_template_details WHERE template_id = ?';
	$ret = $db->query($sql, $id);
	db_e($ret);
	
	/*todo: seleccionar servidores de los backups
	$sql = 'DELETE FROM backup_details WHERE server = ?';
	$ret = $db->query($sql, $id);
	if ($db->IsError($ret)){
		die_issabelpbx($ret->getDebugInfo());
	}*/
	
	return '';
}

function backup_get_template($id = '') {
	global $db;
	
	//devuelve vacío si no se estableció id, todas las plantillas si se pasó 'all'
	//de lo contrario, una plantilla específica

	switch ($id) {
		case '':
			return array(
					'id'		=> '',
					'name'		=> '',
					'data'		=> array(),
					'desc'		=> '',
					'items'		=> array(),
					'immortal'	=> ''
					);
			break;
		case 'all':
		case 'all_detailed':
			$templates = array();
			$ret = sql('SELECT * FROM backup_templates ORDER BY name', 'getAll', DB_FETCHMODE_ASSOC);
		
			//obtiene los hooks de otros módulos
			$hook_temps = mod_func_iterator('hook_backup_get_template');
			
			//sanea los hooks y los agrega a la pila
			foreach ($hook_temps as $mod => $template) {
				foreach ($template as $my => $temp) {
					$ret[] = backup_template_sanitize($temp, $mod);
				}
				
			}
		
			//sanea/argumenta las plantillas
			foreach ($ret as $temp) {
				if ($id == 'all_detailed') {
					//backup_get_template() hace su propio saneamiento
					$templates[$temp['id']] = backup_get_template($temp['id']);
				} else {
					$templates[$temp['id']] = backup_template_sanitize($temp);
				}
			}
		
			//esta fealdad está aquí en espera de requerir php-53
			//para migrar, basta copiar las funciones en lugar de la cadena del mismo nombre
			 function _anon_func1($val) {
				return $val;
			}
			
			 function _anon_func2($a, $b) {
				if ($a['name'] == $b['name']) {
					return 0;
				} else {
					return $a['name'] > $b['name'] ? 1 : -1;
				}
			}
			
			//quita los valores false (plantillas que no pasaron el saneamiento)
			$templates = array_filter($templates, '_anon_func1');
		
			//ordena las plantillas según el nombre de la plantilla
			uasort($templates, '_anon_func2');
	
			return $templates;
			break;
		default:
			//si el id está precedido por un nombre de módulo, pregunta a ese módulo por los detalles
			if (strpos($id, '-') !== false) {
				
				//obtiene los datos separando el id del backup
				list($mod, $id) = explode('-', $id);
		
				//devuelve los datos de la plantilla si existe la función de $mod
				if (function_exists($mod . '_hook_backup_get_template')) {
					return backup_template_sanitize(
								call_user_func($mod . '_hook_backup_get_template', $id),
								$mod
							);
				}
				
			}
			
			$sql = 'SELECT * FROM backup_templates WHERE id = ?';
			$ret = $db->getAll($sql, array($id), DB_FETCHMODE_ASSOC);
			if ($db->IsError($ret)){
				die_issabelpbx($ret->getDebugInfo());
			}
			
			//devuelve un conjunto vacío si se ingresó un id inválido
			if (!$ret) {
				return backup_get_template('');
			}
			
			$ret = $ret[0];
			$sql = 'SELECT type, path, exclude FROM backup_template_details WHERE template_id = ?';
			$ret1 = $db->getAll($sql, array($id), DB_FETCHMODE_ASSOC);
			if ($db->IsError($ret1)){
				die_issabelpbx($ret1->getDebugInfo());
			}
			
			if ($ret1) {
				foreach ($ret1 as $res) {
					foreach($res as $key => $value) {
						$my[$key] = $value;
 					}
					if ($my['exclude']) {
						$my['exclude'] = unserialize($my['exclude']);
					}
					$ret['items'][] = $my;
					unset($my);
				}
			} else {
				$ret['items'] = array();
			}

			$ret = backup_template_sanitize($ret);

			return $ret;
			break;
	}
}

function backup_put_template($var) {
	global $db, $amp_conf;
	
	//no guarda las plantillas protegidas
	if ($var['id']) {
		$stale = backup_get_template($var['id']);
		if ($stale['immortal'] == 'true') {
			return false;
		}
	}
	
	//guarda el servidor
	if (!empty($var['id'])) {
		$sql = 'UPDATE backup_templates SET name = ?, `desc` = ? WHERE id = ?';
		$sql_params = array($var['name'], $var['desc'], $var['id']);
	} else {
		$sql = 'INSERT INTO backup_templates (name, `desc`) VALUES (?, ?)';
		$sql_params = array($var['name'], $var['desc']);
	}
	$ret = $db->query($sql, $sql_params);
	if ($db->IsError($ret)){
		die_issabelpbx($ret->getDebugInfo());
	}

    // Si ya tenemos el id (edición), lo usa; de lo contrario usa PDO para obtener el último id insertado
    $var['id'] = $var['id'] ? $var['id'] : $db->insert_id();

	//guarda los detalles del servidor
	//primero elimina los obsoletos
	$sql = 'DELETE FROM backup_template_details WHERE template_id = ?';
	$ret = $db->query($sql, $var['id']);
	if ($db->IsError($ret)){
		die_issabelpbx($ret->getDebugInfo());
	}
	
	//prepara el arreglo para la inserción
	$saved = array();
	if (is_array($var['type'])) {
		foreach ($var['type'] as $e_id => $type) {
			if (!isset($saved[$type], $saved[$type][$var['path'][$e_id]])) {
				//marca la fila como guardada para poder detectar duplicados
				$saved[$type][$var['path'][$e_id]] = true;
				
				//asegura que las exclusiones sean únicas y estén limpias
				if (!is_array($var['exclude'][$e_id])) {
					$excludes = explode("\n", $var['exclude'][$e_id]);
				} else {
					$excludes = $var['exclude'][$e_id];
				}
				foreach ($excludes as $my => $e) {
					$excludes[$my] = trim($e);
				}
				$excludes  = array_unique($excludes);
				$data[] = array($var['id'],  $type, $var['path'][$e_id], serialize($excludes));
			}
		}
		
		//luego inserta los nuevos
		$sql = $db->prepare('INSERT INTO backup_template_details (template_id, type, path, exclude) VALUES (?, ?, ?, ?)');
		$ret = $db->executeMultiple($sql, $data);
		if ($db->IsError($ret)){
			die_issabelpbx($ret->getDebugInfo());
		}
	}

	
	return $var['id'];
}

 /**
 * $c es el conteo, $i es el elemento
 */
function backup_template_generate_tr($c, $i, $immortal = 'false', $build_tr = false) {
	$type			= '';
	$path			= '';
	$exclude		= '';
	$server_list	= array();
	static $servers;
	
	switch ($i['type']) {
		case 'file':
			$type		= __('File') . form_hidden('type[' . $c . ']', 'file');
			$path 		= array(
							'name'			=> 'path[' . $c . ']', 
							'value'			=> $i['path'],
							'required'		=> '',
                            'placeholder'	=> __('/path/to/file'),
                            'class'         => 'input'
						);
			$immortal ? $path['disabled'] = '' : '';
			$path		= form_input($path);
			$exclude	= form_hidden('exclude[' . $c . ']', '');
			break;
		
		case 'dir':
			$type		= __('Directory') . form_hidden('type[' . $c . ']', 'dir');
			$path 		= array(
							'name'			=> 'path[' . $c . ']', 
							'value'			=> $i['path'],
							'required'		=> '',
                            'placeholder'	=> __('/path/to/dir'),
                            'class'         => 'input'
						);
			$immortal ? $path['disabled'] = '' : '';
			$path		= form_input($path);
			$exclude 	= array(
							'name'			=> 'exclude[' . $c . ']', 
							'value'			=> implode("\n", $i['exclude']),
							'rows'			=> count($i['exclude']),
							'cols'			=> 20,
                            'placeholder'	=> __('PATTERNs, one per line'),
                            'class' => 'textarea'
						);
			$immortal ? $exclude['disabled'] = '' : '';
			$exclude	= form_textarea($exclude);
			break;
		
		case 'mysql':
			$type		= __('Mysql') . form_hidden('type[' . $c . ']', 'mysql');
			$servers	= backup_get_Server('all');
			
			//dibuja la lista de servidores mysql para el desplegable
			foreach ($servers as $s) {
				if ($s['type'] == 'mysql') {
					$server_list['server-' . $s['id']] = $s['name'];
				}
			}
			
			if ($server_list) {
				$more 		= $immortal ? ' disabled ' : '';
				$path		= form_dropdown('path[' . $c . ']', $server_list, $i['path'], $more);
			} else {
				$path		= __('{no servers available}');
			}

			$exclude 	= array(
							'name'			=> 'exclude[' . $c . ']', 
							'value'			=> implode("\n", $i['exclude']),
							'rows'			=> count($i['exclude']),
							'cols'			=> 20,
							'placeholder'	=> __('table names, one per line')
						);
			$immortal || !$server_list ? $exclude['disabled'] = '' : '';
			$exclude	= form_textarea($exclude);
			break;
		
		case 'astdb':
			$type		= __('Asterisk DB') . form_hidden('type[' . $c . ']', 'astdb');
			$path 		= form_hidden('path[' . $c . ']', '');
			$exclude 	= array(
							'name'			=> 'exclude[' . $c . ']', 
							'value'			=> implode("\n", $i['exclude']),
							'rows'			=> count($i['exclude']),
							'cols'			=> 20,
							'placeholder'	=> __('Family, one per line')
						);
			$immortal ? $exclude['disabled'] = '' : '';
			$exclude	= form_textarea($exclude);
			break;
	}
	
	$del_txt	= __('Delete this entry. Don\'t forget to click Submit to save changes!');
    $delete		= $immortal == 'true' ? ''
        : "<button type='button' class='button is-small is-danger delete_entrie' data-tooltip='".__('Delete')."'><span class='icon is-small'><i class='fa fa-trash'></i></span></button>";



	if($build_tr) {
		return '<tr><td>'	
				. $type 	. '</td><td>' 
				. $path		. '</td><td>' 
				. $exclude	. '</td><td>' 
				. $delete	. '</td></tr>';
	} else {
		return array('type' => $type, 'path' => $path, 'exclude' => $exclude, 'delete' => $delete);
	}
 	
}

/**
 *
 * Sanea una plantilla y asegura que esté en el formato que esperamos
 * @pram array - una plantilla
 * @pram string - nombre del módulo, por defecto backup
 *
 * @returns mixed - la plantilla saneada o false en caso de error
 */
function backup_template_sanitize($temp, $mod = 'backup') {

	//los id's de backup son solo un número. Se agrega el nombre del módulo por consistencia con los hooks
	//esto puede complicarse: ¡asegúrese de que no tengamos ya un nombre de módulo establecido!
	if ($mod == 'backup' && strpos($temp['id'], '-') === false) {
		$temp['id'] = 'backup-' . $temp['id'];
	}
	$id = explode('-', $temp['id']);

	//asegura que tengamos un nombre
	$temp['name'] = $temp['name'] ? $temp['name'] : $id[0] . ' ' . $id[1];
							
	//las plantillas con hook SIEMPRE son inmortales
	//en parte porque no tenemos hooks de eliminación, y en parte porque no hay
	//necesidad de que los módulos creen plantillas que NO estén definidas en el código
	if ($mod != 'backup') {
		$temp['immortal'] = 'true';
	}
	
	//deserializa los datos
	if (!isset($temp['data'])) {
		$temp['data'] = array();
	} elseif(is_string($temp['data'])) {
		$temp['data'] = unserialize($temp['data']);
	} 

	return $temp;
}
