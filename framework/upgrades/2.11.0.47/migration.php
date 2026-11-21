<?php
global $amp_conf;
// install_amp ejecuta esto como root: la clase desde este código fuente (propiedad de root)
// árbol, nunca desde AMPWEBROOT (escribible por asterisk, ruta de amportal.conf);
// el instalador del módulo framework (asterisk) ya lo tiene cargado
if (!class_exists('tlaniapbx_conf')) {
	include_once (__DIR__.'/../../amp_conf/htdocs/admin/libraries/tlaniapbx_conf.class.php');
}
$tlaniapbx_conf =& tlaniapbx_conf::create();
$tlaniapbx_conf->set_conf_values(array('JQUERYUI_VER' => '1.9.1'),true);
