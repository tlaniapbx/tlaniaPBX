<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * DAHDI (dahdiconfig) proponía el idioma "en" a los canales analógicos y digitales de
 * un sistema nuevo, aunque el idioma por defecto de Asterisk en Tlania es el español
 * (asterisk.conf "defaultlanguage = es"). El valor por defecto pasa a "es" en los dos
 * lugares donde nace: la instalación del módulo (install.php siembra dahdi_advanced) y la
 * clase dahdi_cards (valor cuando la base no tiene la fila).
 *
 * La prueba ejecuta el install.php real contra una base falsa vacía (instalación nueva) y
 * registra las sentencias; lee el valor por defecto de la clase por reflexión y comprueba que
 * un idioma ya guardado en la base (val o default_val de un sistema existente) se respeta.
 * Uso: php framework/tests/dahdiconfig_default_language_test.php   (exit 1 si falla)
 */
error_reporting(E_ALL);
$fails = 0;
function check($name, $ok, $detail = '')
{
    global $fails;
    echo ($ok ? 'PASS' : 'FAIL').": $name".($ok || $detail === '' ? '' : " -- $detail")."\n";
    if (!$ok) $fails++;
}
define('TLANIAPBX_IS_AUTH', true);
define('DB_FETCHMODE_ASSOC', 2);
function __($s) { return $s; }
function out($s) {}
function outn($s) {}
function die_tlaniapbx($s) { throw new RuntimeException($s); }
class DB { static function IsError($r) { return false; } }

$queries = array();
$rows = array();   // respuesta de sql(..., 'getAll') para read_dahdi_globalsettings
function sql($q, $type = 'query', $mode = null)
{
    global $queries, $rows;
    $queries[] = $q;
    if ($type !== 'getAll') return true;
    if ($q === 'SELECT * FROM dahdi_advanced') {
        // las filas que sembraron los INSERT anteriores de la misma instalación
        $seed = array();
        foreach ($queries as $prev) {
            if (preg_match("/^INSERT INTO dahdi_advanced \\(keyword, default_val\\) VALUES \\('([^']*)', '([^']*)'\\)$/", $prev, $m))
                $seed[] = array('keyword' => $m[1], 'val' => null, 'default_val' => $m[2]);
        }
        return $seed;
    }
    return $rows;
}
// instalación nueva: ninguna tabla ni columna existe todavía
class FakeDb
{
    function getAll($q) { return array(); }
    function query($q) { global $queries; $queries[] = $q; return true; }
    function escapeSimple($s) { return addslashes((string)$s); }
}
// tlaniapbx_conf::create() y los ajustes avanzados que define el módulo
define('CONF_TYPE_BOOL', 'bool');
define('CONF_TYPE_TEXT', 'text');
class tlaniapbx_conf
{
    static function &create() { static $c; $c = $c ?: new tlaniapbx_conf(); return $c; }
    function define_conf_setting($k, $set, $commit = false) {}
    function get_conf_setting($k) { return '/nonexistent/fx30-modules'; }
}
$db = new FakeDb();
$amp_conf = array();
$asterisk_conf = array();

$root = dirname(__DIR__, 2).'/dahdiconfig';
ob_start();
include $root.'/install.php';
ob_end_clean();

// 1. install.php: la fila "language" de dahdi_advanced nace con default_val 'es'
$lang = array();
foreach ($queries as $q) {
    if (preg_match("/INTO dahdi_advanced \\(default_val, keyword\\) VALUES \\('([^']*)', 'language'\\)/", $q, $m)) $lang[] = $m[1];
}
check('install.php siembra el idioma de DAHDI', count($lang) === 1, count($lang).' filas: '.implode(',', $lang));
check("el idioma sembrado es 'es' (como asterisk.conf)", $lang === array('es'), implode(',', $lang));
// PBA-007: la región de tonos de la tarjeta nace en México (decisión del 2026-12-04: «ponlos para mx»);
// lo demás de la siembra no cambia (valores de upstream)
$seeded = implode("\n", $queries);
check("tone_region se siembra 'mx'", strpos($seeded, "VALUES ('mx', 'tone_region')") !== false);
check("tone_region ya no se siembra 'us'", strpos($seeded, "'us', 'tone_region'") === false && strpos($seeded, "('tone_region', 'us')") === false);
check("busydetect sigue sembrado 'yes'", strpos($seeded, "VALUES ('yes', 'busydetect')") !== false);

// 2. la clase: el valor por defecto cuando la base no tiene la fila es 'es'
require $root.'/includes/dahdi_cards.class.php';
$prop = new ReflectionProperty('dahdi_cards', 'globalsettings');
$defaults = $prop->getDefaultValue();
check("dahdi_cards: language por defecto 'es'", ($defaults['language'] ?? null) === 'es', var_export($defaults['language'] ?? null, true));
$sprop = new ReflectionProperty('dahdi_cards', 'systemsettings');
$sdefaults = $sprop->getDefaultValue();
check("dahdi_cards: tone_region por defecto 'mx' (loadzone/defaultzone de system.conf)", ($sdefaults['tone_region'] ?? null) === 'mx', var_export($sdefaults['tone_region'] ?? null, true));

// 3. un sistema existente conserva el idioma guardado (val gana a default_val)
$cards = (new ReflectionClass('dahdi_cards'))->newInstanceWithoutConstructor();
$rows = array(array('keyword' => 'language', 'val' => 'en', 'default_val' => 'es'));
$cards->read_dahdi_globalsettings();
check("un idioma elegido ('en' en val) se respeta", $cards->get_globalsettings('language') === 'en', $cards->get_globalsettings('language'));
$rows = array(array('keyword' => 'language', 'val' => null, 'default_val' => 'en'));
$cards->read_dahdi_globalsettings();
check("el default_val guardado de un sistema existente ('en') se respeta", $cards->get_globalsettings('language') === 'en', $cards->get_globalsettings('language'));

echo $fails ? "FAIL: $fails\n" : "OK\n";
exit($fails ? 1 : 0);
