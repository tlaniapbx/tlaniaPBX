<?php


/** Leer recursivamente voicemail.conf (y cualquier archivo incluido).
 * Esta función la llama getVoicemailConf()
 */
function parse_voicemailconf($filename, &$vmconf, &$section) {
	if (is_null($vmconf)) {
		$vmconf = array();
	}
	if (is_null($section)) {
		$section = "general";
	}
	
	if (file_exists($filename)) {
		$fd = fopen($filename, "r");
		while ($line = fgets($fd, 1024)) {
			if (preg_match("/^\s*(\d+)\s*=>\s*([0-9A-D\*#]*),(.*),(.*),(.*),(.*)\s*([;#].*)?/i",$line,$matches)) {
				// "mailbox=>password,name,email,pager,options" esta es una
				// línea de voicemail
				$vmconf[$section][ $matches[1] ] = array("mailbox"=>$matches[1],
									"pwd"=>$matches[2],
									"name"=>$matches[3],
									"email"=>$matches[4],
									"pager"=>$matches[5],
									"options"=>array(),
									);
								
				// analizar opciones
				//output($matches);
				foreach (explode("|",$matches[6]) as $opt) {
					$temp = explode("=",$opt);
					//output($temp);
					if (isset($temp[1])) {
						list($key,$value) = $temp;
						$vmconf[$section][ $matches[1] ]["options"][$key] = $value;
					}
				}
			} else if (preg_match('/^(?:\s*)#include(?:\s+)["\']{0,1}([^"\']*)["\']{0,1}(\s*[;#].*)?$/',$line,$matches)) {
				// incluir otro archivo
				
				if ($matches[1][0] == "/") {
					// ruta absoluta
					$filename = trim($matches[1]);
				} else {
					// ruta relativa
					$filename =  dirname($filename)."/".trim($matches[1]);
				}
				
				parse_voicemailconf($filename, $vmconf, $section);
				
			} else if (preg_match("/^\s*\[\s*\]/",$line)) {
				// sección sin nombre «[]»: Asterisk la carga como contexto vacío y ningún buzón
				// funciona. No es un contexto; los buzones de abajo pertenecen a la sección anterior
				// (o a default, si no hay ninguna) y write_voicemailconf() quita la línea.
				if ($section == "general") {
					$section = "default";
				}
			} else if (preg_match("/^\s*\[(.+)\]/",$line,$matches)) {
				// nombre de la sección
				$section = strtolower($matches[1]);
			} else if (preg_match("/^\s*([a-zA-Z0-9-_]+)\s*=\s*(.*?)\s*([;#].*)?$/",$line,$matches)) {
				// línea de opción
				// nombre = valor
				$vmconf[$section][ $matches[1] ] = $matches[2];
			}
		}
		fclose($fd);
	}
}

