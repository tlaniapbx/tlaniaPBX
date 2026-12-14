<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Un span digital recién detectado todavía no tiene guardados en la base los campos
 * framing, coding ni additional_groups: dahdi_scan solo trae los datos del hardware. La vista
 * de ajustes digitales (y page.dahdi.php) los leían sin comprobar, y la página dahdi de
 * la GUI llenaba el log con avisos de PHP 8 (claves indefinidas, json_decode(null), foreach
 * sobre null). Se vio en un servidor EL10 con spans dinámicos de DAHDI 3.4.0 (dahdi_dynamic_loc);
 * le pasa a cualquier tarjeta nueva.
 *
 * La prueba carga la vista real con un span con las claves de dahdi_scan y exige cero avisos.
 * Uso: php framework/tests/dahdiconfig_digital_view_test.php   (exit 1 si falla)
 */
namespace {
    error_reporting(E_ALL);
    $fails = 0;
    function check($name, $ok, $detail = '')
    {
        global $fails;
        echo ($ok ? 'PASS' : 'FAIL').": $name".($ok || $detail === '' ? '' : " -- $detail")."\n";
        if (!$ok) $fails++;
    }
    function __($s) { return $s; }
    function set_default($default, $option = NULL, $true = 'selected')
    {
        return isset($option) ? ($option == $default ? $true : '') : (isset($default) ? $default : '');
    }
    class FakeDahdiCards { function get_span_count($loc) { return 2; } }

    $root = dirname(__DIR__, 2).'/dahdiconfig';

    // claves que devuelve dahdi_scan para un span dinámico (sin campos guardados en la base)
    function scan_span($totchans, $extra = array())
    {
        return array_merge(array('active' => 'yes', 'alarms' => 'OK', 'description' => "Dynamic 'loc' span at '1:1'",
            'name' => 'DYN/loc/1:1', 'manufacturer' => '', 'devicetype' => 'DYN/loc/1:1', 'location' => '',
            'basechan' => 1, 'totchans' => $totchans, 'irq' => 0, 'type' => 'digital-DYNAM', 'syncsrc' => 0,
            'lbo' => '0 db (CSU)/0-133 feet (DSX-1)', 'coding_opts' => 'B8ZS,AMI,HDB3',
            'framing_opts' => 'ESF,D4,CCS,CRC4', 'reserved_ch' => '',
            // campos que la clase guarda en la base con un valor por defecto al descubrir el span
            'signalling' => 'pri_net', 'definedchans' => '23', 'switchtype' => 'national',
            'pridialplan' => 'unknown', 'prilocaldialplan' => 'unknown', 'priexclusive' => 'no',
            'txgain' => '0.0', 'rxgain' => '0.0', 'context' => 'from-digital', 'group' => '',
            'min_ch' => 1, 'max_ch' => $totchans, 'timing' => '0', 'spantype' => 'digital-DYNAM'), $extra);
    }

    function render($file, $span)
    {
        $warnings = array();
        set_error_handler(function ($n, $s, $f, $l) use (&$warnings) { $warnings[] = "$s (línea $l)"; return true; });
        $key = 1; $display = 'dahdi'; $dahdi_cards = new FakeDahdiCards();
        ob_start();
        try {
            include $file;
        } catch (\Throwable $e) {
            $warnings[] = 'EXCEPCIÓN: '.$e->getMessage();
        }
        $out = ob_get_clean();
        restore_error_handler();
        return array($warnings, $out);
    }

    foreach (array(3, 24, 31) as $n) {
        list($w, $out) = render("$root/views/dahdi_digital_settings.php", scan_span($n));
        check("digital settings view, new span with $n channels: no PHP warnings", count($w) === 0, implode(' | ', array_unique($w)));
    }

    // con los campos ya guardados sigue eligiendo la opción guardada
    list($w, $out) = render("$root/views/dahdi_digital_settings.php",
        scan_span(24, array('framing' => 'D4', 'coding' => 'AMI', 'additional_groups' => json_encode(array(1 => array('group' => '0', 'context' => 'from-digital',
            'usedchans' => '1-23', 'fxx' => '', 'startchan' => '1', 'endchan' => '23'))))));
    check('saved span: no PHP warnings', count($w) === 0, implode(' | ', array_unique($w)));
    check('saved span: its framing/coding option is the selected one', (bool)preg_match('/<option value="D4\/AMI" selected>/', $out));

    list($w, $out) = render("$root/views/dahdi_digital_settings.php", scan_span(24));
    check('new span: the framing label is translated text, not a stray fragment', strpos($out, "Framing/Coding')") === false);

    // el resto de los lugares que leen additional_groups: cada json_decode lleva su comprobación
    $unguarded = array();
    foreach (array('page.dahdi.php', 'functions.inc.php', 'views/dahdi_digital_settings.php') as $f) {
        $code = file_get_contents("$root/$f");
        preg_match_all('/json_decode\(\s*\$span\[\'additional_groups\'\]/', $code, $m, PREG_OFFSET_CAPTURE);
        foreach ($m[0] as $hit) {
            if (strpos(substr($code, max(0, $hit[1] - 80), 80), "!empty(\$span['additional_groups'])") === false) {
                $unguarded[] = "$f@".$hit[1];
            }
        }
    }
    check("every json_decode() of span['additional_groups'] is guarded by !empty()", count($unguarded) === 0, implode(', ', $unguarded));

    echo $fails ? "$fails FAILED\n" : "ALL PASS\n";
    exit($fails ? 1 : 0);
}
