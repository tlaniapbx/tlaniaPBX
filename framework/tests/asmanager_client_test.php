<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Cliente AMI de la interfaz web (libraries/php-asmanager.php, clase AGI_AsteriskManager)
 * contra un servidor AMI falso: un script PHP que se escribe en un directorio temporal y se
 * ejecuta con proc_open. Escucha en 127.0.0.1 en un puerto libre, responde según la acción
 * y anota cada petición recibida en un archivo para que la prueba revise los campos enviados.
 *
 * Cubre: conexión y login (éxito y fallo), análisis de respuestas, salida de Command con la
 * primera línea sintética «Privilege: Command», forma heredada «Response: Follows», AstDB
 * (put/get/del/deltree/show y caché), GetVar/SetVar, eventos despachados a los manejadores
 * mientras se espera la respuesta, rechazo de CR/LF en los parámetros, tiempo de espera de
 * lectura, reconexión, Logoff/disconnect, sondas mod_loaded/app_exists/func_exists/chan_exists,
 * Reload, Originate, set_global y los efectos de incluir el archivo desde una función.
 *
 * Uso: php framework/tests/asmanager_client_test.php   (exit 1 si falla)
 */
error_reporting(E_ALL);
ini_set('display_errors', '1');

$lib_file = dirname(__DIR__).'/amp_conf/htdocs/admin/libraries/php-asmanager.php';

/* Modo hijo: incluir la biblioteca desde una función, dos veces, bajo E_ALL. */
if (isset($argv[1]) && $argv[1] === 'include-child') {
	function load_asmanager_twice($file) {
		$bootstrap_settings = array('amportal_conf_initialized' => true);
		$amp_conf = array('ASTETCDIR' => '/nonexistent-etc', 'ASTSPOOLDIR' => '/var/spool/asterisk-x');
		require $file;
		require $file;
		echo 'VARS='.implode(',', array_keys(get_defined_vars()))."\n";
	}
	load_asmanager_twice($argv[2]);
	echo 'SPOOL='.AST_SPOOL_DIR.' TMP='.AST_TMP_DIR.' ETC='.AST_CONFIG_DIR.' PHPAGI='.DEFAULT_PHPAGI_CONFIG."\n";
	echo 'STATE_UP='.AST_STATE_UP.' PRERING='.AST_STATE_PRERING.' AGI_PORT='.AGI_PORT.' DIGITS='.AST_DIGIT_ANY."\n";
	echo 'CLASS='.(class_exists('AGI_AsteriskManager', false) ? 'yes' : 'no')."\n";
	exit(0);
}

$failures = 0;
function check($name, $ok, $detail = '')
{
	global $failures;
	echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
	if (!$ok) $failures++;
}

if (!is_file($lib_file)) {
	check('libraries/php-asmanager.php exists', false, $lib_file);
	exit(1);
}

/* ------------------------------------------------------------------ */
/* Inclusión desde una función: sin avisos, constantes y doble carga.   */
/* ------------------------------------------------------------------ */
$out = (string) shell_exec(escapeshellarg(PHP_BINARY).' -d error_reporting=-1 -d display_errors=1 '
	.escapeshellarg(__FILE__).' include-child '.escapeshellarg($lib_file).' 2>&1');
check('include from a function twice: no warning, notice, deprecation or fatal',
	!preg_match('/Warning|Notice|Deprecated|Fatal/', $out) && strpos($out, 'CLASS=yes') !== false, trim($out));
check('constants: spool from $amp_conf, tmp dir, etc dir and phpagi.conf path',
	strpos($out, 'SPOOL=/var/spool/asterisk-x TMP=/var/spool/asterisk-x/tmp/ ETC=/nonexistent-etc PHPAGI=/nonexistent-etc/phpagi.conf') !== false, trim($out));
check('constants: channel states, AGI port and digit set',
	strpos($out, 'STATE_UP=6 PRERING=9 AGI_PORT=4573 DIGITS=0123456789#*') !== false, trim($out));
check('include leaves no helper variables in the includer scope',
	strpos($out, 'VARS=file,bootstrap_settings,amp_conf'."\n") !== false, trim($out));

