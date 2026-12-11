<?php

/** comprobar si se está usando una extensión específica u obtener una lista de todas las extensiones en uso
 * @param mixed un array de números de extensión contra los que comprobar, o, si es el booleano true, devolver la lista de todas las extensiones
 * @param array un hash de nombres de módulos en los que buscar callbacks; de lo contrario se usa el global $active_modules
 * @return array devuelve un array vacío si la extensión no está en uso, o un array con información de uso, o de todo el uso
 *                  si exten es el booleano true
 * @description Al pasar un array de números de extensión, esta api consultará todos los módulos para determinar si alguno usa
 *                  esos números. Si es así, devolverá un array con la información de uso como se describe más
 *                  abajo; de lo contrario, un array vacío. Si se pasa el booleano true, devolverá un array
 *                  del mismo formato con todas las extensiones del sistema que están en uso.
 *
 *                  $exten_usage[$module][$exten]['description'] // descripción de la extensión
 *                                               ['edit_url'] // una url que se podría invocar para editar
 *                                               la extensión ['status'] // Estado: INUSE, RESERVED, RESTRICTED
 */
function framework_check_extension_usage($exten=true, $module_hash=false, $report_conflicts=true) {
	global $active_modules;
	$exten_usage = array();

	if (!is_array($module_hash)) {
		$module_hash = $active_modules;
	}

	if (!is_array($exten) && $exten !== true) {
		$exten = array($exten);
	}

	foreach(array_keys($module_hash) as $mod) {
		$function = $mod."_check_extensions";
		if (function_exists($function)) {
			modgettext::push_textdomain($mod);
			$module_usage = $function($exten);
			if (!empty($module_usage)) {
				$exten_usage[$mod] = $module_usage;
			}
			modgettext::pop_textdomain();
		}
	}
	if ($exten === true) {
		return $exten_usage;
	} else {
    $exten_matches = array();
		foreach (array_keys($exten_usage) as $mod) {
			foreach ($exten as $test_exten) {
				if (isset($exten_usage[$mod][$test_exten])) {
					$exten_matches[$mod][$test_exten] = $exten_usage[$mod][$test_exten];
				}
			}
		}
	}
	if (!empty($exten_matches) && $report_conflicts) {
		fwmsg::set_error(__("Extension Numbering Duplicate Conflict Detected"));
	}
	return $exten_matches;
}

/** devuelve un hash de todas las extensiones usadas en el sistema
 * @param boolean Establecer en true si se debe devolver json; por defecto false
 * @return mixed devuelve un hash de todas las extensiones del sistema como array o codificado en json
 * @description devuelve un mapa completo de extensiones donde el índice es el número de extensión y
 *                  el valor es qué extensión lo usa. Si hay duplicados definidos, solo mostrará
 *                  una de las extensiones, ya que los duplicados son una condición de error inaceptable
 */
function framework_get_extmap($json=false) {
	global $amp_conf;
	static $extmap = array();
	$extmap_serialized = '';

	// Si es modo agresivo, lo obtenemos cada vez
	//
	if (!$amp_conf['AGGRESSIVE_DUPLICATE_CHECK']) {
  	$extmap_serialized = sql("SELECT `data` FROM `module_xml` WHERE `id` = 'extmap_serialized'","getOne");
	}
	// Ahora asegurar que había algo allí
	//
	if ($extmap_serialized) {
		$extmap = unserialize($extmap_serialized);
	}
	// En este punto, en modo agresivo no lo hemos obtenido; si no es agresivo pero no se
	// encontró en la BD, igualmente no lo tenemos, así que intentar de nuevo.
	//
	if (!empty($extmap)) {
		return $json ? json_encode($extmap) : $extmap;
	} else {
		$full_list = framework_check_extension_usage(true);
		foreach ($full_list as $module => $entries) {
			foreach ($entries as $exten => $stuff) {
				$extmap[$exten] = $stuff['description'];
			}
		}
		return $json ? json_encode($extmap) : $extmap;
	}
}

/** crea el extmap y lo guarda en la bd
 * @description esto calcula el mapa de extensiones y lo guarda en la base de datos; se
 *                  usa principalmente en retrieve_conf
 */
