<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * T3-46: el aviso «La extensión *500 ya está siendo utilizada por: …» mostraba el botón «OK» en
 * inglés. Lo escribe framework_display_extension_usage_alert() (usage_registry.functions.php) como
 * un <script>Swal.fire(...)</script> que se ejecuta al cargar la página, antes de pbxlib.js (pie de
 * página), donde el mixin de SweetAlert2 traduce los botones por omisión: el mixin no lo alcanza.
 *
 * Esta prueba comprueba:
 *  (a) el aviso fija su propio botón de confirmación con la traducción de «OK» del dominio amp;
 *  (b) con node: el <script> generado es JavaScript válido y llama a Swal.fire con el icono, el
 *      texto, el temporizador de 5 s y el botón «Aceptar» (SKIP si no hay node);
 *  (c) se conserva lo anterior: con $alert=false no se imprime nada y los enlaces devueltos
 *      (combinados o separados) no cambian.
 *
 * Uso: php tests/usage_alert_ok_button_test.php   (termina con código 1 si hay algún FAIL)
 */
error_reporting(E_ALL);
$fails = 0;
function check($name, $ok, $detail = '')
{
    global $fails;
    echo ($ok ? 'PASS' : 'FAIL').": $name".($ok || $detail === '' ? '' : " -- $detail")."\n";
    if (!$ok) $fails++;
}

// Traducciones es_ES del dominio amp que usa la función (las de amp.po).
function _dgettext($domain, $s)
{
    $es = array(
        'OK' => 'Aceptar',
        'Extension %s already in use by: %s' => 'La extensión %s ya está siendo utilizada por: %s',
        'Edit %s' => 'Editar %s',
    );
    return ($domain === 'amp' && isset($es[$s])) ? $es[$s] : $s;
}

$root = dirname(__DIR__);
require_once $root.'/framework/amp_conf/htdocs/admin/libraries/usage_registry.functions.php';

$usage = array('paging' => array('*500' => array(
    'description' => 'Grupo de voceo: Bodega',
    'edit_url' => 'config.php?display=paging&extdisplay=*500',
    'status' => 'INUSE',
)));
$expectedText = 'La extensión *500 ya está siendo utilizada por: Grupo de voceo: Bodega';

ob_start();
$urls = framework_display_extension_usage_alert($usage);
$out = ob_get_clean();

/* (a) */
check('the alert is a Swal.fire script', preg_match('#^<script>(.*Swal\.fire\(.*)</script>$#s', $out, $m) === 1, $out);
check('the alert sets its confirm button text (the pbxlib.js mixin does not reach it)',
    strpos($out, 'confirmButtonText') !== false, $out);

/* (b) */
$node = trim((string)shell_exec('command -v node 2>/dev/null'));
if ($node === '') {
    echo "SKIP: generated JavaScript behaviour (node not installed)\n";
} elseif (!empty($m[1])) {
    $tmp = tempnam(sys_get_temp_dir(), 'usage_alert');
    file_put_contents($tmp, "var calls=[]; var Swal={fire:function(o){calls.push(o);}};\n".$m[1]
        ."\nconsole.log(JSON.stringify(calls));\n");
    $res = json_decode((string)shell_exec(escapeshellarg($node).' '.escapeshellarg($tmp).' 2>&1'), true);
    unlink($tmp);
    $opt = (is_array($res) && count($res) === 1) ? $res[0] : array();
    check('the script runs and calls Swal.fire once', count($opt) > 0, var_export($res, true));
    check('confirm button is «Aceptar»', ($opt['confirmButtonText'] ?? null) === 'Aceptar', var_export($opt, true));
    check('text is the translated conflict message', ($opt['text'] ?? null) === $expectedText, var_export($opt['text'] ?? null, true));
    check('icon and timer are unchanged', ($opt['icon'] ?? null) === 'warning' && ($opt['timer'] ?? null) === 5000);
}

/* (d) una descripción con comillas o </script> no rompe ni cierra el script */
$evil = array('paging' => array('*501' => array('description' => "Bodega' \"</script><b>x", 'edit_url' => 'x', 'status' => 'INUSE')));
ob_start();
framework_display_extension_usage_alert($evil);
$eout = ob_get_clean();
check('a description with quotes or </script> stays inside the script',
    substr_count(strtolower($eout), '</script') === 1 && strpos($eout, '<b>') === false, $eout);
if ($node !== '' && preg_match('#^<script>(.*)</script>$#s', $eout, $em) === 1) {
    $tmp = tempnam(sys_get_temp_dir(), 'usage_alert');
    file_put_contents($tmp, "var calls=[]; var Swal={fire:function(o){calls.push(o);}};\n".$em[1]
        ."\nconsole.log(JSON.stringify(calls));\n");
    $res = json_decode((string)shell_exec(escapeshellarg($node).' '.escapeshellarg($tmp).' 2>&1'), true);
    unlink($tmp);
    // el mensaje ya trae la descripción pasada por htmlspecialchars (comportamiento previo): llega igual a Swal
    check('the escaped description reaches Swal unchanged, as data',
        is_array($res) && ($res[0]['text'] ?? null) === 'La extensión *501 ya está siendo utilizada por: Bodega&#039; &quot;&lt;/script&gt;&lt;b&gt;x', var_export($res, true));
}

/* (c) */
check('combined links are unchanged',
    $urls === array("<a href='config.php?display=paging&extdisplay=*500'>Editar Grupo de voceo: Bodega</a>"), var_export($urls, true));
ob_start();
$split = framework_display_extension_usage_alert($usage, true, false);
$quiet = ob_get_clean();
check('no output when $alert is false', $quiet === '', $quiet);
check('split links are unchanged', $split === array(array(
    'label' => 'Editar Grupo de voceo: Bodega', 'url' => 'config.php?display=paging&extdisplay=*500')), var_export($split, true));

echo $fails === 0 ? "RESULT: all passed\n" : "RESULT: $fails failed\n";
exit($fails === 0 ? 0 : 1);
