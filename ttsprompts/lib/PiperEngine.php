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
 * Motor local Piper (https://github.com/OHF-Voice/piper1-gpl). Se ejecuta como programa aparte, sin shell:
 *   <piper> -m <directorio de voces>/<voz>.onnx -f <wav temporal>
 * con el texto en la entrada estándar. El texto del usuario nunca forma parte de argv.
 *
 * Voces: cada <voz>.onnx del directorio de voces con su <voz>.onnx.json (configuración de Piper). El
 * identificador de la voz es el nombre base del archivo y solo se acepta si está en esa lista; nunca se acepta
 * una ruta enviada por el navegador.
 *
 * Versión del modelo (llave de caché): «<tamaño>-<mtime>» del .onnx. Se eligió en lugar de un hash del
 * contenido porque los modelos pesan decenas de MB y la versión se calcula en cada guardado; reemplazar el
 * archivo (otra versión de la voz) cambia la fecha de modificación y por lo tanto la llave.
 */
if (!defined('TLANIAPBX_IS_AUTH')) { die('No direct script access allowed'); }

class TtsPromptsPiperEngine implements TtsPromptsEngine
{
	/* Voces retiradas => la que las reemplaza. No se ofrecen aunque sigan instaladas; un mensaje guardado con una de
	   ellas se vuelve a generar con su reemplazo (su audio ya generado no se toca hasta entonces). */
	const RETIRED_VOICES = array('es_MX-claude-high' => 'es_MX-ald-medium');

	private $bin;
	private $voicesDir;
	private $timeout;

	public function __construct(array $settings)
	{
		$this->bin = (string)$settings['piper_bin'];
		$this->voicesDir = rtrim((string)$settings['piper_voices'], '/');
		$this->timeout = (int)$settings['timeout'];
	}

	public function id(): string
	{
		return 'piper';
	}

	public function label(): string
	{
		return 'Piper';
	}

	public function available(): ?string
	{
		if ($this->bin === '' || !is_file($this->bin) || !is_executable($this->bin)) {
			return 'engine_missing';
		}
		if (!$this->voices()) {
			return 'voice_missing';
		}
		return null;
	}

	public function binary(): string
	{
		return $this->bin;
	}

	public function voicesDir(): string
	{
		return $this->voicesDir;
	}

	public function voices(): array
	{
		$voices = array();
		if ($this->voicesDir === '' || !is_dir($this->voicesDir)) {
			return $voices;
		}
		foreach (scandir($this->voicesDir) as $file) {
			if (substr($file, -10) !== '.onnx.json') {
				continue;
			}
			$id = substr($file, 0, -10);
			if (!self::validId($id) || isset(self::RETIRED_VOICES[$id]) || !is_file($this->voicesDir.'/'.$id.'.onnx')) {
				continue;
			}
			$cfg = json_decode((string)@file_get_contents($this->voicesDir.'/'.$file), true);
			$cfg = is_array($cfg) ? $cfg : array();
			$lang = isset($cfg['language']) && is_array($cfg['language']) ? $cfg['language'] : array();
			$language = isset($lang['code']) && is_string($lang['code']) ? $lang['code'] : '';
			if (isset($lang['name_native']) && is_string($lang['name_native'])) {
				$country = isset($lang['country_english']) && is_string($lang['country_english']) ? ' ('.$lang['country_english'].')' : '';
				$language = trim($lang['name_native'].$country.($language !== '' ? ', '.$language : ''));
			}
			$name = isset($cfg['dataset']) && is_string($cfg['dataset']) ? $cfg['dataset'] : $id;
			$quality = isset($cfg['audio']['quality']) && is_string($cfg['audio']['quality']) ? $cfg['audio']['quality'] : '';
			$voices[$id] = array(
				'id' => $id,
				'language' => $language,
				'name' => $name,
				'quality' => $quality,
				'label' => $id.($language !== '' || $quality !== '' ? ' — '.trim($language.($quality !== '' ? ', '.$quality : ''), ', ') : ''),
			);
		}
		ksort($voices);
		return $voices;
	}

	/* Voz que se usa en lugar de $id: su reemplazo si está retirada, o la misma. */
	public static function currentVoice($id)
	{
		return is_string($id) && isset(self::RETIRED_VOICES[$id]) ? self::RETIRED_VOICES[$id] : $id;
	}

	/* Identificador de voz: nombre base de archivo sin rutas ni nombres ocultos. */
	public static function validId($id): bool
	{
		return is_string($id) && preg_match('/^[A-Za-z0-9][A-Za-z0-9_.\-]{0,99}$/', $id) === 1 && strpos($id, '..') === false;
	}

	private function modelPath(string $voice): string
	{
		$voice = self::currentVoice($voice);
		$voices = $this->voices();
		if (!self::validId($voice) || !isset($voices[$voice])) {
			throw new TtsPromptsError('voice_missing', $voice);
		}
		return $this->voicesDir.'/'.$voice.'.onnx';
	}

	public function checkVoice(string $voice): void
	{
		$this->modelPath($voice);
	}

	public function modelVersion(string $voice): string
	{
		$path = $this->modelPath($voice);
		clearstatcache(true, $path);
		return filesize($path).'-'.filemtime($path);
	}

	public function version(): string
	{
		if (!is_file($this->bin)) {
			return '';
		}
		return 'piper '.filesize($this->bin).'-'.filemtime($this->bin);
	}

	public function synthesize(string $text, string $voice, string $outWav): void
	{
		if ($this->bin === '' || !is_file($this->bin) || !is_executable($this->bin)) {
			throw new TtsPromptsError('engine_missing', $this->bin);
		}
		$model = $this->modelPath($voice);
		$res = ttsprompts_run(array($this->bin, '-m', $model, '-f', $outWav), $text."\n", $this->timeout);
		if ($res['timeout']) {
			throw new TtsPromptsError('engine_timeout', (string)$this->timeout);
		}
		if ($res['exit'] !== 0) {
			throw new TtsPromptsError('engine_failed', ttsprompts_truncate_detail($res['stderr']), $res['exit']);
		}
		clearstatcache(true, $outWav);
		if (!is_file($outWav) || filesize($outWav) <= 44) {
			throw new TtsPromptsError('engine_empty', ttsprompts_truncate_detail($res['stderr']));
		}
	}
}
