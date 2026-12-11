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
 * T6B-01: en PBX › Contextos personalizados › Administrar clases de servicio el botón Enviar no
 * hacía nada. La validación generada por guiinput::generatevalidation() para los campos
 * «includes[app-blacklist]» era `theForm.includes[app-blacklist].value`, que JavaScript lee
 * como una resta (`app - blacklist`): ReferenceError y el formulario nunca se enviaba. Además la
 * regla isAlphanumeric() rechazaba los espacios y guiones de las propias descripciones sembradas.
 *
 * T6B-03: la clase mostraba dos filas «Grupos de extensiones» (ext-group y grps), que guardan la
 * misma descripción.
 *
 * La prueba usa las clases reales de components.class.php y customcontexts/functions.inc.php
 * con una base simulada:
 *  1. ninguna validación generada contiene `theForm.<nombre>[<algo>]` (sin node);
 *  2. un campo con nombre de identificador genera exactamente el mismo JavaScript que antes;
 *  3. con node: la función onsubmit de Administrar clases se ejecuta sin excepciones contra un
 *     theForm simulado, deja enviar el formulario sin cambios y con texto escrito a mano (con
 *     espacios y acentos), y rechaza el texto vacío y un carácter prohibido con el mensaje en
 *     español (SKIP si no hay node);
 *  4. el servidor aplica la misma regla: sin cambios y con texto a mano guarda; vacío o con
 *     carácter prohibido no escribe nada y deja el mensaje en español;
 *  5. T6B-03: ext-group y grps se muestran con nombres distintos y guardar sin cambios conserva
 *     el dato guardado;
 *  6. customcontexts.po compila con msgfmt -c (SKIP sin msgfmt).
 *
 * Uso: php tests/tanda7_customcontexts_admin_save_test.php   (exit 1 ante cualquier FAIL)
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

/* msgid => msgstr de un .po */
function po_entries($file) {
	$out = array();
	$id = null; $str = null; $mode = '';
	foreach (file($file, FILE_IGNORE_NEW_LINES) as $line) {
		if (preg_match('/^msgid "(.*)"$/', $line, $m)) {
			if ($id !== null) { $out[$id] = $str; }
			$id = stripcslashes($m[1]); $str = ''; $mode = 'id';
		} elseif (preg_match('/^msgstr "(.*)"$/', $line, $m)) {
			$str = stripcslashes($m[1]); $mode = 'str';
		} elseif (preg_match('/^"(.*)"$/', $line, $m)) {
			if ($mode === 'id') { $id .= stripcslashes($m[1]); } elseif ($mode === 'str') { $str .= stripcslashes($m[1]); }
		}
	}
	if ($id !== null) { $out[$id] = $str; }
	unset($out['']);
	return $out;
}

const MSG_ES = 'La descripción no puede quedar vacía ni contener comillas, barras invertidas ni los signos < y >.';

$ccpo = "$repo/customcontexts/i18n/es_ES/LC_MESSAGES/customcontexts.po";
$cc = po_entries($ccpo);
$amp = po_entries("$repo/framework/amp_conf/htdocs/admin/i18n/es_ES/LC_MESSAGES/amp.po");
$rg = po_entries("$repo/ringgroups/i18n/es_ES/LC_MESSAGES/ringgroups.po");

define('TLANIAPBX_IS_AUTH', true);
$GLOBALS['amp_conf'] = array('AMPDBENGINE' => 'mysql');
function __($s) { global $cc, $amp; return isset($cc[$s]) && $cc[$s] !== '' ? $cc[$s] : (isset($amp[$s]) && $amp[$s] !== '' ? $amp[$s] : $s); }
function _dgettext($d, $s) {
	global $cc, $amp, $rg;
	$cat = ($d === 'customcontexts') ? $cc : (($d === 'amp') ? $amp : (($d === 'ringgroups') ? $rg : array()));
	return ($s !== '' && isset($cat[$s]) && $cat[$s] !== '') ? $cat[$s] : $s;
}
function module_getinfo($m) { return array($m => array('name' => 'Class of Service')); }
function modules_getversion($m) { return '1'; }
function needreload() {}
function redirect_standard() {}
function timeconditions_timegroups_list_groups() { return array(); }
function drawselects() { return ''; }
function ipbx_label($p, $h) { return $p; }
function sql($q, $type) { global $db; return $db->getAll($q); }
class DB { public static function IsError($r) { return false; } }

