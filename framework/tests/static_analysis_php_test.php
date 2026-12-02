<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Prueba de regresión de los defectos que PHPStan (niveles 0-2) y el escaneo de secretos
 * hallaron en el código PHP de tlaniaPBX entregado. Cada comprobación ejecuta la función corregida
 * (extraída de su archivo con el tokenizer, contra stubs) o, donde el
 * código necesita una PBX activa, comprueba la construcción exacta que fallaba:
 *  - fatales de PHP 8: claves de arreglo / constantes de palabra sin comillas (hotelwakeup,
 *    trunkbalance, daynight, voicemail), show_syslog() y out() /
 *    die_tlaniapbx() llamadas sin su argumento obligatorio, write_file()
 *    llamada como función global, manejador de errores con un 5.º
 *    parámetro obligatorio (PHP 8 pasa 4), count() del null que build_list()
 *    devolvía por una variable mal escrita;
 *  - nombres de variable erróneos: $user / $queue_toggle_pause en remove_queue_hint,
 *    $this->thenumber y $source_param en las fuentes de superfecta, $id en
 *    las cachés de digium_phones, $displayname en recordings_get_or_create_id,
 *    $total_update en framework_change_destination, $device en
 *    weakpasswords, $results2 en las rutas de error sip/iax de core, globales
 *    ($amp_conf, $asterisk_conf, $db) ausentes en funciones que las usan;
 *  - la instalación interactiva de install_amp tomaba por defecto la contraseña AMI como el
 *    conocido amp111 y dejaba las contraseñas tecleadas fuera de las globales que usan
 *    el grant de la base de datos y la configuración de AMI.
 *
 * Uso: php framework/tests/static_analysis_php_test.php [repo-root]
 * Imprime una línea PASS/FAIL por cada aserción; termina con código 1 si alguna aserción falla.
 */

error_reporting(E_ALL);
$php_messages = array();
set_error_handler(function ($errno, $errstr, $errfile, $errline) {
	$GLOBALS['php_messages'][] = "$errstr at line $errline";
	return true;
});

$root = isset($argv[1]) ? rtrim($argv[1], '/') : dirname(__DIR__, 2);

$failures = 0;
function check($name, $ok, $detail = '') {
	global $failures;
	echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
	if (!$ok) {
		$failures++;
	}
}

function src($rel) {
	global $root;
	$s = file_get_contents($root.'/'.$rel);
	if ($s === false) {
		fwrite(STDERR, "cannot read $rel\n");
		exit(2);
	}
	return $s;
}

/* Código fuente de la función $name en $rel (primera definición), mediante el tokenizer. */
function func_src($rel, $name) {
	$code = src($rel);
	$tokens = token_get_all($code);
	$n = count($tokens);
	for ($i = 0; $i < $n; $i++) {
		if (!is_array($tokens[$i]) || $tokens[$i][0] !== T_FUNCTION) {
			continue;
		}
		$j = $i + 1;
		while ($j < $n && is_array($tokens[$j]) && $tokens[$j][0] === T_WHITESPACE) {
			$j++;
		}
		if ($j < $n && $tokens[$j] === '&') {
			$j++;
			while ($j < $n && is_array($tokens[$j]) && $tokens[$j][0] === T_WHITESPACE) {
				$j++;
			}
		}
		if (!is_array($tokens[$j]) || strcasecmp($tokens[$j][1], $name) !== 0) {
			continue;
		}
		$out = '';
		$depth = 0;
		$started = false;
		for ($k = $i; $k < $n; $k++) {
			$t = $tokens[$k];
			$text = is_array($t) ? $t[1] : $t;
			$out .= $text;
			if ($t === '{' || (is_array($t) && in_array($t[0], array(T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES), true))) {
				$depth++;
				$started = true;
			} elseif ($t === '}') {
				$depth--;
				if ($started && $depth === 0) {
					return $out;
				}
			}
		}
	}
	fwrite(STDERR, "function $name not found in $rel\n");
	exit(2);
}

