<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Aserciones de regresión de las correcciones de la auditoría de ruta de llamadas de la Fase 4 (11 hallazgos
 * + 2 guardas E_ALL) en ivr, queues, findmefollow, paging, voicemail,
 * ringgroups y extensions.class.php del framework, más la oleada F4-B:
 * SQL parametrizado en ivr/findmefollow/paging, la guarda FOLLOWME_AUTO_CREATE
 * dentro de findmefollow_configpageinit, y los pines de seguridad por construcción
 * de la interfaz de miembros de cola (entrada restringida en queues/page.queues.php).
 *
 * La mayoría de las correcciones están dentro de rutas de generación de dialplan/AGI que necesitan un
 * arranque completo de TlaniaPBX (BD, AMI, astdb), así que se fijan a nivel de código fuente
 * con las cadenas corregidas exactas; cada pieza que SÍ puede ejecutarse de forma independiente
 * (poda de opciones de ext_meetme, voicemail_get_title) se carga y
 * se ejercita directamente.
 *
 * Uso: php framework/tests/callpath_fixes_test.php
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

/* atajos de chr() para que las agujas de cadenas escapadas no sean ambiguas */
$bs = chr(92); // barra invertida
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

/* primer archivo bajo $dir que contiene $needle, o null */
function dir_file_contains($dir, $needle) {
	$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
	foreach ($it as $f) {
		if ($f->isFile() && strtolower(substr($f->getFilename(), -4)) === '.php'
			&& strpos(file_get_contents($f->getPathname()), $needle) !== false) {
			return $f->getPathname();
		}
	}
	return null;
}

/* ---- f1: error tipográfico de tabla en UPDATE de ivr ---- */
$ivr = src('ivr/functions.inc.php');
check('f1: zero "ivr_entires" instances anywhere in the ivr module tree',
	dir_file_contains($root.'/ivr', 'ivr_entires') === null);
check('f1: ivr_change_destination UPDATE targets ivr_entries',
	strpos($ivr, 'UPDATE ivr_entries SET dest = ?') !== false);

/* ---- f2: orden de argumentos de in_array en cron de queues ---- */
$cron = src('queues/functions.inc/cron.php');
check('f2: reversed in_array() (array as needle, string as haystack) gone',
	strpos($cron, 'in_array(array('.$sq.'annually'.$sq.', '.$sq.'monthly'.$sq.'), $q['.$sq.'cron_schedule'.$sq.'])') === false);
check('f2: corrected in_array(needle, haystack) present',
	strpos($cron, 'in_array($q['.$sq.'cron_schedule'.$sq.'], array('.$sq.'annually'.$sq.', '.$sq.'monthly'.$sq.'))') !== false);
$reversed_throws = false;
try {
	in_array(array('annually', 'monthly'), 'weekly');
} catch (TypeError $e) {
	$reversed_throws = true;
}
check('f2 (behavior): reversed in_array is a PHP 8 TypeError (the retrieve_conf fatal)', $reversed_throws);
check('f2 (behavior): weekly gets a dow, monthly/annually do not',
	in_array('weekly', array('annually', 'monthly')) === false
	&& in_array('monthly', array('annually', 'monthly')) === true
	&& in_array('annually', array('annually', 'monthly')) === true);

/* ---- f3: etiqueta GotoIf de findmefollow ---- */
$fmf = src('findmefollow/functions.inc.php');
check('f3: malformed GotoIf label "$[${PRIORITY}+2])}" gone',
	strpos($fmf, '$[${PRIORITY}+2])}') === false);
check('f3: exact GotoIf label "$[${PRIORITY}+2]" present',
	strpos($fmf, $sq.'$[${PRIORITY}+2]'.$sq) !== false);

/* ---- f4: rama de espionaje PJSIP de page.agi de paging ---- */
$agi = src('paging/agi-bin/page.agi');
check('f4: SPAGE branch accepts pjsip tech',
	strpos($agi, '$tech = strtolower($type[0])') !== false
	&& strpos($agi, "== 'pjsip'") !== false);
check('f4: PJSIP endpoint existence check done in-AGI (no AMI)',
	strpos($agi, "agi_get_var('PJSIP_ENDPOINT(") !== false);
