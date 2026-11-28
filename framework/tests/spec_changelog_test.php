<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * debian/changelog (the RPM %changelog of tlaniaPBX.spec until 2.12.0-26; this test replaces
 * the check of its rpm macros): dpkg-parsechangelog reads every entry, the first Debian version
 * continues the RPM numbering (2.12.0-26 -> 2.12.0.27, decision D24), versions only go up,
 * the distribution is trixie (packaging guide R2) and the package is tlaniapbx.
 * Run: php framework/tests/spec_changelog_test.php
 */
$cl = dirname(__DIR__, 2).'/debian/changelog';
$failures = 0;
function check($name, $ok, $detail = '') {
	global $failures;
	echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
	if (!$ok) $failures++;
}
check('debian/changelog exists', is_file($cl));
$out = array();
// --format rfc822: with the default dpkg format, --all -S Version prints only the newest entry
exec('dpkg-parsechangelog -l '.escapeshellarg($cl).' --all --format rfc822 -S Version 2>&1', $out, $rc);
$out = array_values(array_filter($out, 'strlen'));
check('dpkg-parsechangelog reads every entry', $rc === 0 && count($out) > 0, implode("\n  ", $out));
$versions = $rc === 0 ? $out : array();
$sorted = true;
for ($i = 1; $i < count($versions); $i++) {
	exec('dpkg --compare-versions '.escapeshellarg($versions[$i - 1]).' gt '.escapeshellarg($versions[$i]), $o, $r);
	if ($r !== 0) $sorted = false;
}
check('versions strictly decrease from the newest entry', $sorted, implode(' ', $versions));
$oldest = end($versions);
check('the first Debian version is 2.12.0.27 (last RPM 2.12.0-26)', $oldest === '2.12.0.27', (string)$oldest);
exec('dpkg --compare-versions '.escapeshellarg((string)reset($versions)).' ge 2.12.0.27', $o, $r);
check('the current version continues the RPM line (>= 2.12.0.27)', $r === 0);
$dist = array();
exec('dpkg-parsechangelog -l '.escapeshellarg($cl).' --all -S Distribution 2>&1', $dist);
check('every entry targets trixie (R2)', count($dist) > 0 && count(array_unique($dist)) === 1 && $dist[0] === 'trixie', implode(' ', $dist));
check('source package tlaniapbx', trim((string)shell_exec('dpkg-parsechangelog -l '.escapeshellarg($cl).' -S Source 2>/dev/null')) === 'tlaniapbx');
exit($failures ? 1 : 0);
