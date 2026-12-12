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
 * Texto a voz para otros módulos y paquetes: sintetiza un texto con el motor que esté configurado en «Mensajes de
 * voz sintetizada». Es el núcleo del comando tlania-tts (cli/tlania-tts), la interfaz estable para los demás
 * paquetes (announcement, directory, la Agenda); ellos no cargan este archivo.
 *
 * Motores, en orden: ElevenLabs si tiene su clave guardada; si no la tiene o falla, Piper con la voz es-MX por
 * omisión; flite como último respaldo. Cada falla se anota y se prueba el siguiente.
 *
 * Dos salidas:
 *  - ttsprompts_speech_sound(): el audio queda en sounds/custom con el mismo camino que un mensaje del módulo
 *    (ttsprompts_render_audio: sox, .wav y .sln16, colocación atómica, caché por llave). La llave lleva el motor y el
 *    módulo que pide el audio («piper:announcement»): un mensaje de ttsprompts con el mismo texto tiene otra llave,
 *    y borrarlo nunca borra el audio de un anuncio o un directorio;
 *  - ttsprompts_speech_wav(): un WAV mono de 16 bits en la ruta y la frecuencia que pida quien llama, sin caché.
 */
if (!defined('TLANIAPBX_IS_AUTH')) { die('No direct script access allowed'); }

require_once __DIR__.'/engine.php';
require_once __DIR__.'/audio.php';
require_once __DIR__.'/PiperEngine.php';
require_once __DIR__.'/http.php';
require_once __DIR__.'/ElevenLabsEngine.php';
require_once __DIR__.'/FliteEngine.php';

if (!TtsPromptsEngines::has('piper')) {
	TtsPromptsEngines::register('piper', function (array $settings) {
		return new TtsPromptsPiperEngine($settings);
	});
}
if (!TtsPromptsEngines::has('elevenlabs')) {
	TtsPromptsEngines::register('elevenlabs', function (array $settings) {
		return new TtsPromptsElevenLabsEngine($settings + ttsprompts_config_all());
	});
}

/* Ajustes que el administrador cambia en la página (tabla ttsprompts_config): voz (sin valor por omisión) y modelo
   predeterminados de ElevenLabs, y el resultado de la última comprobación de la clave (elevenlabs_check: '' sin
   comprobar, 'ok' o el tipo de error). La clave de API no se guarda aquí sino en su archivo (ttsprompts_cloud_key_write). Si la tabla aún
   no existe se usan los valores predeterminados. $dbh es la conexión PEAR DB; sin ella se usa la global $db. */
function ttsprompts_config_all($dbh = null)
{
	global $db;
	$dbh = $dbh !== null ? $dbh : $db;
	$config = array('elevenlabs_voice' => '', 'elevenlabs_model' => TTSPROMPTS_ELEVENLABS_MODEL, 'elevenlabs_check' => '');
	if (!is_object($dbh)) {
		return $config;
	}
	// fuera del marco (tlania-tts) PEAR DB no está cargado y su constante no existe
	$rows = $dbh->getAll('SELECT keyword, value FROM ttsprompts_config', array(), defined('DB_FETCHMODE_ASSOC') ? DB_FETCHMODE_ASSOC : 2);
	if (!is_array($rows)) {
		return $config;
	}
	foreach ($rows as $row) {
		if (array_key_exists($row['keyword'], $config) && (string)$row['value'] !== '') {
			$config[$row['keyword']] = (string)$row['value'];
		}
	}
	return $config;
}

/* Voz de Piper por omisión: la es-MX que trae la ISO (es_MX-ald-medium) si está instalada; si no, la primera. */
function ttsprompts_default_voice(array $voices)
{
	if (isset($voices['es_MX-ald-medium'])) {
		return 'es_MX-ald-medium';
	}
	return $voices ? (string)key($voices) : '';
}

/* Motores que pueden sintetizar ahora, en orden de preferencia: ElevenLabs con clave y voz, Piper, flite. */
function ttsprompts_speech_engines(array $settings, $dbh = null)
{
	$settings = $settings + ttsprompts_config_all($dbh);
	$engines = array();
	foreach (array('elevenlabs', 'piper') as $id) {
		if (!TtsPromptsEngines::has($id)) {
			continue;
		}
		$engine = TtsPromptsEngines::get($id, $settings);
		// ElevenLabs sin voz escrita por el administrador no se usa (no hay voz por omisión)
		if ($engine->available() === null && !($engine instanceof TtsPromptsElevenLabsEngine && $engine->defaultVoice() === '')) {
			$engines[$id] = $engine;
		}
	}
	$flite = new TtsPromptsFliteEngine($settings);
	if ($flite->available() === null) {
		$engines['flite'] = $flite;
	}
	return $engines;
}

