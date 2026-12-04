<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Fallas de la revisión de interfaz del 2026-12-04 en las páginas PBX (/admin):
 * - QA-001: CID Superfecta salía en inglés: sus plantillas llamaban a _() y dgettext() de la extensión
 *   gettext de PHP (dependen del locale del sistema) en lugar de __() y _dgettext() de la PBX.
 * - QA-010: el pie (#footer, posición absoluta) no fijaba «left» y quedaba 10 px a la derecha del marco.
 * - QA-013: errata «Puerto de Enalce» en iaxsettings (y sipsettings).
 * - QA-014: el pie decía «Source code» en inglés y mostraba dos versiones distintas.
 * - QA-015 / QA-016: textos sueltos en inglés («Submit Changes», «save», «choose...», «CallerID Name»,
 *   «No objects found.») y la lista de estados de customerdb solo tenía EE. UU. y Australia.
 * - QA-017: los contextos de fábrica de customcontexts se guardan en inglés al instalar; se traducen al mostrarse.
 * - QA-020: la página PHP Info (en inglés, con rutas y variables del servidor) estaba en el menú PBX. Decisión
 *   del propietario (2026-12-04): quitarla del menú. module.xml ya no declara <menuitems>; sin elemento de menú,
 *   config.php responde «noaccess» a display=phpinfo. La versión sube para que install_amp la reinstale al actualizar.
 * - QA-021: fax.js usaba el atajo .click(fn), obsoleto en jQuery 3 (aviso JQMIGRATE en la consola).
 *
 * Usage: php tests/pbx_qa_ui_test.php   (exit 1 on any FAIL)
 */
$fails = 0;
function check($name, $ok, $detail = '') { global $fails; echo ($ok ? 'PASS' : 'FAIL').": $name".($ok || $detail === '' ? '' : " -- $detail")."\n"; if (!$ok) $fails++; }

function po_entries($file)
{
    $out = array(); $id = null; $str = null; $mode = '';
    $flush = function () use (&$out, &$id, &$str) { if ($id !== null && $id !== '' && $str !== null) $out[$id] = $str; $id = null; $str = null; };
    foreach (file($file, FILE_IGNORE_NEW_LINES) as $line) {
        if (preg_match('/^msgid "(.*)"$/', $line, $m)) { $flush(); $id = stripcslashes($m[1]); $mode = 'id'; }
        elseif (preg_match('/^msgstr "(.*)"$/', $line, $m)) { $str = stripcslashes($m[1]); $mode = 'str'; }
        elseif (preg_match('/^"(.*)"$/', $line, $m)) { if ($mode === 'id') $id .= stripcslashes($m[1]); elseif ($mode === 'str') $str .= stripcslashes($m[1]); }
    }
    $flush();
    return $out;
}
function es_po($mod) { return po_entries(dirname(__DIR__)."/$mod/i18n/es_ES/LC_MESSAGES/$mod.po"); }
function tr_ok($po, $id) { return isset($po[$id]) && $po[$id] !== '' && $po[$id] !== $id; }

$root  = dirname(__DIR__);
$admin = $root.'/framework/amp_conf/htdocs/admin';

/* QA-001 */
foreach (glob($root.'/superfecta/views/*.html') as $tpl) {
    $src = file_get_contents($tpl);
    $b = basename($tpl);
    check("superfecta/$b: no native gettext _() call", preg_match('/function="_\(/', $src) === 0);
    check("superfecta/$b: no native dgettext() call", preg_match('/function="dgettext\(/', $src) === 0);
}
$sources = file_get_contents($root.'/superfecta/views/sources.html');
check('superfecta sources.html: labels go through __()', strpos($sources, "{function=\"__('Scheme Name')\"}") !== false
    && strpos($sources, "{function=\"__('Enabled')\"}") !== false);
check('superfecta sources.html: General Settings comes from the amp catalog', strpos($sources, "{function=\"_dgettext('amp','General Settings')\"}") !== false);
$sf = es_po('superfecta');
foreach (array('Scheme Name', 'Lookup Timeout', 'Sources', 'Enable SPAM Interception', 'Disabled', 'Enabled') as $id) {
    check("superfecta.po translates «{$id}»", tr_ok($sf, $id));
}

/* QA-001: las descripciones de las 65 fuentes de datos (el «?» de cada fuente) pasan por __() y tienen traducción */
function source_description($file)
{
    $t = token_get_all(file_get_contents($file));
    for ($i = 0, $n = count($t); $i < $n; $i++) {
        if (!is_array($t[$i]) || $t[$i][0] !== T_VARIABLE || $t[$i][1] !== '$description') continue;
        $k = $i - 1;
        while ($k >= 0 && is_array($t[$k]) && $t[$k][0] === T_WHITESPACE) $k--;
        if (!is_array($t[$k]) || !in_array($t[$k][0], array(T_PUBLIC, T_VAR), true)) continue;   // la propiedad, no los parámetros
        for ($j = $i + 1; $j < $n && $t[$j] !== '='; $j++);
        for ($j++; $j < $n && is_array($t[$j]) && $t[$j][0] === T_WHITESPACE; $j++);
        if (!is_array($t[$j]) || $t[$j][0] !== T_CONSTANT_ENCAPSED_STRING) return null;
        return eval('return '.$t[$j][1].';');   // literal de cadena del propio repositorio
    }
    return null;
}
$srcs = glob($root.'/superfecta/sources/source-*.module');
check('superfecta: the 65 data sources are found', count($srcs) === 65, (string)count($srcs));
$untr = array();
foreach ($srcs as $f) {
    $d = source_description($f);
    if ($d === null || !isset($sf[$d]) || $sf[$d] === '') $untr[] = basename($f);   // algunas son solo una URL: la traducción puede ser igual
}
check('superfecta.po translates every data source description', !$untr, implode(' ', $untr));
$sp = file_get_contents($root.'/superfecta/sources.php');
check('superfecta sources.php shows the description through __()',
    strpos($sp, "preg_replace('/(<a>|<\\/a>)/i', '', __(\$this_source_class->description))") !== false);

/* QA-010 */
$css = file_get_contents($admin.'/assets/css/mainstyle.css');
check('mainstyle.css: #footer is anchored to the left edge of #page',
    preg_match('/#footer\s*\{[^}]*position:\s*absolute;[^}]*\bleft:\s*0;[^}]*\}/s', $css) === 1);
check('mainstyle.css: #footer keeps width 100% and bottom 0 (previous layout)',
    preg_match('/#footer\s*\{[^}]*bottom:\s*0;[^}]*width:\s*100%;[^}]*\}/s', $css) === 1);

/* QA-013 */
foreach (array('iaxsettings', 'sipsettings') as $mod) {
    $raw = file_get_contents("$root/$mod/i18n/es_ES/LC_MESSAGES/$mod.po");
    check("$mod.po (es_ES): no «Enalce» typo", strpos($raw, 'Enalce') === false);
}
$iax = es_po('iaxsettings');
check('iaxsettings.po: «Bind Port» reads «Puerto de Enlace»', isset($iax['Bind Port']) && $iax['Bind Port'] === 'Puerto de Enlace',
    isset($iax['Bind Port']) ? $iax['Bind Port'] : '(missing)');

/* QA-014 */
$util = file_get_contents($admin.'/libraries/utility.functions.php');
check('source offer link text is Spanish only', strpos($util, "'Código fuente</a>'") !== false && strpos($util, 'Source code') === false);
$footer = file_get_contents($admin.'/views/footer_content.php');
check('footer: the license line and the source offer show the same version',
    strpos($footer, '$shown_version = tlaniapbx_package_version();') !== false
    && strpos($footer, "__('TlaniaPBX') . ' ' . \$shown_version . ' ' . __('is licensed under the')") !== false
    && strpos($footer, 'tlaniapbx_source_offer_html($shown_version)') !== false);
check('footer: the cache-busting tag still uses the framework version', strpos($footer, "\$version_tag = '?load_version=' . urlencode(\$version);") !== false);

/* QA-015 */
$cdb = file_get_contents($root.'/customerdb/page.customerdb.php');
check('customerdb: the submit button is translated', strpos($cdb, 'Value="Submit Changes"') === false
    && strpos($cdb, "<?php echo __('Submit Changes'); ?>") !== false);
check('customerdb.po translates «Submit Changes»', tr_ok(es_po('customerdb'), 'Submit Changes'));
$mx = array('AGU', 'BCN', 'BCS', 'CAM', 'CHP', 'CHH', 'CMX', 'COA', 'COL', 'DUR', 'GUA', 'GRO', 'HID', 'JAL', 'MEX', 'MIC',
            'MOR', 'NAY', 'NLE', 'OAX', 'PUE', 'QUE', 'ROO', 'SLP', 'SIN', 'SON', 'TAB', 'TAM', 'TLA', 'VER', 'YUC', 'ZAC');
$missing = array_filter($mx, function ($c) use ($cdb) { return strpos($cdb, "'$c'") === false; });
check('customerdb: the state list has the 32 Mexican states (ISO 3166-2:MX codes)', !$missing, implode(' ', $missing));
check('customerdb: the Mexican states come before the US/Australian codes', strpos($cdb, "'AGU'") !== false && strpos($cdb, "'AGU'") < strpos($cdb, "'AL'"));
check('customerdb: existing US/Australian codes stay selectable', strpos($cdb, "'TX'") !== false && strpos($cdb, "'NSW'") !== false);
check('customerdb: a new customer still starts with N/A', strpos($cdb, '$state=($extdisplay ? $state : "N/A");') !== false);

/* QA-016 */
foreach (array('daynight/page.daynight.php', 'dynroute/page.dynroute.php') as $f) {
    $src = file_get_contents("$root/$f");
    check("$f: the hidden submit button has no English value «save»", strpos($src, 'value="save"') === false);
}
$dyn = file_get_contents($root.'/dynroute/page.dynroute.php');
check('dynroute: no literal «choose...» option', strpos($dyn, '>choose...<') === false && strpos($dyn, "__('choose...')") !== false);
check('dynroute: the hidden submit still marks the form as saved', strpos($dyn, "onclick=\"this.form.submited='save';\"") !== false);
$dpo = es_po('dynroute');
check('dynroute.po translates «choose...» and «Asterisk variable»', tr_ok($dpo, 'choose...') && tr_ok($dpo, 'Asterisk variable'));
$cpo = es_po('cidlookup');
foreach (array('Internal', 'CallerID Name', 'CDR userfield') as $id) check("cidlookup.po translates «{$id}»", tr_ok($cpo, $id));
$ai = file_get_contents($root.'/asteriskinfo/page.asteriskinfo.php');
check('asteriskinfo: an empty «No objects found.» answer is translated', strpos($ai, "__('No objects found.')") !== false);
check('asteriskinfo.po translates «No objects found.»', tr_ok(es_po('asteriskinfo'), 'No objects found.'));

/* QA-017 */
$ccf = file_get_contents($root.'/customcontexts/functions.inc.php');
$ccp = file_get_contents($root.'/customcontexts/page.customcontextsadmin.php');
check('customcontexts: the class list translates the stored description', strpos($ccp, '__((string)$context[1])') !== false);
check('customcontexts: the edit page translates the stored description', strpos($ccf, '$description = __((string)$savedcontext[1]);') !== false);
$ccpo = es_po('customcontexts');
foreach (array('Default Internal Context', 'Internal Dialplan', 'Outbound Routes') as $id) check("customcontexts.po translates «{$id}»", tr_ok($ccpo, $id));

/* QA-020 */
$px = simplexml_load_file($root.'/phpinfo/module.xml');
check('phpinfo module.xml: no <menuitems>, so no menu entry and no display=phpinfo page', $px !== false && !isset($px->menuitems));
check('phpinfo module.xml: version bumped so upgrades reinstall it without the menu entry',
    $px !== false && version_compare((string)$px->version, '2.12.0.0', '>'), $px !== false ? (string)$px->version : '');
$links = array();
foreach (array_merge(glob($root.'/*/*.php') ?: array(), glob($root.'/*/views/*.php') ?: array(), glob($admin.'/views/*.php') ?: array()) as $f) {
    if (strpos($f, $root.'/tests/') === 0) continue;
    if (strpos(file_get_contents($f), 'display=phpinfo') !== false) $links[] = substr($f, strlen($root) + 1);
}
check('no PBX page links to display=phpinfo', !$links, implode(' ', $links));
$cfg = file_get_contents($admin.'/config.php');
check('config.php still answers noaccess for a display without a menu item (previous behavior)',
    strpos($cfg, "if (\$cur_menuitem === null && !in_array(\$display, array('noauth', 'badrefer','noaccess',''))) {") !== false);

/* QA-021 */
$fax = file_get_contents($root.'/fax/assets/js/fax.js');
check('fax.js: no deprecated .click(fn) shorthand', strpos($fax, '.click(') === false);
check('fax.js: the click handler is bound with .on()', strpos($fax, "\$('#system_instance').on('click', function(){") !== false);

echo $fails === 0 ? "RESULT: all passed\n" : "RESULT: $fails failed\n";
exit($fails === 0 ? 0 : 1);
