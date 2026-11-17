<?php
/*
 * Regression test for the Phase-4 backup module security fixes:
 *
 *  F1 (HIGH, RCE): bin/restore.php executed pre/post-restore hooks read from
 *     the manifest INSIDE the tarball being restored (backup_get_manifest_tarball),
 *     so a crafted backup file meant arbitrary code execution. The hooks are now
 *     refused unless --allow-restore-hooks is passed on the CLI.
 *  F2 (MED-HIGH): --items file entries (browser-controlled, serialized by
 *     page.backup_restore.php) were concatenated unquoted into a
 *     "tar ... -C /" command. Every entry is now validated by
 *     backup_restore_item_path() (relative path, charset whitelist, no '..')
 *     and escapeshellarg()ed at the exec site; tar never runs with an empty
 *     member list (that would extract the whole tarball over /).
 *  F3 (MED): admin-config data reached exec()/system() unquoted at every
 *     command sink: tar paths + --exclude, mysqldump credentials, ssh/scp
 *     user/host/key/port/path, the lock-file pid in "ps", and amp_conf
 *     substitution in bin/backup.php. Every dynamic argument is now
 *     escapeshellarg()ed at each sink.
 *  F4 (MED): an empty SQL dump made ($lines - $linecount) / $lines throw a
 *     DivisionByZeroError. Both progress calculations are guarded.
 *  F5 (LOW): unserialize() on the astdb payloads (arrays/scalars only) now
 *     passes array('allowed_classes' => false).
 *
 *     Note: bin/backup.php --opts unserialize is deliberately NOT hardened:
 *     that payload carries a Backup OBJECT ($r['b']) and cannot take
 *     allowed_classes => false without breaking warm-spare restores.
 *
 * Usage: php -d error_reporting=-1 framework/tests/backup_fixes_test.php
 * Prints one PASS/FAIL line per assertion; exits 1 when any assertion fails.
 * Not packaged into the web root: install_amp copies amp_conf/ only.
 */

error_reporting(E_ALL);
set_error_handler(function ($errno, $errstr, $errfile, $errline) {
	fwrite(STDERR, "PHP message: $errstr at $errfile:$errline\n");
	$GLOBALS['php_messages']++;
	return true;
});
$php_messages = 0;

$root = dirname(__DIR__, 2); // issabelPBX repo root

$failures = 0;
function check($name, $ok, $detail = '') {
	global $failures;
	echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
	if (!$ok) {
		$failures++;
	}
}

function src($rel) {
	global $root;
	static $cache = array();
	if (!isset($cache[$rel])) {
		$cache[$rel] = file_get_contents($root.'/'.$rel);
		if ($cache[$rel] === false) {
			fwrite(STDERR, "cannot read $rel\n");
			exit(2);
		}
	}
	return $cache[$rel];
}

/* extract one top-level function body ('}' in column 0 ends it: module style) */
function func_src($rel, $func) {
	$src = src($rel);
	if (!preg_match('/function\s+'.preg_quote($func, '/').'\s*\(/', $src, $m, PREG_OFFSET_CAPTURE)) {
		return null;
	}
	$end = strpos($src, "\n}", $m[0][1]);
	return $end === false ? null : substr($src, $m[0][1], $end - $m[0][1] + 2);
}

/* first position of $needle in $src, or -1 */
function pos_of($src, $needle) {
	$p = strpos($src, $needle);
	return $p === false ? -1 : $p;
}

$r = src('backup/bin/restore.php');
$b = src('backup/bin/backup.php');
$c = src('backup/functions.inc/class.backup.php');
$j = func_src('backup/functions.inc/restore.php', 'backup_jstree_list_dir');

/* ---- F1: restore hooks behind --allow-restore-hooks ---- */

check('F1: getopt accepts --allow-restore-hooks',
	strpos($r, "array('restore::', 'items::', 'manifest::', 'allow-restore-hooks')") !== false);
check('F1: flag read into $allow_restore_hooks',
	strpos($r, "\$allow_restore_hooks = isset(\$vars['allow-restore-hooks'])") !== false);

