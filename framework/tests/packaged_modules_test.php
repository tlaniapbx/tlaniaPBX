<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * los módulos que install_amp añade a los 60 de $base_modules.
 *
 *  - install_added_module_batches() nombra módulos que existen en el paquete
 *    (un directorio con un module.xml), nunca motif ni digium_phones (no hay nada
 *    que los maneje en Asterisk 24: chan_motif/res_xmpp ya no existen y
 *    res_digium_phone es un binario cerrado que el RPM no incluye).
 *  - install_pending_added_modules($done) entrega todo lote más nuevo que
 *    el registrado en admin.pkg_modules_batch: todos en una instalación nueva o en la
 *    primera actualización, ninguno una vez registrado (un módulo eliminado sigue eliminado).
 *  - Cada uno de esos módulos con página, y motif/digium_phones, declara un
 *    <embedcategory>: el puente de login de Tlania (pbx tlania_tlaniapbx_auth.php)
 *    concede solo páginas de módulos que tienen uno, el resto responde "not found".
 *  - fax: retrieve_conf leía $default_address[0] de una fila fax_details
 *    inexistente e install.php indexaba $detection_type con una respuesta vacía.
 *
 * Uso: php framework/tests/packaged_modules_test.php  (termina con código 1 si falla)
 */
error_reporting(E_ALL);
$root = dirname(__DIR__, 2);
require_once $root.'/framework/libtlaniapbx.install.php';
$fails = 0;
function check($name, $ok, $detail = '') {
    global $fails;
    echo ($ok ? 'PASS' : 'FAIL').": $name".($ok || $detail === '' ? '' : " -- $detail")."\n";
    if (!$ok) $fails++;
}

// 1. los lotes
check('install_added_module_batches() exists', function_exists('install_added_module_batches'));
$batches = function_exists('install_added_module_batches') ? install_added_module_batches() : array();
$added = array();
foreach ($batches as $n => $list) {
    check("batch $n is a positive integer", is_int($n) && $n > 0);
    $added = array_merge($added, $list);
}
$expected = array('accountcodepreserve', 'asternicivr', 'customerdb', 'dahdiconfig', 'dictate', 'directory',
    'dundicheck', 'fax', 'fw_langpacks', 'inventorydb', 'pbdirectory', 'phpagiconf', 'queuemetrics',
    'restart', 'superfecta');
$sorted = $added; sort($sorted);
// phpinfo salió del lote y del paquete: su página era GPL-2.0-only y ya no tenía entrada de menú (UL-058, D3)
check('batch 1 holds the 15 modules added to the default install (phpinfo removed)', $sorted === $expected, implode(' ', $sorted));
check('phpinfo is no longer shipped', !is_dir("$root/phpinfo"));
check('no module listed twice', count($added) === count(array_unique($added)));
foreach ($added as $m) {
    check("$m ships a module.xml", is_file("$root/$m/module.xml"));
}
foreach (array('motif', 'digium_phones') as $m) {
    check("$m is not installed by default", !in_array($m, $added, true));
}

// cada directorio de module.xml se instala por defecto o se nombra como opcional
// (ttsprompts, «Mensajes de voz sintetizada», viajará en un paquete opcional propio, como tts)
$src = file_get_contents($root.'/framework/install_amp');
preg_match('/\$base_modules = array\(([^)]*)\);/', $src, $mm);
$base = isset($mm[1]) ? array_map(function ($s) { return trim($s, " '\n"); }, explode(',', $mm[1])) : array();
check('install_amp base list found', count($base) > 50);
foreach (glob($root.'/*/module.xml') as $f) {
    $m = basename(dirname($f));
    check("$m is installed by default or one of the optional ones",
        in_array($m, $base, true) || in_array($m, $added, true) || in_array($m, array('motif', 'digium_phones', 'tts', 'ttsprompts'), true));
}

