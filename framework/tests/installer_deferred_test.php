<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Pruebas deterministas de las correcciones diferidas del instalador/motor:
 * - install_root_prepare_parent(): un directorio que root creó pero no pudo
 *   entregar al usuario de instalación (fallo de lchown/lchgrp) se informa y se elimina
 *   (root simulado con unshare -r, donde chown a un uid sin mapear falla);
 * - un fallo parcial de copia aún guarda installed-config.md5, con el nuevo
 *   md5 solo para los archivos realmente copiados (install_run_file_queue() registra
 *   qué destinos fallaron, install_config_md5_merge() conserva la entrada
 *   anterior para esos);
 * - el AGI de consulta MySQL: una respuesta base64 no decodificable se registra y no da
 *   ningún resultado (sin consulta, fetchid sigue en 0);
 * - ipbx_ami_failure_detail(): una contraseña AMI muy corta se enmascara solo como
 *   token completo, las más largas en todas partes.
 *
 * Uso: php framework/tests/installer_deferred_test.php
 * Imprime una línea PASS/FAIL por cada aserción; termina con código 1 si alguna aserción falla.
 */

error_reporting(E_ALL);
$php_messages = array();
set_error_handler(function ($errno, $errstr, $errfile, $errline) use (&$php_messages) {
	if (!(error_reporting() & $errno)) {
		return true; // silenciado con @ (el código maneja el fallo por sí mismo)
	}
	$php_messages[] = "$errstr ($errfile:$errline)";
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
$said = array();
function out($m) { global $said; $said[] = $m; }
function outn($m) { global $said; $said[] = $m; }
function debug($m) {}

$fw = dirname(__DIR__);
$lib = $fw.'/libtlaniapbx.install.php';
require_once $lib;

$tmp = rtrim(sys_get_temp_dir(), '/').'/installer_deferred_test.'.getmypid().'.'.mt_rand();
mkdir($tmp, 0700);

function run_cmd(array $argv, &$out) {
	$p = proc_open($argv, array(1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes);
	if (!is_resource($p)) {
		$out = '';
		return -1;
	}
	$out = stream_get_contents($pipes[1]).stream_get_contents($pipes[2]);
	fclose($pipes[1]);
	fclose($pipes[2]);
	return proc_close($p);
}

/* ---- 1. fallo de lchown en install_root_prepare_parent ------------------- */

if (run_cmd(array('unshare', '-r', 'true'), $o) === 0) {
	$code = 'function out($m) {} function outn($m) {} function debug($m) {}
		require $argv[1];
		$runas_uid = (int) $argv[3]; $runas_gid = (int) $argv[3];
		$r = install_root_prepare_parent($argv[2]."/admin/modules");
		echo "R=", var_export($r, true), "\n";';
	foreach (array('fail' => 4242, 'ok' => 0) as $case => $uid) {
		$base = "$tmp/pp_$case";
		mkdir($base, 0755);
		$rc = run_cmd(array('unshare', '-r', PHP_BINARY, '-r', $code, $lib, $base, (string) $uid), $o);
		if ($case === 'fail') {
			check('prepare_parent: lchown to an unmapped user fails -> error returned, directory removed',
				strpos($o, "R='cannot give $base/admin to 4242:4242'") !== false && !file_exists("$base/admin"), trim($o));
		} else {
			check('prepare_parent: lchown succeeds -> null, directory kept',
				strpos($o, 'R=NULL') !== false && is_dir("$base/admin"), trim($o));
		}
	}
	// el error llega a quienes llaman a install_file_ops() (ruta de root, worker rechazado)
	$base = "$tmp/pp_ops";
	mkdir($base, 0755);
	$code = 'function out($m) { echo "out: $m\n"; } function outn($m) {} function debug($m) {}
		require $argv[1];
		$runas_uid = 4242; $runas_gid = 4242;
		$r = install_file_ops(array(array("op" => "mkdir", "path" => $argv[2]."/admin", "mode" => 0755)));
		echo "E=", implode(" | ", $r["errors"]), "\nF=", implode(",", $r["failed"]), "\n";';
	run_cmd(array('unshare', '-r', PHP_BINARY, '-r', $code, $lib, $base), $o);
	check('install_file_ops: a failed hand-over is listed in the errors, the operation marked failed',
		strpos($o, "cannot give $base/admin to 4242:4242") !== false && strpos($o, "F=0\n") !== false, trim($o));
} else {
	echo "SKIP: unshare -r not available for install_root_prepare_parent\n";
}

/* ---- 2. installed-config.md5 tras un fallo parcial de copia --------------- */

$src = "$tmp/src";
mkdir($src);
file_put_contents("$src/a.conf", "a\n");
file_put_contents("$src/b.conf", "b\n");
mkdir("$tmp/dst");
$ops = array(
	array('op' => 'copy', 'src' => "$src/a.conf", 'dst' => "$tmp/dst/a.conf", 'mode' => null),
	array('op' => 'copy', 'src' => "$src/b.conf", 'dst' => "$tmp/nodir/b.conf", 'mode' => null),
);
$install_errors = array();
$n = install_run_file_queue($ops);
check('install_run_file_queue: one failure counted and reported', $n === 1 && count($install_errors) === 1, var_export($install_errors, true));
check('install_run_file_queue: the failed destination (only it) is recorded',
	isset($install_file_queue_failed) && $install_file_queue_failed === array("$tmp/nodir/b.conf" => true),
	var_export(isset($install_file_queue_failed) ? $install_file_queue_failed : null, true));

$new = array('/astetc/a.conf' => md5("a\n"), '/astetc/b.conf' => md5("b\n"), '/astetc/c.conf' => md5("c\n"));
$prev = array('/astetc/a.conf' => str_repeat('1', 32), '/astetc/b.conf' => str_repeat('2', 32));
$dst_of = array('/astetc/a.conf' => "$tmp/dst/a.conf", '/astetc/b.conf' => "$tmp/nodir/b.conf", '/astetc/c.conf' => "$tmp/nodir/c.conf");
$failed = array("$tmp/nodir/b.conf" => true, "$tmp/nodir/c.conf" => true);
$map = function_exists('install_config_md5_merge') ? install_config_md5_merge($new, $prev, $dst_of, $failed) : null;
check('md5 merge: copied file gets the new md5, failed one keeps the previous, failed without previous is left out',
	$map === array('/astetc/a.conf' => md5("a\n"), '/astetc/b.conf' => str_repeat('2', 32)), var_export($map, true));
$map = function_exists('install_config_md5_merge') ? install_config_md5_merge($new, $prev, $dst_of, array()) : null;
check('md5 merge: no failure -> the new map unchanged', $map === $new, var_export($map, true));

// install_amp guarda el mapa fusionado aunque una copia haya fallado
$ia = (string) file_get_contents($fw.'/install_amp');
check('install_amp: installed-config.md5 is saved after a partial failure (merged map), not skipped',
	strpos($ia, '!$num_failed && !install_config_md5_save') === false
	&& preg_match('/install_config_md5_merge\(\$install_config_md5_new, \$install_config_md5_prev, \$install_config_md5_dst, \$install_file_queue_failed\)/', $ia) === 1
	&& strpos($ia, 'install_config_md5_save($install_config_md5_file, $install_config_md5_save_map)') !== false);

// install_config_overwrite registra adónde va cada archivo de configuración
$GLOBALS['check_md5s'] = false;
$install_config_md5_new = array();
$install_config_md5_dst = array();
$nw = false;
install_config_overwrite("$src/a.conf", "$tmp/dst/a.conf", '/astetc/a.conf', array(), $nw);
check('install_config_overwrite: destination recorded per shipped file',
	isset($install_config_md5_dst['/astetc/a.conf']) && $install_config_md5_dst['/astetc/a.conf'] === "$tmp/dst/a.conf");

/* ---- 3. AGI de consulta MySQL: respuesta base64 no decodificable ---------------------- */

require_once $fw.'/amp_conf/agi-bin/tlaniapbx-mysql-lookup.php';

class DeferredFakeResult {
	public $rows;
	public function __construct($rows) { $this->rows = $rows; }
	public function fetch_row() { return $this->rows ? array_values(array_shift($this->rows)) : null; }
	public function fetch_assoc() { return $this->rows ? array_shift($this->rows) : null; }
	public function free() {}
}
class DeferredFakeLink {
	public $queries = array();
	public $rows;
	public $error = '';
	public function __construct($rows) { $this->rows = $rows; }
	public function real_escape_string($s) { return addslashes($s); }
	public function query($sql) { $this->queries[] = $sql; return new DeferredFakeResult($this->rows); }
	public function close() {}
}
class DeferredFakeAgi {
	public $reply;
	public $set = array();
	public $log = array();
	public function __construct($reply) { $this->reply = $reply; }
	public function get_full_variable($e) { return $this->reply; }
	public function set_variable($n, $v) { $this->set[$n] = $v; }
	public function verbose($m, $l = 1) { $this->log[] = $m; }
}
file_put_contents("$tmp/amportal.conf", "AMPDBENGINE=mysql\nAMPDBHOST=localhost\nAMPDBUSER=u\nAMPDBPASS=p\nAMPDBNAME=asterisk\nAMPWEBROOT=$fw/amp_conf/htdocs\n");
$source_row = array('cidlookup_id' => '3', 'sourcetype' => 'mysql', 'mysql_host' => 'crm', 'mysql_dbname' => 'crm',
	'mysql_username' => 'x', 'mysql_password' => 'y', 'mysql_charset' => '', 'mysql_query' => "SELECT name FROM p WHERE phone='[NUMBER]'");
foreach (array('undecodable' => '%%%not-base64%%%', 'valid' => base64_encode('5551234')) as $case => $reply) {
	$crm = new DeferredFakeLink(array(array('Alice')));
	$links = array(new DeferredFakeLink(array($source_row)), $crm);
	$agi = new DeferredFakeAgi($reply);
	tlaniapbx_mysql_lookup_run(array('cidlookup', '3', 'CALLERID(name)'), $agi, "$tmp/amportal.conf",
		function ($p) use (&$links) { return array_shift($links); });
	if ($case === 'undecodable') {
		check('AGI: undecodable base64 reply -> no query, no result (fetchid 0), one log line',
			count($crm->queries) === 0 && $agi->set === array('fetchid' => '0') && count($agi->log) === 1
			&& strpos($agi->log[0], 'not valid base64') !== false, var_export(array($crm->queries, $agi->set, $agi->log), true));
	} else {
		check('AGI: a valid reply still runs the query and sets the result',
			count($crm->queries) === 1 && strpos($crm->queries[0], "'5551234'") !== false
			&& isset($agi->set['CALLERID(name)']) && $agi->set['CALLERID(name)'] === 'Alice' && $agi->log === array(),
			var_export(array($crm->queries, $agi->set, $agi->log), true));
	}
}

/* ---- 4. enmascaramiento del detalle de fallo de AMI --------------------------------------- */

// en un hijo: utility.functions.php también define out()
$code = 'function __($s) { return $s; } define("TLANIAPBX_IS_AUTH", true);
	require $argv[1];
	foreach (array(array("ab", "cannot write /etc/asterisk/manager.conf: disabled by label"),
		array("ab", "login ab rejected, user=\\"ab\\""), array("ab", "secret = ab"),
		array("S3cr3t", "value xS3cr3ty rejected")) as $c) {
		$GLOBALS["amp_conf"] = array("AMPMGRPASS" => $c[0]);
		echo ipbx_ami_failure_detail($c[1]), "\n";
	}';
run_cmd(array(PHP_BINARY, '-d', 'error_reporting=-1', '-r', $code, $fw.'/amp_conf/htdocs/admin/libraries/utility.functions.php'), $o);
$d = explode("\n", $o);
check('short password: unrelated text is not masked',
	$d[0] === 'AMI failure details: cannot write /etc/asterisk/manager.conf: disabled by label', $o);
check('short password: masked as a whole token',
	isset($d[1]) && $d[1] === 'AMI failure details: login ******** rejected, user="********"', $o);
check('short password: secret = value still masked', isset($d[2]) && $d[2] === 'AMI failure details: secret = ********', $o);
check('password of 4+ characters: masked everywhere (also inside words)',
	isset($d[3]) && $d[3] === 'AMI failure details: value x********y rejected', $o);

/* ---- limpieza ------------------------------------------------------------- */

exec('rm -rf '.escapeshellarg($tmp));
check('no PHP warnings or notices', !count($php_messages), implode("\n  ", $php_messages));

echo "\n";
if ($failures > 0) {
	echo "$failures assertion(s) failed\n";
	exit(1);
}
echo "all assertions passed\n";
