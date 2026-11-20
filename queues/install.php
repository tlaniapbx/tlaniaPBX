<?php
if (!defined('ISSABELPBX_IS_AUTH')) { die('No direct script access allowed'); }
global $db;
global $amp_conf;

// Solo para traducción
if (false) {
	__("Queue Toggle");
	__("Queue Pause Toggle");
	__("Queue Callers");
}

// Agregar códigos de función para Toggle Queues - usando *45
$fcc = new featurecode('queues', 'que_toggle');
$fcc->setDescription('Queue Toggle');
$fcc->setDefault('*45');
$fcc->update();
unset($fcc);

// Agregar códigos de función para Toggle Queue Pause - usando *46
$fcc = new featurecode('queues', 'que_pause_toggle');
$fcc->setDescription('Queue Pause Toggle');
$fcc->setDefault('*46');
$fcc->update();
unset($fcc);

// Agregar códigos de función para Queue Callers - usando *47
$fcc = new featurecode('queues', 'que_callers');
$fcc->setDescription('Queue Callers');
$fcc->setDefault('*47');
$fcc->update();
unset($fcc);

$results = array();
$sql = "SELECT args, extension, priority FROM extensions WHERE context = 'ext-queues' AND descr = 'jump'";
$results = $db->getAll($sql, DB_FETCHMODE_ASSOC);
if (!DB::IsError($results)) { // error: la tabla no debe existir
	foreach ($results as $result) {
		$old_dest  = $result['args'];
		$extension = $result['extension'];
		$priority  = $result['priority'];

		$new_dest = merge_ext_followme(trim($old_dest));
		if ($new_dest != $old_dest) {
			$sql = "UPDATE extensions SET args = '$new_dest' WHERE extension = '$extension' AND priority = '$priority' AND context = 'ext-queues' AND descr = 'jump' AND args = '$old_dest'";
			$results = $db->query($sql);
			if(DB::IsError($results)) {
				die_issabelpbx($results->getMessage());
			}
		}
	}
}

// Cambio de la versión 2.2.14: subir la prioridad del Goto por el alert-info insertado
//

