<?php
if (!defined('ISSABELPBX_IS_AUTH')) { die('No direct script access allowed'); }
global $db;
global $amp_conf;

$fcc = new featurecode('conferences', 'conf_status');
$fcc->setDescription('Conference Status'); 
$fcc->setDefault('*87');
$fcc->update();
unset($fcc);

$sql = "
CREATE TABLE IF NOT EXISTS `meetme` 
( 
	`exten` VARCHAR( 50 ) NOT NULL , 
	`options` VARCHAR( 15 ) , 
	`userpin` VARCHAR( 50 ) , 
	`adminpin` VARCHAR( 50 ) , 
	`description` VARCHAR( 50 ) , 
	`joinmsg_id` INTEGER, 
	`music` VARCHAR(80), 
	`users` TINYINT DEFAULT 0
)
";
$check = $db->query($sql);
if(DB::IsError($check)) {
	die_issabelpbx("Can not create meetme table");
}
outn(__("Checking if music field present.."));
$sql = "SELECT music FROM meetme";
$check = $db->getRow($sql, DB_FETCHMODE_ASSOC);
if(DB::IsError($check)) {
	outn(__("adding music field.."));
  $sql = "ALTER TABLE meetme ADD music VARCHAR(80)";
  $result = $db->query($sql);
  if(DB::IsError($result)) {
		out(__("fatal error"));
		die_issabelpbx($result->getDebugInfo()); 
	} else {
		out(__("ok"));
	}
} else {
	out(__("already present"));
}

// Versión 2.5: migrar a ids de grabaciones
//
outn(__("Checking if recordings need migration.."));
$sql = "SELECT joinmsg_id FROM meetme";
$check = $db->getRow($sql, DB_FETCHMODE_ASSOC);
if(DB::IsError($check)) {
	//  Agregar el campo recording_id
	//
	out(__("migrating"));
	outn(__("adding joinmsg_id field.."));
  $sql = "ALTER TABLE meetme ADD joinmsg_id INTEGER";
  $result = $db->query($sql);
  if(DB::IsError($result)) {
		out(__("fatal error"));
		die_issabelpbx($result->getDebugInfo()); 
	} else {
		out(__("ok"));
	}

	// Obtener todos los valores y reemplazarlos por joinmsg_id
	//
	outn(__("migrate to recording ids.."));
  $sql = "SELECT `exten`, `joinmsg` FROM `meetme`";
	$results = $db->getAll($sql, DB_FETCHMODE_ASSOC);
	if(DB::IsError($results)) {
		out(__("fatal error"));
		die_issabelpbx($results->getDebugInfo());	
	}
	$migrate_arr = array();
	$count = 0;
	foreach ($results as $row) {
		if (trim($row['joinmsg']) != '') {
			$rec_id = recordings_get_or_create_id($row['joinmsg'], 'conference');
			$migrate_arr[] = array($rec_id, $row['exten']);
			$count++;
		}
	}
	if ($count) {
		$compiled = $db->prepare('UPDATE `meetme` SET `joinmsg_id` = ? WHERE `exten` = ?');
		$result = $db->executeMultiple($compiled,$migrate_arr);
		if(DB::IsError($result)) {
			out(__("fatal error"));
			die_issabelpbx($result->getDebugInfo());	
		}
	}
	out(sprintf(__("migrated %s entries"),$count));

	// Ahora eliminar el campo recording anterior, reemplazado por el nuevo campo id
	//
	outn(__("dropping joinmsg field.."));
  $sql = "ALTER TABLE `meetme` DROP `joinmsg`";
  $result = $db->query($sql);
  if(DB::IsError($result)) { 
		out(__("no joinmsg field???"));
	} else {
		out(__("ok"));
	}

} else {
	out(__("already migrated"));
}
// Migración para la cantidad máxima de participantes
outn(__("Checking for users field.."));
$sql = "SELECT users FROM meetme";
$check = $db->getRow($sql, DB_FETCHMODE_ASSOC);
if(DB::IsError($check)) {
	outn(__("adding.."));
  $sql = "ALTER TABLE meetme ADD users TINYINT DEFAULT 0";
  $result = $db->query($sql);
  if(DB::IsError($result)) {
		out(__("FATAL error"));
		out($result->getDebugInfo()); 
	} else {
		out(__("ok"));
	}
} else {
	out(__("already present"));
}


?>
