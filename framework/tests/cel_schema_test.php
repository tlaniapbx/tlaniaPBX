<?php
/*
 * CEL columns wide enough for what Asterisk writes (found on a real server):
 * in a bridge with several channels (paging, conferences) cel.peer holds the
 * comma-separated list of the other channels (~110 chars for a 2-member
 * page), and appdata holds whole Dial strings. With varchar(80)/varchar(240)
 * strict MariaDB refused the INSERT ("CEL failed: INSERT INTO cel ...") and
 * the event was lost. New tables are created wider and the cdr module
 * install widens existing ones.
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