$results = $db->query("UPDATE extensions SET priority = '7' WHERE context = 'ext-queues' AND priority = '6' AND application = 'Goto' AND descr = 'jump'");
if(DB::IsError($results)) {
	echo $results->getMessage();
	return false;
}

	/** 2.4.0 Migrar de las tablas heredadas extensions y queues a queues_config y queues_details
	*/

	$return_code = true;

	outn(__("Checking for legacy queues table.."));
	$sql = "SELECT * FROM `queues`";
	$results = $db->query($sql);
	if (DB::IsError($results)) {
		out(__("NO table found, no migration to do just create tables"));
		// No hay tabla, así que no intentar migrar
		$migrate_queues_config = false;
		$migrate_queues_details = false;
	} else {
		out(__("OK"));
		$migrate_queues_config = true;
		$migrate_queues_details = true;
	}

	// Crear/migrar la tabla queues_details; no poner IF NOT EXISTS para que
	// podamos obtener el estado en el error
	//
	$sql = "
	CREATE TABLE IF NOT EXISTS `queues_details` (
		`id` varchar( 45 ) NOT NULL default '-1',
		`keyword` varchar( 30 ) NOT NULL default '',
		`data` varchar( 150 ) NOT NULL default '',
		`flags` int( 1 ) NOT NULL default '0',
		PRIMARY KEY ( `id` , `keyword` , `data` )
	)";

	outn(__("Creating queues_details.."));
	$results = $db->query($sql);
	if (DB::IsError($results)) {
		$migrate_queues_details = false;
		if ($results->getCode() == DB_ERROR_ALREADY_EXISTS) {
			out(__("already exists"));
		} else {
			out(__("ERROR: could not create table"));
			$return_code = false;
		}
	} else if ($migrate_queues_details) {
		out(__("OK"));
		// Tabla creada con éxito, migrar los datos a continuación
		//
		$sql = "
		INSERT INTO `queues_details`
		SELECT *
		FROM `queues` 
		WHERE
		keyword NOT IN ('rtone', 'account', 'context')
		";

		outn(__("Migrating to queues_details.."));
		$results = $db->query($sql);
		if (DB::IsError($results)) {
			out(__("ERROR: could not migrate to queues_details"));
			$return_code = false;
		} else {
			out(__("OK"));
		}
	} else {
		out(__("OK"));
	}
	// Migración a queues_details terminada

	// Crear la tabla queues_config; no poner IF NOT EXISTS para que
	// podamos obtener el estado en el error
	//
	// para sqlite3, crear la plantilla final de la tabla ya que el soporte de sqlite3 
	// empieza oficialmente en la versión 2.5.
	if($amp_conf["AMPDBENGINE"] == "sqlite3")  {

		$sql = "
		CREATE TABLE IF NOT EXISTS queues_config (
		  extension varchar(45) NOT NULL default '',
		  descr varchar(35) NOT NULL default '',
		  grppre varchar(100) NOT NULL default '',
		  alertinfo varchar(254) NOT NULL default '',
		  joinannounce_id int,
		  ringing tinyint(1) NOT NULL default '0',
		  agentannounce_id int,
		  maxwait varchar(8) NOT NULL default '',
		  `password` varchar(20) NOT NULL default '',
		  ivr_id varchar(8) NOT NULL default '0',
		  dest varchar(50) NOT NULL default '',
		  destcontinue varchar(50) NOT NULL default '',
		  cwignore tinyint(1) NOT NULL default '0',
		  `qregex` VARCHAR( 255 ) NULL,
			`queuewait` TINYINT( 1 ) DEFAULT 0,
			`use_queue_context` TINYINT( 1 ) DEFAULT 0,
			`togglehint` TINYINT( 1 ) DEFAULT 0,
			`qnoanswer` TINYINT( 1 ) DEFAULT 0,
			`callconfirm` TINYINT( 1 ) DEFAULT 0,
			callconfirm_id int,
		PRIMARY KEY  (extension)
		)
		";
	}
	else  {
		$sql = "
		CREATE TABLE IF NOT EXISTS queues_config (
		  extension varchar(45) NOT NULL default '',
		  descr varchar(35) NOT NULL default '',
		  grppre varchar(100) NOT NULL default '',
		  alertinfo varchar(254) NOT NULL default '',
		  joinannounce varchar(254) NOT NULL default '',
		  ringing tinyint(1) NOT NULL default '0',
		  agentannounce varchar(254) NOT NULL default '',
		  maxwait varchar(8) NOT NULL default '',
		  `password` varchar(20) NOT NULL default '',
		  ivr_id varchar(8) NOT NULL default '0',
		  dest varchar(50) NOT NULL default '',
		  destcontinue varchar(50) NOT NULL default '',
		  cwignore tinyint(1) NOT NULL default '0',
			`queuewait` TINYINT( 1 ) DEFAULT 0,
			`use_queue_context` TINYINT( 1 ) DEFAULT 0,
			`togglehint` TINYINT( 1 ) DEFAULT 0,
			`qnoanswer` TINYINT( 1 ) DEFAULT 0,
			`callconfirm` TINYINT( 1 ) DEFAULT 0,
                        callconfirm_id int,
		PRIMARY KEY  (extension)
		)
		";

	}

	outn(__("Creating queues_config.."));
	$results = $db->query($sql);
	if (DB::IsError($results)) {
		$migrate_queues_config = false;
		if ($results->getCode() == DB_ERROR_ALREADY_EXISTS) {
			out(__("already exists"));
		} else {
			out(__("ERROR: could not create table"));
			$return_code = false;
		}
	} else if ($migrate_queues_config) {
		out(__("OK"));
		// Tabla creada con éxito, migrar los datos a continuación
		//
		$got_items = true;
		outn(__("Migrating data to queues_config.."));
		$sql = "SELECT id, data context FROM queues WHERE keyword = 'context'";
		$context_results = $db->getAll($sql, DB_FETCHMODE_ASSOC);
		if(DB::IsError($context_results)) {
			out(__("ERROR: accessing queues table obtaining context info, aborting"));
			$return_code = false;
			$got_items = false;
		} 
		$sql = "SELECT id, data rtone FROM queues WHERE keyword = 'rtone'";
		$rtone_results = $db->getAll($sql, DB_FETCHMODE_ASSOC);
		if(DB::IsError($context_results)) {
			out(__("ERROR: accessing queues table obtaining rtone info, aborting"));
			$return_code = false;
			$got_items = false;
		} 
		if ($got_items) {
			// Se obtuvieron context y rtone; armar un hash y luego obtener la lista de IDs
			//
			$context_hash = array();
			foreach ($context_results as $item) {
				$context_hash[$item['id']] = $item['context'];
			}
			$rtone_hash = array();
			foreach ($rtone_results as $item) {
				$rtone_hash[$item['id']] = $item['rtone'];
			}
			$sql = "SELECT DISTINCT id FROM `queues`";
			$queue_ids = $db->getAll($sql, DB_FETCHMODE_ASSOC);
			if(DB::IsError($queue_ids)) {
				out(__("ERROR: accessing queues table obtaining id list, aborting"));
				$return_code = false;
			} else {
				// Se obtuvieron los ids; ahora hay que recorrer y obtener la información de la tabla heredada
				// pero primero creemos un hash con la información de contexto
				foreach ($queue_ids as $item) {
					if (isset($context_hash[$item['id']])) {
						$queue_ids_hash[$item['id']]['ivr_id'] = ltrim('ivr-',$context_hash[$item['id']]);
					} else {
						$queue_ids_hash[$item['id']]['ivr_id'] = '';
					}
					if (isset($rtone_hash[$item['id']])) {
						$queue_ids_hash[$item['id']]['rtone'] = $rtone_hash[$item['id']];
					} else {
						$queue_ids_hash[$item['id']]['rtone'] = '0';
					}
				}
				// Ahora tenemos un queue_ids_hash con cada id único y el estado de ivr_id. El
				// resto de la información proviene de la tabla heredada extensions
				//
				foreach ($queue_ids as $item) {
					$account = $item['id']; // no pasar por addslashes() aquí

					$ivr_id = isset($queue_ids_hash['account']['ivr_id']) ? $queue_ids_hash['account']['ivr_id'] : '';
					$ivr_id = addslashes($ivr_id);
					$rtone  = isset($queue_ids_hash['account']['rtone']) ? $queue_ids_hash['account']['rtone'] : '';
					$rtone  = addslashes($rtone);

					// obtener el prefijo de CID
					//
					$sql = "SELECT args FROM extensions WHERE extension = '$account' AND context = 'ext-queues' AND application = 'SetCIDName'";
					list($args) = $db->getRow($sql);
					$prefix = explode('$',$args); //en la tabla como prefix${CALLERID(name)}
					$grppre = isset($prefix[0]) ?	$prefix[0] : '';	
					$grppre = addslashes($grppre);

					// obtener ALERT_INFO
					//
					$sql = "SELECT args FROM extensions WHERE extension = '$account' AND context = 'ext-queues' AND application = 'SetVar' AND args LIKE '__ALERT_INFO=%'";
					list($args) = $db->getRow($sql);
					$alertinfo = substr($args,strlen("__ALERT_INFO="));
					$alertinfo = isset($alertinfo) ? addslashes($alertinfo) : '';

					// obtener el tiempo máximo de espera, agentannounce y el nombre del comando Queue
					//
					$sql = "SELECT args,descr FROM extensions WHERE extension = '$account' AND context = 'ext-queues' AND application = 'Queue'";
					list($args, $descr) = $db->getRow($sql);
					$maxwait = explode(',',$args);  //en la tabla como queuenum,t,,,maxwait

					$agentannounce = isset($maxwait[3]) ? $maxwait[3] : '';
					$agentannounce = addslashes($agentannounce);
					$maxwait       = isset($maxwait[4]) ? $maxwait[4] : '';
					$maxwait       = addslashes($maxwait);
					$descr         = isset($descr) ? addslashes($descr) : '';

					// obtener joinannounce del comando Playback
					//
					$sql = "SELECT args FROM extensions WHERE extension = '$account' AND context = 'ext-queues' and application = 'Playback'";
					list($args) = $db->getRow($sql);
					$joinannounce = isset($args) && $args !== NULL ? addslashes($args) : ''; 
					

					// obtener la contraseña del comando AddQueueMember
					//
					$sql = "SELECT args FROM extensions WHERE extension = '$account*' AND context = 'ext-queues'";
					list($args) = $db->getRow($sql);
					$password_arr = explode(',',$args); //en la tabla como agent-add,account,password
					$password = isset($password_arr[2]) ? $password_arr[2] : '';
					$password = addslashes($password);

					// obtener el destino de failover (desc=jump)
					//
					$sql = "SELECT args FROM extensions WHERE extension = '".$account."' AND descr = 'jump' AND context = 'ext-queues'";
					list($args) = $db->getRow($sql);
					$dest = isset($args) ? addslashes($args) : '';

					// insertar cwignore, nuevo en la 2.4
					//
					$cwignore = '0';
					$account = addslashes($account);

					// Ya tenemos todo lo necesario para este id (account); insertarlo en la tabla queues_config
					$sql = 
					"INSERT INTO queues_config (extension, descr, grppre, alertinfo, joinannounce, ringing, agentannounce, maxwait, password, ivr_id, dest, cwignore)
         	VALUES 
					('$account', '$descr', '$grppre', '$alertinfo', '$joinannounce', '$rtone', '$agentannounce', '$maxwait', '$password', '$ivr_id', '$dest', '$cwignore')";
					$results = $db->query($sql);
					if (DB::IsError($results)) {
						outn(sprintf(__("ERROR: inserting data for row %s: %s.."),$account,$results->getMessage()));
						$return_code = false;
					}
				}
			}
			if ($return_code) {
				out(__("OK"));
			} else {
				out(__("ERROR were encountered"));
			}
		}
	} else {
		out(__("OK"));
	}
	// Migración a queues_config terminada

	// Ahora, si todo salió bien, se eliminará la antigua tabla queues y las entradas en la tabla extensions
	//
	if ($return_code) {
		outn(__("Dropping old queues table.."));
		$sql = "DROP TABLE IF EXISTS queues";
		$results = $db->query($sql);
		if (DB::IsError($results)) {
			out(sprintf(__("WARNING FAILED %s"),$results->getMessage()));
		} else {
			out(__("OK"));
		}

		outn(__("removing queues data extensions table.."));
		$sql = "DELETE FROM extensions WHERE context = 'ext-queues'";
		$results = $db->query($sql);
		if (DB::IsError($results)) {
			out(sprintf(__("WARNING FAILED %s"),$results->getMessage()));
		} else {
			out(__("OK"));
		}
	} else {
		return $return_code;
	}

	// Actualización de la versión 2.5
	outn(__("checking for qregex field.."));
	$sql = "SELECT `qregex` FROM queues_config";
	$check = $db->getRow($sql, DB_FETCHMODE_ASSOC);
	if(DB::IsError($check)) {
		// agregar campo nuevo
		$sql = "ALTER TABLE queues_config ADD `qregex` VARCHAR( 255 ) NULL ;";
		$result = $db->query($sql);
		if(DB::IsError($result)) {
			die_issabelpbx($result->getDebugInfo());
		}
		out(__("OK"));
	} else {
		out(__("already exists"));
	}
	outn(__("checking for destcontinue field.."));
        $sql = "SELECT `destcontinue` FROM queues_config";
        $check = $db->getRow($sql, DB_FETCHMODE_ASSOC);
        if(DB::IsError($check)) {
                // agregar campo nuevo
                $sql = "ALTER TABLE queues_config ADD `destcontinue` VARCHAR( 50 ) NOT NULL DEFAULT ''";
                $result = $db->query($sql);
                if(DB::IsError($result)) {
                        die_issabelpbx($result->getDebugInfo());
                }
                out(__("OK"));
        } else {
                out(__("already exists"));
        }


