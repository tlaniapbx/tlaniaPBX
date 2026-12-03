<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Debian 13: los valores predeterminados que dependían de rutas o nombres de EL ahora provienen de la
 * capa de plataforma de Tlania (tlania-config-helpers). Los ajustes almacenados en instalaciones existentes se conservan.
 *  - valores heredados de tlaniapbx_conf para AMPDEVUSER/AMPDEVGROUP = group.web (antes "apache");
 *    un valor almacenado prevalece y la capa solo se lee cuando falta el ajuste.
 *  - CERTLISTFILE predeterminado = file.ca_bundle en core/install.php (ajuste nuevo y el
 *    valor forzado en cada instalación de core); core_conf::generate_pjsip_transport_additional usa
 *    el valor almacenado solo mientras ese archivo exista; de lo contrario, file.ca_bundle.
 *  - la plantilla "Full Backup" respalda dir.tftp_root (antes /tftpboot).
 *  - DAHDIEXEC predeterminado = el wrapper /usr/libexec/tlaniapbx/dahdi-service propiedad de root
 *    (antes /etc/init.d/dahdi).
 * La capa proviene del checkout hermano ../tlania-config_helpers; los valores se inyectan mediante
 * $GLOBALS['TLANIA_PLATFORM'] / $GLOBALS['TLANIA_PLATFORM_FILE']. La prueba falla cuando falta el
 * checkout hermano.
 * Uso: php -d error_reporting=-1 framework/tests/platform_defaults_test.php
 */
error_reporting(E_ALL);
$php_messages = 0;
set_error_handler(function ($errno, $errstr, $errfile, $errline) {
	if (!(error_reporting() & $errno)) { return true; }
	fwrite(STDERR, "PHP message: $errstr at $errfile:$errline\n");
	$GLOBALS['php_messages']++;
	return true;
});
$failures = 0;
function check($name, $ok, $detail = '') {
	global $failures;
	echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
	if (!$ok) { $failures++; }
}
$repo = dirname(__DIR__, 2);
$layer = dirname($repo).'/tlania-config_helpers';
$DEB = "$layer/platform/platform.d/debian13.conf";
$EL = "$layer/tests/fixtures/platform.d/test-el10.conf";
foreach (array("$layer/platform/TlaniaPlatform.class.php", $DEB, $EL) as $f) {
	if (!is_file($f)) {
		echo "FAIL: platform layer file $f is missing: clone tlania-config_helpers next to tlaniaPBX\n";
		exit(1);
	}
}
require_once "$layer/platform/TlaniaPlatform.class.php";
$GLOBALS['TLANIA_PLATFORM_FILE'] = $DEB;
$tmp = sys_get_temp_dir().'/platform_defaults_'.getmypid();
@mkdir($tmp, 0700, true);
register_shutdown_function(function () use ($tmp) { exec('rm -rf '.escapeshellarg($tmp)); });

/** Código fuente del bloque de sentencias que empieza en la línea que coincide con $start y termina en la
 *  primera línea que coincide con $end en la columna 0 (inclusive). */
function block($file, $start, $end) {
	$out = array(); $in = false;
	foreach (file($file) as $line) {
		if (!$in && strpos($line, $start) !== false) $in = true;
		if ($in) {
			$out[] = $line;
			if (count($out) > 1 && preg_match($end, $line)) break;
		}
	}
	return implode('', $out);
}

// --- valores heredados de tlaniapbx_conf --------------------------------------------------
function __($s) { return $s; }
define('TLANIAPBX_IS_AUTH', true);
function engine_getinfo($force_read = false) { return array('engine' => 'asterisk', 'version' => '24.0.0'); }
require "$repo/framework/amp_conf/htdocs/admin/libraries/utility.functions.php";
require_once "$repo/framework/amp_conf/htdocs/admin/libraries/tlaniapbx_conf.class.php";
function legacy_conf(array $preset) {
	global $tmp;
	$c = (new ReflectionClass('tlaniapbx_conf'))->newInstanceWithoutConstructor();
	$c->conf = $preset + array('ASTETCDIR' => $tmp);
	$c->db_conf_store = array();
	touch("$tmp/amportal.conf");
	chmod("$tmp/amportal.conf", 0600); // escribible: la base de datos es la autoridad
	return $c->parse_amportal_conf("$tmp/amportal.conf");
}
$conf = legacy_conf(array());
check('AMPDEVUSER/AMPDEVGROUP missing: default is group.web of Debian (www-data)',
	$conf['AMPDEVUSER'] === 'www-data' && $conf['AMPDEVGROUP'] === 'www-data', var_export(array($conf['AMPDEVUSER'], $conf['AMPDEVGROUP']), true));
