<?php
global $amp_conf;
// install_amp ejecuta esto como root: la clase desde este código fuente (propiedad de root)
// árbol, nunca desde AMPWEBROOT (escribible por asterisk, ruta de amportal.conf);
// el instalador del módulo framework (asterisk) ya lo tiene cargado
if (!class_exists('issabelpbx_conf')) {
	include_once (__DIR__.'/../../amp_conf/htdocs/admin/libraries/issabelpbx_conf.class.php');
}
$issabelpbx_conf =& issabelpbx_conf::create();
$issabelpbx_conf->set_conf_values(array('JQUERY_VER' => '3.6.0'),true,true);
if (!$issabelpbx_conf->conf_setting_exists('LANGUAGE')) {
    $value = isset($_COOKIE['lang'])?$_COOKIE['lang']:'en_US';
    $set['value'] = $value;
    $set['defaultval'] = 'en_US';
    $set['readonly'] = 0;
    $set['hidden'] = 0;
    $set['level'] = 3;
    $set['module'] = '';
    $set['category'] = 'GUI Behavior';
    $set['emptyok'] = 0;
    $set['sortorder'] = 10;
    $set['name'] = 'Language';
    $set['description'] = 'General Language Setting for Web Admin';
    $set['type'] = CONF_TYPE_TEXT;
    $issabelpbx_conf->define_conf_setting('LANGUAGE',$set,true);
}

if(preg_match("/mysql/",$amp_conf["AMPDBENGINE"]))  {
    $sql = "ALTER TABLE module_xml CHANGE data data MEDIUMTEXT NOT NULL";
    $results = $db->query($sql);
    if(DB::IsError($results)) {
        die_issabelpbx($results->getMessage());
    }
}
