<?php /* $Id: $ */
/*
 * Tlania PBX
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Modified by Tlania: product name changed to Tlania; comments translated to Spanish; security and SQL fixes.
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
/* Un valor de phpagi.conf como cadena INI entre comillas dobles. phpagi y
 * phpagi-asmanager leen el archivo con parse_ini_file() (INI_SCANNER_NORMAL),
 * donde un ; " $ & ! ( ) ~ | ^ { } = sin comillas, o una comilla inicial, rompe la
 * línea o cambia el valor; dentro de comillas dobles solo \, " y $ (para
 * ${...}) necesitan una diagonal inversa, de modo que cualquier valor sensible se lee tal cual. */
function phpagiconf_ini_value($value) {
	return '"'.addcslashes((string) $value, '"\\$').'"';
}

// $dir: dónde se escribe phpagi.conf (los AGI leen /etc/asterisk/phpagi.conf)
function phpagiconf_gen_conf($dir = '/etc/asterisk') {
	global $active_modules;

	// crear el archivo temporal en el mismo directorio
	// corrige el ticket 1910
	$file = $dir."/phpagi_".rand().".conf";

	$data = phpagiconf_get();
	$content = "[phpagi]\n";
	$content .= "debug=".($data['debug']?'true':'false')."\n";
	$content .= "error_handler=".($data['error_handler']?'true':'false')."\n";
	$content .= "admin=".phpagiconf_ini_value($data['err_email'])."\n";
	$content .= "hostname=".phpagiconf_ini_value($data['hostname'])."\n";
	$content .= "tempdir=".phpagiconf_ini_value($data['tempdir'])."\n\n";
	$content .= "[asmanager]\n";
	$content .= "server=".phpagiconf_ini_value($data['asman_server'])."\n";
	$content .= "port=".phpagiconf_ini_value($data['asman_port'])."\n";
	$content .= "username=".phpagiconf_ini_value($data['asman_user'])."\n";
	$content .= "secret=".phpagiconf_ini_value($data['asman_secret'])."\n\n";
	$content .= "[fastagi]\n";
	$content .= "setuid=".($data['setuid']?'true':'false')."\n";
	$content .= "basedir=".phpagiconf_ini_value($data['basedir'])."\n\n";
	$content .= "[festival]\n";
	$content .= "text2wave=".phpagiconf_ini_value($data['festival_text2wave'])."\n\n";
	$content .= "[cepstral]\n";
	$content .= "swift=".phpagiconf_ini_value($data['cepstral_swift'])."\n";
	$content .= "voice=".phpagiconf_ini_value($data['cepstral_voice'])."\n";

	// phpagi.conf guarda la clave del AMI: el temporal recibe el modo 0640 antes de
	// escribir el contenido, para que rename() nunca publique un archivo legible por
	// todos con la umask del proceso (dueño y grupo: los del proceso que escribe).
	$fd = @fopen($file, "w");
	$ok = ($fd !== false);
	if ($ok) {
		$ok = @chmod($file, 0640);
		$ok = $ok && (@fwrite($fd, $content) === strlen($content));
		$ok = @fclose($fd) && $ok;
	}
	if (!$ok || !@rename($file, $dir."/phpagi.conf")) {
		if (is_file($file)) {
			@unlink($file);
		}
		echo "<script>javascript:alert('".__("Error writing the phpagi.conf file.")."');</script>";
		return false;
	}
	return true;
}

function phpagiconf_get() {
	global $db;
	global $amp_conf;
	$sql = "SELECT * FROM phpagiconf";
	$res = $db->getRow($sql, DB_FETCHMODE_ASSOC);
	return $res;
}

function phpagiconf_update($p_id, $p_debug, $p_error_handler, $p_err_email, $p_hostname, $p_tempdir, $p_festival_text2wave, $p_asman_server, $p_asman_port, $p_asmanager, $p_cepstral_swift, $p_cepstral_voice, $p_setuid, $p_basedir) {
	global $db;

	// $p_asmanager ("usuario/clave") llega del módulo API o del formulario de la GUI
	// y es opcional: un valor vacío o parcial nunca debe borrar las credenciales
	// AMI guardadas, porque phpagi.conf se regenera a partir de ellas justo después
	// de guardar y los AGI dependen de ellas.
	$asman_user = '';
	$asman_secret = '';
	if ($p_asmanager !== '') {
		$parts = preg_split('#/#', $p_asmanager, 2);
		$asman_user = $parts[0];
		$asman_secret = isset($parts[1]) ? $parts[1] : '';
	}
	$current = phpagiconf_get();
	if (!is_array($current)) {
		$current = array();
	}
	if ($asman_user === '') {
		$asman_user = isset($current['asman_user']) ? $current['asman_user'] : '';
	}
	if ($asman_secret === '') {
		$asman_secret = isset($current['asman_secret']) ? $current['asman_secret'] : '';
	}

	$sql = 'UPDATE phpagiconf SET `debug` = ?, error_handler = ?, err_email = ?, hostname = ?, tempdir = ?, festival_text2wave = ?, asman_server = ?, asman_port = ?, asman_user = ?, asman_secret = ?, cepstral_swift = ?, cepstral_voice = ?, setuid = ?, basedir = ? WHERE phpagiid = ?';
	$results = $db->query($sql, array($p_debug, $p_error_handler, $p_err_email, $p_hostname, $p_tempdir, $p_festival_text2wave, $p_asman_server, $p_asman_port, $asman_user, $asman_secret, $p_cepstral_swift, $p_cepstral_voice, $p_setuid, $p_basedir, $p_id));
	if ($db->IsError($results)) {
		die_tlaniapbx($results->getDebugInfo());
	}
}

