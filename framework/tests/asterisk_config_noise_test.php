<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Ruido de Asterisk 24 en cada arranque o recarga (VM, /var/log/asterisk/full):
 *  - módulos cargados que buscan un archivo de configuración que nadie entrega:
 *      ERROR res_pjsip_config_wizard.c: Unable to load config file 'pjsip_wizard.conf'   (12 por "core reload")
 *      ERROR res_sorcery_config.c: Unable to load config file 'ari.conf'                  (y geolocation, ...)
 *    Se entregan en amp_conf/astetc sin ninguna directiva: el módulo sigue con sus valores
 *    predeterminados, igual que antes, y el administrador puede usar <archivo>_custom.conf.
 *  - módulos que nunca arrancan ("Not Running" en "module show") porque les falta su
 *    configuración y que Tlania no usa: "app_followme declined to load", ... Se descargan con
 *    noload en modules.conf; res_config_sqlite3 y res_config_ldap (motores realtime que Tlania no
 *    usa: usa ODBC) también, igual que res_config_pgsql.
 *  - pbx_dundi (troncales DUNDi, con dundi.conf manual) y app_festival (Festival()) quedan como
 *    estaban: arrancan cuando el administrador crea su archivo.
 *
 * Uso: php framework/tests/asterisk_config_noise_test.php   (exit 1 si falla)
 */
error_reporting(E_ALL);
$failures = 0;
function check($name, $ok, $detail = '')
{
    global $failures;
    echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
    if (!$ok) $failures++;
}
$astetc = dirname(__DIR__).'/amp_conf/astetc';

$quiet = array('pjsip_wizard', 'ari', 'websocket_client', 'geolocation', 'pjproject', 'chan_websocket', 'aeap',
    'cli_aliases', 'statsd', 'acl', 'minivm', 'ccss', 'res_http_media_cache');
foreach ($quiet as $name) {
    $f = "$astetc/$name.conf";
    if (!check("$name.conf is shipped", is_file($f))) {
        continue;
    }
    $active = array();
    foreach (file($f, FILE_IGNORE_NEW_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === ';') continue;
        $active[] = $line;
    }
    check("$name.conf sets nothing (module defaults unchanged), only #tryinclude $name"."_custom.conf",
        $active === array("#tryinclude {$name}_custom.conf"), implode(' | ', $active));
    check("$name.conf carries the SPDX header", strpos(file_get_contents($f), '; SPDX-License-Identifier: GPL-3.0-or-later') !== false);
}

$modules = file_get_contents("$astetc/modules.conf");
preg_match_all('/^\s*noload\s*=>\s*([\w.-]+?)(?:\.so)?\s*$/m', $modules, $m);
$noload = $m[1];
$unused = array('app_agent_pool', 'app_alarmreceiver', 'app_amd', 'app_followme', 'cdr_csv', 'cdr_custom', 'cdr_manager',
    'cdr_odbc', 'cdr_sqlite3_custom', 'cel_custom', 'cel_sqlite3_custom', 'chan_unistim', 'pbx_ael', 'res_calendar',
    'res_hep', 'res_hep_pjsip', 'res_hep_rtcp', 'res_prometheus', 'res_stun_monitor', 'res_config_sqlite3', 'res_config_ldap');
foreach ($unused as $mod) {
    check("modules.conf has noload => $mod.so", in_array($mod, $noload));
}
// lo que Tlania sí usa o lo que el administrador activa con su propio archivo no se descarga
foreach (array('pbx_dundi', 'app_festival', 'cdr_adaptive_odbc', 'cel_odbc', 'res_pjsip_config_wizard', 'res_ari',
    'app_minivm', 'res_statsd', 'res_clialiases', 'app_queue', 'app_confbridge', 'res_config_odbc', 'res_smdi') as $mod) {
    check("modules.conf does not noload $mod", !in_array($mod, $noload));
}
// lo que ya estaba
check('pbx_config is still preloaded', preg_match('/^preload => pbx_config\.so$/m', $modules) === 1);
check('previous noload lines are kept', count(array_intersect(array('res_phoneprov', 'res_config_pgsql', 'chan_alsa', 'app_intercom'), $noload)) === 4);
check('modules_additional.conf and modules_custom.conf are still included last',
    preg_match('/#include modules_additional\.conf\n#include modules_custom\.conf\n[^#]*$/', $modules) === 1);
check('modules.conf does not claim that modules_custom.conf can re-enable a noload (Asterisk keeps the noload)',
    strpos($modules, 'lo reactiva con "load =>" en modules_custom.conf') === false);

echo $failures ? "$failures FAILED\n" : "ALL PASS\n";
exit($failures ? 1 : 0);
