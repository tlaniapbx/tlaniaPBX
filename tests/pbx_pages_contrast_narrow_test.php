<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Contraste y ventana angosta en las páginas PBX (/admin), segunda ronda de QA (2026-12-04):
 * - NUEVA-5: Información de Asterisk pintaba los valores en cero con color:#000000 en línea (negro sobre el
 *   fondo oscuro, 1.4:1). Ahora heredan el color del texto; los valores en rojo usan --tl-danger.
 * - NUEVA-6: el aviso «DAHDi is DISABLED for writing» era rojo puro en línea (3.7:1 en oscuro); usa --tl-danger.
 * - NUEVA-7: el botón «Añadir» del panel lateral llevaba is-small, la regla «.rnav a» le quitaba el relleno
 *   y, deshabilitado (en la página de alta), Bulma lo dejaba a media opacidad (cerca de 2:1).
 * - NUEVA-10 (Superfecta): las fuentes deshabilitadas (.xdisabled) eran #999 sobre blanco (2.85:1).
 * - REGRESIÓN-4: a 390 px el panel lateral se abría encima del formulario y el contenido reservaba 275 px;
 *   19 páginas desbordaban por anchos mínimos (div.content 490 px) y tablas o campos anchos.
 * - Verificación en la VM tras #44: a 390 px, Grabaciones desbordaba 527 px sobre 328 porque #controls
 *   (webrecord.css) mide 500 px; y en Líneas troncales el panel, que el tema deja estático en ventana angosta,
 *   seguía flotando a la derecha (float:right de mainstyle.css), partía el título en letras y tapaba el menú.
 *   Además, los avisos de SweetAlert2 sin texto propio mostraban «OK»/«Cancel», sus valores por omisión en inglés.
 *
 * Los colores del tema salen del paquete tlania-theme: tlania-tokens.css (claro, tema tlania) y tlania-dark.css
 * (oscuro, tema tlania3). Si el repositorio hermano no está (TLANIA_THEME_DIR o ../tlania-theme), los cálculos
 * de contraste con el tema se omiten (SKIP).
 *
 * Usage: php tests/pbx_pages_contrast_narrow_test.php   (exit 1 on any FAIL)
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

// tokens del tema: ['dark' (tlania3), 'light' (tlania)]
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
function parse_tokens($dir)
{
    // todos los bloques :root de primer nivel (los tokens y sus alias)
    $light = array();
    if (preg_match_all('/^:root\s*\{(.*?)\n\}/ms', file_get_contents("$dir/tlania-tokens.css"), $mm)) foreach ($mm[1] as $b) $light = array_merge($light, vars($b));
    $dark  = preg_match('/html\[data-tl-mode="dark"\][^{]*\{(.*?)\n\}/s', file_get_contents("$dir/tlania-dark.css"), $m) ? vars($m[1]) : array();
    return array('dark' => resolve(array_merge($light, $dark)), 'light' => resolve($light));
}
function vars($block)
{
    preg_match_all('/(--tl-[a-z0-9-]+)\s*:\s*(#[0-9a-fA-F]{3,6}|var\(--tl-[a-z0-9-]+\))\s*;/', $block, $m, PREG_SET_ORDER);
    $v = array();
    foreach ($m as $x) $v[$x[1]] = $x[2];
    return $v;
}
// alias como --tl-royal: var(--tl-primary) toman el valor del token al que apuntan (en el mismo modo)
function resolve($v)
{
    foreach ($v as $k => $x) {
        for ($i = 0; $i < 5 && preg_match('/^var\((--tl-[a-z0-9-]+)\)$/', (string)$x, $m); $i++) $x = $v[$m[1]] ?? null;
        $v[$k] = $x;
    }
    return array_filter($v, function ($x) { return is_string($x) && $x[0] === '#'; });
}
$tokdir = find_theme_css();
$tok = $tokdir ? parse_tokens($tokdir) : null;
function contrast_check($label, $fg, $bgs, $min = 4.5)
{
    global $tok;
    if ($tok === null) { echo "SKIP: $label (tlania-theme not found: set TLANIA_THEME_DIR or clone ../tlania-theme)\n"; return; }
    foreach (array('dark', 'light') as $theme) {
        $f = $tok[$theme][$fg] ?? null;
        foreach ($bgs as $bg) {
            $b = $tok[$theme][$bg] ?? null;
            $ok = $f !== null && $b !== null && ratio($f, $b) >= $min;
            check("$label [$theme] $fg on $bg >= $min:1", $ok, $f && $b ? sprintf('%s on %s = %.2f:1', $f, $b, ratio($f, $b)) : 'token missing');
        }
    }
}
$surfaces = array('--tl-surface', '--tl-surface-raised', '--tl-canvas');

