<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * In the Spanish catalog of customappsreg every translation must carry the same printf conversions as its
 * source text. "Custom Extension: " has none (the code appends the description), but its translation had
 * "%s", so the extension-in-use notice showed "Extensión personalizada: %suitest" with a literal %s.
 *
 * Usage: php tests/customappsreg_es_catalog_test.php   (exit 1 on any FAIL)
 */
function po_entries($file)
{
    $out = array(); $id = null; $str = null; $mode = '';
    $flush = function () use (&$out, &$id, &$str) { if ($id !== null && $id !== '' && $str !== null) $out[] = array($id, $str); $id = null; $str = null; };
    foreach (file($file, FILE_IGNORE_NEW_LINES) as $line) {
        if (preg_match('/^msgid "(.*)"$/', $line, $m)) { $flush(); $id = stripcslashes($m[1]); $mode = 'id'; }
        elseif (preg_match('/^msgstr "(.*)"$/', $line, $m)) { $str = stripcslashes($m[1]); $mode = 'str'; }
        elseif (preg_match('/^"(.*)"$/', $line, $m)) { if ($mode === 'id') $id .= stripcslashes($m[1]); elseif ($mode === 'str') $str .= stripcslashes($m[1]); }
    }
    $flush();
    return $out;
}
function convs($s) { preg_match_all('/%(?:\d+\$)?[sdf]/', $s, $m); $c = $m[0]; sort($c); return $c; }

$file = dirname(__DIR__).'/customappsreg/i18n/es_ES/LC_MESSAGES/customappsreg.po';
$bad = array();
foreach (po_entries($file) as $e) {
    if ($e[1] === '') continue;
    if (convs($e[0]) !== convs($e[1])) $bad[] = $e[0].' => '.$e[1];
}
echo (count($bad) === 0 ? 'PASS' : 'FAIL').": printf conversions of every Spanish translation match their source".(count($bad) ? ' -- '.implode(' | ', $bad) : '')."\n";
exit(count($bad) === 0 ? 0 : 1);
