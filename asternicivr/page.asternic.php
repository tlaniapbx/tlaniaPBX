<?php 
if (!defined('ISSABELPBX_IS_AUTH')) { die('No direct script access allowed'); }

/*
 * La función que antes alimentaba esta página (junto con la tabla
 * asternicivr_options que leía y el manejador de guardado asternicivr_configprocess) se eliminó
 * upstream cuando este módulo pasó a ser una Advanced Setting
 * (IVR_REGISTER_OPTIONS_ASTERNIC); la entrada de menú se fue con ella. Esta página
 * solo sigue accesible mediante una solicitud directa ?display=asternic, por lo que
 * se degrada a un aviso explícito en lugar de fallar por la función inexistente
 * (un fatal de PHP 8 por función no definida).
 */
echo '<h2 id="title">' . __('Asternic IVR') . '</h2>';
echo '<div class="notification is-warning"><p>'
	. __('Functionality unavailable: IVR selection logging is now configured in Advanced Settings (IVR_REGISTER_OPTIONS_ASTERNIC).')
	. '</p></div>';
return;
