<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * T3-32: al agregar una extensión DAHDI sin canales FXS libres (sin tarjeta), el campo obligatorio «Canal»
 * (devinfo_channel) quedaba oculto y la lista «Canal» del módulo DAHDI solo ofrecía «==Elegir==»: la extensión
 * no se podía crear desde la interfaz («Por favor, introduzca el canal para este dispositivo»).
 * La lista de dahdiconfig siempre trae la opción vacía «==Elegir==», así que nunca estaba vacía y el formulario
 * siempre ocultaba el campo de canal de core.
 *
 * Se comprueba, ejecutando los ganchos de dahdiconfig con un componente simulado:
 *  - sin canales libres: no hay lista, el campo «Canal» de core queda visible; señalización y marcado siguen ocultos;
 *  - con canales libres: se mantiene la lista «Canal» y el campo de texto queda oculto (comportamiento anterior);
 *  - las extensiones PJSIP e IAX2 no reciben nada de dahdiconfig (sin cambios);
 *  - el aviso sin canales libres se lee «No hay canales DAHDI libres» (antes «No hay Canales DAHDi Disponibles NO utilizados»);
 *  - core define el canal DAHDI como opción básica obligatoria y amp.po lo traduce como «Canal».
 *
 * Uso: php tests/dahdiconfig_channel_field_test.php   (exit 1 ante cualquier FAIL)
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

class FakeComponent
{
    public $lists = array(), $funcs = array(), $elems = array();
    function addoptlistitem($l, $v, $t) { $this->lists[$l]['array'][] = array('text' => $t, 'value' => $v); }
    function setoptlistopts($l, $o, $v) { $this->lists[$l][$o] = $v; }
    function getoptlist($l)
    {
        if (isset($this->lists[$l]['array'])) return $this->lists[$l]['array'];
        trigger_error("'$l' does not exist in component->getoptlist()");
        return null;
    }
    function addguifunc($f) { $this->funcs[] = $f; }
    function addguielem($section, $elem) { $this->elems[] = $elem; }
}
class gui_selectbox { public $name, $prompt; function __construct($n, $sel, $cur, $prompt) { $this->name = $n; $this->prompt = $prompt; } }
class gui_label { public $name; function __construct($n, $t) { $this->name = $n; } }
class guielement { public $name, $html; function __construct($n, $h, $x) { $this->name = $n; $this->html = $h; } }

$GLOBALS['unused'] = array();
function dahdiconfig_get_unused_fxs_channels($dev = '') { return $GLOBALS['unused']; }
function core_devices_get($ext) { return array('tech' => $GLOBALS['devtech']); }

$root = dirname(__DIR__);
$src = file_get_contents("$root/dahdiconfig/functions.inc.php");
foreach (array('dahdiconfig_configpageinit', 'dahdiconfig_extensions_configpageload', 'dahdiconfig_devices_configpageload',
    'dahdiconfig_configpageload') as $fn) {
    /* hasta la siguiente función: la sangría heredada no permite buscar la llave de cierre */
    $ok = preg_match('/^function '.$fn.'\(.*?(?=^function |^\/\/)/ms', $src, $m) === 1;
    check("dahdiconfig defines $fn()", $ok);
    if ($ok) eval($m[0]);
}

/* Ejecuta configpageinit y las funciones de interfaz registradas; devuelve el componente y los avisos de PHP. */
function render($request, $unused)
{
    global $currentcomponent;
    $currentcomponent = new FakeComponent();
    $GLOBALS['unused'] = $unused;
    $_REQUEST = $request;
    $warnings = array();
    set_error_handler(function ($no, $str) use (&$warnings) { $warnings[] = $str; return true; });
    dahdiconfig_configpageinit('extensions');
    foreach ($currentcomponent->funcs as $f) $f();
    restore_error_handler();
    $js = ''; $names = array(); $select = null;
    foreach ($currentcomponent->elems as $e) {
        $names[] = $e->name;
        if ($e instanceof guielement) $js .= $e->html;
        if ($e instanceof gui_selectbox) $select = $e;
    }
    return array($currentcomponent, $js, $names, $select, $warnings);
}
function hides($js, $field) { return strpos($js, '$("#'.$field.'").parent().parent().hide();') !== false; }

