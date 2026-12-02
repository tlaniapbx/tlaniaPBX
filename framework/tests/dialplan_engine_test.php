<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Pruebas deterministas del motor de dialplan (extensions.class.php):
 * conversión de Macro -> Gosub, manejo de Return(), el desenrollado h sintetizado,
 * el mapeo de aplicación de ExecIf() y el orden de argumentos de Queue().
 *
 * Uso: php -d error_reporting=-1 framework/tests/dialplan_engine_test.php
 * Imprime una línea PASS/FAIL por cada aserción; termina con código 1 si alguna aserción falla.
 * No se empaqueta en la raíz web: install_amp copia solo amp_conf/.
 */

error_reporting(E_ALL);
set_error_handler(function ($errno, $errstr, $errfile, $errline) {
	fwrite(STDERR, "PHP message: $errstr at $errfile:$errline\n");
	$GLOBALS['php_messages']++;
	return true;
});
$php_messages = 0;

$version = '24.0.0';
require __DIR__.'/../amp_conf/htdocs/admin/libraries/extensions.class.php';

$failures = 0;
function check($name, $ok, $detail = '') {
	global $failures;
	echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
	if (!$ok) {
		$failures++;
	}
}

/* Líneas "exten => <ext>,..." de un contexto generado. */
function context_lines($conf, $section) {
	$lines = array();
	$in = false;
	foreach (explode("\n", $conf) as $line) {
		if (preg_match('/^\[([^\]]+)\]/', $line, $m)) {
			$in = ($m[1] === $section);
			continue;
		}
		if ($in && strncmp($line, 'exten => ', 9) === 0) {
			$lines[] = substr($line, 9);
		}
	}
	return $lines;
}

function exten_lines($conf, $section, $exten) {
	return array_values(array_filter(context_lines($conf, $section), function ($l) use ($exten) {
		return strncmp($l, $exten.',', strlen($exten) + 1) === 0;
	}));
}

function last_app($conf, $section, $exten) {
	$lines = exten_lines($conf, $section, $exten);
	if (empty($lines)) {
		return '';
	}
	$parts = explode(',', end($lines), 3);
	return isset($parts[2]) ? $parts[2] : '';
}

/* ---- ext_macro -> Gosub ---- */
$m = new ext_macro('hangupcall');
check('ext_macro plain name', $m->output() === 'Gosub(macro-hangupcall,s,1())', $m->output());
$m = new ext_macro('dial-one', '${ARG1},${ARG2}');
check('ext_macro with args', $m->output() === 'Gosub(macro-dial-one,s,1(${ARG1},${ARG2}))', $m->output());
$m = new ext_macro('user-logon,${EXTEN:2}');
check('ext_macro combined name,args', $m->output() === 'Gosub(macro-user-logon,s,1(${EXTEN:2}))', $m->output());
$m = new ext_macro('user-callerid,LIMIT', 'EXTERNAL');
check('ext_macro combined name plus extra args', $m->output() === 'Gosub(macro-user-callerid,s,1(LIMIT,EXTERNAL))', $m->output());
$m = new ext_macro('${DB(DEVICE/${ARG1}/autoanswer/macro)}', '${ARG1}');
check('ext_macro dynamic name', $m->output() === 'Gosub(macro-${DB(DEVICE/${ARG1}/autoanswer/macro)},s,1(${ARG1}))', $m->output());

/* ---- ext_macroexit -> Return ---- */
$m = new ext_macroexit('');
check("ext_macroexit('') keeps GOSUB_RETVAL", $m->output() === 'Return(${GOSUB_RETVAL})', $m->output());
$m = new ext_macroexit();
check('ext_macroexit() keeps GOSUB_RETVAL', $m->output() === 'Return(${GOSUB_RETVAL})', $m->output());
$m = new ext_macroexit('X');
check("ext_macroexit('X') returns X", $m->output() === 'Return(X)', $m->output());

/* ---- mapeo de aplicación de ext_execif ---- */
$cases = array(
	array(array('$[1]', 'Macro', 'foo,a,b'), 'ExecIf($[1]?Gosub(macro-foo,s,1(a,b)))'),
	array(array('$[1]', 'MacroExit'), 'ExecIf($[1]?Return())'),
	array(array('$[1]', 'NoCDR'), 'ExecIf($[1]?Set(CDR_PROP(disable)=1))'),
	array(array('$[1]', 'SetMusicOnHold', 'jazz'), 'ExecIf($[1]?Set(CHANNEL(musicclass)=jazz))'),
	array(array('$[1]', 'SetCallerPres', 'prohib'), 'ExecIf($[1]?Set(CALLERID(pres)=prohib))'),
	array(array('$[1]', 'Set', 'A=1', 'Macro', 'bar'), 'ExecIf($[1]?Set(A=1):Gosub(macro-bar,s,1()))'),
	array(array('$[1]', 'Playback', 'beep'), 'ExecIf($[1]?Playback(beep))'),
);
foreach ($cases as $c) {
	$r = new ReflectionClass('ext_execif');
	$e = $r->newInstanceArgs($c[0]);
	check('ext_execif '.$c[0][1].(isset($c[0][3]) ? '/'.$c[0][3] : ''), $e->output() === $c[1], $e->output());
}

