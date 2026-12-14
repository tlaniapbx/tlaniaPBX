<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Cada contexto generado por tlaniaPBX lleva "include => <contexto>-custom", pero el contexto -custom
 * solo existe si el administrador lo define en extensions_custom.conf. Asterisk avisaba en cada recarga:
 *   WARNING pbx.c: Context 'from-pstn' tries to include nonexistent context 'from-pstn-custom'
 * (decenas de miles de líneas al día en el log de un servidor de prueba). Ahora el generador añade un encabezado vacío
 * para cada -custom incluido y que nadie más define; un contexto vacío basta para que Asterisk 24 deje de
 * avisar (comprobado en un servidor de prueba) y, si el administrador define el mismo contexto en otro archivo, se juntan.
 *
 * Uso: php framework/tests/dialplan_custom_stub_test.php   (exit 1 si falla)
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
function headers($conf)
{
    preg_match_all('/^\[([^\]]+)\]/m', $conf, $m);
    return $m[1];
}

$ext = new extensions();
$ext->add('from-pstn', 's', '', new ext_noop('a'));
$ext->add('ivr-1', 's', '', new ext_noop('b'));
$ext->add('ivr-1', 's', '', new ext_noop('b2'));
$ext->add('nocustom', 's', '', new ext_noop('c'));
$ext->addSectionNoCustom('nocustom', true);
$ext->add('already', 's', '', new ext_noop('d'));
$ext->add('already-custom', 's', '', new ext_noop('e'));
$ext->add('from-internal-additional', 's', '', new ext_noop('f'));
$ext->addInclude('from-internal-additional', 'ext-queues', 'Queues');      // nadie crea ext-queues (no hay colas)
$ext->addInclude('from-internal-additional', 'already', 'ya definido');     // lo define el propio generador
$conf = $ext->generateConf();
$h = headers($conf);

foreach (array('from-pstn', 'ivr-1', 'already') as $s) {
    check("[$s] includes $s-custom", strpos($conf, "[$s]\ninclude => $s-custom\n") !== false);
}
check('every included -custom context has a header', in_array('from-pstn-custom', $h) && in_array('ivr-1-custom', $h));
check('the stub is written once even if the section has several extensions', count(array_keys($h, 'ivr-1-custom')) === 1);
check('no stub for a section with no_custom (it has no include)', !in_array('nocustom-custom', $h) && strpos($conf, 'include => nocustom-custom') === false);
check('no stub when the generator already defines that -custom context', count(array_keys($h, 'already-custom')) === 1);
check('the stubs are empty (no exten lines after them)', preg_match('/\[from-pstn-custom\]\n(?!exten)/', $conf) === 1);

$ext2 = new extensions();
$ext2->disableCustomContexts(true);
$ext2->add('from-pstn', 's', '', new ext_noop('a'));
$conf2 = $ext2->generateConf();
check('with custom contexts disabled there is no include and no stub', strpos($conf2, '-custom') === false);

check('a module include whose context nobody creates (ext-queues) gets an empty header', count(array_keys($h, 'ext-queues')) === 1 && preg_match('/\[ext-queues\]\n(?!exten)/', $conf) === 1);
check('no stub for an included context the generator defines itself', count(array_keys($h, 'already')) === 1);
check('generation is idempotent', $ext->generateConf() === $conf);


// extensions.conf (estático) incluye contextos -custom: tiene que traer su encabezado vacío
$repo = dirname(__DIR__, 2);
$static = file_get_contents($repo.'/core/etc/extensions.conf');
preg_match_all('/^include\s*=>\s*([\w-]+-custom)\b/m', $static, $inc);
preg_match_all('/^\[([\w-]+)\]/m', $static, $def);
$missing = array_diff(array_unique($inc[1]), $def[1]);
check('extensions.conf includes at least one -custom context', count($inc[1]) >= 3);
check('every -custom context included by extensions.conf has an (empty) header there', !count($missing), implode(', ', $missing));

// callforward y parking creaban los hints de dispositivo solo para sip/iax2: con PJSIP el contexto
// ext-cf-hints no existía y Asterisk avisaba "tries to include nonexistent context 'ext-cf-hints'"
foreach (array('callforward/functions.inc.php', 'parking/functions.inc/dialplan.php') as $f) {
    check("$f also builds the device hints for pjsip devices",
        preg_match("/\\\$device\['tech'\] == 'sip' \|\| \\\$device\['tech'\] == 'iax2' \|\| \\\$device\['tech'\] == 'pjsip'/", file_get_contents("$repo/$f")) === 1);
}

echo $failures ? "$failures FAILED\n" : "ALL PASS\n";
exit($failures ? 1 : 0);
