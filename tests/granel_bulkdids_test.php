<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * DIDs a granel (recorrido alpha.6, fallas B-004 y B-005):
 *
 *  - B-004: una fila sin DID y con destino «x» creaba una ruta de entrada comodín (sin DID ni
 *    identificador de llamadas: atrapa todas las llamadas entrantes) con un destino que no
 *    existe. Ahora la fila se rechaza con un mensaje: el DID solo puede quedar vacío en una ruta
 *    que filtre por número de identificador de llamadas (cidnum), como documenta la tabla de
 *    columnas, y el destino debe existir en el sistema.
 *  - B-005: «Row 2: Deleted: …» y «Row 3: Unrecognized action…» salían en inglés (texto fijo
 *    sin __()); textos de la tabla de columnas sin traducir y «el Plantilla CSV».
 *
 * La prueba ejecuta page.bulkdids.php real con un CSV subido; core_did_add/core_did_get y
 * framework_identify_destinations() son dobles (destino conocido: app-daynight,0,1; huérfano:
 * ext-group,9999,1). __() traduce con los catálogos es_ES reales del módulo y de amp.po.
 *
 * Uso: php tests/granel_bulkdids_test.php   (termina con código 1 si hay algún FAIL)
 */
error_reporting(E_ALL);
$root = dirname(__DIR__);
$failures = 0;
function check($name, $ok, $detail = '') {
	global $failures;
	echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
	if (!$ok) {
		$failures++;
	}
}
function po_map($file) {
	$map = array();
	$unq = function ($block) {
		$s = '';
		foreach (explode("\n", trim($block)) as $l) {
			$l = trim($l);
			if ($l !== '' && $l[0] === '"') {
				$s .= stripcslashes(substr($l, 1, -1));
			}
		}
		return $s;
	};
	preg_match_all('/^msgid ((?:".*"\n)+)msgstr ((?:".*"(?:\n|$))+)/m', file_get_contents($file), $m, PREG_SET_ORDER);
	foreach ($m as $e) {
		$map[$unq($e[1])] = $unq($e[2]);
	}
	return $map;
}
$PO = po_map("$root/bulkdids/i18n/es_ES/LC_MESSAGES/bulkdids.po");
$AMP = po_map("$root/framework/amp_conf/htdocs/admin/i18n/es_ES/LC_MESSAGES/amp.po");
function __($s) {
	global $PO, $AMP;
	if (isset($PO[$s]) && $PO[$s] !== '') return $PO[$s];
	return (isset($AMP[$s]) && $AMP[$s] !== '') ? $AMP[$s] : $s;
}

/* ---- dobles del entorno de la página ---- */
define('TLANIAPBX_IS_AUTH', true);
define('MODULE_STATUS_ENABLED', 2);
function module_getinfo() { return array(); }
class StubUser { function checkSection($s) { return true; } }
$_SESSION = array('AMP_user' => new StubUser());
$routes = array();     // "did/cid" => destination
$deleted = array();
function needreload() { }
function core_did_get($did, $cid) { global $routes; return isset($routes["$did/$cid"]) ? array('extension' => $did, 'cidnum' => $cid) : array(); }
function core_did_del($did, $cid) { global $routes, $deleted; unset($routes["$did/$cid"]); $deleted[] = "$did/$cid"; }
function core_did_add($incoming, $target = false) {
	global $routes;
	$key = $incoming['extension'].'/'.(isset($incoming['cidnum']) ? $incoming['cidnum'] : '');
	if (isset($routes[$key])) return false;
	$routes[$key] = $target;
	return true;
}
function framework_identify_destinations($dest, $module_hash = false) {
	$known = array('app-daynight,0,1' => array('daynight' => array('description' => 'Day/Night (0)')),
		'ext-group,9999,1' => array('ringgroups' => array()));
	$out = array();
	foreach ((array)$dest as $d) {
		$out[$d] = isset($known[$d]) ? $known[$d] : false;
	}
	return $out;
}

$problems = array();
set_error_handler(function ($no, $str, $file, $line) use (&$problems) {
	if (strpos($file, '/bulkdids/') !== false) {
		$problems[] = "$str (".basename($file).":$line)";
	}
	return true;
});

$routes = array('5559999/' => 'app-daynight,0,1');
$csv = tempnam(sys_get_temp_dir(), 'granel_dids');
file_put_contents($csv, "action,DID,description,destination,cidnum\n"
	."add,,Comodin,x,\n"                                   // fila 2: sin DID ni CID, destino inexistente
	."add,5551000,Principal,x,\n"                          // fila 3: destino con formato inválido
	."add,5551001,Ventas,\"app-foo,1,1\",\n"               // fila 4: destino desconocido
	."add,5551002,Soporte,\"ext-group,9999,1\",\n"         // fila 5: destino huérfano (objeto borrado)
	."add,5551003,Sin destino,,\n"                         // fila 6: sin destino
	."add,55a1004,Letras,\"app-daynight,0,1\",\n"          // fila 7: DID con caracteres no válidos
	."add,5551005,Valida,\"app-daynight,0,1\",\n"          // fila 8: válida
	."add,,Por CID,\"app-daynight,0,1\",5550000\n"         // fila 9: ruta solo por CID (válida)
	."add,_55XX,Patron,\"app-daynight,0,1\",\n"            // fila 10: patrón de marcado (válida)
	."del,5559999,,,\n"                                    // fila 11: borrar
	."bogus,5551006,,,\n");                                // fila 12: acción desconocida
