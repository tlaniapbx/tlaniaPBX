<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Prueba del límite de tiempo de OpenCNAM con un DNS lento (sin red):
 * - El AGI cidlookup/agi-bin/tlaniapbx-opencnam-lookup.php y la fuente de Superfecta
 *   superfecta/sources/source-OpenCNAM.module prometen 3 s como máximo. Con el resolvedor de
 *   hilos de libcurl, al agotarse el tiempo curl esperaba a que getaddrinfo() terminara, de
 *   modo que un DNS de 5 s retenía la llamada 5 s. Con CURLOPT_QUICK_EXIT el hilo se abandona.
 * - Se compila una biblioteca que sustituye getaddrinfo() para los nombres *.invalid: tarda
 *   SLOWDNS_SECONDS (5) y falla. Se carga con LD_PRELOAD junto con libcurl (PHP carga sus
 *   extensiones con RTLD_DEEPBIND, por lo que libcurl debe estar ya cargada para usar el
 *   sustituto). Cada consulta corre en un proceso PHP aparte y se mide hasta que termina.
 * - Se exige: el proceso termina en 3.5 s o menos, la llamada sigue sin nombre asignado
 *   (conserva el CID original) y queda una línea de log.
 * Sin compilador C o si el sustituto no llega a usarse, la prueba se omite (SKIP).
 * Ejecutar: php framework/tests/opencnam_timeout_test.php  (exit 1 ante cualquier fallo)
 */
error_reporting(E_ALL);
$repo = dirname(__DIR__, 2);

$failures = 0;
function check($name, $ok, $detail = '') {
	global $failures;
	echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
	if (!$ok) {
		$failures++;
	}
}

function skip($why) {
	echo "SKIP: $why\n";
	exit(0);
}

if (!function_exists('curl_init') || !function_exists('proc_open')) {
	skip('the curl extension or proc_open is not available');
}
if (PHP_OS_FAMILY !== 'Linux') {
	skip('LD_PRELOAD is only used on Linux');
}
$cc = trim((string) shell_exec('command -v cc 2>/dev/null || command -v gcc 2>/dev/null'));
if ($cc === '') {
	skip('no C compiler to build the slow resolver');
}
// ruta de la libcurl que usa esta extensión curl
$libcurl = '';
foreach (file('/proc/self/maps') as $line) {
	if (preg_match('#\s(/\S*/libcurl[^/\s]*\.so[^/\s]*)$#', trim($line), $m)) {
		$libcurl = $m[1];
		break;
	}
}
if ($libcurl === '') {
	skip('cannot find the libcurl loaded by PHP');
}

$tmp = rtrim(sys_get_temp_dir(), '/').'/opencnam_timeout_test_'.getmypid();
@mkdir($tmp, 0700, true);
register_shutdown_function(function () use ($tmp) {
	foreach (glob($tmp.'/*') as $f) {
		@unlink($f);
	}
	@rmdir($tmp);
});

file_put_contents($tmp.'/slowdns.c', <<<'C'
#define _GNU_SOURCE
#include <dlfcn.h>
#include <netdb.h>
#include <stdlib.h>
#include <string.h>
#include <fcntl.h>
#include <unistd.h>
typedef int (*gai_fn)(const char *, const char *, const struct addrinfo *, struct addrinfo **);
int getaddrinfo(const char *node, const char *service, const struct addrinfo *hints, struct addrinfo **res) {
	size_t n = node ? strlen(node) : 0;
	if (n > 8 && strcmp(node + n - 8, ".invalid") == 0) {
		const char *mark = getenv("SLOWDNS_MARK");
		const char *secs = getenv("SLOWDNS_SECONDS");
		if (mark) { int fd = open(mark, O_WRONLY | O_CREAT, 0600); if (fd >= 0) close(fd); }
		sleep(secs ? (unsigned) atoi(secs) : 5);
		return EAI_AGAIN;
	}
	return ((gai_fn) dlsym(RTLD_NEXT, "getaddrinfo"))(node, service, hints, res);
}
C
);
exec(escapeshellarg($cc).' -shared -fPIC -o '.escapeshellarg($tmp.'/slowdns.so').' '.escapeshellarg($tmp.'/slowdns.c').' -ldl 2>&1', $out, $rc);
if ($rc !== 0) {
	skip('the slow resolver does not compile: '.implode(' ', $out));
}

/*
 * Ejecuta $code en un PHP aparte con el DNS lento. Devuelve array(segundos, salida completa,
 * ¿se usó el sustituto?, JSON de la salida estándar).
 */