/* Biblioteca cargada en este proceso, desde una función como en las pruebas existentes. */
$tmp = sys_get_temp_dir().'/asmanager_client_test_'.getmypid().'_'.mt_rand();
mkdir($tmp, 0700, true);
function load_asmanager_here($file, $etc) {
	$bootstrap_settings = array('amportal_conf_initialized' => true);
	$amp_conf = array('ASTETCDIR' => $etc, 'ASTSPOOLDIR' => '/var/spool/asterisk');
	require_once $file;
}
load_asmanager_here($lib_file, $tmp);

/* ------------------------------------------------------------------ */
/* Servidor AMI falso.                                                  */
/* ------------------------------------------------------------------ */
$server_php = <<<'PHP'
<?php
error_reporting(E_ALL);
$log = $argv[1];
$srv = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
if (!$srv) { fwrite(STDERR, "listen: $errstr\n"); exit(2); }
$name = stream_socket_get_name($srv, false);
echo substr($name, strrpos($name, ':') + 1)."\n";
function out($c, array $lines) { fwrite($c, implode("\r\n", $lines)."\r\n\r\n"); }
function cmd_out($c, $aid, array $lines) {
	$head = array('Response: Success');
	if ($aid !== null) $head[] = 'ActionID: '.$aid;
	$head[] = 'Message: Command output follows';
	foreach ($lines as $l) $head[] = 'Output: '.$l;
	out($c, $head);
}
/* varios clientes a la vez (cada AGI_AsteriskManager de la prueba abre su conexión) */
$clients = array();
$bufs = array();
while (true) {
	$read = array_merge(array($srv), $clients);
	$w = null; $x = null;
	if (@stream_select($read, $w, $x, 600) < 1) continue;
	foreach ($read as $s) {
		if ($s === $srv) {
			$c = @stream_socket_accept($srv, 0);
			if ($c) { fwrite($c, "Asterisk Call Manager/9.0.0\r\n"); $clients[(int) $c] = $c; $bufs[(int) $c] = ''; }
			continue;
		}
		$id = (int) $s;
		$chunk = fread($s, 8192);
		if ($chunk === '' || $chunk === false) {
			if (feof($s)) { fclose($s); unset($clients[$id], $bufs[$id]); }
			continue;
		}
		$bufs[$id] .= $chunk;
		while (isset($bufs[$id]) && ($end = strpos($bufs[$id], "\r\n\r\n")) !== false) {
			$raw = substr($bufs[$id], 0, $end + 4);
			$bufs[$id] = substr($bufs[$id], $end + 4);
			if (!serve($s, $raw, $log)) { fclose($s); unset($clients[$id], $bufs[$id]); }
		}
	}
}
/* atiende una petición; devuelve false para cerrar la conexión */
function serve($c, $raw, $log) {
	static $died_once = false;
	$f = array();
	foreach (explode("\r\n", $raw) as $t) {
		$p = strpos($t, ':');
		if ($p !== false) $f[strtolower(substr($t, 0, $p))] = ltrim(substr($t, $p + 1));
	}
	file_put_contents($log, $raw."=====\n", FILE_APPEND);
	{
		$act = isset($f['action']) ? strtolower($f['action']) : '';
		$aid = isset($f['actionid']) ? $f['actionid'] : null;
		if ($act === 'login') {
			if (isset($f['secret']) && $f['secret'] === 'S3cr3t-xyz') out($c, array('Response: Success', 'Message: Authentication accepted'));
			else out($c, array('Response: Error', 'Message: Authentication failed'));
		} elseif ($act === 'logoff') {
			out($c, array('Response: Goodbye', 'Message: Thanks for all the fish.'));
			return false;
		} elseif ($act === 'getvar') {
			out($c, array('Response: Success', 'Variable: '.$f['variable'], 'Value: val-of-'.$f['variable']));
		} elseif ($act === 'bogus') {
			out($c, array('Response: Error', 'Message: Invalid/unknown command'));
		} elseif ($act === 'command') {
			$cmd = $f['command'];
			if ($cmd === 'core show uptime') cmd_out($c, $aid, array('System uptime: 1 hour', 'Last reload: 5 minutes'));
			elseif ($cmd === 'database show' || $cmd === 'database show ') cmd_out($c, $aid, array(
				'/AMPUSER/100/cidname                              : Alice', '/AMPUSER/100/device : 100',
				'/CW/100                                           : ENABLED', '/URL/home : http://a:b/c', '4 results found.'));
			elseif ($cmd === 'database show CW') cmd_out($c, $aid, array('/CW/100 : ENABLED', '1 results found.'));
			elseif ($cmd === 'database get CW 100') cmd_out($c, $aid, array('Value: ENABLED'));
			elseif ($cmd === 'database get AMPUSER/100 empty') cmd_out($c, $aid, array('Value: '));
			elseif (strpos($cmd, 'database get ') === 0) cmd_out($c, $aid, array('Database entry not found.'));
			elseif (strpos($cmd, 'database put ') === 0) cmd_out($c, $aid, array('Updated database successfully'));
			elseif ($cmd === 'database del CW 100') cmd_out($c, $aid, array('Database entry removed.'));
			elseif (strpos($cmd, 'database del ') === 0) cmd_out($c, $aid, array('Database entry does not exist.'));
			elseif (strpos($cmd, 'database deltree ') === 0) cmd_out($c, $aid, array('2 database entries removed.'));
			elseif ($cmd === 'module show like chan_pjsip.so') cmd_out($c, $aid, array('Module  Description  Use Count  Status  Support Level', 'chan_pjsip.so  PJSIP Channel Driver  0  Running  core', '1 modules loaded'));
			elseif ($cmd === 'module show like many') cmd_out($c, $aid, array('11 modules loaded'));
			elseif (strpos($cmd, 'module show like ') === 0) cmd_out($c, $aid, array('Module  Description', '0 modules loaded'));
			elseif ($cmd === 'core show applications like MeetMe') cmd_out($c, $aid, array('    -= Matching Asterisk Applications =-', '          MeetMe: MeetMe conference bridge.', '    -= 1 Applications Matching =-'));
			elseif (strpos($cmd, 'core show applications like ') === 0) cmd_out($c, $aid, array('    -= Matching Asterisk Applications =-', '    -= 0 Applications Matching =-'));
			elseif ($cmd === 'core show function CALLERID') cmd_out($c, $aid, array('  -= Info about function \'CALLERID\' =- '));
			elseif (strpos($cmd, 'core show function ') === 0) cmd_out($c, $aid, array('No function by that name registered.'));
			elseif ($cmd === 'core show channeltype PJSIP') cmd_out($c, $aid, array('-- Info about channel driver: PJSIP --'));
			elseif (strpos($cmd, 'core show channeltype ') === 0) cmd_out($c, $aid, array('Zap is not a registered channel driver.'));
			elseif ($cmd === 'legacy') fwrite($c, "Response: Follows\r\nPrivilege: Command\r\nline one\r\nline two\r\n--END COMMAND--\r\n\r\n");
			elseif ($cmd === 'with events') {
				out($c, array('Event: PeerStatus', 'Privilege: system,all', 'Peer: PJSIP/100', 'PeerStatus: Reachable'));
				out($c, array('Event: FullyBooted', 'Status: Fully Booted'));
				cmd_out($c, $aid, array('done'));
			} elseif ($cmd === 'silent') { /* sin respuesta */ }
			elseif ($cmd === 'empty') out($c, array('Response: Success', 'Message: Command output follows'));
			elseif ($cmd === 'die once') {
				if (!$died_once) { $died_once = true; return false; }
				cmd_out($c, $aid, array('ok after reconnect'));
			} else cmd_out($c, $aid, array('ok: '.$cmd));
		} else {
			$head = array('Response: Success');
			if ($aid !== null) $head[] = 'ActionID: '.$aid;
			$head[] = 'Message: Ack '.$f['action'];
			out($c, $head);
		}
	}
	return true;
}
PHP;
file_put_contents($tmp.'/fake_ami.php', $server_php);
$logf = $tmp.'/requests.log';
touch($logf);
$proc = proc_open(array(PHP_BINARY, $tmp.'/fake_ami.php', $logf),
	array(0 => array('pipe', 'r'), 1 => array('pipe', 'w'), 2 => array('file', $tmp.'/server.err', 'w')), $pipes);
