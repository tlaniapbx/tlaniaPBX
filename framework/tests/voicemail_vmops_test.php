<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Prueba determinista de las opciones de buzón de voz mostradas en la
 * página de extensión: attach/saycid/envelope/delete toman por defecto 'no' cuando las
 * opciones del buzón no las incluyen (voicemail/functions.inc.php), en lugar de
 * variables $vmops_* sin definir.
 *
 * Uso: php -d error_reporting=-1 framework/tests/voicemail_vmops_test.php
 * Imprime una línea PASS/FAIL por cada aserción; termina con código 1 si alguna aserción falla.
 */

error_reporting(E_ALL);
set_error_handler(function ($errno, $errstr, $errfile, $errline) {
	fwrite(STDERR, "PHP message: $errstr at $errfile:$errline\n");
	$GLOBALS['php_messages']++;
	return true;
});
$php_messages = 0;

define('TLANIAPBX_IS_AUTH', true);
$file = __DIR__.'/../../voicemail/functions.inc.php';
require $file;

$failures = 0;
function check($name, $ok, $detail = '') {
	global $failures;
	echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
	if (!$ok) {
		$failures++;
	}
}

check('voicemail_vmops_defaults() exists', function_exists('voicemail_vmops_defaults'));
if (function_exists('voicemail_vmops_defaults')) {
	$o = voicemail_vmops_defaults(array('attach' => 'yes', 'review' => 'yes'));
	check('missing keys default to no, present ones kept',
		$o['attach'] === 'yes' && $o['saycid'] === 'no' && $o['envelope'] === 'no' && $o['delete'] === 'no' && $o['review'] === 'yes',
		var_export($o, true));
	$o = voicemail_vmops_defaults(null);
	check('no options at all: all four no',
		$o['attach'] === 'no' && $o['saycid'] === 'no' && $o['envelope'] === 'no' && $o['delete'] === 'no', var_export($o, true));
}

// la página extrae las opciones mediante los valores por defecto
$src = file_get_contents($file);
preg_match('/function voicemail_configpageload\(\) \{.*?\n\}/s', $src, $m);
$body = isset($m[0]) ? $m[0] : '';
check('voicemail_configpageload extracts voicemail_vmops_defaults($vmoptions)',
	strpos($body, 'extract(voicemail_vmops_defaults($vmoptions), EXTR_PREFIX_ALL, "vmops")') !== false);

check('voicemail_mailbox_add: attach/saycid/envelope/delete default to no when not posted',
	strpos($src, "foreach (array('attach', 'saycid', 'envelope', 'delete') as \$vmkey)") !== false
	&& strpos($src, '$vmoption = explode("=",$attach);') === false);
check('voicemail_mailbox_add: options without "=" are skipped',
	strpos($src, "if (count(\$vmoption) == 2 && \$vmoption[0] !== '') {") !== false);

check('no PHP messages', $php_messages === 0, "$php_messages message(s)");

echo "\n".($failures ? "$failures assertion(s) failed\n" : "all assertions passed\n");
exit($failures ? 1 : 0);