$_REQUEST = array('csv_type' => 'input');
$_FILES = array('csvFile' => array('tmp_name' => $csv));
$exception = null;
ob_start();
try {
	include $root.'/bulkdids/page.bulkdids.php';
} catch (Throwable $e) {
	$exception = get_class($e).': '.$e->getMessage();
}
$out = ob_get_clean();
unlink($csv);
restore_error_handler();

check('the page runs to the end', $exception === null, (string)$exception);
check('B-004: a row without DID nor caller ID is rejected (no catch-all route)',
	!isset($routes['/']) && strpos($out, 'Fila 2: DID vacío') !== false, $out);
check('B-004: a destination that is not context,exten,priority is rejected',
	!isset($routes['5551000/']) && strpos($out, 'Fila 3: El destino «x» no existe en este sistema.') !== false, $out);
check('B-004: an unknown destination is rejected',
	!isset($routes['5551001/']) && strpos($out, 'Fila 4: El destino «app-foo,1,1» no existe en este sistema.') !== false, $out);
check('B-004: a destination whose object was deleted is rejected',
	!isset($routes['5551002/']) && strpos($out, 'Fila 5: El destino «ext-group,9999,1» no existe en este sistema.') !== false, $out);
check('B-004: a row without destination is rejected',
	!isset($routes['5551003/']) && strpos($out, 'Fila 6: Falta el destino') !== false, $out);
check('B-004: a DID with invalid characters is rejected',
	!isset($routes['55a1004/']) && strpos($out, 'Fila 7: DID «55a1004» no válido') !== false, $out);
check('valid row is added with its destination',
	isset($routes['5551005/']) && $routes['5551005/'] === 'app-daynight,0,1' && strpos($out, 'Fila 8: agregado: 5551005') !== false, $out);
check('previous behavior: a caller-ID-only route (empty DID) is still added',
	isset($routes['/5550000']) && strpos($out, 'Fila 9: agregado:') !== false, $out);
check('previous behavior: a dial pattern DID is still added', isset($routes['_55XX/']), json_encode($routes));
check('B-005: delete is reported in Spanish',
	in_array('5559999/', $deleted, true) && strpos($out, 'Fila 11: eliminado: 5559999') !== false, $out);
check('B-005: unknown action is reported in Spanish',
	strpos($out, 'Fila 12: acción no reconocida') !== false, $out);
check('B-005: no English row messages left', !preg_match('/\bRow \d/', $out), $out);
check('no PHP warnings from the module', !$problems, implode("\n  ", array_slice($problems, 0, 8)));

/* B-005: textos de la tabla de columnas y del párrafo inicial */
$tr = function ($s) use ($PO, $AMP) { return isset($PO[$s]) && $PO[$s] !== '' ? $PO[$s] : (isset($AMP[$s]) ? $AMP[$s] : ''); };
$missing = array();
$fh = fopen("$root/bulkdids/table.csv", 'r');
while (($row = fgetcsv($fh, 0, ',', '"', '\\')) !== false) {
	// columnas «Detalles del campo» (3) y descripción (4), y la de valores permitidos (2) si es texto
	foreach (array(2, 3, 4) as $i) {
		if (isset($row[$i]) && preg_match('/[A-Z]|\bto\b|\bor\b/', $row[$i]) && $row[$i] !== 'CHECKED' && $tr($row[$i]) === '') {
			$missing[] = $row[$i];
		}
	}
}
fclose($fh);
check('B-005: every text of the column table has a Spanish translation', !$missing, implode(' | ', $missing));
$blurb = sprintf($tr('Start by downloading the %s (right-click > save as) or clicking the Export DIDs button.'), $tr('Template CSV file'));
check('B-005: the opening paragraph agrees in gender ("el archivo de plantilla CSV")',
	stripos($blurb, 'el Plantilla') === false && strpos($blurb, 'archivo de plantilla CSV') !== false, $blurb);
check('B-005: "Access denied" text goes through the catalog',
	strpos(file_get_contents("$root/bulkdids/page.bulkdids.php"), '"<h3>Access denied due to Administrator restrictions</h3>"') === false);
$msgfmt = trim((string)shell_exec('command -v msgfmt'));
if ($msgfmt === '') {
	echo "SKIP: msgfmt not installed\n";
} else {
	exec(escapeshellarg($msgfmt).' -c -o /dev/null '.escapeshellarg("$root/bulkdids/i18n/es_ES/LC_MESSAGES/bulkdids.po").' 2>&1', $o, $rc);
	check('bulkdids.po compiles with msgfmt -c', $rc === 0, implode("\n", $o));
}

echo $failures ? "FAILED: $failures\n" : "ALL PASS\n";
exit($failures ? 1 : 0);
