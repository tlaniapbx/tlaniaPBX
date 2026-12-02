<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Prueba de regresión de las advertencias/obsolescencias de PHP 8 que el recorrido de
 * module_pages_test.sh (tests/web) encontró en los módulos por defecto una vez que las etiquetas
 * [PHP-WARNING]/[PHP-DEPRECATED] de tlaniapbx.log se cotejaron. Cada
 * caso renderiza la página/vista o ejecuta la función generadora/de guardado con stubs
 * bajo E_ALL y comprueba que el resultado observable se mantiene:
 *
 *  - dialplaninjection: getcommands/getcommandlabels/commandtypes devolvían un
 *    $tmparray sin definir sin filas e iteraban con foreach sobre null ante errores de BD
 *    (registrado en cada página con un selector de destino).
 *  - backup views/cron.php: $cron_dom[0] de una lista vacía de días del mes.
 *  - bulkdids: $modInstall['fax'] cuando fax no está instalado, csv_type sin definir,
 *    $tabindex sin definir (también bulkextensions).
 *  - dynamicfeatures: el encabezado de edición imprimía un $description sin definir.
 *  - setcid: sin variables personalizadas -> clave 1 sin definir y una línea "Set(=)".
 *  - trunkbalance: casillas sin marcar que no se envían -> claves sin definir; add()
 *    leía 'billingday' (campo inexistente) e insertaba un $billing_day sin definir;
 *    la página de alta carecía de 'timegroup_id'.
 *  - voicemail: views/dialplan.php leía VM_OPTS_LOOP/VM_OPTS_DOVM (los ajustes guardados
 *    son VMX_OPTS_LOOP/VMX_OPTS_DOVM, así que las casillas nunca se guardaban) y un
 *    $tabindex sin definir; la página tz leía un "zonemessages" inexistente.
 *  - bosssecretary: retrieve_conf iteraba con foreach sobre los "chiefs" inexistentes de un
 *    grupo sin jefe.
 *  - cidlookup: cidlookup_edit() leía la casilla opencnam no enviada.
 *  - dynroute: $query sin definir para sourcetype none; el guardado leía $post[''] para un
 *    gotoN sin destino.
 *  - ivr: ivr_save_entries() pasaba un $d sin definir (null) a executeMultiple
 *    cuando ninguna entrada era utilizable (advertencia dentro de PEAR DB).
 *  - tts: una entrada sin motor leía $tts_cmd[''] (base64_encode(null)).
 *  - timeconditions: un solo día/día del mes/mes/hora (sin '-') -> clave 1
 *    sin definir al dibujar el grupo horario.
 *  - core: la página de dispositivos leía $deviceInfo['device_user'] (nunca definido); la página de
 *    rutas leía el estado de una troncal que ya no existe.
 *  - recordings: urlencode(null) en la barra lateral; queues: $bmo/$cos
 *    sin definir en el dialplan de la cola.
 *
 * Cada caso se ejecuta en su propio proceso hijo. Defina BACKLOG_ROOT para ejecutarla
 * contra otra copia del código.
 *
 * Uso: php framework/tests/default_modules_php8_warnings_test.php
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
function php_problems($out) {
	return array_values(preg_grep('/(Warning|Notice|Deprecated|Fatal error|Uncaught)\b.*:/', explode("\n", $out)));
}
function no_problems($name, $out) {
	$p = php_problems($out);
	check("$name: no PHP warnings/notices/deprecations", !$p, implode("\n  ", array_slice($p, 0, 6)));
}

$root = getenv('BACKLOG_ROOT') ?: realpath(__DIR__.'/../..');
$case = isset($argv[1]) ? $argv[1] : null;

if ($case === null) {
	$cases = array('dialplaninjection', 'backup', 'backupdays', 'bulkdids', 'dynamicfeatures', 'setcid', 'trunkbalance',
		'voicemail', 'bosssecretary', 'cidlookup', 'dynroute', 'ivr', 'tts', 'timeconditions', 'sources');
	foreach ($cases as $c) {
		$out = shell_exec('BACKLOG_ROOT='.escapeshellarg($root).' '.escapeshellarg(PHP_BINARY)
			.' -d error_reporting=-1 -d display_errors=1 '.escapeshellarg(__FILE__).' '.$c.' 2>&1');
		echo "## $c\n".$out;
		$failures += preg_match_all('/^FAIL: /m', $out);
		if (strpos($out, "CASE DONE\n") === false || preg_match('/^(PHP )?Fatal error/m', $out)) {
			check("$c: child finished without a fatal error", false, substr($out, -400));
		}
	}
	echo $failures ? "FAILED: $failures\n" : "ALL PASS\n";
	exit($failures ? 1 : 0);
}

