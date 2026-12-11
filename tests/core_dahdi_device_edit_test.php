<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Al abrir una extensión DAHDI existente (por ejemplo la 150, canal 1) el campo obligatorio «Canal» llegaba vacío:
 * no se podía guardar ni eliminar sin volver a escribirlo, y «Eliminar» no avisaba nada.
 *
 * Causas:
 *  - core_devices_adddahdi() insertaba en la tabla dahdi sin la columna `flags` (NOT NULL sin valor por omisión);
 *    con el modo estricto de MariaDB el INSERT fallaba («error adding to DAHDi table») después de crear el
 *    dispositivo, y la tabla dahdi quedaba sin el canal;
 *  - el botón «Eliminar» envía el formulario y ejecuta las validaciones de los campos del dispositivo.
 *
 * Se comprueba:
 *  - core_devices_adddahdi() inserta id, keyword, data y flags (como sip e iax2), con el canal;
 *  - core_devices_get() de una extensión DAHDI devuelve el canal guardado y, si la tabla dahdi no lo tiene
 *    (extensiones creadas antes del arreglo), lo toma del marcado «DAHDI/<canal>»;
 *  - PJSIP e IAX2 no cambian: core_devices_get() devuelve lo mismo que antes;
 *  - al eliminar desde el formulario de edición, las validaciones de los campos no bloquean el envío;
 *    al guardar (agregar o editar), siguen bloqueándolo.
 *
 * Uso: php tests/core_dahdi_device_edit_test.php   (exit 1 ante cualquier FAIL)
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

/* Base de datos simulada: rechaza el INSERT si no trae todas las columnas NOT NULL (como MariaDB en modo estricto). */
define('DB_FETCHMODE_ASSOC', 2);
class DB { static function IsError($r) { return $r instanceof DBError; } }
class DBError { public $m; function __construct($m) { $this->m = $m; } function getMessage() { return $this->m; } function getDebugInfo() { return $this->m; } }
class FakeDB
{
    public $rows = array(), $tables = array();
    function escapeSimple($s) { return addslashes($s); }
    function prepare($sql) { return $sql; }
    function executeMultiple($sql, $data)
    {
        if (!preg_match('/^INSERT INTO (\w+) \(([^)]*)\) values/i', $sql, $m)) return new DBError("bad sql $sql");
        $cols = array_map('trim', explode(',', $m[2]));
        foreach (array('id', 'keyword', 'data', 'flags') as $c) {
            if (!in_array($c, $cols)) return new DBError("Field '$c' doesn't have a default value");
        }
        foreach ($data as $row) {
            if (count($row) != count($cols)) return new DBError('column count mismatch');
            $this->tables[$m[1]][] = array_combine($cols, $row);
        }
        return true;
    }
    function getAssoc($sql)
    {
        preg_match("/FROM (\w+) WHERE id = '([^']*)'/", $sql, $m);
        $out = array();
        foreach (isset($this->tables[$m[1]]) ? $this->tables[$m[1]] : array() as $r) {
            if ($r['id'] == $m[2]) $out[$r['keyword']] = $r['data'];
        }
        return $out;
    }
}
$GLOBALS['died'] = null;
function die_tlaniapbx($t) { $GLOBALS['died'] = $t; }
$GLOBALS['devices'] = array();
function sql($sql, $type = 'query', $mode = null)
{
    if (preg_match("/FROM devices WHERE id = '([^']*)'/", $sql, $m)) {
        return isset($GLOBALS['devices'][$m[1]]) ? $GLOBALS['devices'][$m[1]] : array();
    }
    return array();
}

$root = dirname(__DIR__);
$src = file_get_contents("$root/core/functions.inc.php");
function extract_function($src, $fn)
{
    /* desde «function fn(» hasta la llave de cierre en la columna 0 */
    return preg_match('/^function '.$fn.'\(.*?^\}\n/ms', $src, $m) === 1 ? $m[0] : null;
}
foreach (array('core_devices_adddahdi', 'core_devices_getdahdi', 'core_devices_getsip', 'core_devices_getiax2',
    'core_devices_get', 'core_devices_delete_skips_validation_js') as $fn) {
    $code = extract_function($src, $fn);
    check("core defines $fn()", $code !== null);
    if ($code !== null) eval($code);
}

$db = new FakeDB();
$amp_conf = array('DEVICE_CALLGROUP' => '', 'DEVICE_PICKUPGROUP' => '');

/* Alta de la extensión DAHDI 150 en el canal 1 (lo que envía el formulario) */
$_REQUEST = array('description' => 'Vigilancia', 'devinfo_channel' => '1', 'devinfo_context' => 'from-internal',
    'devinfo_signalling' => 'fxo_ks', 'devinfo_dial' => '', 'devinfo_mailbox' => '', 'devinfo_immediate' => 'no');
