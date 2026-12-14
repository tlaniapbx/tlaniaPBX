<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Tercera ronda de QA (2026-12-05) en las páginas PBX (/admin):
 * - MOV-002: el margen negativo de Bulma en .columns desbordaba 2 px las páginas de módulos y de ajustes avanzados.
 * - MOV-001: la URL larga de la página de «Potential Security Breach» desbordaba 26 px a 390 px.
 * - TXT-001: placeholder «Date Format» de Registros de archivo y lote «Default Lot» de Parking sin traducir.
 * - TXT-002: «server» y «From» sin traducir en phpagiconf y amp.po.
 *
 * Usage: php tests/pbx_pages_overflow_texts_test.php   (exit 1 on any FAIL)
 */
$fails = 0;
function check($name, $ok, $detail = '') { global $fails; echo ($ok ? 'PASS' : 'FAIL').": $name".($ok || $detail === '' ? '' : " -- $detail")."\n"; if (!$ok) $fails++; }
function po_get($file, $id)
{
    $t = file_get_contents($file);
    return preg_match('/^msgid "'.preg_quote($id, '/').'"\nmsgstr "(.*)"$/m', $t, $m) ? $m[1] : null;
}
$root = dirname(__DIR__);
$adm  = "$root/framework/amp_conf/htdocs/admin";

$css = file_get_contents("$adm/assets/css/mainstyle.css");
check('MOV-002: #page_body .columns has no negative inline margin',
    preg_match('/#page_body\s+\.columns\s*\{[^}]*margin-inline:\s*0\s*[;}]/', $css) === 1);
check('MOV-002: the narrow-window rules are still there',
    strpos($css, '#page_body table { display: block; max-width: 100%; overflow-x: auto; }') !== false);

$br = file_get_contents("$adm/views/bad_refferer.php");
check('MOV-001: suspect URL wraps anywhere', preg_match('/<b[^>]*style=[\'"][^\'"]*overflow-wrap:\s*anywhere/', $br) === 1);

$ls = file_get_contents("$root/logfiles/views/settings.php");
check('TXT-001: Date Format placeholder goes through __()', strpos($ls, "'placeholder'    => __('Date Format')") !== false);
check('TXT-001: Date Format -> Formato de fecha', po_get("$root/logfiles/i18n/es_ES/LC_MESSAGES/logfiles.po", 'Date Format') === 'Formato de fecha');
check('TXT-001: Default Lot -> Lote predeterminado', po_get("$root/parking/i18n/es_ES/LC_MESSAGES/parking.po", 'Default Lot') === 'Lote predeterminado');
$reg = file_get_contents("$root/parking/functions.inc/registries.php");
check('TXT-001: registries translate the stored lot name on display',
    strpos($reg, 'function parking_lot_label') !== false && substr_count($reg, 'parking_lot_label(') >= 5
    && strpos($reg, "'Default Lot'") !== false);
// comportamiento: el nombre guardado no cambia y el resto de nombres pasa igual
if (!function_exists('_dgettext')) { function _dgettext($d, $s) { return $s === 'Default Lot' ? 'Lote predeterminado' : $s; } }
if (preg_match('/function parking_lot_label.*?\n\}\n/s', $reg, $m)) {
    eval($m[0]);
    check('TXT-001: Default Lot is translated, other names untouched',
        parking_lot_label('Default Lot') === 'Lote predeterminado' && parking_lot_label('Ventas') === 'Ventas');
} else check('TXT-001: parking_lot_label defined', false);
$hdr = file_get_contents("$root/parking/views/header.php");
check('TXT-001: parking page list and title display the translated lot name',
    substr_count($hdr, 'parking_lot_label(') >= 2 && strpos($hdr, "htmlspecialchars((string)\$l['name']") === false);
$lotv = file_get_contents("$root/parking/views/lot.php");
check('TXT-001: parking form input keeps the stored name', strpos($lotv, 'name="name" value="<?php echo $name?>"') !== false
    && strpos($lotv, 'parking_lot_label') === false);
check('TXT-001: install keeps the stored name', strpos(file_get_contents("$root/parking/install.php"), "'Default Lot'") !== false);

check('TXT-002: phpagiconf Nombre del servidor?', po_get("$root/phpagiconf/i18n/es_ES/LC_MESSAGES/phpagiconf.po", 'Hostname of the server') === 'Nombre del servidor');
$amp = "$adm/i18n/es_ES/LC_MESSAGES/amp.po";
check('TXT-002: amp From Domain', po_get($amp, 'From Domain') === 'Dominio de origen');
check('TXT-002: amp From User', po_get($amp, 'From User') === 'Usuario de origen');

echo $fails === 0 ? "RESULT: all passed\n" : "RESULT: $fails failed\n";
exit($fails === 0 ? 0 : 1);
