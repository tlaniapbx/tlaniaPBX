<?php
/*
 * rpm expande macros en %changelog: un "%S" o "%s" suelto ahí hace que rpmbuild
 * falle al analizar el spec ("%S: argument expected"). Un signo de porcentaje literal se
 * escribe "%%" (un nombre indefinido más largo como %post se deja tal cual). Ejecutar: php framework/tests/spec_changelog_test.php
 */
$spec = file_get_contents(dirname(__DIR__, 2).'/issabelPBX.spec');
$cl = substr($spec, (int)strpos($spec, "\n%changelog"));
$bad = array();
foreach (explode("\n", $cl) as $i => $l) {
    if ($i == 1) continue;   // la propia línea de %changelog
    // las macros de un solo carácter (%s, %S, %1, %*, %#) son argumentos de macro: rpm
    // las rechaza fuera de una macro paramétrica; los nombres indefinidos más largos quedan literales
    if (preg_match('/%[A-Za-z0-9*#](?![A-Za-z0-9_])/', str_replace('%%', '', $l))) $bad[] = $l;
}
echo (empty($bad) ? 'PASS' : 'FAIL').": no unescaped % macro in %changelog".(empty($bad) ? '' : "\n  ".implode("\n  ", $bad))."\n";
exit(empty($bad) ? 0 : 1);
