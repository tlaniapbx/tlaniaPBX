<?php /* $Id: functions.inc.php 175 2006-10-03 19:12:39Z plindheimer $ */
/*
 * Tlania PBX
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Modified by Tlania: product name changed to Tlania; comments translated to Spanish; ported to PHP 8.5 and Asterisk 24; security and SQL fixes.
 * Modifications Copyright (c) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: Copyright 2013 Schmooze Com Inc.
 * SPDX-FileCopyrightText: Copyright (C) 2006 Philippe Lindheimer
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
if (!defined('TLANIAPBX_IS_AUTH')) { die('No direct script access allowed'); }
//	License for all code of this IssabelPBX module can be found in the license file inside the module directory
//	Copyright 2013 Schmooze Com Inc.
//  Copyright (C) 2006 Philippe Lindheimer
//

/* 	Genera el dialplan de findmefollow
	Lo llamamos con retrieve_conf
*/

function findmefollow_destinations() {
	global $display;
	global $extdisplay;
	global $followme_exten;
	global $db;

	if ($display == 'findmefollow' && $followme_exten != '') {
		$extens[] = array('destination' => 'ext-local,'.$followme_exten.',dest', 'description' => __("Normal Extension Behavior"));
		return $extens;
	}
  if (($display != 'extensions' && $display != 'users') || !isset($extdisplay) || $extdisplay == '') {
		return null;
  }

  //TODO: es necesario hacer un join con user para obtener también el displayname

  //TODO: si extdisplay está establecido, ordenar de modo que el follow-me de esta extensión quede al inicio de la lista si lo tiene
  //      alternativamente, poner solo el follow-me de esta extensión, ya que no se debería poder forzar a otros y se puede usar su extensión
	//$results = findmefollow_list();
	$sql = 'SELECT grpnum FROM findmefollow WHERE grpnum = ?';
	$grpnum = $db->getOne($sql, array($extdisplay));
	if ($db->IsError($grpnum)) {
		die_tlaniapbx($grpnum->getDebugInfo());
	}
	
	// devuelve un arreglo asociativo con el destino y la descripción
	if ($grpnum != '') {
    $extens[] = array('destination' => 'ext-findmefollow,FM'.$grpnum.',1', 'description' => __("Force Follow Me"));
		return $extens;
	} else {
		return null;
  }
}

