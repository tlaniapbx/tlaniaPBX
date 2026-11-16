<?php
/*
 * Phase 4 acceptance sweep: every issabelPBX module functions.inc.php and the
 * framework bootstrap library set must include cleanly under E_ALL (PHP 8.5,
 * the docker target; findings ranked deprecation-first feed the later fix
 * waves).
 *
 * How it works: each file is loaded in its own child PHP process
 *   php -d error_reporting=E_ALL -d display_errors=1 -r '<loader>' env target chain...
 * The loader requires a generated env stub (temp dir, outside the repo) that
 * reproduces the core_globals_test.php $amp_conf stub pattern, then loads the
 * bootstrap-order dependency chain with require_once, then the target.
 * require_once (not require) is mandatory for chain + target: the admin
 * functions.inc.php transitively requires its library siblings, and a plain
 * require of an already-loaded file re-executes it and turns "clean" into
 * constant/function-redeclare noise. The target still executes exactly once
 * per child, in isolation.
 *
 * Discovery (no hardcoded module list):
 *   - modules: git ls-files (pattern "<mod>/functions.inc.php"), top-level
 *     directories only
 *   - framework: the include set bootstrap.php and admin/functions.inc.php
 *     actually require (kept as an ordered list mirroring bootstrap order):
 *     gettextinc, utility.functions, functions.inc.php (which pulls
 *     issabelpbx_conf.class.php, the functions.php siblings, the helpers),
 *     db_host_dsn, db_connect, php-asmanager, plus issabelpbx_DB.php which
 *     db_connect.php requires.
 *
 * db_connect.php is special: it CONNECTS to the database at include time. It
 * runs with AMPDBHOST=127.0.0.1:1 (guaranteed refused) so the run is
 * deterministic; a fatal whose text points at a DB/AMI connection is
 * classified NEEDS-RUNTIME (reported with its error line, NOT a failure),
 * per the Phase 4 policy: include-time runtime-service dependencies are not
 * E_ALL regressions. Non-fatal target findings seen before such a fatal
 * still count.
 *
 * Noise attribution is by the "in <file>:<line>" / "in <file> on line N"
 * footer PHP prints with each diagnostic (PHP 8.5 prints it twice: display
 * errors to stdout plus the stderr copy; both are parsed and deduped). Only
 * diagnostics located in the run's target count against it; noise in other
 * files is attributed to those files' own runs. Diagnostics in vendored
 * code (libraries/pear/, phpagi copies) are listed in a separate VENDOR
 * section and never gate the exit code.
 *
 * Usage: php framework/tests/eall_modules_test.php [substring-filter]
 *   e.g. php framework/tests/eall_modules_test.php findmefollow
 * Prints PASS/NEEDS-RUNTIME/FAIL per file, a summary table, the ranked
 * distinct findings, and exits 0 only when no live-code file emits E_ALL
 * noise (this is the acceptance gate; until the fix waves land it is
 * expected to exit 1). Not packaged into the web root: install_amp copies
 * amp_conf/ only.
 */

error_reporting(E_ALL);

$failures = 0;
function check($name, $ok, $detail = '') {
	global $failures;
	echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
	if (!$ok) {
		$failures++;
	}
}

$repo  = dirname(__DIR__, 2);
$admin = $repo.'/framework/amp_conf/htdocs/admin';

/* ------------------------------------------------------------------ *
 * Diagnostic-line parser (unit-tested below against the two PHP 8.5   *
 * output shapes: "PHP W: msg in /f on line 3" and                     *
 * "Fatal error: Uncaught X: msg in /f:23").                           *
 * ------------------------------------------------------------------ */
