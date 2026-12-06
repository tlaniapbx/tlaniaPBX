<?php

class extensions {
	/** La configuración
	 * array(sección=>array(extensión=>array( array('basetag'=>basetag,'tag'=>tag,'addpri'=>addpri,'cmd'=>cmd) )))
	 * ( $_exts[$section][$extension][$priority] )
	 */
	var $_exts;
	
	/** Hints:
	 * casos especiales de prioridades
	 */
	var $_hints;
	
	var $_sorted;

  var $_section_comment = array();

  var $_section_no_custom = array();

  var $_disable_custom_contexts = false;

	/** Lo que ya definen los archivos override (ver loadOverrides()):
	 * array(contexto => array('extens' => array(extensión => archivo), 'includes' => array(contexto => true)))
	 */
	var $_overrides = array();

	var $_globals;
	var $_includes;
	var $_switches;
	var $_exec;
	
	/** El nombre de archivo en el que se escribirá esta configuración
	*/
	function get_filename() {
		return "extensions_additional.conf";
	}
	
	/** Agregar una entrada al archivo de extensiones
	* @param $section La sección a la que se agrega
	* @param $extension La extensión usada
	* @param $tag Una etiqueta a usar (para referenciar con basetag); usar false o '' si no hay
	* @param $command El comando a ejecutar
	* @param $basetag La etiqueta en la que basarse. Solo se usa junto con la prioridad
	*                    $addpriority. Por defecto es false.
	* @param $addpriority Busca la prioridad de la etiqueta llamada $basetag y le suma
	*			este valor para usarlo como prioridad de este comando.
	* @return 
	*/
	function add($section, $extension, $tag, $command, $basetag = false, $addpriority = false) {

		$extension = ' ' . $extension . ' ';

		if ($basetag || $addpriority) {
			if (!is_int($addpriority) || ($addpriority < 1)) {
				trigger_error("\$addpriority must be an integer >= 1 in extensions::add()");
				return false;
			}
			if (empty($basetag)) {
				trigger_error("\$basetag is required with \$addpriority in extensions::add()");
				return false;
			}
		}
		
		if (empty($basetag)) {
			// no hay basetag, hay que crear una
			
			if (empty($this->_exts[$section][$extension])) {
				// primera entrada, usar 1
				$basetag = '1';
			} else {
				// cualquier otra, simplemente n
				$basetag = 'n';
			}
		}
		
		$new = array(
			'basetag' => $basetag,
			'tag' => $tag,
			'addpri' => $addpriority,
			'cmd' => $command,
		);
		
		$this->_exts[$section][$extension][] = $new;
	}
	
	/** Ordenar secciones, extensiones y prioridades alfabéticamente
	 */
	function sort() {
		foreach (array_keys($this->_exts) as $section) {
			foreach (array_keys($this->_exts[$section]) as $extension) {
				// ordenar prioridades
				ksort($this->_exts[$section][$extension]);
			}
			// ordenar extensiones
			ksort($this->_exts[$section]);
		}
		// ordenar secciones
		ksort($this->_exts);
		
		$this->_sorted = true;
	}
  function addSectionComment($section, $comment) {
    $this->_section_comment[$section] = $comment;
  }

  function addSectionNoCustom($section, $setting) {
    $this->_section_no_custom[$section] = $setting ? true : false;
  }

  function disableCustomContexts($setting) {
    $this->_disable_custom_contexts = $setting ? true : false;
  }

	/** Leer lo que definen los archivos override para no generarlo dos veces.
	 *
	 * extensions.conf incluye extensions_override_tlaniapbx.conf antes que extensions_additional.conf,
	 * así que para Asterisk gana la definición del override; si el generador escribe la misma
	 * extensión o el mismo include, Asterisk descarta la copia generada y avisa en cada recarga
	 * ("Unable to register extension 's' priority 1 in 'macro-hangupcall', already in use",
	 * "Context 'macro-hangupcall-custom' already included"). Con esto generateConf() omite las
	 * extensiones y los include que el override ya define, y conserva el resto del contexto (por
	 * ejemplo la extensión h que agrega addMacroReturns()).
	 *
	 * Se siguen las líneas #include con un nombre de archivo del mismo directorio (sin rutas ni ..);
	 * los enlaces simbólicos no se leen. Si no hay archivos override, nada cambia.
	 *
	 * @param string $dir directorio de configuración de Asterisk (ASTETCDIR)
	 * @param string $file archivo override que incluye extensions.conf
	 */
	function loadOverrides($dir, $file = 'extensions_override_tlaniapbx.conf') {
		$this->_overrides = array();
		$this->readOverrideFile(rtrim($dir, '/'), $file, array());
	}

	function readOverrideFile($dir, $file, $seen) {
		if (isset($seen[$file]) || count($seen) >= 20 || !preg_match('/^[A-Za-z0-9_][A-Za-z0-9_.-]*$/', $file)) {
			return;
		}
		$seen[$file] = true;
		$path = "$dir/$file";
		if (is_link($path) || !is_file($path) || ($lines = @file($path, FILE_IGNORE_NEW_LINES)) === false) {
			return;
		}
		$context = null;
		foreach ($lines as $line) {
			if (preg_match('/^\s*#include\s+"?([^"\s]+)"?/', $line, $m)) {
				$this->readOverrideFile($dir, $m[1], $seen);
				continue;
			}
			$line = trim(preg_replace('/(?<!\\\\);.*$/', '', $line));
			if ($line === '') {
				continue;
			}
			if (preg_match('/^\[([^\]]+)\]/', $line, $m)) {
				$context = trim($m[1]);
			} else if ($context !== null && preg_match('/^exten\s*=>?\s*([^,]+),/i', $line, $m)) {
				$exten = trim($m[1]);
				if (!isset($this->_overrides[$context]['extens'][$exten])) {
					$this->_overrides[$context]['extens'][$exten] = $file;
				}
			} else if ($context !== null && preg_match('/^include\s*=>?\s*([^,\s]+)/i', $line, $m)) {
				$this->_overrides[$context]['includes'][trim($m[1])] = true;
			}
		}
	}

	/** ¿El override ya incluye $include en $section? */
	function overrideIncludes($section, $include) {
		return isset($this->_overrides[$section]['includes'][$include]);
	}
	
	function addHint($section, $extension, $hintvalue) {

		$extension = ' ' . $extension . ' ';

		$this->_hints[$section][$extension][] = $hintvalue;
	}
	
	function addGlobal($globvar, $globval) {
		$this->_globals[$globvar] = $globval;
	}
	
	function addInclude($section, $incsection, $comment='') {
    $this->_includes[$section][] = array('include' => $incsection, 'comment' => $comment);
	}

	function spliceInclude($section, $splicesection, $splicecomment, $incsection, $comment='') {
		$key = array_search(array('include' => $splicesection, 'comment' => $splicecomment), $this->_includes[$section]);
		if ($key === false) {
			$this->addInclude($section, $incsection, $comment);
		} else {
			array_splice($this->_includes[$section], $key, 0, array(array('include' => $incsection, 'comment' => $comment)));
		}
	}

	function addSwitch($section, $incsection) {
		$this->_switches[$section][] = $incsection;
	}

	function addExec($section, $incsection) {
		$this->_exec[$section][] = $incsection;
	}
	function is_priority($num) {
		return ctype_digit((string) $num);
	}	

	function section_exists($section) {
		return isset($this->_exts[$section]);
	}

