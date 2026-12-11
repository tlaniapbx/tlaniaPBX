<?php /* $Id$ */
/*
 * Tlania PBX
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Modified by Tlania: product name changed to Tlania; comments translated to Spanish; ported to PHP 8.5 and Asterisk 24; security and SQL fixes; bug fixes.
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
class conferences_conf {
	private static $obj;
	var $_meetmes = array();
	var $_confbridge = array();

	// Llamada mágica ::create() de TlaniaPBX
	public static function create() {
		if (!isset(self::$obj))
			self::$obj = new conferences_conf();

		return self::$obj;
	}


  function __construct() {
		$this->_confbridge['general'] = array();
		$this->_confbridge['user'] = array();
		$this->_confbridge['user']['default_user'] = array();
		$this->_confbridge['bridge'] = array();
		// ConfBridge plays its announcements in the language of the bridge profile, not the caller's:
		// Spanish, as asterisk.conf "defaultlanguage = es"
		$this->_confbridge['bridge']['default_bridge'] = array('language' => 'es');
		$this->_confbridge['menu'] = array();

		self::$obj = $this;
	}

	// devuelve el nombre de archivo a escribir
	function get_filename() {
		global $amp_conf;

		$files = array(
			'meetme_additional.conf',
		 	'confbridge_additional.conf',
		);

		return $files;
	}

	function addMeetme($room, $userpin, $adminpin='') {
		$this->_meetmes[$room] = $userpin.($adminpin != '' ? ','.$adminpin : '');
	}

	function addConfUser($section, $key, $value) {
		$this->_confbridge['user'][$section][$key] = $value;
	}

	function addConfBridge($section, $key, $value) {
		$this->_confbridge['bridge'][$section][$key] = $value;
	}

	function addConfMenu($section, $key, $value) {
		$this->_confbridge['menu'][$section][$key] = $value;
	}

	// devuelve la salida que va en el archivo
	function generateConf($file) {
		global $amp_conf;
		global $version;

		$output = "";

		switch ($file) {
		case 'meetme_additional.conf':
			if ($amp_conf['ASTCONFAPP'] == 'app_meetme' && !empty($this->_meetmes)) {
				foreach (array_keys($this->_meetmes) as $meetme) {
					$output .= 'conf => '.$meetme.",".$this->_meetmes[$meetme]."\n";
				}
			}
		break;
		case 'confbridge_additional.conf':
			if ($amp_conf['ASTCONFAPP'] != 'app_confbridge' || version_compare($version, '10', 'lt')) {
				break;
			}
			if (empty($this->_confbridge['general'])) {
				$output .= "[general]\n";
				$output .= ";This section reserved for future use\n";
				$output .= "\n";
			}
			// Valor predeterminado si no hay nada configurado
			if (empty($this->_confbridge['menu']['admin_menu'])) {
				$this->_confbridge['menu']['admin_menu'] = array(
					'*'  => 'playback_and_continue(conf-adminmenu)',
					'*1' => 'toggle_mute',
					'1'  => 'toggle_mute',
					'*2' => 'admin_toggle_conference_lock',
					'2'  => 'admin_toggle_conference_lock',
					'*3' => 'admin_kick_last',
					'3'  => 'admin_kick_last',
					'*4' => 'decrease_listening_volume',
					'4'  => 'decrease_listening_volume',
					'*6' => 'increase_listening_volume',
					'6'  => 'increase_listening_volume',
					'*7' => 'decrease_talking_volume',
					'7'  => 'decrease_talking_volume',
					'*8' => 'no_op',
					'8'  => 'no_op',
					'*9' => 'increase_talking_volume',
					'9'  => 'increase_talking_volume',
				);
			}
			// Valor predeterminado si no hay nada configurado
			if (empty($this->_confbridge['menu']['user_menu'])) {
				$this->_confbridge['menu']['user_menu'] = array(
					'*'  => 'playback_and_continue(conf-usermenu)',
					'*1' => 'toggle_mute',
					'1'  => 'toggle_mute',
					'*4' => 'decrease_listening_volume',
					'4'  => 'decrease_listening_volume',
					'*6' => 'increase_listening_volume',
					'6'  => 'increase_listening_volume',
					'*7' => 'decrease_talking_volume',
					'7'  => 'decrease_talking_volume',
					'*8' => 'leave_conference',
					'8'  => 'leave_conference',
					'*9' => 'increase_talking_volume',
					'9'  => 'increase_talking_volume',
				);
			}
			if (empty($this->_confbridge['menu']['user_menu'])) {
			}
			foreach (array('user','bridge','menu') as $type) {
				foreach ($this->_confbridge[$type] as $section => $settings) {
					$output .= "[" . $section . "]\n";
					$output .= "type = " . $type . "\n";
					foreach ($settings as $key => $value) {
						$output .= $key . " = " . $value . "\n";
					}
					$output .= "\n";
				}
			}
			if (empty($this->_confbridge['menu']['admin_menu'])) {
			}
			if (empty($this->_confbridge['menu']['user_menu'])) {
			}
		break;
		}
		return $output;
	}
}

// devuelve un arreglo asociativo con las claves 'destination' y 'description'
function conferences_destinations() {
	//obtener la lista de meetmes
	$results = conferences_list();

	// devuelve un arreglo asociativo con el destino y la descripción
	if (isset($results)) {
		foreach($results as $result){
			$extens[] = array('destination' => 'ext-meetme,'.$result['0'].',1', 'description' => $result['1']." &lt;".$result['0']."&gt;");
		}
		return $extens;
	} else {
		return null;
	}
}

function conferences_getdest($exten) {
	return array('ext-meetme,'.$exten.',1');
}

function conferences_getdestinfo($dest) {
	global $active_modules;

	if (substr(trim($dest),0,11) == 'ext-meetme,') {
		$exten = explode(',',$dest);
		$exten = $exten[1];
		$thisexten = conferences_get($exten);
		if (empty($thisexten)) {
			return array();
		} else {
			//$type = isset($active_modules['announcement']['type'])?$active_modules['announcement']['type']:'setup';
			return array('description' => sprintf(__("Conference Room %s : %s"),$exten,$thisexten['description']),
			             'edit_url' => 'config.php?display=conferences&extdisplay='.urlencode($exten),
					);
		}
	} else {
		return false;
	}
}

function conferences_recordings_usage($recording_id) {
	global $active_modules;

	$results = sql("SELECT `exten`, `description` FROM `meetme` WHERE `joinmsg_id` = '$recording_id'","getAll",DB_FETCHMODE_ASSOC);
	if (empty($results)) {
		return array();
	} else {
		foreach ($results as $result) {
			$usage_arr[] = array(
				'url_query' => 'config.php?display=conferences&extdisplay='.urlencode($result['exten']),
				'description' => sprintf(__("Conference: %s"),$result['description']),
			);
		}
		return $usage_arr;
	}
}

/**
 * La aplicación de conferencia que el dialplan debe usar en esta ejecución.
 *
 * retrieve_conf cambia ASTCONFAPP cuando la aplicación configurada no está
 * cargada, pero ese cambio automático solo corre mientras el manager está activo. Se replica
 * aquí la misma detección (manager conectado + app_exists('meetme'); MeetMe se
 * eliminó en Asterisk 21+) para que una configuración app_meetme obsoleta tome la
 * rama de ConfBridge en lugar de emitir MeetMe(). $confapp y
 * $meetme_available pueden ser inyectados por los llamadores y las pruebas.
 *
 * @param string $confapp aplicación configurada (predeterminado: ASTCONFAPP)
 * @param bool $meetme_available si app_meetme está disponible
 * @return string la aplicación efectiva ('app_meetme'/'app_confbridge')
 */
