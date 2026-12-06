<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * F-003: /admin/config.php abierto directamente (fuera del marco de Tlania) se veía con el tema morado de upstream
 * y el logotipo tango.png. El aspecto de Tlania solo lo inyectaba tania.js (tlania-framework) dentro del iframe.
 * Ahora header.php carga las hojas del tema tlania (paquete tlania-theme: tlania-fonts.css, tlania-tokens.css,
 * tlania-pbx.css) y marca <html class="tl-pbx">, la clase a la que se limitan las reglas de tlania-pbx.css; el
 * logotipo por omisión es el emblema de Tlania. Los temas tania, tania2 y tania3 ya no se instalan.
 *
 * Usage: php tests/admin_tlania_theme_test.php   (exit 1 on any FAIL)
 */
$fails = 0;
function check($name, $ok, $detail = '') { global $fails; echo ($ok ? 'PASS' : 'FAIL').": $name".($ok || $detail === '' ? '' : " -- $detail")."\n"; if (!$ok) $fails++; }

$repo = dirname(__DIR__);
$admin = $repo.'/framework/amp_conf/htdocs/admin';

function get_framework_version() { return '1.0'; }
function __($s) { return $s; }
function render_header($use_popover_css) {
    global $admin;
    $amp_conf = array(
        'FORCE_JS_CSS_IMG_DOWNLOAD' => false, 'BRAND_TITLE' => 'Tlania', 'BRAND_IMAGE_FAVICON' => 'images/favicon.ico',
        'BRAND_CSS_ALT_MAINSTYLE' => '', 'DISABLE_CSS_AUTOGEN' => true, 'mainstyle_css_generated' => '',
        'BRAND_CSS_ALT_POPOVER' => '', 'BRAND_CSS_CUSTOM' => '', 'USE_GOOGLE_CDN_JS' => false, 'JQUERY_VER' => '3.7.1',
    );
    $cwd = getcwd();
    chdir($admin);                                   // header.php usa rutas relativas a admin/ (filectime)
    ob_start();
    include $admin.'/views/header.php';
    $out = ob_get_clean();
    chdir($cwd);
    return $out;
}

foreach (array(false => 'page', true => 'popover') as $popover => $kind) {
    $html = render_header((bool)$popover);
    $base = '../themes/tlania/css/';
    $p = array();
    foreach (array('tlania-fonts.css', 'tlania-tokens.css', 'tlania-pbx.css') as $f) {
        $p[$f] = strpos($html, 'href="'.$base.$f);
        check("$kind: header loads the Tlania stylesheet $f", $p[$f] !== false);
    }
    $main = strpos($html, 'assets/css/mainstyle.css');
    check("$kind: header still loads mainstyle.css", $main !== false);
    check("$kind: the Tlania stylesheets come after mainstyle.css, tokens before tlania-pbx.css",
        $main !== false && !in_array(false, $p, true) && $main < $p['tlania-fonts.css'] && $p['tlania-tokens.css'] < $p['tlania-pbx.css']);
    check("$kind: <html> carries class tl-pbx (tlania-pbx.css only styles html.tl-pbx)",
        preg_match('/<html[^>]*\sclass="[^"]*\btl-pbx\b[^"]*"/', $html) === 1);
    check("$kind: no id tlania-pbx-css in the header (tlania-theme.js would skip injecting the active theme)",
        strpos($html, 'id="tlania-pbx-css"') === false);
    check("$kind: no stylesheet of the removed tania themes", preg_match('#themes/tania\d?/#', $html) === 0);
    check("$kind: no leftover data-tlania-theme attribute or script", strpos($html, 'data-tlania-theme') === false);
    check("$kind: no external stylesheet or script", preg_match('/(href|src)="(https?:)?\/\//i', $html) === 0);
    check("$kind: no upstream logo in the header", strpos($html, 'tango.png') === false);
}

// logotipo de la barra de menú: por omisión el de Tlania; un valor propio del administrador se respeta
$csv = file_get_contents($repo.'/framework/initial_settings.csv');
check('BRAND_IMAGE_TANGO_LEFT defaults to the Tlania emblem',
    strpos($csv, '"BRAND_IMAGE_TANGO_LEFT","../themes/tlania/images/tlania/logo/emblema.svg"') !== false);
check('initial_settings.csv no longer references tango.png', strpos($csv, 'tango.png') === false);
$menu = file_get_contents($admin.'/views/menu.php');
check('menu.php replaces the old defaults (upstream images/tango.png, removed tania3 mark) with the Tlania emblem',
    strpos($menu, "'images/tango.png'") !== false && strpos($menu, "'../themes/tania3/images/tania/tania-mark.png'") !== false
    && strpos($menu, "'../themes/tlania/images/tlania/logo/emblema.svg'") !== false);
check('menu.php still prints the configured BRAND_IMAGE_TANGO_LEFT otherwise', strpos($menu, "\$amp_conf['BRAND_IMAGE_TANGO_LEFT']") !== false);
check('menu.php escapes the logo path', strpos($menu, 'htmlspecialchars($brand_logo') !== false);

echo $fails === 0 ? "RESULT: all passed\n" : "RESULT: $fails failed\n";
exit($fails === 0 ? 0 : 1);
