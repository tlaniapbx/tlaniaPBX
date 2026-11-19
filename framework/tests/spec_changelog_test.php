<?php
/*
 * rpm expands macros in %changelog: a bare "%S" or "%s" there makes rpmbuild
 * fail to parse the spec ("%S: argument expected"). A literal percent sign is
 * written "%%" (a longer undefined name such as %post is left as it is). Run: php framework/tests/spec_changelog_test.php
 */
$spec = file_get_contents(dirname(__DIR__, 2).'/issabelPBX.spec');
$cl = substr($spec, (int)strpos($spec, "\n%changelog"));
$bad = array();
foreach (explode("\n", $cl) as $i => $l) {
    if ($i == 1) continue;   // the %changelog line itself
    // single-character macros (%s, %S, %1, %*, %#) are macro arguments: rpm
    // refuses them outside a parametric macro; longer undefined names stay literal
    if (preg_match('/%[A-Za-z0-9*#](?![A-Za-z0-9_])/', str_replace('%%', '', $l))) $bad[] = $l;
}
echo (empty($bad) ? 'PASS' : 'FAIL').": no unescaped % macro in %changelog".(empty($bad) ? '' : "\n  ".implode("\n  ", $bad))."\n";
exit(empty($bad) ? 0 : 1);