function findmefollow_get_config($engine) {
	global $ext;  // ¿es esta la mejor forma de pasar esto?
	global $amp_conf;
	switch($engine) {
		case "asterisk":
			if ($amp_conf['USEDEVSTATE']) {
				$ext->addGlobal('FMDEVSTATE','TRUE');
			}

			$fcc = new featurecode('findmefollow', 'fmf_toggle');
			$fmf_code = $fcc->getCodeActive();
			unset($fcc);

			if ($fmf_code != '') {
				findmefollow_fmf_toggle($fmf_code);
			}

			$ext->addInclude('from-internal-additional','ext-findmefollow',_dgettext('findmefollow','Follow Me'));
			$ext->addInclude('from-internal-additional','fmgrps',_dgettext('findmefollow','Follow Me Groups'));
			$contextname = 'ext-findmefollow';

			// Antes de crear todos los contextos, hagamos una lista de hints si es necesario
			//
			if ($amp_conf['USEDEVSTATE'] && $fmf_code != '') {
				$device_list = core_devices_list("all", 'full', true);
				if(is_array($device_list)) {
					foreach ($device_list as $device) {
			          if ($device['tech'] == 'sip' || $device['tech'] == 'iax2' || $device['tech'] == 'pjsip') {
						  $ext->add($contextname, $fmf_code.$device['id'], '', new ext_goto("1",$fmf_code,"app-fmf-toggle"));
						  $ext->addHint($contextname, $fmf_code.$device['id'], "Custom:FOLLOWME".$device['id']);
        			  }
					}
				}
			}

			$ringlist = findmefollow_full_list();
			if (is_array($ringlist)) {
				foreach($ringlist as $item) {
					$grpnum = ltrim($item['0']);
					if ($grpnum == "") {
						continue;
					}
					$grp = findmefollow_get($grpnum);
					
					$strategy = $grp['strategy'];
					$grptime = $grp['grptime'];
					$grplist = $grp['grplist'];
					$postdest = $grp['postdest'];
					$grppre = (isset($grp['grppre'])?$grp['grppre']:'');
					$annmsg_id = $grp['annmsg_id'];
					$dring = $grp['dring'];

					$needsconf = $grp['needsconf'];
					$remotealert_id = $grp['remotealert_id'];
					$toolate_id = $grp['toolate_id'];
					$ringing = $grp['ringing'];
					$pre_ring = $grp['pre_ring'];

					if($ringing == 'Ring' || empty($ringing) ) {
						$dialopts = '${DIAL_OPTIONS}';
					} else {
						// Necesitamos la variable DIAL_OPTIONS
            if (!isset($sops)) {
						  $sops = sql("SELECT value from globals where variable='DIAL_OPTIONS'", "getRow");
            }
						$dialopts = "m({$ringing})".str_replace('r', '', $sops[0]);
					}

					// Los destinos directos a Follow-Me llegan aquí sin pasar por la verificación condicional de followme/ddial
					//
					$ext->add($contextname, 'FM'.$grpnum, '', new ext_goto("FM$grpnum","$grpnum"));

					//
					// Si followme está configurado para que el marcado por extensión vaya a la extensión y no a followme,
					// ir allí. Esto se usa a menudo en la funcionalidad VmX Locater cuando el usuario no quiere que followme
					// se llame automáticamente sino solo si el llamante lo elige como alternativa a ir al buzón de voz
					//
					$ext->add($contextname, $grpnum, '', new ext_gotoif('$[ "${DB(AMPUSER/'.$grpnum.'/followme/ddial)}" = "EXTENSION" ]', 'ext-local,'.$grpnum.',1'));
					$ext->add($contextname, $grpnum, 'FM'.$grpnum, new ext_macro('user-callerid'));

					$ext->add($contextname, $grpnum, '', new ext_set('DIAL_OPTIONS','${DIAL_OPTIONS}I'));
					$ext->add($contextname, $grpnum, '', new ext_set('CONNECTEDLINE(num)', $grpnum));
					$cidnameval = '${DB(AMPUSER/' . $grpnum . '/cidname)}';
					if ($amp_conf['AST_FUNC_PRESENCE_STATE'] && $amp_conf['CONNECTEDLINE_PRESENCESTATE']) {
						$ext->add($contextname, $grpnum, '', new ext_gosub('1', 's', 'sub-presencestate-display', $grpnum));
						$cidnameval.= '${PRESENCESTATE_DISPLAY}';
					}
					$ext->add($contextname, $grpnum, '', new ext_set('CONNECTEDLINE(name,i)', $cidnameval));
					$ext->add($contextname, $grpnum, '', new ext_set('FM_DIALSTATUS','${EXTENSION_STATE(' .$grpnum. '@ext-local)}'));
					$ext->add($contextname, $grpnum, '', new ext_set('__EXTTOCALL','${EXTEN}'));
					$ext->add($contextname, $grpnum, '', new ext_set('__PICKUPMARK','${EXTEN}'));

					// bloquear el buzón de voz hasta que se conteste el teléfono, momento en que debe llamarse a un macro en la línea
					// que contesta para limpiar esta marca y permitir transferencias posteriores, si ya la estableció el llamante
					// entonces no cambiar.
					//
					$ext->add($contextname, $grpnum, '', new ext_macro('blkvm-setifempty'));
					$ext->add($contextname, $grpnum, '', new ext_gotoif('$["${GOSUB_RETVAL}" = "TRUE"]', 'skipov'));
					$ext->add($contextname, $grpnum, '', new ext_macro('blkvm-set','reset'));
					$ext->add($contextname, $grpnum, '', new ext_setvar('__NODEST', ''));

					// Recordar si NODEST se estableció después, pero limpiarlo por si la llamada se contesta, para que las transferencias posteriores
					// las transferencias funcionen.
					//
					$ext->add($contextname, $grpnum, 'skipov', new ext_setvar('RRNODEST', '${NODEST}'));
					$ext->add($contextname, $grpnum, 'skipvmblk', new ext_setvar('__NODEST', '${EXTEN}'));

					$ext->add($contextname, $grpnum, '', new ext_gosubif('$[${DB_EXISTS(AMPUSER/'.$grpnum.'/followme/changecid)} = 1 & "${DB(AMPUSER/'.$grpnum.'/followme/changecid)}" != "default" & "${DB(AMPUSER/'.$grpnum.'/followme/changecid)}" != ""]', 'sub-fmsetcid,s,1'));


					// manejar el prefijo de CID del grupo
					if ($grppre != '') {
						// $ext->add($contextname, $grpnum, '', new ext_macro('prepend-cid', $grppre)); // MACRO DEPRECATION
						$ext->add($contextname, $grpnum, '', new ext_gosub('1','s','sub-prepend-cid', $grppre));
					}
					// cosas de grabación
					$ext->add($contextname, $grpnum, '', new ext_setvar('RecordMethod','Group'));

          // Nótese que no hay cancelación posterior porque, como caso especial de follow-me, si piden grabar debe mantenerse
          $ext->add($contextname, $grpnum, 'checkrecord', new ext_gosub('1','s','sub-record-check',"exten,$grpnum,"));

					// MODIFIED (PL)
					// Agregar Alert Info si está establecido, pero sin sobrescribir un valor ya establecido (podría venir de ringgroup, directdid, etc.)
					//
					if ((isset($dring) ? $dring : '') != '') {
						// Si ALERTINFO está establecido, saltar al siguiente comando set. Se modificó a dos líneas porque el
						// IF() anterior no podía manejar ':' como parte de la cadena. El salto a PRIORITY+2 permite no tener etiqueta de destino
						// que se necesita en la versión 2.3.
						$ext->add($contextname, $grpnum, '', new ext_gotoif('$["x${ALERT_INFO}"!="x"]','$[${PRIORITY}+2]'));
						$ext->add($contextname, $grpnum, '', new ext_setvar("__ALERT_INFO", str_replace(';', '\;', $dring) ));
					}
					// Si pre_ring está establecido, timbrar esta cantidad de segundos antes de continuar
					if ((isset($strategy) ? substr($strategy,0,strlen('ringallv2')) : '') != 'ringallv2') {
						$ext->add($contextname, $grpnum, '', new ext_gotoif('$[$[ "${DB(AMPUSER/'.$grpnum.'/followme/prering)}" = "0" ] | $[ "${DB(AMPUSER/'.$grpnum.'/followme/prering)}" = "" ]] ', 'skipsimple'));
						$ext->add($contextname, $grpnum, '', new ext_macro('simple-dial',$grpnum.',${DB(AMPUSER/'."$grpnum/followme/prering)}"));
					}

					// marcado de grupo
					$ext->add($contextname, $grpnum, 'skipsimple', new ext_setvar('RingGroupMethod',$strategy));
					$ext->add($contextname, $grpnum, '', new ext_setvar('_FMGRP',$grpnum));

                                        if ((isset($annmsg_id) ? $annmsg_id : '')) {
						$annmsg = recordings_get_file($annmsg_id);
						// siempre debería contestar antes de reproducir algo, ¿no?
						$ext->add($contextname, $grpnum, '', new ext_gotoif('$[$["${DIALSTATUS}" = "ANSWER"] | $["foo${RRNODEST}" != "foo"]]','DIALGRP'));			
						$ext->add($contextname, $grpnum, '', new ext_answer(''));
						$ext->add($contextname, $grpnum, '', new ext_wait(1));
						$ext->add($contextname, $grpnum, '', new ext_playback($annmsg));
					}

					// Crear el destino de confirmación
					$len=strlen($grpnum)+4;
					$remotealert = recordings_get_file($remotealert_id);
					$toolate = recordings_get_file($toolate_id);
					$ext->add("fmgrps", "_RG-{$grpnum}.", '', new ext_set('CDR_PROP(disable)', '1'));
					$ext->add("fmgrps", "_RG-{$grpnum}.", '', new ext_macro('dial','${DB(AMPUSER/'."$grpnum/followme/grptime)},$dialopts" . "U(macro-confirm^{$remotealert}^{$toolate}^{$grpnum})".',${EXTEN:'.$len.'}'));

					// Si grpconf == ENABLED llamar con confirmación; de lo contrario llamar normalmente
					$ext->add($contextname, $grpnum, 'DIALGRP', new 
					    ext_gotoif('$[("${DB(AMPUSER/'.$grpnum.'/followme/grpconf)}"="ENABLED") | ("${FORCE_CONFIRM}"!="") ]', 'doconfirm'));

					// Llamada normal
					if ((isset($strategy) ? substr($strategy,0,strlen('ringallv2')) : '') != 'ringallv2') {
						$ext->add($contextname, $grpnum, '', new ext_macro('dial','${DB(AMPUSER/'."$grpnum/followme/grptime)},$dialopts,".'${DB(AMPUSER/'."$grpnum/followme/grplist)}"));
					} else {
						$ext->add($contextname, $grpnum, '', new ext_macro('dial','$[ ${DB(AMPUSER/'.$grpnum.'/followme/grptime)} + ${DB(AMPUSER/'.$grpnum.'/followme/prering)} ],'.$dialopts.',${DB(AMPUSER/'.$grpnum.'/followme/grplist)}'));
					}
					$ext->add($contextname, $grpnum, '', new ext_goto('nextstep'));

					// Llamada con confirmación
					if ((isset($strategy) ? substr($strategy,0,strlen('ringallv2')) : '') != 'ringallv2') {
						$ext->add($contextname, $grpnum, 'doconfirm', new ext_macro('dial-confirm','${DB(AMPUSER/'."$grpnum/followme/grptime)},$dialopts,".'${DB(AMPUSER/'."$grpnum/followme/grplist)},".$grpnum));
					} else {
						$ext->add($contextname, $grpnum, 'doconfirm', new ext_macro('dial-confirm','$[ ${DB(AMPUSER/'.$grpnum.'/followme/grptime)} + ${DB(AMPUSER/'.$grpnum.'/followme/prering)} ],'.$dialopts.',${DB(AMPUSER/'.$grpnum.'/followme/grplist)},'.$grpnum));
					}

					$ext->add($contextname, $grpnum, 'nextstep', new ext_setvar('RingGroupMethod',''));

					// ¿La llamada vino de una cola o ringgroup? Si es así, no ir al destino, solo terminar y dejar que
					// la cola o ringgroup decida qué hacer a continuación
					//
					$ext->add($contextname, $grpnum, '', new ext_gotoif('$["foo${RRNODEST}" != "foo"]', 'nodest'));
					$ext->add($contextname, $grpnum, '', new ext_setvar('__NODEST', ''));
					$ext->add($contextname, $grpnum, '', new ext_set('__PICKUPMARK',''));
					$ext->add($contextname, $grpnum, '', new ext_macro('blkvm-clr'));

					/* NOANSWER:    NOT_INUSE 
					 * CHANUNAVAIL: UNAVAILABLE, UNKNOWN, INVALID (or DIALSTATUS=CHANUNAVAIL)
					 * BUSY:        BUSY, INUSE, RINGING, RINGINUSE, HOLDINUSE, ONHOLD
					 */
					$ext->add($contextname, $grpnum, '', new ext_noop_trace('FM_DIALSTATUS: ${FM_DIALSTATUS} DIALSTATUS: ${DIALSTATUS}'));
					$ext->add($contextname, $grpnum, '', new ext_set('DIALSTATUS',
						'${IF($["${FM_DIALSTATUS}"="NOT_INUSE"&"${DIALSTATUS}"!="CHANUNAVAIL"]?NOANSWER:'
						. '${IF($["${DIALSTATUS}"="CHANUNAVAIL"|"${FM_DIALSTATUS}"="UNAVAILABLE"|"${FM_DIALSTATUS}"="UNKNOWN"|"${FM_DIALSTATUS}"="INVALID"]?'
					 	. 'CHANUNAVAIL:BUSY)})}'));

					// ¿a dónde ir después?
					if ((isset($postdest) ? $postdest : '') != '') {
						$ext->add($contextname, $grpnum, '', new ext_goto($postdest));
					} else {
						$ext->add($contextname, $grpnum, '', new ext_hangup(''));
					}
					$ext->add($contextname, $grpnum, 'nodest', new ext_noop('SKIPPING DEST, CALL CAME FROM Q/RG: ${RRNODEST}'));
				}

        /*
          Configuraciones de ASTDB:
          AMPUSER/nnn/followme/changecid default | did | fixed | extern
          AMPUSER/nnn/followme/fixedcid XXXXXXXX

          changecid:
            default   - funciona como siempre, igual que si no estuviera presente
            fixed     - se establece al fixedcid
            extern    - se establece al fixedcid solo si la llamada viene del exterior
            did       - se establece al DID por el que entró la llamada o se deja como está, tratado como foráneo
            forcedid  - se establece al DID por el que entró la llamada o se deja como está, no tratado como foráneo
          
          EXTTOCALL   - tiene el número de extensión llamada; es frágil si desaparece, pero por ahora se usa
        */
        if (count($ringlist)) {
          $contextname = 'sub-fmsetcid';
          $exten = 's';
          $ext->add($contextname, $exten, '', new ext_goto('1','s-${DB(AMPUSER/${EXTTOCALL}/followme/changecid)}'));

          $exten = 's-fixed';
			    $ext->add($contextname, $exten, '', new ext_execif('$["${REGEX("^[\+]?[0-9]+$" ${DB(AMPUSER/${EXTTOCALL}/followme/fixedcid)})}" = "1"]', 'Set', '__TRUNKCIDOVERRIDE=${DB(AMPUSER/${EXTTOCALL}/followme/fixedcid)}'));
			    $ext->add($contextname, $exten, '', new ext_return(''));

          $exten = 's-extern';
			    $ext->add($contextname, $exten, '', new ext_execif('$["${REGEX("^[\+]?[0-9]+$" ${DB(AMPUSER/${EXTTOCALL}/followme/fixedcid)})}" == "1" & "${FROM_DID}" != ""]', 'Set', '__TRUNKCIDOVERRIDE=${DB(AMPUSER/${EXTTOCALL}/followme/fixedcid)}'));
			    $ext->add($contextname, $exten, '', new ext_return(''));

          $exten = 's-did';
			    $ext->add($contextname, $exten, '', new ext_execif('$["${REGEX("^[\+]?[0-9]+$" ${FROM_DID})}" = "1"]', 'Set', '__REALCALLERIDNUM=${FROM_DID}'));
			    $ext->add($contextname, $exten, '', new ext_return(''));

          $exten = 's-forcedid';
			    $ext->add($contextname, $exten, '', new ext_execif('$["${REGEX("^[\+]?[0-9]+$" ${FROM_DID})}" = "1"]', 'Set', '__TRUNKCIDOVERRIDE=${FROM_DID}'));
			    $ext->add($contextname, $exten, '', new ext_return(''));

          $exten = '_s-.';
					$ext->add($contextname, $exten, '', new ext_noop('Unknown value for AMPUSER/${EXTTOCALL}/followme/changecid of ${DB(AMPUSER/${EXTTOCALL}/followme/changecid)} set to "default"'));
					$ext->add($contextname, $exten, '', new ext_setvar('DB(AMPUSER/${EXTTOCALL}/followme/changecid)', 'default'));
			    $ext->add($contextname, $exten, '', new ext_return(''));
        }
			}
		break;
	}
}

