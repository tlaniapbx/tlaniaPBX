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
 * Recorrido alpha.6, tercera tanda, B-010 (Grabaciones del sistema):
 *  - al editar una grabación no aparecía ningún aviso: el mensaje «Item has been saved» se
 *    guardaba después de dibujar la página, y recording_editpage() es quien lo muestra;
 *  - al agregar una grabación (subida o grabada, de sistema o TTS) no se marcaba la barra
 *    «Aplicar Cambios», a diferencia de la edición y la baja.
 *
 * Uso: php tests/tanda3_recordings_messages_test.php   (exit 1 ante cualquier FAIL)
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
/* bloque de código desde $start hasta antes de $end */
function block($code, $start, $end) {
	$a = strpos($code, $start);
	if ($a === false) {
		return '';
	}
	$b = strpos($code, $end, $a + strlen($start));
	return $b === false ? substr($code, $a) : substr($code, $a, $b - $a);
}
function msg_re($msg) { return '_SESSION\[\'msg\'\]\s*=\s*base64_encode\(_dgettext\(\'amp\',\s*\''.preg_quote($msg, '/').'\'\)\)'; }

$rp = file_get_contents("$repo/recordings/page.recordings.php");
$edited = block($rp, 'case "edited":', 'case "delete":');
check('B-010: editing a recording stores «Item has been saved» before drawing the edit page (which shows it)',
      preg_match('/recordings_update\(.*?'.msg_re('Item has been saved').'.*?recording_sidebar\(\$id, \$usersnum\);\s*recording_editpage\(\$id, \$usersnum\);/s', $edited) === 1);
check('B-010: editing a recording still marks the reload bar (previous behaviour)', strpos($edited, 'needreload();') !== false);
check('B-010: the edit page still shows the stored message (previous behaviour)',
      preg_match('/function recording_editpage\(.*?js_display_confirmation_toasts\(\)/s', $rp) === 1);

$gen = block($rp, 'case "generate":', 'case "newsysrec":');
check('B-010: adding a TTS recording marks the reload bar',
      preg_match('/if\(recordings_add\(.*?needreload\(\);.*?'.msg_re('Item has been added').'/s', $gen) === 1);
$newsys = block($rp, 'case "newsysrec":', 'case "recorded":');
check('B-010: adding a system recording marks the reload bar',
      preg_match('/if \(recordings_add\(.*?needreload\(\);.*?'.msg_re('Item has been added').'.*?\} else \{/s', $newsys) === 1);
$rec = block($rp, 'case "recorded":', 'case "edit":');
check('B-010: adding an uploaded or recorded recording marks the reload bar',
      preg_match('/if \(\$isok\) \{\s*needreload\(\);.*?'.msg_re('Item has been added').'.*?redirect_standard\(\);\s*\}/s', $rec) === 1);
$del = block($rp, 'case "delete":', 'default:');
check('B-010: deleting a recording still marks the reload bar and says «Item has been deleted» (previous behaviour)',
      strpos($del, 'needreload();') !== false && preg_match('/'.msg_re('Item has been deleted').'/', $del) === 1);
check('B-010: needreload() only on the successful add, edit and delete paths (5 calls)', substr_count($rp, 'needreload();') === 5, substr_count($rp, 'needreload();').' calls');

echo "\n".($failures ? "$failures failure(s)" : 'all checks passed')."\n";
exit($failures ? 1 : 0);