// Versión 2.5: migrar a ids de grabación
// Nota: a propósito no cambiamos la creación inicial de los
//       ids de grabación, ya que es más seguro, con todo el complejo código
//       de migración, quedarse con lo que funciona y
//       luego convertirlo aquí aunque sea nuevo.
//
outn(__("Checking if recordings need migration.."));
$sql = "SELECT agentannounce_id FROM queues_config";
$check = $db->getRow($sql, DB_FETCHMODE_ASSOC);
if(DB::IsError($check)) {
	//  Agregar el campo recording_id
	//
	out(__("migrating"));
	outn(__("adding agentannounce_id field.."));
  $sql = "ALTER TABLE queues_config ADD agentannounce_id INTEGER";
  $result = $db->query($sql);
  if(DB::IsError($result)) {
		out(__("fatal error"));
		die_issabelpbx($result->getDebugInfo()); 
	} else {
		out(__("ok"));
	}
	outn(__("adding joinannounce_id field.."));
  $sql = "ALTER TABLE queues_config ADD joinannounce_id INTEGER";
  $result = $db->query($sql);
  if(DB::IsError($result)) {
		out(__("fatal error"));
		die_issabelpbx($result->getDebugInfo()); 
	} else {
		out(__("ok"));
	}

	// Obtener todos los valores y reemplazarlos por recording_id
	//
	outn(__("migrate agentannounce to ids.."));
  $sql = "SELECT `extension`, `agentannounce` FROM `queues_config`";
	$results = $db->getAll($sql, DB_FETCHMODE_ASSOC);
	if(DB::IsError($results)) {
		out(__("fatal error"));
		die_issabelpbx($results->getDebugInfo());	
	}
	$migrate_arr = array();
	$count = 0;
	foreach ($results as $row) {
		if (trim($row['agentannounce']) != '') {
			$rec_id = recordings_get_or_create_id($row['agentannounce'], 'queues');
			$migrate_arr[] = array($rec_id, $row['extension']);
			$count++;
		}
	}
	if ($count) {
		$compiled = $db->prepare('UPDATE `queues_config` SET `agentannounce_id` = ? WHERE `extension` = ?');
		$result = $db->executeMultiple($compiled,$migrate_arr);
		if(DB::IsError($result)) {
			out(__("fatal error"));
			die_issabelpbx($result->getDebugInfo());	
		}
	}
	out(sprintf(__("migrated %s entries"),$count));

	outn(__("migrate joinannounce to ids.."));
  $sql = "SELECT `extension`, `joinannounce` FROM `queues_config`";
	$results = $db->getAll($sql, DB_FETCHMODE_ASSOC);
	if(DB::IsError($results)) {
		out(__("fatal error"));
		die_issabelpbx($results->getDebugInfo());	
	}
	$migrate_arr = array();
	$count = 0;
	foreach ($results as $row) {
		if (trim($row['joinannounce']) != '') {
			$rec_id = recordings_get_or_create_id($row['joinannounce'], 'queues');
			$migrate_arr[] = array($rec_id, $row['extension']);
			$count++;
		}
	}
	if ($count) {
		$compiled = $db->prepare('UPDATE `queues_config` SET `joinannounce_id` = ? WHERE `extension` = ?');
		$result = $db->executeMultiple($compiled,$migrate_arr);
		if(DB::IsError($result)) {
			out(__("fatal error"));
			die_issabelpbx($result->getDebugInfo());	
		}
	}
	out(sprintf(__("migrated %s entries"),$count));

	// Ahora eliminar el antiguo campo recording reemplazado por el nuevo campo id
	//
	outn(__("dropping agentannounce field.."));
  // sqlite no soporta la sintaxis drop, pero como ya se hizo el CREATE de la tabla correctamente, de todos modos no hace falta ejecutarlas
  if($amp_conf["AMPDBENGINE"] != "sqlite3")  {
	  $sql = "ALTER TABLE `queues_config` DROP `agentannounce`";
 	 $result = $db->query($sql);
	  if(DB::IsError($result)) { 
			out(__("no agentannounce field???"));
		} else {
			out(__("ok"));
		}
		outn(__("dropping joinannounce field.."));
	  $sql = "ALTER TABLE `queues_config` DROP `joinannounce`";
	  $result = $db->query($sql);
	  if(DB::IsError($result)) { 
			out(__("no joinannounce field???"));
		} else {
			out(__("ok"));
		}
	} else {
		out(__("already migrated"));
	}
  }

