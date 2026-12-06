<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * PBZ-002: el encabezado de las páginas de administración pedía Font Awesome a maxcdn.bootstrapcdn.com y la fuente
 * Noto Sans a fonts.googleapis.com. Ahora usa la copia local de Font Awesome que instala tlania-framework en
 * /var/www/html/libs/font-icons (la administración vive en /var/www/html/admin) y no pide fuentes a internet.
 * tests/no_external_endpoints_test.sh vigila que ningún archivo vuelva a apuntar a esos CDN.
 *
 * Usage: php tests/admin_header_local_assets_test.php   (exit 1 on any FAIL)
 */
$fails = 0;
function check($name, $ok, $detail = '') { global $fails; echo ($ok ? 'PASS' : 'FAIL').": $name".($ok || $detail === '' ? '' : " -- $detail")."\n"; if (!$ok) $fails++; }

$header = file_get_contents(dirname(__DIR__).'/framework/amp_conf/htdocs/admin/views/header.php');
check('header.php loads the local Font Awesome stylesheet',
    strpos($header, '<link href="../libs/font-icons/font-awesome/css/font-awesome.min.css" rel="stylesheet"/>') !== false);
check('header.php has no absolute http(s) or protocol-relative stylesheet link',
    preg_match('/<link[^>]+href="(https?:)?\/\//i', $header) === 0);
check('header.php still loads the framework stylesheet', strpos($header, "'assets/css/mainstyle.css'") !== false);

echo $fails === 0 ? "RESULT: all passed\n" : "RESULT: $fails failed\n";
exit($fails === 0 ? 0 : 1);
