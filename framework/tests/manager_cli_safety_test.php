<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Pruebas deterministas de las correcciones de seguridad de manager y asterisk-cli
 * (SEC-4: interpolación SQL + secreto reflejado en HTML, SEC-5: inyección de comandos
 * AMI):
 *  - manager_get()/manager_del() deben enviar el nombre del manager a la capa de BD
 *    como parámetro enlazado (marcadores ? de PEAR DB, como ya hace manager_add()),
 *    nunca interpolado en la cadena SQL;
 *  - manager_html_escape() y el hook de phpagiconf deben escapar a HTML el
 *    nombre/secreto del manager (ENT_QUOTES) en cada punto de salida;
 *  - las entradas deny/permit de page.manager.php deben pasar los valores guardados
 *    por manager_html_escape() para que no puedan salirse del atributo
 *    value="";
 *  - cli_sanitize_command()/cli_runcommand() deben eliminar CR/LF para que no se puedan
 *    encadenar acciones AMI adicionales mediante la acción Command.
 *
 * Las dependencias de BD y AMI se sustituyen por registradores. La BD falsa
 * renderiza los marcadores ? exactamente como executeEmulateQuery() /
 * quoteSmart() de PEAR DB para parámetros de cadena (comillas duplicadas, envueltos en '...'), de modo que
 * el SQL renderizado muestra lo que la base de datos ejecutaría realmente. No se necesita
 * base de datos ni Asterisk.
 *
 * Uso: php -d error_reporting=-1 framework/tests/manager_cli_safety_test.php
 * Imprime una línea PASS/FAIL por cada aserción; termina con código 1 si alguna aserción falla.
 */

error_reporting(E_ALL);

$libraries = __DIR__.'/../amp_conf/htdocs/admin/libraries';
set_include_path($libraries.'/pear'.PATH_SEPARATOR.get_include_path());
require_once 'DB.php'; // PEAR DB incluido: DB::IsError(), DB_FETCHMODE_ASSOC

$php_messages = 0;
set_error_handler(function ($errno, $errstr, $errfile, $errline) {
	fwrite(STDERR, "PHP message: $errstr at $errfile:$errline\n");
	$GLOBALS['php_messages']++;
	return true;
});

if (!function_exists('__')) {
	function __($s) { return $s; }
}
// Doble de prueba del ayudante sql() del framework (libraries/sql.functions.php):
// paso directo sin cambios para poder observar manager_del() a través de él.
if (!function_exists('sql')) {
	function sql($sql, $type = 'query', $fetchmode = null) {
		global $db;
		return $db->$type($sql, $fetchmode);
	}
}

define('TLANIAPBX_IS_AUTH', true);
require __DIR__.'/../../manager/functions.inc.php';
require __DIR__.'/../../asterisk-cli/functions.inc.php';

$failures = 0;
function check($name, $ok, $detail = '') {
	global $failures;
	echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
	if (!$ok) {
		$failures++;
	}
}

/* Registra cada consulta; render() refleja el entrecomillado de marcadores de PEAR DB. */
class manager_cli_safety_fake_db {
	public $queries = array();
	public $rows = array(); // filas devueltas a getAll() (manager_list)
	public $row = array();  // fila devuelta a getRow()

	function quote($value) {
		return "'".str_replace("'", "''", (string)$value)."'";
	}

	function render($sql, $params) {
		$params = is_array($params) ? $params : array();
		foreach ($params as $value) {
			$sql = preg_replace('/\?/', $this->quote($value), $sql, 1);
		}
		return $sql;
	}

	function last_query() {
		return end($this->queries);
	}

	function record($sql, $params) {
		$this->queries[] = array($sql, is_array($params) ? $params : array());
	}

	function getAll($sql, $params = array(), $fetchmode = null) {
		$this->record($sql, $params);
		return $this->rows;
	}

	function getRow($sql, $params = array(), $fetchmode = null) {
		$this->record($sql, $params);
		return $this->row;
	}

	function query($sql, $params = array()) {
		$this->record($sql, $params);
		return true;
	}
}

/* Registra las peticiones AMI; responde como lo hace la acción Command. */
class manager_cli_safety_fake_astman {
	public $requests = array();
	function send_request($action, $args) {
		$this->requests[] = array($action, $args);
		return array('data' => "Privilege: Command\n output line 1\n output line 2");
	}
}

$sqli = "x' OR '1'='1";

/* ---- SEC-5: inyección de comandos AMI en asterisk-cli ---- */

