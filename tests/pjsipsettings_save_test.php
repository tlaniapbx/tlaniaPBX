<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Validación beta.1: al pulsar Enviar en «Configuración PJSIP» la página quedaba en blanco con
 * «mysqli_real_escape_string(): Argument #2 ($string) must be of type string, array given».
 * pjsipsettings_edit() dejaba la lista de códecs (un arreglo) dentro de los ajustes generales, la
 * mandaba a la base de datos como un valor más y el INSERT fallaba después del DELETE: la tabla
 * pjsipsettings quedaba a medias y se perdían los ajustes anteriores.
 *
 * Esta prueba ejecuta la función real con una base de datos simulada que, igual que mysqli en
 * PHP 8, rechaza cualquier valor que no sea escalar, y comprueba:
 *  - guardar ajustes válidos devuelve true y ninguna fila lleva un arreglo ni la clave «codecs»;
 *  - los códecs se guardan uno por fila, con su prioridad y el tipo SIP_CODEC;
 *  - si la escritura falla, los ajustes anteriores no se pierden (la operación se revierte);
 *  - con un error de validación se devuelven los errores y no se borra ni se escribe nada;
 *  - la función ya no escribe trazas de depuración en /tmp.
 *
 * Uso: php tests/pjsipsettings_save_test.php   (exit 1 ante cualquier FAIL)
 */
$fails = 0;
function check($name, $ok, $detail = '') { global $fails; echo ($ok ? 'PASS' : 'FAIL').": $name".($ok || $detail === '' ? '' : " -- $detail")."\n"; if (!$ok) $fails++; }

$root = dirname(__DIR__);
$src = file_get_contents($root.'/sipsettings/functions.inc.php');

define('SIP_NORMAL', '0');
define('SIP_CODEC', '1');
define('SIP_VIDEO_CODEC', '2');
define('SIP_CUSTOM', '9');
function __($s) { return $s; }
function die_tlaniapbx($m) { throw new RuntimeException('die_tlaniapbx: '.$m); }

class DB { static function IsError($r) { return $r instanceof StubError; } }
class StubError { function getDebugInfo() { return 'stub error'; } }
class StubDB {
	public $log = array();      // sentencias en orden
	public $rows = array();     // filas de pjsipsettings «en disco»
	public $admin = array();
	public $failInsert = false; // simula un fallo de escritura
	private $tx = null;
	function escapeSimple($s) {
		if (!is_scalar($s) && $s !== null) { throw new TypeError('escapeSimple(): array given'); }
		return (string)$s;
	}
	function prepare($sql) { return $sql; }
	function query($sql) {
		$this->log[] = $sql;
		$u = strtoupper(trim($sql));
		if (strpos($u, 'START TRANSACTION') === 0 || strpos($u, 'BEGIN') === 0) { $this->tx = array($this->rows, $this->admin); }
		elseif (strpos($u, 'COMMIT') === 0) { $this->tx = null; }
		elseif (strpos($u, 'ROLLBACK') === 0) { if ($this->tx !== null) { list($this->rows, $this->admin) = $this->tx; } $this->tx = null; }
		elseif (strpos($u, 'DELETE FROM `PJSIPSETTINGS`') === 0) { $this->rows = array(); }
		return true;
	}
	function executeMultiple($stmt, $data) {
		$this->log[] = $stmt;
		foreach ($data as $row) {
			foreach ($row as $v) {
				if (!is_scalar($v) && $v !== null) {
					throw new TypeError('mysqli_real_escape_string(): Argument #2 ($string) must be of type string, array given');
				}
			}
			if ($this->failInsert) { return new StubError(); }
			if (stripos($stmt, '`admin`') !== false) { $this->admin[] = $row; } else { $this->rows[] = $row; }
		}
		return true;
	}
}
function sql($q) { global $db; return $db->query($q); }

foreach (array('class sipsettings_validate', 'function pjsipsettings_edit') as $what) {
	$pattern = '/^'.preg_quote($what, '/').'\b.*?^\}/sm';
	if (preg_match($pattern, $src, $m) !== 1) { echo "FAIL: $what not found in sipsettings/functions.inc.php\n"; exit(1); }
	eval($m[0]);
	if ($what === 'function pjsipsettings_edit') { $editSrc = $m[0]; }
}