/* ¿Hay algún motor listo para que otro módulo ofrezca texto a voz? */
function ttsprompts_speech_ready(array $settings, $dbh = null)
{
	return (bool)ttsprompts_speech_engines($settings, $dbh);
}

/* Voz que usa cada motor para otros módulos: la predeterminada de ElevenLabs, la es-MX de Piper. */
function ttsprompts_speech_voice(TtsPromptsEngine $engine)
{
	return $engine instanceof TtsPromptsElevenLabsEngine ? $engine->defaultVoice() : ttsprompts_default_voice($engine->voices());
}

/*
 * Sintetiza $text para el módulo $owner y devuelve el nombre del sonido para Playback/Background/stream_file
 * («custom/ttsp-<16 hex>», sin extensión), o null si el texto está vacío o ningún motor dio audio. Nunca lanza:
 * cada falla queda en $failures como «<motor>: <tipo>». Si el audio ya existe (misma llave) no llama al motor.
 */
function ttsprompts_speech_sound($text, $owner, array $settings, $dbh = null, &$failures = null)
{
	$failures = array();
	try {
		$text = ttsprompts_prepare_text($text);
	} catch (TtsPromptsError $e) {
		$failures[] = 'text: '.$e->kind;
		return null;
	}
	$engines = ttsprompts_speech_engines($settings, $dbh);
	$bases = array();
	foreach ($engines as $id => $engine) {
		try {
			$voice = ttsprompts_speech_voice($engine);
			$bases[$id] = ttsprompts_base_name(ttsprompts_cache_key($text, $id.':'.$owner, $voice, $engine->modelVersion($voice)));
		} catch (TtsPromptsError $e) {
			$failures[] = $id.': '.$e->kind;
			continue;
		}
		// audio ya hecho por cualquier motor: sin esperar a la red (el directorio lo pide en plena llamada)
		if (ttsprompts_audio_present($bases[$id], $settings)) {
			return 'custom/'.$bases[$id];
		}
	}
	foreach ($bases as $id => $base) {
		$cloud = $engines[$id] instanceof TtsPromptsElevenLabsEngine;
		if ($cloud && ttsprompts_cloud_paused($settings)) {
			continue;
		}
		try {
			ttsprompts_render_audio($engines[$id], $text, ttsprompts_speech_voice($engines[$id]), $base, $settings);
			if ($cloud) {
				ttsprompts_cloud_pause($settings, false);
			}
			return 'custom/'.$base;
		} catch (TtsPromptsError $e) {
			$failures[] = $id.': '.$e->kind;
			if ($cloud) {
				ttsprompts_cloud_pause($settings, true);
			}
		}
	}
	return null;
}

/* Tras una falla de ElevenLabs se deja de intentar durante TTSPROMPTS_CLOUD_PAUSE segundos (5 minutos) para que
 * cada llamada no espere el tiempo límite de la red; un éxito termina la pausa. La marca vive junto a
 * ttsprompts.lock. */
if (!defined('TTSPROMPTS_CLOUD_PAUSE')) {
	define('TTSPROMPTS_CLOUD_PAUSE', 300);
}

function ttsprompts_cloud_pause_file($settings)
{
	return rtrim($settings['tmp_dir'], '/').'/ttsprompts-cloud-pause';
}

function ttsprompts_cloud_paused($settings)
{
	$path = ttsprompts_cloud_pause_file($settings);
	clearstatcache(true, $path);
	return is_file($path) && !is_link($path) && time() - (int)filemtime($path) < TTSPROMPTS_CLOUD_PAUSE;
}

function ttsprompts_cloud_pause($settings, $on)
{
	$path = ttsprompts_cloud_pause_file($settings);
	if (is_link($path) || !is_dir(dirname($path))) {
		return;
	}
	if ($on) {
		@touch($path);
	} elseif (file_exists($path)) {
		@unlink($path);
	}
}

