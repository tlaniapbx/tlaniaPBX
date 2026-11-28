#!/usr/bin/env php
<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Consulta MySQL para los módulos cidlookup y dynroute.
 *
 * Reemplaza la aplicación MYSQL() del dialplan (app_mysql, de asterisk-addons, eliminada en
 * Asterisk 21). Se invoca desde el dialplan generado como
 *
 *   AGI(tlaniapbx-mysql-lookup.php,<cidlookup|dynroute>,<source id>,<target>)
 *
 * Lee la fila de origen (host, usuario, contraseña, base de datos, consulta) por id desde
 * la base de datos asterisk, de modo que las credenciales del origen nunca aparecen
 * en el dialplan ni en el log completo de Asterisk. Los marcadores que admiten
 * los módulos ([NUMBER]; en dynroute también [INPUT], [DID] y [NAME]) y cualquier expresión ${...} o
 * $[...] de la consulta se leen del canal y se escapan para SQL
 * antes de ejecutar la consulta. La primera columna de la primera fila se
 * guarda en <target> y fetchid se establece en 1; sin fila, o ante
 * cualquier error, solo se establece fetchid=0, se registra una línea (nunca una contraseña)
 * y la llamada continúa. El escape protege los valores entre comillas ('[NUMBER]'); un marcador
 * sin comillas en una consulta sigue siendo responsabilidad del administrador.
 *
 * El script no carga /etc/tlaniapbx.conf (el bootstrap completo) ni phpagi: lee las credenciales
 * de la base de datos asterisk de /etc/amportal.conf y habla por sí mismo
 * los pocos comandos AGI que necesita (el analizador de respuestas de phpagi elimina
 * '=' y los espacios repetidos de los valores devueltos).
 *
 * Al requerir este archivo solo se definen funciones; la consulta se ejecuta cuando es
 * el script ejecutado.
 */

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

/**
 * Orígenes de consulta: módulo => tabla, columna id y las variables destino que
 * el dialplan del módulo puede solicitar.
 */
function tlaniapbx_mysql_lookup_sources() {
	return array(
		'cidlookup' => array('table' => 'cidlookup', 'id' => 'cidlookup_id', 'targets' => array('CALLERID(name)', 'CDR(userfield)')),
		'dynroute'  => array('table' => 'dynroute', 'id' => 'dynroute_id', 'targets' => array('dynroute')),
	);
}

/**
 * Convierte los marcadores de módulo de una consulta almacenada en expresiones de
 * canal, exactamente como lo hacían los módulos para MYSQL(): [NUMBER] para ambos; [INPUT],
 * [DID] y cualquier otro [NAME] (como ${DYNROUTE_NAME}) para dynroute.
 */
function tlaniapbx_mysql_lookup_template($module, $query) {
	$query = str_replace('[NUMBER]', '${CALLERID(num)}', (string) $query);
	if ($module === 'dynroute') {
		$query = str_replace('[INPUT]', '${dtmfinput}', $query);
		$query = str_replace('[DID]', '${FROM_DID}', $query);
		$query = preg_replace('/\[([^\]]*)\]/', '${DYNROUTE_$1}', $query);
	}
	return $query;
}

/**
 * Reemplaza cada expresión ${...} y $[...] de $template (contando el anidamiento del mismo
 * tipo de corchete, como hace Asterisk) por su valor obtenido de $resolve().
 * Una expresión sin terminar y un "$" suelto se conservan literalmente.
 *
 * Un valor es siempre dato SQL, nunca código SQL: dentro de una cadena entre comillas
 * de la consulta ('[NUMBER]', tal como se escriben las consultas almacenadas) se convierte en
 * $escape(value); en cualquier otro lugar se convierte en el literal entre comillas
 * '$escape(value)', de modo que un marcador sin comillas (phone=[NUMBER]) no pueda convertirse en SQL
 * mediante el caller ID; dentro de un `identificador entre comillas` el valor tiene
 * sus acentos graves duplicados; dentro de un comentario ("#", "-- " o un
 * comentario de bloque distinto de las formas ejecutables "/*!" y "/*+") se descarta. Las cadenas siguen a MySQL: '' y "" son comillas duplicadas, \
 * escapa el carácter siguiente.
 */
