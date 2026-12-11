<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * «Reapuntar destinos» de un mensaje importado (tts-piper S6, T6): paso aparte, explícito y reversible.
 *  - el informe de uso lista quién apunta al destino viejo app-tts,<id>,1 (IVR real, una ruta entrante de prueba,
 *    otro mensaje viejo y otro mensaje nuevo) y marca qué se puede reapuntar solo (módulos con
 *    <módulo>_change_destination) y qué debe cambiarse a mano;
 *  - reapuntar usa framework_change_destination() del marco, nunca toca las tablas del módulo anterior, guarda lo
 *    que movió y pide «Aplicar Cambios»; «Deshacer» deja exactamente los valores anteriores;
 *  - no se reapunta dos veces, ni si el mensaje nuevo ya está en uso; no se deshace si algo nuevo apunta al mensaje.
 *
 * Uso: php tests/ttsprompts_import_repoint_test.php   (termina con código 1 si hay algún FAIL; necesita pdo_sqlite)
 */
require __DIR__.'/lib/ttsprompts_fixture.php';
$repo = dirname(__DIR__);
$dir = ttsp_workdir();
$amp_conf = ttsp_amp_conf($dir);
$pdo = ttsp_database();
$active_modules = array('framework' => array('type' => 'setup'), 'ivr' => array('type' => 'setup'), 'routefake' => array('type' => 'setup'),
	'notefake' => array('type' => 'setup'), 'recordings' => array('type' => 'setup'), 'tts' => array('type' => 'tool'), 'ttsprompts' => array('type' => 'setup'));
require $repo.'/framework/amp_conf/htdocs/admin/libraries/usage_registry.functions.php';
require $repo.'/recordings/functions.inc.php';
require $repo.'/ivr/functions.inc.php';
require $repo.'/tts/functions.inc.php';
require $repo.'/ttsprompts/functions.inc.php';

