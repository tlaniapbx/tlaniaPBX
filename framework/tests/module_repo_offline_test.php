<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Tlania T3.2 (D12): Module Admin no longer contacts the old upstream module repository
 * (cloud.issabel.org, cloud2.issabel.org) and never sends an install id.
 *  - MODULE_REPO is empty by default (initial_settings.csv, upgradefromfpbx.db) and
 *    tlaniapbx_settings_init() empties an existing value that points at old upstream hosts.
 *  - With MODULE_REPO empty, module_getonlinexml() makes no HTTP request (the transport
 *    file_get_contents_url() is a counting stub here) and the module page shows
 *    "modules are updated with apt" instead of "Check Online"; local upload stays (T14.2).
 *  - generate_module_repo_url() no longer appends installid/firstinstall/type/brandid/
 *    version parameters; an administrator's own MODULE_REPO is still fetched as before.
 * Usage: php -d error_reporting=-1 framework/tests/module_repo_offline_test.php
 */
error_reporting(E_ALL);
$failures = 0;
function check($name, $ok, $detail = '') {
	global $failures;
	echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
	if (!$ok) $failures++;
}
$fw = dirname(__DIR__);
$lib = "$fw/amp_conf/htdocs/admin/libraries";
function fn_source($file, $name) {
	return preg_match('/^function '.preg_quote($name, '/').'\(.*?^}$/ms', file_get_contents($file), $m) ? $m[0] : '';
}

/* defaults: no old upstream repository anywhere */
$csv = array_map(function ($l) { return str_getcsv($l, ',', '"', '\\'); }, file("$fw/initial_settings.csv"));
$repo = array_values(array_filter($csv, function ($r) { return isset($r[1]) && $r[1] === 'MODULE_REPO'; }));
check('initial_settings.csv: MODULE_REPO default is empty and may be empty', count($repo) == 1 && $repo[0][2] === '' && $repo[0][6] === '1',
	json_encode($repo));
$up = file_get_contents("$fw/SQL/upgradefromfpbx.db");
check('upgradefromfpbx.db: MODULE_REPO inserted empty', preg_match("/VALUES \\('MODULE_REPO','','Repo Server',10,'repo server','text','','',/", $up) === 1);

/* upgrade: tlaniapbx_settings_init() clears an old upstream repository value */
$init = fn_source("$fw/libtlaniapbx.install.php", 'tlaniapbx_settings_init');
check('tlaniapbx_settings_init() clears a MODULE_REPO that points at old upstream hosts',
	preg_match('/module_repo_points_to_old_upstream\(\$tlaniapbx_conf->get_conf_setting\(\'MODULE_REPO\'\)\)/', $init) === 1
	&& preg_match("/set_conf_values\\(array\\('MODULE_REPO' => ''\\), false, true\\)/", $init) === 1);
$pred = fn_source("$fw/libtlaniapbx.install.php", 'module_repo_points_to_old_upstream');
check('module_repo_points_to_old_upstream() defined', $pred !== '');
if ($pred !== '') {
	eval($pred);
	$old = 'http://cloud.issabel'.'.org,http://cloud2.issabel'.'.org';
	check('upgrade: the old upstream default list is cleared', module_repo_points_to_old_upstream($old) === true);
	check('upgrade: one old upstream host is enough', module_repo_points_to_old_upstream('https://mirror.example.net,http://cloud2.issabel'.'.org') === true);
	check('upgrade: an administrator repository is kept', module_repo_points_to_old_upstream('https://modules.example.net') === false);
	check('upgrade: an empty value stays empty', module_repo_points_to_old_upstream('') === false);
	check('upgrade: a lookalike host is kept', module_repo_points_to_old_upstream('https://notissabel'.'.org.example.net') === false);
}

/* transport stub and the minimum of the framework that module_getonlinexml() needs */
$GLOBALS['http_calls'] = array();
function file_get_contents_url($u) { $GLOBALS['http_calls'][] = $u; return false; }
function __($s) { return $s; }
function getversion() { return '2.11.0'; }
function sql($q, $type = 'query', $mode = null) { $GLOBALS['sql'][] = $q; return ($type == 'getRow') ? array('time' => 0, 'data' => '') : null; }
define('DB_FETCHMODE_ASSOC', 2);
class FakeDB { function escapeSimple($s) { return addslashes($s); } }
$db = new FakeDB();
function engine_getinfo() { return array('engine' => 'asterisk', 'version' => '24.0.0', 'raw' => 'Asterisk 24.0.0'); }
function _module_distro_id() { return array('pbx_type' => 'tlania', 'pbx_version' => '5'); }
function _module_brandid() { return false; }
function _module_deploymentid() { return false; }
function mod_func_iterator($f, $p) { return array(); }
function _module_generate_unique_id($t = null) { $GLOBALS['unique_id_calls']++; return array('uniqueid' => 'ID', 'type' => ''); }
function _module_regenerate_unique_id() { $GLOBALS['unique_id_calls']++; return array('uniqueid' => 'ID', 'type' => ''); }
$GLOBALS['unique_id_calls'] = 0;

