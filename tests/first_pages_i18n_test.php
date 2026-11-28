<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Spanish coverage of the tlaniaPBX pages a new user sees first (Tlania 0.1.0 alpha targets
 * Spanish-speaking users): the DAHDI page (with its card modules), the dashboard, voicemail
 * (its settings page and the voicemail section of the extension page), the core pages
 * (extensions, users, devices, trunks, outbound and inbound routes) and backup. Every literal
 * msgid those files pass to __() or _() must be translated in Spanish: __() looks in the module's
 * catalog and then in amp.po (gettextinc.php), _() only in the module's catalog. The core module
 * has no catalog of its own: modgettext binds it to amp.po, for _() and __() alike. The translation keeps the
 * printf conversions of the msgid in the same order, and every touched catalog compiles with
 * "msgfmt -c" (the package compiles them at install time). PHP comments are ignored.
 *
 * Usage: php tests/first_pages_i18n_test.php   (exit 1 on any FAIL)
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
/* module => files of its pages (globs relative to the module) */
$PAGES = array(
    'dahdiconfig' => array('page.dahdi.php', 'functions.inc.php', 'views/*.php', 'modules/*.module', 'includes/*.php'),
    'dashboard'   => array('page.index.php'),
    'voicemail'   => array('page.voicemail.php', 'functions.inc.php', 'views/*.php'),
    'core'        => array('page.extensions.php', 'page.users.php', 'page.devices.php', 'page.trunks.php',
                           'page.routing.php', 'page.did.php', 'functions.inc.php'),
    'backup'      => array('page.*.php', 'functions.inc.php', 'functions.inc/*.php', 'views/*.php', 'views/*/*.php'),
);
$amp = "$top/framework/amp_conf/htdocs/admin/i18n/es_ES/LC_MESSAGES/amp.po";
/* module => its Spanish catalog when it is not <module>/i18n/es_ES/LC_MESSAGES/<module>.po */
$CATALOG = array('core' => $amp);

function po_unquote($s)
{
    return stripcslashes(substr($s, 1, -1));
}

/* msgid => msgstr of a .po file (singular, non-empty translations) */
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

/* array(function, msgid) for every __('...') / _("...") with a literal (no interpolation) */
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

/* the value of a double-quoted PHP literal (without interpolation): unlike stripcslashes(), an
 * unknown escape such as \' keeps its backslash, as PHP does */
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
    $po = isset($CATALOG[$mod]) ? $CATALOG[$mod] : "$top/$mod/i18n/es_ES/LC_MESSAGES/$mod.po";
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

echo "$checked msgids checked, $fails failed\n";
echo $fails ? "FAILED\n" : "PASS\n";
exit($fails ? 1 : 0);