check('asterisk-cli defines cli_sanitize_command()',
	function_exists('cli_sanitize_command'),
	'asterisk-cli/functions.inc.php must define the command sanitizer');
if (function_exists('cli_sanitize_command')) {
	$chained = "sip show peers\nAction: command\nCommand: reload";
	$clean = cli_sanitize_command($chained);
	check('cli_sanitize_command makes an injected AMI action chain single-line',
		strpos($clean, "\n") === false && strpos($clean, "\r") === false, var_export($clean, true));
	check('cli_sanitize_command strips CR as well',
		strpos(cli_sanitize_command("core reload\r\nsip show peers"), "\r") === false
		&& strpos(cli_sanitize_command("core reload\r\nsip show peers"), "\n") === false);
	check('cli_sanitize_command keeps the legit command unchanged',
		cli_sanitize_command('sip show peers') === 'sip show peers');
}

$GLOBALS['astman'] = $astman = new manager_cli_safety_fake_astman();
$html = cli_runcommand("sip show peers\nAction: command\nCommand: reload");
$cmd = isset($astman->requests[0][1]['Command']) ? $astman->requests[0][1]['Command'] : null;
check('cli_runcommand sends a single-line Command to AMI',
	is_string($cmd) && strpos($cmd, "\n") === false && strpos($cmd, "\r") === false, var_export($cmd, true));
check('cli_runcommand keeps its response formatting',
	$html === "<pre class='mb-3'>".htmlspecialchars(" output line 1\n output line 2")."</pre>", var_export($html, true));

$GLOBALS['astman'] = null;
check('cli_runcommand without an AMI connection still returns null',
	cli_runcommand('sip show peers') === null);

/* ---- SEC-4: inyección SQL en manager ---- */

$GLOBALS['db'] = $db = new manager_cli_safety_fake_db();

manager_get($sqli);
list($sql, $params) = $db->last_query();
$rendered = $db->render($sql, $params);
$expected_tail = "name = 'x'' OR ''1''=''1'";
check('manager_get does not interpolate the name into the SQL',
	strpos($sql, $sqli) === false && strpos($sql, '?') !== false, $sql);
check('manager_get passes the name as one bound parameter',
	$params === array($sqli), var_export($params, true));
check('manager_get SQLi payload stays inside one quoted literal',
	substr($rendered, -strlen($expected_tail)) === $expected_tail, $rendered);

manager_get('mymanager');
list($sql, $params) = $db->last_query();
check('manager_get keeps the legit name unchanged',
	$params === array('mymanager')
	&& strpos($db->render($sql, $params), "name = 'mymanager'") !== false, $sql);

manager_del($sqli);
list($sql, $params) = $db->last_query();
$rendered = $db->render($sql, $params);
check('manager_del does not interpolate the name into the SQL',
	strpos($sql, $sqli) === false && strpos($sql, '?') !== false, $sql);
check('manager_del passes the name as one bound parameter',
	$params === array($sqli), var_export($params, true));
check('manager_del SQLi payload stays inside one quoted literal',
	substr($rendered, -strlen($expected_tail)) === $expected_tail, $rendered);

manager_del('mymanager');
list($sql, $params) = $db->last_query();
check('manager_del keeps the legit name unchanged',
	$params === array('mymanager')
	&& strpos($db->render($sql, $params), "name = 'mymanager'") !== false, $sql);

/* ---- SEC-4: escape de salida del secreto/nombre de manager ---- */

check('manager defines manager_html_escape()',
	function_exists('manager_html_escape'),
	'manager/functions.inc.php must define the HTML escape helper');
if (function_exists('manager_html_escape')) {
	check('manager_html_escape neutralizes the payload quotes (ENT_QUOTES)',
		manager_html_escape($sqli) === 'x&#039; OR &#039;1&#039;=&#039;1', manager_html_escape($sqli));
	check('manager_html_escape neutralizes tags and double quotes',
		manager_html_escape('<b>"a"</b>') === '&lt;b&gt;&quot;a&quot;&lt;/b&gt;', manager_html_escape('<b>"a"</b>'));
	check('manager_html_escape keeps a legit name unchanged',
		manager_html_escape('mymanager') === 'mymanager');
}

$db->rows = array(
	array('name' => 'admin', 'secret' => 's\'"<b>'),
	array('name' => 'n\'"<script>alert(1)</script>', 'secret' => 'p2'),
);
$db->row = array('asman_user' => 'admin');
$html = manager_hook_phpagiconf('x', 'phpagiconf');
check('phpagiconf hook escapes name and secret in the option value',
	strpos($html, 'value="admin/s&#039;&quot;&lt;b&gt;"') !== false, $html);
