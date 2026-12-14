<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Lote de correcciones diferidas (2026-11-16):
 *  - cidlookup y dynroute devolvían la contraseña MySQL almacenada en el formulario
 *    de edición; ahora el campo queda vacío y un envío en blanco conserva el valor almacenado.
 *  - core: una variable de la tabla globals nunca prevalecía sobre el valor por defecto de
 *    amportal.conf (array_key_exists() sobre una lista de nombres).
 *  - install_amp: "module_admin -f enable" tras "-f install" termina con 2 y
 *    "is already enabled", lo que hacía que install_amp terminara con 1.
 *  - instalación de sipsettings: un bindport '0' almacenado se tomaba como ausente, y
 *    el bindport de respaldo (core no cargado) ignoraba la regla 5066/5060 de core.
 *  - dos archivos .po no tenían cabecera (msgfmt: falla la conversión de charset).
 *
 * Cada caso se ejecuta en su propio proceso PHP (los stubs difieren por módulo).
 * Uso: php -d error_reporting=-1 framework/tests/cross_module_regressions_test.php
 * Imprime una línea PASS/FAIL por cada aserción; termina con código 1 si alguna aserción falla.
 */
error_reporting(E_ALL);
$failures = 0;
function check($name, $ok, $detail = '') {
	global $failures;
	echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
	if (!$ok) {
		$failures++;
	}
}
$repo = dirname(__DIR__, 2);
$mode = $argv[1] ?? '';
$secret = 'S3cr3t"<pw>&x';
$messages = array();
if ($mode !== '') {
	set_error_handler(function ($errno, $errstr, $errfile, $errline) use (&$messages) {
		$messages[] = "$errstr ($errfile:$errline)";
		return true;
	});
}

/* ---- stubs compartidos para los casos de módulos ---------------------------------- */
if ($mode !== '' && $mode !== 'install_amp') {
	if (!defined('TLANIAPBX_IS_AUTH')) {
		define('TLANIAPBX_IS_AUTH', true);
	}
	if (!defined('DB_FETCHMODE_ASSOC')) {
		define('DB_FETCHMODE_ASSOC', 2);
	}
	function __($s) { return $s; }
	function _dgettext($d, $s) { return $s; }
	function out($s) { $GLOBALS['out'][] = $s; }
	function outn($s) { $GLOBALS['out'][] = $s; }
	class DB { public static function IsError($r) { return false; } }
	class StubDB {
		public $row = array();
		public function escapeSimple($s) { return addslashes((string) $s); }
		public function IsError($r) { return false; }
		public function getRow($sql, $a = null, $b = null) { return $this->row; }
		public function getAll($sql, $a = null) { return array($this->row); }
		public function query($sql, $a = null) { return true; }
	}
	$db = new StubDB();
	$sql_log = array();
	$sql_results = array();
	function sql($q, $type = 'query', $mode = null) {
		$GLOBALS['sql_log'][] = $q;
		foreach ($GLOBALS['sql_results'] as $re => $value) {
			if (preg_match($re, $q)) {
				return $value;
			}
		}
		return ($type === 'getOne') ? 'x' : true;
	}
	function needreload() {}
	function redirect_standard() {}
	function drawListMenu() {}
	function form_action_bar($a = null) { return ''; }
	function js_display_confirmation_toasts() { return ''; }
	function ipbx_yesno_checkbox() { return ''; }
	function announcement_list() { return array(); }
	function recordings_list() { return array(); }
	function framework_display_destination_usage($d) { return array(); }
	function drawselects() { return ''; }
	function process_tabindex($s, $t) { return $s; }
	function ipbx_usage_info() { return ''; }
}
function child_report() {
	global $messages, $failures;
	check('no PHP warning/notice/deprecation', empty($messages), implode("\n  ", $messages));
	exit($failures ? 1 : 0);
}
function stored_password_hidden($html, $secret, $what) {
	check("$what: the stored password is not in the HTML", strpos($html, $secret) === false
		&& strpos($html, htmlspecialchars($secret, ENT_QUOTES)) === false
		&& strpos($html, htmlentities($secret)) === false);
	check("$what: the password field is rendered empty",
		preg_match('/<input[^>]*name="mysql_password"[^>]*value=""/', $html) === 1);
	check("$what: the field says the password is kept", preg_match('/name="mysql_password"[^>]*placeholder="unchanged"/', $html) === 1);
}

