<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * La central generaba los tonos de Estados Unidos (invitación a marcar, ocupado, timbre) aunque la
 * instalación es para México: los tonos son los de México y la descripción del ajuste explica cómo cambiarlos
 * a los de Estados Unidos u otro país. Esta prueba cubre el ajuste avanzado TONEZONE (indications.conf de Asterisk):
 *  - una instalación nueva nace con "mx" (initial_settings.csv y core/install.php);
 *  - una actualización conserva el valor guardado, sea cual sea (también "us": no se sabe si lo eligió el
 *    administrador), porque define_conf_setting() solo cambia el valor por omisión;
 *  - la descripción explica cómo cambiarlo y está traducida en amp.po.
 * El tono de DAHDI (tone_region) lo cubre framework/tests/dahdiconfig_default_language_test.php.
 *
 * Usage: php tests/tonezone_mx_default_test.php   (exit 1 on any FAIL)
 */
error_reporting(E_ALL);
$fails = 0;
function check($name, $ok, $detail = '') { global $fails; echo ($ok ? 'PASS' : 'FAIL').": $name".($ok || $detail === '' ? '' : " -- $detail")."\n"; if (!$ok) $fails++; }

$repo = dirname(__DIR__);
function __($s) { return $s; }
function die_tlaniapbx($s) { throw new RuntimeException($s); }

// 1. instalación nueva: initial_settings.csv siembra TONEZONE
$tonezone = null;
foreach (file($repo.'/framework/initial_settings.csv') as $line) {
    $row = str_getcsv($line, ',', '"', '\\');
    if (isset($row[1]) && $row[1] === 'TONEZONE') $tonezone = $row;
}
check('initial_settings.csv defines TONEZONE', $tonezone !== null);
check("fresh install: TONEZONE is 'mx'", $tonezone !== null && $tonezone[2] === 'mx', $tonezone ? $tonezone[2] : '');
$zones = $tonezone ? unserialize($tonezone[3]) : array();
check("'mx', 'us', 'es', 'ar' and 'br' are offered", is_array($zones) && !array_diff(array('mx', 'us', 'es', 'ar', 'br'), array_keys($zones)));

// 2. core/install.php: el valor y el valor por omisión con que core define TONEZONE
$core = file_get_contents($repo.'/core/install.php');
check("core/install.php seeds \$globals_convert['TONEZONE'] = 'mx'", strpos($core, "\$globals_convert['TONEZONE'] = 'mx';") !== false);
$defined = array();
class FakeConf { function define_conf_setting($k, $set, $commit = false) { global $defined; $defined[$k] = $set; } }
class FakeDbz { function prepare($q) { return $q; } function executeMultiple($q, $l) { return true; } }
class DB { static function IsError($r) { return false; } }
define('DB_FETCHMODE_ASSOC', 2);
function sql($q, $type = 'query', $mode = null) { return $type === 'getAll' ? array(array('name' => 'Mexico', 'iso' => 'mx'), array('name' => 'United States / North America', 'iso' => 'us')) : true; }
$fn = '';
foreach (array('_core_create_update_tonezones', '_initialize_zonelist', '_zonelist_english_names') as $name) {
    $start = strpos($core, "function $name(");
    $depth = 0; $i = strpos($core, '{', $start);
    for ($j = $i; $j < strlen($core); $j++) {
        if ($core[$j] === '{') $depth++;
        if ($core[$j] === '}' && --$depth === 0) break;
    }
    $fn .= substr($core, $start, $j - $start + 1)."\n";
}
require_once $repo.'/framework/amp_conf/htdocs/admin/libraries/tlaniapbx_conf.class.php';
eval($fn);
$db = new FakeDbz(); $tlaniapbx_conf = new FakeConf();
_core_create_update_tonezones('mx', false);
check("core defines TONEZONE with defaultval 'mx'", ($defined['TONEZONE']['defaultval'] ?? null) === 'mx', var_export($defined['TONEZONE']['defaultval'] ?? null, true));
$desc_core = $defined['TONEZONE']['description'] ?? '';
check('core and initial_settings.csv share the TONEZONE description', $tonezone !== null && $desc_core === $tonezone[5]);
check('the description says how to go back to us', strpos($desc_core, "'us'") !== false);

// 2b. tlaniapbx_conf crea la tabla tlaniapbx_settings sembrándola con SQL/upgradefromfpbx.db antes de leer
// initial_settings.csv; como define_conf_setting() conserva el valor guardado, esa semilla decide el valor real
$seed = file_get_contents($repo.'/framework/SQL/upgradefromfpbx.db');
preg_match("/^INSERT INTO `tlaniapbx_settings` VALUES \\('TONEZONE','([^']*)','Country Indication Tones',0,'((?:[^'\\\\]|\\\\.)*)','fselect','(?:[^'\\\\]|\\\\.)*','([^']*)',/m", $seed, $m);
check("fresh install: upgradefromfpbx.db seeds TONEZONE 'mx' with default 'mx'", ($m[1] ?? '') === 'mx' && ($m[3] ?? '') === 'mx',
    isset($m[1]) ? "value {$m[1]}, default {$m[3]}" : 'row not found');
check('upgradefromfpbx.db shares the TONEZONE description', isset($m[2]) && stripslashes($m[2]) === $desc_core);

// 3. actualización: define_conf_setting() conserva el valor guardado y solo cambia el valor por omisión
$rc = new ReflectionClass('tlaniapbx_conf');
foreach (array('ar', 'us') as $saved) {
    $conf = $rc->newInstanceWithoutConstructor();
    $store = $rc->getProperty('db_conf_store');
    $store->setValue($conf, array('TONEZONE' => array(
        'keyword' => 'TONEZONE', 'value' => $saved, 'name' => 'Country Indication Tones', 'level' => 0,
        'description' => 'old', 'type' => CONF_TYPE_FSELECT, 'options' => serialize($zones), 'defaultval' => 'us',
        'readonly' => 0, 'hidden' => 0, 'category' => 'Dialplan and Operational', 'module' => '', 'emptyok' => 0,
        'sortorder' => 0, 'modified' => false)));
    $set = $defined['TONEZONE']; $set['options'] = $zones;
    $conf->define_conf_setting('TONEZONE', $set, false);
    $after = $store->getValue($conf)['TONEZONE'];
    check("upgrade: a saved TONEZONE '$saved' is kept", $after['value'] === $saved, $after['value']);
    check("upgrade: the default becomes 'mx' (saved '$saved')", $after['defaultval'] === 'mx', $after['defaultval']);
}

// 4. la descripción en español (amp.po) explica cómo cambiarlo
$po = file_get_contents($repo.'/framework/amp_conf/htdocs/admin/i18n/es_ES/LC_MESSAGES/amp.po');
$msgid = 'msgid "'.addcslashes($desc_core, '"\\').'"';
check('amp.po translates the TONEZONE description', $desc_core !== '' && strpos($po, $msgid."\nmsgstr \"") !== false);
$pos = strpos($po, $msgid);
$msgstr = $pos === false ? '' : substr($po, $pos + strlen($msgid), 1200);
check('the Spanish description names México, us and Configuración avanzada',
    strpos($msgstr, 'México') !== false && strpos($msgstr, "'us'") !== false && strpos($msgstr, 'Configuración avanzada') !== false);

echo $fails === 0 ? "RESULT: all passed\n" : "RESULT: $fails failed\n";
exit($fails === 0 ? 0 : 1);
