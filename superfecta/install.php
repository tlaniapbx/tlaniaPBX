<?php

if (! function_exists("out")) {
	function out($text) {
		echo $text."<br />";
	}
}

if (! function_exists("outn")) {
	function outn($text) {
		echo $text;
	}
}

// Establece permisos de ejecución para el script AGI
chmod(dirname(__FILE__) . '/agi/superfecta.agi', 0755);

$autoincrement=(preg_match("/qlite/",$amp_conf["AMPDBENGINE"])) ? "AUTOINCREMENT":"AUTO_INCREMENT";

//una lista de las columnas que deben incluirse en la tabla. Las funciones de abajo agregarán y eliminarán columnas según haga falta.
$cols['source'] = "varchar(170) NOT NULL";
$cols['field'] = "varchar(170) NOT NULL";
$cols['value'] = "text default NULL";

// crea las tablas de opciones si no existen
$sql = "CREATE TABLE IF NOT EXISTS superfectaconfig (";
foreach ($cols as $key => $val) {
	$sql .= $key . ' ' . $val . ', ';
}
$sql .= "PRIMARY KEY (source, field))";
$check = $db->query($sql);
if (DB::IsError($check)) {
	die_tlaniapbx("Can not create superfectaconfig table: " . $sql . " - " . $check->getMessage() . "<br>");
}

//crea la tabla de caché
$sql = "CREATE TABLE IF NOT EXISTS superfectacache (
	number BIGINT UNSIGNED NOT NULL,
	callerid VARCHAR(45) NOT NULL,
	dateentered DATETIME NOT NULL,
	PRIMARY KEY (number)
)";
$check = $db->query($sql);
if (DB::IsError($check)) {
	die_tlaniapbx("Can not create superfectacache table: " . $check->getMessage() . "<br>");
}

//crea la tabla de búsqueda entrante
$sql = "CREATE TABLE IF NOT EXISTS superfecta_to_incoming (
		superfecta_to_incoming_id INTEGER NOT NULL PRIMARY KEY $autoincrement,
		extension VARCHAR(50) DEFAULT NULL,
		cidnum VARCHAR(50) DEFAULT NULL
	) ";
if(preg_match("/mysql/",$amp_conf["AMPDBENGINE"]))  { $sql.=" DEFAULT CHARSET=utf8mb4";  }


$check = $db->query($sql);
if (DB::IsError($check)) {
	die_tlaniapbx("Can not create superfecta_to_incoming table: " . $check->getMessage() . "<br>");
}

if(preg_match("/qlite/",$amp_conf["AMPDBENGINE"])) {
	$sql = "CREATE UNIQUE INDEX exten ON superfecta_to_incoming(`extension`,`cidnum`)";
} else {
	$sql = "ALTER TABLE superfecta_to_incoming ADD UNIQUE KEY `exten` (`extension`,`cidnum`)";
}
$check = $db->query($sql);


// Crea las tablas de Multifecta
$sql = "CREATE TABLE IF NOT EXISTS superfecta_mf (
	superfecta_mf_id INTEGER NOT NULL PRIMARY KEY $autoincrement,
	timestamp_start DOUBLE DEFAULT NULL ,
	timestamp_end DOUBLE DEFAULT NULL,
	scheme VARCHAR(64) DEFAULT NULL,
	cidnum VARCHAR(50) DEFAULT NULL,
	extension VARCHAR(50) DEFAULT NULL,
	prefix VARCHAR(50) DEFAULT NULL,
	debug TINYINT(4) DEFAULT NULL,
	winning_child_id INTEGER DEFAULT NULL,
	spam_child_id INTEGER DEFAULT NULL
)";
$check = $db->query($sql);
if (DB::IsError($check)) {
	die_tlaniapbx("Can not create superfecta_mf table: " . $check->getMessage() . "<br>");
}
if(preg_match("/qlite/",$amp_conf["AMPDBENGINE"])) {
	$sql = "CREATE INDEX start_time ON superfecta_mf(`timestamp_start`)";
} else {
	$sql = "ALTER TABLE superfecta_mf ADD INDEX `start_time` (`timestamp_start`)";
}
$check = $db->query($sql);

$sql = "CREATE TABLE IF NOT EXISTS superfecta_mf_child (
	superfecta_mf_child_id INTEGER NOT NULL PRIMARY KEY $autoincrement,
	superfecta_mf_id INTEGER DEFAULT NULL,
	priority INT(11) DEFAULT NULL,
	source VARCHAR(128) DEFAULT NULL,
	timestamp_start DOUBLE DEFAULT NULL,
	timestamp_cnam DOUBLE DEFAULT NULL,
	timestamp_end DOUBLE DEFAULT NULL,
	spam INT(11) DEFAULT NULL,
	spam_text VARCHAR(64) DEFAULT NULL,
	cnam VARCHAR(128) DEFAULT NULL,
	cached TINYINT(4) DEFAULT NULL,
	debug_result TEXT,
	error_result TEXT
)";
$check = $db->query($sql);
if (DB::IsError($check)) {
	die_tlaniapbx("Can not create superfecta_mf_child table: " . $check->getMessage() . "<br>");
}

