<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Catálogos es_ES completos para todos los módulos que se instalan (todo directorio de primer nivel
 * con module.xml: debian/rules copia el árbol completo e install_amp instala cada módulo) y amp.po:
 *
 * (a) cada entrada (no obsoleta, distinta de la cabecera) del .po es_ES del módulo y de amp.po tiene
 *     msgstr no vacío (en plurales, todos los msgstr[n]) y no está marcada como fuzzy;
 * (b) cada msgid literal que los archivos PHP del módulo pasan a _() o __() (sin vendor/, assets/,
 *     agi-bin/, bin/, utests/, install.php ni uninstall.php) tiene traducción: _() en el catálogo
 *     propio (o en amp.po si el módulo no tiene directorio i18n/es_ES), __() en el propio y luego en
 *     amp.po, igual que modgettext/gettextinc.php; con las mismas conversiones de printf en el mismo
 *     orden;
 * (c) ningún msgstr trata de «tú» ni de «vos» (Tlania usa «usted»);
 * (d) cada catálogo compila con «msgfmt -c» (SKIP si gettext no está instalado).
 *
 * Los comentarios PHP se ignoran.
 *
 * Uso: php tests/es_po_complete_test.php   (termina con código 1 si hay algún FAIL)
 */
error_reporting(E_ALL);
$fails = 0; $checked = 0;
$counts = array();
function check($name, $ok, $detail = '')
{
    global $fails;
    if (!$ok) {
        echo "FAIL: $name".($detail === '' ? '' : " -- $detail")."\n";
        $fails++;
    }
}

$top = dirname(__DIR__);
$amp = "$top/framework/amp_conf/htdocs/admin/i18n/es_ES/LC_MESSAGES/amp.po";

function po_unquote($s)
{
    return stripcslashes(substr($s, 1, -1));
}

/* lista de entradas de un .po: array('ctx', 'id', 'plural', 'strs' => array(n => msgstr), 'fuzzy') */
function po_parse($file)
{
    $entries = array(); $e = NULL; $cur = NULL; $fuzzy = false;
    $flush = function () use (&$entries, &$e, &$fuzzy) {
        if ($e !== NULL) { $e['fuzzy'] = $fuzzy; $entries[] = $e; }
        $e = NULL; $fuzzy = false;
    };
    foreach (file($file) as $l) {
        $l = trim($l);
        if ($l === '') continue;
        if ($l[0] === '#') {
            if (substr($l, 0, 2) === '#~') continue;
            if ($e !== NULL && isset($e['strs'])) $flush();
            if (substr($l, 0, 2) === '#,' && preg_match('/\bfuzzy\b/', $l)) $fuzzy = true;
            continue;
        }
        if (preg_match('/^msgctxt\s+(".*")$/', $l, $m)) {
            if ($e !== NULL && isset($e['strs'])) $flush();
            $e = array('ctx' => po_unquote($m[1]), 'id' => NULL, 'plural' => NULL); $cur = 'ctx';
        } elseif (preg_match('/^msgid\s+(".*")$/', $l, $m)) {
            if ($e !== NULL && isset($e['strs'])) $flush();
            if ($e === NULL) $e = array('ctx' => NULL, 'plural' => NULL);
            $e['id'] = po_unquote($m[1]); $cur = 'id';
        } elseif (preg_match('/^msgid_plural\s+(".*")$/', $l, $m)) {
            $e['plural'] = po_unquote($m[1]); $cur = 'plural';
        } elseif (preg_match('/^msgstr(?:\[(\d+)\])?\s+(".*")$/', $l, $m)) {
            $n = $m[1] === '' ? 0 : (int)$m[1];
            $e['strs'][$n] = po_unquote($m[2]); $cur = $n;
        } elseif ($l[0] === '"' && $e !== NULL) {
            if ($cur === 'ctx') $e['ctx'] .= po_unquote($l);
            elseif ($cur === 'id') $e['id'] .= po_unquote($l);
            elseif ($cur === 'plural') $e['plural'] .= po_unquote($l);
            elseif (is_int($cur)) $e['strs'][$cur] .= po_unquote($l);
        }
    }
    $flush();
    return $entries;
}

/* msgid => msgstr (sin contexto, singular, traducción no vacía y no fuzzy) */
function po_map($entries)
{
    $out = array();
    foreach ($entries as $e) {
        if ($e['ctx'] !== NULL || $e['id'] === '' || $e['fuzzy'] || !isset($e['strs'][0]) || $e['strs'][0] === '') continue;
        $out[$e['id']] = $e['strs'][0];
    }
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

/* archivos PHP del módulo que pueden mostrar texto en la interfaz */
function module_php_files($dir)
{
    $skip = '#/(vendor|assets|agi-bin|bin|utests)/#';
    $files = array();
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        $p = $f->getPathname();
        $rel = substr($p, strlen($dir));
        if (substr($p, -4) !== '.php' || preg_match($skip, $rel)) continue;
        if (in_array(basename($p), array('install.php', 'uninstall.php'), true)) continue;
        $files[] = $p;
    }
    sort($files);
    return $files;
}

/*
 * Formas de «tú» o de «vos». Pronombres y verbos conjugados que solo existen en segunda persona
 * se buscan en cualquier posición. Los imperativos que coinciden con la tercera persona del
 * indicativo solo cuentan si piden una acción al usuario («Pulsa 1», «Selecciona…») y abren una
 * oración, una línea, o siguen a dos puntos, un paréntesis o una etiqueta HTML; las ayudas que
 * describen una opción en tercera persona («Habilita la música en espera…») son correctas.
 */
