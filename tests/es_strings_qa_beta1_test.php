<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Textos en español de /admin señalados en la QA de beta.1:
 *  - NEW-02: ninguna traducción es_ES cierra una pregunta con «?» sin abrirla con «¿» (se ignoran las URL y el
 *    marcado HTML); el nombre del producto anterior no aparece mal escrito en las traducciones.
 *  - NEW-05: «Módulo de Grupo de extensions» (ringgroups); las opciones de las listas de Configuración avanzada
 *    y la prioridad de códecs de Ajustes IAX muestran un texto en español, sin cambiar el valor que se guarda.
 *  - PBZ-019: el pie de Trunk Balance traduce también el nombre de la organización enlazada.
 *  - Guía, cap. 08: la etiqueta «Qualify Frequency» de las troncales PJSIP decía «Frecunecia Qualify»; ningún
 *    catálogo es_ES repite esa errata ni «Enalce» (por «Enlace»).
 *  - PBZ-030: las ayudas de PHPAGI («Nombre de este server.») y de Conjuntos de PIN («registrarel PIN») tenían
 *    erratas; se corrigen también otras erratas claras de esos dos catálogos.
 *  - T3-33: Detección de contraseñas débiles mostraba «La contraseña tiene digitos consecutivosa» (sin tilde y con
 *    el carácter repetido pegado, porque la traducción perdía el espacio final del msgid); se corrigen también las
 *    demás erratas del catálogo weakpasswords.
 *
 * Uso: php tests/es_strings_qa_beta1_test.php   (exit 1 ante cualquier FAIL)
 */
$fails = 0;
function check($name, $ok, $detail = '') { global $fails; echo ($ok ? 'PASS' : 'FAIL').": $name".($ok || $detail === '' ? '' : " -- $detail")."\n"; if (!$ok) $fails++; }

function po_entries($file)
{
    $out = array(); $id = null; $str = null; $mode = '';
    $flush = function () use (&$out, &$id, &$str) { if ($id !== null && $id !== '' && $str !== null) $out[$id] = $str; $id = null; $str = null; };
    foreach (file($file, FILE_IGNORE_NEW_LINES) as $line) {
        if (preg_match('/^msgid "(.*)"$/', $line, $m)) { $flush(); $id = stripcslashes($m[1]); $mode = 'id'; }
        elseif (preg_match('/^msgstr(?:\[\d+\])? "(.*)"$/', $line, $m)) { $str = stripcslashes($m[1]); $mode = 'str'; }
        elseif (preg_match('/^"(.*)"$/', $line, $m)) { if ($mode === 'id') $id .= stripcslashes($m[1]); elseif ($mode === 'str') $str .= stripcslashes($m[1]); }
        else { $mode = ''; }
    }
    $flush();
    return $out;
}
$root = dirname(__DIR__);
$catalogs = array_merge(glob("$root/*/i18n/es_ES/LC_MESSAGES/*.po"), glob("$root/framework/amp_conf/htdocs/admin/i18n/es_ES/LC_MESSAGES/*.po"));
check('es_ES catalogs found', count($catalogs) > 50, (string)count($catalogs));

/* NEW-02: cada «?» necesita un «¿» abierto antes */
function unopened_question($s)
{
    $s = preg_replace('/\S*\?\S*=\S*/u', '', $s);   // URL con parámetros
    $s = preg_replace('/<[^>]*>/u', '', $s);        // marcado HTML
    $open = 0;
    foreach (preg_split('//u', $s, -1, PREG_SPLIT_NO_EMPTY) as $ch) {
        if ($ch === '¿') { $open++; }
        elseif ($ch === '?') { if ($open === 0) return true; $open--; }
    }
    return false;
}
check('the checker accepts «¿Desea continuar?»', !unopened_question('¿Desea continuar?'));
check('the checker rejects «Registrar en CDR?:»', unopened_question('Registrar en CDR?:'));
check('the checker ignores a URL with a query string', !unopened_question('Abra config.php?display=x para verlo'));
$brand = 'Isa'.'belPBX';
$badq = array(); $badb = array();
foreach ($catalogs as $f) {
    foreach (po_entries($f) as $id => $str) {
        $rel = substr($f, strlen($root) + 1);
        if ($str !== '' && unopened_question($str)) { $badq[] = "$rel: $str"; }
        if (stripos($str, $brand) !== false) { $badb[] = "$rel: $str"; }
    }
}
check('no es_ES translation has a «?» without its «¿»', !$badq, implode("\n  ", $badq));
check('no es_ES translation names the previous product', !$badb, implode("\n  ", $badb));

