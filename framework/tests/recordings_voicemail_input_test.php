<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Manejo de entradas hallado al probar un servidor real:
 *  - recordings: el id de la petición llegaba al SQL sin escapar (DELETE ... WHERE id = "$id")
 *    y a la página sin escapar (campo oculto): solo se aceptan ids enteros, y los
 *    ayudantes SQL convierten el id a entero;
 *  - voicemail_mailbox_add(): un cliente que omite options/email/pager registraba
 *    advertencias de variable sin definir y str_replace() sobre null.
 * Usage: php framework/tests/recordings_voicemail_input_test.php
 */
$repo = dirname(__DIR__, 2);
$failures = 0;
function check($n, $ok) { global $failures; echo ($ok ? 'PASS' : 'FAIL').": $n\n"; if (!$ok) $failures++; }
$page = file_get_contents("$repo/recordings/page.recordings.php");
check('recordings page: non-integer id dropped', strpos($page, "if (!is_string(\$id) || !ctype_digit(\$id)) \$id = '';") !== false);
$fn = file_get_contents("$repo/recordings/functions.inc.php");
check('recordings_del casts the id', strpos($fn, "DELETE FROM recordings WHERE id = '\".(int)\$id.\"'") !== false);
check('recordings_set_file casts the id', substr_count($fn, "WHERE id = '\".(int)\$id.\"'\");") >= 3);
check('no recordings SQL with a raw $id', preg_match('/WHERE id = [\'"\\\\]+\$id/', $fn) === 0);
$vm = file_get_contents("$repo/voicemail/functions.inc.php");
check('voicemail_mailbox_add defaults options/email/pager', strpos($vm, "foreach (array('options', 'email', 'pager') as \$vmfield)") !== false);
echo $failures ? "$failures FAILED\n" : "ALL PASS\n";
exit($failures ? 1 : 0);
