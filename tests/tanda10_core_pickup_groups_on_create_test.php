<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * T5-03 (recorrido alpha.6): la captura de grupo `*8` solo funciona entre extensiones que comparten
 * «Grupo de llamada» / «Grupo de captura» (callgroup / pickupgroup), y esos campos solo se mostraban al
 * EDITAR la extensión: al crearla iban ocultos, así que una extensión recién creada nunca podía capturarse.
 *
 * Causa: core_devices_configpageload() solo muestra al agregar las opciones de nivel 0 (las de nivel 1
 * van como campos ocultos) y callgroup / pickupgroup estaban en nivel 1 en core_devices_configpageinit().
 *
 * Se comprueba, con el formulario generado por las funciones reales del módulo core:
 *  - al agregar una extensión PJSIP, SIP, DAHDI o ZAP se muestran devinfo_callgroup y devinfo_pickupgroup
 *    como cuadros de texto (los mismos nombres, textos de ayuda y validación que al editar), vacíos;
 *  - al agregar no cambia nada más: las demás opciones visibles siguen siendo las de nivel 0;
 *  - al editar se siguen mostrando todas las opciones, igual que antes;
 *  - crear con 1 y 1 guarda callgroup=1 y pickupgroup=1 en la tabla sip igual que al editar; crear sin
 *    valores guarda los campos vacíos, como antes (no hay grupo por omisión).
 *
 * Uso: php tests/tanda10_core_pickup_groups_on_create_test.php   (exit 1 ante cualquier FAIL)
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

/* Elementos de la interfaz: solo se registra el tipo, el nombre, el valor, la ayuda y la validación */
class gui_base
{
    public $type, $name, $value, $tt, $js;
    function __construct($name, $value = '', $label = '', $tt = '', $js = '', $failmsg = '')
    {
        $this->type = get_class($this); $this->name = $name; $this->value = $value; $this->tt = $tt; $this->js = $js;
    }
}
class gui_hidden extends gui_base {}
class gui_textbox extends gui_base {}
class gui_pageheading extends gui_base {}
class gui_label extends gui_base {}
class gui_subheading extends gui_base {}
class gui_link extends gui_base {}
class gui_selectbox extends gui_base
{
    function __construct($name, $list = array(), $value = '', $label = '', $tt = '', $js = '', $failmsg = '')
    {
        parent::__construct($name, $value, $label, $tt, $js);
    }
}
class FakeComponent
{
    public $general = array(), $elems = array(), $opts = array();
    function addgeneralarrayitem($a, $k, $v) { $this->general[$a][$k] = $v; }
    function getgeneralarrayitem($a, $k) { return isset($this->general[$a][$k]) ? $this->general[$a][$k] : null; }
    function addguielem($section, $e, $order = 5) { $this->elems[] = $e; }
    function addoptlistitem($l, $k, $v) { $this->opts[$l][$k] = $v; }
    function getoptlist($l) { return isset($this->opts[$l]) ? $this->opts[$l] : array(); }
    function setoptlistopts($l, $o, $v) {}
    function addjsfunc($f, $js, $order = 5) {}
    function addguifunc($f) {}
    function addprocessfunc($f) {}
}
class FakeUser { function checkSection($s) { return true; } }
$_SESSION = array('AMP_user' => new FakeUser());
function engine_getinfo() { return array('version' => '18.20.0'); }
function core_chan_sip_available() { return true; }
function ast_with_dahdi() { return true; }
function core_users_list() { return array(); }
function featurecodes_getFeatureCode($m, $f) { return '*11'; }
function core_devices_delete_skips_validation_js() { return ''; }
function core_devices_weak_secret_js($f, $m) { return ''; }
function sql($sql, $type = 'query') { return $type === 'getOne' ? '5060' : array(); }
$GLOBALS['stored_device'] = array();
function core_devices_get($id) { return $GLOBALS['stored_device']; }

/* Base de datos simulada para core_devices_addsip() */
class DB { static function IsError($r) { return false; } }
class FakeDB
{
    public $rows = array();
    function prepare($sql) { return $sql; }
    function executeMultiple($sql, $data) { foreach ($data as $r) $this->rows[] = $r; return true; }
}
function die_tlaniapbx($t) { echo "FAIL: died: $t\n"; exit(1); }

$root = dirname(__DIR__);
$src = file_get_contents("$root/core/functions.inc.php");
foreach (array('core_devices_configpageinit', 'core_devices_configpageload', 'core_devices_addpjsip', 'core_devices_addsip') as $fn) {
    $ok = preg_match('/^function '.$fn.'\(.*?^\}\n/ms', $src, $m) === 1;
    check("core defines $fn()", $ok);
    if (!$ok) exit(1);
    eval($m[0]);
}

