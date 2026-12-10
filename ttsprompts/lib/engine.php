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
 * Costura de motores de «Mensajes de voz sintetizada»: la interfaz que implementa cada motor, el registro
 * de motores por identificador, el error tipificado que la página traduce y el ejecutor de procesos sin
 * shell que usan los motores locales y la conversión con sox.
 */
if (!defined('TLANIAPBX_IS_AUTH')) { die('No direct script access allowed'); }

/* Error con un tipo estable (clave) que la página convierte en un mensaje en español; $detail lleva el dato
   técnico (salida de error recortada, ruta, límite) y $exitCode el código de salida de un proceso; ninguno se
   imprime sin escapar. */
class TtsPromptsError extends RuntimeException
{
	public $kind;
	public $detail;
	public $exitCode;

	public function __construct($kind, $detail = '', $exitCode = null)
	{
		$this->kind = (string)$kind;
		$this->detail = (string)$detail;
		$this->exitCode = $exitCode;
		parent::__construct($this->kind.($exitCode !== null ? ' ['.$exitCode.']' : '').($this->detail !== '' ? ': '.$this->detail : ''));
	}
}

/* Contrato de un motor de síntesis. Un motor nuevo (por ejemplo, uno en la nube) implementa esta interfaz
   y se registra con TtsPromptsEngines::register(); el núcleo no cambia. */
interface TtsPromptsEngine
{
	/* Identificador estable que se guarda en la base de datos («piper»). */
	public function id(): string;

	/* Nombre para mostrar en la interfaz. */
	public function label(): string;

	/* null si el motor puede sintetizar; si no, la clave de TtsPromptsError que explica por qué. */
	public function available(): ?string;

	/* Voces disponibles: identificador => array('id', 'language', 'name', 'quality', 'label'). */
	public function voices(): array;

	/* Acepta la voz o lanza el TtsPromptsError que explica por qué no (voice_missing, cloud_voice_invalid). */
	public function checkVoice(string $voice): void;

	/* Versión del modelo de una voz; forma parte de la llave de caché. Lanza TtsPromptsError('voice_missing'). */
	public function modelVersion(string $voice): string;

	/* Versión o identidad del motor, solo para mostrar. */
	public function version(): string;

	/* Sintetiza $text (ya normalizado) con $voice en el WAV $outWav. Lanza TtsPromptsError ante cualquier falla. */
	public function synthesize(string $text, string $voice, string $outWav): void;
}

/* Registro de motores por identificador. Cada entrada es una fábrica que recibe los ajustes del módulo. */
class TtsPromptsEngines
{
	private static $factories = array();

	public static function register(string $id, callable $factory): void
	{
		self::$factories[$id] = $factory;
	}

	public static function ids(): array
	{
		return array_keys(self::$factories);
	}

	public static function has(string $id): bool
	{
		return isset(self::$factories[$id]);
	}

	public static function get(string $id, array $settings): TtsPromptsEngine
	{
		if (!isset(self::$factories[$id])) {
			throw new TtsPromptsError('engine_unknown', $id);
		}
		$engine = call_user_func(self::$factories[$id], $settings);
		if (!($engine instanceof TtsPromptsEngine)) {
			throw new TtsPromptsError('engine_unknown', $id);
		}
		return $engine;
	}
}

/* Recorta un texto técnico (salida de error de un proceso) para un mensaje: sin bytes de control y a lo más
   $max caracteres. El resultado se escapa al imprimirse. */
function ttsprompts_truncate_detail($text, $max = 300)
{
	$text = preg_replace('/[\x00-\x08\x0B-\x1F\x7F]+/', ' ', (string)$text);
	$text = trim(preg_replace('/\s+/', ' ', $text));
	if (strlen($text) > $max) {
		$text = substr($text, 0, $max).'…';
	}
	return $text;
}

/* Ejecuta un programa sin shell: $argv es un arreglo (proc_open no pasa por /bin/sh), $stdin se escribe en la
   entrada estándar, y si el proceso no termina en $timeout segundos se mata. Devuelve
   array('exit' => int, 'stdout' => string, 'stderr' => string, 'timeout' => bool). */
function ttsprompts_run(array $argv, $stdin = '', $timeout = 120)
{
	$argv = array_values(array_map('strval', $argv));
	$spec = array(0 => array('pipe', 'r'), 1 => array('pipe', 'w'), 2 => array('pipe', 'w'));
	$proc = @proc_open($argv, $spec, $pipes, null, null, array('bypass_shell' => true));
	if (!is_resource($proc)) {
		return array('exit' => 127, 'stdout' => '', 'stderr' => 'proc_open failed', 'timeout' => false);
	}
	stream_set_blocking($pipes[0], false);
	stream_set_blocking($pipes[1], false);
	stream_set_blocking($pipes[2], false);
	$stdin = (string)$stdin;
	$out = '';
	$err = '';
	$deadline = microtime(true) + max(1, (int)$timeout);
	$timedout = false;
	$open = array(1 => $pipes[1], 2 => $pipes[2]);
	if ($stdin === '') {
		fclose($pipes[0]);
		$pipes[0] = null;
	}
	while ($open || $pipes[0] !== null) {
		$left = $deadline - microtime(true);
		if ($left <= 0) {
			$timedout = true;
			break;
		}
		$read = array_values($open);
		$write = $pipes[0] !== null ? array($pipes[0]) : array();
		$except = null;
		if (!$read && !$write) {
			break;
		}
		$n = @stream_select($read, $write, $except, (int)$left, (int)(($left - (int)$left) * 1000000));
		if ($n === false) {
			break;
		}
		if ($write) {
			$w = @fwrite($pipes[0], $stdin);
			if ($w === false) {
				$stdin = '';
			} else {
				$stdin = (string)substr($stdin, $w);
			}
			if ($stdin === '') {
				fclose($pipes[0]);
				$pipes[0] = null;
			}
		}
		foreach ($read as $r) {
			$chunk = fread($r, 65536);
			$key = $r === $pipes[1] ? 1 : 2;
			if ($chunk === false || ($chunk === '' && feof($r))) {
				fclose($r);
				unset($open[$key]);
				continue;
			}
			if ($key === 1) {
				$out .= $chunk;
			} else {
				$err .= $chunk;
			}
		}
	}
	if ($timedout) {
		proc_terminate($proc, 9);
	}
	if ($pipes[0] !== null) {
		fclose($pipes[0]);
	}
	foreach ($open as $r) {
		fclose($r);
	}
	$code = proc_close($proc);
	if ($timedout) {
		$code = -1;
	}
	return array('exit' => (int)$code, 'stdout' => $out, 'stderr' => $err, 'timeout' => $timedout);
}
