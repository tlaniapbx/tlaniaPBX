<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Mensajes de voz sintetizada (ttsprompts): ElevenLabs solo con la clave y la voz del usuario, y la voz de Piper
 * es_MX-claude-high retirada, con un transporte HTTP falso (nunca la API real):
 *  - el repositorio no trae ninguna clave, voz ni cuenta de ElevenLabs (ni la voz que antes venía por omisión);
 *  - sin clave no hay ninguna petición: ni voces ni modelos (lista fija de modelos), ni al guardar los ajustes;
 *  - con clave pero sin voz, ElevenLabs no se usa (tlania-tts y los anuncios van a Piper) y la página lo dice;
 *  - al guardar una clave se comprueba: clave inválida o sin red dan un aviso claro, el «Estado del motor» lo
 *    recuerda y se usa Piper; la clave se reemplaza y se borra, y el archivo queda 0640;
 *  - es_MX-claude-high no se ofrece aunque siga instalada; un mensaje guardado con ella conserva su audio y,
 *    al regenerarse, usa es_MX-ald-medium.
 *
 * Uso: php tests/ttsprompts_elevenlabs_user_key_test.php   (termina con código 1 si hay algún FAIL; necesita pdo_sqlite)
 */
require __DIR__.'/lib/ttsprompts_fixture.php';
$repo = dirname(__DIR__);

// el repositorio no trae cuenta de ElevenLabs: ni la voz que venía por omisión ni claves escritas
$oldVoice = 'BY6Xf5zPJT'.'wmBvyuuyXr';
$hits = array();
$tracked = array();
$it = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(new RecursiveDirectoryIterator($repo, FilesystemIterator::SKIP_DOTS),
	function ($f) { return !in_array($f->getFilename(), array('.git', '.claude', 'node_modules'), true); }));
foreach ($it as $f) {
	$path = $f->getPathname();
	$rel = substr($path, strlen($repo) + 1);
	if (!$f->isFile() || $f->getSize() > 2000000) {
		continue;
	}
	$tracked[] = $rel;
	$text = (string)file_get_contents($path);
	if (strpos($text, $oldVoice) !== false || preg_match('/\bsk_[0-9a-f]{32,}\b/', $text)) {
		$hits[] = $rel;
	}
}
check('no ElevenLabs voice, key or account is shipped in the repository', $tracked && !$hits, implode(', ', $hits));

$dir = ttsp_workdir();
$amp_conf = ttsp_amp_conf($dir);
$pdo = ttsp_database();
$active_modules = array('recordings' => array('type' => 'setup'), 'ttsprompts' => array('type' => 'setup'));
require $repo.'/recordings/functions.inc.php';
require $repo.'/ttsprompts/functions.inc.php';
require __DIR__.'/lib/ttsprompts_cloud_fake.php';

$keyfile = "$dir/etc/ttsprompts_elevenlabs.key";
$custom = "$dir/ast/sounds/custom";
$dest = 'app-blackhole,hangup,1';
check('there is no built-in voice constant', !defined('TTSPROMPTS_ELEVENLABS_VOICE'));
check('without settings the engine has no voice', TtsPromptsEngines::get('elevenlabs', ttsprompts_settings())->defaultVoice() === '');

$fake = new TtspFakeTransport();
$fake->reply('/v2/voices', 200, 'application/json', ttsp_voices_json());
$fake->reply('/v1/models', 200, 'application/json', ttsp_models_json());
TtsPromptsEngines::register('elevenlabs', function (array $s) use (&$fake) {
	return new TtsPromptsElevenLabsEngine($s + ttsprompts_config_all(), $fake);
});

// página (dobles del marco, como en ttsprompts_cloud_save_test.php)
$type = 'setup'; $display = 'ttsprompts';
function drawListMenu($r) { global $menu; $menu = $r; }
function drawselects($goto, $i) { return "<tr><td>dest:".htmlspecialchars((string)$goto)."</td></tr>"; }
function form_action_bar($x) { return ''; }
function js_display_confirmation_toasts() { return ''; }
function framework_display_destination_usage($d) { return array(); }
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
function flash() { return isset($_SESSION['msg']) ? base64_decode($_SESSION['msg']) : ''; }
function save_settings($key, $voice, $model = 'eleven_v4', $delete = false)
{
	$post = array('action' => 'cloud_save', 'view' => 'elevenlabs', 'el_key' => $key, 'el_voice' => $voice, 'el_model' => $model);
	if ($delete) {
		$post['el_key_delete'] = '1';
	}
	return run_page($post);
}