if ($mode === 'cidlookup_view') {
	$itemid = 1;
	$extdisplay = 1;
	$_SESSION = array('AMP_user' => (object) array('_deptname' => ''));
	$tabindex = 0;
	$cidsources = array();
	$dids_using = 0;
	$display = 'cidlookup';
	$type = 'setup';
	$thisItem = array('cidlookup_id' => 1, 'description' => 'src', 'sourcetype' => 'mysql',
		'cache' => 0, 'deptname' => '', 'setvariable' => 0, 'mysql_host' => 'h', 'mysql_dbname' => 'd',
		'mysql_query' => 'q', 'mysql_username' => 'u', 'mysql_password' => $secret, 'mysql_charset' => '');
	$thisItem_description = 'src';
	ob_start();
	include $repo.'/cidlookup/views/main.html.php';
	$html = ob_get_clean();
	stored_password_hidden($html, $secret, 'cidlookup edit form');
	// la contraseña de la fuente HTTP tenía la misma fuga (type="text" con el valor almacenado)
	$thisItem['sourcetype'] = 'http';
	$thisItem['http_password'] = $secret.'H';
	ob_start();
	include $repo.'/cidlookup/views/main.html.php';
	$html = ob_get_clean();
	check('cidlookup edit form: the stored HTTP password is not in the HTML', strpos($html, $secret.'H') === false);
	check('cidlookup edit form: the HTTP password field is a password input rendered empty',
		preg_match('/<input[^>]*type="password"[^>]*name="http_password"[^>]*value=""/', $html) === 1);
	child_report();
}

if ($mode === 'cidlookup_save') {
	require $repo.'/cidlookup/functions.inc.php';
	$post = array('description' => 'src', 'sourcetype' => 'mysql', 'deptname' => '', 'http_host' => '',
		'http_port' => '', 'http_username' => '', 'http_password' => '', 'http_path' => '', 'http_query' => '',
		'mysql_host' => 'h', 'mysql_dbname' => 'd', 'mysql_query' => 'q', 'mysql_username' => 'u',
		'mysql_password' => '', 'mysql_charset' => '', 'setvariable' => '', 'cache' => '0');
	cidlookup_edit(1, $post);
	$q = end($sql_log);
	check('cidlookup_edit: blank password keeps the stored one (column not updated)',
		strpos($q, 'UPDATE cidlookup') !== false && strpos($q, 'mysql_password') === false, $q);
	check('cidlookup_edit: the other columns are still saved', strpos($q, "mysql_username = 'u'") !== false);
	$post['mysql_password'] = "n'ew";
	cidlookup_edit(1, $post);
	$q = end($sql_log);
	check('cidlookup_edit: a typed password replaces it (escaped)', strpos($q, "mysql_password  = 'n\\'ew'") !== false, $q);
	$post['mysql_password'] = '';
	cidlookup_edit(1, $post);
	$q = end($sql_log);
	check('cidlookup_edit: blank HTTP password keeps the stored one', strpos($q, 'http_password') === false, $q);
	$post['http_password'] = 'h2';
	cidlookup_edit(1, $post);
	$q = end($sql_log);
	check('cidlookup_edit: a typed HTTP password replaces it', strpos($q, "http_password = 'h2'") !== false, $q);
	child_report();
}

if ($mode === 'dynroute_view') {
	$_REQUEST = array('extdisplay' => '7');
	$_POST = array();
	$type = 'setup';
	$display = 'dynroute';
	$module_hook = (object) array('hookHtml' => '');
	function dynroute_list() { return array(); }
	function dynroute_getdest($id) { return array(); }
	function dynroute_get_dests($id, $scope) { return array(); }
	function dynroute_get_details($id) {
		return array('dynroute_id' => $id, 'displayname' => 'route', 'sourcetype' => 'mysql',
			'enable_dtmf_input' => '', 'timeout' => '5', 'chan_var_name' => '', 'chan_var_name_res' => '',
			'announcement_id' => '', 'url_query' => '', 'astvar_query' => '', 'agi_query' => '',
			'agi_var_name_res' => '', 'odbc_func' => '', 'odbc_query' => '', 'mysql_host' => 'h',
			'mysql_dbname' => 'd', 'mysql_username' => 'u', 'mysql_password' => $GLOBALS['secret'],
			'mysql_query' => 'q');
	}
	ob_start();
	include $repo.'/dynroute/page.dynroute.php';
	$html = ob_get_clean();
	check('dynroute edit form rendered', strpos($html, 'name="mysql_username"') !== false);
	stored_password_hidden($html, $secret, 'dynroute edit form');
	child_report();
}

