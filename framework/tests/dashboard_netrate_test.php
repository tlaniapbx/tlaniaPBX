<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Tasas de red del dashboard: las muestras deben vivir lo bastante para contener dos
 * actualizaciones de estadísticas, para cada intervalo que ofrece DASHBOARD_STATS_UPDATE_TIME
 * (una ventana fija de 10 s dejaba una muestra desde los 10 s: las tasas siempre eran 0).
 * Ejecutar: php framework/tests/dashboard_netrate_test.php   (exit 1 si falla)
 */
$root = dirname(__DIR__, 2);
define('TLANIAPBX_IS_AUTH', TRUE);
$src = file_get_contents("$root/dashboard/page.index.php");
$fails = 0;
function check($n, $ok, $d = '') { global $fails; echo ($ok ? 'PASS' : 'FAIL').": $n".($ok ? '' : " -- $d")."\n"; if (!$ok) $fails++; }
check('show_sysstats() no longer uses a fixed 10 s window', strpos($src, 'average_rate_calculator($_SESSION["netstats"][$net_name]["tx"], 10)') === FALSE);
if (!preg_match('/function dashboard_net_max_age\(.*?\n}\n/s', $src, $m)) { check('dashboard_net_max_age() exists', FALSE); exit(1); }
eval($m[0]);
require "$root/dashboard/class.average_rate_calculator.php";
preg_match('/\$stats_options\s*=\s*array\(([^)]*)\)/', file_get_contents("$root/dashboard/install.php"), $o);
$options = array_map('intval', explode(',', $o[1]));
check('stats interval options read from install.php', count($options) > 3, json_encode($options));
foreach ($options as $refresh) {
    // dos actualizaciones del dashboard separadas $refresh segundos, 1 MB/s de tráfico
    $store = array(); $t0 = time() - $refresh;
    $c = new average_rate_calculator($store, dashboard_net_max_age($refresh));
    $c->add(1000000, $t0);
    $c = new average_rate_calculator($store, dashboard_net_max_age($refresh));
    $c->add(1000000 + 1000000 * $refresh, $t0 + $refresh);
    $avg = $c->average();
    check("refresh every {$refresh}s: rate 1000000 B/s", is_numeric($avg) && abs($avg - 1000000) < 1, var_export($avg, TRUE));
}
exit($fails ? 1 : 0);
