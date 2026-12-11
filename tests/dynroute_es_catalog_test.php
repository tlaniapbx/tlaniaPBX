<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * UI-4 (validación de la beta.1): en Rutas dinámicas, con el origen MySQL, la ayuda del campo Host salía en
 * italiano («Nome host o indirizzo ip del server MySQL») porque el catálogo es_ES copiaba la traducción italiana,
 * y la de la contraseña decía «constraseña». Los textos de origen siguen en inglés, como los demás.
 *
 * Usage: php tests/dynroute_es_catalog_test.php   (exit 1 on any FAIL)
 */
$fails = 0;
function check($name, $ok, $detail = '') { global $fails; echo ($ok ? 'PASS' : 'FAIL').": $name".($ok || $detail === '' ? '' : " -- $detail")."\n"; if (!$ok) $fails++; }

function po_map($file)
{
    $out = array(); $id = null; $str = null; $mode = '';
    $flush = function () use (&$out, &$id, &$str) { if ($id !== null && $id !== '' && $str !== null) $out[$id] = $str; $id = null; $str = null; };
    foreach (file($file, FILE_IGNORE_NEW_LINES) as $line) {
        if (preg_match('/^msgid "(.*)"$/', $line, $m)) { $flush(); $id = stripcslashes($m[1]); $mode = 'id'; }
        elseif (preg_match('/^msgstr "(.*)"$/', $line, $m)) { $str = stripcslashes($m[1]); $mode = 'str'; }
        elseif (preg_match('/^"(.*)"$/', $line, $m)) { if ($mode === 'id') $id .= stripcslashes($m[1]); elseif ($mode === 'str') $str .= stripcslashes($m[1]); }
    }
    $flush();
    return $out;
}

$root = dirname(__DIR__);
$esFile = "$root/dynroute/i18n/es_ES/LC_MESSAGES/dynroute.po";
$es = po_map($esFile);
$page = file_get_contents("$root/dynroute/page.dynroute.php");

$host = 'Hostname or IP address of the server running the MySQL database';
$pass = 'The password wich is needed to access the database';
check('UI-4: MySQL host help is in Spanish', ($es[$host] ?? '') === 'Nombre de host o dirección IP del servidor de MySQL', $es[$host] ?? 'missing');
check('UI-4: MySQL password help has no typo', ($es[$pass] ?? '') === 'La contraseña para conectar a la base de datos', $es[$pass] ?? 'missing');

$italian = array();
foreach ($es as $id => $str) {
    if (preg_match('/\b(indirizzo|Nome|della|nella|questo|sono|il server)\b/u', $str)) $italian[] = "$id => $str";
}
check('UI-4: no Spanish translation of dynroute is in Italian', count($italian) === 0, implode(' | ', $italian));

// comportamiento previo: el código de la página sigue usando los textos de origen en inglés
check('UI-4: the page still passes the English host help through __()', strpos($page, '__("'.$host.'")') !== false);
check('UI-4: the page still passes the English password help through __()', strpos($page, '__("'.$pass.'")') !== false);
// el catálogo italiano no cambia
$it = po_map("$root/dynroute/i18n/it_IT/LC_MESSAGES/dynroute.po");
check('UI-4: the Italian catalog keeps its own translation', ($it[$host] ?? '') === 'Nome host o indirizzo ip del server MySQL');

// el catálogo compila sin errores
$msgfmt = trim((string)shell_exec('command -v msgfmt 2>/dev/null'));
if ($msgfmt === '') {
    echo "SKIP: dynroute es_ES catalog compiles with msgfmt -c (msgfmt not installed)\n";
} else {
    $out = array(); $rc = 0;
    exec(escapeshellarg($msgfmt).' -c -o /dev/null '.escapeshellarg($esFile).' 2>&1', $out, $rc);
    check('UI-4: dynroute es_ES catalog compiles with msgfmt -c', $rc === 0, implode(' ', $out));
}

echo $fails === 0 ? "RESULT: all passed\n" : "RESULT: $fails failed\n";
exit($fails === 0 ? 0 : 1);