function framework_set_extmap() {
    global $db;
    $extmap =  array();
    $full_list = framework_check_extension_usage(true);
    foreach ($full_list as $module => $entries) {
        foreach ($entries as $exten => $stuff) {
            $extmap[$exten] = $stuff['description'];
        }
    }
    $extmap_serialized = $db->escapeSimple(serialize($extmap));
    sql("REPLACE INTO `module_xml` (`id`, `time`, `data`) VALUES ('extmap_serialized', '".time()."','".$extmap_serialized."')");
}

/** comprobar si se está usando un destino específico u obtener una lista de todos los destinos en uso
 * @param mixed un array de destinos contra los que comprobar, o, si es el booleano true, devolver la lista de todos los destinos en uso
 * @param array un hash de nombres de módulos en los que buscar callbacks; de lo contrario se usa el global $active_modules
 * @return array devuelve un array vacío si el destino no está en uso, o un array con información de uso, o de todo el uso si
 *                  dest es el booleano true
 * @description Al pasar un array de destinos, esta api consultará todos los módulos para determinar si alguno usa ese
 *                  destino. Si es así, devolverá un array con la información de uso como se describe
 *                  más abajo; de lo contrario, un array vacío. Si se pasa el booleano true, devolverá un array
 *                  del mismo formato con todos los destinos del sistema que están en uso.
 *
 *                  $dest_usage[$module][]['dest'] // El destino que se está usando
 *                                        ['description'] // Descripción de quién lo usa ['edit_url'] //
 *                                        una url que se podría invocar para editar la entidad que lo usa
 *                                               
 */
function framework_check_destination_usage($dest=true, $module_hash=false) {
	global $active_modules;

	$dest_usage = array();
	$dest_matches = array();

	if (!is_array($module_hash)) {
		$module_hash = $active_modules;
	}

	if (!is_array($dest) && $dest !== true) {
		$dest = array($dest);
	}

	foreach(array_keys($module_hash) as $mod) {
		$function = $mod."_check_destinations";
		if (function_exists($function)) {
			modgettext::push_textdomain($mod);
			$module_usage = $function($dest);
			if (!empty($module_usage)) {
				$dest_usage[$mod] = $module_usage;
			}
			modgettext::pop_textdomain();
		}
	}
	if ($dest === true) {
		return $dest_usage;
	} else {
		/*
		$destlist[] = array(
			'dest' => $thisdest,
			'description' => 'Annoucement: '.$result['description'],
			'edit_url' => 'config.php?display=announcement&type='.$type.'&extdisplay='.urlencode($thisid),
		);
		*/
		foreach (array_keys($dest_usage) as $mod) {
			foreach ($dest as $test_dest) {
				foreach ($dest_usage[$mod] as $dest_item) {
					if ($dest_item['dest'] == $test_dest) {
						$dest_matches[$mod][] = $dest_item;
					}
				}
			}
		}
	}
	return $dest_matches;
}

/** proporcionar un cuadro alert() opcional e información de url con formato para los conflictos de extensiones
 * @param array un array de extensiones en conflicto obtenido de framework_check_extension_usage
 * @param boolean por defecto false. True si la url y las descripciones deben separarse, false para combinarlas (ver return)
 * @param boolean por defecto true. True para mostrar un cuadro alert(), false para omitirlo
 * @return array devuelve un array de URLs con formato y descripciones. Si $split es true, devuelve un array
 *                  de las URLs, con cada elemento un array con el formato array('label' => 'description, 'url' => 'a url')
 * @description Esto se usa al detectar números de extensión en conflicto para proporcionar un cuadro de alerta opcional del problema por parte
 *                  de un módulo, que debería abortar el intento de crear la extensión. También devuelve un array de
 *                  URLs que el módulo puede mostrar para señalar las extensiones en conflicto y los enlaces para editarlas
 *                  o investigar más. Las URLs resultantes se devuelven en un array, ya sea con formato para mostrarse de inmediato
 *                  o separadas en una descripción y la URL sin procesar para dar un control más fino (o para usar con guielements).
 */