// Asterisk 24.0.0: PJSIP_ENDPOINT(600) registra "Cannot call PJSIP_ENDPOINT with an
// empty field name" y devuelve '', así que la comprobación de existencia necesita un campo
check('f4: PJSIP_ENDPOINT() is called with a field (aors), not the bare name',
	strpos($agi, 'agi_get_var(\'PJSIP_ENDPOINT(\' . $type[1] . \',aors)\')') !== false);
check('f4: non-sip/non-pjsip techs are still skipped',
	strpos($agi, "\$tech != 'sip'") !== false);

/* ---- f5: hints de fmf-toggle de findmefollow para pjsip ---- */
check('f5: fmf-toggle hints generated for sip/iax2/pjsip devices',
	strpos($fmf, "\$device['tech'] == 'pjsip'") !== false);
check('f5: the full tech condition matches the queues hint pattern',
	strpos($fmf, "\$device['tech'] == 'sip' || \$device['tech'] == 'iax2' || \$device['tech'] == 'pjsip'") !== false);

/* ---- f6: nombres para mostrar de miembros de queue_conf escapados Y asignados ---- */
$qconf = src('queues/functions.inc/queue_conf.php');
$f6_assigned = '$name = str_replace(' . $sq . ',' . $sq . ',' . $sq . $bs . ',' . $sq . ',$name);';
$assigned_count = substr_count($qconf, $f6_assigned);
check('f6: comma-escaped name ASSIGNED at BOTH member sites (ast_ge_18 + ast_ge_14_25)',
	$assigned_count === 2, "found $assigned_count");
$qconf_stripped = str_replace($f6_assigned, '', $qconf);
check('f6: no discarded (unassigned) comma escape left in queue_conf',
	strpos($qconf_stripped, substr($f6_assigned, 8)) === false);

/* ---- f7: escape de qregex del dialplan de queues asignado ---- */
$qdp = src('queues/functions.inc/dialplan.php');
$f7_assigned = '$qregex = str_replace('.$sq.';'.$sq.','.$sq.$bs.';'.$sq.',$qregex);';
check('f7: "$qregex = str_replace(...)" assigned',
	strpos($qdp, $f7_assigned) !== false);
$qdp_stripped = str_replace($f7_assigned, '', $qdp);
check('f7: no discarded (unassigned) qregex escape left in dialplan.php',
	strpos($qdp_stripped, substr($f7_assigned, 10)) === false);

/* ---- f8: guarda IMAP de voicemail ---- */
$vm = src('voicemail/functions.inc.php');
check('f8: duplicated "$imapuser" condition gone',
	strpos($vm, 'if ($imapuser!='.$sq.$sq.' && $imapuser!='.$sq.$sq.')') === false);
check('f8: guard tests the IMAP password before writing it',
	strpos($vm, "if (\$imapuser != '' && \$imappassword != '')") !== false);
check('f8: $imappassword defaulted like $imapuser (no undefined variable)',
	strpos($vm, '$imappassword = isset($imappassword) ? $imappassword : '.$sq.$sq.';') !== false);

/* ---- f9: switch muerto de voicemail_get_title eliminado ---- */
$vt = func_src('voicemail/functions.inc.php', 'voicemail_get_title');
check('f9: voicemail_get_title found in source', $vt !== null);
if ($vt !== null) {
	check('f9: unreachable switch after the early return deleted',
		strpos($vt, 'switch') === false
		&& strpos($vt, 'Timezone Definitions') === false
		&& strpos($vt, 'Invalid Action') === false
		&& strpos($vt, 'return $title;') !== false);
}

/* ---- f10: consultas parametrizadas de ivr ---- */
$gd = func_src('ivr/functions.inc.php', 'ivr_get_details');
check('f10: ivr_get_details found in source', $gd !== null);
if ($gd !== null) {
	check('f10: ivr_get_details has no interpolated "$id"',
		strpos($gd, '" . $id') === false && strpos($gd, '$id . "') === false
		&& strpos($gd, $sq.'$id'.$sq) === false && strpos($gd, '"$id') === false);
	check('f10: ivr_get_details uses a ? placeholder with a params array',
		strpos($gd, 'id = ?') !== false && strpos($gd, 'getAll($sql, $params, DB_FETCHMODE_ASSOC)') !== false);
}
$ru = func_src('ivr/functions.inc.php', 'ivr_recordings_usage');
check('f10: ivr_recordings_usage found in source', $ru !== null);
if ($ru !== null) {
	check('f10: ivr_recordings_usage has no interpolated "$recording_id"',
		strpos($ru, $sq.'$recording_id'.$sq) === false && strpos($ru, '" . $recording_id') === false);
	check('f10: ivr_recordings_usage passes 5 ? placeholders as params',
		substr_count($ru, '= ?') === 5 && strpos($ru, 'getAll($sql, array(') !== false);
}
$cd = func_src('ivr/functions.inc.php', 'ivr_check_destinations');
check('f10: ivr_check_destinations found in source', $cd !== null);
if ($cd !== null) {
	check('f10: ivr_check_destinations no longer implodes $dest into quotes',
		strpos($cd, 'implode("'.$sq.','.$sq.'", $dest)') === false);
	check('f10: ivr_check_destinations uses ? placeholders for the IN() list',
		strpos($cd, 'array_fill(0, count($dest), "?")') !== false
		&& strpos($cd, 'getAll($sql, $params, DB_FETCHMODE_ASSOC)') !== false);
}

