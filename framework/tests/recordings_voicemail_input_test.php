<?php
/*
 * Input handling found while testing a real server:
 *  - recordings: the request id reached SQL unescaped (DELETE ... WHERE id = "$id")
 *    and the page unescaped (hidden field): only integer ids are accepted, and the
 *    SQL helpers cast the id;
 *  - voicemail_mailbox_add(): a client that omits options/email/pager logged
 *    undefined-variable warnings and str_replace() on null.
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
