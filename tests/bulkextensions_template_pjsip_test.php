<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Validación beta.1 (pendientes de Extensiones a granel): la plantilla de ejemplo
 * (bulkextensions/template.csv) daba de alta la extensión 999999 con tech=sip, dial SIP/999999 y
 * la contraseña 1234. En beta.1 Asterisk ya no trae chan_sip y la contraseña fuerte es obligatoria:
 * importar la plantilla tal cual rechazaba la fila por contraseña débil y, con una contraseña
 * fuerte, creaba el usuario sin dispositivo.
 *
 * La prueba carga la plantilla real con page.bulkextensions.php real, usando el arnés de
 * tests/granel_bulkextensions_test.php (proceso hijo con dobles de core que, como core_devices_add()
 * sin chan_sip, rechazan los dispositivos SIP nuevos) y comprueba:
 *  - las filas de ejemplo de 999999 no se rechazan y piden un dispositivo PJSIP marcado como PJSIP/999999;
 *  - ninguna fila de la plantilla usa tech=sip y la tabla de columnas ofrece pjsip;
 *  - comportamiento previo: las filas IAX2 y ZAP y las bajas de la plantilla no cambian.
 *
 * Uso: php tests/bulkextensions_template_pjsip_test.php   (exit 1 ante cualquier FAIL)
 */
$root = dirname(__DIR__);
$fails = 0;
function check($name, $ok, $detail = '') { global $fails; echo ($ok ? 'PASS' : 'FAIL').": $name".($ok || $detail === '' ? '' : " -- $detail")."\n"; if (!$ok) $fails++; }

$template = "$root/bulkextensions/template.csv";
$cmd = 'BULK_ROOT='.escapeshellarg($root).' BULK_CSV='.escapeshellarg($template).' BULK_STRONG=1 '
	.escapeshellarg(PHP_BINARY).' '.escapeshellarg("$root/tests/granel_bulkextensions_test.php").' template 2>&1';
$out = (string)shell_exec($cmd);
$p = strrpos($out, "\nRESULT:");
$r = $p === false ? null : json_decode(substr($out, $p + 8), true);
if (!is_array($r) || !isset($r['added'])) { echo "FAIL: the page did not run the template\n".substr($out, -600)."\n"; exit(1); }
check('the template imports without an exception', $r['exception'] === null, (string)$r['exception']);

$devices_for = function ($id) use ($r) {
	return array_values(array_filter($r['added'], function ($a) use ($id) { return $a['id'] === $id; }));
};
$sample = $devices_for('999999');
check('the sample extension 999999 is added as PJSIP',
	count($sample) > 0 && $sample[0]['tech'] === 'pjsip' && $sample[0]['dial'] === 'PJSIP/999999', json_encode($sample));
// filas 3 (edit) y 8 (add) de la plantilla: la edición crea la extensión y el alta la encuentra ya creada
check('the 999999 rows are not rejected for a weak secret and the extension is created',
	strpos($r['output'], 'editada: 999999') !== false && strpos($r['output'], 'Fila 3: La contraseña es débil') === false
	&& strpos($r['output'], 'Fila 8: La contraseña es débil') === false, strip_tags($r['output']));

// filas de la plantilla, sin las líneas vacías
$rows = array();
$fh = fopen($template, 'r');
$header = fgetcsv($fh, 0, ',', '"', '\\');
while (($row = fgetcsv($fh, 0, ',', '"', '\\')) !== false) {
	if (count($row) > 1 || trim((string)$row[0]) !== '') $rows[] = $row;
}
fclose($fh);
$tech = array_search('tech', $header, true);
$dial = array_search('devinfo_dial', $header, true);
$sip = array();
$by_ext = array();
foreach ($rows as $row) {
	if (isset($row[$tech]) && strtolower($row[$tech]) === 'sip') $sip[] = $row[0].','.$row[1];
	if (isset($row[$tech])) $by_ext[$row[1]][] = $row[$tech].' '.$row[$dial];
}
check('no row of the template uses tech=sip', !$sip, implode(' | ', $sip));

$fh = fopen("$root/bulkextensions/table.csv", 'r');
$values = '';
while (($row = fgetcsv($fh, 0, ',', '"', '\\')) !== false) {
	if ($row[0] === 'tech') $values = $row[2];
}
fclose($fh);
check('the column table lists pjsip as a tech value', in_array('pjsip', array_map('trim', explode(',', $values)), true), $values);

check('previous behavior: the IAX2 and ZAP sample rows keep their tech and dial',
	isset($by_ext['123456'], $by_ext['654321']) && $by_ext['123456'] === array('iax2 IAX2/123456', 'iax2 IAX2/123456')
	&& $by_ext['654321'] === array('zap ZAP/5001', 'zap ZAP/5001'), json_encode($by_ext));
check('previous behavior: the del rows of the template still delete the three sample extensions',
	strpos($r['output'], 'eliminada: 999999') !== false && strpos($r['output'], 'eliminada: 123456') !== false
	&& strpos($r['output'], 'eliminada: 654321') !== false, strip_tags($r['output']));

echo $fails === 0 ? "RESULT: all passed\n" : "RESULT: $fails failed\n";
exit($fails === 0 ? 0 : 1);
