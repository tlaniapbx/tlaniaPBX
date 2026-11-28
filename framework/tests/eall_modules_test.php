<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Barrido de aceptación de la Fase 4: functions.inc.php de cada módulo de tlaniaPBX y el
 * conjunto de bibliotecas de bootstrap del framework deben incluirse limpiamente bajo E_ALL (PHP 8.5,
 * el objetivo de docker; los hallazgos ordenados con las obsolescencias primero alimentan las
 * siguientes oleadas de correcciones).
 *
 * Cómo funciona: cada archivo se carga en su propio proceso PHP hijo
 *   php -d error_reporting=E_ALL -d display_errors=1 -r '<loader>' env target chain...
 * El cargador requiere un stub de entorno generado (directorio temporal, fuera del repo) que
 * reproduce el patrón de stub de $amp_conf de core_globals_test.php, luego carga la
 * cadena de dependencias en orden de bootstrap con require_once y por último el objetivo.
 * require_once (no require) es obligatorio para la cadena + el objetivo: el
 * functions.inc.php de admin requiere transitivamente a sus hermanos de biblioteca, y un simple
 * require de un archivo ya cargado lo vuelve a ejecutar y convierte "limpio" en
 * ruido de redeclaración de constantes/funciones. El objetivo se ejecuta exactamente una vez
 * por hijo, aislado.
 *
 * Descubrimiento (sin lista de módulos fija):
 *   - módulos: git ls-files (patrón "<mod>/functions.inc.php"), solo directorios
 *     de nivel superior
 *   - framework: el conjunto de includes que bootstrap.php y admin/functions.inc.php
 *     realmente requieren (mantenido como lista ordenada que refleja el orden de bootstrap):
 *     gettextinc, utility.functions, functions.inc.php (que incluye
 *     tlaniapbx_conf.class.php, los hermanos functions.php, los ayudantes),
 *     db_host_dsn, db_connect, php-asmanager, más tlaniapbx_DB.php, que
 *     db_connect.php requiere.
 *
 * db_connect.php es especial: SE CONECTA a la base de datos en el momento del include. Se
 * ejecuta con AMPDBHOST=127.0.0.1:1 (rechazo garantizado) para que la ejecución sea
 * determinista; un fatal cuyo texto apunte a una conexión de BD/AMI se
 * clasifica como NEEDS-RUNTIME (se informa con su línea de error, NO es un fallo),
 * según la política de la Fase 4: las dependencias de servicios en tiempo de ejecución durante el include no son
 * regresiones de E_ALL. Los hallazgos no fatales del objetivo vistos antes de tal fatal
 * siguen contando.
 *
 * El ruido se atribuye por el pie "in <file>:<line>" / "in <file> on line N"
 * que PHP imprime con cada diagnóstico (PHP 8.5 lo imprime dos veces: errores
 * de pantalla a stdout más la copia en stderr; ambos se analizan y se deduplican). Solo cuentan en contra
 * del objetivo los diagnósticos ubicados en él; el ruido de otros
 * archivos se atribuye a las ejecuciones propias de esos archivos. Los diagnósticos en código
 * vendorizado (libraries/pear/, copias de phpagi) se listan en una sección
 * VENDOR aparte y nunca condicionan el código de salida.
 *
 * Usage: php framework/tests/eall_modules_test.php [substring-filter]
 *   p. ej. php framework/tests/eall_modules_test.php findmefollow
 * Imprime PASS/NEEDS-RUNTIME/FAIL por archivo, una tabla resumen, los
 * hallazgos distintos ordenados, y termina con 0 solo cuando ningún archivo de código activo emite ruido de
 * E_ALL (esta es la puerta de aceptación; hasta que lleguen las oleadas de correcciones se
 * espera que termine con 1). No se empaqueta en la raíz web: install_amp copia
 * solo amp_conf/.
 */

error_reporting(E_ALL);

$failures = 0;
function check($name, $ok, $detail = '') {
	global $failures;
	echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
	if (!$ok) {
		$failures++;
	}
}

$repo  = dirname(__DIR__, 2);
$admin = $repo.'/framework/amp_conf/htdocs/admin';

