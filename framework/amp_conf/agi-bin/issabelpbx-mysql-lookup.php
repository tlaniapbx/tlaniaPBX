#!/usr/bin/env php
<?php
/*
 * MySQL lookup for the cidlookup and dynroute modules.
 *
 * Replaces the MYSQL() dialplan application (app_mysql, from asterisk-addons,
 * removed in Asterisk 21). Called from the generated dialplan as
 *
 *   AGI(issabelpbx-mysql-lookup.php,<cidlookup|dynroute>,<source id>,<target>)
 *
 * It reads the source row (host, user, password, database, query) by id from
 * the asterisk database, so the source credentials never appear in the
 * dialplan or in the Asterisk full log. Placeholders the modules support
 * ([NUMBER]; for dynroute also [INPUT], [DID] and [NAME]) and any ${...} or
 * $[...] expression in the query are read from the channel and SQL-escaped
 * before the query runs. The first column of the first row is stored in
 * <target> and fetchid is set to 1; with no row, or on any error, only
 * fetchid=0 is set, one line is logged (never a password) and the call goes
 * on. Escaping protects quoted values ('[NUMBER]'); an unquoted placeholder
 * in a query is still the administrator's responsibility.
 *
 * The script does not load /etc/issabelpbx.conf (the full bootstrap) nor
 * phpagi: it reads the asterisk DB credentials from /etc/amportal.conf and
 * speaks the few AGI commands it needs itself (phpagi's response parser
 * drops '=' and repeated spaces from returned values).
 *
 * Requiring this file only defines functions; the lookup runs when it is the
 * executed script.
 */

if (!function_exists('issabelpbx_amportal_setting')) {
	/* Read one setting from amportal.conf the way issabelpbx_engine's
	 * load_amportal_conf does (amportal_generate writes it, rewritten by
	 * retrieve_conf on every reload): KEY=value lines (an "export " prefix
	 * and blanks around "=" accepted), the last one wins; a value inside one
	 * matching pair of double or single quotes is taken literally, otherwise
	 * unescaped blanks at its end are dropped and every "\c" is read as "c"
	 * (amportal_generate writes "\\", "\ " and a leading "\"" or "\'").
	 * AMPDBPASS and AMPMGRPASS are not dialplan globals: Asterisk would print
	 * them in the full log. Returns '' when the file or the key is missing,
	 * or the value is empty, and then reports it once per key and file on
	 * stderr (the Asterisk log for an AGI), naming the key and the file,
	 * never a value. */
	function issabelpbx_amportal_setting($key, $file = '/etc/amportal.conf') {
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
				@fwrite($stderr, "issabelpbx_amportal_setting: $key not loaded: $why\n");
			}
		}
		return $value;
	}
}

/**
 * Lookup sources: module => table, id column and the target variables the
 * module's dialplan may ask for.
 */
function issabelpbx_mysql_lookup_sources() {
	return array(
		'cidlookup' => array('table' => 'cidlookup', 'id' => 'cidlookup_id', 'targets' => array('CALLERID(name)', 'CDR(userfield)')),
		'dynroute'  => array('table' => 'dynroute', 'id' => 'dynroute_id', 'targets' => array('dynroute')),
	);
}

/**
 * Turn the module placeholders of a stored query into channel expressions,
 * exactly as the modules did for MYSQL(): [NUMBER] for both; [INPUT], [DID]
 * and any other [NAME] (as ${DYNROUTE_NAME}) for dynroute.
 */
function issabelpbx_mysql_lookup_template($module, $query) {
	$query = str_replace('[NUMBER]', '${CALLERID(num)}', (string) $query);
	if ($module === 'dynroute') {
		$query = str_replace('[INPUT]', '${dtmfinput}', $query);
		$query = str_replace('[DID]', '${FROM_DID}', $query);
		$query = preg_replace('/\[([^\]]*)\]/', '${DYNROUTE_$1}', $query);
	}
	return $query;
}

/**
 * Replace every ${...} and $[...] expression of $template (nesting of the
 * same bracket counted, as Asterisk does) with its value from $resolve().
 * An unterminated expression and a lone "$" are kept literally.
 *
 * A value is always SQL data, never SQL code: inside a quoted string of the
 * query ('[NUMBER]', as the stored queries are written) it becomes
 * $escape(value); anywhere else it becomes the quoted literal
 * '$escape(value)', so an unquoted placeholder (phone=[NUMBER]) cannot be
 * turned into SQL by the caller ID; inside a `quoted identifier` the value
 * has its backticks doubled; inside a comment ("#", "-- " or a block
 * comment other than the executable "/*!" and "/*+" forms) it is dropped. Strings follow MySQL: '' and "" are doubled quotes, \ escapes
 * the next character.
 */
