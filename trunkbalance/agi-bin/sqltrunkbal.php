<?php	

/*
 * Tlania PBX
 * Open Source IP Telephony and Unified Communications
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Modifications Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * Modified for Tlania: first modification 2026-11-14, last modification 2026-11-21.
 *
 * SPDX-FileCopyrightText: Copyright Rob Thomas (2009)
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
/* $Id: sql.php 7805 2009-06-09 11:05:41Z xrobau $ */

// Capa de abstracción SQL para aplicaciones AGI
// Original Release by Rob Thomas (xrobau@gmail.com)
// Copyright Rob Thomas (2009)
//
//    This program is part of IssabelPBX
//
//    IssabelPBX is free software: you can redistribute it and/or modify
//    it under the terms of the GNU Affero General Public License as
//    published by the Free Software Foundation, either version 3 of the
//    License, or (at your option) any later version.
//
//    IssabelPBX is distributed in the hope that it will be useful,
//    but WITHOUT ANY WARRANTY; without even the implied warranty of
//    MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
//    GNU Affero General Public License for more details.
//
//    You should have received a copy of the GNU Affero General Public License
//    along with IssabelPBX.  If not, see <http://www.gnu.org/licenses/>.
//
//
//  -- Uso --
//  Simplemente incluya este archivo en cualquier script AGI que requiera acceso a la base de datos.
//  Determina automáticamente el tipo de base de datos usada (MySQL/sqlite)
//  y ofrece una capa de abstracción para acceder a la base de datos.
//
//  Nótese que esto NO usa PEAR. Es una decisión de diseño deliberada, ya que Pear/DB
//  de todos modos está obsoleto. No debería molestarle y, al no usarlo,
//  se gana velocidad. La velocidad es importante en un AGI.
//
//  Comandos:
//
//  $AGI = new AGI();
//  $db = new AGIDB($AGI);
//
//  $result = $db->escape($sql)
//	Escapa cualquier carácter que pudiera confundir a la base de datos y provocar problemas de inyección SQL.
//	Debe usarse con CUALQUIER entrada proporcionada por el navegador o por el usuario.
//	
//  $result = $db->sql($sql, $type)
//	Devuelve el resultado del comando SQL $sql. Esto morirá ruidosamente si 
//	se intenta algo que no es portable entre bases de datos (p. ej. ALTER TABLE 
//	o usar CREATE con 'auto_increment'): use los comandos alternativos de abajo, 
//	o diseñe su base de datos para que sea portable.
//	$type especifica el tipo de retorno - 
//		ASSOC para un arreglo asociativo 
//		NUM para un arreglo numérico. 
//		BOTH para ambos en el mismo resultado
//
//	Nótese que esto devuelve el resultado COMPLETO. Por ejemplo, tomado de routepermissions:
//
//	$res = $db->sql("SELECT allowed,faildest FROM routepermissions WHERE exten='$cidnum' and routename='$routename'", "BOTH");
//
//	si allowed y faildest devuelven 'NO' y 'ext-vm,300', el resultado se vería así:
//	$result = {
//			[0] =>  {  
//					[0] = 'NO',		// Solo con el tipo 'NUM'
//					[1] = 'ext-vm,300',
//					'allowed' => 'NO',	// Solo con el tipo 'ASSOC'
//					'faildest => 'ext-vm,300',
//				}
//		  }
//	
//	if ($res[0]['allowed'] == 'NO') {
//		$agi->goto($res[0]['faildest']);
//	}
//
//
//  $result = $db->rename_table($from, $to)
//	Renombra una tabla. El resultado no es nulo si ocurrió un error, y el errorstr
//	queda en $result.
//
//  $result = $db->add_col($tablename, $colname, $type)
//	Agrega una columna llamada $col_name del tipo $type a la tabla $tablename. El resultado no es
//	nulo si ocurrió un error, y el errorstr queda en $result.
//
//  $result = $db->drop_col($tablename, $colname)
//	Elimina una columna de la tabla $tablename. Realmente elimina la columna si se usa MySQL,
//	recrea la tabla si se usa SQLite.
//
//  $result = $db->alter_col($tablename, $colname, $type)
//	Cambia el tipo de una columna. Lo cambia directamente en MySQL, recrea la tabla
//	si se usa SQLite
//

