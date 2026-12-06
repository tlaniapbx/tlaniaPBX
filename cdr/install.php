<?php
/*
 * Tlania PBX
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Modified by Tlania: product name changed to Tlania; comments translated to Spanish; ported to PHP 8.5 and Asterisk 24; security and SQL fixes; bug fixes.
 * Modifications Copyright (c) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: Portions Copyright (C) 2011 Mikael Carlsson
 * SPDX-FileCopyrightText: Copyright 2013 Schmooze Com Inc.
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
if (!defined('TLANIAPBX_IS_AUTH')) { die('No direct script access allowed'); }
//	License for all code of this IssabelPBX module can be found in the license file inside the module directory
//  Portions Copyright (C) 2011 Mikael Carlsson
//	Copyright 2013 Schmooze Com Inc.
//
// Actualizar la base de datos cdr con el campo did
//
global $db;
global $amp_conf;

// Obtener el nombre de la base de datos y la tabla si están definidos; de lo contrario usar el valor predeterminado de TlaniaPBX
$db_name = !empty($amp_conf['CDRDBNAME'])?$amp_conf['CDRDBNAME']:"asteriskcdrdb";
$db_table_name = !empty($amp_conf['CDRDBTABLENAME'])?$amp_conf['CDRDBTABLENAME']:"cdr";

// si CDRDBHOST y CDRDBTYPE no están vacíos se asume una conexión externa y no se usa la conexión predeterminada
//
if (!empty($amp_conf["CDRDBHOST"]) && !empty($amp_conf["CDRDBTYPE"])) {
	// Solo servidores MySQL/MariaDB: PEAR DB está incluido con su controlador mysqli
	// únicamente (no existe controlador mysql ni pgsql en PHP 8 / en este paquete).
	$db_hash = array('mysql' => 'mysqli', 'mysqli' => 'mysqli');
	$cdr_db_type = strtolower(trim((string)$amp_conf["CDRDBTYPE"]));
	if (!isset($db_hash[$cdr_db_type])) {
		die_tlaniapbx(sprintf(__("Unsupported Remote CDR DB Type (CDRDBTYPE) '%s': only 'mysql' (MySQL/MariaDB) is supported. Fix it in Advanced Settings."), preg_replace('/[^A-Za-z0-9_.-]/', '?', $cdr_db_type)));
	}
	$db_type = $db_hash[$cdr_db_type];
	$db_host = trim((string)$amp_conf["CDRDBHOST"]);
	$db_user = empty($amp_conf["CDRDBUSER"]) ? $amp_conf["AMPDBUSER"] : $amp_conf["CDRDBUSER"];
	$db_pass = empty($amp_conf["CDRDBPASS"]) ? $amp_conf["AMPDBPASS"] : $amp_conf["CDRDBPASS"];
	// DSN en arreglo: la contraseña se pasa tal cual (la forma URL decodifica %xx y
	// depende de cómo se separen @ : / ? #).
	$datasource = array(
		'phptype'  => $db_type,
		'username' => $db_user,
		'password' => $db_pass,
		'database' => $db_name,
	);
	// CDRDBHOST puede ser "host", "host:port", "[ipv6]", "[ipv6]:port" o
	// "unix(/path/to/socket)", como en la forma de DSN en cadena que PEAR DB analizaba antes
	// (tlaniapbx_db_host_dsn() está definida en bootstrap.php)
	$datasource = array_merge($datasource, tlaniapbx_db_host_dsn($db_host));
	// un CDRDBPORT no numérico se ignora (antes se convertía en el puerto 0)
	if (isset($amp_conf["CDRDBPORT"]) && ctype_digit(trim((string)$amp_conf["CDRDBPORT"]))) {
		$datasource['port'] = (int) trim((string)$amp_conf["CDRDBPORT"]);
	}
	unset($cdr_db_type);
	$dbcdr = DB::connect($datasource); // intentar la conexión
	if(DB::isError($dbcdr)) {
		die_tlaniapbx($dbcdr->getDebugInfo()); 
	}
} else {
	$dbcdr = $db;
}

if (! function_exists("out")) {
        function out($text) {
                echo $text."<br />";
        }
}
out(__("Checking if field did is present in cdr table.."));
$sql = "SELECT did FROM $db_name.$db_table_name";
$confs = $dbcdr->getRow($sql, DB_FETCHMODE_ASSOC);
if (DB::IsError($confs)) { // sin error... ya existe
  out(__("Adding did field to cdr"));
  out(__("This might take a while......"));
  $sql = "ALTER TABLE $db_name.$db_table_name ADD did VARCHAR ( 50 ) NOT NULL DEFAULT ''";
  $results = $dbcdr->query($sql);
  if(DB::IsError($results)) {
    die($results->getMessage());
  }
  out(__("Added field did to cdr"));
} else {
  out(__("did field already present."));
}

out(__("Checking if field recordingfile is present in cdr table.."));
$sql = "SELECT recordingfile FROM $db_name.$db_table_name";
$confs = $dbcdr->getRow($sql, DB_FETCHMODE_ASSOC);
if (DB::IsError($confs)) { // sin error... ya existe
    out(__("Adding recordingfile field to cdr"));
    $sql = "ALTER TABLE $db_name.$db_table_name ADD recordingfile VARCHAR ( 255 ) NOT NULL DEFAULT ''";
    $results = $dbcdr->query($sql);
    if(DB::IsError($results)) {
        out(__('Unable to add recordingfile field to cdr table'));
        tlaniapbx_log(IPBX_LOG_ERROR,"failed to add recordingfile field to cdr table");
    } else {
        out(__("Added field recordingfile to cdr"));
    }
} else {
      out(__("recordingfile field already present."));
}

$cid_fields = array('cnum', 'cnam', 'outbound_cnum', 'outbound_cnam', 'dst_cnam');
foreach($cid_fields as $cf) {
	out(__("Checking if field $cf is present in cdr table.."));
	$sql = "SELECT $cf FROM $db_name.$db_table_name";
	$confs = $dbcdr->getRow($sql, DB_FETCHMODE_ASSOC);
	if (DB::IsError($confs)) { // sin error... ya existe
    	out(__("Adding $cf field to cdr"));
    	$sql = "ALTER TABLE $db_name.$db_table_name ADD $cf VARCHAR ( 40 ) NOT NULL DEFAULT ''";
    	$results = $dbcdr->query($sql);
    	if(DB::IsError($results)) {
        	out(__("Unable to add $cf field to cdr table"));
        	tlaniapbx_log(IPBX_LOG_ERROR,"failed to add $cf field to cdr table");
    	} else {
        	out(__("Added field $cf to cdr"));
					// TODO: agregar una notificación única sobre las búsquedas antiguas por el campo src y la consulta que se podría
					// hacer si el usuario quiere llevar eso al campo cnum.
    	}
	} else {
      	out(__("$cf field already present."));
	}
}


// Índice de dstchannel: Llamadas perdidas (REP-017) y otros reportes buscan los tramos
// Local/…;2 por dstchannel; sin índice, un mes de CDR (127 mil llamadas) tardaba 72 s.
// Las tablas nuevas ya lo traen (framework/SQL/cdr_mysql_table.sql); aquí se agrega una sola vez
// a una tabla existente, también a una tabla cdr restaurada o importada de otra central. Basta
// cualquier índice cuya primera columna sea dstchannel, con cualquier nombre.
out(__("Checking if an index on dstchannel is present in cdr table.."));
$cdr_indexes = $dbcdr->getAll("SHOW INDEX FROM `$db_name`.`$db_table_name`", DB_FETCHMODE_ASSOC);
if (DB::IsError($cdr_indexes)) {
	out(__("Unable to read the indexes of the cdr table"));
	tlaniapbx_log(IPBX_LOG_ERROR, "failed to read the indexes of the cdr table: ".$cdr_indexes->getMessage());
} else {
	$cdr_has_index = false;
	foreach ($cdr_indexes as $cdr_index) {
		if ((int)$cdr_index['Seq_in_index'] === 1 && strcasecmp($cdr_index['Column_name'], 'dstchannel') === 0) {
			$cdr_has_index = true;
		}
	}
	if ($cdr_has_index) {
		out(__("dstchannel index already present."));
	} else {
		out(__("Adding dstchannel index to cdr"));
		out(__("This might take a while......"));
		$results = $dbcdr->query("ALTER TABLE `$db_name`.`$db_table_name` ADD INDEX `dstchannel` (`dstchannel`)");
		if (DB::IsError($results)) {
			out(__("Unable to add dstchannel index to cdr table"));
			tlaniapbx_log(IPBX_LOG_ERROR, "failed to add dstchannel index to cdr table: ".$results->getMessage());
		} else {
			out(__("Added dstchannel index to cdr"));
		}
	}
	unset($cdr_index, $cdr_has_index);
}
unset($cdr_indexes);

$db_cel_name = !empty($amp_conf['CELDBNAME'])?$amp_conf['CELDBNAME']:$db_name;
$db_cel_table_name = !empty($amp_conf['CELDBTABLENAME'])?$amp_conf['CELDBTABLENAME']:"cel";
outn(__("Creating $db_cel_table_name if needed.."));
$sql = "
CREATE TABLE IF NOT EXISTS `" . $db_cel_name . "`.`" . $db_cel_table_name . "` (
  `id` int(11) NOT NULL auto_increment,
  `eventtype` varchar(30) NOT NULL,
  `eventtime` datetime NOT NULL,
  `cid_name` varchar(80) NOT NULL,
  `cid_num` varchar(80) NOT NULL,
  `cid_ani` varchar(80) NOT NULL,
  `cid_rdnis` varchar(80) NOT NULL,
  `cid_dnid` varchar(80) NOT NULL,
  `exten` varchar(80) NOT NULL,
  `context` varchar(80) NOT NULL,
  `channame` varchar(80) NOT NULL,
  `src` varchar(80) NOT NULL,
  `dst` varchar(80) NOT NULL,
  `channel` varchar(80) NOT NULL,
  `dstchannel` varchar(80) NOT NULL,
  `appname` varchar(80) NOT NULL,
  `appdata` varchar(1024) NOT NULL,
  `amaflags` int(11) NOT NULL,
  `accountcode` varchar(20) NOT NULL,
  `uniqueid` varchar(32) NOT NULL,
  `linkedid` varchar(32) NOT NULL,
  `peer` varchar(1024) NOT NULL,
  `userdeftype` varchar(255) NOT NULL,
  `eventextra` varchar(255) NOT NULL default '',
  `userfield` varchar(255) NOT NULL,
  PRIMARY KEY  (`id`),
  KEY `uniqueid_index` (`uniqueid`),
  KEY `linkedid_index` (`linkedid`)
)
";
$check = $dbcdr->query($sql);
if(DB::IsError($check)) {
	die_tlaniapbx("Can not create $db_cel_table_name table");
} else {
	out(__("OK"));
}

// En un puente con varios canales (paging, conferencias) Asterisk escribe la
// lista de los otros canales en peer, y cadenas Dial completas en appdata: el
// los antiguos varchar(80)/varchar(240) hacían que MariaDB en modo estricto rechazara esas filas de CEL.
foreach (array('peer', 'appdata') as $col) {
	$len = $dbcdr->getOne("SELECT CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = "
		.$dbcdr->quoteSmart($db_cel_name)." AND TABLE_NAME = ".$dbcdr->quoteSmart($db_cel_table_name)
		." AND COLUMN_NAME = ".$dbcdr->quoteSmart($col));
	if (!DB::IsError($len) && $len !== null && (int)$len < 1024) {
		outn(sprintf(__("Widening %s.%s to 1024.."), $db_cel_table_name, $col));
		$r = $dbcdr->query("ALTER TABLE `$db_cel_name`.`$db_cel_table_name` MODIFY `$col` varchar(1024) NOT NULL");
		out(DB::IsError($r) ? __("FAILED") : __("OK"));
	}
}

$tlaniapbx_conf =& tlaniapbx_conf::create();
if (!$tlaniapbx_conf->conf_setting_exists('CEL_ENABLED')) {
	// CEL_ENABLED
	//
	//$value = $dbcdr->getOne("SELECT count(*) FROM $db_cel_name.$db_cel_table_name") > 0 ? true : false;
	$value = true;
	$set['value'] = $value;
	$set['defaultval'] = false;
	$set['readonly'] = 0;
	$set['hidden'] = 0;
	$set['level'] = 3;
	$set['module'] = 'cdr';
	$set['category'] = 'CDR Report Module';
	$set['emptyok'] = 0;
	$set['sortorder'] = 10;
	$set['name'] = 'Enable CEL Reporting';
	$set['description'] = 'Setting this true will enable the CDR module to drill down on CEL data for each CDR. Although the CDR module will assure there is a CEL table available, the reporting functionality in Asterisk and associated ODBC database and CEL configuration must be done outside of TlaniaPBX either by the user or at the Distro level.';
	$set['type'] = CONF_TYPE_BOOL;
	$tlaniapbx_conf->define_conf_setting('CEL_ENABLED',$set,true);
}