if(preg_match("/qlite/",$amp_conf["AMPDBENGINE"])) {
	$sql = "CREATE INDEX start_time_2 ON superfecta_mf_child(`timestamp_start`)";
} else {
	$sql = "ALTER TABLE superfecta_mf_child ADD INDEX `start_time_2` (`timestamp_start`)";
}
$check = $db->query($sql);

if(preg_match("/qlite/",$amp_conf["AMPDBENGINE"])) {
	$sql = "CREATE INDEX superfecta_mf_id ON superfecta_mf_child(`superfecta_mf_id`)";
} else {
	$sql = "ALTER TABLE superfecta_mf_child ADD INDEX `superfecta_mf_id` (`superfecta_mf_id`)";
}
$check = $db->query($sql);


if(preg_match("/mysql/",$amp_conf["AMPDBENGINE"])) {

//verifica que las columnas correctas estén en la tabla.
$curret_cols = array();
$res = $db->tableInfo('superfectaconfig');
foreach($res as $idx=>$row) {
	if (array_key_exists($row['name'], $cols)) {
		$curret_cols[] = $row['name'];
		//asegura que tenga la definición más reciente
		$sql = "ALTER TABLE superfectaconfig MODIFY " . $row['name'] . " " . $cols[$row['name']];
		$check = $db->query($sql);
		if (DB::IsError($check)) {
			die_tlaniapbx("Can not update column " . $row['name'] . ": " . $check->getMessage() . "<br>");
		}
	} else {
		//elimina la columna
		$sql = "ALTER TABLE superfectaconfig DROP COLUMN " . $row['name'];
		$check = $db->query($sql);
		if (DB::IsError($check)) {
			die_tlaniapbx("Can not remove column " . $row['name'] . ": " . $check->getMessage() . "<br>");
		} else {
			print 'Removed no longer needed column ' . $row['name'] . ' from superfectaconfig table.<br>';
		}
	}
}


//agrega las columnas que todavía no están en la tabla
foreach ($cols as $key => $val) {
	if (!in_array($key, $curret_cols)) {
		$sql = "ALTER TABLE superfectaconfig ADD " . $key . " " . $val;
		$check = $db->query($sql);
		if (DB::IsError($check)) {
			die_tlaniapbx("Can not add column " . $key . ": " . $check->getMessage() . "<br>");
		} else {
			print 'Added column ' . $key . ' to superfectaconfig table.<br>';
		}
	}
}
}

//mueve los valores de la tabla antigua a la nueva si hace falta
$sql = "SELECT * FROM superfectaoptions LIMIT 1;";
$res = $db->query($sql);
if (!DB::IsError($res)) {
	//como es una actualización desde la versión antigua, probablemente no tenga aquí los valores por defecto
	$sql = "REPLACE INTO superfectaconfig (source,field,value) VALUES('Trunk_Provided','Ignore_Keywords','unknown, wireless, toll free, unlisted')";
	$db->query($sql);
	$sql = "REPLACE INTO superfectaconfig (source,field,value) VALUES('Superfecta_Cache','Cache_Timeout','120')";
	$db->query($sql);

	while ($row = $res->fetchRow(DB_FETCHMODE_ASSOC)) {
		foreach ($row as $key => $val) {
			switch ($key) {
				case 'prefix_url':
				$sql = "REPLACE INTO superfectaconfig (source,field,value) VALUES('base','Prefix_URL','$val')";
				break;
				case 'curl_timeout':
				$sql = "REPLACE INTO superfectaconfig (source,field,value) VALUES('base','Curl_Timeout','$val')";
				break;
				case 'whocalledusername':
				$sql = "REPLACE INTO superfectaconfig (source,field,value) VALUES('Who_Called','Username','$val')";
				break;
				case 'whocalledpassword':
				$sql = "REPLACE INTO superfectaconfig (source,field,value) VALUES('Who_Called','Password','$val')";
				break;
				case 'whocalledthreshold':
				$sql = "REPLACE INTO superfectaconfig (source,field,value) VALUES('Who_Called','SPAM_Threshold','$val')";
				break;
				case 'sugarcrmdbhost':
				$sql = "REPLACE INTO superfectaconfig (source,field,value) VALUES('SugarCRM','DB_Host','$val')";
				break;
				case 'sugarcrmdbname':
				$sql = "REPLACE INTO superfectaconfig (source,field,value) VALUES('SugarCRM','DB_Name','$val')";
				break;
				case 'sugarcrmdbuser':
				$sql = "REPLACE INTO superfectaconfig (source,field,value) VALUES('SugarCRM','DB_User','$val')";
				break;
				case 'sugarcrmdbpassword':
				$sql = "REPLACE INTO superfectaconfig (source,field,value) VALUES('SugarCRM','DB_Password','$val')";
				break;
				case 'sugarcrmsearchtype':
				$sql = "REPLACE INTO superfectaconfig (source,field,value) VALUES('SugarCRM','Search_Type','$val')";
				break;
				case 'sources':
				$sql = "REPLACE INTO superfectaconfig (source,field,value) VALUES('base','sources','$val')";
				break;
				case 'spamthreshold':
				$sql = "REPLACE INTO superfectaconfig (source,field,value) VALUES('PhoneSpamFilter','SPAM_Threshold','$val')";
				break;
				case 'spamtext':
				$sql = "REPLACE INTO superfectaconfig (source,field,value) VALUES('base','SPAM_Text','$val')";
				break;
			}
			$check = $db->query($sql);
			if (DB::IsError($check)) {
				die_tlaniapbx("Can not copy value into superfectaconfig table: " . $check->getMessage() . "\n");
			}
		}
	}
	print 'Copying Values from existing table<br>';

	$sql = "DROP TABLE IF EXISTS superfectaoptions";
	$check = $db->query($sql);
	if (DB::IsError($check)) {
		die_tlaniapbx("Can not delete superfectaoptions table: " . $check->getMessage() . "\n");
	}
}

