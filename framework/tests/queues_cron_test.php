<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Prueba de regresión TD-32 de queues_set_backup_cron() (queues/functions.inc/cron.php).
 *
 * Con cron_random=true el switch de programación cae en cascada desde el período
 * más amplio (anual) hasta cada hora, acumulando mes, dom, dow, hora y
 * minuto sobre la clave 'command'. Cualquier reinicio $cron=array() dentro de esa
 * cascada elimina el comando, así que edit_crontab() no programa nada.
 * El día del mes aleatorio también debe existir en todos los meses (1..28); de lo contrario
 * un reinicio anual como "31 de febrero" nunca se dispara.
 *
 * Uso: php -d error_reporting=-1 framework/tests/queues_cron_test.php
 * Imprime una línea PASS/FAIL por cada aserción; termina con código 1 si alguna aserción falla.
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

/* Stubs de las funciones de tlaniaPBX de las que depende queues_set_backup_cron(). */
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

/* Ejecuta el planificador para una cola y devuelve la única entrada de crontab que añadió (o null). */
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

/* Los valores aleatorios deben mantenerse en rango tras muchos sorteos (dom <= 28 para que todo mes lo tenga). */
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

/* El comportamiento anterior de las rutas no aleatorias no cambia. */
$entry = schedule_for(array('cron_schedule' => 'daily'));
check('fixed daily: event=daily with command', $entry === array('command' => $command, 'event' => 'daily'), var_export($entry, true));
check('never: nothing scheduled', schedule_for(array('cron_schedule' => 'never')) === null);
check('missing schedule defaults to never', schedule_for(array()) === null);
$entry = schedule_for(array('cron_schedule' => 'custom', 'cron_minute' => '5', 'cron_hour' => '2'));
/* edit_crontab() descarta cualquier entrada sin 'command' ("no command? No cron!"), así que custom debe conservarlo. */
check('custom: command preserved with explicit minute/hour, rest *',
	$entry === array('command' => $command, 'minute' => '5', 'dom' => '*', 'dow' => '*', 'hour' => '2', 'month' => '*'), var_export($entry, true));

check('no PHP warnings/notices/deprecations', $php_messages === 0, "$php_messages message(s)");
echo $failures ? "FAILED: $failures\n" : "ALL PASS\n";
exit($failures ? 1 : 0);
