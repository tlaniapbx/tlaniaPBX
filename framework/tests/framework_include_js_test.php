<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Prueba de framework_include_js(), que agrega los <script> de los archivos JavaScript
 * del módulo activo.
 *
 * - La función usaba $mod_version_tag sin definirla: PHP avisaba de una variable no
 *   definida y los <script> salían sin el versionado del módulo (&load_version=...),
 *   a diferencia de los <link> de framework_include_css().
 * - views/tlaniapbx.php la llamaba con ($this_time_append, $version_tag) en lugar de
 *   ($module_name, $module_page), como footer.php: no incluía ningún script del módulo.
 * - Con USE_PACKAGED_JS, views/tlaniapbx.php acumulaba pbxlib.js en $html sin definirla
 *   y nunca lo imprimía.
 *
 * Uso: php -d error_reporting=-1 framework/tests/framework_include_js_test.php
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

if (!function_exists('__')) {
	function __($s) { return $s; }
}
function get_framework_version($cached = true) { return '5.0.0'; }

$admin = realpath(__DIR__.'/../amp_conf/htdocs/admin');
require $admin.'/libraries/view.functions.php';

/* Avisos de PHP durante la llamada: se registran en lugar de imprimirse. */
$php_notices = array();
function capture(callable $fn) {
	global $php_notices;
	$php_notices = array();
	set_error_handler(function ($no, $str, $file, $line) {
		global $php_notices;
		$php_notices[] = "$str ($file:$line)";
		return true;
	});
	ob_start();
	$ret = $fn();
	$out = ob_get_clean();
	restore_error_handler();
	return $ret === null ? $out : $ret;
}

$scratch = sys_get_temp_dir().'/fw_include_js_'.getmypid();
mkdir("$scratch/modules/mymod/js/page2", 0700, true);
mkdir("$scratch/modules/other", 0700, true);
foreach (array('mymod/mymod.js', 'mymod/page2.js', 'mymod/js/a.js', 'mymod/js/page2/b.js', 'other/other.js') as $f) {
	file_put_contents("$scratch/modules/$f", '');
}
register_shutdown_function(function () use ($scratch) {
	exec('rm -rf '.escapeshellarg($scratch));
});
chdir($scratch);

$_SERVER['PHP_SELF'] = '/admin/config.php';
$amp_conf = array('FORCE_JS_CSS_IMG_DOWNLOAD' => false, 'DEVEL' => false, 'USE_PACKAGED_JS' => false, 'BRAND_ALT_JS' => '');
$active_modules = array('mymod' => array('version' => '1.2'));

/* --- framework_include_js(): versionado del módulo, sin avisos de PHP --- */
$expected = '<script src="/admin/config.php?handler=file&amp;module=mymod&amp;file=mymod.js&load_version=1.2"></script>'
	.'<script src="/admin/config.php?handler=file&amp;module=mymod&amp;file=page2.js&load_version=1.2"></script>'
	.'<script  src="/admin/config.php?handler=file&module=mymod&file=modules/mymod/js/a.js&load_version=1.2"></script>'
	.'<script src="/admin/config.php?handler=file&module=mymod&file=modules/mymod/js/page2/b.js&load_version=1.2"></script>';
$html = capture(function () { return framework_include_js('mymod', 'page2'); });
check('include js: no PHP notice', $php_notices === array(), implode("\n  ", $php_notices));
check('include js: every module script carries the module version tag', $html === $expected, $html);

/* Igual que framework_include_css(): sin versión del módulo se usa la del framework. */
$html = capture(function () { return framework_include_js('other', 'other'); });
check('include js: module without version uses the framework version tag', $html ===
	'<script src="/admin/config.php?handler=file&amp;module=other&amp;file=other.js&load_version=%3Fload_version%3D5.0.0"></script>', $html);
check('include js: no PHP notice for a module without version', $php_notices === array(), implode("\n  ", $php_notices));

/* Con FORCE_JS_CSS_IMG_DOWNLOAD se agrega la marca de tiempo, como en los <link> de CSS. */
$amp_conf['FORCE_JS_CSS_IMG_DOWNLOAD'] = true;
$js = capture(function () { return framework_include_js('mymod', 'page2'); });
$css_ok = preg_match_all('/&load_version=1\.2\.\d+"/', $js) === 4;
check('include js: FORCE_JS_CSS_IMG_DOWNLOAD appends the timestamp to every module script', $css_ok, $js);
$amp_conf['FORCE_JS_CSS_IMG_DOWNLOAD'] = false;

/* --- views/tlaniapbx.php: incluye los scripts del módulo activo --- */
function render_main_view($module_name, $module_page) {
	global $admin, $amp_conf, $active_modules;
	$version_tag = '?load_version=5.0.0';
	$this_time_append = '';
	include $admin.'/views/tlaniapbx.php';
}
$out = capture(function () { render_main_view('mymod', 'page2'); });
check('main view: no PHP notice', $php_notices === array(), implode("\n  ", $php_notices));
check('main view: includes the active module scripts with their version tag', strpos($out, $expected) !== false, $out);
check('main view: framework scripts keep the framework version tag',
	strpos($out, '<script src="assets/js/menu.js?load_version=5.0.0"></script>') !== false, $out);
/* Con USE_PACKAGED_JS y assets/js/pbxlib.js presente se imprime la biblioteca empaquetada
 * (antes se acumulaba en una variable $html sin definir y nunca se imprimía). */
mkdir("$scratch/assets/js", 0700, true);
file_put_contents("$scratch/assets/js/pbxlib.js", '');
$amp_conf['USE_PACKAGED_JS'] = true;
$out = capture(function () { render_main_view('mymod', 'page2'); });
check('main view packaged js: no PHP notice', $php_notices === array(), implode("\n  ", $php_notices));
check('main view packaged js: prints the packaged library with its version tag',
	strpos($out, '<script src="assets/js/pbxlib.js?load_version=5.0.0.'.filectime("$scratch/assets/js/pbxlib.js").'"></script>') !== false, $out);
check('main view packaged js: individual framework scripts are not included', strpos($out, 'assets/js/menu.js') === false, $out);
check('main view packaged js: still includes the active module scripts', strpos($out, $expected) !== false, $out);
$amp_conf['USE_PACKAGED_JS'] = false;

$out = capture(function () { render_main_view('', ''); });
check('main view: no module scripts without an active module', strpos($out, 'handler=file') === false, $out);

echo $failures ? "FAILED: $failures\n" : "ALL PASS\n";
exit($failures ? 1 : 0);
