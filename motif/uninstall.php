<?php

global $db;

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

$sql = 'SELECT * FROM `motif`';
$accounts = sql($sql, 'getAll', DB_FETCHMODE_ASSOC);

foreach($accounts as $list) {
	//Obtiene los ajustes de la DB y verifica si creamos una troncal
	$sql = 'SELECT * FROM `motif` WHERE `id` = '.$db->escapeSimple($list['id']);
	$a = sql($sql, 'getRow', DB_FETCHMODE_ASSOC);
	$s = unserialize($a['settings'], array('allowed_classes' => false));

	//Si creamos una troncal, la elimina
	if(isset($s['trunk_number'])) {
		core_trunks_del($s['trunk_number']);
	}

	//Si creamos una ruta, la elimina
	if(isset($s['obroute_number'])) {
		core_routing_delbyid($s['obroute_number']);
	}

	//Elimina nuestros ajustes de nuestra propia DB
	$sql = "DELETE FROM `motif` WHERE id = ".$db->escapeSimple($list['id']);
	sql($sql);
}

out("Dropping all relevant tables");
$sql = "DROP TABLE `motif`";
$result = $db->query($sql);