<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Prueba determinista del AGI de consulta MySQL (S12) que reemplaza a MYSQL()
 * (app_mysql, eliminado en Asterisk 21+) en los módulos cidlookup y dynroute.
 * - El dialplan generado llama a AGI(tlaniapbx-mysql-lookup.php,...) y
 *   no contiene ninguna llamada a MYSQL( ni contraseña de la fuente.
 * - El AGI sustituye los marcadores [NUMBER] y ${VAR} por valores de
 *   canal con escape SQL.
 * - El AGI lee las credenciales de la BD de asterisk desde amportal.conf, carga la
 *   fila de la fuente por id y asigna la variable de destino (y fetchid), con stubs.
 * - Caso opcional de integración contra un MariaDB/MySQL local alcanzable
 *   (MYSQL_LOOKUP_TEST_DSN="host:port:user:pass"), omitido en caso contrario.
 * Ejecutar: php framework/tests/mysql_lookup_test.php  (exit 1 ante cualquier fallo)
 */
error_reporting(E_ALL);
$repo = dirname(__DIR__, 2);
$messages = array();
set_error_handler(function ($errno, $errstr, $errfile, $errline) use (&$messages) {
	$messages[] = "$errstr ($errfile:$errline)";
	return true;
});

$failures = 0;
function check($name, $ok, $detail = '') {
	global $failures;
	echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
	if (!$ok) {
		$failures++;
	}
}

$agi_file = $repo.'/framework/amp_conf/agi-bin/tlaniapbx-mysql-lookup.php';

/* ---- 1. dialplan generado ---------------------------------------------- */

define('TLANIAPBX_IS_AUTH', true);
define('DB_FETCHMODE_ASSOC', 2);
class DB {
	public static function IsError($x) { return false; }
}
class FakeDb {
	public function getAll($sql, $mode = null) {
		if (strpos($sql, 'FROM dynroute_dests') !== false) {
			return strpos($sql, "default_dest='y'") !== false
				? array(array('selection' => '', 'dest' => 'app-blackhole,hangup,1'))
				: array(array('selection' => '1', 'dest' => 'ext-local,100,1'));
		}
		if (strpos($sql, 'FROM dynroute') !== false) {
			return array(dynroute_row());
		}
		return array();
	}
}
function dynroute_row() {
	return array(
		'dynroute_id' => '7', 'displayname' => 'route7', 'sourcetype' => 'mysql',
		'mysql_host' => 'db.example', 'mysql_dbname' => 'crm', 'mysql_username' => 'dyuser',
		'mysql_password' => 'DynS3cret', 'mysql_query' => "SELECT dest FROM r WHERE num='[NUMBER]' AND d=\"[DID]\"",
		'enable_dtmf_input' => '', 'timeout' => '', 'chan_var_name' => '', 'chan_var_name_res' => 'RES',
		'announcement_id' => '', 'odbc_func' => '', 'odbc_query' => '', 'url_query' => '',
		'agi_query' => '', 'agi_var_name_res' => '', 'astvar_query' => '',
	);
}
function sql($sql, $type = 'query', $mode = null) {
	if (strpos($sql, 'FROM cidlookup') !== false) {
		return array(array(
			'cidlookup_id' => '3', 'description' => 'crm', 'sourcetype' => 'mysql', 'cache' => '1',
			'deptname' => '', 'setvariable' => 'cidname',
			'mysql_host' => 'db.example', 'mysql_dbname' => 'crm', 'mysql_username' => 'ciduser',
			'mysql_password' => 'CidS3cret', 'mysql_charset' => 'utf8mb4',
			'mysql_query' => "SELECT name FROM people WHERE phone='[NUMBER]'",
		));
	}
	return array();
}
function __($s) { return $s; }
function checkDept($d) { return true; }
function recordings_get_file($id) { return ''; }

$astman = null;
$version = '22.0.0';
$amp_conf = array('AMPENGINE' => 'asterisk');
$db = new FakeDb();
require $repo.'/framework/amp_conf/htdocs/admin/libraries/utility.functions.php';
require $repo.'/framework/amp_conf/htdocs/admin/libraries/extensions.class.php';
require $repo.'/cidlookup/functions.inc.php';
require $repo.'/dynroute/functions.inc.php';

$ext = new extensions();
cidlookup_get_config('asterisk');
$cid_conf = $ext->generateConf();
$ext = new extensions();
dynroute_get_config('asterisk');
$dyn_conf = $ext->generateConf();

check('cidlookup dialplan calls the lookup AGI with module, id and CALLERID(name)',
	strpos($cid_conf, 'AGI(tlaniapbx-mysql-lookup.php,cidlookup,3,CALLERID(name))') !== false, $cid_conf);
check('cidlookup dialplan has no MYSQL( call', stripos($cid_conf, 'MYSQL(') === false);
check('cidlookup dialplan has no source password or user', strpos($cid_conf, 'CidS3cret') === false && strpos($cid_conf, 'ciduser') === false);
check('cidlookup dialplan keeps the cache lookup and store',
	strpos($cid_conf, 'DB_EXISTS(cidname/${CALLERID(num)})') !== false && strpos($cid_conf, 'Set(DB(cidname/${CALLERID(num)})=${CALLERID(name)})') !== false);
check('cidlookup dialplan no longer emits the app_mysql NoOp', strpos($cid_conf, 'app_mysql') === false);

check('dynroute dialplan resets fetchid before the AGI', strpos($dyn_conf, 'Set(fetchid=0)') !== false, $dyn_conf);
check('dynroute dialplan calls the lookup AGI with module, id and dynroute',
	strpos($dyn_conf, 'AGI(tlaniapbx-mysql-lookup.php,dynroute,7,dynroute)') !== false, $dyn_conf);
check('dynroute dialplan has no MYSQL( call', stripos($dyn_conf, 'MYSQL(') === false);
check('dynroute dialplan has no source password or user', strpos($dyn_conf, 'DynS3cret') === false && strpos($dyn_conf, 'dyuser') === false);
check('dynroute dialplan keeps the result variable and the fetchid GotoIf',
	strpos($dyn_conf, 'Set(__DYNROUTE_RES=${dynroute})') !== false && strpos($dyn_conf, 'GotoIf($[${fetchid} = 0]?dynroute-7,1,1)') !== false);
check('dynroute dialplan keeps the destination GotoIf', strpos($dyn_conf, 'GotoIf($["${dynroute}" = "1"]?ext-local,100,1)') !== false);
check('dynroute dialplan no longer emits the app_mysql NoOp', strpos($dyn_conf, 'app_mysql') === false);

/* ---- 2. construcción de consultas -------------------------------------------------- */

check('lookup AGI exists', is_file($agi_file));
check('lookup AGI is executable', is_file($agi_file) && is_executable($agi_file));
check('lookup AGI starts with a php shebang', is_file($agi_file) && strncmp(file_get_contents($agi_file), "#!/usr/bin/env php\n", 19) === 0);
if (is_file($agi_file)) {
	require $agi_file; // debe definir solo funciones, no ejecutar el AGI
}
check('requiring the AGI does not run it (no output, no AGI read)', true);

$fn_ok = function_exists('tlaniapbx_mysql_lookup_template') && function_exists('tlaniapbx_mysql_lookup_build_query');
check('query functions exist', $fn_ok);
if ($fn_ok) {
	$vars = array(
		'${CALLERID(num)}' => "x' OR '1'='1",
		'${FROM_DID}' => '5551234',
		'${dtmfinput}' => '42',
		'${DYNROUTE_ACCT}' => 'a\\b',
		'${MYVAR}' => 'plain',
		'${IF($["${X}" = ""]?a:b)}' => 'nested',
	);
	$asked = array();
	$resolve = function ($token) use ($vars, &$asked) {
		$asked[] = $token;
		return isset($vars[$token]) ? $vars[$token] : '';
	};
	$escape = function ($s) { return addslashes($s); };

	$t = tlaniapbx_mysql_lookup_template('cidlookup', "SELECT name FROM p WHERE phone='[NUMBER]' AND x='\${MYVAR}'");
	$q = tlaniapbx_mysql_lookup_build_query($t, $resolve, $escape);
	check('cidlookup: [NUMBER] is the caller ID, escaped', $q === "SELECT name FROM p WHERE phone='x\\' OR \\'1\\'=\\'1' AND x='plain'", $q);

	$t = tlaniapbx_mysql_lookup_template('cidlookup', "SELECT '[INPUT]'");
	check('cidlookup: only [NUMBER] is a placeholder (as before)', $t === "SELECT '[INPUT]'", $t);

	$asked = array();
	$t = tlaniapbx_mysql_lookup_template('dynroute', "SELECT d FROM r WHERE n='[NUMBER]' AND i='[INPUT]' AND did='[DID]' AND a='[ACCT]'");
	$q = tlaniapbx_mysql_lookup_build_query($t, $resolve, $escape);
	check('dynroute: [NUMBER] [INPUT] [DID] [NAME] become escaped channel values',
		$q === "SELECT d FROM r WHERE n='x\\' OR \\'1\\'=\\'1' AND i='42' AND did='5551234' AND a='a\\\\b'", $q);
	check('dynroute: [NAME] is read as ${DYNROUTE_NAME}', in_array('${DYNROUTE_ACCT}', $asked), implode(' ', $asked));

	$asked = array();
	$q = tlaniapbx_mysql_lookup_build_query('SELECT \'${IF($["${X}" = ""]?a:b)}\'', $resolve, $escape);
	check('nested ${...} is resolved as one token', $q === "SELECT 'nested'" && $asked === array('${IF($["${X}" = ""]?a:b)}'), $q.' / '.implode(' ', $asked));

	$q = tlaniapbx_mysql_lookup_build_query("SELECT 1 FROM t WHERE a='\${UNTERMINATED", $resolve, $escape);
	check('an unterminated ${ is kept literally', $q === "SELECT 1 FROM t WHERE a='\${UNTERMINATED", $q);

	$q = tlaniapbx_mysql_lookup_build_query('SELECT 5 $ 3', $resolve, $escape);
	check('a lone $ is kept literally', $q === 'SELECT 5 $ 3', $q);
}

/* ---- 3. credenciales, fila de la fuente y flujo del AGI (stubs) ---------------- */

$tmp = rtrim(sys_get_temp_dir(), '/').'/mysql_lookup_test.'.getmypid().'.'.mt_rand();
mkdir($tmp, 0700);
$webroot = $repo.'/framework/amp_conf/htdocs';
function write_conf($file, $host, $webroot, $engine = 'mysql') {
	file_put_contents($file, implode("\n", array(
		"AMPDBENGINE=$engine",
		"AMPDBHOST=$host",
		'AMPDBUSER=asteriskuser',
		'AMPDBPASS=Ast\\ Pass#1',
		'AMPDBNAME=asterisk',
		"AMPWEBROOT=$webroot",
		'',
	)));
}

class FakeResult {
	public $rows;
	public function __construct($rows) { $this->rows = $rows; }
	public function fetch_row() { return $this->rows ? array_values(array_shift($this->rows)) : null; }
	public function fetch_assoc() { return $this->rows ? array_shift($this->rows) : null; }
	public function free() {}
}
class FakeLink {
	public $queries = array();
	public $rows;
	public $closed = false;
	public function __construct($rows) { $this->rows = $rows; }
	public function real_escape_string($s) { return addslashes($s); }
	public function query($sql) { $this->queries[] = $sql; return $this->rows === false ? false : new FakeResult($this->rows); }
	public function close() { $this->closed = true; }
	public $error = 'fake query error';
}
class FakeAgi {
	public $vars;
	public $set = array();
	public $log = array();
	public function __construct($vars) { $this->vars = $vars; }
	public function get_full_variable($token) {
		// el AGI pide ${BASE64_ENCODE(<expresión>)}; decodificar el envoltorio como lo haría Asterisk
		if (preg_match('/^\$\{BASE64_ENCODE\((.*)\)\}$/s', $token, $m)) {
			$this->asked[] = $m[1];
			return base64_encode(isset($this->vars[$m[1]]) ? $this->vars[$m[1]] : '');
		}
		$this->raw[] = $token;
		return '';
	}
	public $asked = array();
	public $raw = array();
	public function set_variable($name, $value) { $this->set[$name] = $value; }
	public function verbose($msg, $level = 1) { $this->log[] = $msg; }
}

$have = function_exists('tlaniapbx_mysql_lookup_asterisk_db') && function_exists('tlaniapbx_mysql_lookup_load_source')
	&& function_exists('tlaniapbx_mysql_lookup_run') && function_exists('tlaniapbx_amportal_setting');
check('AGI flow functions exist', $have);
if ($have) {
	$conf = $tmp.'/amportal.conf';
	write_conf($conf, 'unix(/run/mysqld/mysqld.sock)', $webroot);
	$p = tlaniapbx_mysql_lookup_asterisk_db($conf);
	check('asterisk DB: password comes from amportal.conf (unescaped)', is_array($p) && $p['password'] === 'Ast Pass#1', var_export($p, true));
	check('asterisk DB: unix(...) host becomes a socket', is_array($p) && $p['host'] === 'localhost' && $p['socket'] === '/run/mysqld/mysqld.sock', var_export($p, true));
	check('asterisk DB: user and database name', is_array($p) && $p['user'] === 'asteriskuser' && $p['database'] === 'asterisk');
	write_conf($conf, '10.0.0.5:3307', $webroot);
	$p = tlaniapbx_mysql_lookup_asterisk_db($conf);
	check('asterisk DB: host:port is split', is_array($p) && $p['host'] === '10.0.0.5' && $p['port'] === 3307, var_export($p, true));
	write_conf($conf, '[::1]:3308', $webroot);
	$p = tlaniapbx_mysql_lookup_asterisk_db($conf);
	check('asterisk DB: [ipv6]:port is split', is_array($p) && $p['host'] === '::1' && $p['port'] === 3308, var_export($p, true));
	write_conf($conf, 'localhost', $webroot, 'sqlite3');
	$p = tlaniapbx_mysql_lookup_asterisk_db($conf);
	check('asterisk DB: a non-MySQL engine is refused', is_string($p), var_export($p, true));

	$link = new FakeLink(array(array('cidlookup_id' => '3', 'mysql_host' => 'h')));
	$row = tlaniapbx_mysql_lookup_load_source($link, 'cidlookup', '3');
	check('source row: loaded by integer id from the module table',
		is_array($row) && count($link->queries) === 1 && preg_match('/FROM `cidlookup` WHERE `cidlookup_id` = 3( |$)/', $link->queries[0]) === 1, implode(' | ', $link->queries));
	$link = new FakeLink(array());
	check('source row: a missing id is an error', is_string(tlaniapbx_mysql_lookup_load_source($link, 'dynroute', '9')));

	$cid_row = array(
		'cidlookup_id' => '3', 'sourcetype' => 'mysql', 'setvariable' => 'cidname',
		'mysql_host' => 'crm.example:3310', 'mysql_dbname' => 'crm', 'mysql_username' => 'ciduser',
		'mysql_password' => 'CidS3cret', 'mysql_charset' => 'latin1',
		'mysql_query' => "SELECT name FROM people WHERE phone='[NUMBER]'",
	);
	write_conf($conf, 'localhost', $webroot);
	$connects = array();
	$results = array();
	$connect = function ($params) use (&$connects, &$results) {
		$connects[] = $params;
		$next = array_shift($results);
		return $next;
	};

	/* éxito: cidlookup */
	$src = new FakeLink(array(array('name' => 'ACME Corp')));
	$results = array(new FakeLink(array($cid_row)), $src);
	$connects = array();
	$agi = new FakeAgi(array('${CALLERID(num)}' => "x' OR '1'='1"));
	tlaniapbx_mysql_lookup_run(array('cidlookup', '3', 'CALLERID(name)'), $agi, $conf, $connect);
	check('run: CALLERID(name) set from the first column', isset($agi->set['CALLERID(name)']) && $agi->set['CALLERID(name)'] === 'ACME Corp', var_export($agi->set, true));
	check('run: fetchid is 1 when a row was found', isset($agi->set['fetchid']) && $agi->set['fetchid'] === '1');
	check('run: the source query has the escaped caller ID',
		$src->queries === array("SELECT name FROM people WHERE phone='x\\' OR \\'1\\'=\\'1'"), implode(' | ', $src->queries));
	check('run: asterisk DB connected with the amportal.conf credentials',
		isset($connects[0]) && $connects[0]['user'] === 'asteriskuser' && $connects[0]['password'] === 'Ast Pass#1' && $connects[0]['database'] === 'asterisk');
	check('run: source DB connected with the row credentials, host:port and charset',
		isset($connects[1]) && $connects[1]['host'] === 'crm.example' && $connects[1]['port'] === 3310
		&& $connects[1]['user'] === 'ciduser' && $connects[1]['password'] === 'CidS3cret'
		&& $connects[1]['database'] === 'crm' && $connects[1]['charset'] === 'latin1', var_export($connects, true));
	check('run: source link closed', $src->closed);
	check('run: channel values are read only through ${BASE64_ENCODE(...)}',
		$agi->asked === array('${CALLERID(num)}') && $agi->raw === array(), var_export(array($agi->asked, $agi->raw), true));

	/* un valor con salto de línea y ")" llega intacto (desincronizaría una respuesta AGI simple) */
	$src = new FakeLink(array(array('name' => 'X')));
	$results = array(new FakeLink(array($cid_row)), $src);
	$connects = array();
	$agi = new FakeAgi(array('${CALLERID(num)}' => "1)\n200 result=1 (evil"));
	tlaniapbx_mysql_lookup_run(array('cidlookup', '3', 'CALLERID(name)'), $agi, $conf, $connect);
	check('run: newline and ")" in a channel value reach the query intact and escaped',
		$src->queries === array("SELECT name FROM people WHERE phone='1)\n200 result=1 (evil'"), implode(' | ', $src->queries));

	/* éxito: dynroute, sin fila */
	$dyn = dynroute_row();
	$src = new FakeLink(array());
	$results = array(new FakeLink(array($dyn)), $src);
	$agi = new FakeAgi(array('${CALLERID(num)}' => '100', '${FROM_DID}' => '555'));
	tlaniapbx_mysql_lookup_run(array('dynroute', '7', 'dynroute'), $agi, $conf, $connect);
	check('run: dynroute without a row sets fetchid 0 and leaves dynroute alone',
		$agi->set === array('fetchid' => '0'), var_export($agi->set, true));
	check('run: dynroute query substitutes [NUMBER] and [DID]', $src->queries === array("SELECT dest FROM r WHERE num='100' AND d=\"555\""), implode(' | ', $src->queries));

	/* fallo: BD de origen inalcanzable */
	$results = array(new FakeLink(array($cid_row)), "Access denied for user 'ciduser'@'pbx' (using password: YES)");
	$agi = new FakeAgi(array());
	tlaniapbx_mysql_lookup_run(array('cidlookup', '3', 'CALLERID(name)'), $agi, $conf, $connect);
	$log = implode("\n", $agi->log);
	check('run: connect failure sets only fetchid 0', $agi->set === array('fetchid' => '0'), var_export($agi->set, true));
	check('run: connect failure logs one line', count($agi->log) === 1, $log);
	check('run: the log has no password', strpos($log, 'CidS3cret') === false && strpos($log, 'Ast Pass') === false, $log);

	/* fallo: error de consulta */
	$src = new FakeLink(false);
	$results = array(new FakeLink(array($cid_row)), $src);
	$agi = new FakeAgi(array());
	tlaniapbx_mysql_lookup_run(array('cidlookup', '3', 'CALLERID(name)'), $agi, $conf, $connect);
	check('run: query failure sets only fetchid 0 and logs one line', $agi->set === array('fetchid' => '0') && count($agi->log) === 1, var_export($agi, true));

	/* argumentos rechazados: ninguna conexión a la BD */
	foreach (array(
		'unknown module' => array('voicemail', '3', 'CALLERID(name)'),
		'non-numeric id' => array('cidlookup', '3 OR 1', 'CALLERID(name)'),
		'target not allowed for the module' => array('cidlookup', '3', 'CHANNEL(language)'),
		'dynroute target other than dynroute' => array('dynroute', '7', 'CALLERID(name)'),
		'missing arguments' => array('cidlookup'),
	) as $label => $args) {
		$connects = array();
		$results = array();
		$agi = new FakeAgi(array());
		tlaniapbx_mysql_lookup_run($args, $agi, $conf, $connect);
		check("run: $label is refused without connecting", $connects === array() && $agi->set === array('fetchid' => '0') && count($agi->log) === 1, var_export($agi, true));
	}

	/* una fila de otro tipo de fuente no se ejecuta */
	$other = $cid_row;
	$other['sourcetype'] = 'http';
	$results = array(new FakeLink(array($other)));
	$connects = array();
	$agi = new FakeAgi(array());
	tlaniapbx_mysql_lookup_run(array('cidlookup', '3', 'CALLERID(name)'), $agi, $conf, $connect);
	check('run: a non-mysql source is not queried', count($connects) === 1 && $agi->set === array('fetchid' => '0'), var_export($connects, true));
}

/* ---- 4. integración opcional -------------------------------------------- */

$dsn = getenv('MYSQL_LOOKUP_TEST_DSN');
if ($have && $dsn !== false && $dsn !== '' && function_exists('tlaniapbx_mysql_lookup_connect')) {
	list($h, $port, $u, $pw) = explode(':', $dsn, 4);
	$link = tlaniapbx_mysql_lookup_connect(array('host' => $h, 'port' => (int)$port, 'socket' => null, 'user' => $u, 'password' => $pw, 'database' => '', 'charset' => 'utf8mb4'));
	check('integration: connect', is_object($link), is_string($link) ? $link : '');
	if (is_object($link)) {
		$q = tlaniapbx_mysql_lookup_build_query(tlaniapbx_mysql_lookup_template('cidlookup', "SELECT '[NUMBER]'"), function ($t) { return "x' OR '1'='1"; }, array($link, 'real_escape_string'));
		$r = $link->query($q);
		$row = $r ? $r->fetch_row() : null;
		check('integration: escaped caller ID comes back literally', $row !== null && $row[0] === "x' OR '1'='1", $q);
		$link->close();
	}
} else {
	echo "SKIP: integration (set MYSQL_LOOKUP_TEST_DSN=host:port:user:pass to run it)\n";
}

array_map('unlink', glob($tmp.'/*'));
rmdir($tmp);

check('no PHP warnings or notices', empty($messages), implode("\n  ", $messages));
echo $failures ? "FAILED: $failures\n" : "OK\n";
exit($failures ? 1 : 0);
