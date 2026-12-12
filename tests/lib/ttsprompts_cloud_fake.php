<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Transporte HTTP falso para las pruebas tests/ttsprompts_cloud_*_test.php: registra cada petición (método, URL,
 * cabeceras, cuerpo) y contesta con la respuesta que la prueba programó (por ruta) o lanza el TtsPromptsError
 * programado. Nunca abre una conexión de red.
 */
class TtspFakeTransport implements TtsPromptsHttpTransport
{
	public $calls = array();
	public $replies = array();   // prefijo de ruta => array(status, content_type, body) o TtsPromptsError
	public $default = null;

	public function request(string $method, string $url, array $headers, ?string $body = null): array
	{
		$this->calls[] = array('method' => $method, 'url' => $url, 'headers' => $headers, 'body' => $body);
		$path = (string)parse_url($url, PHP_URL_PATH);
		$reply = $this->default;
		foreach ($this->replies as $prefix => $r) {
			if (strpos($path, $prefix) === 0) {
				$reply = $r;
				break;
			}
		}
		if ($reply instanceof TtsPromptsError) {
			throw $reply;
		}
		if ($reply === null) {
			$reply = array(500, 'application/json', '{"detail":{"code":"internal_error","message":"no reply programmed"}}');
		}
		return array('status' => $reply[0], 'content_type' => $reply[1], 'body' => $reply[2]);
	}

	public function reply($prefix, $status, $type, $body)
	{
		$this->replies = array($prefix => array($status, $type, $body)) + $this->replies;
	}
}

/* PCM de 0.25 s (16 kHz, mono, 16 bits) con un tono, como lo entrega ElevenLabs con output_format=pcm_16000. */
function ttsp_fake_pcm($samples = 4000)
{
	$pcm = '';
	for ($k = 0; $k < $samples; $k++) {
		$pcm .= pack('v', (int)(6000 * sin($k / 8)) & 0xffff);
	}
	return $pcm;
}

function ttsp_voices_json()
{
	return json_encode(array('voices' => array(
		array('voice_id' => 'RPvozFicticia0001', 'name' => 'Voz RP', 'category' => 'cloned', 'labels' => array('accent' => 'mexican', 'language' => 'es')),
		array('voice_id' => 'JBFqnCBsd6RMkjVDRZzb', 'name' => 'George <b>', 'category' => 'premade', 'labels' => array('accent' => 'british', 'gender' => 'male')),
		array('voice_id' => '../../etc/passwd', 'name' => 'bad', 'category' => 'premade'),
	), 'has_more' => false, 'total_count' => 3));
}

/* Respuesta de GET /v1/models: dos modelos de texto a voz y uno que no lo es (no se ofrece). */
function ttsp_models_json()
{
	return json_encode(array(
		array('model_id' => 'eleven_v4', 'name' => 'Eleven v4', 'can_do_text_to_speech' => true),
		array('model_id' => 'eleven_rp_model', 'name' => 'RP', 'can_do_text_to_speech' => true),
		array('model_id' => 'scribe_v2', 'name' => 'Scribe', 'can_do_text_to_speech' => false),
		array('model_id' => 'bad id; rm', 'name' => 'x', 'can_do_text_to_speech' => true),
	));
}