outn(__("checking for queuewait field.."));
$sql = "SELECT `queuewait` FROM queues_config";
$check = $db->getRow($sql, DB_FETCHMODE_ASSOC);
if(DB::IsError($check)) {
	// agregar campo nuevo
	$sql = "ALTER TABLE queues_config ADD `queuewait` TINYINT( 1 ) DEFAULT 0";
	$result = $db->query($sql);
	if(DB::IsError($result)) {
		die_issabelpbx($result->getDebugInfo());
	}
	out(__("OK"));
} else {
	out(__("already exists"));
}

outn(__("checking for use_queue_context field.."));
$sql = "SELECT `use_queue_context` FROM queues_config";
$check = $db->getRow($sql, DB_FETCHMODE_ASSOC);
if(DB::IsError($check)) {
	// agregar campo nuevo
	$sql = "ALTER TABLE queues_config ADD `use_queue_context` TINYINT( 1 ) DEFAULT 0";
	$result = $db->query($sql);
	if(DB::IsError($result)) {
		die_issabelpbx($result->getDebugInfo());
	}
	out(__("OK"));
} else {
	out(__("already exists"));
}

outn(__("checking for togglehint field.."));
$sql = "SELECT `togglehint` FROM queues_config";
$check = $db->getRow($sql, DB_FETCHMODE_ASSOC);
if(DB::IsError($check)) {
	// agregar campo nuevo
	$sql = "ALTER TABLE queues_config ADD `togglehint` TINYINT( 1 ) DEFAULT 0";
	$result = $db->query($sql);
	if(DB::IsError($result)) {
		die_issabelpbx($result->getDebugInfo());
	}
	out(__("OK"));
} else {
	out(__("already exists"));
}