check('phpagiconf hook escapes the option text',
	strpos($html, 'n&#039;&quot;&lt;script&gt;alert(1)&lt;/script&gt;') !== false, $html);
check('phpagiconf hook output carries no raw payload markup',
	strpos($html, '<b>') === false && strpos($html, '<script>') === false
	&& strpos($html, 's\'"<b>') === false, $html);

/* ---- SEC-11: escape del atributo value de deny/permit (page.manager.php) ---- */

// Dobles de ayudantes del framework para que page.manager.php se renderice de forma independiente; el
// escape propio de la página sigue siendo observable a través del HTML renderizado.
if (!function_exists('engine_getinfo')) {
	function engine_getinfo() { return array('version' => '22.1.0'); }
}
if (!function_exists('drawListMenu')) {
	function drawListMenu($results, $type, $dispnum, $extdisplay) { }
}
if (!function_exists('needreload')) {
	function needreload() { }
}
if (!function_exists('redirect_standard')) {
	function redirect_standard($unset = '') { }
}
if (!function_exists('_dgettext')) {
	function _dgettext($domain, $message) { return $message; }
}
if (!function_exists('form_switch')) {
	function form_switch($name, $value = false, $checked = false) {
		return "<input type='checkbox' name='".$name."'>";
	}
}
if (!function_exists('js_display_confirmation_toasts')) {
	function js_display_confirmation_toasts() { return ''; }
}
if (!function_exists('form_action_bar')) {
	function form_action_bar($extdisplay) { return ''; }
}

// Renderiza page.manager.php para una fila de manager guardada (vista de edición): la ruta
// por la que los valores deny/permit almacenados en BD se reflejan en atributos value="".
function manager_page_render($row) {
	global $db;
	$db->rows = array();
	$db->row = $row;
	$_REQUEST = array('action' => '', 'extdisplay' => $row['name']);
	$GLOBALS['amp_conf']['AMPMGRUSER'] = 'tlaniapbxmanager';
	$type = $display = '';
	ob_start();
	require __DIR__.'/../../manager/page.manager.php';
	return ob_get_clean();
}

$hostile_field = '1"><script>alert(1)</script>';
check('manager_html_escape neutralizes a hostile deny/permit value',
	manager_html_escape($hostile_field) === '1&quot;&gt;&lt;script&gt;alert(1)&lt;/script&gt;', manager_html_escape($hostile_field));
check('manager_html_escape keeps a legit netmask unchanged',
	manager_html_escape('255.255.255.0/24') === '255.255.255.0/24');
check('manager_html_escape renders the & separator HTML-safe',
	manager_html_escape('192.168.1.0/255.255.255.0&10.0.0.0/255.0.0.0') === '192.168.1.0/255.255.255.0&amp;10.0.0.0/255.0.0.0');

$page = manager_page_render(array(
	'name' => 'admin', 'secret' => 's3cret',
	'deny' => $hostile_field, 'permit' => $hostile_field,
	'read' => 'system', 'write' => 'call',
));
foreach (array('deny', 'permit') as $field) {
	$found = preg_match('/name="'.$field.'" value="([^"]*)"/', $page, $m) === 1;
	check("page.manager.php escapes the stored $field value attribute",
		$found && $m[1] === manager_html_escape($hostile_field),
		$found ? $m[1] : 'value attribute for '.$field.' not found');
	check("page.manager.php carries no raw <, > or \" in the $field value attribute",
		$found && strpos($m[1], '<') === false && strpos($m[1], '>') === false
		&& strpos($m[1], '"') === false);
}

$page = manager_page_render(array(
	'name' => 'admin', 'secret' => 's3cret',
	'deny' => '255.255.255.0/24', 'permit' => '255.255.255.0/24',
	'read' => 'system', 'write' => 'call',
));
check('legit deny netmask passes through the value attribute unchanged',
	strpos($page, 'name="deny" value="255.255.255.0/24"') !== false);
check('legit permit netmask passes through the value attribute unchanged',
	strpos($page, 'name="permit" value="255.255.255.0/24"') !== false);

check('no PHP messages', $php_messages === 0, "$php_messages message(s)");

echo ($failures === 0 ? "ALL PASS\n" : "$failures FAILED\n");
exit($failures === 0 ? 0 : 1);