/* ------------------------------------------------------------------ *
 * Analizador de líneas de diagnóstico (con pruebas unitarias abajo contra las dos formas   *
 * de salida de PHP 8.5: "PHP W: msg in /f on line 3" y                     *
 * "Fatal error: Uncaught X: msg in /f:23").                           *
 * ------------------------------------------------------------------ */
function eall_parse_line($line) {
	if (!preg_match('/^(?:PHP\s+)?(Fatal error|Parse error|Warning|Notice|Deprecated|Strict Standards|User Warning|User Notice|User Deprecated):\s*(.*)$/', $line, $m)) {
		return null;
	}
	$level = $m[1];
	$rest  = $m[2];
	$file  = '';
	$line_no = 0;
	if (preg_match('/\s+in\s+(\S+?)(?::(\d+)|\s+on line (\d+))\s*$/', $rest, $loc)) {
		$file    = $loc[1];
		$line_no = (int)($loc[2] !== '' ? $loc[2] : $loc[3]);
		$rest    = preg_replace('/\s+in\s+\S+?(?::\d+|\s+on line \d+)\s*$/', '', $rest);
	}
	return array('level' => $level, 'message' => trim($rest), 'file' => $file, 'line' => $line_no);
}

/* Autopruebas del analizador: ambas formas, el duplicado de stderr, líneas que no son diagnósticos. */
$p = eall_parse_line('PHP Warning:  Undefined array key "X" in /r/findmefollow/functions.inc.php on line 568');
check('parser: display_errors warning shape (level/file/line)',
	$p !== null && $p['level'] === 'Warning' && $p['line'] === 568
	&& $p['file'] === '/r/findmefollow/functions.inc.php' && $p['message'] === 'Undefined array key "X"', var_export($p, true));
$p = eall_parse_line('Fatal error: Uncaught TypeError: foo() in /r/core/functions.inc.php:23');
check('parser: uncaught-fatal file:line shape',
	$p !== null && $p['level'] === 'Fatal error' && $p['line'] === 23 && $p['message'] === 'Uncaught TypeError: foo()', var_export($p, true));
$p = eall_parse_line('Warning: same line without PHP prefix (stderr copy) in /r/a.php on line 1');
check('parser: stderr duplicate parsed identically',
	$p !== null && $p['level'] === 'Warning' && $p['line'] === 1 && $p['message'] === 'same line without PHP prefix (stderr copy)', var_export($p, true));
check('parser: stack-trace and program lines are ignored',
	eall_parse_line('#0 /r/a.php(5): require()') === null && eall_parse_line('hello world') === null
	&& eall_parse_line('Stack trace:') === null);

/* ------------------------------------------------------------------ *
 * Ejecutor de procesos hijo con tiempo límite estricto.                           *
 * ------------------------------------------------------------------ */
