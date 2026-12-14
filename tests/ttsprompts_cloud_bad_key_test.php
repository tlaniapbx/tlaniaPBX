<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Mensajes de voz sintetizada (ttsprompts): una clave de ElevenLabs inválida debe
 * mostrarse como «clave no válida» aunque el proveedor la rechace con 400 o 422 (como pasó en un servidor de prueba con
 * «sk_» + 48 ceros: «API key is invalid.»), y no como «rechazó los datos de la solicitud». Se conservan aparte
 * los permisos faltantes (missing_permissions), el rechazo por plan o voz y los demás datos inválidos.
 * Con un transporte HTTP falso (nunca la API real).
 *
 * Uso: php tests/ttsprompts_cloud_bad_key_test.php   (termina con código 1 si hay algún FAIL)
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

$badKey = 'sk_'.str_repeat('0', 48);
$badKeyText = 'ElevenLabs rejected the API key. Check that it is correct and active.';

function kind_of($status, $body)
{
	$e = ttsprompts_cloud_error($status, $body, 'sk_secret');
	return $e->kind;
}

// la clave inválida, en las formas en que el proveedor puede contestarla
foreach (array(
	array(400, '{"detail":{"status":"invalid_api_key","message":"API key is invalid."}}'),
	array(422, '{"detail":{"status":"invalid_api_key","message":"API key is invalid."}}'),
	array(400, '{"detail":{"code":"invalid_api_key","message":"API key is invalid."}}'),
	array(400, '{"detail":"API key is invalid."}'),
	array(422, '{"detail":[{"loc":["header","xi-api-key"],"msg":"API key is invalid.","type":"value_error"}]}'),
	array(401, '{"detail":{"status":"invalid_api_key","message":"Invalid API key"}}'),
	array(401, '{"detail":"Invalid API key"}'),
) as $case) {
	check("HTTP {$case[0]} ".$case[1].' is a bad key', kind_of($case[0], $case[1]) === 'cloud_bad_key', kind_of($case[0], $case[1]));
}

// lo que ya funcionaba sigue igual
check('401 missing_permissions stays a missing permission', kind_of(401, '{"detail":{"status":"missing_permissions","message":"The API key you used is missing the permission voices_read to execute this operation."}}') === 'cloud_permission');
$e = ttsprompts_cloud_error(401, '{"detail":{"status":"missing_permissions","message":"The API key you used is missing the permission voices_read to execute this operation."}}');
check('the missing permission name is kept', $e->detail === 'voices_read', (string)$e->detail);
$e = ttsprompts_cloud_error(401, '{"detail":{"type":"authorization_error","code":"payment_required","status":"detected_unusual_activity","message":"Instantly cloned voices are not available on your current plan. Please upgrade your subscription."}}');
check('a plan restriction is not a bad key', $e->kind === 'cloud_quota' || $e->kind === 'cloud_plan', $e->kind);
$e = ttsprompts_cloud_error(401, '{"detail":{"status":"voice_not_fine_tuned","message":"Instantly cloned voices are not available on your current plan. Please upgrade your subscription."}}');
check('a cloned voice refused by plan stays cloud_plan with the provider reason', $e->kind === 'cloud_plan' && strpos($e->detail, 'Instantly cloned voices') === 0, $e->kind);
$e = ttsprompts_cloud_error(400, '{"detail":{"status":"invalid_model","message":"Model eleven_x does not exist."}}');
check('other 400 data errors stay cloud_invalid', $e->kind === 'cloud_invalid' && $e->detail === 'Model eleven_x does not exist.', $e->kind);
$e = ttsprompts_cloud_error(422, '{"detail":[{"loc":["body","text"],"msg":"field required","type":"value_error.missing"}]}');
check('a 422 validation list stays cloud_invalid', $e->kind === 'cloud_invalid' && $e->detail === 'field required', $e->kind);
check('an empty 401 is a bad key', kind_of(401, '') === 'cloud_bad_key');

// «Probar conexión» con la clave tecleada, como en un servidor de prueba
$fake = new TtspFakeTransport();
$fake->reply('/v2/voices', 400, 'application/json', '{"detail":{"status":"invalid_api_key","message":"API key is invalid."}}');
$engine = new TtsPromptsElevenLabsEngine(ttsprompts_settings(), $fake);
try {
	$engine->testConnection($badKey);
	$r = null;
} catch (TtsPromptsError $err) {
	$r = $err;
}
check('test connection with a wrong key fails with cloud_bad_key', $r instanceof TtsPromptsError && $r->kind === 'cloud_bad_key', $r ? $r->kind : 'no error');
$msg = $r instanceof TtsPromptsError ? ttsprompts_error_message($r) : '';
check('the page message says the key was rejected', $msg === $badKeyText, $msg);
check('the message is not the request-data one', strpos($msg, 'rejected the request data') === false);
check('the typed key is sent only in the header', count($fake->calls) === 1 && in_array("xi-api-key: $badKey", $fake->calls[0]['headers'], true)
	&& strpos($fake->calls[0]['url'], $badKey) === false);

finish();
