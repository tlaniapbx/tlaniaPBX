<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Mensajes de voz sintetizada (ttsprompts), motor en la nube ElevenLabs (tts-piper S5, S6, S7, S8), con un
 * transporte HTTP falso (nunca la API real):
 *  - petición de síntesis: POST <base>/v1/text-to-speech/<voz>?output_format=pcm_16000, cabecera xi-api-key, JSON
 *    exactamente {"text", "model_id"}; la clave nunca va en la URL;
 *  - texto hostil (comillas, $(), saltos de línea, </script>, muy largo) solo viaja dentro de la cadena JSON;
 *  - identificador de voz ^[A-Za-z0-9]{10,40}$ y de modelo ^[a-z0-9_.]{3,40}$: «../», «?», «/», espacios se rechazan
 *    sin petición;
 *  - el PCM recibido se envuelve en un WAV (RIFF, 16000 Hz, mono, 16 bits) que el sox real convierte; un cuerpo
 *    vacío, de longitud impar o JSON con estado 200 se rechaza;
 *  - cada clase de error (401 clave, 401 missing_permissions, plan o voz no permitida, 402, 404, 422 con detail
 *    objeto o lista, 429, 5xx, cuerpo mal formado, conexión, TLS, tiempo agotado) tiene su clave y su mensaje; el
 *    texto del proveedor se recorta y nunca contiene la clave;
 *  - sin clave guardada el motor no está disponible y no hace ninguna petición;
 *  - la dirección base debe ser https://;
 *  - la clave: archivo 0640 escrito de forma atómica, conservada al guardar vacío, eliminable, rechazada si trae
 *    espacios o saltos de línea; las voces de la cuenta (id, nombre, categoría, acento) se piden una vez por
 *    petición; «Probar conexión» usa GET /v2/voices?page_size=1.
 *
 * Uso: php tests/ttsprompts_cloud_engine_test.php   (termina con código 1 si hay algún FAIL)
 */
require __DIR__.'/lib/ttsprompts_fixture.php';
$repo = dirname(__DIR__);
require $repo.'/ttsprompts/lib/engine.php';
require $repo.'/ttsprompts/lib/audio.php';
require $repo.'/ttsprompts/lib/http.php';
require $repo.'/ttsprompts/lib/ElevenLabsEngine.php';
require __DIR__.'/lib/ttsprompts_cloud_fake.php';

$dir = ttsp_workdir();
$keyfile = "$dir/etc/ttsprompts_elevenlabs.key";
mkdir("$dir/etc", 0750);
$amp_conf = ttsp_amp_conf($dir, array('TTSPROMPTS_ELEVENLABS_KEYFILE' => $keyfile));
$secret = 'sk_'.bin2hex(random_bytes(20));

// ajustes y valores predeterminados
$defaults = (function () { global $amp_conf; $save = $amp_conf; $amp_conf = array(); $s = ttsprompts_settings(); $amp_conf = $save; return $s; })();
check('default base URL is https://api.elevenlabs.io', $defaults['elevenlabs_url'] === 'https://api.elevenlabs.io');
check('default key file is ASTETCDIR/ttsprompts_elevenlabs.key', $defaults['elevenlabs_keyfile'] === '/etc/asterisk/ttsprompts_elevenlabs.key');
check('default voice and model', TTSPROMPTS_ELEVENLABS_VOICE === 'BY6Xf5zPJTwmBvyuuyXr' && TTSPROMPTS_ELEVENLABS_MODEL === 'eleven_v4');
check('known models are offered', ttsprompts_cloud_known_models() === array('eleven_v4', 'eleven_v4_turbo', 'eleven_multilingual_v2', 'eleven_flash_v2_5', 'eleven_v3'));
$settings = ttsprompts_settings() + array('elevenlabs_voice' => TTSPROMPTS_ELEVENLABS_VOICE, 'elevenlabs_model' => TTSPROMPTS_ELEVENLABS_MODEL);
check('key file path comes from the setting', $settings['elevenlabs_keyfile'] === $keyfile);

