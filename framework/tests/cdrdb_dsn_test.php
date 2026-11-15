<?php
/*
 * Deterministic test for the CDR database DSN building shared by
 * bootstrap.php ($cdrdb), backup/bin/restore.php and the cdr module
 * (page.cdr.php, install.php): issabelpbx_db_host_dsn() splits the host
 * setting and issabelpbx_cdrdb_dsn() builds the bootstrap/restore array DSN.
 *
 * bootstrap.php cannot be included here (it connects to the databases), so
 * the two functions are extracted from its source with the tokenizer and
 * evaluated alone.
 *
 * Usage: php -d error_reporting=-1 framework/tests/cdrdb_dsn_test.php
 * Prints one PASS/FAIL line per assertion; exits 1 when any assertion fails.
 */

error_reporting(E_ALL);
$php_messages = array();
set_error_handler(function ($errno, $errstr, $errfile, $errline) {
	$GLOBALS['php_messages'][] = "$errstr at ".basename($errfile).":$errline";
	return true;
});

$repo = dirname(__DIR__, 2);
$bootstrap = $repo.'/framework/amp_conf/htdocs/admin/bootstrap.php';

$failures = 0;
function check($name, $ok, $detail = '') {
	global $failures;
	echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
	if (!$ok) {
		$failures++;
	}
}

/* Return the source of the top-level function $name in $file, or ''. */
function extract_function($file, $name) {
	$tokens = token_get_all(file_get_contents($file));
	$count = count($tokens);
	for ($i = 0; $i < $count; $i++) {
		if (!is_array($tokens[$i]) || $tokens[$i][0] !== T_FUNCTION) {
			continue;
		}
		$j = $i + 1;
		while ($j < $count && is_array($tokens[$j]) && $tokens[$j][0] === T_WHITESPACE) {
			$j++;
		}
		if (!is_array($tokens[$j]) || $tokens[$j][0] !== T_STRING || $tokens[$j][1] !== $name) {
			continue;
		}
		$src = '';
		$depth = 0;
		$opened = false;
		for ($k = $i; $k < $count; $k++) {
			$text = is_array($tokens[$k]) ? $tokens[$k][1] : $tokens[$k];
			$src .= $text;
			if ($text === '{' || (is_array($tokens[$k]) && in_array($tokens[$k][0], array(T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES), true))) {
				$depth++;
				$opened = true;
			} elseif ($text === '}') {
				$depth--;
				if ($opened && $depth === 0) {
					return $src;
				}
			}
		}
	}
	return '';
}

foreach (array('issabelpbx_db_host_dsn', 'issabelpbx_cdrdb_dsn') as $fn) {
	$src = extract_function($bootstrap, $fn);
	check("bootstrap.php defines $fn()", $src !== '');
	if ($src !== '' && !function_exists($fn)) {
		eval($src);
	}
}
if (!function_exists('issabelpbx_db_host_dsn') || !function_exists('issabelpbx_cdrdb_dsn')) {
	echo "$failures FAILED\n";
	exit(1);
}

// issabelpbx_db_host_dsn(): every accepted host form
$hosts = array(
	'plain host'       => array('db.example.com', array('hostspec' => 'db.example.com')),
	'host:port'        => array('db.example.com:3307', array('hostspec' => 'db.example.com', 'port' => 3307)),
	'[ipv6]:port'      => array('[::1]:3307', array('hostspec' => '::1', 'port' => 3307)),
	'bare [ipv6]'      => array('[::1]', array('hostspec' => '::1')),
	'unbracketed ipv6' => array('fd00::10', array('hostspec' => 'fd00::10')),
	'unix socket'      => array('unix(/var/lib/mysql/mysql.sock)',
		array('protocol' => 'unix', 'hostspec' => 'localhost', 'socket' => '/var/lib/mysql/mysql.sock')),
);
foreach ($hosts as $label => $case) {
	$got = issabelpbx_db_host_dsn($case[0]);
	check("host $label", $got === $case[1], var_export($got, true));
}

$secret = 'S3cr3t-t16a';
$base = array(
	'AMPDBENGINE' => 'mysql', 'AMPDBHOST' => 'localhost', 'AMPDBUSER' => 'asteriskuser',
	'AMPDBPASS' => $secret, 'CDRDBTYPE' => '', 'CDRDBHOST' => '', 'CDRDBUSER' => '',
	'CDRDBPASS' => '', 'CDRDBPORT' => '', 'CDRDBNAME' => '',
);
function cdrdb($overrides) {
	global $base;
	return issabelpbx_cdrdb_dsn(array_merge($base, $overrides));
}

