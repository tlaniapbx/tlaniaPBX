<?php

/* Uso
Obtener algunos datos XML, ya sea de un archivo, URL, etc., como se prefiera. Asumir que se guardan en $strYourXML;

$xml = new xml2Array($strYourXML);
el array xml está en $xml->data;
	Esto es básicamente una versión en array de los datos XML (sin atributos),
	tal cual. Si hay varios elementos con el mismo nombre, se
	dividen en un sub-array numérico, p. ej., <items><item test="123">foo</item><item>bar</item></items>
	se convierte en: array('item' => array(0=>array('item'=>'foo'), 1=>array('item'=>'foo'))
los atributos están en $xml->attributes;
	Estos se almacenan con rutas de tipo xpath, como $xml->attributes['/items/item/0']["test"] == "123"
	

Otra forma (todavía funciona, pero no es tan buena):

$objXML = new xml2Array();
$arrOutput = $objXML->parse($strYourXML);
print_r($arrOutput); //print it out, or do whatever!

*/

class xml2Array {
	var $arrOutput = array();
	var $resParser;
	var $strXmlData;
	
	var $attributes;
	var $data;
	
	function __construct($strInputXML = false) {
		if (!empty($strInputXML)) {
			$this->data = $this->parseAdvanced($strInputXML);
		}
	}
	
	function parse($strInputXML) {
			// nada que analizar (p. ej. no hay XML de módulos remotos): xml_parse() rechaza null
			if ($strInputXML === null || $strInputXML === false || $strInputXML === '') {
				return $this->arrOutput;
			}

			$this->resParser = xml_parser_create ();
			xml_set_element_handler($this->resParser, array($this, "tagOpen"), array($this, "tagClosed"));
			
			xml_set_character_data_handler($this->resParser, array($this, "tagData"));
		
			$this->strXmlData = xml_parse($this->resParser,$strInputXML );
			if(!$this->strXmlData) {
				die_issabelpbx(sprintf("XML error: %s at line %d",
			xml_error_string(xml_get_error_code($this->resParser)),
			xml_get_current_line_number($this->resParser)));
			}

			// xml_parser_free() no hace nada desde PHP 8.0 (obsoleta en 8.5)
			$this->resParser = null;

			return $this->arrOutput;
	}
	function tagOpen($parser, $name, $attrs) {
		$tag=array("name"=>$name,"attrs"=>$attrs);
		
		//evitar desbordamientos de búfer de PHP_INT_MAX en las
		//claves del array, así
		//que reiniciar las claves del array http://issues.issabel.org/browse/ISSABELPBX-6411
		$this->arrOutput = array_values($this->arrOutput);
		array_push($this->arrOutput,$tag);
	}
	
	function tagData($parser, $tagData) {
		if(trim($tagData)) {
			if(isset($this->arrOutput[count($this->arrOutput)-1]['tagData'])) {
				$this->arrOutput[count($this->arrOutput)-1]['tagData'] .= "\n".$tagData;
			} 
			else {
				$this->arrOutput[count($this->arrOutput)-1]['tagData'] = $tagData;
			}
		}
	}
	
	function tagClosed($parser, $name) {
		@$this->arrOutput[count($this->arrOutput)-2]['children'][] = isset($this->arrOutput[count($this->arrOutput)-1]) ? $this->arrOutput[count($this->arrOutput)-1] : '';
		array_pop($this->arrOutput);
	}
	
