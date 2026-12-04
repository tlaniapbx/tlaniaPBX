<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * The yes/no switches of the PBX forms (voicemail options of an extension, SIP and manager settings) showed
 * "si" for "yes": without the accent it means "if" (found while illustrating the training guide, PBA-013).
 * Every Spanish catalog must translate "yes" (and "Yes") with the accent. The log files page still showed
 * about 60 "Si" because its catalog translated the "On" switch as "Si": no Spanish catalog may translate any
 * message as a bare "si"/"Si" unless the English text is "if".
 *
 * Usage: php tests/es_yes_accent_test.php   (exit 1 on any FAIL)
 */
$fails = 0;
function check($name, $ok, $detail = '') { global $fails; echo ($ok ? 'PASS' : 'FAIL').": $name".($ok || $detail === '' ? '' : " -- $detail")."\n"; if (!$ok) $fails++; }

$repo = dirname(__DIR__);
// only the catalogs git tracks (the local .claude/ worktrees are not part of the repository)
$files = array();
exec('git -C '.escapeshellarg($repo).' ls-files -- '.escapeshellarg('*/i18n/es_*/LC_MESSAGES/*.po').' 2>&1', $files, $rc);
check('git lists the tracked catalogs', $rc === 0, implode(' ', $files));
if ($rc !== 0) { $files = array(); }
$catalogs = 0;
$bad = array();
$bare = array();
foreach ($files as $rel) {
    $catalogs++;
    $src = file_get_contents($repo.'/'.$rel);
    if (preg_match_all('/^msgid "([Yy]es)"\r?\nmsgstr "([^"]*)"/m', $src, $m, PREG_SET_ORDER)) {
        foreach ($m as $hit) {
            if ($hit[2] !== '' && !in_array($hit[2], array('sí', 'Sí'), true)) {
                $bad[] = $rel.': "'.$hit[1].'" -> "'.$hit[2].'"';
            }
        }
    }
    if (preg_match_all('/^msgid "([^"]*)"\r?\nmsgstr "([Ss]i)"\r?$/m', $src, $m, PREG_SET_ORDER)) {
        foreach ($m as $hit) {
            if (strtolower($hit[1]) !== 'if') {
                $bare[] = $rel.': "'.$hit[1].'" -> "'.$hit[2].'"';
            }
        }
    }
}
check('Spanish catalogs were found', $catalogs > 0, "found $catalogs");
check('"yes" is translated as "sí" in every Spanish catalog', empty($bad), implode('; ', $bad));
check('no Spanish catalog uses an unaccented "si" for "yes" (e.g. the "On" switch)', empty($bare), implode('; ', $bare));
echo $fails === 0 ? "RESULT: all passed\n" : "RESULT: $fails failed\n";
exit($fails === 0 ? 0 : 1);
