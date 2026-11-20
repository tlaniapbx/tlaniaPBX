<?php
if (!defined('ISSABELPBX_IS_AUTH')) { die('No direct script access allowed'); }

// Elimina el código antiguo si todavía está
//

// No hace falta desinstalar los feature codes, ahora lo hace module_uninstall

sql('DROP TABLE IF EXISTS fax_details, fax_incoming, fax_users');
?>
