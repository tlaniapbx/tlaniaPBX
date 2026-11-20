#!/usr/bin/php -q
<?php
//	License for all code of this IssabelPBX module can be found in the license file inside the module directory
//  Copyright (C) 2012 HEHE Enterprises, LLC d.b.a. i9 Technologies
//	Copyright 2013 Schmooze Com Inc.
//
//Inicializar IssabelPBX
$bootstrap_settings['issabelpbx_auth'] = false;
if(!@include_once(getenv('ISSABELPBX_CONF') ? getenv('ISSABELPBX_CONF') : '/etc/issabelpbx.conf')) {
	include_once('/etc/asterisk/issabelpbx.conf');
}

$ot_debug = true;

ot_debug("Starting...");
$channel = $argv[1];

$astman->SetVar($channel, "ONETOUCH_REC_SCRIPT_STATUS", "STARTED");

ot_debug("Channel: {$channel}");

//Intentar determinar la extensión
ot_debug("Gathering variables");
$pickupExten = getVariable($channel, "PICKUP_EXTEN");
$callFileName = getVariable($channel, "CALLFILENAME");
$thisExtension = getVariable($channel, "THISEXTEN");
$realCallerIdNum = getVariable($channel, "REALCALLERIDNUM");
$fromExten = getVariable($channel, "FROMEXTEN");
if ($fromExten == '') {
	$fromExten = $realCallerIdNum;
}
$callFileNameParts = explode("-", $callFileName);
$callFileNameExten = $callFileNameParts[1];
$callFileNameType = $callFileNameParts[0];

ot_debug("PICKUP_EXTEN: {$pickupExten}");
ot_debug("CALLFILENAME: {$callFileName}");
ot_debug("THISEXTEN: {$thisExtension}");
ot_debug("REALCALLERIDNUM: {$realCallerIdNum}");
ot_debug("FROMEXTEN: {$fromExten}");
ot_debug("callFileNameExten: {$callFileNameExten}");
ot_debug("callFileNameType: {$callFileNameType}");

ot_debug("Checking pickup extension");
if($pickupExten != "") {
	ot_debug("Setting THISEXTEN to {$callFileNameExten}");
	$astman->SetVar($channel, "THISEXTEN", $callFileNameExten);
	$thisExtension = $callFileNameExten;
}

ot_debug("Checking this extension");
if($thisExtension == "") {
	$thisExtension = ($realCallerIdNum == "" ? $callFileNameExten : $fromExten);
	ot_debug("Setting THISEXTEN to {$thisExtension}");
	$astman->SetVar($channel, "THISEXTEN", $thisExtension);
}

// Problemas con la transferencia asistida:
//
// Las pruebas han revelado casos en que thisExtension termina derivándose de la extensión que
// llamó a esta extensión, en un escenario donde el llamante original hace una transferencia asistida a otro lugar.
// Por eso nos tomamos el trabajo extra de verificar si el objeto DEVICE del usuario sospechado
// coincide con el canal conectado.
//
// Si NO coincide, buscamos entre TODOS los registros de marcado DEVICE para ver si alguno coincide con
// este canal y, de ser así, revisamos su usuario asignado para identificar quién es.
//

// Asegurémonos de que $thisExtension coincida con nuestro dispositivo
//
$device = $astman->database_get("AMPUSER/{$thisExtension}", "device");
ot_debug("Checking to make sure thisExtension is correct, Got device(s) $device");
$devices = explode('&',$device);
$channelComponents = explode('-', $channel);
$baseChannel = $channelComponents[0];
$dev_confirmed=false;
// en caso de que haya varios dispositivos definidos en la forma 222&322
foreach ($devices as $dev) {
	$dial = $astman->database_get("DEVICE/{$dev}", "dial");
	ot_debug("checking device $dev got dial $dial");
	if (strcasecmp($dial, $baseChannel) == 0) {
		$dev_confirmed = true;
		ot_debug("Found $dev same as $channel so we are good");
		break;
	}
}
// Si no lo hemos confirmado, busquemos en todo el arreglo DEVICE para ver si hay una cadena de marcado que coincida
//
if (!$dev_confirmed) {
	ot_debug("thisExension $thisExtension is suspicious, checking for a better match");
	$all_devices = $astman->database_show('DEVICE');
	foreach ($all_devices as $key => $dial) {
		$myvar = explode('/',trim($key,'/'));
		if (!empty($myvar[2]) && $myvar[2] == 'dial') {
			//ot_debug("Checking DEVICE/{$myvar[1]}");
			if (strcasecmp($dial, $baseChannel) == 0) {
				// encontramos un DEVICE cuya cadena de marcado coincide; con suerte tiene un usuario asignado
				$user = $astman->database_get("DEVICE/{$myvar[1]}", "user");
				ot_debug("We found device {$myvar[1]} to match our channel with user: $user");
				if ($user != '') {
					$dev_confirmed = true;
					$thisExtension = $user;
					ot_debug("Changed thisExtension to $thisExtension");
					// no estaba claro si debíamos cambiarlo de vuelta en el canal, ya que podría crear un comportamiento indeterminado en otras partes
					break;
				} else {
					ot_debug("No user specified, unable to track a better user to this device");
					break;
				}
			}
		}
	}
}