function findmefollow_add($grpnum,$strategy,$grptime,$grplist,$postdest,$grppre,$annmsg_id,$dring,$needsconf,$remotealert_id,$toolate_id,$ringing,$pre_ring,$ddial,$changecid='default',$fixedcid='') {
	global $amp_conf;
	global $astman;
	global $db;

	if (empty($postdest)) {
		$postdest = "ext-local,$grpnum,dest";
	}

	$sql = "INSERT INTO findmefollow (grpnum, strategy, grptime, grppre, grplist, annmsg_id, postdest, dring, needsconf, remotealert_id, toolate_id, ringing, pre_ring) VALUES ('".$db->escapeSimple($grpnum)."', '".$db->escapeSimple($strategy)."', ".$db->escapeSimple($grptime).", '".$db->escapeSimple($grppre)."', '".$db->escapeSimple($grplist)."', ".intval($annmsg_id).", '".$db->escapeSimple($postdest)."', '".$db->escapeSimple($dring)."', '$needsconf', ".intval($remotealert_id).", ".intval($toolate_id).", '$ringing', '$pre_ring')";
	$results = sql($sql);

	if ($astman) {
		$astman->database_put("AMPUSER",$grpnum."/followme/prering",isset($pre_ring)?$pre_ring:'');
		$astman->database_put("AMPUSER",$grpnum."/followme/grptime",isset($grptime)?$grptime:'');
		$astman->database_put("AMPUSER",$grpnum."/followme/grplist",isset($grplist)?$grplist:'');

		$needsconf = isset($needsconf)?$needsconf:'';
		$confvalue = ($needsconf == 'CHECKED')?'ENABLED':'DISABLED';
		$astman->database_put("AMPUSER",$grpnum."/followme/grpconf",$confvalue);

		$ddial      = isset($ddial)?$ddial:'';
		$ddialvalue = ($ddial == 'CHECKED')?'EXTENSION':'DIRECT';
		$astman->database_put("AMPUSER",$grpnum."/followme/ddial",$ddialvalue);
		if ($amp_conf['USEDEVSTATE']) {
			$ddialstate = ($ddial == 'CHECKED')?'NOT_INUSE':'BUSY';

			$devices = $astman->database_get("AMPUSER", $grpnum . "/device");
			$device_arr = explode('&', $devices);
			foreach ($device_arr as $device) {
				$astman->set_global($amp_conf['AST_FUNC_DEVICE_STATE'] . "(Custom:FOLLOWME$device)", $ddialstate);
			}
		}

		$astman->database_put("AMPUSER",$grpnum."/followme/changecid",$changecid);
	  $fixedcid = preg_replace("/[^0-9\+]/" ,"", trim($fixedcid));
		$astman->database_put("AMPUSER",$grpnum."/followme/fixedcid",$fixedcid);
	} else {
		fatal("Cannot connect to Asterisk Manager as user ".$amp_conf["AMPMGRUSER"]." on ".($amp_conf["ASTMANAGERHOST"] ?? "localhost"));
	}
}