foreach (array('pre_restore', 'post_restore') as $hook) {
	$exec = strpos($r, "exec(\$manifest['hooks']['$hook'])");
	check("F1: $hook exec site present", $exec !== false);
	if ($exec === false) {
		continue;
	}
	$guard = strrpos(substr($r, 0, $exec), 'if ($allow_restore_hooks) {');
	check("F1: $hook exec is guarded by the opt-in flag",
		$guard !== false && ($exec - $guard) < 500,
		'guard at '.var_export($guard, true).', exec at '.var_export($exec, true));
	$after = substr($r, $exec, 900);
	check("F1: $hook refusal notice names --allow-restore-hooks",
		strpos($after, '--allow-restore-hooks') !== false
		&& strpos($after, 'backup_log') !== false);
}
check('F1: show_opts() documents the flag',
	strpos($r, '--allow-restore-hooks. Run pre/post-restore hooks') !== false);

/* ---- F2: --items entry validation + quoting at the tar sink ---- */

$validator = func_src('backup/bin/restore.php', 'backup_restore_item_path');
check('F2: backup_restore_item_path() defined', $validator !== null);
if ($validator !== null) {
	eval($validator);

	$legit = array(
		'etc/asterisk/sip.conf'   => 'etc/asterisk/sip.conf',
		'/etc/asterisk/sip.conf'  => 'etc/asterisk/sip.conf', // leading / trimmed: stays inside the tarball tree
		'etc/asterisk/sip.conf/'  => 'etc/asterisk/sip.conf',
		'var/spool/asterisk/voicemail/default/1234/INBOX/msg0000.txt' => 'var/spool/asterisk/voicemail/default/1234/INBOX/msg0000.txt',
		'mysql-1.sql'             => 'mysql-1.sql',
		'file with spaces.txt'    => 'file with spaces.txt',
		// R9 (2026-11-16 review): real MoH/recording names; the path is
		// escapeshellarg()ed at the tar sink, '..' is only refused as a segment
		'var/lib/asterisk/moh/Música/canción (1).wav' => 'var/lib/asterisk/moh/Música/canción (1).wav',
		'var/lib/asterisk/sounds/custom/a+b@c.wav'    => 'var/lib/asterisk/sounds/custom/a+b@c.wav',
		'var/lib/asterisk/sounds/custom/a..wav'       => 'var/lib/asterisk/sounds/custom/a..wav',
	);
	foreach ($legit as $in => $want) {
		$got = backup_restore_item_path($in);
		check("F2: legit path accepted: $in", $got === $want,
			'backup_restore_item_path('.var_export($in, true).') = '.var_export($got, true));
	}

	$hostile = array(
		'../../etc/shadow'       => 'directory traversal',
		'etc/../etc/shadow'      => 'mid-path traversal',
		'../..'                  => 'bare traversal',
		'a;rm -rf /'             => 'semicolon command chaining',
		'`id`'                   => 'backtick substitution',
		'$(id)'                  => 'command substitution',
		'a|id'                   => 'pipeline',
		'a&id'                   => 'background',
		"a'b"                    => 'single quote',
		'a"b'                    => 'double quote',
		"etc/x\n../y"            => 'newline',
		"etc/x\t../y"            => 'tab',
		"etc/x\0y"               => 'null byte',
		'.'                      => 'dot segment',
		'./etc'                  => 'dot segment prefix',
		''                       => 'empty',
		'/'                      => 'root only',
	);
	foreach ($hostile as $in => $what) {
		$got = backup_restore_item_path($in);
		check("F2: hostile path rejected ($what)", $got === false,
			'backup_restore_item_path('.var_export($in, true).') = '.var_export($got, true));
	}

	check('F2: non-string entries rejected',
		backup_restore_item_path(array()) === false
		&& backup_restore_item_path(123) === false
		&& backup_restore_item_path(null) === false);

	check('F2: validated path quoted for the shell',
		escapeshellarg('./'.backup_restore_item_path('etc/asterisk/sip.conf')) === "'./etc/asterisk/sip.conf'");
}

check('F2: every item goes through backup_restore_item_path() at the sink',
	strpos($r, '$path = backup_restore_item_path($f);') !== false);
check('F2: item entries escapeshellarg()ed at the tar exec site',
	strpos($r, "\$cmd[] = escapeshellarg('./' . \$path);") !== false);
check('F2: invalid entries are skipped with a log line',
	strpos($r, 'Skipping restore of invalid file path') !== false);
check('F2: tar never runs with an empty member list (would extract everything)',
	strpos($r, 'if ($valid_paths) {') !== false);
check('F2: tarball path escapeshellarg()ed',
	strpos($r, "\$cmd[] = escapeshellarg(\$vars['restore']);") !== false);
check('F2: raw unquoted item concatenation removed',
	strpos($r, "'./' . trim(\$f, '/')") === false);