// sin clave: ninguna petición
$cloud = TtsPromptsEngines::get('elevenlabs', ttsprompts_settings());
check('without a key, models() is the fixed list and asks nothing', $cloud->models() === ttsprompts_cloud_known_models() && $cloud->voices() === array() && !$fake->calls);
check('the fixed list starts with eleven_v4 and has the multilingual model', ttsprompts_cloud_known_models()[0] === 'eleven_v4' && in_array('eleven_multilingual_v2', ttsprompts_cloud_known_models(), true));
list($html) = run_page(array(), '', array('view' => 'elevenlabs'));
check('without a key, the settings page asks nothing', !$fake->calls);
check('the model is a dropdown of the fixed list', strpos($html, '<select name="el_model"') !== false && strpos($html, '<option value="eleven_v4" selected>') !== false
	&& strpos($html, '<option value="eleven_multilingual_v2">') !== false && strpos($html, 'list="ttsprompts-cloud-models"') === false);
check('the voice field is blank', preg_match('/<input type="text" name="el_voice"[^>]*value=""/', $html) === 1);
check('the key field is a password field', preg_match('/<input type="password" name="el_key"[^>]*value=""/', $html) === 1);
list($html, $redirected) = save_settings('', '', 'eleven_multilingual_v2');
check('saving without a key and with a blank voice works and asks nothing', $redirected === 'view' && !$fake->calls && $_SESSION['msgtype'] === 'success'
	&& ttsprompts_config_all() === array('elevenlabs_voice' => '', 'elevenlabs_model' => 'eleven_multilingual_v2', 'elevenlabs_check' => ''), $html);
list($html) = run_page(array());
check('the main page asks nothing without a key', !$fake->calls);
check('the engine status shows no voice', strpos($html, '(no voice)') !== false && strpos($html, '<code>eleven_multilingual_v2</code>') !== false);

// clave guardada, sin voz: ElevenLabs no se usa
$secret = 'sk_'.bin2hex(random_bytes(20));
list($html, $redirected) = save_settings($secret, '');
clearstatcache();
check('the key is saved in its file with mode 0640', is_file($keyfile) && (fileperms($keyfile) & 0777) === 0640 && file_get_contents($keyfile) === $secret);
check('saving a key checks it once', count($fake->calls) === 1 && strpos($fake->calls[0]['url'], '/v2/voices?page_size=1') !== false && $_SESSION['msgtype'] === 'success');
check('the check result is remembered', ttsprompts_config_all()['elevenlabs_check'] === 'ok');
$fake->calls = array();
check('with a key but no voice, the speech engines skip ElevenLabs', array_keys(ttsprompts_speech_engines(ttsprompts_settings()))[0] === 'piper' && !isset(ttsprompts_speech_engines(ttsprompts_settings())['elevenlabs']) && !$fake->calls);
list($html) = run_page(array(), '', array('view' => 'elevenlabs'));
check('the settings page says a key is saved without showing it', strpos($html, 'A key is saved.') !== false && strpos($html, $secret) === false
	&& strpos($html, substr($secret, 3, 12)) === false);
check('the settings page says that without a voice Piper is used', strpos($html, 'No voice: ElevenLabs is not used') !== false);
check('with the key, the model dropdown is the account list', strpos($html, '<option value="eleven_rp_model">') !== false && strpos($html, 'scribe_v2') === false
	&& strpos($html, 'bad id') === false);
list($html) = run_page(array());
check('the engine status says the key is saved but there is no voice', strpos($html, 'A key is saved, but no voice: ElevenLabs is not used (Piper is used).') !== false
	&& strpos($html, $secret) === false);