/* ---- orden de argumentos de ext_queue ---- */
$queue_args = array('400', 't', '', 'ann', '30', 'agi', '', '${QGOSUB}', '${QRULE}', '${QPOSITION}');
$r = new ReflectionClass('ext_queue');
$q = $r->newInstanceArgs($queue_args);
$version = '24.0.0';
check('ext_queue Asterisk 24 has no macro slot',
	$q->output() === 'Queue(400,t,,ann,30,agi,${QGOSUB},${QRULE},${QPOSITION})', $q->output());
$version = '20.10.0';
check('ext_queue Asterisk 20 keeps the macro slot',
	$q->output() === 'Queue(400,t,,ann,30,agi,,${QGOSUB},${QRULE},${QPOSITION})', $q->output());
$version = '';
check('ext_queue unknown version uses the >= 21 order',
	$q->output() === 'Queue(400,t,,ann,30,agi,${QGOSUB},${QRULE},${QPOSITION})', $q->output());
$qm = $r->newInstanceArgs(array('400', 't', '', '', '30', '', 'qmac', '', '', ''));
$version = '24.0.0';
check('ext_queue Asterisk 24 macro runs as gosub', $qm->output() === 'Queue(400,t,,,30,,macro-qmac,,)', $qm->output());
$version = '20.10.0';
check('ext_queue Asterisk 20 macro runs as gosub in the gosub slot', $qm->output() === 'Queue(400,t,,,30,,,macro-qmac,,)', $qm->output());
$version = '24.0.0';

/* ---- generateConf: Return automático, desenrollado h, idempotencia ---- */
$ext = new extensions();
$ext->add('macro-a', 's', '', new ext_noop('a'));
$ext->add('macro-a', 's', '', new ext_dial('PJSIP/1', '20,U(macro-x^1)'));
$ext->add('macro-b', 's', '', new ext_macroexit());
$ext->add('macro-b', 'x', '', new ext_hangup());
$ext->add('macro-b', 'y', '', new ext_goto('1', 's', 'from-internal'));
$ext->add('macro-b', 'z', '', new ext_gotoif('$[1]', 's,1'));
$ext->add('macro-b', 'r', '', new ext_return('OK'));
$ext->add('macro-c', 's', '', new ext_noop('c'));
$ext->add('macro-c', 'h', '', new ext_macro('hangupcall'));
$ext->add('macro-d', 's', 'lbl', new ext_macro('user-logon,${EXTEN:2}'));
$ext->add('macro-d', 's', '', new ext_macro('${DB(DEVICE/${ARG1}/autoanswer/macro)}', '${ARG1}'));
$ext->add('macro-d', 's', '', new ext_execif('$[1]', 'Macro', 'foo,a,b'));
$ext->add('macro-blkvm-check', 's', '', new ext_set('GOSUB_RETVAL', '${SHARED(BLKVM,${BLKVM_CHANNEL})}'));
$ext->add('macro-blkvm-check', 's', '', new ext_macroexit(''));
$ext->add('from-internal', 's', '', new ext_noop('fi'));
$ext->add('from-internal', 'h', '', new ext_macro('hangupcall'));

$o1 = $ext->generateConf();
$o2 = $ext->generateConf();
check('generateConf is idempotent', $o1 === $o2);

check('auto Return after a plain extension', last_app($o1, 'macro-a', 's') === 'Return(${GOSUB_RETVAL})', last_app($o1, 'macro-a', 's'));
check('no auto Return after Return (MacroExit)', count(exten_lines($o1, 'macro-b', 's')) === 1, implode(' | ', exten_lines($o1, 'macro-b', 's')));
check('no auto Return after Hangup', count(exten_lines($o1, 'macro-b', 'x')) === 1, implode(' | ', exten_lines($o1, 'macro-b', 'x')));
check('no auto Return after Goto', count(exten_lines($o1, 'macro-b', 'y')) === 1, implode(' | ', exten_lines($o1, 'macro-b', 'y')));
check('no auto Return after Return(OK)', count(exten_lines($o1, 'macro-b', 'r')) === 1, implode(' | ', exten_lines($o1, 'macro-b', 'r')));
check('auto Return after GotoIf', last_app($o1, 'macro-b', 'z') === 'Return(${GOSUB_RETVAL})', last_app($o1, 'macro-b', 'z'));
check('blkvm MacroExit keeps GOSUB_RETVAL', last_app($o1, 'macro-blkvm-check', 's') === 'Return(${GOSUB_RETVAL})'
	&& count(exten_lines($o1, 'macro-blkvm-check', 's')) === 2, implode(' | ', exten_lines($o1, 'macro-blkvm-check', 's')));