function tlaniapbx_mysql_lookup_build_query($template, $resolve, $escape) {
	$out = '';
	$len = strlen($template);
	$i = 0;
	$ctx = ''; // '', "'", '"', '`', '#' (line comment) or '*' (block comment)
	while ($i < $len) {
		$c = $template[$i];
		if ($c === '$' && $i + 1 < $len && ($template[$i + 1] === '{' || $template[$i + 1] === '[')) {
			$open = $template[$i + 1];
			$close = $open === '{' ? '}' : ']';
			$depth = 1;
			$j = $i + 2;
			while ($j < $len && $depth > 0) {
				if ($template[$j] === $open) {
					$depth++;
				} elseif ($template[$j] === $close) {
					$depth--;
				}
				$j++;
			}
			if ($depth === 0) {
				$token = substr($template, $i, $j - $i);
				$i = $j;
				if ($ctx === '#' || $ctx === '*') {
					continue; // un comentario: el valor no se usaría
				}
				$value = (string) call_user_func($resolve, $token);
				if ($ctx === "'" || $ctx === '"') {
					$out .= (string) call_user_func($escape, $value);
				} elseif ($ctx === '`') {
					$out .= str_replace('`', '``', $value);
				} else {
					$out .= "'".(string) call_user_func($escape, $value)."'";
				}
				continue;
			}
		}
		$out .= $c;
		$i++;
		$next = $i < $len ? $template[$i] : '';
		switch ($ctx) {
		case '':
			if ($c === "'" || $c === '"' || $c === '`') {
				$ctx = $c;
			} elseif ($c === '#' || ($c === '-' && $next === '-' && ($i + 1 >= $len || ctype_space($template[$i + 1])))) {
				$ctx = '#';
			} elseif ($c === '/' && $next === '*' && !($i + 1 < $len && ($template[$i + 1] === '!' || $template[$i + 1] === '+'))) {
				$ctx = '*';
				$out .= $next; // "/*/" no cierra el comentario
				$i++;
			}
			break;
		case "'":
		case '"':
		case '`':
			if ($c === '\\' && $ctx !== '`' && $next !== '' && $next !== '$') {
				$out .= $next; // carácter escapado (un "$" puede iniciar un marcador)
				$i++;
			} elseif ($c === $ctx) {
				if ($next === $ctx) {
					$out .= $next; // comilla duplicada
					$i++;
				} else {
					$ctx = '';
				}
			}
			break;
		case '#':
			if ($c === "\n") {
				$ctx = '';
			}
			break;
		case '*':
			if ($c === '*' && $next === '/') {
				$out .= $next;
				$i++;
				$ctx = '';
			}
			break;
		}
	}
	return $out;
}

/**
 * Claves de conexión (host, port, socket) para un valor de
 * host, con las formas que acepta tlaniapbx_db_host_dsn(): unix(/socket), [ipv6]:port, host:port.
 */
function tlaniapbx_mysql_lookup_host($host) {
	$host = trim((string) $host);
	$dsn = function_exists('tlaniapbx_db_host_dsn') ? tlaniapbx_db_host_dsn($host) : array('hostspec' => $host);
	return array(
		'host'   => $dsn['hostspec'],
		'port'   => isset($dsn['port']) ? (int) $dsn['port'] : null,
		'socket' => isset($dsn['socket']) ? $dsn['socket'] : null,
	);
}

/**
 * Parámetros de conexión de la base de datos asterisk desde amportal.conf, o
 * una cadena de error. También carga db_host_dsn.php desde AMPWEBROOT.
 */
function tlaniapbx_mysql_lookup_asterisk_db($conf_file) {
	$engine = tlaniapbx_amportal_setting('AMPDBENGINE', $conf_file);
	if ($engine !== '' && $engine !== 'mysql' && $engine !== 'mysqli') {
		return "AMPDBENGINE '$engine' is not MySQL";
	}
	$webroot = tlaniapbx_amportal_setting('AMPWEBROOT', $conf_file);
	$lib = ($webroot !== '' ? rtrim($webroot, '/') : '/var/www/html').'/admin/libraries/db_host_dsn.php';
	if (!function_exists('tlaniapbx_db_host_dsn')) {
		if (!is_readable($lib)) {
			return "cannot read $lib";
		}
		require_once $lib;
	}
	$user = tlaniapbx_amportal_setting('AMPDBUSER', $conf_file);
	if ($user === '') {
		return "AMPDBUSER is not set in $conf_file";
	}
	$host = tlaniapbx_amportal_setting('AMPDBHOST', $conf_file);
	$name = tlaniapbx_amportal_setting('AMPDBNAME', $conf_file);
	return tlaniapbx_mysql_lookup_host($host !== '' ? $host : 'localhost') + array(
		'user'     => $user,
		'password' => tlaniapbx_amportal_setting('AMPDBPASS', $conf_file),
		'database' => $name !== '' ? $name : 'asterisk',
		'charset'  => 'utf8mb4',
	);
}