//Revisar la configuración bajo demanda de la extensión
ot_debug("Checking on demand setting");
$extenRecordingOnDemand = $astman->database_get("AMPUSER/{$thisExtension}/recording", "ondemand");
ot_debug("AMPUSER/{$thisExtension}/recording/ondemand: {$extenRecordingOnDemand}");
if($callFileNameType == "exten" && $extenRecordingOnDemand != "enabled") {
	ot_debug("On demand setting off exiting");
	$astman->SetVar($channel, "ONETOUCH_REC_SCRIPT_STATUS", "ON_DEMAND_SETTING_DISABLED");
	exit(0);
}

//Obtener el peer del puente
$bridgePeer = getVariable($channel, "BRIDGEPEER");
ot_debug("BRIDGEPEER: {$bridgePeer}");

if($bridgePeer=="" || $channel=="") {
    exit(0);
}

$myMaster = getVariable($channel, "MASTER_CHANNEL(CHANNEL(name))");
//ot_debug("myMaster: {$myMaster}");
$theirMaster = getVariable($bridgePeer, "MASTER_CHANNEL(CHANNEL(name))");
//ot_debug("theirMaster: {$theirMaster}");

// Determinar quién es el 'MasterChannel': en el caso más simple hay un
// canal maestro real. De lo contrario veamos si ya nos topamos con este dilema
// y etiquetamos a alguien con la variable MASERONETOUCH. Si no, veamos
// qué canal heredó la variable ONETOUCH_RECFILE, si alguno, y por último
// elijamos 'nosotros' si todo lo demás falla.
//
if (($myMaster == $theirMaster) && ($myMaster == $channel) || ($myMaster == $brdigePeer)) {
	// Como estos coinciden, hubo una relación real de canal maestro; de lo contrario estos
	// habría sido simplemente el canal de cada lado del puente. Quizás haya
	// una forma más CONCLUYENTE de determinar tal relación???
	//
	$masterChannel = $myMaster;
	ot_debug("There is a real Master Channel: {$masterChannel}");
} else {
	$masterOneTouchUs = getVariable($channel, "MASTERONETOUCH");
	$masterOneTouchThem = getVariable($bridgePeer, "MASTERONETOUCH");
	if ($masterOneTouchUs) {
		$masterChannel = $channel;
		ot_debug("We were previsously designaged Master because of MASTERONETOUCH");
	} else if ($masterOneTouchThem) {
		$masterChannel = $bridgePeer;
		ot_debug("They were previsously designaged Master because of MASTERONETOUCH");
	} else if (getVariable($bridgePeer, "ONETOUCH_RECFILE") != '') {
		$masterChannel = $bridgePeer;
		$astman->SetVar($masterChannel, "MASTERONETOUCH", 'TRUE');
		ot_debug("No conclusive master but they have ONETOUCH_RECFILE defined so let's designate them");
	} else {
		// O ONETOUCH_RECFILE está establecido para nosotros o no; de cualquier modo ... etiquetar, ¡somos nosotros!
		//
		$masterChannel = $channel;
		$astman->SetVar($masterChannel, "MASTERONETOUCH", 'TRUE');
		ot_debug("No conclusive master so either we have MASTERONETOUCH defined or no one does, so we do now:)");
	}
}

//Si el canal ya se está grabando, detener la grabación
ot_debug("Checking if channel is already recording");
$masterChannelOneTouchRec = getVariable($masterChannel, "ONETOUCH_REC");
ot_debug("MASTER_CHANNEL(ONETOUCH_REC): {$masterChannelOneTouchRec}");
if($masterChannelOneTouchRec == "RECORDING") {
	ot_debug("Stop recording channel");
	$astman->stopmixmonitor($channel, rand());
	// Se establece en ambos canales por si luego una de las partes hace un park o una transferencia asistida
	$astman->SetVar($channel, "ONETOUCH_REC", "PAUSED");
	$astman->SetVar($bridgePeer, "ONETOUCH_REC", "PAUSED");
	$astman->SetVar($channel, "REC_STATUS", "PAUSED");
	$astman->SetVar($bridgePeer, "REC_STATUS", "PAUSED");

	// TODO: ¿puede estar en blanco en este punto?
	//
	if($thisExtension == "") {
		$dialPeerNumber = getVariable($channel, "DIALEDPEERNUMBER");
		ot_debug("DIALEDPEERNUMBER: {$dialPeerNumber}");
		$thisExtension = ($realCallerIdNum == "" ? $dialPeerNumber : $fromExten);
		$astman->SetVar($channel, "THISEXTEN", $thisExtension);
	}
	$astman->SetVar($channel, "ONETOUCH_REC_SCRIPT_STATUS", "RECORDING_PAUSED");
	exit(0);
}

