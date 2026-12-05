#!/usr/bin/env php
<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Consulta de nombre de llamante (CNAM) en OpenCNAM para el módulo cidlookup.
 *
 * Se invoca desde el dialplan generado como
 *
 *   AGI(tlaniapbx-opencnam-lookup.php,<id de la fuente>,<CALLERID(name)|CDR(userfield)>)
 *
 * OpenCNAM es un servicio externo que el administrador activa a propósito al crear
 * una fuente de tipo OpenCNAM; ninguna fuente lo usa por omisión.
 *
 * API usada (versión 3; la versión 2 quedó obsoleta):
 *
 *   GET https://api.opencnam.com/v3/phone/<número>?format=pbx&account_sid=<SID>&auth_token=<token>
 *
 * format=pbx devuelve el nombre como texto plano. Sin credenciales se hace la consulta
 * anónima de siempre, que el proveedor puede rechazar.
 *
 * Igual que tlaniapbx-mysql-lookup.php, lee la fila de la fuente por id desde la base de
 * datos asterisk, de modo que el SID y el token nunca aparecen en el dialplan ni en el log
 * de Asterisk; un mensaje de error nunca incluye la URL ni las credenciales.
 * Solo HTTPS, con verificación del certificado, y un límite de tiempo corto (2 s para
 * conectar, 3 s en total, resolución DNS incluida): un servicio o un DNS lento o caído no
 * retiene la llamada más de eso.
 * Ante cualquier error no se modifica la variable destino y la llamada continúa.
 *
 * Al requerir este archivo solo se definen funciones; la consulta se ejecuta cuando es
 * el script ejecutado.
 */

if (!function_exists('tlaniapbx_mysql_lookup_run')) {
	// funciones compartidas (amportal.conf, conexión, lectura de la fuente, comandos AGI);
	// framework instala ese AGI en el mismo directorio
	require_once __DIR__.'/tlaniapbx-mysql-lookup.php';
}

define('TLANIAPBX_OPENCNAM_API', 'https://api.opencnam.com/v3/phone/');
define('TLANIAPBX_OPENCNAM_CONNECT_TIMEOUT', 2);
define('TLANIAPBX_OPENCNAM_TIMEOUT', 3);

/**
 * El número del llamante como lo acepta la API: dígitos con un "+" inicial opcional.
 * Devuelve '' si no queda ningún dígito.
 */
function tlaniapbx_opencnam_number($number) {
	$number = trim((string) $number);
	$plus = substr($number, 0, 1) === '+' ? '+' : '';
	$digits = preg_replace('/[^0-9]/', '', $number);
	return $digits === '' ? '' : $plus.$digits;
}

/**
 * La URL de consulta para $number con las credenciales de la fila $row (pueden faltar).
 */
function tlaniapbx_opencnam_url($number, array $row) {
	$params = array('format' => 'pbx');
	$sid = isset($row['opencnam_account_sid']) ? trim((string) $row['opencnam_account_sid']) : '';
	$token = isset($row['opencnam_auth_token']) ? trim((string) $row['opencnam_auth_token']) : '';
	if ($sid !== '' && $token !== '') {
		$params['account_sid'] = $sid;
		$params['auth_token'] = $token;
	}
	// $number ya viene saneado (solo dígitos y "+"), por lo que va tal cual en la ruta
	return TLANIAPBX_OPENCNAM_API.$number.'?'.http_build_query($params, '', '&', PHP_QUERY_RFC3986);
}

/**
 * El nombre de una respuesta format=pbx: primera línea, sin caracteres de control y
 * con un máximo de 64 caracteres. '' si no hay nombre.
 */
function tlaniapbx_opencnam_name($body) {
	$line = strtok(str_replace("\r", "\n", (string) $body), "\n");
	$name = trim(preg_replace('/[\x00-\x1f\x7f]/', '', $line === false ? '' : $line));
	return function_exists('mb_substr') ? mb_substr($name, 0, 64, 'UTF-8') : substr($name, 0, 64);
}

/**
 * Sustituye el SID y el token por "***" en un texto que se va a registrar.
 */
function tlaniapbx_opencnam_redact($text, array $row) {
	foreach (array('opencnam_account_sid', 'opencnam_auth_token') as $k) {
		$v = isset($row[$k]) ? trim((string) $row[$k]) : '';
		if ($v !== '') {
			$text = str_replace(array($v, rawurlencode($v)), '***', $text);
		}
	}
	return $text;
}

/**
 * GET HTTPS con límite de tiempo. Devuelve array(código HTTP, cuerpo) o una cadena de error
 * (sin la URL).
 */
