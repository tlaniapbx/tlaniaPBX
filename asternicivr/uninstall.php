<?php 
if (!defined('TLANIAPBX_IS_AUTH')) { die('No direct script access allowed'); }

$tlaniapbx_conf =& tlaniapbx_conf::create();
$tlaniapbx_conf->remove_conf_setting('IVR_REGISTER_OPTIONS_ASTERNIC');
out(__("done"));