/* ---- f11: poda de opciones confbridge de ext_meetme ---- */
if (!function_exists('__')) {
	function __($msgid) {
		return $msgid;
	}
}
define('TLANIAPBX_IS_AUTH', true);
require $root.'/framework/amp_conf/htdocs/admin/libraries/extensions.class.php';
check('f11: "$stra[$i]" typo gone from extensions.class.php',
	strpos(src('framework/amp_conf/htdocs/admin/libraries/extensions.class.php'), '$stra[$i]') === false);

$amp_conf['ASTCONFAPP'] = 'app_confbridge';
$m = new ext_meetme('777', 'abc${PIN}tx');
check('f11 (helper): mixed var+literal options keep literals and strip meetme-only chars',
	$m->output() === 'ConfBridge(777,ac${PIN},,)', 'got: '.$m->output());
$m2 = new ext_meetme('888', 'bwtX');
check('f11 (helper): pure-literal options still pruned (previous behavior)',
	$m2->output() === 'ConfBridge(888,w,,)', 'got: '.$m2->output());
$amp_conf['ASTCONFAPP'] = 'app_meetme';
$m3 = new ext_meetme('999', 'abc');
check('f11 (helper): app_meetme options untouched (previous behavior)',
	$m3->output() === 'MeetMe(999,abc,,)', 'got: '.$m3->output());

/* ---- f9 ayudante: voicemail_get_title invocable para cada acción ---- */
require $root.'/voicemail/functions.inc.php';
check('f9 (helper): voicemail_get_title returns the h2 title for every action',
	voicemail_get_title('tz', 'default', '100') === '<h2>Voicemail Administration</h2>'
	&& voicemail_get_title('bsettings') === '<h2>Voicemail Administration</h2>');

/* ---- f12/f13: guardas isset de E_ALL ---- */
check('f12: FOLLOWME_AUTO_CREATE read through an isset guard',
	strpos($fmf, "isset(\$amp_conf['FOLLOWME_AUTO_CREATE']) && \$amp_conf['FOLLOWME_AUTO_CREATE']") !== false);
check('f12: unguarded top-level raw read gone (the include-time one)',
	preg_match('/^if \(\$amp_conf\[.FOLLOWME_AUTO_CREATE.\]\) \{$/m', $fmf) === 0);
$rg = src('ringgroups/functions.inc.php');
check('f13: EXTENSION_LIST_RINGGROUPS read through an isset guard',
	strpos($rg, "isset(\$amp_conf['EXTENSION_LIST_RINGGROUPS']) && \$amp_conf['EXTENSION_LIST_RINGGROUPS']") !== false);
check('f13: unguarded raw read gone',
	strpos($rg, 'if ($amp_conf['.$sq.'EXTENSION_LIST_RINGGROUPS'.$sq.']) {') === false);

/* ---- F4-B: parametrizar los sitios adyacentes de interpolación SQL ---- */

$icd = func_src('ivr/functions.inc.php', 'ivr_change_destination');
check('f4b: ivr_change_destination found in source', $icd !== null);
if ($icd !== null) {
	check('f4b: ivr_change_destination no longer interpolates $old_dest/$new_dest',
		strpos($icd, $sq.'$new_dest'.$sq) === false && strpos($icd, $sq.'$old_dest'.$sq) === false
		&& strpos($icd, "' . ".'$new_dest') === false && strpos($icd, "' . ".'$old_dest') === false);
	check('f4b: ivr_change_destination binds ? placeholders with an IsError check',
		strpos($icd, 'UPDATE ivr_entries SET dest = ? WHERE dest = ?') !== false
		&& strpos($icd, 'array($new_dest, $old_dest)') !== false
		&& strpos($icd, 'die_tlaniapbx(') !== false);
}

