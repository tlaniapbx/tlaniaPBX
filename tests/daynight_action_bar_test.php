<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * The first call-flow toggle has index 0. form_action_bar() treats a falsy $extdisplay as "new item" and draws
 * Reset instead of Delete, so toggle 0 could not be deleted from the web page. The page now passes the value of
 * daynight_actionbar_key(), which must be non-empty for every saved index, "0" included, and empty for a new item.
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
