<?php
/* $Id:$ */
if (!defined('ISSABELPBX_IS_AUTH')) { die('No direct script access allowed'); }

global $db;
global $amp_conf;

$sql = <<< END
CREATE TABLE IF NOT EXISTS `sipsettings` (
  `keyword` VARCHAR (50) NOT NULL default '',
  `data`    VARCHAR (255) NOT NULL default '',
  `seq`     TINYINT (1) NOT NULL default '1',
  `type`    TINYINT (1) NOT NULL default '0',
  PRIMARY KEY (`keyword`,`seq`,`type`)
)
END;

outn(__("checking for sipsettings table.."));
$tsql = "SELECT * FROM `sipsettings` limit 1";
$check = $db->getRow($tsql, DB_FETCHMODE_ASSOC);
if(DB::IsError($check)) {
	out(__("none, creating table"));
	// table does not exist, create it
	sql($sql);


	outn(__("populating default codecs.."));
  $sip_settings =  array(
    array('ulaw'    ,'1', '0'),
    array('alaw'    ,'2', '1'),
    array('slin'    ,'' , '2'),
    array('g726'    ,'' , '3'),
    array('gsm'     ,'3', '4'),
    array('g729'    ,'5', '5'),
    array('ilbc'    ,'' , '6'),
    array('g723'    ,'' , '7'),
    array('g726aal2','' , '8'),
    array('adpcm'   ,'' , '9'),
    array('lpc10'   ,'' ,'10'),
    array('speex'   ,'' ,'11'),
    array('g722'    ,'' ,'12'),
    array('opus'    ,'4','13'),
    );

	// Now insert minimal codec rows
	$compiled = $db->prepare("INSERT INTO sipsettings (keyword, data, seq, type) values (?,?,?,'1')");
	$result = $db->executeMultiple($compiled,$sip_settings);
	if(DB::IsError($result)) {
		out(__("fatal error occurred populating defaults, check module"));
	} else {
		out(__("ulaw, alaw, gsm added"));
    }

	sql("INSERT IGNORE INTO sipsettings (keyword,data,seq) values ('callevents','yes',0)");

} else {
	out(__("already exists"));
}


$sql = <<< END
CREATE TABLE IF NOT EXISTS `pjsipsettings` (
  `keyword` VARCHAR (50) NOT NULL default '',
  `data`    VARCHAR (255) NOT NULL default '',
  `seq`     TINYINT (1) NOT NULL default '1',
  `type`    TINYINT (1) NOT NULL default '0',
  PRIMARY KEY (`keyword`,`seq`,`type`)
)
END;

// new installs only: an existing bindport row is never changed
if (function_exists('core_pjsip_default_bindport')) {
	$sipsettings_pjsip_bindport = core_pjsip_default_bindport();
} else {
	// core not loaded: the rule of core_chan_sip_available() and
	// core_pjsip_default_bindport(): 5066 while chan_sip may hold 5060
	global $astman;
	$sipsettings_engine = function_exists('engine_getinfo') ? engine_getinfo() : array();
	$sipsettings_astver = isset($sipsettings_engine['version']) ? $sipsettings_engine['version'] : '';
	if ($sipsettings_astver !== '' && version_compare($sipsettings_astver, '21', 'ge')) {
		$sipsettings_chan_sip = false;
	} elseif (is_object($astman) && $astman->connected()) {
		$sipsettings_chan_sip = (bool) $astman->mod_loaded('chan_sip');
	} else {
		$sipsettings_chan_sip = true;
	}
	$sipsettings_pjsip_bindport = $sipsettings_chan_sip ? '5066' : '5060';
}
// TLS: the SIP standard 5061 (opened by the Issabel firewall) unless chan_sip may hold it
$sipsettings_pjsip_tlsbindport = (isset($sipsettings_chan_sip) ? $sipsettings_chan_sip
	: (function_exists('core_chan_sip_available') && core_chan_sip_available())) ? '5067' : '5061';

outn(__("checking for pjsipsettings table.."));
$tsql = "SELECT * FROM `pjsipsettings` limit 1";
$check = $db->getRow($tsql, DB_FETCHMODE_ASSOC);
if(DB::IsError($check)) {
	out(__("none, creating table"));
	// table does not exist, create it
	sql($sql);

	sql("INSERT INTO pjsipsettings (keyword,data,seq) values ('bindport','".$sipsettings_pjsip_bindport."',1)");
	sql("INSERT INTO pjsipsettings (keyword,data,seq) values ('tlsbindport','".$sipsettings_pjsip_tlsbindport."',1)");
	sql("INSERT INTO pjsipsettings (keyword,data,seq) values ('certfile','/etc/asterisk/keys/asterisk.pem',1)");
	sql("INSERT INTO pjsipsettings (keyword,data,seq) values ('method','tlsv1_2',1)");
	sql("INSERT INTO pjsipsettings (keyword,data,seq) values ('ALLOW_SIP_ANON','no',1)");

} 

