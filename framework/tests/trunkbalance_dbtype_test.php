<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * El AGI de trunkbalance (sqltrunkbal.php) solo aceptaba AMPDBENGINE "mysql". Desde que
 * tlaniaPBX usa PEAR DB 1.12 el único motor es "mysqli", así que en cada llamada saliente por una
 * troncal con trunkbalance el log decía:
 *   "SEVERE: Unknown database type: mysqli" / "SEVERE: Unable to connect to database."
 * y las reglas de balanceo nunca se leían (siempre "No balancing rules are defined"). Se vio en el
 * log de un servidor de prueba durante una llamada real por una troncal.
 *
 * Uso: php framework/tests/trunkbalance_dbtype_test.php   (exit 1 si falla)
 */
error_reporting(E_ALL);
$failures = 0;
function check($name, $ok, $detail = '')
{
    global $failures;
    echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? " -- $detail" : '')."\n";
    if (!$ok) $failures++;
}
$repo = dirname(__DIR__, 2);
require_once $repo.'/trunkbalance/agi-bin/sqltrunkbal.php';

function connect_with($dbtype)
{
    $r = new ReflectionClass('AGIDB');
    $o = $r->newInstanceWithoutConstructor();
    $o->dbtype = $dbtype;
    foreach (array('dbhost' => '127.0.0.1', 'dbuser' => 'nadie', 'dbpass' => 'x', 'dbfile' => '/nonexistent/x.db') as $k => $v) {
        $p = $r->getProperty($k);
        $p->setValue($o, $v);
    }
    $o->dbname = 'nada';
    ob_start();                       // debug() imprime cuando no hay AGI
    $o->sql_database_connect();
    ob_end_clean();
    return (string)$o->errstr;
}

foreach (array('mysql', 'mysqli') as $t) {
    $err = connect_with($t);
    check("AMPDBENGINE=$t is a known database type", strpos($err, 'Unknown database type') === false, $err);
    check("AMPDBENGINE=$t tries the MySQL connection", strpos($err, 'MySQL') !== false, $err);
}
check('an unknown engine is still refused', strpos(connect_with('oracle'), 'Unknown database type') !== false);

echo $failures ? "$failures FAILED\n" : "ALL PASS\n";
exit($failures ? 1 : 0);