$amp_conf = array('ALWAYS_SHOW_DEVICE_DETAILS' => false, 'ASTVERSION' => '18.20.0', 'DEVICE_ALLOW' => '',
    'DEVICE_CALLGROUP' => '', 'DEVICE_DISALLOW' => '', 'DEVICE_PICKUPGROUP' => '', 'DEVICE_QUALIFY' => 'yes',
    'DEVICE_SIP_CANREINVITE' => 'no', 'DEVICE_SIP_ENCRYPTION' => 'no', 'DEVICE_SIP_NAT' => 'no',
    'DEVICE_SIP_QUALIFYFREQ' => 60, 'DEVICE_SIP_SENDRPID' => 'no', 'DEVICE_SIP_TRUSTRPID' => 'yes',
    'DEVICE_STRONG_SECRETS' => true, 'HTTPSCERTFILE' => '', 'HTTPSPRIVATEKEY' => '');

/* Formulario de la extensión: agregar ($extdisplay vacío) o editar; devuelve [opciones de la tecnología, elementos por nombre] */
function render_form($tech, $extdisplay)
{
    global $currentcomponent;
    $currentcomponent = new FakeComponent();
    core_devices_configpageinit('extensions');
    $_REQUEST = array('display' => 'extensions', 'extdisplay' => $extdisplay, 'tech_hardware' => $extdisplay === '' ? "{$tech}_generic" : '');
    $GLOBALS['stored_device'] = array('id' => '7105', 'tech' => $tech, 'callgroup' => '1', 'pickupgroup' => '1');
    core_devices_configpageload();
    $byName = array();
    foreach ($currentcomponent->elems as $e) {
        if (strpos($e->name, 'devinfo_') === 0 && substr($e->name, -10) !== '_origional') $byName[substr($e->name, 8)] = $e;
    }
    return array($currentcomponent->getgeneralarrayitem('devtechs', $tech), $byName);
}
function visible($elems)
{
    return array_keys(array_filter($elems, function ($e) { return $e->type !== 'gui_hidden'; }));
}

foreach (array('pjsip', 'sip', 'dahdi', 'zap') as $tech) {
    list($opts, $add) = render_form($tech, '');
    list(, $edit) = render_form($tech, '7105');
    foreach (array('callgroup', 'pickupgroup') as $f) {
        $a = isset($add[$f]) ? $add[$f] : null;
        $e = isset($edit[$f]) ? $edit[$f] : null;
        check("$tech add form shows devinfo_$f as a text box", $a && $a->type === 'gui_textbox', $a ? $a->type : 'missing');
        check("$tech add form leaves devinfo_$f empty (no default group)", $a && $a->value === '', $a ? var_export($a->value, true) : '');
        check("$tech add and edit forms share the devinfo_$f help text and validation",
            $a && $e && $e->type === 'gui_textbox' && $a->tt === $e->tt && $a->tt !== '' && $a->js === $e->js);
        check("$tech edit form shows the stored $f", $e && $e->value === '1');
    }
    /* Al agregar, las demás opciones visibles siguen siendo exactamente las de nivel 0 */
    $level0 = array_keys(array_filter($opts, function ($o) { return $o['level'] == 0; }));
    $others = array_values(array_diff(visible($add), array('callgroup', 'pickupgroup')));
    check("$tech add form shows no other new options", $others === array_values(array_diff($level0, array('callgroup', 'pickupgroup'))),
        implode(',', $others));
    /* Al editar se muestran todas las opciones, en el mismo orden que la tecnología las declara */
    check("$tech edit form still shows every option", visible($edit) === array_keys($opts), implode(',', visible($edit)));
}

/* Guardado: agregar y editar usan core_devices_addpjsip() con los campos devinfo_* enviados */
function save_pjsip($req)
{
    global $db;
    $db = new FakeDB();
    $_REQUEST = $req;
    core_devices_addpjsip('7105');
    $out = array();
    foreach ($db->rows as $r) $out[$r[1]] = $r[2];
    return $out;
}
$form = array('description' => 'Ventas', 'devinfo_secret' => 'Ab12cd34', 'devinfo_dial' => '', 'devinfo_context' => 'from-internal');
$created = save_pjsip($form + array('devinfo_callgroup' => '1', 'devinfo_pickupgroup' => '1'));
check('creating with groups 1 and 1 stores callgroup=1', isset($created['callgroup']) && $created['callgroup'] === '1');
check('creating with groups 1 and 1 stores pickupgroup=1', isset($created['pickupgroup']) && $created['pickupgroup'] === '1');
$edited = save_pjsip($form + array('devinfo_callgroup' => '1', 'devinfo_pickupgroup' => '1', 'action' => 'edit', 'extdisplay' => '7105'));
check('creating stores the groups exactly like editing', $created === $edited);
$empty = save_pjsip($form + array('devinfo_callgroup' => '', 'devinfo_pickupgroup' => ''));
check('creating without groups stores them empty (no default group)',
    isset($empty['callgroup'], $empty['pickupgroup']) && $empty['callgroup'] === '' && $empty['pickupgroup'] === '');

echo $fails === 0 ? "RESULT: all passed\n" : "RESULT: $fails failed\n";
exit($fails === 0 ? 0 : 1);
