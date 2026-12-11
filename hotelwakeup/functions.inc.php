<?php
function checkWakeUpProp($file) {

    $myresult = array();

    $bfile = basename($file);
    $tmp = explode(".", $bfile);

    $myresult['month']   = date('m',filemtime($file));
    $myresult['day']     = date('d',filemtime($file));
    $myresult['year']    = date('Y',filemtime($file));
    $myresult['hour']    = date('H',filemtime($file));
    $myresult['minute']  = date('i',filemtime($file));
    $myresult['tstamp']  = $tmp[1];
    $myresult['ext']     = $tmp[3];
    return $myresult;
}

// Fecha completa y sin ambigüedad (AAAA-MM-DD) para la lista de despertadores: el formato corto
// del locale («12/20/27» en en_US) se confundía con día/mes y no mostraba el año completo.
function hotelwakeup_format_date($timestamp) {
    return date('Y-m-d', $timestamp);
}

// esta función es necesaria para que funcione el feature code
function hotelwakeup_get_config($engine) {
	$modulename = 'hotelwakeup';

	// Esto genera el dialplan
	global $ext;
	global $asterisk_conf;
	switch($engine) {
		case "asterisk":
			if (is_array($featurelist = featurecodes_getModuleFeatures($modulename))) {
				foreach($featurelist as $item) {
					$featurename = $item['featurename'];
					$fname = $modulename.'_'.$featurename;
					if (function_exists($fname)) {
						$fcc = new featurecode($modulename, $featurename);
						$fc = $fcc->getCodeActive();
						unset($fcc);

						if ($fc != '')
							$fname($fc);
					} else {
						$ext->add('from-internal-additional', 'debug', '', new ext_noop($modulename.": No func $fname"));
					}
				}
			}
		break;
	}
}

// esta función es necesaria para que funcione el feature code
function hotelwakeup_hotelwakeup($c) {
	global $ext;
	global $asterisk_conf;

	$id = "app-hotelwakeup"; // El contexto a incluir
	$txtdomain = _textdomain('');
	modgettext::push_textdomain('hotelwakeup');
	$ext->addInclude('from-internal-additional', $id, _dgettext('hotelwakeup','Wake Up Calls')); // Agregar el include desde from-internal
	$ext->add($id, $c, '', new ext_macro('user-callerid'));
	$ext->add($id, $c, '', new ext_answer(''));
	$ext->add($id, $c, '', new ext_wait(1));
	$ext->add($id, $c, '', new ext_AGI('wakeupphp'));
	$ext->add($id, $c, '', new ext_Hangup);
	modgettext::pop_textdomain();
}


function hotelwakeup_saveconfig() {
	global $db;

	# limpiar
	$operator_mode = $db->escapeSimple($_POST['operator_mode']);
	$extensionlength = $db->escapeSimple($_POST['extensionlength']);
	$operator_extensions = $db->escapeSimple($_POST['operator_extensions']);
	$waittime = $db->escapeSimple($_POST['waittime']);
	$retrytime = $db->escapeSimple($_POST['retrytime']);
	$maxretries = $db->escapeSimple($_POST['maxretries']);
	$calleridtext = $db->escapeSimple($_POST['calleridtext']);
	$calleridnumber = $db->escapeSimple($_POST['calleridnumber']);

	# Preparar la consulta SQL
	$sql = "UPDATE `hotelwakeup` SET";
	$sql .= " `maxretries`='{$maxretries}'";
	$sql .= ", `waittime`='{$waittime}'";
	$sql .= ", `retrytime`='{$retrytime}'";
	$sql .= ", `extensionlength`='{$extensionlength}'";
	$sql .= ", `cnam`='{$calleridtext}'";
	$sql .= ", `cid`='{$calleridnumber}'";
	$sql .= ", `operator_mode`='{$operator_mode}'";
	$sql .= ", `operator_extensions`='{$operator_extensions}'";
//	$sql .= " LIMIT 1;";

	sql($sql);
}

// Valida la configuración enviada por el formulario antes de guardarla: tiempo de timbre, tiempo
// entre reintentos y longitud máxima del destino son enteros mayores que cero; el número de
// reintentos, un entero desde cero. Devuelve los mensajes de error (vacío si es válida).
function hotelwakeup_config_errors($post) {
	$rules = array(
		'waittime'        => array(1, 'Ring Time must be a whole number of seconds greater than zero.'),
		'retrytime'       => array(1, 'Retry Time must be a whole number of seconds greater than zero.'),
		'maxretries'      => array(0, 'Max Retries must be a whole number, zero or greater.'),
		'extensionlength' => array(1, 'Max Dest. Length must be a whole number greater than zero.'),
	);
	$errors = array();
	foreach ($rules as $field => $rule) {
		$value = isset($post[$field]) ? trim((string)$post[$field]) : '';
		if (!ctype_digit($value) || (int)$value < $rule[0]) {
			$errors[] = __($rule[1]);
		}
	}
	return $errors;
}

