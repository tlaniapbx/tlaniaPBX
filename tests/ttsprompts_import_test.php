<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Importación explícita de los mensajes del módulo anterior (tts) a ttsprompts (tts-piper S6, T6). Con SQLite en
 * memoria, las tablas reales del módulo anterior y Piper/sox falsos:
 *  - ttsprompts_legacy_list() lista los mensajes viejos (también los de texto hostil o demasiado largo);
 *  - importar pasa cada mensaje por ttsprompts_save(): Piper corre una vez por texto distinto, se guarda
 *    legacy_tts_id, el destino posterior del mensaje viejo pasa a ser el del nuevo;
 *  - importar otra vez lo omite («ya importado») sin ejecutar el motor;
 *  - un mensaje que falla (texto largo, destino vacío, error del motor) informa su causa, no deja archivo ni fila y
 *    no impide que los demás se importen;
 *  - las tablas del módulo anterior quedan idénticas byte a byte y su plan de marcado no cambia;
 *  - la página muestra la sección solo si hay mensajes viejos, escapa todo y muestra el resultado por mensaje.
 *
 * Uso: php tests/ttsprompts_import_test.php   (termina con código 1 si hay algún FAIL; necesita pdo_sqlite)
 */
require __DIR__.'/lib/ttsprompts_fixture.php';
$repo = dirname(__DIR__);
$dir = ttsp_workdir();
$amp_conf = ttsp_amp_conf($dir);
$pdo = ttsp_database();
$active_modules = array('recordings' => array('type' => 'setup'), 'ttsprompts' => array('type' => 'setup'), 'tts' => array('type' => 'tool'));
require $repo.'/framework/amp_conf/htdocs/admin/libraries/extensions.class.php';
require $repo.'/framework/amp_conf/htdocs/admin/libraries/usage_registry.functions.php';
require $repo.'/recordings/functions.inc.php';
require $repo.'/tts/functions.inc.php';
require $repo.'/ttsprompts/functions.inc.php';

$custom = "$dir/ast/sounds/custom";
function files_in($d) { $f = array_values(array_diff(scandir($d), array('.', '..'))); sort($f); return $f; }
function nrows($table) { global $pdo; return (int)$pdo->query("SELECT COUNT(*) FROM $table")->fetchColumn(); }
function legacy_dialplan()
{
	global $ext;
	$ext = new extensions();
	tts_get_config('asterisk');
	return $ext->generateConf();
}
function by_legacy($results)
{
	$out = array();
	foreach ($results as $r) {
		$out[$r['legacy_id']] = $r;
	}
	return $out;
}

$hostile = "Hola; \$(id) `id` \"x\" [general]\n<script>alert(1)</script>";
$long = str_repeat('a ', 1500);
list($l1, $l2, $l3, $l4, $l5, $l6) = ttsp_legacy_tables($pdo, array(
	array('Bienvenida <b>', 'flite', $hostile, 'ext-local,200,1'),
	array('Horario', 'flite', 'Lunes a viernes de nueve a seis.', 'app-blackhole,hangup,1'),
	array('Largo', 'flite', $long, 'app-blackhole,hangup,1'),
	array('Sin destino', 'flite', 'Este no tiene destino.', null),
	array('Horario copia', 'flite', 'Lunes a viernes de nueve a seis.', 'app-blackhole,hangup,1'),
	array('Falla', 'flite', 'El motor falla con este.', 'app-blackhole,hangup,1'),
));
$legacyBefore = ttsp_legacy_dump($pdo);
$planBefore = legacy_dialplan();
check('the legacy dialplan has the legacy messages', strpos($planBefore, '[app-tts]') !== false && strpos($planBefore, 'tlania-tts.agi') !== false);

// lista
$list = ttsprompts_legacy_list();
check('the legacy list has every legacy message', is_array($list) && array_map('intval', array_column($list, 'tts_id')) === array($l1, $l2, $l3, $l4, $l5, $l6), json_encode($list));
check('the legacy list keeps the raw text, engine and destination', $list[0]['tts_text'] === $hostile && $list[0]['tts_engine'] === 'flite' && $list[0]['dest'] === 'ext-local,200,1');
check('nothing is imported yet', ttsprompts_imported_map() === array());

// importar 1, 2, 3 (largo) y 4 (sin destino) a la vez
$res = by_legacy(ttsprompts_import_legacy(array($l1, $l2, $l3, $l4), 'piper', 'es_MX-claude-high'));
check('the two good messages are imported', $res[$l1]['status'] === 'imported' && $res[$l2]['status'] === 'imported', json_encode($res));
check('Piper ran once per distinct text', ttsp_count($dir, 'piper') === 2);
check('the hostile text reached Piper only on stdin, normalized', file_get_contents("$dir/log/piper.stdin.1") === ttsprompts_normalize_text($hostile)."\n"
	&& strpos(file_get_contents("$dir/log/piper.argv.1"), 'Hola') === false);
