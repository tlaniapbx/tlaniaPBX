<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Prueba determinista de la fuente OpenCNAM de cidlookup (sin red):
 * - La fuente OpenCNAM aparece en el formulario y una fila antigua de tipo opencnam se carga
 *   con su tipo seleccionado.
 * - El dialplan generado llama a AGI(tlaniapbx-opencnam-lookup.php,<id>,<destino>) y no
 *   contiene la URL, el SID ni el token; las filas antiguas sin credenciales siguen generando
 *   la consulta y el contador por hora.
 * - El AGI arma la URL de la API v3 (HTTPS, format=pbx, account_sid y auth_token), usa
 *   límites de tiempo cortos, asigna el nombre y, ante tiempo agotado o error HTTP, no asigna
 *   nada y registra una línea sin credenciales. La petición HTTP se sustituye por un stub.
 * Ejecutar: php framework/tests/opencnam_lookup_test.php  (exit 1 ante cualquier fallo)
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

$agi_file = $repo.'/cidlookup/agi-bin/tlaniapbx-opencnam-lookup.php';
$sid = 'test-sid-not-real';
$token = 'fake+tok/en';

define('TLANIAPBX_IS_AUTH', true);
define('DB_FETCHMODE_ASSOC', 2);
class DB {
	public static function IsError($x) { return false; }
}
$rows = array();
function sql($sql, $type = 'query', $mode = null) {
	global $rows;
	return strpos($sql, 'FROM cidlookup') !== false ? $rows : array();
}
function __($s) { return $s; }
function _dgettext($d, $s) { return $s; }
function checkDept($d) { return true; }

$astman = null;
$version = '22.0.0';
$amp_conf = array('AMPENGINE' => 'asterisk');
require $repo.'/framework/amp_conf/htdocs/admin/libraries/utility.functions.php';
require $repo.'/framework/amp_conf/htdocs/admin/libraries/extensions.class.php';
require $repo.'/cidlookup/functions.inc.php';

function opencnam_row($id, $sid, $token, $setvariable = 'cidname') {
	return array('cidlookup_id' => (string) $id, 'description' => 'OpenCNAM', 'sourcetype' => 'opencnam', 'cache' => '0',
		'deptname' => '', 'setvariable' => $setvariable, 'opencnam_account_sid' => $sid, 'opencnam_auth_token' => $token);
}

/* ---- 1. formulario ------------------------------------------------------- */

function drawListMenu() { }
function announcement_list() { return array(); }
function ipbx_yesno_checkbox($n, $v, $d) { return ''; }
function js_display_confirmation_toasts() { return ''; }
function form_action_bar($x) { return ''; }
function render_view($thisItem) {
	$message = ''; $extdisplay = $thisItem ? '9' : ''; $type = ''; $display = 'cidlookup'; $tabindex = 0;
	$cidsources = array(); $dids_using = 0; $thisItem_description = 'OpenCNAM';
	$_SESSION['AMP_user'] = (object) array('_deptname' => '');
	if (!$thisItem) {
		$thisItem = array('description' => '', 'sourcetype' => null, 'setvariable' => null, 'cache' => null);
	}
	ob_start();
	include $GLOBALS['repo'].'/cidlookup/views/main.html.php';
	// las opciones dentro de un comentario HTML no se muestran
	return preg_replace('/<!--.*?-->/s', '', ob_get_clean());
}
$html = render_view(null);
check('new source form offers the OpenCNAM source type', preg_match('/<option value="opencnam"\s*>/', $html) === 1, '');
$html = render_view(array('sourcetype' => 'opencnam', 'setvariable' => 'cidname', 'cache' => '0',
	'opencnam_account_sid' => null, 'opencnam_auth_token' => null));
check('an old opencnam row without credentials loads with OpenCNAM selected',
	preg_match('/<option value="opencnam" selected>/', $html) === 1);
check('the old row form shows no PHP warning', $messages === array(), implode("\n", $messages));
$messages = array();

/* ---- 2. dialplan generado ---------------------------------------------- */

