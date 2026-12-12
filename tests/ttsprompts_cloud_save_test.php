<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Mensajes de voz sintetizada (ttsprompts), motor en la nube ElevenLabs en el guardado y en la página
 * (tts-piper S5, S6, S7, S8), con un transporte HTTP falso (nunca la API real):
 *  - el registro ofrece los motores «piper» y «elevenlabs» (este con el transporte curl real);
 *  - sin clave: guardar con ElevenLabs da cloud_no_key sin petición, archivo, grabación ni fila;
 *  - ajustes («Ajustes de ElevenLabs»): la clave se guarda en su archivo 0640, nunca aparece en el HTML, en los
 *    errores ni en las tablas del módulo; guardar con la clave vacía la conserva; «Eliminar la clave» la borra;
 *    no hay voz por omisión (la casilla viene en blanco) y el modelo es eleven_v4, en un desplegable; voz y modelo se
 *    guardan en ttsprompts_config y se validan; al guardar con clave se comprueba una vez con ElevenLabs;
 *    la página muestra la nota de privacidad, la ayuda de v4 y la lista de voces escapada; «Probar conexión»
 *    informa el número de voces o el motivo del proveedor;
 *  - guardar un mensaje con ElevenLabs crea los archivos, la grabación y la fila; el mismo texto no vuelve a pedir
 *    audio (caché); cambiar el modelo lo regenera;
 *  - cada clase de error del proveedor llega a la página como mensaje en español con el texto del proveedor
 *    escapado, y no deja archivo, grabación ni fila;
 *  - el formulario de mensajes ofrece ambos motores; con ElevenLabs la voz es un campo de texto con la lista de la
 *    cuenta y la voz predeterminada; con Piper (y en la tabla de estado) no se llama a la API.
 *
 * Uso: php tests/ttsprompts_cloud_save_test.php   (termina con código 1 si hay algún FAIL; necesita pdo_sqlite)
 */
require __DIR__.'/lib/ttsprompts_fixture.php';
$repo = dirname(__DIR__);
$dir = ttsp_workdir();
$amp_conf = ttsp_amp_conf($dir);
$pdo = ttsp_database();
$active_modules = array('recordings' => array('type' => 'setup'), 'ttsprompts' => array('type' => 'setup'));
require $repo.'/recordings/functions.inc.php';
require $repo.'/ttsprompts/functions.inc.php';
require __DIR__.'/lib/ttsprompts_cloud_fake.php';

$custom = "$dir/ast/sounds/custom";
$keyfile = "$dir/etc/ttsprompts_elevenlabs.key";
$secret = 'sk_'.bin2hex(random_bytes(20));
$dest = 'app-blackhole,hangup,1';

check('both engines are registered', TtsPromptsEngines::ids() === array('piper', 'elevenlabs'));
$real = TtsPromptsEngines::get('elevenlabs', ttsprompts_settings());
check('the registered cloud engine uses the curl transport', $real instanceof TtsPromptsElevenLabsEngine && $real->transport() instanceof TtsPromptsCurlTransport);
check('the key file is ASTETCDIR/ttsprompts_elevenlabs.key', $real->keyfile() === $keyfile);
check('no default voice and model eleven_v4 before any setting', $real->defaultVoice() === '' && $real->model() === 'eleven_v4');

$fake = new TtspFakeTransport();
$fake->reply('/v2/voices', 200, 'application/json', ttsp_voices_json());
$fake->reply('/v1/models', 200, 'application/json', ttsp_models_json());
TtsPromptsEngines::register('elevenlabs', function (array $s) use (&$fake) {
	return new TtsPromptsElevenLabsEngine($s + ttsprompts_config_all(), $fake);
});

function files_in($d) { $f = array_values(array_diff(scandir($d), array('.', '..'))); sort($f); return $f; }
function nrows($table) { global $pdo; return (int)$pdo->query("SELECT COUNT(*) FROM $table")->fetchColumn(); }
function dump_tables() { global $pdo; $out = ''; foreach (array('ttsprompts', 'ttsprompts_config', 'recordings') as $t) { $out .= json_encode($pdo->query("SELECT * FROM $t")->fetchAll(PDO::FETCH_ASSOC)); } return $out; }
function snapshot() { global $custom, $dir; return array(files_in($custom), array_diff(files_in("$dir/spool/tmp"), array('ttsprompts.lock')), nrows('recordings'), nrows('ttsprompts')); }
function save_cloud($id, $desc, $voice, $text)
{
	global $dest;
	try {
		return ttsprompts_save($id, $desc, 'elevenlabs', $voice, $text, $dest);
	} catch (TtsPromptsError $e) {
		return $e;
	}
}