if (!function_exists('tlaniapbx_amportal_setting')) {
	/* Lee un ajuste de amportal.conf como lo hace load_amportal_conf de
	 * tlaniapbx_engine (amportal_generate lo escribe, retrieve_conf lo reescribe en cada
	 * recarga): líneas KEY=value (se acepta un prefijo "export " y espacios
	 * alrededor de "="), gana la última; un valor dentro de un único
	 * par de comillas dobles o simples se toma literalmente; de lo contrario
	 * se descartan los espacios sin escapar al final y cada "\c" se lee como "c"
	 * (amportal_generate escribe "\\", "\ " y un "\"" o "\'" inicial).
	 * AMPDBPASS y AMPMGRPASS no son globales del dialplan: Asterisk las imprimiría
	 * en el log completo. Devuelve '' cuando falta el archivo o la clave,
	 * o el valor está vacío, y entonces lo informa una vez por clave y archivo en
	 * stderr (el log de Asterisk para un AGI), nombrando la clave y el archivo,
	 * nunca un valor. */
	function tlaniapbx_amportal_setting($key, $file = '/etc/amportal.conf') {
		static $reported = array();
		$lines = is_readable($file) ? file($file, FILE_IGNORE_NEW_LINES) : false;
		$value = '';
		foreach ($lines === false ? array() : $lines as $line) {
			$line = ltrim(rtrim($line, "\r"));
			if (!preg_match('/^(?:export[[:space:]]+)?([^=]*)=(.*)$/s', $line, $m) || rtrim($m[1]) !== $key) {
				continue;
			}
			$value = ltrim($m[2]);
			$q = substr($value, 0, 1);
			if (strlen($value) >= 2 && ($q === '"' || $q === "'") && substr($value, -1) === $q) {
				$value = substr($value, 1, -1);
			} else {
				preg_match('/^(.*[^[:space:]])?([[:space:]]*)$/s', $value, $t);
				$value = isset($t[1]) ? $t[1] : '';
				if (isset($t[2]) && $t[2] !== '' && substr($value, -1) === '\\') {
					$value .= $t[2][0];
				}
				$value = preg_replace('/\\\\(.?)/s', '$1', $value);
			}
		}
		if ($value === '' && !isset($reported[$file."\0".$key])) {
			$reported[$file."\0".$key] = true;
			$why = $lines === false ? "$file is not readable" : "$key is empty or not set in $file";
			$stderr = defined('STDERR') ? STDERR : @fopen('php://stderr', 'w');
			if ($stderr) {
				@fwrite($stderr, "tlaniapbx_amportal_setting: $key not loaded: $why\n");
			}
		}
		return $value;
	}
}

class AGIDB {
  // Variables de base de datos de [globals]. Se explican por sí solas.
  private $dbhost;
  private $dbuser;
  private $dbpass;
  private $dbfile;
  public $dbname;

  private $agi; // Una copia de la clase AGI que ya está en ejecución
  private $db;  // 'mysql' (mysqli) o 'sqlite' (clase SQLite3). Se establece en sql_database_connect para
		// saber qué comandos usar. 

  // Elementos públicos que podría necesitar acceder

  public $errstr; 	// Contenedor de la cadena de error
  public $numrows; 	// Número de filas devueltas por la consulta

  // Por si alguien REALMENTE quiere saltarse todas las verificaciones de coherencia de aquí, estas
  // dos variables son públicas, así que puede usarlas si REALMENTE debe hacerlo.
  public $dbtype;
  public $dbhandle; 