function framework_display_extension_usage_alert($usage_arr=array(),$split=false,$alert=true) {
	$url = array();
	if (!empty($usage_arr)) {
		$conflicts=0;
		foreach($usage_arr as $rawmodule => $properties) {
			foreach($properties as $exten => $details) {
				$conflicts++;
				if ($conflicts == 1) {
					switch ($details['status']) {
						case 'INUSE':
                            $str = sprintf(_dgettext('amp','Extension %s already in use by: %s'),$exten,htmlspecialchars($details['description']));
							if ($split) {
								$url[] =  array('label' => sprintf(_dgettext('amp','Edit %s'),htmlspecialchars($details['description'])),
								                 'url'  =>  $details['edit_url'],
								               );
							} else {
								$url[] =  "<a href='".$details['edit_url']."'>".sprintf(_dgettext('amp','Edit %s'),htmlspecialchars($details['description']))."</a>";
							}
							break;
						default:
						$str = sprintf(_dgettext('amp',"This extension is not available: %s"),htmlspecialchars($details['description']));
					}
				} else {
					if ($split) {
						$url[] =  array('label' => sprintf(_dgettext('amp','Edit %s'),htmlspecialchars($details['description'])),
						                 'url'  =>  $details['edit_url'],
													 );
					} else {
						$url[] =  "<a href='".$details['edit_url']."'>".sprintf(_dgettext('amp','Edit %s'),htmlspecialchars($details['description']))."</a>";
					}
				}
			}
		}
		if ($conflicts > 1) {
			$str .= ' '.sprintf(_dgettext('amp',"There are %s additonal conflicts not listed"),$conflicts-1);
		}
	}
	if ($alert) {
        // Este <script> se ejecuta al cargar la página, antes de pbxlib.js, cuyo mixin traduce los botones
        // por omisión de SweetAlert2: el aviso fija su propio botón («OK» traducido) para no mostrar «OK» en inglés.
        $flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE;
        echo "<script>Swal.fire({icon:'warning',text:".json_encode((string)$str, $flags).", timer:5000, confirmButtonText:"
            .json_encode(_dgettext('amp', 'OK'), $flags)."});</script>";
	}
	return($url);
}

/** comprobar si se está usando un destino específico u obtener una lista de todos los destinos en uso
 * @param mixed un array de destinos contra los que comprobar
 * @param array un hash de nombres de módulos en los que buscar callbacks; de lo contrario se usa el global $active_modules
 * @return array array con un mensaje y un tooltip para mostrar el uso de este destino
 * @description Se llama para generar una etiqueta y un tooltip que resumen el uso de este destino
 *                  y un tooltip que lista todos los lugares que lo usan
 *
 */
function framework_display_destination_usage($dest, $module_hash=false) {

	if (!is_array($dest)) {
		$dest = array($dest);
	}
	$usage_list = framework_check_destination_usage($dest, $module_hash);
	if (!empty($usage_list)) {
		$usage_count = 0;
		$str = null;
		foreach ($usage_list as $mod_list) {
			foreach ($mod_list as $details) {
				$usage_count++;
				$str .= $details['description']."<br />";
			}
		}
		$object = $usage_count > 1 ? __("Objects"):__("Object");
		return array('text' => '&nbsp;'.sprintf(_dgettext('amp',"Used as Destination by %s %s"),$usage_count, _dgettext('amp',$object)),
		             'tooltip' => $str,
							 	);
	} else {
		return array();
	}
}

/** determina a qué módulo pertenece una lista de destinos y si el objeto del destino existe
 * @param mixed un array de destinos contra los que comprobar
 * @param array un hash de nombres de módulos en los que buscar callbacks; de lo contrario se usa el global $active_modules
 * @return array una estructura de array con información sobre los destinos (ver el código)
 * @description Se usa principalmente en framework_list_problem_destinations. Esta función encontrará el módulo al que pertenece
 *                  un destino y determinará si el objeto aún existe. Esto permite
 *                  obtener la identidad, identificarlo como un objeto que fue eliminado, o identificarlo
 *                  como un destino desconocido, normalmente un destino personalizado.
 *
 */
