<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/*
 * voicemail.conf con secciones «[]» vacías. Un buzón guardado con el contexto vacío hacía
 * que write_voicemailconf() escribiera «[]» al final del archivo, y los buzones nuevos quedaban
 * después de esas líneas: Asterisk los carga en el contexto «» y ninguno funciona. El lector y el
 * escritor son los de todas las páginas que editan buzones (extensiones, usuarios, alta masiva,
 * administración de buzones), así que también se comprueba que un archivo válido no cambia.
 */

$failures = 0;
function check($name, $ok, $detail = '') {
	global $failures;
	echo ($ok ? 'PASS' : 'FAIL').": $name".($ok || $detail === '' ? '' : " ($detail)")."\n";
	if (!$ok) $failures++;
}

$repo = dirname(__DIR__);
require "$repo/framework/amp_conf/htdocs/admin/libraries/voicemail.function.php";

$tmp = sys_get_temp_dir().'/tlania-voicemail-conf-'.getmypid();
mkdir($tmp, 0700, true);
register_shutdown_function(function () use ($tmp) {
	foreach (glob("$tmp/*") as $f) unlink($f);
	rmdir($tmp);
});
$amp_conf = array('ASTETCDIR' => $tmp);

function vm_read($file) {
	$vmconf = null;
	$section = null;
	parse_voicemailconf($file, $vmconf, $section);
	return $vmconf;
}
function vm_write($file, $vmconf) {
	$section = null;
	write_voicemailconf($file, $vmconf, $section);
}
// Contexto de cada línea de buzón según Asterisk: la última cabecera «[...]» anterior, «» incluida.
function vm_asterisk_contexts($text) {
	$ctx = null;
	$out = array();
	foreach (explode("\n", $text) as $line) {
		if (preg_match('/^\s*\[([^\]]*)\]/', $line, $m)) {
			$ctx = $m[1];
		} elseif (preg_match('/^\s*(\d+)\s*=>/', $line, $m)) {
			$out[$m[1]] = $ctx;
		}
	}
	return $out;
}

$general = "[general]\n#include vm_general.inc\n#include vm_email.inc\n";
file_put_contents("$tmp/vm_general.inc", "format=wav49|wav\nattach=yes\n");
file_put_contents("$tmp/vm_email.inc", "; correo\nemailsubject=Mensaje nuevo\n");

// 1. Archivo de un servidor de prueba: cinco «[]» y dos buzones debajo; se agrega otro buzón y se reescribe.
$broken = $general."[default]\n\n[]\n[]\n[]\n[]\n[]\n"
	."7102 => 1234,qa-7102,,,attach=no|saycid=no|envelope=no|delete=no\n"
	."7101 => 1234,qa-7101,,,attach=no|saycid=no|envelope=no|delete=no\n";
$file = "$tmp/voicemail.conf";
file_put_contents($file, $broken);
$vm = vm_read($file);
check('empty section names are never read as a context', !array_key_exists('', $vm));
check('mailboxes below the empty sections are read in default',
	isset($vm['default']['7101'], $vm['default']['7102']));
$vm['default']['7103'] = array('mailbox' => '7103', 'pwd' => '1234', 'name' => 'qa-7103',
	'email' => '', 'pager' => '', 'options' => array('attach' => 'no'));
vm_write($file, $vm);
$out = file_get_contents($file);
check('the rewritten file has no empty section', !preg_match('/^\s*\[\s*\]/m', $out), $out);
$ctx = vm_asterisk_contexts($out);
check('every mailbox ends up under [default]',
	$ctx === array('7102' => 'default', '7101' => 'default', '7103' => 'default'), var_export($ctx, true));
check('the includes are kept', substr_count($out, '#include vm_general.inc') === 1
	&& substr_count($out, '#include vm_email.inc') === 1);

// 2. Un buzón con el contexto vacío (lo que antes escribía «[]») queda en [default].
$vm = vm_read($file);
$vm['']['7104'] = array('mailbox' => '7104', 'pwd' => '1234', 'name' => 'qa-7104',
	'email' => '', 'pager' => '', 'options' => array());
vm_write($file, $vm);
$out = file_get_contents($file);
check('an empty context is never written as a section', !preg_match('/^\s*\[\s*\]/m', $out), $out);
$ctx = vm_asterisk_contexts($out);
check('a mailbox saved with an empty context is written under [default]',
	isset($ctx['7104']) && $ctx['7104'] === 'default', var_export($ctx, true));

