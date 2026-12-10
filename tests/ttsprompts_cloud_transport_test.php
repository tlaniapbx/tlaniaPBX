<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Mensajes de voz sintetizada (ttsprompts), transporte HTTPS del motor en la nube (tts-piper S7), contra un
 * servidor HTTPS local (PHP, certificado propio generado en la prueba, 127.0.0.1); nunca contra internet:
 *  - opciones de curl: verificación del certificado y del nombre activas, solo HTTPS (también en redirecciones),
 *    sin seguir redirecciones, TLS 1.2 o superior, conexión en 10 s, tiempo total del ajuste;
 *  - un certificado que no es de una CA de confianza se rechaza (cloud_tls), igual que un nombre que no coincide;
 *    con la CA de la prueba la petición funciona y la clave viaja solo en la cabecera;
 *  - una redirección no se sigue; una respuesta mayor que el tope se corta (cloud_too_large); un servidor lento
 *    agota el tiempo (cloud_timeout); un puerto cerrado es cloud_connect; una dirección http:// se rechaza sin
 *    conectarse (cloud_bad_url).
 *
 * Uso: php tests/ttsprompts_cloud_transport_test.php   (termina con código 1 si hay algún FAIL; necesita curl y openssl)
 */
require __DIR__.'/lib/ttsprompts_fixture.php';
$repo = dirname(__DIR__);
require $repo.'/ttsprompts/lib/engine.php';
require $repo.'/ttsprompts/lib/http.php';

if (!function_exists('curl_init') || !function_exists('openssl_pkey_new')) {
	echo "SKIP: the curl and openssl PHP extensions are needed\n";
	finish();
}
$dir = ttsp_workdir();

// opciones
$t = new TtsPromptsCurlTransport(45);
$o = $t->options('POST', 'https://api.example.test/v1/x', array('xi-api-key: k', 'Content-Type: application/json'), '{}');
check('TLS peer verification is on', $o[CURLOPT_SSL_VERIFYPEER] === true);
check('TLS host name verification is on (2)', $o[CURLOPT_SSL_VERIFYHOST] === 2);
check('only HTTPS, also for redirects', $o[CURLOPT_PROTOCOLS] === CURLPROTO_HTTPS && $o[CURLOPT_REDIR_PROTOCOLS] === CURLPROTO_HTTPS);
check('redirects are not followed', $o[CURLOPT_FOLLOWLOCATION] === false && $o[CURLOPT_MAXREDIRS] === 0);
check('TLS 1.2 or newer', $o[CURLOPT_SSLVERSION] === CURL_SSLVERSION_TLSv1_2);
check('connect timeout 10 s, total timeout from the setting', $o[CURLOPT_CONNECTTIMEOUT] === 10 && $o[CURLOPT_TIMEOUT] === 45);
check('headers and body are passed as given', $o[CURLOPT_HTTPHEADER] === array('xi-api-key: k', 'Content-Type: application/json') && $o[CURLOPT_POSTFIELDS] === '{}');
check('no CA override in production', !isset($o[CURLOPT_CAINFO]));
check('no option disables verification', !in_array(false, array($o[CURLOPT_SSL_VERIFYPEER]), true) && $o[CURLOPT_SSL_VERIFYHOST] !== 0);