//si la tabla superfectaconfig está vacía, la llena con algunos valores por defecto.
$sql = "SELECT * FROM superfectaconfig LIMIT 1;";
$settings = sql($sql,"getAll",DB_FETCHMODE_ASSOC);
if (count($settings)==0) {
	print 'Installing Default Values.<br>';
	$sql = "REPLACE INTO superfectaconfig (source,field,value) VALUES('base_Default','order','0')";
	$db->query($sql);
	$sql = "REPLACE INTO superfectaconfig (source,field,value) VALUES('base_Default','Curl_Timeout','3')";
	$db->query($sql);
	$sql = "REPLACE INTO superfectaconfig (source,field,value) VALUES('base_Default','SPAM_Text','SPAM')";
	$db->query($sql);
	$sql = "REPLACE INTO superfectaconfig (source,field,value) VALUES('base_Default','sources','Asterisk_Phonebook,Superfecta_Cache,Trunk_Provided,Telco_Data')";
	$db->query($sql);
	$sql = "REPLACE INTO superfectaconfig (source,field,value) VALUES('Trunk_Provided','Ignore_Keywords','unknown, wireless, toll free, unlisted')";
	$db->query($sql);
	$sql = "REPLACE INTO superfectaconfig (source,field,value) VALUES('Superfecta_Cache','Cache_Timeout','120')";
	$db->query($sql);
	$sql = "REPLACE INTO superfectaconfig (source,field,value) VALUES('PhoneSpamFilter','SPAM_Threshold','5')";
	$db->query($sql);
}

//determina si es una base de datos previa a los esquemas y la actualiza si hace falta
$sql = "SELECT * FROM superfectaconfig WHERE source = 'base' LIMIT 1";
$settings = sql($sql,"getAll",DB_FETCHMODE_ASSOC);
if (count($settings)>0) {
	//elimina los archivos de fuentes soportadas que no se usan.
	$sql = "SELECT value FROM superfectaconfig WHERE source = 'base' AND field = 'sources' LIMIT 1";
	$res = $db->query($sql);
	if (!DB::IsError($res)) {
		while ($row = $res->fetchRow(DB_FETCHMODE_ASSOC)) {
			if ($row['value'] != '') {
				$sources = explode(',', $row['value']);
				foreach ($sources as $key => $val) {
					$sources[$key] = $val;
				}
			}

			$supported_sources = array('Addresses', 'Any_Who', 'AsteriDex', 'Asterisk_Phonebook', 'CanPagesCa', 'Google', 'Infobel_Belgium', 'MySQL_DB', 'Open79XX', 'PhoneSpamFilter', 'SugarCRM', 'Superfecta_Cache', 'Telco_Data', 'Trunk_Provided', 'VoIPCNAM', 'White_Pages', 'Who_Called', 'Yellow_Pages');
			foreach ($supported_sources as $val) {
				if (!in_array($val, $sources) && file_exists('modules/superfecta/bin/source-' . $val . '.php')) {
					unlink('modules/superfecta/bin/source-' . $val . '.php');
				}
			}
		}
	}

	//convierte los valores de la era previa a los esquemas a un Esquema por defecto
	$sql = "UPDATE superfectaconfig SET source = 'base_Default' WHERE source = 'base'";
	$db->query($sql);
	$sql = "REPLACE INTO superfectaconfig (source,field,value) VALUES('base_Default','order','0')";
	$db->query($sql);
	$sql = "UPDATE superfectaconfig SET source = CONCAT('Default_',source) WHERE source NOT LIKE 'base_%'";
	$db->query($sql);
}

