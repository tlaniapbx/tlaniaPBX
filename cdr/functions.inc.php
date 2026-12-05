<?php
/*
 * Tlania PBX
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Modified by Tlania: product name changed to Tlania; comments translated to Spanish; security and SQL fixes; bug fixes.
 * Modifications Copyright (c) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: Portions Copyright (C) 2011 Igor Okunev
 * SPDX-FileCopyrightText: Portions Copyright (C) 2011 Mikael Carlsson
 * SPDX-FileCopyrightText: Copyright 2013 Schmooze Com Inc.
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
if (!defined('TLANIAPBX_IS_AUTH')) { die('No direct script access allowed'); }
//	License for all code of this IssabelPBX module can be found in the license file inside the module directory
//  Portions Copyright (C) 2011 Igor Okunev
//  Portions Copyright (C) 2011 Mikael Carlsson
//	Copyright 2013 Schmooze Com Inc.
//
class cdr_conf {
	var $_cel_general = array();

	// devuelve un arreglo con los nombres de archivo a escribir
	function get_filename() {
		global $chan_dahdi;
		
		$files = array(
			'cel_general_additional.conf',
		);

		return $files;
	}

	function generateConf($file) {
		global $version;
		global $amp_conf;

		switch ($file) {
			case 'cel_general_additional.conf':
				return $this->generate_cel_general_additional($version);
				break;
		}
	}

	function generate_cel_general_additional($ast_version) {
		$output = '';

		if (!empty($this->_cel_general)) {
			foreach ($this->_cel_general as $values) {
				$output .= $values['key']."=".$values['value']."\n";
			}
		}
		return $output;
	}

	function addCelGeneral($key, $value) {
		$this->_cel_general[] = array('key' => $key, 'value' => $value);
	}
}

function cdr_get_config($engine) {
  global $core_conf, $cdr_conf, $amp_conf;
  switch($engine) {
    case "asterisk":
	    if (isset($cdr_conf) && is_a($cdr_conf, "cdr_conf")) {
				$cdr_conf->addCelGeneral('enable', 'yes');
				$cdr_conf->addCelGeneral('apps', 'all');
				$cdr_conf->addCelGeneral('events', 'all');
				$cdr_conf->addCelGeneral('dateformat', '%F %T');
			}
			/*
			 */
        if (isset($core_conf) && is_a($core_conf, "core_conf")) {
            /*  Esto se agrega en core: el módulo de reportes no debe ser condición para que los registros de cdr se guarden por odbc
				$section = 'asteriskcdrdb';
				$core_conf->addResOdbc($section, array('enabled' => 'yes'));
				$core_conf->addResOdbc($section, array('dsn' => 'MySQL-asteriskcdrdb'));
				$core_conf->addResOdbc($section, array('pooling' => 'no'));
				$core_conf->addResOdbc($section, array('limit' => '1'));
				$core_conf->addResOdbc($section, array('pre-connect' => 'yes'));
				$core_conf->addResOdbc($section, array('username' => $amp_conf['AMPDBUSER']));
                $core_conf->addResOdbc($section, array('password' => $amp_conf['AMPDBPASS']));
             */
			}
    break;
  }
}


// NOTE: Esta función probablemente debería estar en una biblioteca de TlaniaPBX
// la función empty() de php trata 0 como vacío, por eso se necesita la función de abajo
// para poder buscar cualquier número que empiece con 0
function is_blank($value) {
	return empty($value) && !is_numeric($value);
}


/*
 * Filtro por patrón de Asterisk del reporte CDR.
 *
 * Convierte el patrón estilo Asterisk escrito en un campo de búsqueda del CDR (el valor
 * empieza con "_", se pueden separar varios patrones con comas) en expresiones
 * regulares ancladas para RLIKE de MariaDB (PCRE desde MariaDB 10.0.5). Solo
 * este conversor decide que una búsqueda usa RLIKE: las expresiones regulares que devuelve se
 * construyen con un conjunto fijo de construcciones, por lo que un cliente no puede enviar una
 * expresión regular costosa propia.
 *   X [0-9]   Z [1-9]   N [2-9]   clase [1237-9]   . uno o más caracteres
 *   !  buscar cualquier coincidencia excepto estos patrones (NOT RLIKE)
 * Cualquier otro carácter se compara literalmente (escapado), los comodines "."
 * consecutivos se colapsan en un solo ".+", y se limitan la longitud de cada patrón, su
 * número de comodines "." y el número de patrones.
 *
 * Devuelve null cuando $value no es un patrón de Asterisk (no empieza con
 * un solo "_"), array('terms' => arreglo de expresiones regulares, 'neg' => bool) para un
 * patrón válido (sin terms cuando está en blanco), o una cadena con el mensaje a
 * mostrar cuando se rechaza el patrón.
 */