	/* Esta función permite inyectar nuevas prioridades en un dialplan ya generado
	*  uso: $ext->splice($context, $exten, $priority_number, new ext_goto('1','s','ext-did'));
	*         si $priority no es numérico, lo interpretará como una etiqueta e intentará inyectar
	*         el comando justo antes de la primera instrucción que encuentre con la etiqueta especificada;
	*         si no encuentra la etiqueta, lo inyectará después de la última instrucción
	*/
	function splice($section, $extension, $priority, $command, $new_tag="", $offset=0, $fixmultiplelabels=false)  {

		$extension = ' ' . $extension . ' ';

		// si la prioridad es una etiqueta, buscamos la prioridad real para insertarlo antes de esa etiqueta. Si
		// la etiqueta no existe, lo ponemos al final del todo, lo que quizá no sea deseable,
		// pero lo pone en algún lugar
		//
		if (!$this->is_priority(trim($priority))) {
			$new_priority = false;
			$count = 0;
			$label = $priority;
			if (isset($this->_exts[$section][$extension])) {
				foreach($this->_exts[$section][$extension] as $pri => $curr_command) {
					if ($curr_command['tag'] == $priority) {
						$new_priority = $count;
						break;
					}
					$count++;
				}
			}
			if($new_priority===false){
				$priority = $count;
			}else{
				$priority = $new_priority + $offset;
				if($priority < 0){
					$priority = 0;
				}
			}
		}
		if($priority == 0) {
			$basetag = '1';
			if (!isset($this->_exts[$section][$extension][0])) {
				die_tlaniapbx("died in splice $section $extension");
			}
			// vamos a definir una nueva pri "1", así que cambiar la "1" existente a "n"
			$this->_exts[$section][$extension][0]['basetag'] = 'n';
		} else {
			$basetag = 'n';
        }
		$newcommand = array(
			'basetag' => $basetag,
			'tag' => $new_tag,
			'addpri' => '',
			'cmd' => $command
		);

		/* Esto eliminará el valor de la etiqueta si la entrada se agrega después de una
		*  etiqueta existente; si no lo hacemos, asterisk saltará a la última etiqueta
		*/
		if($fixmultiplelabels && $offset > 0 && $new_tag == $label && $new_priority && isset($this->_exts[$section][$extension])){
			$newcommand['new_tag']='';
		}

		/* Esto corrige un problema con varias etiquetas de entrada con el mismo nombre:
		*  asterisk por defecto parece elegir la última. Esto eliminará todas las etiquetas con el
		*  mismo nombre para que la entrada nueva quede correctamente al inicio
		*/
		if($fixmultiplelabels && $offset <= 0 && $new_tag == $label && isset($this->_exts[$section][$extension]))
		{
			foreach($this->_exts[$section][$extension] as $_ext_k=>&$_ext_v){
				if($_ext_v['tag']!=$label)continue;
				$_ext_v['tag']='';
			}
		}

		/* Esta pequeña rutina de http://ca.php.net/array_splice supera los
		*  problemas que tiene array_splice con arrays multidimensionales
		*/
		$array = isset($this->_exts[$section][$extension]) ? $this->_exts[$section][$extension] : array();
		$ky = $priority;
		$val = $newcommand;
		$n = $ky; 
		foreach($array as $key => $value) { 
			$backup_array[$key] = $array[$key]; 
		} 
		$upper_limit = count($array); 
		while($n <= $upper_limit) { 
			if($n == $ky) { 
				$array[$n] = $val; 
				// echo $n; 
			} else { 
				$i = $n - "1"; 
				$array[$n] = $backup_array[$i]; 
			} 
			$n++; 
		} 

		// aplicar nuestro array recién modificado
		//echo "Splicing [$section] $extension\n";
		$this->_exts[$section][$extension] = $array;		

		//print_r($this->_exts[$section][$extension]);
	}

	/* Esta función permite reemplazar el dialplan. Es muy útil para módulos que
	*  quieren engancharse a otros módulos y modificar el dialplan.
	*  uso: $ext->replace($context, $exten, $priority_number, new ext_goto('1','s','ext-did'));
	*         si $priority no es numérico, lo interpretará como una etiqueta
	*/
	function replace($section, $extension, $priority, $command) {

		$extension = ' ' . $extension . ' ';

		// si la prioridad es una etiqueta, buscamos la prioridad real para reemplazarla. Si la etiqueta
		// no existe, lo ponemos al final del todo, lo que quizá no sea deseable,
		// pero lo pone en algún lugar
		//
		if (!$this->is_priority(trim($priority))) {
			$existing_priority = false;
			$count = 0;
			if (isset($this->_exts[$section][$extension])) {
				foreach($this->_exts[$section][$extension] as $pri => $curr_command) {
					if ($curr_command['tag'] == $priority) {
						$existing_priority = $count;
						break;
					}
					$count++;
				}
			}
			$priority = ($existing_priority === false) ? $count : $existing_priority;
		}
		$newcommand = array(
			'basetag' => $this->_exts[$section][$extension][$priority]['basetag'],
			'tag' => $this->_exts[$section][$extension][$priority]['tag'],
			'addpri' => '',
			'cmd' => $command
		);
		$this->_exts[$section][$extension][$priority] = $newcommand;

	}
	
	/* Esta función permite eliminar dialplan. Es muy útil para
	 * módulos que
	 *  quieren engancharse a otros módulos y borrar dialplan.
	 *  uso: $ext->remove($context, $exten, $priority_number);
	 *         si $priority no es numérico, lo interpretará como una etiqueta
	 */
	function remove($section, $extension, $priority) {

		$extension = ' ' . $extension . ' ';

		// si la prioridad es una etiqueta, buscamos la prioridad real para reemplazarla.
		//Si la etiqueta no existe, lo ponemos al final del todo, lo que
		//quizá no sea deseable, pero lo pone en algún lugar
		if (!$this->is_priority(trim($priority))) {
			$existing_priority = false;
			$count = 0;
			if (isset($this->_exts[$section][$extension])) {
				foreach($this->_exts[$section][$extension] 
					as $pri => $curr_command
				) {
					if ($curr_command['tag'] == $priority) {
						$existing_priority = $count;
						break;
					}
					$count++;
				}
			}
			$priority = ($existing_priority === false) 
				? false : $existing_priority;
		}
		if($this->is_priority($priority)){
			if (isset($this->_exts[$section][$extension][$priority])) {
				unset($this->_exts[$section][$extension][$priority]);
				$this->_exts[$section][$extension]
					= array_values($this->_exts[$section][$extension]);
			}
			if ($priority === 0 
				&& isset($this->_exts[$section][$extension][0])
			) {
				$this->_exts[$section][$extension][0]['basetag'] = 1;
			}
			return true;
		} else {
			return false;
		}
  }