//ajusta el orden de los esquemas de base cero a base uno si hace falta
$sql = "SELECT * FROM superfectaconfig WHERE field = 'order' AND value = 0";
$settings = sql($sql,"getAll",DB_FETCHMODE_ASSOC);
if (count($settings)>0) {
	//se encontró un valor de orden cero
	$sql = "UPDATE superfectaconfig SET value = (value + 1) WHERE field = 'order'";
	$res = $db->query($sql);
}

if ((function_exists('cidlookup_add')) && (function_exists('cidlookup_edit'))) {
	//limpia los registros cidlookup_incoming sobrantes que dejaron las desinstalaciones defectuosas de superfect < 2.2.4
	$sql = "delete c1 from cidlookup_incoming c1 left outer join cidlookup c2 on c1.cidlookup_id = c2.cidlookup_id where c2.cidlookup_id is null";
	$check = $db->query($sql);

	$sql = "SELECT * FROM `cidlookup` WHERE `description` = 'Caller ID Superfecta' LIMIT 1;";
	$settings = sql($sql,"getAll",DB_FETCHMODE_ASSOC);
	if (count($settings)>0) {
		print 'Upgrading database to remove CallerID Lookup dependency.<br>';
		// Mueve a la tabla de superfecta las rutas de entrada que usan superfecta para búsquedas de CID
		$sql = "INSERT IGNORE INTO superfecta_to_incoming (extension,cidnum) (SELECT c2.extension, c2.cidnum FROM cidlookup c1, cidlookup_incoming c2 WHERE c1.description = 'Caller ID Superfecta' AND c2.cidlookup_id = c1.cidlookup_id)";
		$res = $db->query($sql);
		// Elimina las rutas de entrada superfect de la tabla de cid lookup
		$sql = "delete c1, c2 from cidlookup_incoming c1, cidlookup c2
		where c1.cidlookup_id = c2.cidlookup_id
		AND c2.description = 'Caller ID Superfecta'";
		$res = $db->query($sql);
	}
}

$campos=array();
$res = $db->tableInfo('superfecta_to_incoming');
foreach($res as $idx=>$data) {
	$campos[]=$data['name'];
}
if (!in_array('scheme', $campos)) {
	$sql = 'ALTER TABLE `superfecta_to_incoming` ADD `scheme` VARCHAR(50) NOT NULL;';
	$db->query($sql);
}

//Intenta eliminar los symlinks rotos de la basura de 2.9
$done = false;
$dir_iterator = new RecursiveDirectoryIterator($amp_conf['AMPBIN']."/");
$iterator = new RecursiveIteratorIterator($dir_iterator, RecursiveIteratorIterator::SELF_FIRST);
foreach ($iterator as $filename) {
	$path_parts = pathinfo($filename);
	if((($path_parts['extension'] ?? '') == "php") && is_link($filename)) {
		$location = readlink($filename);
		if(($location) && (dirname($location) == dirname(__FILE__)."/bin") && !file_exists($location)) {
			out("Removing ".$filename);
			unlink($filename);
			$done = true;
		}
	}
}
if($done) {
	out("Removed old/broken symlinks");
}

// Elimina las entradas de las fuentes de Caller ID Lookup dejadas por instalaciones legacy de Superfecta
$sql = "SELECT * FROM `cidlookup` WHERE `description` = 'Caller ID Superfecta'";
$res = sql($sql,"getAll",DB_FETCHMODE_ASSOC);
if ( !DB::IsError($res) && count($res) != 0 ) {
	echo "Cleaning up remnants of legacy Superfecta installation.</p>";
	$sql = "DELETE FROM cidlookup WHERE description = 'Caller ID Superfecta'";
	$res = $db->query($sql);
}

// Inicio: limpieza de filas huérfanas
// Antes de esta versión, eliminar una ruta entrante desde la barra de acciones (action=delete) no
// borraba la configuración que guarda este módulo. Se borran solo las filas cuya ruta ya no existe
// (NULL y '' cuentan como iguales); si la tabla de rutas no existe, la consulta falla y no se borra nada,
// y si está vacía (p. ej. durante una restauración) tampoco se borra nada.
$db->query("DELETE FROM superfecta_to_incoming WHERE EXISTS (SELECT 1 FROM incoming) AND NOT EXISTS (SELECT 1 FROM incoming i"
	." WHERE COALESCE(i.extension, '') = COALESCE(superfecta_to_incoming.extension, '')"
	." AND COALESCE(i.cidnum, '') = COALESCE(superfecta_to_incoming.cidnum, ''))");
// Fin: limpieza de filas huérfanas