function findmefollow_del($grpnum) {
	global $amp_conf;
	global $astman;
	global $db;

	$results = sql("DELETE FROM findmefollow WHERE grpnum = '".$db->escapeSimple($grpnum)."'","query");

	if ($astman) {
		$astman->database_deltree("AMPUSER/".$grpnum."/followme");
	} else {
		fatal("Cannot connect to Asterisk Manager as user ".$amp_conf["AMPMGRUSER"]." on ".($amp_conf["ASTMANAGERHOST"] ?? "localhost"));
	}
}

function findmefollow_full_list() {
	$results = sql("SELECT grpnum FROM findmefollow ORDER BY CAST(grpnum as UNSIGNED)","getAll",DB_FETCHMODE_ASSOC);
	foreach ($results as $result) {
		if (isset($result['grpnum']) && checkRange($result['grpnum'])) {
			$grps[] = array($result['grpnum']);
		}
	}
	if (isset($grps))
		return $grps;
	else
		return null;
}

function findmefollow_list($get_all=false) {

	global $db;
	$sql = "SELECT grpnum FROM findmefollow ORDER BY CAST(grpnum as UNSIGNED)";
	$results = $db->getCol($sql);
	if(DB::IsError($results)) {
		$results = null;
	}
	if (isset($results)) {
		foreach($results as $result) {
			if ($get_all || checkRange($result)){
				$grps[] = $result;
			}
		}
	}
	if (isset($grps)) {
		return $grps;
	}
	else {
		return null;
	}
}