// página (dobles del marco, como en ttsprompts_dialplan_test.php)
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

// sin clave
$before = snapshot();
$r = save_cloud('', 'Nube', 'JBFqnCBsd6RMkjVDRZzb', 'Hola desde la nube.');
check('without a key, saving with ElevenLabs fails with cloud_no_key', $r instanceof TtsPromptsError && $r->kind === 'cloud_no_key');
check('without a key: no request, file, recording or row', !$fake->calls && snapshot() === $before);
list($html) = run_page(array());
check('the main page does not call the API', !$fake->calls);
check('the engine selector offers both engines', strpos($html, '<option value="piper"') !== false && strpos($html, '<option value="elevenlabs"') !== false
	&& strpos($html, 'ElevenLabs (cloud)') !== false);
check('the status says no key is saved and links to the settings', strpos($html, 'No key saved') !== false && strpos($html, 'view=elevenlabs') !== false);
list($html) = run_page(array(), '', array('view' => 'elevenlabs'));
check('settings page without a key does not call the API', !$fake->calls);
check('settings page shows the privacy note', strpos($html, 'is sent to the ElevenLabs servers, outside this PBX, only when you save a message with this engine') !== false
	&& strpos($html, 'free plan does not allow commercial use') !== false);
check('settings page explains that v4 has no &lt;break&gt; pauses nor speed', strpos($html, 'does not support &lt;break&gt; pauses nor speed changes') !== false);
check('settings page has a password field for the key', preg_match('/<input type="password" name="el_key"[^>]*value=""/', $html) === 1);
check('settings page has a blank voice field and says ElevenLabs is not used', preg_match('/<input type="text" name="el_voice"[^>]*value=""/', $html) === 1
	&& strpos($html, 'No voice: ElevenLabs is not used') !== false);
check('settings page offers the fixed models in a dropdown with eleven_v4 selected', strpos($html, '<select name="el_model"') !== false
	&& strpos($html, '<option value="eleven_v4" selected>') !== false && strpos($html, '<option value="eleven_flash_v2_5">') !== false);
check('settings page has the «Test connection» button', strpos($html, 'Test connection') !== false);

// guardar los ajustes con la clave
list($html, $redirected) = run_page(array('action' => 'cloud_save', 'view' => 'elevenlabs', 'el_key' => $secret, 'el_voice' => 'JBFqnCBsd6RMkjVDRZzb', 'el_model' => 'eleven_v4'));
check('saving the settings redirects back to the settings', $redirected === 'view' && $_REQUEST['view'] === 'elevenlabs' && $_SESSION['msgtype'] === 'success', var_export($redirected, true).$html);
clearstatcache();
check('the key file is created 0640 with the key', is_file($keyfile) && (fileperms($keyfile) & 0777) === 0640 && file_get_contents($keyfile) === $secret);
check('voice, model and the check result are stored in ttsprompts_config', ttsprompts_config_all() === array('elevenlabs_voice' => 'JBFqnCBsd6RMkjVDRZzb', 'elevenlabs_model' => 'eleven_v4', 'elevenlabs_check' => 'ok'));
check('the key is not in any module table', strpos(dump_tables(), $secret) === false && strpos(dump_tables(), substr($secret, 3, 20)) === false);
check('saving the settings checks the key once, in the header only', count($fake->calls) === 1 && strpos($fake->calls[0]['url'], '/v2/voices?page_size=1') !== false
	&& in_array("xi-api-key: $secret", $fake->calls[0]['headers'], true), json_encode(array_column($fake->calls, 'url')));
$fake->calls = array();

list($html) = run_page(array(), '', array('view' => 'elevenlabs'));
check('settings page never shows the key', strpos($html, $secret) === false && strpos($html, substr($secret, 3, 16)) === false);
check('settings page says a key is saved and how to keep or replace it', strpos($html, 'A key is saved. Leave it empty to keep it, or type another one to replace it.') !== false);
check('settings page lists the account voices once, escaped', strpos($html, 'George &lt;b&gt;') !== false && strpos($html, 'George <b>') === false
	&& strpos($html, '<option value="RPvozFicticia0001"') !== false);