outn(__("checking for qnoanswer field.."));
$sql = "SELECT `qnoanswer` FROM queues_config";
$check = $db->getRow($sql, DB_FETCHMODE_ASSOC);
if(DB::IsError($check)) {
        // agregar campo nuevo
	$sql = "ALTER TABLE queues_config ADD `qnoanswer` TINYINT( 1 ) DEFAULT 0";
        $result = $db->query($sql);
        if(DB::IsError($result)) {
                die_issabelpbx($result->getDebugInfo());
        }
        out(__("OK"));
} else {
        out(__("already exists"));
}

outn(__("checking for callconfirm field.."));
$sql = "SELECT `callconfirm` FROM queues_config";
$check = $db->getRow($sql, DB_FETCHMODE_ASSOC);
if(DB::IsError($check)) {
        // agregar campo nuevo
        $sql = "ALTER TABLE queues_config ADD `callconfirm` TINYINT( 1 ) DEFAULT 0";
        $result = $db->query($sql);
        if(DB::IsError($result)) {
                die_issabelpbx($result->getDebugInfo());
        }
        out(__("OK"));
} else {
        out(__("already exists"));
}  

outn(__("checking for callconfirm_id field.."));
$sql = "SELECT `callconfirm_id` FROM queues_config";
$check = $db->getRow($sql, DB_FETCHMODE_ASSOC);
if(DB::IsError($check)) {
        // agregar campo nuevo
        $sql = "ALTER TABLE queues_config ADD `callconfirm_id` INT";
        $result = $db->query($sql);
        if(DB::IsError($result)) {
                die_issabelpbx($result->getDebugInfo());
        }
        out(__("OK"));
} else {
        out(__("already exists"));
}

