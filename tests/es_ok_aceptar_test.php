<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * PBX-007 (validación de beta.1): la misma página de /admin mostraba «OK» (dashboard.po) y «Aceptar»
 * (amp.po) para la misma palabra. Decisión del responsable: en la interfaz en español «OK» se traduce
 * como «Aceptar». Ningún catálogo es_* puede traducir el msgid «OK»/«Ok» como «OK»/«Ok»; otras
 * traducciones elegidas a propósito (por ejemplo «Correcto» o «Hecho») se conservan.
 *
 * Uso: php tests/es_ok_aceptar_test.php   (exit 1 ante cualquier FAIL)
 */
$fails = 0;
function check($name, $ok, $detail = '') { global $fails; echo ($ok ? 'PASS' : 'FAIL').": $name".($ok || $detail === '' ? '' : " -- $detail")."\n"; if (!$ok) $fails++; }

$repo = dirname(__DIR__);
// solo los catálogos que git rastrea (los worktrees locales de .claude/ no son parte del repositorio)
$files = array();
exec('git -C '.escapeshellarg($repo).' ls-files -- '.escapeshellarg('*/i18n/es_*/LC_MESSAGES/*.po').' 2>&1', $files, $rc);
check('git lists the tracked catalogs', $rc === 0, implode(' ', $files));
if ($rc !== 0) { $files = array(); }
$bad = array();
$aceptar = array();
foreach ($files as $rel) {
    $src = file_get_contents($repo.'/'.$rel);
    if (preg_match_all('/^msgid "(O[Kk])"\r?\nmsgstr "([^"]*)"\r?$/m', $src, $m, PREG_SET_ORDER)) {
        foreach ($m as $hit) {
            if (strtolower($hit[2]) === 'ok') { $bad[] = $rel.': "'.$hit[1].'" -> "'.$hit[2].'"'; }
            if ($hit[2] === 'Aceptar') { $aceptar[] = $rel; }
        }
    }
}
check('Spanish catalogs were found', count($files) > 0, 'found '.count($files));
check('no Spanish catalog translates "OK" as "OK"', empty($bad), implode('; ', $bad));
foreach (array('dashboard/i18n/es_ES/LC_MESSAGES/dashboard.po', 'cidlookup/i18n/es_ES/LC_MESSAGES/cidlookup.po',
               'framework/amp_conf/htdocs/admin/i18n/es_ES/LC_MESSAGES/amp.po') as $rel) {
    check("$rel translates \"OK\" as \"Aceptar\"", in_array($rel, $aceptar, true));
}
echo $fails === 0 ? "RESULT: all passed\n" : "RESULT: $fails failed\n";
exit($fails === 0 ? 0 : 1);