function engine_with($fake, $extra = array())
{
	global $settings;
	return new TtsPromptsElevenLabsEngine(array_merge($settings, $extra), $fake);
}
function attempt($fn)
{
	try {
		return $fn();
	} catch (TtsPromptsError $e) {
		return $e;
	}
}

// sin clave: no disponible y sin peticiones
$fake = new TtspFakeTransport();
$e = engine_with($fake);
check('engine id and label', $e->id() === 'elevenlabs' && $e->label() === 'ElevenLabs (cloud)' && $e instanceof TtsPromptsEngine);
check('without a key the engine is unavailable (cloud_no_key)', $e->available() === 'cloud_no_key' && !$e->hasKey());
check('without a key voices() is empty', $e->voices() === array());
$r = attempt(function () use ($e, $dir) { $e->synthesize('Hola.', 'JBFqnCBsd6RMkjVDRZzb', "$dir/out.wav"); });
check('without a key synthesize() fails with cloud_no_key', $r instanceof TtsPromptsError && $r->kind === 'cloud_no_key');
$r = attempt(function () use ($e) { return $e->testConnection(); });
check('without a key the connection test fails with cloud_no_key', $r instanceof TtsPromptsError && $r->kind === 'cloud_no_key');
check('without a key no HTTP request is made', count($fake->calls) === 0);

// la clave en su archivo
$r = attempt(function () use ($keyfile) { ttsprompts_cloud_key_write($keyfile, "sk_abc\nX-Evil: 1"); });
check('a key with a line break is refused', $r instanceof TtsPromptsError && $r->kind === 'cloud_key_invalid' && !file_exists($keyfile));
$r = attempt(function () use ($keyfile) { ttsprompts_cloud_key_write($keyfile, 'sk abc def ghi'); });
check('a key with spaces is refused', $r instanceof TtsPromptsError && $r->kind === 'cloud_key_invalid' && !file_exists($keyfile));
check('key errors never carry the key', strpos(print_r($r, true), 'sk abc') === false);
$old = umask(0);
ttsprompts_cloud_key_write($keyfile, "  $secret \n");
umask($old);
clearstatcache();
check('the key file is created with mode 0640 even with umask 0', (fileperms($keyfile) & 0777) === 0640, decoct(fileperms($keyfile) & 0777));
check('the key file holds only the trimmed key', file_get_contents($keyfile) === $secret);
check('no temporary file is left next to the key', array_values(array_diff(scandir("$dir/etc"), array('.', '..'))) === array('ttsprompts_elevenlabs.key'));
check('the key is read back', ttsprompts_cloud_key_read($keyfile) === $secret);
chmod($keyfile, 0644);
ttsprompts_cloud_key_write($keyfile, $secret);
clearstatcache();
check('rewriting the key restores 0640', (fileperms($keyfile) & 0777) === 0640);
symlink($keyfile, "$dir/etc/link.key");
check('a symbolic link is not read as a key', ttsprompts_cloud_key_read("$dir/etc/link.key") === '');
unlink("$dir/etc/link.key");
check('a missing key file reads as no key', ttsprompts_cloud_key_read("$dir/etc/none.key") === '');

// dirección base
$r = attempt(function () { return ttsprompts_cloud_base_url('http://api.elevenlabs.io'); });
check('an http:// base URL is refused', $r instanceof TtsPromptsError && $r->kind === 'cloud_bad_url');
foreach (array('ftp://x', 'https://', 'https://user:pass@api.elevenlabs.io', 'https://api.elevenlabs.io/v1?x=1', 'api.elevenlabs.io') as $bad) {
	$r = attempt(function () use ($bad) { return ttsprompts_cloud_base_url($bad); });
	check("base URL refused: $bad", $r instanceof TtsPromptsError && $r->kind === 'cloud_bad_url');
}
check('https base URL is accepted without the trailing slash', ttsprompts_cloud_base_url('https://api.eu.residency.elevenlabs.io/') === 'https://api.eu.residency.elevenlabs.io');
$fake = new TtspFakeTransport();
$e = engine_with($fake, array('elevenlabs_url' => 'http://127.0.0.1:8080'));
check('engine with an http:// base URL is unavailable (cloud_bad_url)', $e->available() === 'cloud_bad_url');
$r = attempt(function () use ($e, $dir) { $e->synthesize('Hola.', 'JBFqnCBsd6RMkjVDRZzb', "$dir/out.wav"); });
check('engine with an http:// base URL makes no request', $r instanceof TtsPromptsError && $r->kind === 'cloud_bad_url' && count($fake->calls) === 0);