eval(fn_source("$lib/utility.functions.php", 'generate_module_repo_url'));
eval(fn_source("$lib/module.functions.php", 'module_getonlinexml'));

$amp_conf = array('MODULE_REPO' => '', 'MODULEADMIN_SKIP_CACHE' => false, 'MODULEADMINWGET' => false);
$GLOBALS['sql'] = array();
$r = module_getonlinexml();
check('empty MODULE_REPO: module list check makes no HTTP call', $GLOBALS['http_calls'] === array(), json_encode($GLOBALS['http_calls']));
check('empty MODULE_REPO: no online list and no error flagged', $r === null && empty($module_getonlinexml_error));
check('empty MODULE_REPO: the module cache is not touched', $GLOBALS['sql'] === array(), json_encode($GLOBALS['sql']));
check('empty MODULE_REPO: no repository URL generated', generate_module_repo_url('/modules-2.11.xml', true) === array());

$amp_conf['MODULE_REPO'] = 'https://modules.example.net';
$urls = generate_module_repo_url('/modules-2.11.xml', true);
check('own repository: URL without install id or version parameters', $urls === array('https://modules.example.net/modules-2.11.xml'),
	json_encode($urls));
check('own repository: no unique id generated', $GLOBALS['unique_id_calls'] === 0);
$GLOBALS['http_calls'] = array();
module_getonlinexml();
check('own repository: module list fetched from it as before', $GLOBALS['http_calls'] === array(array('https://modules.example.net/modules-2.11.xml')),
	json_encode($GLOBALS['http_calls']));
check('own repository: an unreachable repository is reported as an error', $module_getonlinexml_error === true);

$util = file_get_contents("$lib/utility.functions.php");
check('no installid/firstinstall request parameters left', strpos($util, 'installid=') === false && strpos($util, 'firstinstall=') === false);
$mod = file_get_contents("$lib/module.functions.php");
check('unique install id generators removed', strpos($mod, 'function _module_generate_unique_id') === false
	&& strpos($mod, 'function _module_regenerate_unique_id') === false);

/* module page: online check disabled, local upload kept */
$page = "$fw/amp_conf/htdocs/admin/page.modules.php";
$psrc = file_get_contents($page);
check('page.modules.php: online disabled when MODULE_REPO is empty',
	strpos($psrc, "define('MODULE_REPO_DISABLED', trim((string)\$amp_conf['MODULE_REPO']) === '');") !== false
	&& strpos($psrc, "isset(\$_REQUEST['check_online']) && !MODULE_REPO_DISABLED") !== false
	&& strpos($psrc, "&& !EXTERNAL_PACKAGE_MANAGEMENT && !MODULE_REPO_DISABLED) ? 1 : 0;") !== false);
check('page.modules.php: local upload handler kept', strpos($psrc, '$res = module_handleupload($_FILES[\'uploadmod\']);') !== false);
check('page.modules.php: no Tlania help or trac links', strpos($psrc, 'tlaniapbx-help-system') === false && strpos($psrc, '/trac/') === false);
eval(fn_source($page, 'displayRepoSelect'));
$display = 'modules'; $type = 'setup'; $online = 0; $tabindex = 0; $active_repos = array();
define('MODULE_REPO_DISABLED', true);
ob_start(); displayRepoSelect(array('upload')); $html = ob_get_clean();
check('repository empty: page says modules are updated with apt', strpos($html, 'Online module updates are disabled: modules are updated with apt.') !== false, $html);
check('repository empty: no dnf wording left', strpos($html, 'dnf') === false, $html);
check('repository empty: no "Check Online" button', strpos($html, 'check_online') === false, $html);
check('repository empty: "Upload modules" button kept', strpos($html, 'Upload modules') !== false && strpos($html, 'extdisplay=upload') !== false, $html);

$tick = fn_source($page, 'trac_replace_ticket');
eval($tick);
check('changelog ticket references stay plain text', trac_replace_ticket(array('#1234', '1234')) === '#1234');

echo $failures ? "FAILED: $failures\n" : "ALL PASS\n";
exit($failures ? 1 : 0);
