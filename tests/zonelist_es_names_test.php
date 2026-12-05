<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Guía de capacitación, cap. 11 (Configuración avanzada): la lista de países de «Country Indication Tones»
 * aparecía en inglés. Sale de la tabla indications_zonelist, que core/install.php llena en cada instalación
 * y actualización. Decisión del titular: «si traduce en la db». Esta prueba cubre:
 *  - instalación nueva: los nombres quedan en español y los códigos y tonos no cambian;
 *  - actualización: solo cambian los nombres que siguen en el inglés original; un nombre que el
 *    administrador cambió y una zona propia no se tocan; ejecutarla dos veces no cambia nada;
 *  - indications.conf solo cambia en la línea «description» (los tonos se buscan por el código iso).
 *
 * Usage: php tests/zonelist_es_names_test.php   (exit 1 on any FAIL)
 */
error_reporting(E_ALL);
$fails = 0;
function check($name, $ok, $detail = '') { global $fails; echo ($ok ? 'PASS' : 'FAIL').": $name".($ok || $detail === '' ? '' : " -- $detail")."\n"; if (!$ok) $fails++; }

$repo = dirname(__DIR__);
function __($s) { return $s; }
function die_tlaniapbx($s) { throw new RuntimeException($s); }
function out($s) {}
function outn($s) {}
define('DB_FETCHMODE_ASSOC', 2);
define('CONF_TYPE_FSELECT', 'fselect');
class DB { static function IsError($r) { return false; } }

// Tabla indications_zonelist en memoria: iso => fila (clave primaria `iso`, como en core/install.php)
$table = array();
class FakeDb {
    function prepare($q) { return $q; }
    function executeMultiple($q, $rows) {
        global $table;
        if (stripos($q, 'REPLACE INTO `indications_zonelist`') === false) throw new RuntimeException("unexpected: $q");
        foreach ($rows as $r) $table[$r['iso']] = array('name' => $r['name'], 'iso' => $r['iso'], 'conf' => $r['conf']);
        return true;
    }
    function escapeSimple($s) { return addslashes($s); }
}
function sql($q, $type = 'query', $mode = null) {
    global $table;
    if (stripos($q, 'CREATE TABLE') !== false) return true;
    if (stripos($q, 'FROM `indications_zonelist`') === false) throw new RuntimeException("unexpected: $q");
    $rows = array_values($table);
    if (preg_match("/WHERE `iso` = '([^']*)'/", $q, $m)) $rows = isset($table[$m[1]]) ? array($table[$m[1]]) : array();
    usort($rows, function ($a, $b) { return strcmp($a['name'], $b['name']); });
    return $type === 'getRow' ? ($rows ? $rows[0] : null) : $rows;
}
$defined = array();
class FakeConf { function define_conf_setting($k, $set, $commit = false) { global $defined; $defined[$k] = $set; } }
class notifications {
    static function &create($db) { $n = new notifications(); return $n; }
    function add_error() {} function delete() {}
}

function extract_functions($file, $names) {
    $src = file_get_contents($file);
    $out = '';
    foreach ($names as $name) {
        $start = strpos($src, "function $name(");
        if ($start === false) continue;
        $depth = 0; $i = strpos($src, '{', $start);
        for ($j = $i; $j < strlen($src); $j++) {
            if ($src[$j] === '{') $depth++;
            if ($src[$j] === '}' && --$depth === 0) break;
        }
        $out .= substr($src, $start, $j - $start + 1)."\n";
    }
    return $out;
}
eval(extract_functions($repo.'/core/install.php', array('_core_create_update_tonezones', '_initialize_zonelist', '_zonelist_english_names')));
eval(extract_functions($repo.'/core/functions.inc.php', array('core_indications_get', 'general_generate_indications')));
$db = new FakeDb(); $tlaniapbx_conf = new FakeConf();

function shipped_conf_hash($rows) {
    $m = array(); foreach ($rows as $r) $m[$r['iso']] = $r['conf'];
    ksort($m); return count($m).' '.sha1(serialize($m));
}
function names() { global $table; $n = array(); foreach ($table as $iso => $r) $n[$iso] = $r['name']; return $n; }

// Nombres originales en inglés de algunas zonas (los que trae Issabel 5)
$english = array('mx' => 'Mexico', 'us' => 'United States / North America', 'de' => 'Germany',
    'uk' => 'United Kingdom', 'es' => 'Spain', 'br' => 'Brazil', 'co' => 'Colombia (Republic of)',
    'ru' => 'Russian Federation', 'us-old' => 'United States Circa 1950/ North America', 've' => 'Venezuela / South America');
