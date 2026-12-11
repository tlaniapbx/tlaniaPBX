<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Prueba de regresión de XSS reflejado en Grabaciones (falla PBZ-027).
 *
 * $_SERVER['PHP_SELF'] incluye la ruta adicional (PATH_INFO) que escribe el navegador:
 * /admin/config.php/"><script>...</script>?display=recordings llega a PHP_SELF tal cual.
 * Las páginas de recordings lo imprimían sin escapar en el action de los formularios
 * de subida, de texto a voz y de edición, en el enlace de reproducción (dentro de una
 * cadena de JavaScript en onClick) y en el <embed> de la ventana emergente.
 *
 * Cada vista se renderiza de verdad con funciones del framework simuladas y un
 * PHP_SELF hostil; la salida nunca debe contener la carga sin escapar, y la cadena
 * de JavaScript del botón de reproducir no debe poder cerrarse con una comilla.
 *
 * Uso: php -d error_reporting=-1 framework/tests/recordings_php_self_xss_safety_test.php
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

$moddir = realpath(__DIR__.'/../../recordings');
$payload = '"><script>alert(1)</script>';
$jsbreak = "'-alert(2)-'";
$self = '/admin/config.php/'.$payload.$jsbreak;

/* Extrae una función de nivel superior de page.recordings.php con el analizador de PHP
 * (las funciones mezclan HTML y JavaScript con llaves que no cuentan). */
function extract_function($src, $name) {
	$tokens = token_get_all($src);
	$out = null;
	$depth = 0;
	$started = false;
	$count = count($tokens);
	for ($i = 0; $i < $count; $i++) {
		$t = $tokens[$i];
		$text = is_array($t) ? $t[1] : $t;
		if ($out === null) {
			if (is_array($t) && $t[0] === T_FUNCTION) {
				$j = $i + 1;
				while (is_array($tokens[$j]) && $tokens[$j][0] === T_WHITESPACE) {
					$j++;
				}
				if (is_array($tokens[$j]) && $tokens[$j][0] === T_STRING && $tokens[$j][1] === $name) {
					$out = '';
				}
			}
			if ($out === null) {
				continue;
			}
		}
		$out .= $text;
		if ($text === '{' || (is_array($t) && in_array($t[0], array(T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES), true))) {
			$depth++;
			$started = true;
		} elseif ($text === '}') {
			$depth--;
			if ($started && $depth === 0) {
				return $out;
			}
		}
	}
	return null;
}

/* Valores de los atributos on*="..." ya decodificados como lo hace el navegador. */
function onclick_values($html) {
	preg_match_all('/onClick="([^"]*)"/i', $html, $m);
	return array_map(function ($v) { return html_entity_decode($v, ENT_QUOTES | ENT_HTML5, 'UTF-8'); }, $m[1]);
}

$mode = isset($argv[1]) ? $argv[1] : null;

