<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Pruebas de comportamiento de las correcciones de seguridad de módulos (SEC-10, SEC-9, SEC-3):
 *  - writequeuelog: los valores provenientes de la BD se sanean a argumentos de QueueLog()/NoOp()
 *    seguros para el dialplan (no sobrevive ninguna coma, comilla, pipe ni ${...}).
 *  - conferences: la aplicación de conferencia efectiva recurre a
 *    ConfBridge cuando app_meetme está configurado pero no disponible (MeetMe
 *    no existe en Asterisk 21+), reflejando el cambio de retrieve_conf.
 *  - motif: la compuerta de chan_motif informa no disponible para una lista de módulos
 *    sin chan_motif/res_xmpp, y las cargas de ajustes almacenadas
 *    (solo arreglos/escalares) se decodifican con allowed_classes => false.
 *
 * Usage: php -d error_reporting=-1 framework/tests/wql_conf_motif_safety_test.php
 * Prints one PASS/FAIL line per assertion; exits 1 when any assertion fails.
 * No se empaqueta en la raíz web: install_amp copia solo amp_conf/.
 */

error_reporting(E_ALL);
set_error_handler(function ($errno, $errstr, $errfile, $errline) {
	fwrite(STDERR, "PHP message: $errstr at $errfile:$errline\n");
	$GLOBALS['php_messages']++;
	return true;
});
$php_messages = 0;

$version = '24.0.0'; // extensions.class.php y los ayudantes de módulos lo leen
$repo = dirname(__DIR__, 2);
define('TLANIAPBX_IS_AUTH', true); // guarda de include de functions.inc.php del módulo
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

/* ---- SEC-10: saneamiento de argumentos de dialplan de writequeuelog ---- */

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

	// las referencias a variables simples son los valores por defecto propios del módulo (${UNIQUEID},
	// ${QUEUENUM} en page.writequeuelog.php) y deben llegar intactas al dialplan
	foreach (array('${UNIQUEID}', '${QUEUENUM}', 'Agent/${AMPUSER}', '${CALLERID(num)}x') as $v) {
		$want = ($v === '${CALLERID(num)}x') ? 'CALLERID(num) x' : $v;
		check("variable reference kept: $v", writequeuelog_sanitize_dialplan_arg($v) === $want, writequeuelog_sanitize_dialplan_arg($v));
	}
	check('substring reference kept: ${EXTEN:1}', writequeuelog_sanitize_dialplan_arg('${EXTEN:1} 555') === '${EXTEN:1} 555');
	// las llamadas a funciones y expresiones no son referencias simples: se neutralizan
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

	// mediante las clases reales de dialplan que usa writequeuelog_get_config()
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

/* ---- SEC-9: aplicación de conferencia efectiva de conferences ---- */

$has_conf = function_exists('conferences_effective_confapp');
check('conferences decision helper exists', $has_conf);
if ($has_conf) {
	check('app_meetme configured + unavailable => ConfBridge', conferences_effective_confapp('app_meetme', false) === 'app_confbridge');
	check('app_meetme configured + available stays MeetMe', conferences_effective_confapp('app_meetme', true) === 'app_meetme');
	check('app_confbridge configured stays ConfBridge', conferences_effective_confapp('app_confbridge', false) === 'app_confbridge');
	// $version es 24.0.0 aquí: Asterisk 21+ no tiene MeetMe en absoluto
	check('Asterisk 21+ engine => ConfBridge without manager round trip', conferences_effective_confapp('app_meetme') === 'app_confbridge');

	// ext_meetme() elige su aplicación a partir de $amp_conf['ASTCONFAPP'], que
	// es exactamente lo que conferences_get_config() invierte con la decisión anterior
	$amp_conf['ASTCONFAPP'] = 'app_meetme';
	$meetme = (new ext_meetme('${MEETME_ROOMNUM}','${MEETME_OPTS}','${PIN}'))->output();
	check('app_meetme still emits MeetMe when available', strncmp($meetme, 'MeetMe(', 7) === 0, $meetme);
	$amp_conf['ASTCONFAPP'] = conferences_effective_confapp('app_meetme', false);
	$confbridge = (new ext_meetme('${MEETME_ROOMNUM}',',','${MENU_PROFILE}'))->output();
	check('flipped decision emits ConfBridge, not MeetMe', strncmp($confbridge, 'ConfBridge(', 11) === 0, $confbridge);
}

/* ---- SEC-3: compuerta de chan_motif de motif y cargas de unserialize ---- */

$has_motif = function_exists('motif_chan_motif_available');
check('motif gate helper exists', $has_motif);
if ($has_motif) {
	check('gate: empty module list => not available', motif_chan_motif_available(array()) === false);
	check('gate: chan_motif without res_xmpp => not available', motif_chan_motif_available(array('motif')) === false);
	check('gate: chan_motif + res_xmpp => available', motif_chan_motif_available(array('motif', 'xmpp')) === true);
	// sin versión del motor ni conexión con el manager en este arnés: respuesta heredada
	$saved_version = $version;
	$version = '';
	check('gate: nothing to check => legacy available', motif_chan_motif_available() === true);
	$version = $saved_version;
}

// la columna de ajustes de motif almacena solo arreglos/escalares (page.motif.php
// serializa booleanos, enteros y nulos), así que allowed_classes => false es
// el modo de decodificación seguro para cada sitio de unserialize()
$payload = serialize(array('trunk' => true, 'trunk_number' => 4, 'obroute' => null, 'greeting' => false));
check('settings payload decodes without classes',
	unserialize($payload, array('allowed_classes' => false)) === array('trunk' => true, 'trunk_number' => 4, 'obroute' => null, 'greeting' => false));
$obj = unserialize('O:8:"stdClass":0:{}', array('allowed_classes' => false));
check('object payload never instantiates a real class',
	is_object($obj) && get_class($obj) === '__PHP_Incomplete_Class', is_object($obj) ? get_class($obj) : gettype($obj));

/* ---- resumen ---- */

check('no PHP messages while testing', $php_messages === 0, (string) $php_messages);

if ($failures > 0) {
	echo "$failures test(s) FAILED\n";
	exit(1);
}
echo "ALL PASS\n";
exit(0);