function conferences_effective_confapp($confapp = null, $meetme_available = null) {
	global $amp_conf, $astman, $version;
	static $meetme_missing = false;

	if (is_null($confapp)) {
		$confapp = isset($amp_conf['ASTCONFAPP']) ? $amp_conf['ASTCONFAPP'] : '';
	}
	if (is_null($meetme_available)) {
		if (isset($version) && $version !== '' && version_compare($version, '21', 'ge')) {
			$meetme_available = false; // MeetMe se eliminó en Asterisk 21
		} elseif (is_object($astman) && $astman->connected()) {
			$meetme_available = $astman->app_exists('meetme');
		} else {
			$meetme_available = true; // nada que verificar, se conserva la aplicación configurada
		}
	}
	if ($confapp == 'app_meetme' && !$meetme_available) {
		if (!$meetme_missing) {
			$meetme_missing = true;
			error_log('conferences: ASTCONFAPP is app_meetme but MeetMe is not available, generating ConfBridge instead');
		}
		return 'app_confbridge';
	}
	return $confapp;
}

/* 	Genera el dialplan de conferences
	Lo llamamos con retrieve_conf
*/
function conferences_get_config($engine) {
	global $ext, $conferences_conf, $version, $amp_conf, $astman;
	
	$ast_ge_162 = version_compare($version, '1.6.2', 'ge');
	$ast_ge_10 = version_compare($version, '10', 'ge');
	
	switch($engine) {
		case "asterisk":
			// app_meetme configurada pero no disponible: tomar la rama de ConfBridge
			// en lugar de emitir MeetMe(). ext_meetme() elige su
			// aplicación de $amp_conf['ASTCONFAPP'], así que se cambia el valor
			// en tiempo de ejecución (retrieve_conf persiste el mismo cambio cuando el manager está
			// activo); las opciones, menús, hints y archivos de conf coinciden entonces.
			$effective_confapp = conferences_effective_confapp();
			if ($effective_confapp != $amp_conf['ASTCONFAPP']) {
				$amp_conf['ASTCONFAPP'] = $effective_confapp;
			}
			$ext->addInclude('from-internal-additional','ext-meetme',_dgettext('conferences','Conferences'));
			$contextname = 'ext-meetme';
			if(is_array($conflist = conferences_list())) {

				$ast_ge_14 = version_compare($version, "1.4","ge");
				
				// Iniciar la conferencia
				if ($amp_conf['ASTCONFAPP'] == 'app_confbridge' && $ast_ge_10) {
					$ext->add($contextname, 'STARTMEETME', '', new ext_execif('$["${MEETME_MUSIC}" != ""]','Set','CONFBRIDGE(user,music_on_hold_class)=${MEETME_MUSIC}'));
				} else {
					// SetMusicOnHold() ya no existe; CHANNEL(musicclass) funciona en todas las versiones soportadas de Asterisk
					$ext->add($contextname, 'STARTMEETME', '', new ext_execif('$["${MEETME_MUSIC}" != ""]','Set','CHANNEL(musicclass)=${MEETME_MUSIC}'));
				}
				$ext->add($contextname, 'STARTMEETME', '', new ext_setvar('GROUP(meetme)','${MEETME_ROOMNUM}'));
				$ext->add($contextname, 'STARTMEETME', '', new ext_gotoif('$[${MAX_PARTICIPANTS} > 0 && ${GROUP_COUNT(${MEETME_ROOMNUM}@meetme)}>${MAX_PARTICIPANTS}]','MEETMEFULL,1'));
				// No pasa nada con quietmode, simplemente se ignoran
				//
				if ($amp_conf['ASTCONFAPP'] == 'app_confbridge' && !$ast_ge_10) {
					$ext->add($contextname, 'STARTMEETME', '', new ext_set('CONFBRIDGE_JOIN_SOUND','beep'));
					$ext->add($contextname, 'STARTMEETME', '', new ext_set('CONFBRIDGE_LEAVE_SOUND','beeperr'));
				}
				if ($amp_conf['ASTCONFAPP'] == 'app_confbridge' && $ast_ge_10) {
					$ext->add($contextname, 'STARTMEETME', '', new ext_meetme('${MEETME_ROOMNUM}',',','${MENU_PROFILE}'));
				} else {
					$ext->add($contextname, 'STARTMEETME', '', new ext_meetme('${MEETME_ROOMNUM}','${MEETME_OPTS}','${PIN}'));
				}

				$ext->add($contextname, 'STARTMEETME', '', new ext_hangup(''));

				//meetme lleno
				$ext->add($contextname, 'MEETMEFULL', '', new ext_playback('im-sorry&conf-full&goodbye'));
				$ext->add($contextname, 'MEETMEFULL', '', new ext_hangup(''));
				
				// colgar para todo el contexto
				$ext->add($contextname, 'h', '', new ext_hangup(''));
				
				foreach($conflist as $item) {
					$room = conferences_get(ltrim($item['0']));
					
					$roomnum = ltrim($item['0']);
					$roomoptions = $room['options'];
					$roomusers = $room['users'];
					$roomuserpin = $room['userpin'];
					$roomadminpin = $room['adminpin'];
					if(isset($room['music']) && $room['music'] !='' && $room['music']!='inherit') {
						$music = $room['music'];
					} else {
						$music='${MOHCLASS}'; // heredar la clase moh del canal
					}
					if (isset($room['joinmsg_id']) && $room['joinmsg_id'] != '') {
						$roomjoinmsg = recordings_get_file($room['joinmsg_id']);
					} else {
						$roomjoinmsg = '';
					}

					if ($ast_ge_14) {
						$roomoptions = str_replace('i','I',$roomoptions);
					}
					if (!$ast_ge_14) {
						$roomoptions = str_replace('o','',$roomoptions);
						$roomoptions = str_replace('T','',$roomoptions);
					}
					
					// Agregar hint opcional
					if ($amp_conf['USEDEVSTATE']) {

						$hint_pre = $amp_conf['ASTCONFAPP'] == 'app_meetme' ? 'MeetMe' : 'confbridge';
						$ext->addHint($contextname, $roomnum, $hint_pre . ":" . $roomnum);
						$hints[] = $hint_pre . ":" . $roomnum;
					}
					// punto de entrada
					$ext->add($contextname, $roomnum, '', new ext_macro('user-callerid'));
					$ext->add($contextname, $roomnum, '', new ext_setvar('MEETME_ROOMNUM',$roomnum));
					$ext->add($contextname, $roomnum, '', new ext_setvar('MAX_PARTICIPANTS', $roomusers));
					$ext->add($contextname, $roomnum, '', new ext_setvar('MEETME_MUSIC',$music));
          $ext->add($contextname, $roomnum, '', new ext_gosub('1','s','sub-record-check',"conf,$roomnum," . (strstr($room['options'],'r') !== false ? 'always' : 'never')));
					$ext->add($contextname, $roomnum, '', new ext_gotoif('$["${DIALSTATUS}" = "ANSWER"]',($roomuserpin == '' && $roomadminpin == '' ? 'USER' : 'READPIN')));	
					$ext->add($contextname, $roomnum, '', new ext_answer(''));
					$ext->add($contextname, $roomnum, '', new ext_wait(1));
					
					// Manejar los PIN, si existen
					if ($roomuserpin != '' || $roomadminpin != '') {
						$ext->add($contextname, $roomnum, '', new ext_setvar('PINCOUNT','0'));
						$ext->add($contextname, $roomnum, 'READPIN', new ext_read('PIN','enter-conf-pin-number'));
						
						// userpin: debe hacerse siempre; de lo contrario, si solo hay un adminpin
						// no habría forma de entrar a la conferencia.
						$ext->add($contextname, $roomnum, '', new ext_gotoif('$[x${PIN} = x'.$roomuserpin.']','USER'));

						// pin de admin: existe
						if ($roomadminpin != '') {
							$ext->add($contextname, $roomnum, '', new ext_gotoif('$[x${PIN} = x'.$roomadminpin.']','ADMIN'));
						}

						// pin inválido
						$ext->add($contextname, $roomnum, '', new ext_setvar('PINCOUNT','$[${PINCOUNT}+1]'));
						$ext->add($contextname, $roomnum, '', new ext_gotoif('$[${PINCOUNT}>3]', "h,1"));
						$ext->add($contextname, $roomnum, '', new ext_playback('conf-invalidpin'));
						$ext->add($contextname, $roomnum, '', new ext_goto('READPIN'));
						
						// modo admin: solo válido si hay un pin de admin
						if ($roomadminpin != '') {
							if ($amp_conf['ASTCONFAPP'] == 'app_confbridge' && $ast_ge_10) {
								conferences_get_config_confbridge_helper($contextname, $roomnum, $roomoptions, 'admin');
							} else {
								$ext->add($contextname, $roomnum, 'ADMIN', new ext_setvar('MEETME_OPTS','aA'.str_replace('m','',$roomoptions)));
							}
							if ($roomjoinmsg != '') {  // reproducir el mensaje de ingreso si hay uno definido
								$ext->add($contextname, $roomnum, '', new ext_playback($roomjoinmsg));
							}
							$ext->add($contextname, $roomnum, '', new ext_goto('STARTMEETME,1'));							
						}
					}
					
					// modo usuario
					if ($amp_conf['ASTCONFAPP'] == 'app_confbridge' && $ast_ge_10) {
						conferences_get_config_confbridge_helper($contextname, $roomnum, $roomoptions, 'user');
					} else {
						$ext->add($contextname, $roomnum, 'USER', new ext_setvar('MEETME_OPTS',$roomoptions));
					}
					if ($roomjoinmsg != '') {  // reproducir el mensaje de ingreso si hay uno definido
						$ext->add($contextname, $roomnum, '', new ext_playback($roomjoinmsg));
					}
					$ext->add($contextname, $roomnum, '', new ext_goto('STARTMEETME,1'));
					
					// agregar configuración de meetme
					if ($amp_conf['ASTCONFAPP'] == 'app_meetme') {
						$conferences_conf->addMeetme($room['exten'],$room['userpin'],$room['adminpin']);
					}
				}

				$fcc = new featurecode('conferences', 'conf_status');
				$conf_code = $fcc->getCodeActive();
				unset($fcc);

				if ($conf_code != '') {
					$ext->add($contextname, $conf_code, '', new ext_hangup(''));
					if ($amp_conf['USEDEVSTATE']) {
						$ext->addHint($contextname, $conf_code, implode('&', $hints));
					}
				}
			}

		break;
	}
}