  function __construct($AGI=null) { 
	// Esto se llama cuando se ejecuta 'new AGIDB(..)'.

	if (!class_exists('AGI')) {
		// Ejecución desde la línea de comandos.. Fijar todo, no
		// usar AGI
		$this->dbtype = 'sqlite3';
		$this->dbfile = '/var/lib/asterisk/tlaniapbx.db';
		$this->dbhost = 'localhost';
		$this->dbuser = 'asterisk';
		$this->dbpass = 'asterisk';
		$this->dbname = 'asterisk';
		$this->agi = null;
	} else {
		$this->agi = $AGI; // Obtener una copia de la clase AGI.
		// Cargar las variables que se necesitarán después.
		$this->dbtype = $this->get_var("AMPDBENGINE");
		$this->dbhost = $this->get_var("AMPDBHOST");
		$this->dbuser = $this->get_var("AMPDBUSER");
		$this->dbpass = tlaniapbx_amportal_setting("AMPDBPASS");
		$this->dbfile = $this->get_var("AMPDBFILE");
		$this->dbname = $this->get_var("AMPDBNAME");
	}
	// No conectarse a la base de datos al iniciar, ya que se quiere que el AGI
	// esté en marcha lo más rápido posible. Conectarse en la primera
	// consulta SQL.
	$this->dbhandle = null;
  }

  function sql_database_connect() {
	// Conectarse a 'la base de datos', sea cual sea. Devolver un handle para usar.

  	// Determinar el tipo de BD
	// "mysqli" es el único motor desde PEAR DB 1.12 (antes "mysql"): los dos usan esta conexión
	if ($this->dbtype == 'mysql' || $this->dbtype == 'mysqli') {
		// mysqli lanza excepciones por omisión desde PHP 8.1; se conserva el flujo heredado de códigos de retorno
		mysqli_report(MYSQLI_REPORT_OFF);
		$dbhandle = @mysqli_connect($this->dbhost, $this->dbuser, $this->dbpass);
		if (!$dbhandle) {
			$this->errstr = 'SEVERE: AGI could not connect to MySQL Database. '.mysqli_connect_error();
			$this->debug($this->errstr, 1);
			return null;
		}
		$this->debug("Connected to MySQL database OK.", 4);
		$selected = mysqli_select_db($dbhandle, $this->dbname);
		if (!$selected) {
			$this->errstr = 'SEVERE: AGI could not select MySQL Database "'.$this->dbname.'" - '.mysqli_error($dbhandle);
			$this->debug($this->errstr, 1);
			return null;
		}
		$this->debug("Selected database OK.", 4);
		$this->errstr = null;
		$this->db = "mysql";
		return $dbhandle;
	} elseif ($this->dbtype == 'sqlite3') {
		// La base de datos es SQLite. Es preferible usar la clase sqlite3 integrada de PHP5, por lo que
		// se verifica primero si existe. Requiere PHP 5.3.0
		if (class_exists('SQLite3')) {
			$dbhandle = new SQLite3($this->dbfile, SQLITE3_OPEN_READWRITE);
			if (!$dbhandle) {
				$this->errstr = 'SEVERE: AGI could not connect to (native) SQLite Database "'.
					$this->dbfile.'"';
				$this->debug($this->errstr, 1);
				return null;
			}
			$this->debug("Connected to SQLite database OK (native sqlite).", 4);
			$this->errstr = null;
			$this->db = "sqlite";
			return $dbhandle;
		}
		$this->errstr = 'SEVERE: the SQLite3 PHP class is not available';
		$this->debug($this->errstr, 1);
		return null;
	} else {
		$this->errstr = 'SEVERE: Unknown database type: "'.$this->dbtype.'"';
		$this->debug($this->errstr, 1);
		return null;
	}
  }