out(__("Check for pjsipsettings values.."));
$sql = "SELECT data FROM pjsipsettings WHERE keyword = 'bindport'";
$PJbindport = sql($sql,'getOne');
// a stored '0' is a value: only a missing row (null) is added
if ($PJbindport === null || $PJbindport === false) {
	sql("INSERT INTO pjsipsettings (keyword,data,seq) values ('bindport','".$sipsettings_pjsip_bindport."',1)");
	out(__("Add bindport.."));
}
$sql = "SELECT data FROM pjsipsettings WHERE keyword = 'tlsbindport'";
$PJtlsbindport = sql($sql,'getOne');
// a stored '0' is a value: only a missing row (null) is added
if ($PJtlsbindport === null || $PJtlsbindport === false) {
	sql("INSERT INTO pjsipsettings (keyword,data,seq) values ('tlsbindport','".$sipsettings_pjsip_tlsbindport."',1)");
	out(__("Add tlsbindport.."));
} elseif ($PJtlsbindport === '5067' && $sipsettings_pjsip_tlsbindport === '5061') {
	// the old default, kept off 5061 for chan_sip, which no longer exists here
	sql("UPDATE pjsipsettings SET data = '5061' WHERE keyword = 'tlsbindport'");
	out(__("tlsbindport 5067 (old default) moved to 5061.."));
}
// The certificate used to be seeded as 'certtfile' (typo), which neither the
// transport generator nor the settings page read: a fresh install had no
// TLS transport. Rename a legacy row (keeping its path) or seed 'certfile'.
$PJcertfile = sql("SELECT data FROM pjsipsettings WHERE keyword = 'certfile'", 'getOne');
$PJcerttfile = sql("SELECT data FROM pjsipsettings WHERE keyword = 'certtfile'", 'getOne');
if ($PJcertfile === null || $PJcertfile === false) {
	if ($PJcerttfile !== null && $PJcerttfile !== false) {
		sql("UPDATE pjsipsettings SET keyword = 'certfile' WHERE keyword = 'certtfile'");
		out(__("Rename certtfile to certfile.."));
	} else {
		sql("INSERT INTO pjsipsettings (keyword,data,seq) values ('certfile','/etc/asterisk/keys/asterisk.pem',1)");
		out(__("Add certfile.."));
	}
} elseif ($PJcerttfile !== null && $PJcerttfile !== false) {
	sql("DELETE FROM pjsipsettings WHERE keyword = 'certtfile'");
}
// pjproject's default TLS method is refused by OpenSSL 3 (EL10): seed the
// value the settings page shows as its default
$PJmethod = sql("SELECT data FROM pjsipsettings WHERE keyword = 'method'", 'getOne');
if ($PJmethod === null || $PJmethod === false || $PJmethod === '') {
	if ($PJmethod === '') {
		sql("UPDATE pjsipsettings SET data = 'tlsv1_2' WHERE keyword = 'method'");
	} else {
		sql("INSERT INTO pjsipsettings (keyword,data,seq) values ('method','tlsv1_2',1)");
	}
	out(__("Add TLS method.."));
}
$sql = "SELECT data FROM pjsipsettings WHERE keyword = 'ALLOW_SIP_ANON'";
$PJALLOW_SIP_ANON = sql($sql,'getOne');
if (!$PJALLOW_SIP_ANON) {
	sql("INSERT INTO pjsipsettings (keyword,data,seq) values ('ALLOW_SIP_ANON','no',1)");
	out(__("Add ALLOW_SIP_ANON.."));
}

$sql = "SELECT data FROM pjsipsettings WHERE data = '1' and type = 1";
$PJcodecs = sql($sql,'getOne');
if (!$PJcodecs) {
	sql("INSERT INTO pjsipsettings (keyword,data,seq,type) values ('ulaw', '1', 0, 1), 
	('alaw', '2', 1, 1), ('slin', '', 2, 1), ('g726', '', 3, 1), ('gsm', '3', 4, 1),
	('g729', '5', 5, 1), ('ilbc', '0', 6, 1), ('g723', '', 7, 1), ('g726aal2', '', 8, 1),
	('adpcm', '', 9, 1), ('lpc10', '', 10, 1), ('speex', '', 11, 1), ('g722', '', 12, 1), ('opus','4',13,1)");
}

out(__("Migrate rtp.conf values if needed and initialize"));

$sql = "SELECT data FROM sipsettings WHERE keyword = 'rtpstart'";
$rtpstart = sql($sql,'getOne');
if (!$rtpstart) {
	$sql = "SELECT value FROM admin WHERE variable = 'RTPSTART'";
	$rtpstart = sql($sql,'getOne');
	if ($rtpstart) {
		out(sprintf(__("saving previous value of %s"), $rtpstart));
	} else {
		$rtpstart = '10000';
		out(sprintf(__("setting default value of %s"), $rtpstart));
	}
	sql("REPLACE INTO sipsettings (keyword, data, seq, type) VALUES ('rtpstart','$rtpstart','0','0')");
}

$sql = "SELECT data FROM sipsettings WHERE keyword = 'rtpend'";
$rtpend = sql($sql,'getOne');
if (!$rtpend) {
	$sql = "SELECT value FROM admin WHERE variable = 'RTPEND'";
	$rtpend = sql($sql,'getOne');
	if ($rtpend) {
		out(sprintf(__("saving previous value of %s"), $rtpend));
	} else {
		$rtpend = '20000';
		out(sprintf(__("setting default value of %s"), $rtpend));
	}
 	sql("REPLACE INTO sipsettings (keyword, data, seq, type) values ('rtpend','$rtpend','1','0')");
}

// One way or another we've converted so we remove the interim variable from admin
sql("DELETE FROM admin WHERE variable IN ('RTPSTART', 'RTPEND')");