outn(__("checking for monitor_type field.."));
$sql = "SELECT `monitor_type` FROM queues_config";
$check = $db->getRow($sql, DB_FETCHMODE_ASSOC);
if(DB::IsError($check)) {
        // agregar campo nuevo
        $sql = "ALTER TABLE queues_config ADD `monitor_type` VARCHAR(5) DEFAULT NULL";
        $result = $db->query($sql);
        if(DB::IsError($result)) {
                die_issabelpbx($result->getDebugInfo());
        }
        out(__("OK"));
} else {
        out(__("already exists"));
}

outn(__("checking for monitor_heard field.."));
$sql = "SELECT `monitor_heard` FROM queues_config";
$check = $db->getRow($sql, DB_FETCHMODE_ASSOC);
if(DB::IsError($check)) {
        // agregar campo nuevo
        $sql = "ALTER TABLE queues_config ADD `monitor_heard` INT";
        $result = $db->query($sql);
        if(DB::IsError($result)) {
                die_issabelpbx($result->getDebugInfo());
        }
        out(__("OK"));
} else {
        out(__("already exists"));
}

outn(__("checking for monitor_spoken field.."));
$sql = "SELECT `monitor_spoken` FROM queues_config";
$check = $db->getRow($sql, DB_FETCHMODE_ASSOC);
if(DB::IsError($check)) {
        // agregar campo nuevo
        $sql = "ALTER TABLE queues_config ADD `monitor_spoken` INT";
        $result = $db->query($sql);
        if(DB::IsError($result)) {
                die_issabelpbx($result->getDebugInfo());
        }
        out(__("OK"));
} else {
        out(__("already exists"));
}

outn(__("checking for callback_id field.."));
$sql = "SELECT `callback_id` FROM queues_config";
$check = $db->getRow($sql, DB_FETCHMODE_ASSOC);
if(DB::IsError($check)) {
        // agregar campo nuevo
        $sql = "ALTER TABLE queues_config ADD `callback_id` varchar(8) NOT NULL default ''";
        $result = $db->query($sql);
        if(DB::IsError($result)) {
                die_issabelpbx($result->getDebugInfo());
        }
        out(__("OK"));
} else {
        out(__("already exists"));
}

$issabelpbx_conf =& issabelpbx_conf::create();