	/** Hacer que cada contexto macro-* sea seguro para entrar con Gosub().
	 *
	 * Asterisk 21+ no tiene app_macro, por lo que los contextos macro-*
	 * se entran con Gosub(macro-NAME,s,1(args)) (ver ext_macro). Salirse del final de una
	 * extensión devolvía al llamador bajo Macro(), pero cuelga el canal bajo Gosub(),
	 * así que se agrega un Return() a cada extensión de un
	 * contexto macro-* cuya última prioridad generada no sea ya un incondicional
	 * salida (Return, Hangup, Goto). La extensión h se omite: un Return() allí
	 * reanudaría el dialplan del llamador en un canal que ya colgó.
	 *
	 * Un hangup dentro de un Gosub solo ejecuta la extensión h del contexto actual, mientras
	 * que un hangup dentro de Macro() también ejecutaba la h del llamador. A un contexto
	 * macro-* sin h propia se le da una que saca el frame y salta a
	 * la h del llamador, de modo que la limpieza, como macro-hangupcall, siga ejecutándose. Solo se
	 * desenrolla mientras el canal esté en ese propio contexto macro-*: una h encontrada mediante
	 * un include estático se ejecuta con ${CONTEXT} igual al contexto que incluye y no
	 * debe sacar un frame que no le pertenece. Si se entra por Goto fuera de
	 * cualquier Gosub, STACK_PEEK está vacío y no se saca nada; si se entra por Goto
	 * desde dentro de un frame, ese frame se desenrolla hasta la h de su llamador,
	 * como hacía un Macro() anidado. Las subrutinas manejadoras de Dial U()/b() nunca ejecutan h
	 * (Asterisk las saca como "Abnormal exit"
	 * al colgar). Idempotente: una segunda llamada encuentra ya colocados el Return() y la h.
	 */
	function addMacroReturns() {
		if (!is_array($this->_exts)) {
			return;
		}
		foreach (array_keys($this->_exts) as $section) {
			if (strncmp($section, 'macro-', 6) !== 0 || !is_array($this->_exts[$section])) {
				continue;
			}
			if (!isset($this->_exts[$section][' h '])) {
				$this->add($section, 'h', '', new ext_gotoif('$["${CONTEXT}" != "'.$section.'"]', 'noparent'));
				$this->add($section, 'h', '', new ext_set('GOSUB_H_CONTEXT', '${STACK_PEEK(1,c,1)}'));
				$this->add($section, 'h', '', new ext_gotoif('$[!${DIALPLAN_EXISTS(${GOSUB_H_CONTEXT},h,1)}]', 'noparent'));
				$this->add($section, 'h', '', new ext_stackpop());
				$this->add($section, 'h', '', new ext_goto('1', 'h', '${GOSUB_H_CONTEXT}'));
				$this->add($section, 'h', 'noparent', new ext_noop('No parent h extension for ${CONTEXT}'));
			}
			foreach (array_keys($this->_exts[$section]) as $extension) {
				$priorities = $this->_exts[$section][$extension];
				if (trim($extension) === 'h' || !is_array($priorities) || empty($priorities)) {
					continue;
				}
				$last = false;
				foreach ($priorities as $priority) {
					$cmd = is_object($priority['cmd']) ? $priority['cmd']->output() : false;
					if ($cmd !== false) {
						$last = $cmd;
					}
				}
				if ($last !== false && preg_match('/^(Return|Hangup|Goto)(\(|$)/i', trim($last))) {
					continue;
				}
				$this->_exts[$section][$extension][] = array(
					'basetag' => 'n',
					'tag' => '',
					'addpri' => false,
					'cmd' => new ext_return('${GOSUB_RETVAL}'), // mantener GOSUB_RETVAL como lo hacía Macro
				);
			}
		}
	}

	/** Generar el archivo
	* @return Una cadena que contiene el archivo extensions.conf
	*/
	function generateConf() {
		$output = "";

		$this->addMacroReturns();
		
		/* ya no hace falta ordenar
		if (!$this->_sorted) {
			$this->sort();
		}
		*/
		
		//var_dump($this->_exts);
		
		//ocuparse primero de las globales
		if(isset($this->_globals) && is_array($this->_globals)){
			$output .= "[globals]\n";
			foreach (array_keys($this->_globals) as $global) {
				$output .= $global." = ".$this->_globals[$global]."\n";
			}
			$output .= "#include globals_custom.conf\n";
			$output .= "\n;end of [globals]\n\n";
		}
		
		//ahora el resto de los contextos
		$custom_stubs = array();
		if(is_array($this->_exts)){
			foreach (array_keys($this->_exts) as $section) {
        $comment = isset($this->_section_comment[$section]) ? ' ; '.$this->_section_comment[$section] : '';
				$output .= "[$section]$comment\n";
				
				//incluir automáticamente un contexto -custom a menos que no_custom sea true
        if (!$this->_disable_custom_contexts && (!isset($this->_section_no_custom[$section]) || $this->_section_no_custom[$section] == false)) {
				  // si el override ya lo incluye no se repite (Asterisk avisaría "already included"), pero el
				  // encabezado vacío sigue haciendo falta para que el include del override exista
				  if (!$this->overrideIncludes($section, $section.'-custom')) {
				    $output .= "include => {$section}-custom\n";
				  }
				  if (!isset($this->_exts[$section.'-custom'])) $custom_stubs[] = $section.'-custom';
        }
				//agregar los includes solicitados para este contexto
				if (isset($this->_includes[$section])) {
					foreach ($this->_includes[$section] as $include) {
						if (!$this->overrideIncludes($section, $include['include'])) {
							$output .= "include => ".$include['include'] . ($include['comment'] != ''?' ; '.$include['comment']:'') . "\n";
						}
						if (!isset($this->_exts[$include['include']])) $custom_stubs[] = $include['include'];
					}
				}
				if (isset($this->_switches[$section])) {
					foreach ($this->_switches[$section] as $include) {
						$output .= "switch => ".$include."\n";
					}
				}

				//agregar los scripts #exec solicitados para este contexto
				if (isset($this->_exec[$section])) {
					foreach ($this->_exec[$section] as $include) {
						$output .= "#exec ".$include."\n";
					}
				}

        // probablemente hay una mejor forma de hacerlo. Pero... si una extensión resulta ser la extensión de pri 1 y
        // luego devuelve false (p. ej. noop_trace), necesitamos una extensión de pri 1 como la siguiente.
        //
        $last_base_tag = false;
				foreach (array_keys($this->_exts[$section]) as $extension) {
					// la extensión ya la define un archivo override: esa es la que usa Asterisk
					if (isset($this->_overrides[$section]['extens'][trim($extension)])) {
						$output .= "; ".trim($extension).": la define ".$this->_overrides[$section]['extens'][trim($extension)].", que tiene prioridad\n\n";
						continue;
					}
          if (is_array($this->_exts[$section][$extension])) foreach (array_keys($this->_exts[$section][$extension]) as $idx) {
					
						$ext = $this->_exts[$section][$extension][$idx];
						
						//echo "[$section] $extension $idx\n";
						//var_dump($ext);
							
            if ($last_base_tag && $ext['basetag'] = 'n') {
              $ext['basetag'] = $last_base_tag;
              $last_base_tag = false;
            }
            $this_cmd = $ext['cmd']->output();
            if ($this_cmd !== false) {
						  $output .= "exten => ". trim($extension) .",".
							  $ext['basetag'].
							  ($ext['addpri'] ? '+'.$ext['addpri'] : '').
							  ($ext['tag'] ? '('.$ext['tag'].')' : '').
							  ",". $this_cmd ."\n";
            } else {
              $last_base_tag = $ext['basetag'] == 1 ? 1 : false;
            }
					}
					if (isset($this->_hints[$section][$extension])) {
						foreach ($this->_hints[$section][$extension] as $hint) {
							$output .= "exten => ". trim($extension) .",hint,".$hint."\n";
						}
					}
					$output .= "\n";
				}

				$output .= ";--== end of [".$section."] ==--;\n\n\n";
			}
		}

		// Los contextos incluidos arriba pueden no existir: los -custom los define el administrador en
		// extensions_custom.conf solo si los necesita, y los de módulos como ext-queues, ext-meetme o fmgrps
		// solo se crean cuando hay colas, conferencias o grupos. Asterisk avisa en cada recarga con
		// "Context 'X' tries to include nonexistent context 'X-custom'". Un encabezado vacío los crea;
		// si el mismo contexto se define en otro archivo (el administrador, extensions.conf), Asterisk junta ambos.
		if (count($custom_stubs)) {
			$output .= ";--== contextos incluidos arriba que nadie define, vacíos para que el include siempre exista ==--;\n";
			foreach (array_unique($custom_stubs) as $stub) {
				$output .= "[$stub]\n";
			}
			$output .= "\n";
		}

		return $output;
	}