$spanish = array('mx' => 'México', 'us' => 'Estados Unidos / Norteamérica', 'de' => 'Alemania',
    'uk' => 'Reino Unido', 'es' => 'España', 'br' => 'Brasil', 'co' => 'Colombia', 'ru' => 'Rusia',
    'us-old' => 'Estados Unidos, hacia 1950 / Norteamérica', 've' => 'Venezuela / Sudamérica');

// 1. instalación nueva
_core_create_update_tonezones('mx', false);
// Huella de los 54 códigos iso y sus tonos tal como los traía core/install.php antes de traducir
check('fresh install: the same 54 iso codes and tones', shipped_conf_hash($table) === '54 2c430e5f3760b53135a4d8a748edf13dce355acf', shipped_conf_hash($table));
foreach ($spanish as $iso => $name) check("fresh install: '$iso' is named '$name'", ($table[$iso]['name'] ?? null) === $name, $table[$iso]['name'] ?? 'missing');
$left = array_intersect(names(), $english);
check('fresh install: no English original name is left', !$left, implode(', ', $left));
check('fresh install: Advanced Settings offers the Spanish names by iso',
    ($defined['TONEZONE']['options']['mx'] ?? null) === 'México' && ($defined['TONEZONE']['options']['de'] ?? null) === 'Alemania');

// 2. actualización desde una base con los nombres originales en inglés
$fresh = $table;
$english_all = function_exists('_zonelist_english_names') ? _zonelist_english_names() : array();
check('install.php keeps the 54 English originals for the upgrade', count($english_all) === 54 && !array_diff_key($fresh, $english_all));
$table = array();
foreach ($fresh as $iso => $r) $table[$iso] = array('name' => $english_all[$iso] ?? $r['name'], 'iso' => $iso, 'conf' => $r['conf']);
$table['us']['name'] = 'EE. UU. (oficina matriz)';      // nombre que cambió el administrador
$table['zz'] = array('name' => 'Zona propia', 'iso' => 'zz', 'conf' => "dial = 400\n");  // zona que agregó el administrador

$tmp = sys_get_temp_dir().'/zonelist_es_'.getmypid();
@mkdir($tmp);
$amp_conf = array('ASTETCDIR' => $tmp, 'TONEZONE' => 'mx');
general_generate_indications();
$before_mx = file_get_contents("$tmp/indications.conf");
$amp_conf['TONEZONE'] = 'us';
general_generate_indications();
$before_us = file_get_contents("$tmp/indications.conf");

_core_create_update_tonezones('mx', false);
check("upgrade: English 'Mexico' becomes 'México'", $table['mx']['name'] === 'México', $table['mx']['name']);
check("upgrade: English 'Germany' becomes 'Alemania'", $table['de']['name'] === 'Alemania', $table['de']['name']);
check('upgrade: a name the administrator changed is kept', $table['us']['name'] === 'EE. UU. (oficina matriz)', $table['us']['name']);
check("upgrade: the administrator's own zone is untouched", $table['zz'] === array('name' => 'Zona propia', 'iso' => 'zz', 'conf' => "dial = 400\n"));
check('upgrade: tones and codes unchanged', shipped_conf_hash(array_diff_key($table, array('zz' => 1))) === '54 2c430e5f3760b53135a4d8a748edf13dce355acf');
$expected = $fresh; $expected['us']['name'] = 'EE. UU. (oficina matriz)'; $expected['zz'] = $table['zz'];
check('upgrade: every other row ends as in a fresh install', names() === array_map(function ($r) { return $r['name']; }, $expected));

$once = $table;
_core_create_update_tonezones('mx', false);
check('upgrade: running it twice changes nothing', $table === $once);

// 3. indications.conf: solo cambia la línea «description»
$amp_conf['TONEZONE'] = 'mx';
general_generate_indications();
$after_mx = file_get_contents("$tmp/indications.conf");
check('indications.conf (mx): only the description line changes',
    $after_mx === str_replace("description = Mexico\n", "description = México\n", $before_mx) && $after_mx !== $before_mx);
$amp_conf['TONEZONE'] = 'us';
general_generate_indications();
check('indications.conf (us, renamed by the administrator): byte-identical', file_get_contents("$tmp/indications.conf") === $before_us);
@unlink("$tmp/indications.conf"); @rmdir($tmp);

echo $fails === 0 ? "RESULT: all passed\n" : "RESULT: $fails failed\n";
exit($fails === 0 ? 0 : 1);
