<?php
/*
 * dashboard show_syslog() builds arrays keyed by the NOTIFICATION_TYPE_*
 * constants, which are defined in notifications.class.php. The framework
 * autoloader reads that file only when the class is first used, and the quiet
 * AJAX refresh of the dashboard (quietmode=1&info=info|syslog) reached
 * show_syslog() before anything had: "Undefined constant
 * NOTIFICATION_TYPE_CRITICAL", an empty answer on every refresh.
 * Run: php framework/tests/dashboard_notifications_test.php   (exit 1 on failure)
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
// the autoloader really maps the class to the file holding the constants
$fn = file_get_contents(dirname(__DIR__).'/amp_conf/htdocs/admin/functions.inc.php');
$lib = file_get_contents(dirname(__DIR__).'/amp_conf/htdocs/admin/libraries/notifications.class.php');
$ok2 = preg_match("/case 'notifications':\s*require_once\(\\\$dirname \. '\/libraries\/notifications.class.php'\)/", $fn) === 1
    && strpos($lib, 'define("NOTIFICATION_TYPE_CRITICAL"') !== FALSE;
echo ($ok2 ? 'PASS' : 'FAIL').": the autoloader loads notifications.class.php, which defines the constants\n";
if (!$ok2) $fails++;
exit($fails ? 1 : 0);