/* Llamadas a $fn sin argumentos, como cadenas "line N". */
function zero_arg_calls($rel, $fn) {
	$tokens = array_values(array_filter(token_get_all(src($rel)), function ($t) {
		return !is_array($t) || !in_array($t[0], array(T_WHITESPACE, T_COMMENT, T_DOC_COMMENT), true);
	}));
	$hits = array();
	foreach ($tokens as $i => $t) {
		if (is_array($t) && $t[0] === T_STRING && strcasecmp($t[1], $fn) === 0
			&& isset($tokens[$i + 2]) && $tokens[$i + 1] === '(' && $tokens[$i + 2] === ')'
			&& !(isset($tokens[$i - 1]) && is_array($tokens[$i - 1]) && in_array($tokens[$i - 1][0], array(T_FUNCTION, T_OBJECT_OPERATOR, T_DOUBLE_COLON), true))) {
			$hits[] = 'line '.$t[2];
		}
	}
	return $hits;
}

/* Palabras sin comillas en el código que PHP 8 resuelve como constantes (indefinidas). */
function bare_constants($rel, array $names) {
	$tokens = array_values(array_filter(token_get_all(src($rel)), function ($t) {
		return !is_array($t) || !in_array($t[0], array(T_WHITESPACE, T_COMMENT, T_DOC_COMMENT), true);
	}));
	$hits = array();
	$in_string = false; // "$a[key]" dentro de una cadena es una clave de cadena válida
	foreach ($tokens as $i => $t) {
		if ($t === '"' || $t === '`' || (is_array($t) && in_array($t[0], array(T_START_HEREDOC, T_END_HEREDOC), true))) {
			$in_string = !$in_string;
			continue;
		}
		if ($in_string || !is_array($t) || $t[0] !== T_STRING || !in_array($t[1], $names, true)) {
			continue;
		}
		$prev = isset($tokens[$i - 1]) ? $tokens[$i - 1] : null;
		$next = isset($tokens[$i + 1]) ? $tokens[$i + 1] : null;
		if ($next === '(' || (is_array($prev) && in_array($prev[0], array(T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_CONST, T_NEW), true))) {
			continue;
		}
		$hits[] = $t[1].' line '.$t[2];
	}
	return $hits;
}

function run($name, $fn) {
	try {
		$fn();
	} catch (Throwable $e) {
		check($name, false, get_class($e).': '.$e->getMessage());
	}
}

/* ---- fatales de PHP 8: constantes de palabra sin comillas ---------------------------------- */
foreach (array(
	'hotelwakeup/agi-bin/wakeconfirm.php' => array('result', 'agi_channel'),
	'hotelwakeup/agi-bin/wake.inc.php' => array('ASTLOGDIR', 'ASTSPOOLDIR', 'cid', 'cnam', 'operator_extensions'),
	'hotelwakeup/agi-bin/wakeupphp' => array('H', 'i', 'result'),
	'hotelwakeup/functions.inc.php' => array('hotelwakeup_xml2array', 'module', 'version'),
	'hotelwakeup/page.hotelwakeup.php' => array('time', 'date', 'ext', 'maxretries', 'retrytime', 'waittime', 'callerid', 'application', 'data'),
	'trunkbalance/agi-bin/trunkbalance.php' => array('mon', 'mday', 'wday', 'hours', 'minutes'),
	'daynight/functions.inc.php' => array('DEVICE_STATE'),
	'voicemail/page.voicemail.php' => array('ipbx', 'msg', 'framework', 'invalid_response'),
) as $rel => $names) {
	$hits = bare_constants($rel, $names);
	check("$rel: no bare-word constants (PHP 8 Error)", empty($hits), implode(', ', $hits));
}

/* ---- fatales de PHP 8: faltan argumentos obligatorios --------------------------- */
foreach (array(
	array('dashboard/page.index.php', 'show_syslog'),
	array('pinsets/install.php', 'out'),
	array('voicemail/functions.inc.php', 'die_tlaniapbx'),
) as $c) {
	$hits = zero_arg_calls($c[0], $c[1]);
	check("{$c[0]}: {$c[1]}() always gets its required argument", empty($hits), implode(', ', $hits));
}

