<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * El "Auto Configure" de NAT de los ajustes SIP/PJSIP y
 * "tlaniapbx_engine externalip" consultaban myip.issabel.org para obtener la IP pública. El servidor es
 * ahora el ajuste NAT_IP_DETECTION_URL ("STUN/IP detection server"), vacío por omisión:
 *  - vacío: natget.html.php no consulta nada y responde con una sugerencia, el botón Auto Configure
 *    se deshabilita con esa sugerencia y externalip falla sin hacer ninguna solicitud;
 *  - definido: la detección funciona como antes (la dirección de la respuesta llena la IP externa).
 * La IP externa escrita a mano (externip_val) no cambia.
 * Uso: php -d error_reporting=-1 framework/tests/sipsettings_nat_detect_test.php
 */
error_reporting(E_ALL);
$failures = 0;
function check($name, $ok, $detail = '') {
	global $failures;
	echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
	if (!$ok) $failures++;
}
$repo = dirname(__DIR__, 2);
$fw = "$repo/framework";
$tmp = sys_get_temp_dir().'/natdetect_test_'.getmypid();
@mkdir($tmp, 0700, true);

$csv = array_map(function ($l) { return str_getcsv($l, ',', '"', '\\'); }, file("$fw/initial_settings.csv"));
$row = array_values(array_filter($csv, function ($r) { return isset($r[1]) && $r[1] === 'NAT_IP_DETECTION_URL'; }));
check('NAT_IP_DETECTION_URL setting defined, empty by default, may stay empty, editable',
	count($row) == 1 && $row[0][2] === '' && $row[0][4] === 'STUN/IP detection server' && $row[0][6] === '1' && $row[0][8] === '0'
	&& $row[0][9] === 'text', json_encode($row));

/* natget.html.php en un proceso hijo con un transporte sustituto que cuenta llamadas */
function natget($url) {
	global $repo, $tmp;
	$h = "$tmp/harness.php";
	file_put_contents($h, '<?php
define("TLANIAPBX_IS_AUTH", 1);
function __($s) { return $s; }
function file_get_contents_url($u) { file_put_contents(getenv("CALLS"), json_encode($u)."\n", FILE_APPEND); return "203.0.113.7"; }
$amp_conf = array("NAT_IP_DETECTION_URL" => getenv("URL"));
include getenv("NATGET");
');
	@unlink("$tmp/calls");
	$cmd = 'URL='.escapeshellarg($url).' CALLS='.escapeshellarg("$tmp/calls").' NATGET='.escapeshellarg("$repo/sipsettings/natget.html.php")
		.' '.escapeshellarg(PHP_BINARY).' -d error_reporting=-1 -d display_errors=stderr '.escapeshellarg($h).' 2>&1';
	$out = shell_exec($cmd);
	$calls = is_file("$tmp/calls") ? array_map('json_decode', file("$tmp/calls", FILE_IGNORE_NEW_LINES)) : array();
	$json = json_decode(substr((string)$out, (int)strpos((string)$out, '{')), true);
	return array($json, $calls, $out);
}
list($j, $calls, $out) = natget('');
check('empty setting: no request to any IP service', $calls === array(), json_encode($calls));
check('empty setting: answer explains how to enable detection', is_array($j) && $j['externip'] === ''
	&& strpos($j['status'], 'NAT_IP_DETECTION_URL') !== false && strpos($out, 'Warning') === false, (string)$out);

list($j, $calls, $out) = natget('https://ip.example.net/');
check('setting configured: the configured server is asked once', $calls === array('https://ip.example.net/'), json_encode($calls));
check('setting configured: the address of the reply fills the external IP', is_array($j) && $j['externip'] === '203.0.113.7', (string)$out);

list($j, $calls, $out) = natget('file:///etc/passwd');
check('only http(s) detection servers are used', $calls === array() && is_array($j) && $j['externip'] === '', (string)$out);

$natget = file_get_contents("$repo/sipsettings/natget.html.php");
check('natget.html.php: no Tlania host left', stripos($natget, 'myip.') === false);

/* páginas: botón deshabilitado con una sugerencia cuando está vacío; el campo manual de IP externa no cambia */
foreach (array('page.sipsettings.php', 'page.pjsipsettings.php') as $p) {
	$src = file_get_contents("$repo/sipsettings/$p");
	check("$p: Auto Configure disabled with a hint while NAT_IP_DETECTION_URL is empty",
		strpos($src, "\$nat_detect_disabled = (trim((string)\$amp_conf['NAT_IP_DETECTION_URL']) === '');") !== false
		&& preg_match('/id="nat-auto-configure"[^\n]*<\?php if \(\$nat_detect_disabled\) echo \' disabled title="\'\.htmlspecialchars\(\$nat_detect_hint\)\.\'"\'; \?>/', $src) === 1
		&& strpos($src, '<?php if ($nat_detect_disabled) echo "<p class=\'help is-info\'>".htmlspecialchars($nat_detect_hint)."</p>"; ?>') !== false);
	check("$p: external IP entered by hand unchanged", strpos($src, 'id="externip_val"') !== false && strpos($src, 'name="externip_val"') !== false);
}

/* tlaniapbx_engine externalip */
$engine = file_get_contents("$fw/amp_conf/bin/tlaniapbx_engine");
check('externalip uses NAT_IP_DETECTION_URL', strpos($engine, 'extip_url="$NAT_IP_DETECTION_URL"') !== false && stripos($engine, 'myip.') === false);

array_map('unlink', glob("$tmp/*") ?: array());
@rmdir($tmp);
echo $failures ? "FAILED: $failures\n" : "ALL PASS\n";
exit($failures ? 1 : 0);
