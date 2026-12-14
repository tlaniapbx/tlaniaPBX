<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Aserciones de regresión de las correcciones de auditoría de customerdb/inventorydb de nivel 3:
 *
 *  ALTA  - llamadas a drawListMenu() remapeadas a la firma modernizada del framework
 *           drawListMenu($results, $type, $dispnum, $extdisplay)
 *           (functions.inc.php del framework), eliminando el argumento heredado $skip
 *           que desplazaba todos los parámetros, dejaba $skip sin definir,
 *           suprimía el botón Add y rompía todos los enlaces de rnav.
 *  MEDIA - extract($_REQUEST) eliminado de ambas páginas; las variables de la petición
 *           que usan las páginas (extdisplay incluida) se definen
 *           explícitamente mediante ternarios con isset().
 *  MEDIA - cada consulta CRUD en functions.inc.php de customerdb/inventorydb está
 *           parametrizada (marcadores ? + parámetros enlazados, IsError ->
 *           die_tlaniapbx), igual que el patrón F4-A/F4-B de ivr.
 *  BAJA  - las lecturas de $customerInfo/$inventoryInfo con fila nula reciben valores ?? por defecto,
 *           y el nombre impreso / la URL del enlace de borrado pasan por
 *           htmlspecialchars(..., ENT_QUOTES).
 *
 * Fijaciones a nivel de código fuente (ayudantes src()/func_src(), estilo de callpath_fixes_test.php)
 * más ejecuciones de ayudantes con $db simulado que demuestran que las funciones CRUD enlazan los valores
 * en lugar de interpolarlos.
 *
 * Uso: php framework/tests/customerdb_inventorydb_fixes_test.php
 * Imprime una línea PASS/FAIL por cada aserción; termina con código 1 si alguna falla.
 */

error_reporting(E_ALL);
$php_messages = 0;
set_error_handler(function ($errno, $errstr, $errfile, $errline) {
	if (!(error_reporting() & $errno)) {
		return false;
	}
	$GLOBALS['php_messages']++;
	fwrite(STDERR, "PHP message: $errstr at $errfile:$errline\n");
	return true;
});

$failures = 0;
function check($name, $ok, $detail = '') {
	global $failures;
	echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
	if (!$ok) {
		$failures++;
	}
}

$root = dirname(__DIR__, 2);

$sq = chr(39); // single quote

function src($rel) {
	global $root;
	static $cache = array();
	if (!isset($cache[$rel])) {
		$cache[$rel] = file_get_contents($root.'/'.$rel);
		if ($cache[$rel] === false) {
			fwrite(STDERR, "cannot read $rel\n");
			exit(2);
		}
	}
	return $cache[$rel];
}

/* extrae el cuerpo de una función de nivel superior ('}' en la columna 0 la termina: estilo de módulo) */
function func_src($rel, $func) {
	$src = src($rel);
	if (!preg_match('/function\s+'.preg_quote($func, '/').'\s*\(/', $src, $m, PREG_OFFSET_CAPTURE)) {
		return null;
	}
	$end = strpos($src, "\n}", $m[0][1]);
	return $end === false ? null : substr($src, $m[0][1], $end - $m[0][1] + 2);
}

/* ---- ALTA: drawListMenu remapeado a la aridad de la nueva firma ---- */
$cpage = src('customerdb/page.customerdb.php');
$ipage = src('inventorydb/page.inventorydb.php');

check('t3: customerdb calls drawListMenu with the new-signature 4-arg form (no $skip)',
	strpos($cpage, 'drawListMenu($customers, $type, $dispnum, $extdisplay)') !== false);
check('t3: customerdb legacy shifted-arg call and $skip gone entirely',
	strpos($cpage, 'drawListMenu($customers, $skip') === false
	&& strpos($cpage, '$skip') === false);
check('t3: inventorydb calls drawListMenu with the new-signature 4-arg form (no $skip)',
	strpos($ipage, 'drawListMenu($inventorys, $type, $dispnum, $extdisplay)') !== false);
check('t3: inventorydb legacy shifted-arg call and $skip gone entirely',
	strpos($ipage, 'drawListMenu($inventorys, $skip') === false
	&& strpos($ipage, '$skip') === false);

