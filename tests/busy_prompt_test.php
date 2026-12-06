<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * All trunks busy: macro-outisbusy played "all-circuits-busy-now&pls-try-call-later", but no sound
 * package of the ISO ships "pls-try-call-later", so the caller heard the first prompt and then silence.
 * The Asterisk core sounds (Spanish and English) name it "please-try-call-later" (found while testing
 * the training guide, F-005).
 *
 * Usage: php tests/busy_prompt_test.php   (exit 1 on any FAIL)
 */
$fails = 0;
function check($name, $ok, $detail = '') { global $fails; echo ($ok ? 'PASS' : 'FAIL').": $name".($ok || $detail === '' ? '' : " -- $detail")."\n"; if (!$ok) $fails++; }

$root = dirname(__DIR__);
foreach (array('core/functions.inc.php', 'outroutemsg/functions.inc.php') as $rel) {
    $src = (string)@file_get_contents("$root/$rel");
    check("$rel is readable", $src !== '');
    check("$rel never plays the missing pls-try-call-later prompt", strpos($src, 'pls-try-call-later') === false);
    check("$rel plays please-try-call-later after all-circuits-busy-now",
        preg_match('/all-circuits-busy-now&please-try-call-later|please-try-call-later,noanswer/', $src) === 1);
}
$om = (string)@file_get_contents("$root/outroutemsg/functions.inc.php");
check('outroutemsg: the three default messages and three fallbacks use please-try-call-later',
    substr_count($om, 'all-circuits-busy-now&please-try-call-later') === 6);
echo $fails === 0 ? "RESULT: all passed\n" : "RESULT: $fails failed\n";
exit($fails === 0 ? 0 : 1);