$ide = func_src('ivr/functions.inc.php', 'ivr_delete');
check('f4b: ivr_delete found in source', $ide !== null);
if ($ide !== null) {
	check('f4b: ivr_delete binds the id at both DELETEs instead of escaping it in',
		strpos($ide, 'escapeSimple') === false
		&& strpos($ide, 'DELETE FROM ivr_details WHERE id = ?') !== false
		&& strpos($ide, 'DELETE FROM ivr_entries WHERE ivr_id = ?') !== false);
}

$ise = func_src('ivr/functions.inc.php', 'ivr_save_entries');
check('f4b: ivr_save_entries found in source', $ise !== null);
if ($ise !== null) {
	check('f4b: ivr_save_entries DELETE parameterized, INSERT still prepared',
		strpos($ise, 'escapeSimple') === false
		&& strpos($ise, 'DELETE FROM ivr_entries WHERE ivr_id = ?') !== false
		&& strpos($ise, "prepare('INSERT INTO ivr_entries VALUES (?, ?, ?, ?, ?)')") !== false);
}

$fcd = func_src('findmefollow/functions.inc.php', 'findmefollow_change_destination');
check('f4b: findmefollow_change_destination found in source', $fcd !== null);
if ($fcd !== null) {
	check('f4b: findmefollow_change_destination no longer interpolates destinations',
		strpos($fcd, "' . ".'$new_dest') === false && strpos($fcd, "' . ".'$old_dest') === false
		&& strpos($fcd, '" . '.'$new_dest') === false && strpos($fcd, '" . '.'$old_dest') === false);
	check('f4b: findmefollow_change_destination binds ? placeholders with an IsError check',
		strpos($fcd, 'UPDATE findmefollow SET postdest = ? WHERE postdest = ?') !== false
		&& strpos($fcd, 'array($new_dest, $old_dest)') !== false
		&& strpos($fcd, 'die_tlaniapbx(') !== false);
}

$fck = func_src('findmefollow/functions.inc.php', 'findmefollow_check_destinations');
check('f4b: findmefollow_check_destinations found in source', $fck !== null);
if ($fck !== null) {
	check('f4b: findmefollow_check_destinations no longer implodes $dest into quotes',
		strpos($fck, 'implode("'.$sq.','.$sq.'",$dest)') === false);
	check('f4b: findmefollow_check_destinations uses ? placeholders for the IN() list',
		strpos($fck, 'array_fill(0, count($dest), "?")') !== false
		&& strpos($fck, 'getAll($sql, $params, DB_FETCHMODE_ASSOC)') !== false);
}

$fru = func_src('findmefollow/functions.inc.php', 'findmefollow_recordings_usage');
check('f4b: findmefollow_recordings_usage found in source', $fru !== null);
if ($fru !== null) {
	check('f4b: findmefollow_recordings_usage no longer interpolates $recording_id',
		strpos($fru, $sq.'$recording_id'.$sq) === false);
	check('f4b: findmefollow_recordings_usage binds the id at all three columns',
		substr_count($fru, '= ?') === 3
		&& strpos($fru, 'getAll($sql, array($recording_id, $recording_id, $recording_id), DB_FETCHMODE_ASSOC)') !== false);
}

$fdest = func_src('findmefollow/functions.inc.php', 'findmefollow_destinations');
check('f4b: findmefollow_destinations found in source', $fdest !== null);
if ($fdest !== null) {
	check('f4b: findmefollow_destinations no longer interpolates $extdisplay',
		strpos($fdest, 'escapeSimple') === false
		&& strpos($fdest, $sq.'$extdisplay'.$sq) === false);
	check('f4b: findmefollow_destinations binds $extdisplay via getOne',
		strpos($fdest, 'WHERE grpnum = ?') !== false
		&& strpos($fdest, 'getOne($sql, array($extdisplay))') !== false);
}

$cpi = func_src('findmefollow/functions.inc.php', 'findmefollow_configpageinit');
check('f4b: findmefollow_configpageinit found in source', $cpi !== null);
if ($cpi !== null) {
	check('f4b: FOLLOWME_AUTO_CREATE read through the isset guard inside configpageinit',
		strpos($cpi, "isset(\$amp_conf['FOLLOWME_AUTO_CREATE']) && \$amp_conf['FOLLOWME_AUTO_CREATE']") !== false);
	check('f4b: no unguarded raw FOLLOWME_AUTO_CREATE read left in configpageinit',
		strpos($cpi, "if (\$amp_conf['FOLLOWME_AUTO_CREATE'])") === false);
}