// Esto obtiene la lista de todos los usuarios activos para que la pantalla Find Me Follow pueda limitar las opciones solo a los usuarios creados.
// los arreglos devueltos contienen [0]:extensión [1]:nombre
//
// Esto se tomó directamente de la versión 1.x anterior; podría necesitar limpieza más adelante
//
function findmefollow_allusers() {
        global $db;
        $users = array();
        $sql = "SELECT extension,name FROM users ORDER BY extension";
        $results = $db->getAll($sql);
        if(DB::IsError($results)) {
                $results = null;
        }
        foreach($results as $result){
                if (checkRange($result[0])){
                        $users[] = array($result[0],$result[1]);
                }
        }
        if (isset($users)) sort($users);
        return $users;
}

// Solo consultar astdb si check_astdb no es 0. Por alguna razón, esto falla si el código del manager de asterisk
// se incluye (ejecuta) en todas las llamadas a esta función. Esto hace que no se genere en silencio el
// archivo extensions_additional.conf. page.findmefollow.php lo establece en 1, lo que significa que al ejecutar
// la GUI, cualquier cambio no reflejado en SQL se detectará y se escribirá de vuelta en SQL para que
// estén sincronizados. Idealmente, todo lo que cambie astdb debería cambiar SQL. (en cierto modo, ambos deberían
// no estar aquí pero ...
//
// Hay que volver en algún momento a confirmar que el error de $check_astdb sigue ahí y atenderlo.
// como variables como $ddial se introducen para estar solo en astdb, el arreglo de resultado no las incluirá
// si no se puede acceder a astdb. (Sospecho que en 2.2 y posteriores todo esto podría estar corregido).
//
function findmefollow_get($grpnum, $check_astdb=0) {
	global $amp_conf;
	global $astman;
	global $db;

	$results = $db->getRow("SELECT grpnum, strategy, grptime, grppre, grplist, annmsg_id, postdest, dring, needsconf, remotealert_id, toolate_id, ringing, pre_ring, voicemail FROM findmefollow INNER JOIN `users` ON `extension` = `grpnum` WHERE grpnum = ?", array($grpnum), DB_FETCHMODE_ASSOC);
	if (DB::IsError($results)) {
		die_tlaniapbx($results->getMessage());
	}
	if (empty($results)) {
		return array();
	}
	if (!isset($results['voicemail'])) {
		$results['voicemail'] = $db->getOne("SELECT `voicemail` FROM `users` WHERE `extension` = ?", array($grpnum));
		if (DB::IsError($results['voicemail'])) {
			die_tlaniapbx($results['voicemail']->getMessage());
		}
	}
	if (!isset($results['strategy'])) {
		$results['strategy'] = $amp_conf['FOLLOWME_RG_STRATEGY'];
	}

	if ($check_astdb) {
		if ($astman) {
			$astdb_prering = $astman->database_get("AMPUSER",$grpnum."/followme/prering");
			$astdb_grptime = $astman->database_get("AMPUSER",$grpnum."/followme/grptime");
			$astdb_grplist = $astman->database_get("AMPUSER",$grpnum."/followme/grplist");
			$astdb_grpconf = $astman->database_get("AMPUSER",$grpnum."/followme/grpconf");

      $astdb_changecid = strtolower($astman->database_get("AMPUSER",$grpnum."/followme/changecid"));
      switch($astdb_changecid) {
        case 'default':
        case 'did':
        case 'forcedid':
        case 'fixed':
        case 'extern':
          break;
        default:
          $astdb_changecid = 'default';
      }
      $results['changecid'] = $astdb_changecid;
      $fixedcid = $astman->database_get("AMPUSER",$grpnum."/followme/fixedcid");
	    $results['fixedcid'] = preg_replace("/[^0-9\+]/" ,"", trim($fixedcid));
		} else {
			fatal("Cannot connect to Asterisk Manager as user ".$amp_conf["AMPMGRUSER"]." on ".($amp_conf["ASTMANAGERHOST"] ?? "localhost"));
		}
			$astdb_ddial   = $astman->database_get("AMPUSER",$grpnum."/followme/ddial");                                     
		// Si los valores son distintos, usar lo que hay en astdb, ya que pudo haber cambiado.
		// Si sql no devolvió resultados para pre_ring/grptime, no está configurado, así que se restablecen
		// también los valores predeterminados de astdb
		//
		$changed=0;
    if (!isset($results['pre_ring'])) {
      $results['pre_ring'] = $astdb_prering = $amp_conf['FOLLOWME_PRERING'];
    }
    if (!isset($results['grptime'])) {
      $results['grptime'] = $astdb_grptime = $amp_conf['FOLLOWME_TIME'];
    }
    if (!isset($results['grplist'])) {
      $results['grplist'] = '';
    }
    if (!isset($results['needsconf'])) {
      $results['needsconf'] = '';
    }
		if (($astdb_prering != $results['pre_ring']) && ($astdb_prering >= 0)) {
			$results['pre_ring'] = $astdb_prering;
			$changed=1;
		}
		if (($astdb_grptime != $results['grptime']) && ($astdb_grptime > 0)) {
			$results['grptime'] = $astdb_grptime;
			$changed=1;
		}
		if ((trim($astdb_grplist) != trim($results['grplist'])) && (trim($astdb_grplist) != '')) {
			$results['grplist'] = $astdb_grplist;
			$changed=1;
		}

		if (trim($astdb_grpconf) == 'ENABLED') {
			$confvalue = 'CHECKED';
		} elseif (trim($astdb_grpconf) == 'DISABLED') {
			$confvalue = '';
		} else {
			//Valor falso, no debería llegar aquí, pero tratarlo como deshabilitado
			$confvalue = '';
		}
		if ($confvalue != trim($results['needsconf'])) {
			$results['needsconf'] = $confvalue;
			$changed=1;
		}

		// No está en sql, así que no hace falta verificación de coherencia
		//
		if (trim($astdb_ddial) == 'EXTENSION') {
			$ddial = 'CHECKED';
		} elseif (trim($astdb_ddial) == 'DIRECT') {
			$ddial = '';
		} else {
			// Si llega aquí, followme no debe estar establecido, así que usar el valor predeterminado
			$ddial = $amp_conf['FOLLOWME_DISABLED'] ? 'CHECKED' : '';
		}
		$results['ddial'] = $ddial;

		if ($changed) {
			$sql = "UPDATE findmefollow SET grptime = ?, grplist = ?, pre_ring = ?, needsconf = ? WHERE grpnum = ? LIMIT 1";
			$sql_results = $db->query($sql, array($results['grptime'], trim($results['grplist']), $results['pre_ring'], $results['needsconf'], $grpnum));
			if (DB::IsError($sql_results)) {
				die_tlaniapbx($sql_results->getMessage());
			}
		}
	} // fin de if check_astdb

	return $results;
}