$port = $proc ? (int) trim((string) fgets($pipes[1])) : 0;
register_shutdown_function(function () use ($proc, $pipes, $tmp) {
	if (is_resource($proc)) {
		proc_terminate($proc);
		foreach ($pipes as $p) { if (is_resource($p)) fclose($p); }
		proc_close($proc);
	}
	foreach (glob($tmp.'/*') as $f) { @unlink($f); }
	@rmdir($tmp);
});
check('fake AMI server listens on a free local port', $port > 0, (string) @file_get_contents($tmp.'/server.err'));
if ($port <= 0) exit(1);

function requests()
{
	global $logf;
	clearstatcache();
	$parts = explode("=====\n", (string) file_get_contents($logf));
	array_pop($parts);
	return $parts;
}
function last_request()
{
	$r = requests();
	return $r ? end($r) : '';
}
function client($extra = array())
{
	global $port;
	return new AGI_AsteriskManager(null, array_merge(array('server' => '127.0.0.1', 'port' => (string) $port,
		'username' => 'admin', 'secret' => 'S3cr3t-xyz'), $extra));
}
class PagiLogStub
{
	public $lines = array();
	public function conlog($msg, $level = 1) { $this->lines[] = $level.':'.$msg; }
}

/* ------------------------------------------------------------------ */
/* Constructor.                                                         */
/* ------------------------------------------------------------------ */
$d = new AGI_AsteriskManager();
check('constructor defaults: localhost:5038, phpagi/phpagi, 2 reconnects, no caching',
	$d->config['asmanager']['server'] === 'localhost' && (int) $d->config['asmanager']['port'] === 5038
	&& $d->config['asmanager']['username'] === 'phpagi' && $d->config['asmanager']['secret'] === 'phpagi'
	&& $d->reconnects === 2 && $d->useCaching === false && $d->log_level === false && $d->socket === null,
	var_export($d->config, true));