$pgc = func_src('paging/functions.inc.php', 'paging_get_config');
check('f4b: paging_get_config found in source', $pgc !== null);
if ($pgc !== null) {
	check('f4b: paging_get_config no longer interpolates the page group',
		strpos($pgc, 'page_number='.$sq.'$grp'.$sq) === false
		&& strpos($pgc, 'page_number = '.$sq.'$grp'.$sq) === false);
	check('f4b: paging_get_config binds the page group via getCol params',
		strpos($pgc, 'SELECT ext FROM paging_groups WHERE page_number = ?') !== false
		&& strpos($pgc, 'getCol($sql, 0, array($grp))') !== false
		&& strpos($pgc, 'die_tlaniapbx(') !== false);
}

/* interfaz de miembro de cola: segura por construcción (restringida en la entrada), fijada */
$qpage = src('queues/page.queues.php');
check('f4b: queue member input stripped to digits/#/*/, at intake',
	strpos($qpage, 'preg_replace("/[^0-9#'.$bs.',*]/", "", $members[$key])') !== false);
check('f4b: member iface built from the fixed tech switch with re-cleaned number and penalty',
	strpos($qpage, 'preg_replace("/[^0-9#*]/", "", $this_member)') !== false
	&& strpos($qpage, 'preg_replace("/[^0-9*]/", "", $penalty_val)') !== false
	&& strpos($qpage, '$members[$key] = "$exten_type/$this_member,$penalty_val";') !== false
	&& strpos($qpage, '$members[$key] = "$exten_type/$this_member@$exten_context/n,$penalty_val";') !== false);
check('f4b: Local member context is the fixed from-queue literal',
	strpos($qpage, '$exten_context = "from-queue";') !== false);
check('f4b: queue_conf still emits the stored member iface verbatim',
	strpos($qconf, '"member=".$member."\n"') !== false);

/* ---- ayudantes F4-B: capturar SQL + parámetros enlazados mediante un $db de prueba ---- */
if (!defined('DB_FETCHMODE_ASSOC')) {
	define('DB_FETCHMODE_ASSOC', 2);
}
if (!function_exists('sql')) {
	function sql($sql, $type = 'query', $fetchmode = null) {
		global $db;
		return $db->$type($sql, $fetchmode);
	}
}
class f4b_stub_db {
	public $queries = array();
	public function query($sql, $params = array()) { $this->queries[] = array('query', $sql, $params); return null; }
	public function getCol($sql, $col = 0, $params = array()) { $this->queries[] = array('getCol', $sql, $params); return array('101', '102'); }
	public function getOne($sql, $params = array()) { $this->queries[] = array('getOne', $sql, $params); return '204'; }
	public function getAll($sql, $params = array(), $fetchmode = null) { $this->queries[] = array('getAll', $sql, $params); return array(); }
	public function prepare($sql) { $this->queries[] = array('prepare', $sql, array()); return $sql; }
	public function executeMultiple($stmt, $data) { $this->queries[] = array('executeMultiple', $stmt, $data); return null; }
	public function escapeSimple($str) { return addslashes($str); }
	public function IsError($obj) { return false; }
}
$db = new f4b_stub_db();
require $root.'/ivr/functions.inc.php';
require $root.'/findmefollow/functions.inc.php';

$db->queries = array();
ivr_change_destination('ivr-5,s,1', 'app-blackhole,hangup,1');
check('f4b (helper): ivr_change_destination binds dest values, never interpolates them',
	count($db->queries) === 1
	&& $db->queries[0] === array('query', 'UPDATE ivr_entries SET dest = ? WHERE dest = ?', array('app-blackhole,hangup,1', 'ivr-5,s,1')));

$db->queries = array();
$evil = "7'; DROP TABLE ivr_details; --";
ivr_delete($evil);
check('f4b (helper): ivr_delete binds the id at both DELETEs',
	count($db->queries) === 2
	&& $db->queries[0] === array('query', 'DELETE FROM ivr_details WHERE id = ?', array($evil))
	&& $db->queries[1] === array('query', 'DELETE FROM ivr_entries WHERE ivr_id = ?', array($evil)));

