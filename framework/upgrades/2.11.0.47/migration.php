<?php
global $amp_conf;
// install_amp ejecuta esto como root: la clase desde este código fuente (propiedad de root)
// árbol, nunca desde AMPWEBROOT (escribible por asterisk, ruta de amportal.conf);
// el instalador del módulo framework (asterisk) ya lo tiene cargado
if (!class_exists('issabelpbx_conf')) {
	include_once (__DIR__.'/../../amp_conf/htdocs/admin/libraries/issabelpbx_conf.class.php');
}
$issabelpbx_conf =& issabelpbx_conf::create();
$issabelpbx_conf->set_conf_values(array('JQUERYUI_VER' => '1.9.1'),true);
