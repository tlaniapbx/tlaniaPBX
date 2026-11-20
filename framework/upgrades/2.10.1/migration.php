<?php
//agregar un ajuste para el callback de compresión del búfer
global $amp_conf;
// install_amp ejecuta esto como root: la clase desde este código fuente (propiedad de root)
// árbol, nunca desde AMPWEBROOT (escribible por asterisk, ruta de amportal.conf);
// el instalador del módulo framework (asterisk) ya lo tiene cargado
if (!class_exists('issabelpbx_conf')) {
	include_once (__DIR__.'/../../amp_conf/htdocs/admin/libraries/issabelpbx_conf.class.php');
}
$issabelpbx_conf =& issabelpbx_conf::create();

outn(_("removing deprecated Advanced settings if needed.."));
//vistas obsoletas
//
$issabelpbx_conf->remove_conf_settings('BRAND_ISSABELPBX_ALT_RIGHT');
$issabelpbx_conf->remove_conf_settings('BRAND_IMAGE_ISSABELPBX_LINK_RIGHT');
$issabelpbx_conf->remove_conf_settings('BRAND_HIDE_LOGO_RIGHT');
$issabelpbx_conf->remove_conf_settings('BRAND_HIDE_HEADER_VERSION');
$issabelpbx_conf->remove_conf_settings('BRAND_HIDE_HEADER_MENUS');
$issabelpbx_conf->remove_conf_settings('AMPADMINLOGO');
$issabelpbx_conf->remove_conf_settings('BRAND_IMAGE_HIDE_NAV_BACKGROUND');
$issabelpbx_conf->remove_conf_settings('BRAND_IMAGE_SHADOW_SIDE_BACKGROUND');
$issabelpbx_conf->remove_conf_settings('BRAND_IMAGE_ISSABELPBX_RIGHT');
$issabelpbx_conf->remove_conf_settings('BRAND_IMAGE_RELOAD_LOADING');

//confirmar todos los ajustes
$issabelpbx_conf->commit_conf_settings();
out(_("ok"));

/* Comprobar y agregar, si hace falta, el ajuste writetimeout a la configuración de manager
 */

// Leer manager.conf y quitar cualquier #include para evitar advertencias
//
// ASTETCDIR es del usuario asterisk: se lee y escribe como ese usuario cuando
// install_amp (root) ejecuta esto, nunca a través de un enlace simbólico plantado allí
$orig_manager = install_read_file_as_user($amp_conf['ASTETCDIR'] . '/manager.conf');
$orig_manager = $orig_manager === false ? false : preg_split('/(?<=\n)/', $orig_manager, -1, PREG_SPLIT_NO_EMPTY);
if (is_array($orig_manager) && !empty($orig_manager)) {
	$manager = array();
	foreach ($orig_manager as $l) {
		$tl = trim($l);
		if(!isset($tl[0])) { continue; }
		if ($tl[0] != '#') {
			$manager[] = $l;
		}
	}

	// comprobar si ya tenemos writetimeout analizando como un archivo ini
	//
	$manager_ini = parse_ini_string(implode("", $manager), true);
	unset($manager);
	if (!isset($manager_ini[$amp_conf['AMPMGRUSER']]['writetimeout'])) {
		out(_("writetimeout not present, adding"));

		// agregar el ajuste justo después del encabezado de la sección
		//
		foreach ($orig_manager as $l) {
			$new_manager[] = $l;
			if (trim($l) == '[' . $amp_conf['AMPMGRUSER'] . ']') {
				$new_manager[] = 'writetimeout = ' . $amp_conf['ASTMGRWRITETIMEOUT'] . "\n";
			}
		}
		if (install_write_file_as_user($amp_conf['ASTETCDIR'] . '/manager.conf', implode('', $new_manager))) {
			out(_("writetimeout added to manager.conf"));
		} else {
			out(_("an error occurred trying to write out manager.conf changes"));
		}
		unset($new_manager);
	} else {
		out(_("writetimeout already exists"));
	}
	unset($manager_ini);
} else {
	out(_("Failed to read manager file to add writetimeout"));
}
unset($orig_manager);