if ($mode === 'dynroute_save') {
	require $repo.'/dynroute/functions.inc.php';
	$post = array('displayname' => 'route', 'sourcetype' => 'mysql', 'mysql_host' => 'h', 'mysql_dbname' => 'd',
		'mysql_query' => 'q', 'mysql_username' => 'u', 'mysql_password' => '', 'odbc_func' => '',
		'odbc_query' => '', 'url_query' => '', 'agi_query' => '', 'agi_var_name_res' => '', 'astvar_query' => '');
	$find = function () {
		foreach ($GLOBALS['sql_log'] as $q) {
			if (strpos($q, 'UPDATE dynroute') !== false && strpos($q, 'dynroute_dests') === false) {
				return $q;
			}
		}
		return '';
	};
	dynroute_do_edit('7', $post);
	$q = $find();
	check('dynroute_do_edit: blank password keeps the stored one (column not updated)',
		$q !== '' && strpos($q, 'mysql_password') === false, $q);
	check('dynroute_do_edit: the other columns are still saved', strpos($q, "mysql_username='u'") !== false);
	$sql_log = array();
	$post['mysql_password'] = "n'ew";
	dynroute_do_edit('7', $post);
	$q = $find();
	check('dynroute_do_edit: a typed password replaces it (escaped)', strpos($q, "mysql_password='n\\'ew'") !== false, $q);
	child_report();
}

if ($mode === 'core_globals') {
	$version = '24.0.0';
	require $repo.'/framework/amp_conf/htdocs/admin/libraries/extensions.class.php';
	require $repo.'/core/functions.inc.php';
	$names = core_amp_conf_globals();
	$amp_conf = array('CWINUSEBUSY' => true, 'ASTETCDIR' => '/etc/asterisk', 'AMPMGRUSER' => 'admin');
	$rows = array(
		array('variable' => 'CWINUSEBUSY', 'value' => 'false'),
		array('variable' => 'RINGTIMER', 'value' => '20'),
		array('variable' => 'MYVAR', 'value' => 'x'),
	);
	check('core_add_table_globals() exists', function_exists('core_add_table_globals'));
	if (function_exists('core_add_table_globals')) {
		$ext = new extensions();
		$left = core_add_table_globals($ext, $rows, $names);
		// el paso de amportal.conf de core_do_get_config()
		foreach ($left as $g) {
			if (isset($amp_conf[$g])) {
				$v = $amp_conf[$g];
				$ext->addGlobal($g, is_bool($v) ? ($v ? 'true' : 'false') : $v);
			}
		}
		$conf = $ext->generateConf();
		check('a DB global overrides the amportal.conf default', strpos($conf, "CWINUSEBUSY = false") !== false
			&& strpos($conf, "CWINUSEBUSY = true") === false, $conf);
		check('the overridden name is dropped from the amportal.conf list', !in_array('CWINUSEBUSY', $left, true));
		check('names the table does not set keep their amportal.conf value',
			strpos($conf, "ASTETCDIR = /etc/asterisk") !== false && strpos($conf, "AMPMGRUSER = admin") !== false, $conf);
		check('the other list names are untouched', array_values($left) === array_values(array_diff($names, array('CWINUSEBUSY'))));
		check('RINGTIMER still becomes RINGTIMER_DEFAULT', strpos($conf, 'RINGTIMER_DEFAULT = 20') !== false);
		check('table-only globals are still added', strpos($conf, 'MYVAR = x') !== false);
	}
	child_report();
}

if ($mode === 'sipsettings') {
	$astman = null;
	$db->row = array('keyword' => 'bindport');   // las tablas existen
	$sql_results = array(
		"/keyword = 'bindport'/" => '0',
		"/keyword = 'tlsbindport'/" => null,
	);
	include $repo.'/sipsettings/install.php';
	$ins = preg_grep("/INSERT INTO pjsipsettings \(keyword,data,seq\) values \('bindport'/", $sql_log);
	check("sipsettings install: a stored bindport '0' is kept (no second row)", empty($ins), implode(' | ', $ins));
	$ins = preg_grep("/values \('tlsbindport','5067',1\)/", $sql_log);
	check('sipsettings install: a missing tlsbindport is still added', count($ins) === 1);
	child_report();
}

