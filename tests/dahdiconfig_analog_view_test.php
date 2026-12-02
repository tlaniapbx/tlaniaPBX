<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * The analog ports view of the DAHDI page (FXO and FXS) must render without PHP warnings.
 * It used to keep a block that reads $span['rxgain'] and $span['txgain'] inside an HTML comment:
 * PHP still runs code inside "<!-- -->", so every load of the page logged "Undefined variable $span"
 * and "Trying to access array offset on null" twice per port.
 *
 * Usage: php tests/dahdiconfig_analog_view_test.php   (exit 1 on any FAIL)
 */
error_reporting(E_ALL);
$fails = 0;
function check($name, $ok, $detail = '')
{
    global $fails;
    echo ($ok ? 'PASS' : 'FAIL').": $name".($ok || $detail === '' ? '' : " -- $detail")."\n";
    if (!$ok) $fails++;
}
function __($s) { return $s; }

class FakeCards
{
    public function get_fxo_ports() { return array(1, 2); }
    public function get_fxs_ports() { return array(3); }
    public function get_ls_ports() { return array(2); }
    public function get_port($p) { return array('group' => '0', 'context' => 'from-pstn', 'signalling' => 'ks'); }
}

$view = dirname(__DIR__).'/dahdiconfig/views/dahdi_analog_settings.php';
$dahdi_cards = new FakeCards();
foreach (array('fxo' => 2, 'fxs' => 1) as $analog_type => $ports) {
    $warnings = array();
    set_error_handler(function ($no, $str, $file, $line) use (&$warnings) { $warnings[] = "$str ($line)"; return true; });
    ob_start();
    include $view;
    $html = ob_get_clean();
    restore_error_handler();
    check("$analog_type view renders without PHP warnings", count($warnings) === 0, implode('; ', array_slice($warnings, 0, 3)));
    check("$analog_type view lists $ports port(s)", substr_count($html, 'name="'.$analog_type.'_port_') >= $ports);
}
echo $fails === 0 ? "RESULT: all passed\n" : "RESULT: $fails failed\n";
exit($fails === 0 ? 0 : 1);