file_put_contents($tmp.'/ami.ini', "[asmanager]\nserver = 10.0.0.1\nport = 5039\nusername = u1\nsecret = \"p;a#s=s\"\nlog_level = 4\nreconnects = 5\n");
$d = new AGI_AsteriskManager($tmp.'/ami.ini', array('username' => 'u2'));
check('constructor reads the ini file, options override it',
	$d->config['asmanager']['server'] === '10.0.0.1' && $d->config['asmanager']['username'] === 'u2'
	&& $d->config['asmanager']['secret'] === 'p;a#s=s' && (int) $d->log_level === 4 && (int) $d->reconnects === 5,
	var_export($d->config, true));

/* ------------------------------------------------------------------ */
/* Conexión y login.                                                    */
/* ------------------------------------------------------------------ */
$bad = client(array('secret' => 'wrong'));
$pl = new PagiLogStub();
$bad->pagi = $pl;
check('login with a bad secret: connect() returns false', $bad->connect() === false);
check('failed login leaves no socket', $bad->socket === false && $bad->connected() === false, var_export($bad->socket, true));
check('a failed login logs through pagi->conlog()', count($pl->lines) > 0);

$m = client(array('log_level' => 10));
$pl = new PagiLogStub();
$m->pagi = $pl;
check('login with the right secret: connect() returns true', $m->connect() === true);
check('connected() is true after login', $m->connected() === true);
check('server and port taken from the configuration', $m->server === '127.0.0.1' && $m->port === $port, var_export(array($m->server, $m->port), true));
$login = last_request();
check('login request: Action login, Username, Secret and Events on',
	strpos($login, "Action: login\r\n") === 0 && strpos($login, "Username: admin\r\n") !== false
	&& strpos($login, "Secret: S3cr3t-xyz\r\n") !== false && strpos($login, "Events: on\r\n") !== false, $login);
