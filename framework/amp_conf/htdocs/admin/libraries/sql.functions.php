<?php
/* consulta la base de datos usando PEAR.
*  $type puede ser query, getAll, getRow, getCol, getOne, etc.
*  $fetchmode puede ser DB_FETCHMODE_ORDERED, DB_FETCHMODE_ASSOC, DB_FETCHMODE_OBJECT
*  devuelve un array, a menos que se use getOne
*/
function sql($sql,$type="query",$fetchmode=null) {
	global $db;
	$results = $db->$type($sql,$fetchmode);
	
	/* FUTURO:
	switch($type) {
		case "query":
			$results = $db->$type($sql);
			break;
		case "getAssoc":
			$results = $db->$type($sql,false,array(),$fetchmode);
			break;
		default:
			$results = $db->$type($sql,array(),$fetchmode);
			break;
	}
	*/
	if(DB::IsError($results)) {
		die_issabelpbx($results->getDebugInfo() . "SQL - <br /> $sql" );
	}
	return $results;
}

/**  Da formato a la entrada para que pueda usarse de forma segura como
 * literal en una consulta. Los literales son valores como cadenas o números que se usan en
 * lugares como las cláusulas WHERE, SET y VALUES de las sentencias
 * SQL. El formato devuelto depende del tipo de dato PHP de la entrada y del tipo
 * de base de datos usado. Esto simplemente llama a la función DB::smartQuote() de PEAR
 * @param mixed El valor que irá a la base de datos
 * @return string Un valor que se puede insertar de forma segura en una consulta SQL
 */
function q(&$value) {
	global $db;
	return $db->quoteSmart($value);
}

// formato de texto sql -- no vi que ya hubiera uno disponible
function sql_formattext($txt) {
	global $db;
	if (isset($txt)) {
		$fmt = $db->escapeSimple($txt);
		$fmt = "'" . $fmt . "'";
	} else {
		$fmt = 'null';
	}

	return $fmt;
}


function execSQL( $file ) {
	global $db;
	$data = null;
	
	// ejecutar script sql
	$fd = fopen( $file ,"r" );
	
	while (!feof($fd)) { 
		$data .= fread($fd, 1024); 
	}
	fclose($fd);
	
	preg_match_all("/((SELECT|INSERT|UPDATE|DELETE|CREATE|DROP).*);\s*\n/Us", $data, $matches);
	foreach ($matches[1] as $sql) {
		$result = $db->query($sql);
		if(DB::IsError($result)) { return false; }
	}
  return true;
}

/**
 * probar si un objeto pear::db es un error
 * 
 * ====================================
 * ESTA FUNCIÓN ES EXPERIMENTAL
 * ====================================
 *
 * @pram object - los resultados de una consulta
 * @pram mixed función o un array($object, 'method') a llamar en caso de error
 * @pram int - nivel de depuración deseado
 * @pram array un array de variables a pasar a la función de acción
 *
 * @returns true si el objeto es un error y false si la consulta tuvo éxito
 *
 * @example $q = $db->getOne('select foo from bar'); db_e($q);
 * @example $q = $db->getOne('select foo from bar'); 
 * if (db_e($q, '')) {
 *	//hacer el manejo de errores aquí
 * }
 */
function db_e($obj, $action = 'die_issabelpbx', $debug_level = 4, $args = '') {
	global $db;
	if ($db->isError($obj)) {
		if ($action) {
			switch ($debug_level) {
				case 0:
					$db_dbug = $args;
					break;
				case 1:
					$db_dbug = $obj->getMessage();
					break;
				case 2:
					$db_dbug = $obj->getCode();
					break;
				case 3:
					$db_dbug = $obj->getUserInfo();
					break;
				case 4:
					$db_dbug = $obj->getDebugInfo();
					break;
			}
			
			// $action es un callable: un nombre de función o array($object, 'method')
			if (is_array($args)) {
				$args['error'] = $db_dbug;
				// PHP 8 trata las claves de cadena como argumentos con nombre; pasar de forma posicional
				call_user_func_array($action, array_values($args));
			} else {
				call_user_func($action, $db_dbug);
			}
		}
		return true;
	} else {
		return false;
	}
}
?>