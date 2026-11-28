<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Una troncal PJSIP con autenticación "none" (por ejemplo la que se crea hacia una pasarela FXO
 * que acepta por IP) se generaba con una sección [troncal] type=auth con "password=" vacío que
 * ningún endpoint usa. Asterisk 24 la rechaza en cada carga de configuración:
 *   "gw160: No plain text or digest password found for algorithm MD5 ..."
 *   "Could not create an object of type 'auth' with id 'gw160' from configuration file 'pjsip.conf'"
 * Se vio al crear la troncal gw160 hacia el GXW4104 del laboratorio para una llamada real.
 * Con autenticación none no se escribe sección auth; con inbound, outbound y both sigue igual.
 *
 * Uso: php framework/tests/pjsip_trunk_auth_none_test.php   (exit 1 si falla)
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
if (!defined('DB_FETCHMODE_ASSOC')) {
    define('DB_FETCHMODE_ASSOC', 2);
}
if (!class_exists('DB')) {
    class DB { public static function IsError($r) { return false; } }
}

/* PEAR DB falso: la consulta de troncal devuelve las filas de palabras clave de $GLOBALS['rows']. */
class FakeTrunkDb {
    public function getAll($sql, $mode = null) { return strpos($sql, 'FROM trunks') !== false ? $GLOBALS['rows'] : array(); }
    public function getOne($sql) { return null; }
    public function getRow($sql, $mode = null) { return array(); }
    public function getCol($sql, $col = 0) { return array(); }
    public function query($sql) { return true; }
    public function IsError($r) { return false; }
    public function escapeSimple($s) { return addslashes($s); }
}
$db = new FakeTrunkDb();
function sql($q, $type = 'query', $mode = null) { return $type === 'getOne' ? null : array(); }
$amp_conf = array('AMPDBENGINE' => 'mysql');

function trunk_conf($id, array $kv)
{
    $GLOBALS['rows'] = array();
    foreach ($kv as $k => $v) {
        $GLOBALS['rows'][] = array('channelid' => $id, 'keyword' => $k, 'data' => $v);
    }
    $c = new core_conf();
    return $c->generate_pjsip_additional('24.0.0');
}
function has_section($conf, $name, $type)
{
    return preg_match('/^\['.preg_quote($name, '/').'\]\ntype='.$type.'\n/m', $conf) === 1;
}

// como lo manda el formulario de la GUI: usuario y secreto vacíos
$base = array('registration' => 'none', 'server' => '192.0.2.10', 'context' => 'from-pstn', 'username' => '', 'secret' => '');

$conf = trunk_conf('gwnone', $base + array('authentication' => 'none'));
check('authentication=none: no auth section is written', !has_section($conf, 'gwnone', 'auth'), $conf);
check('authentication=none: the endpoint is still written', has_section($conf, 'gwnone', 'endpoint'));
check('authentication=none: the aor still has the server contact', strpos($conf, 'contact=sip:192.0.2.10') !== false);
check('authentication=none: no empty "password=" is written for it', !preg_match('/^\[gwnone\]\ntype=auth.*?password=\n/ms', $conf));

foreach (array('inbound', 'outbound', 'both') as $a) {
    $conf = trunk_conf("gw$a", array('authentication' => $a, 'username' => "gw$a", 'secret' => 's3cret') + $base);
    check("authentication=$a: the auth section is still written", has_section($conf, "gw$a", 'auth'), $conf);
}

echo $failures ? "$failures FAILED\n" : "ALL PASS\n";
exit($failures ? 1 : 0);
