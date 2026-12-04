<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Call Flow Control (day/night): the "Current Mode" list showed "Anulado (Rojo/BLF encencido)", a typo of
 * "encendido" (found while illustrating the training guide, PBA-014).
 *
 * Usage: php tests/daynight_spanish_test.php   (exit 1 on any FAIL)
 */
$fails = 0;
function check($name, $ok, $detail = '') { global $fails; echo ($ok ? 'PASS' : 'FAIL').": $name".($ok || $detail === '' ? '' : " -- $detail")."\n"; if (!$ok) $fails++; }

$po = dirname(__DIR__).'/daynight/i18n/es_ES/LC_MESSAGES/daynight.po';
$src = (string)@file_get_contents($po);
check('the Spanish day/night catalog is readable', $src !== '');
check('no "encencido" typo in the catalog', strpos($src, 'encencido') === false);
check('the override mode reads "Anulado (Rojo/BLF encendido)"',
    preg_match('/^msgid "Override \(Red\/BLF on\)"\r?\nmsgstr "Anulado \(Rojo\/BLF encendido\)"$/m', $src) === 1);
echo $fails === 0 ? "RESULT: all passed\n" : "RESULT: $fails failed\n";
exit($fails === 0 ? 0 : 1);
