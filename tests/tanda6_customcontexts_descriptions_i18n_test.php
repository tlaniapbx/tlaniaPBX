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
 * A7C-06 y T5B-02: Clases de servicio (customcontexts) mostraba descripciones sin traducir
 * («Recordings», «app-fax») y la página Administrar clases de servicio ponía en sus campos el
 * dato crudo («app-pbdirectory»). Las descripciones se guardan en
 * customcontexts_includes_list.description tal como las sembró el plan de marcado (en inglés o
 * con el nombre del include cuando el módulo no da comentario).
 *
 * La prueba:
 *  1. enumera desde el código cada descripción que se siembra en una instalación por defecto
 *     (install.php de customcontexts y cada addInclude() hacia los contextos que analiza el
 *     módulo) y exige su traducción en el catálogo es_ES de customcontexts;
 *  2. muestra una descripción sembrada traducida y una escrita a mano tal cual, en la ficha
 *     de la clase y en Administrar clases de servicio;
 *  3. guarda Administrar clases de servicio sin cambios y exige que las descripciones
 *     guardadas (clase e includes) queden idénticas byte a byte;
 *  4. compila customcontexts.po con msgfmt -c (SKIP sin msgfmt).
 *
 * Uso: php tests/tanda6_customcontexts_descriptions_i18n_test.php   (exit 1 ante cualquier FAIL)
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

/* msgid => msgstr de un .po (cadenas de varias líneas unidas, escapes \" y \\ decodificados) */
function po_entries($file) {
	$out = array();
	$id = null; $str = null; $mode = '';
	$dec = function ($s) { return stripcslashes($s); };
	foreach (file($file, FILE_IGNORE_NEW_LINES) as $line) {
		if (preg_match('/^msgid "(.*)"$/', $line, $m)) {
			if ($id !== null) { $out[$id] = $str; }
			$id = $dec($m[1]); $str = ''; $mode = 'id';
		} elseif (preg_match('/^msgstr "(.*)"$/', $line, $m)) {
			$str = $dec($m[1]); $mode = 'str';
		} elseif (preg_match('/^"(.*)"$/', $line, $m)) {
			if ($mode === 'id') { $id .= $dec($m[1]); } elseif ($mode === 'str') { $str .= $dec($m[1]); }
		}
	}
	if ($id !== null) { $out[$id] = $str; }
	unset($out['']);
	return $out;
}

$ccpo = "$repo/customcontexts/i18n/es_ES/LC_MESSAGES/customcontexts.po";
$cc = po_entries($ccpo);
$amp = po_entries("$repo/framework/amp_conf/htdocs/admin/i18n/es_ES/LC_MESSAGES/amp.po");

/* ---------- 1. descripciones sembradas, enumeradas desde el código ---------- */

$install = file_get_contents("$repo/customcontexts/install.php");
/* contextos que el módulo analiza en una instalación por defecto */
$seeded_contexts = array();
if (preg_match('/INSERT IGNORE INTO `customcontexts_contexts_list`.*?VALUES(.*?)";/s', $install, $m)
	&& preg_match_all("/\\('([^']+)',/", $m[1], $mm)) {
	$seeded_contexts = $mm[1];
}
check('install.php seeds from-internal, from-internal-additional and outbound-allroutes',
	count(array_intersect(array('from-internal', 'from-internal-additional', 'outbound-allroutes'), $seeded_contexts)) === 3,
	implode(', ', $seeded_contexts));

$seeded = array(); // msgid => origen
if (preg_match_all("/_dgettext\\('customcontexts',\\s*'([^']+)'\\)/", $install, $mm)) {
	foreach ($mm[1] as $s) { $seeded[$s] = 'customcontexts/install.php'; }
}