function framework_identify_destinations($dest, $module_hash=false) {
	global $active_modules;
	static $dest_cache = array();

	$dest_results = array();

	$dest_usage = array();
	$dest_matches = array();

	if (!is_array($module_hash)) {
		$module_hash = $active_modules;
	}

	if (!is_array($dest)) {
		$dest = array($dest);
	}

	foreach ($dest as $target) {
		if (isset($dest_cache[$target])) {
			$dest_results[$target] = $dest_cache[$target];
		} else {
			$found_owner = false;
			foreach(array_keys($module_hash) as $mod) {
				$function = $mod."_getdestinfo";
				if (function_exists($function)) {
					modgettext::push_textdomain($mod);
					$check_module = $function($target);
					modgettext::pop_textdomain();
					if ($check_module !== false) {
						$found_owner = true;
						$dest_cache[$target] = array($mod => $check_module);
						$dest_results[$target] = $dest_cache[$target];
						break;
					}
				}
			}
			if (! $found_owner) {
				//echo "Not Found: $target\n";
				$dest_cache[$target] = false;
				$dest_results[$target] = $dest_cache[$target];
			}
		}
	}
	return $dest_results;
}

/** crear una lista completa de todos los destinos problemáticos
 * @param array un array de destinos contra los que comprobar
 * @param bool establecer en true si se deben reportar los destinos personalizados (desconocidos)
 * @return array un array de los destinos vacíos, huérfanos o personalizados
 * @description Esta función escaneará todo el sistema e identificará los destinos
 *                  problemáticos: vacíos, huérfanos o personalizados desconocidos. Un destino huérfano
 *                  es el que debería pertenecer a un módulo
 *                  pero el objeto al que habría apuntado no existe,
 *                  probablemente porque fue eliminado.
 */
function framework_list_problem_destinations($module_hash=false, $ignore_custom=false) {
	global $active_modules;

	if (!is_array($module_hash)) {
		$module_hash = $active_modules;
	}

	$my_dest_arr = array();
	$problem_dests = array();

	$all_dests = framework_check_destination_usage(true, $module_hash);

	foreach ($all_dests as $dests) {
		foreach ($dests as $adest) {
			if (!empty($adest['dest'])) {
				$my_dest_arr[] = $adest['dest'];
			}
		}
	}
	$my_dest_arr = array_unique($my_dest_arr);

	$identities = framework_identify_destinations($my_dest_arr, $module_hash);

	foreach ($all_dests as $dests) {
		foreach ($dests as $adest) {
			if (empty($adest['dest'])) {
				$problem_dests[] = array('status' => 'EMPTY', 
					                       'dest' => $adest['dest'],
					                       'description' => $adest['description'],
					                       'edit_url' => $adest['edit_url'],
															  );
			} else if ($identities[$adest['dest']] === false){
				if ($ignore_custom) {
					continue;
				}
				$problem_dests[] = array('status' => 'CUSTOM', 
					                       'dest' => $adest['dest'],
					                       'description' => $adest['description'],
					                       'edit_url' => $adest['edit_url'],
															  );
			} else if (is_array($identities[$adest['dest']])){
				foreach ($identities[$adest['dest']] as $details) {
					if (empty($details)) {
						$problem_dests[] = array('status' => 'ORPHAN', 
						                         'dest' => $adest['dest'],
						                         'description' => $adest['description'],
						                         'edit_url' => $adest['edit_url'],
						                        );

					}
					break; // solo hay un conjunto por array
				}
			} else {
				echo "ERROR?\n";
				var_dump($adest);
			}
		}
	}
	return $problem_dests;
}

/** ordenar el hash según la clave interna
 */
function _framework_sort_exten($a, $b) {
	$a_key = array_keys($a);
	$a_key = $a_key[0];
	$b_key = array_keys($b);
	$b_key = $b_key[0];
	if ($a_key == $b_key) {
		return 0;
	} else {
		return ($a_key < $b_key) ? -1 : 1;
	}
}

/** crear una lista completa de todos los conflictos de extensiones
 * @return array un array de los destinos vacíos, huérfanos o personalizados
 * @description Devuelve una estructura de array con información de todos los números
 *                  de extensión en conflicto. Esto significa que el mismo número lo
 *                  usan 2 o más módulos y el resultado será ambiguo respecto
 *                  a cuál se ignorará al marcar. Ver el código para
 *                  la estructura del array devuelto.
 */
