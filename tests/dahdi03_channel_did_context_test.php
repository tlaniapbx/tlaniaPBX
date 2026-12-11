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
 * DAHDI-03 (prueba DAHDI/FXO, VM 205): el DID por canal (Conectividad › DIDs de canales DAHDI) solo
 * tiene efecto en un canal analógico cuyo contexto en chan_dahdi es from-analog. Esa cadena es:
 *   canal FXO con context=from-analog -> [from-analog] include => from-dahdi
 *   -> from-dahdi,s: GosubIf(macro-from-dahdi-${CHAN},s,1)
 *   -> macro-from-dahdi-N: Set(__FROM_DID=<DID>) y Goto(from-trunk,<DID>,1) -> ruta entrante del DID.
 * from-pstn no pasa por from-dahdi, por eso los canales de fábrica (context=from-pstn, de dahdi_genconf
 * con «context_lines from-pstn») ignoraban el DID del canal. La corrección es del lado de fábrica
 * (tlania-system / tlania-dahdi); esta prueba fija el lado del PBX, que es el punto donde se encuentran:
 * el contexto from-analog, su include, la macro por canal y el valor por omisión del módulo dahdiconfig
 * para los puertos FXO.
 *
 * Uso: php tests/dahdi03_channel_did_context_test.php   (exit 1 ante cualquier FAIL)
 */
error_reporting(-1);
$failures = 0;
function check($name, $ok, $detail = '') {
	global $failures;
	echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
	if (!$ok) {
		$failures++;
	}
}
$repo = dirname(__DIR__);

/* contexto => líneas (sin comentarios) de un extensions.conf */
function contexts($file) {
	$out = array(); $cur = null;
	foreach (file($file) as $l) {
		$l = trim(preg_replace('/;.*$/', '', $l));
		if ($l === '') continue;
		if (preg_match('/^\[([^\]]+)\]/', $l, $m)) { $cur = $m[1]; $out[$cur] = array(); continue; }
		if ($cur !== null) $out[$cur][] = preg_replace('/\s+/', ' ', $l);
	}
	return $out;
}
$ctx = contexts("$repo/core/etc/extensions.conf");
check('[from-analog] exists and only includes from-dahdi', ($ctx['from-analog'] ?? null) === array('include => from-dahdi'),
	json_encode($ctx['from-analog'] ?? null));
check('[from-pstn] still routes by DID (ext-did, from-did-direct, catch-all)',
	isset($ctx['from-pstn']) && in_array('include => ext-did', $ctx['from-pstn'], true)
	&& in_array('include => from-did-direct', $ctx['from-pstn'], true) && in_array('include => ext-did-catchall', $ctx['from-pstn'], true));

$core = file_get_contents("$repo/core/functions.inc.php");
check('core builds macro-from-dahdi-<channel> for every channel DID', strpos($core, '$this_context = "macro-from-dahdi-$channel";') !== false);
check('macro-from-dahdi-<channel> sets FROM_DID to the channel DID', strpos($core, "new ext_setvar('__FROM_DID',\$did)") !== false);
check('macro-from-dahdi-<channel> jumps to the DID in from-trunk', strpos($core, "new ext_goto('1',\$did,'from-trunk')") !== false);
check('from-dahdi calls macro-from-dahdi-${CHAN} for DAHDI channels',
	substr_count($core, "new ext_gosubif('\$[\${DIALPLAN_EXISTS(macro-from-dahdi-\${CHAN},s,1)}]', 'macro-from-dahdi-\${CHAN},s,1', false, '\${DID},1')") === 2);

$cards = file_get_contents("$repo/dahdiconfig/includes/dahdi_cards.class.php");
check('dahdiconfig gives new FXO ports the from-analog context',
	strpos($cards, "\$context = (isset(\$this->analog_ports[\$fxo]['context']))?\$this->analog_ports[\$fxo]['context']:'from-analog';") !== false);
$fn = file_get_contents("$repo/dahdiconfig/functions.inc.php");
check('dahdiconfig writes the port context into chan_dahdi_groups.conf', strpos($fn, '$output[] = "context={$port[\'context\']}";') !== false);

exit($failures ? 1 : 0);