check('with the key, the model dropdown lists the account models (text to speech only)', strpos($html, '<option value="eleven_rp_model">') !== false
	&& strpos($html, 'scribe_v2') === false && strpos($html, '<option value="eleven_flash_v2_5">') === false);
check('the page asked once for voices and once for models', array_column($fake->calls, 'url') === array('https://api.elevenlabs.io/v2/voices?page_size=100', 'https://api.elevenlabs.io/v1/models'),
	json_encode(array_column($fake->calls, 'url')));

// guardar con la clave vacía la conserva; cambia la voz
run_page(array('action' => 'cloud_save', 'view' => 'elevenlabs', 'el_key' => '', 'el_voice' => 'RPvozFicticia0001', 'el_model' => 'eleven_multilingual_v2'));
check('an empty key keeps the saved one', file_get_contents($keyfile) === $secret);
check('voice and model are updated', ttsprompts_config_all() === array('elevenlabs_voice' => 'RPvozFicticia0001', 'elevenlabs_model' => 'eleven_multilingual_v2', 'elevenlabs_check' => 'ok'));
run_page(array('action' => 'cloud_save', 'view' => 'elevenlabs', 'el_key' => '', 'el_voice' => 'RPvozFicticia0001', 'el_model' => 'eleven_v4'));

// ajustes inválidos: nada cambia
$evil = 'sk_new'.bin2hex(random_bytes(10));
foreach (array(array('el_voice' => '../../etc/passwd', 'el_model' => 'eleven_v4', 'cloud_voice_invalid' => 'The voice ID is not valid'),
	array('el_voice' => 'RPvozFicticia0001', 'el_model' => 'eleven v4; rm', 'cloud_model_invalid' => 'The model ID is not valid'),
	array('el_voice' => 'RPvozFicticia0001', 'el_model' => 'eleven_v4', 'el_key' => "sk_x\r\nX-Evil: 1", 'cloud_key_invalid' => 'The API key has invalid characters')) as $case) {
	$want = array_slice($case, -1, 1, true);
	$post = array_merge(array('action' => 'cloud_save', 'view' => 'elevenlabs', 'el_key' => $evil), $case);
	list($html, $redirected) = run_page($post);
	check('invalid setting '.key($want).' is reported and changes nothing', !$redirected && strpos($html, current($want)) !== false
		&& file_get_contents($keyfile) === $secret && ttsprompts_config_all()['elevenlabs_model'] === 'eleven_v4', $html);
	check('the typed key is not echoed back ('.key($want).')', strpos($html, $evil) === false && strpos($html, 'X-Evil') === false);
}

// probar conexión
$fake->calls = array();
$fake->reply('/v2/voices', 200, 'application/json', '{"voices":[{"voice_id":"JBFqnCBsd6RMkjVDRZzb","name":"George"}],"has_more":true,"total_count":28}');
TtsPromptsElevenLabsEngine::clearCache();
list($html, $redirected) = run_page(array('action' => 'cloud_test', 'view' => 'elevenlabs', 'el_key' => '', 'el_voice' => 'RPvozFicticia0001', 'el_model' => 'eleven_v4'));
check('test connection reports the number of voices', !$redirected && strpos($html, 'Connection to ElevenLabs works: the account has 28 voices.') !== false);
check('test connection uses the saved key in the header only', strpos($fake->calls[0]['url'], 'page_size=1') !== false && in_array("xi-api-key: $secret", $fake->calls[0]['headers'], true), json_encode($fake->calls));
$fake->reply('/v2/voices', 401, 'application/json', '{"detail":{"status":"missing_permissions","message":"The API key you used is missing the permission voices_read to execute this operation."}}');
TtsPromptsElevenLabsEngine::clearCache();
list($html) = run_page(array('action' => 'cloud_test', 'view' => 'elevenlabs', 'el_key' => ''));
check('test connection shows the missing permission', strpos($html, 'The ElevenLabs API key lacks a permission: voices_read.') !== false);
check('the voice list error is shown on the settings page', strpos($html, 'The voice list could not be read') !== false);
check('the key never reaches the page on errors', strpos($html, $secret) === false);
$fake->reply('/v2/voices', 200, 'application/json', ttsp_voices_json());
TtsPromptsElevenLabsEngine::clearCache();