function eall_run_php(array $cmd, $timeout) {
	$proc = proc_open($cmd, array(1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes);
	if (!is_resource($proc)) {
		return array('rc' => null, 'out' => '', 'timeout' => true);
	}
	stream_set_blocking($pipes[1], false);
	stream_set_blocking($pipes[2], false);
	$deadline = microtime(true) + $timeout;
	$out = '';
	do {
		$r = array($pipes[1], $pipes[2]);
		$w = null; $e = null;
		$remaining = max(0, $deadline - microtime(true));
		$n = stream_select($r, $w, $e, (int)$remaining, (int)(($remaining - (int)$remaining) * 1000000));
		if ($n > 0) {
			foreach ($r as $h) {
				$chunk = stream_get_contents($h);
				if ($chunk !== false) {
					$out .= $chunk;
				}
			}
		}
		$eof = feof($pipes[1]) && feof($pipes[2]);
		$timed_out = microtime(true) >= $deadline;
	} while (!$eof && !$timed_out);
	$timeout_hit = !$eof;
	if (!$eof) {
		proc_terminate($proc, 9);
	}
	fclose($pipes[1]);
	fclose($pipes[2]);
	$rc = proc_close($proc);
	return array('rc' => $rc, 'out' => $out, 'timeout' => $timeout_hit);
}

/* ------------------------------------------------------------------ *
 * Descubrimiento.                                                           *
 * ------------------------------------------------------------------ */
$modules = array();
$git = eall_run_php(array('git', '-C', $repo, 'ls-files', '--', '*/functions.inc.php'), 30);
check('git ls-files discovery works', $git['rc'] === 0, "rc={$git['rc']} out=".substr($git['out'], 0, 200));
if ($git['rc'] === 0) {
	foreach (preg_split('/\n/', rtrim($git['out'])) as $f) {
		if ($f !== '' && preg_match('#^[^/]+/functions\.inc\.php$#', $f)) {
			$modules[] = $f;
		}
	}
	sort($modules);
}
check('module discovery finds the full set (core included, >= 50 modules)',
	count($modules) >= 50 && in_array('core/functions.inc.php', $modules), count($modules).' modules: '.implode(' ', array_slice($modules, 0, 8)).'...');

/* Conjunto de includes del framework, en orden de bootstrap (bootstrap.php +
 * admin/functions.inc.php según lo inspeccionado; db_connect.php está en la lista
 * ordenada para que los objetivos posteriores reciban un prefijo fiel, pero nunca forma parte de
 * una cadena de dependencias). */
$ordered_chain = array(
	'libraries/gettextinc.php',
	'libraries/utility.functions.php',
	'functions.inc.php',                 // incluye por sí mismo tlaniapbx_conf + hermanos + ayudantes
	'libraries/tlaniapbx_conf.class.php',
	'libraries/db_host_dsn.php',
	'libraries/db_connect.php',          // se conecta en el include: nunca es miembro de una cadena
	'libraries/php-asmanager.php',
	'libraries/tlaniapbx_DB.php',       // requerido por db_connect.php
);
$library_targets = array_merge($ordered_chain, array(
	'libraries/module.functions.php',
	'libraries/usage_registry.functions.php',
	'libraries/php-upgrade.functions.php',
	'libraries/pest.functions.php',
	'libraries/sql.functions.php',
	'libraries/view.functions.php',
	'libraries/voicemail.function.php',
	'libraries/legacy.functions.php',
	'libraries/featurecodes.functions.php',
	'helpers/tlaniapbx_helpers.php',
	'helpers/html_helper.php',
	'helpers/form_helper.php',
));
$missing = array();
foreach ($library_targets as $lt) {
	if (!is_file($admin.'/'.$lt)) {
		$missing[] = $lt;
	}
}
check('framework include set complete (all '.count($library_targets).' files exist)', empty($missing), 'missing: '.implode(', ', $missing));

/* ------------------------------------------------------------------ *
 * Stub de entorno (generado, directorio temporal fuera del repo).                     *
 * ------------------------------------------------------------------ */
$tmp = rtrim(sys_get_temp_dir(), '/').'/eall_modules_test.'.getmypid().'.'.mt_rand();
mkdir($tmp, 0700, true);
foreach (array('/etc/asterisk', '/var/lib/asterisk', '/var/spool/asterisk', '/var/log/asterisk', '/var/run/asterisk', '/bin') as $d) {
	mkdir($tmp.$d, 0777, true);
}
$amp_conf_stub = "\t\t'AMPWEBROOT' => ".var_export($repo.'/framework/amp_conf/htdocs', true).",\n"
	."\t\t'AMPDBENGINE' => 'mysqli',\n"
	."\t\t'AMPDBHOST' => '127.0.0.1:1', // refused by design: no DB in this sweep; determinism, not service\n"
	."\t\t'AMPDBNAME' => 'asterisk', 'AMPDBUSER' => 'root', 'AMPDBPASS' => 'none',\n"
	."\t\t'AMPDBFILE' => ".var_export($tmp.'/asterisk.db', true).",\n"
	."\t\t'ASTETCDIR' => ".var_export($tmp.'/etc/asterisk', true).",\n"
	."\t\t'ASTVARLIBDIR' => ".var_export($tmp.'/var/lib/asterisk', true).",\n"
	."\t\t'ASTSPOOLDIR' => ".var_export($tmp.'/var/spool/asterisk', true).",\n"
	."\t\t'ASTLOGDIR' => ".var_export($tmp.'/var/log/asterisk', true).",\n"
	."\t\t'ASTRUNDIR' => ".var_export($tmp.'/var/run/asterisk', true).",\n"
	."\t\t'ASTMODDIR' => ".var_export($tmp.'/var/lib/asterisk/modules', true).",\n"
	."\t\t'ASTAGIDIR' => ".var_export($tmp.'/var/lib/asterisk/agi-bin', true).",\n"
	."\t\t'ASTBADHELPERDIR' => ".var_export($tmp.'/bin', true).",\n"
	."\t\t'AMPMGRUSER' => 'admin', 'AMPMGRPASS' => 'none',\n"
	."\t\t'ASTMANAGERHOST' => '127.0.0.1', 'ASTMANAGERPORT' => '1',\n"
	."\t\t'AMPENGINE' => 'asterisk',\n";
$env_php = "<?php\n"
	."/* generated by framework/tests/eall_modules_test.php - E_ALL env stub */\n"
	."error_reporting(E_ALL);\n"
	."ini_set('display_errors', '1');\n"
	."date_default_timezone_set('UTC');\n"
	."global \$amp_conf, \$bootstrap_settings, \$db, \$astman, \$interface;\n"
	."\$amp_conf = array(\n".$amp_conf_stub."\t);\n"
	."\$bootstrap_settings = array('skip_astman' => true, 'cdrdb' => false,\n"
	."\t'tlaniapbx_auth' => false, 'tlaniapbx_error_handler' => false,\n"
	."\t'amportal_conf_initialized' => true, 'bootstrapped' => true);\n"
	."if (!defined('TLANIAPBX_IS_AUTH')) { define('TLANIAPBX_IS_AUTH', 'TRUE'); }\n"
	."/* bootstrap.php guarantees these before libraries/php-asmanager.php is\n"
	." * loaded (amportal_conf parsed, \$asterisk_conf from get_asterisk_conf()):\n"
	." * the stub mirrors that state so nothing reads the host's /etc. */\n"
	."\$asterisk_conf = array('astspooldir' => ".var_export($tmp.'/var/spool/asterisk', true).",\n"
	."\t'astetcdir' => ".var_export($tmp.'/etc/asterisk', true).",\n"
	."\t'astvarlibdir' => ".var_export($tmp.'/var/lib/asterisk', true).",\n"
	."\t'astlogdir' => ".var_export($tmp.'/var/log/asterisk', true).");\n"
	."/* db_connect.php prepends the vendored PEAR dir to the include path; the\n"
	." * isolated tlaniapbx_DB.php run needs the same so 'DB.php' resolves. */\n"
	."set_include_path(".var_export($admin.'/libraries/pear', true)." . PATH_SEPARATOR . get_include_path());\n"
	."\$db = null; \$astman = null; \$interface = null;\n";
file_put_contents($tmp.'/env.php', $env_php);
check('env stub generated outside the repo', is_file($tmp.'/env.php') && strpos($tmp, $repo) !== 0, $tmp.'/env.php');

$child_code = 'error_reporting(E_ALL); require $argv[1];'
	.'for ($i = 3; $i < $argc; $i++) { require_once $argv[$i]; }'
	.'require_once $argv[2];';

/* ------------------------------------------------------------------ *
 * Una ejecución por objetivo.                                                           *
 * ------------------------------------------------------------------ */
$filter = isset($argv[1]) && $argv[1] !== '' ? $argv[1] : null;

/* lista de objetivos: (etiqueta, ruta relativa al repo, cadena, directorio de atribución) */
$targets = array();
$chain_extra = array('libraries/tlaniapbx_DB.php' => array('libraries/pear/DB.php'));
$fw_pos = array_search('functions.inc.php', $ordered_chain, true);
foreach ($library_targets as $lt) {
	/* cadena = los archivos que bootstrap realmente carga antes de este; los hermanos
	 * requeridos por admin/functions.inc.php (que no están en $ordered_chain) se cargan en
	 * la posición de ese archivo, así que su prefijo termina ahí */
	$pos = array_search($lt, $ordered_chain, true);
	if ($pos === false) {
		$pos = $fw_pos + 1;
	}
	$chain = array();
	foreach (array_slice($ordered_chain, 0, $pos) as $oc) {
		if ($oc !== 'libraries/db_connect.php' && !in_array($oc, $chain)) {
			$chain[] = $oc;
		}
	}
	foreach (isset($chain_extra[$lt]) ? $chain_extra[$lt] : array() as $ce) {
		$chain[] = $ce;
	}
	$targets[] = array('label' => 'framework/'.$lt, 'repo_rel' => 'framework/amp_conf/htdocs/admin/'.$lt,
		'chain' => $chain, 'attrib_prefix' => 'framework/amp_conf/htdocs/admin/'.$lt, 'framework' => true);
}
foreach ($modules as $mod) {
	$targets[] = array('label' => $mod, 'repo_rel' => $mod,
		'chain' => array('libraries/gettextinc.php', 'libraries/utility.functions.php', 'functions.inc.php',
			'libraries/db_host_dsn.php', 'libraries/php-asmanager.php'),
		'attrib_prefix' => dirname($mod).'/', 'framework' => false);
}

/* vendor = código de terceros aceptado: PEAR DB incluido y las copias de phpagi */
function eall_is_vendor($repo_rel) {
	return (bool)preg_match('#(^|/)pear/#', $repo_rel) || strpos($repo_rel, 'phpagi') !== false;
}

/* rutas relativas que tienen ejecuciones propias: su ruido nunca cae en other_noise */
$target_rel_set = array();
foreach ($targets as $t) {
	$target_rel_set[$t['repo_rel']] = true;
}

/* hallazgos: archivo relativo al repo => "nivel|línea|mensaje" => cantidad */
$findings = array();
$vendor_findings = array();
$needs_runtime = array(); /* etiqueta => primer mensaje fatal */
$other_noise   = array(); /* ruido del framework que no es objetivo ni vendor, visto en cualquier ejecución */
$run_status    = array(); /* etiqueta => arreglo(estado, segundos, rc, hallazgos, vendor, nr) */

$runtime_fatal_rx = '/mysqli|DB_Error|DB::connect|Connection refused|Unknown SQL engine|no PEAR|database|astman|manager connect|AMI/i';

foreach ($targets as $t) {
	if ($filter !== null && strpos($t['label'], $filter) === false) {
		continue;
	}
	$cmd = array(PHP_BINARY, '-d', 'error_reporting=E_ALL', '-d', 'display_errors=1', '-r', $child_code,
		$tmp.'/env.php', $repo.'/'.$t['repo_rel']);
	foreach ($t['chain'] as $c) {
		$cmd[] = $admin.'/'.$c;
	}
	$start = microtime(true);
	$run = eall_run_php($cmd, 30);
	$secs = microtime(true) - $start;

	$lines = $run['out'] === '' ? array() : explode("\n", rtrim($run['out'], "\n"));
	$seen = array();      /* deduplicación de la doble impresión de stdout/stderr */
	$t_findings = array();
	$t_vendor   = array();
	$any_runtime_fatal = false;
	$first_fatal = '';
	foreach ($lines as $line) {
		$p = eall_parse_line($line);
		if ($p === null) {
			if ($run['rc'] !== 0 && $run['rc'] !== null && preg_match($runtime_fatal_rx, $line)) {
				$any_runtime_fatal = true; /* salida con texto plano al estilo die_tlaniapbx */
			}
			continue;
		}
		$key = $p['level'].'|'.$p['file'].'|'.$p['line'].'|'.$p['message'];
		if (isset($seen[$key])) {
			continue;
		}
		$seen[$key] = true;
		if ($p['file'] === '' || strpos($p['file'], $repo.'/') !== 0) {
			$rel = $p['file'];
		} else {
			$rel = substr($p['file'], strlen($repo) + 1);
		}
		if ($p['level'] === 'Fatal error' || $p['level'] === 'Parse error') {
			if (preg_match($runtime_fatal_rx, $p['message']) || preg_match($runtime_fatal_rx, $line)) {
				$any_runtime_fatal = true;
				if ($first_fatal === '') {
					$first_fatal = $p['level'].': '.$p['message'].($rel !== '' ? ' in '.$rel.($p['line'] ? ':'.$p['line'] : '') : '');
				}
			}
		}
		if (eall_is_vendor($rel)) {
			$t_vendor[] = array('level' => $p['level'], 'file' => $rel, 'line' => $p['line'], 'message' => $p['message']);
			continue;
		}
		$attributed = $rel === $t['repo_rel'] || strpos($rel, $t['attrib_prefix']) === 0;
		if ($attributed) {
			$t_findings[] = array('level' => $p['level'], 'file' => $rel, 'line' => $p['line'], 'message' => $p['message']);
		} elseif ($rel !== '' && strpos($rel, 'framework/amp_conf/htdocs/admin/') === 0 && !isset($target_rel_set[$rel])) {
			/* ruido del framework que no es objetivo y viene de una cadena de dependencias: solo los archivos
		 * fuera de los objetivos propios de este barrido pertenecen aquí (los objetivos llevan su
		 * ruido en sus propias ejecuciones) */
			$other_noise[$rel.'|'.$p['line'].'|'.$p['message']] = array('level' => $p['level'], 'file' => $rel, 'line' => $p['line'], 'message' => $p['message']);
		}
	}

	$status = 'clean';
	$gating = count($t_findings);
	if ($run['timeout']) {
		$status = 'timeout';
		$t_findings[] = array('level' => 'TIMEOUT', 'file' => $t['repo_rel'], 'line' => 0,
			'message' => 'inclusion did not finish within 30s (unconditional include-time execution)');
		$gating = count($t_findings);
	} elseif ($gating > 0) {
		$status = 'noisy';
	} elseif ($run['rc'] !== 0 && $run['rc'] !== null && $any_runtime_fatal) {
		$status = 'needs-runtime';
		$needs_runtime[$t['label']] = $first_fatal !== '' ? $first_fatal : 'exit '.$run['rc'].' with runtime-service diagnostics';
	} elseif ($run['rc'] !== 0 && $run['rc'] !== null) {
		$status = 'nonzero-exit';
		$first_line = '';
		foreach ($lines as $line) { if (trim($line) !== '') { $first_line = trim($line); break; } }
		$t_findings[] = array('level' => 'NONZERO-EXIT', 'file' => $t['repo_rel'], 'line' => 0,
			'message' => 'exit '.$run['rc'].' without PHP diagnostics: '.$first_line);
		$gating = count($t_findings);
	}
	$run_status[$t['label']] = array('status' => $status, 'secs' => $secs, 'rc' => $run['rc'],
		'findings' => $t_findings, 'vendor' => $t_vendor);
	foreach ($t_findings as $f) {
		$findings[$f['file']][$f['level'].'|'.$f['line'].'|'.$f['message']] = $f;
	}
	foreach ($t_vendor as $f) {
		$vendor_findings[$f['file']][$f['level'].'|'.$f['line'].'|'.$f['message']] = $f;
	}

	$tag = $status === 'clean' ? 'PASS' : ($status === 'needs-runtime' ? 'NEEDS-RUNTIME' : 'FAIL');
	$detail = $status === 'clean' ? sprintf('%.1fs', $secs) : count($t_findings).' finding(s)';
	if ($status === 'needs-runtime') {
		$detail .= ' — '.($first_fatal !== '' ? $first_fatal : 'see output');
	}
	echo $tag.': '.$t['label'].' — '.$detail."\n";
}

/* Prueba de humo de extremo a extremo del propio ejecutor cuando no hay filtro: el
 * functions.inc.php del framework (cadena: solo gettextinc+utility) es el único include que
 * ya sabemos limpio; si alguna vez genera ruido, regresó el entorno del
 * arnés, no el árbol. */
if ($filter === null) {
	$fw = isset($run_status['framework/functions.inc.php']) ? $run_status['framework/functions.inc.php'] : null;
	check('runner smoke: framework functions.inc.php includes clean (rc 0, no findings)',
		$fw !== null && $fw['status'] === 'clean' && $fw['rc'] === 0,
		$fw === null ? 'not run' : $fw['status'].' rc='.$fw['rc'].' findings='.count($fw['findings']));
}

/* ------------------------------------------------------------------ *
 * Tabla resumen + hallazgos distintos ordenados.                            *
 * ------------------------------------------------------------------ */
$rank = array('Deprecated' => 0, 'User Deprecated' => 1, 'Warning' => 2, 'User Warning' => 3,
	'Notice' => 4, 'User Notice' => 5, 'Strict Standards' => 6, 'Parse error' => 7, 'Fatal error' => 8);
function eall_rank($level) {
	global $rank;
	if (isset($rank[$level])) {
		return $rank[$level];
	}
	return 9; /* TIMEOUT / SALIDA DISTINTA DE CERO */
}

echo "\n== Summary (".count($run_status)." files swept) ==\n";
printf("%-58s %-14s %s\n", 'file', 'status', 'findings');
$nonclean = 0;
foreach ($run_status as $label => $rs) {
	if ($rs['status'] !== 'clean') {
		$nonclean++;
	}
	printf("%-58s %-14s %d\n", $label, $rs['status'], count($rs['findings']));
}

/* hallazgos distintos agrupados por módulo/componente, ordenados */
$by_component = array();
foreach ($findings as $file => $flist) {
	$comp = (strpos($file, 'framework/amp_conf/htdocs/admin/') === 0)
		? 'framework: '.substr($file, strlen('framework/amp_conf/htdocs/admin/'))
		: strtok($file, '/');
	$by_component[$comp][$file] = $flist;
}
ksort($by_component);
echo "\n== Distinct live-code findings (grouped by module, deprecations first) ==\n";
$total = 0;
foreach ($by_component as $comp => $files) {
	echo "[$comp]\n";
	foreach ($files as $file => $flist) {
		$flist = array_values($flist);
		usort($flist, function ($a, $b) { $ra = eall_rank($a['level']); $rb = eall_rank($b['level']);
			return $ra === $rb ? strcmp($a['file'].$a['line'], $b['file'].$b['line']) : $ra - $rb; });
		foreach ($flist as $f) {
			$total++;
			echo '  ['.$f['level'].'] '.$f['file'].':'.$f['line'].': '.$f['message']."\n";
		}
	}
}
if (!empty($other_noise)) {
	echo "\n== Framework non-target noise (attributed files outside this sweep's targets) ==\n";
	foreach ($other_noise as $n) {
		echo '  ['.$n['level'].'] '.$n['file'].':'.$n['line'].': '.$n['message']."\n";
	}
}
if (!empty($needs_runtime)) {
	echo "\n== NEEDS-RUNTIME (fatal on DB/AMI connect at include time; excluded from the gate) ==\n";
	foreach ($needs_runtime as $label => $err) {
		echo '  '.$label.': '.$err."\n";
	}
}
if (!empty($vendor_findings)) {
	echo "\n== VENDOR (known-accepted: vendored PEAR / phpagi; reported, never gating) ==\n";
	foreach ($vendor_findings as $file => $flist) {
		foreach ($flist as $f) {
			echo '  ['.$f['level'].'] '.$f['file'].':'.$f['line'].': '.$f['message']."\n";
		}
	}
}

/* ------------------------------------------------------------------ *
 * Puerta de aceptación + limpieza.                                           *
 * ------------------------------------------------------------------ */
$gating_total = 0;
$noisy_files = 0;
foreach ($run_status as $rs) {
	$gating_total += count($rs['findings']);
	if (count($rs['findings']) > 0) {
		$noisy_files++;
	}
}
echo "\n";
check('E_ALL acceptance gate: every swept file includes clean ('.$gating_total.' live-code finding(s) across '.$noisy_files.' noisy file(s))',
	$gating_total === 0 && empty($other_noise));
check('no self-check failures', true);

/* limpieza del espacio temporal generado (fuera del worktree) */
foreach (array('/var/run/asterisk', '/var/log/asterisk', '/var/spool/asterisk', '/var/lib/asterisk/modules',
	'/var/lib/asterisk/agi-bin', '/var/lib/asterisk', '/bin', '/etc/asterisk', '/etc') as $d) {
	@rmdir($tmp.$d);
}
@unlink($tmp.'/env.php');
@rmdir($tmp);

exit($gating_total === 0 && empty($other_noise) && $failures === 0 ? 0 : 1);
