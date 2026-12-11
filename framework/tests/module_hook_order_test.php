<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Orden de las secciones que otros módulos agregan a un formulario (hooks):
 * $active_modules sale de readdir() sobre admin/modules (module_getinfo()), cuyo
 * orden cambia de una instalación a otra. moduleHook debe dibujar los hooks en un
 * orden estable (por nombre del módulo) sin agregar ni quitar ninguno.
 * Uso: php framework/tests/module_hook_order_test.php
 */
$repo = dirname(__DIR__, 2);
$failures = 0;
function check($n, $ok) { global $failures; echo ($ok ? 'PASS' : 'FAIL').": $n\n"; if (!$ok) $failures++; }

class modgettext {
	static function push_textdomain($d) {}
	static function pop_textdomain() {}
}
$GLOBALS['hook_calls'] = array();
foreach (array('fax', 'languages', 'cidlookup', 'superfecta', 'callrecording', 'pinsets', 'customcontexts') as $m) {
	eval('function ' . $m . '_hook_core($menuid, $itemid) { return "[' . $m . ':$menuid:$itemid]"; }'
		. 'function ' . $m . '_hookProcess_core($itemid, $request) { $GLOBALS["hook_calls"][] = "' . $m . '"; }');
}
require "$repo/framework/amp_conf/htdocs/admin/libraries/moduleHook.class.php";

function render_with($order) {
	global $active_modules;
	$active_modules = array();
	foreach ($order as $m) {
		$active_modules[$m] = array('rawname' => $m);
	}
	$GLOBALS['hook_calls'] = array();
	$hook = new moduleHook;
	$hook->install_hooks('did', 'core', '42');
	$hook->process_hooks('42', 'core', 'did', array());
	return array($hook->hookHtml, $hook->arrHooks, $GLOBALS['hook_calls']);
}

// dos listados del directorio de módulos en orden distinto (como readdir en dos equipos)
$a = render_with(array('core', 'fax', 'languages', 'framework', 'cidlookup', 'superfecta', 'callrecording', 'pinsets', 'customcontexts'));
$b = render_with(array('superfecta', 'customcontexts', 'callrecording', 'core', 'pinsets', 'cidlookup', 'framework', 'languages', 'fax'));

check('hook HTML is identical for both directory orders', $a[0] === $b[0]);
check('hook process order is identical for both directory orders', $a[2] === $b[2]);
check('hooks are drawn sorted by module name',
	$a[0] === '[callrecording:42:did][cidlookup:42:did][customcontexts:42:did][fax:42:did][languages:42:did][pinsets:42:did][superfecta:42:did]');

$expected = array('callrecording', 'cidlookup', 'customcontexts', 'fax', 'languages', 'pinsets', 'superfecta');
$set = $b[1];
sort($set);
check('the set of hooking modules is unchanged', $set === $expected);
check('every hooking module is processed exactly once', count($b[2]) === 7 && array_unique($b[2]) === $b[2]);
check('modules without a hook are not registered', !in_array('core', $a[1], true) && !in_array('framework', $a[1], true));

echo $failures ? "$failures FAILED\n" : "ALL PASS\n";
exit($failures ? 1 : 0);
