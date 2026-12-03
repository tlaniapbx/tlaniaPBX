<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Prueba de regresión de los defectos hallados al recorrer y guardar los 60 módulos
 * por defecto en AlmaLinux 10 (PHP 8.5, MariaDB 11.8 con su sql_mode por defecto
 * STRICT_TRANS_TABLES, Asterisk 24):
 *
 *  - callback: un "Delay Before Callback" vacío (el valor por defecto del formulario) se
 *    insertaba como '' en la columna INT sleep; MariaDB en modo estricto lo rechaza y
 *    el alta/edición moría con "Incorrect integer value".
 *  - hotelwakeup: un valor datetime-local vacío o mal formado llegaba a
 *    mktime('') -> TypeError de PHP 8 (HTTP 500) en lugar del mensaje "insufficient
 *    data".
 *  - parking: un lote con parkpos vacío/no numérico hacía que
 *    "$parkpos1 + $lot['numslots']" lanzara un TypeError en el registro de
 *    extensiones y en el generador de dialplan, abortando retrieve_conf (Apply
 *    Config) en todo el sistema.
 *  - queues: queues_additional.conf conservaba eventwhencalled/eventmemberstatus
 *    (eliminados en Asterisk 12) y monitor-type (eliminado en Asterisk 21);
 *    app_queue registra "Unknown keyword" por cada uno en cada recarga.
 *
 * Cada caso se ejecuta en su propio proceso hijo bajo E_ALL. Defina BACKLOG_ROOT para
 * ejecutarla contra otra copia del código.
 *
 * Uso: php framework/tests/default_modules_strict_php85_test.php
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
	$cases = array('callback', 'hotelwakeup', 'parking', 'queues');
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
function __($s) { return $s; }
function _dgettext($d, $s) { return $s; }
register_shutdown_function(function () { echo "CASE DONE\n"; });

/* Stubs genéricos de aplicaciones de dialplan: new ext_xxx(...) registra sus argumentos. */
spl_autoload_register(function ($cls) {
	if (strpos($cls, 'ext_') === 0) {
		eval("class $cls { public \$args; function __construct() { \$this->args = func_get_args(); } }");
	}
});
class StubExt {
	public $rows = array();
	function add($ctx, $exten, $label, $app) { $this->rows[] = array($ctx, (string)$exten, get_class($app), $app->args); }
}

