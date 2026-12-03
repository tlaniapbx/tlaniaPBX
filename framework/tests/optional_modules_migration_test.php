<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Prueba de regresión de los defectos de PHP 8 / EL10 / Asterisk 24 hallados al
 * instalar y ejercitar los 18 módulos opcionales (no instalados por defecto)
 * en el laboratorio de ejecución (2026-11-16):
 *
 *  motif          install.php rechazaba AMPDBENGINE=mysqli (el único motor
 *                 desde PEAR DB 1.12): la instalación moría, módulo inutilizable
 *  directory      foreach de install.php sobre un voicemail.conf sin [default];
 *                 el formulario de alta usaba un $dirdefault sin definir; guardar sin
 *                 destino inválido leía $_REQUEST[''] (advertencias)
 *  fax            install.php usaba $set antes de definirlo; version_compare()
 *                 sobre el $version del contexto web sin definir (obsolescencia de PHP 8.1)
 *  superfecta     la instalación hacía chmod() sobre una ruta inexistente; pathinfo() sin
 *                 extensión; la búsqueda de depuración cargaba una copia obsoleta de php-asmanager.php
 *                 encontrada por `find` y pasaba un puerto de proxy vacío a
 *                 fsockopen() (TypeError en PHP 8 = fatal); el AGI moría con un
 *                 TypeError cuando proc_open() fallaba; advertencias de claves nulas/sin definir
 *                 en la búsqueda y en el hook de DID
 *  dahdiconfig    fileowner()/file_get_contents() sobre archivos DAHDI faltantes,
 *                 callback de uksort() que devuelve bool (obsolescencia de PHP 8)
 *  digium_phones  acumuladores de claves sin definir en cada bucle read_*(), falta de
 *                 global $amp_conf, callback de usort() que devuelve bool, lecturas
 *                 crudas de $_REQUEST en la navegación derecha
 *  restart        $tabindex sin definir en la página
 *  dictate        audio-email.pl llamaba a sox con -2/-s, eliminados en SoX 14.4
 *                 (EL9/EL10): el adjunto era el texto de uso de SoX
 *
 * El comportamiento se ejercita con los archivos reales donde cargan de forma independiente
 * (cada caso se ejecuta en su propio hijo php con error_reporting=-1); el resto se
 * fija a nivel de código fuente, como superfecta_fixes_test.php.
 *
 * Uso: php framework/tests/optional_modules_migration_test.php
 *        (OPTMODS_ROOT=<árbol> la ejecuta contra otra copia del código)
 * Imprime una línea PASS/FAIL por cada aserción; termina con código 1 si alguna aserción falla.
 */

error_reporting(E_ALL);
$failures = 0;
function check($name, $ok, $detail = '') {
	global $failures;
	echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
	if (!$ok) {
		$failures++;
	}
}
function no_problems($name, $out) {
	$p = array_values(preg_grep('/(Warning|Notice|Deprecated|Fatal error|Uncaught)\b.*:/', explode("\n", $out)));
	check("$name: no PHP warnings/notices/deprecations", !$p, implode("\n  ", array_slice($p, 0, 6)));
}
/* texto desde la línea que empieza con $start hasta la siguiente línea que es exactamente $end */
function snippet($file, $start, $end) {
	$src = file_get_contents($file);
	$a = strpos($src, $start);
	if ($a === false) {
		return null;
	}
	$b = strpos($src, "\n".$end."\n", $a);
	return $b === false ? null : substr($src, $a, $b - $a + strlen($end) + 1);
}

$root = getenv('OPTMODS_ROOT') ?: realpath(__DIR__.'/../..');
$case = isset($argv[1]) ? $argv[1] : null;

