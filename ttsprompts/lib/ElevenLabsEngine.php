<?php
/*
 * Tlania PBX
 * Open Source IP Telephony and Unified Communications
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Motor en la nube ElevenLabs (opcional). Solo usa la clave de API que el administrador guarde: el sistema no trae
 * ninguna clave, voz ni cuenta propia. Sin clave no hace ninguna petición (tampoco para listar voces o modelos). Se
 * conecta a internet al guardar un mensaje con este motor o sintetizar con tlania-tts, al listar las voces y los
 * modelos en los ajustes o en el formulario con este motor elegido, y al guardar los ajustes o «Probar conexión».
 * Nunca durante una llamada.
 *
 * Endpoint declarado: https://api.elevenlabs.io (ajuste TTSPROMPTS_ELEVENLABS_URL; solo https://).
 *  - síntesis: POST /v1/text-to-speech/<voz>?output_format=pcm_16000, cabecera xi-api-key, JSON
 *    {"text", "model_id"}; la respuesta es PCM crudo (16 bits little-endian, 16 kHz, mono) que aquí se envuelve
 *    en un WAV para que el núcleo lo convierta con sox;
 *  - voces: GET /v2/voices?page_size=100; prueba de conexión: GET /v2/voices?page_size=1 (una clave restringida
 *    puede no tener user_read ni models_read);
 *  - modelos: GET /v1/models (los que tienen can_do_text_to_speech); sin clave o si falla, la lista fija.
 *
 * La clave vive en un archivo propio (ajuste TTSPROMPTS_ELEVENLABS_KEYFILE, por omisión
 * ASTETCDIR/ttsprompts_elevenlabs.key) con modo 0640: fuera del árbol web y de la base de datos, junto a los
 * demás secretos de la central (phpagi.conf, manager.conf), incluida en el respaldo completo de ASTETCDIR. Nunca
 * se devuelve al formulario, ni se escribe en registros, mensajes de error o direcciones (solo en la cabecera).
 */
if (!defined('TLANIAPBX_IS_AUTH')) { die('No direct script access allowed'); }

define('TTSPROMPTS_ELEVENLABS_URL', 'https://api.elevenlabs.io');
// Modelo por omisión: eleven_v4, el modelo insignia multilingüe (más de 90 idiomas) de la documentación oficial
// (https://elevenlabs.io/docs/models, consultada el 2026-12-11). No hay voz por omisión: cada quien escribe la suya.
define('TTSPROMPTS_ELEVENLABS_MODEL', 'eleven_v4');

/* Modelos de texto a voz con español de la documentación oficial (https://elevenlabs.io/docs/models): la lista fija
   que se ofrece sin clave o si la API no da la suya. */
function ttsprompts_cloud_known_models()
{
	return array('eleven_v4', 'eleven_v4_turbo', 'eleven_multilingual_v2', 'eleven_flash_v2_5', 'eleven_v3');
}

function ttsprompts_cloud_valid_voice($voice)
{
	return is_string($voice) && preg_match('/^[A-Za-z0-9]{10,40}$/', $voice) === 1;
}

function ttsprompts_cloud_valid_model($model)
{
	return is_string($model) && preg_match('/^[a-z0-9_.]{3,40}$/', $model) === 1;
}

/* Clave: caracteres ASCII visibles, sin espacios ni saltos de línea (no puede inyectar otra cabecera). */
function ttsprompts_cloud_valid_key($key)
{
	return is_string($key) && preg_match('/^[\x21-\x7E]{8,256}$/', $key) === 1;
}

/* Dirección base validada: https://, con host, sin usuario, consulta ni fragmento. Devuelve la base sin «/» final. */
function ttsprompts_cloud_base_url($url)
{
	$url = rtrim(trim((string)$url), '/');
	$p = parse_url($url);
	if (!is_array($p) || strtolower(isset($p['scheme']) ? $p['scheme'] : '') !== 'https' || empty($p['host'])
		|| isset($p['user']) || isset($p['pass']) || isset($p['query']) || isset($p['fragment'])
		|| preg_match('/[\s\x00-\x1F\x7F]/', $url) === 1) {
		throw new TtsPromptsError('cloud_bad_url');
	}
	return $url;
}