/* Siembra TLS (transport_scenarios.sh, 2026-11-17): la instalación sembraba el
 * certificado bajo la palabra clave mal escrita `certtfile`, que el generador
 * y la página de ajustes nunca leían, y no sembraba ningún `method` TLS, así que una
 * instalación nueva no tenía un transporte TLS funcional. */
if ($mode === 'sipsettings_tls_legacy') {
	$astman = null;
	$db->row = array('keyword' => 'bindport');
	$sql_results = array(
		"/keyword = 'certtfile'/" => '/etc/asterisk/keys/custom.pem',
		"/keyword = 'certfile'/" => null,
		"/keyword = 'method'/" => null,
	);
	include $repo.'/sipsettings/install.php';
	$all = implode(' | ', $sql_log);
	check('sipsettings install: an existing certtfile row is renamed to certfile (path kept)',
		count(preg_grep("/UPDATE pjsipsettings SET keyword\s*=\s*'certfile' WHERE keyword\s*=\s*'certtfile'/", $sql_log)) === 1, $all);
	check('sipsettings install: no new certtfile row is inserted',
		count(preg_grep("/values \('certtfile'/", $sql_log)) === 0, $all);
	check('sipsettings install: a missing TLS method is seeded as tlsv1_2',
		count(preg_grep("/values \('method','tlsv1_2',1\)/", $sql_log)) === 1, $all);
	child_report();
}
if ($mode === 'sipsettings_tls_fresh') {
	$astman = null;
	$db->row = array('keyword' => 'bindport');
	$sql_results = array(
		"/keyword = 'certtfile'/" => null,
		"/keyword = 'certfile'/" => null,
		"/keyword = 'method'/" => 'tlsv1_3',
	);
	include $repo.'/sipsettings/install.php';
	$all = implode(' | ', $sql_log);
	check('sipsettings install: a missing certfile is seeded under the keyword the generator reads',
		count(preg_grep("/values \('certfile','\/etc\/asterisk\/keys\/asterisk.pem',1\)/", $sql_log)) === 1, $all);
	check('sipsettings install: a stored TLS method is kept', count(preg_grep("/values \('method'/", $sql_log)) === 0, $all);
	child_report();
}

if (strpos($mode, 'sip_fallback_') === 0) {
	// core no cargado: el respaldo sigue a core_pjsip_default_bindport()
	global $test_astver, $test_loaded;
	list(, , $test_astver, $test_loaded) = explode('_', $mode) + array(3 => '');
	function engine_getinfo() {
		return array('engine' => 'asterisk', 'version' => $GLOBALS['test_astver'] === 'none' ? '' : $GLOBALS['test_astver']);
	}
	class FakeAstman {
		public function connected() { return true; }
		public function mod_loaded($m) { return $m === 'chan_sip' && $GLOBALS['test_loaded'] === 'sip'; }
	}
	$astman = ($test_loaded === '') ? null : new FakeAstman();
	$db->row = array('keyword' => 'bindport');
	$sql_results = array("/keyword = 'bindport'/" => null);
	include $repo.'/sipsettings/install.php';
	$ins = preg_grep("/values \('bindport','(\d+)',1\)/", $sql_log);
	echo preg_match("/values \('bindport','(\d+)',1\)/", implode("\n", $ins), $m) ? $m[1] : 'none', "\n";
	exit(0);
}

if ($mode === 'install_amp') {
	// install_module_enable_status() se extrae de install_amp (un script)
	$src = file_get_contents($repo.'/framework/install_amp');
	$ok = preg_match('/^function install_module_enable_status\(.*?^\}\n/ms', $src, $m) === 1;
	check('install_amp defines install_module_enable_status()', $ok);
	if ($ok) {
		eval($m[0]);
		$already = array('The following error(s) occured:', ' - Module core is already enabled');
		check('"already enabled" (exit 2) after -f install is success', install_module_enable_status(2, $already, 'core') === 0);
		check('a success stays 0', install_module_enable_status(0, array('Module core successfully enabled'), 'core') === 0);
		check('another error (exit 2) is still a failure', install_module_enable_status(2,
			array('The following error(s) occured:', ' - Module core cannot be enabled'), 'core') === 2);
		check('"already enabled" plus another error is still a failure', install_module_enable_status(2,
			array('The following error(s) occured:', ' - Module core is already enabled', ' - something else'), 'core') === 2);
		check('"already enabled" of another module is still a failure', install_module_enable_status(2, $already, 'corex') === 2);
		check('exit 2 without output is still a failure', install_module_enable_status(2, array(), 'core') === 2);
		check('another exit status (126, 255) is returned unchanged',
			install_module_enable_status(126, $already, 'core') === 126 && install_module_enable_status(255, $already, 'core') === 255);
	}
	$code = preg_replace('#^\s*(//|\*|/\*).*$#m', '', $src);
	check('install_amp: the enable step uses install_module_enable_status()',
		preg_match('/\'-f\', \'enable\', \$up_module\), \'exec\', \$output\);\s*\$retval = install_module_enable_status\(\$retval, \$output, \$up_module\);/', $code) === 1);
	check('install_amp: the enable step still records real failures (install_error)',
		preg_match('/install_module_enable_status\(.*?\n\s*if \(\$retval != 0 && \$retval != 126\) \{\s*install_error\("module_admin enable \$up_module failed/s', $code) === 1);
	exit($failures ? 1 : 0);
}

