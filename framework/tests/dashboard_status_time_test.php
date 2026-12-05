<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * D12 (validación de beta.1) en el panel de /admin:
 *
 * (a) «Estado del servidor» mostraba «Aceptar» en lugar de «OK». dashboard.po traduce «OK» como
 *     «OK»; __() (gettextinc.php) toma una traducción igual al msgid como «sin traducir» y busca
 *     en amp.po, donde «OK» es el botón «Aceptar». Las palabras de estado se traducen solo con el
 *     catálogo del panel; los botones de amp.po siguen diciendo «Aceptar».
 * (b) La hora de las notificaciones se mostraba en UTC (gmdate) aunque PHP usa la zona horaria
 *     del sistema; ahora se muestra en la zona horaria configurada.
 *
 * Ejecutar: php framework/tests/dashboard_status_time_test.php   (exit 1 si falla)
 */
error_reporting(E_ALL);
$fails = 0;
function check($name, $ok, $detail = '')
{
    global $fails;
    echo ($ok ? 'PASS' : 'FAIL').": $name".($ok || $detail === '' ? '' : " -- $detail")."\n";
    if (!$ok) $fails++;
}

$top = dirname(__DIR__, 2);
$admin = "$top/framework/amp_conf/htdocs/admin";
$page = file_get_contents("$top/dashboard/page.index.php");

/* Código fuente de una función de nivel superior de page.index.php (llaves balanceadas). */
function extract_function($src, $name)
{
    $start = strpos($src, "function $name(");
    if ($start === FALSE) return '';
    $depth = 0; $seen = FALSE;
    for ($i = $start, $n = strlen($src); $i < $n; $i++) {
        if ($src[$i] === '{') { $depth++; $seen = TRUE; }
        elseif ($src[$i] === '}') { $depth--; if ($seen && $depth === 0) return substr($src, $start, $i - $start + 1); }
    }
    return '';
}

/* (b) hora de las notificaciones en la zona horaria configurada */
$fn = extract_function($page, 'dashboard_notice_date');
check('dashboard_notice_date() exists in page.index.php', $fn !== '');
if ($fn !== '') {
    eval($fn);
    $prev = date_default_timezone_get();
    date_default_timezone_set('America/Mexico_City');
    $ts = gmmktime(10, 20, 12, 12, 5, 2026); // 2026-12-05 10:20:12 UTC
    $got = dashboard_notice_date($ts);
    check('notice time uses the configured timezone (America/Mexico_City)', $got === '2026-12-05 04:20:12', $got);
    date_default_timezone_set('UTC');
    $got = dashboard_notice_date($ts);
    check('notice time keeps the Y-m-d H:i:s format', $got === '2026-12-05 10:20:12', $got);
    date_default_timezone_set($prev);
}
$syslog = extract_function($page, 'show_syslog');
check('show_syslog() formats the notice time with dashboard_notice_date()',
    strpos($syslog, 'dashboard_notice_date($item[\'timestamp\'])') !== FALSE && strpos($syslog, 'gmdate(') === FALSE);

/* (a) palabra de estado «OK» frente al botón «Aceptar», con los catálogos reales compilados */
$msgfmt = trim((string)shell_exec('command -v msgfmt 2>/dev/null'));
if ($msgfmt === '') {
    echo "SKIP: status word translation (gettext not installed)\n";
    exit($fails ? 1 : 0);
}
$tmp = rtrim(shell_exec('mktemp -d'));
register_shutdown_function(function () use ($tmp) { exec('rm -rf '.escapeshellarg($tmp)); });
mkdir("$tmp/es_ES/LC_MESSAGES", 0700, TRUE);
foreach (array('dashboard' => "$top/dashboard/i18n/es_ES/LC_MESSAGES/dashboard.po",
               'amp' => "$admin/i18n/es_ES/LC_MESSAGES/amp.po") as $dom => $po) {
    exec(escapeshellarg($msgfmt).' -o '.escapeshellarg("$tmp/es_ES/LC_MESSAGES/$dom.mo").' '.escapeshellarg($po).' 2>&1', $o, $rc);
    check("msgfmt $dom.po", $rc === 0, implode("\n", $o));
}
require "$admin/libraries/modgettext.class.php";
require "$admin/libraries/gettextinc.php";
_setlocale(LC_MESSAGES, 'es_ES');
_bindtextdomain('amp', $tmp);
_bindtextdomain('dashboard', $tmp);

// comportamiento previo: con el dominio de core, «OK» sigue siendo el botón «Aceptar»
_textdomain('amp');
check('amp.po still translates the "OK" button as "Aceptar"', __('OK') === 'Aceptar', __('OK'));

// el panel se incluye con su propio dominio (config.php: modgettext::textdomain($module_name))
_textdomain('dashboard');
$box = extract_function($page, 'draw_status_box');
check('draw_status_box() exists in page.index.php', $box !== '');
if ($box !== '') {
    eval($box);
    $want = array('ok' => 'OK', 'warn' => 'Atención', 'error' => 'ERROR', 'disabled' => 'Deshabilitado');
    foreach ($want as $status => $word) {
        $html = draw_status_box('Asterisk', $status);
        check("status \"$status\" shows \"$word\"", strpos($html, '>'.$word.'</div>') !== FALSE, $html);
    }
    check('status "ok" does not show the button word "Aceptar"', strpos(draw_status_box('Asterisk', 'ok'), 'Aceptar') === FALSE);
}
exit($fails ? 1 : 0);
