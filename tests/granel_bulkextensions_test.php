<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Extensiones a granel (recorrido alpha.6, fallas B-001, B-002 y B-005):
 *
 *  - B-001: un CSV con acción add sin columnas opcionales (por ejemplo ringtimer) llegaba a
 *    core_users_add() con ringtimer vacío y MariaDB en modo estricto lo rechazaba
 *    («Incorrect integer value '' for column ringtimer»): pantalla FATAL ERROR con la consulta.
 *    Sin callwaiting ni pinless, core_users_add() además imprimía
 *    «ERROR: this state should not exist» (B-003, lado de quien llama).
 *  - B-002: la carga no validaba el número de extensión ni la contraseña (secret): «71x3» y
 *    «12345» se daban de alta aunque la página de Extensiones los rechaza.
 *  - Si core_users_add() rechazaba la fila, el dispositivo se creaba igual (dispositivo sin
 *    usuario) y la fila se informaba como agregada.
 *  - B-005: mensajes de la carga y textos de la tabla de columnas en inglés.
 *
 * La prueba ejecuta page.bulkextensions.php real (cada caso en un proceso hijo, porque la
 * página incluye bulkextensions.inc.php) con un CSV subido. Las funciones de core se sustituyen
 * por dobles que reproducen el contrato de core_users_add() de core/functions.inc.php:
 * extensión solo con dígitos, ringtimer entero (si no, la consulta falla como en MariaDB
 * estricto) y callwaiting/pinless «enabled» o «disabled». __() traduce con los catálogos es_ES
 * reales del módulo y de amp.po, así que la salida se comprueba en español.
 *
 * Uso: php tests/granel_bulkextensions_test.php   (termina con código 1 si hay algún FAIL)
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