// certificado propio: CN y SAN «localhost»
$cnf = "$dir/openssl.cnf";
file_put_contents($cnf, "[req]\ndistinguished_name = dn\n[dn]\n[ext]\nbasicConstraints = critical,CA:TRUE\nkeyUsage = digitalSignature,keyEncipherment,keyCertSign\nsubjectAltName = DNS:localhost\n");
$key = openssl_pkey_new(array('private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA, 'config' => $cnf));
$csr = openssl_csr_new(array('commonName' => 'localhost'), $key, array('config' => $cnf, 'digest_alg' => 'sha256'));
$crt = openssl_csr_sign($csr, null, $key, 2, array('config' => $cnf, 'x509_extensions' => 'ext', 'digest_alg' => 'sha256'));
openssl_x509_export($crt, $crtPem);
openssl_pkey_export($key, $keyPem, null, array('config' => $cnf));
file_put_contents("$dir/server.pem", $crtPem.$keyPem);
file_put_contents("$dir/ca.pem", $crtPem);

// servidor HTTPS local: un proceso PHP que atiende peticiones una por una y registra cada una
file_put_contents("$dir/server.php", '<?php
$dir = $argv[1];
$ctx = stream_context_create(array("ssl" => array("local_cert" => "$dir/server.pem", "verify_peer" => false)));
$srv = stream_socket_server("tls://127.0.0.1:0", $en, $es, STREAM_SERVER_BIND | STREAM_SERVER_LISTEN, $ctx);
file_put_contents("$dir/port.tmp", parse_url("tcp://".stream_socket_get_name($srv, false), PHP_URL_PORT));
rename("$dir/port.tmp", "$dir/port");
$n = 0;
while (!file_exists("$dir/stop")) {
	$c = @stream_socket_accept($srv, 1);
	if (!$c) { continue; }
	stream_set_timeout($c, 5);
	$req = "";
	while (strpos($req, "\r\n\r\n") === false && !feof($c)) { $l = fgets($c); if ($l === false) break; $req .= $l; }
	if (preg_match("/content-length: *(\d+)/i", $req, $m) && $m[1] > 0) { $req .= fread($c, (int)$m[1]); }
	file_put_contents("$dir/req.".(++$n), $req);
	$path = explode(" ", $req)[1] ?? "/";
	if (strpos($path, "/slow") === 0) { sleep(3); }
	if (strpos($path, "/redirect") === 0) {
		fwrite($c, "HTTP/1.1 302 Found\r\nLocation: http://127.0.0.1:1/ok\r\nContent-Length: 0\r\nConnection: close\r\n\r\n");
	} else {
		$body = strpos($path, "/big") === 0 ? str_repeat("\x00\x01", 600000) : "\x01\x00\x02\x00";
		fwrite($c, "HTTP/1.1 200 OK\r\nContent-Type: audio/pcm\r\nContent-Length: ".strlen($body)."\r\nConnection: close\r\n\r\n".$body);
	}
	fclose($c);
}
');
$proc = proc_open(array(PHP_BINARY, "$dir/server.php", $dir), array(0 => array('file', '/dev/null', 'r'), 1 => array('file', "$dir/server.out", 'w'), 2 => array('file', "$dir/server.out", 'a')), $pipes);
register_shutdown_function(function () use ($dir, $proc) { @touch("$dir/stop"); proc_terminate($proc); proc_close($proc); });
for ($i = 0; $i < 100 && !is_file("$dir/port"); $i++) { usleep(50000); }
$port = (int)@file_get_contents("$dir/port");
check('the local HTTPS server started', $port > 0, (string)@file_get_contents("$dir/server.out"));
function requests() { global $dir; return count(glob("$dir/req.*")); }
function attempt(TtsPromptsHttpTransport $t, $url, $headers = array(), $body = null)
{
	try {
		return $t->request($body === null ? 'GET' : 'POST', $url, $headers, $body);
	} catch (TtsPromptsError $e) {
		return $e;
	}
}

$secret = 'sk_'.bin2hex(random_bytes(12));
$r = attempt(new TtsPromptsCurlTransport(10), "https://localhost:$port/ok");
check('a certificate from an unknown CA is refused (cloud_tls)', $r instanceof TtsPromptsError && $r->kind === 'cloud_tls', is_object($r) && method_exists($r, 'getMessage') ? $r->getMessage() : json_encode($r));
$r = attempt(new TtsPromptsCurlTransport(10, TtsPromptsCurlTransport::MAX_BYTES, "$dir/ca.pem"), "https://127.0.0.1:$port/ok");
check('a certificate for another host name is refused (cloud_tls)', $r instanceof TtsPromptsError && $r->kind === 'cloud_tls', $r instanceof TtsPromptsError ? $r->getMessage() : json_encode($r));
$trusted = new TtsPromptsCurlTransport(10, TtsPromptsCurlTransport::MAX_BYTES, "$dir/ca.pem");
$r = attempt($trusted, "https://localhost:$port/v1/text-to-speech/abc?output_format=pcm_16000", array('xi-api-key: '.$secret, 'Content-Type: application/json'), '{"text":"Hola"}');
check('with the trusted CA the request succeeds', is_array($r) && $r['status'] === 200 && $r['body'] === "\x01\x00\x02\x00" && $r['content_type'] === 'audio/pcm', $r instanceof TtsPromptsError ? $r->getMessage() : '');
$posts = array_values(array_filter(array_map('file_get_contents', glob("$dir/req.*")), function ($q) { return strpos($q, 'POST ') === 0; }));
$req = (string)end($posts);
check('the server got one POST with the JSON body', count($posts) === 1 && strpos($req, 'POST /v1/text-to-speech/abc?output_format=pcm_16000 HTTP/1.1') === 0 && substr($req, -15) === '{"text":"Hola"}', $req);
check('the key travels in the xi-api-key header', stripos($req, "\r\nxi-api-key: $secret\r\n") !== false);
check('the key is not in the request line', strpos(strtok($req, "\r\n"), $secret) === false);

$n = requests();
$r = attempt($trusted, "https://localhost:$port/redirect");
check('a redirect is returned as is, not followed', is_array($r) && $r['status'] === 302 && requests() === $n + 1, json_encode($r));
$r = attempt(new TtsPromptsCurlTransport(10, 1048576, "$dir/ca.pem"), "https://localhost:$port/big");
check('an answer over the size limit is cut (cloud_too_large)', $r instanceof TtsPromptsError && $r->kind === 'cloud_too_large', is_array($r) ? strlen($r['body']) : '');
$start = microtime(true);
$r = attempt(new TtsPromptsCurlTransport(1, TtsPromptsCurlTransport::MAX_BYTES, "$dir/ca.pem"), "https://localhost:$port/slow");
check('a slow server times out (cloud_timeout)', $r instanceof TtsPromptsError && $r->kind === 'cloud_timeout' && microtime(true) - $start < 2.5, $r instanceof TtsPromptsError ? $r->getMessage() : json_encode($r));
$closed = stream_socket_server('tcp://127.0.0.1:0');
$closedPort = parse_url('tcp://'.stream_socket_get_name($closed, false), PHP_URL_PORT);
fclose($closed);
$r = attempt($trusted, "https://localhost:$closedPort/ok");
check('a closed port is cloud_connect', $r instanceof TtsPromptsError && $r->kind === 'cloud_connect', $r instanceof TtsPromptsError ? $r->getMessage() : json_encode($r));
$n = requests();
$r = attempt($trusted, "http://localhost:$port/ok");
check('an http:// address is refused without connecting (cloud_bad_url)', $r instanceof TtsPromptsError && $r->kind === 'cloud_bad_url' && requests() === $n);
check('errors never carry the key', strpos(print_r($r, true), $secret) === false);
finish();
