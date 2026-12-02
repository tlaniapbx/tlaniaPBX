<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Prueba determinista de AGI_AsteriskManager::ConfbridgeUnmute() (N49):
 * la acción AMI necesita el Channel a desilenciar (como ConfbridgeMute); sin
 * él Asterisk responde "Error: Missing required parameter". ConfbridgeMute y
 * ConfbridgeKick siguen enviando Conference y Channel.
 *
 * Uso: php -d error_reporting=-1 framework/tests/asmanager_confbridge_test.php
 * Imprime una línea PASS/FAIL por cada aserción; termina con código 1 si alguna aserción falla.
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

require_once dirname(__DIR__).'/amp_conf/agi-bin/phpagi-asmanager.php';

class RecordingManager extends AGI_AsteriskManager {
	public $sent = array();
	function __construct() {}
	function send_request($action, $parameters = array(), $retry = true) {
		$this->sent[] = array($action, $parameters);
		return array('Response' => 'Success');
	}
}

$m = new RecordingManager();
try {
	$m->ConfbridgeUnmute('booking_4242', 'PJSIP/1001-0000000a');
	$last = end($m->sent);
} catch (Throwable $e) {
	$last = get_class($e).': '.$e->getMessage();
}
check('ConfbridgeUnmute sends Conference and Channel',
	$last === array('ConfbridgeUnmute', array('Conference' => 'booking_4242', 'Channel' => 'PJSIP/1001-0000000a')),
	json_encode($last));

$m->ConfbridgeMute('booking_4242', 'PJSIP/1001-0000000a');
check('ConfbridgeMute still sends Conference and Channel',
	end($m->sent) === array('ConfbridgeMute', array('Conference' => 'booking_4242', 'Channel' => 'PJSIP/1001-0000000a')),
	json_encode(end($m->sent)));
$m->ConfbridgeKick('booking_4242', 'PJSIP/1001-0000000a');
check('ConfbridgeKick still sends Conference and Channel',
	end($m->sent) === array('ConfbridgeKick', array('Conference' => 'booking_4242', 'Channel' => 'PJSIP/1001-0000000a')),
	json_encode(end($m->sent)));

echo $failures ? "FAILED: $failures\n" : "ALL PASS\n";
exit($failures ? 1 : 0);