function run_slow($code) {
	global $tmp, $libcurl, $repo;
	$script = $tmp.'/child.php';
	$mark = $tmp.'/mark';
	@unlink($mark);
	file_put_contents($script, "<?php\nerror_reporting(E_ALL);\n\$repo = ".var_export($repo, true).";\n\$tmp = ".var_export($tmp, true).";\n".$code);
	$env = array('PATH' => (string) getenv('PATH'), 'LD_PRELOAD' => $tmp.'/slowdns.so '.$libcurl,
		'SLOWDNS_SECONDS' => '5', 'SLOWDNS_MARK' => $mark);
	$start = microtime(true);
	$proc = proc_open(array(PHP_BINARY, $script), array(1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes, null, $env);
	$output = stream_get_contents($pipes[1]);
	$errors = stream_get_contents($pipes[2]);
	fclose($pipes[1]);
	fclose($pipes[2]);
	proc_close($proc);
	return array(microtime(true) - $start, trim($output.$errors), file_exists($mark), json_decode(trim($output), true));
}

/* ---- 1. AGI de cidlookup ------------------------------------------------- */

$agi_child = <<<'PHP'
require $repo.'/framework/amp_conf/htdocs/admin/libraries/db_host_dsn.php';
require $repo.'/framework/amp_conf/agi-bin/tlaniapbx-mysql-lookup.php';
require $repo.'/cidlookup/agi-bin/tlaniapbx-opencnam-lookup.php';
class FakeResult {
	public function fetch_assoc() { return array('cidlookup_id' => '5', 'sourcetype' => 'opencnam', 'opencnam_account_sid' => 'test-sid-not-real', 'opencnam_auth_token' => 'test-token-not-real'); }
	public function free() { }
}
class FakeLink {
	public $error = '';
	public function query($q) { return new FakeResult(); }
	public function close() { }
}
class FakeAgi {
	public $vars = array();
	public $log = array();
	public function get_full_variable($e) { return base64_encode('5551234567'); }
	public function set_variable($n, $v) { $this->vars[$n] = $v; }
	public function verbose($m, $l = 1) { $this->log[] = $m; }
}
$conf = $tmp.'/amportal.conf';
file_put_contents($conf, "AMPDBENGINE=mysql\nAMPWEBROOT=/var/www/html\nAMPDBNAME=asterisk\nAMPDBUSER=asteriskuser\nAMPDBPASS=dbpass\nAMPDBHOST=localhost\n");
$agi = new FakeAgi();
// el HTTP real, con el nombre del servicio cambiado por uno .invalid que resuelve el DNS lento
$http = function ($url, $c, $t) {
	return tlaniapbx_opencnam_http_get(str_replace('://api.opencnam.com/', '://api.opencnam.invalid/', $url), $c, $t);
};
tlaniapbx_opencnam_run(array('5', 'CALLERID(name)'), $agi, $conf, function ($p) { return new FakeLink(); }, $http);
unlink($conf);
echo json_encode(array('vars' => $agi->vars, 'log' => $agi->log));
PHP;

list($secs, $out, $used, $res) = run_slow($agi_child);
if (!$used) {
	skip('LD_PRELOAD did not reach the curl resolver; output: '.trim($out));
}
check(sprintf('AGI with a 5 s DNS ends within 3.5 s (took %.2f s)', $secs), $secs <= 3.5, $out);
check('AGI keeps the original caller ID (no variable set)', is_array($res) && $res['vars'] === array(), $out);
check('AGI logs one line for the failed lookup', is_array($res) && count($res['log']) === 1
	&& strpos($res['log'][0], 'request failed') !== false && strpos($res['log'][0], 'test-token-not-real') === false, $out);

/* ---- 2. Fuente OpenCNAM de Superfecta ------------------------------------ */

$sf_child = <<<'PHP'
require $repo.'/superfecta/includes/superfecta_base.php';
require $repo.'/superfecta/sources/source-OpenCNAM.module';
$src = new OpenCNAM();
$r = $src->opencnam_http_get('https://api.opencnam.invalid/v3/phone/5551234567?format=pbx');
echo json_encode(array('result' => $r));
PHP;

list($secs, $out, $used, $res) = run_slow($sf_child);
check('Superfecta source reaches the slow resolver', $used, $out);
check(sprintf('Superfecta source with a 5 s DNS ends within 3.5 s (took %.2f s)', $secs), $secs <= 3.5, $out);
check('Superfecta source returns an error and no name', is_array($res) && is_string($res['result'])
	&& strpos($res['result'], 'request failed') !== false, $out);

echo $failures === 0 ? "PASS: all opencnam timeout checks\n" : "FAIL: $failures check(s)\n";
exit($failures === 0 ? 0 : 1);