	/** Generar el archivo
	* @return Una cadena que contiene el archivo extensions.conf
	*/
	function generateOldConf() {
		$output = "";
		
		/* ya no hace falta ordenar
		if (!$this->_sorted) {
			$this->sort();
		}
		*/
		
		var_dump($this->_exts);
		
		foreach (array_keys($this->_exts) as $section) {
			$output .= "[".$section."]\n";
			
			foreach (array_keys($this->_exts[$section]) as $extension) {
				$priority = 0;
				$prioritytable = array();
				
				foreach (array_keys($this->_exts[$section][$extension]) as $idx) {
				
					$ext = $this->_exts[$section][$extension][$idx];
					
					//var_dump($ext);
					switch ($ext['basetag']) {
						case '1': $priority = 1; break;
						case 'n': $priority += 1; break;
						default:
							if (isset($prioritytable[$ext['basetag']])) {
								$priority = $prioritytable[$ext['basetag']];
							} else {
								$priority = 'unknown!!!';
							}
						break;
					}
					
					if ($ext['addpri']) {
						$priority += $ext['addpri'];
					}
					
					if ($ext['tag']) {
						$prioritytable[$ext['tag']] = $priority;
					}
					
					$output .= "exten => ".$extension.",".$priority.
						",".$ext['cmd']->output()."\n";
					
				}
				
				if (isset($this->_hints[$section][$extension])) {
					foreach ($this->_hints[$section][$extension] as $hint) {
						$output .= "exten => ".$extension.",hint,".$hint;
					}
				}
			}
			
			$output .= "\n; end of [".$section."]\n\n\n";
		}
		
		return $output;
	}

	/** Comprueba si un valor usado para un goto está
	 * vacío. Básicamente igual que la función empty() de php, salvo que considera que 0 no
	 * está vacío.
	 * 
	 * Esta función se puede llamar estáticamente
	 */
	static function gotoEmpty($value) {
		return ($value === "" || $value === null || $value === false);
	}
}

class extension { 
	var $data;
	
	function __construct($data = '') {
		$this->data = $data;
	}
	
	function incrementContents($value) {
		return true;
	}
	
	function output() {
		return $this->data;
	}
}

class ext_gosub extends extension {
	var $pri;
	var $ext;
	var $context;
	var $args;
	
	function __construct($pri, $ext = false, $context = false, $args='') {
		if ($context !== false && $ext === false) {
			trigger_error("\$ext is required when passing \$context in ext_gosub::ext_gosub()");
		}
		
		$this->pri = $pri;
		$this->ext = $ext;
		$this->context = $context;
		$this->args = $args;
	}
	
	function incrementContents($value) {
		$this->pri += $value;
	}
	
	function output() {
		return 'Gosub('.($this->context ? $this->context.',' : '').($this->ext ? $this->ext.',' : '').$this->pri.'('.$this->args.'))' ;
	}
}

class ext_messagesend extends extension {
	var $to;
	var $from;
	function __construct($to, $from = null) {
		$this->to = $to;
		$this->from = $from;
	}
	function output() {
		return isset($this->from) && !empty($this->from) ? "MessageSend(".$this->to.", ".$this->from.")" : "MessageSend(".$this->to.")";
	}
}

class ext_return extends extension {
	function output() {
		return "Return(".$this->data.")";
	}
}

class ext_stackpop extends extension {
	function output() {
		return "StackPop()";
	}
}

class ext_gosubif extends extension {
	var $true_priority;
	var $false_priority;
	var $condition;
	var $true_args;
	var $false_args;
	function __construct($condition, $true_priority, $false_priority = false, $true_args = '', $false_args = '') {
		$this->true_priority = $true_priority;
		$this->false_priority = $false_priority;
		$this->true_args = $true_args;
		$this->false_args = $false_args;
		$this->condition = $condition;
	}
	function output() {
		return 'GosubIf(' .$this->condition. '?' .$this->true_priority.'('.$this->true_args.')'.($this->false_priority ? ':' .$this->false_priority.'('.$this->false_args.')' : '' ). ')' ;
	}
	function incrementContents($value) {
		$this->true_priority += $value;
		$this->false_priority += $value;
	}
}

class ext_goto extends extension {
	var $pri;
	var $ext;
	var $context;
	
	function __construct($pri, $ext = false, $context = false) {
		if ($context !== false && $ext === false) {
			trigger_error("\$ext is required when passing \$context in ext_goto::ext_goto()");
		}
		
		$this->pri = $pri;
		$this->ext = $ext;
		$this->context = $context;
	}
	
	function incrementContents($value) {
		$this->pri += $value;
	}
	
	function output() {
		return 'Goto('.(!extensions::gotoEmpty($this->context) ? $this->context.',' : '').(!extensions::gotoEmpty($this->ext) ? $this->ext.',' : '').$this->pri.')' ;
	}
}

class ext_gotoif extends extension {
	var $true_priority;
	var $false_priority;
	var $condition;
	function __construct($condition, $true_priority, $false_priority = false) {
		$this->true_priority = $true_priority;
		$this->false_priority = $false_priority;
		$this->condition = $condition;
	}
	function output() {
		return 'GotoIf(' .$this->condition. '?' .$this->true_priority.($this->false_priority ? ':' .$this->false_priority : '' ). ')' ;
	}
	function incrementContents($value) {
		$this->true_priority += $value;
		$this->false_priority += $value;
	}
}

class ext_gotoiftime extends extension {
	var $true_priority;
	var $condition;
	function __construct($condition, $true_priority) {
	    global $version;
		//cambiar de '|' a ','
		$this->condition = str_replace("|", ",", $condition);
		$this->true_priority = $true_priority;
	}
	function output() {
		return 'GotoIfTime(' .$this->condition. '?' .$this->true_priority. ')' ;
	}
	function incrementContents($value) {
		$this->true_priority += $value;
	}
}

class ext_while extends extension {
	function output() {
		return "While(".$this->data.")";
	}
}

class ext_endwhile extends extension {
	function output() {
		return "EndWhile";
	}
}

class ext_exitwhile extends extension {
	function output() {
		return "ExitWhile";
	}
}

class ext_continuewhile extends extension {
	function output() {
		return "ContinueWhile";
	}
}

class ext_noop extends extension {
	function output() {
		return "Noop(".$this->data.")";
	}
}

class ext_noop_trace extends extension {
    var $string;
    var $level;
  
    function __construct($string,$level=3) {
        $this->string = $string;
        $this->level = $level;
    }

    function output() {
        global $amp_conf;
        if (isset($amp_conf['NOOPTRACE']) && $amp_conf['NOOPTRACE'] != "" && ctype_digit((string) $amp_conf['NOOPTRACE']) && $amp_conf['NOOPTRACE'] >= $this->level) {
            return "Noop([TRACE](".$this->level.") ".$this->string.")";
        } else {
              return false;
        }
    }
}

class ext_dial extends extension {
	var $number;
	var $options;
	
	function __construct($number, $options = "tr") {
		$this->number = $number;
		$this->options = $options;
	}
	
	function output() {
		return "Dial(".$this->number.",".$this->options.")";
	}
}

class ext_originate extends extension {
	var $tech_data;
	var $type;
	var $arg1;
	var $arg2;
	var $arg3;
	
