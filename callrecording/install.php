<?php

if (!defined('TLANIAPBX_IS_AUTH')) { die('No direct script access allowed'); }

global $db;

$autoincrement=(preg_match("/qlite/",$amp_conf["AMPDBENGINE"])) ? "AUTOINCREMENT":"AUTO_INCREMENT";

$sql = array();

$sql['callrecording']="CREATE TABLE IF NOT EXISTS callrecording (
    callrecording_id INTEGER NOT NULL PRIMARY KEY $autoincrement,
    callrecording_mode VARCHAR( 50 ) ,
    description VARCHAR( 50 ) ,
    dest VARCHAR( 255 )
)";

$sql['callrecording_module']="CREATE TABLE IF NOT EXISTS callrecording_module (
    extension varchar(50),
    cidnum varchar(50) default '',
    callrecording varchar(10),
    display varchar(20)
)";

foreach($sql as $t=>$s){
    if(preg_match("/mysql/",$amp_conf["AMPDBENGINE"]))  { $s.=" DEFAULT CHARSET=utf8mb4";   }
    $check = $db->query($s);
    if(DB::IsError($check)) {
        die_tlaniapbx("Can not create $t table\n");
    }
}

// Inicio: limpieza de filas huérfanas
// Antes de esta versión, eliminar una ruta entrante o saliente desde la barra de acciones (action=delete) no
// borraba la configuración que guarda este módulo. Se borran solo las filas cuya ruta ya no existe
// (NULL y '' cuentan como iguales); si la tabla de rutas no existe, la consulta falla y no se borra nada,
// y si está vacía (p. ej. durante una restauración) tampoco se borra nada.
$db->query("DELETE FROM callrecording_module WHERE display = 'did' AND EXISTS (SELECT 1 FROM incoming) AND NOT EXISTS (SELECT 1 FROM incoming i"
	." WHERE COALESCE(i.extension, '') = COALESCE(callrecording_module.extension, '')"
	." AND COALESCE(i.cidnum, '') = COALESCE(callrecording_module.cidnum, ''))");
$db->query("DELETE FROM callrecording_module WHERE display = 'routing' AND EXISTS (SELECT 1 FROM outbound_routes) AND NOT EXISTS"
	." (SELECT 1 FROM outbound_routes r WHERE r.route_id = callrecording_module.extension)");
// Fin: limpieza de filas huérfanas

?>
