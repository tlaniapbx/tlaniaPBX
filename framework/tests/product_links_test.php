<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * La GUI de la PBX y los archivos que genera ya no apuntan a los
 * sitios de Issabel (www.issabel.org, foros, wiki, trac, issues, página configuration_files)
 * ni envían correo como @issabel.org.
 *  - una constante, TLANIAPBX_PROJECT_URL (utility.functions.php, que se fija al publicar la versión),
 *    es el destino de los enlaces de los logos (BRAND_IMAGE_TLANIAPBX_LINK_LEFT/FOOT, vacío por omisión
 *    = la constante; una actualización vacía los valores del origen anterior, un enlace propio se conserva), del pie y de
 *    la página de bienvenida;
 *  - PDFAUTHOR es "TlaniaPBX" por omisión (una actualización reemplaza www.issabel.org);
 *  - los correos de respaldos y de gestión de usuarios usan por omisión <usuario>@<este host>; FAX_RX_FROM inicia vacío;
 *  - los banners de configuración generados apuntan a los archivos *_custom.conf en lugar de a una página inexistente.
 * Uso: php -d error_reporting=-1 framework/tests/product_links_test.php
 */
error_reporting(E_ALL);
$failures = 0;
function check($name, $ok, $detail = '') {
	global $failures;
	echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
	if (!$ok) $failures++;
}
$repo = dirname(__DIR__, 2);
$fw = "$repo/framework";
$lib = "$fw/amp_conf/htdocs/admin/libraries";
function fn_source($file, $name) {
	return preg_match('/^function '.preg_quote($name, '/').'\(.*?^}$/ms', file_get_contents($file), $m) ? $m[0] : '';
}
$ISS = 'issabel'.'.org';

$util = file_get_contents("$lib/utility.functions.php");
check('TLANIAPBX_PROJECT_URL defined once in utility.functions.php',
	substr_count($util, "defined('TLANIAPBX_PROJECT_URL') || define('TLANIAPBX_PROJECT_URL', 'https://github.com/tlaniapbx/tlania-distro');") === 1);
define('TLANIAPBX_PROJECT_URL', 'https://github.com/tlaniapbx/tlania-distro');
foreach (array('ipbx_brand_link', 'ipbx_default_mail_from') as $f) {
	$src = fn_source("$lib/utility.functions.php", $f);
	check("$f() defined", $src !== '');
	if ($src !== '') eval($src);
}
if (function_exists('ipbx_brand_link')) {
	$amp_conf = array('BRAND_IMAGE_TLANIAPBX_LINK_LEFT' => '', 'BRAND_IMAGE_TLANIAPBX_LINK_FOOT' => 'https://pbx.example.net/');
	check('empty logo link -> project URL', ipbx_brand_link('BRAND_IMAGE_TLANIAPBX_LINK_LEFT') === TLANIAPBX_PROJECT_URL);
	check('own logo link kept', ipbx_brand_link('BRAND_IMAGE_TLANIAPBX_LINK_FOOT') === 'https://pbx.example.net/');
}
if (function_exists('ipbx_default_mail_from')) {
	$from = ipbx_default_mail_from('backup');
	check('default mail sender is <user>@<this host>', $from === 'backup@'.(gethostname() ?: 'localhost'), $from);
}

$csv = array();
foreach (array_map(function ($l) { return str_getcsv($l, ',', '"', '\\'); }, file("$fw/initial_settings.csv")) as $r) $csv[$r[1]] = $r;
check('initial_settings.csv: logo links empty by default', $csv['BRAND_IMAGE_TLANIAPBX_LINK_LEFT'][2] === ''
	&& $csv['BRAND_IMAGE_TLANIAPBX_LINK_FOOT'][2] === '' && $csv['BRAND_IMAGE_TLANIAPBX_LINK_LEFT'][6] === '1');
check('initial_settings.csv: PDFAUTHOR is TlaniaPBX', $csv['PDFAUTHOR'][2] === 'TlaniaPBX');
$up = file_get_contents("$fw/SQL/upgradefromfpbx.db");
check('upgradefromfpbx.db: logo links empty, PDFAUTHOR TlaniaPBX',
	preg_match("/VALUES \\('BRAND_IMAGE_TLANIAPBX_LINK_LEFT','',/", $up) === 1 && preg_match("/VALUES \\('BRAND_IMAGE_TLANIAPBX_LINK_FOOT','',/", $up) === 1
	&& preg_match("/VALUES \\('PDFAUTHOR','TlaniaPBX',/", $up) === 1);
