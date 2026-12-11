<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Prueba determinista de la fuente OpenCNAM de CID Superfecta
 * (superfecta/sources/source-OpenCNAM.module), sin red:
 * - La consulta usa la API v3 por HTTPS: GET https://api.opencnam.com/v3/phone/<número>
 *   ?format=pbx&account_sid=<SID>&auth_token=<token>; sin credenciales, solo format=pbx.
 * - El SID y el token nunca aparecen en la salida de depuración ni en debug_log, tampoco
 *   cuando el error de la petición los contiene.
 * - Límites de tiempo de 2 s para conectar y 3 s en total, solo HTTPS (también en
 *   redirecciones) y con verificación del certificado; una URL http:// se rechaza sin
 *   abrir conexión.
 * - El número del llamante se sanea (dígitos y un "+" inicial); sin dígitos no hay consulta.
 * - Los ajustes guardados con la versión anterior (Account_SID, Auth_Token,
 *   Ignore_Keywords, o ninguno) se siguen cargando sin avisos de PHP, y las palabras
 *   ignoradas se siguen aplicando.
 * La petición HTTP se sustituye por un stub.
 * Uso: php framework/tests/superfecta_opencnam_test.php  (termina con 1 ante cualquier FAIL)
 */
error_reporting(E_ALL);
$messages = array();
set_error_handler(function ($errno, $errstr, $errfile, $errline) use (&$messages) {
	$messages[] = "$errstr ($errfile:$errline)";
	return true;
});

$failures = 0;
function check($name, $ok, $detail = '') {
	global $failures;
	echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
	if (!$ok) {
		$failures++;
	}
}

$root = dirname(__DIR__, 2);
require $root.'/superfecta/includes/superfecta_base.php';
require $root.'/superfecta/sources/source-OpenCNAM.module';

$sid = 'test-sid-not-real';
$token = 'test-token-not-real/+&=';

/* Sustituye la petición HTTP: registra cada URL y devuelve la respuesta preparada. */
class OpenCNAMProbe extends OpenCNAM {
	public $requests = array();
	public $reply = array(200, "JOHN DOE\n");
	function opencnam_http_get($url) {
		$this->requests[] = $url;
		return $this->reply;
	}
	// la versión anterior usaba get_url_contents(): se intercepta también para no salir a la red
	function get_url_contents($url, $post_data = false, $referrer = false, $cookie_file = false, $useragent = false) {
		$this->requests[] = $url;
		return is_array($this->reply) ? $this->reply[1] : '';
	}
}

/* Ejecuta una consulta con depuración completa; devuelve array(nombre, sonda, salida visible). */
function lookup($number, $run_param, $reply = null) {
	$probe = new OpenCNAMProbe();
	$probe->setCLI(true);
	$probe->setDebug(DEBUG_ALL);
	if ($reply !== null) {
		$probe->reply = $reply;
	}
	ob_start();
	$name = $probe->get_caller_id($number, $run_param);
	$out = ob_get_clean();
	return array($name, $probe, $out.implode("\n", $probe->debug_log));
}

function leaks($text) {
	global $sid, $token;
	foreach (array($sid, $token, rawurlencode($token), urlencode($token)) as $secret) {
		if (strpos($text, $secret) !== false) {
			return true;
		}
	}
	return false;
}

$creds = array('Account_SID' => $sid, 'Auth_Token' => $token, 'Ignore_Keywords' => 'unavailable, unknown');

/* ---- 1. URL de la API v3 --------------------------------------------------- */

list($name, $probe, $out) = lookup('+15551234567', $creds);
$url = isset($probe->requests[0]) ? $probe->requests[0] : '';
check('one request is made', count($probe->requests) === 1, count($probe->requests));
check('the URL with credentials follows the v3 API',
	$url === 'https://api.opencnam.com/v3/phone/+15551234567?format=pbx&account_sid=test-sid-not-real&auth_token='.rawurlencode($token), $url);
check('the CNAM of a 200 answer is returned', $name === 'JOHN DOE', var_export($name, true));

list($name, $probe) = lookup('5551234567', array());
$url = isset($probe->requests[0]) ? $probe->requests[0] : '';
check('without credentials the v3 URL only carries format=pbx',
	$url === 'https://api.opencnam.com/v3/phone/5551234567?format=pbx', $url);

list($name, $probe) = lookup('5551234567', array('Account_SID' => $sid, 'Auth_Token' => ''));
$url = isset($probe->requests[0]) ? $probe->requests[0] : '';
check('a SID without a token is not sent', strpos($url, 'account_sid') === false && strpos($url, $sid) === false, $url);

/* ---- 2. Credenciales fuera de la salida de depuración ------------------- */

list($name, $probe, $out) = lookup('+15551234567', $creds);
check('debug output of a successful lookup has no credentials', !leaks($out), $out);
check('debug output does not show the request URL', strpos($out, 'api.opencnam.com/v3') === false, $out);

list($name, $probe, $out) = lookup('+15551234567', $creds, array(401, 'Unauthorized'));
check('an HTTP error returns no CNAM', $name === null, var_export($name, true));
check('an HTTP error is reported in the debug output', strpos($out, '401') !== false, $out);
check('debug output of an HTTP error has no credentials', !leaks($out), $out);