if (function_exists('core_devices_adddahdi')) core_devices_adddahdi('150');
check('adding a DAHDI device stores its options without a DB error', $GLOBALS['died'] === null, (string)$GLOBALS['died']);
$stored = isset($db->tables['dahdi']) ? $db->tables['dahdi'] : array();
$byKey = array();
foreach ($stored as $r) $byKey[$r['keyword']] = $r;
check('the dahdi table keeps the channel', isset($byKey['channel']) && $byKey['channel']['data'] === '1');
check('the dahdi table keeps the dial string', isset($byKey['dial']) && $byKey['dial']['data'] === 'DAHDI/1');
check('every dahdi row carries an integer flags value', $stored && count(array_filter($stored,
    function ($r) { return isset($r['flags']) && is_int($r['flags']); })) === count($stored));

/* Edición: el canal guardado llega al formulario (devinfo_channel sale de core_devices_get) */
$GLOBALS['devices']['150'] = array('id' => '150', 'tech' => 'dahdi', 'dial' => 'DAHDI/1');
$info = function_exists('core_devices_get') ? core_devices_get('150') : array();
check('editing a DAHDI extension loads its stored channel', isset($info['channel']) && $info['channel'] === '1');

/* Extensión creada antes del arreglo: sin filas en dahdi, el canal sale de devices.dial */
$GLOBALS['devices']['151'] = array('id' => '151', 'tech' => 'dahdi', 'dial' => 'DAHDI/7');
$info = function_exists('core_devices_get') ? core_devices_get('151') : array();
check('a DAHDI extension without dahdi rows takes its channel from the DAHDI/<channel> dial',
    isset($info['channel']) && $info['channel'] === '7');
$GLOBALS['devices']['152'] = array('id' => '152', 'tech' => 'dahdi', 'dial' => 'DAHDI/g1');
$info = function_exists('core_devices_get') ? core_devices_get('152') : array();
check('a non-numeric DAHDI dial (group) does not invent a channel', !isset($info['channel']));

/* PJSIP e IAX2: sin cambios */
$db->tables['sip'] = array(array('id' => '101', 'keyword' => 'secret', 'data' => 'Xy12ab34', 'flags' => 2));
$db->tables['iax'] = array(array('id' => '102', 'keyword' => 'secret', 'data' => 'Zz98cd76', 'flags' => 2));
$GLOBALS['devices']['101'] = array('id' => '101', 'tech' => 'pjsip', 'dial' => 'PJSIP/101');
$GLOBALS['devices']['102'] = array('id' => '102', 'tech' => 'iax2', 'dial' => 'IAX2/102');
if (function_exists('core_devices_get')) {
    check('PJSIP device data is unchanged', core_devices_get('101') === array('id' => '101', 'tech' => 'pjsip',
        'dial' => 'PJSIP/101', 'secret' => 'Xy12ab34'));
    check('IAX2 device data is unchanged', core_devices_get('102') === array('id' => '102', 'tech' => 'iax2',
        'dial' => 'IAX2/102', 'secret' => 'Zz98cd76'));
}

/* Eliminar no ejecuta las validaciones; guardar sí. Se ejecuta el onsubmit generado con node. */
$guard = function_exists('core_devices_delete_skips_validation_js') ? core_devices_delete_skips_validation_js() : '';
$load = preg_match('/^function core_devices_configpageload\(.*?^\}\n/ms', $src, $m) ? $m[0] : '';
check('the device form adds the delete guard first (order 0) when editing', preg_match(
    "/if \\( *\\\$extdisplay *\\) \\{[^}]*addjsfunc\\('onsubmit\\(theForm\\)', core_devices_delete_skips_validation_js\\(\\), 0\\)/s",
    $load) === 1);
$node = trim((string)shell_exec('command -v node 2>/dev/null'));
if ($node === '') {
    echo "SKIP: node not available, the generated onsubmit is not executed\n";
} else {
    /* Igual que components.class.php: guardia (orden 0), validación de «Canal» vacío (orden 5), return true */
    $js = "function isEmpty(s){return s===''}\n"
        ."function onsubmit(theForm){\n".$guard
        ."\tif (isEmpty(theForm.devinfo_channel.value)) return false;\n\treturn true;\n}\n"
        ."function form(a){return {elements:{action:{value:a}},devinfo_channel:{value:''}};}\n"
        ."console.log(JSON.stringify([onsubmit(form('delete')),onsubmit(form('edit')),onsubmit(form('add')),"
        ."onsubmit({elements:{},devinfo_channel:{value:''}})]));\n";
    $tmp = tempnam(sys_get_temp_dir(), 'dahdijs');
    file_put_contents($tmp, $js);
    $out = trim((string)shell_exec(escapeshellarg($node).' '.escapeshellarg($tmp).' 2>&1'));
    unlink($tmp);
    check('delete submits even with an empty required channel', $out === '[true,false,false,false]', $out);
    check('edit and add keep blocking an empty required channel', $out === '[true,false,false,false]', $out);
}

echo $fails === 0 ? "RESULT: all passed\n" : "RESULT: $fails failed\n";
exit($fails === 0 ? 0 : 1);
