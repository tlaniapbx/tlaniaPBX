<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Asterisk 24 avisa en cada carga del plan de marcado por cada línea con la extensión '_.' (o '_!'):
 *   WARNING pbx_config.c: The use of '_.' for an extension is strongly discouraged and can have
 *   unexpected behavior.  Please use '_X.' instead at line N of extensions.conf
 * (22 avisos por recarga en un servidor de prueba: extensions.conf y targeted-chanspy, ext-did-catchall y
 * from-trunk-pjsip-N de extensions_additional.conf). '_X.' cambiaría qué llamadas entran (un DID con
 * '+', una s, un usuario SIP alfanumérico), así que se usan patrones que aceptan lo mismo:
 *   '_[!-~]!'  cualquier carácter imprimible y después cero o más: igual que '_.' para una extensión
 *              completa. Contextos a los que se entra por Goto, por un canal Local o desde una
 *              troncal PJSIP/IAX2 (que no preguntan "¿puede marcar más?").
 *   '_[!-~].'  dos o más caracteres: conserva el "puede marcar más" de '.' para la marcación por
 *              solapamiento de DAHDI en ext-did-catchall; la s y la h de ese contexto son explícitas.
 * Comprobado en Asterisk 24: ninguno avisa, y '_X.' sigue ganando a '_[!-~]!' en targeted-chanspy.
 *
 * Uso: php framework/tests/dialplan_wildcard_test.php   (exit 1 si falla)
 */
error_reporting(E_ALL);
$failures = 0;
function check($name, $ok, $detail = '')
{
    global $failures;
    echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
    if (!$ok) $failures++;
}
$repo = dirname(__DIR__, 2);

// extensions.conf estático
$static = file_get_contents("$repo/core/etc/extensions.conf");
preg_match_all('/^\s*(?:exten|same)\s*=>\s*_[.!][,\/].*$/m', $static, $m);
check("core/etc/extensions.conf has no '_.' or '_!' extension", !count($m[0]), implode("\n  ", $m[0]));
check('from-pstn-toheader matches any extension with _[!-~]!',
    strpos($static, "[from-pstn-toheader]\nexten => _[!-~]!,1,Goto(from-pstn,") !== false);
check('from-sip-external keeps its three priorities on _[!-~]!',
    substr_count($static, "\nexten => _[!-~]!,") === 4);

// generadores: ningún $ext->add() con la extensión literal '_.' o '_!'
foreach (array('core/functions.inc.php', 'queues/functions.inc/dialplan.php') as $f) {
    $src = file_get_contents("$repo/$f");
    preg_match_all('/^(?!\s*\/\/).*->add\([^,]+,\s*[\'"]_[.!][\'"].*$/m', $src, $m);
    check("$f adds no '_.' or '_!' extension", !count($m[0]), implode("\n  ", array_map('trim', $m[0])));
}
$core = file_get_contents("$repo/core/functions.inc.php");
check('targeted-chanspy uses _[!-~]! (still less specific than its _X. line)',
    preg_match_all("/^\\s*\\\$ext->add\\('targeted-chanspy', '_\\[!-~\\]!',/m", $core) === 13 && strpos($core, "\$ext->add('targeted-chanspy', '_X.',") !== false);
check('ext-did-catchall uses _[!-~]. (keeps the overlap-dialling behaviour of .)',
    substr_count($core, "\$ext->add(\$catchall_context, '_[!-~].',") === 3);
check('trunk contexts use _[!-~]! (pjsip/iax2/sip and dundi)',
    substr_count($core, "\$ext->add(\$trunkcontext, '_[!-~]!',") === 4);
check('from-queue uses _[!-~]!',
    substr_count(file_get_contents("$repo/queues/functions.inc/dialplan.php"), "\$ext->add('from-queue', '_[!-~]!',") === 2);

echo $failures ? "$failures FAILED\n" : "ALL PASS\n";
exit($failures ? 1 : 0);
