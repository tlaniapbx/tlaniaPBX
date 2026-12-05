<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/*
 * voicemail_mailbox_remove() borra el directorio de mensajes de un buzón con `rm -rf`. Desde que
 * eliminar una extensión en la consola (action=delete) también borra su buzón, se llama en cada
 * borrado: la ruta va escapada para el shell y un nombre de buzón vacío, con «/» o que empiece con
 * «.» no borra nada.
 */

$failures = 0;
function check($name, $ok, $detail = '') {
	global $failures;
	echo ($ok ? 'PASS' : 'FAIL').": $name".($ok || $detail === '' ? '' : " ($detail)")."\n";
	if (!$ok) $failures++;
}

$repo = dirname(__DIR__);
$src = file_get_contents("$repo/voicemail/functions.inc.php");
if (preg_match('/^function voicemail_mailbox_remove\s*\(.*?^\}/sm', $src, $m) !== 1) {
	check('voicemail_mailbox_remove is defined', false);
	exit(1);
}

$tmp = sys_get_temp_dir().'/tlania-vmremove-'.getmypid();
mkdir("$tmp/voicemail/default", 0700, true);
$amp_conf = array('ASTSPOOLDIR' => $tmp);
$mailboxes = array('101', '102', '', '../default', '.', '103;touch injected', '104 105');
$uservm = array('default' => array());
foreach ($mailboxes as $b) {
	$uservm['default'][$b] = array('mailbox' => $b);
}
function voicemail_getVoicemail() { global $uservm; return $uservm; }
function __($s) { return $s; }
class notifications {
	static function &create($db) { $o = new notifications(); return $o; }
	function add_error() {}
}
eval($m[0]);

foreach (array('101', '102', '104', '105', '104 105') as $b) {
	mkdir("$tmp/voicemail/default/$b/INBOX", 0700, true);
}

voicemail_mailbox_remove('101');
check('an existing mailbox directory is removed', !is_dir("$tmp/voicemail/default/101"));
check('another mailbox is kept', is_dir("$tmp/voicemail/default/102"));

voicemail_mailbox_remove('');
voicemail_mailbox_remove('../default');
voicemail_mailbox_remove('.');
check('an empty, dot or path-like mailbox name removes nothing', is_dir("$tmp/voicemail/default/102"));

// sin «/» en el nombre: solo el escapado impide que el shell ejecute «touch injected» en $tmp
chdir($tmp);
voicemail_mailbox_remove('103;touch injected');
check('shell metacharacters in the mailbox name are not executed', !file_exists("$tmp/injected"));

voicemail_mailbox_remove('104 105');
check('a name with a space removes only that directory', !is_dir("$tmp/voicemail/default/104 105")
	&& is_dir("$tmp/voicemail/default/104") && is_dir("$tmp/voicemail/default/105"));

chdir(sys_get_temp_dir());
exec('rm -rf '.escapeshellarg($tmp));
check('temporary directory removed', !file_exists($tmp));
echo $failures ? "RESULT: $failures failed\n" : "RESULT: all passed\n";
exit($failures ? 1 : 0);
