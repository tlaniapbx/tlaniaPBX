<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Textos en español de los formularios de troncales y rutas salientes:
 * - la confirmación por CallerID saliente vacío terminaba en «Desea continuar?» sin «¿»;
 * - el texto fuente «Authetication disabled» tenía una errata (msgid y fuente deben coincidir);
 * - «Call Recording» se traducía como «Grabación de LLamadas» (doble L).
 *
 * Usage: php tests/trunk_route_es_catalog_test.php   (exit 1 on any FAIL)
 */
function po_entries($file)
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
$fail = 0;
function check($ok, $msg) { global $fail; echo ($ok ? 'PASS' : 'FAIL').": $msg\n"; if (!$ok) $fail = 1; }

$root = dirname(__DIR__);
$amp = po_entries($root.'/framework/amp_conf/htdocs/admin/i18n/es_ES/LC_MESSAGES/amp.po');
$rec = po_entries($root.'/callrecording/i18n/es_ES/LC_MESSAGES/callrecording.po');
$trunks = file_get_contents($root.'/core/page.trunks.php');

$cid = 'It is highly recommended that you define an Outbound CallerID on all trunks, undefined behavior can result when nothing is specified. The CID Options can control when this CID is used. Do you still want to continue?';
check(isset($amp[$cid]) && substr($amp[$cid], -strlen('¿Desea continuar?')) === '¿Desea continuar?',
      'empty outbound CallerID confirmation ends with «¿Desea continuar?»');

check(strpos($trunks, "__('Authentication disabled')") !== false, 'page.trunks.php uses msgid «Authentication disabled»');
check(strpos($trunks, 'Authetication') === false, 'page.trunks.php has no «Authetication» typo');
check(isset($amp['Authentication disabled']) && $amp['Authentication disabled'] === 'Autenticación desactivada',
      'amp.po translates «Authentication disabled» as «Autenticación desactivada»');
check(!isset($amp['Authetication disabled']), 'amp.po has no «Authetication disabled» msgid');

check(isset($rec['Call Recording']) && $rec['Call Recording'] === 'Grabación de llamadas',
      'callrecording.po translates «Call Recording» as «Grabación de llamadas»');
check(strpos(implode("\n", $rec), 'LLamada') === false, 'callrecording.po has no «LLamada» typo');

exit($fail);