/* ---- child ---- */
define('TLANIAPBX_IS_AUTH', true);
define('DB_FETCHMODE_ASSOC', 2);
define('MODULE_STATUS_ENABLED', 2);
function __($s) { return $s; }
function _dgettext($d, $s) { return $s; }
register_shutdown_function(function () { echo "CASE DONE\n"; });

/* new ext_xxx(...) registra sus argumentos */
spl_autoload_register(function ($cls) {
	if (strpos($cls, 'ext_') === 0) {
		eval("class $cls { public \$args; function __construct() { \$this->args = func_get_args(); } }");
	}
});
class StubExt {
	public $rows = array();
	function add($ctx, $exten, $label, $app) { $this->rows[] = array($ctx, (string)$exten, get_class($app), $app->args); }
	function addInclude() { }
	function addHint() { }
	function addGlobal() { }
}
class DB { static function IsError($r) { return false; } }   // los nombres de método no distinguen mayúsculas: cubre también DB::isError()
/* sustituto de PEAR DB: las respuestas se eligen por la primera clave de $GLOBALS['answers']
   encontrada en el SQL; cada sentencia se registra con sus parámetros. */
class StubDB {
	public $log = array();
	private function answer($sql) {
		foreach ($GLOBALS['answers'] as $needle => $rows) {
			if (strpos($sql, $needle) !== false) {
				return $rows;
			}
		}
		return array();
	}
	function getAll($sql, $a = null, $b = null) { $this->log[] = $sql; return $this->answer($sql); }
	function getRow($sql, $a = null, $b = null) { $this->log[] = $sql; $r = $this->answer($sql); return $r ? $r[0] : array(); }
	function getOne($sql) { $this->log[] = $sql; return null; }
	function query($sql, $p = array()) { $this->log[] = array($sql, $p); return true; }
	function escapeSimple($v) { return addslashes((string)$v); }
	function IsError($r) { return false; }
	function prepare($sql) { return $sql; }
	function executeMultiple($stmt, $data) { $this->log[] = array('executeMultiple', $data); foreach ($data as $d) { } return true; }
	function insert_id() { return 1; }
}
$answers = array();
$db = new StubDB();
function sql($q, $type = 'query', $mode = null) { $GLOBALS['sqllog'][] = $q; return $type == 'getAll' ? array() : true; }
function needreload() { }
function die_tlaniapbx($m = '') { echo "DIED: $m\n"; }
function form_dropdown($n, $o = array(), $s = '', $x = '') { return "<select name='$n'></select>"; }
function form_checkbox($d) { return '<input type="checkbox">'; }
function form_label($l, $f = '') { return "<label>$l</label>"; }
function form_fieldset($l = '', $x = '') { return '<fieldset>'; }
function form_fieldset_close() { return '</fieldset>'; }
function form_input($n, $v = '', $x = '') { return "<input name='$n'>"; }
function form_action_bar($id = '') { return ''; }
function js_display_confirmation_toasts() { return ''; }
function br() { return '<br>'; }
function ipbx_label($t, $h = '') { return "<label>$t</label>"; }
function run($fn) {
	ob_start();
	try { $r = $fn(); } catch (Throwable $e) { $r = $e; echo get_class($e).': '.$e->getMessage()."\n"; }
	return array($r, ob_get_clean());
}

