<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Anuncios con texto a voz (announcement, release-beta2 S8), con el Piper y el sox falsos de ttsprompts:
 *  - con tlania-tts instalado (el comando real de ttsprompts, con un amportal.conf de prueba) y Piper listo,
 *    announcement_get_config sintetiza el texto una vez con «tlania-tts --sound announcement» y el plan de marcado
 *    reproduce custom/ttsp-<16 hex> con Playback (o Background con repetir/omitir) y no llama a picotts.agi;
 *    el texto nunca llega al plan de marcado;
 *  - un anuncio con grabación no cambia;
 *  - sin tlania-tts, o con tlania-tts sin motor (ni Piper ni flite), queda el AGI picotts.agi de antes
 *    (comportamiento previo);
 *  - tts_enabled(): verdadero si «tlania-tts --check» encuentra un motor, verdadero con picotts.agi (como antes),
 *    falso sin ninguno de los dos.
 * Cada caso corre en un proceso PHP aparte.
 *
 * Uso: php tests/announcement_tts_engine_test.php   (termina con código 1 si hay algún FAIL)
 */
if (($argv[1] ?? '') === 'child') {
	// proceso hijo: $argv[2] = with-ttsprompts|without-ttsprompts (tlania-tts instalado o no), $argv[3] = piper|nopiper, $argv[4] = picotts|nopicotts
	require __DIR__.'/lib/ttsprompts_fixture.php';
	$repo = dirname(__DIR__);
	$dir = ttsp_workdir();
	$amp_conf = ttsp_amp_conf($dir, array('TTSPROMPTS_FLITE_BIN' => "$dir/bin/flite") + ($argv[3] === 'piper' ? array() : array('TTSPROMPTS_PIPER_BIN' => "$dir/bin/missing")));
	// tlania-tts: el comando real con el amportal.conf de prueba
	$conf = '';
	foreach ($amp_conf as $k => $v) {
		$conf .= "$k=$v\n";
	}
	file_put_contents("$dir/amportal.conf", $conf);
	file_put_contents("$dir/bin/tlania-tts", "#!/bin/sh\nexec ".escapeshellarg(PHP_BINARY).' '.escapeshellarg("$repo/ttsprompts/cli/tlania-tts").' "$@" --conf '.escapeshellarg("$dir/amportal.conf")."\n");
	chmod("$dir/bin/tlania-tts", 0755);
	putenv('TLANIA_TTS_BIN='.($argv[2] === 'with-ttsprompts' ? "$dir/bin/tlania-tts" : "$dir/bin/not-installed"));
	mkdir("$dir/ast/agi-bin");
	if ($argv[4] === 'picotts') {
		touch("$dir/ast/agi-bin/picotts.agi");
	}
	class AnnFakeDb {
		function getAll($sql, $mode = null) {
			if (strpos($sql, 'FROM announcement') === false) {
				return array();   // ttsprompts_config: ajustes predeterminados de ElevenLabs
			}
			return array(
				array('announcement_id' => 7, 'description' => 'RP tts', 'recording_id' => 0, 'allow_skip' => 0, 'post_dest' => 'app-blackhole,hangup,1',
					'return_ivr' => 0, 'noanswer' => 0, 'repeat_msg' => '', 'tts_lang' => 'es-ES', 'tts_text' => 'Hola "amigo"; [general] $(id)'),
				array('announcement_id' => 8, 'description' => 'RP repeat', 'recording_id' => 0, 'allow_skip' => 1, 'post_dest' => 'app-blackhole,hangup,1',
					'return_ivr' => 0, 'noanswer' => 0, 'repeat_msg' => '5', 'tts_lang' => 'es-ES', 'tts_text' => 'Marque cinco'),
				array('announcement_id' => 9, 'description' => 'RP rec', 'recording_id' => 3, 'allow_skip' => 0, 'post_dest' => 'app-blackhole,hangup,1',
					'return_ivr' => 0, 'noanswer' => 0, 'repeat_msg' => '', 'tts_lang' => 'es-ES', 'tts_text' => ''),
			);
		}
	}
	$db = new AnnFakeDb();
	function recordings_get_file($id) { return $id == 3 ? 'custom/grabacion' : ''; }
	require $repo.'/framework/amp_conf/htdocs/admin/libraries/extensions.class.php';
	require $repo.'/announcement/functions.inc.php';
	$ext = new extensions();
	announcement_get_config('asterisk');
	echo json_encode(array('conf' => $ext->generateConf(), 'enabled' => tts_enabled(), 'piper_runs' => ttsp_count($dir, 'piper'),
		'failures' => $failures)), "\n";
	exit(0);
}