	function __construct($tech_data, $type, $arg1, $arg2, $arg3 = '') {
		$this->tech_data = $tech_data;
		$this->type = $type;
		$this->arg1 = $arg1;
		$this->arg2 = $arg2;
		$this->arg3 = $arg3;
	}
	function output() {
		return 'Originate(' . $this->tech_data 
							. ',' . $this->type 
							. ',' . $this->arg1 
							. ',' . $this->arg2 
							. ',' . $this->arg3 
							. ')' ;
	}
}

class ext_setvar {
	var $var;
	var $value;
	
	function __construct($var, $value = '') {
		$this->var = $var;
		$this->value = $value;
	}
	
	function output() {
		return "Set(".$this->var."=".$this->value.")";
	}
}
class ext_set extends ext_setvar {} // alias, SetVar se renombró a Set en ast 1.2

class ext_setglobalvar {
	var $var;
	var $value;
	
	function __construct($var, $value) {
		$this->var = $var;
		$this->value = $value;
	}
	
	function output() {
		return "Set(".$this->var."=".$this->value.",g)";
	}
}

class ext_sipaddheader {
	var $header;
	var $value;
	
	function __construct($header, $value) {
		$this->header = $header;
		$this->value = $value;
	}
	
	// SIPAddHeader() es solo de chan_sip (desaparecido en Asterisk 21+): guardar el encabezado
	// en el hash SIPHEADERS heredado; func-apply-sipheaders de core lo agrega en
	// el canal saliente (PJSIP_HEADER, o SIPAddHeader cuando chan_sip está cargado).
	function output() {
		return "Set(HASH(__SIPHEADERS,".$this->header.")=".$this->value.")";
	}
}

class ext_sipgetheader {
	var $header;
	var $value;
	
	function __construct($value, $header) {
		$this->value = $value;
		$this->header = $header;
	}
	
	function output() {
		return "SIPGetHeader(".$this->value."=".$this->header.")";
	}
}

class ext_alertinfo {
	var $value;
	
	function __construct($value) {
		$this->value = $value;
	}
	
	// Mismo mecanismo que ext_sipaddheader (no hay SIPAddHeader de chan_sip en Asterisk 21+)
	function output() {
		return "Set(HASH(__SIPHEADERS,Alert-Info)=".$this->value.")";
	}
}

class ext_wait extends extension {
	function output() {
		return "Wait(".$this->data.")";
	}
}

class ext_parkedcall extends extension {
	function output() {
		return "ParkedCall(".$this->data.")";
	}
}

//ParkAndAnnounce(announce:announce1[:...],timeout,dial,return_context)
class ext_parkandannounce extends extension {
	function output() {
		return "ParkAndAnnounce(".$this->data.")";
	}
}

// Park([timeout][,return_context[,return_exten[,return_priority[,options[,parking_lot_name]]]]])
class ext_park extends extension {
	function output() {
		return "Park(".$this->data.")";
	}
}

class ext_resetcdr extends extension {
	function output() {
		return "ResetCDR(".$this->data.")";
	}
}

// NoCDR() fue eliminado en Asterisk 21; CDR_PROP(disable) lo reemplaza (Asterisk 12+)
class ext_nocdr extends extension {
	function output() {
		return "Set(CDR_PROP(disable)=1)";
	}
}

class ext_forkcdr extends extension {
	function output() {
		return "ForkCDR()";
	}
}

class ext_waitexten extends extension {
	var $seconds;
	var $options;
	
	function __construct($seconds = "", $options = "") {
		$this->seconds = $seconds;
		$this->options = $options;
	}
	
	function output() {
		return "WaitExten(".$this->seconds.",".$this->options.")";
	}
}

class ext_answer extends extension {
	function output() {
		return "Answer";
	}
}

class ext_privacymanager extends extension {
	function output() {
		return "PrivacyManager(".$this->data.")";
	}
}

/* Asterisk 21+ eliminó app_macro: un "macro" es ahora el contexto macro-NAME
 * al que se entra con Gosub(), conservando los nombres de contexto
 * macro-* para que los splices y contextos custom sigan funcionando. ${ARGn}
 * mantienen su significado; la extensión/contexto del llamador (antes MACRO_EXTEN/MACRO_CONTEXT) es ${STACK_PEEK(1,e,1)} y
 * ${STACK_PEEK(1,c,1)}. Los llamadores pueden pasar "name,arg1,..." como una sola cadena, como
 * aceptaba Macro(); se divide en la primera coma.
 */
class ext_macro extends extension {
	var $macro;
	var $args;
	
	function __construct($macro, $args='') {
		$macro = (string) $macro;
		$args = (string) $args;
		$comma = strpos($macro, ',');
		if ($comma !== false) {
			$inline = substr($macro, $comma + 1);
			$macro = substr($macro, 0, $comma);
			$args = ($args === '') ? $inline : $inline.','.$args;
		}
		$this->macro = trim($macro);
		$this->args = $args;
	}
	
	function output() {
		return "Gosub(macro-".$this->macro.",s,1(".$this->args."))";
	}
}

//      El argumento app_false solo funciona con asterisk 1.6
//
class ext_execif {
	var $expr;
	var $app_true;
	var $data_true;
	var $app_false;
	var $data_false;
	
	function __construct($expr, $app_true, $data_true='', $app_false = '', $data_false = '') {
		$this->expr = $expr;
		list($this->app_true, $this->data_true) = self::modernApp($app_true, $data_true);
		list($this->app_false, $this->data_false) = self::modernApp($app_false, $data_false);
	}

	/* Mapear las aplicaciones eliminadas en Asterisk 21+ a sus reemplazos, para que
	 * los llamadores de ExecIf() en cualquier módulo nunca emitan una aplicación desconocida.
	 */
	static function modernApp($app, $data) {
		switch (strtolower(trim((string) $app))) {
			case 'macroexit':
				return array('Return', '');
			case 'macro':
				$macro = new ext_macro($data);
				return array('Gosub', 'macro-'.$macro->macro.',s,1('.$macro->args.')');
			case 'nocdr':
				return array('Set', 'CDR_PROP(disable)=1');
			case 'setmusiconhold':
				return array('Set', 'CHANNEL(musicclass)='.$data);
			case 'setcallerpres':
				return array('Set', 'CALLERID(pres)='.$data);
		}
		return array($app, $data);
	}
	
	function output() {
		global $version;

		if (version_compare($version, "1.6", "ge")) {
			if ($this->app_false != '')
				return "ExecIf({$this->expr}?{$this->app_true}({$this->data_true}):{$this->app_false}({$this->data_false}))";
			else
				return "ExecIf({$this->expr}?{$this->app_true}({$this->data_true}))";
		} else {
			return "ExecIf({$this->expr},{$this->app_true},{$this->data_true})";
		}
	}
}

class ext_setcidname extends extension {
	function output() {
		return "Set(CALLERID(name)=".$this->data.")";
	}
}

class ext_setcallerpres extends extension {
	function output() {
		global $version;

		if (version_compare($version, "1.6", "lt")) {
			return "SetCallerPres({$this->data})";
		} else {
		    if (version_compare($version, "18", "ge")) {
			    return "Set(CALLERID(pres)={$this->data})";
            } else {
			    return "Set(CALLERPRES()={$this->data})";
            }
		}
	}
}

class ext_record extends extension {
	function output() {
		return "Record(".$this->data.")";
	}
}

class ext_playback extends extension {
	function output() {
		return "Playback(".$this->data.")";
	}
}

class ext_queue extends extension {
	var $queuename;
	var $options;
	var $optionalurl;
	var $announceoverride;
	var $timeout;
	var $agi;
	var $macro;
	var $gosub;
	var $rule;
	var $position;
	