defined('CDR_PATTERN_MAX_LENGTH') || define('CDR_PATTERN_MAX_LENGTH', 40);    // caracteres por patrón
defined('CDR_PATTERN_MAX_WILDCARDS') || define('CDR_PATTERN_MAX_WILDCARDS', 2);  // comodines "." (.+) por patrón
defined('CDR_PATTERN_MAX_TERMS') || define('CDR_PATTERN_MAX_TERMS', 10);     // patrones separados por comas por campo

function cdr_asterisk_pattern_to_regexp($value) {
	$value = (string) $value;
	if (substr($value, 0, 1) !== '_' || substr($value, 0, 2) === '__') {
		return null;
	}
	$parts = preg_split('/\s*,\s*/', trim(substr($value, 1)), -1, PREG_SPLIT_NO_EMPTY);
	if (count($parts) > CDR_PATTERN_MAX_TERMS) {
		return sprintf(__('Too many Asterisk patterns in one search field (at most %d).'), CDR_PATTERN_MAX_TERMS);
	}
	$neg = false;
	$terms = array();
	foreach ($parts as $n => $part) {
		if ($n > 0 && substr($part, 0, 1) === '_') {
			$part = substr($part, 1);
		}
		if (strlen($part) > CDR_PATTERN_MAX_LENGTH) {
			return sprintf(__('The Asterisk pattern "%s" is too long (at most %d characters).'), $part, CDR_PATTERN_MAX_LENGTH);
		}
		$regexp = '';
		$wildcards = 0;
		$after_dot = false;
		$len = strlen($part);
		for ($i = 0; $i < $len; $i++) {
			$chr = $part[$i];
			if ($chr === '!') {
				$neg = true;
				continue;
			}
			if ($chr === '.') {
				if (!$after_dot) {
					$regexp .= '.+';
					$wildcards++;
				}
				$after_dot = true;
				continue;
			}
			$after_dot = false;
			if ($chr === 'X') {
				$regexp .= '[0-9]';
			} elseif ($chr === 'Z') {
				$regexp .= '[1-9]';
			} elseif ($chr === 'N') {
				$regexp .= '[2-9]';
			} elseif ($chr === '[') {
				$close = strpos($part, ']', $i + 1);
				$class = ($close === false) ? '' : substr($part, $i + 1, $close - $i - 1);
				if (!cdr_pattern_class_is_valid($class)) {
					return sprintf(__('The Asterisk pattern "%s" has an invalid [...] character list (use digits, letters, * # + and ranges such as 7-9).'), $part);
				}
				$regexp .= '[' . $class . ']';
				$i = $close;
			} else {
				$regexp .= preg_quote($chr, '/');
			}
		}
		if ($wildcards > CDR_PATTERN_MAX_WILDCARDS) {
			return sprintf(__('The Asterisk pattern "%s" has too many "." wildcards (at most %d).'), $part, CDR_PATTERN_MAX_WILDCARDS);
		}
		if ($regexp !== '') {
			$terms[] = '^' . $regexp . '$';
		}
	}
	return array('terms' => $terms, 'neg' => $neg);
}

// lista [...] de un patrón de Asterisk: dígitos, letras, * # + y rangos
// ascendentes como 7-9 (nada que cambie el significado de una clase de expresión regular).
function cdr_pattern_class_is_valid($class) {
	if (!preg_match('/^(?:[0-9A-Za-z*#+](?:-[0-9A-Za-z*#+])?)+$/', $class)) {
		return false;
	}
	preg_match_all('/(.)-(.)/', $class, $ranges, PREG_SET_ORDER);
	foreach ($ranges as $range) {
		if (ord($range[1]) > ord($range[2])) {
			return false;
		}
	}
	return true;
}