/* NEW-05: ringgroups */
$rg = po_entries("$root/ringgroups/i18n/es_ES/LC_MESSAGES/ringgroups.po");
check('ringgroups: «Ring Group Module» is fully Spanish', isset($rg['Ring Group Module']) && $rg['Ring Group Module'] === 'Módulo de Grupo de extensiones',
    isset($rg['Ring Group Module']) ? $rg['Ring Group Module'] : 'missing');

/* NEW-05: Configuración avanzada, opciones de las listas */
$amp = po_entries("$root/framework/amp_conf/htdocs/admin/i18n/es_ES/LC_MESSAGES/amp.po");
$adv = file_get_contents("$root/core/page.advancedsettings.php");
$ok = preg_match('/function advancedsettings_option_label\s*\(.*?\n\}/s', $adv, $m) === 1;
check('core/page.advancedsettings.php defines advancedsettings_option_label()', $ok);
if ($ok) {
    if (!function_exists('__')) { function __($s) { return 'T['.$s.']'; } }
    eval($m[0]);
    check('yes is shown translated without the keyword', advancedsettings_option_label('yes') === 'T[yes]');
    check('extensions shows the translated text and keeps the keyword', advancedsettings_option_label('extensions') === 'T[extensions] (extensions)');
    check('FILE shows the translated text and keeps the keyword', advancedsettings_option_label('FILE') === 'T[file] (FILE)');
    check('disabled shows the translated text and keeps the keyword', advancedsettings_option_label('disabled') === 'T[disabled] (disabled)');
    check('a number is shown as it is', advancedsettings_option_label('30') === '30');
    check('a codec name is shown as it is', advancedsettings_option_label('g729') === 'g729');
    check('a log level is shown as it is', advancedsettings_option_label('LOG_DEBUG') === 'LOG_DEBUG');
    check('the label is HTML-escaped', advancedsettings_option_label('<b>') === '&lt;b&gt;');
    preg_match_all("/__\\('([^']+)'\\)/", $m[0], $ids);
    $missing = array();
    foreach ($ids[1] as $id) {
        if (!isset($amp[$id]) || $amp[$id] === '' || ($amp[$id] === $id && !in_array($id, array('no'), true))) { $missing[] = $id; }
    }
    check('amp.po translates every option label', $ids[1] && !$missing, implode(', ', $missing));
}
check('the select keeps the raw value and shows the label',
    strpos($adv, "echo '<option value=\"'.\$o.'\"'.\$selected.'>'.advancedsettings_option_label(\$o).'</option>';") !== false);

/* NEW-05: Ajustes IAX, prioridad de códecs */
$iax = file_get_contents("$root/iaxsettings/page.iaxsettings.php");
$iaxpo = po_entries("$root/iaxsettings/i18n/es_ES/LC_MESSAGES/iaxsettings.po");
foreach (array('host', 'caller', 'disabled', 'regonly') as $v) {
    check("iaxsettings: codec priority «{$v}» keeps its value and shows a translated label",
        strpos($iax, "array('value'=>'$v','text'=>__('$v').' ($v)')") !== false);
    check("iaxsettings.po translates «{$v}»", isset($iaxpo[$v]) && $iaxpo[$v] !== '' && $iaxpo[$v] !== $v);
}

/* PBZ-019: pie de Trunk Balance */
$tb = file_get_contents("$root/trunkbalance/page.trunkbalance.php");
$tbpo = po_entries("$root/trunkbalance/i18n/es_ES/LC_MESSAGES/trunkbalance.po");
check('trunkbalance: the linked organization name goes through __()', strpos($tb, "__('PBX Open Source Software Alliance')") !== false);
check('trunkbalance.po translates the organization name',
    isset($tbpo['PBX Open Source Software Alliance']) && strpos($tbpo['PBX Open Source Software Alliance'], 'Software Alliance') === false);
check('trunkbalance: the footer sentence is still translated',
    isset($tbpo['Trunk Balance module version %s is maintained by the developer community at the %s']));

/* Guía, cap. 08: erratas en etiquetas de troncales y ajustes */
check('amp.po: «Qualify Frequency» -> «Frecuencia Qualify»', isset($amp['Qualify Frequency']) && $amp['Qualify Frequency'] === 'Frecuencia Qualify',
    isset($amp['Qualify Frequency']) ? $amp['Qualify Frequency'] : 'missing');