check('F2: --items unserialized without object instantiation',
	strpos($r, "unserialize(base64_decode(\$vars['items']), array('allowed_classes' => false))") !== false);

/* ---- F3: escapeshellarg at every named command sink ---- */

/* bin/backup.php: remote ssh build (key/port/user/host), output redirect,
   warm-spare restore.php system() (amp_conf/_tmpfile/items) */
check('F3: bin/backup.php ssh key quoted',
	strpos($b, "escapeshellarg(backup___(\$s[\$b->b['bu_server']]['key']))") !== false);
check('F3: bin/backup.php ssh port quoted',
	strpos($b, "escapeshellarg(\$s[\$b->b['bu_server']]['port'])") !== false);
check('F3: bin/backup.php ssh user/host quoted',
	strpos($b, "escapeshellarg(backup___(\$s[\$b->b['bu_server']]['user']))") !== false
	&& strpos($b, "escapeshellarg(backup___(\$s[\$b->b['bu_server']]['host']))") !== false);
check('F3: bin/backup.php redirect target quoted',
	strpos($b, "'> ' . escapeshellarg(\$b->b['_tmpfile'])") !== false);
check('F3: bin/backup.php restore command quotes AMPBIN',
	strpos($b, "escapeshellarg(\$amp_conf['AMPBIN'] . '/restore.php')") !== false);
check('F3: bin/backup.php restore command quotes --restore path',
	strpos($b, " --restore=' . escapeshellarg(\$b->b['_tmpfile'])") !== false);
check('F3: bin/backup.php restore command quotes --items payload',
	strpos($b, " --items=' . escapeshellarg(base64_encode(serialize(\$restore)))") !== false);
check('F3: bin/backup.php unquoted --restore removed',
	strpos($b, "'--restore=' . \$b->b['_tmpfile']") === false);

/* class.backup.php: ps pid from the lock file */
check('F3: lock-file pid quoted in ps command',
	strpos($c, "exec(ipbx_which('ps') . ' h ' . escapeshellarg(\$pid)") !== false);

/* class.backup.php: dir-copy tar (path, excludes, -C tmpdir) */
check('F3: tar cf source path quoted',
	strpos($c, "' cf - ' . escapeshellarg(\$i['path'])") !== false);
check('F3: tar --exclude entries quoted',
	strpos($c, '" --exclude=" . escapeshellarg($x)') !== false);
check('F3: raw --exclude=\$x quoting removed',
	strpos($c, '" --exclude=\'$x\'"') === false);
check('F3: tar xf -C destination quoted',
	strpos($c, "' xf - -C ' . escapeshellarg(\$this->b['_tmpdir'])") !== false);

/* class.backup.php: mysqldump credentials (tab-aligned '= . value' tokens) */
check('F3: mysqldump --host/--port/--user/--password quoted',
	preg_match("/'--host='\s*\.\s*escapeshellarg\(backup___\(/", $c) === 1
	&& preg_match("/'--port='\s*\.\s*escapeshellarg\(backup___\(/", $c) === 1
	&& preg_match("/'--user='\s*\.\s*escapeshellarg\(backup___\(/", $c) === 1
	&& preg_match("/'--password='\s*\.\s*escapeshellarg\(backup___\(/", $c) === 1);
check('F3: mysqldump database name quoted',
	strpos($c, "escapeshellarg(backup___(\$this->s[\$s]['dbname']))") !== false);
check('F3: mysqldump --ignore-table quoted',
	strpos($c, "'--ignore-table=' . escapeshellarg(backup___(\$this->s[\$s]['dbname'])") !== false);
check('F3: mysqldump output redirect quoted',
	preg_match('/\' > \'\s*\.\s*escapeshellarg\(\$sql_file\)/', $c) === 1);

/* class.backup.php: store_backup() scp; ssh sinks go through backup_ssh_command(),
 * which quotes the remote command twice (behavior: backup_ssh_safety_test.php) */
check('F3: store_backup scp key quoted',
	substr_count($c, "escapeshellarg(\$s['key'])") === 1);
check('F3: store_backup scp user@host quoted',
	substr_count($c, "escapeshellarg(\$s['user']) . '\@' . escapeshellarg(\$s['host'])") === 1);
check('F3: store_backup scp -P port quoted',
	substr_count($c, "'-P ' . escapeshellarg(\$s['port'])") === 1);