/* ---- MEDIA: extract($_REQUEST) eliminado, variables definidas explícitamente ---- */
$ext_def = '$extdisplay = isset($_REQUEST['.$sq.'extdisplay'.$sq.'])?$_REQUEST['.$sq.'extdisplay'.$sq.']:'.$sq.$sq.';';
check('t3: extract($_REQUEST) gone from the customerdb page',
	strpos($cpage, 'extract($_REQUEST') === false);
check('t3: extract($_REQUEST) gone from the inventorydb page',
	strpos($ipage, 'extract($_REQUEST') === false);
check('t3: customerdb defines $extdisplay explicitly (previously extract-only)',
	strpos($cpage, $ext_def) !== false);
check('t3: inventorydb still defines $extdisplay explicitly',
	strpos($ipage, $ext_def) !== false);

/* ---- MEDIA: consultas CRUD parametrizadas (estilo F4-A) ---- */
$crud = array(
	array('customerdb/functions.inc.php', 'customerdb_get',   1),
	array('customerdb/functions.inc.php', 'customerdb_add',  15),
	array('customerdb/functions.inc.php', 'customerdb_del',   1),
	array('customerdb/functions.inc.php', 'customerdb_edit', 30), // 15 actualizaciones x 2 marcas
	array('inventorydb/functions.inc.php', 'inventorydb_get',  1),
	array('inventorydb/functions.inc.php', 'inventorydb_add', 18),
	array('inventorydb/functions.inc.php', 'inventorydb_del',  1),
	array('inventorydb/functions.inc.php', 'inventorydb_edit', 36), // 18 actualizaciones x 2 marcas
);
foreach ($crud as $spec) {
	list($rel, $func, $want_marks) = $spec;
	$f = func_src($rel, $func);
	check("t3: $func found in source", $f !== null);
	if ($f === null) {
		continue;
	}
	$marks = 0;
	foreach (preg_match_all('/(?:\'[^\']*\'|"[^"]*")/', $f, $strs) ? $strs[0] : array() as $s) {
		$marks += substr_count($s, '?');
	}
	check("t3: $func carries exactly $want_marks ? placeholders in its SQL (found $marks)",
		$marks === $want_marks);
	check("t3: $func keeps no quoted-variable SQL interpolation",
		strpos($f, $sq.'$') === false && strpos($f, '"$') === false);
	check("t3: $func binds params through the db call and dies on DB errors",
		preg_match('/\$db->(?:query|getRow|getAll)\(\$sql, array\(/', $f) === 1
		&& strpos($f, 'IsError') !== false
		&& strpos($f, 'die_tlaniapbx(') !== false);
}

/* ---- BAJA: guardas de fila nula + htmlspecialchars en valores impresos ---- */
$name_guard = '$customerInfo['.$sq.'name'.$sq.'] ?? '.$sq.$sq;
$pw_guard = '$customerInfo['.$sq.'password'.$sq.'] ?? '.$sq.$sq;
check('t3: customerdb guards all 15 null-row reads with ?? defaults',
	substr_count($cpage, '] ?? '.$sq.$sq) === 15
	&& strpos($cpage, $name_guard) !== false
	&& strpos($cpage, $pw_guard) !== false);
$emp_guard = '$inventoryInfo['.$sq.'empname'.$sq.'] ?? '.$sq.$sq;
$phpass_guard = '$inventoryInfo['.$sq.'phpassword'.$sq.'] ?? '.$sq.$sq;
check('t3: inventorydb guards all 18 null-row reads with ?? defaults',
	substr_count($ipage, '] ?? '.$sq.$sq) === 18
	&& strpos($ipage, $emp_guard) !== false
	&& strpos($ipage, $phpass_guard) !== false);
check('t3: customerdb escapes the echoed name and delete URL',
	strpos($cpage, 'htmlspecialchars($name, ENT_QUOTES)') !== false
	&& strpos($cpage, 'htmlspecialchars($delURL, ENT_QUOTES)') !== false);
check('t3: inventorydb escapes the echoed name and delete URL',
	strpos($ipage, 'htmlspecialchars($empname, ENT_QUOTES)') !== false
	&& strpos($ipage, 'htmlspecialchars($delURL, ENT_QUOTES)') !== false);

