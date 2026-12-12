<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Mensajes de voz sintetizada (ttsprompts), plan de marcado, destinos y página (tts-piper S2, S6):
 *  - ttsprompts_get_config('asterisk') genera el contexto app-ttsprompts con una extensión por mensaje: Answer,
 *    Playback(custom/ttsp-<16 hex>) sin extensión de archivo y Goto al destino; nada más (sin AGI, sin síntesis
 *    durante la llamada); un mensaje cuya grabación no es de este módulo no genera nada; con otro motor no hace nada;
 *  - el módulo es destino: ttsprompts_destinations/getdest/getdestinfo/check_destinations/change_destination;
 *  - page.ttsprompts.php escapa el texto, la descripción y los errores (también la salida de error del motor), y un
 *    error de guardado se muestra en la página sin redirigir y sin llamar a needreload();
 *  - module.xml declara el menú «Synthesized Voice Messages» con embedcategory y el catálogo es_ES lo traduce como
 *    «Mensajes de voz sintetizada».
 *
 * Uso: php tests/ttsprompts_dialplan_test.php   (termina con código 1 si hay algún FAIL; necesita pdo_sqlite)
 */
require __DIR__.'/lib/ttsprompts_fixture.php';
$repo = dirname(__DIR__);
$dir = ttsp_workdir();
$amp_conf = ttsp_amp_conf($dir);
$pdo = ttsp_database();
$active_modules = array('recordings' => array('type' => 'setup'), 'ttsprompts' => array('type' => 'setup'));
require $repo.'/framework/amp_conf/htdocs/admin/libraries/extensions.class.php';
require $repo.'/recordings/functions.inc.php';
require $repo.'/ttsprompts/functions.inc.php';

$id1 = ttsprompts_save('', 'Bienvenida', 'piper', 'es_MX-ald-medium', 'Hola; $(id) `id` "x" [general]', 'ext-local,200,1');
$id2 = ttsprompts_save('', 'Cierre', 'piper', 'es_MX-ald-medium', "Adiós\nhasta luego", 'app-blackhole,hangup,1');
$f1 = recordings_get_file(ttsprompts_get($id1)['recording_id']);
$f2 = recordings_get_file(ttsprompts_get($id2)['recording_id']);
// una fila cuya grabación no es de este módulo
$pdo->exec("INSERT INTO recordings (displayname, filename, description) VALUES ('ajena', 'custom/otra', '')");
$foreign = $pdo->lastInsertId();
$pdo->exec("INSERT INTO ttsprompts (description, engine, voice, prompt_text, cache_key, recording_id, post_dest) VALUES ('x', 'piper', 'v', 't', 'k', $foreign, 'app-blackhole,hangup,1')");

$ext = new extensions();
ttsprompts_get_config('asterisk');
$conf = $ext->generateConf();
$lines = array_values(array_filter(array_map('trim', explode("\n", $conf)), function ($l) { return strpos($l, 'exten =>') === 0; }));
$want = array(
	"exten => $id1,1,Answer",
	"exten => $id1,n,Playback($f1)",
	"exten => $id1,n,Goto(ext-local,200,1)",
	"exten => $id2,1,Answer",
	"exten => $id2,n,Playback($f2)",
	"exten => $id2,n,Goto(app-blackhole,hangup,1)",
);
check('context app-ttsprompts is generated', strpos($conf, '[app-ttsprompts]') !== false);
check('one extension per message: Answer, Playback(custom/<base>), Goto', $lines === $want, implode(' | ', $lines));
check('Playback names the file without extension', preg_match('/^custom\/ttsp-[0-9a-f]{16}$/', $f1) === 1);
check('AGI never appears', stripos($conf, 'agi') === false);
check('the user text never reaches the dialplan', strpos($conf, '$(id)') === false && strpos($conf, 'Hola') === false && strpos($conf, '[general]') === false);
check('a message whose recording is not ours generates nothing', strpos($conf, 'custom/otra') === false);
$ext2 = new extensions();
$ext = $ext2;
ttsprompts_get_config('other');
check('another engine generates nothing', strpos($ext2->generateConf(), 'app-ttsprompts') === false);

// destinos
$d = ttsprompts_destinations();
check('destinations list every message', count($d) === 3 && $d[0]['destination'] === "app-ttsprompts,$id1,1" && $d[0]['description'] === 'Bienvenida', json_encode($d));
check('getdest', ttsprompts_getdest($id1) === array("app-ttsprompts,$id1,1"));
$info = ttsprompts_getdestinfo("app-ttsprompts,$id1,1");
check('getdestinfo describes and links the message', $info['description'] === 'Synthesized voice message: Bienvenida' && strpos($info['edit_url'], "display=ttsprompts&type=setup&extdisplay=$id1") !== false);
check('getdestinfo of another module is false', ttsprompts_getdestinfo('app-announcement-1,s,1') === false);
check('getdestinfo of a missing message is empty', ttsprompts_getdestinfo('app-ttsprompts,999,1') === array());
$cd = ttsprompts_check_destinations(array('ext-local,200,1'));
check('check_destinations filters by destination', count($cd) === 1 && $cd[0]['dest'] === 'ext-local,200,1');
check('check_destinations(true) lists all', count(ttsprompts_check_destinations(true)) === 3);
check('check_destinations(empty) is empty', ttsprompts_check_destinations(array()) === array());
ttsprompts_change_destination('ext-local,200,1', 'ext-local,201,1');
check('change_destination updates the destination', ttsprompts_get($id1)['post_dest'] === 'ext-local,201,1');