  function sql($command, $type = "BLANK", $override=false) {

	$this->debug("Running SQL Command $command", 4);
	// Asegurar que estamos conectados a la base de datos.
	if ($this->dbhandle == null) {
		if (!$this->dbhandle = $this->sql_database_connect()) {
			$this->debug('SEVERE: Unable to connect to database.', 1);
			return false;
		}
	}

	// Verificar cosas no portables. 
	if ($override != true) {
		$result = $this->sql_check($command);
		// sql_check devuelve un comando SQL saneado, o false si hay error.
		if ($result == false) {
			return false;
		}
	} else {
		$result = $command;
	}

	// Verificar el TYPE
	switch ($type) {
		case "BLANK":
			$this->debug("WARNING: Please provide the type of the query for SQL command '$result'. Defaulting to BOTH", 2);
			$type = "BOTH";
			break;
		case "ASSOC":
		case "NUM":
		case "BOTH":
		case "NONE":
			break;
		default:
			$this->errstr = "SEVERE: Uknown Query type '$type' for query '$result'";
			$this->debug($this->errstr, 1);
			return false;
	}

	// Ejecutar realmente el SQL

	$sqlresult = null;

	switch ($this->db) {
		case "mysql":
			$res = mysqli_query($this->dbhandle, $result);
			if (!$res) {
				$this->errstr = "MySQL Error: ".mysqli_error($this->dbhandle)." with query $result";
				$this->debug($this->errstr, 1);
				return false;
			}
			// Sentencias sin conjunto de resultados (INSERT, UPDATE, ...)
			if ($res === true) {
				$this->numrows = 0;
				return true;
			}
			// Recorrer el conjunto de resultados devuelto, cargándolo en el arreglo a devolver
			// al llamador.
			$this->numrows = mysqli_num_rows($res);
			// Devolver el tipo correcto.
			if ($type == "NONE") {
				mysqli_free_result($res);
				return true;
			}
			if ($type == "NUM") {
				$mode = MYSQLI_NUM;
			} elseif ($type == "ASSOC") {
				$mode = MYSQLI_ASSOC;
			} else {
				$mode = MYSQLI_BOTH;
			}
			// Como el antiguo bucle mysql_*, el resultado termina con una entrada false
			// (los llamadores cuentan las filas como count($result) - 1).
			for ($i = 0; $i <= $this->numrows; $i++) {
				$row = mysqli_fetch_array($res, $mode);
				$sqlresult[$i] = ($row === null) ? false : $row;
			}
			mysqli_free_result($res);
			return $sqlresult;
		case "sqlite":
			$res = $this->dbhandle->query($result);
			if (!$res) {
				$this->errstr = "SQLite3 Error: '".$this->dbhandle->lastErrorMsg()."' with query '$result'";
				$this->debug($this->errstr, 1);
				return false;
			}
			// Recorrer el conjunto de resultados devuelto, cargándolo en el arreglo a devolver
			// al llamador.
			// Devolver el tipo correcto.
			if ($type == "NONE") {
				return true;
			}
			$i = 0;
			if ($type == "NUM") {
				while ($sqlresult[$i++] = $res->fetchArray(SQLITE3_NUM));
			} elseif ($type == "ASSOC") {
				while ($sqlresult[$i++] = $res->fetchArray(SQLITE3_ASSOC));
			} else {
				while ($sqlresult[$i++] = $res->fetchArray(SQLITE3_BOTH));
			}
			$res->finalize();
			$this->numrows = $i;
			return $sqlresult;
		default:
			$this->debug("SEVERE: Database type '".$this->db."' NOT SUPPORTED (sql)", 0);
			return false;
	}
  }

  function rename_table($from, $to) {
	switch ($this->db) {
		case "mysql":
		case "sqlite":
		case "sqlite3":
			$this->sql("DROP TABLE `$to`", "NONE", true);
			$sql = "ALTER TABLE `$from` RENAME TO `$to`";
			if(!$res = $this->sql($sql, "NONE", true)) {
				print "Error in sql `$sql` - ".$this->errstr."\n";
				return false;
			} else {
				return true;
			}
		default:
			$this->debug("SEVERE: Database type '".$this->db."' NOT SUPPORTED (rename_table)", 0);
			return false;
	}
  }

  function add_col($tablename, $colname, $type) {
	switch ($this->db) {
		case "mysql":
		case "sqlite":
		case "sqlite3":
			return $this->sql("ALTER TABLE `$tablename` ADD COLUMN `$colname`", "NONE", true);
		default:
			$this->debug("SEVERE: Database type '".$this->db."' NOT SUPPORTED (add_col)", 0);
			return false;
	}
  }