/* Sin canales FXS libres (sin tarjeta DAHDI) */
list($c, $js, $names, $select, $w) = render(array('tech_hardware' => 'dahdi_generic'), array());
check('no free channels: no PHP warnings', !$w, implode('; ', $w));
check('no free channels: no «Canal» list with only «==Choose==»', $select === null, $select ? $select->name : '');
check('no free channels: the «No Unused DAHDi Channels Available» notice is shown', in_array('no_dahdi_channel', $names));
check('no free channels: the required channel field of core stays visible', !hides($js, 'devinfo_channel'));
check('no free channels: signalling and dial stay hidden', hides($js, 'devinfo_signalling') && hides($js, 'devinfo_dial'));

/* Con canales FXS libres: comportamiento anterior */
list($c, $js, $names, $select, $w) = render(array('tech_hardware' => 'dahdi_generic'),
    array(array('channel' => '1', 'signalling' => 'fxo_ks', 'selected' => false)));
check('free channels: no PHP warnings', !$w, implode('; ', $w));
check('free channels: the «Channel» list is shown', $select !== null && $select->name === 'dahdi_channel' && $select->prompt === 'Channel');
check('free channels: the list fills the hidden channel field', hides($js, 'devinfo_channel') && hides($js, 'devinfo_signalling')
    && hides($js, 'devinfo_dial'));
check('free channels: no «no channels» notice', !in_array('no_dahdi_channel', $names));

/* Edición de una extensión DAHDI existente sin tarjeta: el canal guardado se ve y se puede cambiar */
$GLOBALS['devtech'] = 'dahdi';
list($c, $js, $names, $select, $w) = render(array('extdisplay' => '150'), array());
check('editing a DAHDI extension without free channels: the channel field stays visible', $c->funcs && !hides($js, 'devinfo_channel'));

/* PJSIP e IAX2: dahdiconfig no agrega nada (sin cambios) */
foreach (array('pjsip_generic', 'iax2_generic') as $hw) {
    list($c, $js, $names, $select, $w) = render(array('tech_hardware' => $hw), array());
    check("$hw: dahdiconfig adds no list, notice or script", !$c->funcs && !$c->elems && !$c->lists);
}
foreach (array('pjsip', 'iax2') as $tech) {
    $GLOBALS['devtech'] = $tech;
    list($c, $js, $names, $select, $w) = render(array('extdisplay' => '101'), array());
    check("editing a $tech extension: dahdiconfig adds nothing", !$c->funcs && !$c->elems && !$c->lists);
}

/* core: canal DAHDI básico y obligatorio; etiqueta «Canal» */
$core = file_get_contents("$root/core/functions.inc.php");
$p = strpos($core, '// dahdi');
check('core: the DAHDI channel is a basic (level 0) required option', $p !== false && preg_match(
    "/\\\$tmparr\\['channel'\\] = array\\('value' => '', 'tt' => \\\$tt, 'level' => 0, 'jsvalidation' => 'isEmpty\\(\\)'/",
    substr($core, $p, 400)) === 1);
$po = file_get_contents("$root/framework/amp_conf/htdocs/admin/i18n/es_ES/LC_MESSAGES/amp.po");
check('amp.po: the «channel» label reads «Canal»', strpos($po, "msgid \"channel\"\nmsgstr \"Canal\"") !== false);

$dpo = file_get_contents("$root/dahdiconfig/i18n/es_ES/LC_MESSAGES/dahdiconfig.po");
check('dahdiconfig.po: the notice reads «No hay canales DAHDI libres»',
    strpos($dpo, "msgid \"No Unused DAHDi Channels Available\"\nmsgstr \"No hay canales DAHDI libres\"") !== false);

echo $fails === 0 ? "RESULT: all passed\n" : "RESULT: $fails failed\n";
exit($fails === 0 ? 0 : 1);