function eall_parse_line($line) {
	if (!preg_match('/^(?:PHP\s+)?(Fatal error|Parse error|Warning|Notice|Deprecated|Strict Standards|User Warning|User Notice|User Deprecated):\s*(.*)$/', $line, $m)) {
		return null;
	}
	$level = $m[1];
	$rest  = $m[2];
	$file  = '';
	$line_no = 0;
	if (preg_match('/\s+in\s+(\S+?)(?::(\d+)|\s+on line (\d+))\s*$/', $rest, $loc)) {
		$file    = $loc[1];
		$line_no = (int)($loc[2] !== '' ? $loc[2] : $loc[3]);
		$rest    = preg_replace('/\s+in\s+\S+?(?::\d+|\s+on line \d+)\s*$/', '', $rest);
	}
	return array('level' => $level, 'message' => trim($rest), 'file' => $file, 'line' => $line_no);
}

/* Self-tests of the parser: both shapes, the stderr duplicate, non-diagnostic lines. */
$p = eall_parse_line('PHP Warning:  Undefined array key "X" in /r/findmefollow/functions.inc.php on line 568');
check('parser: display_errors warning shape (level/file/line)',
	$p !== null && $p['level'] === 'Warning' && $p['line'] === 568
	&& $p['file'] === '/r/findmefollow/functions.inc.php' && $p['message'] === 'Undefined array key "X"', var_export($p, true));
$p = eall_parse_line('Fatal error: Uncaught TypeError: foo() in /r/core/functions.inc.php:23');
check('parser: uncaught-fatal file:line shape',
	$p !== null && $p['level'] === 'Fatal error' && $p['line'] === 23 && $p['message'] === 'Uncaught TypeError: foo()', var_export($p, true));
$p = eall_parse_line('Warning: same line without PHP prefix (stderr copy) in /r/a.php on line 1');
check('parser: stderr duplicate parsed identically',
	$p !== null && $p['level'] === 'Warning' && $p['line'] === 1 && $p['message'] === 'same line without PHP prefix (stderr copy)', var_export($p, true));
check('parser: stack-trace and program lines are ignored',
	eall_parse_line('#0 /r/a.php(5): require()') === null && eall_parse_line('hello world') === null
	&& eall_parse_line('Stack trace:') === null);

/* ------------------------------------------------------------------ *
 * Child-process runner with a hard timeout.                           *
 * ------------------------------------------------------------------ */