switch ($case) {

case 'dialplaninjection':
	require $root.'/dialplaninjection/functions.inc.php';
	$answers = array('from dialplaninjection_dialplaninjections' => array(array(1, 'Inj', '7861')));
	list($r, $out) = run(function () { return array(dialplaninjection_getcommands(1), dialplaninjection_getcommandlabels(1),
		dialplaninjection_commandtypes()); });
	check('dialplaninjection getters with no rows return empty arrays', $r === array(array(), array(), array()), var_export($r, true));
	no_problems('dialplaninjection getters', $out);
	list($r, $out) = run(function () { return dialplaninjection_destinations(); });
	check('dialplaninjection_destinations: injection without labels is one destination',
		is_array($r) && count($r) === 1 && $r[0]['destination'] === 'injection-1,${EXTEN},1', var_export($r, true));
	no_problems('dialplaninjection_destinations', $out);
	$answers = array('substring(command' => array(array('lbl')), 'from dialplaninjection_dialplaninjections' => array(array(1, 'Inj', '')));
	list($r, $out) = run(function () { return dialplaninjection_destinations(); });
	check('dialplaninjection_destinations: labels still listed', is_array($r) && count($r) === 2
		&& $r[1]['destination'] === 'injection-1,${EXTEN},lbl', var_export($r, true));
	break;

case 'backup':
case 'backupdays':
	/* la vista declara nice_checkbox(): un renderizado por hijo */
	$days = $case === 'backup' ? array() : array('1,15');
	list($html, $out) = run(function () use ($root, $days) {
		$cron_schedule = 'custom'; $cron_random = 'false';
		$cron_minute = $cron_hour = $cron_dow = $cron_month = array(); $cron_dom = $days;
		ob_start(); include $root.'/backup/views/cron.php'; return ob_get_clean();
	});
	$boxes = preg_match_all("/<input[^>]*name='cron_dom\\[\\]'[^>]*>/", (string)$html, $m);
	$on = preg_grep('/checked/', $m[0]);
	if ($case === 'backup') {
		check('backup cron view: 31 day-of-month boxes, none checked, with an empty day list', $boxes === 31 && !$on, (string)$boxes);
		no_problems('backup cron view, empty day list', $out."\n".$html);   // el ob_start() propio de la vista retiene sus advertencias
	} else {
		check('backup cron view: stored days 1,15 are the checked boxes', count($on) === 2
			&& preg_match("/value='1'/", implode('', $on)) && preg_match("/value='15'/", implode('', $on)), implode("\n", $on));
		no_problems('backup cron view, days 1,15', $out."\n".$html);
	}
	break;

case 'bulkdids':
	list($r, $out) = run(function () use ($root) {
		function module_getinfo() { return array('languages' => array('status' => 1), 'cidlookup' => array('status' => 1)); }
		include $root.'/bulkdids/bulkdids.inc.php';
		return array($bulkdids_fax_exists, $bulkdids_cidlookup_exists);
	});
	check('bulkdids.inc.php: fax not installed -> fax disabled', $r === array(false, false), var_export($r, true));
	no_problems('bulkdids.inc.php without fax', $out);
	foreach (array('bulkdids/page.bulkdids.php' => "include('bulkdids.inc.php');", 'bulkextensions/page.bulkextensions.php'
		=> "include('bulkextensions.inc.php');") as $f => $inc) {
		$src = file_get_contents($root.'/'.$f);
		check("$f: \$tabindex initialised before the form",
			strpos($src, $inc."\n\$tabindex = isset(\$tabindex) ? \$tabindex : 0;") !== false);
	}
	$src = file_get_contents($root.'/bulkdids/page.bulkdids.php');
	check('page.bulkdids.php: csv_type read with isset', strpos($src, '$csv_type = isset($_REQUEST["csv_type"])') !== false
		&& strpos($src, 'if ($_REQUEST["csv_type"]') === false);
	break;

case 'dynamicfeatures':
	function dynamicfeatures_get($id) { return array('name' => 'transfer2', 'dtmf' => '*9', 'activate_on' => 'peer',
		'application' => 'Playback', 'arguments' => 'beep', 'moh_class' => 'default'); }
	function dynamicfeatures_list() { return array(); }
	function music_list() { return array('default'); }
	function drawListMenu() { return ''; }
	$_REQUEST = array('extdisplay' => '1');
	list($html, $out) = run(function () use ($root) {
		$display = 'dynamicfeatures'; $extdisplay = '1';   // definido por config.php
		ob_start(); include $root.'/dynamicfeatures/page.dynamicfeatures.php'; return ob_get_clean();
	});
	check('dynamicfeatures edit page: heading shows the feature name', strpos((string)$html, 'Edit Dynamic Feature: transfer2') !== false,
		substr((string)$html, 0, 300));
	no_problems('dynamicfeatures edit page', $out."\n".$html);
	break;

case 'setcid':
	require $root.'/setcid/functions.inc.php';
	$ext = new StubExt();
	$answers = array('FROM setcid' => array(
		array('cid_id' => 1, 'description' => 'a', 'cid_name' => 'N', 'cid_num' => '1', 'dest' => 'app-blackhole,hangup,1', 'variables' => ''),
		array('cid_id' => 2, 'description' => 'b', 'cid_name' => 'N', 'cid_num' => '2', 'dest' => 'app-blackhole,hangup,1', 'variables' => 'A=1,B=x=y')));
	list($r, $out) = run(function () { setcid_get_config('asterisk'); });
	$sets = array();
	foreach ($ext->rows as $row) {
		if ($row[2] === 'ext_set') {
			$sets[$row[1]][] = $row[3][0].'='.$row[3][1];
		}
	}
	check('setcid: no variables -> only the two CALLERID sets (no Set(=))',
		$sets['1'] === array('CALLERID(name)=N', 'CALLERID(num)=1'), var_export($sets['1'], true));
	check('setcid: variables A=1,B=x=y -> Set(A=1) and Set(B=x)', array_slice($sets['2'], 2) === array('A=1', 'B=x'),
		var_export($sets['2'], true));
	no_problems('setcid_get_config', $out);
	break;

case 'trunkbalance':
	function core_trunks_add() { $GLOBALS['trunk_added'] = func_get_args(); }
	require $root.'/trunkbalance/functions.inc.php';
	$post = array('desttrunk_id' => '2', 'description' => 'tb', 'dialpattern' => '', 'notdialpattern' => '', 'billing_cycle' => 'week',
		'billingtime' => '', 'billing_day' => 'Monday', 'billingdate' => '', 'billingperiod' => '', 'endingdate' => '', 'loadratio' => '',
		'maxtime' => '', 'maxnumber' => '', 'maxidentical' => '', 'timegroup_id' => '-1', 'url' => '', 'url_timeout' => '', 'regex' => '');
	$sqllog = array();
	list($r, $out) = run(function () use ($post) { trunkbalance_add($post); });
	$ins = implode("\n", $sqllog);
	check('trunkbalance_add: unchecked boxes not posted -> saved, billing day Monday stored',
		strpos($ins, 'INSERT') !== false && strpos($ins, "'Monday'") !== false && isset($trunk_added), $ins);
	no_problems('trunkbalance_add without checkboxes', $out);
	$sqllog = array();
	list($r, $out) = run(function () use ($post) { trunkbalance_edit(1, $post); });
	check('trunkbalance_edit: saved with billing day', strpos(implode("\n", $sqllog), "billing_day = 'Monday'") !== false, implode("\n", $sqllog));
	no_problems('trunkbalance_edit without checkboxes', $out);
	$src = file_get_contents($root.'/trunkbalance/page.trunkbalance.php');
	check('page.trunkbalance.php: add defaults include timegroup_id', strpos($src, "'timegroup_id' => null") !== false);
	break;

case 'voicemail':
	require $root.'/voicemail/functions.inc.php';
	$answers = array('voicemail_admin' => array(array('variable' => 'VMX_OPTS_LOOP', 'value' => 's')));
	list($settings, $out) = run(function () { return voicemail_get_settings(array('general' => array()), 'dialplan'); });
	no_problems('voicemail_get_settings dialplan', $out);
	list($html, $out) = run(function () use ($root, $settings) {
		$direct_dial_opts = $voicemail_gain_opts = $vmx_timeout_opts = $vmx_repeat_opts = $vmx_loops_opts = array();
		ob_start(); include $root.'/voicemail/views/dialplan.php'; return ob_get_clean();
	});
	check('voicemail dialplan view: loop/dovm boxes use the saved VMX_OPTS_* settings',
		preg_match("/name='VMX_OPTS_LOOP' value='s'\s+checked/", (string)$html) === 1
		&& strpos((string)$html, "name='VMX_OPTS_DOVM'") !== false && strpos((string)$html, 'VM_OPTS_LOOP') === false,
		substr((string)$html, 0, 200));
	no_problems('voicemail dialplan view', $out."\n".$html);
	list($tz, $out) = run(function () { return voicemail_get_settings(array('general' => array()), 'tz'); });
	check('voicemail_get_settings tz without zonemessages: empty', $tz === array(), var_export($tz, true));
	no_problems('voicemail_get_settings tz without zonemessages', $out);
	list($tz, $out) = run(function () { return voicemail_get_settings(array('zonemessages' => array('eu' => 'Europe/Madrid|x')), 'tz'); });
	check('voicemail_get_settings tz: zones listed', $tz === array('eu' => 'Europe/Madrid|x'), var_export($tz, true));
	break;

case 'bosssecretary':
	class featurecode { function __construct($m, $f) { } function getCodeActive() { return '*37'; } }
	class StubAstman { public $puts = array(); function database_put($f, $k, $v) { $this->puts[] = "$k=$v"; } function database_deltree($k) { } }
	$astman = new StubAstman();
	$ext = new StubExt();
	$amp_conf = array();
	require $root.'/bosssecretary/functions.inc.php';
	$answers = array('bosssecretary_chief AS c' => array(
		array('id_group' => 1, 'boss_extension' => '7801', 'secretary_extension' => '7802', 'chief_extension' => null),
		array('id_group' => 1, 'boss_extension' => '7803', 'secretary_extension' => '7802', 'chief_extension' => null),
		array('id_group' => 2, 'boss_extension' => '7804', 'secretary_extension' => '7805', 'chief_extension' => '7806')));
	list($r, $out) = run(function () { bosssecretary_get_config('asterisk'); });
	check('bosssecretary_get_config: group without chief writes boss/secretary members',
		in_array('group/1/member/7801=boss', $astman->puts) && in_array('group/1/member/7803=boss', $astman->puts)
		&& in_array('group/1/member/7802=secretary', $astman->puts), implode(' ', $astman->puts));
	check('bosssecretary_get_config: chief of group 2 kept, no chief for group 1',
		in_array('group/2/member/7806=chief', $astman->puts) && !preg_grep('#^group/1/member/=#', $astman->puts), implode(' ', $astman->puts));
	no_problems('bosssecretary_get_config', $out);
	break;

case 'cidlookup':
	require $root.'/cidlookup/functions.inc.php';
	$post = array('description' => 'c', 'sourcetype' => 'internal', 'deptname' => '', 'http_host' => '', 'http_port' => '',
		'http_username' => '', 'http_password' => '', 'http_path' => '', 'http_query' => '', 'mysql_host' => '', 'mysql_dbname' => '',
		'mysql_query' => '', 'mysql_username' => '', 'mysql_password' => '', 'mysql_charset' => '', 'opencnam_account_sid' => 'SID',
		'opencnam_auth_token' => 'TOK', 'setvariable' => '', 'cache' => '');
	$sqllog = array();
	list($r, $out) = run(function () use ($post) { cidlookup_edit(1, $post); });
	no_problems('cidlookup_edit with the opencnam box unchecked', $out);
	check('cidlookup_edit: unchecked professional tier stores no SID/token', strpos(implode("\n", $sqllog), 'SID') === false, implode("\n", $sqllog));
	$post['opencnam_professional_tier'] = 'on';
	$sqllog = array();
	list($r, $out) = run(function () use ($post) { cidlookup_edit(1, $post); });
	check('cidlookup_edit: checked professional tier stores SID/token', strpos(implode("\n", $sqllog), "'SID'") !== false
		&& strpos(implode("\n", $sqllog), "'TOK'") !== false, implode("\n", $sqllog));
	break;

case 'dynroute':
	function recordings_get_file($id) { return 'x'; }
	require $root.'/dynroute/functions.inc.php';
	$ext = new StubExt();
	$answers = array('FROM dynroute where' => array(array('dynroute_id' => 1, 'displayname' => 'dr', 'sourcetype' => 'none',
		'enable_dtmf_input' => '', 'timeout' => '5', 'chan_var_name' => '', 'chan_var_name_res' => '', 'announcement_id' => '',
		'mysql_host' => '', 'mysql_query' => '')));
	list($r, $out) = run(function () { dynroute_get_config('asterisk'); });
	check('dynroute_get_config sourcetype none: context generated', count($ext->rows) > 0);
	no_problems('dynroute_get_config sourcetype none', $out);
	$sqllog = array();
	/* cada campo de texto del formulario se envía (vacío); gotoN sin destino */
	$post = array_fill_keys(array('agi_query', 'agi_var_name_res', 'annmsg_id', 'astvar_query', 'enable_dtmf_input', 'mysql_dbname',
		'mysql_host', 'mysql_password', 'mysql_query', 'mysql_username', 'odbc_func', 'odbc_query', 'timeout', 'url_query',
		'chan_var_name', 'chan_var_name_res'), '') + array('displayname' => 'dr', 'sourcetype' => 'none', 'goto0' => 'core0', 'core0' => 'app-blackhole,hangup,1', 'goto1' => '',
		'option1' => '');
	list($r, $out) = run(function () use ($post) { dynroute_do_edit(1, $post); });
	check('dynroute_do_edit: default destination saved', (bool)preg_grep('/app-blackhole,hangup,1/', array_map('strval', $sqllog)),
		implode("\n", array_map('strval', $sqllog)));
	no_problems('dynroute_do_edit with an empty gotoN', $out);
	break;

case 'ivr':
	require $root.'/ivr/functions.inc.php';
	list($r, $out) = run(function () { return ivr_save_entries(1, array('ext' => array(''), 'goto' => array(''))); });
	$em = array_values(array_filter($db->log, function ($l) { return is_array($l) && $l[0] === 'executeMultiple'; }));
	check('ivr_save_entries with no usable entry inserts an empty set', $r === true && $em && $em[0][1] === array(), var_export($em, true));
	no_problems('ivr_save_entries with no usable entry', $out);
	$db->log = array();
	list($r, $out) = run(function () { return ivr_save_entries(1, array('ext' => array('1', ''), 'goto' => array('app-blackhole,hangup,1', ''))); });
	$em = array_values(array_filter($db->log, function ($l) { return is_array($l) && $l[0] === 'executeMultiple'; }));
	check('ivr_save_entries: one usable entry inserted', $em && count($em[0][1]) === 1 && $em[0][1][0]['selection'] === '1', var_export($em, true));
	break;

case 'tts':
	require $root.'/tts/functions.inc.php';
	$ext = new StubExt();
	$answers = array('FROM tts_engines' => array(array('ttsengine_engine' => 'flite', 'ttsengine_cmd' => '/usr/bin/flite',
		'ttsengine_template' => 't')),
		'FROM tts ' => array(array('tts_id' => 1, 'tts_description' => 'a', 'tts_engine' => '', 'tts_text' => 'hi', 'dest' => 'x,y,1'),
			array('tts_id' => 2, 'tts_description' => 'b', 'tts_engine' => 'flite', 'tts_text' => 'hi', 'dest' => 'x,y,1')));
	list($r, $out) = run(function () { tts_get_config('asterisk'); });
	$agi = array();
	foreach ($ext->rows as $row) {
		if ($row[2] === 'ext_agi') {
			$agi[$row[1]] = $row[3][0];
		}
	}
	check('tts: entry without engine -> AGI with empty cmd/template', isset($agi['1']) && substr($agi['1'], -2) === ',,', var_export($agi, true));
	check('tts: entry with engine keeps its cmd/template', isset($agi['2'])
		&& substr($agi['2'], -strlen(base64_encode('/usr/bin/flite').','.base64_encode('t'))) === base64_encode('/usr/bin/flite').','.base64_encode('t'),
		var_export($agi, true));
	no_problems('tts_get_config', $out);
	break;

case 'timeconditions':
	require $root.'/timeconditions/functions.inc.php';
	list($html, $out) = run(function () { return timeconditions_timegroups_drawtimeselects('times[1]', '08:00|mon|15|jan', 'x'); });
	no_problems('timegroup with a single hour/day/month-day/month', $out);
	check('timegroup single day: Monday selected as start and finish',
		preg_match_all('/<option value="mon"\s*selected/', (string)$html) === 2, '');
	check('timegroup single month day/month: 15 and January selected twice',
		preg_match_all('/<option value="15"\s*selected/', (string)$html) >= 2 && preg_match_all('/<option value="jan"\s*selected/', (string)$html) === 2, '');
	list($html, $out) = run(function () { return timeconditions_timegroups_drawtimeselects('times[2]', '08:00-17:00|mon-fri|1-15|jan-mar', 'x'); });
	no_problems('timegroup with ranges', $out);
	check('timegroup ranges: fri selected as finish', preg_match('/<option value="fri"\s*selected/', (string)$html) === 1, '');
	break;

case 'sources':
	/* correcciones a nivel de página cuyas páginas necesitan toda la GUI para renderizarse */
	$src = file_get_contents($root.'/core/functions.inc.php');
	check("core devices page: device_user read with ?? (no undefined key)", strpos($src, "(\$deviceInfo['device_user'] ?? null) != 'none'") !== false);
	$src = file_get_contents($root.'/core/page.routing.php');
	check('core routing page: state of a missing trunk read with ??', strpos($src, "(\$trunkstate[\$trunk] ?? '')") !== false);
	$src = file_get_contents($root.'/recordings/page.recordings.php');
	check('recordings side bar: urlencode() of a string', strpos($src, 'urlencode((string)$num)') !== false);
	$src = file_get_contents($root.'/queues/functions.inc/dialplan.php');
	check('queues dialplan: $cos initialised, $bmo tested with empty()', strpos($src, "\$cos = null;") !== false
		&& strpos($src, 'if (!empty($bmo) && $bmo->Cos') !== false);
	$src = file_get_contents($root.'/voicemail/views/dialplan.php');
	check('voicemail dialplan view: $tabindex initialised', strpos($src, '$tabindex = isset($tabindex) ? $tabindex : 0;') !== false);
	break;
}
