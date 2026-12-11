<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Aserciones de regresión de las correcciones de auditoría de páginas de nivel 3 en los módulos phpagiconf y
 * asternicivr:
 *
 *   H1  phpagiconf: el guardado desde la GUI borraba las credenciales AMI almacenadas porque el formulario
 *       nunca enviaba un valor asmanager (preg_split('#/#','') -> asman_user /
 *       asman_secret escritos como '', y luego phpagi.conf se regeneraba con credenciales
 *       AMI vacías). Corregido (a) restaurando los campos de formulario usuario/secreto
 *       y (b) haciendo que phpagiconf_update() conserve los valores almacenados siempre que
 *       la cadena combinada entrante esté vacía o sea parcial.
 *   M2  phpagiconf: interpolación sin entrecomillar de $p_id / $p_asman_port en el CRUD
 *       movida a marcadores ? + manejo de IsError (patrón F4-A/F4-B).
 *   H3  asternicivr: page.asternic.php llamaba a asternicivr_get_details(), una
 *       función eliminada en upstream junto con la tabla asternicivr_options
 *       cuando el ajuste pasó a Advanced Settings (IVR_REGISTER_OPTIONS_
 *       ASTERNIC) -> fatal de PHP 8 en ?display=asternic. El formulario muerto (cuyo
 *       procesador de guardado también desapareció) se reemplaza por un aviso
 *       de administrador explícito y escapado + return.
 *   L4  página de phpagiconf: form_action_bar($extdisplay) sobre una variable sin definir ->
 *       $extdisplay ?? ''; se eliminó el echo de REQUEST_URI de asternic junto con el formulario.
 *
 * Las páginas necesitan un bootstrap completo de TlaniaPBX, así que las formas corregidas se fijan
 * a nivel de código fuente; el CRUD de phpagiconf se carga con una BD simulada y
 * se ejercita directamente (fusión que conserva lo almacenado, enlace con ?, valores por defecto de add()).
 *
 * Uso: php framework/tests/tier_wave_pages_fixes_test.php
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

/* ---- H3: la página de asternicivr ya no llama al getter eliminado ---- */
$ast = src('asternicivr/page.asternic.php');
check('h3: page.asternic.php has no asternicivr_get_details() call left',
	strpos($ast, 'asternicivr_get_details') === false);
check('h3: page degrades to an explicit admin notice and returns',
	strpos($ast, 'Functionality unavailable') !== false
	&& strpos($ast, 'IVR_REGISTER_OPTIONS_ASTERNIC') !== false
	&& strpos($ast, 'return;') !== false);
check('h3: auth guard still the first statement of the page',
	strpos($ast, "if (!defined('TLANIAPBX_IS_AUTH'))") !== false
	&& strpos($ast, 'asternicivr_get_details') === false);
/* L4b: el formulario muerto desapareció junto con su echo de REQUEST_URI sin escapar */
check('l4: no unescaped $_SERVER[\'REQUEST_URI\'] echo remains in the page',
	strpos($ast, '$_SERVER[\'REQUEST_URI\']') === false);

/* ---- H1: el formulario de phpagiconf incluye los campos de usuario/secreto de AMI ---- */
$page = src('phpagiconf/page.phpagiconf.php');
check('h1: form has the restored asman_user input',
	strpos($page, 'name="asman_user"') !== false);
check('h1: form has the restored asman_secret input',
	strpos($page, 'name="asman_secret"') !== false);
check('h1: page folds the form fields into the combined asmanager value',
	strpos($page, "if (\$asmanager === '' && (\$asman_user !== '' || \$asman_secret !== ''))") !== false
	&& strpos($page, "\$asmanager = \$asman_user.'/'.\$asman_secret;") !== false);

/* ---- H1b: phpagiconf_update nunca borra las credenciales AMI almacenadas ---- */
$upd = func_src('phpagiconf/functions.inc.php', 'phpagiconf_update');
check('h1b: phpagiconf_update found in source', $upd !== null);
if ($upd !== null) {
	$guard = strpos($upd, "if (\$p_asmanager !== '')");
	$split = strpos($upd, "preg_split('#/#', \$p_asmanager, 2)");
	check('h1b: preg_split only runs behind an explicit non-empty guard (no split-on-empty path)',
		$guard !== false && $split !== false && $guard < $split);
	check('h1b: keep-stored-values logic reads the current row via phpagiconf_get()',
		strpos($upd, 'phpagiconf_get()') !== false
		&& strpos($upd, '$current[\'asman_user\']') !== false
		&& strpos($upd, '$current[\'asman_secret\']') !== false);
}