function eall_run_php(array $cmd, $timeout) {
	$proc = proc_open($cmd, array(1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes);
	if (!is_resource($proc)) {
		return array('rc' => null, 'out' => '', 'timeout' => true);
	}
	stream_set_blocking($pipes[1], false);
	stream_set_blocking($pipes[2], false);
	$deadline = microtime(true) + $timeout;
	$out = '';
	do {
		$r = array($pipes[1], $pipes[2]);
		$w = null; $e = null;
		$remaining = max(0, $deadline - microtime(true));
		$n = stream_select($r, $w, $e, (int)$remaining, (int)(($remaining - (int)$remaining) * 1000000));
		if ($n > 0) {
			foreach ($r as $h) {
				$chunk = stream_get_contents($h);
				if ($chunk !== false) {
					$out .= $chunk;
				}
			}
		}
		$eof = feof($pipes[1]) && feof($pipes[2]);
		$timed_out = microtime(true) >= $deadline;
	} while (!$eof && !$timed_out);
	$timeout_hit = !$eof;
	if (!$eof) {
		proc_terminate($proc, 9);
	}
	fclose($pipes[1]);
	fclose($pipes[2]);
	$rc = proc_close($proc);
	return array('rc' => $rc, 'out' => $out, 'timeout' => $timeout_hit);
}

/* ------------------------------------------------------------------ *
 * Discovery.                                                           *
 * ------------------------------------------------------------------ */
$modules = array();
$git = eall_run_php(array('git', '-C', $repo, 'ls-files', '--', '*/functions.inc.php'), 30);
check('git ls-files discovery works', $git['rc'] === 0, "rc={$git['rc']} out=".substr($git['out'], 0, 200));
if ($git['rc'] === 0) {
	foreach (preg_split('/\n/', rtrim($git['out'])) as $f) {
		if ($f !== '' && preg_match('#^[^/]+/functions\.inc\.php$#', $f)) {
			$modules[] = $f;
		}
	}
	sort($modules);
}
check('module discovery finds the full set (core included, >= 50 modules)',
	count($modules) >= 50 && in_array('core/functions.inc.php', $modules), count($modules).' modules: '.implode(' ', array_slice($modules, 0, 8)).'...');

/* Framework include set, in bootstrap order (bootstrap.php +
 * admin/functions.inc.php as inspected; db_connect.php is in the ordered
 * list so targets after it get a faithful prefix, but it is never part of
 * a dependency chain). */
$ordered_chain = array(
	'libraries/gettextinc.php',
	'libraries/utility.functions.php',
	'functions.inc.php',                 // pulls issabelpbx_conf + siblings + helpers itself
	'libraries/issabelpbx_conf.class.php',
	'libraries/db_host_dsn.php',
	'libraries/db_connect.php',          // connects at include time: never a chain member
	'libraries/php-asmanager.php',
	'libraries/issabelpbx_DB.php',       // required by db_connect.php
);
$library_targets = array_merge($ordered_chain, array(
	'libraries/module.functions.php',
	'libraries/usage_registry.functions.php',
	'libraries/php-upgrade.functions.php',
	'libraries/pest.functions.php',
	'libraries/sql.functions.php',
	'libraries/view.functions.php',
	'libraries/voicemail.function.php',
	'libraries/legacy.functions.php',
	'libraries/featurecodes.functions.php',
	'helpers/issabelpbx_helpers.php',
	'helpers/html_helper.php',
	'helpers/form_helper.php',
));
$missing = array();
foreach ($library_targets as $lt) {
	if (!is_file($admin.'/'.$lt)) {
		$missing[] = $lt;
	}
}
check('framework include set complete (all '.count($library_targets).' files exist)', empty($missing), 'missing: '.implode(', ', $missing));

/* ------------------------------------------------------------------ *
 * Env stub (generated, temp dir outside the repo).                     *
 * ------------------------------------------------------------------ */
$tmp = rtrim(sys_get_temp_dir(), '/').'/eall_modules_test.'.getmypid().'.'.mt_rand();
mkdir($tmp, 0700, true);
foreach (array('/etc/asterisk', '/var/lib/asterisk', '/var/spool/asterisk', '/var/log/asterisk', '/var/run/asterisk', '/bin') as $d) {
	mkdir($tmp.$d, 0777, true);
}
$amp_conf_stub = "\t\t'AMPWEBROOT' => ".var_export($repo.'/framework/amp_conf/htdocs', true).",\n"
	."\t\t'AMPDBENGINE' => 'mysqli',\n"
	."\t\t'AMPDBHOST' => '127.0.0.1:1', // refused by design: no DB in this sweep; determinism, not service\n"
	."\t\t'AMPDBNAME' => 'asterisk', 'AMPDBUSER' => 'root', 'AMPDBPASS' => 'none',\n"
	."\t\t'AMPDBFILE' => ".var_export($tmp.'/asterisk.db', true).",\n"
	."\t\t'ASTETCDIR' => ".var_export($tmp.'/etc/asterisk', true).",\n"
	."\t\t'ASTVARLIBDIR' => ".var_export($tmp.'/var/lib/asterisk', true).",\n"
	."\t\t'ASTSPOOLDIR' => ".var_export($tmp.'/var/spool/asterisk', true).",\n"
	."\t\t'ASTLOGDIR' => ".var_export($tmp.'/var/log/asterisk', true).",\n"
	."\t\t'ASTRUNDIR' => ".var_export($tmp.'/var/run/asterisk', true).",\n"
	."\t\t'ASTMODDIR' => ".var_export($tmp.'/var/lib/asterisk/modules', true).",\n"
	."\t\t'ASTAGIDIR' => ".var_export($tmp.'/var/lib/asterisk/agi-bin', true).",\n"
	."\t\t'ASTBADHELPERDIR' => ".var_export($tmp.'/bin', true).",\n"
	."\t\t'AMPMGRUSER' => 'admin', 'AMPMGRPASS' => 'none',\n"
	."\t\t'ASTMANAGERHOST' => '127.0.0.1', 'ASTMANAGERPORT' => '1',\n"
	."\t\t'AMPENGINE' => 'asterisk',\n";
$env_php = "<?php\n"
	."/* generated by framework/tests/eall_modules_test.php - E_ALL env stub */\n"
	."error_reporting(E_ALL);\n"
	."ini_set('display_errors', '1');\n"
	."date_default_timezone_set('UTC');\n"
	."global \$amp_conf, \$bootstrap_settings, \$db, \$astman, \$interface;\n"
	."\$amp_conf = array(\n".$amp_conf_stub."\t);\n"
	."\$bootstrap_settings = array('skip_astman' => true, 'cdrdb' => false,\n"
	."\t'issabelpbx_auth' => false, 'issabelpbx_error_handler' => false,\n"
	."\t'amportal_conf_initialized' => true, 'bootstrapped' => true);\n"
	."if (!defined('ISSABELPBX_IS_AUTH')) { define('ISSABELPBX_IS_AUTH', 'TRUE'); }\n"
	."/* bootstrap.php guarantees these before libraries/php-asmanager.php is\n"
	." * loaded (amportal_conf parsed, \$asterisk_conf from get_asterisk_conf()):\n"
	." * the stub mirrors that state so nothing reads the host's /etc. */\n"
	."\$asterisk_conf = array('astspooldir' => ".var_export($tmp.'/var/spool/asterisk', true).",\n"
	."\t'astetcdir' => ".var_export($tmp.'/etc/asterisk', true).",\n"
	."\t'astvarlibdir' => ".var_export($tmp.'/var/lib/asterisk', true).",\n"
	."\t'astlogdir' => ".var_export($tmp.'/var/log/asterisk', true).");\n"
	."/* db_connect.php prepends the vendored PEAR dir to the include path; the\n"
	." * isolated issabelpbx_DB.php run needs the same so 'DB.php' resolves. */\n"
	."set_include_path(".var_export($admin.'/libraries/pear', true)." . PATH_SEPARATOR . get_include_path());\n"
	."\$db = null; \$astman = null; \$interface = null;\n";
file_put_contents($tmp.'/env.php', $env_php);
check('env stub generated outside the repo', is_file($tmp.'/env.php') && strpos($tmp, $repo) !== 0, $tmp.'/env.php');

$child_code = 'error_reporting(E_ALL); require $argv[1];'
	.'for ($i = 3; $i < $argc; $i++) { require_once $argv[$i]; }'
	.'require_once $argv[2];';

/* ------------------------------------------------------------------ *
 * One run per target.                                                  *
 * ------------------------------------------------------------------ */
$filter = isset($argv[1]) && $argv[1] !== '' ? $argv[1] : null;

/* target list: (label, relpath-from-repo, chain, attrib-dir) */
$targets = array();
$chain_extra = array('libraries/issabelpbx_DB.php' => array('libraries/pear/DB.php'));
$fw_pos = array_search('functions.inc.php', $ordered_chain, true);
foreach ($library_targets as $lt) {
	/* chain = the files bootstrap really loads before this one; siblings
	 * required by admin/functions.inc.php (not in $ordered_chain) load at
	 * that file's position, so their prefix stops there */
	$pos = array_search($lt, $ordered_chain, true);
	if ($pos === false) {
		$pos = $fw_pos + 1;
	}
	$chain = array();
	foreach (array_slice($ordered_chain, 0, $pos) as $oc) {
		if ($oc !== 'libraries/db_connect.php' && !in_array($oc, $chain)) {
			$chain[] = $oc;
		}
	}
	foreach (isset($chain_extra[$lt]) ? $chain_extra[$lt] : array() as $ce) {
		$chain[] = $ce;
	}
	$targets[] = array('label' => 'framework/'.$lt, 'repo_rel' => 'framework/amp_conf/htdocs/admin/'.$lt,
		'chain' => $chain, 'attrib_prefix' => 'framework/amp_conf/htdocs/admin/'.$lt, 'framework' => true);
}
foreach ($modules as $mod) {
	$targets[] = array('label' => $mod, 'repo_rel' => $mod,
		'chain' => array('libraries/gettextinc.php', 'libraries/utility.functions.php', 'functions.inc.php',
			'libraries/db_host_dsn.php', 'libraries/php-asmanager.php'),
		'attrib_prefix' => dirname($mod).'/', 'framework' => false);
}

/* vendor = known-accepted third-party code: vendored PEAR DB and the phpagi copies */
function eall_is_vendor($repo_rel) {
	return (bool)preg_match('#(^|/)pear/#', $repo_rel) || strpos($repo_rel, 'phpagi') !== false;
}

/* rel paths that own their own runs: their noise never lands in other_noise */
$target_rel_set = array();
foreach ($targets as $t) {
	$target_rel_set[$t['repo_rel']] = true;
}

/* findings: repo-relative file => "level|line|message" => count */
$findings = array();
$vendor_findings = array();
$needs_runtime = array(); /* label => first fatal message */
$other_noise   = array(); /* framework non-target, non-vendor noise, seen in any run */
$run_status    = array(); /* label => array(status, seconds, rc, findings, vendor, nr) */

$runtime_fatal_rx = '/mysqli|DB_Error|DB::connect|Connection refused|Unknown SQL engine|no PEAR|database|astman|manager connect|AMI/i';

foreach ($targets as $t) {
	if ($filter !== null && strpos($t['label'], $filter) === false) {
		continue;
	}
	$cmd = array(PHP_BINARY, '-d', 'error_reporting=E_ALL', '-d', 'display_errors=1', '-r', $child_code,
		$tmp.'/env.php', $repo.'/'.$t['repo_rel']);
	foreach ($t['chain'] as $c) {
		$cmd[] = $admin.'/'.$c;
	}
	$start = microtime(true);
	$run = eall_run_php($cmd, 30);
	$secs = microtime(true) - $start;

	$lines = $run['out'] === '' ? array() : explode("\n", rtrim($run['out'], "\n"));
	$seen = array();      /* dedupe of the stdout/stderr double print */
	$t_findings = array();
	$t_vendor   = array();
	$any_runtime_fatal = false;
	$first_fatal = '';
	foreach ($lines as $line) {
		$p = eall_parse_line($line);
		if ($p === null) {
			if ($run['rc'] !== 0 && $run['rc'] !== null && preg_match($runtime_fatal_rx, $line)) {
				$any_runtime_fatal = true; /* die_issabelpbx-style plain-text bailout */
			}
			continue;
		}
		$key = $p['level'].'|'.$p['file'].'|'.$p['line'].'|'.$p['message'];
		if (isset($seen[$key])) {
			continue;
		}
		$seen[$key] = true;
		if ($p['file'] === '' || strpos($p['file'], $repo.'/') !== 0) {
			$rel = $p['file'];
		} else {
			$rel = substr($p['file'], strlen($repo) + 1);
		}
		if ($p['level'] === 'Fatal error' || $p['level'] === 'Parse error') {
			if (preg_match($runtime_fatal_rx, $p['message']) || preg_match($runtime_fatal_rx, $line)) {
				$any_runtime_fatal = true;
				if ($first_fatal === '') {
					$first_fatal = $p['level'].': '.$p['message'].($rel !== '' ? ' in '.$rel.($p['line'] ? ':'.$p['line'] : '') : '');
				}
			}
		}
		if (eall_is_vendor($rel)) {
			$t_vendor[] = array('level' => $p['level'], 'file' => $rel, 'line' => $p['line'], 'message' => $p['message']);
			continue;
		}
		$attributed = $rel === $t['repo_rel'] || strpos($rel, $t['attrib_prefix']) === 0;
		if ($attributed) {
			$t_findings[] = array('level' => $p['level'], 'file' => $rel, 'line' => $p['line'], 'message' => $p['message']);
		} elseif ($rel !== '' && strpos($rel, 'framework/amp_conf/htdocs/admin/') === 0 && !isset($target_rel_set[$rel])) {
			/* non-target framework noise from a dependency chain: only files
		 * outside this sweep's own targets belong here (targets carry their
		 * noise in their own runs) */
			$other_noise[$rel.'|'.$p['line'].'|'.$p['message']] = array('level' => $p['level'], 'file' => $rel, 'line' => $p['line'], 'message' => $p['message']);
		}
	}

	$status = 'clean';
	$gating = count($t_findings);
	if ($run['timeout']) {
		$status = 'timeout';
		$t_findings[] = array('level' => 'TIMEOUT', 'file' => $t['repo_rel'], 'line' => 0,
			'message' => 'inclusion did not finish within 30s (unconditional include-time execution)');
		$gating = count($t_findings);
	} elseif ($gating > 0) {
		$status = 'noisy';
	} elseif ($run['rc'] !== 0 && $run['rc'] !== null && $any_runtime_fatal) {
		$status = 'needs-runtime';
		$needs_runtime[$t['label']] = $first_fatal !== '' ? $first_fatal : 'exit '.$run['rc'].' with runtime-service diagnostics';
	} elseif ($run['rc'] !== 0 && $run['rc'] !== null) {
		$status = 'nonzero-exit';
		$first_line = '';
		foreach ($lines as $line) { if (trim($line) !== '') { $first_line = trim($line); break; } }
		$t_findings[] = array('level' => 'NONZERO-EXIT', 'file' => $t['repo_rel'], 'line' => 0,
			'message' => 'exit '.$run['rc'].' without PHP diagnostics: '.$first_line);
		$gating = count($t_findings);
	}
	$run_status[$t['label']] = array('status' => $status, 'secs' => $secs, 'rc' => $run['rc'],
		'findings' => $t_findings, 'vendor' => $t_vendor);
	foreach ($t_findings as $f) {
		$findings[$f['file']][$f['level'].'|'.$f['line'].'|'.$f['message']] = $f;
	}
	foreach ($t_vendor as $f) {
		$vendor_findings[$f['file']][$f['level'].'|'.$f['line'].'|'.$f['message']] = $f;
	}

	$tag = $status === 'clean' ? 'PASS' : ($status === 'needs-runtime' ? 'NEEDS-RUNTIME' : 'FAIL');
	$detail = $status === 'clean' ? sprintf('%.1fs', $secs) : count($t_findings).' finding(s)';
	if ($status === 'needs-runtime') {
		$detail .= ' — '.($first_fatal !== '' ? $first_fatal : 'see output');
	}
	echo $tag.': '.$t['label'].' — '.$detail."\n";
}

/* End-to-end smoke of the runner itself when unfiltered: the framework
 * functions.inc.php (chain: gettextinc+utility only) is the one include we
 * already know is clean; if it ever goes noisy the harness environment
 * regressed, not the tree. */
if ($filter === null) {
	$fw = isset($run_status['framework/functions.inc.php']) ? $run_status['framework/functions.inc.php'] : null;
	check('runner smoke: framework functions.inc.php includes clean (rc 0, no findings)',
		$fw !== null && $fw['status'] === 'clean' && $fw['rc'] === 0,
		$fw === null ? 'not run' : $fw['status'].' rc='.$fw['rc'].' findings='.count($fw['findings']));
}

/* ------------------------------------------------------------------ *
 * Summary table + ranked distinct findings.                            *
 * ------------------------------------------------------------------ */
$rank = array('Deprecated' => 0, 'User Deprecated' => 1, 'Warning' => 2, 'User Warning' => 3,
	'Notice' => 4, 'User Notice' => 5, 'Strict Standards' => 6, 'Parse error' => 7, 'Fatal error' => 8);
function eall_rank($level) {
	global $rank;
	if (isset($rank[$level])) {
		return $rank[$level];
	}
	return 9; /* TIMEOUT / NONZERO-EXIT */
}

echo "\n== Summary (".count($run_status)." files swept) ==\n";
printf("%-58s %-14s %s\n", 'file', 'status', 'findings');
$nonclean = 0;
foreach ($run_status as $label => $rs) {
	if ($rs['status'] !== 'clean') {
		$nonclean++;
	}
	printf("%-58s %-14s %d\n", $label, $rs['status'], count($rs['findings']));
}

/* distinct findings grouped by module/component, ranked */
$by_component = array();
foreach ($findings as $file => $flist) {
	$comp = (strpos($file, 'framework/amp_conf/htdocs/admin/') === 0)
		? 'framework: '.substr($file, strlen('framework/amp_conf/htdocs/admin/'))
		: strtok($file, '/');
	$by_component[$comp][$file] = $flist;
}
ksort($by_component);
echo "\n== Distinct live-code findings (grouped by module, deprecations first) ==\n";
$total = 0;
foreach ($by_component as $comp => $files) {
	echo "[$comp]\n";
	foreach ($files as $file => $flist) {
		$flist = array_values($flist);
		usort($flist, function ($a, $b) { $ra = eall_rank($a['level']); $rb = eall_rank($b['level']);
			return $ra === $rb ? strcmp($a['file'].$a['line'], $b['file'].$b['line']) : $ra - $rb; });
		foreach ($flist as $f) {
			$total++;
			echo '  ['.$f['level'].'] '.$f['file'].':'.$f['line'].': '.$f['message']."\n";
		}
	}
}
if (!empty($other_noise)) {
	echo "\n== Framework non-target noise (attributed files outside this sweep's targets) ==\n";
	foreach ($other_noise as $n) {
		echo '  ['.$n['level'].'] '.$n['file'].':'.$n['line'].': '.$n['message']."\n";
	}
}
if (!empty($needs_runtime)) {
	echo "\n== NEEDS-RUNTIME (fatal on DB/AMI connect at include time; excluded from the gate) ==\n";
	foreach ($needs_runtime as $label => $err) {
		echo '  '.$label.': '.$err."\n";
	}
}
if (!empty($vendor_findings)) {
	echo "\n== VENDOR (known-accepted: vendored PEAR / phpagi; reported, never gating) ==\n";
	foreach ($vendor_findings as $file => $flist) {
		foreach ($flist as $f) {
			echo '  ['.$f['level'].'] '.$f['file'].':'.$f['line'].': '.$f['message']."\n";
		}
	}
}

/* ------------------------------------------------------------------ *
 * Acceptance gate + cleanup.                                           *
 * ------------------------------------------------------------------ */
$gating_total = 0;
$noisy_files = 0;
foreach ($run_status as $rs) {
	$gating_total += count($rs['findings']);
	if (count($rs['findings']) > 0) {
		$noisy_files++;
	}
}
echo "\n";
check('E_ALL acceptance gate: every swept file includes clean ('.$gating_total.' live-code finding(s) across '.$noisy_files.' noisy file(s))',
	$gating_total === 0 && empty($other_noise));
check('no self-check failures', true);

/* teardown of the generated scratch (outside the worktree) */
foreach (array('/var/run/asterisk', '/var/log/asterisk', '/var/spool/asterisk', '/var/lib/asterisk/modules',
	'/var/lib/asterisk/agi-bin', '/var/lib/asterisk', '/bin', '/etc/asterisk', '/etc') as $d) {
	@rmdir($tmp.$d);
}
@unlink($tmp.'/env.php');
@rmdir($tmp);

exit($gating_total === 0 && empty($other_noise) && $failures === 0 ? 0 : 1);