function tlaniapbx_opencnam_http_get($url, $connect_timeout, $timeout) {
	if (!function_exists('curl_init')) {
		return 'the PHP curl extension is not loaded';
	}
	$ch = curl_init($url);
	$options = array(
		CURLOPT_RETURNTRANSFER => true,
		CURLOPT_CONNECTTIMEOUT => $connect_timeout,
		CURLOPT_TIMEOUT        => $timeout,
		CURLOPT_FOLLOWLOCATION => false,
		CURLOPT_SSL_VERIFYPEER => true,
		CURLOPT_SSL_VERIFYHOST => 2,
		CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS,
		CURLOPT_USERAGENT      => 'TlaniaPBX-cidlookup',
	);
	// Con el resolvedor de hilos de libcurl (el de Debian), al agotarse el tiempo curl espera
	// a que getaddrinfo() termine: un DNS lento retenía la llamada más allá del límite.
	// CURLOPT_QUICK_EXIT abandona ese hilo; este proceso termina enseguida de todos modos.
	if (defined('CURLOPT_QUICK_EXIT')) {
		$options[CURLOPT_QUICK_EXIT] = true;
	}
	curl_setopt_array($ch, $options);
	$body = curl_exec($ch);
	if ($body === false) {
		return 'request failed: '.curl_error($ch);
	}
	// sin curl_close(): no hace nada desde PHP 8.0 y es obsoleta en 8.5; el manejador se libera al salir
	return array((int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE), (string) $body);
}

/**
 * La consulta en sí. Devuelve una cadena de error, o null cuando se asignó el nombre.
 */
function tlaniapbx_opencnam_execute(array $args, $agi, $conf_file, $connect, $http_get, &$row) {
	$targets = array('CALLERID(name)', 'CDR(userfield)');
	if (count($args) < 2) {
		return 'usage: tlaniapbx-opencnam-lookup.php,<id>,<target>';
	}
	list($id, $target) = array_map('strval', array_slice($args, 0, 2));
	if (!ctype_digit($id)) {
		return 'the source id is not a number';
	}
	if (!in_array($target, $targets, true)) {
		return "target $target is not allowed";
	}
	$params = tlaniapbx_mysql_lookup_asterisk_db($conf_file);
	if (is_string($params)) {
		return $params;
	}
	$link = call_user_func($connect, $params);
	if (is_string($link)) {
		return "asterisk database: $link";
	}
	$loaded = tlaniapbx_mysql_lookup_load_source($link, 'cidlookup', $id);
	$link->close();
	if (is_string($loaded)) {
		return $loaded;
	}
	$row = $loaded;
	if (!isset($row['sourcetype']) || $row['sourcetype'] !== 'opencnam') {
		return 'the source is not an OpenCNAM source';
	}
	$number = tlaniapbx_opencnam_number(base64_decode((string) $agi->get_full_variable('${BASE64_ENCODE(${CALLERID(num)})}'), true));
	if ($number === '') {
		return 'the caller has no number: no lookup';
	}
	$res = call_user_func($http_get, tlaniapbx_opencnam_url($number, $row), TLANIAPBX_OPENCNAM_CONNECT_TIMEOUT, TLANIAPBX_OPENCNAM_TIMEOUT);
	if (is_string($res)) {
		return $res;
	}
	list($status, $body) = $res;
	if ($status !== 200) {
		return "HTTP $status".($status === 401 || $status === 403 ? ' (check the Account SID and Auth Token)' : '');
	}
	$name = tlaniapbx_opencnam_name($body);
	if ($name === '') {
		return 'empty answer';
	}
	$agi->set_variable($target, $name);
	return null;
}

/**
 * Punto de entrada: una línea de log (sin credenciales) en caso de error.
 */
function tlaniapbx_opencnam_run(array $args, $agi, $conf_file = '/etc/amportal.conf',
		$connect = 'tlaniapbx_mysql_lookup_connect', $http_get = 'tlaniapbx_opencnam_http_get') {
	$row = array();
	$error = tlaniapbx_opencnam_execute($args, $agi, $conf_file, $connect, $http_get, $row);
	if ($error !== null) {
		$what = isset($args[0]) ? preg_replace('/[^0-9]/', '?', (string) $args[0]) : '?';
		$agi->verbose(tlaniapbx_opencnam_redact("tlaniapbx-opencnam-lookup: source $what: $error", $row), 1);
	}
}

if (PHP_SAPI === 'cli' && isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
	tlaniapbx_opencnam_run(array_slice($argv, 1), new TlaniapbxMysqlLookupAgi());
	exit(0);
}