/* ---- M2: CRUD de phpagiconf totalmente parametrizado ---- */
check('m2: update binds asman_port and phpagiid with ? placeholders',
	$upd !== null
	&& strpos($upd, 'asman_port = ?') !== false
	&& strpos($upd, 'WHERE phpagiid = ?') !== false);
check('m2: update no longer interpolates $p_asman_port / $p_id into SQL',
	$upd !== null
	&& strpos($upd, 'asman_port=$p_asman_port') === false
	&& strpos($upd, 'phpagiid=$p_id') === false);
$add = func_src('phpagiconf/functions.inc.php', 'phpagiconf_add');
check('m2: phpagiconf_add found in source', $add !== null);
if ($add !== null) {
	check('m2: add uses 14 ? placeholders instead of interpolated values',
		strpos($add, 'VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)') !== false
		&& strpos($add, 'VALUES ($p_debug') === false);
	check('m2: add guards its preg_split and the AMPMGR* fallback reads',
		strpos($add, '!empty($p_asmanager)') !== false
		&& strpos($add, "preg_split('#/#', \$p_asmanager, 2)") !== false
		&& strpos($add, 'isset($parts[1]') !== false
		&& strpos($add, 'isset($amp_conf[\'AMPMGRUSER\']') !== false);
}
check('m2: both CRUD helpers go through $db->query with IsError handling',
	$upd !== null && $add !== null
	&& strpos($upd, '$db->query(') !== false && strpos($upd, 'IsError') !== false && strpos($upd, 'die_tlaniapbx') !== false
	&& strpos($add, '$db->query(') !== false && strpos($add, 'IsError') !== false && strpos($add, 'die_tlaniapbx') !== false);

/* ---- L4a: la página de phpagiconf define un valor por defecto para $extdisplay ---- */
check('l4: form_action_bar receives a defaulted $extdisplay',
	strpos($page, 'form_action_bar($extdisplay ?? \'\')') !== false);

/* ---- comportamiento: ejercitar el CRUD mediante una BD simulada ---- */
class twp_stub_db {
	public $queries = array();
	public $row = array('asman_user' => 'storeduser', 'asman_secret' => 'storedsecret');
	public function getRow($sql, $fetchmode = null) { $this->queries[] = array('getRow', $sql); return $this->row; }
	public function query($sql, $params = array()) { $this->queries[] = array('query', $sql, $params); return null; }
	public function IsError($obj) { return false; }
}
$db = new twp_stub_db();
$amp_conf = array('AMPDBUSER' => 'ampuser', 'AMPDBPASS' => 'amppass', 'AMPMGRUSER' => 'mgruser', 'AMPMGRPASS' => 'mgrpass');
define('TLANIAPBX_IS_AUTH', true);
if (!defined('DB_FETCHMODE_ASSOC')) {
	define('DB_FETCHMODE_ASSOC', 2);
}
require $root.'/phpagiconf/functions.inc.php';

$update_sql = 'UPDATE phpagiconf SET `debug` = ?, error_handler = ?, err_email = ?, hostname = ?, tempdir = ?, festival_text2wave = ?, asman_server = ?, asman_port = ?, asman_user = ?, asman_secret = ?, cepstral_swift = ?, cepstral_voice = ?, setuid = ?, basedir = ? WHERE phpagiid = ?';

/* orden de columnas del arreglo de parámetros enlazados (índices 8/9 = asman_user/secret, 14 = id) */
$db->queries = array();
phpagiconf_update(1, 0, 1, 'a@b.c', 'host', '/tmp', '/usr/bin/text2wave', 'localhost', 5038, '', '/opt/swift/bin/swift', 'David', 0, '/var/lib/asterisk/agi-bin/');
check('b1: empty asmanager keeps the stored AMI credentials (no wipe)',
	count($db->queries) === 2
	&& $db->queries[0][0] === 'getRow'
	&& $db->queries[1] === array('query', $update_sql,
		array(0, 1, 'a@b.c', 'host', '/tmp', '/usr/bin/text2wave', 'localhost', 5038, 'storeduser', 'storedsecret', '/opt/swift/bin/swift', 'David', 0, '/var/lib/asterisk/agi-bin/', 1)),
	'queries: '.var_export($db->queries, true));

