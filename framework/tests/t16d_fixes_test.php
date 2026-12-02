<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Pruebas deterministas de pequeñas correcciones del framework/módulos:
 * - los detalles de fallos de AMI realmente se registran por ipbx_ami_update() y nunca
 *   llevan un secreto (utility.functions.php);
 * - fax_detect() sigue dando res_fax/ReceiveFAX cuando el Asterisk Manager está
 *   caído en Asterisk >= 18, así que se genera ext-fax (fax/functions.inc.php).
 *
 * Uso: php -d error_reporting=-1 framework/tests/t16d_fixes_test.php
 * Imprime una línea PASS/FAIL por cada aserción; termina con código 1 si alguna aserción falla.
 */

error_reporting(E_ALL);
set_error_handler(function ($errno, $errstr, $errfile, $errline) {
	fwrite(STDERR, "PHP message: $errstr at $errfile:$errline\n");
	$GLOBALS['php_messages']++;
	return true;
});
$php_messages = 0;

if (!function_exists('__')) {
	function __($msgid) {
		return $msgid;
	}
}
define('TLANIAPBX_IS_AUTH', true);
$ipbx_log = tempnam(sys_get_temp_dir(), 't16d_log_');
$amp_conf = array('AMPENGINE' => 'asterisk', 'AMPMGRPASS' => 'S3cr3tPw', 'ASTETCDIR' => sys_get_temp_dir(), 'IPBX_LOG_FILE' => $ipbx_log);
function t16d_fax_log_lines() {
	return preg_grep('/fax: Asterisk Manager not reachable/', (array) @file($GLOBALS['ipbx_log']));
}
$astman = null;

require __DIR__.'/../amp_conf/htdocs/admin/libraries/utility.functions.php';
require __DIR__.'/../../fax/functions.inc.php';

$failures = 0;
function check($name, $ok, $detail = '') {
	global $failures;
	echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
	if (!$ok) {
		$failures++;
	}
}

/* ---- detalles de fallos de AMI ---- */
$fn = 'ipbx_ami_failure_detail';
$ok = function_exists($fn);
check('ipbx_ami_failure_detail() exists', $ok);
if ($ok) {
	$d = $fn('cannot write /etc/asterisk/manager.conf');
	check('detail line is included in the log message',
		$d === 'AMI failure details: cannot write /etc/asterisk/manager.conf', $d);
	$d = $fn('Secret: hunter2');
	check('Secret: value is masked', strpos($d, 'hunter2') === false && strpos($d, 'Secret:') !== false, $d);
	$d = $fn('secret = hunter2');
	check('secret = value is masked', strpos($d, 'hunter2') === false, $d);
	$d = $fn('password=hunter2 other');
	check('password= value is masked', strpos($d, 'hunter2') === false, $d);
	$d = $fn('value S3cr3tPw rejected');
	check('AMPMGRPASS never appears', strpos($d, 'S3cr3tPw') === false && strpos($d, 'rejected') !== false, $d);
}
$src = file_get_contents(__DIR__.'/../amp_conf/htdocs/admin/libraries/utility.functions.php');
check('no sprintf("AMI failure details:") without a placeholder left',
	strpos($src, 'sprintf(__("AMI failure details:")') === false);

/* ---- detección de fax con AMI caído ---- */
fax_detect('16.30.0');
check('AMI down, nothing assumed: no fax assumption logged', count(t16d_fax_log_lines()) === 0, implode('', t16d_fax_log_lines()));
foreach (array('18.0.0', '20.5.2', '22.1.0', '24.0.0') as $v) {
	$fax = fax_detect($v);
	check("AMI down, Asterisk $v: res_fax assumed",
		$fax['module'] === 'res_fax' && $fax['receivefax'] === 'receivefax' && $fax['spandsp'] === true, json_encode($fax));
	// la compuerta de generación en fax_get_config()
	check("AMI down, Asterisk $v: ext-fax gate open",
		(bool)($fax['module'] && (version_compare($v, '1.8', 'lt') || $fax['ffa'] || $fax['spandsp'])));
}
$lines = t16d_fax_log_lines();
check('AMI down, res_fax assumed: logged once (TlaniaPBX log), naming the version',
	count($lines) === 1 && strpos(implode('', $lines), 'Asterisk 18.0.0') !== false, implode('', $lines));
foreach (array('16.30.0', '13.38.3', '1.8.32', '', 'unknown') as $v) {
	$fax = fax_detect($v);
	check("AMI down, Asterisk '$v': nothing assumed", $fax['module'] === null && $fax['receivefax'] === 'none', json_encode($fax));
}

/* AMI activo: se conserva la detección real (el stub responde "0 modules loaded" a todo). */
class t16d_stub_astman {
	public function connected() { return true; }
	public function send_request($action, $params) { return array('data' => '0 modules loaded', 'Response' => 'Success'); }
}
$astman = new t16d_stub_astman();
$moddir = sys_get_temp_dir().'/t16d_moddir_'.getmypid();
@mkdir($moddir);
$fax = fax_detect_without_ami('22.1.0', $moddir);
check('AMI down, res_fax_spandsp.so missing from ASTMODDIR: nothing assumed', $fax['module'] === null && $fax['receivefax'] === 'none', json_encode($fax));
touch($moddir.'/res_fax_spandsp.so');
$fax = fax_detect_without_ami('22.1.0', $moddir);
check('AMI down, res_fax_spandsp.so present: res_fax assumed', $fax['module'] === 'res_fax', json_encode($fax));
unlink($moddir.'/res_fax_spandsp.so');
rmdir($moddir);
$fax = fax_detect('22.1.0');
check('AMI up, nothing loaded: no fallback', $fax['module'] === null && $fax['spandsp'] === false && !isset($fax['assumed']), json_encode($fax));

check('AMI up: no fax assumption logged', count(t16d_fax_log_lines()) === 1);
@unlink($ipbx_log);

check('no PHP messages', $php_messages === 0, "$php_messages message(s)");

echo ($failures === 0 ? "ALL PASS\n" : "$failures FAILED\n");
exit($failures === 0 ? 0 : 1);
