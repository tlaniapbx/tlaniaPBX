<?php
if (!defined('ISSABELPBX_IS_AUTH')) { die('No direct script access allowed'); }

// Eliminar todos los árboles de followme. Esta función selecciona de la tabla users
// y no de la tabla findmefollow porque el código de desinstalación elimina las tablas
// antes de ejecutar el script de desinstalación. (probablemente debería ser al revés, pero...)
// De todos modos probablemente es mejor así, ya que no hay problema si el usuario
// no tiene configuraciones de followme y quién sabe ... quizás quedaron algunas sueltas
// quedado de algún modo.


// TODO, ¿se necesita esto...?
// ¿es global...? ¿qué pasa si se incluye este archivo
// desde una función...?
global $astman;
global $amp_conf;

// No molestarse en desinstalar los feature codes, ahora lo hace module_uninstall

$sql = "SELECT * FROM users";
$userresults = sql($sql,"getAll",DB_FETCHMODE_ASSOC);
	
//agregar detalles a astdb
if ($astman) {
	foreach($userresults as $usr) {
		extract($usr);
		$astman->database_deltree("AMPUSER/".$grpnum."/followme");
	}	
} else {
	echo __("Cannot connect to Asterisk Manager as user ").$amp_conf["AMPMGRUSER"];
}

sql('DROP TABLE IF EXISTS findmefollow');

?>