$db->queries = array();
phpagiconf_update(1, 0, 1, 'a@b.c', 'host', '/tmp', '/usr/bin/text2wave', 'localhost', 5038, 'admin/s3cret', '/opt/swift/bin/swift', 'David', 0, '/var/lib/asterisk/agi-bin/');
check('b2: combined "user/secret" from the API module is split and bound',
	count($db->queries) === 2
	&& $db->queries[1][2][8] === 'admin' && $db->queries[1][2][9] === 's3cret');

$db->queries = array();
phpagiconf_update(1, 0, 1, 'a@b.c', 'host', '/tmp', '/usr/bin/text2wave', 'localhost', 5038, 'admin/', '/opt/swift/bin/swift', 'David', 0, '/var/lib/asterisk/agi-bin/');
check('b3: partial "user/" keeps the stored secret instead of writing \'\'',
	count($db->queries) === 2
	&& $db->queries[1][2][8] === 'admin' && $db->queries[1][2][9] === 'storedsecret');

$db->queries = array();
phpagiconf_update(1, 0, 1, 'a@b.c', 'host', '/tmp', '/usr/bin/text2wave', 'localhost', 5038, "x'; DROP TABLE phpagiconf;--/y", '/opt/swift/bin/swift', 'David', 0, '/var/lib/asterisk/agi-bin/');
check('b4: hostile asmanager value stays one bound parameter (CWE-89)',
	count($db->queries) === 2
	&& $db->queries[1][2][8] === "x'; DROP TABLE phpagiconf;--"
	&& substr_count($db->queries[1][1], "'") === 0);

$insert_sql = 'INSERT INTO phpagiconf
(`debug`, error_handler, err_email, hostname, tempdir, festival_text2wave, asman_server, asman_port, asman_user, asman_secret, cepstral_swift, cepstral_voice, setuid, basedir)
VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)';

$db->queries = array();
phpagiconf_add(0, 1, 'a@b.c', 'host', '/tmp', '/usr/bin/text2wave', 'localhost', 5038, '', '/opt/swift/bin/swift', 'David', 0, '/var/lib/asterisk/agi-bin/');
check('b5: add() without asmanager defaults to the AMI manager AMPMGRUSER/AMPMGRPASS (C-17), bound',
	count($db->queries) === 1
	&& $db->queries[1 - 1] === array('query', $insert_sql,
		array(0, 1, 'a@b.c', 'host', '/tmp', '/usr/bin/text2wave', 'localhost', 5038, 'mgruser', 'mgrpass', '/opt/swift/bin/swift', 'David', 0, '/var/lib/asterisk/agi-bin/')),
	'queries: '.var_export($db->queries, true));

$db->queries = array();
phpagiconf_add(0, 1, 'a@b.c', 'host', '/tmp', '/usr/bin/text2wave', 'localhost', 5038, 'plainuser/nopass', '/opt/swift/bin/swift', 'David', 0, '/var/lib/asterisk/agi-bin/');
check('b6: add() with combined "user/secret" splits (limit 2) and binds both parts',
	count($db->queries) === 1
	&& $db->queries[0][2][8] === 'plainuser' && $db->queries[0][2][9] === 'nopass');

/* cada valor de input de phpagiconf se escapa a HTML
 * (valores de BD tras extract(), o la petición cuando no existe fila), y el
 * secreto AMI es un campo de contraseña en lugar de texto claro. */
$pg = file_get_contents($root.'/phpagiconf/page.phpagiconf.php');
check('R9: no raw value="<?php echo $var ?>" left in phpagiconf',
	!preg_match('/value="<\?php echo \$\w+;?\s*\?>"/', $pg));
check('R9: phpagiconf AMI secret is a password input',
	preg_match('/type="password"[^>]*name="asman_secret"/', $pg) === 1);

check('no unexpected PHP diagnostics during the test', $php_messages === 0);

exit($failures === 0 ? 0 : 1);