// petición de síntesis
$fake = new TtspFakeTransport();
$pcm = ttsp_fake_pcm();
$fake->reply('/v1/text-to-speech/', 200, 'audio/pcm', $pcm);
$e = engine_with($fake);
check('with a key the engine is available', $e->available() === null && $e->hasKey());
check('modelVersion() is the model id', $e->modelVersion('JBFqnCBsd6RMkjVDRZzb') === 'eleven_v4');
check('version() is constant', $e->version() === engine_with($fake)->version() && $e->version() !== '');
$hostile = "Diga \"hola\"; \$(touch /tmp/x) `id` 'x'\n</script><script>alert(1)</script> \\ ñandú ".str_repeat('largo ', 300);
$e->synthesize($hostile, 'JBFqnCBsd6RMkjVDRZzb', "$dir/out.wav");
$c = $fake->calls[0];
check('one request', count($fake->calls) === 1);
check('method POST', $c['method'] === 'POST');
check('path and query', $c['url'] === 'https://api.elevenlabs.io/v1/text-to-speech/JBFqnCBsd6RMkjVDRZzb?output_format=pcm_16000', $c['url']);
check('xi-api-key header carries the key', in_array("xi-api-key: $secret", $c['headers'], true));
check('JSON content type', in_array('Content-Type: application/json', $c['headers'], true));
check('the key is not in the URL', strpos($c['url'], $secret) === false);
check('JSON body is exactly {"text", "model_id"}', json_decode($c['body'], true) === array('text' => $hostile, 'model_id' => 'eleven_v4'), (string)$c['body']);
check('the hostile text only appears inside the JSON string', strpos($c['body'], "\n") === false && strpos($c['body'], '"hola"') === false
	&& strpos($c['url'], 'touch') === false && !array_filter($c['headers'], function ($h) { return strpos($h, 'touch') !== false || strpos($h, 'script') !== false; }));
$e2 = engine_with($fake, array('elevenlabs_model' => 'eleven_multilingual_v2'));
check('the configured model is sent', $e2->modelVersion('JBFqnCBsd6RMkjVDRZzb') === 'eleven_multilingual_v2');

// WAV con cabecera
$wav = file_get_contents("$dir/out.wav");
$h = unpack('a4riff/Vsize/a4wave/a4fmt/Vfmtlen/vformat/vch/Vrate/Vbyterate/valign/vbits/a4data/Vdatalen', substr($wav, 0, 44));
check('WAV header: RIFF/WAVE, sizes', $h['riff'] === 'RIFF' && $h['wave'] === 'WAVE' && $h['fmt'] === 'fmt ' && $h['data'] === 'data'
	&& $h['size'] === 36 + strlen($pcm) && $h['datalen'] === strlen($pcm) && strlen($wav) === 44 + strlen($pcm), json_encode($h));
check('WAV header: PCM 16000 Hz mono 16-bit', $h['fmtlen'] === 16 && $h['format'] === 1 && $h['ch'] === 1 && $h['rate'] === 16000
	&& $h['byterate'] === 32000 && $h['align'] === 2 && $h['bits'] === 16, json_encode($h));
check('WAV data is the PCM unchanged', substr($wav, 44) === $pcm);
if (is_executable('/usr/bin/sox')) {
	$res = ttsprompts_run(ttsprompts_sox_argv('/usr/bin/sox', "$dir/out.wav", "$dir/conv.wav", 'wav'), '', 20);
	$conv = (string)@file_get_contents("$dir/conv.wav");
	$f = unpack('vfmt/vch/Vrate', substr($conv, 20, 8));
	check('real sox converts the WAV to 8 kHz', $res['exit'] === 0 && $f['rate'] === 8000 && $f['ch'] === 1, $res['stderr']);
	$res = ttsprompts_run(ttsprompts_sox_argv('/usr/bin/sox', "$dir/out.wav", "$dir/conv.sln16", 'sln16'), '', 20);
	check('real sox converts the WAV to .sln16 of the same length', $res['exit'] === 0 && abs(filesize("$dir/conv.sln16") - strlen($pcm)) <= 4, $res['stderr']);
} else {
	echo "SKIP: sox not installed (real conversion)\n";
}

