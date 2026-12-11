<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Cobertura en español de más páginas de módulos de tlaniaPBX (Tlania 0.1.0 alpha está dirigido a
 * usuarios de habla hispana): reportes de CDR, ajustes de chan_sip y PJSIP, Google Voice (motif),
 * Follow Me, el directorio de la empresa, la gestión de usuarios, los teléfonos Digium y el
 * inventario; desde la revisión de interfaz del 2026-12-04 (QA-001, QA-016), también CID Superfecta,
 * búsqueda de CallerID, rutas dinámicas, día/noche, clientes, clases de servicio, IAX, información de
 * Asterisk y fax. Mismas reglas que tests/first_pages_i18n_test.php: cada msgid literal que esos
 * archivos pasan a __() o _() debe estar traducido al español. modgettext asocia un módulo a su
 * propio dominio de texto solo cuando el módulo tiene un directorio i18n/es_ES (de lo contrario, a
 * amp.po); cada uno de estos módulos tiene su propio catálogo es_ES, por lo que _() busca solo ahí
 * y __() ahí y luego en amp.po. Un módulo recibe su catálogo es_ES completo de una vez: uno parcial
 * ocultaría las traducciones de amp.po a sus llamadas _(). La traducción conserva las conversiones
 * de printf del msgid en el mismo orden, y cada catálogo compila con "msgfmt -c". Los comentarios
 * PHP se ignoran. Además, en todos los módulos (no solo los de la lista), cada nombre de menú de
 * module.xml <menuitems> debe estar traducido en el catálogo es_ES del módulo o en amp.po, salvo los
 * nombres de producto de $MENU_KEPT.
 *
 * Uso: php tests/modules_i18n_test.php   (termina con código 1 si hay algún FAIL)
 */
error_reporting(E_ALL);
$fails = 0; $checked = 0;
function check($name, $ok, $detail = '')
{
    global $fails;
    if (!$ok) {
        echo "FAIL: $name".($detail === '' ? '' : " -- $detail")."\n";
        $fails++;
    }
}

$top = dirname(__DIR__);
/* módulo => archivos de sus páginas (patrones relativos al módulo) */
$PAGES = array(
    'cdr'           => array('page.cdr.php', 'functions.inc.php', 'cdr_audio.php', 'cdr_play.php'),
    'sipsettings'   => array('page.sipsettings.php', 'page.pjsipsettings.php', 'functions.inc.php', 'natget.html.php'),
    'motif'         => array('page.motif.php', 'functions.inc.php', 'views/*.php'),
    'findmefollow'  => array('page.findmefollow.php', 'functions.inc.php', 'Findmefollow.class.php', 'guimodule.php'),
    'directory'     => array('page.directory.php', 'functions.inc.php'),
    'userman'       => array('page.userman.php', 'functions.inc.php', 'functions.inc/*.php', 'functions.inc/*/*.php',
                             'Userman.class.php', 'views/*.php'),
    'digium_phones' => array('page.digium_phones.php', 'functions.inc.php', 'classes/*.php', 'views/*.php'),
    'inventorydb'   => array('page.inventorydb.php', 'functions.inc.php'),
    'superfecta'    => array('page.superfecta.php', 'functions.inc.php', 'views/*.html'),
    'cidlookup'     => array('page.cidlookup.php', 'functions.inc.php', 'views/*.php'),
    'dynroute'      => array('page.dynroute.php'),
    'daynight'      => array('page.daynight.php'),
    'customerdb'    => array('page.customerdb.php'),
    'customcontexts'=> array('page.customcontexts.php', 'page.customcontextsadmin.php', 'functions.inc.php'),
    'iaxsettings'   => array('page.iaxsettings.php'),
    'asteriskinfo'  => array('page.asteriskinfo.php'),
    'fax'           => array('page.fax.php', 'functions.inc.php'),
    'ttsprompts'    => array('page.ttsprompts.php', 'functions.inc.php', 'lib/*.php'),
);
$amp = "$top/framework/amp_conf/htdocs/admin/i18n/es_ES/LC_MESSAGES/amp.po";
/* nombres de menú que se muestran tal cual en español (nombres de producto) */
$MENU_KEPT = array('QueueMetrics');


function po_unquote($s)
{
    return stripcslashes(substr($s, 1, -1));
}

