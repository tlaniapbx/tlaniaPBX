<?php
/*
 * Stored-XSS regression test for the right-nav labels drawn by drawListMenu().
 *
 * drawListMenu() (framework functions.inc.php) prints "{$result[2]}: {$result[1]}"
 * as HTML on purpose (callers pass markup such as <br /> and <span>), so every
 * caller must escape the data-derived parts of [1] and [2] exactly once where the
 * row is built.
 *
 * Behavioural part: for a set of modules the real row-building code (a whole view
 * file, or the page snippet that ends at the drawListMenu() call) runs in a child
 * process against stubbed data carrying an HTML payload, and the real
 * drawListMenu() source (extracted from the framework) renders it. The rendered
 * labels must show the payload escaped once, never raw, and keep the markup the
 * caller adds on purpose. Phonebook and Custom Destinations store some values
 * htmlentities()-encoded; those must not come out double-escaped.
 *
 * Static part: every drawListMenu() caller escapes the rows it builds.
 *
 * Usage: php framework/tests/drawlistmenu_labels_test.php (from the repo root)
 * Prints one PASS/FAIL line per assertion; exits 1 when any assertion fails.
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

$root    = dirname(__DIR__, 2);
$fwfile  = "$root/framework/amp_conf/htdocs/admin/functions.inc.php";
$payload = '"><script>alert(1)</script>';
$escaped = '&quot;&gt;&lt;script&gt;alert(1)&lt;/script&gt;';
$case    = isset($argv[1]) ? $argv[1] : null;

/* Source of a page from the start of the line holding $marker to the end of the
 * first drawListMenu() line after it. */
function snippet($file, $marker) {
	$src = file_get_contents($file);
	$pos = strpos($src, $marker);
	if ($pos === false) {
		throw new RuntimeException("marker not found in $file: $marker");
	}
	$start = strrpos(substr($src, 0, $pos), "\n");
	$start = $start === false ? 0 : $start + 1;
	if (!preg_match('/^[ \t]*drawListMenu\(/m', $src, $m, PREG_OFFSET_CAPTURE, $pos)) {
		throw new RuntimeException("no drawListMenu() call after the marker in $file");
	}
	$end   = strpos($src, "\n", $m[0][1]);
	return substr($src, $start, $end - $start)."\n";
}

if ($case === null) {
	/* ---- Parent ---------------------------------------------------------- */
	$cases = array(
		'core_did'       => array('markup' => array("<br />", "<span class='is-size-7'>", "<span class='is-hidden'>")),
		'core_devices'   => array('markup' => array('<span class="tag is-white tagfixed">')),
		'ringgroups'     => array(),
		'queues'         => array(),
		'timeconditions' => array(),
		'timegroups'     => array(),
		'recordings'     => array(),
		'ivr'            => array(),
		'phonebook'      => array(),
		'customdests'    => array(),
		'conferences'    => array(),
		'parking'        => array('markup' => array('<span class="tag is-info">')),
	);
	foreach ($cases as $c => $opt) {
		$out = (string)shell_exec(escapeshellarg(PHP_BINARY).' -d error_reporting=-1 '
			.escapeshellarg(__FILE__).' '.escapeshellarg($c).' 2>&1');
		preg_match_all('#<li><a [^>]*>(.*?)</a></li>#s', $out, $m);
		$labels = implode("\n", $m[1]);
		check("$c: rows rendered", count($m[1]) > 0, substr($out, 0, 400));
		check("$c: no raw payload in the labels", strpos($labels, '<script>alert(1)</script>') === false, $labels);
		check("$c: payload label escaped exactly once",
			strpos($labels, $escaped) !== false && strpos($labels, '&amp;quot;') === false
			&& strpos($labels, '&amp;lt;') === false, $labels);
		foreach (isset($opt['markup']) ? $opt['markup'] : array() as $mk) {
			check("$c: intentional markup kept: $mk", strpos($labels, $mk) !== false, $labels);
		}
		if ($c === 'phonebook' || $c === 'customdests') {
			check("$c: stored-encoded value not double-escaped",
				strpos($labels, 'Smith &amp; Co') !== false && strpos($labels, '&amp;amp;') === false, $labels);
		}
		check("$c: no PHP warnings/notices/deprecations",
			!preg_match('/(Warning|Notice|Deprecated|Fatal error|Parse error):/', $out),
			implode("\n  ", array_slice(preg_grep('/(Warning|Notice|Deprecated|Fatal error|Parse error):/', explode("\n", $out)), 0, 5)));
	}

	/* The framework contract stays "labels are HTML" (escaping lives at the callers). */
	$fw = file_get_contents($fwfile);
	check('framework: drawListMenu() label is printed as given (caller-escaped contract)',
		strpos($fw, '$label = ($result[2]!="")?"{$result[2]}: {$result[1]}":"{$result[1]}";') !== false);

	/* Static: every caller escapes the rows it builds (the code since the previous call). */
	$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
	$callers = 0;
	foreach ($files as $f) {
		$path = $f->getPathname();
		$rel  = substr($path, strlen($root) + 1);
		if (substr($path, -4) !== '.php' || strpos($rel, 'framework/') === 0 || strpos($rel, 'tests/') === 0) {
			continue;
		}
		$lines = file($path);
		$from  = 0;
		foreach ($lines as $i => $line) {
			if (strpos($line, 'drawListMenu(') === false || preg_match('#^\s*(//|\*|function )#', $line)) {
				continue;
			}
			$callers++;
			$before = implode('', array_slice($lines, $from, $i - $from + 1));
			$from   = $i + 1;
			check("static: $rel:".($i + 1)." escapes its rows",
				preg_match('/htmlspecialchars\(|\$esc\(|\$pbesc\(/', $before) === 1);
		}
	}
	check('static: found the module callers', $callers >= 55, "found $callers");

	echo $failures ? "FAILED: $failures\n" : "ALL PASS\n";
	exit($failures ? 1 : 0);
}