function framework_list_extension_conflicts($module_hash=false) {
	global $active_modules;

	if (!is_array($module_hash)) {
		$module_hash = $active_modules;
	}

	$exten_list = framework_check_extension_usage(true,$module_hash);

	/** Hashes de
 	*  contabilidad: full_hash[] contendrá la primera extensión encontrada,
 	*  conflict_hash[] contendrá las extensiones posteriores si hay conflictos
 	*
 	*  Si hay conflictos, el conjunto completo es lo que hay en conflict_hash
 	*  + la primera extensión encontrada en full_hash[]
 	*/
	$full_hash = array();
	$conflict_hash = array();

	foreach ($exten_list as $mod => $mod_extens) {
		foreach ($mod_extens as $exten => $details) {
			if (!isset($full_hash[$exten])) {
				$full_hash[$exten] = $details;
			} else {
				$conflict_hash[] = array($exten => $details);
			}
		}
	}

	// extraer la extensión restante en conflicto de full_hash, pero debe ser única
	//
	if (!empty($conflict_hash)) {
		$other_conflicts = array();
		foreach ($conflict_hash as $item)  {
			foreach (array_keys($item) as $exten) {
				$other_conflicts[$exten] = $full_hash[$exten];
			}
		}
		foreach ($other_conflicts as $exten => $details) {
			$conflict_hash[] = array($exten => $details);
		}
		usort($conflict_hash, "_framework_sort_exten");
		return $conflict_hash;
	}
}

/** comprobar si se está usando un destino específico u obtener una lista de todos los destinos en uso
 * @param string el destino antiguo que se está cambiando
 * @param string el destino nuevo que reemplaza al antiguo
 * @param array un hash de nombres de módulos en los que buscar callbacks; de lo contrario se usa el global $active_modules
 * @return integer devuelve el número de registros que se actualizaron
 * @description hace que cada módulo reemplace su información de destino con otra; se usa si se asigna
 *                  un número nuevo a algo como una sala de conferencias que pueda usarse como destino
 *                                               
 */
function framework_change_destination($old_dest, $new_dest, $module_hash=false) {
	global $db, $active_modules;

	$old_dest = $db->escapeSimple($old_dest);
	$new_dest = $db->escapeSimple($new_dest);

	if (!is_array($module_hash)) {
		$module_hash = $active_modules;
	}

	$total_updated = 0;
	$mods = array_keys($module_hash);
	unset($mods[array_search('framework',$mods)]);

	foreach($mods as $mod) {
		$function = $mod."_change_destination";
		if (function_exists($function)) {
			$total_updated += $function($old_dest, $new_dest);
		}
	}
	return $total_updated;
}

/**
 * Buscar en todos los módulos activos una función que termine en $func. Pasarle
 * $opts y devolver lo que devuelva en un array con el nombre
 * del módulo que devuelve como clave
 * Recibe:
 * @func variable el nombre de la función que buscamos. El nombre del módulo
 * 					se agregará a este
 * @opts mixed una variable o array que se pasará a la función
 * 					llamada, si se encuentra
 *
 */
function mod_func_iterator($func, &$opts = '') {
	global $active_modules;
	$res = array();
	
	foreach ($active_modules as $active => $mod) {
		$funct = $mod['rawname'] . '_' . $func;
		if (function_exists($funct)) {
			$res[$mod['rawname']] = $funct($opts);
		}
	}
	
	return $res;
}

/**
 * devuelve una lista de URLs que representan un conflicto con la extensión pasada o null si no hay ninguna
 * @param string número de extensión para comprobar conflictos
 * @return mixed devuelve una cadena con una o más URLs a las extensiones en conflicto o null
 */
function framework_get_conflict_url_helper($account) {

  $usage_arr = framework_check_extension_usage($account);
  if (!empty($usage_arr)) {
    $conflict_url = framework_display_extension_usage_alert($usage_arr, false, false);
    return implode('<br />',$conflict_url);
  } else {
    return null;
  }
}
?>