function hotelwakeup_getconfig() {
// esta función obtiene los valores de la base de datos wakeup y los devuelve en un arreglo asociativo

	global $db;
	$sql = "SELECT * FROM hotelwakeup LIMIT 1";
	$results_2d = sql($sql,"getAll",DB_FETCHMODE_ASSOC);
	$results_1d = array();
	foreach ($results_2d[0] as $key => $value) {
		$results_1d[$key] = $value;
	}
	return $results_1d;

}

function hotelwakeup_gencallfile($foo) {
// Esta función generará el archivo de llamada de despertador a partir del arreglo dado

/**** formato del arreglo ******
array(
	time  => valor de marca de tiempo,
	ext => número de teléfono,
	maxretries => valor entero en segundos,
	retrytime => valor entero en segundos,
	waittime => valor entero en segundos,
	callerid => en formato 'nombre <número>',
	application => valor,
	data => valor,
	tempdir => ruta al directorio temporal incluyendo la barra final
	outdir => ruta al directorio saliente incluyendo la barra final
	filename => nombre de archivo a usar para el archivo de llamada
)
**** formato del arreglo ******/

    if (!isset($foo['tempdir'])) {
		$foo['tempdir'] = "/var/spool/asterisk/tmp/";
	}
    if (!isset($foo['outdir'])) {
		$foo['outdir'] = "/var/spool/asterisk/outgoing/";
	}
    if (!isset($foo['filename'])) {
		$foo['filename'] = "wuc.".$foo['time'].".ext.".$foo['ext'].".call";
	}

	$tempfile = $foo['tempdir'].$foo['filename'];
	$outfile = $foo['outdir'].$foo['filename'];

	// Eliminar cualquier archivo .call antiguo con el mismo nombre que el que se está creando.
	if( file_exists( "$outfile" ) ) {
		unlink($outfile);
    }

    if($foo['originalfile']!='') {
        if(file_exists($foo['originalfile'])) {
            unlink($foo['originalfile']);
        }
    }

	// Crear un archivo .call, escribir y cerrar
	$wuc = fopen( $tempfile, 'w');
	fputs( $wuc, "channel: Local/".$foo['ext']."@from-internal\n" );
	fputs( $wuc, "maxretries: ".$foo['maxretries']."\n");
	fputs( $wuc, "retrytime: ".$foo['retrytime']."\n");
	fputs( $wuc, "waittime: ".$foo['waittime']."\n");
	fputs( $wuc, "callerid: ".$foo['callerid']."\n");
	fputs( $wuc, "application: ".$foo['application']."\n");
	fputs( $wuc, "data: ".$foo['data']."\n");
	fclose( $wuc );

	// establecer la hora del archivo temporal y moverlo a outgoing
	touch( $tempfile, $foo['time'], $foo['time'] );
    rename( $tempfile, $outfile );

    return $foo['time']."-".$foo['ext'];
}

// comparar los números de versión del module.xml local y el module.xml remoto 
// devuelve true si hay una nueva versión disponible
function hotelwakeup_vercheck() {
	$newver = false;
	if ( function_exists('hotelwakeup_xml2array')){
		$module_local = hotelwakeup_xml2array("modules/hotelwakeup/module.xml");
		$module_remote = hotelwakeup_xml2array("https://raw.github.com/POSSA/Hotel-Style-Wakeup-Calls/master/module.xml");
		if ( $module_remote['module']['version'] > $module_local['module']['version'])
			{
			$newver = true;
			}
		return ($newver);
		}
	}

