<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Prueba de regresión de la migración TD-30 de los usos activos de SIPAddHeader en
 * los AGI de enrutamiento de llamadas hacia el mecanismo HASH(__SIPHEADERS)/func-apply-sipheaders.
 * SIPAddHeader es una aplicación exclusiva de chan_sip (chan_sip se eliminó en
 * Asterisk 21; la plataforma objetivo es Asterisk 24), por lo que las llamadas
 * antiguas de los AGI no hacían nada en PJSIP: las cabeceras Alert-Info / de estilo
 * de timbre nunca llegaban al INVITE saliente.
 *
 * Puntos de llamada migrados:
 *   core/agi-bin/dialparties.agi     ALERT_INFO -> set_alertinfo() y
 *                                     SIPADDHEADER -> set_sipheader(); ambos
 *                                     guardan ahora la cabecera en el hash
 *                                     SIPHEADERS heredado, y se añade un
 *                                     b(func-apply-sipheaders^s^1) protegido
 *                                     a las dialopts que el AGI empaqueta
 *                                     en ${ds}, porque el Dial(${ds}) de
 *                                     macro-dial (core/etc/extensions.conf)
 *                                     no tiene un hook previo al Dial propio.
 *   directory/agi-bin/directory.agi  alert_info -> set_alertinfo() (migrado
 *                                     a nivel de biblioteca; el punto de llamada
 *                                     no cambia). Su ruta de marcado salta a
 *                                     from-internal, cuyos Dial generados
 *                                     (macro-dial-one, macro-dialout-trunk)
 *                                     ya incluyen el hook previo al Dial.
 *   framework/amp_conf/agi-bin/phpagi.php + superfecta/agi/phpagi.php (gemelos):
 *                                     set_sipheader() emite
 *                                     Set(HASH(__SIPHEADERS,<h>)=<v>) mediante
 *                                     EXEC; set_alertinfo() lo envuelve; la
 *                                     exec_sipaddheader(), exclusiva de chan_sip,
 *                                     se conserva como legado (fijada por
 *                                     dead_api_removal_test.php).
 *
 * Lo que esta prueba PUEDE demostrar (a nivel de código fuente):
 *   - ningún punto de llamada activo invoca ya SIPAddHeader/exec_sipaddheader,
 *   - existen el almacén en hash, el añadido protegido de dialopts previo al Dial
 *     y los hooks del lado del generador,
 *   - las emisiones heredadas de chan_sip siguen tras core_chan_sip_available() y
 *     la emisión PJSIP (ruta de Asterisk 24) queda sin condición.
 *
 * Lo que esta prueba NO PUEDE demostrar sin una PBX real (requiere validación en laboratorio):
 *   - que PJSIP_HEADER coloque realmente la cabecera en el INVITE saliente y
 *     que el teléfono cambie su cadencia de timbre,
 *   - que la herencia de dos niveles de __SIPHEADERS sobreviva a cada salto de
 *     canal Local (tramos FMPR/FMGL de ringallv2, tramos de confirmación de grupos de timbre),
 *   - el comportamiento en tiempo de ejecución en un sistema con chan_sip cargado (Asterisk <= 20), donde
 *     func-apply-sipheaders recurre a SIPAddHeader,
 *   - el entrecomillado de argumentos de AGI EXEC / ida y vuelta de valores de cabecera con espacios.
 *
 * Uso: php framework/tests/agi_sipheaders_migration_test.php
 * Imprime una línea PASS/FAIL por cada aserción; termina con código 1 si alguna aserción falla.
 * No se empaqueta en la raíz web: install_amp copia solo amp_conf/.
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

/* Cuerpo fuente de una función/método con nombre (primera coincidencia; aquí no se espera una llave
 * de cierre anidada al nivel de indentación de la declaración). */
function fn_body($src, $func) {
	$m = array();
	if (!preg_match('/function\s+'.$func.'\s*\([^)]*\)\s*\{(.*?)\n[ \t]*\}/s', $src, $m)) {
		return false;
	}
	return $m[1];
}

$root = dirname(dirname(__DIR__));

/* 1. gemelos de phpagi: almacenamiento basado en hash, ayudante heredado conservado. */
foreach (array(
	__DIR__.'/../amp_conf/agi-bin/phpagi.php' => 'framework/amp_conf/agi-bin/phpagi.php',
	$root.'/superfecta/agi/phpagi.php' => 'superfecta/agi/phpagi.php',
) as $path => $label) {
	$src = @file_get_contents($path);
	if ($src === false) {
		check("phpagi copy readable: $label", false, "cannot read $path");
		continue;
	}
	$body = fn_body($src, 'set_sipheader');
	check("set_sipheader() declared in $label", $body !== false);
	check("set_sipheader() stores HASH(__SIPHEADERS,...) via EXEC Set in $label",
		$body !== false && strpos($body, 'HASH(__SIPHEADERS,') !== false && strpos($body, "exec('Set'") !== false);

	$alert = fn_body($src, 'set_alertinfo');
	check("set_alertinfo() routes through set_sipheader() in $label",
		$alert !== false && strpos($alert, 'set_sipheader(') !== false);
	check("set_alertinfo() no longer calls exec_sipaddheader() in $label",
		$alert !== false && strpos($alert, 'exec_sipaddheader') === false);

	$pos = strpos($src, 'function exec_sipaddheader(');
	check("legacy exec_sipaddheader() kept (chan_sip-only API) in $label", $pos !== false);
	$legacy = fn_body($src, 'exec_sipaddheader');
	check("legacy exec_sipaddheader() still emits SIPAddHeader (chan_sip behavior unchanged) in $label",
		$legacy !== false && strpos($legacy, 'SIPAddHeader') !== false);
	check("exec_sipaddheader() documented chan_sip-only in $label",
		$pos !== false && stripos(substr($src, max(0, $pos - 500), 500), 'chan_sip') !== false);
}

