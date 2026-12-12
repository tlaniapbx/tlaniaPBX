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
 * Núcleo de audio de «Mensajes de voz sintetizada»: normalización del texto, llave de caché, conversión con
 * sox y colocación atómica de los archivos en ASTDATADIR/sounds/custom/.
 *
 * Normalización: Unicode NFC (si la extensión intl está disponible), sin bytes UTF-8 inválidos ni caracteres
 * de control, todo espacio en blanco (saltos de línea incluidos) reducido a un espacio y recortado. Longitud
 * máxima: TTSPROMPTS_MAX_CHARS caracteres del texto ya normalizado; un texto más largo se rechaza.
 *
 * Llave de caché: sha256("ttsprompts-v1\n<motor>\n<voz>\n<versión del modelo>\n<texto normalizado>").
 * Nombre base de los archivos: «ttsp-» seguido de los primeros 16 dígitos hexadecimales de la llave. Se generan
 * dos archivos con ese nombre: <base>.wav (8 kHz, mono, 16 bits) y <base>.sln16 (16 kHz, mono, 16 bits
 * crudos little-endian); Asterisk elige el más barato de convertir.
 */
if (!defined('TLANIAPBX_IS_AUTH')) { die('No direct script access allowed'); }

define('TTSPROMPTS_MAX_CHARS', 2000);

/* Valores predeterminados de los ajustes del motor local que install.php registra en la tabla de ajustes del marco
   («Configuración avanzada», categoría «Mensajes de voz sintetizada»). */
function ttsprompts_setting_defaults()
{
	return array(
		'TTSPROMPTS_PIPER_BIN'    => '/usr/lib/tlania-piper/bin/piper',
		'TTSPROMPTS_PIPER_VOICES' => '/usr/share/tlania/piper-voices',
		'TTSPROMPTS_SOX_BIN'      => '/usr/bin/sox',
		'TTSPROMPTS_TIMEOUT'      => 120,
	);
}

/* Ajustes del módulo: claves de $amp_conf con sus valores predeterminados. El marco llena $amp_conf desde su tabla
   de ajustes, no desde /etc/amportal.conf: una clave que no esté registrada ahí no llega aquí. Fuera del marco
   (el comando tlania-tts) quien llama pasa esas claves en $conf. */
function ttsprompts_settings(?array $conf = null)
{
	global $amp_conf;
	if ($conf === null) {
		$conf = is_array($amp_conf) ? $amp_conf : array();
	}
	$get = function ($key, $default) use ($conf) {
		return isset($conf[$key]) && (string)$conf[$key] !== '' ? (string)$conf[$key] : $default;
	};
	$d = ttsprompts_setting_defaults();
	return array(
		'piper_bin'    => $get('TTSPROMPTS_PIPER_BIN', $d['TTSPROMPTS_PIPER_BIN']),
		'piper_voices' => $get('TTSPROMPTS_PIPER_VOICES', $d['TTSPROMPTS_PIPER_VOICES']),
		'sox_bin'      => $get('TTSPROMPTS_SOX_BIN', $d['TTSPROMPTS_SOX_BIN']),
		// flite: último respaldo de tlania-tts (lib/speech.php); no es un ajuste de la página
		'flite_bin'    => $get('TTSPROMPTS_FLITE_BIN', '/usr/bin/flite'),
		'timeout'      => max(1, (int)$get('TTSPROMPTS_TIMEOUT', (string)$d['TTSPROMPTS_TIMEOUT'])),
		'sounds_dir'   => rtrim($get('ASTDATADIR', '/var/lib/asterisk'), '/').'/sounds',
		'tmp_dir'      => rtrim($get('ASTSPOOLDIR', '/var/spool/asterisk'), '/').'/tmp',
		'group'        => $get('AMPASTERISKGROUP', ''),
		'elevenlabs_url'     => $get('TTSPROMPTS_ELEVENLABS_URL', 'https://api.elevenlabs.io'),
		'elevenlabs_keyfile' => $get('TTSPROMPTS_ELEVENLABS_KEYFILE', rtrim($get('ASTETCDIR', '/etc/asterisk'), '/').'/ttsprompts_elevenlabs.key'),
	);
}