/* ---------- NUEVA-5 ---------- */
$ai = file_get_contents("$root/asteriskinfo/page.asteriskinfo.php");
check('asteriskinfo: no peer value is painted #000000', strpos($ai, "PeerColor = '#000000'") === false);
check('asteriskinfo: zero values inherit the theme text colour', substr_count($ai, "PeerColor = 'inherit';") === 3);
check('asteriskinfo: non-zero values use the theme danger colour (red without the theme)', substr_count($ai, "PeerColor = 'var(--tl-danger, red)';") === 3
    && strpos($ai, "PeerColor = 'red';") === false);
contrast_check('asteriskinfo red values', '--tl-danger', $surfaces);

/* ---------- NUEVA-6 ---------- */
$dahdi = file_get_contents("$root/dahdiconfig/page.dahdi.php");
check('dahdi: the «disabled for writing» notice is not pure red', strpos($dahdi, 'color:red;font-weight:bold;"><?php echo __(\'DAHDi is DISABLED for writing\')') === false);
check('dahdi: the notice uses the theme danger colour', strpos($dahdi, 'color:var(--tl-danger, red);font-weight:bold;"><?php echo __(\'DAHDi is DISABLED for writing\')') !== false);
contrast_check('dahdi notice', '--tl-danger', $surfaces);

/* ---------- NUEVA-7 ---------- */
$fn = file_get_contents("$admin/functions.inc.php");
check('drawListMenu: the Add button is not is-small', preg_match("/<a class='[^']*\bis-small\b[^']*' id='rnavadd'/", $fn) === 0);
check('drawListMenu: the Add button keeps id, button/is-link classes and data-href',
    strpos($fn, "<a class='button mt-2 is-link' id='rnavadd' href='javascript:void(0)' data-href=\\\"config.php?type=") !== false);
$add = preg_match('/\.rnav\s+a#rnavadd\s*\{([^}]*)\}/', $css, $m) === 1 ? $m[1] : '';
check('mainstyle.css restores the button size inside .rnav (font-size 1rem)', preg_match('/font-size\s*:\s*1rem/', $add) === 1, trim($add));
check('mainstyle.css restores the button padding inside .rnav', preg_match('/padding\s*:\s*calc\(\.5em - 1px\)\s+1em/', $add) === 1, trim($add));
$dis = preg_match('/\.rnav\s+a#rnavadd\[disabled\]\s*\{([^}]*)\}/', $css, $m) === 1 ? $m[1] : '';
check('mainstyle.css keeps the disabled Add button fully opaque (legible)', preg_match('/opacity\s*:\s*1\b/', $dis) === 1, trim($dis));
check('the disabled Add button still shows it cannot be used', strpos($dis, 'cursor: not-allowed') !== false);
check('pbxlib.js still disables Add while no record is selected', strpos($js, "$('#rnavadd').attr('disabled',true);") !== false
    && strpos($js, "if(\$(element).attr('disabled')!='disabled')") !== false);
contrast_check('Add button text', '--tl-on-royal', array('--tl-royal'));

/* ---------- NUEVA-10 (Superfecta) ---------- */
$sf = file_get_contents("$root/superfecta/assets/css/superfecta.css");
$x = preg_match('/\.xdisabled,\s*\.xdisabled a\s*\{([^}]*)\}/', $sf, $m) === 1 ? $m[1] : '';
check('superfecta.css: disabled sources are not #999', $x !== '' && stripos($x, '#999') === false, trim($x));
check('superfecta.css: disabled sources use --tl-text-muted with a legible fallback', preg_match('/color\s*:\s*var\(--tl-text-muted,\s*#666\)\s*!important/', $x) === 1, trim($x));
check('fallback #666 on white >= 4.5:1', ratio('#666666', '#ffffff') >= 4.5);
contrast_check('superfecta disabled source', '--tl-text-muted', $surfaces);

/* ---------- REGRESIÓN-4 ---------- */
$narrow = '';
if (preg_match_all('/@media[^{]*max-width:\s*768px[^{]*\{((?:[^{}]*\{[^}]*\})*)\s*\}/', $css, $mm)) $narrow = implode("\n", $mm[1]);
check('mainstyle.css: on narrow screens the open panel reserves no width',
    preg_match('/body\.rnav-open\s+#page_body\s*\{[^}]*padding-right\s*:\s*10px/', $narrow) === 1);
check('mainstyle.css: on narrow screens module minimum widths are lifted',
    preg_match('/div\.content\s*\{[^}]*min-width\s*:\s*0\s*!important[^}]*width\s*:\s*auto\s*!important/', $narrow) === 1);
check('mainstyle.css: on narrow screens wide tables scroll inside the page',
    preg_match('/#page_body\s+table\s*\{[^}]*display\s*:\s*block[^}]*overflow-x\s*:\s*auto/', $narrow) === 1);
check('mainstyle.css: on narrow screens fields never exceed the page',
    preg_match('/#page_body\s+:is\(input,\s*select,\s*textarea\)\s*\{[^}]*max-width\s*:\s*100%/', $narrow) === 1);
