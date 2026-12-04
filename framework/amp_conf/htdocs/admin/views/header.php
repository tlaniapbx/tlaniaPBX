<?php
/*
 * Tlania PBX
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Modified by Tlania: loads the tania3 theme stylesheets and the saved light/dark choice, also outside the Tlania frame.
 * Modifications Copyright (c) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
$version			= get_framework_version();
$version_tag		= '?load_version=' . urlencode($version);
if ($amp_conf['FORCE_JS_CSS_IMG_DOWNLOAD']) {
	$this_time_append	= '.' . time();
	$version_tag 		.= $this_time_append;
} else {
	$this_time_append = '';
}

if (isset($_COOKIE['lang'])) {
    $partes = preg_split("/_/",$_COOKIE['lang']);
    $printlang = $partes[0];
} else {
    $printlang="en";
}
//head del html
$html = '';
$html .= '<!DOCTYPE html>';

// data-tlania-theme activa el tema de Tlania (tania-pbx.css); oscuro por omisión, como la interfaz principal
if ($use_popover_css) {
    $html .= '<html lang="'.$printlang.'" data-tlania-theme="dark">';
} else {
    $html .= '<html lang="'.$printlang.'" class="has-navbar-fixed-top" data-tlania-theme="dark">';
}

$html .= '<head>';
$html .= '<title>'
		. (isset($title) ? __($title) : $amp_conf['BRAND_TITLE'])
		. '</title>';

$html .= '<meta http-equiv="Content-Type" content="text/html;charset=utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1.0">'
		. '<meta name="robots" content="noindex" />'
		. '<link rel="shortcut icon" href="' . $amp_conf['BRAND_IMAGE_FAVICON'] . '">';


$html .= '<link rel="stylesheet" href="assets/css/bulma.min.css">';
$html .= '<link rel="stylesheet" href="assets/css/bulma-tooltip.min.css">';
$html .= '<link rel="stylesheet" href="assets/css/bulma-checkbox.css">';
$html .= '<link rel="stylesheet" href="assets/css/bulma-switch.min.css">';
$html .= '<link rel="stylesheet" href="assets/css/animate.min.css">';
// Font Awesome local: lo instala tlania-framework en /var/www/html/libs/font-icons (sin peticiones a internet)
$html .= '<link href="../libs/font-icons/font-awesome/css/font-awesome.min.css" rel="stylesheet"/>';

//css
$mainstyle_css      = $amp_conf['BRAND_CSS_ALT_MAINSTYLE'] 
                       ? $amp_conf['BRAND_CSS_ALT_MAINSTYLE'] 
                       : 'assets/css/mainstyle.css';
$framework_css = ($amp_conf['DISABLE_CSS_AUTOGEN'] || !file_exists($amp_conf['mainstyle_css_generated'])) ? $mainstyle_css : $amp_conf['mainstyle_css_generated'];
$css_ver = '.' . filectime($framework_css);
$html .= '<link href="' . $framework_css.$version_tag.$css_ver . '" rel="stylesheet" type="text/css">';

// Sin fuentes de Google: mainstyle.css trae una lista de respaldo (Helvetica, Arial...) y el tema de Tlania
// inyecta sus propias fuentes locales en este marco.

$html .= '<link href="assets/css/chosen.css" rel="stylesheet" type="text/css"/>';

//agregar la hoja de estilos popover.css si se muestra un popover, para anular el estilo de mainstyle.css
if ($use_popover_css) {
	$popover_css = $amp_conf['BRAND_CSS_ALT_POPOVER'] ? $amp_conf['BRAND_CSS_ALT_POPOVER'] : 'assets/css/popover.css';
	$html .= '<link href="' . $popover_css.$version_tag . '" rel="stylesheet" type="text/css"/>';
}

//incluir la hoja de estilos rtl si se usa un idioma rtl
if (isset($_COOKIE['lang']) && in_array($_COOKIE['lang'], array('he_IL'))) {
	$html .= '<link href="assets/css/mainstyle-rtl.css" rel="stylesheet" type="text/css" />';
}
// Tema de Tlania (tania3, de tlania-framework en /var/www/html/themes): las mismas hojas que tania.js inyecta en el
// marco de la interfaz principal, para que /admin/ abierto directamente tenga el mismo aspecto. El id evita que
// tania.js las vuelva a inyectar dentro del marco. La elección claro/oscuro guardada (localStorage) se aplica aquí.
$tlania_theme_css = '../themes/tania3/css/';
$html .= '<link rel="stylesheet" href="' . $tlania_theme_css . 'tania-fonts.css' . $version_tag . '" type="text/css"/>';
$html .= '<link rel="stylesheet" href="' . $tlania_theme_css . 'tania-tokens.css' . $version_tag . '" type="text/css"/>';
$html .= '<link rel="stylesheet" id="tania-pbx-css" href="' . $tlania_theme_css . 'tania-pbx.css' . $version_tag . '" type="text/css"/>';
$html .= "<script>try{var t=localStorage.getItem('tlania-theme');if(t==='light'||t==='dark'){document.documentElement.setAttribute('data-tlania-theme',t);}}catch(e){}</script>";

// Insertar una hoja CSS personalizada si se especifica (esto puede cambiar lo que hay en el CSS principal)
if ($amp_conf['BRAND_CSS_CUSTOM']) {
	$html .= '<link href="' . $amp_conf['BRAND_CSS_CUSTOM'] 
			. $version_tag . '" rel="stylesheet" type="text/css"/>';
}

$html .= '<script src="assets/js/sweetalert2.min.js"></script>';
$html .= '<link rel="stylesheet" href="assets/css/sweetalert2.min.css" type="text/css"/>';

//parece extremadamente difícil poner jquery en el pie de página con los demás scripts
if ($amp_conf['USE_GOOGLE_CDN_JS']) {
	$html .= '<script src="//ajax.googleapis.com/ajax/libs/jquery/' . $amp_conf['JQUERY_VER'] . '/jquery.min.js"></script>';
	$html .= '<script>window.jQuery || document.write(\'<script src="assets/js/jquery-' . $amp_conf['JQUERY_VER'] . '.min.js"><\/script>\')</script>';
} else {
	$html .= '<script src="assets/js/jquery-' . $amp_conf['JQUERY_VER'] . '.min.js"></script>';
}
		
$html .= '<script src="assets/js/chosen.jquery.js"></script>';
$html .= '<script src="assets/js/unpoly.min.js"></script>';
$html .= '<script src="assets/js/jquery-migrate-3.4.0.js"></script>';
$html .= '<script src="assets/js/loadingoverlay.js"></script>';
$html .= '<script src="assets/js/jquery.dirty.js"></script>';
$html .= '<link rel="stylesheet" href="assets/css/unpoly.min.css" type="text/css"/>';
$html .= '</head>';

//abrir body
$html .= '<body>';

$html .= '<div id="page">';//abrir page

//agregar advertencia de script
$html .= '<noscript><div class="attention">'
		. __('WARNING: Javascript is disabled in your browser. '
		. 'The TlaniaPBX administration interface requires Javascript to run properly. '
		. 'Please enable javascript or switch to another  browser that supports it.') 
		. '</div></noscript>';

echo $html;
