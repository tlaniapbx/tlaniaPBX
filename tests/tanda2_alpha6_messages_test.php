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
 * Recorrido alpha.6, segunda tanda:
 *  - B-010: Inyección de dialplan (alta), Destinos y Extensiones personalizadas (edición), Archivos
 *    de registro (guardar) y Grabaciones del sistema (alta) no daban ningún mensaje; Configuración
 *    PHPAGI decía «agregado» al guardar, Directorio decía «guardado» al agregar y Jefe Secretaria
 *    usaba un texto propio. Todos usan ahora los mensajes de amp.po «Item has been added / saved /
 *    deleted» que muestra js_display_confirmation_toasts(), como BBDD de clientes e Inventario.
 *  - B-012: el destino «Phonebook Directory» y el formato de adjunto de fax «both» salían en inglés.
 *  - C-07: Sígueme guardaba «55x» como «55» sin avisar; ahora la entrada se descarta completa y se
 *    nombra en el aviso, igual que «abc».
 *
 * Uso: php tests/tanda2_alpha6_messages_test.php   (exit 1 ante cualquier FAIL)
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
function __($s) { return $s; }
function po_entries($file) {
	$out = array(); $id = null; $str = null; $mode = '';
	$flush = function () use (&$out, &$id, &$str) { if ($id !== null && $id !== '' && $str !== null) $out[$id] = $str; $id = null; $str = null; };
	foreach (file($file, FILE_IGNORE_NEW_LINES) as $line) {
		if (preg_match('/^msgid "(.*)"$/', $line, $m)) { $flush(); $id = stripcslashes($m[1]); $mode = 'id'; }
		elseif (preg_match('/^msgstr "(.*)"$/', $line, $m)) { $str = stripcslashes($m[1]); $mode = 'str'; }
		elseif (preg_match('/^"(.*)"$/', $line, $m)) { if ($mode === 'id') $id .= stripcslashes($m[1]); elseif ($mode === 'str') $str .= stripcslashes($m[1]); }
		else { $mode = ''; }
	}
	$flush();
	return $out;
}
function po($module) {
	global $repo;
	return po_entries($module === 'amp' ? "$repo/framework/amp_conf/htdocs/admin/i18n/es_ES/LC_MESSAGES/amp.po" : "$repo/$module/i18n/es_ES/LC_MESSAGES/$module.po");
}
function translated($po, $id) { return isset($po[$id]) && $po[$id] !== '' && $po[$id] !== $id; }
function src($f) { global $repo; return file_get_contents("$repo/$f"); }
function load_fn($file, $fn) {
	if (preg_match('/^function '.$fn.'\s*\(.*?^\}/sm', src($file), $m) !== 1) {
		check("$fn() exists in $file", false);
		return false;
	}
	eval($m[0]);
	return true;
}
/* bloque de código desde $start hasta antes de $end (o fin de archivo) */
function block($code, $start, $end) {
	$a = strpos($code, $start);
	if ($a === false) {
		return '';
	}
	$b = $end === null ? false : strpos($code, $end, $a + strlen($start));
	return $b === false ? substr($code, $a) : substr($code, $a, $b - $a);
}
function says($code, $msg) { return preg_match('/_SESSION\[\'msg\'\]\s*=\s*base64_encode\(_dgettext\(\'amp\',\s*\''.preg_quote($msg, '/').'\'\)\)/', $code) === 1; }

$amp = po('amp');
foreach (array('Item has been added', 'Item has been saved', 'Item has been deleted') as $id) {
	check("amp.po translates «{$id}»", translated($amp, $id));
}

/* ---- B-010: Inyección de dialplan ---- */
$dpi = block(src('dialplaninjection/functions.inc.php'), 'function dialplaninjection_configprocess', "\n}\n");
check('B-010: dialplaninjection confirms «Item has been added» on add', says(block($dpi, "case 'add':", "case 'edit':"), 'Item has been added'));
check('B-010: dialplaninjection still confirms «Item has been saved» on edit (previous behaviour)', says(block($dpi, "case 'edit':", "case 'delete':"), 'Item has been saved'));

/* ---- B-010: Destinos y Extensiones personalizadas ---- */
class DB { static function IsError($r) { return false; } }
class FakeDb { public $sql = array(); function query($q) { $this->sql[] = $q; return true; } }
function sql_formattext($s) { return "'".addslashes($s)."'"; }
function framework_identify_destinations($d, $h = false) { return array(); }
function die_tlaniapbx($s) { throw new RuntimeException($s); }
$db = new FakeDb();
if (load_fn('customappsreg/functions.inc.php', 'customappsreg_customdests_edit')) {
	$r = customappsreg_customdests_edit('custom-a,s,1', 'custom-a,s,1', 'A', '');
	check('B-010: customdests edit reports success, so the page confirms «Item has been saved»', $r === true, var_export($r, true));
	check('B-010: customdests edit still updates the row (previous behaviour)', strpos(end($db->sql), 'UPDATE custom_destinations') === 0);
}
if (load_fn('customappsreg/functions.inc.php', 'customappsreg_customextens_edit')) {
	$r = customappsreg_customextens_edit('555', '556', 'B', '');
	check('B-010: customextens edit reports success, so the page confirms «Item has been saved»', $r === true, var_export($r, true));
	check('B-010: customextens edit still updates the row (previous behaviour)', strpos(end($db->sql), 'UPDATE custom_extensions') === 0);
}
foreach (array('customdests', 'customextens') as $p) {
	$code = block(src("customappsreg/page.$p.php"), "case 'edit':", "case 'delete':");
	check("B-010: $p shows «Item has been saved» when the edit succeeds", preg_match('/if \(customappsreg_'.$p.'_edit\(.*?\)\) \{.*?'.preg_quote("_dgettext('amp','Item has been saved')", '/').'/s', $code) === 1);
}

