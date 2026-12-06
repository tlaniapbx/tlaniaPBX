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
 * message as a bare "si"/"Si" unless the English text is "if". Longer options that start with "Yes" ("Yes (SRTP
 * only)", "Yes + (ringinuse=no)", "Yes: try to auto determine...") also showed "Si" because the checks above only
 * looked at the exact messages "Yes" and "Si": a message whose first word is "Yes" must start with "Sí".
 *
 * Usage: php tests/es_yes_accent_test.php   (exit 1 on any FAIL)
 */
$fails = 0;
function check($name, $ok, $detail = '') { global $fails; echo ($ok ? 'PASS' : 'FAIL').": $name".($ok || $detail === '' ? '' : " -- $detail")."\n"; if (!$ok) $fails++; }

function po_join($quoted) { preg_match_all('/"((?:[^"\\\\]|\\\\.)*)"/', $quoted, $p); return implode('', $p[1]); }

$repo = dirname(__DIR__);
// only the catalogs git tracks (the local .claude/ worktrees are not part of the repository)
$files = array();
exec('git -C '.escapeshellarg($repo).' ls-files -- '.escapeshellarg('*/i18n/es_*/LC_MESSAGES/*.po').' 2>&1', $files, $rc);
check('git lists the tracked catalogs', $rc === 0, implode(' ', $files));
if ($rc !== 0) { $files = array(); }
$catalogs = 0;
$bad = array();
$bare = array();
$prefixed = array();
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
    // single-line and multi-line entries alike: join the quoted pieces of msgid and msgstr
    if (preg_match_all('/^msgid ((?:"(?:[^"\\\\]|\\\\.)*"\s*)+)msgstr ((?:"(?:[^"\\\\]|\\\\.)*"\s*)+)/m', $src, $m, PREG_SET_ORDER)) {
        foreach ($m as $hit) {
            $id = po_join($hit[1]);
            $str = po_join($hit[2]);
            if (preg_match('/^[Yy]es\b(?=.)/', $id) && preg_match('/^[Ss]i\b/u', $str)) {
                $prefixed[] = $rel.': "'.$id.'" -> "'.$str.'"';
            }
        }
    }
}
check('Spanish catalogs were found', $catalogs > 0, "found $catalogs");
check('"yes" is translated as "sí" in every Spanish catalog', empty($bad), implode('; ', $bad));
check('no Spanish catalog uses an unaccented "si" for "yes" (e.g. the "On" switch)', empty($bare), implode('; ', $bare));
check('options that start with "Yes" start with "Sí" in every Spanish catalog', empty($prefixed), implode('; ', $prefixed));

// the log files settings page (display=logfiles_settings) fills its Debug/DTMF/Error/... columns with __('On')
$view = file_get_contents($repo.'/logfiles/views/settings.php');
check('the log files columns use the "On" message', strpos($view, "'on'    => __('On')") !== false);
$po = file_get_contents($repo.'/logfiles/i18n/es_ES/LC_MESSAGES/logfiles.po');
check('the log files catalog shows "Sí" in its columns', (bool)preg_match('/^msgid "On"\r?\nmsgstr "Sí"\r?$/m', $po));
echo $fails === 0 ? "RESULT: all passed\n" : "RESULT: $fails failed\n";
exit($fails === 0 ? 0 : 1);