check('F3: store_backup ssh mkdir via backup_ssh_command, path quoted for the remote shell',
	strpos($c, "backup_ssh_command(\$s['key'], \$s['user'], \$s['host'], \$s['port'],") !== false
	&& strpos($c, "'mkdir -p ' . escapeshellarg(\$s['path']") !== false);
check('F3: store_backup scp destination path quoted',
	strpos($c, ". ':' . escapeshellarg(\$s['path'] . '/' . \$this->b['_dirname'])") !== false);

/* class.backup.php: maintenance() ssh ls + rm */
check('F3: maintenance ssh ls + rm via backup_ssh_command (2 sinks)',
	substr_count($c, "backup_ssh_command(\$data['key'], \$data['user'], \$data['host'], \$data['port'],") === 2);
check('F3: maintenance ssh ls -1 path quoted',
	strpos($c, "'ls -1 ' . escapeshellarg(") !== false);
check('F3: maintenance ssh rm path quoted',
	strpos($c, "'rm ' . escapeshellarg(") !== false);
check('F3: class.backup.php unquoted user@host removed',
	strpos($c, "\$s['user'] . '\@' . \$s['host']") === false);

/* functions.inc/restore.php: jstree ssh listing */
check('F3: jstree ssh listing function found', $j !== null);
if ($j !== null) {
	/* the old '"cd ' . escapeshellarg(...)' form sat inside local double quotes,
	 * where $() still expanded (R1, 2026-11-16 review) */
	check('F3: jstree ssh via backup_ssh_command',
		strpos($j, "backup_ssh_command(\$s['key'], \$s['user'], \$s['host'], \$s['port'], \$remote)") !== false);
	check('F3: jstree remote cd path quoted for the remote shell',
		strpos($j, "'cd ' . escapeshellarg(\$s['path'] . '/' . \$path)") !== false);
	check('F3: jstree ssh unquoted user@host removed',
		strpos($j, "\$s['user'] . '\@' . \$s['host']") === false);
	check('F3: jstree path no longer pre-mangled with escapeshellcmd (double escaping)',
		strpos($j, 'escapeshellcmd($path)') === false);
}

/* ---- F4: empty-dump division guard ---- */

check('F4: both progress calculations guard $lines',
	substr_count($r, '$lines > 0 ? floor((1 - ($lines - $linecount) / $lines) * 100) : 0') === 2);
check('F4: unguarded division removed',
	strpos($r, '= floor((1 - ($lines - $linecount) / $lines) * 100);') === false);

/* ---- F5: unserialize hardening (array/scalar payloads only) ---- */

check('F5: restore.php astdb payload hardened',
	strpos($r, "unserialize(\$file[0], array('allowed_classes' => false))") !== false);
/* TD-55 (2026-11-16): a fresh install of the backup module died with
 * "mysqli_real_escape_string(): Argument #2 must be of type string, array
 * given": install.php built the default backup with $new['email'][] = '',
 * an array bound into backup_put_backup()'s INSERT. email is one string. */
$inst = file_get_contents($root.'/backup/install.php');
/* TD-55 decision (user, 2026-11-16): backup, bulkextensions and bulkdids join
 * the modules a fresh install_amp installs; the other optional modules stay
 * out (documented in MIGRATION_GUIDE.md). */
$amp = file_get_contents($root.'/framework/install_amp');
$base = preg_match("/\\\$base_modules = array\\('framework','core'[^;]*\\);/", $amp, $bm) ? $bm[0] : '';
foreach (array('backup', 'bulkextensions', 'bulkdids') as $m) {
	check("TD-55: fresh install includes $m", strpos($base, "'$m'") !== false);
}
foreach (array('digium_phones', 'dahdiconfig', 'motif', 'phpinfo', 'queuemetrics') as $m) {
	check("TD-55: fresh install still leaves optional $m out", $base !== '' && strpos($base, "'$m'") === false);
}
check('TD-55: default backup email is a string, not an array',
	strpos($inst, "\$new['email'][]") === false && strpos($inst, "\$new['email']                 = '';") !== false);

check('F5: backup.php astdb payload hardened',
	strpos($b, "unserialize(\$vars['data'], array('allowed_classes' => false))") !== false);

/* ---- summary ---- */

if ($php_messages > 0) {
	echo "$php_messages PHP message(s) were raised\n";
}
if ($failures) {
	echo "\n$failures test(s) FAILED\n";
	exit(1);
}
echo "\nALL PASS\n";
exit(0);
