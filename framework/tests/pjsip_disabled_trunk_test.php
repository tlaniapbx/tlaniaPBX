<?php
/*
 * Tlania PBX
 * Open Source IP Telephony and Unified Communications
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * PBA-055: una troncal PJSIP deshabilitada (PBX › Troncales › Deshabilitar troncal, trunks.disabled='on')
 * no debe escribirse en pjsip.additional.conf: ni registro ni endpoint, igual que las troncales chan_sip
 * deshabilitadas (flags=1). Antes solo se bloqueaba la marcación de salida (OUTDISABLE) y la troncal
 * seguía registrándose con el proveedor y recibiendo llamadas.
 *
 * La base falsa aplica el filtro de trunks.disabled solo si la consulta lo pide, como haría MariaDB.
 * Uso: php framework/tests/pjsip_disabled_trunk_test.php
 */
error_reporting(E_ALL);
$failures = 0;
function check($name, $ok, $detail = '')
{
    global $failures;
    echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
    if (!$ok) $failures++;
}
$repo = dirname(__DIR__, 2);
define('TLANIAPBX_IS_AUTH', true);
function engine_getinfo($force_read = false) { return array('engine' => 'asterisk', 'version' => '24.0.0'); }
require $repo.'/framework/amp_conf/htdocs/admin/libraries/utility.functions.php';
require $repo.'/framework/amp_conf/htdocs/admin/libraries/extensions.class.php';
require $repo.'/core/functions.inc.php';
if (!defined('DB_FETCHMODE_ASSOC')) define('DB_FETCHMODE_ASSOC', 2);
if (!class_exists('DB')) { class DB { public static function IsError($r) { return false; } } }

class FakeTrunkDb {
    public $sql = array();
    public function getAll($sql, $mode = null) {
        if (strpos($sql, 'FROM trunks') === false) return array();
        $this->sql[] = $sql;
        // cada SELECT del UNION debe excluir las troncales deshabilitadas
        $parts = preg_split('/\bUNION\b/', $sql);
        $filters = 0;
        foreach ($parts as $p) {
            if (preg_match("/COALESCE\(trunks\.disabled,\s*'off'\)\s*<>\s*'on'/", $p)) $filters++;
        }
        $rows = array();
        foreach ($GLOBALS['trunks'] as $t) {
            if ($filters === count($parts) && $t['disabled'] === 'on') continue;
            foreach ($t['kv'] as $k => $v) $rows[] = array('channelid' => $t['channelid'], 'keyword' => $k, 'data' => $v);
        }
        return $rows;
    }
    public function getOne($sql) { return null; }
    public function getRow($sql, $mode = null) { return array(); }
    public function getCol($sql, $col = 0) { return array(); }
    public function query($sql) { return true; }
    public function IsError($r) { return false; }
    public function escapeSimple($s) { return addslashes($s); }
}
function sql($q, $type = 'query', $mode = null) { return $type === 'getOne' ? null : array(); }

$kv = function ($user) {
    return array('registration' => 'send', 'authentication' => 'outbound', 'server' => '192.0.2.10',
        'context' => 'from-pstn', 'username' => $user, 'secret' => 's3cret');
};
$trunks = array(
    array('channelid' => 'activa', 'disabled' => 'off', 'kv' => $kv('activa')),
    array('channelid' => 'apagada', 'disabled' => 'on', 'kv' => $kv('apagada')),
);

foreach (array('mysql', 'sqlite3') as $engine) {
    $amp_conf = array('AMPDBENGINE' => $engine);
    $db = new FakeTrunkDb();
    $c = new core_conf();
    $conf = $c->generate_pjsip_additional('24.0.0');
    check("$engine: the enabled trunk keeps its endpoint", strpos($conf, "[activa]\ntype=endpoint") !== false, $conf);
    check("$engine: the enabled trunk keeps its registration", preg_match('/^\[activa\]\ntype=registration/m', $conf) === 1);
    check("$engine: the disabled trunk writes no section at all", strpos($conf, '[apagada]') === false, $conf);
}

echo $failures ? "$failures FAILED\n" : "ALL PASS\n";
exit($failures ? 1 : 0);