function tu_forms($s)
{
    $found = array();
    $anywhere = '/(?<![\p{L}\p{N}])(tú|tu|tus|vos|tenés|podés|querés|sabés|hacé|elegí|seleccioná|ingresá|escribí|'
        .'puedes|debes|tienes|quieres|necesitas|deseas|sabes|estás|eres|has de|hagas|haz clic|haz doble clic|'
        .'asegúrate|fíjate|ingrésalo|selecciónalo|escríbelo|recuérdalo|contigo)(?![\p{L}\p{N}])/iu';
    if (preg_match_all($anywhere, $s, $m)) $found = array_merge($found, $m[1]);
    $start = '/(?:^|[.!?¡¿:;(>\n]\s*)(selecciona|ingresa|introduce|escribe|elige|escoge|pulsa|presiona|haz|'
        .'ve a|asegura|recuerda que|ten en cuenta|intenta|contacta)(?![\p{L}\p{N}])/iu';
    if (preg_match_all($start, $s, $m)) $found = array_merge($found, $m[1]);
    return $found;
}

$modules = array();
foreach (glob("$top/*/module.xml") as $x) $modules[] = basename(dirname($x));
sort($modules);

$ampEntries = po_parse($amp);
$ampE = po_map($ampEntries);
$msgfmt = trim((string)shell_exec('command -v msgfmt 2>/dev/null'));

/* (a), (c), (d) por catálogo */
$catalogs = array('amp' => $amp);
foreach ($modules as $mod) {
    $po = "$top/$mod/i18n/es_ES/LC_MESSAGES/$mod.po";
    if (is_file($po)) $catalogs[$mod] = $po;
}
foreach ($catalogs as $mod => $po) {
    $entries = $mod === 'amp' ? $ampEntries : po_parse($po);
    foreach ($entries as $e) {
        if ($e['id'] === '' && $e['ctx'] === NULL) continue;
        $short = strlen($e['id']) > 70 ? substr($e['id'], 0, 67).'...' : $e['id'];
        $strs = isset($e['strs']) ? $e['strs'] : array();
        $empty = count($strs) === 0 || count(array_filter($strs, function ($s) { return $s === ''; })) > 0;
        if ($empty) @$counts[$mod]['untranslated']++;
        check("$mod: msgstr for '$short'", !$empty, 'untranslated');
        if ($e['fuzzy']) @$counts[$mod]['fuzzy']++;
        check("$mod: '$short' is not fuzzy", !$e['fuzzy']);
        foreach ($strs as $s) {
            $tu = tu_forms($s);
            if ($tu) @$counts[$mod]['tu']++;
            check("$mod: formal «usted» in '$short'", !$tu, implode(', ', $tu).' in: '.$s);
        }
    }
    if ($msgfmt === '') {
        echo "SKIP: msgfmt -c ".basename($po)." (gettext not installed)\n";
    } else {
        $mo = tempnam(sys_get_temp_dir(), 'mo');
        $out = array();
        exec(escapeshellarg($msgfmt).' -c -o '.escapeshellarg($mo).' '.escapeshellarg($po).' 2>&1', $out, $rc);
        @unlink($mo);
        check('msgfmt -c '.basename($po)." ($mod)", $rc === 0, implode("\n", $out));
    }
}

/* (b) msgids de las fuentes */
foreach ($modules as $mod) {
    if ($mod === 'framework') continue; /* sus páginas son las de admin/, cubiertas por first_pages_i18n_test.php */
    $own = isset($catalogs[$mod]) ? po_map(po_parse($catalogs[$mod])) : NULL;
    $seen = array();
    foreach (module_php_files("$top/$mod") as $f) {
        foreach (source_msgids(strip_php_comments(file_get_contents($f))) as $x) {
            list($fn, $id) = $x;
            if ($id === '' || isset($seen["$fn\0$id"])) continue;
            $seen["$fn\0$id"] = 1;
            $checked++;
            $short = strlen($id) > 70 ? substr($id, 0, 67).'...' : $id;
            $where = substr($f, strlen("$top/$mod/"));
            if ($own === NULL) $tr = isset($ampE[$id]) ? $ampE[$id] : NULL;
            elseif (isset($own[$id])) $tr = $own[$id];
            else $tr = ($fn === '__' && isset($ampE[$id])) ? $ampE[$id] : NULL;
            if ($tr === NULL) @$counts[$mod]['source']++;
            check("$mod: es_ES translation of $fn('$short')", $tr !== NULL, $where);
            if ($tr === NULL) continue;
            check("$mod: same printf conversions for '$short'", conversions($id) === conversions($tr),
                implode(' ', conversions($id)).' vs '.implode(' ', conversions($tr)));
        }
    }
}

foreach ($counts as $mod => $c) {
    $parts = array();
    foreach ($c as $k => $v) $parts[] = "$k=$v";
    echo "SUMMARY: $mod ".implode(' ', $parts)."\n";
}
echo count($catalogs)." catalogs, $checked source msgids checked, $fails failed\n";
echo $fails ? "FAILED\n" : "PASS\n";
exit($fails ? 1 : 0);