if ($case === null) {
	$cases = array('motif', 'directory', 'fax', 'superfecta_install', 'superfecta_ami', 'superfecta_lookup',
		'dahdiconfig', 'digium_phones', 'restart', 'dictate');
	foreach ($cases as $c) {
		$scratch = rtrim(sys_get_temp_dir(), '/').'/optmods-'.$c.'-'.getmypid();
		mkdir($scratch, 0700, true);
		$out = shell_exec('cd '.escapeshellarg($scratch).' && OPTMODS_ROOT='.escapeshellarg($root).' OPTMODS_SCRATCH='
			.escapeshellarg($scratch).' '.escapeshellarg(PHP_BINARY).' -d error_reporting=-1 -d display_errors=1 '
			.escapeshellarg(__FILE__).' '.$c.' 2>&1');
		echo "## $c\n".$out;
		$failures += preg_match_all('/^FAIL: /m', $out);
		if (strpos($out, "CASE DONE\n") === false || preg_match('/^(PHP )?Fatal error/m', $out)) {
			check("$c: child finished without a fatal error", false, substr($out, -400));
		}
		exec('rm -rf '.escapeshellarg($scratch));
	}
	/* digium_phones: la desinstalación elimina todas las tablas que crea la instalación */
$dp_root = $root;
$dp_inst = file_get_contents($dp_root.'/digium_phones/install.php');
$dp_unin = file_get_contents($dp_root.'/digium_phones/uninstall.php');
preg_match_all('/CREATE TABLE (?:IF NOT EXISTS )?`?([a-z_]+)/', $dp_inst, $dpc);
$dp_missing = array();
foreach (array_unique($dpc[1]) as $tbl) {
	if (strpos($dp_unin, "'$tbl'") === false) {
		$dp_missing[] = $tbl;
	}
}
check('digium_phones uninstall drops every table its install creates', count($dpc[1]) > 0 && $dp_missing === array(), implode(' ', $dp_missing));

echo $failures ? "FAILED: $failures\n" : "ALL PASS\n";
	exit($failures ? 1 : 0);
}

/* ---- child ---- */
define('TLANIAPBX_IS_AUTH', true);
if (!defined('DB_FETCHMODE_ASSOC')) {
	define('DB_FETCHMODE_ASSOC', 2);
}
$scratch = getenv('OPTMODS_SCRATCH');
function __($s) { return $s; }
function _dgettext($d, $s) { return $s; }
register_shutdown_function(function () { echo "CASE DONE\n"; });