check('request framing ends with an empty CRLF line', substr($login, -4) === "\r\n\r\n", var_export(substr($login, -6), true));
check('log() never contains the AMI secret',
	count($pl->lines) > 0 && strpos(implode("\n", $pl->lines), 'S3cr3t-xyz') === false, implode("\n", $pl->lines));

$e = client();
check('connect("127.0.0.1:") with an empty port fails without TypeError', $e->connect('127.0.0.1:', 'admin', 'S3cr3t-xyz', 'off') === false && $e->socket === false);
$e2 = client();
check('connect("host:port", user, secret, "off") stores the values and sends Events off',
	$e2->connect('127.0.0.1:'.$port, 'admin', 'S3cr3t-xyz', 'off') === true && $e2->events === 'off'
	&& strpos(last_request(), "Events: off\r\n") !== false, last_request());
$e2->disconnect();

/* ------------------------------------------------------------------ */
/* send_request y Command.                                              */
/* ------------------------------------------------------------------ */
$r = $m->send_request('Command', array('Command' => 'core show uptime'));
check('Command (modern framing): data starts with the synthetic Privilege line',
	is_array($r) && isset($r['data']) && $r['data'] === "Privilege: Command\nSystem uptime: 1 hour\nLast reload: 5 minutes\n",
	var_export($r, true));
check('Command response keeps Response and Message, no Output key',
	is_array($r) && $r['Response'] === 'Success' && $r['Message'] === 'Command output follows' && !isset($r['Output']), var_export($r, true));
$r = $m->Command('core show uptime', 'abc');
check('Command with ActionID: every Output line is kept in data',
	is_array($r) && $r['data'] === "Privilege: Command\nSystem uptime: 1 hour\nLast reload: 5 minutes\n" && $r['ActionID'] === 'abc'
	&& strpos(last_request(), "ActionID: abc\r\n") !== false, var_export($r, true));
$r = $m->send_request('Command', array('Command' => 'legacy'));
check('Command (legacy "Response: Follows" framing): raw body up to --END',
	is_array($r) && $r['Response'] === 'Follows' && $r['data'] === "Privilege: Command\r\nline one\r\nline two\r\n", var_export($r, true));
$r = $m->send_request('Command', array('Command' => 'empty'));
check('Command without output: data is only the Privilege line',
	is_array($r) && $r['data'] === "Privilege: Command\n", var_export($r, true));
$r = $m->send_request('Bogus');
check('error response returned as an array', is_array($r) && $r['Response'] === 'Error' && $r['Message'] === 'Invalid/unknown command', var_export($r, true));
$r = $m->send_request('PJSIPNotify', array('Endpoint' => '100', 'Variable' => array('Event' => 'check-sync', 'X' => 'y')));
check('array parameter expands to one Key: k=v line per element',
	strpos(last_request(), "Action: PJSIPNotify\r\nEndpoint: 100\r\nVariable: Event=check-sync\r\nVariable: X=y\r\n\r\n") === 0
	&& is_array($r) && $r['Message'] === 'Ack PJSIPNotify', last_request());
$m->send_request('DPMALicenseStatus');
check('action name is sent exactly as given', strpos(last_request(), "Action: DPMALicenseStatus\r\n") === 0, last_request());

/* ------------------------------------------------------------------ */
/* Rechazo de CR/LF (inyección de cabeceras AMI).                       */
/* ------------------------------------------------------------------ */
$before = count(requests());
$r1 = $m->send_request('Command', array('Command' => "core show uptime\r\nAction: Originate"));
$r2 = $m->send_request('Command', array("Command\nX" => 'core show uptime'));
$r3 = $m->send_request("Ping\r\nAction: Hangup");
$r4 = $m->send_request('Originate', array('Variable' => array('A' => "1\nAction: Hangup")));
$r5 = $m->database_put('CW', '100', "ENABLED\r\nAction: Hangup");
check('CR/LF in value, key, action or array element: nothing is sent', count(requests()) === $before, implode("=====\n", array_slice(requests(), $before)));
check('CR/LF refusal returns an AMI-style error array',
	is_array($r1) && $r1['Response'] === 'Error' && is_array($r2) && $r2['Response'] === 'Error'
	&& is_array($r3) && $r3['Response'] === 'Error' && is_array($r4) && $r4['Response'] === 'Error'
	&& isset($r1['Message']) && $r1['Message'] !== '', var_export($r1, true));