switch ($case) {

case 'callback':
	/* Stub de PEAR DB que rechaza '' para la columna INT sleep como MariaDB en modo estricto */
	class DB { static function IsError($r) { return $r instanceof DBErr; } }
	class DBErr { function getDebugInfo() { return 'Incorrect integer value'; } }
	class StubDB {
		public $params = array();
		function query($sql, $params = array()) {
			$this->params[] = $params;
			$sleep = $params[4];   // sleep es el 5.º marcador de posición en INSERT y UPDATE
			return ($sleep === '' || !is_numeric($sleep)) ? new DBErr() : true;
		}
		function insert_id() { return 7; }
	}
	function die_tlaniapbx($m) { echo "DIED: $m\n"; throw new Exception('died'); }
	$db = new StubDB();
	$amp_conf = array();
	require $root.'/callback/functions.inc.php';
	$post = array('description' => 'cb', 'callbacknum' => '7801', 'deptname' => '', 'sleep' => '',
		'goto0' => 'core0', 'core0' => 'app-blackhole,hangup,1');
	ob_start();
	try { $id = callback_add($post); } catch (Exception $e) { $id = null; }
	$out = ob_get_clean();
	echo $out;
	check('callback_add: empty sleep (form default) is saved, not rejected', $id === 7, $out);
	check('callback_add: empty sleep is stored as 0', end($db->params)[4] === '0', var_export(end($db->params), true));
	$post['sleep'] = '15';
	ob_start();
	try { callback_edit(7, $post); $ok = true; } catch (Exception $e) { $ok = false; }
	$out = ob_get_clean();
	check('callback_edit: numeric sleep kept as is', $ok && end($db->params)[4] === '15', $out.var_export(end($db->params), true));
	$post['sleep'] = '';
	ob_start();
	try { callback_edit(7, $post); $ok = true; } catch (Exception $e) { $ok = false; }
	$out = ob_get_clean();
	check('callback_edit: empty sleep is stored as 0', $ok && end($db->params)[4] === '0', $out);
	no_problems('callback', $out);
	break;

case 'hotelwakeup':
	class Redirected extends Exception { }
	function redirect_standard() { throw new Redirected(); }
	function hotelwakeup_getconfig() { return array('maxretries' => 3, 'retrytime' => 60, 'waittime' => 60, 'cnam' => 'W', 'cid' => '1'); }
	function hotelwakeup_gencallfile($foo) { $GLOBALS['generated'] = $foo; return 'x'; }
	$page = $root.'/hotelwakeup/page.hotelwakeup.php';
	foreach (array('' => 'empty', '2030-01-01' => 'date only', 'garbage' => 'malformed') as $dt => $label) {
		$_SESSION = array();
		$_POST = array('action' => 'add', 'ExtBox' => '7801', 'datetime' => $dt);
		$generated = null;
		ob_start();
		try { include $page; $r = false; } catch (Redirected $e) { $r = true; } catch (Throwable $e) { $r = get_class($e).': '.$e->getMessage(); }
		$out = ob_get_clean();
		check("hotelwakeup add, $label datetime: error message and redirect, no exception",
			$r === true && isset($_SESSION['msgtype']) && $_SESSION['msgtype'] === 'error' && $generated === null,
			var_export($r, true).' '.$out);
		no_problems("hotelwakeup add, $label datetime", $out);
	}
	$_SESSION = array();
	$_POST = array('action' => 'add', 'ExtBox' => '7801', 'datetime' => '2030-01-01T07:05');
	$generated = null;
	ob_start();
	try { include $page; $r = false; } catch (Redirected $e) { $r = true; } catch (Throwable $e) { $r = get_class($e).': '.$e->getMessage(); }
	$out = ob_get_clean();
	check('hotelwakeup add, valid datetime: call file for that time and extension',
		$r === true && is_array($generated) && $generated['time'] === mktime(7, 5, 0, 1, 1, 2030) && $generated['ext'] === '7801',
		var_export($r, true).' '.var_export($generated, true));
	no_problems('hotelwakeup add, valid datetime', $out);
	break;

case 'parking':
	$lots = array(
		1 => array('id' => 1, 'name' => 'Default Lot', 'parkext' => '70', 'parkpos' => '71', 'numslots' => '3',
			'alertinfo' => '', 'autocidpp' => 'none', 'cidpp' => '', 'announcement_id' => null,
			'comebacktoorigin' => 'yes', 'dest' => 'app-blackhole,hangup,1'),
		2 => array('id' => 2, 'name' => 'Broken', 'parkext' => '', 'parkpos' => '', 'numslots' => '4',
			'alertinfo' => '', 'autocidpp' => 'none', 'cidpp' => '', 'announcement_id' => null,
			'comebacktoorigin' => 'yes', 'dest' => ''),
	);
	function parking_get($id = '') { return $id === 'all' ? $GLOBALS['lots'] : $GLOBALS['lots'][$id]; }
	require $root.'/parking/functions.inc/registries.php';
	require $root.'/parking/functions.inc/dialplan.php';
	ob_start();
	try { $list = parking_check_extensions(true); $err = ''; } catch (Throwable $e) { $list = null; $err = get_class($e).': '.$e->getMessage(); }
	$out = ob_get_clean();
	check('parking_check_extensions: a lot with an empty parkpos does not throw', $list !== null, $err);
	check('parking_check_extensions: valid lot registers its ParkCall and slots 71-73',
		is_array($list) && isset($list['70'], $list[71], $list[72], $list[73]) && !isset($list[74]),
		is_array($list) ? implode(',', array_keys($list)) : '');
	no_problems('parking_check_extensions', $out);

	$ext = new StubExt();
	ob_start();
	try { parking_generate_sub_return_routing($lots[2], 'park-dial'); parking_generate_sub_return_routing($lots[1], 'park-dial'); $err = ''; }
	catch (Throwable $e) { $err = get_class($e).': '.$e->getMessage(); }
	$out = ob_get_clean();
	check('parking_generate_sub_return_routing: a lot with an empty parkpos does not throw', $err === '', $err);
	$slots = array();
	foreach ($ext->rows as $r) {
		if ($r[0] === 'park-return-routing' && $r[2] === 'ext_goto' && $r[3] === array('1', '70')) {
			$slots[] = $r[1];
		}
	}
	check('parking_generate_sub_return_routing: valid lot routes slots 71-73 back to 70',
		$slots === array('71', '72', '73'), implode(',', $slots));
	no_problems('parking_generate_sub_return_routing', $out);
	$src = file_get_contents($root.'/parking/functions.inc/dialplan.php');
	check('parking dialplan.php: every parkpos/numslots sum is cast to int',
		substr_count($src, "(int)\$lot['parkpos']") === 2 && substr_count($src, "+ (int)\$lot['numslots']") === 2
		&& !preg_match("/= \\\$lot\['parkpos'\];/", $src));
	break;

case 'queues':
	define('IPBX_LOG_NOTICE', 'NOTICE');
	class StubQDB {
		function getAll($q, $m = null) { return array(); }
		function IsError($r) { return false; }
	}
	class notifications {
		static function create($db) { return new notifications(); }
		function delete($a, $b) { }
		function add_error() { }
	}
	$db = new StubQDB();
	$amp_conf = array('USEQUEUESTATE' => false);
	function core_devices_list() { return array(); }
	function core_users_list() { return array(array('7801', 'Agent')); }
	function queues_list() { return array(array('7890', 'Q')); }
	function queues_get($id, $conf = false) {
		return array('strategy' => 'ringall', 'eventwhencalled' => 'yes', 'eventmemberstatus' => 'no',
			'monitor-format' => 'wav', 'retry' => '5', 'member' => array('Local/7801@from-queue/n,0'));
	}
	function queues_get_qnostate($e) { return 'usestate'; }
	function queues_check_compoundrecordings() { return array(); }
	function tlaniapbx_log() { }
	require $root.'/queues/functions.inc/queue_conf.php';
	$qc = new queues_conf();
	foreach (array('24.0.0' => true, '11.25.0' => false) as $ver => $modern) {
		ob_start();
		$conf = $qc->generate_queues_additional($ver);
		$out = ob_get_clean();
		$has = function ($k) use ($conf) { return preg_match('/^'.preg_quote($k, '/').'=/m', $conf) === 1; };
		if ($modern) {
			check("queues_additional.conf on Asterisk $ver: no eventwhencalled/eventmemberstatus/monitor-type",
				!$has('eventwhencalled') && !$has('eventmemberstatus') && !$has('monitor-type'), $conf);
		} else {
			check("queues_additional.conf on Asterisk $ver: eventwhencalled/eventmemberstatus/monitor-type kept",
				$has('eventwhencalled') && $has('eventmemberstatus') && $has('monitor-type'), $conf);
		}
		check("queues_additional.conf on Asterisk $ver: other keywords and members unchanged",
			$has('strategy') && strpos($conf, "retry=5\n") !== false
			&& strpos($conf, 'member=Local/7801@from-queue/n,0,Agent,hint:7801@ext-local') !== false, $conf);
		no_problems("queues_additional.conf on Asterisk $ver", $out);
	}
	break;
}
