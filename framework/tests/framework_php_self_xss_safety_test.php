<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Prueba de regresión de XSS reflejado por $_SERVER['PHP_SELF'] en el código compartido
 * del framework (continuación de PBZ-027, corregida en Grabaciones y en los módulos).
 *
 * PHP_SELF incluye la ruta adicional (PATH_INFO) que escribe el navegador:
 * /admin/config.php/"><svg onload=alert(1)> llega a PHP_SELF tal cual. El framework lo
 * imprimía sin escapar en:
 *   - el action por omisión de todos los formularios gui_* (component::generateconfigpage);
 *   - los <link> de CSS de framework_include_css();
 *   - los <script src> de framework_include_js();
 *   - el enlace «more..» de las notificaciones en views/welcome.php (junto con ?display=).
 * Además, _redirect_standard_helper() arma con PHP_SELF la URL de la cabecera Location:
 * ahí no corresponde escapar para HTML, sino impedir caracteres de control (CR/LF) y una
 * URL relativa al esquema («//host»), conservando la URL tal cual en lo demás.
 *
 * Se ejecutan las funciones reales con un PHP_SELF hostil y se analiza el HTML resultante
 * con DOMDocument: el valor hostil debe quedar completo dentro de su atributo, sin elementos
 * ni atributos de evento nuevos. Con el PHP_SELF normal (/admin/config.php) la salida debe
 * ser la misma de antes.
 *
 * Uso: php -d error_reporting=-1 framework/tests/framework_php_self_xss_safety_test.php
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
if (!function_exists('_')) {
	function _($s) { return $s; }
}
function get_framework_version($cached = true) { return '5.0.0'; }
function js_display_confirmation_toasts() { return ''; }
function form_action_bar() { return ''; }

define('NOTIFICATION_TYPE_CRITICAL', 100);
define('NOTIFICATION_TYPE_SECURITY', 200);
define('NOTIFICATION_TYPE_UPDATE', 300);
define('NOTIFICATION_TYPE_ERROR', 400);
define('NOTIFICATION_TYPE_WARNING', 500);
define('NOTIFICATION_TYPE_NOTICE', 600);
define('TLANIAPBX_PROJECT_URL', 'https://github.com/tlaniapbx/tlania-distro');
class notifications {
	public static function &create(&$db) {
		static $obj;
		$obj = new notifications();
		return $obj;
	}
	function list_all($show_reset = false) {
		global $notify_items;
		if (!empty($notify_items)) {
			return $notify_items;
		}
		return array(array('level' => NOTIFICATION_TYPE_NOTICE, 'module' => 'core', 'id' => '12',
			'display_text' => 'Aviso', 'extended_text' => 'Detalle'));
	}
}

$admin = realpath(__DIR__.'/../amp_conf/htdocs/admin');
require $admin.'/libraries/components.class.php';
require $admin.'/libraries/view.functions.php';

$plain = '/admin/config.php';
$hostiles = array(
	'svg' => '/x/"><svg onload=alert(1)>',
	'quote' => "/x/';alert(1);//",
	'script' => '/x/</script><img src=x onerror=alert(1)>',
);

/* Atributo $attr de todas las etiquetas $tag, decodificado como lo hace el navegador,
 * y la lista de elementos o atributos de evento que no deberían existir. */
function html_attrs($html, $tag, $attr, &$extra) {
	$doc = new DOMDocument();
	libxml_use_internal_errors(true);
	$doc->loadHTML('<!DOCTYPE html><html><head></head><body>'.$html.'</body></html>');
	libxml_clear_errors();
	$extra = array();
	$xp = new DOMXPath($doc);
	foreach ($xp->query('//@*') as $a) {
		if (stripos($a->nodeName, 'on') === 0 && $a->nodeName !== 'onsubmit') {
			$extra[] = $a->nodeName;
		}
	}
	foreach (array('svg', 'img') as $bad) {
		if ($xp->query('//'.$bad)->length > 0) {
			$extra[] = $bad;
		}
	}
	$values = array();
	foreach ($doc->getElementsByTagName($tag) as $el) {
		$values[] = $el->hasAttribute($attr) ? $el->getAttribute($attr) : null;
	}
	return $values;
}

/* Comprueba que cada valor del atributo empieza con el PHP_SELF hostil completo. */
function check_hostile($name, $html, $tag, $attr, $count, $self) {
	$extra = array();
	$values = html_attrs($html, $tag, $attr, $extra);
	$ok = count($values) === $count;
	foreach ($values as $v) {
		$ok = $ok && is_string($v) && strpos($v, $self.'?') === 0;
	}
	check("$name: hostile PHP_SELF stays inside the $attr attribute", $ok, $html);
	check("$name: PHP_SELF adds no element or event attribute", $extra === array(), implode(',', $extra));
}

/* --- component::generateconfigpage(): action por omisión de los formularios gui_* --- */
function render_form($self, $form_action = null) {
	global $CC;
	$_SERVER['PHP_SELF'] = $self;
	$CC = $c = new component('trunks');
	if ($form_action !== null) {
		$c->_opts['form_action'] = $form_action;
	}
	$c->addguielem('_top', new gui_hidden('x', '1'));
	$html = $c->generateconfigpage('');
	$lines = explode("\n", $html);
	return $lines[0];
}
foreach ($hostiles as $k => $self) {
	$html = render_form($self);
	$extra = array();
	$values = html_attrs($html, 'form', 'action', $extra);
	check("gui form action ($k): hostile PHP_SELF stays inside the action attribute",
		count($values) === 1 && $values[0] === $self, $html);
	check("gui form action ($k): PHP_SELF adds no element or event attribute", $extra === array(), implode(',', $extra));
}
check('gui form action: plain PHP_SELF output unchanged', render_form($plain) ===
	'<form class="popover-form checksubmit" data-target="frm_trunks" name="frm_trunks" id="frm_trunks" action="/admin/config.php" method="post" onsubmit="return frm_trunks_onsubmit(this);">');

/* La opción form_action (ningún módulo la usa hoy) recibe una URL, no HTML: también se escapa. */
foreach ($hostiles as $k => $action) {
	$html = render_form($plain, $action);
	$extra = array();
	$values = html_attrs($html, 'form', 'action', $extra);
	check("gui form_action option ($k): hostile value stays inside the action attribute",
		count($values) === 1 && $values[0] === $action, $html);
	check("gui form_action option ($k): value adds no element or event attribute", $extra === array(), implode(',', $extra));
}
check('gui form_action option: plain URL with a query string renders with &amp;',
	strpos(render_form($plain, 'config.php?display=trunks&tech=SIP'), ' action="config.php?display=trunks&amp;tech=SIP" ') !== false);

/* --- framework_include_css() y framework_include_js() --- */
$scratch = sys_get_temp_dir().'/fw_php_self_'.getmypid();
foreach (array('modules/mymod/js/page2', 'modules/mymod/assets') as $d) {
	mkdir("$scratch/$d", 0700, true);
}
foreach (array('mymod.css', 'page2.css', 'mymod.js', 'page2.js', 'js/a.js', 'js/page2/b.js') as $f) {
	file_put_contents("$scratch/modules/mymod/$f", '');
}
register_shutdown_function(function () use ($scratch) {
	exec('rm -rf '.escapeshellarg($scratch));
});
$cwd = getcwd();
chdir($scratch);

$amp_conf = array('FORCE_JS_CSS_IMG_DOWNLOAD' => false);
$active_modules = array('mymod' => array('version' => '1.2'));
$module_name = 'mymod';
$module_page = 'page2';

function render_css($self) {
	$_SERVER['PHP_SELF'] = $self;
	return framework_include_css();
}
function render_js($self) {
	$_SERVER['PHP_SELF'] = $self;
	return framework_include_js('mymod', 'page2');
}
foreach ($hostiles as $k => $self) {
	check_hostile("include css ($k)", render_css($self), 'link', 'href', 2, $self);
	check_hostile("include js ($k)", render_js($self), 'script', 'src', 4, $self);
}
check('include css: plain PHP_SELF output unchanged', render_css($plain) ===
	'<link href="/admin/config.php?handler=file&amp;module=mymod&amp;file=mymod.css&load_version=1.2" rel="stylesheet" type="text/css" />'
	.'<link href="/admin/config.php?handler=file&amp;module=mymod&amp;file=page2.css&load_version=1.2" rel="stylesheet" type="text/css" />');
/* El único cambio con el PHP_SELF normal: el versionado del módulo (antes vacío por una variable sin definir). */
check('include js: plain PHP_SELF output unchanged except the module version tag', render_js($plain) ===
	'<script src="/admin/config.php?handler=file&amp;module=mymod&amp;file=mymod.js&load_version=1.2"></script>'
	.'<script src="/admin/config.php?handler=file&amp;module=mymod&amp;file=page2.js&load_version=1.2"></script>'
	.'<script  src="/admin/config.php?handler=file&module=mymod&file=modules/mymod/js/a.js&load_version=1.2"></script>'
	.'<script src="/admin/config.php?handler=file&module=mymod&file=modules/mymod/js/page2/b.js&load_version=1.2"></script>');
chdir($cwd);

/* --- views/welcome.php: enlace «more..» de las notificaciones --- */
function render_welcome($self, $display) {
	global $admin;
	$_SERVER['PHP_SELF'] = $self;
	$_GET = array('display' => $display);
	$db = null;
	ob_start();
	include $admin.'/views/welcome.php';
	$html = ob_get_clean();
	/* Solo el enlace «more..»: lo que va entre '&nbsp;&nbsp;' y '</i></a>'. */
	$start = strpos($html, '&nbsp;&nbsp;<a ');
	$end = strpos($html, '</i></a>');
	return ($start === false || $end === false) ? $html : substr($html, $start + 12, $end + 8 - $start - 12);
}
foreach ($hostiles as $k => $self) {
	$html = render_welcome($self, 'index');
	$extra = array();
	$values = html_attrs($html, 'a', 'href', $extra);
	check("welcome more link ($k): hostile PHP_SELF stays inside the href attribute",
		count($values) === 1 && $values[0] === $self.'?display=index&item=core.12', $html);
	check("welcome more link ($k): PHP_SELF adds no element or event attribute", $extra === array(), implode(',', $extra));
}
$html = render_welcome($plain, '"><svg onload=alert(2)>');
$extra = array();
$values = html_attrs($html, 'a', 'href', $extra);
check('welcome more link: hostile display stays inside the href attribute',
	count($values) === 1 && strpos($values[0], '/admin/config.php?display=') === 0 && strpos($values[0], '&item=core.12') !== false, $html);
check('welcome more link: display adds no element or event attribute', $extra === array(), implode(',', $extra));
check('welcome more link: plain PHP_SELF output unchanged', render_welcome($plain, 'index') ===
	'<a href="/admin/config.php?display=index&amp;item=core.12"><i>more..</i></a>');

/* --- views/welcome.php: textos de las notificaciones guardados en la base de datos ---
 * display_text y extended_text los escriben los módulos con notifications::add_*(). Son texto
 * plano con saltos <br>, <br/> o <br /> y un enlace https en el aviso de OpenCNAM; algunos
 * incluyen datos que escribe el usuario (weakpasswords: nombre del dispositivo o troncal).
 * Se escapan y solo se conservan esos saltos y enlaces https sencillos. */
function render_notice($item, $open) {
	global $admin, $notify_items;
	$notify_items = array($item);
	$_SERVER['PHP_SELF'] = '/admin/config.php';
	$_GET = array('display' => 'index');
	if ($open) {
		$_GET['item'] = $item['module'].'.'.$item['id'];
	}
	$db = null;
	ob_start();
	include $admin.'/views/welcome.php';
	$html = ob_get_clean();
	$notify_items = null;
	$start = strpos($html, '<li>');
	$end = strpos($html, '</li>');
	return ($start === false || $end === false) ? $html : substr($html, $start, $end + 5 - $start);
}
function notice($display, $extended) {
	return array('level' => NOTIFICATION_TYPE_SECURITY, 'module' => 'weakpasswords', 'id' => 'all',
		'display_text' => $display, 'extended_text' => $extended);
}
$hostile_item = notice('2 <img src=x onerror=alert(5)>',
	"Detalle<br />SIP: 101\"><svg onload=alert(6)> / débil<br><script>alert(7)</script>\n"
	.'<a href="javascript:alert(8)">x</a> <a href="https://e.example/" onclick="alert(9)">y</a>');
foreach (array('closed' => false, 'open' => true) as $k => $open) {
	$html = render_notice($hostile_item, $open);
	$extra = array();
	html_attrs($html, 'a', 'href', $extra);
	check("welcome notice ($k): hostile stored text adds no element or event attribute", $extra === array(), implode(',', $extra).' '.$html);
}
$html = render_notice($hostile_item, true);
check('welcome notice: no script element or javascript link from stored text',
	stripos($html, '<script') === false && stripos($html, 'href="javascript') === false, $html);
check('welcome notice: hostile stored text is shown as text',
	strpos($html, '2 &lt;img src=x onerror=alert(5)&gt;') !== false && strpos($html, '&lt;script&gt;alert(7)&lt;/script&gt;') !== false, $html);

/* Textos reales: la salida debe ser la misma de antes (sin escapar). */
$real = array(
	'weakpasswords' => notice('2 extensions/trunks have weak secrets',
		'Warning: The use of weak SIP/IAX passwords can compromise this system resulting in toll theft of your telephony service.  You should change the reported devices and trunks to use strong secrets.<br /><br />'
		.'SIP: 101 / Secret has sequential digits<br>IAX2: trunk1 / Secret is too short<br>'),
	'opencnam' => array('level' => NOTIFICATION_TYPE_WARNING, 'module' => 'cidlookup', 'id' => 'USAGELIMITS',
		'display_text' => 'OpenCNAM Throttle Reached!',
		'extended_text' => 'You have gone past the free OpenCNAM usage limits.<br/><br/>To continue getting caller ID name information, you need to create an OpenCNAM Professional Account.<br/><br/>You can create an OpenCNAM account at: <a href="https://www.opencnam.com/register">https://www.opencnam.com/register</a>.<br/><br/>Once you have created an account, visit the CallerID Lookup Sources menu and enter your OpenCNAM Professional Tier credentials.<br/>'),
	'multiline' => array('level' => NOTIFICATION_TYPE_ERROR, 'module' => 'core', 'id' => 'RCONFFAIL',
		'display_text' => 'retrieve_conf failed, config not applied',
		'extended_text' => "exit: 1\nLine one (x)\nLine two: 50% done"),
);
$levels = array(NOTIFICATION_TYPE_SECURITY => 'Security', NOTIFICATION_TYPE_WARNING => 'Warning', NOTIFICATION_TYPE_ERROR => 'Error');
foreach ($real as $k => $item) {
	$head = '<li><strong>'.$levels[$item['level']].':</strong>&nbsp;'.$item['display_text'];
	check("welcome notice ($k): real stored text renders as before (open)", render_notice($item, true) ===
		$head.'<p>'.nl2br($item['extended_text']).'</p></td></li>', render_notice($item, true));
	check("welcome notice ($k): real stored text renders as before (closed)", render_notice($item, false) ===
		$head.'&nbsp;&nbsp;<a href="/admin/config.php?display=index&amp;item='.$item['module'].'.'.$item['id'].'"><i>more..</i></a></td></li>',
		render_notice($item, false));
}

/* --- dashboard/page.index.php show_syslog(): los mismos textos de notificación ---
 * Se cargan de la página solo show_syslog() y las funciones que usa. */
$dash_src = file_get_contents(dirname(__DIR__, 2).'/dashboard/page.index.php');
foreach (array('time_string', 'dashboard_notice_date', 'show_syslog') as $fn) {
	$a = strpos($dash_src, "function $fn(");
	$b = strpos($dash_src, "\n}\n", $a);
	eval(substr($dash_src, $a, $b + 2 - $a));
}
define('DASHBOARD_TLANIAPBX_BRAND', 'TlaniaPBX');
function render_syslog($item) {
	global $notify_items;
	$notify_items = array($item + array('timestamp' => 1764950400, 'candelete' => false, 'reset' => true));
	$sum = '';
	$html = show_syslog($sum);
	$notify_items = null;
	return $html;
}
$html = render_syslog($hostile_item);
$extra = array();
html_attrs($html, 'h4', 'class', $extra);
check('dashboard notice: hostile stored text adds no element or event attribute',
	$extra === array('onclick'), implode(',', $extra).' '.$html); /* solo el onclick propio de «show all» */
check('dashboard notice: no script element or javascript link from stored text',
	stripos($html, '<script') === false && stripos($html, 'href="javascript') === false, $html);
check('dashboard notice: hostile stored text is shown as text',
	strpos($html, '2 &lt;img src=x onerror=alert(5)&gt;</h4>') !== false && strpos($html, '&lt;script&gt;alert(7)&lt;/script&gt;') !== false, $html);
foreach ($real as $k => $item) {
	$html = render_syslog($item);
	$date = date('Y-m-d H:i:s', 1764950400);
	check("dashboard notice ($k): real stored text renders as before",
		strpos($html, '<span class="mr-2">'.$date.'</span>'.$item['display_text'].'</h4>') !== false
		&& strpos($html, '<div class="syslog_detail px-3">'.nl2br($item['extended_text']).'<br/><span>') !== false, $html);
}

/* --- _redirect_standard_helper(): URL de la cabecera Location (no es HTML) --- */
function redirect_url($self, array $request, array $args = array()) {
	$_SERVER['PHP_SELF'] = $self;
	$_SERVER['SCRIPT_NAME'] = '/admin/config.php';
	$_REQUEST = $request;
	return _redirect_standard_helper($args);
}
$req = array('type' => 'setup', 'display' => 'trunks', 'extdisplay' => 'OUT_1');
check('redirect url: plain PHP_SELF unchanged (query string keeps raw &)',
	redirect_url($plain, $req, array('extdisplay')) === '/admin/config.php?type=setup&display=trunks&extdisplay=OUT_1');
foreach ($hostiles as $k => $self) {
	check("redirect url ($k): kept as a URL, not HTML-escaped",
		redirect_url($self, $req) === $self.'?type=setup&display=trunks');
}
foreach (array('crlf' => "/admin/config.php/x\r\nSet-Cookie: a=1", 'lf' => "/admin/config.php/x\nX: 1",
	'nul' => "/admin/config.php/x\0y", 'scheme-relative' => '//evil.example/x',
	'backslash' => '/\\evil.com/x', 'backslash inside' => '/admin/config.php/a\\b', 'relative' => 'evil/x', 'empty' => '') as $k => $self) {
	$url = redirect_url($self, $req);
	check("redirect url ($k): falls back to SCRIPT_NAME", $url === '/admin/config.php?type=setup&display=trunks', var_export($url, true));
}

echo $failures ? "FAILED: $failures\n" : "ALL PASS\n";
exit($failures ? 1 : 0);