// 1b. módulos GPL-2.0-only en paquetes opcionales (UL-058, decisión D3 «Mixto»): tlaniapbx no los
// incluye; install_amp instala tts una vez cuando el paquete opcional tlaniapbx-module-tts dejó su
// directorio en el árbol de fuentes, y digium_phones sigue siendo instalable solo a mano
foreach (array('tts', 'digium_phones') as $m) {
    check("$m is not in the install_amp base list", !in_array($m, $base, true));
}
check('install_optional_packaged_modules() exists', function_exists('install_optional_packaged_modules'));
check('install_pending_optional_modules() exists', function_exists('install_pending_optional_modules'));
if (function_exists('install_optional_packaged_modules') && function_exists('install_pending_optional_modules')) {
    // ttsprompts (GPL-3.0-or-later) viaja en tlaniapbx-module-ttsprompts por decisión de producto: es opcional y trae
    // a Piper y las voces solo como recomendaciones (Recommends)
    check('the optional modules installed by install_amp are tts and ttsprompts',
        install_optional_packaged_modules() === array('tts', 'ttsprompts'), implode(' ', install_optional_packaged_modules()));
    $tmp = sys_get_temp_dir().'/pkgopt'.getmypid();
    @mkdir($tmp);
    $cases = array(
        'package absent, never recorded' => array(false, false, array(), ''),
        'package absent, recorded before (package removed)' => array(false, 'tts', array(), ''),
        'package present, never recorded' => array(true, false, array('tts'), 'tts'),
        'package present, empty value' => array(true, '', array('tts'), 'tts'),
        'package present, already recorded (an admin removal stays)' => array(true, 'tts', array(), 'tts'),
    );
    foreach ($cases as $what => $c) {
        if ($c[0]) { @mkdir("$tmp/tts"); } else { @rmdir("$tmp/tts"); }
        list($mods, $record) = install_pending_optional_modules($tmp, $c[1]);
        check("$what: modules", $mods === $c[2], implode(' ', $mods));
        check("$what: value to record is '{$c[3]}'", $record === $c[3], var_export($record, true));
    }
    @rmdir("$tmp/tts");
    // ttsprompts junto a tts: cada uno se registra y se instala por separado
    $cases = array(
        'only ttsprompts present, never recorded' => array(array('ttsprompts'), false, array('ttsprompts'), 'ttsprompts'),
        'both present, tts recorded' => array(array('tts', 'ttsprompts'), 'tts', array('ttsprompts'), 'tts,ttsprompts'),
        'both present, both recorded' => array(array('tts', 'ttsprompts'), 'tts,ttsprompts', array(), 'tts,ttsprompts'),
        'ttsprompts removed, both recorded before' => array(array('tts'), 'tts,ttsprompts', array(), 'tts'),
    );
    foreach ($cases as $what => $c) {
        foreach (array('tts', 'ttsprompts') as $d) {
            if (in_array($d, $c[0], true)) { @mkdir("$tmp/$d"); } else { @rmdir("$tmp/$d"); }
        }
        list($mods, $record) = install_pending_optional_modules($tmp, $c[1]);
        check("$what: modules", $mods === $c[2], implode(' ', $mods));
        check("$what: value to record is '{$c[3]}'", $record === $c[3], var_export($record, true));
    }
    @rmdir("$tmp/tts");
    @rmdir("$tmp/ttsprompts");
    check("'tts,ttsprompts' fits admin.value varchar(80)", strlen('tts,ttsprompts') <= 80);
    @rmdir($tmp);
}
check('install_amp merges the pending optional modules', strpos($src, 'install_pending_optional_modules(') !== false);
check('install_amp records admin.pkg_optional_mods', strpos($src, "'pkg_optional_mods'") !== false);
check('pkg_optional_mods fits admin.variable varchar(20)', strlen('pkg_optional_mods') <= 20);