function findmefollow_configpageinit($dispnum) {
	global $currentcomponent;
	global $amp_conf;

	if ( ($dispnum == 'users' || $dispnum == 'extensions') ) {
		$currentcomponent->addguifunc('findmefollow_configpageload');

		if (isset($amp_conf['FOLLOWME_AUTO_CREATE']) && $amp_conf['FOLLOWME_AUTO_CREATE']) {
			$action = isset($_REQUEST['action'])?$_REQUEST['action']:null;
			if ($action=="add") {
				$currentcomponent->addprocessfunc('findmefollow_configprocess', 8);
			}
		}
	}
}

function findmefollow_configpageload() {
    global $currentcomponent;

    $viewing_itemid =  isset($_REQUEST['extdisplay'])?$_REQUEST['extdisplay']:null;
    $action =  isset($_REQUEST['action'])?$_REQUEST['action']:null;
    if ( $viewing_itemid != '' && $action != 'del') {
        $set_findmefollow = findmefollow_list();
        $grpURL = htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES, 'UTF-8').'?'.'display=findmefollow&extdisplay=GRP-'.$viewing_itemid;
        if (is_array($set_findmefollow)) {
            if (in_array($viewing_itemid,$set_findmefollow)) {
                $grpTEXT = __("Edit Follow Me Settings");
                $icon = "fa-user";
            } else {
                $grpTEXT = __("Add Follow Me Settings");
                $icon = "fa-user-plus";
            }
        } else {
            $grpTEXT = __("Add Follow Me Settings");
            $icon = "fa-user-plus";
        }
        $label = '<span class="icon mr-1"><i class="fa '.$icon.'"></i></span>'.$grpTEXT;
        $currentcomponent->addguielem('_top', new gui_link('findmefollowlink', $label, $grpURL));
    }
}