$err = 'request failed: URL https://api.opencnam.com/v3/phone/1?account_sid='.$sid.'&auth_token='.rawurlencode($token).' timed out';
list($name, $probe, $out) = lookup('+15551234567', $creds, $err);
check('a failed request returns no CNAM', $name === null, var_export($name, true));
check('debug output of a failed request has no credentials', !leaks($out), $out);

/* ---- 3. Límites de tiempo y solo HTTPS ------------------------------------ */

$real = new OpenCNAM();
$opts = method_exists($real, 'opencnam_curl_options') ? $real->opencnam_curl_options() : array();
check('connect timeout is 2 s', isset($opts[CURLOPT_CONNECTTIMEOUT]) && $opts[CURLOPT_CONNECTTIMEOUT] === 2, var_export($opts, true));
check('total timeout is 3 s', isset($opts[CURLOPT_TIMEOUT]) && $opts[CURLOPT_TIMEOUT] === 3);
check('a slow DNS does not hold the call past the limit (CURLOPT_QUICK_EXIT)',
	!defined('CURLOPT_QUICK_EXIT') || (isset($opts[CURLOPT_QUICK_EXIT]) && $opts[CURLOPT_QUICK_EXIT] === true), var_export($opts, true));
check('only the HTTPS protocol is allowed',
	isset($opts[CURLOPT_PROTOCOLS]) && $opts[CURLOPT_PROTOCOLS] === CURLPROTO_HTTPS
	&& isset($opts[CURLOPT_REDIR_PROTOCOLS]) && $opts[CURLOPT_REDIR_PROTOCOLS] === CURLPROTO_HTTPS);
check('redirects are not followed', isset($opts[CURLOPT_FOLLOWLOCATION]) && $opts[CURLOPT_FOLLOWLOCATION] === false);
check('the certificate is verified',
	isset($opts[CURLOPT_SSL_VERIFYPEER], $opts[CURLOPT_SSL_VERIFYHOST])
	&& $opts[CURLOPT_SSL_VERIFYPEER] === true && $opts[CURLOPT_SSL_VERIFYHOST] === 2);

$t = microtime(true);
$res = method_exists($real, 'opencnam_http_get') ? $real->opencnam_http_get('http://api.opencnam.com/v3/phone/5551234567?format=pbx') : null;
check('an http:// URL is rejected before any connection',
	is_string($res) && stripos($res, 'HTTPS') !== false && microtime(true) - $t < 0.5, var_export($res, true));
$res = method_exists($real, 'opencnam_http_get') ? $real->opencnam_http_get('HTTP://api.opencnam.com/v3/phone/1') : null;
check('an uppercase HTTP:// URL is rejected too', is_string($res) && stripos($res, 'HTTPS') !== false, var_export($res, true));

/* ---- 4. Número del llamante hostil --------------------------------------- */

list($name, $probe, $out) = lookup("+1 (555) 123-4567/../x?auth_token=evil&a=b#\r\nInjected: yes", $creds);
$url = isset($probe->requests[0]) ? $probe->requests[0] : '';
check('a hostile caller id is reduced to digits and a leading plus',
	strpos($url, 'https://api.opencnam.com/v3/phone/+15551234567?format=pbx&') === 0, $url);
check('nothing from the hostile caller id reaches the URL',
	strpos($url, 'evil') === false && strpos($url, '..') === false && strpos($url, '#') === false
	&& strpos($url, "\n") === false && strpos($url, 'Injected') === false, $url);

list($name, $probe, $out) = lookup('anonymous', $creds);
check('a caller id without digits makes no request', $probe->requests === array(), implode(' ', $probe->requests));
check('a caller id without digits returns no CNAM', $name === null);

list($name, $probe, $out) = lookup('+15551234567', $creds, array(200, "EVIL\x07NAME\r\nSecond: line"));
check('control characters and extra lines of the answer are dropped', $name === 'EVILNAME', var_export($name, true));

list($name, $probe, $out) = lookup('+15551234567', $creds, array(200, 'JOHN<svg onload=alert(1)> DOE'));
check('HTML tags of the answer are dropped', $name === 'JOHN DOE', var_export($name, true));
check('debug output of a hostile answer has no HTML tag', strpos($out, '<svg') === false, $out);

/* ---- 5. Ajustes guardados con la versión anterior ------------------------- */

$messages = array();
$params = $real->source_param;
check('the saved setting keys are unchanged',
	isset($params['Account_SID'], $params['Auth_Token'], $params['Ignore_Keywords']), implode(',', array_keys($params)));
check('Ignore_Keywords keeps its default', isset($params['Ignore_Keywords']['default']) && $params['Ignore_Keywords']['default'] === 'unavailable, unknown');

list($name, $probe) = lookup('5551234567', array('Account_SID' => $sid, 'Auth_Token' => $token));
check('old settings without Ignore_Keywords still return the CNAM', $name === 'JOHN DOE', var_export($name, true));
list($name, $probe) = lookup('5551234567', array('Account_SID' => $sid, 'Auth_Token' => $token), array(200, 'UNAVAILABLE'));
check('the default ignore keywords still apply', $name === null, var_export($name, true));
list($name, $probe) = lookup('5551234567', array('Ignore_Keywords' => 'wireless'), array(200, 'WIRELESS CALLER'));
check('saved ignore keywords still apply', $name === null, var_export($name, true));
lookup('5551234567', array());
check('old or empty settings load without PHP warnings', $messages === array(), implode("\n", $messages));

if ($failures > 0) {
	echo "$failures check(s) failed\n";
	exit(1);
}
echo "all checks passed\n";