$db->queries = array();
$ok_ret = ivr_save_entries(5, array(
	'ext' => array("O'Brien, Jr.", ''),
	'goto' => array('ext-local,200,1', 'ext-local,201,1'),
	'ivr_ret' => array(1, 0),
	'spoken' => array('uno', 'dos'),
)) === true;
check('f4b (helper): ivr_save_entries binds the ivr id on DELETE',
	$db->queries[0] === array('query', 'DELETE FROM ivr_entries WHERE ivr_id = ?', array(5)));
check('f4b (helper): ivr_save_entries still bulk-inserts via prepared statement, values bound raw',
	$ok_ret
	&& $db->queries[1] === array('prepare', 'INSERT INTO ivr_entries VALUES (?, ?, ?, ?, ?)', array())
	&& $db->queries[2][0] === 'executeMultiple'
	&& $db->queries[2][2] === array(array(
		'ivr_id' => 5,
		'selection' => "O'Brien, Jr.",
		'dest' => 'ext-local,200,1',
		'ivr_ret' => 1,
		'spoken' => 'uno',
	)));

$db->queries = array();
findmefollow_change_destination('ext-local,204,dest', 'app-blackhole,zyapp,1');
check('f4b (helper): findmefollow_change_destination binds both destinations',
	count($db->queries) === 1
	&& $db->queries[0] === array('query', 'UPDATE findmefollow SET postdest = ? WHERE postdest = ?', array('app-blackhole,zyapp,1', 'ext-local,204,dest')));

$db->queries = array();
$usage = findmefollow_recordings_usage(7);
check('f4b (helper): findmefollow_recordings_usage binds the id at all three columns',
	count($db->queries) === 1
	&& $db->queries[0] === array('getAll', 'SELECT `grpnum` FROM `findmefollow` WHERE `annmsg_id` = ? OR `remotealert_id` = ? OR `toolate_id` = ?', array(7, 7, 7))
	&& $usage === array());

$db->queries = array();
$dests = findmefollow_check_destinations(array('ext-findmefollow,FM204,1', 'app-announcement,1,1'));
check('f4b (helper): findmefollow_check_destinations binds the IN() list',
	count($db->queries) === 1
	&& $db->queries[0][0] === 'getAll'
	&& $db->queries[0][1] === 'SELECT grpnum, postdest, name FROM findmefollow INNER JOIN users ON grpnum = extension WHERE postdest in (?,?)'
	&& $db->queries[0][2] === array('ext-findmefollow,FM204,1', 'app-announcement,1,1')
	&& $dests === array());

$GLOBALS['display'] = 'extensions';
$GLOBALS['extdisplay'] = '204';
$GLOBALS['followme_exten'] = '';
$db->queries = array();
$fmf_dests = findmefollow_destinations();
check('f4b (helper): findmefollow_destinations binds $extdisplay and still returns the FM destination',
	count($db->queries) === 1
	&& $db->queries[0] === array('getOne', 'SELECT grpnum FROM findmefollow WHERE grpnum = ?', array('204'))
	&& $fmf_dests === array(array('destination' => 'ext-findmefollow,FM204,1', 'description' => 'Force Follow Me')));

/* ---- F4-C: los últimos sitios SQL con escapeSimple pasan a enlace de parámetros ---- */
$paging_src = src('paging/functions.inc.php');
check('f4c: paging_get_devs no longer interpolates page_number', strpos($paging_src, "page_number='" . chr(36) . "grp'") === false);
check('f4c: paging_get_devs binds the group parameter', strpos($paging_src, 'page_number=?') !== false);
$fmf_get = func_src('findmefollow/functions.inc.php', 'findmefollow_get');
// escapeSimple sigue permitido SOLO para valores de ASTDB (database_put de AMI), nunca para SQL
check('f4c: findmefollow_get binds grpnum at both SQL queries (no $db->escapeSimple interpolation)', $fmf_get !== null && strpos($fmf_get, '$db->escapeSimple') === false && strpos($fmf_get, 'WHERE grpnum = ?') !== false && strpos($fmf_get, '`extension` = ?') !== false);
check('f4c: findmefollow_get fails loudly on DB errors', $fmf_get !== null && strpos($fmf_get, 'die_tlaniapbx') !== false);
check('no unexpected PHP diagnostics during the test', $php_messages === 0);

exit($failures === 0 ? 0 : 1);