/**
 * La fila de origen de $module con id $id ($link tipo mysqli), o un error.
 */
function tlaniapbx_mysql_lookup_load_source($link, $module, $id) {
	$sources = tlaniapbx_mysql_lookup_sources();
	$s = $sources[$module];
	$res = $link->query(sprintf('SELECT * FROM `%s` WHERE `%s` = %d LIMIT 1', $s['table'], $s['id'], (int) $id));
	if (!$res) {
		return "cannot read the $module table: ".$link->error;
	}
	$row = $res->fetch_assoc();
	$res->free();
	return is_array($row) ? $row : "$module source $id not found";
}

/**
 * Parámetros de conexión de la base de datos de origen almacenada en $row.
 */
function tlaniapbx_mysql_lookup_source_db($row) {
	return tlaniapbx_mysql_lookup_host($row['mysql_host']) + array(
		'user'     => (string) $row['mysql_username'],
		'password' => (string) $row['mysql_password'],
		'database' => (string) $row['mysql_dbname'],
		'charset'  => isset($row['mysql_charset']) ? trim((string) $row['mysql_charset']) : '',
	);
}

/**
 * Abre una conexión mysqli (timeout de conexión de 3 s), o devuelve una cadena de error.
 */
function tlaniapbx_mysql_lookup_connect($p) {
	if (!function_exists('mysqli_init')) {
		return 'the PHP mysqli extension is not loaded';
	}
	mysqli_report(MYSQLI_REPORT_OFF);
	$link = mysqli_init();
	$link->options(MYSQLI_OPT_CONNECT_TIMEOUT, 3);
	if (defined('MYSQLI_OPT_READ_TIMEOUT')) {
		$link->options(MYSQLI_OPT_READ_TIMEOUT, 5);
	}
	$ok = @$link->real_connect($p['host'], $p['user'], $p['password'],
		$p['database'] !== '' ? $p['database'] : null, $p['port'], $p['socket']);
	if (!$ok) {
		return 'cannot connect to '.$p['host'].': '.mysqli_connect_error();
	}
	if ($p['charset'] !== '' && !$link->set_charset($p['charset'])) {
		$error = $link->error;
		$link->close();
		return "cannot set charset {$p['charset']}: $error";
	}
	return $link;
}

/**
 * La consulta en sí. Devuelve una cadena de error, o null cuando se ejecutó (se
 * haya encontrado una fila o no). Establece $target y fetchid=1 si hay fila.
 */