/* argumentos de cada llamada ->addInclude(...) como listas de tokens, con la línea */
function add_include_calls($code) {
	$toks = token_get_all($code);
	$calls = array();
	$n = count($toks);
	for ($i = 0; $i < $n; $i++) {
		if (!is_array($toks[$i]) || $toks[$i][0] !== T_STRING || $toks[$i][1] !== 'addInclude') { continue; }
		$prev = $i - 1;
		while ($prev >= 0 && is_array($toks[$prev]) && $toks[$prev][0] === T_WHITESPACE) { $prev--; }
		if ($prev < 0 || !is_array($toks[$prev]) || $toks[$prev][0] !== T_OBJECT_OPERATOR) { continue; }
		$j = $i + 1;
		while (is_array($toks[$j]) && $toks[$j][0] === T_WHITESPACE) { $j++; }
		if ($toks[$j] !== '(') { continue; }
		$depth = 0; $args = array(array()); $j++;
		for (; $j < $n; $j++) {
			$t = $toks[$j];
			if ($t === '(' || $t === '[') { $depth++; }
			if ($t === ')' || $t === ']') { if ($depth === 0) { break; } $depth--; }
			if ($t === ',' && $depth === 0) { $args[] = array(); continue; }
			if (is_array($t) && in_array($t[0], array(T_WHITESPACE, T_COMMENT), true)) { continue; }
			$args[count($args) - 1][] = $t;
		}
		$calls[] = array('line' => $toks[$i][2], 'args' => $args, 'offset' => $i, 'toks' => $toks);
	}
	return $calls;
}
function lit($t) {
	return (is_array($t) && $t[0] === T_CONSTANT_ENCAPSED_STRING) ? stripcslashes(substr($t[1], 1, -1)) : null;
}
/* último valor literal asignado a $var antes de la línea dada */
function resolve_var($code, $var, $line) {
	$val = null;
	$lines = explode("\n", $code);
	for ($k = 0; $k < $line - 1 && $k < count($lines); $k++) {
		if (preg_match('/'.preg_quote($var, '/').'\s*=\s*([\'"])([^\'"$]*)\1\s*;/', $lines[$k], $m)) { $val = $m[2]; }
	}
	return $val;
}

$files = array();
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($repo, FilesystemIterator::SKIP_DOTS));
foreach ($it as $f) {
	$rel = substr($f->getPathname(), strlen($repo) + 1);
	if (substr($rel, -4) !== '.php') { continue; }
	if (preg_match('#^(tests|framework|customcontexts|\.claude|\.git)/#', $rel)) { continue; }
	$files[] = $rel;
}
sort($files);
$unresolved = array();
foreach ($files as $rel) {
	$code = file_get_contents("$repo/$rel");
	if (strpos($code, 'addInclude') === false) { continue; }
	foreach (add_include_calls($code) as $call) {
		$a = $call['args'];
		$where = "$rel:{$call['line']}";
		if (count($a) < 2 || count($a[0]) !== 1) { continue; }
		$ctx = lit($a[0][0]);
		if ($ctx === null && is_array($a[0][0]) && $a[0][0][0] === T_VARIABLE) {
			$ctx = resolve_var($code, $a[0][0][1], $call['line']);
		}
		/* outbound-allroutes: la descripción es el nombre de la ruta que escribió el administrador */
		if ($ctx === null || !in_array($ctx, $seeded_contexts, true) || $ctx === 'outbound-allroutes') { continue; }
		$desc = array();
		if (!isset($a[2]) || $a[2] === array()) {
			/* sin comentario: customcontexts guarda el nombre del include */
			$inc = (count($a[1]) === 1) ? lit($a[1][0]) : null;
			if ($inc === null && count($a[1]) === 1 && is_array($a[1][0]) && $a[1][0][0] === T_VARIABLE) {
				$inc = resolve_var($code, $a[1][0][1], $call['line']);
			}
			if ($inc !== null) { $desc[] = $inc; }
		} elseif (count($a[2]) >= 4 && is_array($a[2][0]) && $a[2][0][1] === '_dgettext') {
			$s = lit($a[2][4]);
			if ($s !== null) { $desc[] = $s; }
		} elseif (count($a[2]) === 1 && is_array($a[2][0]) && $a[2][0][0] === T_VARIABLE) {
			$var = preg_quote($a[2][0][1], '/');
			if (preg_match_all('/'.$var.'\s*=\s*_dgettext\(\s*\'[^\']+\'\s*,\s*\'([^\']+)\'\s*\)/', $code, $mm)) {
				$desc = $mm[1];
			}
		}
		if ($desc === array()) { $unresolved[] = $where; continue; }
		foreach ($desc as $s) { $seeded[$s] = $where; }
	}
}
check('every addInclude() into a seeded context has a resolvable description', $unresolved === array(), implode("\n  ", $unresolved));
check('enumeration found the include descriptions (Recordings, app-pbdirectory, app-fax, Call Pickup)',
	isset($seeded['Recordings'], $seeded['app-pbdirectory'], $seeded['app-fax'], $seeded['Call Pickup']) && count($seeded) >= 40,
	count($seeded).' found');

$missing = array();
foreach ($seeded as $s => $where) {
	if (!isset($cc[$s]) || $cc[$s] === '' || $cc[$s] === $s) { $missing[] = "«{$s}» ({$where})"; }
}
check('A7C-06/T5B-02: every seeded description ('.count($seeded).') is translated in customcontexts es_ES',
	$missing === array(), implode("\n  ", $missing));

