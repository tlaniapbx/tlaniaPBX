<?php
if (!defined('TLANIAPBX_IS_AUTH')) { die('No direct script access allowed'); }

global $db;
global $amp_conf;

$autoincrement=(preg_match("/qlite/",$amp_conf["AMPDBENGINE"])) ? "AUTOINCREMENT":"AUTO_INCREMENT";

// crear las tablas
$sql = "CREATE TABLE IF NOT EXISTS cidlookup (
	cidlookup_id INTEGER NOT NULL PRIMARY KEY $autoincrement,
	description varchar(50) NOT NULL,
	sourcetype varchar(100) NOT NULL,
	setvariable varchar(20) NOT NULL default 'cidname',
	cache tinyint(1) NOT NULL default '0',
	deptname varchar(30) default NULL,
	http_host varchar(30) default NULL,
	http_port varchar(30) default NULL,
	http_username varchar(30) default NULL,
	http_password varchar(30) default NULL,
	http_path varchar(100) default NULL,
	http_query varchar(100) default NULL,
	mysql_host varchar(60) default NULL,
	mysql_dbname varchar(60) default NULL,
	mysql_query text,
	mysql_username varchar(30) default NULL,
	mysql_password varchar(30) default NULL,
	mysql_charset varchar(30) default NULL,
	opencnam_account_sid varchar(34) default NULL,
	opencnam_auth_token varchar(34) default NULL
) ";

if(preg_match("/mysql/",$amp_conf["AMPDBENGINE"]))  { $sql.=" DEFAULT CHARSET=utf8mb4 ";  }

$check = $db->query($sql);
if (DB::IsError($check)) {
	die_tlaniapbx( "Can not create `cidlookup` table: " . $check->getMessage() .  "\n");
	return false;
} else {

	// Instalar una fuente de búsqueda de Caller ID OpenCNAM predeterminada, si se instala este
    // módulo por primera vez.
    /*
	outn(__("Installing OpenCNAM CallerID Lookup Sources..."));
	$sql = "INSERT INTO cidlookup (description, sourcetype, setvariable) VALUES ('OpenCNAM', 'opencnam', 'cidname')";
	$results = $db->query($sql);
	if (DB::IsError($results)) {
		out(__("Failed to add OpenCNAM CallerID Lookup Source: ").$results->getMessage());
		return false;
	} else {
		out(__("Done!"));
    }
    */

}



$sql = "CREATE TABLE IF NOT EXISTS cidlookup_incoming (
	cidlookup_id INT NOT NULL,
	extension VARCHAR(50),
	cidnum VARCHAR(30)
) ";
if(preg_match("/mysql/",$amp_conf["AMPDBENGINE"]))  { $sql.=" DEFAULT CHARSET=utf8mb4 ";  }


$check = $db->query($sql);
if (DB::IsError($check)) {
        die_tlaniapbx( "Can not create `cidlookup_incomming` table: " . $check->getMessage() .  "\n");
}

// primera actualización
$sql = "SELECT cache FROM cidlookup";
$check = $db->getRow($sql, DB_FETCHMODE_ASSOC);
if (DB::IsError($check)) {
	// agregar nuevo campo
	$sql = "ALTER TABLE cidlookup ADD cache INTEGER NOT NULL DEFAULT 0;";
	$result = $db->query($sql);
	if(DB::IsError($result)) {
		die_tlaniapbx($result->getMessage());
	}
}

$sql = "SELECT setvariable FROM cidlookup";
$check = $db->getRow($sql, DB_FETCHMODE_ASSOC);
if (DB::IsError($check)) {
	// agregar nuevo campo
	$sql = "ALTER TABLE cidlookup ADD setvariable VARCHAR(20) not null default 'cidname';";
	$result = $db->query($sql);
	if(DB::IsError($result)) {
		die_tlaniapbx($result->getMessage());
	}
}

outn(__("Migrating channel routing to Zap DID routing.."));
$sql = "SELECT channel FROM cidlookup_incoming";
$check = @$db->query($sql);
if (!DB::IsError($check)) {
	$chan_prefix = 'zapchan';
	$sql = "UPDATE cidlookup_incoming SET extension=CONCAT('$chan_prefix',channel), channel='' WHERE channel != ''";
	$results = $db->query($sql);
	if (DB::IsError($results)) {
 		out(__("FATAL: failed to transform old routes: ").$results->getMessage());
	} else {
		out(__("OK"));
		// sqlite3 no soporta ALTER...DROP. De todos modos esta tabla se configuró correctamente en el CREATE
		if($amp_conf["AMPDBENGINE"] != "sqlite3")  {
			outn(__("Removing deprecated channel field from incoming.."));
			$sql = "ALTER TABLE cidlookup_incoming DROP channel";
			$results = $db->query($sql);
			if (DB::IsError($results)) {
 			out(__("ERROR: failed: ").$results->getMessage());
			} else {
				out(__("OK"));
			}
		}
	}
} else {
	out(__("Not Needed"));
}