check('CR/LF refusal keeps the connection open and database_put() false', $m->connected() && $r5 === false);

/* ------------------------------------------------------------------ */
/* Eventos.                                                             */
/* ------------------------------------------------------------------ */
class EventSink
{
	public $calls = array();
	public function on($event, $params, $server, $port) { $this->calls[] = array($event, $params, $server, $port); return 'method'; }
}
$sink = new EventSink();
$all = array();
check('add_event_handler() returns true', $m->add_event_handler('PeerStatus', array($sink, 'on')) === true);
$m->add_event_handler('*', function ($event, $params) use (&$all) { $all[] = $event; return 'star'; });
$m->add_event_handler('peerstatus', 'no_such_function_xyz');
$r = $m->Command('with events');
check('events before the response do not replace it', is_array($r) && $r['data'] === "Privilege: Command\ndone\n", var_export($r, true));
check('specific handler called with (lowercased name, params, server, port)',
	count($sink->calls) === 1 && $sink->calls[0][0] === 'peerstatus' && $sink->calls[0][1]['Peer'] === 'PJSIP/100'
	&& $sink->calls[0][2] === '127.0.0.1' && $sink->calls[0][3] === $port, var_export($sink->calls, true));
check('"*" handler sees every event in order', $all === array('peerstatus', 'fullybooted'), var_export($all, true));
check('process_event() returns the last handler value, false when none ran',
	$m->process_event(array('Event' => 'PeerStatus')) === 'star' && client()->process_event(array('Event' => 'X')) === false);

/* ------------------------------------------------------------------ */
/* AstDB.                                                               */
/* ------------------------------------------------------------------ */
$show = $m->database_show();
check('database_show(): keys with leading slash, trimmed values, trailer dropped, colon in value kept',
	$show === array('/AMPUSER/100/cidname' => 'Alice', '/AMPUSER/100/device' => '100', '/CW/100' => 'ENABLED', '/URL/home' => 'http://a:b/c'),
	var_export($show, true));
check('database_show() with family', $m->database_show('CW') === array('/CW/100' => 'ENABLED'));
check('database_put() returns true on success', $m->database_put('CW', '100', 'ENABLED') === true);
check('database_put() command', strpos(last_request(), "Command: database put CW 100 ENABLED\r\n") !== false, last_request());
$m->database_put('AMP USER', 'my key', 'two words');
check('database_put(): spaces in family/key become slashes, value raw', strpos(last_request(), "Command: database put AMP/USER my/key two words\r\n") !== false, last_request());
$m->database_put('CW', '100', '');
check('database_put() of an empty value sends ""', strpos(last_request(), "Command: database put CW 100 \"\"\r\n") !== false, last_request());
check('database_get() returns the value', $m->database_get('CW', '100') === 'ENABLED');
check('database_get() of an empty stored value returns ""', $m->database_get('AMPUSER/100', 'empty') === '');
check('database_get() of a missing key returns false', $m->database_get('CW', '999') === false);
check('database_del() true when removed, false otherwise', $m->database_del('CW', '100') === true && $m->database_del('CW', '999') === false);
check('database_deltree() true when removed', $m->database_deltree('AMP USER') === true
	&& strpos(last_request(), "Command: database deltree AMP/USER\r\n") !== false, last_request());

$c = client(array('cachemode' => true));
$c->connect();
check('cachemode option enables caching', $c->useCaching == true);
$n = count(requests());
check('cached database_get() loads the whole DB once', $c->database_get('CW', '100') === 'ENABLED'
	&& strpos(last_request(), "Command: database show \r\n") !== false, last_request());
check('cached database_get() of a missing key is false without a CLI call', $c->database_get('CW', '999') === false && count(requests()) === $n + 1);
check('cached database_show(family) filters by prefix',
	$c->database_show('AMPUSER') === array('/AMPUSER/100/cidname' => 'Alice', '/AMPUSER/100/device' => '100') && count(requests()) === $n + 1);