function ttsprompts_normalize_text($text)
{
	$text = (string)$text;
	if (preg_match('//u', $text) !== 1) {
		// se conservan solo las secuencias UTF-8 válidas; los bytes sueltos se descartan
		preg_match_all('/[\x00-\x7F]|[\xC2-\xDF][\x80-\xBF]|\xE0[\xA0-\xBF][\x80-\xBF]|[\xE1-\xEC\xEE\xEF][\x80-\xBF]{2}'
			.'|\xED[\x80-\x9F][\x80-\xBF]|\xF0[\x90-\xBF][\x80-\xBF]{2}|[\xF1-\xF3][\x80-\xBF]{3}|\xF4[\x80-\x8F][\x80-\xBF]{2}/', $text, $m);
		$text = implode('', $m[0]);
	}
	if (class_exists('Normalizer')) {
		$nfc = Normalizer::normalize($text, Normalizer::FORM_C);
		if (is_string($nfc)) {
			$text = $nfc;
		}
	}
	// los caracteres de control (salvo el espacio en blanco) se descartan; el espacio en blanco se reduce
	$text = preg_replace('/[\x{0}-\x{8}\x{E}-\x{1F}\x{7F}-\x{9F}\x{200B}\x{FEFF}]/u', '', $text);
	$text = preg_replace('/[\s\x{A0}\x{2028}\x{2029}]+/u', ' ', $text);
	return trim((string)$text);
}

function ttsprompts_text_length($text)
{
	return function_exists('mb_strlen') ? mb_strlen($text, 'UTF-8') : preg_match_all('/./us', $text);
}

/* Devuelve el texto normalizado o lanza TtsPromptsError('text_empty' | 'text_too_long'). */
function ttsprompts_prepare_text($text)
{
	$text = ttsprompts_normalize_text($text);
	if ($text === '') {
		throw new TtsPromptsError('text_empty');
	}
	if (ttsprompts_text_length($text) > TTSPROMPTS_MAX_CHARS) {
		throw new TtsPromptsError('text_too_long', (string)TTSPROMPTS_MAX_CHARS);
	}
	return $text;
}

function ttsprompts_cache_key($text, $engine, $voice, $modelVersion)
{
	return hash('sha256', "ttsprompts-v1\n".$engine."\n".$voice."\n".$modelVersion."\n".$text);
}

function ttsprompts_base_name($key)
{
	return 'ttsp-'.substr((string)$key, 0, 16);
}

function ttsprompts_valid_base($base)
{
	return is_string($base) && preg_match('/^ttsp-[0-9a-f]{16}$/', $base) === 1;
}

/* Rutas de los dos archivos de un nombre base. */
function ttsprompts_audio_paths($base, $settings)
{
	$dir = $settings['sounds_dir'].'/custom/';
	return array('wav' => $dir.$base.'.wav', 'sln16' => $dir.$base.'.sln16');
}

function ttsprompts_audio_present($base, $settings)
{
	foreach (ttsprompts_audio_paths($base, $settings) as $path) {
		clearstatcache(true, $path);
		if (!is_file($path) || filesize($path) <= 0) {
			return false;
		}
	}
	return true;
}

function ttsprompts_remove_audio($base, $settings)
{
	if (!ttsprompts_valid_base($base)) {
		return;
	}
	foreach (ttsprompts_audio_paths($base, $settings) as $path) {
		if (is_file($path)) {
			@unlink($path);
		}
	}
}

/* Directorio temporal privado (0700) bajo el directorio temporal de Asterisk o, si no se puede escribir ahí,
   el del sistema. */
function ttsprompts_private_tmpdir($settings)
{
	$parents = array($settings['tmp_dir'], sys_get_temp_dir());
	foreach ($parents as $parent) {
		if (!is_dir($parent) || !is_writable($parent)) {
			continue;
		}
		for ($i = 0; $i < 5; $i++) {
			$dir = rtrim($parent, '/').'/ttsprompts-'.bin2hex(random_bytes(8));
			if (@mkdir($dir, 0700)) {
				return $dir;
			}
		}
	}
	throw new TtsPromptsError('tmp_unwritable');
}

function ttsprompts_rmtree_tmp($dir)
{
	if (!is_dir($dir) || strpos(basename($dir), 'ttsprompts-') !== 0) {
		return;
	}
	foreach (scandir($dir) as $f) {
		if ($f !== '.' && $f !== '..') {
			@unlink($dir.'/'.$f);
		}
	}
	@rmdir($dir);
}

/*
 * Candado del módulo (flock sobre ASTSPOOLDIR/tmp/ttsprompts.lock): serializa generar el audio, buscar o registrar
 * la grabación y escribir la fila, para que dos guardados simultáneos del mismo texto no creen dos grabaciones del
 * mismo archivo. Espera a lo más el tiempo límite del motor más 30 s y entonces lanza TtsPromptsError('busy'). Si
 * el archivo no se puede abrir (directorio ausente, enlace simbólico) se continúa sin candado.
 */