switch ($case) {

case 'motif':
	class DB { static function IsError($r) { return false; } }
	class StubDB {
		public $q = array();
		function query($s) { $this->q[] = $s; return true; }
		function getAll($s) { return array(array('Field' => 'x')); }
		function escapeSimple($v) { return addslashes($v); }
	}
	$db = new StubDB();
	$died = null;
	function die_tlaniapbx($m) { $GLOBALS['died'] = $m; throw new Exception($m); }
	function sql($s, $t = 'query', $m = null) { $GLOBALS['db']->q[] = $s; return array(); }
	$amp_conf = array('AMPDBENGINE' => 'mysqli', 'ASTETCDIR' => $scratch);
	ob_start();
	try {
		include $root.'/motif/install.php';
	} catch (Exception $e) {
	}
	$out = ob_get_clean();
	check('motif install: AMPDBENGINE=mysqli is accepted (no die_tlaniapbx)', $died === null, (string)$died);
	check('motif install: the motif table is created', (bool)preg_grep('/CREATE TABLE IF NOT EXISTS `motif`/', $db->q));
	break;

case 'directory':
	$blk = snippet($root.'/directory/install.php', "\tif (isset(\$vmconf", "\t}");
	check('directory install: voicemail migration block found', $blk !== null);
	foreach (array('no [default] context' => array('general' => array('format' => 'wav')),
		'[default] context' => array('default' => array('600' => array('name' => 'Sipp 600')))) as $what => $vmconf) {
		$vmusers = array();
		ob_start();
		eval($blk);
		$out = ob_get_clean();
		echo $out;
		no_problems("directory install with $what", $out);
		if (isset($vmconf['default'])) {
			check('directory install: [default] users are still migrated', $vmusers === array('600' => 'Sipp 600'),
				var_export($vmusers, true));
		}
	}
	$f = file_get_contents($root.'/directory/functions.inc.php');
	$add = strpos($f, "foreach (\$deet as \$d) {");
	check('directory page: add form defines $dirdefault', $add !== false
		&& strpos(substr($f, max(0, $add - 120), 120), '$dirdefault = false;') !== false);
	check('directory save: invalid destination lookup tolerates an empty selection',
		strpos($f, '$_REQUEST[$_REQUEST[$_REQUEST[\'invalid_destination\']]]') === false
		&& strpos($f, "\$vars['invalid_destination'] = \$_REQUEST[\$dest_goto] ?? '';") !== false);
	break;

case 'fax':
	$blk = snippet($root.'/fax/install.php', "\$settings=sql('SELECT * FROM fax_details'",
		"if(!\$set['force_detection']){\$sql[]='REPLACE INTO fax_details (`key`, `value`) VALUES (\"force_detection\",\"no\")';}");
	if ($blk === null) {
		$blk = snippet($root.'/fax/install.php', "\$settings=sql('SELECT * FROM fax_details'",
			"if(empty(\$set['force_detection'])){\$sql[]='REPLACE INTO fax_details (`key`, `value`) VALUES (\"force_detection\",\"no\")';}");
	}
	check('fax install: defaults block found', $blk !== null);
	function sql($s, $t = 'query', $m = null) { return $GLOBALS['stub_rows']; }
	foreach (array('empty fax_details' => array(), 'complete fax_details' => array('minrate' => array('9600'),
		'maxrate' => array('14400'), 'ecm' => array('yes'), 'legacy_mode' => array('no'), 'force_detection' => array('no')))
		as $what => $stub_rows) {
		unset($sql, $set);
		ob_start();
		eval($blk);
		$out = ob_get_clean();
		echo $out;
		no_problems("fax install defaults with $what", $out);
		$n = isset($sql) ? count($sql) : 0;
		check("fax install defaults with $what: ".($stub_rows ? 'nothing' : 'all five keys').' replaced',
			$n === ($stub_rows ? 0 : 5), "got $n");
	}
	$f = file_get_contents($root.'/fax/functions.inc.php');
	foreach (array('fax_check_destinations', 'fax_configpageload') as $fn) {
		/* funciones del contexto web: $version solo la fija retrieve_conf */
		$a = strpos($f, "function $fn(");
		$vc = $a === false ? false : strpos($f, 'version_compare(', $a);
		check("fax $fn: version_compare() never receives a NULL \$version",
			$vc !== false && substr($f, $vc, 34) === 'version_compare((string)$version, ', $vc ? substr($f, $vc, 40) : '');
	}
	break;

case 'superfecta_install':
	$i = file_get_contents($root.'/superfecta/install.php');
	check('superfecta install: chmod targets the shipped agi/superfecta.agi',
		strpos($i, "chmod(dirname(__FILE__) . '/agi/superfecta.agi', 0755);") !== false
		&& is_file($root.'/superfecta/agi/superfecta.agi'));
	check('superfecta install: symlink sweep tolerates files without an extension',
		strpos($i, "(\$path_parts['extension'] ?? '') == \"php\"") !== false);
	$agi = file_get_contents($root.'/superfecta/agi/superfecta.agi');
	check('superfecta AGI: proc_get_status() only on a started process (PHP 8 TypeError)',
		strpos($agi, '$status = proc_get_status($process);') === false
		&& substr_count($agi, "is_resource(\$process) ? proc_get_status(\$process) : array('running' => false)") === 2);
	$f = file_get_contents($root.'/superfecta/functions.inc.php');
	check('superfecta DID hook: scheme options start from an empty string', strpos($f, "\$last = '';") !== false);
	$s = file_get_contents($root.'/superfecta/sources.php');
	check('superfecta sources: explode() never gets NULL', strpos($s, "explode(',', (string)\$db->getOne(\$sql))") !== false);
	break;

case 'superfecta_ami':
	/* rama web de includes/config.php: $amp_conf definido, aún sin $astman */
	$web = $scratch.'/web';
	mkdir($web.'/admin/libraries', 0700, true);
	mkdir($web.'/admin/modules/framework/amp_conf/var/www/html/admin/libraries', 0700, true);
	file_put_contents($web.'/admin/libraries/php-asmanager.php', '<?php
class AGI_AsteriskManager {
	function connect($server, $user, $pass, $events) {
		$GLOBALS["connects"][] = $server;
		if (substr($server, -1) === ":") { throw new TypeError("fsockopen(): empty port"); }
		return true;
	}
}');
	file_put_contents($web.'/admin/modules/framework/amp_conf/var/www/html/admin/libraries/php-asmanager.php',
		'<?php $GLOBALS["stale_loaded"] = true; class AGI_AsteriskManager { function connect() { return true; } }');
	$connects = array();
	$stale_loaded = false;
	$amp_conf = array('AMPWEBROOT' => $web, 'ASTMANAGERPROXYPORT' => '', 'ASTMANAGERPORT' => '5038',
		'AMPMGRUSER' => 'admin', 'AMPMGRPASS' => 'x');
	$astman = null;
	try {
		require $root.'/superfecta/includes/config.php';
	} catch (Throwable $e) {
		echo get_class($e).': '.$e->getMessage()."\n";
	}
	check('superfecta debug lookup: the framework php-asmanager.php is loaded, not a stale copy', !$stale_loaded);
	check('superfecta debug lookup: empty ASTMANAGERPROXYPORT goes straight to ASTMANAGERPORT',
		$connects === array('127.0.0.1:5038'), var_export($connects, true));
	check('superfecta debug lookup: $astman is connected', is_object($astman));
	break;

case 'superfecta_lookup':
	require $root.'/superfecta/includes/superfecta_base.php';
	$sf = (new ReflectionClass('superfecta_base'))->newInstanceWithoutConstructor();
	ob_start();
	$r = $sf->_utf8_decode(null);
	$out = ob_get_clean();
	echo $out;
	no_problems('superfecta _utf8_decode(null)', $out);
	check('superfecta _utf8_decode(null) returns an empty string', $r === '', var_export($r, true));
	$c = file_get_contents($root.'/superfecta/includes/callerid.php');
	check('superfecta lookup: schemes without processor/spam_destination/SPAM_threshold read no undefined keys',
		strpos($c, "switch (\$scheme_param['processor'] ?? '')") !== false
		&& strpos($c, "(\$scheme_param['spam_destination'] ?? '')") !== false
		&& strpos($c, "(\$scheme_param['SPAM_threshold'] ?? null)") !== false);
	break;

case 'dahdiconfig':
	$fn = snippet($root.'/dahdiconfig/functions.inc.php', 'function _dahdiconfig_gsort($a, $b) {', '}');
	check('dahdiconfig: group sort callback found', $fn !== null);
	eval($fn);
	$groups = array('g2' => 1, 'g10' => 1, 'g1' => 1, 'r1' => 1, 'G2' => 1);
	ob_start();
	uksort($groups, '_dahdiconfig_gsort');
	$out = ob_get_clean();
	echo $out;
	no_problems('dahdiconfig group sort', $out);
	$keys = array_keys($groups);
	check('dahdiconfig group sort: ordered by group number', array_search('g1', $keys) < array_search('g2', $keys)
		&& array_search('g2', $keys) < array_search('g10', $keys), implode(',', $keys));
	$cards = file_get_contents($root.'/dahdiconfig/includes/dahdi_cards.class.php');
	check('dahdiconfig: ownership check skips DAHDI files that do not exist',
		preg_match('/foreach\(\$check as \$list\) \{\s*(\/\/[^\n]*\n\s*)?if \(!file_exists\(\$list\)\) \{\s*continue;/', $cards) === 1);
	check('dahdiconfig: missing system.conf / modules files are not read',
		strpos($cards, "is_readable('/etc/dahdi/system.conf') ? file_get_contents('/etc/dahdi/system.conf') : false") !== false
		&& strpos($cards, "is_readable(\$amp_conf['DAHDIMODULESLOC']) ? file_get_contents(\$amp_conf['DAHDIMODULESLOC']) : ''") !== false);
	$page = file_get_contents($root.'/dahdiconfig/page.dahdi.php');
	check('dahdiconfig page: brand and dahdi version read without undefined keys',
		strpos($page, "!empty(\$amp_conf['DASHBOARD_TLANIAPBX_BRAND'])") !== false
		&& strpos($page, "\$dahdi_info[1] ?? ''") !== false);
	break;

case 'digium_phones':
	class DB { static function IsError($r) { return false; } }
	class StubDB {
		function getAll($q, $m = null) {
			if (strpos($q, 'digium_phones_networks') !== false) {
				return array(array('networkid' => '-1', 'name' => 'Default', 'keyword' => null, 'val' => null));
			}
			if (strpos($q, 'digium_phones_phonebooks') !== false) {
				return array(
					array('phonebookid' => '-1', 'name' => 'Internal', 'entryid' => null, 'extension' => null, 'keyword' => null, 'val' => null),
					array('phonebookid' => '3', 'name' => 'Sales', 'entryid' => '7', 'extension' => '600', 'keyword' => 'label', 'val' => 'Bob'),
				);
			}
			return array();
		}
	}
	$db = new StubDB();
	$amp_conf = array('AMPWEBROOT' => $scratch);
	function die_tlaniapbx($m) { throw new Exception($m); }
	require $root.'/digium_phones/functions.inc.php';
	require_once $root.'/digium_phones/classes/digium_phones.php';
	$rc = new ReflectionClass('digium_phones');
	$dp = $rc->newInstanceWithoutConstructor();
	$g = $rc->getProperty('general');
	$g->setValue($dp, array('mdns_address' => '192.0.2.5', 'mdns_port' => '5060'));
	ob_start();
	$dp->read_networks();
	$dp->read_phonebooks();
	$out = ob_get_clean();
	echo $out;
	no_problems('digium_phones read_networks/read_phonebooks', $out);
	$n = $rc->getProperty('networks');
	$nets = $n->getValue($dp);
	check('digium_phones: default network gets its defaults',
		isset($nets['-1']['settings']) && $nets['-1']['settings']['registration_address'] === '192.0.2.5'
		&& $nets['-1']['settings']['file_url_prefix'] === 'http://192.0.2.5/digium_phones/'
		&& $nets['-1']['settings']['rtp_dscp'] === '46', var_export($nets, true));
	$p = $rc->getProperty('phonebooks');
	$pbs = $p->getValue($dp);
	check('digium_phones: phonebook entries are still collected',
		isset($pbs['3']['entries']['7']['settings']['label']) && $pbs['3']['entries']['7']['extension'] === '600',
		var_export($pbs, true));
	ob_start();
	$path = digium_phones_get_http_path();
	$out = ob_get_clean();
	echo $out;
	no_problems('digium_phones_get_http_path()', $out);
	check('digium_phones_get_http_path() uses AMPWEBROOT', $path === $scratch.'/digium_phones/', $path);
	$conf = (new ReflectionClass('digium_phones_conf'))->newInstanceWithoutConstructor();
	$users = array(array('id' => '10'), array('id' => '9'), array('id' => '600'), array('id' => 'abc'));
	ob_start();
	usort($users, array($conf, 'extencmp'));
	$out = ob_get_clean();
	echo $out;
	no_problems('digium_phones extension sort', $out);
	check('digium_phones extension sort: numeric order', array_column($users, 'id') === array('9', '10', '600', 'abc'),
		implode(',', array_column($users, 'id')));
	$rnav = file_get_contents($root.'/digium_phones/views/rnav.php');
	check('digium_phones right nav: no raw $_REQUEST[\'digium_phones_form\'] reads',
		strpos($rnav, "(\$_REQUEST['digium_phones_form'] ==") === false);
	break;

case 'restart':
	$p = file_get_contents($root.'/restart/page.restart.php');
	$a = strpos($p, '$tabindex = 0;');
	check('restart page: $tabindex initialised before use', $a !== false && $a < strpos($p, '++$tabindex'));
	break;

case 'dictate':
	$pl = file_get_contents($root.'/dictate/bin/audio-email.pl');
	check('dictate audio-email.pl: no SoX options removed in 14.4 (-2, -s)', strpos($pl, 'sox -r 8000 -2 -c 1 -s') === false);
	$ok = preg_match('/open FILE, "(sox [^"]*) \$file -t \$format - \|";/', $pl, $m) === 1;
	check('dictate audio-email.pl: signed 16-bit raw input described for SoX 14.4',
		$ok && $m[1] === 'sox -t raw -r 8000 -b 16 -c 1 -e signed-integer', $ok ? $m[1] : '');
	$sox = trim((string)shell_exec('command -v sox 2>/dev/null'));
	if ($ok && $sox !== '') {
		file_put_contents($scratch.'/in.raw', str_repeat("\x00\x10\x00\xf0", 4000));
		exec($m[1].' '.escapeshellarg($scratch.'/in.raw').' -t wav - 2>&1 > '.escapeshellarg($scratch.'/out.wav'), $o, $rc);
		check('dictate audio-email.pl: that sox command converts slin to wav', $rc === 0
			&& substr((string)file_get_contents($scratch.'/out.wav'), 0, 4) === 'RIFF', implode(' ', $o));
	} else {
		echo "SKIP: sox not installed, conversion not executed\n";
	}
	break;
}