$GLOBALS['TLANIA_PLATFORM_FILE'] = $EL;
$conf = legacy_conf(array());
check('EL10 platform data: default stays "apache" as before',
	$conf['AMPDEVUSER'] === 'apache' && $conf['AMPDEVGROUP'] === 'apache', var_export(array($conf['AMPDEVUSER'], $conf['AMPDEVGROUP']), true));
$GLOBALS['TLANIA_PLATFORM_FILE'] = "$tmp/no-such-platform.conf";
try {
	$conf = legacy_conf(array('AMPDEVUSER' => 'asterisk', 'AMPDEVGROUP' => ' asterisk '));
	check('stored AMPDEVUSER/AMPDEVGROUP kept (trimmed as before), layer not read',
		$conf['AMPDEVUSER'] === 'asterisk' && $conf['AMPDEVGROUP'] === 'asterisk', var_export($conf, true));
} catch (RuntimeException $e) {
	check('stored AMPDEVUSER/AMPDEVGROUP kept, layer not read', false, $e->getMessage());
}
$conf = legacy_conf(array('AMPDEVUSER' => 'asterisk', 'AMPDEVGROUP' => 'asterisk'));
check('other legacy defaults unchanged (AMPDBNAME, AMPENGINE, ASTMODDIR)',
	$conf['AMPDBNAME'] === 'asterisk' && $conf['AMPENGINE'] === 'asterisk' && $conf['ASTMODDIR'] === '/usr/lib/asterisk/modules',
	var_export(array($conf['AMPDBNAME'], $conf['AMPENGINE'], $conf['ASTMODDIR']), true));
$GLOBALS['TLANIA_PLATFORM_FILE'] = $DEB;
$cls = file_get_contents("$repo/framework/amp_conf/htdocs/admin/libraries/tlaniapbx_conf.class.php");
check('tlaniapbx_conf: no "apache" default left', strpos($cls, "array(CONF_TYPE_TEXT, 'apache')") === false);

// --- CERTLISTFILE en core/install.php -------------------------------------------------
class FakeConf {
	public $exists; public $calls = array();
	function __construct($exists) { $this->exists = $exists; }
	function conf_setting_exists($k) { return $this->exists; }
	function define_conf_setting($k, $set) { $this->calls[] = array('define', $k, $set['value'], $set['defaultval']); }
	function set_conf_values($arr, $commit = false, $override = false) { $this->calls[] = array('set', key($arr), current($arr)); }
}
if (!defined('CONF_TYPE_TEXT')) define('CONF_TYPE_TEXT', 'text');
$cert = block("$repo/core/install.php", "if(!\$tlaniapbx_conf->conf_setting_exists('CERTLISTFILE')) {", '/^}\s*$/');
check('core/install.php: CERTLISTFILE block found', $cert !== '');
foreach (array(false, true) as $exists) {
	$tlaniapbx_conf = new FakeConf($exists);
	$set = array();
	eval($cert);
	$want = $exists ? array(array('set', 'CERTLISTFILE', '/etc/ssl/certs/ca-certificates.crt'))
		: array(array('define', 'CERTLISTFILE', '/etc/ssl/certs/ca-certificates.crt', '/etc/ssl/certs/ca-certificates.crt'));
	check('core/install.php: CERTLISTFILE '.($exists ? 'existing: set to' : 'new: defined with').' file.ca_bundle',
		$tlaniapbx_conf->calls === $want, var_export($tlaniapbx_conf->calls, true));
}
$GLOBALS['TLANIA_PLATFORM_FILE'] = $EL;
$tlaniapbx_conf = new FakeConf(true); $set = array();
eval($cert);
check('core/install.php: EL10 platform data gives the former /etc/pki/tls/certs/ca-bundle.crt',
	$tlaniapbx_conf->calls === array(array('set', 'CERTLISTFILE', '/etc/pki/tls/certs/ca-bundle.crt')), var_export($tlaniapbx_conf->calls, true));
$GLOBALS['TLANIA_PLATFORM_FILE'] = $DEB;