check('newinstall.sql: FAX_RX_FROM starts empty', strpos(file_get_contents("$fw/SQL/newinstall.sql"), 'INSERT INTO `globals` VALUES("FAX_RX_FROM","");') !== false);
check('fax install: PDFAUTHOR default TlaniaPBX', strpos(file_get_contents("$repo/fax/install.php"), "\$set['value'] = 'TlaniaPBX';") !== false);

$init = fn_source("$fw/libtlaniapbx.install.php", 'tlaniapbx_settings_init');
check('upgrade: logo links pointing at the old upstream site are emptied',
	strpos($init, "foreach (array('BRAND_IMAGE_TLANIAPBX_LINK_LEFT', 'BRAND_IMAGE_TLANIAPBX_LINK_FOOT') as \$k)") !== false
	&& strpos($init, 'if (module_repo_points_to_old_upstream($tlaniapbx_conf->get_conf_setting($k))) {') !== false);
check('upgrade: PDFAUTHOR pointing at the old upstream site becomes TlaniaPBX',
	strpos($init, "if (\$tlaniapbx_conf->get_conf_setting('PDFAUTHOR') === 'www.'.'issabel'.'.org')") !== false);

/* vistas y remitentes de correo */
$views = "$fw/amp_conf/htdocs/admin/views";
check('header logo uses ipbx_brand_link()', strpos(file_get_contents("$views/menu.php"), "ipbx_brand_link('BRAND_IMAGE_TLANIAPBX_LINK_LEFT')") !== false);
$footer = file_get_contents("$views/footer_content.php");
check('footer logo and text link use the project URL', strpos($footer, "ipbx_brand_link('BRAND_IMAGE_TLANIAPBX_LINK_FOOT')") !== false
	&& strpos($footer, "'<a href=\"' . TLANIAPBX_PROJECT_URL . '\" target=\"_blank\">TlaniaPBX</a> '") !== false);
check('welcome page links the project instead of the Tlania forum', strpos(file_get_contents("$views/welcome.php"), 'TLANIAPBX_PROJECT_URL') !== false);
check('backup mail sender default', strpos(file_get_contents("$repo/backup/functions.inc/class.backup.php"), ": ipbx_default_mail_from('backup');") !== false);
check('user manager mail sender default', strpos(file_get_contents("$repo/userman/Userman.class.php"), ": ipbx_default_mail_from('userman');") !== false);
check('modules without an info URL get no Tlania wiki link',
	strpos(file_get_contents("$lib/xml2Array.class.php"), "\$arrModules[\$RAWNAME]['info'] = isset(\$INFO)?\$INFO:'';") !== false);

/* generated config banners: same width, no dead URL */
$banners = array("$repo/dahdiconfig/includes/dahdi_cards.class.php", "$fw/amp_conf/bin/retrieve_conf", "$lib/tlaniapbx_conf.class.php");
foreach ($banners as $f) {
	$s = file_get_contents($f);
	check(basename($f).': banner points at *_custom.conf', strpos($s, 'custom modifications in the matching *_custom.conf file.') !== false
		&& strpos($s, 'configuration_files') === false);
}
foreach (array("$repo/dahdiconfig/includes/dahdi_cards.class.php", "$fw/amp_conf/bin/retrieve_conf") as $f) {
	preg_match('/[#;] custom modifications in the matching \*_custom\.conf file\.\s*;/', file_get_contents($f), $m);
	check(basename($f).': banner line keeps the 82-column frame', isset($m[0]) && strlen($m[0]) == 82, isset($m[0]) ? (string)strlen($m[0]) : '');
}

/* nada en los archivos tocados aquí nombra todavía un sitio del origen anterior (fuera de los encabezados de licencia) */
foreach (array("$views/menu.php", "$views/footer_content.php", "$views/welcome.php", "$views/login.php", "$lib/xml2Array.class.php",
	"$repo/backup/functions.inc/class.backup.php", "$repo/userman/Userman.class.php", "$repo/fax/install.php",
	"$repo/customcontexts/functions.inc.php", "$repo/dialplaninjection/functions.inc.php", "$repo/dahdiconfig/functions.inc.php") as $f) {
	$body = preg_replace('/\A<\?php[^\n]*\s*\/\*.*?\*\//s', '', file_get_contents($f), 1);
	check(basename(dirname($f)).'/'.basename($f).': no old upstream site link', stripos($body, $ISS) === false && stripos($body, 'issabel'.'.com') === false);
}

echo $failures ? "FAILED: $failures\n" : "ALL PASS\n";
exit($failures ? 1 : 0);