$amp_conf = array('ASTVERSION' => '20.0.0');
function settings() {
	return array(
		'nat' => 'yes', 'nat_mode' => 'public', 'externip_val' => '', 'externhost_val' => '', 'externrefresh' => '120',
		'allowguest' => 'yes', 'codecs' => array('ulaw' => 1, 'alaw' => 2, 'g722' => 3),
		'localnet_0' => '192.0.2.0', 'netmask_0' => '24',
		'registertimeout' => '20', 'registerattempts' => '0', 'maxexpiry' => '3600', 'minexpiry' => '60', 'defaultexpiry' => '120',
		'sip_language' => 'es', 'context' => '', 'ALLOW_SIP_ANON' => 'no',
		'bindaddr' => '0.0.0.0', 'bindport' => '5066', 'tlsbindaddr' => '0.0.0.0', 'tlsbindport' => '5067',
		'certfile' => '/etc/asterisk/keys/asterisk.pem',
		'sip_custom_key_0' => 'qa_key', 'sip_custom_val_0' => 'qa_val',
	);
}
function by_keyword($rows) { $o = array(); foreach ($rows as $r) { $o[$r[0]] = $r; } return $o; }
$previous = array(array('bindport', '5066', '1', SIP_NORMAL), array('sip_language', 'en', '0', SIP_NORMAL));

/* 1. guardar ajustes válidos */
$db = new StubDB();
$db->rows = $previous;
$result = null; $thrown = '';
try { $result = pjsipsettings_edit(settings()); } catch (Throwable $e) { $thrown = get_class($e).': '.$e->getMessage(); }
check('valid settings are saved without a PHP error', $thrown === '', $thrown);
check('valid settings return true', $result === true, var_export($result, true));
$k = by_keyword($db->rows);
$nonScalar = 0; foreach ($db->rows as $r) { foreach ($r as $v) { if (!is_scalar($v)) $nonScalar++; } }
check('no row carries a non-scalar value', $nonScalar === 0);
check('the codec list is not stored as a "codecs" setting', !isset($k['codecs']));
check('codecs are stored one per row with priority and type',
	isset($k['ulaw'], $k['alaw'], $k['g722']) && $k['ulaw'][3] === SIP_CODEC && (string)$k['ulaw'][1] === '1' && (string)$k['g722'][1] === '3',
	json_encode(array_intersect_key($k, array('ulaw' => 1, 'alaw' => 1, 'g722' => 1))));
check('general settings are stored', isset($k['sip_language'], $k['bindport'], $k['nat']) && $k['sip_language'][1] === 'es' && $k['bindport'][1] === '5066');
check('local network and custom settings are stored',
	isset($k['localnet_0'], $k['netmask_0'], $k['qa_key']) && $k['qa_key'][1] === 'qa_val' && $k['qa_key'][3] === SIP_CUSTOM);
check('ALLOW_SIP_ANON goes to the admin table and not to pjsipsettings',
	!isset($k['ALLOW_SIP_ANON']) && count($db->admin) === 1 && $db->admin[0] === array('ALLOW_SIP_ANON', 'no'));
check('previous rows are replaced, not duplicated', count($db->rows) === count($k) && $k['sip_language'][1] === 'es');

/* 2. un fallo de escritura no destruye los ajustes anteriores */
$db = new StubDB();
$db->rows = $previous;
$db->failInsert = true;
$died = false;
try { pjsipsettings_edit(settings()); } catch (RuntimeException $e) { $died = true; } catch (Throwable $e) { $died = get_class($e); }
check('a failed write is reported', $died === true, var_export($died, true));
check('a failed write keeps the previous settings', $db->rows === $previous, json_encode($db->rows));

/* 3. comportamiento previo: un error de validación no borra ni escribe */
$db = new StubDB();
$db->rows = $previous;
$bad = settings();
$bad['nat_mode'] = 'externip';
$bad['externip_val'] = '';
$result = pjsipsettings_edit($bad);
check('a validation error returns the error list', is_array($result) && count($result) > 0, var_export($result, true));
check('a validation error leaves the table untouched', $db->rows === $previous && $db->log === array(), json_encode($db->log));

/* 4. sin trazas de depuración en /tmp */
check('pjsipsettings_edit() writes no debug trace to /tmp', strpos($editSrc, '/tmp/') === false);

echo $fails === 0 ? "RESULT: all passed\n" : "RESULT: $fails failed\n";
exit($fails === 0 ? 0 : 1);