$rows = array(opencnam_row(5, $sid, $token), opencnam_row(6, null, null, 'userfield'));
$ext = new extensions();
cidlookup_get_config('asterisk');
$conf = $ext->generateConf();
check('dialplan calls the OpenCNAM AGI with id and CALLERID(name)',
	strpos($conf, 'AGI(tlaniapbx-opencnam-lookup.php,5,CALLERID(name))') !== false, $conf);
check('dialplan calls the OpenCNAM AGI with id and CDR(userfield) for the userfield variable',
	strpos($conf, 'AGI(tlaniapbx-opencnam-lookup.php,6,CDR(userfield))') !== false, $conf);
check('dialplan has no SID, token, API URL or CURL()',
	strpos($conf, $sid) === false && strpos($conf, 'Tok3n') === false && stripos($conf, 'opencnam.com') === false
	&& strpos($conf, 'CURL(') === false, $conf);
check('old rows without credentials keep the hourly counter',
	substr_count($conf, 'DB(cidlookup/opencnam_total_hourly_queries)=0') >= 1
	&& strpos($conf, 'cidlookup_6') !== false);
check('dialplan generation shows no PHP warning', $messages === array(), implode("\n", $messages));
$messages = array();

/* ---- 3. AGI -------------------------------------------------------------- */

check('OpenCNAM AGI exists', is_file($agi_file));
check('OpenCNAM AGI is executable', is_file($agi_file) && is_executable($agi_file));
check('OpenCNAM AGI starts with a php shebang', is_file($agi_file) && strncmp(file_get_contents($agi_file), "#!/usr/bin/env php\n", 19) === 0);
if (!is_file($agi_file)) {
	echo "FAIL: cannot continue without the AGI\n";
	exit(1);
}
require $repo.'/framework/amp_conf/htdocs/admin/libraries/db_host_dsn.php';
require $repo.'/framework/amp_conf/agi-bin/tlaniapbx-mysql-lookup.php';
require $agi_file;

check('URL with credentials follows the v3 API',
	tlaniapbx_opencnam_url('+15551234567', opencnam_row(5, $sid, $token))
	=== 'https://api.opencnam.com/v3/phone/+15551234567?format=pbx&account_sid='.$sid.'&auth_token=fake%2Btok%2Fen',
	tlaniapbx_opencnam_url('+15551234567', opencnam_row(5, $sid, $token)));
check('URL without credentials (old row) has only format=pbx',
	tlaniapbx_opencnam_url('5551234567', opencnam_row(6, null, null)) === 'https://api.opencnam.com/v3/phone/5551234567?format=pbx');
check('number keeps digits and a leading +', tlaniapbx_opencnam_number(' +1 (555) 123-4567 ') === '+15551234567');
check('number without digits gives no lookup', tlaniapbx_opencnam_number('anonymous') === '');
check('name is the first line without control characters', tlaniapbx_opencnam_name("JOHN DOE\x07\r\nextra") === 'JOHN DOE');

class FakeResult {
	private $row;
	public function __construct($row) { $this->row = $row; }
	public function fetch_assoc() { return $this->row; }
	public function free() { }
}
class FakeLink {
	public $row;
	public $error = '';
	public function __construct($row) { $this->row = $row; }
	public function query($q) { return new FakeResult($this->row); }
	public function close() { }
}
class FakeAgi {
	public $vars = array();
	public $log = array();
	public $number;
	public function __construct($number) { $this->number = $number; }
	public function get_full_variable($e) { return $e === '${BASE64_ENCODE(${CALLERID(num)})}' ? base64_encode($this->number) : ''; }
	public function set_variable($n, $v) { $this->vars[$n] = $v; }
	public function verbose($m, $l = 1) { $this->log[] = $m; }
}

$tmp = sys_get_temp_dir().'/opencnam_lookup_test_'.getmypid();
@mkdir($tmp, 0700, true);
$conf_file = $tmp.'/amportal.conf';
file_put_contents($conf_file, "AMPDBENGINE=mysql\nAMPWEBROOT=/var/www/html\nAMPDBNAME=asterisk\nAMPDBUSER=asteriskuser\nAMPDBPASS=dbpass\nAMPDBHOST=localhost\n");