/*
 * Sintetiza $text en el WAV $outWav (mono, 16 bits, $rate Hz) y devuelve el identificador del motor que dio el
 * audio, o null si el texto está vacío o ningún motor funcionó (sin dejar $outWav). Nunca lanza.
 */
function ttsprompts_speech_wav($text, $outWav, $rate, array $settings, $dbh = null, &$failures = null)
{
	$failures = array();
	try {
		$text = ttsprompts_prepare_text($text);
	} catch (TtsPromptsError $e) {
		$failures[] = 'text: '.$e->kind;
		return null;
	}
	$sox = $settings['sox_bin'];
	if (!is_file($sox) || !is_executable($sox)) {
		$failures[] = 'sox: sox_missing';
		return null;
	}
	foreach (ttsprompts_speech_engines($settings, $dbh) as $id => $engine) {
		$tmp = null;
		try {
			$tmp = ttsprompts_private_tmpdir($settings);
			$engine->synthesize($text, ttsprompts_speech_voice($engine), $tmp.'/engine.wav');
			$res = ttsprompts_run(ttsprompts_sox_argv($sox, $tmp.'/engine.wav', $tmp.'/out.wav', 'wav', $rate), '', $settings['timeout']);
			clearstatcache(true, $tmp.'/out.wav');
			if ($res['exit'] !== 0 || !is_file($tmp.'/out.wav') || filesize($tmp.'/out.wav') <= 44) {
				throw new TtsPromptsError('sox_failed', ttsprompts_truncate_detail($res['stderr']), $res['exit']);
			}
			if (!@copy($tmp.'/out.wav', $outWav)) {
				throw new TtsPromptsError('dest_unwritable', $outWav);
			}
			ttsprompts_rmtree_tmp($tmp);
			return $id;
		} catch (TtsPromptsError $e) {
			$failures[] = $id.': '.$e->kind;
			if ($tmp !== null) {
				ttsprompts_rmtree_tmp($tmp);
			}
		}
	}
	return null;
}

/* ---------------------------------------------------------------- comando tlania-tts */

/* Lee /etc/amportal.conf (líneas CLAVE=valor; se aceptan «export », espacios alrededor de «=» y un valor entre
   comillas). Ahí retrieve_conf escribe todos los ajustes del marco, incluidos los TTSPROMPTS_*. */
function ttsprompts_amportal_conf($file)
{
	$conf = array();
	$lines = is_readable($file) ? file($file, FILE_IGNORE_NEW_LINES) : false;
	foreach ($lines === false ? array() : $lines as $line) {
		if (!preg_match('/^\s*(?:export\s+)?([A-Za-z0-9_]+)\s*=\s*(.*?)\s*$/', $line, $m)) {
			continue;
		}
		$v = $m[2];
		if (strlen($v) >= 2 && ($v[0] === '"' || $v[0] === "'") && substr($v, -1) === $v[0]) {
			$v = substr($v, 1, -1);
		}
		$conf[$m[1]] = $v;
	}
	return $conf;
}

/* Conexión de solo lectura a la base de la central (para la voz y el modelo de ElevenLabs) con los datos de
   amportal.conf: MariaDB (AMPDBENGINE mysql/mysqli) o SQLite (sqlite3 con AMPDBFILE), como el marco. Devuelve un
   objeto con getAll() como PEAR DB, o null si no hay datos o no conecta. */
function ttsprompts_cli_db(array $conf)
{
	$engine = isset($conf['AMPDBENGINE']) ? (string)$conf['AMPDBENGINE'] : '';
	if (!class_exists('PDO')) {
		return null;
	}
	try {
		if (strpos($engine, 'sqlite') !== false) {
			if (empty($conf['AMPDBFILE']) || !is_file($conf['AMPDBFILE']) || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
				return null;
			}
			$pdo = new PDO('sqlite:'.$conf['AMPDBFILE'], null, null, array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION));
		} else {
			if (empty($conf['AMPDBNAME']) || !in_array('mysql', PDO::getAvailableDrivers(), true)) {
				return null;
			}
			$host = !empty($conf['AMPDBHOST']) ? $conf['AMPDBHOST'] : 'localhost';
			$pdo = new PDO('mysql:host='.$host.';dbname='.$conf['AMPDBNAME'].';charset=utf8mb4',
				isset($conf['AMPDBUSER']) ? $conf['AMPDBUSER'] : '', isset($conf['AMPDBPASS']) ? $conf['AMPDBPASS'] : '',
				array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5));
		}
	} catch (Throwable $e) {
		return null;
	}
	return new class($pdo) {
		private $pdo;
		public function __construct($pdo) { $this->pdo = $pdo; }
		public function getAll($sql, $params = array(), $mode = null)
		{
			try {
				$st = $this->pdo->prepare($sql);
				$st->execute(is_array($params) ? $params : array());
				return $st->fetchAll(PDO::FETCH_ASSOC);
			} catch (Throwable $e) {
				return null;
			}
		}
	};
}

