<?php
if (!defined('ISSABELPBX_IS_AUTH')) { die('No direct script access allowed'); }

// No molestarse en desinstalar los feature codes, ahora lo hace module_uninstall

sql('DROP TABLE IF EXISTS daynight');

?>