function conferences_get_config_confbridge_helper($contextname, $roomnum, $roomoptions, $user_type) {
	global $ext, $conferences_conf, $version, $amp_conf;

	$user_type = strtolower($user_type);
	if ($user_type == 'admin') {
		$ext->add($contextname, $roomnum, 'ADMIN', new ext_set('CONFBRIDGE(user,admin)','yes'));
		$ext->add($contextname, $roomnum, '', new ext_set('CONFBRIDGE(user,marked)','yes'));
	} else {
		$ext->add($contextname, $roomnum, 'USER', new ext_noop('User Options:'));
	}
	$options = str_split($roomoptions);
	foreach ($options as $opt) {
		switch ($opt) {
		case 'w':
			if ($user_type != 'admin') {
				$ext->add($contextname, $roomnum, '', new ext_set('CONFBRIDGE(user,wait_marked)','yes'));
				$ext->add($contextname, $roomnum, '', new ext_set('CONFBRIDGE(user,end_marked)','yes'));
			}
			break;
		case 'q':
			$ext->add($contextname, $roomnum, '', new ext_set('CONFBRIDGE(user,quiet)','yes'));
			break;
		case 'c':
			$ext->add($contextname, $roomnum, '', new ext_set('CONFBRIDGE(user,announce_user_count)','yes'));
			break;
		case 'i':
		case 'I':
			$ext->add($contextname, $roomnum, '', new ext_set('CONFBRIDGE(user,announce_join_leave)','yes'));
			break;
		case 'o':
			$ext->add($contextname, $roomnum, '', new ext_set('CONFBRIDGE(user,dsp_drop_silence)','yes'));
			break;
		case 'T':
			$ext->add($contextname, $roomnum, '', new ext_set('CONFBRIDGE(user,talk_detection_events)','yes'));
			break;
		case 'M':
			$ext->add($contextname, $roomnum, '', new ext_set('CONFBRIDGE(user,music_on_hold_when_empty)','yes'));
			break;
		case 's':
			if ($user_type == 'admin') {
				$ext->add($contextname, $roomnum, '', new ext_set('MENU_PROFILE','admin_menu'));
			} else {
				$ext->add($contextname, $roomnum, '', new ext_set('MENU_PROFILE','user_menu'));
			}
			break;
		case 'r':
			// Establecido por sub-record-check
			break;
		case 'm':
			if ($user_type != 'admin') {
				$ext->add($contextname, $roomnum, '', new ext_set('CONFBRIDGE(user,startmuted)','yes'));
			}
			break;
		}
	}
}