if ($mode === null) {
	foreach (array('addpage', 'editpage', 'sndfile', 'popup') as $view) {
		$out = shell_exec(escapeshellarg(PHP_BINARY).' -d error_reporting=-1 -d display_errors=stderr '
			.escapeshellarg(__FILE__).' '.$view.' 2>/dev/null');
		$out = (string)$out;
		check("$view: view renders", strpos($out, 'RENDERED') !== false, substr($out, 0, 400));
		check("$view: no raw <script> from PHP_SELF in the output", strpos($out, '<script>alert(1)</script>') === false,
			implode("\n  ", array_slice(preg_grep('/<script>alert\(1\)<\/script>/', explode("\n", $out)), 0, 4)));
		check("$view: PHP_SELF cannot close an HTML attribute", strpos($out, '/admin/config.php/"') === false
			&& strpos($out, "/admin/config.php/'") === false);
		foreach (onclick_values($out) as $js) {
			check("$view: onClick JavaScript string is not broken by a quote", strpos($js, $jsbreak) === false, $js);
		}
	}
	/* Comportamiento previo: con el PHP_SELF normal los formularios y el botón de
	 * reproducir siguen apuntando a /admin/config.php. */
	$run = function ($view) {
		return (string)shell_exec(escapeshellarg(PHP_BINARY).' -d error_reporting=-1 -d display_errors=stderr '
			.escapeshellarg(__FILE__).' '.$view.' plain 2>/dev/null');
	};
	$out = $run('addpage');
	check('plain addpage: upload form posts to /admin/config.php', strpos($out, 'name="upload" action="/admin/config.php"') !== false);
	check('plain addpage: TTS form posts to /admin/config.php?display=recordings',
		strpos($out, 'name="generate" action="/admin/config.php?display=recordings"') !== false);
	$out = $run('editpage');
	check('plain editpage: edit form posts to /admin/config.php', strpos($out, 'name="formprompt" action="/admin/config.php"') !== false);
	$js = implode("\n", onclick_values($run('sndfile')));
	/* Literal de JavaScript del primer argumento: entre comillas dobles se lee como JSON
	 * (el mismo valor que evalúa el navegador); entre comillas simples, tal cual. */
	$url = null;
	if (preg_match('/popUp\(("[^"]*"),document\.formprompt\.sysrec1\)/', $js, $m)) {
		$url = json_decode($m[1]);
	} elseif (preg_match("/popUp\\('([^']*)',document\\.formprompt\\.sysrec1\\)/", $js, $m)) {
		$url = $m[1];
	}
	check('plain sndfile: play button opens the recordings popup', is_string($url)
		&& preg_match('#^/admin/config\.php\?display=recordings&action=popup&recordingpath=[^&]+&recording=$#', $url) === 1, $js);
	$out = $run('popup');
	check('plain popup: player loads from /admin/config.php', strpos($out, "<embed src='/admin/config.php?display=recordings&action=audio&recording=") !== false);

	/* El nombre que llega en «recording» se imprime en la ventana emergente: con archivo
	 * («playing: ...») y sin él («No compatible ... found»). */
	$popup = function ($name, $missing) {
		return (string)shell_exec(escapeshellarg(PHP_BINARY).' -d error_reporting=-1 -d display_errors=stderr '
			.escapeshellarg(__FILE__).' popup plain '.escapeshellarg($name).($missing ? ' missing' : '').' 2>/dev/null');
	};
	$evil = '<img src=x onerror=alert(3)>\'"';
	$evil_esc = '&lt;img src=x onerror=alert(3)&gt;&#039;&quot;';
	foreach (array(false => 'playing', true => 'not found') as $missing => $label) {
		$out = $popup($evil, (bool)$missing);
		check("popup $label: view renders", strpos($out, 'RENDERED') !== false, substr($out, 0, 400));
		check("popup $label: hostile recording name is not printed raw", strpos($out, '<img src=x onerror=alert(3)>') === false,
			implode("\n  ", array_slice(preg_grep('/onerror=alert\(3\)/', explode("\n", $out)), 0, 3)));
		check("popup $label: hostile recording name is printed escaped", strpos($out, $evil_esc) !== false);
	}
	$out = $popup('demo', false);
	check('plain popup: a normal recording name is shown as before',
		strpos($out, "<h1 class='popup_download'>playing: demo</h1>") !== false);
	$out = $popup('demo', true);
	check('plain popup: a missing normal recording is reported as before',
		strpos($out, "<h1 class='popup_download'>No compatible wav, mp3 or gsm format found to play:<br /><br />demo</h1>") !== false);

	/* Sondas de la verificación independiente de PBZ-027. */
	foreach (array('addpage', 'editpage', 'sndfile', 'popup') as $view) {
		$out = (string)shell_exec(escapeshellarg(PHP_BINARY).' -d error_reporting=-1 -d display_errors=stderr '
			.escapeshellarg(__FILE__).' '.$view.' svg 2>/dev/null');
		check("probe $view: PHP_SELF /admin/config.php/\"><svg onload=alert(1)> renders", strpos($out, 'RENDERED') !== false);
		check("probe $view: no unescaped <svg from PHP_SELF", strpos($out, '<svg') === false,
			implode("\n  ", array_slice(preg_grep('/<svg/', explode("\n", $out)), 0, 3)));
	}
	$probe = '/"><svg onload=alert(1)>';
	$out = $popup($probe, true);
	check('probe popup: hostile recording without a file renders', strpos($out, 'RENDERED') !== false);
	check('probe popup: hostile recording without a file prints no <svg', strpos($out, '<svg') === false,
		implode("\n  ", array_slice(preg_grep('/<svg/', explode("\n", $out)), 0, 3)));
	$out = $popup($probe, false);
	$playing = preg_grep('/playing: /', explode("\n", $out));
	check('probe popup: hostile recording with an existing file reaches the playing line', count($playing) === 1, substr($out, 0, 400));
	check('probe popup: the playing line contains no <svg', strpos(implode("\n", $playing), '<svg') === false, implode("\n  ", $playing));

	echo $failures ? "FAILED: $failures\n" : "ALL PASS\n";
	exit($failures ? 1 : 0);
}