/* ---------- 2 y 3. páginas del módulo con base y GUI simuladas ---------- */

define('TLANIAPBX_IS_AUTH', true);
$GLOBALS['amp_conf'] = array('AMPDBENGINE' => 'mysql');
/* __() del marco: dominio del módulo y, si no hay, amp; _dgettext(): solo el dominio pedido */
function __($s) { global $cc, $amp; return isset($cc[$s]) && $cc[$s] !== '' ? $cc[$s] : (isset($amp[$s]) && $amp[$s] !== '' ? $amp[$s] : $s); }
function _dgettext($d, $s) {
	global $cc, $amp;
	$cat = ($d === 'customcontexts') ? $cc : (($d === 'amp') ? $amp : array());
	return ($s !== '' && isset($cat[$s]) && $cat[$s] !== '') ? $cat[$s] : $s;
}
function module_getinfo($m) { return array($m => array('name' => 'Class of Service')); }
function modules_getversion($m) { return '1'; }
function needreload() {}
function redirect_standard() {}
function timeconditions_timegroups_list_groups() { return array(); }
function sql($q, $type) { global $db; return $db->getAll($q); }
class DB { public static function IsError($r) { return false; } }
class guielem_stub {
	public $args;
	public function __construct() { $this->args = func_get_args(); }
	public function generatehtml() { return ''; }
}
class gui_textbox extends guielem_stub {}
class gui_hidden extends guielem_stub {}
class gui_pageheading extends guielem_stub {}
class gui_label extends guielem_stub {}
class gui_link extends guielem_stub {}
class gui_selectbox extends guielem_stub {}
class gui_drawselects extends guielem_stub {}
class guielement extends guielem_stub {}
class FakeComponent {
	public $elems = array();
	public function addguielem($section, $elem, $order = 0) { $this->elems[] = array($section, $elem); }
	public function getoptlist($n) { return array(); }
	public function disableDelete() {}
	/* valor del campo de texto con ese nombre */
	public function textvalue($name) {
		foreach ($this->elems as $e) {
			if ($e[1] instanceof gui_textbox && $e[1]->args[0] === $name) { return $e[1]->args[1]; }
		}
		return null;
	}
	public function selectlabel($name) {
		foreach ($this->elems as $e) {
			if ($e[1] instanceof gui_selectbox && $e[1]->args[0] === $name) { return $e[1]->args[3]; }
		}
		return null;
	}
}
/* tablas customcontexts_contexts_list / customcontexts_includes_list en memoria */
class FakeDb {
	public $ctxdesc = 'Internal Dialplan';
	public $inc = array(
		'app-pbdirectory' => 'app-pbdirectory',
		'app-fax'         => 'app-fax',
		'app-recordings'  => 'Recordings',
		'custom-ventas'   => 'Ventas locales 2',
	);
	public $writes = array();
	public function getAll($q) {
		if (preg_match('/from customcontexts_contexts_list where context/i', $q)) {
			return array(array('from-internal-additional', $this->ctxdesc, 0));
		}
		if (preg_match('/^\s*SELECT include, customcontexts_includes_list\.description/i', $q)
			|| preg_match('/select include, description from customcontexts_includes_list/i', $q)) {
			$r = array();
			foreach ($this->inc as $k => $v) { $r[] = array($k, $v, 0); }
			return $r;
		}
		if (preg_match('/FROM customcontexts_contexts_list\s+INNER JOIN customcontexts_includes_list/i', $q)) {
			$r = array();
			foreach ($this->inc as $k => $v) { $r[] = array('from-internal-additional', $this->ctxdesc, $k, $v, 'no', 1, 0); }
			return $r;
		}
		if (preg_match('/from customcontexts_contexts where context/i', $q)) {
			return array(array('ventas', 'Ventas', '', '', '', '', ''));
		}
		if (preg_match('/customcontexts_module/i', $q)) { return array(array('0')); }
		return array();
	}
	public function query($q) {
		$this->writes[] = $q;
		if (preg_match("/update customcontexts_contexts_list set description = '(.*)' where/s", $q, $m)) { $this->ctxdesc = $m[1]; }
		if (preg_match("/delete from customcontexts_includes_list\s+where context = '[^']*' and include = '([^']*)'$/i", $q, $m)) { unset($this->inc[$m[1]]); }
		if (preg_match("/update customcontexts_includes_list set description = '(.*)' where context = '[^']*' and include = '([^']*)'$/s", $q, $m)) { $this->inc[$m[2]] = $m[1]; }
		if (preg_match("/insert into customcontexts_includes_list \\(context, include, description\\) values \\('[^']*','([^']*)','(.*)'\\)$/s", $q, $m)) {
			$this->inc[$m[1]] = $m[2];
		}
		return true;
	}
}
require "$repo/customcontexts/functions.inc.php";
$db = new FakeDb();
$hand = 'Ventas locales 2';

