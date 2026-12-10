<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Prueba de regresión de correcciones menores (defectos pequeños
 * reportados junto a correcciones anteriores y advertencias E_ALL vistas en la GUI):
 *
 *  - backup: las rutas de archivo, el origen de scp y los comandos tar/rm de
 *    migración heredada se concatenaban en comandos de shell sin entrecomillar (un
 *    archivo subido conserva el nombre de archivo del cliente, así que "x;cmd;.tgz" ejecutaba cmd).
 *  - tts: tts_check_destinations() leía $result['description'] (la columna
 *    es tts_description); tts_getdestinfo() comparaba un substr de 11 caracteres con
 *    el 'app-tts,' de 8 caracteres y nunca coincidía.
 *  - cidlookup: cidlookup_did_list() con un id no numérico perdía la
 *    cláusula WHERE y devolvía todos los emparejamientos de DID.
 *  - superfecta: explode(',', null) para cada fuente sin grupos
 *    (obsolescencia de PHP 8.1) y un bloque muerto de copia de esquema con SQL sin escapar.
 *  - printextensions: la expresión regular libre se envolvía en '/', así que un '/' en
 *    la búsqueda terminaba el patrón (advertencia por extensión); las entradas ocultas
 *    exact/bounded/regex reproducían $_POST sin escapar.
 *  - featurecodeadmin: la alerta de conflicto ponía una traducción dentro de una cadena
 *    JS '...'; los códigos personalizados guardados se imprimían sin escapar en value="".
 *  - extensionsettings: vmx/unavail/state y followme/grplist se leían
 *    sin isset.
 *  - fw_langpacks: rutas de cp/rm sin entrecomillar; exec() añadía cada línea de
 *    salida anterior a cada informe de fallo posterior.
 *  - customerdb/inventorydb: $tabindex sin definir en el primer ++$tabindex.
 *  - manager: manager_hook_phpagiconf() leía ['asman_user'] de una fila nula.
 *
 * Cada caso se ejecuta en su propio proceso hijo (las páginas definen globales y
 * funciones). Defina BACKLOG_ROOT para ejecutarla contra otra copia del código.
 *
 * Uso: php framework/tests/backlog_sec23_td54_test.php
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
function php_problems($out) {
	return array_values(preg_grep('/(Warning|Notice|Deprecated|Fatal error|Uncaught)\b.*:/', explode("\n", $out)));
}
function no_problems($name, $out) {
	$p = php_problems($out);
	check("$name: no PHP warnings/notices/deprecations", !$p, implode("\n  ", array_slice($p, 0, 6)));
}

$root = getenv('BACKLOG_ROOT') ?: realpath(__DIR__.'/../..');
$case = isset($argv[1]) ? $argv[1] : null;
$run = null;
if ($case !== null && strpos($case, ':') !== false) {
	list($case, $run) = explode(':', $case, 2);
}

if ($case === null) {
	$cases = array('backup', 'tts', 'cidlookup', 'superfecta', 'printextensions:0', 'printextensions:1',
		'printextensions:2', 'featurecodeadmin',
		'extensionsettings', 'fw_langpacks', 'customerdb', 'inventorydb', 'manager');
	foreach ($cases as $c) {
		$scratch = rtrim(sys_get_temp_dir(), '/').'/backlog-'.str_replace(':', '-', $c).'-'.getmypid();
		mkdir($scratch, 0700, true);
		$out = shell_exec('cd '.escapeshellarg($scratch).' && BACKLOG_ROOT='.escapeshellarg($root).' BACKLOG_SCRATCH='
			.escapeshellarg($scratch).' '.escapeshellarg(PHP_BINARY).' -d error_reporting=-1 -d display_errors=1 '
			.escapeshellarg(__FILE__).' '.$c.' 2>&1');
		echo "## $c\n".$out;
		$failures += preg_match_all('/^FAIL: /m', $out);
		if (strpos($out, "CASE DONE\n") === false || preg_match('/^(PHP )?Fatal error/m', $out)) {
			check("$c: child finished without a fatal error", false, substr($out, -400));
		}
		exec('rm -rf '.escapeshellarg($scratch));
	}
	echo $failures ? "FAILED: $failures\n" : "ALL PASS\n";
	exit($failures ? 1 : 0);
}

