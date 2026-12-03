<?php

function backup_del_backup($id) {
	global $db;
	$data = backup_get_backup($id);

	//no eliminar si la eliminación ha sido bloqueada
	if ($data['immortal'] == 'true') {
		return $id;
	}

	$sql = 'DELETE FROM backup WHERE id = ?';
	$ret = $db->query($sql, $id);
	if ($db->IsError($ret)){
		die_tlaniapbx($ret->getDebugInfo());
	}

	$sql = 'DELETE FROM backup_details WHERE backup_id = ?';
	$ret = $db->query($sql, $id);
	if ($db->IsError($ret)){
		die_tlaniapbx($ret->getDebugInfo());
	}

	//establece el cron del backup
	backup_set_backup_cron();

	return '';
}

function backup_get_backup($id = '') {
	global $db;

	//devuelve vacío si no se estableció id, todos los servidores si se pasó 'all'
	//de lo contrario, un servidor específico

	switch ($id) {
		case '':
			$ret = array(
				'applyconfigs'		=> '',
				'bu_server'			=> '',
				'cron_dom'			=> array(),
				'cron_dow'			=> array(),
				'cron_hour'			=> array(),
				'cron_minute'		=> array(),
				'cron_month'		=> array(),
				'cron_random'		=> '',
				'cron_schedule'		=> '',
				'desc'				=> '',
				'delete_amount'		=> 0,
				'delete_time_type'	=> '',
				'delete_time'		=> 0,
				'disabletrunks'		=> '',
				'exclude'			=> '',
				'host'				=> '',
				'id'				=> '',
				'immortal'			=> '',
				'items'				=> array(),
				'name'				=> '',
				'email'				=> '',
				'path'				=> '',
				'postbu_hook'		=> '',
				'postre_hook'		=> '',
				'prebu_hook'		=> '',
				'prere_hook'		=> '',
				'restore'			=> '',
				'storage_servers'	=> array()
				);
			return $ret;
			break;
		case 'all':
		case 'all_detailed':
			$ret = sql('SELECT * FROM backup ORDER BY name', 'getAll', DB_FETCHMODE_ASSOC);
			$backups = array();
			//establece el índice al id del servidor para recuperarlo fácilmente
			foreach ($ret as $s) {
				//establece el índice al id para recuperarlo fácilmente
				$backups[$s['id']] = $s;

				//nombre por defecto si falta alguno
				if (!$backups[$s['id']]['name']) {
					$backups[$s['id']]['name'] = __('Backup') . ' ' . $s['id'];
				}

				//agrega los detalles si se solicitó
				if ($id == 'all_detailed') {
					$backups[$s['id']] = backup_get_backup($s['id']);
				}
			}
			return $backups;
			break;
		default:
			$sql = 'SELECT * FROM backup WHERE id = ?';
			$ret = $db->getAll($sql, array($id), DB_FETCHMODE_ASSOC);
			if ($db->IsError($ret)){
				die_tlaniapbx($ret->getDebugInfo());
			}

			//devuelve un conjunto vacío si se ingresó un id inválido
			if (!$ret) {
				return false;
			}

			//obtiene los detalles
			$ret = $ret[0];
			$sql = 'SELECT `key`, `index`, value FROM backup_details WHERE backup_id = ? ORDER BY `index`';
			$ret1 = $db->getAll($sql, array($id), DB_FETCHMODE_ASSOC);
			if ($db->IsError($ret1)){
				die_tlaniapbx($ret1->getDebugInfo());
			}

			if ($ret1) {
				foreach ($ret1 as $r) {
					switch ($r['key']) {
						case 'storage_servers':
							$ret[$r['key']][] = $r['value'];
							break;
						default:
							$ret[$r['key']] = $r['value'];
							break;
					}

				}
			}

			//separa los elementos del cron
			$ret['cron_minute']	= isset($ret['cron_minute'])	? explode(',', $ret['cron_minute'])	: array();
			$ret['cron_dom']	= isset($ret['cron_dom'])		? explode(',', $ret['cron_dom'])	: array();
			$ret['cron_dow']	= isset($ret['cron_dow'])		? explode(',', $ret['cron_dow'])	: array();
			$ret['cron_hour']	= isset($ret['cron_hour'])		? explode(',', $ret['cron_hour'])	: array();
			$ret['cron_month']	= isset($ret['cron_month'])		? explode(',', $ret['cron_month'])	: array();

			//asigna un nombre por defecto
			$ret['name'] = $ret['name'] ? $ret['name'] : 'Backup ' . $ret['id'];

			//asegura que los booleanos estén inicializados
			$ret['restore']			= isset($ret['restore'])		? $ret['restore'] : false;
			$ret['applyconfigs']	= isset($ret['applyconfigs'])	? $ret['applyconfigs'] : false;
			$ret['disabletrunks']	= isset($ret['disabletrunks'])	? $ret['disabletrunks'] : false;

			//obtiene los elementos
			$sql = 'SELECT type, path, exclude FROM backup_items WHERE backup_id = ?';
			$ret2 = $db->getAll($sql, array($id), DB_FETCHMODE_ASSOC);
			if ($db->IsError($ret2)){
				die_tlaniapbx($ret2->getDebugInfo());
			}

			if ($ret2) {
				foreach ($ret2 as $res) {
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

			return $ret;
			break;
	}
}

function backup_put_backup($var) {
	global $db, $amp_conf;
	//no guarda los backups protegidos
	if ($var['id']) {
		$stale = backup_get_backup($var['id']);
		if ($stale['immortal'] == 'true') {
			return false;
		}
	}

	//guarda el servidor
	if (!empty($var['id'])) {
	  $sql = 'UPDATE backup SET name = ?, description = ?, email = ? WHERE id = ?';
	  $sql_params = array($var['name'], $var['desc'], $var['email'], $var['id']);
	} else {
		$sql = 'INSERT INTO backup (name, description, email) VALUES (?, ?, ?)';
		$sql_params = array($var['name'], $var['desc'], $var['email']);
	}
	$ret = $db->query($sql, $sql_params);
	if ($db->IsError($ret)){
		die_tlaniapbx($ret->getDebugInfo());
	}

    // Si ya tenemos el id (edición), lo usa; de lo contrario usa PDO para obtener el último id insertado
    $var['id'] = $var['id'] ? $var['id'] : $db->insert_id();

	//guarda los detalles del servidor
	//primero elimina los obsoletos
	$sql = 'DELETE FROM backup_details WHERE backup_id = ?';
	$ret = $db->query($sql, $var['id']);
	if ($db->IsError($ret)){
		die_tlaniapbx($ret->getDebugInfo());
	}

	//prepara el arreglo de detalles para la inserción
	//asegura que no se establezca un cron aleatorio para eventos que no pueden ser aleatorios
	switch ($var['cron_schedule']) {
		case 'never':
		case 'reboot':
		case 'custom':
			$var['cron_random'] = '';
			break;
	}

	foreach ($var as $key => $value) {
		switch ($key) {
			case 'cron_minute':
			case 'cron_dom':
			case 'cron_dow':
			case 'cron_hour':
			case 'cron_month':
				//solo guarda si hay un valor
				if ($value !== '') {
					$data[] = array($var['id'],  $key, '', implode(',', $value));
				}
				break;
			case 'bu_server':
			case 'cron_random':
			case 'cron_schedule':
			case 'desc':
			case 'delete_amount':
			case 'delete_time_type':
			case 'delete_time':
			case 'postbu_hook':
			case 'postre_hook':
			case 'prebu_hook':
			case 'prere_hook':
				if ($value !== '') {
					$data[] = array($var['id'],  $key, '', $value);
				}
				break;
			case 'email':
				if ($value !== '' && filter_var($value, FILTER_VALIDATE_EMAIL)) {
						$data[] = array($var['id'],  $key, '', $value);
				}
				break;
			case 'restore':
				//solo guarda si hay un valor y no se seleccionó el servidor local
				if ($value !== '' && $var['bu_server'] > 0) {
					$data[] = array($var['id'],  $key, '', $value);
				}
				break;
			case 'disabletrunks':
			case 'applyconfigs':
				//solo guarda si hay un valor, no se seleccionó el servidor local y se está haciendo una restauración
				if ($value !== '' && $var['bu_server'] > 0 && $var['restore'] == 'true') {
					$data[] = array($var['id'],  $key, '', $value);
				}
				break;
			case 'storage_servers':
				$index = 0;
				foreach ($value as $v) {
					$data[] = array($var['id'],  $key, $index++, $v);
				}
				break;
		}
	}

	//luego inserta los nuevos
	$sql = $db->prepare('INSERT INTO backup_details (backup_id, `key`, `index`, value) VALUES (?, ?, ?, ?)');
	$ret = $db->executeMultiple($sql, $data);
	if ($db->IsError($ret)){
		die_tlaniapbx($ret->getDebugInfo());
	}


	//guarda los elementos del servidor
	//primero elimina los obsoletos
	unset($data);
	$sql = 'DELETE FROM backup_items WHERE backup_id = ?';
	$ret = $db->query($sql, $var['id']);
	if ($db->IsError($ret)){
		die_tlaniapbx($ret->getDebugInfo());
	}

	//prepara el arreglo de elementos para la inserción
	$saved = array();
	if (is_array($var['type'])) {
		foreach ($var['type'] as $e_id => $type) {
			if (!isset($saved[$type], $saved[$type][$var['path'][$e_id]])) {
				//marca la fila como guardada para poder detectar duplicados
				$saved[$type][$var['path'][$e_id]] = true;

				//asegura que las exclusiones sean únicas y estén limpias; no separa si la cadena está vacía
				$excludes = trim($var['exclude'][$e_id])
							? explode("\n", $var['exclude'][$e_id])
							: array();

				foreach ($excludes as $my => $e) {
					$excludes[$my] = trim($e);
				}
				$excludes  = array_unique($excludes);
				$data[] = array($var['id'],  $type, $var['path'][$e_id], serialize($excludes));
			}
		}

		//luego inserta los nuevos
		$sql = $db->prepare('INSERT INTO backup_items (backup_id, type, path, exclude) VALUES (?, ?, ?, ?)');
		$ret = $db->executeMultiple($sql, $data);
		if ($db->IsError($ret)){
			die_tlaniapbx($ret->getDebugInfo());
		}
	}

	//establece el cron del backup
	backup_set_backup_cron();

	return $var['id'];
}

/**
 * Verdadero cuando el crontab que escribe edit_crontab() (el de asterisk si corre como root) contiene una
 * línea "ID=tlaniapbx_backup_", o cuando ese crontab no se puede leer (entonces no hay nada que restaurar).
 */
function backup_cron_present() {
	global $amp_conf;

	$user = '';
	$me = posix_getpwuid(posix_geteuid());
	if ($me['uid'] === 0) {
		$user = ' -u ' . escapeshellarg($amp_conf['AMPASTERISKWEBUSER']);
	}
	$out = array();
	exec('/usr/bin/crontab -l' . $user . ' 2>&1', $out, $ret);
	$out = implode("\n", $out);
	if ($ret > 0) {
		return !preg_match('/no crontab for/', $out);
	}
	return strpos($out, 'ID=tlaniapbx_backup_') !== false;
}

function backup_set_backup_cron() {
	global $amp_conf;

	//elimina todos los backups obsoletos
	edit_crontab($amp_conf['AMPBIN'] . '/backup.php');

	$backups = backup_get_backup('all_detailed');
	foreach ($backups as $b) {
		$cron = array();
		// La parte del ID del comando se agregó para soportar mejor otros demonios cron (#7374)
		// Deberíamos usar el formato ID=[vendor]_[nombre raw del módulo]_[id]
		$cron['command'] = 'ID=tlaniapbx_backup_' . $b['id'] . ' ' . $amp_conf['AMPBIN'] . '/backup.php --id=' . $b['id'];
		if (!isset($b['cron_random']) || $b['cron_random'] != 'true') {
			switch ($b['cron_schedule']) {
				case 'never':
					$cron = array();
					break;
				case 'hourly':
				case 'daily':
				case 'weekly':
				case 'monthly':
				case 'annually':
				case 'reboot':
					$cron['event']		= $b['cron_schedule'];
					break;
				case 'custom':
					$cron['minute']		= isset($b['cron_minute'])	? implode(',', $b['cron_minute'])	: '*';
					$cron['dom']		= isset($b['cron_dom'])		? implode(',', $b['cron_dom'])		: '*';
					$cron['dow']		= isset($b['cron_dow'])		? implode(',', $b['cron_dow'])		: '*';
					$cron['hour']		= isset($b['cron_hour'])	? implode(',', $b['cron_hour'])		: '*';
					$cron['month']		= isset($b['cron_month'])	? implode(',', $b['cron_month'])	: '*';
					break;
			}
		} else {
			switch ($b['cron_schedule']) {
				case 'annually':
					$cron['month']		= rand(1, 12);
				case 'monthly':
					$cron['dom']		= rand(1, 31);
				case 'weekly':
					if(!in_array(array('annually', 'monthly'), $b['cron_schedule'])) {
						$cron['dow']	= rand(0, 6);
					}
				case 'daily':
					$hour				= rand(0, 7) + 21;
					$cron['hour']		= $hour > 23 ? $hour - 23 : $hour;
				case 'hourly':
					$cron['minute']		= rand(0, 59);
					break;
			}
		}

		if ($cron) {
			//dbug('calling cron with ', $cron);
			edit_crontab('', $cron);
		}

	}
}