	// Asterisk >= 21: Queue(queuename,options,URL,announceoverride,timeout,AGI,gosub,rule,position) Asterisk <= 20: Queue(queuename,options,URL,announceoverride,timeout,AGI,macro,gosub,rule,position). Los contextos macro-* son subrutinas
	// Gosub (ver ext_macro), por lo que un macro pasado aquí siempre se ejecuta como
	// el gosub macro-NAME cuando no se da gosub; antes de
	// 21 el espacio de macro se deja vacío para que los
	// argumentos posteriores no se desplacen. Una versión desconocida de Asterisk
	// usa el orden de >= 21.
	function __construct($queuename, $options, $optionalurl, $announceoverride, $timeout, $agi='', $macro='', $gosub='', $rule='', $position='') {
		$this->queuename = $queuename;
		$this->options = $options;
		$this->optionalurl = $optionalurl;
		$this->announceoverride = $announceoverride;
		$this->timeout = $timeout;
		$this->agi = $agi;
		$this->macro = $macro;
		$this->gosub = $gosub;
		$this->rule = $rule;
		$this->position = $position;
	}
	
	function output() {
		global $version;

		// TODO: probar en blanco: por alguna razón el comando Queue toma un último parámetro vacío (timeout) como 0
		// cuando en realidad queremos ilimitado
		$macro_slot = (!empty($version) && version_compare($version, '21', 'lt')) ? ',' : '';
		return "Queue(" 
			. $this->queuename . ","
			. $this->options . ","
			. $this->optionalurl . ","
			. $this->announceoverride . ","
			. $this->timeout . ","
			. $this->agi . ","
			. $macro_slot
			. (($this->gosub === '' && $this->macro !== '') ? 'macro-'.$this->macro : $this->gosub) . ","
			. $this->rule . ","
			. $this->position . ")";
	}
}

class ext_queuelog extends extension {
	var $queue;
	var $uniqueid;
	var $agent;
	var $event;
	var $additionalinfo;

	function __construct($queue, $uniqueid, $agent, $event, $additionalinfo = ''){
		$this->queue			= $queue;
		$this->uniqueid			= $uniqueid;
		$this->agent			= $agent;
		$this->event			= $event;
		$this->additionalinfo	= $additionalinfo;
	}
	
	function output() {

		return 'QueueLog('
					. $this->queue . ','
					. $this->uniqueid . ','
					. $this->agent . ','
					. $this->event . ','
					. $this->additionalinfo
					. ')';
	}
}

class ext_addqueuemember extends extension {
	var $queue;
	var $channel;
	
	function __construct($queue, $channel){
		$this->queue = $queue;
		$this->channel = $channel;
	}
	
	function output() {
		return "AddQueueMember({$this->queue},{$this->channel})";
	}
}

class ext_removequeuemember extends extension {
	var $queue;
	var $channel;
	
	function __construct($queue, $channel){
		$this->queue = $queue;
		$this->channel = $channel;
	}
	
	function output() {
		return "RemoveQueueMember({$this->queue},{$this->channel})";
	}
}

class ext_userevent extends extension {
	var $eventname;
	var $body;
	
	function __construct($eventname, $body=""){
		$this->eventname = $eventname;
		$this->body = $body;
	}
	
	function output() {
		if ($this->body == '')
			return "UserEvent({$this->eventname})";
		else
			return "UserEvent({$this->eventname},{$this->body})";
	}
}

// los contextos macro-* se entran con Gosub() (ver ext_macro), así que salir con Return()
class ext_macroexit extends extension {
	function output() {
		// MacroExit() dejaba GOSUB_RETVAL intacto; Return() lo sobrescribe con su argumento, así
		// que pasar el valor actual (blkvm-* lo establecen antes de salir).
		$retval = ($this->data !== '' && $this->data !== null) ? $this->data : '${GOSUB_RETVAL}';
		return "Return(".$retval.")";
	}
}

class ext_hangup extends extension {
	function output() {
		return "Hangup";
	}
}

class ext_digittimeout extends extension {
	function output() {
		return "Set(TIMEOUT(digit)=".$this->data.")";
	}
}

class ext_responsetimeout extends extension {
	function output() {
		return "Set(TIMEOUT(response)=".$this->data.")";
	}
}

class ext_background extends extension {
	function output() {
		return "Background(".$this->data.")";
	}
}

class ext_read {
	var $astvar;
	var $filename;
	var $maxdigits;
	var $option;
	var $attempts; // agregado en ast 1.2
	var $timeout;  // agregado en ast 1.2
	
	function __construct($astvar, $filename='', $maxdigits='', $option='', $attempts ='', $timeout ='') {
		$this->astvar = $astvar;
		$this->filename = $filename;
		$this->maxdigits = $maxdigits;
		$this->option = $option;
		$this->attempts = $attempts;
		$this->timeout = $timeout;
	}
	
	function output() {
		return "Read(".$this->astvar.",".$this->filename.",".$this->maxdigits.",".$this->option.",".$this->attempts.",".$this->timeout.")";
	}
}

class ext_confbridge {
	var $confno;
	var $options;
	var $pin;
	
	function __construct($confno, $options='', $pin='') {
		$this->confno = $confno;
		$this->options = $options;
		$this->pin = $pin;
	}
	
	function output() {
		return "ConfBridge(".$this->confno.",".$this->options.",".$this->pin.")";
	}
}

class ext_meetme {
	var $confno;
	var $options;
	var $pin;
	var $app;
	
	function __construct($confno, $options='', $pin='') {
		global $amp_conf;
		$this->confno = $confno;
		$this->options = $options;
		$this->pin = $pin ? $pin : ',';
		
		//usar confbridge si se solicita, eliminando las opciones exclusivas de meetme
		switch ($amp_conf['ASTCONFAPP']) {
			case 'app_confbridge':
				$this->app = 'ConfBridge';
			
				//quitar opciones inválidas
				$meetme_only = array('b', 'C', 'd', 'D', 
									'e', 'E', 'F', 'i', 
									'I', 'l', 'o', 'P', 
									'r', 's', 't', 'T', 
									'x', 'X');
									
				//buscar variables de asterisk en $this->options, si las hay. TODO:
				//si es posible, la búsqueda Y el reemplazo deberían hacerse en una sola regex
				if (preg_match_all('/\$|}/', $this->options, $matches, PREG_OFFSET_CAPTURE)) {
					$matches = $matches[0];
					//construir un rango de puntos de inicio y fin de cualquier variable de asterisk
					for($i = 0; $i < count($matches); $i += 2) {
						if ($matches[$i][0] == '$') {
							$range[] = array( $matches[$i][1], $matches[$i + 1][1]);
						}
					}
					
					//recorrer cada carácter de $this->options. Si no está en el
					//rango de variables de asterisk $range, reemplazar su carácter si está en $meetme_only
					$str_array = str_split($this->options);
					for ($i = 0; $i < count($str_array); $i++) {
						if (!$this->in_ast_var_range($i, $range)) {
							$str_array[$i] = str_replace($meetme_only, '', $str_array[$i]);
						}
					}
					$this->options = implode($str_array);
				} else {//sin variables, simplemente hacer un reemplazo normal
					$this->options = str_replace($meetme_only, '', $this->options);
				}

				$this->options = preg_replace('/[GpSL]\(.*\)/', '', $this->options);
				$this->options = preg_replace('/w\(.*\)/', 'w', $this->options);
				break;
			case 'app_meetme':
			default:
				$this->app = 'MeetMe';
				break;
		}
	}

	function output() {
		return $this->app . "(".$this->confno.",".$this->options.",".$this->pin.")";
	}
	