// QUEUES_PESISTENTMEMBERS
//
$set['value'] = true;
$set['defaultval'] =& $set['value'];
$set['readonly'] = 1;
$set['hidden'] = 0;
$set['level'] = 0;
$set['module'] = 'queues';
$set['category'] = 'Queues Module';
$set['emptyok'] = 0;
$set['sortorder'] = 10;
$set['name'] = 'Persistent Members';
$set['description'] = 'Queues: persistentmembers. Store each dynamic member in each queue in the astdb so that when asterisk is restarted, each member will be automatically read into their recorded queues.';
$set['type'] = CONF_TYPE_BOOL;
$issabelpbx_conf->define_conf_setting('QUEUES_PESISTENTMEMBERS',$set);

// QUEUES_LOGMEMBERNAME
//
$set['value'] = true;
$set['defaultval'] =& $set['value'];
$set['readonly'] = 1;
$set['hidden'] = 0;
$set['level'] = 0;
$set['module'] = 'queues';
$set['category'] = 'Queues Module';
$set['emptyok'] = 0;
$set['sortorder'] = 10;
$set['name'] = 'Log Member Name';
$set['description'] = 'Queues: log_membername_as_agent. Use member names on login/logout/pause/unapause events in queue_log';
$set['type'] = CONF_TYPE_BOOL;
$issabelpbx_conf->define_conf_setting('QUEUES_LOGMEMBERNAME',$set);


// QUEUES_SHARED_LASTCALL
//
$set['value'] = true;
$set['defaultval'] =& $set['value'];
$set['readonly'] = 1;
$set['hidden'] = 0;
$set['level'] = 0;
$set['module'] = 'queues';
$set['category'] = 'Queues Module';
$set['emptyok'] = 0;
$set['sortorder'] = 20;
$set['name'] = 'Honor Wrapup Time Across Queues';
$set['description'] = 'Queues: shared_lastcall, only valid with Asterisk 1.6+. This will make the lastcall and calls received be the same in members logged in more than one queue. This is useful to make the queue respect the wrapuptime of another queue for a shared member.';
$set['type'] = CONF_TYPE_BOOL;
$issabelpbx_conf->define_conf_setting('QUEUES_SHARED_LASTCALL',$set);

// QUEUES_UPDATECDR
//
$set['value'] = false;
$set['defaultval'] =& $set['value'];
$set['readonly'] = 0;
$set['hidden'] = 0;
$set['level'] = 0;
$set['module'] = 'queues';
$set['category'] = 'Queues Module';
$set['emptyok'] = 0;
$set['sortorder'] = 30;
$set['name'] = 'Set Agent Name in CDR dstchannel';
$set['description'] = 'Queues: updatecdr, only valid with Asterisk 1.6+. This option is implemented to mimic chan_agents behavior of populating CDR dstchannel field of a call with an agent name, which is set if available at the login time with AddQueueMember membername parameter, or with static members.';
$set['type'] = CONF_TYPE_BOOL;
$issabelpbx_conf->define_conf_setting('QUEUES_UPDATECDR',$set);

// QUEUES_MIX_MONITOR
//
$set['value'] = true;
$set['defaultval'] =& $set['value'];
$set['readonly'] = 0;
$set['hidden'] = 0;
$set['level'] = 0;
$set['module'] = 'queues';
$set['category'] = 'Queues Module';
$set['emptyok'] = 0;
$set['sortorder'] = 40;
$set['name'] = 'Use MixMonitor for Recordings';
$set['description'] = "Queues: monitor-type = MixMonitor. Setting true will use the MixMonitor application instead of Monitor so the concept of 'joining/mixing' the in/out files now goes away when this is enabled.";
$set['type'] = CONF_TYPE_BOOL;
$issabelpbx_conf->define_conf_setting('QUEUES_MIX_MONITOR',$set);

// QUEUES_HIDE_NOANSWER
//
$set['value'] = true;
$set['defaultval'] =& $set['value'];
$set['readonly'] = 0;
$set['hidden'] = 0;
$set['level'] = 0;
$set['module'] = 'queues';
$set['category'] = 'Queues Module';
$set['emptyok'] = 0;
$set['sortorder'] = 50;
$set['name'] = 'Hide Queue No Answer Option';
$set['description'] = 'It is possible for a queue to NOT Answer a call and still enter callers to the queue. The normal behavior is that all  allers are answered before entering the queue. If the call is not answered, it is possible that some early media delivery would still allow callers to hear recordings, MoH, etc. but this can be inconsistent and vary. Because of the volatility of this option, it is not displayed by default. If a queue is set to not answer, the setting will be displayed for that queue regardless of this setting.';
$set['type'] = CONF_TYPE_BOOL;
$issabelpbx_conf->define_conf_setting('QUEUES_HIDE_NOANSWER',$set);

