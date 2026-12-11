<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Las contraseñas y los PIN no deben leerse en claro en pantalla. La PBX los oculta con la
 * clase «confidential» (texto oculto hasta enfocar el campo o pasar el ratón), que
 * gui_textbox ya aplicaba a los campos cuyo nombre termina en «secret». Faltaban la
 * contraseña del buzón de voz y la de IMAP, los PIN de Clases de servicio y los campos de
 * contraseña o PIN escritos a mano en las páginas de colas, día/noche, listas de buzones,
 * grabaciones, rutas salientes, usuarios de Manager, conferencias, DISA, conjuntos de PIN
 * (un textarea), teléfonos Digium, base de clientes, inventario y el token de OpenCNAM.
 *
 * Esta prueba comprueba:
 *  (a) con la clase real gui_textbox de components.class.php: los campos de contraseña y PIN
 *      salen con la clase «confidential» sin cambiar type, name, id ni el valor, y los campos
 *      normales (nombre, descripción, correo, contexto, opciones, usuario IMAP) no la reciben;
 *      el botón de copiar sigue solo en los campos «secret» (ni el buzón ni los PIN lo llevan);
 *  (b) los módulos reales arman esos campos con gui_textbox (así los alcanza el criterio
 *      central);
 *  (c) en las páginas reales, cada campo de contraseña o PIN escrito a mano lleva la clase y sigue
 *      siendo el mismo elemento (type="text", sin type o textarea), y un campo normal de la misma página no la lleva.
 *
 * Uso: php tests/confidential_password_fields_test.php   (termina con código 1 si hay algún FAIL)
 */
error_reporting(E_ALL);
$fails = 0;
function check($name, $ok, $detail = '')
{
    global $fails;
    echo ($ok ? 'PASS' : 'FAIL').": $name".($ok || $detail === '' ? '' : " -- $detail")."\n";
    if (!$ok) $fails++;
}

$root = dirname(__DIR__);

function __($s) { return $s; }
$CC = new stdClass(); /* guielement toma sus opciones de $CC->_opts */
$CC->_opts = array();
require "$root/framework/amp_conf/htdocs/admin/libraries/components.class.php";

/* Atributo de una etiqueta <input> (o NULL si no lo tiene) */
function attr($tag, $name)
{
    return preg_match('/\b'.$name.'\s*=\s*(["\'])(.*?)\1/s', $tag, $m) ? $m[2] : NULL;
}
function has_class($tag, $class)
{
    return in_array($class, preg_split('/\s+/', (string)attr($tag, 'class')), true);
}

/* (a) */
$secret_fields = array('vmpwd', 'imappassword', 'failpin', 'featurefailpin', 'userman|password', 'devinfo_secret');
foreach ($secret_fields as $f) {
    $g = new gui_textbox($f, 'v4lue<1>', 'Prompt');
    $tag = preg_match('/<input[^>]*>/', $g->html_input, $m) ? $m[0] : '';
    check("gui_textbox '$f' is confidential", has_class($tag, 'confidential'), $tag);
    check("gui_textbox '$f' keeps type, name, id and value",
        attr($tag, 'type') === 'text' && attr($tag, 'name') === $f && attr($tag, 'id') === $f
        && attr($tag, 'value') === htmlspecialchars('v4lue<1>'), $tag);
    check("gui_textbox '$f' keeps its default classes", has_class($tag, 'input') && has_class($tag, 'w100'), $tag);
}
$g = new gui_textbox('devinfo_secret', 'x');
check("gui_textbox 'devinfo_secret' keeps the copy button", strpos($g->html_input, 'js-copybtn') !== false);
$g = new gui_textbox('vmpwd', '1234');
check("gui_textbox 'vmpwd' gets no copy button", strpos($g->html_input, 'js-copybtn') === false);
foreach (array('failpin', 'featurefailpin') as $f) {
    $g = new gui_textbox($f, '1234');
    check("gui_textbox '$f' gets no copy button", strpos($g->html_input, 'js-copybtn') === false, $g->html_input);
}
$g = new gui_textbox_check('failpin', '', '', '', '', '', true, 0, false);
check("gui_textbox_check keeps its own classes for a PIN field", strpos($g->html_input, "class='input mr-2 confidential'") !== false, $g->html_input);