  function drop_col($tablename, $colname) {

	// Asegurar que estamos conectados a la base de datos.
	if ($this->dbhandle == null) {
		if (!$this->dbhandle = $this->sql_database_connect()) {
			$this->debug('SEVERE: Unable to connect to database.', 1);
			return false;
		}
	}

	switch ($this->db) {
		case "mysql":
			return $this->sql("ALTER TABLE `$tablename` DROP COLUMN `$colname`");
		case "sqlite":
		case "sqlite3":
		// Como SQLite no soporta mucho de 'alter table', hay que hacer algunos malabares.
		// Hay que renombrar la tabla, crear una nueva sin la columna que se quiere eliminar,
		// copiar todo de la tabla anterior y luego eliminar la tabla anterior.
		// Usamos la tabla mágica 'sqlite_master' para obtener la información de la tabla.
		// Nótese que NO podemos usar $this->sql (es decir, sqlite3_exec) porque da segfault al usar la
		// tabla sqlite_master. No sé lo suficiente de sqlite para poder corregirlo. Esto 
		// funciona.

			// Usamos la clase SQLite3, que funciona normalmente.
			$res = $this->sql("select `tbl_name`,`sql` from `sqlite_master` where `tbl_name`='$tablename'"
				, "ASSOC", true);
			$sqlarr = $res[0];

			$sqlCreate = $sqlarr['sql'];
			// Esto elimina cualquier línea que empiece con cualquier cantidad de espacios
			// (^\s+), luego tenga un acento grave (`), el nombre ($colname), otro acento
			// grave (`) y cualquier otra cosa (.+) hasta el final de la línea ($) incluido el
			// carácter de nueva línea (\n), y debe soportar multilínea (m)
			$sqlStripped = preg_replace("/^\s+`$colname`.+$\n/m", "", $sqlCreate);
			if ($sqlStripped == $sqlCreate) {
				// Nada que quitar.
				$this->debug("Column $colname doesn't exist in table $tablename", 4);
				return true;
			}

			// Renombrar la tabla
			$this->rename_table($tablename, "{$tablename}_temp");

			// Crear la nueva tabla sin $colname
			if (!$this->sql($sqlStripped, "NONE", true)) {
				$this->debug("SQL Command Failed: $sqlStripped\n".$this->errstr."\n");
			}

			// Separar el comando CREATE en nombres de columna y tipos
			preg_match_all('/\n\s+(`.+`)\s(.+)/', $sqlStripped, $arrNewTableInfo);

			// Volver a unir los nombres de tabla para poder usarlos en la consulta
			// abajo.
			$strAllCols = implode(",", $arrNewTableInfo[1]);

			// Copiar todo de la tabla anterior a la nueva
			$sql = "INSERT INTO `$tablename` SELECT $strAllCols FROM {$tablename}_temp";
			if (!$this->sql($sql, "NONE", true)) {
				$this->debug("SQL Command Failed: $sqlStripped\n".$this->errstr."\n");
			}

			// Eliminar la tabla anterior
			$sql = "DROP TABLE {$tablename}_temp";
			if (!$this->sql($sql, "NONE", true)) {
				$this->debug("SQL Command Failed: $sql\n".$this->errstr."\n");
			}
			break;
		default:
			$this->debug("SEVERE: Database type '".$this->db."' NOT SUPPORTED (drop_col)", 0);
			return false;
	}
  }


