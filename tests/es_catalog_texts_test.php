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
 * ISO 0.1.0-alpha.7: textos que quedaban en inglés o mezclados en los catálogos es_ES.
 *  - queues: la ayuda de log_membername_as_agent («Queues: …», «login/logout»).
 *  - bulkextensions: escapes JSON sin decodificar («hostu003ddynamic», «HANGUPCAUSEu003d58»).
 *  - managersettings: «Direción de enlace (bindaddr)…».
 *  - customcontexts: «App Directorio Telefónico».
 *  - framework/initial_settings.csv: la ayuda en inglés de HTTPSBINDADDRESS decía 127.0.0.1:8089,
 *    no el valor que se instala; ahora es la misma de core/install.php, traducida en amp.po.
 * Los catálogos tocados siguen compilando con msgfmt -c (SKIP sin msgfmt).
 *
 * Uso: php tests/es_catalog_texts_test.php   (exit 1 ante cualquier FAIL)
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

/* msgid => msgstr de un .po (cadenas de varias líneas unidas, sin decodificar escapes) */
function po_entries($file) {
	$out = array();
	$id = null; $str = null; $mode = '';
	foreach (file($file, FILE_IGNORE_NEW_LINES) as $line) {
		if (preg_match('/^msgid "(.*)"$/', $line, $m)) {
			if ($id !== null) { $out[$id] = $str; }
			$id = $m[1]; $str = ''; $mode = 'id';
		} elseif (preg_match('/^msgstr "(.*)"$/', $line, $m)) {
			$str = $m[1]; $mode = 'str';
		} elseif (preg_match('/^"(.*)"$/', $line, $m)) {
			if ($mode === 'id') { $id .= $m[1]; } elseif ($mode === 'str') { $str .= $m[1]; }
		}
	}
	if ($id !== null) { $out[$id] = $str; }
	return $out;
}
function po_path($m) {
	global $repo;
	return "$repo/$m/i18n/es_ES/LC_MESSAGES/$m.po";
}

$q = po_entries(po_path('queues'));
$id = 'Queues: log_membername_as_agent. Use member names on login/logout/pause/unapause events in queue_log';
$tr = isset($q[$id]) ? $q[$id] : '';
check('queues: log_membername_as_agent help is Spanish (no «Queues:», no «login/logout»)',
	$tr !== '' && strpos($tr, 'Colas: log_membername_as_agent.') === 0 && strpos($tr, 'login') === false && strpos($tr, 'logout') === false, $tr);

$b = po_entries(po_path('bulkextensions'));
$id = 'This sets the allowed transport settings for this device and the default (Primary) transport for outgoing. The default transport is only used for outbound messages until a registration takes place. During the peer registration the transport type may change to another supported type if the peer requests so. In most common cases, this does not have to be changed as most devices register in conjunction with the host=dynamic setting. If you are using TCP and/or TLS you need to make sure the general SIP Settings are configured for the system to operate in those modes and for TLS, proper certificates have been generated and configured.';
$tr = isset($b[$id]) ? $b[$id] : '';
check('bulkextensions: transport help says host=dynamic (no «u003d» escape, no stray period)',
	strpos($tr, 'host=dynamic') !== false && strpos($tr, 'u003d') === false && strpos($tr, 'configurada. para') === false, $tr);
$id = 'Whether to offer SRTP encrypted media (and only SRTP encrypted media) on outgoing calls to a peer. Calls will fail with HANGUPCAUSE=58 if the peer does not support SRTP. Defaults to no.';
$tr = isset($b[$id]) ? $b[$id] : '';
check('bulkextensions: SRTP help says HANGUPCAUSE=58 (no «u003d» escape)', strpos($tr, 'HANGUPCAUSE=58') !== false && strpos($tr, 'u003d') === false, $tr);

$ms = po_entries(po_path('managersettings'));
$tr = isset($ms['Bind Address (bindaddr) must be an IP address.']) ? $ms['Bind Address (bindaddr) must be an IP address.'] : '';
check('managersettings: bindaddr message is correct Spanish', $tr === 'La dirección de enlace (bindaddr) debe ser una dirección IP.', $tr);

$cc = po_entries(po_path('customcontexts'));
$tr = isset($cc['app pbdirectory']) ? $cc['app pbdirectory'] : '';
check('customcontexts: «app pbdirectory» is «Directorio telefónico» (no «App»)', $tr === 'Directorio telefónico', $tr);

/* HTTPSBINDADDRESS: la ayuda en inglés dice el valor que se instala y tiene traducción */
$row = null;
foreach (array_map('str_getcsv', file("$repo/framework/initial_settings.csv", FILE_IGNORE_NEW_LINES)) as $r) {
	if (count($r) >= 10 && $r[1] === 'HTTPSBINDADDRESS') { $row = $r; }
}
check('HTTPSBINDADDRESS: initial_settings.csv help states the shipped default 0.0.0.0:8089',
	$row !== null && $row[2] === '0.0.0.0:8089' && $row[5] === 'Address and port to bind to for HTTPS. Default is 0.0.0.0:8089', var_export($row, true));
$amp = po_entries("$repo/framework/amp_conf/htdocs/admin/i18n/es_ES/LC_MESSAGES/amp.po");
check('HTTPSBINDADDRESS: that help is translated in amp.po', $row !== null && isset($amp[$row[5]]) && $amp[$row[5]] !== ''
	&& strpos($amp[$row[5]], '0.0.0.0:8089') !== false);
$core = file_get_contents("$repo/core/install.php");
check('HTTPSBINDADDRESS: same help as core/install.php', $row !== null && strpos($core, "\$set['description'] = '".$row[5]."';") !== false);

$msgfmt = trim((string)shell_exec('command -v msgfmt 2>/dev/null'));
if ($msgfmt === '') {
	echo "SKIP: msgfmt -c (msgfmt not installed)\n";
} else {
	foreach (array('queues', 'bulkextensions', 'managersettings', 'customcontexts') as $m) {
		exec(escapeshellarg($msgfmt).' -c -o /dev/null '.escapeshellarg(po_path($m)).' 2>&1', $o, $rc);
		check("$m.po compiles with msgfmt -c", $rc === 0);
	}
}

echo "\n".($failures ? "$failures failure(s)" : 'all checks passed')."\n";
exit($failures ? 1 : 0);