/* Administrar clases de servicio › Plan de marcado interno */
$_SERVER['QUERY_STRING'] = 'display=customcontextsadmin';
$_SERVER['PHP_SELF'] = '/admin/config.php';
$_REQUEST = array('extdisplay' => 'from-internal-additional');
$currentcomponent = new FakeComponent();
customcontexts_customcontextsadmin_configpageload();
$v = $currentcomponent->textvalue('includes[app-pbdirectory]');
check('T5B-02: admin field for app-pbdirectory shows «Directorio telefónico»', $v === $cc['app-pbdirectory'], var_export($v, true));
$v = $currentcomponent->textvalue('includes[app-fax]');
check('T5B-02: admin field for app-fax is translated', $v !== null && $v !== 'app-fax' && isset($cc['app-fax']) && $v === $cc['app-fax'], var_export($v, true));
$v = $currentcomponent->textvalue('includes[custom-ventas]');
check('admin field for a hand-typed description is shown exactly as typed', $v === $hand, var_export($v, true));
$v = $currentcomponent->textvalue('description');
check('admin class description «Internal Dialplan» is shown translated', $v === $cc['Internal Dialplan'], var_export($v, true));

/* un texto escrito a mano que coincide con un msgid de amp (no sembrado) no se traduce */
$ampOnly = null;
foreach ($amp as $k => $v) {
	if ($v !== '' && $v !== $k && !isset($cc[$k]) && !isset($seeded[$k]) && strpos($k, '%') === false) { $ampOnly = $k; break; }
}
check('a hand-typed description equal to an amp-only msgid is shown as typed',
	$ampOnly !== null && customcontexts_description_label($ampOnly) === $ampOnly, var_export($ampOnly, true));

/* guardar el formulario sin cambios: se envía lo mismo que se mostró */
$before_inc = $db->inc;
$before_ctx = $db->ctxdesc;
$_REQUEST = array('action' => 'edit', 'extdisplay' => 'from-internal-additional', 'description' => $currentcomponent->textvalue('description'), 'includes' => array());
foreach (array_keys($before_inc) as $k) { $_REQUEST['includes'][$k] = $currentcomponent->textvalue("includes[$k]"); }
$_SESSION = array();
customcontexts_customcontextsadmin_configprocess();
check('saving admin page unchanged keeps the class description byte-identical', $db->ctxdesc === $before_ctx, var_export($db->ctxdesc, true));
check('saving admin page unchanged keeps every include description byte-identical', $db->inc === $before_inc, var_export($db->inc, true));

/* el administrador cambia una descripción: se guarda lo que escribió */
$_REQUEST['includes']['app-fax'] = 'Fax de recepción';
customcontexts_customcontextsadmin_configprocess();
check('a description the admin edits is stored as typed', $db->inc['app-fax'] === 'Fax de recepción' && $db->inc['app-recordings'] === 'Recordings', var_export($db->inc, true));
$db->inc = $before_inc;

/* ficha de la clase (Clases de servicio) */
$_REQUEST = array('extdisplay' => 'ventas');
$currentcomponent = new FakeComponent();
customcontexts_customcontexts_configpageload();
$v = $currentcomponent->selectlabel('includes[app-recordings][allow]');
check('A7C-06: class page shows «Recordings» translated', $v === $cc['Recordings'], var_export($v, true));
$v = $currentcomponent->selectlabel('includes[app-fax][allow]');
check('T5B-02: class page shows «app-fax» translated', isset($cc['app-fax']) && $v === $cc['app-fax'], var_export($v, true));
$v = $currentcomponent->selectlabel('includes[custom-ventas][allow]');
check('class page shows a hand-typed description exactly as typed', $v === $hand, var_export($v, true));

/* ---------- 4. catálogo ---------- */
$msgfmt = trim((string)shell_exec('command -v msgfmt 2>/dev/null'));
if ($msgfmt === '') {
	echo "SKIP: msgfmt -c (msgfmt not installed)\n";
} else {
	exec(escapeshellarg($msgfmt).' -c -o /dev/null '.escapeshellarg($ccpo).' 2>&1', $o, $rc);
	check('customcontexts.po compiles with msgfmt -c', $rc === 0, implode("\n", $o));
}

echo "\n".($failures ? "$failures failure(s)" : 'all checks passed')."\n";
exit($failures ? 1 : 0);