//Analizar el archivo XML en un arreglo
function hotelwakeup_xml2array($url, $get_attributes = 1, $priority = 'tag')  {
	$contents = "";
	if (!function_exists('xml_parser_create'))
	{
		return array ();
	}
	$parser = xml_parser_create('');
	if(!($fp = @ fopen($url, 'rb')))
	{
		return array ();
	}
	while(!feof($fp))
	{
		$contents .= fread($fp, 8192);
	}
	fclose($fp);
	xml_parser_set_option($parser, XML_OPTION_TARGET_ENCODING, "UTF-8");
	xml_parser_set_option($parser, XML_OPTION_CASE_FOLDING, 0);
	xml_parser_set_option($parser, XML_OPTION_SKIP_WHITE, 1);
	xml_parse_into_struct($parser, trim($contents), $xml_values);
	if(!$xml_values)
	{
		return; //Mmm...
	}
	$xml_array = array ();
	$parents = array ();
	$opened_tags = array ();
	$arr = array ();
	$current = & $xml_array;
	$repeated_tag_index = array ();
	foreach ($xml_values as $data)
	{
		unset ($attributes, $value);
		extract($data);
		$result = array ();
		$attributes_data = array ();
		if (isset ($value))
		{
			if($priority == 'tag')
			{
				$result = $value;
			}
			else
			{
				$result['value'] = $value;
			}
		}
		if(isset($attributes) and $get_attributes)
		{
			foreach($attributes as $attr => $val)
			{
				if($priority == 'tag')
				{
					$attributes_data[$attr] = $val;
				}
				else
				{
					$result['attr'][$attr] = $val; //Establecer todos los atributos en un arreglo llamado 'attr'
				}
			}
		}
		if ($type == "open")
		{
			$parent[$level -1] = & $current;
			if(!is_array($current) or (!in_array($tag, array_keys($current))))
			{
				$current[$tag] = $result;
				if($attributes_data)
				{
					$current[$tag . '_attr'] = $attributes_data;
				}
				$repeated_tag_index[$tag . '_' . $level] = 1;
				$current = & $current[$tag];
			}
			else
			{
				if (isset ($current[$tag][0]))
				{
					$current[$tag][$repeated_tag_index[$tag . '_' . $level]] = $result;
					$repeated_tag_index[$tag . '_' . $level]++;
				}
				else
				{
					$current[$tag] = array($current[$tag],$result);
					$repeated_tag_index[$tag . '_' . $level] = 2;
					if(isset($current[$tag . '_attr']))
					{
						$current[$tag]['0_attr'] = $current[$tag . '_attr'];
						unset ($current[$tag . '_attr']);
					}
				}
				$last_item_index = $repeated_tag_index[$tag . '_' . $level] - 1;
				$current = & $current[$tag][$last_item_index];
			}
		}
		else if($type == "complete")
		{
			if(!isset ($current[$tag]))
			{
				$current[$tag] = $result;
				$repeated_tag_index[$tag . '_' . $level] = 1;
				if($priority == 'tag' and $attributes_data)
				{
					$current[$tag . '_attr'] = $attributes_data;
				}
			}
			else
			{
				if (isset ($current[$tag][0]) and is_array($current[$tag]))
				{
					$current[$tag][$repeated_tag_index[$tag . '_' . $level]] = $result;
					if ($priority == 'tag' and $get_attributes and $attributes_data)
					{
						$current[$tag][$repeated_tag_index[$tag . '_' . $level] . '_attr'] = $attributes_data;
					}
					$repeated_tag_index[$tag . '_' . $level]++;
				}
				else
				{
					$current[$tag] = array($current[$tag],$result);
					$repeated_tag_index[$tag . '_' . $level] = 1;
					if ($priority == 'tag' and $get_attributes)
					{
						if (isset ($current[$tag . '_attr']))
						{
							$current[$tag]['0_attr'] = $current[$tag . '_attr'];
							unset ($current[$tag . '_attr']);
						}
						if ($attributes_data)
						{
							$current[$tag][$repeated_tag_index[$tag . '_' . $level] . '_attr'] = $attributes_data;
						}
					}
					$repeated_tag_index[$tag . '_' . $level]++; //los índices 0 y 1 ya están ocupados
				}
			}
		}
		else if($type == 'close')
		{
			$current = & $parent[$level -1];
		}
	}
	return ($xml_array);
}

function wuc_match_pattern_all($array, $number){

	// Si no se obtuvo un arreglo, probablemente es una lista. Convertirla en arreglo.
	if(!is_array($array)){
		$array =  explode("\n",trim($array));		
	}

	$match = false;
	$pattern = false;
	
	// Buscar una coincidencia
	foreach($array as $pattern){
		// Quitar cualquier guion bajo inicial
		$pattern = (substr($pattern,0,1) == "_")?trim(substr($pattern,1)):trim($pattern);
		if($match = wuc_match_pattern($pattern,$number)){
			break;
		}elseif($pattern == $number){
			$match = $number;
			break;
		}
	}

	// Devolver un arreglo con nuestros resultados
	return array(
		'pattern' => $pattern,
		'number' => $match,
		'status' => (isset($array[0]) && (strlen($array[0])>0))
	);
}

/**
	Analiza patrones de marcado de Asterisk y produce un número resultante si la coincidencia es exitosa, o false si no hay coincidencia.
*/

