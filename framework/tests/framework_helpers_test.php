<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Defectos de ayudantes del framework hallados al migrar los módulos opcionales
 * (2026-11-16): cada uno emitía advertencias o fallaba en PHP 8.5.
 *  - ipbx_which(): leía $path[0] cuando `which` no encontraba nada.
 *  - helpers/Email.php: next(explode(...)) pasa un temporal por referencia.
 *  - php-asmanager.php: AST_SPOOL_DIR leía $asterisk_conf, sin definir cuando la
 *    biblioteca se incluye desde dentro de una función.
 *  - retrieve_conf: creaba archivos conf faltantes con `touch $target` y
 *    `chown asterisk.asterisk $target` (ruta sin entrecomillar; owner.group obsoleto).
 *
 * Uso: php -d error_reporting=-1 framework/tests/framework_helpers_test.php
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
$fw = dirname(__DIR__);
$lib = $fw.'/amp_conf/htdocs/admin/libraries';
$mode = $argv[1] ?? '';

if ($mode === 'which') {
	$amp_conf = array();
	function __($s) { return $s; }
	class tlaniapbx_conf {
		public static function &create() { static $o; $o = $o ?: new tlaniapbx_conf(); return $o; }
		public function get_conf_setting($k) { return ''; }
		public function define_conf_setting($k, $v) { }
		public function commit_conf_settings() { }
	}
	require $lib.'/utility.functions.php';
	$r = ipbx_which('definitely-not-a-binary-xyz');
	echo 'RESULT='.var_export($r, true)."\n";
	exit(0);
}
if ($mode === 'asman') {
	function load_asman() {
		$bootstrap_settings = array('amportal_conf_initialized' => true);
		$amp_conf = array('ASTETCDIR' => '/etc/asterisk', 'ASTSPOOLDIR' => '/var/spool/asterisk');
		require dirname(__DIR__).'/amp_conf/htdocs/admin/libraries/php-asmanager.php';
	}
	load_asman();
	echo 'SPOOL='.AST_SPOOL_DIR."\n";
	exit(0);
}

if ($mode === 'amidown') {
	function load_asman_down() {
		$bootstrap_settings = array('amportal_conf_initialized' => true);
		$amp_conf = array('ASTETCDIR' => '/nonexistent', 'ASTSPOOLDIR' => '/var/spool/asterisk');
		require dirname(__DIR__).'/amp_conf/htdocs/admin/libraries/php-asmanager.php';
	}
	load_asman_down();
	// Asterisk caído: nada escucha en el puerto 1
	$m = new AGI_AsteriskManager(null, array('server' => '127.0.0.1', 'port' => '1', 'username' => 'u', 'secret' => 's'));
	$m->socket = false;
	$r = $m->send_request('Ping', array(), true);
	echo 'SEND='.var_export($r, true)."\n";
	$m->disconnect();
	echo 'DISCONNECT=ok socket='.var_export($m->socket, true)."\n";
	// cliente configurado cuyo Asterisk desapareció: el reintento reconecta y falla limpiamente
	$m->server = '127.0.0.1';
	$m->port = 1;
	$m->socket = false;
	echo 'SEND2='.var_export($m->send_request('Ping', array(), true), true)."\n";
	exit(0);
}

$run = function ($m) {
	return shell_exec(escapeshellarg(PHP_BINARY).' -d error_reporting=-1 -d display_errors=1 '.escapeshellarg(__FILE__).' '.$m.' 2>&1');
};
$out = $run('which');
check('ipbx_which() of a missing binary returns false without warnings',
	strpos($out, 'RESULT=false') !== false && !preg_match('/Warning|Notice|Deprecated/', $out), trim($out));
$out = $run('asman');
check('php-asmanager.php included from a function defines AST_SPOOL_DIR without warnings',
	strpos($out, 'SPOOL=/var/spool/asterisk') !== false && !preg_match('/Warning|Notice|Deprecated/', $out), trim($out));

$email = file_get_contents($fw.'/amp_conf/htdocs/admin/helpers/Email.php');
check('Email.php no longer passes explode() to next() by reference', strpos($email, 'next(explode(') === false);

$rc = file_get_contents($fw.'/amp_conf/bin/retrieve_conf');
check('retrieve_conf: no unquoted touch/chown of $target', strpos($rc, 'exec("touch $target"') === false && strpos($rc, 'chown asterisk.asterisk $target') === false);
check('retrieve_conf: owner given as asterisk:asterisk', strpos($rc, "'chown asterisk:asterisk '") !== false);

/* res_pjsip_notify no carga sin pjsip_notify.conf (módulo restart,
 * phone check-cfg); verificado en Asterisk 24: 0 -> 1 módulo cargado. */
$pn = @file_get_contents($fw.'/amp_conf/astetc/pjsip_notify.conf');
check('astetc ships pjsip_notify.conf with check-cfg/reboot entries',
	$pn !== false && strpos($pn, '[polycom-check-cfg]') !== false && strpos($pn, '[yealink-reboot]') !== false
	&& strpos($pn, '#tryinclude pjsip_notify_custom.conf') !== false);
// el .deb construido ($TLANIA_DEB_DIR; falla cuando no está definido)
require_once dirname($fw).'/tests/lib/deb.php';
$rec = array_map('trim', explode(',', tlaniapbx_deb_field('Recommends')));
check('the package recommends ghostscript and libtiff-tools for fax PDF attachments',
	is_array(tlaniapbx_deb()) && in_array('ghostscript', $rec, true) && in_array('libtiff-tools', $rec, true),
	is_string(tlaniapbx_deb()) ? tlaniapbx_deb() : 'Recommends: '.implode(', ', $rec));

$util = file_get_contents($lib.'/utility.functions.php');
check('edit_crontab() starts $cron_add as an array (false -> array is deprecated)',
	strpos($util, '$cron_add = false;') === false && strpos($util, '$cron_add = array();') !== false);

check('dbug_printtree() recurses into itself (printtree() does not exist)',
	strpos($util, 'printtree($val') === false || strpos($util, 'dbug_printtree($val, $indent)') !== false);
check('generated-CSS delete warning uses the defined $mainstyle_css_gen',
	strpos($util, '$mainstyle_css_generated_full_path') === false);

$out = $run('amidown');
check('php-asmanager with Asterisk down: send_request() returns false (no fwrite(false) fatal)',
	strpos($out, 'SEND=false') !== false && strpos($out, 'TypeError') === false && strpos($out, 'Fatal') === false, trim($out));
check('php-asmanager configured client, Asterisk gone: retry fails cleanly with false',
	strpos($out, 'SEND2=false') !== false, trim($out));
check('php-asmanager with Asterisk down: disconnect() is safe and leaves no socket',
	strpos($out, 'DISCONNECT=ok socket=false') !== false, trim($out));
foreach (array('framework/amp_conf/agi-bin/phpagi-asmanager.php', 'superfecta/agi/phpagi-asmanager.php') as $copy) {
	$cs = file_get_contents(dirname($fw).'/'.$copy);
	check("$copy: socket checked before fwrite/feof and in disconnect()",
		strpos($cs, 'if ($this->socket && is_resource($this->socket)) {') !== false
		&& strpos($cs, '!$this->socket || !is_resource($this->socket) || feof($this->socket)') !== false
		&& strpos($cs, 'feof($this->socket) || !$this->socket') === false);
}

echo $failures ? "FAILED: $failures\n" : "ALL PASS\n";
exit($failures ? 1 : 0);