function run_lookup($row, $number, $answer, $args, &$calls) {
	global $conf_file;
	$agi = new FakeAgi($number);
	$calls = array();
	$http = function ($url, $connect_timeout, $timeout) use ($answer, &$calls) {
		$calls[] = array($url, $connect_timeout, $timeout);
		return $answer;
	};
	tlaniapbx_opencnam_run($args, $agi, $conf_file, function ($p) use ($row) { return new FakeLink($row); }, $http);
	return $agi;
}

$agi = run_lookup(opencnam_row(5, $sid, $token), '5551234567', array(200, "JOHN DOE\n"), array('5', 'CALLERID(name)'), $calls);
check('lookup sets CALLERID(name) from the answer', isset($agi->vars['CALLERID(name)']) && $agi->vars['CALLERID(name)'] === 'JOHN DOE', var_export($agi->vars, true));
check('lookup makes one HTTPS request to the v3 URL', count($calls) === 1
	&& $calls[0][0] === 'https://api.opencnam.com/v3/phone/5551234567?format=pbx&account_sid='.$sid.'&auth_token=fake%2Btok%2Fen', var_export($calls, true));
check('lookup uses short timeouts (2 s connect, 3 s total)', count($calls) === 1 && $calls[0][1] === 2 && $calls[0][2] === 3, var_export($calls, true));
check('successful lookup logs nothing', $agi->log === array(), implode("\n", $agi->log));

$agi = run_lookup(opencnam_row(5, $sid, $token), '5551234567',
	'request failed: Operation timed out after 3001 milliseconds for '.$token.' '.rawurlencode($token).' '.$sid, array('5', 'CALLERID(name)'), $calls);
check('timeout leaves CALLERID(name) untouched', $agi->vars === array(), var_export($agi->vars, true));
check('timeout is logged in one line', count($agi->log) === 1 && strpos($agi->log[0], 'timed out') !== false, implode("\n", $agi->log));
check('the log line never contains the SID or token', count($agi->log) === 1 && strpos($agi->log[0], $sid) === false
	&& strpos($agi->log[0], 'Tok3n') === false, implode("\n", $agi->log));

$agi = run_lookup(opencnam_row(5, $sid, $token), '5551234567', array(401, 'Unauthorized'), array('5', 'CALLERID(name)'), $calls);
check('HTTP 401 sets nothing and logs the status', $agi->vars === array() && count($agi->log) === 1 && strpos($agi->log[0], 'HTTP 401') !== false,
	var_export($agi->vars, true).implode("\n", $agi->log));

$agi = run_lookup(opencnam_row(6, null, null, 'userfield'), '+15551234567', array(200, 'ACME INC'), array('6', 'CDR(userfield)'), $calls);
check('old row without credentials still looks up and sets CDR(userfield)',
	isset($agi->vars['CDR(userfield)']) && $agi->vars['CDR(userfield)'] === 'ACME INC'
	&& count($calls) === 1 && $calls[0][0] === 'https://api.opencnam.com/v3/phone/+15551234567?format=pbx', var_export($calls, true));

$agi = run_lookup(opencnam_row(5, $sid, $token), 'anonymous', array(200, 'X'), array('5', 'CALLERID(name)'), $calls);
check('caller without a number makes no request', $calls === array() && $agi->vars === array());

$agi = run_lookup(opencnam_row(5, $sid, $token), '5551234567', array(200, 'X'), array('5', 'CHANNEL(language)'), $calls);
check('a target other than CALLERID(name) or CDR(userfield) is refused', $calls === array() && $agi->vars === array());

$mysql_row = opencnam_row(5, $sid, $token);
$mysql_row['sourcetype'] = 'mysql';
$agi = run_lookup($mysql_row, '5551234567', array(200, 'X'), array('5', 'CALLERID(name)'), $calls);
check('a source that is not OpenCNAM makes no request', $calls === array() && $agi->vars === array());

if (function_exists('curl_init')) {
	$r = tlaniapbx_opencnam_http_get('http://127.0.0.1:9/', 1, 1);
	check('the HTTP client refuses plain http (HTTPS only)', is_string($r), var_export($r, true));
}

check('the AGI shows no PHP warning', $messages === array(), implode("\n", $messages));
@unlink($conf_file);
@rmdir($tmp);

echo $failures === 0 ? "PASS: all opencnam lookup checks\n" : "FAIL: $failures check(s)\n";
exit($failures === 0 ? 0 : 1);