/* ---- B-010: Archivos de registro ---- */
$lh = block(src('logfiles/header.php'), "case 'save':", 'break;');
check('B-010: logfiles confirms «Item has been saved» after saving', strpos($lh, 'logfiles_put_opts(') !== false && says($lh, 'Item has been saved'));
check('B-010: the logfiles settings view shows the stored message', strpos(src('logfiles/views/settings.php'), 'js_display_confirmation_toasts()') !== false);

/* ---- B-010: Grabaciones del sistema ---- */
$rp = src('recordings/page.recordings.php');
$newsys = block($rp, 'case "newsysrec":', 'case "recorded":');
check('B-010: recordings confirms «Item has been added» when a system recording is added, before drawing the page',
      preg_match('/recordings_add\(.*?Item has been added.*?recording_editpage\(/s', $newsys) === 1);
$gen = block($rp, 'case "generate":', 'case "newsysrec":');
check('B-010: recordings confirms «Item has been added» when a TTS recording is added, before drawing the page',
      preg_match('/if\(recordings_add\(.*?Item has been added.*?recording_editpage\(/s', $gen) === 1);
$rec = block($rp, 'case "recorded":', 'case "edit":');
check('B-010: recordings confirms «Item has been added» (not «saved») on upload/record', says($rec, 'Item has been added') && !says($rec, 'Item has been saved'));
check('B-010: recordings sets the upload message before drawing the add page',
      preg_match('/if \(\$isok\) \{.*?Item has been added.*?redirect_standard\(\);\s*\}\s*recording_sidebar\(null, \$usersnum\);\s*recording_addpage\(\$usersnum\);/s', $rec) === 1);
check('B-010: recordings still confirms «Item has been saved» on edit (previous behaviour)', says(block($rp, 'case "edited":', 'case "delete":'), 'Item has been saved'));

/* ---- B-010: Configuración PHPAGI (una sola configuración: el botón siempre «guarda») ---- */
$pa = src('phpagiconf/page.phpagiconf.php');
check('B-010: phpagiconf says «Item has been saved» on the first save too', says(block($pa, 'case "add":', 'break;'), 'Item has been saved') && !says($pa, 'Item has been added'));
check('B-010: phpagiconf still says «Item has been saved» on edit (previous behaviour)', says(block($pa, 'case "edit":', 'break;'), 'Item has been saved'));

/* ---- B-010: Directorio ---- */
$dir = block(src('directory/functions.inc.php'), "case 'edit':", "case 'delete':");
check('B-010: directory says «Item has been added» for a new directory and «Item has been saved» otherwise',
      preg_match('/\$dir_msg\s*=\s*\$vars\[\'id\'\]\s*\?\s*\'Item has been saved\'\s*:\s*\'Item has been added\'/', $dir) === 1
      && strpos($dir, "_dgettext('amp',\$dir_msg)") !== false
      && preg_match('/\$dir_msg\s*=.*?directory_save_dir_details\(/s', $dir) === 1);

/* ---- B-010: Jefe Secretaria ---- */
$bs = src('bosssecretary/page.bosssecretary.php');
check('B-010: bosssecretary uses the common «Item has been saved» on edit', says(block($bs, "elseif(\$action=='edit')", 'else'), 'Item has been saved') && strpos($bs, 'was edited successfully') === false);
check('B-010: bosssecretary still says «Item has been added» on add (previous behaviour)', says(block($bs, "if (\$action=='add') {", 'elseif'), 'Item has been added'));

/* ---- B-012 ---- */
$pb = src('pbdirectory/functions.inc.php');
check('B-012: the «Phonebook Directory» destination is translated', strpos($pb, "'description' => _dgettext('pbdirectory','Phonebook Directory')") !== false && strpos($pb, "'description' => 'Phonebook Directory'") === false);
check('B-012: the destination info uses the pbdirectory catalog, not the page domain', strpos($pb, "return array('description' => _dgettext('pbdirectory','Phonebook Directory'),") !== false);
check('B-012: pbdirectory translates «Phonebook Directory»', translated(po('pbdirectory'), 'Phonebook Directory'));
$fx = src('fax/functions.inc.php');
check('B-012: the fax attachment format «both» has a translated label', strpos($fx, "addoptlistitem('faxattachformatopts', 'both', _dgettext('fax','both'))") !== false);
check('B-012: fax.po translates «both»', translated(po('fax'), 'both'));
check('B-012: pdf and tif keep their value and label (previous behaviour)', strpos($fx, "addoptlistitem('faxattachformatopts', 'pdf', 'pdf')") !== false && strpos($fx, "addoptlistitem('faxattachformatopts', 'tif', 'tif')") !== false);

/* ---- C-07 ---- */
if (load_fn('findmefollow/functions.inc.php', 'findmefollow_clean_grplist')) {
	list($list, $bad) = findmefollow_clean_grplist("7992\nabc\n7993\n55x\n", 'GRP-7992');
	check('C-07: «55x» is not saved as «55»', !in_array('55', $list, true), json_encode($list));
	check('C-07: «55x» and «abc» are both reported', $bad === array('abc', '55x'), json_encode($bad));
	list($list, $bad) = findmefollow_clean_grplist("101\n 102 \n(55) 1234-5678\n55.1234.5678\n+52 55 1234 5678\n*72#\n101\n200#\n", 'GRP-200');
	check('C-07: formatted numbers are still kept without spaces, dashes, dots or parentheses (previous behaviour)',
	      $list === array('101', '102', '5512345678', '+525512345678', '*72#', '200'), json_encode($list));
	check('C-07: formatted numbers are not reported', $bad === array(), json_encode($bad));
}

exit($failures ? 1 : 0);
