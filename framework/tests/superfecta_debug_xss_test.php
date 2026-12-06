<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Página web de depuración de CID Superfecta: el nombre que devuelve una fuente (un servicio
 * externo o una base de datos) se imprimía sin escapar, así que un nombre como
 * <svg onload=alert(1)> se ejecutaba en el navegador del administrador.
 * - superfecta_single::get_results() imprime el resultado escapado.
 * - superfecta_multi::run_child() muestra «Returned Result was:» escapado, y el padre escapa
 *   «Winning CNAM child source …, with:».
 * - Un nombre normal se sigue mostrando igual.
 * Las fuentes y la base de datos se sustituyen por stubs; sin red.
 * Uso: php framework/tests/superfecta_debug_xss_test.php  (termina con 1 ante cualquier FAIL)
 */
error_reporting(E_ALL);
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

$root = dirname(__DIR__, 2);
require $root.'/superfecta/includes/superfecta_base.php';
require $root.'/superfecta/includes/processors/superfecta_single.php';
require $root.'/superfecta/includes/processors/superfecta_multi.php';

class DB {
	static function IsError($x) { return false; }
}
class FakeDb {
	function getAssoc($sql, $force = false, $params = array()) { return array(); }
	function quoteSmart($v) { return "'".addslashes((string) $v)."'"; }
	function query($sql) { return true; }
}

$hostile = '<svg onload=alert(1)>';
$tmp = sys_get_temp_dir().'/superfecta_xss_'.getmypid();
mkdir($tmp);
register_shutdown_function(function () use ($tmp) {
	array_map('unlink', glob("$tmp/*"));
	rmdir($tmp);
});

/* Fuente de prueba que devuelve el nombre indicado. */
function make_source($tmp, $class, $name) {
	file_put_contents("$tmp/source-$class.module", '<?php class '.$class.' extends superfecta_base {'
		.' function get_caller_id($n, $p = array()) { return '.var_export($name, true).'; } }');
}
make_source($tmp, 'XssHostile', $hostile);
make_source($tmp, 'XssNormal', 'JOHN DOE');

function run_single($tmp, $source) {
	$p = new superfecta_single();
	$p->setDebug(DEBUG_INFO);
	$p->scheme_name = 'test';
	$p->scheme_param = array('sources' => $source);
	$p->path_location = $tmp;
	$p->set_DB(new FakeDb());
	$p->set_TrunkInfo(array('callerid' => '5551234567'));
	ob_start();
	$p->get_results();
	return ob_get_clean();
}

/* Hijo multifecta con su id fijado (la propiedad es protegida). */
class MultiChildProbe extends superfecta_multi {
	function set_child_id($id) { $this->multifecta_id = $id; }
	// flush_buffers() vacía los búferes de salida y la prueba no podría capturar el texto
	function flush_buffers() { }
}

function run_child($tmp, $source) {
	$p = new MultiChildProbe();
	$p->setDebug(DEBUG_INFO);
	$p->scheme_name = 'test';
	$p->source = $source;
	$p->path_location = $tmp;
	$p->set_DB(new FakeDb());
	$p->set_TrunkInfo(array('callerid' => '5551234567'));
	$p->set_child_id(7);
	ob_start();
	$p->run_child();
	return ob_get_clean();
}

/* ---- 1. procesador single ------------------------------------------------- */

$out = run_single($tmp, 'XssHostile');
check('single: a hostile name is not printed as HTML', strpos($out, '<svg') === false, $out);
check('single: a hostile name is printed escaped', strpos($out, "'&lt;svg onload=alert(1)&gt;'<br>") !== false, $out);
$out = run_single($tmp, 'XssNormal');
check('single: a normal name renders unchanged', strpos($out, "'JOHN DOE'<br>\nresult <img src='images/scrollup.gif'> took ") === 0, $out);

/* ---- 2. procesador multi (hijo) ------------------------------------------- */

$out = run_child($tmp, 'XssHostile');
check('multi child: a hostile name is not printed as HTML', strpos($out, '<svg') === false, $out);
check('multi child: a hostile name is printed escaped', strpos($out, 'Returned Result was: &lt;svg onload=alert(1)&gt;') !== false, $out);
$out = run_child($tmp, 'XssNormal');
check('multi child: a normal name renders unchanged', strpos($out, '<br/>Returned Result was: JOHN DOE<br/>') !== false, $out);

/* ---- 3. procesador multi (padre) ------------------------------------------ */

$code = file_get_contents($root.'/superfecta/includes/processors/superfecta_multi.php');
check('multi parent: the winning CNAM is escaped before it is printed',
	preg_match('/"Winning CNAM child source " \. \$winning_child_id \. ":" \. \$winning_source \. ", with: " \. htmlspecialchars\(\$first_caller_id, ENT_QUOTES, \'ISO-8859-1\'\)/', $code) === 1);

check('no PHP warnings', $messages === array(), implode("\n", $messages));

if ($failures > 0) {
	echo "$failures check(s) failed\n";
	exit(1);
}
echo "all checks passed\n";