check('the too long text fails with its reason', $res[$l3]['status'] === 'failed' && $res[$l3]['error'] instanceof TtsPromptsError && $res[$l3]['error']->kind === 'text_too_long');
check('the message without destination fails with its reason', $res[$l4]['status'] === 'failed' && $res[$l4]['error']->kind === 'dest_missing');
check('the failures leave no row', nrows('ttsprompts') === 2 && nrows('recordings') === 3);
check('the failures leave no audio file', count(files_in($custom)) === 4, implode(',', files_in($custom)));
$map = ttsprompts_imported_map();
check('the imported messages record their legacy id', isset($map[$l1], $map[$l2]) && count($map) === 2
	&& (int)$map[$l1]['id'] === (int)$res[$l1]['id'] && (int)$map[$l2]['id'] === (int)$res[$l2]['id'], json_encode($map));
$m1 = ttsprompts_get($res[$l1]['id']);
$m2 = ttsprompts_get($res[$l2]['id']);
check('the imported message keeps the legacy destination after playback', $m1['post_dest'] === 'ext-local,200,1' && $m2['post_dest'] === 'app-blackhole,hangup,1');
check('the imported message uses the chosen engine and voice', $m1['engine'] === 'piper' && $m1['voice'] === 'es_MX-claude-high');
check('the imported description is cleaned like any other', $m1['description'] === ttsprompts_clean_description('Bienvenida <b>') && $m2['description'] === 'Horario', $m1['description']);
check('the imported text is normalized', $m1['prompt_text'] === ttsprompts_normalize_text($hostile));
check('the imported message is a system recording', recordings_get_file($m1['recording_id']) === 'custom/'.ttsprompts_base_name($m1['cache_key']));

// el mismo texto que otro ya generado: caché
$res = by_legacy(ttsprompts_import_legacy(array($l5), 'piper', 'es_MX-claude-high'));
check('a message with an already generated text is imported without Piper', $res[$l5]['status'] === 'imported' && ttsp_count($dir, 'piper') === 2);

// otra vez: se omiten
$res = by_legacy(ttsprompts_import_legacy(array($l1, $l2, $l5), 'piper', 'es_MX-ald-medium'));
check('importing again skips them as already imported', $res[$l1]['status'] === 'skipped' && $res[$l2]['status'] === 'skipped' && $res[$l5]['status'] === 'skipped', json_encode($res));
$e = null;
try { ttsprompts_save('', 'Otra vez', 'piper', 'es_MX-ald-medium', 'Texto distinto.', 'app-blackhole,hangup,1', $l1); } catch (TtsPromptsError $x) { $e = $x; }
check('saving with an already imported origin fails before running the engine (checked under the lock)', $e && $e->kind === 'already_imported');
check('importing again does not run the engine nor add rows', ttsp_count($dir, 'piper') === 2 && nrows('ttsprompts') === 3);

// error del motor: no deja nada
putenv('TTSP_FAKE_MODE=fail');
$files = files_in($custom);
$res = by_legacy(ttsprompts_import_legacy(array($l6), 'piper', 'es_MX-claude-high'));
putenv('TTSP_FAKE_MODE');
check('an engine error is reported with its reason', $res[$l6]['status'] === 'failed' && $res[$l6]['error']->kind === 'engine_failed');
check('an engine error leaves no file nor row', files_in($custom) === $files && nrows('ttsprompts') === 3 && !isset(ttsprompts_imported_map()[$l6]));
$res = by_legacy(ttsprompts_import_legacy(array($l6, 99999), 'piper', 'es_MX-claude-high'));
check('after the error it can be imported', $res[$l6]['status'] === 'imported');
check('an unknown legacy id fails as not found', $res[99999]['status'] === 'failed' && $res[99999]['error']->kind === 'not_found');

// el módulo anterior no cambió
check('the legacy tables are byte-identical', ttsp_legacy_dump($pdo) === $legacyBefore);
check('the legacy dialplan is unchanged', legacy_dialplan() === $planBefore);