// 2b. Un «[]» debajo de otro contexto: la línea se quita y el buzón sigue en ese contexto.
file_put_contents($file, $general."[default]\n100 => 1,a,,,\n[ventas]\n[]\n200 => 2,b,,,\n");
$vm = vm_read($file);
vm_write($file, $vm);
$out = file_get_contents($file);
$ctx = vm_asterisk_contexts($out);
check('an empty section below another context is removed and its mailbox keeps that context',
	!preg_match('/^\s*\[\s*\]/m', $out) && $ctx === array('100' => 'default', '200' => 'ventas'), $out);

// 3. Un archivo válido se reescribe idéntico; agregar un buzón solo agrega su línea.
$valid = $general
	."[zonemessages]\neastern=America/New_York|'vm-received' Q 'digits/at' IMp\n"
	."\n[default]\n"
	."; comentario del administrador\n"
	."100 => 1111,Uno,uno@example.com,,attach=yes|saycid=no ; nota\n"
	."  101 => 2222,Dos,,,delete=no\n"
	."\n[ventas]\n"
	."200 => 3333,Ventas,,,attach=no\n";
file_put_contents($file, $valid);
vm_write($file, vm_read($file));
check('a valid file round-trips byte-identical', file_get_contents($file) === $valid,
	file_get_contents($file));
check('the included files are kept as they were',
	file_get_contents("$tmp/vm_general.inc") === "format=wav49|wav\nattach=yes\n"
	&& file_get_contents("$tmp/vm_email.inc") === "; correo\nemailsubject=Mensaje nuevo\n");

$vm = vm_read($file);
check('a mailbox in a non-default context is read in its context',
	isset($vm['ventas']['200']) && !isset($vm['default']['200']));
$vm['default']['102'] = array('mailbox' => '102', 'pwd' => '4444', 'name' => 'Tres',
	'email' => '', 'pager' => '', 'options' => array('attach' => 'no'));
vm_write($file, $vm);
// como siempre, el buzón nuevo se escribe justo antes de la cabecera de la sección siguiente
$expected = str_replace("\n[ventas]\n", "\n102 => 4444,Tres,,,attach=no\n[ventas]\n", $valid);
check('adding a mailbox only adds its line', file_get_contents($file) === $expected,
	file_get_contents($file));
$ctx = vm_asterisk_contexts(file_get_contents($file));
check('a mailbox in a non-default context keeps its context', $ctx['200'] === 'ventas');

// 4. Un contexto nuevo se sigue escribiendo como sección nueva al final.
$vm = vm_read($file);
$vm['soporte']['300'] = array('mailbox' => '300', 'pwd' => '5555', 'name' => 'Soporte',
	'email' => '', 'pager' => '', 'options' => array());
vm_write($file, $vm);
check('a new context is appended as its own section',
	substr(file_get_contents($file), -strlen("[soporte]\n300 => 5555,Soporte,,,\n")) === "[soporte]\n300 => 5555,Soporte,,,\n",
	file_get_contents($file));

// 5. voicemail_mailbox_add(): un contexto vacío se guarda en default; uno indicado se respeta.
$src = file_get_contents("$repo/voicemail/functions.inc.php");
if (preg_match('/^function voicemail_mailbox_add\s*\(.*?^\}/sm', $src, $m) !== 1) {
	check('voicemail_mailbox_add is defined', false);
	exit(1);
}
$saved = null;
function voicemail_mailbox_get($mbox) { return null; }
function voicemail_getVoicemail() { return array('general' => array(), 'default' => array()); }
function voicemail_saveVoicemail($vmconf) { global $saved; $saved = $vmconf; }
function die_tlaniapbx($m) { throw new Exception($m); }
class vmxObject {
	function __construct($e) {}
	function setMenuOpt() {}
	function isInitialized() { return false; }
}
eval($m[0]);
$base = array('vm' => 'enabled', 'extension' => '400', 'vmpwd' => '1234', 'name' => 'Cuatro',
	'email' => '', 'pager' => '', 'options' => '', 'attach' => 'attach=no',
	'saycid' => 'saycid=no', 'envelope' => 'envelope=no', 'delete' => 'delete=no');
voicemail_mailbox_add('400', $base + array('vmcontext' => ''));
check('voicemail_mailbox_add stores an empty context as default',
	isset($saved['default']['400']) && !array_key_exists('', $saved), var_export(array_keys($saved), true));
voicemail_mailbox_add('400', $base);
check('voicemail_mailbox_add stores a missing context as default',
	isset($saved['default']['400']) && !array_key_exists('', $saved), var_export(array_keys($saved), true));
voicemail_mailbox_add('400', $base + array('vmcontext' => 'ventas'));
check('voicemail_mailbox_add keeps a given context', isset($saved['ventas']['400']));

exit($failures ? 1 : 0);