check('non-macro context gets no Return', count(exten_lines($o1, 'from-internal', 's')) === 1, implode(' | ', exten_lines($o1, 'from-internal', 's')));
check('non-macro context gets no synthesized h', count(exten_lines($o1, 'from-internal', 'h')) === 1, implode(' | ', exten_lines($o1, 'from-internal', 'h')));

$hc = exten_lines($o1, 'macro-c', 'h');
check('existing h kept as is', $hc === array('h,1,Gosub(macro-hangupcall,s,1())'), implode(' | ', $hc));

$ha = exten_lines($o1, 'macro-a', 'h');
$h1 = array_filter($ha, function ($l) { return strncmp($l, 'h,1,', 4) === 0 || strncmp($l, 'h,1(', 4) === 0; });
check('h synthesized exactly once', count($h1) === 1 && preg_match_all('/^\[macro-a\]/m', $o1) === 1
	&& count(exten_lines($o2, 'macro-a', 'h')) === count($ha), implode(' | ', $ha));
check('synthesized h has no auto Return', strpos(implode("\n", $ha), 'Return(') === false, implode(' | ', $ha));
check('synthesized h pops the frame and jumps to the caller h',
	in_array('h,n,StackPop()', $ha, true) && in_array('h,n,Goto(${GOSUB_H_CONTEXT},h,1)', $ha, true), implode(' | ', $ha));
check('synthesized h checks that the caller h exists',
	strpos(implode("\n", $ha), '${DIALPLAN_EXISTS(${GOSUB_H_CONTEXT},h,1)}') !== false, implode(' | ', $ha));
// Un contexto macro-* alcanzado mediante un include estático (CONTEXT es el contexto
// que incluye) o un Goto no debe desenrollar un marco Gosub que no le pertenece.
check('synthesized h unwinds only when running in its own macro context',
	isset($ha[0]) && $ha[0] === 'h,1,GotoIf($["${CONTEXT}" != "macro-a"]?noparent)', isset($ha[0]) ? $ha[0] : '');
$pos_guard = (isset($ha[0]) && strpos($ha[0], '${CONTEXT}') !== false) ? 0 : -1;
$pos_pop = array_search('h,n,StackPop()', $ha, true);
check('context guard runs before StackPop', $pos_guard === 0 && $pos_pop !== false && $pos_pop > 0);
$hd = exten_lines($o1, 'macro-blkvm-check', 'h');
check('context guard names its own context', isset($hd[0]) && $hd[0] === 'h,1,GotoIf($["${CONTEXT}" != "macro-blkvm-check"]?noparent)',
	isset($hd[0]) ? $hd[0] : '');
// La guarda puede saltar a noparent antes de que se asigne GOSUB_H_CONTEXT (puede contener un
// valor obsoleto de un marco anterior), así que el NoOp nombra ${CONTEXT} en su lugar.
$noparent = end($ha);
check('noparent NoOp names the current context, not a stale GOSUB_H_CONTEXT',
	$noparent === 'h,n(noparent),Noop(No parent h extension for ${CONTEXT})', (string)$noparent);

check('no Macro( or MacroExit( in output', preg_match_all('/\bMacro(Exit)?\(/', $o1) === 0);
check('no NoCDR/SetMusicOnHold/SetCallerPres application in output',
	!preg_match('/,(NoCDR|SetMusicOnHold|SetCallerPres)\(/', $o1) && !preg_match('/\?(NoCDR|SetMusicOnHold|SetCallerPres)\(/', $o1));
check('dynamic macro name emitted as Gosub', strpos($o1, 'Gosub(macro-${DB(DEVICE/${ARG1}/autoanswer/macro)},s,1(${ARG1}))') !== false);
check('label kept on converted macro call', in_array('s,1(lbl),Gosub(macro-user-logon,s,1(${EXTEN:2}))', exten_lines($o1, 'macro-d', 's'), true),
	implode(' | ', exten_lines($o1, 'macro-d', 's')));

check('no PHP messages', $php_messages === 0, "$php_messages message(s)");

echo ($failures === 0 ? "ALL PASS\n" : "$failures FAILED\n");
exit($failures === 0 ? 0 : 1);