/* ---- Child: stubs, the real drawListMenu(), then the row-building code ---- */
define('ISSABELPBX_IS_AUTH', true);
function __($s) { return $s; }
function _dgettext($d, $s) { return $s; }

$fw    = file_get_contents($fwfile);
$start = strpos($fw, 'function drawListMenu(');
$end   = strpos($fw, "\n}\n", $start);
eval(substr($fw, $start, $end - $start + 3));

$type = ''; $display = 'test'; $extdisplay = '';
$P = $payload;

switch ($case) {
case 'core_did':
	$inroutes = array(
		array('extension' => $P, 'cidnum' => $P, 'description' => $P, 'destination' => 'app-blackhole,hangup,1'),
	);
	eval(snippet("$root/core/page.did.php", 'if (isset($inroutes)) {'));
	break;
case 'core_devices':
	function core_devices_list() { global $P; return array(array($P, $P)); }
	function core_devices_get($id) { global $P; return array('tech' => $P); }
	function core_chan_sip_available() { return true; }
	include "$root/core/page.devices.php";
	break;
case 'ringgroups':
	function ringgroups_list() { global $P; return array(array($P, $P)); }
	eval(snippet("$root/ringgroups/page.ringgroups.php", 'ringgroups_list();'));
	break;
case 'queues':
	function queues_list() { global $P; return array(array($P, $P)); }
	eval(snippet("$root/queues/page.queues.php", 'queues_list();'));
	break;
case 'timeconditions':
	function timeconditions_list() { global $P; return array(array('timeconditions_id' => 7, 'displayname' => $P)); }
	eval(snippet("$root/timeconditions/page.timeconditions.php", '$data = timeconditions_list()'));
	break;
case 'timegroups':
	function timeconditions_timegroups_list_groups() { global $P; return array(array(3, $P, 'value' => 3, 'text' => $P)); }
	eval(snippet("$root/timeconditions/page.timegroups.php", '$groups = timeconditions_timegroups_list_groups();'));
	break;
case 'recordings':
	function recordings_list() { global $P; return array(array(5, $P)); }
	eval(snippet("$root/recordings/page.recordings.php", 'function recording_sidebar(')."}\n");
	recording_sidebar(5, '100');
	break;
case 'ivr':
	$ivr_results = array(array('id' => 2, 'name' => $P));
	$id = '';
	include "$root/ivr/views/rnav.php";
	break;
case 'phonebook':
	// one entry as saved by the form (raw), one as saved by the CSV import (htmlentities)
	function phonebook_list() {
		global $P;
		return array(
			'100' => array('name' => $P, 'speeddial' => $P),
			'200' => array('name' => htmlentities('Smith & Co', ENT_QUOTES, 'UTF-8'), 'speeddial' => '12'),
		);
	}
	eval(snippet("$root/phonebook/page.phonebook.php", '$rnavitems = array();'));
	break;
case 'customdests':
	// the page stores the description htmlentities()-encoded; custom_dest is raw
	function customappsreg_customdests_list() {
		global $P;
		return array(
			array('custom_dest' => 'a,b,1', 'description' => htmlentities($P)),
			array('custom_dest' => 'c,d,1', 'description' => htmlentities('Smith & Co')),
			array('custom_dest' => $P, 'description' => ''),
		);
	}
	eval(snippet("$root/customappsreg/page.customdests.php", 'customappsreg_customdests_list();'));
	break;
case 'conferences':
	function conferences_list() { global $P; return array(array($P, $P)); }
	eval(snippet("$root/conferences/page.conferences.php", '$meetmes = conferences_list();'));
	break;
case 'parking':
	$lots = array(array('id' => 1, 'name' => $P, 'parkext' => $P, 'defaultlot' => 'yes'));
	include "$root/parking/views/header.php";
	break;
default:
	echo "unknown case $case\n";
}
