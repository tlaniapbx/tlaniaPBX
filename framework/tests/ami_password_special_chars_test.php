<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * El usuario/contraseña de AMI (AMPMGRUSER/AMPMGRPASS) y otros secretos con
 * caracteres especiales, de extremo a extremo:
 *  1. set_conf_values() rechaza (no guarda ni aplica nada) un AMPMGRPASS o
 *     AMPMGRUSER con ';', CR o LF: manager.conf tendría un secreto distinto
 *     al de la base de datos. initial_settings.csv lleva la misma regla como
 *     expresión regular de validación de ambos ajustes.
 *  2. amportal_generate() -> amportal.conf -> todo lector devuelve el valor
 *     exactamente: load_amportal_conf de tlaniapbx_engine (ejecutado en bash),
 *     el cargador de apply_conf.sh y cada copia de tlaniapbx_amportal_setting() de
 *     los AGI (barras invertidas, comillas, espacios, $ & ! # ' y UTF-8).
 *  3. phpagi.conf escrito por phpagiconf_gen_conf() es leído de vuelta por el
 *     AGI_AsteriskManager de phpagi con el secreto y el usuario exactos.
 *  4. tlaniapbx-mysql-lookup.php: un valor de canal sustituido fuera de una
 *     cadena SQL entrecomillada se convierte en un literal entrecomillado, nunca en código SQL.
 *
 * Uso: php framework/tests/ami_password_special_chars_test.php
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
$messages = array();
set_error_handler(function ($no, $str, $file, $line) use (&$messages) {
	$messages[] = "$str ($file:$line)";
	return true;
});

$repo = dirname(dirname(__DIR__));
$fw = $repo.'/framework';
$tmp = rtrim(sys_get_temp_dir(), '/').'/ami_password_test.'.getmypid().'.'.mt_rand();
mkdir($tmp, 0700);

/* ejecuta un comando (arreglo argv, sin shell), devuelve array(exit, stdout, stderr) */
function run(array $cmd) {
	$p = @proc_open($cmd, array(1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes);
	if ($p === false) {
		return array(127, '', 'cannot run '.$cmd[0]);
	}
	$out = stream_get_contents($pipes[1]);
	$err = stream_get_contents($pipes[2]);
	fclose($pipes[1]);
	fclose($pipes[2]);
	return array(proc_close($p), $out, $err);
}
function show($s) {
	return json_encode($s, JSON_UNESCAPED_UNICODE);
}

$passwords = array(
	'a;b', 'a\\b', '"q"', "'s'", '$x&y!', 'p w', 'a#b', "x'y", 'ñandú€', ' lead', 'trail ',
	'a\\ b', '\\', 'x\\', '\\"', "t\tab", '${HOME}', '$(id)', '`id`', 'a=b', '#start', 'plain',
);

/* ---- tlaniapbx_conf con stubs (sin base de datos) ---------------------------- */

$ami_calls = array();
$amp_conf = array();
function __($s) { return $s; }
function tlaniapbx_log($level, $msg) { }
function die_tlaniapbx($msg) { throw new Exception($msg); }
function ipbx_ami_update($user = false, $pass = false, $wt = false) {
	global $ami_calls;
	$ami_calls[] = array($user, $pass);
}
require $fw.'/amp_conf/htdocs/admin/libraries/tlaniapbx_conf.class.php';

$csv = array();
foreach (file($fw.'/initial_settings.csv') as $line) {
	$row = str_getcsv($line, ',', '"', '\\');
	$csv[$row[1]] = $row;
}

function make_conf(array $values) {
	global $csv;
	$r = new ReflectionClass('tlaniapbx_conf');
	$c = $r->newInstanceWithoutConstructor();
	$c->conf = array();
	$c->db_conf_store = array();
	foreach ($values as $k => $v) {
		$c->db_conf_store[$k] = array(
			'value' => $v, 'defaultval' => $csv[$k][2], 'options' => $csv[$k][3], 'name' => $csv[$k][4],
			'category' => $csv[$k][0], 'emptyok' => $csv[$k][6], 'level' => $csv[$k][7],
			'readonly' => $csv[$k][8], 'type' => $csv[$k][9], 'hidden' => 0, 'modified' => false,
		);
		$c->conf[$k] =& $c->db_conf_store[$k]['value'];
	}
	return $c;
}

/* ---- 1. la capa de ajustes rechaza ; CR LF ----------------------------------- */

foreach (array('AMPMGRPASS', 'AMPMGRUSER') as $k) {
	$re = isset($csv[$k]) ? $csv[$k][3] : '';
	$ok = $re !== '' && @preg_match($re, '') !== false;
	check("initial_settings.csv: $k has a validation regex", $ok, show($re));
	if ($ok) {
		$bad = array_filter(array("a;b", "a\nb", "a\rb", "ab\n", ';'), function ($v) use ($re) { return preg_match($re, $v) === 1; });
		check("initial_settings.csv: $k regex rejects ; CR LF", empty($bad), show(array_values($bad)));
		$good = array_filter($passwords, function ($v) use ($re) { return $v !== 'a;b' && preg_match($re, $v) !== 1; });
		check("initial_settings.csv: $k regex accepts the other special characters", empty($good), show(array_values($good)));
	}

	foreach (array("a;b", "a\nb", "a\rb") as $bad) {
		$c = make_conf(array('AMPMGRPASS' => 'amp111', 'AMPMGRUSER' => 'admin'));
		$c->db_conf_store[$k]['options'] = ''; // una instalación cuya fila es anterior a la expresión regular
		$amp_conf = array($k => 'before');
		$ami_calls = array();
		$GLOBALS['amp_conf'] = $amp_conf;
		$cnt = $c->set_conf_values(array($k => $bad), false);
		$st = $c->get_last_update_status();
		$stored = $c->db_conf_store[$k]['value'];
		check("set_conf_values refuses $k=".show($bad)." (nothing stored, applied or put in \$amp_conf)",
			$cnt === 0 && $stored === ($k === 'AMPMGRPASS' ? 'amp111' : 'admin') && !$c->db_conf_store[$k]['modified']
			&& empty($ami_calls) && $GLOBALS['amp_conf'][$k] === 'before'
			&& empty($st[$k]['saved']) && $st[$k]['msg'] !== '' && $st[$k]['orig_value'] !== $st[$k]['saved_value'],
			show(array($cnt, $stored, $ami_calls, $GLOBALS['amp_conf'][$k], $st[$k])));
	}

	$c = make_conf(array('AMPMGRPASS' => 'amp111', 'AMPMGRUSER' => 'admin'));
	$ami_calls = array();
	$val = 'n3w$&"\\ pw#';
	$cnt = $c->set_conf_values(array($k => $val), false);
	check("set_conf_values stores and applies a valid $k with special characters",
		$cnt === 1 && $c->db_conf_store[$k]['value'] === $val && count($ami_calls) === 1 && $GLOBALS['amp_conf'][$k] === $val,
		show(array($cnt, $c->db_conf_store[$k]['value'], $ami_calls)));
}

/* ---- 2. ida y vuelta de amportal.conf ----------------------------------------- */

$engine = $fw.'/amp_conf/bin/tlaniapbx_engine';
$apply = $fw.'/apply_conf.sh';
$extract = function ($file, array $names) {
	$src = file_get_contents($file);
	$out = '';
	foreach ($names as $n) {
		if (preg_match('/^'.preg_quote($n, '/').'\(\) \{\n.*?^\}\n/ms', $src, $m)) {
			$out .= $m[0];
		}
	}
	return $out;
};
$engine_fn = $extract($engine, array('ipbx_setting_name_allowed', 'load_amportal_conf'));
$apply_fn = $extract($apply, array('set_setting', 'amportal_conf_value', 'load_amportal_conf'));
check('tlaniapbx_engine: load_amportal_conf extracted', strpos($engine_fn, 'load_amportal_conf()') !== false);
check('apply_conf.sh: load_amportal_conf extracted', strpos($apply_fn, 'load_amportal_conf()') !== false);
file_put_contents("$tmp/engine.sh", $engine_fn.'load_amportal_conf "$1" AMPMGRPASS; printf "%s" "$AMPMGRPASS"'."\n");
file_put_contents("$tmp/apply.sh", $apply_fn.'load_amportal_conf "$1"; printf "%s" "$AMPMGRPASS"'."\n");

$readers = array(
	'core/agi-bin/dialparties.agi',
	'directory/agi-bin/directory.lib.php',
	'parking/agi-bin/parkfetch.agi',
	'parking/agi-bin/parkuser.php',
	'queues/agi-bin/queue_devstate.agi',
	'trunkbalance/agi-bin/sqltrunkbal.php',
	'pbdirectory/agi-bin/pbdirectory',
	'framework/amp_conf/agi-bin/tlaniapbx-mysql-lookup.php',
);
$block_re = '/^if \(!function_exists\(\'tlaniapbx_amportal_setting\'\)\) \{\n.*?^\}\n/ms';
foreach ($readers as $i => $f) {
	preg_match($block_re, (string) @file_get_contents($repo.'/'.$f), $m);
	file_put_contents("$tmp/reader$i.php", '<?php '.(isset($m[0]) ? $m[0] : '').
		'echo base64_encode(tlaniapbx_amportal_setting("AMPMGRPASS", $argv[1]));'."\n");
}

/* Los demás lectores de amportal.conf deben decodificar las mismas secuencias de escape: el
 * install_parse_amportal_conf() de install_amp (lee AMPDBPASS y demás al instalar), el
 * parse_amportal_conf() del AGI de tts y retrieve_parse_amportal_conf.pl. */
$ia_src = (string) @file_get_contents($fw.'/install_amp');
$ia_fns = '';
foreach (array('install_amportal_unescape', 'install_parse_amportal_conf') as $fn) {
	if (preg_match('/^function '.$fn.'\(.*?^}\n/ms', $ia_src, $mm)) {
		$ia_fns .= $mm[0];
	}
}
file_put_contents("$tmp/install_amp_reader.php", '<?php function out($s) { } '.$ia_fns.
	'$c = install_parse_amportal_conf($argv[1]); echo base64_encode(isset($c["AMPMGRPASS"]) ? $c["AMPMGRPASS"] : "");'."\n");
$tts_src = (string) @file_get_contents($repo.'/tts/agi-bin/tlania-tts.agi');
$tts_fns = '';
foreach (array('tts_amportal_unescape', 'parse_amportal_conf') as $fn) {
	if (preg_match('/^function '.$fn.'\(.*?^}\n/ms', $tts_src, $mm)) {
		$tts_fns .= $mm[0];
	}
}
file_put_contents("$tmp/tts_reader.php", '<?php '.$tts_fns.
	'$c = parse_amportal_conf($argv[1]); echo base64_encode(isset($c["AMPMGRPASS"]) ? $c["AMPMGRPASS"] : "");'."\n");
$perl_lib = $fw.'/amp_conf/bin/retrieve_parse_amportal_conf.pl';
file_put_contents("$tmp/perl_reader.pl", 'require "'.$perl_lib.'"; use MIME::Base64; my $c = parse_amportal_conf($ARGV[0]);'
	.' my $v = $c->{AMPMGRPASS}; $v = "" unless defined $v; print encode_base64($v, "");'."\n");

foreach ($passwords as $n => $pw) {
	$c = make_conf(array('AMPMGRPASS' => $pw));
	$c->conf['AMPDBUSER'] = 'asteriskuser'; // un ajuste inicializado (no almacenado)
	$file = "$tmp/amportal$n.conf";
	file_put_contents($file, $c->amportal_generate(true));
	$label = show($pw);

	list($rc, $out) = run(array('bash', "$tmp/engine.sh", $file));
	check("$label: tlaniapbx_engine load_amportal_conf reads it back", $rc === 0 && $out === $pw, show($out));

	if (strpos($pw, ';') === false) { // apply_conf.sh se detiene en ';' (rechazado de todos modos para AMI)
		list($rc, $out) = run(array('bash', "$tmp/apply.sh", $file));
		check("$label: apply_conf.sh loader reads it back", $rc === 0 && $out === $pw, show($out));
	}

	$got = array();
	foreach ($readers as $i => $f) {
		list($rc, $out) = run(array(PHP_BINARY, "$tmp/reader$i.php", $file));
		if (base64_decode($out) !== $pw) {
			$got[$f] = base64_decode($out);
		}
	}
	check("$label: every tlaniapbx_amportal_setting() copy reads it back", empty($got), show($got));
	if (strpos($pw, ';') === false && strpos($pw, '#') === false) { // estos lectores se detienen en ';' (y los de tts/perl en '#')
		list($rc, $out) = run(array(PHP_BINARY, "$tmp/install_amp_reader.php", $file));
		check("$label: install_amp install_parse_amportal_conf reads it back", base64_decode($out) === $pw, show(base64_decode($out)));
		list($rc, $out) = run(array(PHP_BINARY, "$tmp/tts_reader.php", $file));
		check("$label: tts AGI parse_amportal_conf reads it back", base64_decode($out) === $pw, show(base64_decode($out)));
		list($rc, $out) = run(array('perl', "$tmp/perl_reader.pl", $file));
		check("$label: retrieve_parse_amportal_conf.pl reads it back", base64_decode($out) === $pw, show(base64_decode($out)));
	}
}

$plain = make_conf(array('AMPMGRPASS' => 'amp111'));
check('amportal_generate: a value without special characters is written unchanged',
	strpos($plain->amportal_generate(false), "\nAMPMGRPASS=amp111\n") !== false || strpos($plain->amportal_generate(false), "AMPMGRPASS=amp111\n") === 0,
	show($plain->amportal_generate(false)));

/* ---- 3. phpagi.conf ------------------------------------------------------- */

if (!defined('TLANIAPBX_IS_AUTH')) {
	define('TLANIAPBX_IS_AUTH', true);
}
class FakePhpagiDb {
	public $row;
	public function getRow($sql, $mode = null) { return $this->row; }
}
if (!defined('DB_FETCHMODE_ASSOC')) {
	define('DB_FETCHMODE_ASSOC', 2);
}
require $repo.'/phpagiconf/functions.inc.php';
require $fw.'/amp_conf/agi-bin/phpagi-asmanager.php';
$db = new FakePhpagiDb();
foreach ($passwords as $n => $pw) {
	$dir = "$tmp/phpagi$n";
	mkdir($dir);
	$db->row = array('debug' => 0, 'error_handler' => 1, 'err_email' => 'a@b.c', 'hostname' => 'pbx',
		'tempdir' => '/tmp', 'asman_server' => 'localhost', 'asman_port' => '5038', 'asman_user' => "us$pw",
		'asman_secret' => $pw, 'setuid' => 0, 'basedir' => '/var/lib/asterisk/agi-bin',
		'festival_text2wave' => '/usr/bin/text2wave', 'cepstral_swift' => '/opt/swift/bin/swift', 'cepstral_voice' => 'David');
	try {
		@phpagiconf_gen_conf($dir);
	} catch (Throwable $e) {
		// el escritor antiguo ignoraba $dir y no podía abrir /etc/asterisk aquí
	}
	$ok = is_file("$dir/phpagi.conf");
	$am = $ok ? new AGI_AsteriskManager("$dir/phpagi.conf") : null;
	$secret = $am ? $am->config['asmanager']['secret'] : null;
	$user = $am ? $am->config['asmanager']['username'] : null;
	check(show($pw).': phpagi.conf secret and username read back by AGI_AsteriskManager',
		$secret === $pw && $user === "us$pw" && $am->config['asmanager']['port'] == 5038 && empty($am->config['phpagi']['debug'])
		&& !empty($am->config['phpagi']['error_handler']),
		show(array($ok, $secret, $user)));
}

/* ---- 4. marcadores de posición de mysql lookup ---------------------------------------- */

require_once $fw.'/amp_conf/agi-bin/tlaniapbx-mysql-lookup.php';
$hostile = "1 OR 1=1 -- '\"`\n";
$resolve = function ($t) use ($hostile) { return $hostile; };
$escape = function ($s) { return addcslashes($s, "\\'\"\n\r\0\x1a"); };
$esc = $escape($hostile);
$cases = array(
	array('unquoted [NUMBER] becomes a quoted literal', "SELECT n FROM p WHERE phone=[NUMBER]", "SELECT n FROM p WHERE phone='$esc'"),
	array('quoted [NUMBER] stays escaped inside its quotes', "SELECT n FROM p WHERE phone='[NUMBER]'", "SELECT n FROM p WHERE phone='$esc'"),
	array('double-quoted [NUMBER] stays escaped inside its quotes', 'SELECT n FROM p WHERE phone="[NUMBER]"', "SELECT n FROM p WHERE phone=\"$esc\""),
	array('placeholder after an escaped quote is still inside the string', "SELECT 'it\\'s [NUMBER]'", "SELECT 'it\\'s $esc'"),
	array('placeholder after a doubled quote is still inside the string', "SELECT 'it''s [NUMBER]'", "SELECT 'it''s $esc'"),
	array('placeholder after a closed string is quoted', "SELECT 'a' , [NUMBER]", "SELECT 'a' , '$esc'"),
	array('a quote character inside another string does not open one', "SELECT \"it's\", [NUMBER]", "SELECT \"it's\", '$esc'"),
	array('placeholder in a backtick identifier has backticks doubled', "SELECT `c[NUMBER]` FROM t", "SELECT `c".str_replace('`', '``', $hostile)."` FROM t"),
	array('placeholder in a # comment is dropped', "SELECT 1 # [NUMBER]\n, [NUMBER]", "SELECT 1 # \n, '$esc'"),
	array('placeholder in a -- comment is dropped', "SELECT 1 -- [NUMBER]\n", "SELECT 1 -- \n"),
	array('placeholder in a block comment is dropped', "SELECT /* [NUMBER] */ [NUMBER]", "SELECT /*  */ '$esc'"),
	array('a--b is not a comment', "SELECT 5--[NUMBER]", "SELECT 5--'$esc'"),
);
foreach ($cases as $case) {
	$q = tlaniapbx_mysql_lookup_build_query(tlaniapbx_mysql_lookup_template('cidlookup', $case[1]), $resolve, $escape);
	check('mysql lookup: '.$case[0], $q === $case[2], show($q));
}

/* ---- limpieza ---------------------------------------------------------------- */

exec('rm -rf '.escapeshellarg($tmp));
check('no PHP warnings or notices', empty($messages), implode("\n  ", $messages));
echo $failures ? "FAILED: $failures\n" : "OK\n";
exit($failures ? 1 : 0);