$failures = 0;
// proceso padre (funciones declaradas dentro de un bloque para que el hijo no las vea al compilar)
if (true) {
function check($name, $ok, $detail = '')
{
	global $failures;
	echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
	if (!$ok) {
		$failures++;
	}
}
function run_case($ttsprompts, $piper, $picotts)
{
	$out = array();
	exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__FILE__).' child '.escapeshellarg($ttsprompts).' '.escapeshellarg($piper).' '.escapeshellarg($picotts).' 2>&1', $out, $rc);
	$r = json_decode((string)end($out), true);
	if ($rc !== 0 || !is_array($r)) {
		check("child $ttsprompts/$piper/$picotts runs", false, implode("\n", $out));
		return array('conf' => '', 'enabled' => null, 'piper_runs' => -1, 'failures' => 1);
	}
	check("child $ttsprompts/$piper/$picotts has no PHP warnings", $r['failures'] === 0, implode("\n", $out));
	return $r;
}
function lines($conf, $ctx)
{
	$out = array();
	$on = false;
	foreach (explode("\n", $conf) as $l) {
		$l = trim($l);
		if ($l !== '' && $l[0] === '[') {
			$on = $l === "[$ctx]";
			continue;
		}
		if ($on && strpos($l, 'exten =>') === 0) {
			$out[] = $l;
		}
	}
	return $out;
}
}

// motor de ttsprompts listo (Piper)
$r = run_case('with-ttsprompts', 'piper', 'picotts');
$a7 = lines($r['conf'], 'app-announcement-7');
$a8 = lines($r['conf'], 'app-announcement-8');
$play = preg_grep('/Playback\(custom\/ttsp-[0-9a-f]{16},noanswer\)$/', $a7);
check('Piper: the TTS announcement plays custom/ttsp-<16 hex> with Playback', count($play) === 1, implode(' | ', $a7));
check('Piper: picotts.agi is not used', stripos($r['conf'], 'picotts') === false && stripos($r['conf'], 'AGI(') === false);
check('Piper: the text never reaches the dialplan', strpos($r['conf'], 'amigo') === false && strpos($r['conf'], '$(id)') === false && strpos($r['conf'], 'Marque') === false);
check('Piper: the announcement still goes to its destination', in_array('exten => s,n,Goto(app-blackhole,hangup,1)', $a7, true), implode(' | ', $a7));
check('Piper: repeat/skip announcement uses Background with the sound and keeps repeat and skip',
	count(preg_grep('/^exten => s,n\(play\),Background\(custom\/ttsp-[0-9a-f]{16},nm\)$/', $a8)) === 1
	&& in_array('exten => 5,1,Goto(s,play)', $a8, true) && count(preg_grep('/^exten => _\[0-9\*#\],1,Noop\(User skipped/', $a8)) === 1, implode(' | ', $a8));
check('Piper: each text was synthesized once', $r['piper_runs'] === 2, (string)$r['piper_runs']);
check('Piper: the recorded announcement is unchanged', in_array('exten => s,n,Playback(custom/grabacion,noanswer)', lines($r['conf'], 'app-announcement-9'), true));
check('Piper: tts_enabled() is true', $r['enabled'] === true);

// ttsprompts sin motor y picotts.agi: comportamiento previo
$r = run_case('with-ttsprompts', 'nopiper', 'picotts');
$a7 = lines($r['conf'], 'app-announcement-7');
check('no engine: the previous picotts.agi line stays',
	in_array('exten => s,n(play),AGI(picotts.agi,"Hola amigo; [general] $(id)",es-ES)', $a7, true), implode(' | ', $a7));
check('no engine: tts_enabled() is true through picotts.agi', $r['enabled'] === true);

// sin el módulo ttsprompts: comportamiento previo
$r = run_case('without-ttsprompts', 'piper', 'picotts');
check('without ttsprompts: the previous picotts.agi line stays',
	in_array('exten => s,n(play),AGI(picotts.agi,"Hola amigo; [general] $(id)",es-ES)', lines($r['conf'], 'app-announcement-7'), true));
check('without ttsprompts: the repeat announcement keeps its picotts.agi line',
	in_array('exten => s,n(play),AGI(picotts.agi,"Marque cinco",es-ES,5)', lines($r['conf'], 'app-announcement-8'), true));
check('without ttsprompts: tts_enabled() is true through picotts.agi (as before)', $r['enabled'] === true);
$r = run_case('without-ttsprompts', 'piper', 'nopicotts');
check('without ttsprompts nor picotts.agi: tts_enabled() is false (as before)', $r['enabled'] === false);
$r = run_case('with-ttsprompts', 'nopiper', 'nopicotts');
check('ttsprompts without engine nor picotts.agi: tts_enabled() is false', $r['enabled'] === false);
$r = run_case('with-ttsprompts', 'piper', 'nopicotts');
check('Piper without picotts.agi: tts_enabled() is true', $r['enabled'] === true);

echo $failures ? "FAILED: $failures\n" : "ALL PASS\n";
exit($failures ? 1 : 0);