/* directory.agi: PHP 8 llama a los manejadores de errores con 4 argumentos */
run('directory.agi: error_handler accepts the 4 arguments PHP 8 passes', function () {
	$f = str_replace('function error_handler(', 'function sa_directory_error_handler(', func_src('directory/agi-bin/directory.agi', 'error_handler'));
	eval($f);
	$r = new ReflectionFunction('sa_directory_error_handler');
	check('directory.agi: error_handler accepts the 4 arguments PHP 8 passes', $r->getNumberOfRequiredParameters() <= 4,
		'required parameters: '.$r->getNumberOfRequiredParameters());
	check('directory.agi: error_handler uses no undefined $disc', strpos($f, '$disc') === false);
});

/* digium_phones_firmware_conf::synchronize() llamaba a un write_file() global indefinido */
run('digium_phones_firmware_conf: synchronize() writes a file read() parses back', function () {
	global $root;
	require_once $root.'/digium_phones/classes/digium_phones_firmware_conf.php';
	$tmp = tempnam(sys_get_temp_dir(), 'sa_fw');
	unlink($tmp);
	$conf = new digium_phones_firmware_conf($tmp);
	$conf->add_firmware('[d40]', '1_4_2', 'd40_1_4_2.eff');
	$conf->add_firmware('[d70]', '1_4_2', 'd70_1_4_2.eff');
	$ok = $conf->synchronize();
	$back = new digium_phones_firmware_conf($tmp);
	$contexts = $back->get_contexts();
	@unlink($tmp);
	check('digium_phones_firmware_conf: synchronize() writes a file read() parses back',
		$ok === true && isset($contexts['[d40]'], $contexts['[d70]']) && $contexts['[d70]']['file'] === 'd70_1_4_2.eff',
		var_export($contexts, true));
});

