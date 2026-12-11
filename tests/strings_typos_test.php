<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Erratas conocidas en las traducciones de cualquier idioma: «Frecunecia» (por «Frecuencia»/«Frequência») y
 * «Enalce» (por «Enlace»). Las versiones pt_BR de «Qualify Frequency», «Bind Port» y «TLS Bind Port» quedan
 * corregidas sin tocar las demás traducciones.
 *
 * Uso: php tests/strings_typos_test.php   (exit 1 ante cualquier FAIL)
 */
$fails = 0;
function check($name, $ok, $detail = '') { global $fails; echo ($ok ? 'PASS' : 'FAIL').": $name".($ok || $detail === '' ? '' : " -- $detail")."\n"; if (!$ok) $fails++; }
function po_get($file, $id)
{
    $t = file_get_contents($file);
    return preg_match('/^msgid "'.preg_quote($id, '/').'"\nmsgstr "(.*)"$/m', $t, $m) ? $m[1] : null;
}
$root = dirname(__DIR__);
$catalogs = array_merge(glob("$root/*/i18n/*/LC_MESSAGES/*.po"), glob("$root/framework/amp_conf/htdocs/admin/i18n/*/LC_MESSAGES/*.po"));
check('catalogs in several languages found', count($catalogs) > 100, (string)count($catalogs));

$typos = array();
foreach ($catalogs as $f) {
    foreach (file($f, FILE_IGNORE_NEW_LINES) as $n => $line) {
        if (preg_match('/Frecunecia|Enalce/u', $line)) { $typos[] = substr($f, strlen($root) + 1).':'.($n + 1).": $line"; }
    }
}
check('no catalog in any language contains «Frecunecia» or «Enalce»', !$typos, implode("\n  ", $typos));

$amp = "$root/framework/amp_conf/htdocs/admin/i18n/pt_BR/LC_MESSAGES/amp.po";
$sip = "$root/sipsettings/i18n/pt_BR/LC_MESSAGES/sipsettings.po";
check('pt_BR amp: Qualify Frequency -> Frequência Qualify', po_get($amp, 'Qualify Frequency') === 'Frequência Qualify');
check('pt_BR sipsettings: Bind Port -> Porta de vinculação', po_get($sip, 'Bind Port') === 'Porta de vinculação');
check('pt_BR sipsettings: TLS Bind Port -> Porta de vinculação TLS', po_get($sip, 'TLS Bind Port') === 'Porta de vinculação TLS');
check('pt_BR sipsettings: TLS Transport is unchanged', po_get($sip, 'TLS Transport') === 'Transporte TLS');
check('es_ES amp: Qualify Frequency -> Frecuencia Qualify',
    po_get("$root/framework/amp_conf/htdocs/admin/i18n/es_ES/LC_MESSAGES/amp.po", 'Qualify Frequency') === 'Frecuencia Qualify');

echo $fails === 0 ? "RESULT: all passed\n" : "RESULT: $fails failed\n";
exit($fails === 0 ? 0 : 1);