/* catálogo .po -> mapa msgid => msgstr (solo entradas simples) */
function po_map($file) {
	$map = array();
	if (!is_file($file)) {
		return $map;
	}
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

$case = isset($argv[1]) ? $argv[1] : null;

if ($case === null) {
	/* ---- padre: un proceso hijo por caso ---- */
	$cases = array(
		'minimal' => array('DEVICE_STRONG_SECRETS' => 1,
			"action,extension,name,tech,devinfo_secret\nadd,7102,Ana,pjsip,Fuerte12ab\n"),
		'empty_optional' => array('DEVICE_STRONG_SECRETS' => 1,
			"action,extension,name,ringtimer,callwaiting,pinless,tech,devinfo_secret\nadd,7104,Ana,,,,pjsip,Fuerte12ab\n"),
		'invalid' => array('DEVICE_STRONG_SECRETS' => 1,
			"action,extension,name,ringtimer,tech,devinfo_secret\n"
			."add,71x3,Uno,0,pjsip,Fuerte12ab\n"
			."add,7105,Dos,0,pjsip,12345\n"
			."add,7106,Tres,0,pjsip,\n"
			."add,7107,Cuatro,abc,pjsip,Fuerte12ab\n"
			."add,7108,Cinco,0,pjsip,Fuerte12ab\n"),
		'weak_allowed' => array('DEVICE_STRONG_SECRETS' => 0,
			"action,extension,name,tech,devinfo_secret\nadd,7109,Seis,pjsip,12345\n"),
		'edit_same_secret' => array('DEVICE_STRONG_SECRETS' => 1,
			"action,extension,name,tech,devinfo_secret\nedit,7110,Siete,pjsip,abc\nedit,7111,Ocho,pjsip,xyz\n"),
		'users_add_refused' => array('DEVICE_STRONG_SECRETS' => 1,
			"action,extension,name,sipname,tech,devinfo_secret\nadd,7112,Nueve,taken,pjsip,Fuerte12ab\n"),
		'del_and_unknown' => array('DEVICE_STRONG_SECRETS' => 1,
			"action,extension\ndel,7113\nbogus,7114\n"),
	);
	$results = array();
	foreach ($cases as $name => $spec) {
		$dir = sys_get_temp_dir().'/granel_bulkext_'.getmypid();
		@mkdir($dir);
		$csv = "$dir/$name.csv";
		file_put_contents($csv, $spec[0]);
		$cmd = 'BULK_ROOT='.escapeshellarg($root).' BULK_CSV='.escapeshellarg($csv)
			.' BULK_STRONG='.(int)$spec['DEVICE_STRONG_SECRETS'].' '
			.escapeshellarg(PHP_BINARY).' -d error_reporting=-1 -d display_errors=1 '
			.escapeshellarg(__FILE__).' '.escapeshellarg($name).' 2>&1';
		$out = (string)shell_exec($cmd);
		unlink($csv);
		@rmdir($dir);
		$p = strrpos($out, "\nRESULT:");
		$results[$name] = $p === false ? null : json_decode(substr($out, $p + 8), true);
		if ($results[$name] === null) {
			check("$name: page ran to the end", false, substr($out, -600));
			$results[$name] = array('output' => $out, 'users' => array(), 'devices' => array(), 'exception' => 'no result', 'problems' => array());
		}
	}

	$r = $results['minimal'];
	check('B-001: CSV without optional columns does not end in an SQL error', $r['exception'] === null, (string)$r['exception']);
	check('B-001: the user is created with ring time 0, call waiting enabled and pinless disabled',
		isset($r['users']['7102']) && $r['users']['7102']['ringtimer'] === '0'
		&& $r['users']['7102']['callwaiting'] === 'enabled' && $r['users']['7102']['pinless'] === 'disabled',
		json_encode($r['users']));
	check('B-001: the device is created for the user', isset($r['devices']['7102']), json_encode($r['devices']));
	check('B-001: the row is reported as added, in Spanish', strpos($r['output'], 'Fila 2: agregada: 7102') !== false, $r['output']);
	check('B-003 (caller side): no "this state should not exist"', stripos($r['output'], 'state should not exist') === false, $r['output']);
	check('minimal CSV: no PHP warnings', !$r['problems'], implode("\n  ", $r['problems']));

	$r = $results['empty_optional'];
	check('B-001: empty ringtimer/callwaiting/pinless cells take the defaults',
		$r['exception'] === null && isset($r['users']['7104']) && $r['users']['7104']['ringtimer'] === '0'
		&& $r['users']['7104']['callwaiting'] === 'enabled' && $r['users']['7104']['pinless'] === 'disabled',
		(string)$r['exception'].' '.json_encode($r['users']));
	check('B-003 (caller side): empty call waiting/pinless cells do not print the core error',
		stripos($r['output'], 'state should not exist') === false, $r['output']);

	$r = $results['invalid'];
	check('B-002: no SQL error with invalid rows', $r['exception'] === null, (string)$r['exception']);
	check('B-002: extension 71x3 is rejected, nothing created',
		!isset($r['users']['71x3']) && !isset($r['devices']['71x3'])
		&& strpos($r['output'], 'Fila 2: Extensión «71x3» no válida: use solo dígitos.') !== false,
		$r['output']);
	check('B-002: weak secret 12345 is rejected with the Extensions page message',
		!isset($r['users']['7105']) && !isset($r['devices']['7105'])
		&& strpos($r['output'], 'Fila 3: La contraseña es débil: use al menos seis caracteres, con al menos dos números y dos letras.') !== false,
		$r['output']);
	check('B-002: empty secret is rejected with the Extensions page message',
		!isset($r['users']['7106']) && !isset($r['devices']['7106'])
		&& strpos($r['output'], 'Fila 4: Por favor, introduzca una contraseña para este dispositivo') !== false,
		$r['output']);
	check('B-002: non-numeric ring time is rejected',
		!isset($r['users']['7107']) && strpos($r['output'], 'Fila 5: Tiempo de timbre «abc» no válido: use un número de segundos de 0 a 120.') !== false,
		$r['output']);
	check('B-002: the valid row in the same file is still added',
		isset($r['users']['7108'], $r['devices']['7108']) && strpos($r['output'], 'Fila 6: agregada: 7108') !== false, $r['output']);
	check('B-002: the row number is not repeated in the message', strpos($r['output'], 'Fila: ') === false, $r['output']);

	$r = $results['weak_allowed'];
	check('previous behavior: with strong secrets disabled a weak secret is accepted',
		isset($r['users']['7109'], $r['devices']['7109']), $r['output']);

	$r = $results['edit_same_secret'];
	check('edit keeping the current (weak) secret is accepted, as on the Extensions page',
		isset($r['users']['7110'], $r['devices']['7110']) && strpos($r['output'], 'Fila 2: editada: 7110') !== false, $r['output']);
	check('edit changing to a weak secret is rejected and the existing extension is kept',
		in_array('7111', $r['kept'], true) && !in_array('7111', $r['deleted'], true)
		&& strpos($r['output'], 'Fila 3: La contraseña es débil') !== false, $r['output'].' '.json_encode($r['deleted']));

	$r = $results['users_add_refused'];
	check('core_users_add refusal: no device without user is created',
		!isset($r['devices']['7112']), json_encode($r['devices']));
	check('core_users_add refusal: the row is reported as not added, in Spanish',
		strpos($r['output'], 'Fila 2: no se agregó la extensión 7112.') !== false
		&& strpos($r['output'], 'agregada: 7112') === false, $r['output']);

	$r = $results['del_and_unknown'];
	check('previous behavior: del still deletes and reports in Spanish',
		in_array('7113', $r['deleted'], true) && strpos($r['output'], 'Fila 2: eliminada: 7113') !== false, $r['output']);
	check('previous behavior: unknown action is reported in Spanish',
		strpos($r['output'], 'Fila 3: acción no reconocida') !== false, $r['output']);

	/* B-005: textos de la tabla de columnas y mensajes en el catálogo es_ES */
	$po = po_map("$root/bulkextensions/i18n/es_ES/LC_MESSAGES/bulkextensions.po");
	$amp = po_map("$root/framework/amp_conf/htdocs/admin/i18n/es_ES/LC_MESSAGES/amp.po");
	$tr = function ($s) use ($po, $amp) { return isset($po[$s]) && $po[$s] !== '' ? $po[$s] : (isset($amp[$s]) ? $amp[$s] : ''); };
	$named = array('Optional Destinations, Busy (Extensions page)', 'Voicemail Password', 'Delete Vmail',
		'Text in the format <b>context,exten,priority</b> that is an active dialplan destination on the system',
		'Row %s: Access denied to extension %s. No action performed.');
	foreach ($named as $s) {
		check("B-005: translated: $s", $tr($s) !== '' && $tr($s) !== $s);
	}
	$missing = array();
	$fh = fopen("$root/bulkextensions/table.csv", 'r');
	while (($row = fgetcsv($fh, 0, ',', '"', '\\')) !== false) {
		// columna «En la página de Extensiones» (3) y descripción (4): texto para personas
		foreach (array(3, 4) as $i) {
			if (isset($row[$i]) && preg_match('/[A-Z]/', $row[$i]) && $tr($row[$i]) === '') {
				$missing[] = $row[$i];
			}
		}
	}
	fclose($fh);
	check('B-005: every label and description of the column table has a Spanish translation', !$missing, implode(' | ', $missing));
	check('B-005: no interpolated msgid in the page', strpos(file_get_contents("$root/bulkextensions/page.bulkextensions.php"), '__("Row $k') === false);
	$msgfmt = trim((string)shell_exec('command -v msgfmt'));
	if ($msgfmt === '') {
		echo "SKIP: msgfmt not installed\n";
	} else {
		exec(escapeshellarg($msgfmt).' -c -o /dev/null '.escapeshellarg("$root/bulkextensions/i18n/es_ES/LC_MESSAGES/bulkextensions.po").' 2>&1', $o, $rc);
		check('bulkextensions.po compiles with msgfmt -c', $rc === 0, implode("\n", $o));
	}

	echo $failures ? "FAILED: $failures\n" : "ALL PASS\n";
	exit($failures ? 1 : 0);
}

/* ---- hijo: ejecutar la página con un CSV subido ---- */
$root = getenv('BULK_ROOT');
define('TLANIAPBX_IS_AUTH', true);
$problems = array();
set_error_handler(function ($no, $str, $file, $line) use (&$problems) {
	// solo los avisos de los archivos del módulo
	if (strpos($file, '/bulkextensions/') !== false) {
		$problems[] = "$str (".basename($file).":$line)";
	}
	return true;
});
$PO = po_map("$root/bulkextensions/i18n/es_ES/LC_MESSAGES/bulkextensions.po");
$AMP = po_map("$root/framework/amp_conf/htdocs/admin/i18n/es_ES/LC_MESSAGES/amp.po");
function __($s) {
	global $PO, $AMP;
	if (isset($PO[$s]) && $PO[$s] !== '') return $PO[$s];
	return (isset($AMP[$s]) && $AMP[$s] !== '') ? $AMP[$s] : $s;
}
function _dgettext($d, $s) { return __($s); }

class SqlError extends Exception { }
$users = array();      // extension => vars
$devices = array();    // id => array(tech, secret)
$deleted = array();
$existing = array('7110' => 'abc', '7111' => 'abc', '7113' => 'x');   // extensiones previas y su secret
foreach ($existing as $e => $sec) {
	$users[$e] = array('ringtimer' => '0', 'callwaiting' => 'enabled', 'pinless' => 'disabled');
	$devices[$e] = array('tech' => 'pjsip', 'secret' => $sec);
}
$users_before = $users;
function checkRange($e) { return true; }
function needreload() { }
function sql($q) { return true; }
function core_users_get($e) { global $users; return isset($users[$e]) ? array('extension' => $e) : array(); }
function core_devices_get($e) {
	global $devices;
	return isset($devices[$e]) ? array('id' => $e, 'tech' => $devices[$e]['tech'], 'secret' => $devices[$e]['secret']) : array();
}
function core_users_del($e) { global $users, $deleted; unset($users[$e]); $deleted[] = (string)$e; }
function core_devices_del($e) { global $devices; unset($devices[$e]); }
function core_users_cleanastdb($e) { }
/* contrato de core_users_add() (core/functions.inc.php) */
function core_users_add($vars, $editmode = false) {
	global $users;
	extract($vars);
	if (!ctype_digit((string)$extension)) {
		echo "<script>javascript:alert('Please enter a valid extension number.');</script>";
		return false;
	}
	if (isset($sipname) && $sipname === 'taken') {
		echo "<script>javascript:alert('This sipname: taken is already in use');</script>";
		return false;
	}
	$rt = isset($ringtimer) ? $ringtimer : '';
	if (!is_numeric($rt)) {
		throw new SqlError("Incorrect integer value '$rt' for column `asterisk`.`users`.`ringtimer`");
	}
	if (trim((string)$callwaiting) !== 'enabled' && trim((string)$callwaiting) !== 'disabled') {
		echo "ERROR: this state should not exist<br>";
	}
	if (trim((string)$pinless) !== 'enabled' && trim((string)$pinless) !== 'disabled') {
		echo "ERROR: this state should not exist<br>";
	}
	$users[$extension] = array('ringtimer' => (string)$rt, 'callwaiting' => $callwaiting, 'pinless' => $pinless);
	return true;
}
$added = array();      // cada dispositivo que la página pidió crear: id, tech y dial
function core_devices_add($id, $tech, $dial, $devicetype, $user, $description, $emergency_cid = null, $editmode = false) {
	global $devices, $added;
	if ($tech == '') return true;
	$added[] = array('id' => (string)$id, 'tech' => $tech, 'dial' => $dial);
	// Asterisk 24 no trae chan_sip: core_devices_add() rechaza los dispositivos SIP nuevos
	if (strtolower($tech) == 'sip' && !$editmode) return false;
	$devices[$id] = array('tech' => $tech, 'secret' => isset($_REQUEST['devinfo_secret']) ? $_REQUEST['devinfo_secret'] : '');
	return true;
}

$amp_conf = array('AMPEXTENSIONS' => 'extensions', 'DEVICE_STRONG_SECRETS' => getenv('BULK_STRONG') === '1');
$_REQUEST = array('csv_type' => 'input');
$_FILES = array('csvFile' => array('tmp_name' => getenv('BULK_CSV')));
$exception = null;
ob_start();
try {
	include $root.'/bulkextensions/page.bulkextensions.php';
} catch (Throwable $e) {
	$exception = get_class($e).': '.$e->getMessage();
}
$output = ob_get_clean();
$kept = array_keys(array_intersect_key($users, $users_before));
echo "\nRESULT:".json_encode(array('output' => $output, 'users' => $users, 'devices' => $devices,
	'deleted' => $deleted, 'added' => $added, 'kept' => array_map('strval', $kept), 'exception' => $exception, 'problems' => $problems));