/* ---- proceso hijo ---- */
define('TLANIAPBX_IS_AUTH', true);
define('DB_FETCHMODE_ASSOC', 2);
$scratch = getenv('BACKLOG_SCRATCH');
$tr = array();
function __($s) { return isset($GLOBALS['tr'][$s]) ? $GLOBALS['tr'][$s] : $s; }
function _dgettext($d, $s) { return $s; }
class modgettext {
	static function _($s, $d = null) { return $s; }
	static function textdomain($d) { }
}
function render($file, array $vars = array()) {
	/* ámbito de función como config.php: solo existe lo que se le entrega a la página */
	extract($vars);
	ob_start();
	include $file;
	return ob_get_clean();
}
register_shutdown_function(function () { echo "CASE DONE\n"; });

switch ($case) {

case 'backup':
	function ipbx_which($b) { return $b === 'scp' ? getenv('BACKLOG_SCRATCH').'/fake-scp' : $b; }
	function backup___($v) { return $v; }
	function dbug() { }
	function backup_get_server($id) { return $GLOBALS['stub_server']; }
	require $root.'/backup/functions.inc/restore.php';
	$amp_conf = array('ASTSPOOLDIR' => $scratch.'/spool');
	mkdir($scratch.'/spool/tmp', 0700, true);

	/* el archivo subido conserva el nombre de archivo del cliente */
	mkdir($scratch.'/m');
	file_put_contents($scratch.'/m/manifest', serialize(array('name' => 'ok')));
	$tgz = $scratch.'/spool/tmp/backuptmp-suser-1-x;touch PWNED1;.tgz';
	exec('tar -C '.escapeshellarg($scratch.'/m').' -czf '.escapeshellarg($tgz).' ./manifest');
	$m = backup_get_manifest_tarball($tgz);
	check('backup_get_manifest_tarball: hostile archive name runs nothing', !file_exists($scratch.'/PWNED1'));
	check('backup_get_manifest_tarball: manifest of that archive is read', is_array($m) && $m['name'] === 'ok', var_export($m, true));

	$legacy = $scratch.'/spool/tmp/l;touch PWNED2;.tar.gz';
	touch($legacy);
	$r = backup_migrate_legacy($legacy);
	check('backup_migrate_legacy: hostile archive name runs nothing', !file_exists($scratch.'/PWNED2'));
	check('backup_migrate_legacy: non-legacy archive returns false', $r === false);

	file_put_contents($scratch.'/fake-scp', "#!/bin/sh\nfor a in \"\$@\"; do printf '%s\\n' \"\$a\"; done > \"\$(dirname \"\$0\")/scp.args\"\nexit 1\n");
	chmod($scratch.'/fake-scp', 0700);
	$stub_server = array('type' => 'ssh', 'key' => '/k;touch PWNED3;', 'port' => '22', 'user' => 'u$(touch PWNED4)',
		'host' => 'h', 'path' => '/srv/bk');
	$res = backup_restore_locate_file(1, 'dir/x$(touch PWNED5) y.tgz');
	$args = @file($scratch.'/scp.args', FILE_IGNORE_NEW_LINES);
	check('backup_restore_locate_file ssh: hostile key/user/name run nothing',
		!file_exists($scratch.'/PWNED3') && !file_exists($scratch.'/PWNED4') && !file_exists($scratch.'/PWNED5'));
	check('backup_restore_locate_file ssh: key reaches scp literally', is_array($args) && in_array('/k;touch PWNED3;', $args, true),
		var_export($args, true));
	check('backup_restore_locate_file ssh: remote file reaches scp literally (spaces kept, no backslashes)',
		is_array($args) && in_array('u$(touch PWNED4)@h:/srv/bk/dir/x$(touch PWNED5) y.tgz', $args, true), var_export($args, true));
	check('backup_restore_locate_file ssh: failed copy reports an error', is_array($res) && isset($res['error_msg']));

	$cls = file_get_contents($root.'/backup/functions.inc/class.backup.php');
	check('class.backup.php: tmpdir rm -rf is shell-quoted',
		strpos($cls, "'rm -rf ' . escapeshellarg(\$this->b['_tmpdir'])") !== false);
	$bin = file_get_contents($root.'/backup/bin/backup.php');
	check('bin/backup.php: warm-spare tar -zxOf archive is shell-quoted',
		preg_match("/'-zxOf';\s*\\\$cmd\[\] = escapeshellarg\(\\\$b->b\['_tmpfile'\]\)/", $bin) === 1);
	$page = file_get_contents($root.'/backup/page.backup_restore.php');
	check('page.backup_restore.php: upload tar -tf is shell-quoted',
		strpos($page, "' -tf ' . escapeshellarg(\$_FILES['upload']['tmp_name'])") !== false);
	break;

case 'tts':
	class StubDB {
		function escapeSimple($v) { return addslashes($v); }
		function getRow($q, $m = null) { return strpos($q, 'tts_id = 3') !== false
			? array('tts_id' => 3, 'tts_description' => 'Hello', 'tts_text' => '', 'tts_engine' => '', 'dest' => '') : null; }
		function IsError($r) { return false; }
	}
	$db = new StubDB();
	function sql($q, $t = 'query', $m = null) {
		return array(array('tts_id' => 3, 'tts_description' => 'Hello', 'dest' => 'app-blackhole,hangup,1'));
	}
	require $root.'/tts/functions.inc.php';
	ob_start();
	$list = tts_check_destinations(true);
	$info = tts_getdestinfo('app-tts,3,1');
	$out = ob_get_clean();
	echo $out;
	check('tts_check_destinations: description carries tts_description',
		isset($list[0]['description']) && $list[0]['description'] === 'Text to Speech: Hello', var_export($list, true));
	check('tts_getdestinfo: an app-tts destination resolves', is_array($info) && isset($info['description'])
		&& strpos($info['description'], 'Hello') !== false, var_export($info, true));
	check('tts_getdestinfo: other destinations stay false', tts_getdestinfo('app-blackhole,hangup,1') === false);
	no_problems('tts', $out);
	break;

case 'cidlookup':
	$queries = array();
	function sql($q, $t = 'query', $m = null) { $GLOBALS['queries'][] = $q; return array(array('cidlookup_id' => 1)); }
	require $root.'/cidlookup/functions.inc.php';
	ob_start();
	$r1 = cidlookup_did_list('abc');
	$n1 = count($queries);
	$r2 = cidlookup_did_list('7');
	$r3 = cidlookup_did_list(8);
	$r4 = cidlookup_did_list();
	$out = ob_get_clean();
	echo $out;
	check('cidlookup_did_list: non-numeric id returns no pairings', $r1 === array() && $n1 === 0, var_export(array($r1, $queries), true));
	check('cidlookup_did_list: numeric string id filters by id', strpos($queries[$n1], "WHERE cidlookup_id = '7'") !== false);
	check('cidlookup_did_list: int id filters by id', strpos($queries[$n1 + 1], "WHERE cidlookup_id = '8'") !== false,
		var_export($queries, true));
	check('cidlookup_did_list: no id lists every pairing', strpos(end($queries), 'WHERE') === false && count($r4) === 1);
	no_problems('cidlookup', $out);
	break;

case 'superfecta':
	$src = file_get_contents($root.'/superfecta/page.superfecta.php');
	check('superfecta: source groups default is a string, not NULL (explode(null) deprecation)',
		strpos($src, "\$settings['groups'] : NULL") === false && strpos($src, "explode(',', \$groups)") !== false);
	check('superfecta: dead scheme-copy block ($schemecopy never set) removed', strpos($src, 'schemecopy') === false);
	check('superfecta: scheme list initialised before the right-nav loop',
		preg_match('/\$scheme_list = array\(\);\s*\$total = count\(\$results\);/', $src) === 1);
	/* comportamiento de la expresión corregida bajo E_ALL */
	ob_start();
	foreach (array(array(), array('groups' => 'us,ca')) as $settings) {
		$groups = isset($settings['groups']) ? (string)$settings['groups'] : '';
		$glist = explode(',', $groups);
	}
	$out = ob_get_clean();
	no_problems('superfecta groups expression', $out);
	break;

case 'printextensions':
	function framework_check_extension_usage($all) {
		return array('core' => array('2001' => array('description' => 'User Extension: A', 'status' => 'INUSE',
			'edit_url' => 'config.php?display=extensions&extdisplay=2001'),
			'2002' => array('description' => 'User Extension: B', 'status' => 'INUSE',
			'edit_url' => 'config.php?display=extensions&extdisplay=2002')));
	}
	function redirect($u) { }
	$vars = array('quietmode' => false, 'extdisplay' => '', 'type' => 'tool',
		'active_modules' => array('core' => array('rawname' => 'core', 'name' => 'Core')));
	$GLOBALS['active_modules'] = $vars['active_modules'];
	$_SERVER['PHP_SELF'] = '/admin/config.php';
	$payload = '"><script>alert(1)</script>';
	$runs = array(
		'slash in regex'  => array('search_pattern' => '200[12]|x/y', 'regex' => $payload),
		'invalid regex'   => array('search_pattern' => '(200', 'regex' => 'Search'),
		'bounded'         => array('search_pattern' => '200\d', 'bounded' => $payload),
	);
	/* una ejecución por hijo: la página declara core_top() */
	$labels = array_keys($runs);
	$label = $labels[(int)$run];
	$post = $runs[$label];
	{
		$_POST = $_REQUEST = $post;
		$out = render($root.'/printextensions/page.printextensions.php', $vars);
		no_problems("printextensions ($label)", $out);
		check("printextensions ($label): no raw payload", strpos($out, '<script>alert(1)</script>') === false);
		if ($label === 'invalid regex') {
			check("printextensions ($label): reports no matches", strpos($out, 'No Matches for the Requested Search') !== false);
		} else {
			check("printextensions ($label): both extensions match", strpos($out, '>2001<') !== false && strpos($out, '>2002<') !== false);
		}
	}
	break;

case 'featurecodeadmin':
	function featurecodeadmin_update($r) { }
	function needreload() { }
	function featurecodes_getAllFeaturesDetailed() {
		return array(array('featureenabled' => 1, 'moduleenabled' => 1, 'featuredescription' => 'Dial Voicemail',
			'moduledescription' => 'Voicemail', 'modulename' => 'voicemail', 'featurename' => 'dialvoicemail',
			'defaultcode' => '*98', 'customcode' => '"><script>alert(1)</script>'));
	}
	function framework_check_extension_usage($a) { return array('core' => array('*98' => array())); }
	function framework_display_extension_usage_alert($u, $a, $b) { return array('conflict'); }
	function ipbx_radio() { return ''; }
	function form_action_bar() { return ''; }
	$tr['You have feature code conflicts with extension numbers in other modules. This will result in unexpected and broken behavior.']
		= "Vous avez des conflits avec l'extension</script>";
	$_REQUEST = array();
	$_SERVER['PHP_SELF'] = '/admin/config.php';
	$out = render($root.'/featurecodeadmin/page.featurecodeadmin.php', array('extdisplay' => ''));
	check('featurecodeadmin: alert text is a JSON string literal',
		strpos($out, 'alert("Vous avez des conflits avec l\u0027extension\u003C\/script\u003E")') !== false,
		implode("\n  ", preg_grep('/alert\(/', explode("\n", $out))));
	check('featurecodeadmin: stored custom code is escaped', strpos($out, '<script>alert(1)</script>') === false
		&& strpos($out, 'value="&quot;&gt;&lt;script&gt;alert(1)&lt;/script&gt;"') !== false);
	no_problems('featurecodeadmin', $out);
	break;

case 'extensionsettings':
	class StubAstman {
		function database_show($f) {
			return $f === 'AMPUSER' ? array('/AMPUSER/2001/vmx/busy/state' => 'enabled',
				'/AMPUSER/2001/followme/ddial' => 'DIRECT') : array();
		}
	}
	function framework_check_extension_usage($a) {
		return array('core' => array('2001' => array('description' => 'User Extension: A',
			'edit_url' => 'config.php?display=extensions&extdisplay=2001')));
	}
	$_REQUEST = array();
	$GLOBALS['active_modules'] = array('core' => array('rawname' => 'core', 'name' => 'Core'));
	$out = render($root.'/extensionsettings/page.extensionsettings.php', array('extdisplay' => '', 'quietmode' => false,
		'astman' => new StubAstman()));
	check('extensionsettings: row for 2001 rendered', strpos($out, '>2001</a>') !== false, substr($out, 0, 300));
	no_problems('extensionsettings (busy vmx set, unavail/grplist missing)', $out);
	break;

case 'fw_langpacks':
	function out($s) { echo "OUT: $s\n"; }
	function tlaniapbx_log($l, $m) { }
	define('IPBX_LOG_ERROR', 1);
	$pkg = $scratch.'/fw lang';
	mkdir($pkg.'/mo/es_ES', 0700, true);
	copy($root.'/fw_langpacks/install.php', $pkg.'/install.php');
	foreach (array('core', 'ivr', 'music') as $mod) {
		file_put_contents($pkg."/mo/es_ES/$mod.mo", "mo-$mod");
	}
	$web = $scratch.'/web root';
	mkdir($web.'/admin/modules/core/i18n/es_ES/LC_MESSAGES', 0700, true);
	/* ivr y music: LC_MESSAGES es un archivo, así que cp falla en cada uno */
	foreach (array('ivr', 'music') as $mod) {
		mkdir($web."/admin/modules/$mod/i18n/es_ES", 0700, true);
		touch($web."/admin/modules/$mod/i18n/es_ES/LC_MESSAGES");
	}
	$amp_conf = array('AMPWEBROOT' => $web);
	ob_start();
	include $pkg.'/install.php';
	$out = ob_get_clean();
	echo $out;
	check('fw_langpacks: .mo copied into a path with a space',
		@file_get_contents($web.'/admin/modules/core/i18n/es_ES/LC_MESSAGES/core.mo') === 'mo-core');
	$errlines = preg_grep('/^OUT: cp: /', explode("\n", $out));
	check('fw_langpacks: each failure prints only its own cp output (2 lines for 2 failures)', count($errlines) === 2,
		implode("\n  ", $errlines));
	check('fw_langpacks: packaged mo/ directory removed', !file_exists($pkg.'/mo'));
	no_problems('fw_langpacks', $out);
	break;

case 'customerdb':
case 'inventorydb':
	function redirect_standard() { }
	function js_display_confirmation_toasts() { return ''; }
	function drawListMenu() { }
	function customerdb_get($id) { return array(); }
	function customerdb_list() { return array(); }
	function customerdb_getsip() { return array(); }
	function customerdb_getdid() { return array(); }
	function inventorydb_get($id) { return array(); }
	function inventorydb_list() { return array(); }
	$_REQUEST = array('display' => $case, 'type' => 'tool');
	$_SERVER['PHP_SELF'] = '/admin/config.php';
	$_SERVER['QUERY_STRING'] = 'display='.$case;
	/* sin $tabindex en el ámbito, como cuando config.php incluye la página */
	$out = render($root."/$case/page.$case.php");
	check("$case: first input gets tabindex=1", strpos($out, 'tabindex=1>') !== false || strpos($out, 'tabindex=1 ') !== false);
	no_problems("$case (no \$tabindex in scope)", $out);
	break;

case 'manager':
	class DB { static function IsError($r) { return false; } }
	class StubDB {
		function getRow($q, $m = null) { return null; } /* tabla phpagiconf vacía */
		function getAll($q, $m = null) { return array(array('name' => 'admin', 'secret' => 's3')); }
	}
	$db = new StubDB();
	require $root.'/manager/functions.inc.php';
	ob_start();
	$html = manager_hook_phpagiconf(null, 'phpagiconf');
	$out = ob_get_clean().$html;
	check('manager_hook_phpagiconf: manager listed, none selected', strpos($html, '>admin') !== false
		&& strpos($html, 'selected=') === false, $html);
	no_problems('manager_hook_phpagiconf (no phpagiconf row)', $out);
	break;
}
