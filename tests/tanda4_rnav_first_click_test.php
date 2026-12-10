<?php
/*
 * Tlania PBX
 * Open Source IP Telephony and Unified Communications
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Lista de la derecha (rnav) en pantalla angosta: initial_rnav() la deja plegada sin cambiar la
 * preferencia guardada (localStorage «rnav» = «open»), y toggle_rnav() decidía con esa preferencia:
 * el primer clic «plegaba» un panel ya plegado y no se veía nada.
 *  - toggle_rnav() decide con el estado real del DOM (clase rnav-open de <body>).
 *  - Con node: en pantalla angosta el primer clic abre el panel; en pantalla ancha, abierto, lo
 *    pliega y guarda «closed», y el siguiente lo vuelve a abrir y guarda «open» (como antes).
 *    SKIP sin node.
 *
 * Uso: php tests/tanda4_rnav_first_click_test.php   (exit 1 ante cualquier FAIL)
 */
error_reporting(-1);
$repo = dirname(__DIR__);
$failures = 0;
function check($name, $ok, $detail = '') {
	global $failures;
	echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
	if (!$ok) {
		$failures++;
	}
}

$js = file_get_contents($repo.'/framework/amp_conf/htdocs/admin/assets/js/pbxlib.js');
$fn = preg_match('/function toggle_rnav\(\)\s*\{.*?\n\}/s', $js, $m) === 1 ? $m[0] : '';
check('toggle_rnav() exists', $fn !== '');
check('toggle_rnav() decides from the DOM state, not from the stored preference',
	preg_match("/^function toggle_rnav\(\)\s*\{(?:\s*\/\/[^\n]*)*\s*if\s*\(\s*\\$\('body'\)\.hasClass\('rnav-open'\)\s*\)/", $fn) === 1, $fn);

$node = trim((string)shell_exec('command -v node 2>/dev/null'));
if ($node === '' || $fn === '') {
	echo "SKIP: toggle_rnav() behaviour in JavaScript (node not installed)\n";
} else {
	$stub = <<<'JS'
var store = {}, bodyClasses = {}, css = {};
var localStorage = { getItem: function (k) { return k in store ? store[k] : null; }, setItem: function (k, v) { store[k] = String(v); } };
function $(sel) {
  return {
    hasClass: function (c) { return sel === 'body' && !!bodyClasses[c]; },
    addClass: function (c) { if (sel === 'body') bodyClasses[c] = true; return this; },
    removeClass: function (c) { if (sel === 'body') delete bodyClasses[c]; return this; },
    css: function (p, v) { css[sel + ' ' + p] = v; return this; },
    html: function () { return this; }
  };
}
function state() { return { open: !!bodyClasses['rnav-open'], right: css['.rnav right'], stored: store.rnav }; }
var out = [];
// pantalla angosta: preferencia «open», panel plegado por initial_rnav()
store.rnav = 'open'; css['.rnav right'] = '-275px';
toggle_rnav(); out.push(state());
// pantalla ancha: panel abierto
store.rnav = 'open'; bodyClasses = { 'rnav-open': true }; css['.rnav right'] = '0';
toggle_rnav(); out.push(state());
toggle_rnav(); out.push(state());
console.log(JSON.stringify(out));
JS;
	$tmpbase = tempnam(sys_get_temp_dir(), 'tanda4_rnav_');
	$tmp = $tmpbase.'.js';
	file_put_contents($tmp, $fn."\n".$stub);
	$res = json_decode((string)shell_exec(escapeshellarg($node).' '.escapeshellarg($tmp).' 2>&1'), true);
	unlink($tmp);
	unlink($tmpbase);
	check('JS: on a narrow screen the first click opens the folded panel',
		isset($res[0]) && $res[0] === array('open' => true, 'right' => '0', 'stored' => 'open'), var_export($res, true));
	check('JS: on a wide screen clicks still close and reopen the panel and store the state (previous behaviour)',
		isset($res[1], $res[2]) && $res[1] === array('open' => false, 'right' => '-275px', 'stored' => 'closed')
		&& $res[2] === array('open' => true, 'right' => '0', 'stored' => 'open'), var_export($res, true));
}

echo "\n".($failures ? "$failures failure(s)" : 'all checks passed')."\n";
exit($failures ? 1 : 0);
