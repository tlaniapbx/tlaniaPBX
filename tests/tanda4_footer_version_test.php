<?php
/*
 * Tlania PBX
 * Open Source IP Telephony and Unified Communications
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * ISO 0.1.0-alpha.7, A7-06: el pie del marco PBX decía «TlaniaPBX 2.12.0.51 está licenciado bajo
 * la GPL»: la versión interna del paquete, no la del producto.
 *  - La línea de licencia muestra solo el nombre del producto.
 *  - La oferta de código fuente de la sección 13 de la AGPL-3.0 (enlace «Código fuente» con la
 *    versión exacta del paquete) no cambia: la vigila framework/tests/agpl_source_offer_test.php.
 *
 * Uso: php tests/tanda4_footer_version_test.php   (exit 1 ante cualquier FAIL)
 */
error_reporting(-1);
$repo = dirname(__DIR__);
$failures = 0;
function check($name, $ok, $detail = '') {
	global $failures;
	echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
	if (!$ok) {
		$failures++;
	}
}
set_error_handler(function ($errno, $errstr, $errfile, $errline) {
	check('no PHP warnings', false, "$errstr (".basename($errfile).":$errline)");
	return true;
});

define('TLANIAPBX_PROJECT_URL', 'https://github.com/tlaniapbx/tlania-distro');
function __($s) { return $s; }
function br() { return '<br>'; }
function get_framework_version() { return '2.12.0.9'; }
function tlaniapbx_package_version() { return '2.12.0.51'; }
function ipbx_brand_link($k) { return TLANIAPBX_PROJECT_URL; }
function tlaniapbx_source_offer_html($v) { return '<a id="footer_source">Código fuente</a> (tlaniaPBX '.$v.')'; }
$amp_conf = array('FORCE_JS_CSS_IMG_DOWNLOAD' => false, 'BRAND_IMAGE_TLANIAPBX_FOOT' => 'images/logo.png',
	'BRAND_TLANIAPBX_ALT_FOOT' => 'TlaniaPBX', 'DEVEL' => false);
$active_modules = array();
$module_name = 'core';

ob_start();
include $repo.'/framework/amp_conf/htdocs/admin/views/footer_content.php';
$html = ob_get_clean();

$license = preg_match('/<br>([^<]*)is licensed under the/', $html, $m) === 1 ? $m[1] : null;
check('A7-06: the license line names the product without the package version',
	$license === 'TlaniaPBX ', var_export($license, true)."\n".$html);
check('A7-06: the package version appears only in the AGPL source offer',
	substr_count($html, '2.12.0.51') === 1 && strpos($html, 'Código fuente</a> (tlaniaPBX 2.12.0.51)') !== false, $html);
check('the cache-busting tag still uses the framework version', strpos($html, '?load_version=2.12.0.9') !== false, $html);

echo "\n".($failures ? "$failures failure(s)" : 'all checks passed')."\n";
exit($failures ? 1 : 0);