if ($mode !== '') {
	fwrite(STDERR, "unknown mode $mode\n");
	exit(2);
}

/* ---- padre: ejecutar cada caso en su propio proceso -------------------------- */
$php = escapeshellarg(PHP_BINARY).' -d error_reporting=-1 -d display_errors=1 '.escapeshellarg(__FILE__);
foreach (array('cidlookup_view', 'cidlookup_save', 'dynroute_view', 'dynroute_save', 'core_globals', 'sipsettings', 'sipsettings_tls_legacy', 'sipsettings_tls_fresh', 'install_amp') as $case) {
	$out = array();
	exec("$php $case 2>&1", $out, $rc);
	foreach ($out as $line) {
		echo (preg_match('/^(PASS|FAIL): /', $line) ? preg_replace('/^(PASS|FAIL): /', "\$1: [$case] ", $line) : "  $line")."\n";
		if (strpos($line, 'FAIL: ') === 0) {
			$failures++;
		}
	}
	if ($rc !== 0 && !preg_grep('/^FAIL: /', $out)) {
		check("[$case] child exited 0", false, "exit $rc");
	}
}

$fallback = array(
	'sip_fallback_24.0.0_' => '5060',        // Asterisk 21+: sin chan_sip
	'sip_fallback_20.5.0_sip' => '5066',     // chan_sip cargado ocupa 5060
	'sip_fallback_20.5.0_nosip' => '5060',   // chan_sip no cargado
	'sip_fallback_none_' => '5066',          // desconocido: core asume chan_sip
);
foreach ($fallback as $case => $want) {
	$out = array();
	exec("$php $case 2>&1", $out, $rc);
	$got = trim((string) end($out));
	check("sipsettings install without core: default bindport $want ($case)", $rc === 0 && $got === $want, "got $got (exit $rc): ".implode(' | ', $out));
}

$msgfmt = trim((string) shell_exec('command -v msgfmt 2>/dev/null'));
foreach (array('backup/pt_BR/LC_MESSAGES/backup.po', 'asternicivr/i18n/en_US/LC_MESSAGES/asternicivr.po') as $po) {
	$text = file_get_contents($repo.'/'.$po);
	check("$po has a UTF-8 charset header", preg_match('/^msgid ""\nmsgstr ""\n(".*\\\\n"\n)*"Content-Type: text\/plain; charset=UTF-8\\\\n"/m', $text) === 1);
	if ($msgfmt !== '') {
		$out = array();
		exec('LC_ALL=C '.escapeshellarg($msgfmt).' -c -o /dev/null '.escapeshellarg($repo.'/'.$po).' 2>&1', $out, $rc);
		check("$po compiles with msgfmt -c without warnings", $rc === 0 && empty($out), implode(' | ', $out));
	} else {
		echo "SKIP: msgfmt not installed ($po)\n";
	}
}

$guide = file_get_contents($repo.'/docs/modernization/MIGRATION_GUIDE.md');
check('MIGRATION_GUIDE: tells admins to scan *_custom.conf for MacroExit, Macro( and fall-through macros',
	strpos($guide, '*_custom.conf') !== false && strpos($guide, 'MacroExit') !== false
	&& strpos($guide, 'Macro\\(') !== false && stripos($guide, 'caída') !== false);
check('MIGRATION_GUIDE: amportal.conf must belong to the asterisk user',
	preg_match('/amportal\.conf`?: debe pertenecer al usuario asterisk/', $guide) === 1);

echo $failures ? "FAILED: $failures\n" : "ALL PASS\n";
exit($failures ? 1 : 0);
