<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Ventana de opciones de las fuentes de CID Superfecta (superfecta/includes/ajax.inc.php, caso
 * «get_options»): el título, las etiquetas, las descripciones, las opciones de las listas y el botón
 * «Submit» salían en inglés porque el formulario se arma en PHP sin pasar por __(). Los nombres de
 * producto o de servicio (Can411, Telco Data, Say No To 0870 UK, ...) se quedan como están.
 *
 * Cada texto visible que declaran los módulos de fuente (source_param) debe tener traducción al español
 * en superfecta.po (o en amp.po, que __() consulta después), salvo los valores técnicos que no se traducen.
 *
 * Uso: php tests/superfecta_options_i18n_test.php   (termina con 1 ante cualquier FAIL)
 */
error_reporting(E_ALL);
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
$sf   = po_entries("$root/superfecta/i18n/es_ES/LC_MESSAGES/superfecta.po");
$amp  = po_entries("$root/framework/amp_conf/htdocs/admin/i18n/es_ES/LC_MESSAGES/amp.po");
function es_ok($id) { global $sf, $amp; foreach (array($sf, $amp) as $po) { if (isset($po[$id]) && $po[$id] !== '' && $po[$id] !== $id) return true; } return false; }

/* el formulario pasa por __() */
$code = file_get_contents("$root/superfecta/includes/ajax.inc.php");
check('ajax.inc.php: the option labels go through the __() wrapper',
    strpos($code, '$tr(str_replace("_", " ", $key))') !== false);
check('ajax.inc.php: the option descriptions go through the __() wrapper', strpos($code, "\$tr(\$data['description'])") !== false);
check('ajax.inc.php: the list options go through the __() wrapper', strpos($code, '$tr($options_l)') !== false);
check('ajax.inc.php: the Submit button goes through __()', strpos($code, "value=\"'.__('Submit').'\"") !== false);
check('ajax.inc.php: the module text domain is used while the form is built',
    strpos($code, "modgettext::push_textdomain('superfecta')") !== false && strpos($code, 'modgettext::pop_textdomain()') !== false);
check('ajax.inc.php: the internal field names are unchanged', strpos($code, 'name="\'.$key.\'"') !== false);

check('ajax.inc.php: an empty text is not sent to __() (it would return the catalog header)',
    strpos($code, "\$text === '' ? '' : __(\$text)") !== false);

/* los textos que declaran los módulos de fuente */
class superfecta_base { function __call($n, $a) { return array(); } static function __callStatic($n, $a) { return array(); } }
class db_stub { function __call($n, $a) { return array(); } }
$db = new db_stub();
$strings = array();
foreach (glob("$root/superfecta/sources/source-*.module") as $f) {
    $n = substr(basename($f, '.module'), 7);
    require_once $f;
    $o = new $n;
    foreach (isset($o->source_param) ? $o->source_param : array() as $key => $d) {
        $strings[] = str_replace('_', ' ', $key);
        if (isset($d['description'])) $strings[] = $d['description'];
        if (isset($d['option'])) foreach ($d['option'] as $label) $strings[] = $label;
    }
}
$strings[] = 'Submit';
$strings = array_unique($strings);
check('source modules declare options', count($strings) > 100, count($strings));

// valores técnicos, nombres de fuente de letra, formatos de número y marcadores que no se traducen
$keep = array('BE', 'IT', 'DK', 'LU', 'AU', 'mysql', 'sqlite', 'aaa', 'Open LDAP', 'Apple Open Directory', 'API',
    '(132) 456-7890', '132-456-7890', '12 34 56 78 90', '132-456-789-0', '49 (1234) 567890',
    'Fixed 8', 'Fixed 16', 'ZurichBold 32', 'ZurichBold 16', 'ZurichLite 16', 'SansSerif 16', 'No', 'Port', 'Normal');
$missing = array();
foreach ($strings as $s) {
    if (trim($s) === '' || in_array($s, $keep, true)) continue;
    if (!es_ok($s)) $missing[] = substr(preg_replace('/\s+/', ' ', $s), 0, 60);
}
check('every source option text has a Spanish translation', count($missing) === 0,
    count($missing).' missing, e.g. '.implode(' | ', array_slice($missing, 0, 5)));

/* no se rompe lo que ya estaba traducido ni los nombres de producto */
check('the translated source descriptions are still there', es_ok('http://www.411.ca - These listings include business and residential data for Canada.'));
foreach (array('Can411', 'Telco Data', 'Say No To 0870 UK') as $name) {
    check("product name «{$name}» stays untranslated", !es_ok($name));
}

echo $fails === 0 ? "RESULT: all passed\n" : "RESULT: $fails failed\n";
exit($fails === 0 ? 0 : 1);
