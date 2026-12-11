<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Contraste en las páginas PBX (/admin), validación de la beta.1 (2026-12-11):
 * - UI-2: los encabezados de tabla escritos como <th><strong>…</strong></th> (por ejemplo, Informes ›
 *   Configuración de extensiones) tomaban el color de «strong» de Bulma (#363636) en lugar del blanco que el tema
 *   pone a «thead th»: texto gris oscuro sobre el verde del encabezado (1.77:1). Ahora «strong» hereda el color
 *   de la celda.
 * - UI-3: el globo de ayuda «?» (.infohelp span) era #2779AA sobre lila #f4ecfc (4.15:1). Ahora usa el texto y
 *   la superficie del tema (--tl-text sobre --tl-surface, opaca) con valores de respaldo legibles sin el tema.
 *
 * - UI-3 (revisión): dentro del globo, los elementos con color propio de Bulma (strong y b #363636, a #485fc7,
 *   code rojo sobre gris) no seguían al tema: en modo oscuro «strong» quedaba #363636 sobre #121514 (1.52:1, en
 *   Destinos varios). Ahora heredan el color del globo y los enlaces usan --tl-link.
 *
 * Los colores del tema están fijados abajo ($tok) para que el contraste se calcule siempre, también en el CI. Salen
 * del paquete tlania-theme (tlania-tokens.css, tema tlania claro; tlania-dark.css, modo oscuro de tlania3). Si el
 * árbol del tema está a mano (TLANIA_THEME_DIR o ../tlania-theme), se comprueba además que los valores fijados
 * sigan siendo los del tema.
 *
 * Usage: php tests/admin_help_and_table_headers_contrast_test.php   (exit 1 on any FAIL)
 */
$fails = 0;
function check($name, $ok, $detail = '') { global $fails; echo ($ok ? 'PASS' : 'FAIL').": $name".($ok || $detail === '' ? '' : " -- $detail")."\n"; if (!$ok) $fails++; }

$root  = dirname(__DIR__);
$admin = $root.'/framework/amp_conf/htdocs/admin';
$css   = file_get_contents("$admin/assets/css/mainstyle.css");
$js    = file_get_contents("$admin/assets/js/pbxlib.js");

/* ---------- contraste WCAG ---------- */
function rgb($hex)
{
    $h = ltrim(trim($hex), '#');
    if (strlen($h) === 3) $h = $h[0].$h[0].$h[1].$h[1].$h[2].$h[2];
    return array(hexdec(substr($h, 0, 2)), hexdec(substr($h, 2, 2)), hexdec(substr($h, 4, 2)));
}
function lum($hex)
{
    $l = array();
    foreach (rgb($hex) as $c) { $c /= 255; $l[] = $c <= 0.03928 ? $c / 12.92 : pow(($c + 0.055) / 1.055, 2.4); }
    return 0.2126 * $l[0] + 0.7152 * $l[1] + 0.0722 * $l[2];
}
function ratio($a, $b) { $x = lum($a); $y = lum($b); return (max($x, $y) + 0.05) / (min($x, $y) + 0.05); }

