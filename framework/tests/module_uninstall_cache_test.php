<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Prueba de regresión TD-56 (reproducido en Asterisk 24 / PHP 8.5: desinstalar
 * `queues` y ejecutar retrieve_conf moría).
 *  1. module_uninstall() eliminaba la fila del módulo pero no invalidaba la
 *     lista de módulos en caché (module_xml mod_serialized), a diferencia de module_install()
 *     y _module_setenabled(): module_getinfo(false, MODULE_STATUS_ENABLED)
 *     seguía devolviendo el módulo, así que retrieve_conf ejecutaba sus *_check_extensions()
 *     contra tablas eliminadas.
 *  2. die_tlaniapbx() formateaba cada argumento del backtrace con trim()/
 *     htmlspecialchars(); un argumento arreglo u objeto lanzaba un TypeError en
 *     PHP 8 y ocultaba el mensaje de error real.
 *
 * Usage: php -d error_reporting=-1 framework/tests/module_uninstall_cache_test.php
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
$lib = dirname(__DIR__).'/amp_conf/htdocs/admin/libraries';

if (($argv[1] ?? '') === 'die') {
	/* hijo: die_tlaniapbx() alcanzado mediante marcos cuyos argumentos son un arreglo y un objeto */
	$amp_conf = array('DIE_TLANIAPBX_VERBOSE' => false);
	function __($s) { return $s; }
	require $lib.'/utility.functions.php';
	function failing_lookup(array $rows, $obj) { die_tlaniapbx('Table asterisk.queues_config doesn\'t exist'); }
	failing_lookup(array('a' => 1), new ArrayObject(array()));
	exit(0);
}

$out = shell_exec(escapeshellarg(PHP_BINARY).' -d error_reporting=-1 '.escapeshellarg(__FILE__).' die 2>&1');
check('die_tlaniapbx() with array/object frame args shows the real message',
	strpos($out, "Table asterisk.queues_config doesn't exist") !== false, substr($out, 0, 300));
check('die_tlaniapbx() does not throw a TypeError while formatting the trace',
	strpos($out, 'TypeError') === false && strpos($out, 'Uncaught') === false, substr($out, 0, 300));

$src = file_get_contents($lib.'/module.functions.php');
$body = preg_match('/^function module_uninstall\(.*?^}$/ms', $src, $m) ? $m[0] : '';
check('module_uninstall() found', $body !== '');
check('module_uninstall() invalidates the cached module list after deleting the row',
	preg_match('/DELETE FROM modules.*modulelist::create\(\$db\);\s*\$modulelist->invalidate\(\);/s', $body) === 1);

echo $failures ? "FAILED: $failures\n" : "ALL PASS\n";
exit($failures ? 1 : 0);
