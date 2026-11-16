<?php /* $Id: $ */
if (!defined('ISSABELPBX_IS_AUTH')) { die('No direct script access allowed'); }
//	License for all code of this IssabelPBX module can be found in the license file inside the module directory
//	Copyright 2013 Schmooze Com Inc.
//
function phpagiconf_gen_conf() {
	global $active_modules;

	// create the tmp file in the same dir
	// fixes ticket:1910
	$file = "/etc/asterisk/phpagi_".rand().".conf";

	$data = phpagiconf_get();
	$content = "[phpagi]\n";
	$content .= "debug=".($data['debug']?'true':'false')."\n";
	$content .= "error_handler=".($data['error_handler']?'true':'false')."\n";
	$content .= "admin=".$data['err_email']."\n";
	$content .= "hostname=".$data['hostname']."\n";
	$content .= "tempdir=".$data['tempdir']."\n\n";
	$content .= "[asmanager]\n";
	$content .= "server=".$data['asman_server']."\n";
	$content .= "port=".$data['asman_port']."\n";
	$content .= "username=".$data['asman_user']."\n";
	$content .= "secret=".$data['asman_secret']."\n\n";
	$content .= "[fastagi]\n";
	$content .= "setuid=".($data['setuid']?'true':'false')."\n";
	$content .= "basedir=".$data['basedir']."\n\n";
	$content .= "[festival]\n";
	$content .= "text2wave=".$data['festival_text2wave']."\n\n";
	$content .= "[cepstral]\n";
	$content .= "swift=".$data['cepstral_swift']."\n";
	$content .= "voice=".$data['cepstral_voice']."\n";

	$fd = fopen($file, "w");
	fwrite($fd, $content);
	fclose($fd);
	if (!rename($file, "/etc/asterisk/phpagi.conf")) {
		echo "<script>javascript:alert('".__("Error writing the phpagi.conf file.")."');</script>";
	}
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

	// $p_asmanager ("user/secret") arrives from the API module or the GUI form
	// and is optional: an empty or partial value must never wipe the stored AMI
	// credentials, because phpagi.conf is regenerated from them right after a
	// save and AGIs depend on them.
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
		die_issabelpbx($results->getDebugInfo());
	}
}

function phpagiconf_add($p_debug, $p_error_handler, $p_err_email, $p_hostname, $p_tempdir, $p_festival_text2wave, $p_asman_server, $p_asman_port, $p_asmanager, $p_cepstral_swift, $p_cepstral_voice, $p_setuid, $p_basedir) {
	global $amp_conf;
	global $db;

	if (!empty($p_asmanager)) {
		$parts = preg_split('#/#', $p_asmanager, 2);
		$asmanager = array($parts[0], isset($parts[1]) ? $parts[1] : '');
	} else {
		$asmanager = array (isset($amp_conf['AMPDBUSER']) ? $amp_conf['AMPDBUSER'] : '', isset($amp_conf['AMPDBPASS']) ? $amp_conf['AMPDBPASS'] : '');
	}

	$sql = 'INSERT INTO phpagiconf
(`debug`, error_handler, err_email, hostname, tempdir, festival_text2wave, asman_server, asman_port, asman_user, asman_secret, cepstral_swift, cepstral_voice, setuid, basedir)
VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)';
	$results = $db->query($sql, array($p_debug, $p_error_handler, $p_err_email, $p_hostname, $p_tempdir, $p_festival_text2wave, $p_asman_server, $p_asman_port, $asmanager[0], $asmanager[1], $p_cepstral_swift, $p_cepstral_voice, $p_setuid, $p_basedir));
	if ($db->IsError($results)) {
		die_issabelpbx($results->getDebugInfo());
	}

}

?>
