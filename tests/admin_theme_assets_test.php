<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Las rutas ../themes/... que usa /admin/ (hojas de header.php, logotipo de menu.php y valor inicial de
 * BRAND_IMAGE_TANGO_LEFT en initial_settings.csv) deben existir en el paquete tlania-theme, que instala los temas
 * tlania y tlania3 en /var/www/html/themes. Los temas tania, tania2 y tania3 ya no se instalan.
 * El árbol del tema se lee de TLANIA_THEME_DIR o del repositorio hermano ../tlania-theme; si no está, la
 * comprobación de existencia se omite (SKIP) sin fallar.
 *
 * Usage: php tests/admin_theme_assets_test.php   (exit 1 on any FAIL)
 */
$fails = 0;
function check($name, $ok, $detail = '') { global $fails; echo ($ok ? 'PASS' : 'FAIL').": $name".($ok || $detail === '' ? '' : " -- $detail")."\n"; if (!$ok) $fails++; }

$repo = dirname(__DIR__);
$admin = $repo.'/framework/amp_conf/htdocs/admin';

/* ---------- rutas que usa /admin/ ---------- */
function get_framework_version() { return '1.0'; }
function __($s) { return $s; }
function render_header() {
    global $admin;
    $use_popover_css = false;
    $amp_conf = array(
        'FORCE_JS_CSS_IMG_DOWNLOAD' => false, 'BRAND_TITLE' => 'Tlania', 'BRAND_IMAGE_FAVICON' => 'images/favicon.ico',
        'BRAND_CSS_ALT_MAINSTYLE' => '', 'DISABLE_CSS_AUTOGEN' => true, 'mainstyle_css_generated' => '',
        'BRAND_CSS_ALT_POPOVER' => '', 'BRAND_CSS_CUSTOM' => '', 'USE_GOOGLE_CDN_JS' => false, 'JQUERY_VER' => '3.7.1',
    );
    $cwd = getcwd();
    chdir($admin);
    ob_start();
    include $admin.'/views/header.php';
    $out = ob_get_clean();
    chdir($cwd);
    return $out;
}
function theme_refs($text, $quote) {
    preg_match_all('#'.$quote.'\.\./themes/([^'.$quote.'?]+)#', $text, $m);
    return array_values(array_unique($m[1]));
}

$refs = array();
$refs['header.php'] = theme_refs(render_header(), '"');
// menu.php: solo el valor que se pinta (el logotipo por omisión), no los valores antiguos que reemplaza
$menu = file_get_contents("$admin/views/menu.php");
$refs['menu.php'] = preg_match("/\\\$brand_logo = '\\.\\.\\/themes\\/([^']+)';/", $menu, $m) ? array($m[1]) : array();
$csv = array();
foreach (array_map(function ($l) { return str_getcsv($l, ',', '"', '\\'); }, file("$repo/framework/initial_settings.csv")) as $r) {
    if (isset($r[2]) && strpos($r[2], '../themes/') === 0) $csv[] = substr($r[2], strlen('../themes/'));
}
$refs['initial_settings.csv'] = $csv;

foreach ($refs as $src => $list) {
    check("$src references theme files", count($list) > 0);
    foreach ($list as $rel) {
        check("$src: ../themes/$rel belongs to the tlania theme", strpos($rel, 'tlania/') === 0);
    }
}

/* ---------- existencia en el paquete tlania-theme ---------- */
$cands = array();
if (getenv('TLANIA_THEME_DIR')) { $cands[] = getenv('TLANIA_THEME_DIR').'/setup/var/www/html/themes'; $cands[] = getenv('TLANIA_THEME_DIR'); }
for ($d = dirname($repo), $i = 0; $i < 4; $d = dirname($d), $i++) $cands[] = "$d/tlania-theme/setup/var/www/html/themes";
$themes = null;
foreach ($cands as $c) {
    if (is_dir("$c/tlania") && is_dir("$c/tlania3")) { $themes = $c; break; }
}
if ($themes === null) {
    echo "SKIP: theme files exist in tlania-theme (tlania-theme not found: set TLANIA_THEME_DIR or clone ../tlania-theme)\n";
} else {
    foreach ($refs as $src => $list) {
        foreach ($list as $rel) check("$src: ../themes/$rel exists in tlania-theme", is_file("$themes/$rel"), "$themes/$rel");
    }
}

echo $fails === 0 ? "RESULT: all passed\n" : "RESULT: $fails failed\n";
exit($fails === 0 ? 0 : 1);
