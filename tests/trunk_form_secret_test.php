<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * El formulario de troncales mostraba en claro la contraseña del troncal PJSIP: el campo
 * pjsip_secret era type="text". Todo <input> cuyo nombre sea una contraseña (secret/password)
 * debe ser type="password" y seguir enviando el valor guardado (value escapado) al editar.
 *
 * Usage: php tests/trunk_form_secret_test.php   (exit 1 on any FAIL)
 */
$fail = 0;
function check($ok, $msg) { global $fail; echo ($ok ? 'PASS' : 'FAIL').": $msg\n"; if (!$ok) $fail = 1; }

$src = file_get_contents(dirname(__DIR__).'/core/page.trunks.php');
preg_match_all('/<input\b(?:<\?php.*?\?>|[^>])*?\bname="([^"]*(?:secret|password)[^"]*)"(?:<\?php.*?\?>|[^>])*>/i', $src, $m, PREG_SET_ORDER);
check(count($m) > 0, 'core/page.trunks.php has secret/password inputs');
foreach ($m as $input) {
    check(preg_match('/\btype="password"/', $input[0]) === 1, "input {$input[1]} is type=\"password\"");
}

$pjsip = '';
foreach ($m as $input) if ($input[1] === 'pjsip_secret') $pjsip = $input[0];
check($pjsip !== '', 'pjsip_secret input exists');
check(strpos($pjsip, 'value="<?php echo htmlspecialchars($pjsip_secret) ?>"') !== false,
      'pjsip_secret keeps the saved value (escaped) so it round-trips on edit');

exit($fail);
