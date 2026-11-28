<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * core escribía la opción de endpoint "stir_shaken=off" en pjsip_additional.conf cuando existe
 * /etc/asterisk/stir_shaken.conf (que trae el paquete de Asterisk). Asterisk 24 ya no soporta esa
 * opción (usa stir_shaken_profile) y avisaba en cada carga de configuración, por cada endpoint:
 *   "Endpoint 7904: Option 'stir_shaken' is no longer supported."
 * "off" es el valor por defecto, así que no hace falta escribirlo. Los otros valores se siguen
 * escribiendo como antes cuando el archivo existe.
 *
 * Uso: php framework/tests/pjsip_stir_shaken_test.php   (exit 1 si falla)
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
define('TLANIAPBX_IS_AUTH', true);
function engine_getinfo($force_read = false) { return array('engine' => 'asterisk', 'version' => '24.0.0'); }
require $repo.'/framework/amp_conf/htdocs/admin/libraries/utility.functions.php';
require $repo.'/framework/amp_conf/htdocs/admin/libraries/extensions.class.php';
require $repo.'/core/functions.inc.php';

check('core_pjsip_stir_shaken_wanted() exists', function_exists('core_pjsip_stir_shaken_wanted'));
if (function_exists('core_pjsip_stir_shaken_wanted')) {
    $with = tempnam(sys_get_temp_dir(), 'stir');
    $without = $with.'.absent';
    check('"off" is not written even when stir_shaken.conf exists', core_pjsip_stir_shaken_wanted('off', $with) === false);
    check('"OFF " (case and spaces) is not written either', core_pjsip_stir_shaken_wanted(' OFF ', $with) === false);
    check('"attest" is written when stir_shaken.conf exists', core_pjsip_stir_shaken_wanted('attest', $with) === true);
    check('"on" is written when stir_shaken.conf exists', core_pjsip_stir_shaken_wanted('on', $with) === true);
    check('nothing is written when stir_shaken.conf does not exist', core_pjsip_stir_shaken_wanted('attest', $without) === false);
    check('an empty value is written like any non-off value only if the file exists',
        core_pjsip_stir_shaken_wanted('', $with) === true && core_pjsip_stir_shaken_wanted('', $without) === false);
    unlink($with);
}

// los dos lugares que escriben la opción usan la función
$code = file_get_contents($repo.'/core/functions.inc.php');
check('device endpoints use core_pjsip_stir_shaken_wanted()',
    preg_match("/case 'stir_shaken':\s*if\(core_pjsip_stir_shaken_wanted\(\\\$result2\['data'\]\)\)/", $code) === 1);
check('trunk endpoints use core_pjsip_stir_shaken_wanted()',
    preg_match('/\$keyword == "stir_shaken"\)\s*\{\s*if\(core_pjsip_stir_shaken_wanted\(\$data\)\)/', $code) === 1);
check('no bare file_exists() of stir_shaken.conf is left', substr_count($code, 'file_exists("/etc/asterisk/stir_shaken.conf")') === 0);

echo $failures ? "$failures FAILED\n" : "ALL PASS\n";
exit($failures ? 1 : 0);