/* ---- nombres de variable erróneos ------------------------------------------------ */
run('user_login_out.agi: remove_queue_hint removes the queue pause hints of the logged-out user', function () {
	$GLOBALS['sa_cmds'] = array();
	$GLOBALS['sa_qa_user'] = null;
	eval('function get_device_tech($d) { return "sip"; }
		function cli_debug($s, $l = 3) {}
		function get_user_queue_assignments($user, $dynonly = true) { $GLOBALS["sa_qa_user"] = $user; return array("400"); }');
	$GLOBALS['astman'] = new class {
		function send_request($a, $p) { $GLOBALS['sa_cmds'][] = $p['Command']; }
	};
	$GLOBALS['ast_version14'] = true;
	$GLOBALS['queue_toggle'] = '';
	$GLOBALS['queue_pause_toggle'] = '*46';
	$GLOBALS['que_devstate'] = false;
	eval(func_src('core/agi-bin/user_login_out.agi', 'remove_queue_hint'));
	remove_queue_hint('100', 'u1');
	check('user_login_out.agi: remove_queue_hint looks up the logged-out user\'s queues', $GLOBALS['sa_qa_user'] === 'u1',
		var_export($GLOBALS['sa_qa_user'], true));
	$want = array('dialplan remove extension *46*100*400@ext-queues hint', 'dialplan remove extension *46*100@ext-queues hint');
	check('user_login_out.agi: remove_queue_hint removes the per-queue and the pause-all hint', $GLOBALS['sa_cmds'] === $want,
		var_export($GLOBALS['sa_cmds'], true));
	$rm = func_src('core/agi-bin/user_login_out.agi', 'remove_user');
	check('user_login_out.agi: remove_user passes the device\'s user to set_queue_states', strpos($rm, 'set_queue_states($current_user,') !== false);
});

$sources = glob($root.'/superfecta/sources/source-*.module');
$bad = array();
foreach ($sources as $f) {
	$s = '';
	foreach (token_get_all(file_get_contents($f)) as $t) { // solo código, sin comentarios
		$s .= (is_array($t) && in_array($t[0], array(T_COMMENT, T_DOC_COMMENT), true)) ? '' : (is_array($t) ? $t[1] : $t);
	}
	if (strpos($s, '$this->thenumber') !== false) {
		$bad[] = basename($f).': $this->thenumber';
	}
	if (preg_match('/[^>$]\$source_param\[/', $s)) {
		$bad[] = basename($f).': $source_param[';
	}
}
check('superfecta sources: use the $thenumber parameter and $this->source_param', !empty($sources) && empty($bad), implode(', ', $bad));
check('superfecta Reversephones_AU: no stray "$" before the number in the URL', strpos(src('superfecta/sources/source-Reversephones_AU.module'), 'phone_number=$$') === false);

$dp = src('digium_phones/classes/digium_phones.php');
check('digium_phones: caches are keyed by the real id, not an undefined $id',
	!preg_match('/\$this->(devices|phonebooks|statuses|customapps)\[\$id\]\s*=/', $dp));

run('recordings_get_or_create_id: multi-part file names are shortened', function () {
	$GLOBALS['sa_rec_ids'] = array(null, 7);
	$GLOBALS['sa_rec_added'] = null;
	eval('function recordings_get_id($fn) { return array_shift($GLOBALS["sa_rec_ids"]); }
		function recordings_add($name, $fn, $d = "") { $GLOBALS["sa_rec_added"] = $name; }
		if (!function_exists("__")) { function __($s) { return $s; } }
		class notifications { static function create($db) { return new notifications(); } function add_error() {} }');
	eval(func_src('recordings/functions.inc.php', 'recordings_get_or_create_id'));
	$id = recordings_get_or_create_id('custom/a&custom/b', 'ivr');
	check('recordings_get_or_create_id: multi-part file names are shortened', $id === 7 && $GLOBALS['sa_rec_added'] === 'auto-created: custom/a&...',
		var_export($GLOBALS['sa_rec_added'], true));
	check('recordings_update: reads astvarlibdir from global $asterisk_conf',
		preg_match('/global\s+\$asterisk_conf;/', func_src('recordings/functions.inc.php', 'recordings_update')) === 1);
});

run('music build_list: an empty directory lists as an empty array', function () {
	$dir = sys_get_temp_dir().'/sa_moh_'.getmypid();
	@mkdir($dir);
	touch($dir.'/only.gsm');
	$GLOBALS['path_to_dir'] = $dir;
	eval(func_src('music/page.music.php', 'build_list'));
	$list = build_list();
	unlink($dir.'/only.gsm');
	rmdir($dir);
	check('music build_list: a directory without mp3/wav lists as an empty array (count() works)', $list === array(), var_export($list, true));
});

run('framework_change_destination: returns the number of updated rows', function () {
	$GLOBALS['db'] = new class { function escapeSimple($s) { return $s; } };
	$GLOBALS['active_modules'] = array('framework' => 1, 'samod' => 1);
	eval('function samod_change_destination($o, $n) { return 2; }');
	eval(func_src('framework/amp_conf/htdocs/admin/libraries/usage_registry.functions.php', 'framework_change_destination'));
	$n = framework_change_destination('app-a,s,1', 'app-b,s,1');
	check('framework_change_destination: returns the number of updated rows', $n === 2, var_export($n, true));
});

run('weakpasswords_get_users: flags sequential and device-name secrets', function () {
	eval('function sql($q, $m, $f = null) {
			if (strpos($q, "FROM sip") === false) { return array(); }
			return array(
				array("tech" => "SIP", "id" => "200100", "device" => "200100", "secret" => "200100"),
				array("tech" => "SIP", "id" => "201", "device" => "201", "secret" => "012345"),
				array("tech" => "SIP", "id" => "202", "device" => "202", "secret" => "Xk29#pQ7z"),
			);
		}');
	if (!defined('DB_FETCHMODE_ASSOC')) {
		define('DB_FETCHMODE_ASSOC', 2);
	}
	eval(func_src('weakpasswords/functions.inc.php', 'weakpasswords_get_users'));
	$weak = array();
	foreach (weakpasswords_get_users() as $w) {
		$weak[$w['name']] = $w['message'];
	}
	check('weakpasswords: a secret equal to the device is flagged', isset($weak['200100']) && $weak['200100'] === 'Secret same as device', var_export($weak, true));
	check('weakpasswords: "012345" is flagged as sequential digits', isset($weak['201']) && $weak['201'] === 'Secret has sequential digits', var_export($weak, true));
	check('weakpasswords: a strong secret is not flagged', !isset($weak['202']), var_export($weak, true));
});

$core = src('core/functions.inc.php');
check('core: sip/iax error paths report $results2_pre (not an undefined $results2)',
	!preg_match('/IsError\(\$results2_pre\)\) \{\s*die\(\$results2->/', $core));

foreach (array(
	array('dictate/functions.inc.php', 'dictate_get'), array('dictate/functions.inc.php', 'dictate_update'),
	array('dictate/functions.inc.php', 'dictate_del'), array('queues/functions.inc/hook_core.php', 'queues_get_qnostate'),
	array('queues/functions.inc/hook_core.php', 'queues_set_qnostate'), array('ringgroups/functions.inc.php', 'ringgroups_add'),
	array('ringgroups/functions.inc.php', 'ringgroups_del'), array('ringgroups/functions.inc.php', 'ringgroups_get'),
) as $c) {
	check("{$c[1]}: the AMI error message reads global \$amp_conf",
		preg_match('/global\s+\$amp_conf;/', func_src($c[0], $c[1])) === 1);
}
check('managersettings_edit: codec lists are initialized', preg_match('/\$video_codecs\s*=\s*array\(\);/', func_src('managersettings/functions.inc.php', 'managersettings_edit')) === 1);
check('pjsipsettings_edit: video codec list is initialized', preg_match('/\$video_codecs\s*=\s*array\(\);/', func_src('sipsettings/functions.inc.php', 'pjsipsettings_edit')) === 1);
check('Findmefollow::del(): uses $this->db', strpos(func_src('findmefollow/Findmefollow.class.php', 'del'), '$db = $this->db;') !== false);
check('backup: the copy error message keeps the cp output', strpos(src('backup/functions.inc/class.backup.php'), 'unset($cmd, $error);') === false);

/* ---- install_amp: contraseña AMI por defecto interactiva ----------------------- */
run('install_amp collect_settings', function () {
	global $root;
	$tmp = sys_get_temp_dir().'/sa_ia_'.getmypid();
	@mkdir($tmp);
	$child = '<?php
define("AMP_CONF", "/etc/amportal.conf");
function out($m) {} function outn($m) {} function fatal($m) { echo "FATAL $m"; exit(3); }
function amp_mkdir_root($d, $m, $x = true) { return true; }
function write_amportal_conf($f, $c) { $GLOBALS["written"] = $c; }
$webroot = $ampbin_dir = $ampsbin_dir = '.var_export($tmp, true).';
$asterisk_user = "asteriskuser"; $scripted = false;
$manager_pass = "MGRRANDOM"; $database_pass = "DBRANDOM";
'.func_src('framework/install_amp', 'collect_settings').'
collect_settings("x");
echo json_encode(array("conf" => $GLOBALS["written"], "mgr" => $manager_pass, "db" => $database_pass));
';
	file_put_contents("$tmp/child.php", $child);
	$run = function ($stdin) use ($tmp) {
		$p = proc_open(array(PHP_BINARY, "$tmp/child.php"), array(array('pipe', 'r'), array('pipe', 'w'), array('pipe', 'w')), $pipes);
		fwrite($pipes[0], $stdin);
		fclose($pipes[0]);
		$out = stream_get_contents($pipes[1]);
		stream_get_contents($pipes[2]);
		proc_close($p);
		return json_decode($out, true);
	};
	// solicitudes: usuario de BD, contraseña de BD, host de BD, usuario AMI, contraseña AMI, webroot, extensiones, AMPBIN, AMPSBIN
	$r = $run(str_repeat("\n", 9));
	check('install_amp: interactive AMI password defaults to the generated one, not amp111',
		is_array($r) && $r['conf']['AMPMGRPASS'] === 'MGRRANDOM', var_export($r, true));
	$r = $run("\nTypedDb1\n\n\nTypedMgr1\n\n\n\n\n");
	check('install_amp: typed passwords reach the globals the grant and AMI setup use',
		is_array($r) && $r['mgr'] === 'TypedMgr1' && $r['db'] === 'TypedDb1' && $r['conf']['AMPMGRPASS'] === 'TypedMgr1',
		var_export($r, true));
	unlink("$tmp/child.php");
	rmdir($tmp);
});
check('amportal.conf template: no hard-coded FOP password', !preg_match('/^FOPPASSWORD=\S/m', src('framework/amportal.conf')));

$unexpected = array_filter($php_messages, function ($m) {
	return strpos($m, 'Undefined variable') !== false || strpos($m, 'Undefined property') !== false;
});
check('no undefined variable/property warnings while running the fixed code', empty($unexpected), implode('; ', $unexpected));

exit($failures ? 1 : 0);