/* Hijo: simula el framework y renderiza una vista. */
define('TLANIAPBX_IS_AUTH', true);
$selfs = array('plain' => '/admin/config.php', 'svg' => '/admin/config.php/"><svg onload=alert(1)>');
$_SERVER['PHP_SELF'] = (isset($argv[2]) && isset($selfs[$argv[2]])) ? $selfs[$argv[2]] : $self;
$_SERVER['QUERY_STRING'] = 'display=recordings';
$_REQUEST = $_GET = $_POST = array();
$amp_conf = array('AMPPLAYKEY' => 'test-key', 'AMPASTERISKGROUP' => 'asterisk');
$asterisk_conf = array('astdatadir' => sys_get_temp_dir().'/no-such-asterisk-dir');
$isSecure = false;
$fc_save = $fc_check = '';
$recordings_save_path = sys_get_temp_dir().'/';
$default_pos = 0;
$fcode = 0;
$fcode_pass = '';
$fcbase = '*29';
$tabindex = 0;

function __($s) { return $s; }
function _dgettext($d, $s) { return $s; }
function ttsengines_list() { return array(array('name' => 'flite', 'path' => '/usr/bin/flite')); }
function js_display_confirmation_toasts() { return ''; }
function form_action_bar() { return ''; }
function recordings_get($id) { return array('id' => $id, 'displayname' => 'demo', 'filename' => 'custom/demo', 'description' => '', 'fcode' => 0, 'fcode_pass' => ''); }
function recordings_list_usage($id) { return array(); }
function recordings_readdir($dir, $len) { return array('beep', 'custom/demo'); }
function recordings_upload_name($a, $b, $c) { return $a; }
function recordings_upload_error($e) { return ''; }
class featurecode {
	function __construct($m, $f) { }
	function getCode() { return '*29'; }
	function isEnabled() { return true; }
	function getDefault() { return '*29'; }
}

set_include_path($moddir.PATH_SEPARATOR.get_include_path());
chdir($moddir);

if ($mode === 'popup') {
	/* argv[3]: nombre recibido en «recording»; argv[4] = missing: sin archivo de audio
	 * (la ventana muestra «No compatible ... found» y termina con exit). */
	require_once $moddir.'/crypt.php';
	$name = isset($argv[3]) ? $argv[3] : 'demo';
	$dir = sys_get_temp_dir().'/rec_xss_'.getmypid();
	@mkdir($dir, 0700);
	if (!isset($argv[4]) || $argv[4] !== 'missing') {
		touch("$dir/$name.wav");
	}
	register_shutdown_function(function () use ($dir, $name) {
		@unlink("$dir/$name.wav");
		@rmdir($dir);
		echo "\nRENDERED\n";
	});
	$crypt = new Crypt();
	$_REQUEST['recordingpath'] = $crypt->encrypt("$dir/", 'test-key');
	$_REQUEST['recording'] = $name;
	include $moddir.'/popup.php';
	exit(0);
}

$src = file_get_contents($moddir.'/page.recordings.php');
foreach (array('recording_addpage', 'recording_editpage', 'recordings_display_sndfile',
		'recordings_popup_jscript', 'recordings_form_jscript') as $fn) {
	$code = extract_function($src, $fn);
	if ($code === null) {
		echo "missing function $fn\n";
		exit(1);
	}
	eval($code);
}

if ($mode === 'addpage') {
	recording_addpage('', 1);
} elseif ($mode === 'editpage') {
	recording_editpage('7', '');
} elseif ($mode === 'sndfile') {
	echo recordings_display_sndfile('custom/demo', 1, 3, '/var/lib/asterisk/sounds/', 0);
}
echo "\nRENDERED\n";
