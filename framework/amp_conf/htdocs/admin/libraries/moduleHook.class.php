<?php

class moduleHook {
	var $hookHtml = '';
	var $arrHooks = array();
	
	function install_hooks($viewing_itemid,$target_module,$target_menuid = '') {
		global $active_modules;

    /*  Recorrer todos los módulos activos y encontrar cuáles tienen hooks. Luego
     *  procesar esos hooks. Nótese que dividimos esto en dos bucles por
     *  #4057: si se llama a drawselects() desde dentro de un hook,
     *  su interacción con el mismo array $active_modules hace que el bucle
     *  foreach termine después de ese módulo y la ejecución acabe.
     */
    $our_hooks = array();
		foreach($active_modules as $this_module) {
			// buscar los hooks solicitados para $module
			// p. ej.: findme_hook_extensions()
			$funct = $this_module['rawname'] . '_hook_' . $target_module;
			if( function_exists( $funct ) ) {
        $our_hooks[$this_module['rawname']] = $funct;
      }
    }
    // $active_modules sigue el orden de readdir() sobre admin/modules, que cambia
    // de una instalación a otra: se ordenan los hooks por nombre del módulo para
    // que las secciones del formulario salgan siempre en el mismo orden.
    ksort($our_hooks, SORT_STRING);
    // recordar quién instaló hooks; necesitamos
    // saberlo para procesar las variables del formulario
    foreach (array_keys($our_hooks) as $thismod) {
      $this->arrHooks[] = $thismod;
    }
    foreach($our_hooks as $thismod => $funct) {
			modgettext::push_textdomain($thismod);
			if ($hookReturn = $funct($target_menuid, $viewing_itemid)) {
				$this->hookHtml .= $hookReturn;
			}
			modgettext::pop_textdomain();
		}
	} 
	// procesar la petición del módulo al que nos enganchamos
	function process_hooks($viewing_itemid, $target_module, $target_menuid, $request) {
		if(is_array($this->arrHooks)) {
			foreach($this->arrHooks as $hookingMod) {
				// comprobar si hay una función de procesamiento
				$funct = $hookingMod . '_hookProcess_' . $target_module;
				if( function_exists( $funct ) ) {
					$funct($viewing_itemid, $request);
				}
			}
		}
	}
}
