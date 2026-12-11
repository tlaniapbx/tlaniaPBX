<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * El primer interruptor de flujo de llamadas tiene el índice 0. form_action_bar() interpreta un $extdisplay falso
 * como «elemento nuevo» y dibuja Restablecer en lugar de Eliminar, por lo que el interruptor 0 no se podía borrar
 * desde la página web. Ahora la página pasa el valor de daynight_actionbar_key(), que debe ser no vacío para todo
 * índice guardado (incluido «0») y vacío para un elemento nuevo.
 *
 * Usage: php tests/daynight_action_bar_test.php   (exit 1 on any FAIL)
 */
$fails = 0;
function check($name, $ok, $detail = '') { global $fails; echo ($ok ? 'PASS' : 'FAIL').": $name".($ok || $detail === '' ? '' : " -- $detail")."\n"; if (!$ok) $fails++; }

$src = file_get_contents(dirname(__DIR__).'/daynight/functions.inc.php');
check('daynight/functions.inc.php defines daynight_actionbar_key()', preg_match('/function daynight_actionbar_key\s*\([^)]*\)\s*\{.*?\n\}/s', $src, $m) === 1);
if (isset($m[0])) { eval($m[0]); }
if (function_exists('daynight_actionbar_key')) {
    check('index "0" counts as a saved item', daynight_actionbar_key('0') != false);
    check('index 0 (int) counts as a saved item', daynight_actionbar_key(0) != false);
    check('index "3" counts as a saved item', daynight_actionbar_key('3') != false);
    check('empty string is a new item', !daynight_actionbar_key(''));
    check('null is a new item', !daynight_actionbar_key(null));
}
$page = file_get_contents(dirname(__DIR__).'/daynight/page.daynight.php');
check('the page passes daynight_actionbar_key() to form_action_bar()', strpos($page, 'form_action_bar(daynight_actionbar_key($extdisplay))') !== false);
echo $fails === 0 ? "RESULT: all passed\n" : "RESULT: $fails failed\n";
exit($fails === 0 ? 0 : 1);