// página
$type = 'setup'; $display = 'ttsprompts';
function drawListMenu($r) { global $menu; $menu = $r; }
function drawselects($goto, $i) { return "<tr><td>dest:".htmlspecialchars((string)$goto)."</td></tr>"; }
function form_action_bar($x) { return ''; }
function js_display_confirmation_toasts() { return ''; }
function framework_display_destination_usage($d) { return array(); }
function ipbx_usage_info($a, $b) { return ''; }
class Redirected extends Exception { }
function redirect_standard() { throw new Redirected(implode(',', func_get_args())); }
function run_page($post, $extdisplay = '')
{
	global $repo, $type, $display, $reloads, $_SESSION;
	$_POST = $post;
	$_REQUEST = $post;
	$_SESSION = array();
	$GLOBALS['extdisplay'] = $extdisplay;
	$extdisplay = $GLOBALS['extdisplay'];
	$reloads = 0;
	ob_start();
	$redirected = false;
	try {
		include $repo.'/ttsprompts/page.ttsprompts.php';
	} catch (Redirected $e) {
		$redirected = true;
	}
	return array(ob_get_clean(), $redirected);
}
$pdo->exec("UPDATE ttsprompts SET description = '<b>Hola</b>' WHERE id = $id1");
list($html) = run_page(array(), (string)$id1);
check('edit page escapes the description', strpos($html, '<b>Hola</b>') === false && strpos($html, '&lt;b&gt;Hola&lt;/b&gt;') !== false);
check('edit page shows the stored text escaped', strpos($html, '&quot;x&quot;') !== false && strpos($html, '"x"') === false);
check('edit page lists the voices, without the retired es_MX-claude-high', strpos($html, 'es_MX-ald-medium') !== false && strpos($html, 'claude') === false);
check('edit page shows the engine status', strpos($html, 'ttsprompts-status') !== false && strpos($html, 'Ready') !== false);
check('list menu entries are escaped', $GLOBALS['menu'][0][1] === '&lt;b&gt;Hola&lt;/b&gt;' || in_array('&lt;b&gt;Hola&lt;/b&gt;', array_column($GLOBALS['menu'], 1), true));

putenv('TTSP_FAKE_MODE=fail');
$before = (int)$pdo->query('SELECT COUNT(*) FROM ttsprompts')->fetchColumn();
list($html, $redirected) = run_page(array('action' => 'add', 'description' => 'Nuevo', 'engine' => 'piper', 'voice' => 'es_MX-ald-medium',
	'prompt_text' => '<script>alert(1)</script>', 'goto0' => 'x', 'x' => 'app-blackhole,hangup,1'));
putenv('TTSP_FAKE_MODE');
check('a save error stays on the page (no redirect, no reload)', !$redirected && $reloads === 0);
check('the error message is shown', strpos($html, 'The speech engine failed (exit code 3).') !== false);
check('the engine stderr is shown escaped', strpos($html, '&lt;script&gt;alert(1)&lt;/script&gt; model error') !== false);
check('no raw script tag reaches the page', strpos($html, '<script>alert(1)') === false);
check('the form keeps what was typed', strpos($html, '&lt;script&gt;alert(1)&lt;/script&gt;</textarea>') !== false && strpos($html, 'value="Nuevo"') !== false);
check('no row was added', (int)$pdo->query('SELECT COUNT(*) FROM ttsprompts')->fetchColumn() === $before);

list($html, $redirected) = run_page(array('action' => 'add', 'description' => 'Nuevo', 'engine' => 'piper', 'voice' => 'es_MX-ald-medium',
	'prompt_text' => 'Texto correcto.', 'goto0' => 'x', 'x' => 'app-blackhole,hangup,1'));
check('a good save redirects and asks for a reload', $redirected && $reloads === 1 && $_SESSION['msgtype'] === 'success');
$newid = $_REQUEST['extdisplay'];
list($html, $redirected) = run_page(array('action' => 'delete', 'ttsprompt_id' => $newid), $newid);
check('delete redirects, asks for a reload and removes the row', $redirected && $reloads === 1 && ttsprompts_get($newid) === null);

// module.xml e i18n
$x = simplexml_load_file("$repo/ttsprompts/module.xml");
check('module.xml: rawname, menu item and embedcategory', (string)$x->rawname === 'ttsprompts' && (string)$x->menuitems->ttsprompts === 'Synthesized Voice Messages'
	&& trim((string)$x->embedcategory) !== '' && (string)$x->category === 'Applications');
$po = file_get_contents("$repo/ttsprompts/i18n/es_ES/LC_MESSAGES/ttsprompts.po");
check('es_ES catalog names the module «Mensajes de voz sintetizada»', strpos($po, "msgid \"Synthesized Voice Messages\"\nmsgstr \"Mensajes de voz sintetizada\"") !== false);
finish();