foreach (array('name', 'description', 'email', 'pager', 'vmcontext', 'options', 'imapuser', 'outboundcid', 'pinless') as $f) {
    $g = new gui_textbox($f, 'abc');
    check("gui_textbox '$f' is not confidential", strpos($g->html_input, 'confidential') === false, $g->html_input);
}

/* (b) */
$sources = array(
    'voicemail/functions.inc.php' => array('vmpwd', 'imappassword'),
    'customcontexts/functions.inc.php' => array('failpin', 'featurefailpin'),
);
foreach ($sources as $file => $names) {
    $src = file_get_contents("$root/$file");
    foreach ($names as $n) {
        check("$file builds '$n' with gui_textbox", strpos($src, "new gui_textbox('$n',") !== false);
    }
}

/* (c) campos de contraseña o PIN => campo normal de la misma página */
$pages = array(
    'queues/page.queues.php'         => array(array('password'), 'name'),
    'daynight/page.daynight.php'     => array(array('password'), 'fc_description'),
    'vmblast/page.vmblast.php'       => array(array('password'), 'description'),
    'recordings/page.recordings.php' => array(array('fcode_pass'), 'rname'),
    'core/page.routing.php'          => array(array('routepass'), 'routename'),
    'manager/page.manager.php'       => array(array('secret'), 'name'),
    'conferences/page.conferences.php' => array(array('userpin', 'adminpin'), 'name'),
    'disa/page.disa.php'             => array(array('pin'), 'displayname'),
    'pinsets/page.pinsets.php'       => array(array('passwords'), 'description'),
    'digium_phones/views/digium_phones_general_settings.php' => array(array('globalpin'), 'service_name'),
    'digium_phones/views/digium_phones_phones.php'           => array(array('pin', 'login_password'), 'devicename'),
    'digium_phones/views/digium_phones_externallines.php'    => array(array('secret'), 'authname'),
    'customerdb/page.customerdb.php'   => array(array('password'), 'username'),
    'inventorydb/page.inventorydb.php' => array(array('phpassword'), 'phusername'),
    'cidlookup/views/main.html.php'    => array(array('opencnam_auth_token'), 'opencnam_account_sid'),
);
foreach ($pages as $file => $pair) {
    list($secrets, $normal) = $pair;
    /* una etiqueta <input> o <textarea> puede llevar bloques <?php ... ?> dentro; las páginas que
     * arman el HTML con echo escapan las comillas (\") */
    $src = str_replace('\\"', '"', file_get_contents("$root/$file"));
    preg_match_all('/<(?:input|textarea)\b(?:<\?.*?\?>|[^>])*>/s', $src, $m);
    $found = array($normal => array());
    foreach ($secrets as $secret) $found[$secret] = array();
    foreach ($m[0] as $tag) {
        $n = attr($tag, 'name');
        if (isset($found[$n])) $found[$n][] = $tag;
    }
    foreach ($secrets as $secret) {
        check("$file has the '$secret' field", count($found[$secret]) > 0);
        foreach ($found[$secret] as $tag) {
            check("$file '$secret' is confidential", has_class($tag, 'confidential'), $tag);
            $textarea = strncmp($tag, '<textarea', 9) === 0;
            /* sin atributo type, el navegador lo trata como type="text" */
            check("$file '$secret' keeps its element type", $textarea || in_array(attr($tag, 'type'), array('text', NULL), true), $tag);
        }
    }
    check("$file has the '$normal' field", count($found[$normal]) > 0);
    foreach ($found[$normal] as $tag) {
        check("$file '$normal' is not confidential", !has_class($tag, 'confidential'), $tag);
    }
}

echo $fails ? "FAIL: $fails check(s) failed\n" : "PASS: password and PIN fields are hidden until focused\n";
exit($fails ? 1 : 0);
