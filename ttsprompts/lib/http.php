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
 * Transporte HTTPS de los motores en la nube. Solo HTTPS, con verificación del certificado y del nombre del
 * servidor, sin seguir redirecciones, con tiempo límite de conexión (10 s) y total, y con un tope de tamaño de la
 * respuesta. Las pruebas sustituyen el transporte por uno falso (la interfaz TtsPromptsHttpTransport) en lugar de
 * relajar alguna de estas reglas.
 */
if (!defined('TLANIAPBX_IS_AUTH')) { die('No direct script access allowed'); }

interface TtsPromptsHttpTransport
{
	/* $headers es una lista de líneas «Nombre: valor». Devuelve array('status' => int, 'content_type' => string,
	   'body' => string). Lanza TtsPromptsError (cloud_no_curl, cloud_bad_url, cloud_connect, cloud_timeout,
	   cloud_tls, cloud_too_large) si no hubo respuesta HTTP. */
	public function request(string $method, string $url, array $headers, ?string $body = null): array;
}

class TtsPromptsCurlTransport implements TtsPromptsHttpTransport
{
	const CONNECT_TIMEOUT = 10;
	const MAX_BYTES = 20971520;

	private $timeout;
	private $maxBytes;
	private $caFile;

	/* $caFile solo lo usan las pruebas (un servidor local con su propio certificado); en producción se usa el
	   almacén de certificados del sistema. */
	public function __construct(int $timeout, int $maxBytes = self::MAX_BYTES, string $caFile = '')
	{
		$this->timeout = max(1, $timeout);
		$this->maxBytes = max(1, $maxBytes);
		$this->caFile = $caFile;
	}

	/* Opciones de curl de una petición (sin la función que recibe el cuerpo). */
	public function options(string $method, string $url, array $headers, ?string $body = null): array
	{
		$options = array(
			CURLOPT_URL            => $url,
			CURLOPT_CUSTOMREQUEST  => $method,
			CURLOPT_HTTPHEADER     => array_values($headers),
			CURLOPT_HEADER         => false,
			CURLOPT_CONNECTTIMEOUT => min(self::CONNECT_TIMEOUT, $this->timeout),
			CURLOPT_TIMEOUT        => $this->timeout,
			CURLOPT_FOLLOWLOCATION => false,
			CURLOPT_MAXREDIRS      => 0,
			CURLOPT_SSL_VERIFYPEER => true,
			CURLOPT_SSL_VERIFYHOST => 2,
			CURLOPT_SSLVERSION     => CURL_SSLVERSION_TLSv1_2,
			CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS,
			CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
			CURLOPT_USERAGENT      => 'TlaniaPBX-ttsprompts',
		);
		if ($body !== null) {
			$options[CURLOPT_POSTFIELDS] = $body;
		}
		if ($this->caFile !== '') {
			$options[CURLOPT_CAINFO] = $this->caFile;
		}
		return $options;
	}

	public function request(string $method, string $url, array $headers, ?string $body = null): array
	{
		if (!function_exists('curl_init')) {
			throw new TtsPromptsError('cloud_no_curl');
		}
		if (strtolower((string)parse_url($url, PHP_URL_SCHEME)) !== 'https') {
			throw new TtsPromptsError('cloud_bad_url');
		}
		$received = '';
		$tooLarge = false;
		$max = $this->maxBytes;
		$options = $this->options($method, $url, $headers, $body);
		$options[CURLOPT_WRITEFUNCTION] = function ($ch, $chunk) use (&$received, &$tooLarge, $max) {
			if (strlen($received) + strlen($chunk) > $max) {
				$tooLarge = true;
				return 0;   // curl corta la transferencia con CURLE_WRITE_ERROR
			}
			$received .= $chunk;
			return strlen($chunk);
		};
		$ch = curl_init();
		curl_setopt_array($ch, $options);
		$ok = curl_exec($ch);
		$errno = curl_errno($ch);
		$status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
		$type = (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
		unset($ch);
		if ($tooLarge) {
			throw new TtsPromptsError('cloud_too_large', (string)$max);
		}
		if ($ok === false || $errno !== 0) {
			throw new TtsPromptsError(self::errorKind($errno), 'curl '.$errno);
		}
		return array('status' => $status, 'content_type' => $type, 'body' => $received);
	}

	/* Clase de error según el código de curl: tiempo agotado, TLS (certificado, nombre o saludo) o conexión. */
	public static function errorKind(int $errno): string
	{
		if ($errno === 28) {
			return 'cloud_timeout';
		}
		if ($errno === 1) {
			return 'cloud_bad_url';
		}
		// 35 saludo TLS, 51 nombre del par, 53/54 motor, 58/59 certificado local o cifrado, 60 certificado del par,
		// 64 cifrado requerido, 66 inicio del motor, 77 archivo de CA, 80 cierre TLS, 82 CRL, 83 emisor,
		// 90 llave fijada, 91 estado del certificado
		if (in_array($errno, array(35, 51, 53, 54, 58, 59, 60, 64, 66, 77, 80, 82, 83, 90, 91), true)) {
			return 'cloud_tls';
		}
		return 'cloud_connect';
	}
}