// USEQUEUESTATE
//
$set['value'] = false;
$set['defaultval'] =& $set['value'];
$set['readonly'] = 0;
$set['hidden'] = 0;
$set['level'] = 3;
$set['module'] = 'queues';
$set['category'] = 'Queues Module';
$set['emptyok'] = 0;
$set['sortorder'] = 100;
$set['name'] = 'Asterisk Queues Patch 15168 Installed';
$set['description'] = 'Setting this flag will generate the required dialplan to integrate with the following Asterisk patch: <b>https://issues.asterisk.org/view.php?id=15168</b>. This setting is obsolete on Asterisk 1.8+ systems where the hint state is now standard and always used. This asterisk patch is only available on Asterisk 1.4, trying to use this setting on Asterisk 1.6 will break some queue behavior and should be avoided';
$set['type'] = CONF_TYPE_BOOL;
$issabelpbx_conf->define_conf_setting('USEQUEUESTATE',$set,true);

// GENERATE_LEGACY_QUEUE_CODES
//
$set['value'] = true;
$set['defaultval'] =& $set['value'];
$set['readonly'] = 0;
$set['hidden'] = 0;
$set['level'] = 3;
$set['module'] = 'queues';
$set['category'] = 'Queues Module';
$set['emptyok'] = 0;
$set['sortorder'] = 120;
$set['name'] = 'Generate queuenum*/** Login/off Codes';
$set['description'] = 'Queue login and out codes were historically queunum* and queunum**. These have been largely replaced by the *45 queue toggle codes. The legacy codes are required to login or out a third party user that is not the extension dialing. These can be removed from the system by setting this to false.';
$set['type'] = CONF_TYPE_BOOL;
$issabelpbx_conf->define_conf_setting('GENERATE_LEGACY_QUEUE_CODES',$set,true);


// QUEUES_EVENTS_WHEN_CALLED_DEFAULT
$set['value'] = true;
$set['defaultval'] =& $set['value'];
$set['readonly'] = 0;
$set['hidden'] = 0;
$set['level'] = 3;
$set['module'] = 'queues';
$set['category'] = 'Queues Module';
$set['emptyok'] = 0;
$set['sortorder'] = 120;
$set['name'] = 'Agent Called Events Default';
$set['description'] = 'Default state for AMI emit events related to an agent\'s call. This setting will only affect the default for NEW queues, it won\'t change existing queues or enfore the option on in new ones.';
$set['type'] = CONF_TYPE_BOOL;
$issabelpbx_conf->define_conf_setting('QUEUES_EVENTS_WHEN_CALLED_DEFAULT', $set, true);


// QUEUES_EVENTS_MEMBER_STATUS_DEFAULT
$set['value'] = false;
$set['defaultval'] =& $set['value'];
$set['readonly'] = 0;
$set['hidden'] = 0;
$set['level'] = 3;
$set['module'] = 'queues';
$set['category'] = 'Queues Module';
$set['emptyok'] = 0;
$set['sortorder'] = 120;
$set['name'] = 'Member Status Event Default';
$set['description'] = 'Default state for AMI to emit the QueueMemberStatus event. This setting will only affect the default for NEW queues, it won\'t change existing queues or enfore the option on in new ones.';
$set['type'] = CONF_TYPE_BOOL;
$issabelpbx_conf->define_conf_setting('QUEUES_EVENTS_MEMBER_STATUS_DEFAULT', $set, true);

// QUEUES_LOG_TRANSFERS
$set['value'] = true;
$set['defaultval'] =& $set['value'];
$set['readonly'] = 0;
$set['hidden'] = 0;
$set['level'] = 3;
$set['module'] = 'queues';
$set['category'] = 'Queues Module';
$set['emptyok'] = 0;
$set['sortorder'] = 120;
$set['name'] = 'Log Transfers';
$set['description'] = 'Register a TRANSFER event in the queue_log file if a Blind Transfer is detected. Useful for queue reporting tools like Asternic Call Center Stats PRO. Set it to false if you use direct device queue members instead of the default local channels.';
$set['type'] = CONF_TYPE_BOOL;
$issabelpbx_conf->define_conf_setting('QUEUES_LOG_TRANSFERS', $set, true);