function phpagiconf_add($p_debug, $p_error_handler, $p_err_email, $p_hostname, $p_tempdir, $p_festival_text2wave, $p_asman_server, $p_asman_port, $p_asmanager, $p_cepstral_swift, $p_cepstral_voice, $p_setuid, $p_basedir) {
	global $amp_conf;
	global $db;

	if (!empty($p_asmanager)) {
		$parts = preg_split('#/#', $p_asmanager, 2);
		$asmanager = array($parts[0], isset($parts[1]) ? $parts[1] : '');
	} else {
		// Sin «usuario/clave», el usuario AMI de manager.conf (AMPMGRUSER/AMPMGRPASS de
		// /etc/amportal.conf); nunca las credenciales de MariaDB, que AMI no reconoce (C-17).
		$asmanager = array (isset($amp_conf['AMPMGRUSER']) ? $amp_conf['AMPMGRUSER'] : '', isset($amp_conf['AMPMGRPASS']) ? $amp_conf['AMPMGRPASS'] : '');
	}

	$sql = 'INSERT INTO phpagiconf
(`debug`, error_handler, err_email, hostname, tempdir, festival_text2wave, asman_server, asman_port, asman_user, asman_secret, cepstral_swift, cepstral_voice, setuid, basedir)
VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)';
	$results = $db->query($sql, array($p_debug, $p_error_handler, $p_err_email, $p_hostname, $p_tempdir, $p_festival_text2wave, $p_asman_server, $p_asman_port, $asmanager[0], $asmanager[1], $p_cepstral_swift, $p_cepstral_voice, $p_setuid, $p_basedir));
	if ($db->IsError($results)) {
		die_tlaniapbx($results->getDebugInfo());
	}

}

/* C-17: las versiones anteriores tomaban por omisión el usuario y la contraseña de MariaDB
 * (AMPDBUSER/AMPDBPASS) como credenciales AMI. Si la fila aún tiene AMPDBUSER, se cambia por
 * AMPMGRUSER/AMPMGRPASS y se regenera phpagi.conf en $dir; cualquier otro usuario se respeta.
 * Idempotente; no imprime ni registra secretos. Devuelve true solo si cambió la fila. */
function phpagiconf_migrate_ami_credentials($dir = '/etc/asterisk') {
	global $db;
	global $amp_conf;

	$dbuser = isset($amp_conf['AMPDBUSER']) ? (string) $amp_conf['AMPDBUSER'] : '';
	$mgruser = isset($amp_conf['AMPMGRUSER']) ? (string) $amp_conf['AMPMGRUSER'] : '';
	$mgrpass = isset($amp_conf['AMPMGRPASS']) ? (string) $amp_conf['AMPMGRPASS'] : '';
	if ($dbuser === '' || $mgruser === '' || $mgruser === $dbuser) {
		return false;
	}
	$row = $db->getRow('SELECT phpagiid, asman_user FROM phpagiconf', DB_FETCHMODE_ASSOC);
	if (!is_array($row) || !isset($row['phpagiid'], $row['asman_user']) || (string) $row['asman_user'] !== $dbuser) {
		return false;
	}
	$results = $db->query('UPDATE phpagiconf SET asman_user = ?, asman_secret = ? WHERE phpagiid = ? AND asman_user = ?',
		array($mgruser, $mgrpass, $row['phpagiid'], $dbuser));
	if ($db->IsError($results)) {
		return false;
	}
	if (is_dir($dir) && is_writable($dir)) {
		phpagiconf_gen_conf($dir);
	}
	return true;
}

/* R2-01: en una instalación de fábrica la tabla phpagiconf está vacía y phpagi.conf es el de
 * amp_conf/astetc (solo [festival]), así que [asmanager] no existía hasta guardar la página. Con la
 * tabla vacía se crea la fila con los mismos valores por omisión del formulario (page.phpagiconf.php)
 * y el usuario AMI de phpagiconf_add(); si phpagi.conf no tiene un [asmanager] con usuario, se
 * regenera desde la fila. Un archivo que ya lo tiene no se toca. Devuelve true si escribió el archivo. */
function phpagiconf_install_defaults($dir = '/etc/asterisk') {
	global $db;

	$row = $db->getRow('SELECT phpagiid FROM phpagiconf', DB_FETCHMODE_ASSOC);
	if ($db->IsError($row)) {
		return false;
	}
	if (!is_array($row)) {
		phpagiconf_add(0, 0, 'admin@example.com', 'tlaniapbx.example.com', '/tmp', '/usr/bin/text2wave',
			'localhost', '5038', '', '/opt/swift/bin/swift', 'David', 0, '/var/lib/asterisk/agi-bin/');
	}
	$file = $dir.'/phpagi.conf';
	$ini = (is_file($file) && is_readable($file)) ? @parse_ini_file($file, true) : false;
	if (is_array($ini) && isset($ini['asmanager']['username']) && (string) $ini['asmanager']['username'] !== '') {
		return false;
	}
	if (!is_dir($dir) || !is_writable($dir)) {
		return false;
	}
	return phpagiconf_gen_conf($dir);
}

?>
