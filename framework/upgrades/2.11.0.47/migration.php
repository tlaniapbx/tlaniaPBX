<?php
global $amp_conf;
// install_amp runs this as root: the class from this (root-owned) source
// tree, never from AMPWEBROOT (asterisk-writable, path from amportal.conf);
// the framework module installer (asterisk) has it loaded already
if (!class_exists('issabelpbx_conf')) {
	include_once (__DIR__.'/../../amp_conf/htdocs/admin/libraries/issabelpbx_conf.class.php');
}
$issabelpbx_conf =& issabelpbx_conf::create();
$issabelpbx_conf->set_conf_values(array('JQUERYUI_VER' => '1.9.1'),true);