// IVR (funciones reales del módulo ivr) y una ruta entrante de prueba (módulo con check y change, como core)
$pdo->exec('CREATE TABLE ivr_details (id INTEGER PRIMARY KEY, name VARCHAR(50))');
$pdo->exec('CREATE TABLE ivr_entries (ivr_id INTEGER, selection VARCHAR(10), dest VARCHAR(200))');
$pdo->exec('CREATE TABLE incoming (extension VARCHAR(50), destination VARCHAR(200))');
$pdo->exec('CREATE TABLE notes (id INTEGER PRIMARY KEY, dest VARCHAR(200))');
function routefake_check_destinations($dest = true)
{
	global $db;
	$rows = $dest === true ? $db->getAll('SELECT extension, destination FROM incoming', DB_FETCHMODE_ASSOC)
		: $db->getAll('SELECT extension, destination FROM incoming WHERE destination IN ('.implode(',', array_fill(0, count($dest), '?')).')', array_values($dest), DB_FETCHMODE_ASSOC);
	$out = array();
	foreach ($rows as $r) {
		$out[] = array('dest' => $r['destination'], 'description' => 'Inbound route: '.$r['extension'], 'edit_url' => 'config.php?display=did&extdisplay='.$r['extension']);
	}
	return $out;
}
function routefake_change_destination($old, $new)
{
	global $db;
	$db->query('UPDATE incoming SET destination = ? WHERE destination = ?', array($new, $old));
}
// módulo que informa su uso pero no sabe reapuntar
function notefake_check_destinations($dest = true)
{
	global $db;
	$rows = $db->getAll('SELECT id, dest FROM notes', DB_FETCHMODE_ASSOC);
	$out = array();
	foreach ($rows as $r) {
		$out[] = array('dest' => $r['dest'], 'description' => 'Note '.$r['id'], 'edit_url' => 'config.php?display=notes&id='.$r['id']);
	}
	return $out;
}
function snap($pdo)
{
	$out = array();
	foreach (array('ivr_entries', 'incoming', 'notes') as $t) {
		$out[$t] = $pdo->query("SELECT * FROM $t ORDER BY rowid")->fetchAll(PDO::FETCH_ASSOC);
	}
	$out['ttsprompts'] = $pdo->query('SELECT id, post_dest FROM ttsprompts ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
	return $out;
}

list($l1, $l2) = ttsp_legacy_tables($pdo, array(
	array('Bienvenida', 'flite', 'Hola.', 'app-blackhole,hangup,1'),
	array('Otro viejo', 'flite', 'Adiós.', 'app-tts,1,1'),
));
check('fixture: legacy ids', $l1 === 1 && $l2 === 2);
$old = 'app-tts,1,1';
$pdo->exec("INSERT INTO ivr_details (id, name) VALUES (5, 'Menú <b>')");
$pdo->exec("INSERT INTO ivr_entries VALUES (5, '1', '$old'), (5, '2', 'app-blackhole,hangup,1')");
$pdo->exec("INSERT INTO incoming VALUES ('5551234', '$old'), ('5559999', 'ext-local,200,1')");
$pdo->exec("INSERT INTO notes VALUES (1, '$old')");
$other = ttsprompts_save('', 'Mensaje nuevo', 'piper', 'es_MX-claude-high', 'Texto.', $old);
$res = ttsprompts_import_legacy(array($l1), 'piper', 'es_MX-claude-high');
$pid = (int)$res[0]['id'];
$new = 'app-ttsprompts,'.$pid.',1';
check('fixture: message imported', $res[0]['status'] === 'imported' && $pid > 0);
$legacy = ttsp_legacy_dump($pdo);
$before = snap($pdo);

// informe
$usage = ttsprompts_legacy_usage($l1);
$byDesc = array_column($usage, null, 'description');
check('the report lists every object that points to the legacy message', count($usage) === 5, json_encode($usage));
check('the report includes the IVR option, re-pointable', isset($byDesc['IVR: Menú <b> / Option: 1']) && $byDesc['IVR: Menú <b> / Option: 1']['module'] === 'ivr' && $byDesc['IVR: Menú <b> / Option: 1']['auto'] === true);
check('the report includes the inbound route, re-pointable', isset($byDesc['Inbound route: 5551234']) && $byDesc['Inbound route: 5551234']['auto'] === true);
check('the report includes the other new message, re-pointable', isset($byDesc['Synthesized voice message: Mensaje nuevo']) && $byDesc['Synthesized voice message: Mensaje nuevo']['auto'] === true);
check('a module without change_destination must be changed by hand', isset($byDesc['Note 1']) && $byDesc['Note 1']['auto'] === false);
check('a legacy message pointing to it is never re-pointed', isset($byDesc['Text to Speech: Otro viejo']) && $byDesc['Text to Speech: Otro viejo']['auto'] === false);
check('the report changes nothing', snap($pdo) === $before && ttsp_legacy_dump($pdo) === $legacy);

// reapuntar
$r = ttsprompts_repoint($pid);
$after = snap($pdo);
check('re-pointing moves the IVR option', $after['ivr_entries'][0]['dest'] === $new && $after['ivr_entries'][1]['dest'] === 'app-blackhole,hangup,1');
check('re-pointing moves the inbound route only', $after['incoming'][0]['destination'] === $new && $after['incoming'][1]['destination'] === 'ext-local,200,1');
check('re-pointing moves the other new message', ttsprompts_get($other)['post_dest'] === $new);
check('re-pointing leaves the manual ones', $after['notes'][0]['dest'] === $old);
check('re-pointing never touches the legacy tables', ttsp_legacy_dump($pdo) === $legacy);
check('re-pointing reports what moved and what is left', count($r['moved']) === 3 && count($r['manual']) === 2, json_encode($r));
check('the re-point state is recorded', ttsprompts_imported_map()[$l1]['legacy_repoint'] !== null);
check('the imported message keeps its own destination', ttsprompts_get($pid)['post_dest'] === 'app-blackhole,hangup,1');

$e = null;
try { ttsprompts_repoint($pid); } catch (TtsPromptsError $x) { $e = $x; }
check('re-pointing twice is refused', $e && $e->kind === 'repoint_active');

// deshacer
ttsprompts_repoint_undo($pid);
check('undo restores the exact previous values', snap($pdo) === $before, json_encode(snap($pdo)));
check('undo clears the state', ttsprompts_imported_map()[$l1]['legacy_repoint'] === null);
check('undo never touches the legacy tables', ttsp_legacy_dump($pdo) === $legacy);
$e = null;
try { ttsprompts_repoint_undo($pid); } catch (TtsPromptsError $x) { $e = $x; }
check('undo without a re-point is refused', $e && $e->kind === 'undo_none');

// no se deshace si algo nuevo apunta al mensaje
ttsprompts_repoint($pid);
$pdo->exec("INSERT INTO incoming VALUES ('5550000', '$new')");
$mid = snap($pdo);
$e = null;
try { ttsprompts_repoint_undo($pid); } catch (TtsPromptsError $x) { $e = $x; }
check('undo is refused when something else now points to the new message', $e && $e->kind === 'undo_conflict' && snap($pdo) === $mid);
$pdo->exec("DELETE FROM incoming WHERE extension = '5550000'");
ttsprompts_repoint_undo($pid);
check('after removing it, undo works', snap($pdo) === $before);

// no se reapunta si el mensaje nuevo ya está en uso
$pdo->exec("INSERT INTO incoming VALUES ('5550000', '$new')");
$mid = snap($pdo);
$e = null;
try { ttsprompts_repoint($pid); } catch (TtsPromptsError $x) { $e = $x; }
check('re-pointing is refused when the new message is already in use', $e && $e->kind === 'repoint_new_in_use' && snap($pdo) === $mid);
$pdo->exec("DELETE FROM incoming WHERE extension = '5550000'");

// un mensaje no importado no se reapunta
$e = null;
try { ttsprompts_repoint($other); } catch (TtsPromptsError $x) { $e = $x; }
check('a message that was not imported cannot be re-pointed', $e && $e->kind === 'not_imported');

// página
$type = 'setup'; $display = 'ttsprompts';
function drawListMenu($r) {}
function drawselects($goto, $i) { return ''; }
function form_action_bar($x) { return ''; }
function js_display_confirmation_toasts() { return ''; }
function ipbx_usage_info($a, $b) { return ''; }
class Redirected extends Exception { }
function redirect_standard() { throw new Redirected(implode(',', func_get_args())); }
function run_page($post, $get = array())
{
	global $repo, $type, $display, $reloads, $_SESSION;
	$_POST = $post;
	$_REQUEST = $post + $get;
	$_SESSION = array();
	$extdisplay = '';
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
list($html) = run_page(array(), array('view' => 'import'));
check('the import view shows the usage report escaped', strpos($html, 'IVR: Menú &lt;b&gt; / Option: 1') !== false && strpos($html, 'Menú <b>') === false);
check('the import view marks what must be changed by hand', strpos($html, 'Change it by hand') !== false);
check('the import view offers «Re-point destinations»', strpos($html, 'name="action" value="repoint"') !== false && strpos($html, 'Re-point destinations') !== false);
list($html, $redirected) = run_page(array('action' => 'repoint', 'view' => 'import', 'ttsprompt_id' => (string)$pid));
check('re-pointing from the page redirects to the import view and asks to apply changes', $redirected === 'view' && $reloads === 1 && $_SESSION['msgtype'] === 'success', var_export($redirected, true).$html);
check('re-pointing from the page moved the objects', snap($pdo)['incoming'][0]['destination'] === $new);
list($html) = run_page(array(), array('view' => 'import'));
check('the import view offers «Undo» after re-pointing', strpos($html, 'name="action" value="repoint_undo"') !== false && strpos($html, 'Undo') !== false);
list($html, $redirected) = run_page(array('action' => 'repoint_undo', 'view' => 'import', 'ttsprompt_id' => (string)$pid));
check('undo from the page restores and asks to apply changes', $redirected === 'view' && $reloads === 1 && snap($pdo) === $before);
list($html, $redirected) = run_page(array('action' => 'repoint_undo', 'view' => 'import', 'ttsprompt_id' => (string)$pid));
check('a refused undo shows the reason without reload', !$redirected && $reloads === 0 && strpos($html, 'There is no re-pointing to undo for this message.') !== false);
check('the legacy tables never changed', ttsp_legacy_dump($pdo) === $legacy);

finish();
