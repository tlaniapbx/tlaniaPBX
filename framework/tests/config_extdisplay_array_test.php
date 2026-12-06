<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * admin/config.php pasa extdisplay por urldecode(); con `extdisplay[]=3` en la petición llegaba un
 * arreglo, urldecode() lanzaba TypeError y la página respondía 500 (validación manual beta.1,
 * lote 7). Un extdisplay que no es texto se trata como ausente (false); el texto sigue decodificado
 * y escapado como antes.
 * Uso: php framework/tests/config_extdisplay_array_test.php   (exit 1 ante cualquier FAIL)
 */
$failures = 0;
function check($name, $ok, $detail = '') {
	global $failures;
	echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
	if (!$ok) $failures++;
}

$src = file_get_contents(dirname(__DIR__).'/amp_conf/htdocs/admin/config.php');
if (preg_match("/case 'extdisplay':\s*(.*?)\s*break;/s", $src, $m) !== 1) {
	check("config.php handles case 'extdisplay'", false);
	exit(1);
}
$block = $m[1];

function run_extdisplay($block, $value) {
	$_REQUEST = array();
	$extdisplay = $value;
	try {
		eval($block);
	} catch (Throwable $e) {
		return 'ERROR '.get_class($e);
	}
	return array($extdisplay, $_REQUEST['extdisplay']);
}

$r = run_extdisplay($block, array('3'));
check('an array extdisplay does not throw', !is_string($r), is_string($r) ? $r : '');
check('an array extdisplay is treated as absent (false)', $r === array(false, false), json_encode($r));

$r = run_extdisplay($block, 'GRP-1%2F2<b>');
check('a string extdisplay is still urldecoded and escaped', $r === array('GRP-1/2&lt;b&gt;', 'GRP-1/2&lt;b&gt;'), json_encode($r));

$r = run_extdisplay($block, false);
check('an unset extdisplay stays false', $r === array(false, false), json_encode($r));

$r = run_extdisplay($block, '101');
check('a numeric extdisplay is kept', $r === array('101', '101'), json_encode($r));

echo $failures ? "RESULT: $failures failed\n" : "RESULT: all passed\n";
exit($failures ? 1 : 0);