$typos = array();
foreach ($catalogs as $f) {
    foreach (po_entries($f) as $id => $str) {
        if (preg_match('/Frecunecia|Enalce/u', $str)) { $typos[] = substr($f, strlen($root) + 1).": $str"; }
    }
}
check('no es_ES translation has «Frecunecia» or «Enalce»', !$typos, implode("\n  ", $typos));
check('amp.po: «From Domain» is still «Dominio de origen»', isset($amp['From Domain']) && $amp['From Domain'] === 'Dominio de origen');

/* PBZ-030: erratas en las ayudas de PHPAGI y de Conjuntos de PIN */
$agi = po_entries("$root/phpagiconf/i18n/es_ES/LC_MESSAGES/phpagiconf.po");
$pin = po_entries("$root/pinsets/i18n/es_ES/LC_MESSAGES/pinsets.po");
$expect = array(
    array('phpagiconf', $agi, 'Hostname of this server.', 'Nombre de este servidor.'),
    array('phpagiconf', $agi, 'Error writing the phpagi.conf file.', 'Error al escribir el archivo phpagi.conf.'),
    array('phpagiconf', $agi, 'PHPAGI Config', 'Configuración PHPAGI'),
    array('pinsets', $pin, 'Select this box if you would like to record the PIN in the call detail records when used',
        'Marque el casillero si desea registrar el PIN en el CDR'),
    array('pinsets', $pin, 'Optional: Select a PIN set to use. If using this option, leave the Route Password field blank.',
        'Opcional: Elija un PIN a utilizar. Si utiliza esta opción, deje el campo Contraseña de la ruta en blanco'),
    array('pinsets', $pin, 'Allow creation of lists of PINs (numbers for passwords) that can be used by other modules (eg, trunks).',
        'Permite la creación de lista de PIN que podrán ser usados en otros módulos, como ser troncales'),
);
foreach ($expect as $e) {
    list($mod, $po, $id, $want) = $e;
    check("$mod: «{$id}» -> «{$want}»", isset($po[$id]) && $po[$id] === $want, isset($po[$id]) ? $po[$id] : 'missing');
}
check('phpagiconf: «Hostname of the server» is still «Nombre del servidor»',
    isset($agi['Hostname of the server']) && $agi['Hostname of the server'] === 'Nombre del servidor');
check('pinsets: «Record In CDR?:» is still «¿Registrar en el CDR?:»',
    isset($pin['Record In CDR?:']) && $pin['Record In CDR?:'] === '¿Registrar en el CDR?:');

/* T3-33: mensajes de Detección de contraseñas débiles */
$wp = po_entries("$root/weakpasswords/i18n/es_ES/LC_MESSAGES/weakpasswords.po");
$wpc = file_get_contents("$root/weakpasswords/functions.inc.php");
check('weakpasswords: the repeated character is appended to the translated message',
    strpos($wpc, '__("Secret has consecutive digit ").$regs[1]') !== false);
$id = 'Secret has consecutive digit ';
check('weakpasswords: «Secret has consecutive digit » + «a» reads «La contraseña tiene dígitos consecutivos: a»',
    isset($wp[$id]) && $wp[$id].'a' === 'La contraseña tiene dígitos consecutivos: a', isset($wp[$id]) ? $wp[$id].'a' : 'missing');
$expect = array(
    'Secret has sequential digits' => 'La contraseña tiene dígitos en secuencia',
    'Secret same as device' => 'La contraseña es igual al dispositivo',
    'extensions/trunks have weak secrets' => 'extensiones/troncales tienen contraseñas débiles',
);
foreach ($expect as $id => $want) {
    check("weakpasswords: «{$id}» -> «{$want}»", isset($wp[$id]) && $wp[$id] === $want, isset($wp[$id]) ? $wp[$id] : 'missing');
}
$bad = array();
foreach ($wp as $id => $str) { if (preg_match('/\bdigitos\b|dipositivo/u', $str)) { $bad[] = $str; } }
check('weakpasswords: no translation has «digitos» or «dipositivo»', !$bad, implode("\n  ", $bad));
check('weakpasswords: «extension/trunk has weak secret» is still singular',
    isset($wp['extension/trunk has weak secret']) && $wp['extension/trunk has weak secret'] === 'extensión/troncal tiene una contraseña débil');
check('weakpasswords: «Secret is empty» is still «La contraseña está vacía»',
    isset($wp['Secret is empty']) && $wp['Secret is empty'] === 'La contraseña está vacía');

echo $fails === 0 ? "RESULT: all passed\n" : "RESULT: $fails failed\n";
exit($fails === 0 ? 0 : 1);
