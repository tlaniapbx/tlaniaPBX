<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Extensiones y DIDs a granel, validación beta.1 (PY-3):
 *  - tras subir el CSV, la página de resultados no mostraba «Aplicar Cambios» hasta recargar, aunque
 *    la carga marcaba la recarga. pbxlib.js muestra el botón dentro de doready(), que Unpoly solo
 *    ejecuta sobre un elemento «.content» (up.compiler('.content', ...)), y las dos páginas imprimían
 *    los resultados sueltos, sin ese contenedor;
 *  - DIDs a granel avisaba «Fuente de búsqueda CID no agregada, el indice no existe» en cada fila
 *    con la columna cidlookup vacía.
 *
 * La prueba ejecuta page.bulkdids.php y page.bulkextensions.php reales (cada una en un proceso hijo)
 * con un CSV subido y comprueba:
 *  - los resultados salen dentro de un elemento con la clase «content» y la carga marca la recarga;
 *  - cidlookup vacío no da aviso; un índice inexistente sigue avisando y uno existente se asigna
 *    (comportamiento previo);
 *  - el formulario de carga sigue dentro de «.content» (comportamiento previo);
 *  - pbxlib.js sigue mostrando el botón desde doready() sobre «.content» (la causa).
 *
 * Uso: php tests/granel_results_reload_bar_test.php   (termina con 1 ante cualquier FAIL)
 */
error_reporting(E_ALL);

if (getenv('GRANEL_CHILD') !== false) {
	child(getenv('GRANEL_CHILD'));
	exit(0);
}

$root = dirname(__DIR__);
$fails = 0;
function check($name, $ok, $detail = '') { global $fails; echo ($ok ? 'PASS' : 'FAIL').": $name".($ok || $detail === '' ? '' : " -- $detail")."\n"; if (!$ok) $fails++; }

function run_child($module, $csv) {
	global $root;
	$f = tempnam(sys_get_temp_dir(), 'granel_reload');
	file_put_contents($f, $csv);
	$cmd = 'GRANEL_CHILD='.escapeshellarg($module).' GRANEL_ROOT='.escapeshellarg($root).' GRANEL_CSV='.escapeshellarg($f)
		.' '.escapeshellarg(PHP_BINARY).' '.escapeshellarg(__FILE__).' 2>&1';
	$out = (string)shell_exec($cmd);
	unlink($f);
	$p = strrpos($out, "\nRESULT:");
	return $p === false ? array('output' => $out, 'reload' => false, 'error' => 'no result', 'cidlookup' => array())
		: json_decode(substr($out, $p + 8), true);
}
/* ¿el texto $needle queda dentro de un <div class='content'> de $html? */
function inside_content($html, $needle) {
	$doc = new DOMDocument();
	@$doc->loadHTML('<?xml encoding="utf-8"?><body>'.$html.'</body>');
	$xp = new DOMXPath($doc);
	foreach ($xp->query('//*[contains(concat(" ", normalize-space(@class), " "), " content ")]') as $n) {
		if (strpos($n->textContent, $needle) !== false) return true;
	}
	return false;
}

/* DIDs a granel */
$r = run_child('bulkdids', "action,DID,description,destination,cidnum,cidlookup\n"
	."add,5550191,RY-uno,\"app-blackhole,hangup,1\",,\n"
	."add,5550192,RY-dos,\"app-blackhole,hangup,1\",,7\n"
	."add,5550193,RY-tres,\"app-blackhole,hangup,1\",,1\n");
check('bulk DIDs: the page runs to the end', $r['error'] === null, (string)$r['error'].' '.substr($r['output'], 0, 300));
check('bulk DIDs: the upload marks the reload', $r['reload'] === true);
check('bulk DIDs: the results are inside a .content element (where pbxlib shows «Aplicar Cambios»)',
	inside_content($r['output'], 'Fila 2:'), substr($r['output'], 0, 300));
check('bulk DIDs: an empty cidlookup column gives no warning',
	strpos($r['output'], 'Fila 2: 5550191') === false && strpos($r['output'], 'Fila 2: agregado: 5550191') !== false, $r['output']);
check('bulk DIDs: an unknown cidlookup index still warns (previous behaviour)',
	strpos($r['output'], 'Fila 3: 5550192 Fuente de búsqueda CID no agregada') !== false, $r['output']);
check('bulk DIDs: an existing cidlookup index is still assigned (previous behaviour)',
	$r['cidlookup'] === array('1/5550193/'), json_encode($r['cidlookup']));

/* Extensiones a granel: una baja de una extensión que existe */
$r = run_child('bulkextensions', "action,extension\ndel,7391\n");
check('bulk extensions: the page runs to the end', $r['error'] === null, (string)$r['error'].' '.substr($r['output'], 0, 300));
check('bulk extensions: the upload marks the reload', $r['reload'] === true);
check('bulk extensions: the results are inside a .content element (where pbxlib shows «Aplicar Cambios»)',
	inside_content($r['output'], '7391'), substr($r['output'], 0, 300));