function conferences_check_extensions($exten=true) {
	$extenlist = array();
	if (is_array($exten) && empty($exten)) {
		return $extenlist;
	}
	$sql = "SELECT exten, description FROM meetme ";
	if (is_array($exten)) {
		$sql .= "WHERE exten in ('".implode("','",$exten)."')";
	}
	$sql .= " ORDER BY exten";
	$results = sql($sql,"getAll",DB_FETCHMODE_ASSOC);

	foreach ($results as $result) {
		$thisexten = $result['exten'];
		$extenlist[$thisexten]['description'] = _dgettext("conferences","Conference: ").$result['description'];
		$extenlist[$thisexten]['status'] = 'INUSE';
		$extenlist[$thisexten]['edit_url'] = 'config.php?display=conferences&extdisplay='.urlencode($thisexten);
	}
	return $extenlist;
}

//obtener las extensiones meetme existentes
function conferences_list() {
	$results = sql("SELECT exten,description FROM meetme ORDER BY exten","getAll",DB_FETCHMODE_ASSOC);
	foreach($results as $result){
		// verificar si estamos dentro del rango del usuario AMP actual.
		if (isset($result['exten']) && checkRange($result['exten'])){
			// devolver el destino de dialplan de este elemento y la descripción
			$extens[] = array($result['exten'],$result['description']);
		}
	}
	if (isset($extens)) {
		return $extens;
	} else {
		return null;
	}
}

