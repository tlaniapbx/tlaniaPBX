<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * NEW-08 (QA beta.1): en Música en espera, el enlace del panel derecho «Añadir categoría de música en directo»
 * salía cortado: «.rnav li» tenía white-space: nowrap dentro de un panel de 275 px. Los textos largos del panel
 * ahora pasan a la línea siguiente (y una palabra sin espacios se parte) en lugar de cortarse.
 *
 * Uso: php tests/rnav_long_labels_test.php   (exit 1 ante cualquier FAIL)
 */
$fails = 0;
function check($name, $ok, $detail = '') { global $fails; echo ($ok ? 'PASS' : 'FAIL').": $name".($ok || $detail === '' ? '' : " -- $detail")."\n"; if (!$ok) $fails++; }

$css = file_get_contents(dirname(__DIR__).'/framework/amp_conf/htdocs/admin/assets/css/mainstyle.css');
preg_match_all('/(^|\}|\*\/)\s*\.rnav li\s*\{([^}]*)\}/', $css, $m);
$body = implode(';', $m[2]);
check('mainstyle.css has a .rnav li rule', $m[2] !== array());
check('.rnav li no longer forbids line breaks', stripos($body, 'nowrap') === false, trim($body));
check('.rnav li lets long labels wrap', preg_match('/white-space\s*:\s*normal/', $body) === 1);
check('.rnav li breaks a long word instead of cutting it', preg_match('/overflow-wrap\s*:\s*anywhere/', $body) === 1);
// comportamiento previo
check('.rnav li keeps its list style and spacing', preg_match('/list-style\s*:\s*none/', $body) === 1 && preg_match('/margin\s*:\s*2px 0 2px 0/', $body) === 1);
check('the panel keeps its fixed 275px width', preg_match('/\.rnav\s*\{[^}]*width:\s*275px;[^}]*position:\s*fixed;/s', $css) === 1);

echo $fails === 0 ? "RESULT: all passed\n" : "RESULT: $fails failed\n";
exit($fails === 0 ? 0 : 1);
