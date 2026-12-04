<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * PBZ-005: la subida de una grabación tiene dos pasos: la pestaña «Subir grabación» envía el archivo y la página
 * siguiente pide el nombre («Paso 2: Nombre») y guarda. recording_addpage() calculaba el nombre a partir del archivo
 * subido y lo borraba en la línea siguiente, así que el campo del nombre llegaba vacío. Ahora:
 *  - el nombre del archivo subido se conserva; fname (grabación en el navegador) sigue teniendo prioridad;
 *  - el valor del campo se escapa (llega del nombre del archivo o de la URL);
 *  - el aviso «subido con éxito» no se repite y ya no lee $_FILES en el flujo de fname.
 *
 * Usage: php tests/recordings_upload_name_test.php   (exit 1 on any FAIL)
 */
$fails = 0;
function check($name, $ok, $detail = '') { global $fails; echo ($ok ? 'PASS' : 'FAIL').": $name".($ok || $detail === '' ? '' : " -- $detail")."\n"; if (!$ok) $fails++; }

$src = file_get_contents(dirname(__DIR__).'/recordings/page.recordings.php');
$start = strpos($src, "function recording_addpage(");
$end = strpos($src, "function recording_editpage(");
$body = ($start !== false && $end > $start) ? substr($src, $start, $end - $start) : "";
check('recording_addpage() found', $body !== '');

// la sentencia que decide $rname tras la subida, ejecutada con cada entrada
$ok = preg_match('/^[ \t]*if\s*\(\s*isset\(\$_GET\[\'fname\'\]\)\s*\)[^\n]*$/m', $body, $stmt) === 1;
check('the fname statement exists', $ok);
if ($ok) {
	$run = function ($get, $preset) use ($stmt) {
		$_GET = $get;
		if ($preset !== null) { $rname = $preset; }
		eval($stmt[0]);
		return isset($rname) ? $rname : null;
	};
	check('an uploaded file keeps the name taken from its file name', $run(array(), 'greeting') === 'greeting', var_export($run(array(), 'greeting'), true));
	check('fname (browser recording) still sets the name', $run(array('fname' => 'web1'), 'greeting') === 'web1');
	check('without upload nor fname the name is empty', $run(array(), null) === '');
}

check('the name field value is HTML-escaped',
	strpos($body, 'name="rname" value="<?php echo htmlspecialchars($rname, ENT_QUOTES, \'UTF-8\'); ?>"') !== false);
check('the success message is printed once per flow and only the upload block reads $_FILES for it',
	substr_count($body, "sprintf(__(\"File %s successfully uploaded\"),\$_FILES['ivrfile']['name'])") === 1);
check('the browser-recording message only shows in the fname flow',
	preg_match('/if\s*\(\s*isset\(\$_GET\[\'fname\'\]\)\s*&&\s*\$rname\s*<>\s*\'\'\s*\)/', $body) === 1);

echo $fails === 0 ? "RESULT: all passed\n" : "RESULT: $fails failed\n";
exit($fails === 0 ? 0 : 1);
