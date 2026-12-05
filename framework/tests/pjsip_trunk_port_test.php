<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Prueba de regresión del "SIP Server Port" de troncales PJSIP (hallado por el escenario de misión I,
 * 2026-11-16). El formulario de troncal guarda una palabra clave `port`, pero
 * core_conf::generate_pjsip_additional() la ignoraba, así que toda troncal PJSIP se
 * marcaba por 5060: una troncal con server=172.31.0.50 port=15070 producía
 * "contact=sip:172.31.0.50".
 *
 * Uso: php -d error_reporting=-1 framework/tests/pjsip_trunk_port_test.php
 * Imprime una línea PASS/FAIL por cada aserción; termina con código 1 si alguna aserción falla.
 */
error_reporting(E_ALL);
$php_messages = 0;
set_error_handler(function ($errno, $errstr, $errfile, $errline) {
	fwrite(STDERR, "PHP message: $errstr at $errfile:$errline\n");
	$GLOBALS['php_messages']++;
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
$repo = dirname(__DIR__, 2);
define('TLANIAPBX_IS_AUTH', true);
function engine_getinfo($force_read = false) { return array('engine' => 'asterisk', 'version' => '24.0.0'); }
require $repo.'/framework/amp_conf/htdocs/admin/libraries/utility.functions.php';
require $repo.'/framework/amp_conf/htdocs/admin/libraries/extensions.class.php';
require $repo.'/core/functions.inc.php';
if (!defined('DB_FETCHMODE_ASSOC')) {
	define('DB_FETCHMODE_ASSOC', 2);
}
if (!class_exists('DB')) {
	class DB { public static function IsError($r) { return false; } }
}

/* PEAR DB falso: la consulta de troncal devuelve las filas de palabras clave de $GLOBALS['rows']. */
class FakeTrunkDb {
	public function getAll($sql, $mode = null) {
		// solo la consulta de palabras clave de troncal; las consultas de dispositivo/endpoint no reciben filas
		return strpos($sql, 'FROM trunks') !== false ? $GLOBALS['rows'] : array();
	}
	public function getOne($sql) { return null; }
	public function getRow($sql, $mode = null) { return array(); }
	public function getCol($sql, $col = 0) { return array(); }
	public function query($sql) { return true; }
	public function IsError($r) { return false; }
	public function escapeSimple($s) { return addslashes($s); }
}
$db = new FakeTrunkDb();
function sql($q, $type = 'query', $mode = null) { return $type === 'getOne' ? null : array(); }
$amp_conf = array('AMPDBENGINE' => 'mysql');

function trunk_conf($id, array $kv) {
	$GLOBALS['rows'] = array();
	foreach ($kv as $k => $v) {
		$GLOBALS['rows'][] = array('channelid' => $id, 'keyword' => $k, 'data' => $v);
	}
	$c = new core_conf();
	return $c->generate_pjsip_additional('24.0.0');
}
function section($conf, $name, $type) {
	return preg_match('/^\['.preg_quote($name, '/').'\]\ntype='.$type.'\n(.*?)\n\n/ms', $conf, $m) ? $m[1] : '';
}

$base = array('authentication' => 'none', 'registration' => 'none', 'server' => '172.31.0.50', 'context' => 'from-trunk');

$conf = trunk_conf('t1', $base + array('port' => '15070'));
check('aor contact uses the configured port', strpos(section($conf, 't1', 'aor'), 'contact=sip:172.31.0.50:15070') !== false, section($conf, 't1', 'aor'));
check('identify still matches the bare host (no port)', strpos(section($conf, 't1', 'identify'), 'match=172.31.0.50') !== false
	&& strpos(section($conf, 't1', 'identify'), ':15070') === false, section($conf, 't1', 'identify'));

$conf = trunk_conf('t2', $base + array('port' => '5060'));
check('default port 5060 leaves the contact unchanged', strpos(section($conf, 't2', 'aor'), "contact=sip:172.31.0.50\n") !== false
	|| preg_match('/contact=sip:172\.31\.0\.50$/m', section($conf, 't2', 'aor')), section($conf, 't2', 'aor'));

$conf = trunk_conf('t3', $base);
check('no port keyword keeps the old contact', preg_match('/contact=sip:172\.31\.0\.50$/m', section($conf, 't3', 'aor')) === 1, section($conf, 't3', 'aor'));

$conf = trunk_conf('t4', array('server' => '172.31.0.50:15070', 'port' => '9999') + $base);
check('a port already written in server wins (no double port)', preg_match('/contact=sip:172\.31\.0\.50:15070$/m', section($conf, 't4', 'aor')) === 1, section($conf, 't4', 'aor'));

$conf = trunk_conf('t5', array('registration' => 'send', 'authentication' => 'outbound', 'username' => 'acct', 'secret' => 'x',
	'server' => 'sip.example.com', 'port' => '5080', 'context' => 'from-trunk'));
$reg = section($conf, 't5', 'registration');
check('registration server_uri uses the port', strpos($reg, 'server_uri=sip:sip.example.com:5080') !== false, $reg);
check('registration client_uri keeps the bare domain', strpos($reg, 'client_uri=sip:acct@sip.example.com') !== false
	&& strpos($reg, 'client_uri=sip:acct@sip.example.com:') === false, $reg);
check('outbound contact with user uses the port', strpos(section($conf, 't5', 'aor'), 'contact=sip:acct@sip.example.com:5080') !== false, section($conf, 't5', 'aor'));

$conf = trunk_conf('t6', array('server' => '2001:db8::10', 'port' => '5070') + $base);
check('bare IPv6 server gets brackets before the port', preg_match('/contact=sip:\[2001:db8::10\]:5070$/m', section($conf, 't6', 'aor')) === 1, section($conf, 't6', 'aor'));

$conf = trunk_conf('t7', $base + array('port' => '15070;x'));
check('a non-numeric port is ignored', preg_match('/contact=sip:172\.31\.0\.50$/m', section($conf, 't7', 'aor')) === 1, section($conf, 't7', 'aor'));

/* Endurecimiento (2026-11-16, aprobado por el usuario): un endpoint de troncal sin autenticación
 * entrante también se identificaba por nombre de usuario (endpoint_identifier_order
 * ip,username,anonymous), así que un INVITE desde cualquier IP con From: <nombre de troncal>
 * entraba a from-trunk (escenario de misión J). Tales endpoints se identifican solo por IP. */
foreach (array('none', 'outbound') as $a) {
	$conf = trunk_conf("ta-$a", array('authentication' => $a, 'registration' => 'none', 'server' => '198.51.100.7', 'context' => 'from-trunk'));
	check("authentication=$a: endpoint identified by IP only", strpos(section($conf, "ta-$a", 'endpoint'), 'identify_by=ip') !== false, section($conf, "ta-$a", 'endpoint'));
}
foreach (array('inbound', 'both') as $a) {
	$conf = trunk_conf("ta-$a", array('authentication' => $a, 'registration' => 'none', 'server' => '198.51.100.7', 'context' => 'from-trunk', 'secret' => 'x'));
	check("authentication=$a: identification unchanged (inbound auth required)", strpos(section($conf, "ta-$a", 'endpoint'), 'identify_by') === false, section($conf, "ta-$a", 'endpoint'));
}

/* Una troncal a la que el dispositivo se registra (registration=receive, authentication=inbound,
 * p. ej. un Grandstream GXW410x) no tiene servidor: sin sección identify vacía, que
 * Asterisk rechaza ("Identify 'x' is not configured to match anything"). */
$conf = trunk_conf('gw', array('authentication' => 'inbound', 'registration' => 'receive', 'server' => '',
	'username' => 'gw', 'secret' => 'x', 'context' => 'from-pstn'));
check('receive trunk without server: no identify section', strpos($conf, "[gw]\ntype=identify") === false, $conf);
check('receive trunk without server: endpoint, aor and auth still generated',
	section($conf, 'gw', 'endpoint') !== '' && section($conf, 'gw', 'aor') !== '' && section($conf, 'gw', 'auth') !== '', $conf);
$conf = trunk_conf('gw2', array('authentication' => 'inbound', 'registration' => 'receive', 'server' => '',
	'match' => '192.0.2.10', 'username' => 'gw2', 'secret' => 'x', 'context' => 'from-pstn'));
check('receive trunk with an explicit match keeps its identify', strpos(section($conf, 'gw2', 'identify'), 'match=192.0.2.10') !== false, $conf);

/* Falla de validación beta1 (2026-12-05): con «Registration: Receive» la página de troncales
 * deshabilita el campo del servidor, así que el formulario no envía `server` y la base no guarda
 * esa palabra clave. El generador solo recorría las troncales con `server`, por lo que
 * «Match (Permit)» quedaba guardado pero sin sección identify («pjsip show identifies» vacío). */
$conf = trunk_conf('gw3', array('authentication' => 'inbound', 'registration' => 'receive',
	'match' => '172.16.20.160', 'username' => 'gw3', 'secret' => 'x', 'context' => 'from-pstn'));
check('receive trunk with no server keyword: identify points to the trunk endpoint',
	preg_match('/^endpoint=gw3$/m', section($conf, 'gw3', 'identify')) === 1, $conf);
check('receive trunk with no server keyword: identify matches the gateway IP',
	preg_match('/^match=172\.16\.20\.160$/m', section($conf, 'gw3', 'identify')) === 1, $conf);
$conf = trunk_conf('gw4', array('authentication' => 'inbound', 'registration' => 'receive',
	'match' => '  ', 'username' => 'gw4', 'secret' => 'x', 'context' => 'from-pstn'));
check('receive trunk with no server keyword and blank match: no identify section', strpos($conf, "[gw4]\ntype=identify") === false, $conf);

/* Una troncal con servidor conserva exactamente su identify anterior. */
$conf = trunk_conf('t8', $base);
check('trunk with server: identify output unchanged',
	strpos($conf, "[t8]\ntype=identify\nendpoint=t8\nmatch=172.31.0.50\n\n") !== false, $conf);
$conf = trunk_conf('t9', $base + array('match' => '198.51.100.0/24'));
check('trunk with server and match: identify output unchanged',
	strpos($conf, "[t9]\ntype=identify\nendpoint=t9\nmatch=198.51.100.0/24\n\n") !== false, $conf);

check('no PHP warnings/notices/deprecations', $php_messages === 0, "$php_messages message(s)");
echo $failures ? "FAILED: $failures\n" : "ALL PASS\n";
exit($failures ? 1 : 0);
