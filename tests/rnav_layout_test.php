<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * PBA-003 / PBZ-001: el panel derecho (nav.rnav, 275px, position:fixed) tapaba la parte derecha del formulario
 * porque #page_body ocupaba todo el ancho. Mientras el panel está abierto, el cuerpo de la página reserva su ancho
 * (clase rnav-open en <body>, que ponen initial_rnav() y toggle_rnav()); al plegarlo, el formulario recupera el ancho.
 * La prueba también fija el comportamiento previo del botón de plegado (posición del panel y estado en localStorage).
 *
 * Usage: php tests/rnav_layout_test.php   (exit 1 on any FAIL)
 */
$fails = 0;
function check($name, $ok, $detail = '') { global $fails; echo ($ok ? 'PASS' : 'FAIL').": $name".($ok || $detail === '' ? '' : " -- $detail")."\n"; if (!$ok) $fails++; }

$admin = dirname(__DIR__).'/framework/amp_conf/htdocs/admin';
$css = file_get_contents("$admin/assets/css/mainstyle.css");
$js  = file_get_contents("$admin/assets/js/pbxlib.js");

// 1. CSS: el contenido reserva el ancho del panel mientras está abierto, y solo entonces.
$rule = preg_match('/body\.rnav-open\s+#page_body\s*\{([^}]*)\}/', $css, $m) === 1;
check('mainstyle.css has a body.rnav-open #page_body rule', $rule);
check('the rule reserves at least the 275px panel width plus its toggle button',
    $rule && preg_match('/padding-right\s*:\s*calc\(\s*275px\s*\+\s*[0-9.]+(px|rem)\s*\)/', $m[1]) === 1,
    $rule ? trim($m[1]) : '');
check('the panel keeps its fixed 275px width', preg_match('/\.rnav\s*\{[^}]*width:\s*275px;[^}]*position:\s*fixed;/s', $css) === 1);
check('#page_body has no right padding reserved without the class',
    preg_match('/(^|\})\s*#page_body\s*\{([^}]*)\}/', $css, $pb) === 1 && strpos($pb[2], 'padding-right') === false);

// 2. JS: la clase sigue el estado del panel.
$toggle = preg_match('/function toggle_rnav\(\)\s*\{(.*?)\n\}/s', $js, $t) === 1 ? $t[1] : '';
check('toggle_rnav() exists', $toggle !== '');
// la rama «abierto» se elige con la clase rnav-open de <body> (estado real del panel; tanda4_rnav_first_click_test.php)
$closed = preg_match("/if\(\\\$\('body'\)\.hasClass\('rnav-open'\)\)\s*\{(.*?)\}\s*else\s*\{(.*)/s", $toggle, $branches) === 1;
check('toggle_rnav() has open and closed branches', $closed);
if ($closed) {
    check('closing removes the reserved space', strpos($branches[1], "removeClass('rnav-open')") !== false);
    check('opening reserves the space', strpos($branches[2], "addClass('rnav-open')") !== false);
    // comportamiento previo del botón de plegado
    check('closing still slides the panel out and stores the state',
        strpos($branches[1], "$('.rnav').css('right','-275px');") !== false && strpos($branches[1], "localStorage.setItem('rnav','closed');") !== false);
    check('opening still slides the panel in and stores the state',
        strpos($branches[2], "$('.rnav').css('right','0');") !== false && strpos($branches[2], "localStorage.setItem('rnav','open');") !== false);
}
$initial = preg_match('/async function initial_rnav\(\)\s*\{(.*?)\n\}/s', $js, $i) === 1 ? $i[1] : '';
check('initial_rnav() exists', $initial !== '');
check('initial_rnav() reserves the space only when a panel exists and is open',
    preg_match("/toggleClass\('rnav-open',\s*\\$\('\.rnav'\)\.length\s*>\s*0\s*&&\s*(?:localStorage\.getItem\('rnav'\)|rnavState)\s*==\s*'open'\)/", $initial) === 1);
check('the popover branch (panel hidden) never reserves the space',
    preg_match("/if\(ispopover==true\)\s*\{(.*?)return;/s", $initial, $pop) === 1 && strpos($pop[1], "removeClass('rnav-open')") !== false);

echo $fails === 0 ? "RESULT: all passed\n" : "RESULT: $fails failed\n";
exit($fails === 0 ? 0 : 1);
