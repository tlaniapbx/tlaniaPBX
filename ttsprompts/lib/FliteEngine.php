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
 * Motor flite: solo el último respaldo de la síntesis para otros módulos (lib/speech.php) cuando ni ElevenLabs ni
 * Piper dan audio. No se registra en TtsPromptsEngines, así que la página del módulo no lo ofrece.
 *
 * Se ejecuta sin shell: <flite> -f <archivo de texto temporal> -o <wav>. El texto nunca forma parte de argv.
 */
if (!defined('TLANIAPBX_IS_AUTH')) { die('No direct script access allowed'); }

class TtsPromptsFliteEngine implements TtsPromptsEngine
{
	private $bin;
	private $timeout;

	public function __construct(array $settings)
	{
		$this->bin = isset($settings['flite_bin']) ? (string)$settings['flite_bin'] : '/usr/bin/flite';
		$this->timeout = isset($settings['timeout']) ? (int)$settings['timeout'] : 120;
	}

	public function id(): string
	{
		return 'flite';
	}

	public function label(): string
	{
		return 'flite';
	}

	public function available(): ?string
	{
		return $this->bin !== '' && is_file($this->bin) && is_executable($this->bin) ? null : 'engine_missing';
	}

	public function voices(): array
	{
		return array('default' => array('id' => 'default', 'language' => '', 'name' => 'flite', 'quality' => '', 'label' => 'flite'));
	}

	public function checkVoice(string $voice): void
	{
		if ($voice !== 'default') {
			throw new TtsPromptsError('voice_missing', $voice);
		}
	}

	public function modelVersion(string $voice): string
	{
		$this->checkVoice($voice);
		return $this->version();
	}

	public function version(): string
	{
		return is_file($this->bin) ? 'flite '.filesize($this->bin).'-'.filemtime($this->bin) : '';
	}

	public function synthesize(string $text, string $voice, string $outWav): void
	{
		if ($this->available() !== null) {
			throw new TtsPromptsError('engine_missing', $this->bin);
		}
		$this->checkVoice($voice);
		$txt = $outWav.'.txt';
		if (@file_put_contents($txt, $text."\n") === false) {
			throw new TtsPromptsError('tmp_unwritable');
		}
		$res = ttsprompts_run(array($this->bin, '-f', $txt, '-o', $outWav), '', $this->timeout);
		@unlink($txt);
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
