<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * La página de DAHDI muestra avisos nuevos (rechazo o fallo del helper de root, DAHDICFG,
 * MODPROBESKIP, el aviso de propiedad "chown root:root" y la sugerencia de una casilla de módulo que
 * solo root puede habilitar). Cada msgid literal que la página pasa a __() o _() en los archivos
 * siguientes debe estar en la plantilla (.pot) del módulo y traducido en el catálogo en español,
 * con las mismas conversiones de printf en el mismo orden y con las rutas y los comandos del msgid
 * sin traducir. El catálogo en español debe compilar con "msgfmt -c" (el paquete lo compila al instalar).
 *
 * Uso: php tests/dahdiconfig_i18n_test.php   (termina con código 1 si hay algún FAIL)
 */
error_reporting(E_ALL);
$fails = 0;
function check($name, $ok, $detail = '')
{
    global $fails;
    echo ($ok ? 'PASS' : 'FAIL').": $name".($ok || $detail === '' ? '' : " -- $detail")."\n";
    if (!$ok) $fails++;
}

$root = dirname(__DIR__).'/dahdiconfig';
$files = array('includes/dahdi_cards.class.php', 'views/dahdi_modules_settings.php');
// msgids de los avisos nuevos usados fuera de los archivos anteriores (el aviso SANGOMA de sangoma.module)
$extra = array('The Tlania privileged helper (tlania-system) refused or failed: %s');
$pot = "$root/i18n/dahdiconfig.pot";
$es = "$root/i18n/es_ES/LC_MESSAGES/dahdiconfig.po";

function po_unquote($s)
{
    return stripcslashes(substr($s, 1, -1));
}

/* msgid => msgstr de un archivo .po/.pot (entradas en singular) */
function po_entries($file)
{
    $out = array(); $cur = NULL; $id = NULL; $str = '';
    $flush = function () use (&$out, &$id, &$str) {
        if ($id !== NULL && $id !== '') $out[$id] = $str;
        $id = NULL; $str = '';
    };
    foreach (file($file) as $l) {
        $l = trim($l);
        if ($l === '' || $l[0] === '#') continue;
        if (preg_match('/^msgid\s+(".*")$/', $l, $m)) { $flush(); $cur = 'id'; $id = po_unquote($m[1]); }
        elseif (preg_match('/^msgstr\s+(".*")$/', $l, $m)) { $cur = 'str'; $str = po_unquote($m[1]); }
        elseif (preg_match('/^msg(id_plural|str\[\d+\])\s/', $l)) { $cur = NULL; }
        elseif ($l[0] === '"' && $cur === 'id') $id .= po_unquote($l);
        elseif ($l[0] === '"' && $cur === 'str') $str .= po_unquote($l);
    }
    $flush();
    return $out;
}

/* msgids literales pasados a __('...') / _("...") */
function source_msgids($src)
{
    preg_match_all('/(?<![A-Za-z0-9_>:$])_{1,2}\(\s*(\'(?:[^\'\\\\]|\\\\.)*\'|"(?:[^"\\\\]|\\\\.)*")\s*\)/', $src, $m);
    $ids = array();
    foreach ($m[1] as $lit) {
        $ids[] = $lit[0] === "'" ? str_replace(array("\\'", '\\\\'), array("'", '\\'), substr($lit, 1, -1))
            : stripcslashes(substr($lit, 1, -1));
    }
    return $ids;
}

function conversions($s)
{
    preg_match_all('/%(?:\d+\$)?[-+ 0]*\d*(?:\.\d+)?[bcdeEfFgGosuxX%]/', $s, $m);
    return array_values(array_filter($m[0], function ($c) { return $c !== '%%'; }));
}

$potE = po_entries($pot);
$esE = po_entries($es);

$ids = $extra;
foreach ($files as $f) {
    $ids = array_merge($ids, source_msgids(file_get_contents("$root/$f")));
}
$ids = array_values(array_unique($ids));
check('found the msgids of the DAHDI page', count($ids) >= 10, count($ids).' msgids');

/* los avisos nuevos están envueltos para traducción */
$class = file_get_contents("$root/includes/dahdi_cards.class.php");
$view = file_get_contents("$root/views/dahdi_modules_settings.php");
foreach (array(
    array($class, "Unable to apply the DAHDi configuration (dahdi_cfg)"),
    array($class, "Some DAHDi module options were not saved"),
    array($class, "The Tlania privileged helper (tlania-system) refused or failed: %s"),
    array($class, "As root, run 'chown root:root %s'"),
    array($view, "Not a known DAHDi driver: only root can enable it in /etc/dahdi/modules"),
) as $w) {
    check("wrapped for translation: $w[1]", (bool)preg_match('/_{1,2}\(\s*["\'][^"\']*'.preg_quote($w[1], '/').'/', $w[0]));
}

foreach ($ids as $id) {
    $short = strlen($id) > 70 ? substr($id, 0, 67).'...' : $id;
    check("pot: $short", array_key_exists($id, $potE));
    $ok = isset($esE[$id]) && $esE[$id] !== '';
    check("es_ES translated: $short", $ok);
    if (!$ok) continue;
    $tr = $esE[$id];
    check("es_ES same printf conversions: $short", conversions($id) === conversions($tr),
        implode(' ', conversions($id)).' vs '.implode(' ', conversions($tr)));
    // las rutas y los comandos se dejan tal cual
    preg_match_all('#(/[a-z][A-Za-z0-9_./-]*|chown root:root|tlania-system|dahdi_cfg|amportal chown)#', $id, $m);
    foreach (array_unique($m[1]) as $lit) {
        $lit = rtrim($lit, '.');
        check("es_ES keeps '$lit': $short", strpos($tr, $lit) !== FALSE, $tr);
    }
}

/* el catálogo compila (incluye las verificaciones de formato) */
$msgfmt = trim((string)shell_exec('command -v msgfmt 2>/dev/null'));
if ($msgfmt === '') {
    echo "SKIP: msgfmt -c (gettext not installed)\n";
} else {
    $mo = tempnam(sys_get_temp_dir(), 'mo');
    exec(escapeshellarg($msgfmt).' -c -o '.escapeshellarg($mo).' '.escapeshellarg($es).' 2>&1', $out, $rc);
    @unlink($mo);
    check('msgfmt -c es_ES/dahdiconfig.po', $rc === 0, implode("\n", $out));
}

echo $fails ? "FAILED: $fails\n" : "OK\n";
exit($fails ? 1 : 0);