// editar un mensaje importado conserva su origen
$e = ttsprompts_save($res[$l6]['id'], 'Falla editada', 'piper', 'es_MX-claude-high', 'Otro texto.', 'app-blackhole,hangup,1');
check('editing an imported message keeps its legacy id', isset(ttsprompts_imported_map()[$l6]) && (int)ttsprompts_imported_map()[$l6]['id'] === (int)$e);
// un mensaje nuevo normal no tiene origen
$n = ttsprompts_save('', 'Nuevo', 'piper', 'es_MX-claude-high', 'Nuevo texto.', 'app-blackhole,hangup,1');
check('a normal new message has no legacy id', $pdo->query("SELECT legacy_tts_id FROM ttsprompts WHERE id = $n")->fetchColumn() === null);

// página
$type = 'setup'; $display = 'ttsprompts';
function drawListMenu($r) { global $menu; $menu = $r; }
function drawselects($goto, $i) { return "<tr><td>dest:".htmlspecialchars((string)$goto)."</td></tr>"; }
function form_action_bar($x) { return ''; }
function js_display_confirmation_toasts() { return ''; }
function ipbx_usage_info($a, $b) { return ''; }
class Redirected extends Exception { }
function redirect_standard() { throw new Redirected(implode(',', func_get_args())); }
function run_page($post, $extdisplay = '', $get = array())
{
	global $repo, $type, $display, $reloads, $_SESSION;
	$_POST = $post;
	$_REQUEST = $post + $get;
	$_SESSION = array();
	$GLOBALS['extdisplay'] = $extdisplay;
	$extdisplay = $GLOBALS['extdisplay'];
	$reloads = 0;
	ob_start();
	$redirected = false;
	try {
		include $repo.'/ttsprompts/page.ttsprompts.php';
	} catch (Redirected $e) {
		$redirected = $e->getMessage() === '' ? true : $e->getMessage();
	}
	return array(ob_get_clean(), $redirected);
}

list($html) = run_page(array());
check('the main page links to the import when legacy messages exist', strpos($html, 'view=import') !== false && strpos($html, 'Import messages from the previous module') !== false);
list($html) = run_page(array(), '', array('view' => 'import'));
check('the import view has its heading', strpos($html, 'Import messages from the previous module') !== false);
check('the import view escapes the legacy description and text', strpos($html, 'Bienvenida &lt;b&gt;') !== false && strpos($html, '&lt;script&gt;alert(1)&lt;/script&gt;') !== false
	&& strpos($html, '<script>alert(1)') === false && strpos($html, 'Bienvenida <b>') === false);
check('the import view shows legacy engine and destination', strpos($html, 'flite') !== false && strpos($html, 'ext-local,200,1') !== false);
check('the import view marks imported messages', substr_count($html, 'Already imported') >= 4);
check('the import view offers a checkbox only for messages not yet imported', preg_match_all('/name="legacy_ids\[\]"/', $html) === 2
	&& strpos($html, 'name="legacy_ids[]" value="'.$l3.'"') !== false && strpos($html, 'name="legacy_ids[]" value="'.$l4.'"') !== false);
check('the import view offers engine and voice, Piper default voice selected', strpos($html, '<option value="piper|es_MX-claude-high" selected') !== false
	&& strpos($html, 'value="piper|es_MX-ald-medium"') !== false);
check('the import view has the «Import selected» button', strpos($html, 'value="import"') !== false && strpos($html, 'Import selected') !== false);

$pdo->exec("UPDATE tts SET tts_text = 'Ahora sí cabe.' WHERE tts_id = $l3");
$before = ttsp_legacy_dump($pdo);
list($html, $redirected) = run_page(array('action' => 'import', 'view' => 'import', 'legacy_ids' => array((string)$l3, (string)$l4, (string)$l1), 'import_voice' => 'piper|es_MX-claude-high'));
check('the import action shows the results on the page', !$redirected && strpos($html, 'ttsprompts-import-results') !== false, var_export($redirected, true));
check('the result says imported, failed with reason, and already imported', strpos($html, 'Imported') !== false
	&& strpos($html, 'Please choose a valid destination after playback.') !== false && strpos($html, 'Already imported') !== false);
check('an import that created messages asks to apply changes', $reloads === 1);
check('the page import did not modify the legacy tables', ttsp_legacy_dump($pdo) === $before);
list($html) = run_page(array('action' => 'import', 'view' => 'import', 'legacy_ids' => array('x'), 'import_voice' => 'piper|es_MX-claude-high'));
check('an import that created nothing does not ask to apply changes', $reloads === 0);
list($html) = run_page(array('action' => 'import', 'view' => 'import', 'legacy_ids' => array((string)$l4), 'import_voice' => 'nope'));
check('an invalid engine choice is reported', strpos($html, 'The selected speech engine does not exist.') !== false && $reloads === 0);

finish();