  function alter_col($tablename, $colname, $type) {

	// Asegurar que estamos conectados a la base de datos.
	if ($this->dbhandle == null) {
		if (!$this->dbhandle = $this->sql_database_connect()) {
			$this->debug('SEVERE: Unable to connect to database.', 1);
			return false;
		}
	}

	switch ($this->db) {
		case "mysql":
			return $this->sql("ALTER TABLE `$tablename` CHANGE `$colname` `$colname` $type");
		case "sqlite":
		case "sqlite3":
		// Como en remove_col: SQLite no soporta ALTER TABLE adecuadamente. Hay que sortear 
		// sus limitaciones.
			// Usamos la clase SQLite3, que funciona normalmente.
			$res = $this->sql("select `tbl_name`,`sql` from `sqlite_master` where `tbl_name`='$tablename'"
				, "ASSOC", true);
			$sqlarr = $res[0];

			$sqlCreate = $sqlarr['sql'];

			// Extraer los tipos de columna de todas las columnas de la cadena $sqlCreate
			preg_match_all('/\n\s+`(.+)`\s(.+)[,?$]/', $sqlCreate, $arrNewTableInfo);

			// Lo que carga los NOMBRES de columna en $arr[1] y los TIPOS de columna en $arr[2]
			// Para mayor comodidad, simplemente se vuelve asociativo. 
			$i = 0;
			foreach ($arrNewTableInfo[1] as $name) {
				$arrAssocTypes[$name] = $arrNewTableInfo[2][$i++];
			}

			// y AHORA conocemos los tipos de cada nombre. Verifiquemos
			// que la columna que se quiere cambiar realmente exista.
			if (!isset($arrAssocTypes[$colname])) {
				$this->debug("SQL Error - Tried to change col $colname, but it doesn't exist", 2);
				print_r($arrAssocTypes);
				return false;
			}

			// Ahora hay que reemplazar el tipo de la columna en $sqlCreate por el correcto.
			$strOld = "`$colname` ".$arrAssocTypes[$colname];
			$strNew = "`$colname` ".$type;
			$sqlNewCreate = str_replace($strOld, $strNew, $sqlCreate);

			// Bien. Ya tenemos la nueva definición de tabla en $sqlNewCreate; ahora solo hay que
			// mover la tabla anterior, crear la nueva tabla y copiar 
			// todo.
			$this->rename_table($tablename, "{$tablename}_temp");
			$this->sql($sqlNewCreate, "NONE", true);

			// Crear la lista de columnas a usar en la importación.
			$strAllCols = implode(",", $arrNewTableInfo[1]);

			// Copiar todo de la tabla anterior a la nueva
			$sql = "INSERT INTO `$tablename` SELECT $strAllCols FROM {$tablename}_temp";
			if (!$this->sql($sql, "NONE", true)) {
				$this->debug("SQL Command Failed: $sql\n".$this->errstr."\n");
			}
			break;
		default:
			$this->debug("SEVERE: Database type '".$this->db."' NOT SUPPORTED (escape)", 0);
			return false;
	}
  }

			
	
  function get_var($value) {
        $r = $this->agi->get_variable( $value );

        if ($r['result'] == 1) {
                $result = $r['data'];
                return $result;
        }
        return '';
  }

  function sql_check($sql) {
	// Cualquier cosa que empiece con ALTER queda descartada. 
	if (preg_match('/^ALTER/', $sql)) {
		$this->debug("SEVERE PROGRAMMING ERROR: Do not use ALTER in SQL Queries. ".
			"Use SQL Class functions. ABORTING.", 0);
		exit;
	}
	// Asegurarse de que se haya encontrado al menos un par de acentos graves.
	if (!preg_match('/\`.+\`/', $sql)) {
		$this->debug("SEVERE PROGRAMMING ERROR: For portability, COLUMNS must be ".
			"surrounded by BACK TICKS (`), yet none were found. Continuing.", 0);
	}
	if (!preg_match('/\'.+\'/', $sql)) {
		$this->debug("SEVERE PROGRAMMING ERROR: For portability, FIELDS must be ".
			"surrounded by SINGLE QUOTES ('), yet none were found. Continuing.", 0);
	}
	return $sql;
  }

  // Escapar los caracteres mágicos que son importantes para las bases de datos
  function escape($str) {

	// Asegurar que estamos conectados a la base de datos.
	if ($this->dbhandle == null) {
		if (!$this->dbhandle = $this->sql_database_connect()) {
			$this->debug('SEVERE: Unable to connect to database.', 1);
			return false;
		}
	}

	switch ($this->db) {
		case "mysql":
			return mysqli_real_escape_string($this->dbhandle, $str);
		case "sqlite":
		case "sqlite3":
			// SQLite solo necesita preocuparse por las comillas simples - "'". Escaparlas
			// con otra comilla.
			return str_replace("'", "''", $str);
		default:
			$this->debug("SEVERE: Database type '".$this->db."' NOT SUPPORTED (escape)", 0);
			return false;
	}
  }
	
  function debug($string, $level=3) {
	if (class_exists('AGI')) {
        	$this->agi->verbose($string, $level);
	} else {
		print "$string\n";
	}
  }

		

}

?>