// clave inválida: aviso claro, estado y Piper
$fake->reply('/v2/voices', 401, 'application/json', '{"detail":{"status":"invalid_api_key","message":"Invalid API key"}}');
TtsPromptsElevenLabsEngine::clearCache();
$bad = 'sk_'.bin2hex(random_bytes(20));
list($html, $redirected) = save_settings($bad, 'RPvozFicticia0001');
check('an invalid key is replaced and saved', $redirected === 'view' && file_get_contents($keyfile) === $bad);
check('an invalid key gives a clear warning that Piper is used', $_SESSION['msgtype'] === 'warning'
	&& strpos(flash(), 'ElevenLabs rejected the API key.') !== false && strpos(flash(), 'Meanwhile Piper is used.') !== false && strpos(flash(), $bad) === false, flash());
check('the failed check is remembered', ttsprompts_config_all()['elevenlabs_check'] === 'cloud_bad_key');
list($html) = run_page(array());
check('the engine status says the last check failed and Piper is used', strpos($html, 'The last check failed: ElevenLabs rejected the API key.') !== false
	&& strpos($html, 'Piper is used.') !== false && strpos($html, '<code>RPvozFicticia0001</code>') !== false);
$fake->reply('/v1/text-to-speech/', 401, 'application/json', '{"detail":{"status":"invalid_api_key","message":"Invalid API key"}}');
$sound = ttsprompts_speech_sound('Prueba de respaldo.', 'announcement', ttsprompts_settings(), null, $why);
check('with the invalid key, the speech falls back to Piper', is_string($sound) && count($why) === 1 && strpos($why[0], 'elevenlabs: cloud_bad_key') === 0, json_encode($why));

// sin red
$fake->replies = array('/v2/voices' => new TtsPromptsError('cloud_connect', 'curl'));
TtsPromptsElevenLabsEngine::clearCache();
save_settings('', 'RPvozFicticia0001');
check('without network the warning says ElevenLabs could not be reached', $_SESSION['msgtype'] === 'warning' && strpos(flash(), 'Could not connect to ElevenLabs.') !== false, flash());
check('without network the failed check is remembered', ttsprompts_config_all()['elevenlabs_check'] === 'cloud_connect');

// borrar la clave
$fake->calls = array();
save_settings('', '', 'eleven_v4', true);
check('deleting the key removes its file and forgets the check without asking anything', !file_exists($keyfile) && ttsprompts_config_all()['elevenlabs_check'] === '' && !$fake->calls);
list($html) = run_page(array(), '', array('view' => 'elevenlabs'));
check('after deleting, the page says no key is saved', strpos($html, 'No key saved') !== false && strpos($html, 'Delete the saved key') === false && !$fake->calls);

// voz de Piper retirada
$piper = TtsPromptsEngines::get('piper', ttsprompts_settings());
check('es_MX-claude-high is not offered even if its files are installed', is_file("$dir/voices/es_MX-claude-high.onnx") && array_keys($piper->voices()) === array('es_MX-ald-medium'));
check('the default Piper voice is es_MX-ald-medium', ttsprompts_default_voice($piper->voices()) === 'es_MX-ald-medium');
$id = ttsprompts_save('', 'Bienvenida RP', 'piper', 'es_MX-ald-medium', 'Gracias por llamar.', $dest);
$row = ttsprompts_get($id);
$oldFile = "$custom/".ttsprompts_base_name($row['cache_key']).'.wav';
$pdo->exec("UPDATE ttsprompts SET voice = 'es_MX-claude-high' WHERE id = ".(int)$id);   // un mensaje de antes del retiro
check('a message saved with the retired voice keeps its audio and recording', is_file($oldFile) && recordings_get_file($row['recording_id']) === 'custom/'.ttsprompts_base_name($row['cache_key']));
list($html) = run_page(array(), (string)$id);
check('editing it shows es_MX-ald-medium and never the retired voice', preg_match('/<option value="es_MX-ald-medium"[^>]*selected/', $html) === 1 && strpos($html, 'claude') === false, $html);
$runs = ttsp_count($dir, 'piper');
ttsprompts_save($id, 'Bienvenida RP', 'piper', 'es_MX-claude-high', 'Gracias por llamar otra vez.', $dest);
$argv = json_decode((string)@file_get_contents("$dir/log/piper.argv.".($runs + 1)), true);
check('regenerating it uses es_MX-ald-medium', ttsprompts_get($id)['voice'] === 'es_MX-ald-medium' && is_array($argv) && $argv[1] === "$dir/voices/es_MX-ald-medium.onnx", json_encode($argv));
finish();
