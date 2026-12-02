<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Prueba de regresión de inyección SQL para miscdests (hallada por la revisión de la
 * prueba CRUD web del 2026-11-16): miscdests_get/del/update interpolaban $id, que proviene
 * del extdisplay de la petición, directamente en el SQL.
 *
 * Uso: php -d error_reporting=-1 framework/tests/miscdests_sql_test.php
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
define('TLANIAPBX_IS_AUTH', true);
define('DB_FETCHMODE_ASSOC', 2);
$queries = array();
function sql($q, $type = 'query', $mode = null) { $GLOBALS['queries'][] = $q; return array(); }
function sql_formattext($v) { return "'".addslashes($v)."'"; }
require __DIR__.'/../../miscdests/functions.inc.php';

$hostile = '1 OR 1=1; DROP TABLE miscdests';
miscdests_get($hostile);
miscdests_del($hostile);
miscdests_update($hostile, 'desc', '7701');
check('three queries issued', count($queries) === 3, var_export($queries, true));
foreach ($queries as $q) {
	check("id is an integer in: $q", preg_match('/WHERE id = \d+$/', $q) === 1 && strpos($q, 'OR 1=1') === false);
}
$queries = array();
miscdests_get('7');
check('a normal id still selects that row', $queries === array('SELECT id, description, destdial FROM miscdests WHERE id = 7'), var_export($queries, true));
echo $failures ? "FAILED: $failures\n" : "ALL PASS\n";
exit($failures ? 1 : 0);