/* ---- ayudantes: capturar SQL + parámetros enlazados mediante un $db simulado ---- */
if (!defined('DB_FETCHMODE_ASSOC')) {
	define('DB_FETCHMODE_ASSOC', 2);
}
if (!function_exists('sql')) {
	function sql($sql, $type = 'query', $fetchmode = null) {
		global $db;
		return $db->$type($sql, $fetchmode);
	}
}
class t3_stub_db {
	public $queries = array();
	public function query($sql, $params = array()) { $this->queries[] = array('query', $sql, $params); return null; }
	public function getRow($sql, $params = array(), $fetchmode = null) { $this->queries[] = array('getRow', $sql, $params); return array(); }
	public function getAll($sql, $params = array(), $fetchmode = null) { $this->queries[] = array('getAll', $sql, $params); return array(); }
	public function IsError($obj) { return false; }
}
$db = new t3_stub_db();
require $root.'/customerdb/functions.inc.php';
require $root.'/inventorydb/functions.inc.php';

$evil = "7'; DROP TABLE customerdb; --";

$db->queries = array();
customerdb_del($evil);
check('t3 (helper): customerdb_del binds the id instead of interpolating it',
	count($db->queries) === 1
	&& $db->queries[0] === array('query', 'DELETE FROM customerdb where id=?', array($evil)));

$db->queries = array();
$row = customerdb_get($evil);
check('t3 (helper): customerdb_get binds the id and still returns the row',
	count($db->queries) === 1
	&& $db->queries[0] === array('getRow', 'SELECT * FROM customerdb where id=?', array($evil))
	&& $row === array());

$db->queries = array();
customerdb_add("O''Brien, Jr.", $sq, 'a2', '&<city>', 'LA', '70118', '100', '200', 'PAP2', '10.0.0.5', 'SN1', 'AC1', 'a@b.c', 'u1', 'p'.$sq.'w');
check('t3 (helper): customerdb_add binds all 15 values, quotes stay data',
	count($db->queries) === 1
	&& $db->queries[0][1] === 'INSERT INTO customerdb (name, addr1, addr2, city, state, zip, sip, did, device, ip, serial, account, email, username, password) values (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
	&& $db->queries[0][2] === array("O''Brien, Jr.", $sq, 'a2', '&<city>', 'LA', '70118', '100', '200', 'PAP2', '10.0.0.5', 'SN1', 'AC1', 'a@b.c', 'u1', "p'w"));

$db->queries = array();
customerdb_edit(7, "O'Brien, Jr.", 'a1', 'a2', 'City', 'LA', '70118', '100', '200', 'PAP2', '10.0.0.5', 'SN1', 'AC1', 'a@b.c', 'u1', "p'w");
check('t3 (helper): customerdb_edit binds every column update (15 statements)',
	count($db->queries) === 15
	&& $db->queries[0] === array('query', 'UPDATE customerdb set name=? where id=?', array("O'Brien, Jr.", 7))
	&& $db->queries[14] === array('query', 'UPDATE customerdb set password=? where id=?', array("p'w", 7)));

$db->queries = array();
inventorydb_add('E1', "O'Brien", 'B1', '2', 'R3', 'S4', 'C5', 'D6', '200', "u'; --", "p'w", 'AA:BB', 'SN1', 'PAP2', '2024-01-01', '10.0.0.9', 'PBX1', '&<extra>');
$inv_add_sql = 'INSERT INTO inventorydb(empnum, empname, building, floor, room, section,'
	.'cubicle, desk, exten, phusername, phpassword, mac, serial, device,'
	.'distdate, ip, pbxbox, extrainfo)'
	.'VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)';
check('t3 (helper): inventorydb_add binds all 18 values, quotes stay data',
	count($db->queries) === 1
	&& $db->queries[0][1] === $inv_add_sql
	&& $db->queries[0][2] === array('E1', "O'Brien", 'B1', '2', 'R3', 'S4', 'C5', 'D6', '200', "u'; --", "p'w", 'AA:BB', 'SN1', 'PAP2', '2024-01-01', '10.0.0.9', 'PBX1', '&<extra>'));

$db->queries = array();
inventorydb_del($evil);
check('t3 (helper): inventorydb_del binds the id instead of interpolating it',
	count($db->queries) === 1
	&& $db->queries[0] === array('query', 'DELETE FROM inventorydb where id=?', array($evil)));

check('no unexpected PHP diagnostics during the test', $php_messages === 0);

exit($failures === 0 ? 0 : 1);