// guardar un mensaje con ElevenLabs
$fake->calls = array();
$fake->reply('/v1/text-to-speech/', 200, 'audio/pcm', ttsp_fake_pcm());
$id1 = save_cloud('', 'Nube', 'JBFqnCBsd6RMkjVDRZzb', "Hola desde la nube; \$(id)\n\"ok\"");
check('a message is saved with ElevenLabs', is_int($id1), is_object($id1) ? $id1->getMessage() : '');
$m1 = ttsprompts_get($id1);
$base1 = ttsprompts_base_name($m1['cache_key']);
check('one synthesis request was made', count($fake->calls) === 1 && strpos($fake->calls[0]['url'], '/v1/text-to-speech/JBFqnCBsd6RMkjVDRZzb?output_format=pcm_16000') !== false);
check('the row stores engine elevenlabs and the voice', $m1['engine'] === 'elevenlabs' && $m1['voice'] === 'JBFqnCBsd6RMkjVDRZzb');
check('both audio files are in sounds/custom', is_file("$custom/$base1.wav") && is_file("$custom/$base1.sln16"));
check('sox converted the WAV made from the PCM', substr(json_decode(file_get_contents("$dir/log/sox.argv.1"), true)[0], -11) === '/engine.wav');
$rec = recordings_get($m1['recording_id']);
check('a system recording was registered', $rec && $rec['filename'] === "custom/$base1" && strpos($rec['description'], 'ElevenLabs (cloud)') !== false);
$id1b = save_cloud($id1, 'Nube', 'JBFqnCBsd6RMkjVDRZzb', "Hola desde la nube;   \$(id) \"ok\"");
check('saving the same text again makes no request (cache)', $id1b === $id1 && count($fake->calls) === 1);
ttsprompts_config_set('elevenlabs_model', 'eleven_v4_turbo');
save_cloud($id1, 'Nube', 'JBFqnCBsd6RMkjVDRZzb', "Hola desde la nube; \$(id) \"ok\"");
check('changing the model regenerates the audio', count($fake->calls) === 2 && json_decode($fake->calls[1]['body'], true)['model_id'] === 'eleven_v4_turbo'
	&& ttsprompts_get($id1)['cache_key'] !== $m1['cache_key']);
ttsprompts_config_set('elevenlabs_model', 'eleven_v4');
check('the key is not in any module table after saving messages', strpos(dump_tables(), $secret) === false);

// errores del proveedor a través de la página: nada a medias
$errors = array(
	array(401, '{"detail":{"status":"invalid_api_key","message":"Invalid API key"}}', 'ElevenLabs rejected the API key.'),
	array(401, '{"detail":{"message":"Instantly cloned voices are not available on your current plan. Please upgrade your subscription. <script>x</script>"}}',
		'ElevenLabs does not allow this request with the current plan or voice: Instantly cloned voices are not available on your current plan. Please upgrade your subscription. &lt;script&gt;x&lt;/script&gt;'),
	array(401, '{"detail":{"status":"missing_permissions","message":"The API key you used is missing the permission text_to_speech to execute this operation."}}', 'The ElevenLabs API key lacks a permission: text_to_speech.'),
	array(402, '{"detail":{"code":"insufficient_credits"}}', 'The ElevenLabs account has no characters or credits left.'),
	array(404, '{"detail":{"code":"voice_not_found","message":"x"}}', 'ElevenLabs could not find that voice.'),
	array(422, '{"detail":[{"loc":["body","text"],"msg":"field <required>"}]}', 'ElevenLabs rejected the request data: field &lt;required&gt;'),
	array(429, '{"detail":{"code":"rate_limit_exceeded"}}', 'Too many requests to ElevenLabs right now.'),
	array(503, 'down', 'ElevenLabs had an internal error (HTTP 503).'),
	array(200, '', 'The answer from ElevenLabs is not valid audio.'),
	array(200, '{"detail":"json with 200"}', 'The answer from ElevenLabs is not valid audio.'),
);
foreach ($errors as $i => $err) {
	$fake->reply('/v1/text-to-speech/', $err[0], $err[0] === 200 ? 'audio/pcm' : 'application/json', $err[1]);
	$before = snapshot();
	list($html, $redirected) = run_page(array('action' => 'add', 'description' => "Error $i", 'engine' => 'elevenlabs', 'voice' => 'RPvozFicticia0001',
		'prompt_text' => "Texto de error $i.", 'goto0' => 'x', 'x' => $dest));
	check("HTTP {$err[0]} #$i: the message is shown", !$redirected && strpos($html, $err[2]) !== false, (preg_match("/id='ttsprompts-error'>(.*?)<\/div>/s", $html, $m) ? $m[1] : 'no error box'));
	check("HTTP {$err[0]} #$i: no file, recording or row", snapshot() === $before);
	check("HTTP {$err[0]} #$i: no raw markup or key", strpos($html, '<script>x') === false && strpos($html, $secret) === false);
}
foreach (array('cloud_connect' => 'Could not connect to ElevenLabs.', 'cloud_tls' => 'The secure connection to ElevenLabs failed', 'cloud_timeout' => 'ElevenLabs took too long to answer') as $kind => $text) {
	$fake->replies = array('/v2/voices' => array(200, 'application/json', ttsp_voices_json()), '/v1/' => new TtsPromptsError($kind, 'curl'));
	$before = snapshot();
	list($html) = run_page(array('action' => 'add', 'description' => "Red $kind", 'engine' => 'elevenlabs', 'voice' => 'RPvozFicticia0001',
		'prompt_text' => "Texto $kind.", 'goto0' => 'x', 'x' => $dest));
	check("$kind: the message is shown and nothing is left", strpos($html, $text) !== false && snapshot() === $before);
}
$fake->reply('/v1/text-to-speech/', 200, 'audio/pcm', ttsp_fake_pcm());
$r = save_cloud('', 'Voz rara', '../../x', 'Hola.');
check('a hostile voice id is refused before any request', $r instanceof TtsPromptsError && $r->kind === 'cloud_voice_invalid');