/* msgid => msgstr de un archivo .po (singular, traducciones no vacías) */
function po_entries($file)
{
    $out = array(); $cur = NULL; $id = NULL; $str = '';
    $flush = function () use (&$out, &$id, &$str) {
        if ($id !== NULL && $id !== '' && $str !== '') $out[$id] = $str;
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

function strip_php_comments($src)
{
    $out = '';
    foreach (token_get_all($src) as $t) {
        if (is_array($t)) {
            if ($t[0] === T_COMMENT || $t[0] === T_DOC_COMMENT) continue;
            $out .= $t[1];
        } else {
            $out .= $t;
        }
    }
    return $out;
}

/* array(función, msgid) por cada __('...') / _("...") con un literal (sin interpolación) */
function source_msgids($src)
{
    preg_match_all('/(?<![A-Za-z0-9_>:$])(_{1,2})\(\s*(\'(?:[^\'\\\\]|\\\\.)*\'|"(?:[^"\\\\$]|\\\\.)*")\s*\)/', $src, $m, PREG_SET_ORDER);
    $ids = array();
    foreach ($m as $x) {
        $lit = $x[2];
        $ids[] = array($x[1], $lit[0] === "'" ? str_replace(array("\\'", '\\\\'), array("'", '\\'), substr($lit, 1, -1))
            : php_dq_unescape(substr($lit, 1, -1)));
    }
    return $ids;
}

/* el valor de un literal PHP entre comillas dobles (sin interpolación): a diferencia de stripcslashes(),
 * un escape desconocido como \' conserva su barra invertida, igual que PHP */
function php_dq_unescape($s)
{
    return preg_replace_callback('/\\\\(?:([0-7]{1,3})|x([0-9A-Fa-f]{1,2})|(.))/s', function ($m) {
        if ($m[1] !== '') return chr(octdec($m[1]) & 255);
        if (isset($m[2]) && $m[2] !== '') return chr(hexdec($m[2]));
        $map = array('n' => "\n", 't' => "\t", 'r' => "\r", 'v' => "\v", 'e' => "\x1b", 'f' => "\f",
                     '\\' => '\\', '$' => '$', '"' => '"');
        return isset($map[$m[3]]) ? $map[$m[3]] : '\\'.$m[3];
    }, $s);
}

function conversions($s)
{
    preg_match_all('/%(?:\d+\$)?[-+ 0]*\d*(?:\.\d+)?[bcdeEfFgGosuxX%]/', $s, $m);
    return array_values(array_filter($m[0], function ($c) { return $c !== '%%'; }));
}

$ampE = po_entries($amp);
$msgfmt = trim((string)shell_exec('command -v msgfmt 2>/dev/null'));
foreach ($PAGES as $mod => $globs) {
    $po = "$top/$mod/i18n/es_ES/LC_MESSAGES/$mod.po";
    check("$mod: Spanish catalog exists", is_file($po));
    if (!is_file($po)) continue;
    $own = po_entries($po);
    $files = array();
    foreach ($globs as $g) $files = array_merge($files, glob("$top/$mod/$g") ?: array());
    check("$mod: page files found", count($files) > 0);
    $seen = array();
    foreach ($files as $f) {
        foreach (source_msgids(strip_php_comments(file_get_contents($f))) as $x) {
            list($fn, $id) = $x;
            if (isset($seen["$fn\0$id"])) continue;
            $seen["$fn\0$id"] = 1;
            $checked++;
            $short = strlen($id) > 70 ? substr($id, 0, 67).'...' : $id;
            $where = substr($f, strlen("$top/$mod/"));
            $tr = isset($own[$id]) ? $own[$id] : (($fn === '__' && isset($ampE[$id])) ? $ampE[$id] : NULL);
            check("$mod: es_ES translation of $fn('$short')", $tr !== NULL, $where);
            if ($tr === NULL) continue;
            check("$mod: same printf conversions for '$short'", conversions($id) === conversions($tr),
                implode(' ', conversions($id)).' vs '.implode(' ', conversions($tr)));
        }
    }
    if ($msgfmt === '') {
        echo "SKIP: msgfmt -c $mod.po (gettext not installed)\n";
    } else {
        $mo = tempnam(sys_get_temp_dir(), 'mo');
        $out = array();
        exec(escapeshellarg($msgfmt).' -c -o '.escapeshellarg($mo).' '.escapeshellarg($po).' 2>&1', $out, $rc);
        @unlink($mo);
        check('msgfmt -c '.basename($po)." ($mod)", $rc === 0, implode("\n", $out));
    }
}

/* nombres de menú: views/menu.php los muestra con modgettext::_(ucwords($name), $mod), que busca en el
   catálogo del módulo y luego en amp.po */
foreach (glob("$top/*/module.xml") as $mx) {
    $mod = basename(dirname($mx));
    $xml = simplexml_load_file($mx);
    check("$mod: module.xml is well-formed", $xml !== FALSE);
    if ($xml === FALSE || !isset($xml->menuitems)) continue;
    $po = "$top/$mod/i18n/es_ES/LC_MESSAGES/$mod.po";
    $own = is_file($po) ? po_entries($po) : array();
    foreach ($xml->menuitems->children() as $item) {
        $name = ucwords((string)$item);
        $checked++;
        check("$mod: es_ES translation of the menu name '$name'",
            isset($own[$name]) || isset($ampE[$name]) || in_array($name, $MENU_KEPT, TRUE), 'module.xml');
    }
}

echo "$checked msgids checked, $fails failed\n";
echo $fails ? "FAILED\n" : "PASS\n";
exit($fails ? 1 : 0);
