<?php 
/*
 * Tlania PBX
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Modified by Tlania: product name changed to Tlania; comments translated to Spanish; ported to PHP 8.5 and Asterisk 24.
 * Modifications Copyright (c) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: Copyright 2013 Schmooze Com Inc.
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/* $Id: */
if (!defined('TLANIAPBX_IS_AUTH')) { die('No direct script access allowed'); }
//	License for all code of this IssabelPBX module can be found in the license file inside the module directory
//	Copyright 2013 Schmooze Com Inc.
//

//Ambos se usan para el switch de config.php

function restart_get_config($engine) {
	global $db;
	global $ext; 
	global $core_conf;
	switch($engine) {
	case "asterisk":
		if (isset($core_conf) && is_a($core_conf, "core_conf")) {
			$core_conf->addSipNotify('polycom-check-cfg',array('Event' => 'check-sync'));
			$core_conf->addSipNotify('sipura-check-cfg',array('Event' => 'resync'));
			$core_conf->addSipNotify('grandstream-check-cfg',array('Event' => 'check-sync'));
			$core_conf->addSipNotify('cisco-check-cfg',array('Event' => 'check-sync'));
			$core_conf->addSipNotify('reboot-snom',array('Event' => 'reboot'));
			$core_conf->addSipNotify('aastra-check-cfg',array('Event' => 'check-sync'));
			$core_conf->addSipNotify('aastra-xml',array('Event' => 'aastra-xml'));
			$core_conf->addSipNotify('spa-reboot',array('Event' => 'reboot'));
			$core_conf->addSipNotify('linksys-cold-restart',array('Event' => 'reboot_now'));
			$core_conf->addSipNotify('linksys-warm-restart',array('Event' => 'restart_now'));
			$core_conf->addSipNotify('reboot-yealink',array('Event' => 'check-sync\;reboot=true'));
			$core_conf->addSipNotify('panasonic-check-cfg',array('Event' => 'check-sync'));
			$core_conf->addSipNotify('audiocodes-check-cfg',array('Event' => 'check-sync'));
			$core_conf->addSipNotify('algo-check-cfg',array('Event' => 'check-sync'));
			$core_conf->addSipNotify('cyberdata-check-cfg',array('Event' => 'check-sync'));	
		}
		break;
	}
}

function restart_get_devices($grp) {
	global $db;

	$sql = "SELECT * FROM devices";
	$results = $db->getAll($sql);
	$tmparray = array();
	if(DB::IsError($results)) 
		return $tmparray;
	foreach ($results as $val)
		$tmparray[] = $val[0];
	return $tmparray;
}

/**
 * Tecnología (pjsip, sip, iax2, ...) de un dispositivo, en minúsculas, '' si se desconoce.
 */
function restart_device_tech($device) {
	global $db;
	$tech = $db->getOne("SELECT tech FROM devices WHERE id = '".$db->escapeSimple($device)."'");
	if (DB::IsError($tech) || !$tech) {
		return '';
	}
	return strtolower($tech);
}

/**
 * Indica si chan_sip está cargado (no existe en Asterisk 21+).
 */
function restart_chan_sip_loaded() {
	global $astman;
	static $loaded = null;
	if ($loaded === null) {
		$loaded = $astman ? (bool)$astman->mod_loaded('chan_sip') : false;
	}
	return $loaded;
}

/**
 * User agent de los contactos registrados de un endpoint PJSIP. res_pjsip los guarda
 * en AstDB como /registrar/contact/<aor>;@<hash> => JSON con user_agent.
 */
function restart_pjsip_useragent($device) {
	global $astman;
	static $contacts = null;
	if ($contacts === null) {
		$contacts = $astman ? (array)$astman->database_show('registrar/contact') : array();
	}
	$prefix = '/registrar/contact/'.$device.';@';
	foreach ($contacts as $key => $value) {
		if (strpos($key, $prefix) !== 0) {
			continue;
		}
		$contact = json_decode($value, true);
		if (is_array($contact) && !empty($contact['user_agent'])) {
			return $contact['user_agent'];
		}
	}
	return '';
}

function get_device_useragent($device)  {
	global $astman;
	$ua = "";
	$tech = restart_device_tech($device);
	if ($tech == 'pjsip') {
		$ua = restart_pjsip_useragent($device);
	} elseif ($tech == 'sip' && restart_chan_sip_loaded()) {
		$response = $astman->send_request('Command',array('Command'=>"sip show peer $device"));
		$astout = explode("\n",$response['data']);
		foreach($astout as $entry)  {
			if(strstr(strtolower($entry), "useragent") !== false) {
				$parts = explode(":", $entry, 2);
				$ua = isset($parts[1]) ? trim($parts[1]) : '';
			}
		}
	}
	if($ua)  {

		if(stristr($ua,"Aastra")) {
			return "aastra";
		}
		if(stristr($ua,"Grandstream")) {
			return "grandstream";
		}
		if(stristr($ua,"snom"))  {
			return "snom";
		}
		if(stristr($ua,"Cisco"))  {
			return "cisco";
		}
		if(stristr($ua,"Polycom"))  {
			return "polycom";
		}
		if(stristr($ua,"Yealink"))  {
			return "yealink";
		}

	}
	return null;
}
function restart_device($device)  {
	$ua = get_device_useragent($device);
	switch($ua)  {
	case "aastra":
		sip_notify("aastra-check-cfg",$device);
		break;
	case "grandstream":
		sip_notify("grandstream-check-cfg",$device);
		break;
	case "snom":
		sip_notify("reboot-snom",$device);
		break;
	case "cisco":
		sip_notify("cisco-check-cfg",$device);
		break;
	case "polycom":
		sip_notify("polycom-check-cfg",$device);
		break;
	case "yealink":
		sip_notify("reboot-yealink",$device);
		break;
	default:
		break;

	}
}
function sip_notify($event,$device)  {
	global $astman;

	if (restart_device_tech($device) == 'pjsip') {
		// PJSIPNotify envía el NOTIFY sin una entrada en pjsip_notify.conf
		$events = array(
			'aastra-check-cfg'     => 'check-sync',
			'grandstream-check-cfg' => 'check-sync',
			'reboot-snom'          => 'reboot',
			'cisco-check-cfg'      => 'check-sync',
			'polycom-check-cfg'    => 'check-sync',
			'reboot-yealink'       => 'check-sync;reboot=true',
		);
		if (isset($events[$event])) {
			$astman->send_request('PJSIPNotify', array(
				'Endpoint' => $device,
				'Variable' => array('Event' => $events[$event]),
			));
		}
		return;
	}
	if (!restart_chan_sip_loaded()) {
		return;
	}

	$command = 'sip notify '.$event;
	$command .= ' '.$device;

	// Envía el comando
	$res = $astman->Command($command);
}