// formulario de mensajes
$fake->calls = array();
TtsPromptsElevenLabsEngine::clearCache();
$before = snapshot();
list($html) = run_page(array('action' => 'switch', 'description' => 'Cambio', 'engine' => 'elevenlabs', 'voice' => 'es_MX-claude-high', 'prompt_text' => 'Lo escrito <i>', 'goto0' => 'x', 'x' => $dest));
check('switching the engine does not save', snapshot() === $before);
check('switching the engine keeps what was typed', strpos($html, 'Lo escrito &lt;i&gt;</textarea>') !== false && strpos($html, 'value="Cambio"') !== false);
check('with ElevenLabs the voice is a text field with the default voice', preg_match('/<input type="text"[^>]*name="voice"[^>]*value="RPvozFicticia0001"/', $html) === 1, $html);
check('with ElevenLabs the voice field lists the account voices', strpos($html, '<datalist id="ttsprompts-cloud-voices">') !== false && strpos($html, 'George &lt;b&gt;') !== false && count($fake->calls) === 1);
check('the engine selector reloads the form on change', strpos($html, "elements['action'].value = 'switch'") !== false);
$fake->calls = array();
list($html) = run_page(array(), (string)$id1);
check('editing a cloud message shows its voice', preg_match('/name="voice"[^>]*value="JBFqnCBsd6RMkjVDRZzb"/', $html) === 1);
$fake->calls = array();
list($html) = run_page(array('action' => 'switch', 'engine' => 'piper', 'description' => 'x', 'prompt_text' => 'y'));
check('with Piper the voice is the list of installed voices and the API is not called', strpos($html, '<select name="voice"') !== false && strpos($html, 'es_MX-ald-medium') !== false && !$fake->calls);

// borrar la clave
run_page(array('action' => 'cloud_save', 'view' => 'elevenlabs', 'el_key' => '', 'el_key_delete' => '1', 'el_voice' => 'RPvozFicticia0001', 'el_model' => 'eleven_v4'));
check('«Delete the saved key» removes the key file', !file_exists($keyfile));
$fake->calls = array();
list($html) = run_page(array(), '', array('view' => 'elevenlabs'));
check('after deleting, the settings page says no key is saved and calls nothing', strpos($html, 'No key saved') !== false && !$fake->calls);
$r = save_cloud('', 'Sin clave', 'RPvozFicticia0001', 'Otra vez sin clave.');
check('after deleting, saving with ElevenLabs fails with cloud_no_key', $r instanceof TtsPromptsError && $r->kind === 'cloud_no_key' && !$fake->calls);
check('the cloud message saved before still plays (its recording is kept)', recordings_get_file(ttsprompts_get($id1)['recording_id']) === 'custom/'.ttsprompts_base_name(ttsprompts_get($id1)['cache_key']));
finish();
