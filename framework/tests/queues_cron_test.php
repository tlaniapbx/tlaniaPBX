<?php
/*
 * TD-32 regression test for queues_set_backup_cron() (queues/functions.inc/cron.php).
 *
 * With cron_random=true the schedule switch falls through from the widest
 * period (annually) down to hourly, accumulating month, dom, dow, hour and
 * minute on top of the 'command' key. Any $cron=array() reset inside that
 * fallthrough drops the command, so edit_crontab() schedules nothing.
 * The random day of month must also exist in every month (1..28), otherwise
 * an annual reset such as "Feb 31" never fires.
 *
 * Usage: php -d error_reporting=-1 framework/tests/queues_cron_test.php
 * Prints one PASS/FAIL line per assertion; exits 1 when any assertion fails.
 */

error_reporting(E_ALL);
set_error_handler(function ($errno, $errstr, $errfile, $errline) {
	fwrite(STDERR, "PHP message: $errstr at $errfile:$errline\n");
	$GLOBALS['php_messages']++;
	return true;
});
$php_messages = 0;

$amp_conf = array('AMPBIN' => '/var/lib/asterisk/bin');
$fixture_queues = array();
$crontab_adds = array();

/* Stubs for the issabelPBX functions queues_set_backup_cron() depends on. */
function queues_list($listall = false) {
	$list = array();
	foreach (array_keys($GLOBALS['fixture_queues']) as $id) {
		$list[] = array($id, "Queue $id");
	}
	return $list;
}
function queues_get($id, $getmembers = true) {
	return $GLOBALS['fixture_queues'][$id];
}
function edit_crontab($remove = '', $add = '') {
	if ($add !== '') {
		$GLOBALS['crontab_adds'][] = $add;
	}
	return true;
}

require __DIR__.'/../../queues/functions.inc/cron.php';

$failures = 0;
function check($name, $ok, $detail = '') {
	global $failures;
	echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
	if (!$ok) {
		$failures++;
	}
}

/* Runs the scheduler for one queue and returns the single crontab entry it added (or null). */
function schedule_for(array $details) {
	$GLOBALS['fixture_queues'] = array('800' => $details);
	$GLOBALS['crontab_adds'] = array();
	queues_set_backup_cron();
	return count($GLOBALS['crontab_adds']) === 1 ? $GLOBALS['crontab_adds'][0] : null;
}

$command = '/var/lib/asterisk/bin/queue_reset_stats.php --id=800';
$expected_fields = array(
	'annually' => array('month', 'dom', 'hour', 'minute'),
	'monthly'  => array('dom', 'hour', 'minute'),
	'weekly'   => array('dow', 'hour', 'minute'),
	'daily'    => array('hour', 'minute'),
	'hourly'   => array('minute'),
);
$ranges = array(
	'month'  => array(1, 12),
	'dom'    => array(1, 28),
	'dow'    => array(0, 6),
	'hour'   => array(0, 23),
	'minute' => array(0, 59),
);

foreach ($expected_fields as $schedule => $fields) {
	$entry = schedule_for(array('cron_random' => 'true', 'cron_schedule' => $schedule));
	check("random $schedule: one crontab entry added", $entry !== null, var_export($GLOBALS['crontab_adds'], true));
	if ($entry === null) {
		continue;
	}
	check("random $schedule: command preserved",
		isset($entry['command']) && $entry['command'] === $command, var_export($entry, true));
	$timing = array_diff(array_keys($entry), array('command'));
	sort($timing);
	$want = $fields;
	sort($want);
	check("random $schedule: timing fields are ".implode(',', $fields), $timing === $want, var_export($entry, true));
}

/* Random values must stay in range over many draws (dom <= 28 so every month has it). */
$out_of_range = array();
for ($i = 0; $i < 500; $i++) {
	$entry = schedule_for(array('cron_random' => 'true', 'cron_schedule' => 'annually'));
	foreach ($ranges as $field => $r) {
		if (isset($entry[$field]) && ($entry[$field] < $r[0] || $entry[$field] > $r[1])) {
			$out_of_range[] = "$field=".$entry[$field];
		}
	}
}
check('random annually: month/dom/hour/minute within valid ranges over 500 draws (dom 1..28)',
	$out_of_range === array(), implode(' ', array_slice(array_unique($out_of_range), 0, 10)));

/* Previous behavior of the non-random paths is unchanged. */
$entry = schedule_for(array('cron_schedule' => 'daily'));
check('fixed daily: event=daily with command', $entry === array('command' => $command, 'event' => 'daily'), var_export($entry, true));
check('never: nothing scheduled', schedule_for(array('cron_schedule' => 'never')) === null);
check('missing schedule defaults to never', schedule_for(array()) === null);
$entry = schedule_for(array('cron_schedule' => 'custom', 'cron_minute' => '5', 'cron_hour' => '2'));
/* edit_crontab() drops any entry without 'command' ("no command? No cron!"), so custom must keep it. */
check('custom: command preserved with explicit minute/hour, rest *',
	$entry === array('command' => $command, 'minute' => '5', 'dom' => '*', 'dow' => '*', 'hour' => '2', 'month' => '*'), var_export($entry, true));

check('no PHP warnings/notices/deprecations', $php_messages === 0, "$php_messages message(s)");
echo $failures ? "FAILED: $failures\n" : "ALL PASS\n";
exit($failures ? 1 : 0);
