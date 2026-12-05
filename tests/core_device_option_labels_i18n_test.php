<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Las opciones de dispositivo de Extensiones (DAHDI, SIP, PJSIP, IAX2, ZAP, WebRTC) usan como
 * etiqueta la clave de la opción ($devopt): «channel», «secret», «dtmfmode»... Se mostraban sin
 * traducir. Cada clave que core_devices_configpageinit() define debe tener traducción en el
 * catálogo en español del framework (core no tiene catálogo propio y __() recurre al dominio amp),
 * y las dos líneas que crean el campo deben pasar la etiqueta por __().
 * El catálogo debe compilar con "msgfmt -c" (el paquete lo compila al instalar).
 *
 * Uso: php tests/core_device_option_labels_i18n_test.php   (termina con código 1 si hay algún FAIL)
 */
error_reporting(E_ALL);
$fails = 0;
function check($name, $ok, $detail = '')
{
    global $fails;
    echo ($ok ? 'PASS' : 'FAIL').": $name".($ok || $detail === '' ? '' : " -- $detail")."\n";
    if (!$ok) $fails++;
}

$root = dirname(__DIR__);
$core = file_get_contents($root.'/core/functions.inc.php');
$po_file = $root.'/framework/amp_conf/htdocs/admin/i18n/es_ES/LC_MESSAGES/amp.po';

/* Catálogo: msgid => msgstr (con cadenas continuadas en varias líneas). */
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

/* Claves de opciones de dispositivo: las de cada tecnología y las que agrega WebRTC. */
$start = strpos($core, 'function core_devices_configpageinit(');
$end = strpos($core, "\nfunction ", $start + 10);
$body = substr($core, $start, $end - $start);
preg_match_all("/\\\$tmparr\\['([A-Za-z0-9_]+)'\\]\\s*=\\s*array\\(/", $body, $m1);
$start = strpos($core, 'function core_devices_configpageload(');
$end = strpos($core, "\nfunction ", $start + 10);
$load = substr($core, $start, $end - $start);
preg_match_all("/\\\$devopts\\['([A-Za-z0-9_]+)'\\]\\['value'\\]/", $load, $m2);
$keys = array_unique(array_merge($m1[1], $m2[1]));
sort($keys);
check('device option keys found (channel, secret, dtmfmode among them)',
    count($keys) > 40 && in_array('channel', $keys) && in_array('secret', $keys) && in_array('dtmfmode', $keys),
    implode(',', $keys));

$missing = array();
foreach ($keys as $k) {
    if (!isset($po[$k]) || $po[$k] === '') $missing[] = $k;
}
check('every device option label has a Spanish translation in amp.po', $missing === array(), implode(', ', $missing));
check('"channel" translates to "Canal"', isset($po['channel']) && $po['channel'] === 'Canal');

/* Las dos líneas que crean el campo, ejecutadas con clases de interfaz simuladas. */
$GLOBALS['po'] = $po;
function __($s) { return isset($GLOBALS['po'][$s]) && $GLOBALS['po'][$s] !== '' ? $GLOBALS['po'][$s] : $s; }
class gui_selectbox { public $prompttext; function __construct($n, $sel, $cur, $prompt) { $this->prompttext = $prompt; } }
class gui_textbox { public $prompttext; function __construct($n, $cur, $prompt) { $this->prompttext = $prompt; } }
class stub_component { public $elems = array(); function addguielem($s, $e, $p) { $this->elems[] = $e; } }
foreach (array('new gui_selectbox($devopname', 'new gui_textbox($devopname') as $anchor) {
    $lines = array_values(array_filter(explode("\n", $load), function ($l) use ($anchor) { return strpos($l, $anchor) !== false; }));
    check("one device option line with $anchor", count($lines) === 1, count($lines).' lines');
    if (count($lines) !== 1) continue;
    $currentcomponent = new stub_component();
    $section = 'Device Options';
    $devopt = 'channel';
    $devopname = 'devinfo_channel';
    $devoptarr = array('select' => array());
    $devoptcurrent = $tooltip = $devoptjs = $devoptfailmsg = '';
    eval($lines[0]);
    $label = $currentcomponent->elems ? $currentcomponent->elems[0]->prompttext : null;
    check("$anchor shows the translated label (channel -> Canal)", $label === 'Canal', var_export($label, true));
    /* El nombre del campo sigue siendo la clave sin traducir (lo que se guarda no cambia). */
    check("$anchor keeps the untranslated field name", strpos($lines[0], '($devopname,') !== false);
}

$msgfmt = trim((string)shell_exec('command -v msgfmt 2>/dev/null'));
if ($msgfmt === '') {
    echo "SKIP: msgfmt not installed\n";
} else {
    exec(escapeshellarg($msgfmt).' -c -o /dev/null '.escapeshellarg($po_file).' 2>&1', $out, $rc);
    check('amp.po compiles with msgfmt -c', $rc === 0, implode("\n", $out));
}

echo $fails ? "FAILED: $fails\n" : "ALL PASS\n";
exit($fails ? 1 : 0);
