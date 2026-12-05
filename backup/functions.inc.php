<?php
/*
 * Tlania PBX
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Modified by Tlania: product name changed to Tlania; comments translated to Spanish; bug fixes.
 * Modifications Copyright (c) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: Copyright 2013 Schmooze Com Inc.
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
if (!defined('TLANIAPBX_IS_AUTH')) { die('No direct script access allowed'); }
//	License for all code of this IssabelPBX module can be found in the license file inside the module directory
//	Copyright 2013 Schmooze Com Inc.
//
$dir = dirname(__FILE__);
require_once($dir . '/functions.inc/class.backup.php');
require_once($dir . '/functions.inc/backup.php');
require_once($dir . '/functions.inc/servers.php');
require_once($dir . '/functions.inc/templates.php');
require_once($dir . '/functions.inc/restore.php');


/**
 * Construye una línea de comando ssh que ejecuta $remote en un servidor de backup.
 *
 * ssh une sus argumentos después del host y los entrega al shell REMOTO,
 * por lo que $remote ya debe entrecomillar sus propios argumentos para ese shell
 * (escapeshellarg en cada ruta); aquí se entrecomilla una vez más para el shell
 * local que usa exec().
 */
function backup_ssh_command($key, $user, $host, $port, $remote) {
	return implode(' ', array(
		ipbx_which('ssh'),
		'-o StrictHostKeyChecking=no',
		'-i', escapeshellarg($key),
		'-p', escapeshellarg($port),
		escapeshellarg($user . '@' . $host),
		escapeshellarg($remote),
	));
}

/**
* realiza la sustitución de variables
*/
function backup___($var) {
	global $amp_conf;
	/*
	 * la cadena de sustitución puede verse así: __STRING__
	 * busca las dos posiciones delimitadoras y busca en $this->amp_conf la cadena
	 * devuelve la cadena original si no se encuentra la sustitución
	 *
	 * por ahora, SOLO COINCIDE EN MAYÚSCULAS tanto en $var como en amp_conf
	 */
	
	//obtiene la primera posición
	$pos1 = strpos($var, '__');
	if ($pos1 === false) {
		return $var;
	}
	
	//obtiene la segunda posición
	$pos2 = strpos($var, '__', $pos1 + 2);
	if ($pos2 === false) {
		return $var;
	}
	
	//obtiene la cadena real, sin los _
	$v = trim(substr($var, $pos1, $pos2 + 2), '_');

	//devuelve un valor si hay coincidencia; de lo contrario, la cadena original
	if (isset($amp_conf[$v])) {
		return str_replace('__' . $v . '__', $amp_conf[$v], $var);
	} else {
		return $var;
	}
}


function backup_log($msg) {
	$tmp = (function_exists('sys_get_temp_dir')) ? sys_get_temp_dir() : '/tmp';
	$cli = php_sapi_name() == 'cli' ? true : false;
	$str = '';
	$str .= $cli ? '' : 'data: ';
	$str .= $msg;
	$str .= $cli ? "\n" : "\n\n";
	echo $str;
	$logmsg = date("F j, Y, g:i a").' - '. $str;
	file_put_contents($tmp.'/backup.log', trim($logmsg)."\r\n", FILE_APPEND);
	if (!$cli) {
		ob_flush();
		flush();
	}
	
}

function backup_email_log($to, $from, $subject) {
	$tmp = (function_exists('sys_get_temp_dir')) ? sys_get_temp_dir() : '/tmp';
	$email_options = array('useragent' => 'tlaniapbx', 'protocol' => 'mail');
	$email = new CI_Email();
	$msg[] = __('BACKUP LOG ATTACHED');
	$email->from($from);
	$email->to($to);
	$email->subject(__('Backup Log:') . $subject);
	$email->message(implode("\n", $msg));
	$email->attach($tmp.'/backup.log');
	$email->send();
	
	unset($msg);
}

function backup_clear_log() {
	$tmp = (function_exists('sys_get_temp_dir')) ? sys_get_temp_dir() : '/tmp';
	$fh = fopen($tmp.'/backup.log', 'w');
	fclose($fh);
}

