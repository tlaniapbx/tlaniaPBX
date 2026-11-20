<?php
if (!defined('ISSABELPBX_IS_AUTH')) { die('No direct script access allowed'); }

global $db;

// No molestarse en desinstalar los códigos de función, ahora module_uninstall lo hace

sql('DROP TABLE IF EXISTS queues_details');
sql('DROP TABLE IF EXISTS queues_config');

?>
