<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * UL-058 (decisión D3 «Mixto»): el módulo tts viaja en el paquete opcional tlaniapbx-module-tts, así que una
 * instalación predeterminada no tiene modules/tts. La página de grabaciones no debe cargar ese módulo por su
 * cuenta: la acción «generate» (texto a voz) solo procede cuando ttsengines_list() devuelve motores, y
 * ttsengines_list() devuelve un arreglo vacío sin cargar nada cuando tts no está activo.
 *
 * Usage: php tests/recordings_without_tts_test.php   (exit 1 on any FAIL)
 */
error_reporting(E_ALL);
$fails = 0;
function check($name, $ok, $detail = '') { global $fails; echo ($ok ? 'PASS' : 'FAIL').": $name".($ok || $detail === '' ? '' : " -- $detail")."\n"; if (!$ok) $fails++; }

$root = dirname(__DIR__);
$page = file_get_contents($root.'/recordings/page.recordings.php');
check('page.recordings.php never requires modules/tts by itself', strpos($page, 'modules/tts/') === false);
check('the generate action proceeds only when ttsengines_list() returns engines',
    preg_match('/case "generate":(?:\s*\/\/[^\n]*)?\s*if\s*\(\s*\$rname\s*==\s*\'\'\s*\|\|\s*!\(\$engines\s*=\s*ttsengines_list\(\)\)\s*\)/', $page) === 1);

// ttsengines_list() sin el módulo tts activo (comportamiento previo, que se conserva)
$fn = file_get_contents($root.'/recordings/functions.inc.php');
if (preg_match('/^function ttsengines_list\(\) \{.*?^\}\n/ms', $fn, $m)) {
    eval($m[0]);
    $GLOBALS['active_modules'] = array('recordings' => array());
    check('ttsengines_list() without the tts module is an empty array', ttsengines_list() === array());
    check('ttsengines_list() did not load the tts module', !function_exists('ttsengine_list'));
} else {
    check('ttsengines_list() found', false);
}
echo $fails ? "$fails FAILED\n" : "ALL PASS\n";
exit($fails ? 1 : 0);