/* Lee la clave guardada; '' si no hay (o si la ruta es un enlace simbólico). */
function ttsprompts_cloud_key_read($path)
{
	$path = (string)$path;
	clearstatcache(true, $path);
	if ($path === '' || is_link($path) || !is_file($path) || !is_readable($path)) {
		return '';
	}
	$key = trim((string)@file_get_contents($path, false, null, 0, 4096));
	return ttsprompts_cloud_valid_key($key) ? $key : '';
}

/* Guarda la clave de forma atómica: archivo temporal en el mismo directorio creado con umask 0027 y modo 0640
   antes de escribir, y rename() sobre el definitivo. Lanza cloud_key_invalid o cloud_key_unwritable (sin la
   clave en el mensaje). */
function ttsprompts_cloud_key_write($path, #[\SensitiveParameter] $key)
{
	$key = trim((string)$key);
	if (!ttsprompts_cloud_valid_key($key)) {
		throw new TtsPromptsError('cloud_key_invalid');
	}
	$path = (string)$path;
	$dir = dirname($path);
	if ($path === '' || !is_dir($dir) || !is_writable($dir)) {
		throw new TtsPromptsError('cloud_key_unwritable', $dir);
	}
	$tmp = $dir.'/.'.basename($path).'.'.bin2hex(random_bytes(6)).'.tmp';
	$old = umask(0027);
	$fd = @fopen($tmp, 'x');
	umask($old);
	$ok = $fd !== false;
	if ($ok) {
		$ok = @chmod($tmp, 0640);
		$ok = $ok && @fwrite($fd, $key) === strlen($key);
		$ok = $ok && @fflush($fd);
		$ok = @fclose($fd) && $ok;
	}
	if (!$ok || !@rename($tmp, $path)) {
		@unlink($tmp);
		throw new TtsPromptsError('cloud_key_unwritable', $dir);
	}
}

function ttsprompts_cloud_key_delete($path)
{
	$path = (string)$path;
	if ($path !== '' && (is_file($path) || is_link($path)) && !@unlink($path)) {
		throw new TtsPromptsError('cloud_key_unwritable', dirname($path));
	}
}

/* Envuelve PCM crudo (16 bits little-endian, mono) en un WAV con cabecera RIFF. Rechaza un cuerpo vacío o de
   longitud impar. */
function ttsprompts_pcm16_wav($pcm, $rate = 16000)
{
	$n = strlen((string)$pcm);
	if ($n === 0 || $n % 2 !== 0) {
		throw new TtsPromptsError('cloud_bad_response', 'pcm '.$n);
	}
	return 'RIFF'.pack('V', 36 + $n).'WAVE'.'fmt '.pack('VvvVVvv', 16, 1, 1, $rate, $rate * 2, 2, 16).'data'.pack('V', $n).$pcm;
}

/* Convierte una respuesta HTTP fallida de ElevenLabs en un TtsPromptsError. El texto del proveedor se recorta, y
   si repitiera la clave, se tacha. */
function ttsprompts_cloud_error($status, $body, #[\SensitiveParameter] $key = '')
{
	$status = (int)$status;
	$json = json_decode((string)$body, true);
	$detail = is_array($json) && array_key_exists('detail', $json) ? $json['detail'] : null;
	$code = '';
	$message = '';
	if (is_array($detail) && array_keys($detail) === range(0, count($detail) - 1)) {
		// formato de validación antiguo: lista de {loc, msg, type}
		$msgs = array();
		foreach ($detail as $item) {
			if (is_array($item) && isset($item['msg']) && is_scalar($item['msg'])) {
				$msgs[] = (string)$item['msg'];
			}
		}
		$message = implode('; ', $msgs);
	} elseif (is_array($detail)) {
		foreach (array('code', 'status') as $f) {
			if ($code === '' && isset($detail[$f]) && is_string($detail[$f])) {
				$code = $detail[$f];
			}
		}
		$message = isset($detail['message']) && is_scalar($detail['message']) ? (string)$detail['message'] : '';
	} elseif (is_string($detail)) {
		$message = $detail;
	}
	if ($key !== '') {
		$message = str_replace($key, '***', $message);
	}
	$message = ttsprompts_truncate_detail($message);
	$code = strtolower($code);

	if ($status === 402 || in_array($code, array('quota_exceeded', 'insufficient_credits', 'payment_required'), true)) {
		return new TtsPromptsError('cloud_quota');
	}
	if (($status === 401 || $status === 403) && $code === 'missing_permissions') {
		$perm = preg_match('/permission[s]?\s+([a-z_]+)/i', $message, $m) ? $m[1] : $message;
		return new TtsPromptsError('cloud_permission', $perm);
	}
	// Clave rechazada: el proveedor la contesta con 401/403, pero también con 400/422 («API key is invalid.»),
	// con el código en detail.status o detail.code, o solo en el texto.
	$badKeyText = '/\b(invalid|incorrect|wrong|unknown)\s+(xi-)?api[\s_-]*key\b|\bapi[\s_-]*key\s+(is\s+)?(invalid|not\s+valid|incorrect|wrong)\b/i';
	if (in_array($status, array(400, 401, 403, 422), true)
		&& (in_array($code, array('invalid_api_key', 'missing_api_key'), true) || preg_match($badKeyText, $message) === 1)) {
		return new TtsPromptsError('cloud_bad_key');
	}
	if ($status === 401 || $status === 403) {
		if ($message === '' || $code === 'unauthorized') {
			return new TtsPromptsError('cloud_bad_key');
		}
		// otro rechazo con motivo: plan, voz clonada no permitida, IP no autorizada…
		return new TtsPromptsError('cloud_plan', $message);
	}
	if ($status === 404) {
		return new TtsPromptsError('cloud_voice_not_found');
	}
	if ($status === 400 || $status === 422) {
		return new TtsPromptsError('cloud_invalid', $message);
	}
	if ($status === 429) {
		return new TtsPromptsError('cloud_rate_limit');
	}
	if ($status >= 500) {
		return new TtsPromptsError('cloud_server', (string)$status);
	}
	return new TtsPromptsError('cloud_rejected', (string)$status);
}

class TtsPromptsElevenLabsEngine implements TtsPromptsEngine
{
	const API_VERSION = 'elevenlabs-v1-pcm_16000';

	private static $voiceCache = array();
	private static $modelCache = array();

	private $url;
	private $keyfile;
	private $voice;
	private $model;
	private $transport;
	private $voicesError = null;
	private $modelsError = null;

	public function __construct(array $settings, ?TtsPromptsHttpTransport $transport = null)
	{
		$this->url = isset($settings['elevenlabs_url']) ? (string)$settings['elevenlabs_url'] : TTSPROMPTS_ELEVENLABS_URL;
		$this->keyfile = isset($settings['elevenlabs_keyfile']) ? (string)$settings['elevenlabs_keyfile'] : '';
		$this->voice = isset($settings['elevenlabs_voice']) ? trim((string)$settings['elevenlabs_voice']) : '';
		$this->model = isset($settings['elevenlabs_model']) && (string)$settings['elevenlabs_model'] !== '' ? (string)$settings['elevenlabs_model'] : TTSPROMPTS_ELEVENLABS_MODEL;
		$this->transport = $transport !== null ? $transport : new TtsPromptsCurlTransport(isset($settings['timeout']) ? (int)$settings['timeout'] : 120);
	}

	public static function clearCache(): void
	{
		self::$voiceCache = array();
		self::$modelCache = array();
	}

	public function id(): string
	{
		return 'elevenlabs';
	}

	public function label(): string
	{
		return __("ElevenLabs (cloud)");
	}

	public function transport(): TtsPromptsHttpTransport
	{
		return $this->transport;
	}

	public function hasKey(): bool
	{
		return $this->key() !== '';
	}

	private function key(): string
	{
		return ttsprompts_cloud_key_read($this->keyfile);
	}

	public function keyfile(): string
	{
		return $this->keyfile;
	}

	/* Voz predeterminada que escribió el administrador; '' si no hay (entonces tlania-tts no usa ElevenLabs). */
	public function defaultVoice(): string
	{
		return $this->voice;
	}

	public function model(): string
	{
		return $this->model;
	}

	public function available(): ?string
	{
		try {
			ttsprompts_cloud_base_url($this->url);
		} catch (TtsPromptsError $e) {
			return 'cloud_bad_url';
		}
		if (!$this->hasKey()) {
			return 'cloud_no_key';
		}
		if ($this->transport instanceof TtsPromptsCurlTransport && !function_exists('curl_init')) {
			return 'cloud_no_curl';
		}
		return null;
	}

	/* Petición a la API. Comprueba la dirección y la clave antes de llamar al transporte. */
	private function call(string $method, string $path, ?string $body, #[\SensitiveParameter] string $key = ''): array
	{
		$base = ttsprompts_cloud_base_url($this->url);
		$key = $key !== '' ? $key : $this->key();
		if ($key === '') {
			throw new TtsPromptsError('cloud_no_key');
		}
		$headers = array('xi-api-key: '.$key, 'Accept: application/json');
		if ($body !== null) {
			$headers[] = 'Content-Type: application/json';
		}
		$res = $this->transport->request($method, $base.$path, $headers, $body);
		if ($res['status'] < 200 || $res['status'] > 299) {
			throw ttsprompts_cloud_error($res['status'], $res['body'], $key);
		}
		return $res;
	}

	private static function json(array $res): array
	{
		$data = json_decode((string)$res['body'], true);
		if (!is_array($data) || !isset($data['voices']) || !is_array($data['voices'])) {
			throw new TtsPromptsError('cloud_bad_response', 'json');
		}
		return $data;
	}

	/* Modelos de texto a voz para el desplegable: con clave, los de la cuenta (GET /v1/models, una vez por petición
	   de página); sin clave o si la petición falla, la lista fija (modelsError() dice por qué falló). */
	public function models(): array
	{
		$this->modelsError = null;
		$key = $this->key();
		if ($key === '') {
			return ttsprompts_cloud_known_models();
		}
		$cacheKey = hash('sha256', $this->url."\n".$key);
		if (!isset(self::$modelCache[$cacheKey])) {
			$models = array();
			$error = null;
			try {
				$data = json_decode((string)$this->call('GET', '/v1/models', null, $key)['body'], true);
				if (!is_array($data) || !array_is_list($data)) {
					throw new TtsPromptsError('cloud_bad_response', 'json');
				}
				foreach ($data as $m) {
					if (is_array($m) && !empty($m['can_do_text_to_speech']) && isset($m['model_id']) && ttsprompts_cloud_valid_model($m['model_id'])) {
						$models[] = $m['model_id'];
					}
				}
			} catch (TtsPromptsError $e) {
				$error = $e;
			}
			self::$modelCache[$cacheKey] = array($models ? $models : ttsprompts_cloud_known_models(), $error);
		}
		$this->modelsError = self::$modelCache[$cacheKey][1];
		return self::$modelCache[$cacheKey][0];
	}

	public function modelsError(): ?TtsPromptsError
	{
		return $this->modelsError;
	}

	/* Voces de la cuenta (una vez por petición de página). Si la lista falla queda vacía y voicesError() dice por
	   qué; el formulario permite escribir el identificador a mano. */
	public function voices(): array
	{
		$this->voicesError = null;
		$key = $this->key();
		if ($key === '') {
			return array();
		}
		$cacheKey = hash('sha256', $this->url."\n".$key);
		if (isset(self::$voiceCache[$cacheKey])) {
			$this->voicesError = self::$voiceCache[$cacheKey][1];
			return self::$voiceCache[$cacheKey][0];
		}
		$voices = array();
		try {
			$data = self::json($this->call('GET', '/v2/voices?page_size=100', null, $key));
			foreach ($data['voices'] as $v) {
				if (!is_array($v) || !isset($v['voice_id']) || !ttsprompts_cloud_valid_voice($v['voice_id'])) {
					continue;
				}
				$labels = isset($v['labels']) && is_array($v['labels']) ? $v['labels'] : array();
				$str = function ($a, $k) { return isset($a[$k]) && is_scalar($a[$k]) ? ttsprompts_truncate_detail((string)$a[$k], 60) : ''; };
				$entry = array(
					'id' => $v['voice_id'],
					'name' => $str($v, 'name') !== '' ? $str($v, 'name') : $v['voice_id'],
					'category' => $str($v, 'category'),
					'accent' => $str($labels, 'accent'),
					'language' => $str($labels, 'language'),
					'quality' => $str($v, 'category'),
				);
				$extra = implode(', ', array_filter(array($entry['category'], $entry['accent'], $entry['language']), 'strlen'));
				$entry['label'] = $entry['name'].($extra !== '' ? ' — '.$extra : '').' ('.$entry['id'].')';
				$voices[$entry['id']] = $entry;
			}
		} catch (TtsPromptsError $e) {
			$voices = array();
			$this->voicesError = $e;
		}
		self::$voiceCache[$cacheKey] = array($voices, $this->voicesError);
		return $voices;
	}

	public function voicesError(): ?TtsPromptsError
	{
		return $this->voicesError;
	}

	/* La voz se acepta por su forma (puede no estar en la lista); ElevenLabs dirá si existe. */
	public function checkVoice(string $voice): void
	{
		if (!ttsprompts_cloud_valid_voice($voice)) {
			throw new TtsPromptsError('cloud_voice_invalid');
		}
	}

	public function modelVersion(string $voice): string
	{
		$this->checkVoice($voice);
		if (!ttsprompts_cloud_valid_model($this->model)) {
			throw new TtsPromptsError('cloud_model_invalid');
		}
		return $this->model;
	}

	public function version(): string
	{
		return self::API_VERSION;
	}

	/* «Probar conexión»: número de voces de la cuenta (o null si la API no lo dice). Con $key prueba una clave
	   escrita en el formulario que aún no se guarda. */
	public function testConnection(#[\SensitiveParameter] ?string $key = null): ?int
	{
		$key = (string)$key;
		if ($key !== '' && !ttsprompts_cloud_valid_key($key)) {
			throw new TtsPromptsError('cloud_key_invalid');
		}
		$data = self::json($this->call('GET', '/v2/voices?page_size=1&include_total_count=true', null, $key));
		if (isset($data['total_count']) && is_int($data['total_count'])) {
			return $data['total_count'];
		}
		return empty($data['has_more']) ? count($data['voices']) : null;
	}

	public function synthesize(string $text, string $voice, string $outWav): void
	{
		$this->modelVersion($voice);
		$body = json_encode(array('text' => $text, 'model_id' => $this->model), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		if (!is_string($body)) {
			throw new TtsPromptsError('text_empty');
		}
		$res = $this->call('POST', '/v1/text-to-speech/'.$voice.'?output_format=pcm_16000', $body);
		$audio = (string)$res['body'];
		$looksJson = stripos((string)$res['content_type'], 'json') !== false
			|| (substr(ltrim($audio), 0, 1) === '{' && is_array(json_decode($audio, true)));
		if ($looksJson) {
			throw new TtsPromptsError('cloud_bad_response', 'json');
		}
		$wav = ttsprompts_pcm16_wav($audio, 16000);
		if (@file_put_contents($outWav, $wav) !== strlen($wav)) {
			@unlink($outWav);
			throw new TtsPromptsError('tmp_unwritable');
		}
	}
}
