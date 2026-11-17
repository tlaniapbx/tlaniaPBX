<?php
/*
 * Behavior tests for the module security fixes (SEC-10, SEC-9, SEC-3):
 *  - writequeuelog: DB-sourced values are sanitized into dialplan-safe
 *    QueueLog()/NoOp() arguments (no comma, quote, pipe, ${...} survives).
 *  - conferences: the effective conference application falls back to
 *    ConfBridge when app_meetme is configured but not available (MeetMe
 *    does not exist on Asterisk 21+), mirroring the retrieve_conf flip.
 *  - motif: the chan_motif gate reports not-available for a module list
 *    without chan_motif/res_xmpp, and the stored settings payloads
 *    (arrays/scalars only) decode with allowed_classes => false.
 *
 * Usage: php -d error_reporting=-1 framework/tests/wql_conf_motif_safety_test.php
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

$version = '24.0.0'; // extensions.class.php and the module helpers read it
$repo = dirname(__DIR__, 2);
define('ISSABELPBX_IS_AUTH', true); // module functions.inc.php include guard
require $repo.'/writequeuelog/functions.inc.php';
require $repo.'/conferences/functions.inc.php';
require $repo.'/motif/functions.inc.php';
require __DIR__.'/../amp_conf/htdocs/admin/libraries/extensions.class.php';

$failures = 0;
function check($name, $ok, $detail = '') {
	global $failures;
	echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
	if (!$ok) {
		$failures++;
	}
}

/* ---- SEC-10: writequeuelog dialplan argument sanitizing ---- */

$has_wql = function_exists('writequeuelog_sanitize_dialplan_arg');
check('writequeuelog sanitizer helper exists', $has_wql);
if ($has_wql) {
	$malicious = '4444,"; hangup"';
	$clean = writequeuelog_sanitize_dialplan_arg($malicious);
	check('injected value loses its comma', strpos($clean, ',') === false, $clean);
	check('injected value loses its quotes', strpos($clean, '"') === false && strpos($clean, "'") === false, $clean);
	check('injected value loses ; | ${ specials',
		strpos($clean, ';') === false && strpos($clean, '|') === false && strpos($clean, '$') === false,
		$clean);
	check('queue-log text survives the sanitize', $clean === '4444 hangup', $clean);

	check('normal agent value unchanged', writequeuelog_sanitize_dialplan_arg('Agent/1001') === 'Agent/1001');
	check('normal event value unchanged', writequeuelog_sanitize_dialplan_arg('ENTERQUEUE') === 'ENTERQUEUE');
	check('empty value stays empty', writequeuelog_sanitize_dialplan_arg('') === '');

	// plain variable references are the module's own defaults (${UNIQUEID},
	// ${QUEUENUM} in page.writequeuelog.php) and must reach the dialplan intact
	foreach (array('${UNIQUEID}', '${QUEUENUM}', 'Agent/${AMPUSER}', '${CALLERID(num)}x') as $v) {
		$want = ($v === '${CALLERID(num)}x') ? 'CALLERID(num) x' : $v;
		check("variable reference kept: $v", writequeuelog_sanitize_dialplan_arg($v) === $want, writequeuelog_sanitize_dialplan_arg($v));
	}
	check('substring reference kept: ${EXTEN:1}', writequeuelog_sanitize_dialplan_arg('${EXTEN:1} 555') === '${EXTEN:1} 555');
	// function calls and expressions are not plain references: neutralized
	foreach (array('${SHELL(id)}', '${SYSTEM(rm -rf /)}', '$[1+1]', '${CUT(A,|,1)}') as $v) {
		$clean = writequeuelog_sanitize_dialplan_arg($v);
		check("function/expression neutralized: $v",
			strpos($clean, '${') === false && strpos($clean, '$[') === false && strpos($clean, ',') === false, $clean);
	}
	check('nested reference keeps only the inner plain reference', writequeuelog_sanitize_dialplan_arg('${A${B}}') === 'A${B}',
		writequeuelog_sanitize_dialplan_arg('${A${B}}'));
	$q2 = new ext_queuelog(writequeuelog_sanitize_dialplan_arg('${QUEUENUM}'), writequeuelog_sanitize_dialplan_arg('${UNIQUEID}'),
		writequeuelog_sanitize_dialplan_arg('Agent/${AMPUSER}'), 'CONNECT', '');
	check('defaults generate QueueLog(${QUEUENUM},${UNIQUEID},Agent/${AMPUSER},CONNECT,)',
		$q2->output() === 'QueueLog(${QUEUENUM},${UNIQUEID},Agent/${AMPUSER},CONNECT,)', $q2->output());

	// through the real dialplan classes used by writequeuelog_get_config()
	$q = new ext_queuelog(
		writequeuelog_sanitize_dialplan_arg($malicious),
		writequeuelog_sanitize_dialplan_arg('13553324001.6'),
		writequeuelog_sanitize_dialplan_arg('Agent/1001'),
		writequeuelog_sanitize_dialplan_arg('CONNECT'),
		writequeuelog_sanitize_dialplan_arg($malicious)
	);
	$qout = $q->output();
	check('QueueLog() keeps its 5 arguments (no extra commas)', count(explode(',', $qout)) === 5, $qout);
	check('QueueLog() output carries no quote', strpos($qout, '"') === false, $qout);

	$n = new ext_noop('('.writequeuelog_sanitize_dialplan_arg($malicious).') Writing queue log');
	check('NoOp() output carries no injected special', strpos($n->output(), '"') === false && strpos($n->output(), $malicious) === false, $n->output());
}