function ttsprompts_cli_usage()
{
	return "Uso: tlania-tts [--text-file ARCHIVO] (--out WAV [--rate HZ] | --sound MODULO | --check) [--conf AMPORTAL]\n"
		."  El texto se lee de --text-file o de la entrada estándar (UTF-8, hasta ".TTSPROMPTS_MAX_CHARS." caracteres).\n"
		."  --out WAV     escribe un WAV mono de 16 bits (--rate, por omisión 8000 Hz) e imprime el motor usado\n"
		."  --sound MOD   deja el audio en sounds/custom (caché) e imprime el sonido, p. ej. custom/ttsp-0123456789abcdef\n"
		."  --check       imprime los motores listos; código 1 si no hay ninguno\n"
		."  Códigos de salida: 0 bien, 1 ningún motor dio audio, 2 uso incorrecto o texto ilegible.\n";
}

/* Cuerpo del comando tlania-tts. Devuelve el código de salida; escribe en $out (salida estándar) y $err (salida de
   error). Nunca escribe la clave de ElevenLabs: los errores solo llevan «<motor>: <tipo>». */
function ttsprompts_cli_main(array $args, $stdin, $out, $err)
{
	$opt = array('text-file' => null, 'out' => null, 'rate' => '8000', 'sound' => null, 'check' => false, 'conf' => '/etc/amportal.conf');
	for ($i = 0; $i < count($args); $i++) {
		$a = $args[$i];
		if ($a === '--check') {
			$opt['check'] = true;
		} elseif ($a === '--help' || $a === '-h') {
			fwrite($out, ttsprompts_cli_usage());
			return 0;
		} elseif (substr($a, 0, 2) === '--' && array_key_exists(substr($a, 2), $opt) && $a !== '--check' && isset($args[$i + 1])) {
			$opt[substr($a, 2)] = $args[++$i];
		} else {
			fwrite($err, ttsprompts_cli_usage());
			return 2;
		}
	}
	$modes = (int)($opt['out'] !== null) + (int)($opt['sound'] !== null) + (int)$opt['check'];
	$rate = (int)$opt['rate'];
	if ($modes !== 1 || (string)$rate !== (string)$opt['rate'] || $rate < 8000 || $rate > 48000
		|| ($opt['sound'] !== null && preg_match('/^[a-z0-9_]{1,40}$/', $opt['sound']) !== 1)) {
		fwrite($err, ttsprompts_cli_usage());
		return 2;
	}
	$conf = ttsprompts_amportal_conf($opt['conf']);
	$settings = ttsprompts_settings($conf);
	$dbh = ttsprompts_cli_db($conf);
	if ($opt['check']) {
		$ready = array_keys(ttsprompts_speech_engines($settings, $dbh));
		fwrite($out, $ready ? implode("\n", $ready)."\n" : '');
		return $ready ? 0 : 1;
	}
	$text = $opt['text-file'] !== null ? @file_get_contents($opt['text-file']) : stream_get_contents($stdin);
	if (!is_string($text)) {
		fwrite($err, "tlania-tts: no se pudo leer el texto\n");
		return 2;
	}
	if ($opt['sound'] !== null) {
		$result = ttsprompts_speech_sound($text, $opt['sound'], $settings, $dbh, $failures);
	} else {
		$result = ttsprompts_speech_wav($text, $opt['out'], $rate, $settings, $dbh, $failures);
	}
	foreach ($failures as $f) {
		fwrite($err, "tlania-tts: $f\n");
	}
	if ($result === null && $failures && strpos($failures[0], 'text: ') === 0) {
		return 2;
	}
	if ($result === null) {
		fwrite($err, "tlania-tts: ningún motor dio audio\n");
		return 1;
	}
	fwrite($out, $result."\n");
	return 0;
}