// cuerpos inválidos
foreach (array('empty body' => array('audio/pcm', ''), 'odd-length body' => array('audio/pcm', "\x01\x00\x02"),
	'JSON body with 200' => array('application/json', '{"detail":{"message":"x"}}'),
	'JSON body with an audio type' => array('audio/pcm', '{"detail":{"message":"xx"}}')) as $label => $r) {
	$fake = new TtspFakeTransport();
	$fake->reply('/v1/text-to-speech/', 200, $r[0], $r[1]);
	@unlink("$dir/bad.wav");
	$x = attempt(function () use ($fake, $dir) { engine_with($fake)->synthesize('Hola.', 'JBFqnCBsd6RMkjVDRZzb', "$dir/bad.wav"); });
	check("$label is refused (cloud_bad_response) and writes nothing", $x instanceof TtsPromptsError && $x->kind === 'cloud_bad_response' && !file_exists("$dir/bad.wav"), $x instanceof TtsPromptsError ? $x->kind : 'no error');
}

// validación de voz y modelo
foreach (array('../../../etc', 'JBFqnCBsd6?x=1', 'JBFqnCBs/d6RMk', 'JBFqn CBsd6RMk', 'short', str_repeat('a', 41), '') as $bad) {
	$fake = new TtspFakeTransport();
	$x = attempt(function () use ($fake, $bad, $dir) { engine_with($fake)->synthesize('Hola.', $bad, "$dir/v.wav"); });
	check('voice id refused without a request: '.json_encode($bad), $x instanceof TtsPromptsError && $x->kind === 'cloud_voice_invalid' && !$fake->calls);
	$x = attempt(function () use ($fake, $bad) { engine_with($fake)->checkVoice($bad); });
	check('checkVoice() refuses '.json_encode($bad), $x instanceof TtsPromptsError && $x->kind === 'cloud_voice_invalid');
}
foreach (array('../x', 'eleven v4', 'eleven/v4', 'ELEVEN_V4', 'v4?', 'ab') as $bad) {
	$fake = new TtspFakeTransport();
	$x = attempt(function () use ($fake, $bad, $dir) { engine_with($fake, array('elevenlabs_model' => $bad))->synthesize('Hola.', 'JBFqnCBsd6RMkjVDRZzb', "$dir/v.wav"); });
	check('model id refused without a request: '.json_encode($bad), $x instanceof TtsPromptsError && $x->kind === 'cloud_model_invalid' && !$fake->calls);
}
check('valid ids are accepted', ttsprompts_cloud_valid_voice('BY6Xf5zPJTwmBvyuuyXr') && ttsprompts_cloud_valid_model('eleven_flash_v2_5') && ttsprompts_cloud_valid_model('eleven_v4.1'));