/* comportamiento previo: el formulario de carga sigue dentro de .content */
foreach (array('bulkdids', 'bulkextensions') as $m) {
	$src = file_get_contents("$root/$m/page.$m.php");
	check("$m: the upload form page still opens a .content element", strpos($src, "<div class='content'>") !== false);
}

/* la causa: el botón se muestra desde doready(), que Unpoly ejecuta sobre .content */
$js = file_get_contents("$root/framework/amp_conf/htdocs/admin/assets/js/pbxlib.js");
check('pbxlib.js shows the reload button from doready() on .content elements',
	preg_match("/function doready\(\)\s*\{.*?if \(ipbx\.conf\.reload_needed\)\s*\{\s*toggle_reload_button\('show'\);/s", $js) === 1
	&& preg_match("/up\.compiler\('\.content',\s*function\s*\([^)]*\)\s*\{\s*doready\(\);/", $js) === 1);

echo $fails === 0 ? "RESULT: all passed\n" : "RESULT: $fails failed\n";
exit($fails === 0 ? 0 : 1);

/* ---- proceso hijo: la página real con dobles mínimos ---- */
function child($module) {
	global $reload, $users, $cidl;
	$root = getenv('GRANEL_ROOT');
	define('TLANIAPBX_IS_AUTH', true);
	define('MODULE_STATUS_ENABLED', 2);
	$GLOBALS['reload'] = false;
	$GLOBALS['cidl'] = array();
	$GLOBALS['users'] = array('7391' => true);
	function __($s) {
		static $po = null;
		if ($po === null) {
			$po = array();
			$root = getenv('GRANEL_ROOT');
			foreach (array(getenv('GRANEL_CHILD'), 'amp') as $d) {
				$f = $d === 'amp' ? "$root/framework/amp_conf/htdocs/admin/i18n/es_ES/LC_MESSAGES/amp.po" : "$root/$d/i18n/es_ES/LC_MESSAGES/$d.po";
				preg_match_all('/^msgid "(.*)"\nmsgstr "(.+)"$/m', file_get_contents($f), $m, PREG_SET_ORDER);
				foreach ($m as $e) { if (!isset($po[stripcslashes($e[1])])) $po[stripcslashes($e[1])] = stripcslashes($e[2]); }
			}
		}
		return isset($po[$s]) ? $po[$s] : $s;
	}
	function _dgettext($d, $s) { return __($s); }
	function needreload() { $GLOBALS['reload'] = true; }
	function checkRange($e) { return true; }
	function sql($q) { return true; }
	class StubUser { function checkSection($s) { return true; } }
	$_SESSION = array('AMP_user' => new StubUser());
	// DIDs
	function module_getinfo() { return array('cidlookup' => array('status' => MODULE_STATUS_ENABLED)); }
	function core_did_get($did, $cid) { return array(); }
	function core_did_add($incoming, $target = false) { return true; }
	function core_did_del($did, $cid) { }
	function framework_identify_destinations($dest, $h = false) { $o = array(); foreach ((array)$dest as $d) $o[$d] = array('x' => array('description' => 'x')); return $o; }
	// extensiones
	function core_users_get($e) { return isset($GLOBALS['users'][$e]) ? array('extension' => $e) : array(); }
	function core_devices_get($e) { return isset($GLOBALS['users'][$e]) ? array('id' => $e) : array(); }
	function core_users_del($e) { unset($GLOBALS['users'][$e]); }
	function core_devices_del($e) { }
	function core_users_cleanastdb($e) { }

	// bulkdids.inc.php carga modules/cidlookup/functions.inc.php relativo al directorio actual
	$tmp = sys_get_temp_dir().'/granel_reload_'.getmypid();
	@mkdir("$tmp/modules/cidlookup", 0700, true);
	file_put_contents("$tmp/modules/cidlookup/functions.inc.php", '<?php
		function cidlookup_get($id) { return $id === "1" ? array("cidlookup_id" => 1) : false; }
		function cidlookup_did_add($id, $did, $cid) { $GLOBALS["cidl"][] = "$id/$did/$cid"; }
		function cidlookup_did_del($did, $cid) { }');
	chdir($tmp);
	$_REQUEST = array('csv_type' => 'input');
	$_FILES = array('csvFile' => array('tmp_name' => getenv('GRANEL_CSV')));
	$error = null;
	ob_start();
	try {
		include "$root/$module/page.$module.php";
	} catch (Throwable $e) {
		$error = get_class($e).': '.$e->getMessage();
	}
	$out = ob_get_clean();
	exec('rm -rf '.escapeshellarg($tmp));
	echo "\nRESULT:".json_encode(array('output' => $out, 'reload' => $GLOBALS['reload'], 'error' => $error, 'cidlookup' => $GLOBALS['cidl']));
}