	/**
	 * @pram int
	 * @pram array - multidimensional con rangos
	 * i.e. array(
	 *	array(4 => 6),
	 *  array(8 => 9)
	 * )
	 *
	 * @return true si $pos no está en el rango
	 */
	function in_ast_var_range($pos, $range) {
		foreach ($range as $r) {
			if ($pos >= $r[0] && $pos <= $r[1]) {
				return true;
			}
		}

		return false;
	}
}

class ext_authenticate {
	var $pass;
	var $options;
	
	function __construct($pass, $options='') {
		$this->pass = $pass;
		$this->options = $options;
	}
	function output() {
		return "Authenticate(".$this->pass.",".$this->options.")";
	}
}

class ext_vmauthenticate {
	var $mailbox; 
	var $options;

	function __construct($mailbox='', $options='') {
		$this->mailbox = $mailbox; 
		$this->options = $options;
	}
	function output() {
		return "VMAuthenticate(" .$this->mailbox . (($this->options != '') ? ','.$this->options : '' ) .")";
	}
} 

class ext_page extends extension {
	function output() {
		return "Page(".$this->data.")";
	}
}

class ext_disa extends extension {
	function output() {
		return "DISA(".$this->data.")";
	}
}
class ext_agi extends extension {
	function output() {
		return "AGI(".$this->data.")";
	}
}
class ext_dbdel extends extension {
        function output() {
            global $version; // Versión de Asterisk
            if (version_compare($version, "1.4", "ge")) {
                return 'Noop(Deleting: '.$this->data.' ${DB_DELETE('.$this->data.')})';
                }
            else {
                return "dbDel(".$this->data.")";
                }
        }
}
class ext_dbdeltree extends extension {
	function output() {
		return "dbDeltree(".$this->data.")";
	}
}
class ext_dbget extends extension {
	var $varname;
	var $key;
	function __construct($varname, $key) {
		$this->varname = $varname;
		$this->key = $key;
	}
	function output() {
		return 'Set('.$this->varname.'=${DB('.$this->key.')})';
	}
}
class ext_dbput extends extension {
	var $key;
	function __construct($key, $data) {
		$this->key = $key;
		$this->data = $data;
	}
	function output() {
		return 'Set(DB('.$this->key.')='.$this->data.')';
	}
}
class ext_vmmain extends extension {
	function output() {
		return "VoiceMailMain(".$this->data.")";
	}
}
class ext_vm extends extension {
	function output() {
		return "VoiceMail(".$this->data.")";
	}
}
class ext_vmexists extends extension {
	function output() {
		global $version; // Versión de Asterisk
		if (version_compare($version, "11", ">=")) {
			return 'Set(VMBOXEXISTSSTATUS=${IF(${VM_INFO('.$this->data.',exists)}?SUCCESS:FAILED)})';
		} elseif (version_compare($version, "1.6", ">=")) {
			return 'Set(VMBOXEXISTSSTATUS=${IF(${MAILBOX_EXISTS('.$this->data.')}?SUCCESS:FAILED)})';
		} else {
			return "MailBoxExists(".$this->data.")";
		}
	}
}
class ext_saydigits extends extension {
	function output() {
		return "SayDigits(".$this->data.")";
	}
}
class ext_sayunixtime extends extension {
	function output() {
		global $version; // Versión de Asterisk
		if (version_compare($version, "1.6", ">=")) {
			// SayUnixTime en 1.6 y posteriores NO requiere barras. Si
			// se proporcionan, quitarlas.
			$fixed = str_replace("\\", "", $this->data);
			return "SayUnixTime($fixed)";
		} else {
			return "SayUnixTime(".$this->data.")";
		}
	}
}
class ext_echo extends extension {
	function output() {
		return "Echo(".$this->data.")";
	}
}
// Gracias a agillis por la sugerencia de la opción nvfaxdetect
class ext_nvfaxdetect extends extension {
	function output() {
	global $version; // Versión de Asterisk
	    if (version_compare($version, "1.6", "ge")) {
		// cambiar de '|' a ','
		$astdelimeter = str_replace("|", ",", $this->data);
		return "NVFaxDetect($astdelimeter)";
		}
	    else {
		return "NVFaxDetect(".$this->data.")";
		}
	}
}
class ext_receivefax extends extension {
	function output() {
		return "ReceiveFAX(".$this->data.")";
	}
}
class ext_rxfax extends extension {
	function output() {
		return "rxfax(".$this->data.")";
	}
}
class ext_sendfax extends extension {
	function output() {
		return "SendFAX(".$this->data.")";
	}
}
class ext_playtones extends extension {
	function output() {
		return "Playtones(".$this->data.")";
	}
}
class ext_stopplaytones extends extension {
	function output() {
		return "StopPlaytones";
	}
}
class ext_zapbarge extends extension {
	function output() {
		global $chan_dahdi;
		
		if ($chan_dahdi) {
			$command = 'DAHDIBarge';
		} else {
			$command = 'ZapBarge';
		}
		
		return "$command(".$this->data.")";
	}
}
class ext_sayalpha extends extension {
	function output() {
		return "SayAlpha(".$this->data.")";
	}
}
class ext_saynumber extends extension {
	var $gender;
	function __construct($data, $gender = 'f') {
		parent::__construct($data);
		$this->gender = $gender;
	}
	function output() {
		return "SayNumber(".$this->data.",".$this->gender.")";
	}
}
class ext_sayphonetic extends extension {
	function output() {
		return "SayPhonetic(".$this->data.")";
	}
}
class ext_senddtmf extends extension {
	var $digits;
	function __construct($digits) {
		$this->digits = $digits;
	} 
	function output() {
		return 'SendDTMF('.$this->digits.')';
	}
}
class ext_system extends extension {
	function output() {
		return "System(".$this->data.")";
	}
}
class ext_festival extends extension {
	function output() {
		return "Festival(".$this->data.")";
	}
}
class ext_pickup extends extension {
	function output() {
		return "Pickup(".$this->data.")";
	}
}
class ext_dpickup extends extension {
	function output() {
		return "DPickup(".$this->data.")";
	}
}				
class ext_lookupcidname extends extension {
	function output() {
		global $version;

		if (version_compare($version, "1.6", "ge")) {
			return 'ExecIf($["${DB(cidname/${CALLERID(num)})}" != ""]?Set(CALLERID(name)=${DB(cidname/${CALLERID(num)})}))';
		} else { 
			return "LookupCIDName";
		}
	}		
}

class ext_txtcidname extends extension {
	var $cidnum;
	
	function __construct($cidnum) {
		$this->cidnum = $cidnum;
	}
	
	function output() {
		return 'Set(TXTCIDNAME=${TXTCIDNAME('.$this->cidnum.')})';
	}
}

class ext_ringing extends extension {
	function output() {
		return "Ringing()";
	}
}

class ext_db_put extends extension {
	var $family;
	var $key;
	var $value;
	
	function __construct($family, $key, $value) {
		$this->family = $family;
		$this->key = $key;
		$this->value = $value;
	}
	
	function output() {
		return 'Set(DB('.$this->family.'/'.$this->key.')='.$this->value.')';
	}
}

class ext_zapateller extends extension {
	function output() {
		return "Zapateller(".$this->data.")";
	}
}

class ext_musiconhold extends extension {
	function output() {
		return "MusicOnHold(".$this->data.")";
	}
}

class ext_setmusiconhold extends extension {
	function output() {
		return "Set(CHANNEL(musicclass)=".$this->data.")";
	}
}

class ext_congestion extends extension {
	var $time;

	function __construct($time = '20') {
		$this->time = $time;
	}
	function output() {
		return "Congestion(".$this->time.")";
	}
}

class ext_busy extends extension {
	var $time;