// Si se crea automáticamente un followme para cada extensión, agregar las funciones de hook para
// extensiones y usuarios.
//
if (isset($amp_conf['FOLLOWME_AUTO_CREATE']) && $amp_conf['FOLLOWME_AUTO_CREATE']) {
	function findmefollow_configprocess() {
		global $amp_conf;

		//crear variables a partir de la solicitud
		$action = isset($_REQUEST['action'])?$_REQUEST['action']:null;
		$ext = isset($_REQUEST['extdisplay'])?$_REQUEST['extdisplay']:null;
		$extn = isset($_REQUEST['extension'])?$_REQUEST['extension']:null;

		if ($ext=='') { 
			$extdisplay = $extn; 
		} else {
			$extdisplay = $ext;
		} 
		if ($action == "add") {
			if (!isset($GLOBALS['abort']) || $GLOBALS['abort'] !== true) {

				$ddial = $amp_conf['FOLLOWME_DISABLED'] ? 'CHECKED' : '';
				findmefollow_add($extdisplay, $amp_conf['FOLLOWME_RG_STRATEGY'], $amp_conf['FOLLOWME_TIME'],
					$extdisplay, "", "", "", "", "", "", "","", $amp_conf['FOLLOWME_PRERING'], $ddial,'default','');
			}
		}
	}
}

// solo devolvemos el destino que otros módulos podrían usar, p. ej. extensions/users
function findmefollow_getdest($exten) {
	return array('ext-findmefollow,FM' . $exten . ',1');
}

function findmefollow_getdestinfo($dest) {
	if (substr(trim($dest),0,17) == 'ext-findmefollow,' || substr(trim($dest),0,10) == 'ext-local,' && substr(trim($dest),-4) == 'dest') {
		$grp = explode(',',$dest);
		$grp = ltrim($grp[1],'FM');
		$thisgrp = findmefollow_get($grp);
		if (empty($thisgrp)) {
			return array();
		} else {
			return array('description' => sprintf(__("Follow Me: %s"),urlencode($grp)),
			             'edit_url' => 'config.php?display=findmefollow&extdisplay=GRP-'.urlencode($grp),
								  );
		}
	} else {
		return false;
	}
}

function findmefollow_check_destinations($dest=true) {
	global $active_modules;
	global $db;

	$destlist = array();
	if (is_array($dest) && empty($dest)) {
		return $destlist;
	}
	$sql = "SELECT grpnum, postdest, name FROM findmefollow INNER JOIN users ON grpnum = extension ";
	$params = array();
	if ($dest !== true) {
		$sql .= "WHERE postdest in (" . implode(",", array_fill(0, count($dest), "?")) . ")";
		$params = $dest;
	}
	$results = $db->getAll($sql, $params, DB_FETCHMODE_ASSOC);
	if ($db->IsError($results)) {
		die_tlaniapbx($results->getDebugInfo());
	}

	//$type = isset($active_modules['announcement']['type'])?$active_modules['announcement']['type']:'setup';

	foreach ($results as $result) {
		$thisdest = $result['postdest'];
		$thisid   = $result['grpnum'];
		$destlist[] = array(
			'dest' => $thisdest,
			'description' => sprintf(__("Follow-Me: %s (%s)"),$thisid,$result['name']),
			'edit_url' => 'config.php?display=findmefollow&extdisplay=GRP-'.urlencode($thisid),
		);
	}
	return $destlist;
}

function findmefollow_change_destination($old_dest, $new_dest) {
	global $db;
	$sql = 'UPDATE findmefollow SET postdest = ? WHERE postdest = ?';
	$results = $db->query($sql, array($new_dest, $old_dest));
	if ($db->IsError($results)) {
		die_tlaniapbx($results->getDebugInfo());
	}
}