function find_theme_css()
{
    global $root;
    $cands = array();
    if (getenv('TLANIA_THEME_DIR')) { $cands[] = getenv('TLANIA_THEME_DIR').'/setup/var/www/html/themes'; $cands[] = getenv('TLANIA_THEME_DIR'); }
    for ($d = dirname($root), $i = 0; $i < 4; $d = dirname($d), $i++) $cands[] = "$d/tlania-theme/setup/var/www/html/themes";
    foreach ($cands as $c) {
        if (is_file("$c/tlania/css/tlania-tokens.css") && is_file("$c/tlania/css/tlania-dark.css")) return "$c/tlania/css";
    }
    return null;
}
function vars($block)
{
    preg_match_all('/(--tl-[a-z0-9-]+)\s*:\s*(#[0-9a-fA-F]{3,6}|var\(--tl-[a-z0-9-]+\))\s*;/', $block, $m, PREG_SET_ORDER);
    $v = array();
    foreach ($m as $x) $v[$x[1]] = $x[2];
    return $v;
}
function resolve($v)
{
    foreach ($v as $k => $x) {
        for ($i = 0; $i < 5 && preg_match('/^var\((--tl-[a-z0-9-]+)\)$/', (string)$x, $m); $i++) $x = $v[$m[1]] ?? null;
        $v[$k] = $x;
    }
    return array_filter($v, function ($x) { return is_string($x) && $x[0] === '#'; });
}
function parse_tokens($dir)
{
    $light = array();
    if (preg_match_all('/^:root\s*\{(.*?)\n\}/ms', file_get_contents("$dir/tlania-tokens.css"), $mm)) foreach ($mm[1] as $b) $light = array_merge($light, vars($b));
    $dark  = preg_match('/html\[data-tl-mode="dark"\][^{]*\{(.*?)\n\}/s', file_get_contents("$dir/tlania-dark.css"), $m) ? vars($m[1]) : array();
    return array('dark' => resolve(array_merge($light, $dark)), 'light' => resolve($light));
}
// Valores de tlania-theme (setup/var/www/html/themes/tlania/css): tlania-tokens.css (:root) y tlania-dark.css
// (html[data-tl-mode="dark"]), commit 61f0834 de su rama main.
$tok = array(
    'light' => array('--tl-primary' => '#006847', '--tl-text' => '#17212B', '--tl-surface' => '#FFFFFF', '--tl-link' => '#006847'),
    'dark'  => array('--tl-primary' => '#007A52', '--tl-text' => '#EEF2F0', '--tl-surface' => '#121514', '--tl-link' => '#45C98E'),
);
$tokdir = find_theme_css();
if ($tokdir === null) {
    echo "SKIP: fixed token values match tlania-theme (tlania-theme not found: set TLANIA_THEME_DIR or clone ../tlania-theme)\n";
} else {
    $real = parse_tokens($tokdir);
    foreach ($tok as $mode => $vals) foreach ($vals as $k => $v) {
        check("fixed token $k [$mode] matches tlania-theme", strcasecmp($real[$mode][$k] ?? '', $v) === 0, ($real[$mode][$k] ?? 'missing').' vs '.$v);
    }
}
// $fg y $bg son tokens (--tl-…) o colores fijos (#…)
function contrast_check($label, $fg, $bg, $min = 4.5)
{
    global $tok;
    foreach (array('dark', 'light') as $theme) {
        $f = $fg[0] === '#' ? $fg : ($tok[$theme][$fg] ?? null);
        $b = $bg[0] === '#' ? $bg : ($tok[$theme][$bg] ?? null);
        $ok = $f !== null && $b !== null && ratio($f, $b) >= $min;
        check("$label [$theme] $fg on $bg >= $min:1", $ok, $f && $b ? sprintf('%s on %s = %.2f:1', $f, $b, ratio($f, $b)) : 'token missing');
    }
}
// declaraciones de la primera regla cuyo selector es exactamente $selector
function rule($css, $selector)
{
    $re = '/(?:^|\}|\*\/)\s*'.preg_replace('/\s+/', '\s*', preg_quote($selector, '/')).'\s*\{([^}]*)\}/';
    return preg_match($re, $css, $m) === 1 ? $m[1] : '';
}
function decl($block, $prop)
{
    $block = preg_replace('#/\*.*?\*/#s', '', $block);
    return preg_match('/(?:^|;)\s*'.preg_quote($prop, '/').'\s*:\s*([^;]+?)\s*(?:;|$)/', $block, $m) === 1 ? $m[1] : null;
}