// --- CERTLISTFILE al generar (core_conf) ---------------------------------------
require "$repo/framework/amp_conf/htdocs/admin/libraries/extensions.class.php";
require "$repo/core/functions.inc.php";
if (!defined('DB_FETCHMODE_ASSOC')) { define('DB_FETCHMODE_ASSOC', 2); }
if (!class_exists('DB')) { class DB { public static function IsError($r) { return false; } } }
class FakeSettingsDb {
	public function getAll($sql, $mode = null) { return strpos($sql, 'pjsipsettings') !== false ? $GLOBALS['rows'] : array(); }
	public function getOne($sql) { return null; }
	public function getRow($sql, $mode = null) { return array(); }
	public function getCol($sql, $col = 0) { return array(); }
	public function query($sql) { return true; }
	public function IsError($r) { return false; }
	public function escapeSimple($s) { return addslashes($s); }
}
function sql($q, $type = 'query', $mode = null) { return $type === 'getOne' ? null : array(); }
$db = new FakeSettingsDb();
file_put_contents("$tmp/bundle.crt", "ca");
file_put_contents("$tmp/custom.crt", "ca");
file_put_contents("$tmp/asterisk.pem", "cert+key");
$GLOBALS['rows'] = array();
foreach (array('bindport' => '5060', 'tlsbindport' => '5061', 'certfile' => "$tmp/asterisk.pem") as $k => $v) {
	$GLOBALS['rows'][] = array('keyword' => $k, 'data' => $v);
}
function ca_list($cert = null) {
	global $amp_conf;
	$amp_conf = array('AMPDBENGINE' => 'mysql');
	if ($cert !== null) $amp_conf['CERTLISTFILE'] = $cert;
	$c = new core_conf();
	$out = $c->generate_pjsip_transport_additional('24.0.0');
	return preg_match('/^ca_list_file=(.*)$/m', $out, $m) ? $m[1] : '(no transport-tls)';
}
$GLOBALS['TLANIA_PLATFORM'] = array('file.ca_bundle' => "$tmp/bundle.crt");
check('pjsip: an existing stored CERTLISTFILE is used', ca_list("$tmp/custom.crt") === "$tmp/custom.crt", ca_list("$tmp/custom.crt"));
check('pjsip: a stored EL path that does not exist falls back to file.ca_bundle',
	ca_list('/etc/pki/tls/certs/ca-bundle.crt') === "$tmp/bundle.crt", ca_list('/etc/pki/tls/certs/ca-bundle.crt'));
check('pjsip: no CERTLISTFILE setting: file.ca_bundle', ca_list() === "$tmp/bundle.crt", ca_list());
check('pjsip: empty CERTLISTFILE: file.ca_bundle', ca_list('') === "$tmp/bundle.crt", ca_list(''));
$GLOBALS['TLANIA_PLATFORM'] = array('file.ca_bundle' => "$tmp/missing.crt");
check('pjsip: neither file exists: no TLS transport, as before', ca_list("$tmp/gone.crt") === '(no transport-tls)', ca_list("$tmp/gone.crt"));
unset($GLOBALS['TLANIA_PLATFORM']);
$fsrc = file_get_contents("$repo/core/functions.inc.php");
check('core/functions.inc.php: no /etc/pki literal left', strpos($fsrc, '/etc/pki') === false);

// --- directorio TFTP de la plantilla Full Backup ----------------------------------------
$bsrc = file_get_contents("$repo/backup/install.php");
check('backup/install.php: no /tftpboot literal left', strpos($bsrc, "'/tftpboot'") === false);
if (preg_match('/^(\s*\$temp\[\'full\'\]\[\'path\'\]\[\]\s*=\s*TlaniaPlatform::get\(\'dir\.tftp_root\'\);)$/m', $bsrc, $m)) {
	$temp = array('full' => array('path' => array()));
	eval($m[1]);
	check('backup/install.php: Full Backup path = dir.tftp_root (/srv/tftp)', $temp['full']['path'] === array('/srv/tftp'), var_export($temp, true));
} else {
	check('backup/install.php: Full Backup path = TlaniaPlatform::get(\'dir.tftp_root\')', false);
}
check('backup/install.php: layer loaded from its root-owned location only',
	strpos($bsrc, "require_once '/usr/share/tlania/libs/TlaniaPlatform.class.php';") !== false);
check('backup/install.php: default templates still created only when none exist',
	strpos($bsrc, "if (\$db->getOne('SELECT COUNT(*) FROM backup_templates') < 1) {") !== false);

// --- valor predeterminado de DAHDIEXEC ------------------------------------------------------------------
$dsrc = file_get_contents("$repo/dahdiconfig/install.php");
check('dahdiconfig/install.php: DAHDIEXEC default is /usr/libexec/tlaniapbx/dahdi-service',
	preg_match("#\\\$set\\['value'\\] = '/usr/libexec/tlaniapbx/dahdi-service';\n(?:[^\n]*\n){10}\\\$tlaniapbx_conf->define_conf_setting\\('DAHDIEXEC',#", $dsrc) === 1);
check('dahdiconfig/install.php: no /etc/init.d/dahdi left', strpos($dsrc, '/etc/init.d/dahdi') === false);

check('no PHP warnings or notices', $php_messages === 0, "$php_messages message(s)");
echo "\n";
if ($failures > 0) {
	echo "$failures assertion(s) failed\n";
	exit(1);
}
echo "all assertions passed\n";