function conferences_get($account){
  global $db;
	//obtener todas las variables del meetme
	$results = sql("SELECT exten,options,userpin,adminpin,description,joinmsg_id,music,users FROM meetme WHERE exten = '".$db->escapeSimple($account)."'","getRow",DB_FETCHMODE_ASSOC);
	return $results;
}

function conferences_del($account){
	global $db;
	$results = sql("DELETE FROM meetme WHERE exten = '".$db->escapeSimple($account)."'","query");
}

function conferences_add($account,$name,$userpin,$adminpin,$options,$joinmsg_id=null,$music='',$users=0){
	global $active_modules;
	global $db;
	$account    = $db->escapeSimple($account);
	$name       = $db->escapeSimple($name);
	$userpin    = $db->escapeSimple($userpin);
	$adminpin   = $db->escapeSimple($adminpin);
	$options    = $db->escapeSimple($options);
	$joinmsg_id = $db->escapeSimple($joinmsg_id);
	$music      = $db->escapeSimple($music);
	$users      = $db->escapeSimple($users);
	$results = sql("INSERT INTO meetme (exten,description,userpin,adminpin,options,joinmsg_id,music,users) values (\"$account\",\"$name\",\"$userpin\",\"$adminpin\",\"$options\",".intval($joinmsg_id).",\"$music\",\"$users\")");
}
?>
