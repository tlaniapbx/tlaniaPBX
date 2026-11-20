<?php
if (!defined('ISSABELPBX_IS_AUTH')) { die('No direct script access allowed'); }

// Eliminarlos todos aunque no debieran existir, por si acaso
//

// No molestarse en desinstalar los códigos de función, ahora module_uninstall lo hace

sql('DROP TABLE IF EXISTS recordings');

?>