// Este campo se había agregado por error a incoming hace bastante tiempo
// quizás esto también debería agregarse a core.
// NOTE: ALTER / DROP no está soportado en SQLite3 anterior a 3.1.3.
outn(__("Checking for cidlookup field in core's incoming table.."));
$sql = "ALTER TABLE incoming DROP cidlookup";
$results = $db->query($sql);
if (DB::IsError($results)) {
	out(__("not present"));
} else {
	out(__("removed"));
}

// Agregar las nuevas columnas opencnam_account_sid y opencnam_auth_token
// si aún no existen. Esto hace que funcione la compatibilidad hacia atrás,
// ya que el soporte de OpenCNAM no estaba incluido en el módulo cidlookup antes de
// 2.10.0.2.
$sql='describe cidlookup';
$fields=$db->getAssoc($sql);
if (!array_key_exists('opencnam_account_sid',$fields) && !array_key_exists('opencnam_auth_token',$fields)) {

	// NOTE: ALTER / DROP no está soportado en SQLite3 anterior a 3.1.3.
	outn(__("Adding opencnam account columns to the cidlookup table..."));
	$sql = "ALTER TABLE cidlookup ADD opencnam_account_sid VARCHAR(34) DEFAULT NULL";
	$results = $db->query($sql);
	if (DB::IsError($results)) {
		out(__("Could not add opencnam_account_sid column to cidlookup table."));
	}

	$sql = "ALTER TABLE cidlookup ADD opencnam_auth_token VARCHAR(34) DEFAULT NULL";
	$results = $db->query($sql);
	if (DB::IsError($results)) {
		out(__("Could not add opencnam_auth_token column to cidlookup table."));
	}
	out(__("Done!"));

	outn(__("Installing OpenCNAM CallerID Lookup Sources..."));
	$sql = "INSERT INTO cidlookup (description, sourcetype, setvariable) VALUES ('OpenCNAM', 'opencnam', 'cidname')";
	$results = @$db->query($sql);
	if (DB::IsError($results)) {
		out(__("Failed to add OpenCNAM CallerID Lookup Source: ").$results->getMessage());
	} else {
		out(__("Done!"));
	}
} else {
	outn(__("Cleaning up duplicate OpenCNAM CallerID Lookup Sources..."));
	$sql = "SELECT * FROM cidlookup WHERE description = 'OpenCNAM' AND sourcetype = 'opencnam'";
	$sources = sql($sql,'getAll',DB_FETCHMODE_ASSOC);

	$total = count($sources);
	for($i = 0;$i < $total;$i++) {
		//Si estamos en el nivel pro, omitir la corrección
		if(!empty($sources[$i]['opencnam_account_sid'])) {
			continue;
		}

		//¡no eliminar la última línea restante!
		if($i != ($total - 1)) {
			$sql = "DELETE FROM cidlookup WHERE cidlookup_id=".$sources[$i]['cidlookup_id'];
			sql($sql);
		}
	}
	out(__("Done!"));
}

if (!$db->getAll('SHOW COLUMNS FROM cidlookup WHERE FIELD = "mysql_charset"')) {
	out("Adding MySQL charset field");
	sql('ALTER TABLE cidlookup ADD mysql_charset varchar(30) default NULL AFTER mysql_password');
}

// Inicio: limpieza de filas huérfanas
// Antes de esta versión, eliminar una ruta entrante desde la barra de acciones (action=delete) no
// borraba la configuración que guarda este módulo. Se borran solo las filas cuya ruta ya no existe
// (NULL y '' cuentan como iguales); si la tabla de rutas no existe, la consulta falla y no se borra nada,
// y si está vacía (p. ej. durante una restauración) tampoco se borra nada.
$db->query("DELETE FROM cidlookup_incoming WHERE EXISTS (SELECT 1 FROM incoming) AND NOT EXISTS (SELECT 1 FROM incoming i"
	." WHERE COALESCE(i.extension, '') = COALESCE(cidlookup_incoming.extension, '')"
	." AND COALESCE(i.cidnum, '') = COALESCE(cidlookup_incoming.cidnum, ''))");
// Fin: limpieza de filas huérfanas
