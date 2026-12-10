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
 * A7D-02: guardar «Administrar clases de servicio» sin cambios ponía en 0 las columnas `sort` y
 * `missing` de las inclusiones de la clase, porque se borraban todas las filas y se reinsertaban
 * solo con la descripción. El orden del plan de marcado se perdía hasta el siguiente «Aplicar
 * Cambios». El guardado debe tocar solo la descripción y conservar el resto de la fila.
 */
$repo = dirname(__DIR__);
$fail = 0;
function check($name, $ok) { global $fail; echo ($ok ? 'PASS' : 'FAIL').": $name\n"; if (!$ok) { $fail++; } }

define('TLANIAPBX_IS_AUTH', true);
$GLOBALS['amp_conf'] = array('AMPDBENGINE' => 'mysql');
function __($s) { return $s; }
function _dgettext($d, $s) { return $s; }
function needreload() {}
function redirect_standard() {}
class DB { public static function IsError($r) { return false; } }

/* Tabla mínima en memoria: include => [description, sort, missing]. */
class SortDb {
	public $rows = array(
		'app-blacklist'  => array('app-blacklist', 24, 0),
		'app-recordings' => array('Recordings', 28, 0),
		'ext-old'        => array('Antiguo', 16, 1),
	);
	public function getAll($q) {
		$r = array();
		foreach ($this->rows as $k => $v) { $r[] = array($k, $v[0]); }
		return $r;
	}
	public function query($q) {
		if (preg_match("/^delete from customcontexts_includes_list\s+where context = '[^']*'\s*$/i", $q)) {
			$this->rows = array();
		} elseif (preg_match("/^delete from customcontexts_includes_list\s+where context = '[^']*' and include = '([^']*)'$/i", $q, $m)) {
			unset($this->rows[$m[1]]);
		} elseif (preg_match("/^insert into customcontexts_includes_list \(context, include, description\) values \('[^']*','([^']*)','(.*)'\)$/s", $q, $m)) {
			$this->rows[$m[1]] = array($m[2], 0, 0);
		} elseif (preg_match("/^update customcontexts_includes_list set description = '(.*)' where context = '[^']*' and include = '([^']*)'$/s", $q, $m)) {
			$this->rows[$m[2]][0] = $m[1];
		} else {
			check('consulta inesperada: '.$q, false);
		}
		return true;
	}
}
require "$repo/customcontexts/functions.inc.php";

$db = new SortDb();
$before = $db->rows;
customcontexts_customcontextsadmin_editincludes('from-internal-additional',
	array('app-blacklist' => 'app-blacklist', 'app-recordings' => 'Recordings', 'ext-old' => 'Antiguo'));
check('saving unchanged descriptions keeps every row identical, sort and missing included', $db->rows === $before);

customcontexts_customcontextsadmin_editincludes('from-internal-additional',
	array('app-blacklist' => 'Lista de bloqueo norte', 'app-recordings' => 'Recordings', 'ext-old' => 'Antiguo'));
check('a changed description is stored as typed', $db->rows['app-blacklist'][0] === 'Lista de bloqueo norte');
check('a changed description keeps its sort and missing', $db->rows['app-blacklist'][1] === 24 && $db->rows['app-blacklist'][2] === 0);
check('the other rows stay identical', $db->rows['app-recordings'] === $before['app-recordings'] && $db->rows['ext-old'] === $before['ext-old']);

customcontexts_customcontextsadmin_editincludes('from-internal-additional',
	array('app-blacklist' => 'Lista de bloqueo norte', 'app-recordings' => 'Recordings'));
check('an include that is not submitted is removed, as before', !isset($db->rows['ext-old']) && count($db->rows) === 2);

customcontexts_customcontextsadmin_editincludes('from-internal-additional',
	array('app-blacklist' => 'Lista de bloqueo norte', 'app-recordings' => 'Recordings', 'ext-new' => 'Nuevo'));
check('an include that was not stored is inserted, as before', isset($db->rows['ext-new']) && $db->rows['ext-new'][0] === 'Nuevo');

echo $fail === 0 ? "RESULT: all passed\n" : "RESULT: $fail failed\n";
exit($fail === 0 ? 0 : 1);
