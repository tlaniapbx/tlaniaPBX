<?php
/*
 * Licenciamiento de tlaniaPBX antes de hacerse público.
 *  - cinco módulos son AGPL-3.0 (callforward, sipsettings, userman: AGPLv3+; iaxsettings,
 *    managersettings: AGPLv3); debian/copyright del paquete construido y NOTICE listan ambas
 *    expresiones;
 *  - AGPL-3.0 sección 13: el pie de cada página de administración ofrece el código fuente correspondiente, un
 *    enlace "Código fuente / Source code" al repositorio público con la versión exacta del
 *    paquete, que la construcción del paquete escribe en /usr/src/tlaniaPBX/PACKAGE-VERSION (se lee
 *    del .deb construido en $TLANIA_DEB_DIR: la prueba falla cuando no está definido);
 *  - el JavaScript/CSS de terceros incluido cuya copia no declara licencia distribuye el texto original.
 * Uso: php -d error_reporting=-1 framework/tests/agpl_source_offer_test.php
 */
error_reporting(E_ALL);
$repo = dirname(__DIR__, 2);
$lib = "$repo/framework/amp_conf/htdocs/admin/libraries";
$views = "$repo/framework/amp_conf/htdocs/admin/views";
function fn_source($file, $name) {
	return preg_match('/^function '.preg_quote($name, '/').'\(.*?^}$/ms', file_get_contents($file), $m) ? $m[0] : '';
}

// Modo hijo: genera la oferta de código fuente con un archivo de versión dado (la caché es por proceso).
if (isset($argv[1]) && $argv[1] === 'offer') {
	define('TLANIAPBX_SOURCE_URL', 'https://github.com/tlaniapbx/tlaniaPBX');
	define('TLANIAPBX_PACKAGE_VERSION_FILE', $argv[2]);
	eval(fn_source("$lib/utility.functions.php", 'tlaniapbx_package_version'));
	eval(fn_source("$lib/utility.functions.php", 'tlaniapbx_source_offer_html'));
	echo tlaniapbx_source_offer_html($argv[3]);
	exit(0);
}

$failures = 0;
function check($name, $ok, $detail = '') {
	global $failures;
	echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
	if (!$ok) $failures++;
}
function offer($versionFile, $fallback) {
	$cmd = escapeshellarg(PHP_BINARY).' -d error_reporting=-1 '.escapeshellarg(__FILE__).' offer '
		.escapeshellarg($versionFile).' '.escapeshellarg($fallback).' 2>&1';
	return (string)shell_exec($cmd);
}

/* license expression */
require_once "$repo/tests/lib/deb.php";
$deb = tlaniapbx_deb();
check('built tlaniapbx package readable', is_array($deb), is_string($deb) ? $deb : '');
$copyright = tlaniapbx_deb_cat('/usr/share/doc/tlaniapbx/copyright');
$expr = 'GPL-2.0-or-later AND GPL-3.0-or-later AND AGPL-3.0-or-later AND AGPL-3.0-only';
check('debian/copyright of the package lists AGPL-3.0-or-later and AGPL-3.0-only',
	strpos($copyright, " License of the component: GPL-2.0-or-later AND\n GPL-3.0-or-later AND AGPL-3.0-or-later AND AGPL-3.0-only.\n") !== false
	&& preg_match('/^License: AGPL-3\.0-or-later$/m', $copyright) === 1 && preg_match('/^License: AGPL-3\.0-only$/m', $copyright) === 1);
check('NOTICE License lists AGPL-3.0-or-later and AGPL-3.0-only', strpos(file_get_contents("$repo/NOTICE"), "License: $expr\n") !== false);
foreach (array('callforward' => 'AGPLv3+', 'sipsettings' => 'AGPLv3+', 'iaxsettings' => 'AGPLv3', 'managersettings' => 'AGPLv3') as $m => $l) {
	check("$m: module.xml says $l and the module ships the AGPL text",
		strpos(file_get_contents("$repo/$m/module.xml"), "<license>$l</license>") !== false
		&& strpos(file_get_contents("$repo/$m/LICENSE"), 'GNU AFFERO GENERAL PUBLIC LICENSE') !== false);
}
check('userman: module.xml says AGPLv3+', strpos(file_get_contents("$repo/userman/module.xml.disabled"), '<license>AGPLv3+</license>') !== false);

/* AGPL section 13 source offer */
check('the package ships the exact package version for the footer (PACKAGE-VERSION = Version of the .deb)',
	is_array($deb) && tlaniapbx_deb_cat('/usr/src/tlaniaPBX/PACKAGE-VERSION') === tlaniapbx_deb_field('Version')."\n"
	&& tlaniapbx_deb_field('Version') === $deb['version']);
$util = file_get_contents("$lib/utility.functions.php");
check('TLANIAPBX_SOURCE_URL defined once',
	substr_count($util, "defined('TLANIAPBX_SOURCE_URL') || define('TLANIAPBX_SOURCE_URL', 'https://github.com/tlaniapbx/tlaniaPBX');") === 1);
$tmp = tempnam(sys_get_temp_dir(), 'tlaniapbx-version-');
file_put_contents($tmp, "2.12.0-25\n");
$html = offer($tmp, '2.12.0.3');
check('offer: link to the public repository with the package version',
	$html === '<a id="footer_source" href="https://github.com/tlaniapbx/tlaniaPBX" target="_blank" rel="noopener">Código fuente / Source code</a> (tlaniaPBX 2.12.0-25)', $html);
file_put_contents($tmp, "<script>alert(1)</script>\n");
$html = offer($tmp, '2.12.0.3');
check('offer: an invalid version file is ignored, the framework version is shown',
	strpos($html, '(tlaniaPBX 2.12.0.3)') !== false && strpos($html, '<script') === false, $html);
unlink($tmp);
$html = offer($tmp, '2.12.0.3');
check('offer: without the version file the framework version is shown', strpos($html, 'Source code</a> (tlaniaPBX 2.12.0.3)') !== false, $html);

$footer = file_get_contents("$views/footer_content.php");
check('footer of every page carries the source offer', strpos($footer, '$html .= br() . tlaniapbx_source_offer_html($version);') !== false);

/* textos de licencia originales de los archivos de terceros */
$assets = "$repo/framework/amp_conf/htdocs/admin/assets";
$licenses = array(
	"$assets/js/sweetalert2.LICENSE.txt", "$assets/js/unpoly.LICENSE.txt", "$assets/js/progress-polyfill.LICENSE.txt",
	"$assets/js/tabber.LICENSE.txt", "$assets/css/bulma-switch.LICENSE.txt", "$assets/css/bulma-tooltip.LICENSE.txt",
	"$repo/backup/assets/js/views/jquery.jstree.LICENSE.txt", "$repo/recordings/assets/js/recorder.LICENSE.txt",
);
foreach (array('cidlookup', 'hotelwakeup', 'parking', 'superfecta') as $m) $licenses[] = "$repo/$m/assets/js/jquery.alphanum.LICENSE.txt";
$third = file_get_contents("$repo/THIRD_PARTY.md");
foreach ($licenses as $f) {
	$rel = substr($f, strlen($repo) + 1);
	check("MIT text shipped and listed: $rel", is_file($f) && strpos(file_get_contents($f), 'Permission is hereby granted') !== false
		&& strpos($third, basename($f)) !== false);
}

exit($failures > 0 ? 1 : 0);
