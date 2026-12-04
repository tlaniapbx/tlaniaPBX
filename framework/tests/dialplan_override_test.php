<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * extensions.conf incluye extensions_override_tlaniapbx.conf antes que extensions_additional.conf, y
 * tlania-pbx coloca allí (vía #include extensions_override_tlania.conf) su propio [macro-hangupcall].
 * El generador escribía también [macro-hangupcall] y Asterisk avisaba en cada recarga:
 *   WARNING pbx.c: Unable to register extension 's' priority 1 in 'macro-hangupcall', already in use
 *   WARNING pbx_config.c: Context 'macro-hangupcall-custom' already included in 'macro-hangupcall' ...
 * (gana la primera definición, la del override). Ahora el generador lee los archivos override y omite
 * las extensiones y los include que ya definen; conserva lo que el override no define (la extensión h).
 *
 * Uso: php framework/tests/dialplan_override_test.php   (exit 1 si falla)
 */
error_reporting(E_ALL);
$version = '24.0.0';
require __DIR__.'/../amp_conf/htdocs/admin/libraries/extensions.class.php';
$failures = 0;
function check($name, $ok, $detail = '')
{
    global $failures;
    echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
    if (!$ok) $failures++;
}
function section($conf, $name)
{
    $start = strpos($conf, "[$name]\n");
    if ($start === false) return false;
    $end = strpos($conf, ";--== end of [$name] ==--;", $start);
    return substr($conf, $start, $end === false ? null : $end - $start);
}

$tmp = sys_get_temp_dir().'/dialplan_override_test.'.getmypid();
@mkdir($tmp, 0700, true);
register_shutdown_function(function () use ($tmp) {
    foreach (glob("$tmp/*") as $f) @unlink($f);
    @rmdir($tmp);
});

// Así queda /etc/asterisk en una central con tlania-pbx instalado
file_put_contents("$tmp/extensions_override_tlaniapbx.conf", "#include extensions_override_tlania.conf\n");
file_put_contents("$tmp/extensions_override_tlania.conf", <<<'CONF'

[macro-hangupcall]
include => macro-hangupcall-custom ; comentario
; exten => x,1,NoOp(comentada: no cuenta)
exten => s,1,GotoIf($["${CDR(recordingfile)}" = ""]?endmixmoncheck)
exten => s,n(theend),AGI(hangup.agi)
exten => s,n,Return(${GOSUB_RETVAL})

[tlania-conference-booking]
exten => s,1,Answer()

CONF
);

function build()
{
    $ext = new extensions();
    $ext->add('macro-hangupcall', 's', 'start', new ext_noop('generado'));
    $ext->add('macro-hangupcall', 's', '', new ext_hangup(''));
    $ext->add('from-pstn', 's', '', new ext_noop('a'));
    return $ext;
}

$ext = build();
$ext->loadOverrides($tmp);
$conf = $ext->generateConf();
$mh = section($conf, 'macro-hangupcall');

check('macro-hangupcall is still generated (its h extension)', $mh !== false);
check('the s extension the override defines is not generated again', $mh !== false && !preg_match('/^exten => s,/m', $mh), (string)$mh);
check('the include the override already declares is not repeated', $mh !== false && strpos($mh, 'include => macro-hangupcall-custom') === false, (string)$mh);
check('the empty macro-hangupcall-custom stub still exists for the override include', preg_match('/^\[macro-hangupcall-custom\]$/m', $conf) === 1);
check('the generated h extension of macro-hangupcall is kept', $mh !== false && preg_match('/^exten => h,1,/m', $mh) === 1);
check('a comment names the file that defines the skipped extension', $mh !== false && strpos($mh, 'extensions_override_tlania.conf') !== false, (string)$mh);
check('a commented exten line in the override does not count', $mh !== false && strpos($mh, 'exten => x,') === false);
check('contexts the override does not touch are unchanged', strpos($conf, "[from-pstn]\ninclude => from-pstn-custom\nexten => s,1,Noop(a)\n") !== false, (string)section($conf, 'from-pstn'));
check('generation is idempotent', $ext->generateConf() === $conf);

// Sin archivos override (o sin llamar a loadOverrides) la salida es la de siempre
$plain = build()->generateConf();
$mhp = section($plain, 'macro-hangupcall');
check('without overrides the s extension is generated', preg_match('/^exten => s,1\(start\),Noop\(generado\)$/m', (string)$mhp) === 1, (string)$mhp);
check('without overrides the -custom include is generated', strpos((string)$mhp, "[macro-hangupcall]\ninclude => macro-hangupcall-custom\n") === 0, (string)$mhp);
$empty = sys_get_temp_dir().'/dialplan_override_test_empty.'.getmypid();
@mkdir($empty, 0700);
$e2 = build();
$e2->loadOverrides($empty);
check('a directory without override files changes nothing', $e2->generateConf() === $plain);
@rmdir($empty);

// Un #include con ruta o con .. no se sigue (solo nombres dentro del mismo directorio), un enlace
// simbólico tampoco, y un #include circular no cuelga
file_put_contents("$tmp/extensions_override_tlaniapbx.conf", "#include ../etc/passwd\n#include extensions_override_tlaniapbx.conf\n#include \"loop.conf\"\n");
file_put_contents("$tmp/loop.conf", "#include extensions_override_tlaniapbx.conf\n[macro-hangupcall]\nexten => s,1,NoOp(loop)\n");
$e3 = build();
$e3->loadOverrides($tmp);
check('a circular #include terminates and its contexts count', !preg_match('/^exten => s,/m', (string)section($e3->generateConf(), 'macro-hangupcall')));
if (function_exists('symlink')) {
    @unlink("$tmp/loop.conf");
    symlink("$tmp/extensions_override_tlania.conf", "$tmp/loop.conf");
    $e4 = build();
    $e4->loadOverrides($tmp);
    check('a symlinked override file is not read', preg_match('/^exten => s,1\(start\)/m', (string)section($e4->generateConf(), 'macro-hangupcall')) === 1);
}

// retrieve_conf carga los override antes de escribir extensions_additional.conf
$rc = file_get_contents(__DIR__.'/../amp_conf/bin/retrieve_conf');
check('retrieve_conf loads the overrides before writing extensions_additional.conf',
    preg_match('/\$ext->loadOverrides\([^;]*\);\s*(?:\/\/[^\n]*\n\s*)*write_file\(\$ext->get_filename\(\)/', $rc) === 1);

echo $failures ? "$failures FAILED\n" : "ALL PASS\n";
exit($failures ? 1 : 0);
