<?php 
if (!defined('ISSABELPBX_IS_AUTH')) { die('No direct script access allowed'); }

/*
 * The settings getter that used to feed this page (and the
 * asternicivr_options table it read, plus the asternicivr_configprocess save
 * handler) was removed upstream when this module became an Advanced Setting
 * (IVR_REGISTER_OPTIONS_ASTERNIC); the menu entry went with it. This page
 * only remains reachable through a direct ?display=asternic request, so
 * degrade to an explicit notice instead of fatalling on the missing function
 * (a PHP 8 fatal on undefined function).
 */
echo '<h2 id="title">' . __('Asternic IVR') . '</h2>';
echo '<div class="notification is-warning"><p>'
	. __('Functionality unavailable: IVR selection logging is now configured in Advanced Settings (IVR_REGISTER_OPTIONS_ASTERNIC).')
	. '</p></div>';
return;
