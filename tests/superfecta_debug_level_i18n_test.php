<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Lista «Nivel de depuración» de CID Superfecta (superfecta/views/sources.html), falla PBA-031:
 * la primera opción salía como «NONE» en inglés porque el texto estaba fijo en la plantilla.
 * Debe pasar por __() y mostrarse «Ninguno» en español. Los valores que lee la prueba de
 * depuración (0-3) y las etiquetas técnicas INFO, WARN y ALL no cambian.
 *
 * La prueba arma las opciones de la lista como lo hace la plantilla, resolviendo cada
 * {function="__('...')"} con el catálogo es_ES del módulo.
 *
 * Uso: php tests/superfecta_debug_level_i18n_test.php   (termina con 1 ante cualquier FAIL)
 */
error_reporting(E_ALL);
$fails = 0;
function check($name, $ok, $detail = '') { global $fails; echo ($ok ? 'PASS' : 'FAIL').": $name".($ok || $detail === '' ? '' : " -- $detail")."\n"; if (!$ok) $fails++; }

function po_entries($file)
{
    $out = array(); $id = null; $str = null; $mode = '';
    $flush = function () use (&$out, &$id, &$str) { if ($id !== null && $id !== '' && $str !== null) $out[$id] = $str; $id = null; $str = null; };
    foreach (file($file, FILE_IGNORE_NEW_LINES) as $line) {
        if (preg_match('/^msgid "(.*)"$/', $line, $m)) { $flush(); $id = stripcslashes($m[1]); $mode = 'id'; }
        elseif (preg_match('/^msgstr "(.*)"$/', $line, $m)) { $str = stripcslashes($m[1]); $mode = 'str'; }
        elseif (preg_match('/^"(.*)"$/', $line, $m)) { if ($mode === 'id') $id .= stripcslashes($m[1]); elseif ($mode === 'str') $str .= stripcslashes($m[1]); }
        else { $mode = ''; }
    }
    $flush();
    return $out;
}

$root = dirname(__DIR__);
$po   = po_entries("$root/superfecta/i18n/es_ES/LC_MESSAGES/superfecta.po");
$tpl  = file_get_contents("$root/superfecta/views/sources.html");

/* opciones de la lista, con {function="__('...')"} resuelto contra un catálogo */
function render_options($tpl, $catalog)
{
    if (!preg_match('#<select[^>]*id="debug_level"[^>]*>(.*?)</select>#s', $tpl, $m)) return null;
    $html = preg_replace_callback('/\{function="__\(\'((?:[^\'\\\\]|\\\\.)*)\'\)"\}/', function ($x) use ($catalog) {
        $id = stripslashes($x[1]);
        return (isset($catalog[$id]) && $catalog[$id] !== '') ? $catalog[$id] : $id;
    }, $m[1]);
    preg_match_all('#<option value="([^"]*)"( selected)?>([^<]*)</option>#', $html, $o, PREG_SET_ORDER);
    $out = array();
    foreach ($o as $x) $out[$x[1]] = array(trim($x[3]), $x[2] !== '');
    return $out;
}

$es = render_options($tpl, $po);
$en = render_options($tpl, array());
check('sources.html: the debug level list exists', is_array($es));
if (is_array($es)) {
    check('debug level values are unchanged (0-3)', array_map('strval', array_keys($es)) === array('0', '1', '2', '3'), implode(',', array_keys($es)));
    check('level 0 is shown as «Ninguno» in Spanish (PBA-031)', isset($es['0']) && $es['0'][0] === 'Ninguno', isset($es['0']) ? $es['0'][0] : '');
    check('level 0 is still «NONE» without a translation', isset($en['0']) && $en['0'][0] === 'NONE', isset($en['0']) ? $en['0'][0] : '');
    check('technical levels INFO, WARN and ALL are unchanged',
        isset($es['1'], $es['2'], $es['3']) && $es['1'][0] === 'INFO' && $es['2'][0] === 'WARN' && $es['3'][0] === 'ALL');
    check('INFO is still the default level', isset($es['1']) && $es['1'][1] === true);
}

echo $fails ? "FAILED: $fails\n" : "ALL PASS\n";
exit($fails ? 1 : 0);