function wuc_match_pattern($pattern, $number)
{
	global $debug;
	$pattern = trim($pattern);
	$p_array = str_split($pattern);
	$tmp = "";
	$expression = "";
	$new_number = false;
	$remove = NULL;
	$insert = "";
	$error = false;
	$wildcard = false;
	$match = $pattern?true:false;
	$regx_num = "/^\[[0-9]+(\-*[0-9])[0-9]*\]/i";
	$regx_alp = "/^\[[a-z]+(\-*[a-z])[a-z]*\]/i";

	// Intentar construir una expresión regular a partir del patrón de marcado
	$i = 0;
	while (($i < strlen($pattern)) && (!$error) && ($pattern))
	{
		switch(strtolower($p_array[$i]))
		{
			case 'x':
				// Coincide con cualquier número entre 0 y 9
				$expression .= $tmp."[0-9]";
				$tmp = "";
				break;
			case 'z':
				// Coincide con cualquier número entre 1 y 9
				$expression .= $tmp."[1-9]";
				$tmp = "";
				break;
			case 'n':
				// Coincide con cualquier número entre 2 y 9
				$expression .= $tmp."[2-9]";
				$tmp = "";
				break;
			case '[':
				// Averiguar si lo que está entre corchetes es una expresión válida.
				// Si es así, agregarla a la expresión regular.
				if(preg_match($regx_num,substr($pattern,$i),$matches)
					||preg_match($regx_alp,substr(strtolower($pattern),$i),$matches))
				{
					$expression .= $tmp."".$matches[0];
					$i = $i + (strlen($matches[0])-1);
					$tmp = "";
				}
				else
				{
					$error = "Invalid character class";
				}
				break;
			case '.':
				// Coincide con una o más ocurrencias de cualquier número
				if(!$wildcard){
					$wildcard = true;
					$expression .= $tmp."[0-9]+";
					$tmp = "";
				}else{
					$error = "Cannot have more than one wildcard";
				}
				break;
			case '!':
				// Coincide con cero o más ocurrencias de cualquier número
				if(!$wildcard){
					$wildcard = true;
					$expression .= $tmp."[0-9]*";
					$tmp = "";
				}else{
					$error = "Cannot have more than one wildcard";
				}
				break;

			case '+':
				// Anteponer los números previos al '+' a la coincidencia final
                                // Guardar los números que se anteponen para usarlos después
				if(!$wildcard){
					if($insert){
						$error = "Cannot have more than one '+'";
					}elseif($expression){
						$error = "Cannot use '+' after X,Z,N or []'s";
					}else{
						$insert = $tmp;
						$tmp = "";
					}
				}else{
					$error = "Cannot have '+' after wildcard";
				}
				break;
			case '|':
				// Los números/expresión antes del '|' se eliminarán
				if(!$wildcard){
					if($remove){
						$error = "Cannot have more than one '|'";
					}else{
						// Mover cualquier expresión existente a la expresión de "eliminación"
						$remove = $tmp."".$expression;
						$tmp = "";
						$expression = "";
					}
				}else{
					$error = "Cannot have '|' after wildcard";
				}
				break;
			default:
				// Si no es ninguno de los anteriores, ¿es un número entre 0 y 9?
				// Si es así, guardarlo en un búfer temporal. Según lo que venga después
				// se puede usar en una expresión, un prefijo o una expresión de eliminación
				if(preg_match("/[0-9]/i",strtoupper($p_array[$i]))){
					$tmp .= strtoupper($p_array[$i]);
				}else{
					$error = "Invalid character '".$p_array[$i]."' in pattern";
				}
		}
		$i++;
	}
	$expression .= $tmp;
	$tmp = "";
	if($error){
		// Si hubo algún error, reportarlo
		$match = false;
		if($debug){print $error." - position $i<br>\n";}
	}else{
		// De lo contrario, probar las expresiones regulares construidas
		if(isset($remove)){
			// Si había una expresión de eliminación, ver si funciona
			if(preg_match("/^".$remove."/i",$number,$matches)){
				$number = substr($number,strlen($matches[0]));
			}else{
				$match = false;
			}
		}
		// Verificar la expresión para el resto del número
		if(preg_match("/^".$expression."$/i",$number,$matches)){
			$new_number = $matches[0];
		}else{
			$match = false;
		}
		// Si se definió un prefijo, agregarlo.
		$new_number = $insert . "" . $new_number;
		
	}
	if(!$match){
		// Si la coincidencia falló, devolver false
		$new_number = false;
	}
	return $new_number;

}