function cdr_get_cel($uid, $cel_table = 'asteriskcdrdb.cel') {
	global $dbcdr;

	// componentes comunes de la consulta
	//
	$sql_base = "SELECT * FROM $cel_table WHERE "; 
	$sql_order = " ORDER BY eventtime, id";


	// obtener el primer conjunto de registros CEL
	//
	$sql_start = $sql_base . "uniqueid = ? OR linkedid = ?" . $sql_order;
	$pass = $dbcdr->getAll($sql_start, array((string) $uid, (string) $uid), DB_FETCHMODE_ASSOC);
	if(DB::IsError($pass)) {
		die_tlaniapbx($pass->getDebugInfo() . "SQL - <br /> " . htmlspecialchars($sql_start));
	}

	$last_criteria = array();
	$next =array();
	$done = false;

	// seguir consultando todos los registros según los campos uniqueid y linkedid asociados
	// al primer conjunto consultado hasta encontrarlos todos. Normalmente esto da como resultado
	// una o dos consultas más, hasta que la última es idéntica a la anterior, lo que indica que se han
	// encontrado todos los registros
	//
	while (!$done) {
		$next = array();
		foreach ($pass as $set) {
			$next[] = $set['uniqueid'];
			$next[] = $set['linkedid'];
		}
		$next = array_unique($next);
		sort($next);

		// si ahora el criterio es el mismo, hemos encontrado todo
		//
		if ($next == $last_criteria) {
			$done = true;
			continue;
		}
		unset($pass);

		$ids = $next ? array_values($next) : array('');
		$set = '(' . implode(',', array_fill(0, count($ids), '?')) . ')';
		$sql_next = $sql_base . "uniqueid IN $set OR linkedid IN $set" . $sql_order;
		$params = array_merge($ids, $ids);
		$last_criteria = $next;
		$next = array();
		$pass = $dbcdr->getAll($sql_next, $params, DB_FETCHMODE_ASSOC);
		if(DB::IsError($pass)) {
			die_tlaniapbx($pass->getDebugInfo() . "SQL - <br /> " . htmlspecialchars($sql_next));
		}
	}
	return $pass;
}

function cdr_download($data, $name) {
    $filesize = strlen($data);
    $mimetype = "application/octet-stream";
	
    // Asegurarse de que no quede nada más
    cdr_ob_clean_all();
    // Empezar a enviar los encabezados
    header("Pragma: public"); // requerido
    header("Expires: 0");
    header("Cache-Control: must-revalidate, post-check=0, pre-check=0");
    header("Cache-Control: private",false); // requerido por ciertos navegadores
    header("Content-Transfer-Encoding: binary");
    header("Content-Type: " . $mimetype);
    header("Content-Length: " . $filesize);
    header("Content-Disposition: attachment; filename=\"" . $name . "\";" );
    // Enviar los datos
    echo $data;
    die();
}

function cdr_export_csv($csvdata) {
	// Buscar más de 10,000 registros toma más de 30 segundos.
	// el tiempo de espera predeterminado de php es 30 segundos; se fija en 3000 segundos por ahora (lo cual es MUCHÍSIMO).
	// TODO: convertir este valor en una opción de Advanced Settings
	set_time_limit(3000);
	$fname		= "cdr__" .  (string) time() . $_SERVER["SERVER_NAME"] . ".csv";
	$csv_header ="calldate,clid,src,dst,dcontext,channel,dstchannel,lastapp,lastdata,duration,billsec,disposition,amaflags,accountcode,uniqueid,userfield\n";
	$data 		= $csv_header;
	
	foreach ($csvdata as $csv) {
		$csv_line[0] 	= $csv['calldate'];
		$csv_line[1] 	= $csv['clid'];
		$csv_line[2] 	= $csv['src'];
		$csv_line[3] 	= $csv['dst'];
		$csv_line[4] 	= $csv['dcontext'];
		$csv_line[5]	= $csv['channel'];
		$csv_line[6] 	= $csv['dstchannel'];
		$csv_line[7] 	= $csv['lastapp'];
		$csv_line[8]	= $csv['lastdata'];
		$csv_line[9]	= $csv['duration'];
		$csv_line[10]	= $csv['billsec'];
		$csv_line[11]	= $csv['disposition'];
		$csv_line[12]	= $csv['amaflags'];
		$csv_line[13]	= $csv['accountcode'];
		$csv_line[14]	= $csv['uniqueid'];
		$csv_line[15]	= $csv['userfield'];

		for ($i = 0; $i < count($csv_line); $i++) {
			/* Si la cadena contiene una coma, encerrarla entre comillas dobles. */
			if (strpos($csv_line[$i], ",") !== FALSE) {
				$csv_line[$i] = "\"" . $csv_line[$i] . "\"";
			}
			if ($i != count($csv_line) - 1) {
				$data .= $csv_line[$i] . ",";
			} else {
				$data .= $csv_line[$i];
			}
		}
		$data .= "\n";
		unset($csv_line);
	}
	cdr_download($data, $fname);
	return;
}

function cdr_ob_clean_all () {
    $ob_active = ob_get_length () !== false;
    while($ob_active) {
        ob_end_clean();
        $ob_active = ob_get_length () !== false;
    }
    return true;
}

?>