function issabelpbx_mysql_lookup_build_query($template, $resolve, $escape) {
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
					continue; // a comment: the value would not be used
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
				$out .= $next; // "/*/" does not close the comment
				$i++;
			}
			break;
		case "'":
		case '"':
		case '`':
			if ($c === '\\' && $ctx !== '`' && $next !== '' && $next !== '$') {
				$out .= $next; // escaped character (a "$" may start a placeholder)
				$i++;
			} elseif ($c === $ctx) {
				if ($next === $ctx) {
					$out .= $next; // doubled quote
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
 * Connection keys (host, port, socket) for a host setting, with the forms
 * issabelpbx_db_host_dsn() accepts: unix(/socket), [ipv6]:port, host:port.
 */
function issabelpbx_mysql_lookup_host($host) {
	$host = trim((string) $host);
	$dsn = function_exists('issabelpbx_db_host_dsn') ? issabelpbx_db_host_dsn($host) : array('hostspec' => $host);
	return array(
		'host'   => $dsn['hostspec'],
		'port'   => isset($dsn['port']) ? (int) $dsn['port'] : null,
		'socket' => isset($dsn['socket']) ? $dsn['socket'] : null,
	);
}

/**
 * Connection parameters of the asterisk database from amportal.conf, or an
 * error string. Also loads db_host_dsn.php from AMPWEBROOT.
 */
function issabelpbx_mysql_lookup_asterisk_db($conf_file) {
	$engine = issabelpbx_amportal_setting('AMPDBENGINE', $conf_file);
	if ($engine !== '' && $engine !== 'mysql' && $engine !== 'mysqli') {
		return "AMPDBENGINE '$engine' is not MySQL";
	}
	$webroot = issabelpbx_amportal_setting('AMPWEBROOT', $conf_file);
	$lib = ($webroot !== '' ? rtrim($webroot, '/') : '/var/www/html').'/admin/libraries/db_host_dsn.php';
	if (!function_exists('issabelpbx_db_host_dsn')) {
		if (!is_readable($lib)) {
			return "cannot read $lib";
		}
		require_once $lib;
	}
	$user = issabelpbx_amportal_setting('AMPDBUSER', $conf_file);
	if ($user === '') {
		return "AMPDBUSER is not set in $conf_file";
	}
	$host = issabelpbx_amportal_setting('AMPDBHOST', $conf_file);
	$name = issabelpbx_amportal_setting('AMPDBNAME', $conf_file);
	return issabelpbx_mysql_lookup_host($host !== '' ? $host : 'localhost') + array(
		'user'     => $user,
		'password' => issabelpbx_amportal_setting('AMPDBPASS', $conf_file),
		'database' => $name !== '' ? $name : 'asterisk',
		'charset'  => 'utf8mb4',
	);
}

/**
 * The source row of $module with id $id (mysqli-like $link), or an error.
 */
function issabelpbx_mysql_lookup_load_source($link, $module, $id) {
	$sources = issabelpbx_mysql_lookup_sources();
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
 * Connection parameters of the source database stored in $row.
 */
function issabelpbx_mysql_lookup_source_db($row) {
	return issabelpbx_mysql_lookup_host($row['mysql_host']) + array(
		'user'     => (string) $row['mysql_username'],
		'password' => (string) $row['mysql_password'],
		'database' => (string) $row['mysql_dbname'],
		'charset'  => isset($row['mysql_charset']) ? trim((string) $row['mysql_charset']) : '',
	);
}

/**
 * Open a mysqli connection (3 s connect timeout), or return an error string.
 */
function issabelpbx_mysql_lookup_connect($p) {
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
 * The lookup itself. Returns an error string, or null when it ran (whether
 * a row was found or not). Sets $target and fetchid=1 on a row.
 */
function issabelpbx_mysql_lookup_execute(array $args, $agi, $conf_file, $connect) {
	$sources = issabelpbx_mysql_lookup_sources();
	if (count($args) < 3) {
		return 'usage: issabelpbx-mysql-lookup.php,<cidlookup|dynroute>,<id>,<target>';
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

	$params = issabelpbx_mysql_lookup_asterisk_db($conf_file);
	if (is_string($params)) {
		return $params;
	}
	$link = call_user_func($connect, $params);
	if (is_string($link)) {
		return "asterisk database: $link";
	}
	$row = issabelpbx_mysql_lookup_load_source($link, $module, $id);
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

	$link = call_user_func($connect, issabelpbx_mysql_lookup_source_db($row));
	if (is_string($link)) {
		return $link;
	}
	$undecodable = null;
	$query = issabelpbx_mysql_lookup_build_query(
		issabelpbx_mysql_lookup_template($module, $row['mysql_query']),
		function ($token) use ($agi, &$undecodable) {
			// read the value base64-encoded: the AGI reply is one line and
			// is not escaped, so a value with a newline or ")" would
			// desynchronise the protocol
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
		// never query with a value that was not really read: no result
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
 * Entry point: fetchid=0 first, then the lookup; one log line on error.
 */
function issabelpbx_mysql_lookup_run(array $args, $agi, $conf_file = '/etc/amportal.conf', $connect = 'issabelpbx_mysql_lookup_connect') {
	$agi->set_variable('fetchid', '0');
	$error = issabelpbx_mysql_lookup_execute($args, $agi, $conf_file, $connect);
	if ($error !== null) {
		$what = isset($args[0], $args[1]) ? preg_replace('/[^A-Za-z0-9_ -]/', '?', $args[0].' '.$args[1]) : '?';
		$agi->verbose("issabelpbx-mysql-lookup: $what: $error", 1);
	}
}

/**
 * The AGI commands the lookup needs, over stdin/stdout.
 */
class IssabelpbxMysqlLookupAgi {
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

	/* Send one command; returns array(result, data) or null on a broken pipe. */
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
	issabelpbx_mysql_lookup_run(array_slice($argv, 1), new IssabelpbxMysqlLookupAgi());
	exit(0);
}
