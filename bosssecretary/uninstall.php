<?php



// se eliminarán los códigos de función

$fct = new featurecode('bosssecretary', 'bsc_toggle');
$fcu = new featurecode('bosssecretary', 'bsc_on');
$fcl = new featurecode('bosssecretary', 'bsc_off');


$fcl->delete();
$fcu->delete();
$fct->delete();


unset($fcl);
unset($fcu);
unset($fct);

// códigos de función eliminados

// se eliminará el árbol de bosssecretary

global $astman;
global $amp_conf;



//agregar detalles a astdb
if ($astman) {
        $astman->database_deltree("bosssecretary/group");
} else {
        echo __("Cannot connect to Asterisk Manager as user ").$amp_conf["AMPMGRUSER"];
}


// árbol de bosssecretary eliminado

?>