// errores del proveedor
$cases = array(
	array('401 invalid key', 401, '{"detail":{"type":"authentication_error","code":"invalid_api_key","message":"Invalid API key","status":"invalid_api_key"}}', 'cloud_bad_key', ''),
	array('401 without detail', 401, '', 'cloud_bad_key', ''),
	array('401 missing permission', 401, '{"detail":{"status":"missing_permissions","message":"The API key you used is missing the permission user_read to execute this operation."}}', 'cloud_permission', 'user_read'),
	array('401 cloned voice not allowed by the plan', 401, '{"detail":{"type":"","code":"","status":"","message":"Instantly cloned voices are not available on your current plan. Please upgrade your subscription."}}', 'cloud_plan', 'Instantly cloned voices are not available on your current plan. Please upgrade your subscription.'),
	array('402 insufficient credits', 402, '{"detail":{"code":"insufficient_credits","message":"x"}}', 'cloud_quota', ''),
	array('401 quota exceeded (old form)', 401, '{"detail":{"status":"quota_exceeded","message":"This request exceeds your quota."}}', 'cloud_quota', ''),
	array('404 voice not found', 404, '{"detail":{"code":"voice_not_found","message":"A voice with the voice_id x was not found."}}', 'cloud_voice_not_found', ''),
	array('422 detail as a list', 422, '{"detail":[{"loc":["body","text"],"msg":"field required","type":"value_error.missing"},{"loc":["body"],"msg":"bad <b>","type":"x"}]}', 'cloud_invalid', 'field required; bad <b>'),
	array('422 detail as an object', 422, '{"detail":{"code":"invalid_parameters","message":"Model eleven_x does not exist"}}', 'cloud_invalid', 'Model eleven_x does not exist'),
	array('400 invalid parameters', 400, '{"detail":{"code":"invalid_parameters","message":"text too long"}}', 'cloud_invalid', 'text too long'),
	array('429 rate limit', 429, '{"detail":{"code":"rate_limit_exceeded","message":"x"}}', 'cloud_rate_limit', ''),
	array('500 internal error', 500, '{"detail":{"code":"internal_error"}}', 'cloud_server', '500'),
	array('503 maintenance', 503, 'Service Unavailable', 'cloud_server', '503'),
	array('302 redirect', 302, '', 'cloud_rejected', '302'),
	array('malformed 401 body', 401, '{not json', 'cloud_bad_key', ''),
);
foreach ($cases as $case) {
	list($label, $status, $body, $kind, $detail) = $case;
	$fake = new TtspFakeTransport();
	$fake->reply('/v1/text-to-speech/', $status, 'application/json', $body);
	@unlink("$dir/err.wav");
	$x = attempt(function () use ($fake, $dir) { engine_with($fake)->synthesize('Hola.', 'BY6Xf5zPJTwmBvyuuyXr', "$dir/err.wav"); });
	check("$label: $kind", $x instanceof TtsPromptsError && $x->kind === $kind && $x->detail === $detail, $x instanceof TtsPromptsError ? $x->kind.' / '.$x->detail : 'no error');
	check("$label: no audio written", !file_exists("$dir/err.wav"));
}
// el proveedor repite la clave en su mensaje: se tacha
$fake = new TtspFakeTransport();
$fake->reply('/v1/text-to-speech/', 400, 'application/json', json_encode(array('detail' => array('message' => "bad key $secret here"))));
$x = attempt(function () use ($fake, $dir) { engine_with($fake)->synthesize('Hola.', 'BY6Xf5zPJTwmBvyuuyXr', "$dir/err.wav"); });
check('a provider message never carries the key', $x instanceof TtsPromptsError && strpos($x->detail, $secret) === false && strpos($x->getMessage(), $secret) === false && strpos($x->detail, 'bad key') === 0);
$fake = new TtspFakeTransport();
$fake->reply('/v1/text-to-speech/', 422, 'application/json', json_encode(array('detail' => array('message' => str_repeat('m', 2000)))));
$x = attempt(function () use ($fake, $dir) { engine_with($fake)->synthesize('Hola.', 'BY6Xf5zPJTwmBvyuuyXr', "$dir/err.wav"); });
check('a long provider message is truncated', $x instanceof TtsPromptsError && strlen($x->detail) <= 304);
foreach (array('cloud_connect', 'cloud_tls', 'cloud_timeout', 'cloud_too_large') as $kind) {
	$fake = new TtspFakeTransport();
	$fake->default = new TtsPromptsError($kind, 'curl 7');
	$x = attempt(function () use ($fake, $dir) { engine_with($fake)->synthesize('Hola.', 'BY6Xf5zPJTwmBvyuuyXr', "$dir/err.wav"); });
	check("transport error $kind is passed through", $x instanceof TtsPromptsError && $x->kind === $kind && !file_exists("$dir/err.wav"));
}

