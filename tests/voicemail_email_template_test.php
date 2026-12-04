<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * The voicemail notification e-mail (vm_email.inc, included by voicemail.conf) was the upstream English text,
 * with the placeholder "http://AMPWEBADDRESS/index.php?menu=voicemail" that nothing replaces (apply_conf.sh only
 * rewrites ".../recordings" URLs), the default "[PBX]: New message N in mailbox M" subject and "Asterisk PBX"
 * as the sender (found while illustrating the training guide on alpha.4, PBA-012). The template must read in
 * Spanish, declare UTF-8 for its accents and carry no unresolved placeholder.
 *
 * The test reads the options the way app_voicemail does (name=value, ";" starts a comment) and renders the
 * subject and body with sample values, unescaping \n and \t like Asterisk.
 *
 * Usage: php tests/voicemail_email_template_test.php   (exit 1 on any FAIL)
 */
$fails = 0;
function check($name, $ok, $detail = '') { global $fails; echo ($ok ? 'PASS' : 'FAIL').": $name".($ok || $detail === '' ? '' : " -- $detail")."\n"; if (!$ok) $fails++; }

$file = dirname(__DIR__).'/framework/amp_conf/astetc/vm_email.inc';
$opts = array();
foreach (file($file, FILE_IGNORE_NEW_LINES) as $line) {
    $line = preg_replace('/(?<!\\\\);.*$/', '', $line);
    if (preg_match('/^\s*([a-z]+)\s*=\s*(.*?)\s*$/', $line, $m)) { $opts[$m[1]] = $m[2]; }
}
$vars = array('${VM_NAME}' => 'Informes', '${VM_MAILBOX}' => '300', '${VM_MSGNUM}' => '2', '${VM_CALLERID}' => '"Soporte" <104>',
              '${VM_DUR}' => '0:04', '${VM_DATE}' => 'Friday, December 04, 2026 at 02:02:31 AM');
$render = function ($s) use ($vars) { return strtr(strtr($s, $vars), array('\n' => "\n", '\t' => "\t")); };

check('charset is utf-8', isset($opts['charset']) && strtolower($opts['charset']) === 'utf-8', isset($opts['charset']) ? $opts['charset'] : 'not set');
check('the sender reads Tlania PBX', isset($opts['fromstring']) && $opts['fromstring'] === 'Tlania PBX', isset($opts['fromstring']) ? $opts['fromstring'] : 'not set');
$subject = isset($opts['emailsubject']) ? $render($opts['emailsubject']) : '';
check('the subject is in Spanish', $subject === 'Nuevo mensaje de voz en el buzón 300 (Informes)', $subject);
$body = isset($opts['emailbody']) ? $render($opts['emailbody']) : '';
check('the body greets the mailbox owner', strpos($body, "Informes:\n\n") === 0, substr($body, 0, 40));
check('the body says who called and how long', strpos($body, "\tDe:\t\"Soporte\" <104>\n\tDuración:\t0:04\n") !== false, $body);
check('the body explains how to listen by phone', strpos($body, '*97') !== false);
check('the body points to PBX › Correo de Voz', strpos($body, 'PBX › Correo de Voz') !== false);
check('no English text is left', !preg_match('/There is a new voicemail|Dial \*97|Visit /', $body));
check('no unresolved placeholder is left', strpos(implode("\n", $opts), 'AMPWEBADDRESS') === false);
check('every ${...} is a variable app_voicemail sets', !preg_match('/\$\{(?!VM_(NAME|DUR|MSGNUM|MAILBOX|CALLERID|CIDNUM|CIDNAME|DATE)\})/', implode("\n", $opts)));
echo $fails === 0 ? "RESULT: all passed\n" : "RESULT: $fails failed\n";
exit($fails === 0 ? 0 : 1);
