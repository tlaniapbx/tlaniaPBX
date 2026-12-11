<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * El catálogo en español de dahdiconfig no debe contener la falta de ortografía «esta desactivado» (el verbo
 * lleva acento: «está desactivado»), que aparecía en la ventana de confirmación de la página de DAHDI.
 *
 * Usage: php tests/dahdiconfig_es_catalog_test.php   (exit 1 on any FAIL)
 */
$po = file_get_contents(dirname(__DIR__).'/dahdiconfig/i18n/es_ES/LC_MESSAGES/dahdiconfig.po');
$bad = preg_match_all('/^msgstr ".*\besta (desactivado|activado|habilitado|deshabilitado)\b.*"$/mu', $po, $m);
echo ($bad === 0 ? 'PASS' : 'FAIL').": no \"esta desactivado/activado/habilitado/deshabilitado\" without accent in the Spanish catalog".($bad ? ' -- '.implode(' | ', $m[0]) : '')."\n";
exit($bad === 0 ? 0 : 1);