/** Escribir el archivo voicemail.conf. Esto
 * lo llama saveVoicemail(). Es importante
 * hacer una copia de $vmconf antes de pasarlo. Como esta es una función recursiva, debe pasarse por
 * referencia. Al mismo tiempo, elimina entradas a medida que las escribe en el archivo, así que si no
 * tiene una copia, para cuando termine $vmconf estará vacío.
*/
function write_voicemailconf($filename, &$vmconf, &$section, $iteration = 0) {
	global $amp_conf;
	if ($iteration == 0) {
		$section = null;
		// un buzón con el contexto vacío va en default: nunca se escribe una sección «[]»
		if (is_array($vmconf) && array_key_exists('', $vmconf)) {
			if (is_array($vmconf[''])) {
				foreach ($vmconf[''] as $key => $value) {
					$vmconf['default'][$key] = $value;
				}
			}
			unset($vmconf['']);
		}
	}
	$existing_sections = array();
	
	$output = array();
		
	// si el archivo no existe, copiarlo desde la plantilla.
	// TODO: ¿es esto lógico?
	if (!file_exists($filename)) {
		if (!copy( rtrim($amp_conf["ASTETCDIR"],"/")."/voicemail.conf.template", $filename )){
			return;
		}
    } 
	
		$fd = fopen($filename, "r");
		while ($line = fgets($fd, 1024)) {
			if (preg_match("/^(\s*)\[\s*\](\s*[;#].*)?$/",$line,$matches)) {
				// sección sin nombre «[]» (ver parse_voicemailconf()): se quita la línea y los buzones
				// quedan en la sección anterior; antes de cualquier contexto se escribe [default]
				if ($section !== null && $section != "general") {
					continue;
				}
				$line = $matches[1]."[default]".(isset($matches[2]) ? $matches[2] : "")."\n";
			}
			if (preg_match("/^(\s*)(\d+)(\s*)=>(\s*)(\d*),(.*),(.*),(.*),(.*)(\s*[;#].*)?$/",$line,$matches)) {
				// "mailbox=>password,name,email,pager,options" esta es una línea
				// de voicemail
				//DEBUG echo "\nmailbox";
				
				// asegurar que tengamos algo como comentario
				if (!isset($matches[10])) {
					$matches[10] = "";
				}
				
				// $matches[1] [3] y [4] sirven para preservar indentación/espacios en blanco; los agregamos de nuevo
				
				if (isset($vmconf[$section][ $matches[2] ])) {	
					// tenemos este cargado;
					// repoblar desde nuestra versión
					$temp = & $vmconf[$section][ $matches[2] ];
					
					$options = array();
					foreach ($temp["options"] as $key=>$value) {
						$options[] = $key."=".$value;
					}
					
					$output[] = $matches[1].$temp["mailbox"].$matches[3]."=>".$matches[4].$temp["pwd"].",".$temp["name"].",".$temp["email"].",".$temp["pager"].",". implode("|",$options).$matches[10];
					
					// quitar este de $vmconf
					unset($vmconf[$section][ $matches[2] ]);
				} else {
					// no conocemos este mailbox, así que debe eliminarse (y esperemos
					// que no se haya agregado justo ahora, ya que hicimos read_voiceamilconf)
					
					// no hacer nada
				}
				
			} else if (preg_match('/^(\s*)#include(\s+)["\']{0,1}([^"\']*)["\']{0,1}(\s*[;#].*)?$/',$line,$matches)) {
				// incluir otro archivo
				//DEBUG echo "\ninclude ".$matches[3]."<blockquote>";
				
				// asegurar que tengamos algo como comentario
				if (!isset($matches[4])) {
					$matches[4] = "";
				}
				
				if ($matches[3][0] == "/") {
					// ruta absoluta
					$include_filename = trim($matches[3]);
				} else {
					// ruta relativa
					$include_filename =  dirname($filename)."/".trim($matches[3]);
				}
				
				$output[] = trim($matches[0]);
				write_voicemailconf($include_filename, $vmconf, $section, $iteration+1);
				
				//DEBUG echo "</blockquote>";
				
			} else if (preg_match("/^(\s*)\[(.+)\](\s*[;#].*)?$/",$line,$matches)) {
				// nombre de la sección
				//DEBUG echo "\nsection";
				
				// asegurar que tengamos algo como comentario
				if (!isset($matches[3])) {
					$matches[3] = "";
				}
				
				// comprobar si es la primera ejecución (la sección es null)
				if ($section !== null) {
					// necesitamos agregar aquí las entradas nuevas, antes de que cambie la sección
					//DEBUG echo "<blockquote><i>";
					//DEBUG var_dump($vmconf[$section]);
					if (isset($vmconf[$section])){  //se necesita esto, o recibimos un error si quitamos los últimos elementos de esta sección; probablemente se debería eliminar automáticamente la sección/contexto de voicemail.conf
						foreach ($vmconf[$section] as $key=>$value) {
							if (is_array($value)) {
								// línea de mailbox
								
								$temp = & $vmconf[$section][ $key ];
								
								$options = array();
								foreach ($temp["options"] as $key1=>$value) {
									$options[] = $key1."=".$value;
								}
								
								$output[] = $temp["mailbox"]." => ".$temp["pwd"].",".$temp["name"].",".$temp["email"].",".$temp["pager"].",". implode("|",$options);
								
								// quitar este de $vmconf
								unset($vmconf[$section][ $key ]);
								
							} else {
								// línea de opción
								
								$output[] = $key."=".$vmconf[$section][ $key ];
								
								// quitar este de $vmconf
								unset($vmconf[$section][ $key ]);
							}
						}
					} 
					//DEBUG echo "</i></blockquote>";
				}
				
				$section = strtolower($matches[2]);
				$output[] = $matches[1]."[".$section."]".$matches[3];
				$existing_sections[] = $section; //recordar que esta sección existe

			} else if (preg_match("/^(\s*)([a-zA-Z0-9-_]+)(\s*)=(\s*)(.*?)(\s*[;#].*)?$/",$line,$matches)) {
				// línea de opción
				// nombre = valor
				//DEBUG echo "\noption line";
				
				
				// asegurar que tengamos algo como comentario
				if (!isset($matches[6])) {
					$matches[6] = "";
				}
				
				if (isset($vmconf[$section][ $matches[2] ])) {
					$output[] = $matches[1].$matches[2].$matches[3]."=".$matches[4].$vmconf[$section][ $matches[2] ].$matches[6];
					
					// quitar este de $vmconf
					unset($vmconf[$section][ $matches[2] ]);
				} 
				// de lo contrario fue eliminado, así que no lo escribimos
				
			} else {
				// otra línea desconocida -- probablemente un comentario o espacio en blanco
				//DEBUG echo "\nother: ".$line;
				
				$output[] = str_replace(array("\n","\r"),"",$line); // str_replace para no duplicar el espaciado
			}
		}
		
		if (($iteration == 0) && (is_array($vmconf))) {
			// necesitamos agregar aquí las entradas nuevas, ya que es el final del archivo
			//DEBUG echo "END OF FILE!! <blockquote><i>";
			//DEBUG var_dump($vmconf);
			foreach (array_keys($vmconf) as $section) {
				if (!in_array($section,$existing_sections))  // Si es una sección nueva, escribir la etiqueta del contexto
					$output[] = "[".$section."]";
				foreach ($vmconf[$section] as $key=>$value) {
					if (is_array($value)) {
						// línea de mailbox
						
						$temp = & $vmconf[$section][ $key ];
						
						$options = array();
						foreach ($temp["options"] as $key=>$value) {
							$options[] = $key."=".$value;
						}
						
						$output[] = $temp["mailbox"]." => ".$temp["pwd"].",".$temp["name"].",".$temp["email"].",".$temp["pager"].",". implode("|",$options);
						
						// quitar este de $vmconf
						unset($vmconf[$section][ $key ]);
						
					} else {
						// línea de opción
						
						$output[] = $key."=".$vmconf[$section][ $key ];
						
						// quitar este de $vmconf
						unset($vmconf[$section][$key ]);
					}
				}
			}
			//DEBUG echo "</i></blockquote>";
		}
		
		fclose($fd);
		
		//DEBUG echo "\n\nwriting ".$filename;
		//DEBUG echo "\n-----------\n";
		//DEBUG echo implode("\n",$output);
		//DEBUG echo "\n-----------\n";
		
		// escribir este archivo de vuelta
		
		if ($fd = fopen($filename, "w")) {
			fwrite($fd, implode("\n",$output)."\n");
			fclose($fd);
		}
}

?>
