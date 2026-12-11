<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * PBA-050: la ayuda de «Identificador CID de Ruta» (Rutas salientes) decía «CID de Extensión/Usuario si
 * se marca», que se lee al revés de lo que hace la casilla de al lado, «Anular Extensión»: sin marcar,
 * el CID de la extensión gana al de la ruta; marcada, gana el de la ruta (comprobado en la central de
 * laboratorio, plan de pruebas alpha.5, P1.12). También decía «torncal».
 * La traducción debe nombrar la casilla «Anular Extensión», no tener la errata y compilar con msgfmt -c.
 *
 * Uso: php tests/route_cid_help_i18n_test.php   (termina con código 1 si hay algún FAIL)
 */
error_reporting(E_ALL);
$fails = 0;
function check($name, $ok, $detail = '')
{
    global $fails;
    echo ($ok ? 'PASS' : 'FAIL').": $name".($ok || $detail === '' ? '' : " -- $detail")."\n";
    if (!$ok) $fails++;
}
$po_file = dirname(__DIR__).'/framework/amp_conf/htdocs/admin/i18n/es_ES/LC_MESSAGES/amp.po';

function po_entries($file)
{
    $out = array();
    $id = $str = null;
    $cur = null;
    foreach (file($file, FILE_IGNORE_NEW_LINES) as $line) {
        if (preg_match('/^msgid "(.*)"$/', $line, $m)) {
            if ($id !== null && $str !== null) $out[$id] = $str;
            $id = stripcslashes($m[1]); $str = null; $cur = 'id';
        } elseif (preg_match('/^msgstr "(.*)"$/', $line, $m)) {
            $str = stripcslashes($m[1]); $cur = 'str';
        } elseif (preg_match('/^"(.*)"$/', $line, $m)) {
            if ($cur === 'id') $id .= stripcslashes($m[1]);
            elseif ($cur === 'str') $str .= stripcslashes($m[1]);
        } else {
            $cur = null;
        }
    }
    if ($id !== null && $str !== null) $out[$id] = $str;
    return $out;
}
$po = po_entries($po_file);
$key = null;
foreach (array_keys($po) as $k) {
    if (strpos($k, 'Optional Route CID to be used for this route.') === 0) { $key = $k; break; }
}
check('the route CID help has a Spanish translation', $key !== null && $po[$key] !== '');
$es = $key === null ? '' : $po[$key];
check('the route CID help names the «Anular Extensión» checkbox that lets the route win over the extension',
    strpos($es, '«Anular Extensión»') !== false, $es);
check('the route CID help no longer says the extension CID wins «si se marca»', strpos($es, 'si se marca') === false, $es);
check('the route CID help has no «torncal» typo', strpos($es, 'torncal') === false, $es);
check('the label of the checkbox is still «Anular Extensión»', isset($po['Override Extension']) && $po['Override Extension'] === 'Anular Extensión');
exec('msgfmt -c -o /dev/null '.escapeshellarg($po_file).' 2>&1', $out, $rc);
check('the Spanish catalog compiles with msgfmt -c', $rc === 0, implode(' ', $out));

echo "tests: fails=$fails\n";
exit($fails ? 1 : 0);