require "$repo/framework/amp_conf/htdocs/admin/libraries/components.class.php";
$CC = new stdClass(); /* guielement toma sus opciones de $CC->_opts */
$CC->_opts = array();

class FakeComponent {
	public $elems = array();
	public function addguielem($section, $elem, $order = 0) { $this->elems[] = array($section, $elem); }
	public function getoptlist($n) { return array(); }
	public function disableDelete() {}
	/* cuerpo de la función onsubmit, como lo arma component::generateconfigpage() */
	public function onsubmit_js() {
		$js = '';
		foreach ($this->elems as $e) {
			if (method_exists($e[1], 'generatevalidation')) { $js .= $e[1]->generatevalidation(); }
		}
		return $js;
	}
	public function textvalue($name) {
		foreach ($this->elems as $e) {
			if ($e[1] instanceof gui_textbox && $e[1]->_elemname === $name) { return $e[1]->currentvalue; }
		}
		return null;
	}
	public function textnames() {
		$n = array();
		foreach ($this->elems as $e) {
			if ($e[1] instanceof gui_textbox) { $n[] = $e[1]->_elemname; }
		}
		return $n;
	}
}
class FakeDb {
	public $ctxdesc = 'Internal Dialplan';
	public $inc = array(
		'app-blacklist'  => 'app-blacklist',
		'app-recordings' => 'Recordings',
		'ext-group'      => 'Ring Groups',
		'grps'           => 'Ring Groups',
		'custom-ventas'  => 'Ventas locales 2',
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
$_SERVER['QUERY_STRING'] = 'display=customcontextsadmin';
$_SERVER['PHP_SELF'] = '/admin/config.php';

/* Administrar clases › Plan de marcado interno (editar) y Agregar clase */
$_REQUEST = array('extdisplay' => 'from-internal-additional');
$edit = $currentcomponent = new FakeComponent();
customcontexts_customcontextsadmin_configpageload();
$_REQUEST = array();
$add = $currentcomponent = new FakeComponent();
customcontexts_customcontextsadmin_configpageload();
/* Clases de servicio (Agregar clase) */
$cls = $currentcomponent = new FakeComponent();
customcontexts_customcontexts_configpageload();

$editjs = $edit->onsubmit_js();
$alljs = $editjs.$add->onsubmit_js().$cls->onsubmit_js();

/* ---------- 1. sin node: referencias a campos válidas ---------- */
check('admin page has the include field includes[app-blacklist]', in_array('includes[app-blacklist]', $edit->textnames(), true));
check('T6B-01: no generated validation addresses a field as theForm.<name>[...]',
	preg_match('/theForm\.(?!elements\[)[A-Za-z_$][A-Za-z0-9_$]*\[/', $alljs) === 0,
	implode("\n  ", preg_grep('/theForm\.(?!elements\[)[A-Za-z_$][A-Za-z0-9_$]*\[/', explode("\n", $alljs))));
check('T6B-01: include fields are addressed through theForm.elements',
	strpos($editjs, "theForm.elements['includes[app-blacklist]'].value") !== false);
check('description rules no longer use isAlphanumeric()', strpos($alljs, 'isAlphanumeric') === false);

/* ---------- 2. nombre de identificador: JavaScript idéntico al de antes ---------- */
$plain = new gui_textbox('description', 'x', 'p', 'h', '!isAlphanumeric() || isWhitespace()', 'Mensaje', false);
$expected = "\tdefaultEmptyOK = false;\n"
	."\tif (!isAlphanumeric(theForm.description.value,theForm) || isWhitespace(theForm.description.value,theForm)) \n"
	."\t\treturn warnInvalid(theForm.description, \"Mensaje\");\n\n";
check('identifier field name generates byte-identical JavaScript', $plain->generatevalidation() === $expected, var_export($plain->generatevalidation(), true));
$plain2 = new gui_textbox('extdisplay', '', 'p', 'h', 'isWhitespace() || !isFilename()', 'Otro', true);
$expected2 = "\tdefaultEmptyOK = true;\n"
	."\tif (isWhitespace(theForm.extdisplay.value,theForm) || !isFilename(theForm.extdisplay.value,theForm)) \n"
	."\t\treturn warnInvalid(theForm.extdisplay, \"Otro\");\n\n";
check('identifier field name (empty allowed) generates byte-identical JavaScript', $plain2->generatevalidation() === $expected2, var_export($plain2->generatevalidation(), true));
$none = new gui_textbox('includes[app-x]', '', 'p', 'h', '', '', true);
check('field without validation still generates nothing', $none->generatevalidation() === '');

/* ---------- 3. con node: la función onsubmit se ejecuta ---------- */
$node = trim((string)shell_exec('command -v node 2>/dev/null'));
if ($node === '') {
	echo "SKIP: admin onsubmit JavaScript behaviour (node not installed)\n";
} else {
	$pbxlib = file_get_contents("$repo/framework/amp_conf/htdocs/admin/assets/js/pbxlib.js");
	$fb = function ($name) use ($pbxlib) {
		$s = strpos($pbxlib, "function $name(");
		if ($s === false) { return ''; }
		$e = strpos($pbxlib, "\n}", $s);
		return substr($pbxlib, $s, $e + 2 - $s)."\n";
	};
	$lib = 'var whitespace = " \t\n\r"; var defaultEmptyOK = false;'."\n"
		.$fb('warnInvalid').$fb('isEmpty').$fb('isAlphanumeric').$fb('isUnicodeLetter').$fb('isDigit').$fb('isWhitespace').$fb('isFilename').$fb('isFilenameChar');
	$values = array();
	foreach ($edit->textnames() as $n) { $values[$n] = $edit->textvalue($n); }
	$js = 'var shown=[];var Swal={fire:function(o){shown.push(o);}};'."\n".$lib
		."function frm_onsubmit(theForm) {\n$editjs\treturn true;\n}\n"
		.'function run(vals){shown=[];var f={elements:{}};'
		.'Object.keys(vals).forEach(function(k){var el={value:vals[k],focus:function(){},select:function(){}};'
		.'f.elements[k]=el;if(/^[A-Za-z_$][A-Za-z0-9_$]*$/.test(k)){f[k]=el;}});'
		.'try{var r=frm_onsubmit(f);return {ok:r,text:shown.length?shown[0].text:null,error:null};}'
		.'catch(e){return {ok:null,text:null,error:String(e)};}}'
		.'var base='.json_encode($values).';'
		.'function w(k,v){var o=JSON.parse(JSON.stringify(base));o[k]=v;return o;}'
		.'console.log(JSON.stringify({'
		.'unchanged:run(base),'
		.'hand:run(w("includes[app-blacklist]","Lista de bloqueo área norte")),'
		.'empty:run(w("includes[app-blacklist]","   ")),'
		.'quote:run(w("includes[app-blacklist]","Lista \'negra\'")),'
		.'angle:run(w("description","Plan <b>")),'
		.'backslash:run(w("includes[custom-ventas]","Ventas\\\\norte"))'
		.'}));';
	$tmpdir = sys_get_temp_dir().'/tanda7cc'.getmypid();
	@mkdir($tmpdir, 0700);
	$tmp = "$tmpdir/onsubmit.js";
	file_put_contents($tmp, $js);
	$raw = (string)shell_exec(escapeshellarg($node).' '.escapeshellarg($tmp).' 2>&1');
	@unlink($tmp);
	@rmdir($tmpdir);
	$res = json_decode($raw, true);
	check('generated onsubmit JavaScript runs under node', is_array($res), $raw);
	$res = is_array($res) ? $res : array();
	$is = function ($k, $ok, $text) use ($res) {
		$r = isset($res[$k]) ? $res[$k] : null;
		check("onsubmit scenario $k", is_array($r) && $r['error'] === null && $r['ok'] === $ok && $r['text'] === $text, json_encode($r, JSON_UNESCAPED_UNICODE));
	};
	$is('unchanged', true, null);
	$is('hand', true, null);
	$is('empty', false, MSG_ES);
	$is('quote', false, MSG_ES);
	$is('angle', false, MSG_ES);
	$is('backslash', false, MSG_ES);
}

/* ---------- 4. el servidor aplica la misma regla ---------- */
function submit_admin($desc, $incs) {
	global $db;
	$_REQUEST = array('action' => 'edit', 'extdisplay' => 'from-internal-additional', 'description' => $desc, 'includes' => $incs);
	$_SESSION = array();
	$db->writes = array();
	customcontexts_customcontextsadmin_configprocess();
	return isset($_SESSION['msg']) ? base64_decode($_SESSION['msg']) : null;
}
$before_inc = $db->inc;
$before_ctx = $db->ctxdesc;
$form = array();
foreach (array_keys($before_inc) as $k) { $form[$k] = $edit->textvalue("includes[$k]"); }
$msg = submit_admin($edit->textvalue('description'), $form);
check('server: unchanged admin form is saved', $msg !== MSG_ES && $db->writes !== array(), var_export($msg, true));
check('server: unchanged admin form keeps every description byte-identical', $db->inc === $before_inc && $db->ctxdesc === $before_ctx, var_export($db->inc, true));

$hand = $form;
$hand['app-blacklist'] = 'Lista de bloqueo área norte';
$msg = submit_admin('Plan de marcado interno, sucursal Mérida', $hand);
check('server: hand-typed description with spaces and accents is stored as typed',
	$db->inc['app-blacklist'] === 'Lista de bloqueo área norte' && $db->ctxdesc === 'Plan de marcado interno, sucursal Mérida', var_export(array($msg, $db->inc['app-blacklist'], $db->ctxdesc), true));
$db->inc = $before_inc; $db->ctxdesc = $before_ctx;

foreach (array('empty include' => array('x', ''), 'blank include' => array('x', '   '), 'quote in include' => array('x', "Lista 'negra'"),
	'backslash in include' => array('x', 'Lista\\negra'), 'angle in class description' => array('<b>Plan</b>', null), 'empty class description' => array('', null)) as $case => $pair) {
	$f = $form;
	$d = ($pair[0] === 'x') ? $edit->textvalue('description') : $pair[0];
	if ($pair[1] !== null) { $f['app-blacklist'] = $pair[1]; }
	$msg = submit_admin($d, $f);
	check("server: $case is refused with the Spanish message and nothing is written",
		$msg === MSG_ES && $_SESSION['msgtype'] === 'error' && $db->writes === array() && $db->inc === $before_inc && $db->ctxdesc === $before_ctx,
		var_export(array($msg, $db->writes), true));
}

/* Agregar clase en Administrar clases: el servidor tampoco agrega con descripción inválida */
$_REQUEST = array('action' => 'add', 'extdisplay' => 'nueva', 'description' => "Nueva 'clase'");
$_SESSION = array(); $db->writes = array();
customcontexts_customcontextsadmin_configprocess();
check('server: adding a class with a forbidden character is refused', $db->writes === array() && isset($_SESSION['msg']) && base64_decode($_SESSION['msg']) === MSG_ES);

/* ---------- 5. T6B-03: ext-group y grps ---------- */
$eg = $edit->textvalue('includes[ext-group]');
$gp = $edit->textvalue('includes[grps]');
check('T6B-03: ext-group and grps show different labels on Administrar clases', $eg !== null && $gp !== null && $eg !== $gp, var_export(array($eg, $gp), true));
check('T6B-03: grps label names call confirmation', is_string($gp) && stripos($gp, 'confirmación') !== false, var_export($gp, true));
check('T6B-03: labels also differ when the stored text is the ringgroups translation',
	customcontexts_description_label($rg['Ring Groups'], 'grps') !== customcontexts_description_label($rg['Ring Groups'], 'ext-group'));
check('T6B-03: a hand-typed grps description is shown as typed', customcontexts_description_label('Mis grupos', 'grps') === 'Mis grupos');
$_REQUEST = array('extdisplay' => 'ventas');
$cls2 = $currentcomponent = new FakeComponent();
customcontexts_customcontexts_configpageload();
$labels = array();
foreach ($cls2->elems as $e) {
	if ($e[1] instanceof gui_selectbox && preg_match('/^includes\[(ext-group|grps)\]\[allow\]$/', $e[1]->_elemname, $m)) { $labels[$m[1]] = $e[1]->prompttext; }
}
check('T6B-03: class page shows ext-group and grps with different labels',
	isset($labels['ext-group'], $labels['grps']) && $labels['ext-group'] !== $labels['grps'], var_export($labels, true));

/* ---------- 6. catálogo ---------- */
check('error message is translated in customcontexts es_ES', in_array(MSG_ES, $cc, true));
$msgfmt = trim((string)shell_exec('command -v msgfmt 2>/dev/null'));
if ($msgfmt === '') {
	echo "SKIP: msgfmt -c (msgfmt not installed)\n";
} else {
	exec(escapeshellarg($msgfmt).' -c -o /dev/null '.escapeshellarg($ccpo).' 2>&1', $o, $rc);
	check('customcontexts.po compiles with msgfmt -c', $rc === 0, implode("\n", $o));
}

echo "\n".($failures ? "$failures failure(s)" : 'all checks passed')."\n";
exit($failures ? 1 : 0);