// voces y prueba de conexión
$fake = new TtspFakeTransport();
$fake->reply('/v2/voices', 200, 'application/json', ttsp_voices_json());
$e = engine_with($fake);
$v = $e->voices();
check('voices() asks GET /v2/voices?page_size=100 with the key header', count($fake->calls) === 1 && $fake->calls[0]['method'] === 'GET'
	&& $fake->calls[0]['url'] === 'https://api.elevenlabs.io/v2/voices?page_size=100' && in_array("xi-api-key: $secret", $fake->calls[0]['headers'], true), json_encode($fake->calls));
check('voices() lists id, name, category and accent', array_keys($v) === array('BY6Xf5zPJTwmBvyuuyXr', 'JBFqnCBsd6RMkjVDRZzb')
	&& $v['BY6Xf5zPJTwmBvyuuyXr']['name'] === 'Kelin' && $v['BY6Xf5zPJTwmBvyuuyXr']['category'] === 'cloned' && $v['BY6Xf5zPJTwmBvyuuyXr']['accent'] === 'mexican'
	&& $v['BY6Xf5zPJTwmBvyuuyXr']['language'] === 'es', json_encode($v));
check('a voice with an invalid id is skipped', !isset($v['../../etc/passwd']));
$e->voices();
engine_with($fake)->voices();
check('the voice list is fetched once per request', count($fake->calls) === 1);
$fake = new TtspFakeTransport();
$fake->reply('/v2/voices', 401, 'application/json', '{"detail":{"status":"invalid_api_key","message":"Invalid API key"}}');
TtsPromptsElevenLabsEngine::clearCache();
$e = engine_with($fake);
check('a failed voice list is empty and keeps the reason', $e->voices() === array() && $e->voicesError() instanceof TtsPromptsError && $e->voicesError()->kind === 'cloud_bad_key');
check('the configured voice is still accepted by hand', attempt(function () use ($e) { $e->checkVoice('BY6Xf5zPJTwmBvyuuyXr'); return true; }) === true);
$fake = new TtspFakeTransport();
$fake->reply('/v2/voices', 200, 'application/json', '{"voices":[{"voice_id":"JBFqnCBsd6RMkjVDRZzb","name":"George"}],"has_more":true,"total_count":28}');
$n = engine_with($fake)->testConnection();
check('connection test uses GET /v2/voices?page_size=1', count($fake->calls) === 1 && $fake->calls[0]['method'] === 'GET'
	&& strpos($fake->calls[0]['url'], 'https://api.elevenlabs.io/v2/voices?page_size=1') === 0, json_encode($fake->calls));
check('connection test reports the number of voices', $n === 28);
$fake->reply('/v2/voices', 200, 'application/json', '{"voices":[{"voice_id":"JBFqnCBsd6RMkjVDRZzb"}],"has_more":false}');
check('connection test without total_count counts the list', engine_with($fake)->testConnection() === 1);
$fake->reply('/v2/voices', 401, 'application/json', '{"detail":{"status":"missing_permissions","message":"The API key you used is missing the permission voices_read to execute this operation."}}');
$x = attempt(function () use ($fake) { return engine_with($fake)->testConnection(); });
check('connection test reports the provider reason', $x instanceof TtsPromptsError && $x->kind === 'cloud_permission' && $x->detail === 'voices_read');
$fake->reply('/v2/voices', 200, 'application/json', 'not json');
$x = attempt(function () use ($fake) { return engine_with($fake)->testConnection(); });
check('connection test with a malformed body fails (cloud_bad_response)', $x instanceof TtsPromptsError && $x->kind === 'cloud_bad_response');
$other = 'sk_'.bin2hex(random_bytes(8));
$fake = new TtspFakeTransport();
$fake->reply('/v2/voices', 200, 'application/json', '{"voices":[],"total_count":0}');
engine_with($fake)->testConnection($other);
check('connection test can try a key that is not saved yet', in_array("xi-api-key: $other", $fake->calls[0]['headers'], true));

// borrar la clave
ttsprompts_cloud_key_delete($keyfile);
$fake = new TtspFakeTransport();
check('after deleting the key the engine is unavailable', !file_exists($keyfile) && engine_with($fake)->available() === 'cloud_no_key' && !$fake->calls);
check('deleting a missing key is harmless', attempt(function () use ($keyfile) { ttsprompts_cloud_key_delete($keyfile); return true; }) === true);
finish();