	function __construct($time = '20') {
		$this->time = $time;
	}
	function output() {
		return "Busy(".$this->time.")";
	}
}

class ext_flite extends extension {
	function output() {
		return "Flite('".$this->data."')";
	}
}
class ext_chanspy extends extension {
	var $prefix;
	var $options;
	function __construct($prefix = '', $options = '') {
		$this->prefix = $prefix;
		$this->options = $options;
	}
	function output() {
		return "ChanSpy(".$this->prefix.($this->options?','.$this->options:'').")";
	}
}

class ext_lookupblacklist extends extension {
	function output() {
		return "LookupBlacklist(".$this->data.")";
	}
}

class ext_dictate extends extension {
	function output() {
		return "Dictate(".$this->data.")";
	}
}

class ext_chanisavail extends extension {
	var $chan;
	var $options;
	function __construct($chan, $options = '') {
		$this->chan = $chan;
		$this->options = $options;
	}
	
	function output() {
		return 'ChanIsAvail('.$this->chan.','.$this->options.')';
	}
}

class ext_setlanguage extends extension {
	function output() {
		global $version;

		if (version_compare($version, "1.4", "ge")) {
			return "Set(CHANNEL(language)={$this->data})";
		} else {
			return "Set(LANGUAGE()={$this->data})";
		}
	}
}

class ext_mixmonitor extends extension {
	var $file;
	var $options;
	var $postcommand;
	
	function __construct($file, $options = "", $postcommand = "") {
		$this->file = $file;
		$this->options = $options;
		$this->postcommand = $postcommand;
	}
	
	function output() {
		return "MixMonitor(".$this->file.",".$this->options.",".$this->postcommand.")";
	}
}

class ext_stopmonitor extends extension {
	function output() {
		return "StopMonitor(".$this->data.")";
	}
}

class ext_stopmixmonitor extends extension {
	function output() {
		return "StopMixMonitor(".$this->data.")";
	}
}

class ext_callcompletionrequest extends extension {
	function output() {
		return "CallCompletionRequest(".$this->data.")";
	}
}

class ext_callcompletioncancel extends extension {
	function output() {
		return "CallCompletionCancel(".$this->data.")";
	}
}

class ext_tryexec extends extensions {
   var $try_application;

   function __construct($try_application = '') {
       $this->try_application = $try_application;
   }
   function output() {
       return "TryExec(".$this->try_application.")";
   }
}

// Aplicaciones de reconocimiento de voz
class ext_speechcreate extends extension {
	var $engine;
	
	function __construct($engine = null)  {
		$this->engine = $engine;
	}
	
	function output() {
		return "SpeechCreate(".($this->engine?$this->engine:"").")";
	}
}
class ext_speechloadgrammar extends extension {
	var $grammar_name;
	var $path_to_grammar;

	function __construct($grammar_name,$path_to_grammar)  {
		$this->grammar_name = $grammar_name;
		$this->path_to_grammar = $path_to_grammar;
	}
	
	function output() {
		return "SpeechLoadGrammar(".$this->grammar_name.",".$this->path_to_grammar.")";
	}
}
class ext_speechunloadgrammar extends extension {
	var $grammar_name;

	function __construct($grammar_name)  {
		$this->grammar_name = $grammar_name;
	}
	
	function output() {
		return "SpeechUnloadGrammar(".$this->grammar_name.")";
	}
}
class ext_speechactivategrammar extends extension {
	var $grammar_name;

	function __construct($grammar_name)  {
		$this->grammar_name = $grammar_name;
	}
	
	function output() {
		return "SpeechActivateGrammar(".$this->grammar_name.")";
	}
}

class ext_speechstart extends extension {
	
	function output() {
		return "SpeechStart()";
	}
}
class ext_speechbackground extends extension {
	var $sound_file;
	var $timeout;

	function __construct($sound_file,$timeout=null)  {
		$this->sound_file = $sound_file;
		$this->timeout = $timeout;
	}
	
	function output() {
		return "SpeechBackground(".$this->sound_file.($this->timeout?",$this->timeout":"").")";
	}
}
class ext_speechdeactivategrammar extends extension {
	var $grammar_name;

	function __construct($grammar_name)  {
		$this->grammar_name = $grammar_name;
	}
	
	function output() {
		return "SpeechDeactivateGrammar(".$this->grammar_name.")";
	}
}

class ext_backgrounddetect extends extension {
        var $filename;
        var $silence;
        var $min;
        var $max;
        function __construct($filename,$silence=null,$min=null,$max=null)  {
                $this->filename = $filename;
                $this->silence = $silence;
                $this->min = $min; 
                $this->max = $max;
        }
        function output() {
                return 'BackgroundDetect(' .$this->filename.($this->silence ? ',' .$this->silence : '' )
						.($this->min ? ',' .$this->min : '' ).($this->max ? ',' .$this->max : '' ). ')' ;
        }
}

class ext_speechprocessingsound extends extension {
	var $sound_file;

	function __construct($sound_file)  {
		$this->sound_file = $sound_file;
	}
	
	function output() {
		return "SpeechProcessingSound(".$this->sound_file.")";
	}
}

class ext_speechdestroy extends extension {
	
	function output() {
		return "SpeechDestroy()";
	}
}

// opcionalmente llamar a esto antes de ext_speechbackground; si el motor de voz reconoce
// DTMF, dejará de reconocer voz después de $digits dígitos y devolverá el
// DTMF reconocido en ${SPEECH_TEXT(0)}
class ext_speechdtmfmaxdigits  extends extension { 
	var $digits;
	function __construct($digits)  {
		$this->digits = $digits;
	}
	
	function output()  {
		return "Set(SPEECH_DTMF_MAXLEN=".$this->digits.")";
	}
}

// opcionalmente llamar a esto antes de ext_speechbackground y el motor de voz lo considerará un
// terminador de la entrada DTMF. Cabe señalar que, a pesar de la falta de documentación, #
// está establecido por defecto para este comportamiento, así que si necesita reconocer # en una aplicación
// de voz/dtmf debe establecer esto a otro terminador.
class ext_speechdtmfterminator  extends extension {
        var $terminator;
        function __construct($terminator)  {
                $this->terminator = $terminator;
        }

        function output()  {
                return "Set(SPEECH_DTMF_TERMINATOR=".$this->terminator.")";
        }
}

class ext_progress extends extension {
 function output() {
       return "Progress";
 }
}

class ext_vqa extends extension {
	function output() {
		return "VQA(".$this->data.")";
	}
}

class ext_transfer extends extension {
    var $number;

    function __construct($number) {
        $this->number = $number;
    }

    function output() {
        return "Transfer(".$this->number.")";
    }
}

class ext_log extends extension {
	var $level;
	var $msg;

	function __construct($level,$msg) {
		$this->level = $level;
		$this->msg = $msg;
	}
	function output() {
		return "Log(".$this->level.",".$this->msg.")";
	}
}

/* ejemplo de uso
$ext = new extensions;


$ext->add('default','123', 'dial1', new ext_dial('ZAP/1234'));
$ext->add('default','123', '', new ext_noop('test1'));
$ext->add('default','123', '', new ext_noop('test2'));
$ext->add('default','123', '', new ext_noop('test at +101'), 'dial1', 101);
$ext->add('default','123', '', new ext_noop('test at +102'));
echo "<pre>";
echo $ext->generateConf();
echo $ext->generateOldConf();
exit;
*/

/*
exten => 123,1(dial1),Dial(ZAP/1234)
exten => 123,n,noop(test1)
exten => 123,n,noop(test2)
exten => 123,dial1+101,noop(test at 101)
exten => 123,n,noop(test at 102)
*/

?>
