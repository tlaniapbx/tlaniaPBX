<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Las traducciones se pasan a sprintf()/printf() con los argumentos del
 * msgid en inglés. PHP 7 ignoraba una conversión incorrecta; PHP 8 lanza excepción: una conversión
 * desconocida ("%S", "% s" con un espacio perdido...) lanza ValueError y una
 * traducción que pide más argumentos de los que da el msgid lanza
 * ArgumentCountError. Cualquiera de las dos mata toda la página (findmefollow "Edit %s
 * %s" -> "Modificar %s %S" lo hizo, en español).
 *
 * Para cada par msgid/msgstr cuyo msgid tiene una conversión printf, el msgstr
 * solo debe usar conversiones válidas y no debe necesitar más argumentos que el
 * msgid. Ejecutar: php framework/tests/i18n_printf_test.php   (exit 1 si falla)
 */
$root = dirname(__DIR__, 2);
$fails = 0;
$checked = 0;

// una directiva printf: %% o %[argnum$][flags][width][.precision]specifier
const PF_DIRECTIVE = '/%(?:%|(\d+\$)?[-+ 0]*(?:\'.)?\d*(?:\.\d+)?([bcdeEfFgGhHosuxX]))/';

/* Número de argumentos que necesita el formato, o NULL cuando tiene una conversión
 * que PHP rechaza (un '%' no seguido de una directiva válida). */
function pf_args_needed($s)
{
    $needed = 0; $seq = 0;
    $rest = preg_replace_callback(PF_DIRECTIVE, function ($m) use (&$needed, &$seq) {
        if ($m[0] === '%%') return '';
        if (!empty($m[1])) $needed = max($needed, (int)$m[1]);
        else $needed = max($needed, ++$seq);
        return '';
    }, $s);
    return (strpos($rest, '%') !== FALSE) ? NULL : $needed;
}

function po_unquote($s)
{
    return stripcslashes(substr($s, 1, -1));
}

/* pares msgid => msgstr de un archivo .po (entradas singulares; msgid_plural se conserva
 * como el msgid de cada msgstr[n]). */
function po_pairs($file)
{
    $pairs = array(); $cur = NULL; $id = ''; $idp = NULL; $strs = array(); $line0 = 0;
    $flush = function () use (&$pairs, &$id, &$idp, &$strs, &$line0) {
        foreach ($strs as $n => $str) {
            if ($id !== '' && $str !== '') $pairs[] = array($n > 0 && $idp !== NULL ? $idp : $id, $str, $line0);
        }
        $id = ''; $idp = NULL; $strs = array();
    };
    foreach (file($file) as $i => $l) {
        $l = trim($l);
        if ($l === '' || $l[0] === '#') continue;
        if (preg_match('/^msgid\s+(".*")$/', $l, $m)) { $flush(); $line0 = $i + 1; $cur = 'id'; $id = po_unquote($m[1]); }
        elseif (preg_match('/^msgid_plural\s+(".*")$/', $l, $m)) { $cur = 'idp'; $idp = po_unquote($m[1]); }
        elseif (preg_match('/^msgstr(?:\[(\d+)\])?\s+(".*")$/', $l, $m)) { $cur = (int)$m[1]; $strs[$cur] = po_unquote($m[2]); }
        elseif ($l[0] === '"' && $cur !== NULL) {
            if ($cur === 'id') $id .= po_unquote($l);
            elseif ($cur === 'idp') $idp .= po_unquote($l);
            else $strs[$cur] .= po_unquote($l);
        }
    }
    $flush();
    return $pairs;
}

// msgids que parecen un formato ("100% of" se lee como "% o") pero solo se
// imprimen/registran, nunca se pasan a sprintf (backup/bin/restore.php)
$NOT_PRINTF = array("Processed 100% of CDR's!" => 1, "Processed 100% of Settings'!" => 1, "Processed 100% of Settings!" => 1);

$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
foreach ($it as $f) {
    $p = $f->getPathname();
    if (substr($p, -3) !== '.po' || strpos($p, '/build/') !== FALSE || strpos($p, '/.git/') !== FALSE) continue;
    foreach (po_pairs($p) as $pair) {
        list($id, $str, $line) = $pair;
        $idNeeds = pf_args_needed($id);
        if ($idNeeds === NULL || $idNeeds == 0) continue;   // no es un formato printf
        if (isset($NOT_PRINTF[$id])) continue;
        $checked++;
        $strNeeds = pf_args_needed($str);
        if ($strNeeds === NULL || $strNeeds > $idNeeds) {
            $fails++;
            echo 'FAIL: '.substr($p, strlen($root) + 1).":$line ".json_encode($id).' => '.json_encode($str)
                .($strNeeds === NULL ? ' (invalid conversion)' : " (needs $strNeeds args, msgid gives $idNeeds)")."\n";
        }
    }
}
// el propio verificador
foreach (array(array('Edit %s %s', 2), array('Modificar %s %S', NULL), array('%1$s y %2$s', 2), array('100%% %d', 1), array('50 % s', 1), array('x % y', NULL)) as $c) {
    if (pf_args_needed($c[0]) !== $c[1]) { $fails++; echo 'FAIL: checker on '.json_encode($c[0])."\n"; }
}
echo "checked $checked printf translations\n";
echo $fails ? "$fails FAILED\n" : "ALL PASS\n";
exit($fails ? 1 : 0);
