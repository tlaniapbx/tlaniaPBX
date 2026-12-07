<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * PBA-051: en Colas, «Entrar si la cola está vacía» (joinempty) y «Salir si la cola está vacía»
 * (leavewhenempty) ofrecían «Yes in all queues» (valor `all`), que Asterisk no conoce para esos campos:
 * la lista se armaba sobre el $items de «Pausa Automática» sin vaciarlo. PBA-052: las opciones de
 * «Pausa Automática» salían en inglés.
 * La prueba ejecuta el código PHP que arma cada lista (sin servidor) y revisa las traducciones.
 *
 * Uso: php tests/queues_empty_options_test.php   (termina con código 1 si hay algún FAIL)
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
$src = file_get_contents($root.'/queues/page.queues.php');

/* Las opciones que imprime cada <select name=...>: se ejecuta el PHP del bloque con __() y la versión
 * de Asterisk simuladas, en el mismo orden que la página (pausa automática, entrar, salir). */
function block($src, $name)
{
    $a = strpos($src, '<select name="'.$name.'"');
    if ($a === false) return null;
    $b = strpos($src, '<?php', strpos($src, "\n", $a));
    $c = strpos($src, '?>', $b);
    return substr($src, $b + 5, $c - $b - 5);
}
function __($s) { return $s; }
$ast_ge_16 = $ast_ge_162 = $ast_ge_14 = $ast_ge_12 = $ast_ge_18 = true;
$amp_conf = array('ASTVERSION' => '24.0.0');
$tabindex = 0;
$values = array();
foreach (array('autopause', 'joinempty', 'leavewhenempty') as $name) {
    $code = block($src, $name);
    check("the page has the $name list", $code !== null);
    if ($code === null) continue;
    ob_start();
    eval($code);
    $html = ob_get_clean();
    preg_match_all('/value=["\']?([^"\' >]+)/', $html, $m);
    $values[$name] = $m[1];
}
check('Pausa Automática still offers yes, all and no', isset($values['autopause']) && $values['autopause'] === array('yes', 'all', 'no'),
    json_encode(isset($values['autopause']) ? $values['autopause'] : null));
foreach (array('joinempty', 'leavewhenempty') as $name) {
    $v = isset($values[$name]) ? $values[$name] : array();
    check("$name does not offer «all» (Yes in all queues)", !in_array('all', $v, true), json_encode($v));
    check("$name offers yes, strict and no", in_array('yes', $v, true) && in_array('strict', $v, true) && in_array('no', $v, true), json_encode($v));
}

/* Traducciones de «Pausa Automática» en el catálogo del módulo. */
$po = file_get_contents($root.'/queues/i18n/es_ES/LC_MESSAGES/queues.po');
foreach (array('Yes in this queue only', 'Yes in all queues') as $id) {
    $ok = preg_match('/^msgid "'.preg_quote($id, '/').'"\nmsgstr "([^"]+)"/m', $po, $m);
    check('«'.$id.'» has a Spanish translation', $ok === 1 && $m[1] !== $id, $ok ? $m[1] : 'missing');
}
exec('msgfmt -c -o /dev/null '.escapeshellarg($root.'/queues/i18n/es_ES/LC_MESSAGES/queues.po').' 2>&1', $out, $rc);
check('the queues catalog compiles with msgfmt -c', $rc === 0, implode(' ', $out));

echo "tests: fails=$fails\n";
exit($fails ? 1 : 0);