check('cached database_show(exact key)', $c->database_show('CW/100') === array('/CW/100' => 'ENABLED'));
$c->database_put('CW', '200', 'ENABLED');
check('database_put() updates the cache', $c->database_get('CW', '200') === 'ENABLED');
$c->database_deltree('AMPUSER');
check('database_deltree() removes the subtree from the cache', $c->database_show('AMPUSER') === array(), var_export($c->database_show('AMPUSER'), true));
$c->database_del('CW', '100');
check('database_del() removes the key from the cache', $c->database_get('CW', '100') === false);
$c->disconnect();

/* ------------------------------------------------------------------ */
/* Sondas, variables y acciones.                                        */
/* ------------------------------------------------------------------ */
check('mod_loaded(): "1 modules loaded" is true', $m->mod_loaded('chan_pjsip.so') === true);
check('mod_loaded(): 0 or 11 modules is false', $m->mod_loaded('chan_xyz.so') === false && $m->mod_loaded('many') === false);
check('app_exists()', $m->app_exists('MeetMe') === true && $m->app_exists('nope') === false);
check('func_exists()', $m->func_exists('CALLERID') === true && $m->func_exists('NOPE') === false);
check('chan_exists()', $m->chan_exists('PJSIP') === true && $m->chan_exists('Zap') === false);

$r = $m->GetVar('PJSIP/100-0001', 'FOO', '77');
check('GetVar(): Response and Value, Channel/Variable/ActionID sent',
	is_array($r) && $r['Response'] === 'Success' && $r['Value'] === 'val-of-FOO'
	&& strpos(last_request(), "Action: GetVar\r\nChannel: PJSIP/100-0001\r\nVariable: FOO\r\nActionID: 77\r\n") === 0, last_request());
$m->SetVar('PJSIP/100-0001', 'REC', 'yes');
check('SetVar() fields', strpos(last_request(), "Action: SetVar\r\nChannel: PJSIP/100-0001\r\nVariable: REC\r\nValue: yes\r\n") === 0, last_request());
$r = $m->Reload();
check('Reload() without arguments sends no Module/ActionID', last_request() === "Action: Reload\r\n\r\n" && is_array($r) && $r['Response'] === 'Success', last_request());
$m->Reload('res_pjsip.so', '9');
check('Reload(module, actionid)', strpos(last_request(), "Module: res_pjsip.so\r\n") !== false && strpos(last_request(), "ActionID: 9\r\n") !== false, last_request());
$m->Originate('Local/100@from-internal', '200', 'from-internal', '1', '', '"Cb" <100>', '', '', '', '');
check('Originate() with 10 positional arguments maps the non-empty ones',
	last_request() === "Action: Originate\r\nChannel: Local/100@from-internal\r\nExten: 200\r\nContext: from-internal\r\nPriority: 1\r\nCallerID: \"Cb\" <100>\r\n\r\n", last_request());
$m->Originate(array('Channel' => 'PJSIP/100', 'Application' => 'Playback', 'Data' => 'beep', 'Variable' => array('A' => '1', 'B' => '2')));
check('Originate() with an array passes the fields through',
	last_request() === "Action: Originate\r\nChannel: PJSIP/100\r\nApplication: Playback\r\nData: beep\r\nVariable: A=1\r\nVariable: B=2\r\n\r\n", last_request());
$n = count(requests());
check('Originate() with a non-array first argument and fewer arguments returns false', $m->Originate('PJSIP/100') === false && count(requests()) === $n);
$m->mixmonitor(' PJSIP/100-1 ', ' /tmp/r.wav ', 'a', 'cmd x', '5');
check('mixmonitor() CLI string', strpos(last_request(), "Command: mixmonitor start PJSIP/100-1 /tmp/r.wav,a,cmd x\r\n") !== false, last_request());
check('mixmonitor()/stopmixmonitor() without channel return false', $m->mixmonitor('', 'f') === false && $m->stopmixmonitor('') === false);
$m->stopmixmonitor('PJSIP/100-1');
check('stopmixmonitor() CLI string', strpos(last_request(), "Command: mixmonitor stop PJSIP/100-1\r\n") !== false, last_request());
$r = $m->set_global('DEVICE_STATE(Custom:DND100)', 'BUSY');
check('set_global() uses "dialplan set global" by default',
	strpos(last_request(), "Command: dialplan set global DEVICE_STATE(Custom:DND100) BUSY\r\n") !== false && is_array($r), last_request());