// issabelpbx_cdrdb_dsn(): bootstrap/restore semantics
$dsn = cdrdb(array());
check('defaults: mysql engine maps to mysqli', $dsn['phptype'] === 'mysqli', var_export($dsn, true));
check('defaults: AMPDB host/user/password, port 3306, asteriskcdrdb',
	$dsn['hostspec'] === 'localhost' && $dsn['username'] === 'asteriskuser' && $dsn['password'] === $secret
	&& (string) $dsn['port'] === '3306' && $dsn['database'] === 'asteriskcdrdb', var_export($dsn, true));
$dsn = cdrdb(array('CDRDBTYPE' => 'mysqli'));
check('CDRDBTYPE mysqli kept', $dsn['phptype'] === 'mysqli', $dsn['phptype']);
$dsn = cdrdb(array('CDRDBHOST' => 'db.example.com'));
check('plain CDRDBHOST', $dsn['hostspec'] === 'db.example.com' && (string) $dsn['port'] === '3306', var_export($dsn, true));
$dsn = cdrdb(array('CDRDBHOST' => 'db.example.com:3307'));
check('host:port split', $dsn['hostspec'] === 'db.example.com' && (string) $dsn['port'] === '3307', var_export($dsn, true));
$dsn = cdrdb(array('CDRDBHOST' => '[::1]:3307'));
check('[::1]:3307 split', $dsn['hostspec'] === '::1' && (string) $dsn['port'] === '3307', var_export($dsn, true));
$dsn = cdrdb(array('CDRDBHOST' => '[::1]'));
check('[::1] unbracketed, default port', $dsn['hostspec'] === '::1' && (string) $dsn['port'] === '3306', var_export($dsn, true));
$dsn = cdrdb(array('CDRDBHOST' => 'unix(/var/lib/mysql/mysql.sock)'));
check('unix(socket) host', isset($dsn['protocol'], $dsn['socket']) && $dsn['protocol'] === 'unix'
	&& $dsn['socket'] === '/var/lib/mysql/mysql.sock' && $dsn['hostspec'] === 'localhost', var_export($dsn, true));
$dsn = cdrdb(array('AMPDBHOST' => 'unix(/run/mysqld/mysqld.sock)'));
check('AMPDBHOST fallback is split too', isset($dsn['socket']) && $dsn['socket'] === '/run/mysqld/mysqld.sock', var_export($dsn, true));
$dsn = cdrdb(array('CDRDBHOST' => 'db.example.com:3307', 'CDRDBPORT' => '3310'));
check('explicit CDRDBPORT wins over host:port', $dsn['hostspec'] === 'db.example.com' && (string) $dsn['port'] === '3310', var_export($dsn, true));
$dsn = cdrdb(array('CDRDBHOST' => '[::1]:3307', 'CDRDBPORT' => '3310'));
check('explicit CDRDBPORT wins over [ipv6]:port', $dsn['hostspec'] === '::1' && (string) $dsn['port'] === '3310', var_export($dsn, true));
$dsn = cdrdb(array('CDRDBUSER' => 'cdruser', 'CDRDBPASS' => 'cdrpass', 'CDRDBNAME' => 'cdrs'));
check('CDRDB user/password/name win', $dsn['username'] === 'cdruser' && $dsn['password'] === 'cdrpass'
	&& $dsn['database'] === 'cdrs', var_export($dsn, true));
check('no PHP messages', empty($php_messages), implode(' | ', $php_messages));

// Every caller goes through the shared helpers, none keeps its own host:port regex.
$callers = array(
	'framework/amp_conf/htdocs/admin/bootstrap.php' => 'issabelpbx_cdrdb_dsn(',
	'backup/bin/restore.php' => 'issabelpbx_cdrdb_dsn(',
	'cdr/page.cdr.php' => 'issabelpbx_db_host_dsn(',
	'cdr/install.php' => 'issabelpbx_db_host_dsn(',
);
foreach ($callers as $file => $call) {
	$src = file_get_contents($repo.'/'.$file);
	$uses = substr_count($src, $call) - ($file === 'framework/amp_conf/htdocs/admin/bootstrap.php' ? 1 : 0);
	check("$file calls $call...)", $uses >= 1);
	check("$file has no own host:port regex", strpos($src, "'/^([^:]+):(\\d+)$/'") === false
		|| $file === 'framework/amp_conf/htdocs/admin/bootstrap.php' && substr_count($src, "'/^([^:]+):(\\d+)$/'") === 1);
}

echo ($failures === 0 ? "ALL PASS\n" : "$failures FAILED\n");
exit($failures === 0 ? 0 : 1);