/* ---------- UI-2: encabezados de tabla con <strong> ---------- */
$th = rule($css, 'thead th strong');
check('UI-2: mainstyle.css makes <strong> in table headers inherit the header colour', decl($th, 'color') === 'inherit', trim($th));
check('UI-2: the header rule changes only the colour', $th !== '' && count(array_filter(array_map('trim', explode(';', $th)))) === 1, trim($th));
check('UI-2: mainstyle.css does not restyle <strong> outside table headers', preg_match('/(?:^|\}|,)\s*strong\s*[,{]/', $css) === 0);
$es = file_get_contents("$root/extensionsettings/page.extensionsettings.php");
check('UI-2: Extension settings still writes its headers as <th><strong>', substr_count($es, '<th') >= 5 && strpos($es, "<th><strong>\".__(\$extset_head).\"</strong></th>") !== false);
contrast_check('UI-2: table header text', '#FFFFFF', '--tl-primary');

/* ---------- UI-3: globo de ayuda «?» ---------- */
$help = rule($css, '.infohelp span, a.info span');
$fg = decl($help, 'color');
$bg = decl($help, 'background-color');
$fgFallback = preg_match('/^var\(--tl-text,\s*(#[0-9a-fA-F]{6})\)$/', (string)$fg, $m) === 1 ? $m[1] : null;
$bgFallback = preg_match('/^var\(--tl-surface,\s*(#[0-9a-fA-F]{6})\)$/', (string)$bg, $m) === 1 ? $m[1] : null;
check('UI-3: help text uses the theme text colour with a fallback', $fgFallback !== null, (string)$fg);
check('UI-3: help background uses the opaque theme surface with a fallback', $bgFallback !== null, (string)$bg);
check('UI-3: fallback colours are legible without the theme (>= 4.5:1)', $fgFallback && $bgFallback && ratio($fgFallback, $bgFallback) >= 4.5,
    $fgFallback && $bgFallback ? sprintf('%s on %s = %.2f:1', $fgFallback, $bgFallback, ratio($fgFallback, $bgFallback)) : '');
check('UI-3: help bubble has no transparency of its own', $help !== '' && decl($help, 'opacity') === null
    && preg_match('/rgba|hsla|transparent/i', (string)$bg) === 0, (string)$bg);
contrast_check('UI-3: help text', '--tl-text', '--tl-surface');
// elementos hijos con color propio (Bulma): heredan el color del globo; los enlaces usan --tl-link
$kids = rule($css, '.infohelp span *, a.info span *');
check('UI-3: child elements of the help bubble inherit its colour', decl($kids, 'color') === 'inherit', trim($kids));
check('UI-3: child elements of the help bubble have no background of their own', decl($kids, 'background-color') === 'transparent', trim($kids));
$links = rule($css, '.infohelp span a, a.info span a');
$lf = preg_match('/^var\(--tl-link,\s*(#[0-9a-fA-F]{6})\)$/', (string)decl($links, 'color'), $m) === 1 ? $m[1] : null;
check('UI-3: links in the help bubble use the theme link colour with a fallback', $lf !== null, trim($links));
check('UI-3: link fallback is legible on the bubble fallback (>= 4.5:1)', $lf && $bgFallback && ratio($lf, $bgFallback) >= 4.5);
check('UI-3: links in the help bubble stay underlined', decl($links, 'text-decoration') === 'underline', trim($links));
contrast_check('UI-3: link in help', '--tl-link', '--tl-surface');
// Bulma pinta strong con #363636: sin la regla de herencia, en modo oscuro quedaría ilegible
check('UI-3: Bulma strong colour would be illegible on the dark bubble (why the rule exists)', ratio('#363636', $tok['dark']['--tl-surface']) < 4.5);

// comportamiento previo: el globo sigue oculto hasta pasar el ratón, flotando encima del formulario
check('UI-3: help bubble stays hidden until hovered', decl($help, 'display') === 'none');
check('UI-3: help bubble still floats above the form', decl($help, 'position') === 'absolute' && decl($help, 'z-index') === '1001');
check('UI-3: pbxlib.js still shows the bubble on hover', strpos($js, '.animate({ opacity: "show" }, 750);') !== false);

echo $fails === 0 ? "RESULT: all passed\n" : "RESULT: $fails failed\n";
exit($fails === 0 ? 0 : 1);