$m->MessageSend('pjsip:100', 'sip:200@x', 'hola', 'A=1');
check('MessageSend() sends Base64Body', strpos(last_request(), "Base64Body: ".base64_encode('hola')."\r\n") !== false, last_request());
$m->QueueAdd('400', 'PJSIP/100', 0);
check('QueueAdd() omits a zero penalty', last_request() === "Action: QueueAdd\r\nQueue: 400\r\nInterface: PJSIP/100\r\n\r\n", last_request());
$m->ChangeMonitor('PJSIP/100', 'f');
check('ChangeMonitor() sends the correctly spelled action', strpos(last_request(), "Action: ChangeMonitor\r\n") === 0, last_request());
check('thin wrappers return the response array',
	is_array($m->Ping()) && is_array($m->Hangup('PJSIP/1')) && is_array($m->Status('PJSIP/1')) && is_array($m->SIPpeers())
	&& is_array($m->ZapHangup()) && is_array($m->Events('off')) && $m->events === 'off');

/* ------------------------------------------------------------------ */
/* Tiempo de espera de lectura y reconexión.                            */
/* ------------------------------------------------------------------ */
$t = client();
$t->read_timeout = 1;
$t->connect();
$t0 = microtime(true);
$w = $t->wait_response(true);
check('wait_response(true) with nothing pending returns array() after the read timeout and keeps the socket',
	$w === array() && $t->connected() && microtime(true) - $t0 < 3, var_export($w, true));
$t0 = microtime(true);
$r = $t->send_request('Command', array('Command' => 'silent'), false);
$el = microtime(true) - $t0;
check('silent server: send_request() returns false within the read timeout', $r === false && $el >= 0.9 && $el < 3, var_export($r, true).' '.$el);
check('after a read timeout the socket is closed', $t->socket === false);
$r = $t->Command('die once');
check('dropped connection: send_request() reconnects and resends', is_array($r) && $r['data'] === "Privilege: Command\nok after reconnect\n", var_export($r, true));

/* ------------------------------------------------------------------ */
/* Desconexión.                                                         */
/* ------------------------------------------------------------------ */
$m->disconnect();
check('disconnect() sends Logoff', last_request() === "Action: Logoff\r\n\r\n", last_request());
check('disconnect() leaves socket exactly false', $m->socket === false && $m->connected() === false);
$m->disconnect();
check('disconnect() is safe to repeat', $m->socket === false);
$m->reconnects = 0;
check('with no connection and no retries: Command() false, probes false, database_show() array(), database_get() false',
	$m->Command('core show uptime') === false && $m->mod_loaded('chan_pjsip.so') === false && $m->app_exists('MeetMe') === false
	&& $m->func_exists('CALLERID') === false && $m->database_show() === array() && $m->database_get('CW', '100') === false
	&& $m->database_put('CW', '1', 'x') === false);

// Metadatos de licencia: el archivo ya no es código de terceros GPL-2.0-only.
$repo = dirname(__DIR__, 2);
$rel = 'framework/amp_conf/htdocs/admin/libraries/php-asmanager.php';
check('REUSE.toml does not annotate php-asmanager.php as third-party code', strpos((string)@file_get_contents($repo.'/REUSE.toml'), '"'.$rel.'"') === false);
check('debian/copyright does not list php-asmanager.php', strpos((string)@file_get_contents($repo.'/debian/copyright'), $rel) === false);
check('THIRD_PARTY.md does not list php-asmanager', strpos((string)@file_get_contents($repo.'/THIRD_PARTY.md'), 'php-asmanager (') === false);

echo $failures ? "\n$failures FAILED\n" : "\nALL PASS\n";
exit($failures ? 1 : 0);
