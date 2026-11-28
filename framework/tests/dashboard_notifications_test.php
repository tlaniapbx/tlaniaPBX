<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * show_syslog() del dashboard construye arreglos indexados por las constantes
 * NOTIFICATION_TYPE_*, definidas en notifications.class.php. El autoloader
 * del framework lee ese archivo solo cuando la clase se usa por primera vez, y la
 * actualización AJAX silenciosa del dashboard (quietmode=1&info=info|syslog) llegaba a
 * show_syslog() antes de que nada lo hubiera hecho: "Undefined constant
 * NOTIFICATION_TYPE_CRITICAL", una respuesta vacía en cada actualización.
 * Ejecutar: php framework/tests/dashboard_notifications_test.php   (exit 1 si falla)
 */
$src = file_get_contents(dirname(__DIR__, 2).'/dashboard/page.index.php');
$fails = 0;
$start = strpos($src, 'function show_syslog(');
$body = $start === FALSE ? '' : substr($src, $start, 4000);
$load = strpos($body, "class_exists('notifications')");
$const = strpos($body, 'NOTIFICATION_TYPE_CRITICAL =>');
$ok = $start !== FALSE && $load !== FALSE && $const !== FALSE && $load < $const;
echo ($ok ? 'PASS' : 'FAIL').": show_syslog() loads the notifications class before using its constants\n";
if (!$ok) $fails++;
// el autoloader mapea realmente la clase al archivo que contiene las constantes
$fn = file_get_contents(dirname(__DIR__).'/amp_conf/htdocs/admin/functions.inc.php');
$lib = file_get_contents(dirname(__DIR__).'/amp_conf/htdocs/admin/libraries/notifications.class.php');
$ok2 = preg_match("/case 'notifications':\s*require_once\(\\\$dirname \. '\/libraries\/notifications.class.php'\)/", $fn) === 1
    && strpos($lib, 'define("NOTIFICATION_TYPE_CRITICAL"') !== FALSE;
echo ($ok2 ? 'PASS' : 'FAIL').": the autoloader loads notifications.class.php, which defines the constants\n";
if (!$ok2) $fails++;
exit($fails ? 1 : 0);
