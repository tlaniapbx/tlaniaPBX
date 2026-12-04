<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * One-touch recording (feature code *1) is a dynamic feature written to features_applicationmap_additional.conf.
 * core wrote "apprecord=>*1,caller,Macro,one-touch-record", and Asterisk 21+ has no app_macro, so pressing *1
 * during a call did nothing (found while testing the training guide on alpha.4, PBA-010). The feature must enter
 * the macro-one-touch-record context with Gosub, like the rest of the generated dialplan.
 *
 * Usage: php tests/one_touch_record_test.php   (exit 1 on any FAIL)
 */
$fails = 0;
function check($name, $ok, $detail = '') { global $fails; echo ($ok ? 'PASS' : 'FAIL').": $name".($ok || $detail === '' ? '' : " -- $detail")."\n"; if (!$ok) $fails++; }

$repo = dirname(__DIR__);
define('TLANIAPBX_IS_AUTH', true);
require $repo.'/framework/amp_conf/htdocs/admin/libraries/utility.functions.php';
require $repo.'/framework/amp_conf/htdocs/admin/libraries/extensions.class.php';
require $repo.'/core/functions.inc.php';

check('core_onetouch_applicationmap() exists', function_exists('core_onetouch_applicationmap'));
if (function_exists('core_onetouch_applicationmap')) {
    $ext = new extensions();
    $conf = new core_conf();
    $conf->addApplicationMap('apprecord', core_onetouch_applicationmap('*1'), true);
    $out = $conf->generate_applicationmap_additional('24.0.0');
    check('the *1 feature enters macro-one-touch-record with Gosub', $out === "apprecord=>*1,caller,Gosub(macro-one-touch-record,s,1)\n", 'got: '.trim($out));
    check('the *1 feature does not use Macro', stripos($out, 'Macro,') === false && stripos($out, ',Macro') === false, 'got: '.trim($out));
    check('apprecord is still a dynamic feature', isset($ext->_globals['DYNAMIC_FEATURES']) && $ext->_globals['DYNAMIC_FEATURES'] === 'apprecord');
    check('another feature code is kept as given', core_onetouch_applicationmap('*9') === '*9,caller,Gosub(macro-one-touch-record,s,1)');
}
$src = file_get_contents($repo.'/core/functions.inc.php');
check('core registers apprecord through core_onetouch_applicationmap()', strpos($src, "\$core_conf->addApplicationMap('apprecord', core_onetouch_applicationmap(\$code), true);") !== false);
check('core still generates the macro-one-touch-record context', strpos($src, "\$context = 'macro-one-touch-record';") !== false);
echo $fails === 0 ? "RESULT: all passed\n" : "RESULT: $fails failed\n";
exit($fails === 0 ? 0 : 1);