function findmefollow_recordings_usage($recording_id) {
	global $active_modules;
	global $db;

	$sql = 'SELECT `grpnum` FROM `findmefollow` WHERE `annmsg_id` = ? OR `remotealert_id` = ? OR `toolate_id` = ?';
	$results = $db->getAll($sql, array($recording_id, $recording_id, $recording_id), DB_FETCHMODE_ASSOC);
	if ($db->IsError($results)) {
		die_tlaniapbx($results->getDebugInfo());
	}
	if (empty($results)) {
		return array();
	} else {
		//$type = isset($active_modules['ivr']['type'])?$active_modules['ivr']['type']:'setup';
		foreach ($results as $result) {
			$usage_arr[] = array(
				'url_query' => 'config.php?display=findmefollow&extdisplay=GRP-'.urlencode($result['grpnum']),
				'description' => sprintf(__("Follow-Me User: %s"),$result['grpnum']),
			);
		}
		return $usage_arr;
	}
}

function findmefollow_fmf_toggle($c) {
	global $ext;
	global $amp_conf;
	global $version;

	$id = "app-fmf-toggle"; // El contexto a incluir
	$ext->addInclude('from-internal-additional', $id, _dgettext('findmefollow','Findme Follow Toggle')); // Agregar el include desde from-internal

	$ext->add($id, $c, '', new ext_goto('start','s',$id));
	$c = 's';

	$ext->add($id, $c, 'start', new ext_answer(''));
	$ext->add($id, $c, '', new ext_wait('1'));
	$ext->add($id, $c, '', new ext_macro('user-callerid'));

	$ext->add($id, $c, '', new ext_gotoif('$["${DB(AMPUSER/${AMPUSER}/followme/ddial)}" = "EXTENSION"]', 'activate'));
	$ext->add($id, $c, '', new ext_gotoif('$["${DB(AMPUSER/${AMPUSER}/followme/ddial)}" = "DIRECT"]', 'deactivate','end'));

	$ext->add($id, $c, 'deactivate', new ext_setvar('DB(AMPUSER/${AMPUSER}/followme/ddial)', 'EXTENSION'));
	if ($amp_conf['USEDEVSTATE']) {
		$ext->add($id, $c, '', new ext_setvar('STATE', 'NOT_INUSE'));
		$ext->add($id, $c, '', new ext_gosub('1', 'sstate', $id));
	}
	if ($amp_conf['FCBEEPONLY']) {
		$ext->add($id, $c, 'hook_off', new ext_playback('beep')); // $cmd,n,Playback(...)
	} else {
		$ext->add($id, $c, 'hook_off', new ext_playback('followme&de-activated'));
	}
	$ext->add($id, $c, 'end', new ext_macro('hangupcall'));

	$ext->add($id, $c, 'activate', new ext_setvar('DB(AMPUSER/${AMPUSER}/followme/ddial)', 'DIRECT'));
	if ($amp_conf['USEDEVSTATE']) {
		$ext->add($id, $c, '', new ext_setvar('STATE', 'INUSE'));
		$ext->add($id, $c, '', new ext_gosub('1', 'sstate', $id));
	}
	if ($amp_conf['FCBEEPONLY']) {
		$ext->add($id, $c, 'hook_on', new ext_playback('beep')); // $cmd,n,Playback(...)
	} else {
		$ext->add($id, $c, 'hook_on', new ext_playback('followme&activated'));
	}
	$ext->add($id, $c, '', new ext_macro('hangupcall'));

	if ($amp_conf['USEDEVSTATE']) {
	$c = 'sstate';
		$ext->add($id, $c, '', new ext_dbget('DEVICES','AMPUSER/${AMPUSER}/device'));
		$ext->add($id, $c, '', new ext_gotoif('$["${DEVICES}" = "" ]', 'return'));
		$ext->add($id, $c, '', new ext_setvar('LOOPCNT', '${FIELDQTY(DEVICES,&)}'));
		$ext->add($id, $c, '', new ext_setvar('ITER', '1'));
    $ext->add($id, $c, 'begin', new ext_setvar($amp_conf['AST_FUNC_DEVICE_STATE'].'(Custom:FOLLOWME${CUT(DEVICES,&,${ITER})})','${STATE}'));
		$ext->add($id, $c, '', new ext_setvar('ITER', '$[${ITER} + 1]'));
		$ext->add($id, $c, '', new ext_gotoif('$[${ITER} <= ${LOOPCNT}]', 'begin'));
		$ext->add($id, $c, 'return', new ext_return());
	}
}

/**
 * Limpia la lista de números de Sígueme capturada en el formulario (una entrada por línea):
 * quita los espacios y el formato del número (guiones, puntos y paréntesis), el # de la propia
 * extensión, las entradas vacías y los duplicados. Una entrada con cualquier otro carácter (por
 * ejemplo «abc» o «55x») se descarta completa en lugar de guardarse recortada («55»).
 * Devuelve array(lista, descartadas), donde descartadas son esas entradas, para avisar al usuario.
 */
function findmefollow_clean_grplist($text, $extdisplay) {
    $list = array();
    $discarded = array();
    foreach (explode("\n", (string)$text) as $entry) {
        $entry = trim($entry);
        if (preg_match("/[^0-9#*+\s().-]/", $entry)) {
            $discarded[] = $entry;
            continue;
        }
        $clean = preg_replace("/[^0-9#*+]/", "", $entry);
        if ($clean == ltrim($extdisplay,'GRP-').'#') {
            $clean = rtrim($clean,'#');
        }
        if ($clean == "") {
            if ($entry != "") {
                $discarded[] = $entry;
            }
            continue;
        }
        $list[] = $clean;
    }
    return array(array_values(array_unique($list)), $discarded);
}

?>
