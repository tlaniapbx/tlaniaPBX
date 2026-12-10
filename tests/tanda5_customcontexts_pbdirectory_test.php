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
 * T4-02: en PBX › Contextos personalizados la fila del directorio telefónico se veía como
 * «app-pbdirectory». pbdirectory agrega el include sin comentario, así que
 * customcontexts_hookGet_config() guarda como descripción el nombre del include, con guion
 * («app-pbdirectory»); la página la traduce con __() y el catálogo es_ES solo tenía el msgid
 * «app pbdirectory» (con espacio). La prueba ejecuta customcontexts_hookGet_config() con una
 * base simulada, toma la descripción que guarda y la busca en el catálogo es_ES:
 *  - la descripción guardada se traduce como «Directorio telefónico»;
 *  - el contexto del plan de marcado sigue llamándose app-pbdirectory;
 *  - el msgid anterior «app pbdirectory» sigue traducido igual (comportamiento previo);
 *  - customcontexts.po compila con msgfmt -c (SKIP sin msgfmt).
 *
 * Uso: php tests/tanda5_customcontexts_pbdirectory_test.php   (exit 1 ante cualquier FAIL)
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

/* pbdirectory agrega el include tal cual (sin comentario) y con el mismo nombre de contexto */
$pb = file_get_contents("$repo/pbdirectory/functions.inc.php");
check('pbdirectory: dialplan context is still app-pbdirectory',
	strpos($pb, "\$ext->add('app-pbdirectory', 'pbdirectory', '', new ext_answer());") !== false);
check('pbdirectory: include added without a comment',
	preg_match("/addInclude\\('from-internal-additional', 'app-pbdirectory'\\);/", $pb) === 1);

/* base y plan de marcado simulados: solo lo que usa customcontexts_hookGet_config() */
class DB {
	public static function IsError($r) { return false; }
}
class FakeDb {
	public $queries = array();
	public function query($sql) { $this->queries[] = $sql; return true; }
	public function getAll($sql) { $this->queries[] = $sql; return array(array('from-internal-additional')); }
}
class FakeExt {
	public $_includes = array();
	public function addInclude($section, $incsection, $comment = '') {
		$this->_includes[$section][] = array('include' => $incsection, 'comment' => $comment);
	}
}
define('TLANIAPBX_IS_AUTH', true);
require "$repo/customcontexts/functions.inc.php";
$db = new FakeDb();
$ext = new FakeExt();
$ext->addInclude('from-internal-additional', 'app-pbdirectory');
customcontexts_hookGet_config('asterisk');

$desc = null;
foreach ($db->queries as $q) {
	if (strpos($q, 'INSERT IGNORE INTO customcontexts_includes_list') !== false
		&& preg_match('/VALUES \("from-internal-additional", "app-pbdirectory",\s*"([^"]*)"/', $q, $m)) {
		$desc = $m[1];
	}
}
check('customcontexts: stored description for app-pbdirectory found', $desc !== null, implode("\n", $db->queries));

$cc = po_entries("$repo/customcontexts/i18n/es_ES/LC_MESSAGES/customcontexts.po");
$tr = ($desc !== null && isset($cc[$desc])) ? $cc[$desc] : '';
check('T4-02: stored description «'.$desc.'» translates to «Directorio telefónico»', $tr === 'Directorio telefónico', $tr);
$tr = isset($cc['app pbdirectory']) ? $cc['app pbdirectory'] : '';
check('customcontexts: previous msgid «app pbdirectory» still «Directorio telefónico»', $tr === 'Directorio telefónico', $tr);

$msgfmt = trim((string)shell_exec('command -v msgfmt 2>/dev/null'));
if ($msgfmt === '') {
	echo "SKIP: msgfmt -c (msgfmt not installed)\n";
} else {
	exec(escapeshellarg($msgfmt).' -c -o /dev/null '.escapeshellarg("$repo/customcontexts/i18n/es_ES/LC_MESSAGES/customcontexts.po").' 2>&1', $o, $rc);
	check('customcontexts.po compiles with msgfmt -c', $rc === 0, implode("\n", $o));
}

echo "\n".($failures ? "$failures failure(s)" : 'all checks passed')."\n";
exit($failures ? 1 : 0);