//Si la política de grabación es nunca, salir
ot_debug("Checking recording polcy");
$masterChannelRecPolicyMode = getVariable($masterChannel, "REC_POLICY_MODE");
ot_debug("MASTER_CHANNEL(REC_POLICY_MODE): {$masterChannelRecPolicyMode}");
if($masterChannelRecPolicyMode == "never") {
	ot_debug("Recording polcy is never exiting");
	$astman->SetVar($channel, "ONETOUCH_REC_SCRIPT_STATUS", "POLICY_IS_NEVER");
	exit(0);
}

//Revisar la configuración de grabación one touch
ot_debug("Checking one touch recording");
$masterChannelRecStatus = getVariable($masterChannel, "REC_STATUS");
ot_debug("MASTER_CHANNEL(REC_STATUS): {$masterChannelRecStatus}");
if($masterChannelOneTouchRec == "" && $masterChannelRecStatus == "RECORDING") {
	ot_debug("One touch recording is blank exiting");
	$astman->SetVar($channel, "ONETOUCH_REC_SCRIPT_STATUS", "MASTER_CHANNEL_STATUS_IS_RECORDING");
	exit(0);
}

//Iniciar la grabación del canal
ot_debug("Recording Channel");
$mixMonDir = getVariable($channel, "MIXMON_DIR");
$year = getVariable($channel, "YEAR");
$month = getVariable($channel, "MONTH");
$day = getVariable($channel, "DAY");
$mixMonFormat = getVariable($channel, "MIXMON_FORMAT");
$mixMonPost = getVariable($channel, "MIXMON_POST");
ot_debug("MIXMON_DIR: {$mixMonDir}");
ot_debug("YEAR: {$year}");
ot_debug("MONTH: {$month}");
ot_debug("DAY: {$day}");
ot_debug("MIXMON_FORMAT: {$mixMonFormat}");
ot_debug("MIXMON_POST: {$mixMonPost}");

// Se establece en ambos canales por si luego una de las partes hace un park o una transferencia asistida
$astman->SetVar($bridgePeer, "ONETOUCH_REC", "RECORDING");
$astman->SetVar($channel, "ONETOUCH_REC", "RECORDING");
$astman->SetVar($bridgePeer, "REC_STATUS", "RECORDING");
$astman->SetVar($channel, "REC_STATUS", "RECORDING");
$astman->SetVar($channel, "AUDIOHOOK_INHERIT(MixMonitor)", "yes");
$astman->SetVar($bridgePeer, "AUDIOHOOK_INHERIT(MixMonitor)", "yes");
$astman->mixmonitor($channel, "{$mixMonDir}{$year}/{$month}/{$day}/{$callFileName}.{$mixMonFormat}", "a", $mixMonPost, rand());

//Establecer el formato de monitor y el nombre de archivo para la entrada del cdr
ot_debug("Setting CDR info");
$monFmt = ($mixMonFormat != "" ? $mixMonFormat : "wav");
$astman->SetVar($channel, "MON_FMT", $monFmt);
$astman->SetVar($bridgePeer, "CDR(recordingfile)", "{$callFileName}.{$monFmt}");
$astman->SetVar($channel, "CDR(recordingfile)", "{$callFileName}.{$monFmt}");

// Las siguientes 2 líneas tratan un bug de Asterisk 1.8 que no establece el archivo de grabación del CDR tras colgar
$astman->SetVar($bridgePeer, "ONETOUCH_RECFILE", "{$callFileName}.{$monFmt}");
$astman->SetVar($channel, "ONETOUCH_RECFILE", "{$callFileName}.{$monFmt}");

$astman->SetVar($channel, "ONETOUCH_REC_SCRIPT_STATUS", "RECORDING_STARTED");

//Función para obtener variable
function getVariable($channel, $varName) {
	global $astman;

	$results = $astman->GetVar($channel, $varName, rand());

	if($results["Response"] != "Success"){
		ot_debug("Failed to get var {$varName} exiting");
		exit(1);
	}

	return $results["Value"];
}

function ot_debug($string) {
	global $ot_debug;
	if ($ot_debug) {
		dbug($string);
		echo "$string\n";
	}
}

?>