	function recursive_parseLevel($items, &$attrs, $path = "") {
		$array = array();
		foreach (array_keys($items) as $idx) {
			@$items[$idx]['name'] = isset($items[$idx]['name']) ? strtolower($items[$idx]['name']) : '';
			
			$multi = false;
			if (isset($array[ $items[$idx]['name'] ])) {
				// este hijo ya está establecido, así que estamos agregando varios elementos a un array
				
				if (!is_array($array[ $items[$idx]['name'] ]) || !isset($array[ $items[$idx]['name'] ][0])) {
					// aún no se ha convertido en un array con índice numérico, así que hacerlo
					// ahora; básicamente movemos el contenido actual de este elemento a un array de 1 elemento (en la
					// ubicación original) para poder agregar un segundo elemento en el código de abajo
					$array[ $items[$idx]['name'] ] = array( $array[ $items[$idx]['name'] ] );

					if (isset($attrs[ $path.'/'.$items[$idx]['name'] ])) {
						// mover los atributos a /0
						$attrs[ $path.'/'.$items[$idx]['name'].'/0' ] = $attrs[ $path.'/'.$items[$idx]['name'] ];
						unset($attrs[ $path.'/'.$items[$idx]['name'] ]);
					}
				}
				$multi = true;
			}
			
			if ($multi) {	
				$newitem = &$array[ $items[$idx]['name'] ][];
			} else {
				$newitem = &$array[ $items[$idx]['name'] ];
			}
			
			
			if (isset($items[$idx]['children']) && is_array($items[$idx]['children'])) {
				$newitem = $this->recursive_parseLevel($items[$idx]['children'], $attrs, $path.'/'.$items[$idx]['name']);
			} else if (isset($items[$idx]['tagData'])) {
				$newitem = $items[$idx]['tagData'];
			} else {
				$newitem = false;
			}
			
			if (isset($items[$idx]['attrs']) && is_array($items[$idx]['attrs']) && count($items[$idx]['attrs'])) {
				$attrpath = $path.'/'.$items[$idx]['name'];
				if ($multi) {
					$attrpath .= '/'.(count($array[ $items[$idx]['name'] ])-1);
				}
				foreach ($items[$idx]['attrs'] as $name=>$value) {
					$attrs[ $attrpath ][ strtolower($name) ] = $value;
				}
			}
		}
		return $array;
	}
	
	function parseAdvanced($strInputXML) {
		$array = $this->parse($strInputXML);
		$this->attributes = array();
		return $this->data = $this->recursive_parseLevel($array, $this->attributes);
	}
}

/*
	Devolver un array asociativo mucho más manejable con los datos del módulo.
*/
class xml2ModuleArray extends xml2Array {
	function parseModulesXML($strInputXML) {
		$array = $this->parseAdvanced($strInputXML);
		if (isset($array['xml'])) {
			foreach ($array['xml'] as $key=>$module) {
				if ($key == 'module') {
					// copiar la estructura tal cual
					$modules[ $module['name'] ] = $module;
				}
			}
		}
		
		// si no está claro lo que ocurre abajo, descomente esto para ver por qué lo hacemos
		// echo "<pre>"; print_r($arrOutput); echo "</pre>";
		
		// ignorar la basura xml normal ([0]['children']) y recorrer cada módulo
		if(!is_array($arrOutput[0]['children'])) return false;
		foreach($arrOutput[0]['children'] as $module) {
			if(!is_array($module['children'])) return false;
			// recorrer las etiquetas de cada módulo
			foreach($module['children'] as $modTags) {
					if(isset($modTags['children']) && is_array($modTags['children'])) {
						${$modTags['name']} = $modTags['children'];
						// recorrer si hay hijos (menuitems y requisitos)
						foreach($modTags['children'] as $subTag) {
							$subTags[strtolower($subTag['name'])] = $subTag['tagData'];
						}
						${$modTags['name']} = $subTags;
						unset($subTags);
					} else {
						// crear una variable para cada etiqueta que encontremos
						${$modTags['name']} = $modTags['tagData'];
					}

			}
			// ahora construir nuestro array de retorno
			$arrModules[$RAWNAME]['rawname'] = $RAWNAME;    // Esto debe establecerse
			$arrModules[$RAWNAME]['displayName'] = $NAME;    // Esto debe establecerse
			$arrModules[$RAWNAME]['version'] = $VERSION;     // Esto debe establecerse
			$arrModules[$RAWNAME]['type'] = isset($TYPE)?$TYPE:'setup';
			$arrModules[$RAWNAME]['category'] = isset($CATEGORY)?$CATEGORY:'Unknown';
			$arrModules[$RAWNAME]['info'] = isset($INFO)?$INFO:'http://www.issabel.org/wiki/'.$RAWNAME;
			$arrModules[$RAWNAME]['location'] = isset($LOCATION)?$LOCATION:'local';
			$arrModules[$RAWNAME]['items'] = isset($MENUITEMS)?$MENUITEMS:null;
			$arrModules[$RAWNAME]['requirements'] = isset($REQUIREMENTS)?$REQUIREMENTS:null;
			$arrModules[$RAWNAME]['md5sum'] = isset($MD5SUM)?$MD5SUM:null;
			//print_r($arrModules);
			//desestablecer nuestras variables
			unset($NAME);
			unset($VERSION);
			unset($TYPE);
			unset($CATEGORY);
			unset($AUTHOR);
			unset($EMAIL);
			unset($LOCATION);
			unset($MENUITEMS);
			unset($REQUIREMENTS);
			unset($MD5SUM);
		}
		//echo "<pre>"; print_r($arrModules); echo "</pre>";

		return $arrModules;
	}
}
