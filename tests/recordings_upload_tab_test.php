<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * PBZ-005 (QA beta.1): la pestaña «Subir grabación» no tenía campo de nombre y, al enviar un WAV, la página no
 * pasaba al paso 2. Ahora:
 *  - la pestaña muestra el campo «Asigne un nombre a esta grabación» (rname) junto al archivo;
 *  - el botón es un envío real del formulario (sin document.upload.submit()), que exige elegir un archivo;
 *  - el nombre escrito en la pestaña tiene prioridad sobre el que se toma del archivo;
 *  - si el servidor rechaza el archivo (tamaño, error de subida), la página lo dice en lugar de volver en silencio
 *    al paso 1.
 *
 * Uso: php tests/recordings_upload_tab_test.php   (exit 1 ante cualquier FAIL)
 */
$fails = 0;
function check($name, $ok, $detail = '') { global $fails; echo ($ok ? 'PASS' : 'FAIL').": $name".($ok || $detail === '' ? '' : " -- $detail")."\n"; if (!$ok) $fails++; }
if (!function_exists('__')) { function __($s) { return $s; } }

$root = dirname(__DIR__);
$page = file_get_contents($root.'/recordings/page.recordings.php');
$funcs = file_get_contents($root.'/recordings/functions.inc.php');

// bloque de la pestaña 3 (Subir grabación)
$start = strpos($page, '<div data-content="3"');
$end = $start === false ? false : strpos($page, '<div data-content="4"', $start);
$tab = ($start !== false && $end !== false) ? substr($page, $start, $end - $start) : '';
check('the upload tab block is found', $tab !== '');
check('the upload tab has a recording name field', preg_match('/<input[^>]*name="rname"/', $tab) === 1);
check('the name field is labelled "Name this Recording"', strpos($tab, '__("Name this Recording")') !== false);
check('the upload button is a real submit button of the upload form', preg_match("/<input[^>]*type=['\"]submit['\"][^>]*__\\(\"Upload\"\\)/", $tab) === 1);
check('the upload button no longer calls document.upload.submit()', strpos($tab, 'document.upload.submit') === false);
check('the upload form requires a file before sending', strpos($tab, 'recordings_upload_onsubmit(this)') !== false
	&& strpos($page, 'function recordings_upload_onsubmit(') !== false);

foreach (array('recordings_upload_name', 'recordings_upload_error') as $fn) {
	$ok = preg_match('/function '.$fn.'\s*\(.*?\n\}/s', $funcs, $m) === 1;
	check("functions.inc.php defines $fn()", $ok);
	if ($ok) { eval($m[0]); }
}
if (function_exists('recordings_upload_name')) {
	check('a typed name wins over the file name', recordings_upload_name('  Bienvenida ', 'greeting.wav', 'wav') === 'Bienvenida');
	check('without a typed name the file name is used', recordings_upload_name('', 'greeting.wav', 'wav') === 'greeting');
	check('a missing typed name (null) uses the file name', recordings_upload_name(null, 'menu.principal.gsm', 'gsm') === 'menu.principal');
}
if (function_exists('recordings_upload_error')) {
	$ok = array('ivrfile' => array('name' => 'a.wav', 'error' => UPLOAD_ERR_OK, 'tmp_name' => '/tmp/x'));
	check('a good upload has no error', recordings_upload_error($ok, array('REQUEST_METHOD' => 'POST', 'CONTENT_LENGTH' => '100'), array('action' => 'recordings_start')) === '');
	check('a GET request has no error', recordings_upload_error(array(), array('REQUEST_METHOD' => 'GET'), array()) === '');
	$big = array('ivrfile' => array('name' => 'a.wav', 'error' => UPLOAD_ERR_INI_SIZE, 'tmp_name' => ''));
	check('a file over upload_max_filesize is reported', recordings_upload_error($big, array('REQUEST_METHOD' => 'POST', 'CONTENT_LENGTH' => '100'), array('action' => 'recordings_start')) !== '');
	$none = array('ivrfile' => array('name' => '', 'error' => UPLOAD_ERR_NO_FILE, 'tmp_name' => ''));
	check('sending without a file is reported', recordings_upload_error($none, array('REQUEST_METHOD' => 'POST', 'CONTENT_LENGTH' => '100'), array('action' => 'recordings_start')) !== '');
	check('a body over post_max_size (empty POST and FILES) is reported',
		recordings_upload_error(array(), array('REQUEST_METHOD' => 'POST', 'CONTENT_LENGTH' => '99999999'), array()) !== '');
	check('other forms of the page (no ivrfile) are not reported',
		recordings_upload_error(array(), array('REQUEST_METHOD' => 'POST', 'CONTENT_LENGTH' => '40'), array('action' => 'recorded', 'rname' => 'x')) === '');
}
check('recording_addpage() takes the name through recordings_upload_name()', strpos($page, "recordings_upload_name(isset(\$_POST['rname']) ? \$_POST['rname'] : '', \$_FILES['ivrfile']['name'], \$suffix)") !== false);
// is_uploaded_file() es falso después de move_uploaded_file(): el paso 2 (Nombre) se decide con $uploaded
check('the upload block sets $uploaded once the file is accepted', preg_match('/is_uploaded_file\(\$_FILES\[\'ivrfile\'\]\[\'tmp_name\'\]\)\) \{\s*\$uploaded = true;/', $page) === 1);
check('step 2 (Name) is gated on $uploaded, not on is_uploaded_file()', preg_match('/if\(isset\(\$_GET\[\'fname\'\]\) \|\| !empty\(\$usersnum\) \|\| \$uploaded\) \{/', $page) === 1);
check('recording_addpage() shows the upload error', strpos($page, 'recordings_upload_error($_FILES, $_SERVER, $_POST)') !== false);

// cada msgid nuevo, traducido en el catálogo es_ES
$po = file_get_contents($root.'/recordings/i18n/es_ES/LC_MESSAGES/recordings.po');
foreach (array('Please choose a file to upload', 'The file could not be uploaded: it is larger than the server allows (%s).',
	'The file could not be uploaded (error %s). Please try again.') as $id) {
	$ok = preg_match('/^msgid "'.preg_quote($id, '/').'"\nmsgstr "([^"]+)"/m', $po, $mm) === 1;
	check("es_ES translates \"$id\"", $ok && $mm[1] !== $id);
}

echo $fails === 0 ? "RESULT: all passed\n" : "RESULT: $fails failed\n";
exit($fails === 0 ? 0 : 1);
