<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Columnas CEL lo bastante anchas para lo que escribe Asterisk (hallado en un servidor real):
 * en un bridge con varios canales (paging, conferencias) cel.peer contiene la
 * lista separada por comas de los demás canales (~110 caracteres para un paging de
 * 2 miembros), y appdata contiene cadenas Dial completas. Con varchar(80)/varchar(240)
 * MariaDB en modo estricto rechazaba el INSERT ("CEL failed: INSERT INTO cel ...") y
 * el evento se perdía. Las tablas nuevas se crean más anchas y la instalación del módulo cdr
 * ensancha las existentes.
 * Usage: php framework/tests/cel_schema_test.php
 */
$repo = dirname(__DIR__, 2);
$failures = 0;
function check($name, $ok) { global $failures; echo ($ok ? 'PASS' : 'FAIL').": $name\n"; if (!$ok) $failures++; }
$inst = file_get_contents("$repo/cdr/install.php");
$sql  = file_get_contents("$repo/framework/SQL/cel_table.sql");
foreach (array('peer', 'appdata') as $col) {
    check("cdr/install.php creates cel.$col as varchar(1024)", preg_match('/`'.$col.'` varchar\(1024\)/', $inst) === 1);
    check("framework/SQL/cel_table.sql creates cel.$col as varchar(1024)", preg_match('/`'.$col.'` varchar\(1024\)/', $sql) === 1);
}
check('cdr/install.php widens existing narrower peer/appdata columns',
    strpos($inst, 'CHARACTER_MAXIMUM_LENGTH') !== FALSE && preg_match('/MODIFY `\$col` varchar\(1024\)/', $inst) === 1);
$xml = simplexml_load_file("$repo/cdr/module.xml");
check('cdr module version bumped so upgrades run install.php', version_compare((string)$xml->version, '2.12.0.0', '>'));
echo $failures ? "$failures FAILED\n" : "ALL PASS\n";
exit($failures ? 1 : 0);