// 2. qué lotes se ejecutan
check('install_pending_added_modules() exists', function_exists('install_pending_added_modules'));
if (function_exists('install_pending_added_modules')) {
    $last = max(array_keys($batches));
    foreach (array('new install / never recorded' => array(false, $added, $last),
                   'empty value' => array('', $added, $last),
                   'batch 0' => array('0', $added, $last),
                   'current batch recorded' => array((string)$last, array(), $last),
                   'newer batch recorded (downgrade)' => array((string)($last + 1), array(), $last + 1)) as $what => $c) {
        list($mods, $batch) = install_pending_added_modules($c[0]);
        check("$what: modules", $mods === $c[1], implode(' ', $mods));
        check("$what: batch to record is {$c[2]}", $batch === $c[2], var_export($batch, true));
    }
}

// install_amp los usa y registra el lote
check('install_amp merges the pending modules', strpos($src, 'install_pending_added_modules(') !== false);
check('install_amp records admin.pkg_modules_batch', strpos($src, "'pkg_modules_batch'") !== false);
check('pkg_modules_batch fits admin.variable varchar(20)', strlen('pkg_modules_batch') <= 20);

// 3. embedcategory
foreach (array_merge($added, array('motif', 'digium_phones')) as $m) {
    $x = @simplexml_load_file("$root/$m/module.xml");
    if (!$x || !isset($x->menuitems) || !count($x->menuitems->children())) continue;
    check("$m (has a page) declares an embedcategory", trim((string)$x->embedcategory) !== '');
}

// 3b. los módulos de $base_modules con página también declaran un <embedcategory>
// (hotelwakeup, bulkdids, bulkextensions y phonebook quedaban habilitados pero el puente respondía
// "No encontrado"). Siguen fuera del menú embebido, como en el origen, backup, dashboard, cdr y
// asterisk-cli (el marco de Tlania tiene páginas propias para respaldo, tablero, CDR y Asterisk CLI)
// y manager; este cambio no los toca.
$not_embedded = array('backup', 'dashboard', 'cdr', 'asterisk-cli', 'manager');
foreach (array_unique($base) as $m) {
    $x = @simplexml_load_file("$root/$m/module.xml");
    if (!$x || !isset($x->menuitems) || !count($x->menuitems->children())) continue;
    $has = trim((string)$x->embedcategory) !== '';
    if (in_array($m, $not_embedded, true)) {
        check("$m (base) stays out of the embedded menu, as upstream", !$has);
    } else {
        check("$m (base, has a page) declares an embedcategory", $has);
    }
}

// 4. fax
$fx = file_get_contents($root.'/fax/functions.inc.php');
check('fax: the simu_fax e-mail comes from fax_default_rx_email()', strpos($fx, "new ext_setvar('FAX_RX_EMAIL', fax_default_rx_email())") !== false);
if (preg_match('/function fax_default_rx_email\(\).*?\n}\n/s', $fx, $fm)) {
    $code = 'namespace t'.mt_rand().'; $GLOBALS["rows"] = null; function sql($q, $t) { return $GLOBALS["rows"]; } '.$fm[0]
        .' $r = array(); foreach (array(null, array("a@b.c"), array()) as $row) { $GLOBALS["rows"] = $row; $r[] = fax_default_rx_email(); } return $r;';
    set_error_handler(function ($no, $str) { throw new ErrorException($str); });
    try { $got = eval($code); $err = ''; } catch (Throwable $e) { $got = null; $err = $e->getMessage(); }
    restore_error_handler();
    check('fax_default_rx_email(): missing row, value, empty row', $got === array('', 'a@b.c', ''), $err ?: var_export($got, true));
} else {
    check('fax_default_rx_email() defined', false);
}
$fi = file_get_contents($root.'/fax/install.php');
check('fax install: answer without a detection type does not index $detection_type',
    strpos($fi, '$detection = $detection_type[$row[\'answer\']];') === false);

echo $fails ? "$fails FAILED\n" : "ALL PASS\n";
exit($fails ? 1 : 0);