/* ---- SEC-9: conferences effective conference application ---- */

$has_conf = function_exists('conferences_effective_confapp');
check('conferences decision helper exists', $has_conf);
if ($has_conf) {
	check('app_meetme configured + unavailable => ConfBridge', conferences_effective_confapp('app_meetme', false) === 'app_confbridge');
	check('app_meetme configured + available stays MeetMe', conferences_effective_confapp('app_meetme', true) === 'app_meetme');
	check('app_confbridge configured stays ConfBridge', conferences_effective_confapp('app_confbridge', false) === 'app_confbridge');
	// $version is 24.0.0 here: Asterisk 21+ has no MeetMe at all
	check('Asterisk 21+ engine => ConfBridge without manager round trip', conferences_effective_confapp('app_meetme') === 'app_confbridge');

	// ext_meetme() picks its application from $amp_conf['ASTCONFAPP'], which
	// is exactly what conferences_get_config() flips with the decision above
	$amp_conf['ASTCONFAPP'] = 'app_meetme';
	$meetme = (new ext_meetme('${MEETME_ROOMNUM}','${MEETME_OPTS}','${PIN}'))->output();
	check('app_meetme still emits MeetMe when available', strncmp($meetme, 'MeetMe(', 7) === 0, $meetme);
	$amp_conf['ASTCONFAPP'] = conferences_effective_confapp('app_meetme', false);
	$confbridge = (new ext_meetme('${MEETME_ROOMNUM}',',','${MENU_PROFILE}'))->output();
	check('flipped decision emits ConfBridge, not MeetMe', strncmp($confbridge, 'ConfBridge(', 11) === 0, $confbridge);
}

/* ---- SEC-3: motif chan_motif gate and unserialize payloads ---- */

$has_motif = function_exists('motif_chan_motif_available');
check('motif gate helper exists', $has_motif);
if ($has_motif) {
	check('gate: empty module list => not available', motif_chan_motif_available(array()) === false);
	check('gate: chan_motif without res_xmpp => not available', motif_chan_motif_available(array('motif')) === false);
	check('gate: chan_motif + res_xmpp => available', motif_chan_motif_available(array('motif', 'xmpp')) === true);
	// no engine version and no manager connection in this harness: legacy answer
	$saved_version = $version;
	$version = '';
	check('gate: nothing to check => legacy available', motif_chan_motif_available() === true);
	$version = $saved_version;
}

// the motif settings column stores arrays/scalars only (page.motif.php
// serializes booleans, integers and nulls), so allowed_classes => false is
// the safe decode mode for every unserialize() site
$payload = serialize(array('trunk' => true, 'trunk_number' => 4, 'obroute' => null, 'greeting' => false));
check('settings payload decodes without classes',
	unserialize($payload, array('allowed_classes' => false)) === array('trunk' => true, 'trunk_number' => 4, 'obroute' => null, 'greeting' => false));
$obj = unserialize('O:8:"stdClass":0:{}', array('allowed_classes' => false));
check('object payload never instantiates a real class',
	is_object($obj) && get_class($obj) === '__PHP_Incomplete_Class', is_object($obj) ? get_class($obj) : gettype($obj));

/* ---- summary ---- */

check('no PHP messages while testing', $php_messages === 0, (string) $php_messages);

if ($failures > 0) {
	echo "$failures test(s) FAILED\n";
	exit(1);
}
echo "ALL PASS\n";
exit(0);