function ttsprompts_lock($settings)
{
	$path = rtrim($settings['tmp_dir'], '/').'/ttsprompts.lock';
	if (!is_dir($settings['tmp_dir']) || is_link($path)) {
		return null;
	}
	$fd = @fopen($path, 'c');
	if ($fd === false) {
		return null;
	}
	$deadline = microtime(true) + (int)$settings['timeout'] + 30;
	while (!flock($fd, LOCK_EX | LOCK_NB)) {
		if (microtime(true) >= $deadline) {
			fclose($fd);
			throw new TtsPromptsError('busy');
		}
		usleep(100000);
	}
	return $fd;
}

function ttsprompts_unlock($fd)
{
	if (is_resource($fd)) {
		flock($fd, LOCK_UN);
		fclose($fd);
	}
}

/* Argumentos de sox para cada formato (opciones de salida antes del archivo de salida, efecto gain al final).
   $rate solo cambia el WAV (tlania-tts --rate); las grabaciones del módulo usan 8000. */
function ttsprompts_sox_argv($sox, $in, $out, $format, $rate = 8000)
{
	if ($format === 'wav') {
		return array($sox, $in, '-r', (string)(int)$rate, '-c', '1', '-b', '16', '-e', 'signed-integer', $out, 'gain', '-n', '-3');
	}
	return array($sox, $in, '-t', 'raw', '-r', '16000', '-c', '1', '-b', '16', '-e', 'signed-integer', '-L', $out, 'gain', '-n', '-3');
}

/*
 * Genera (si hace falta) los archivos de audio de $base. Devuelve la lista de archivos que esta llamada colocó
 * en sounds/custom (vacía si ya existían: caché). Ante cualquier falla lanza TtsPromptsError y no deja
 * archivos parciales: todo se genera en un directorio temporal privado y solo se mueve a su lugar cuando ambos
 * formatos existen y no están vacíos.
 */
function ttsprompts_render_audio(TtsPromptsEngine $engine, $text, $voice, $base, $settings)
{
	if (!ttsprompts_valid_base($base)) {
		throw new TtsPromptsError('dest_unwritable', $base);
	}
	$destDir = $settings['sounds_dir'].'/custom';
	if (!is_dir($destDir) || !is_writable($destDir)) {
		throw new TtsPromptsError('dest_unwritable', $destDir);
	}
	if (ttsprompts_audio_present($base, $settings)) {
		return array();
	}
	$why = $engine->available();
	if ($why !== null) {
		throw new TtsPromptsError($why);
	}
	$sox = $settings['sox_bin'];
	if (!is_file($sox) || !is_executable($sox)) {
		throw new TtsPromptsError('sox_missing', $sox);
	}

	$tmp = ttsprompts_private_tmpdir($settings);
	$placed = array();
	try {
		$raw = $tmp.'/engine.wav';
		$engine->synthesize($text, $voice, $raw);
		$outputs = array('wav' => $tmp.'/out.wav', 'sln16' => $tmp.'/out.sln16');
		foreach ($outputs as $format => $out) {
			$res = ttsprompts_run(ttsprompts_sox_argv($sox, $raw, $out, $format), '', $settings['timeout']);
			clearstatcache(true, $out);
			if ($res['exit'] !== 0 || !is_file($out) || filesize($out) <= ($format === 'wav' ? 44 : 0)) {
				throw new TtsPromptsError('sox_failed', ttsprompts_truncate_detail($res['stderr']), $res['exit']);
			}
		}
		$final = ttsprompts_audio_paths($base, $settings);
		foreach ($outputs as $format => $out) {
			$part = $destDir.'/.'.$base.'.'.bin2hex(random_bytes(4)).'.part';
			if (!@copy($out, $part)) {
				@unlink($part);
				throw new TtsPromptsError('dest_unwritable', $destDir);
			}
			@chmod($part, 0664);
			if ($settings['group'] !== '') {
				@chgrp($part, $settings['group']);
			}
			if (!@rename($part, $final[$format])) {
				@unlink($part);
				throw new TtsPromptsError('dest_unwritable', $destDir);
			}
			$placed[] = $final[$format];
		}
	} catch (Throwable $e) {
		foreach ($placed as $path) {
			@unlink($path);
		}
		ttsprompts_rmtree_tmp($tmp);
		throw $e;
	}
	ttsprompts_rmtree_tmp($tmp);
	return $placed;
}
