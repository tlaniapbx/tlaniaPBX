<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * CID Superfecta (superfecta/views/sources.html), validación beta.1: el interruptor «Probar todos
 * los esquemas CID» de la prueba de depuración no hacía nada y, al pulsarlo, cambiaba «Activar
 * intercepción SPAM». La casilla tenía id «allschemeg» y el nombre «enable_interceptor» (el de la
 * casilla de SPAM), su etiqueta apuntaba a «enable_interceptor», y el guion de la prueba lee
 * «#allscheme», un id que no existía.
 *
 * La prueba lee la plantilla real y comprueba:
 *  - ningún id ni nombre de casilla está repetido en la página;
 *  - la etiqueta de cada interruptor apunta al id de su propia casilla;
 *  - el id que lee el guion de depuración («#allscheme») existe y es una casilla del formulario de
 *    depuración, no del formulario que se guarda;
 *  - «Activar intercepción SPAM» conserva su id, nombre y valor (los que lee superfecta al guardar).
 *
 * Uso: php tests/superfecta_test_all_schemes_switch_test.php   (termina con 1 ante cualquier FAIL)
 */
error_reporting(E_ALL);
$fails = 0;
function check($name, $ok, $detail = '') { global $fails; echo ($ok ? 'PASS' : 'FAIL').": $name".($ok || $detail === '' ? '' : " -- $detail")."\n"; if (!$ok) $fails++; }

$tpl = file_get_contents(dirname(__DIR__).'/superfecta/views/sources.html');
$tpl = preg_replace('/<!--.*?-->/s', '', $tpl);   // lo comentado no llega al navegador como control
function attr($tag, $name) { return preg_match('/\b'.$name.'\s*=\s*([\'"])(.*?)\1/', $tag, $m) ? $m[2] : null; }

preg_match_all('/<input\b[^>]*type=[\'"]checkbox[\'"][^>]*>/i', $tpl, $m);
$boxes = $m[0];
$ids = array(); $names = array();
foreach ($boxes as $b) { $ids[] = attr($b, 'id'); $names[] = attr($b, 'name'); }
$dupIds = array_keys(array_filter(array_count_values(array_filter($ids)), function ($n) { return $n > 1; }));
$dupNames = array_keys(array_filter(array_count_values(array_filter($names)), function ($n) { return $n > 1; }));
check('no checkbox id is repeated', $dupIds === array(), implode(', ', $dupIds));
check('no checkbox name is repeated', $dupNames === array(), implode(', ', $dupNames));

/* cada interruptor: <input class='switch' id=X> seguido de <label for=X> */
preg_match_all('/(<input\b[^>]*class=[\'"]switch[\'"][^>]*>)\s*<label\b([^>]*)>/i', $tpl, $m, PREG_SET_ORDER);
$wrong = array();
foreach ($m as $pair) { if (attr($pair[1], 'id') !== attr('<label '.$pair[2].'>', 'for')) $wrong[] = attr($pair[1], 'id').' -> '.attr('<label '.$pair[2].'>', 'for'); }
check('there are switches to check', count($m) >= 3, (string)count($m));
check('every switch label points to its own checkbox', $wrong === array(), implode('; ', $wrong));

/* el guion de depuración lee un id que existe, dentro del formulario de depuración */
$reads = preg_match('/\$\(\'#([A-Za-z0-9_]+)\'\)\.is\s*\(\s*\':checked\'\s*\)\s*\)\s*\{\s*scheme\s*=\s*\'ALL\'/', $tpl, $r) === 1;
check('the debug script reads a checkbox to test all schemes', $reads);
$readId = $reads ? $r[1] : '';
check('the id the debug script reads exists as a checkbox', $readId !== '' && in_array($readId, $ids, true), $readId);
$debugForm = preg_match('/<form name="superfecta_debug".*?<\/form>/s', $tpl, $f) === 1 ? $f[0] : '';
$mainForm = preg_match('/<form id="mainform".*?<\/form>/s', $tpl, $f) === 1 ? $f[0] : '';
check('that checkbox is in the debug form and not in the saved form',
	$readId !== '' && preg_match('/id=[\'"]'.$readId.'[\'"]/', $debugForm) === 1 && preg_match('/id=[\'"]'.$readId.'[\'"]/', $mainForm) === 0);

/* comportamiento previo: la casilla de SPAM no cambia */
$spam = null;
foreach ($boxes as $b) { if (attr($b, 'id') === 'enable_interceptor') $spam = $b; }
check('"Enable SPAM Interception" keeps its id, name and value',
	$spam !== null && attr($spam, 'name') === 'enable_interceptor' && attr($spam, 'value') === 'Y' && strpos($mainForm, $spam) !== false);

echo $fails === 0 ? "RESULT: all passed\n" : "RESULT: $fails failed\n";
exit($fails === 0 ? 0 : 1);