function tlaniapbx_mysql_lookup_execute(array $args, $agi, $conf_file, $connect) {
	$sources = tlaniapbx_mysql_lookup_sources();
	if (count($args) < 3) {
		return 'usage: tlaniapbx-mysql-lookup.php,<cidlookup|dynroute>,<id>,<target>';
	}
	list($module, $id, $target) = array_map('strval', array_slice($args, 0, 3));
	if (!isset($sources[$module])) {
		return 'unknown module';
	}
	if (!ctype_digit($id)) {
		return 'the source id is not a number';
	}
	if (!in_array($target, $sources[$module]['targets'], true)) {
		return "target $target is not allowed for $module";
	}

	$params = tlaniapbx_mysql_lookup_asterisk_db($conf_file);
	if (is_string($params)) {
		return $params;
	}
	$link = call_user_func($connect, $params);
	if (is_string($link)) {
		return "asterisk database: $link";
	}
	$row = tlaniapbx_mysql_lookup_load_source($link, $module, $id);
	$link->close();
	if (is_string($row)) {
		return $row;
	}
	if (!isset($row['sourcetype']) || $row['sourcetype'] !== 'mysql') {
		return 'the source is not a MySQL source';
	}
	if (trim((string) $row['mysql_host']) === '' || trim((string) $row['mysql_query']) === '') {
		return 'the source has no host or no query';
	}

	$link = call_user_func($connect, tlaniapbx_mysql_lookup_source_db($row));
	if (is_string($link)) {
		return $link;
	}
	$undecodable = null;
	$query = tlaniapbx_mysql_lookup_build_query(
		tlaniapbx_mysql_lookup_template($module, $row['mysql_query']),
		function ($token) use ($agi, &$undecodable) {
			// leer el valor codificado en base64: la respuesta AGI es una sola línea y
			// no se escapa, por lo que un valor con un salto de
			// línea o ")" desincronizaría el protocolo
			$b64 = $agi->get_full_variable('${BASE64_ENCODE('.$token.')}');
			$value = base64_decode((string) $b64, true);
			if ($value === false) {
				if ($undecodable === null) {
					$undecodable = $token;
				}
				return '';
			}
			return $value;
		},
		array($link, 'real_escape_string')
	);
	if ($undecodable !== null) {
		// nunca consultar con un valor que no se leyó realmente: sin resultado
		$link->close();
		return 'the AGI reply for '.preg_replace('/[^\x20-\x7e]/', '?', $undecodable).' is not valid base64: no lookup, no result';
	}
	$res = $link->query($query);
	if (!$res) {
		$error = $link->error;
		$link->close();
		return "query failed: $error";
	}
	$data = is_object($res) ? $res->fetch_row() : null;
	if (is_object($res)) {
		$res->free();
	}
	$link->close();
	if (is_array($data) && count($data) > 0) {
		$agi->set_variable($target, (string) $data[0]);
		$agi->set_variable('fetchid', '1');
	}
	return null;
}

/**
 * Punto de entrada: primero fetchid=0, luego la consulta; una línea de log en caso de error.
 */
function tlaniapbx_mysql_lookup_run(array $args, $agi, $conf_file = '/etc/amportal.conf', $connect = 'tlaniapbx_mysql_lookup_connect') {
	$agi->set_variable('fetchid', '0');
	$error = tlaniapbx_mysql_lookup_execute($args, $agi, $conf_file, $connect);
	if ($error !== null) {
		$what = isset($args[0], $args[1]) ? preg_replace('/[^A-Za-z0-9_ -]/', '?', $args[0].' '.$args[1]) : '?';
		$agi->verbose("tlaniapbx-mysql-lookup: $what: $error", 1);
	}
}

/**
 * Los comandos AGI que necesita la consulta, por stdin/stdout.
 */
class TlaniapbxMysqlLookupAgi {
	private $in;
	private $out;
	public $request = array();

	public function __construct($in = STDIN, $out = STDOUT) {
		$this->in = $in;
		$this->out = $out;
		while (($line = fgets($this->in)) !== false) {
			$line = rtrim($line, "\r\n");
			if ($line === '') {
				break;
			}
			$pos = strpos($line, ':');
			if ($pos !== false) {
				$this->request[substr($line, 0, $pos)] = trim(substr($line, $pos + 1));
			}
		}
	}

	private static function quote($s) {
		return '"'.str_replace(array('\\', '"', "\r", "\n"), array('\\\\', '\\"', ' ', ' '), (string) $s).'"';
	}

	/* Envía un comando; devuelve array(result, data) o null si la tubería se rompió. */
	private function command($cmd) {
		if (@fwrite($this->out, $cmd."\n") === false) {
			return null;
		}
		fflush($this->out);
		while (($line = fgets($this->in)) !== false) {
			$line = rtrim($line, "\r\n");
			if ($line === '' || strncmp($line, 'HANGUP', 6) === 0) {
				continue;
			}
			if (preg_match('/^200 result=(-?\d+)(?: \((.*)\))?/s', $line, $m)) {
				return array((int) $m[1], isset($m[2]) ? $m[2] : '');
			}
			return array(-1, '');
		}
		return null;
	}

	public function get_full_variable($expression) {
		$r = $this->command('GET FULL VARIABLE '.self::quote($expression));
		return ($r !== null && $r[0] === 1) ? $r[1] : '';
	}

	public function set_variable($name, $value) {
		$this->command('SET VARIABLE '.$name.' '.self::quote($value));
	}

	public function verbose($message, $level = 1) {
		$this->command('VERBOSE '.self::quote($message).' '.(int) $level);
	}
}

if (PHP_SAPI === 'cli' && isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
	tlaniapbx_mysql_lookup_run(array_slice($argv, 1), new TlaniapbxMysqlLookupAgi());
	exit(0);
}