/* 2. dialparties.agi: puntos de llamada migrados, hook previo al Dial añadido. */
$dp = @file_get_contents($root.'/core/agi-bin/dialparties.agi');
if ($dp === false) {
	check('dialparties.agi readable', false, 'cannot read '.$root.'/core/agi-bin/dialparties.agi');
	exit(1);
}
check('dialparties.agi no longer calls exec_sipaddheader()',
	strpos($dp, '->exec_sipaddheader(') === false);
check('dialparties.agi routes SIPADDHEADER through set_sipheader()',
	strpos($dp, '->set_sipheader(') !== false);
check('dialparties.agi still passes ALERT_INFO through set_alertinfo() (hash-based since TD-30)',
	strpos($dp, '->set_alertinfo(') !== false);
check('dialparties.agi contains no raw SIPAddHeader invocation',
	strpos($dp, "exec('SIPAddHeader'") === false);
check('dialparties.agi appends the func-apply-sipheaders pre-dial hook to the dialopts packed into ${ds}',
	strpos($dp, 'b(func-apply-sipheaders^s^1)') !== false);
check('dialparties.agi guards the append against an already-present b() option (no double application)',
	strpos($dp, 'strpos($dialopts,"b(func-apply-sipheaders")') !== false);

/* 3. directory.agi: sin ruta directa a SIPAddHeader; alert_info pasa por el
 *    ayudante migrado de la biblioteca. */
$dsrc = @file_get_contents($root.'/directory/agi-bin/directory.agi');
check('directory.agi readable', $dsrc !== false);
if ($dsrc !== false) {
	check('directory.agi has no direct SIPAddHeader/exec_sipaddheader call',
		strpos($dsrc, 'exec_sipaddheader') === false && strpos($dsrc, 'SIPAddHeader') === false);
	check('directory.agi still calls set_alertinfo() (hash-based through phpagi)',
		strpos($dsrc, 'set_alertinfo(') !== false);
}

/* 4. Disponibilidad del hook posterior y condicionamiento de chan_sip (evidencia estática del
 *    generador de dialplan; core/functions.inc.php no se modifica). */
$core = @file_get_contents($root.'/core/functions.inc.php');
check('core/functions.inc.php readable', $core !== false);
if ($core !== false) {
	check('generator still emits func-set-sipheader storing into the hash',
		strpos($core, 'func-set-sipheader') !== false
		&& strpos($core, 'HASH(__SIPHEADERS,${ARG1})') !== false);

	$start = strpos($core, "'func-apply-sipheaders'");
	$end = $start === false ? false : strpos($core, 'ext_return()', $start);
	$block = $start === false || $end === false ? '' : substr($core, $start, $end - $start);
	check('func-apply-sipheaders block found in generator', $block !== '');
	if ($block !== '') {
		check('func-apply-sipheaders emits headers on PJSIP channels (Asterisk 24 path)',
			strpos($block, 'PJSIP_HEADER(add,${sipkey})') !== false);
		$lines = explode("\n", $block);
		$gated = true;
		$found = 0;
		for ($i = 0; $i < count($lines); $i++) {
			if (strpos($lines[$i], 'SIPAddHeader') === false && strpos($lines[$i], 'SIPRemoveHeader') === false) {
				continue;
			}
			$found++;
			$ok = false;
			for ($j = $i; $j >= max(0, $i - 3); $j--) {
				if (strpos($lines[$j], 'core_chan_sip_available') !== false) {
					$ok = true;
					break;
				}
			}
			if (!$ok) {
				$gated = false;
			}
		}
		check('every SIPAddHeader/SIPRemoveHeader emission in func-apply-sipheaders sits behind core_chan_sip_available()',
			$gated && $found >= 2);
	}

	check('macro-dial-one Dial (directory internal target) carries the pre-dial hook',
		strpos($core, "ext_dial('\${DSTRING}', '\${ARG1},\${D_OPTIONS}b(func-apply-sipheaders^s^1)')") !== false);
	check('outbound/confirm Dials (directory external target, RG legs) carry the pre-dial hook',
		substr_count($core, 'b(func-apply-sipheaders^s^1)') >= 4);
}

/* 5. Contrato estático de macro-dial: sus líneas Dial(${ds}) no tienen hook previo al Dial
 *    propio, así que el añadido de dialopts de dialparties es la fuente del hook;
 *    cualquiera de las dos fuentes basta para la ruta, y la guarda del AGI evita
 *    que se dupliquen nunca. */
$extconf = @file_get_contents($root.'/core/etc/extensions.conf');
check('core/etc/extensions.conf readable', $extconf !== false);
if ($extconf !== false) {
	$mpos = strpos($extconf, '[macro-dial]');
	$npos = strpos($extconf, '[macro-get-vmcontext]');
	$mblock = ($mpos === false || $npos === false || $npos <= $mpos) ? '' : substr($extconf, $mpos, $npos - $mpos);
	check('macro-dial block found with the normdial/huntdial ${ds} dials',
		$mblock !== '' && strpos($mblock, 'Dial(${ds})') !== false && strpos($mblock, 'Dial(${${HuntMember}}${ds})') !== false);
	$staticHook = $mblock !== '' && strpos($mblock, 'func-apply-sipheaders') !== false;
	$agiAppend = strpos($dp, 'b(func-apply-sipheaders^s^1)') !== false;
	check('dialparties path reaches func-apply-sipheaders (static Dial hook or AGI-appended b() into ${ds})',
		$staticHook || $agiAppend);
}

exit($failures > 0 ? 1 : 0);
