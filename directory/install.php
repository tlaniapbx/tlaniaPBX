<?php
if (!defined('ISSABELPBX_IS_AUTH')) { die('No direct script access allowed'); }
global $db, $amp_conf;

$autoincrement=(preg_match("/qlite/",$amp_conf["AMPDBENGINE"])) ? "AUTOINCREMENT":"AUTO_INCREMENT";

out(__('Adding directory tables if needed'));

$sql[] = "CREATE TABLE IF NOT EXISTS directory_details (
    id INTEGER PRIMARY KEY $autoincrement NOT NULL,
    dirname varchar(50),
    description varchar(150),    
    announcement INT,
    callid_prefix varchar(10),
    alert_info varchar(50),
    repeat_loops varchar(3),
    repeat_recording INT,
    invalid_recording INT,
    invalid_destination varchar(50),
    retivr varchar(5),
    say_extension varchar(5)
)";


$sql[] = "CREATE TABLE IF NOT EXISTS directory_entries (
    id INT NOT NULL,
    e_id INTEGER,
    name varchar(50),
    type varchar(25),
    foreign_id varchar(25),
    audio varchar(50),
    dial varchar(50) default ''
	)";

foreach ($sql as $s) {
	$do = $db->query($s);
	if (DB::IsError($do)) {
		out(__('Can not create table: ') . $do->getMessage());
		return false;
	}
}

$sql = "SELECT say_extension FROM directory_details";
$check = $db->getRow($sql, DB_FETCHMODE_ASSOC);
if(DB::IsError($check)) {
  // agrega un campo nuevo
  outn(__("adding say_extension field to directory_details.."));
  $sql = "ALTER TABLE directory_details ADD say_extension VARCHAR(5)";
  $result = $db->query($sql);
  if(DB::IsError($result)) { 
    out(__("fatal error"));
    die_issabelpbx($result->getDebugInfo()); 
  } else {
    out(__("ok"));
  }
}

$sql = "SELECT valid_recording FROM directory_details";
$check = $db->getRow($sql, DB_FETCHMODE_ASSOC);
if(!DB::IsError($check)) {
	outn(__("dropping valid_details field.."));
	$sql = "ALTER TABLE `directory_details` DROP `valid_recording`";
 	$result = $db->query($sql);
 	if(DB::IsError($result)) { 
		out(__("no valid_recording field???"));
	} else {
		out(__("ok"));
	}
}

//
//agrega el campo e_id si todavía no existe
//
$sql = 'SHOW COLUMNS FROM directory_entries LIKE "e_id"';
$res = $db->getAll($sql);
//verifica si el campo ya existe
if (count($res) == 0) {
	//si no, lo agrega
	$sql = 'ALTER TABLE directory_entries ADD COLUMN e_id INT AFTER id';
	$do = $db->query($sql);
	if(DB::IsError($do)) { 
		out(__("cannot add field e_id to table directory_entries \n" . $do->getDebugInfo()));
	} else {
		out(__("e_id added to table directory_entries"));
	}
	//obtiene TODAS las entradas del directorio
	$sql = 'SELECT * FROM directory_entries';
	$de = $db->getAll($sql, DB_FETCHMODE_ASSOC);
	$count = array();
	foreach($de as $d => $e) {
		if (!isset($count[$e['id']]) || $count[$e['id']] == '') {
			//establece el id y elimina todas las entradas de este ivr. Esto solo se ejecuta una vez por ivr
			$count[$e['id']] = 1;
			sql('DELETE FROM directory_entries WHERE id = "' . $e['id'] . '"');
		} else {
			$count[$e['id']]++;
		}
		$de[$d]['e_id'] = $count[$e['id']];
		//actualiza la entrada
		$sql = 'INSERT INTO directory_entries (id, e_id, name, type, foreign_id, audio, dial) VALUES (?, ?, ?, ?, ?, ?, ?)';
		$do = $db->query($sql, $de[$d]);
		if(DB::IsError($do)) { 
			out(__('cannot set e_id for directory_id = ' . $e['id'] . '. Please resubmit this directory manually to correct this issue.'));
		}
	}
}

//verifica si hace falta migrar desde el directorio legacy
$migrated = $db->getOne("SELECT value FROM `admin` WHERE `variable` = 'directory28_migrated'");

// TODO: reestructurar sin die_issabelpbx() donde no sea crítico (p. ej. fallos al crear un directorio nuevo
//       no debería abortar la instalación
if (!$migrated) {
	//migra los directorios legacy al nuevo directorio
	//obtiene una lista de usuarios de vm
	$vmconf = null;
	$section = null;
	$vmusers = array();
	parse_voicemailconf(rtrim($amp_conf["ASTETCDIR"],"/")."/voicemail.conf", $vmconf, $section);
	if (isset($vmconf['default']) && is_array($vmconf['default'])) {
		foreach ($vmconf['default'] as $ext => $vm) {
			$vmusers[$ext] = $vm['name'];
		}
	}


	//crea un nuevo directorio si hay usuarios con voicemail
	if (isset($vmusers) && $vmusers) {
		out(__("Migrating Directory"));
		//TODO: hacer que este sea el directorio por defecto
		$vals = array('Migrated Directory', '', '0', '', '', '2', 
						'0', '0', 'app-blackhole,hangup,1', '', '1');
		$sql = 'INSERT INTO directory_details (dirname, description, announcement,
					callid_prefix, alert_info, repeat_loops, repeat_recording,
					invalid_recording, invalid_destination, retivr, say_extension)
					VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)';
		$new = $db->query($sql, $vals);
		if(DB::IsError($new)) { 
			die_issabelpbx(__('Error migrating to new directory! ERROR: Could not create new Directory.' . $new->getDebugInfo()));
		}
		//obtiene el id del nuevo directorio
		$sql = ( ($amp_conf["AMPDBENGINE"] == "sqlite3") ? 'SELECT last_insert_rowid()' : 'SELECT LAST_INSERT_ID()');
		$newdir = $db->getOne($sql);
		$dirdest = 'directory,' . $newdir  . ',1';
	
		//inserta todos los usuarios del sistema en el nuevo directorio,
		//Solo inserta su número de extensión; todo lo demás lo manejará directory automáticamente
		$e_id = 0;
		foreach ($vmusers as $ext => $user) {
			$vals = array($newdir, $e_id++, 'user', $ext, 'vm');
			$sql = 'INSERT INTO directory_entries (id, e_id, type, foreign_id, audio) 
					VALUES (?, ?, ?, ?, ?)';
			$q = $db->query($sql, $vals);
			if(DB::IsError($q)) { 
				die_issabelpbx(__('Error migrating to new directory! ERROR: Could not populate new Directory ' . $q->getDebugInfo()));
			}
		}
	
		//establece como directorio por defecto
		if (!isset($def_dir) || !$def_dir) {
			out(__("Setting migrated directory as default"));
			$sql = 'REPLACE INTO `admin` (`variable`, value) VALUES ("default_directory", ?)';
			$db->query($sql, $newdir);
		}
	}

	//Parece que terminamos la migración: lo marca en la base de datos
	$migrated_dir = (isset($newdir) && $newdir != "") ? $newdir : 'true';
	$q = $db->query("REPLACE INTO `admin` (`variable`, value) VALUES ('directory28_migrated', '$migrated_dir')");
	if(DB::IsError($q)) { 
		die_issabelpbx(__('Error migrating to new directory! ERROR: Unable to mark Directory as migrated. Migration will probably be run again at next install/upgrade of this module. ' . $q->getDebugInfo()));
	}
	out(__('Migration Complete!'));
}
?>
