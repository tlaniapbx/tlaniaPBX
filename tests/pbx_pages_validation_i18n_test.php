<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Textos en inglés de la segunda ronda de QA (2026-12-04) en las páginas PBX (/admin):
 * - NUEVA-2: avisos de validación en inglés en callback, callrecording, customcontexts, customcontextsadmin,
 *   dialplaninjection, dynamicfeatures, tts y ttsadmin. callback y customcontexts escribían el aviso como
 *   literal sin __(); los demás ya pasaban por __() y solo faltaba la traducción en el catálogo es_ES.
 * - NUEVA-4: el pie de Trunk Balance («... is maintained by the developer community ...») no pasaba por __();
 *   el nombre «TlaniaPBX Localization Updates» de fw_langpacks no tenía traducción (el módulo no trae
 *   catálogo es_ES; page.modules.php recurre a amp.po) y «DUNDi Lookup Registry» la tenía vacía.
 * - REGRESIÓN-5: los nombres de las fuentes de CID Superfecta salían del nombre de archivo sin traducir;
 *   ahora pasan por __() y los nombres descriptivos («Send to ...», «Abandon lookup», ...) tienen traducción.
 *   Los nombres de producto o de servicio (Can411, Telco Data, Say No To 0870 UK, ...) se quedan igual.
 *
 * Usage: php tests/pbx_pages_validation_i18n_test.php   (exit 1 on any FAIL)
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
        else { $mode = ''; }
    }
    $flush();
    return $out;
}
$root = dirname(__DIR__);
$amp  = po_entries($root.'/framework/amp_conf/htdocs/admin/i18n/es_ES/LC_MESSAGES/amp.po');
function es_po($mod) { global $root; $f = "$root/$mod/i18n/es_ES/LC_MESSAGES/$mod.po"; return is_file($f) ? po_entries($f) : array(); }
function tr_ok($po, $id) { return isset($po[$id]) && $po[$id] !== '' && $po[$id] !== $id; }
// __() busca en el catálogo del módulo y luego en amp.po (gettextinc.php); modgettext::_ hace lo mismo
function tr_mod_or_amp($mod, $id) { global $amp; return tr_ok(es_po($mod), $id) || tr_ok($amp, $id); }
function src($rel) { global $root; return file_get_contents("$root/$rel"); }
function q($s) { return preg_quote($s, '/'); }
function wrapped($code, $msg) { return preg_match('/__\(\s*([\'"])'.q($msg).'\1\s*\)/', $code) === 1; }
function bare($code, $msg) { return preg_match('/(?<!__\()([\'"])'.q($msg).'\1/', $code) === 1; }

/* NUEVA-2 */
$cases = array(
    // módulo del catálogo, archivo, aviso
    array('callback', 'callback/page.callback.php', 'Please enter a valid Description'),
    array('callrecording', 'callrecording/page.callrecording.php', 'Invalid description specified'),
    array('customcontexts', 'customcontexts/functions.inc.php', 'Class may not be left blank and must contain only letters, numbers and a few select characters!'),
    array('customcontexts', 'customcontexts/functions.inc.php', 'Description may not be left blank and may not contain quotes, backslashes or the < and > signs'),
    array('dialplaninjection', 'dialplaninjection/functions.inc.php', 'Description must be alpha-numeric and may not be left blank!'),
    array('dynamicfeatures', 'dynamicfeatures/page.dynamicfeatures.php', 'Invalid name specified'),
    array('tts', 'tts/page.tts.php', 'Invalid description specified'),
    array('tts', 'tts/page.ttsadmin.php', 'Invalid description specified'),
);
foreach ($cases as $c) {
    list($mod, $file, $msg) = $c;
    $code = src($file);
    check("$file: «{$msg}» goes through __()", wrapped($code, $msg));
    check("$file: «{$msg}» never appears as a bare literal", !bare($code, $msg));
    check("$mod catalog (or amp.po) translates «{$msg}»", tr_mod_or_amp($mod, $msg));
}
// customcontexts: los dos formularios (customcontexts y customcontextsadmin) usan el aviso traducido
check('customcontexts/functions.inc.php: both config pages translate the class message',
    substr_count(src('customcontexts/functions.inc.php'), "__('Class may not be left blank and must contain only letters, numbers and a few select characters!')") === 2);

/* NUEVA-4 */
$tb = src('trunkbalance/page.trunkbalance.php');
check('trunkbalance: the footer sentence is not hard-coded in English', strpos($tb, 'is maintained by the developer community') === false
    || preg_match('/__\(\s*([\'"])[^\'"]*is maintained by the developer community/', $tb) === 1);
$foot = 'Trunk Balance module version %s is maintained by the developer community at the %s';
check('trunkbalance: the footer goes through __() with sprintf', strpos($tb, "sprintf(__('$foot')") !== false);
check('trunkbalance.po translates the footer', tr_ok(es_po('trunkbalance'), $foot)
    && substr_count(es_po('trunkbalance')[$foot] ?? '', '%s') === 2);
foreach (array('dundicheck' => 'DUNDi Lookup Registry', 'fw_langpacks' => 'TlaniaPBX Localization Updates') as $mod => $name) {
    check("$mod/module.xml name is still «{$name}»", strpos(src("$mod/module.xml"), "<name>$name</name>") !== false);
    check("module name «{$name}» is translated ($mod catalog or amp.po)", tr_mod_or_amp($mod, $name));
}
check('page.modules.php still shows the name through modgettext::_ (module domain, then amp)',
    strpos(src('framework/amp_conf/htdocs/admin/page.modules.php'), "\$name_text = modgettext::_(\$modules[\$name]['name'], \$loc_domain);") !== false);

/* REGRESIÓN-5 */
$sp = src('superfecta/sources.php');
check('superfecta sources.php: the source name goes through __()',
    strpos($sp, "\$tpl_sources[\$j]['pretty_source_name'] = __(str_replace(\"_\", \" \", \$this_source_name));") !== false);
check('superfecta sources.php: the internal source name is unchanged (form field names)',
    strpos($sp, "\$tpl_sources[\$j]['source_name'] = \$this_source_name;") !== false);
$sf = es_po('superfecta');
$descriptive = array('Abandon lookup', 'Asterisk Phonebook', 'FOP2 Phonebook', 'Regular Expressions 1', 'Superfecta Cache',
    'Trunk Provided', 'TlaniaPBX User Mgr', 'Send to Dreambox', 'Send to Growl', 'Send to MythTV', 'Send to NeutrinoHD',
    'Send to NotifyMyAndroid', 'Send to PushBullet', 'Send to Soundbridge', 'Send to Squeezebox Server', 'Send to URL',
    'Send to Winunciator', 'Send to XBMC', 'Send to YAC', 'Send to email');
foreach ($descriptive as $name) {
    $file = $root.'/superfecta/sources/source-'.str_replace(' ', '_', $name).'.module';
    check("superfecta source «{$name}» exists", is_file($file));
    check("superfecta.po translates «{$name}»", tr_ok($sf, $name));
}
// los nombres de producto se quedan como están, sin entrada que los cambie
foreach (array('Can411', 'Telco Data', 'Say No To 0870 UK') as $name) {
    check("superfecta product name «{$name}» stays untranslated", !tr_ok($sf, $name));
}

echo $fails === 0 ? "RESULT: all passed\n" : "RESULT: $fails failed\n";
exit($fails === 0 ? 0 : 1);