check('mainstyle.css: wide screens still reserve the panel width (unchanged rule)',
    preg_match('/body\.rnav-open\s+#page_body\s*\{\s*padding-right:\s*calc\(275px \+ 2rem\);/', $css) === 1);
$initial = preg_match('/async function initial_rnav\(\)\s*\{(.*?)\n\}/s', $js, $i) === 1 ? $i[1] : '';
$pos_narrow = strpos($initial, "window.matchMedia('(max-width: 768px)').matches");
$pos_toggle = strpos($initial, "toggleClass('rnav-open'");
check('initial_rnav(): on narrow screens the panel starts folded for this view only', $pos_narrow !== false
    && preg_match("/var rnavState = window\\.matchMedia\\('\\(max-width: 768px\\)'\\)\\.matches \\? 'closed' : localStorage\\.getItem\\('rnav'\\);/", $initial) === 1);
check('initial_rnav(): a phone visit does not overwrite the stored desktop preference', strpos($initial, "localStorage.setItem('rnav','closed')") === false);
check('initial_rnav(): the panel state applied comes from rnavState', substr_count($initial, "rnavState == 'open'") === 2 && strpos($initial, "localStorage.getItem('rnav')=='open'") === false);
check('initial_rnav(): the narrow-screen fold happens before the panel state is applied', $pos_narrow !== false && $pos_toggle !== false && $pos_narrow < $pos_toggle);
check('initial_rnav(): wide screens keep the stored state (default open)', strpos($initial, "if(localStorage.getItem('rnav')==null) {\n        localStorage.setItem('rnav','open');") !== false);

/* ---------- verificación tras #44: Grabaciones y Líneas troncales a 390 px ---------- */
check('mainstyle.css: on narrow screens the recording controls fit the page (not 500 px)',
    preg_match('/#page_body\s+#controls\s*\{[^}]*width\s*:\s*auto\s*!important[^}]*max-width\s*:\s*100%/', $narrow) === 1);
check('webrecord.css: wide screens keep the 500 px recording controls (unchanged rule)',
    preg_match('/#controls\s*\{\s*display:\s*flex;\s*margin-top:\s*2rem;\s*width:500px;\s*\}/', file_get_contents("$root/recordings/assets/css/webrecord.css")) === 1);
check('mainstyle.css: on narrow screens the right panel does not float beside the content',
    preg_match('/(^|\})\s*\.rnav\s*\{[^}]*float\s*:\s*none\s*!important/', $narrow) === 1);
check('mainstyle.css: wide screens keep the right panel rules (float right, then fixed 275 px at the right)',
    preg_match('/\.rnav\s*\{\s*float:right;\s*position:\s*relative;/', $css) === 1
    && preg_match('/\.rnav\s*\{\s*display:none;[^}]*width:\s*275px;[^}]*position:\s*fixed;[^}]*right:0;/', $css) === 1);

/* ---------- verificación tras #44: botones de SweetAlert2 traducidos ---------- */
$footer = file_get_contents("$admin/views/footer.php");
check('footer.php exposes a translatable OK label to JavaScript',
    strpos($footer, "\$ipbx['msg']['framework']['ok'] = __(\"OK\");") !== false);
check('footer.php still exposes the translatable Cancel label', strpos($footer, "\$ipbx['msg']['framework']['cancel'] = __(\"Cancel\");") !== false);
$po = file_get_contents("$admin/i18n/es_ES/LC_MESSAGES/amp.po");
check('es_ES amp.po translates "OK" as «Aceptar»', preg_match('/^msgid "OK"\nmsgstr "Aceptar"$/m', $po) === 1);
check('es_ES amp.po translates "Cancel" as «Cancelar»', preg_match('/^msgid "Cancel"\nmsgstr "Cancelar"$/m', $po) === 1);
check('pbxlib.js sets the translated button labels once for every SweetAlert2 dialog',
    preg_match("/Swal = Swal\.mixin\(\{\s*confirmButtonText:\s*ipbx\.msg\.framework\.ok,\s*cancelButtonText:\s*ipbx\.msg\.framework\.cancel\s*\}\);/", $js) === 1);
check('pbxlib.js applies the labels before the Toast mixin is built',
    ($p1 = strpos($js, 'Swal = Swal.mixin(')) !== false && ($p2 = strpos($js, 'Toast = Swal.mixin(')) !== false && $p1 < $p2);
check('pbxlib.js keeps explicit labels where a dialog sets its own (Yes / Save)',
    strpos($js, 'confirmButtonText: ipbx.msg.framework.yes,') !== false && strpos($js, 'confirmButtonText: ipbx.msg.framework.save,') !== false);

echo $fails === 0 ? "RESULT: all passed\n" : "RESULT: $fails failed\n";
exit($fails === 0 ? 0 : 1);
