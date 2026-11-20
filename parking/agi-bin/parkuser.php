#!/usr/bin/php -q
<?php
//	License for all code of this IssabelPBX module can be found in the license file inside the module directory
//	Copyright 2013 Schmooze Com Inc.
//

require_once "phpagi.php";
require_once "phpagi-asmanager.php";

if (!function_exists('issabelpbx_amportal_setting')) {
	/* Lee un ajuste de amportal.conf como lo hace load_amportal_conf de
	 * issabelpbx_engine (amportal_generate lo escribe, retrieve_conf lo reescribe en cada
	 * recarga): líneas KEY=value (se acepta un prefijo "export " y espacios
	 * alrededor de "="), gana la última; un valor dentro de un único
	 * par de comillas dobles o simples se toma literalmente; de lo contrario
	 * se descartan los espacios sin escapar al final y cada "\c" se lee como "c"
	 * (amportal_generate escribe "\\", "\ " y un "\"" o "\'" inicial).
	 * AMPDBPASS y AMPMGRPASS no son globales del dialplan: Asterisk las imprimiría
	 * en el log completo. Devuelve '' cuando falta el archivo o la clave,
	 * o el valor está vacío, y entonces lo informa una vez por clave y archivo en
	 * stderr (el log de Asterisk para un AGI), nombrando la clave y el archivo,
	 * nunca un valor. */
	function issabelpbx_amportal_setting($key, $file = '/etc/amportal.conf') {
		static $reported = array();
		$lines = is_readable($file) ? file($file, FILE_IGNORE_NEW_LINES) : false;
		$value = '';
		foreach ($lines === false ? array() : $lines as $line) {
			$line = ltrim(rtrim($line, "\r"));
			if (!preg_match('/^(?:export[[:space:]]+)?([^=]*)=(.*)$/s', $line, $m) || rtrim($m[1]) !== $key) {
				continue;
			}
			$value = ltrim($m[2]);
			$q = substr($value, 0, 1);
			if (strlen($value) >= 2 && ($q === '"' || $q === "'") && substr($value, -1) === $q) {
				$value = substr($value, 1, -1);
			} else {
				preg_match('/^(.*[^[:space:]])?([[:space:]]*)$/s', $value, $t);
				$value = isset($t[1]) ? $t[1] : '';
				if (isset($t[2]) && $t[2] !== '' && substr($value, -1) === '\\') {
					$value .= $t[2][0];
				}
				$value = preg_replace('/\\\\(.?)/s', '$1', $value);
			}
		}
		if ($value === '' && !isset($reported[$file."\0".$key])) {
			$reported[$file."\0".$key] = true;
			$why = $lines === false ? "$file is not readable" : "$key is empty or not set in $file";
			$stderr = defined('STDERR') ? STDERR : @fopen('php://stderr', 'w');
			if ($stderr) {
				@fwrite($stderr, "issabelpbx_amportal_setting: $key not loaded: $why\n");
			}
		}
		return $value;
	}
}

$AGI = new AGI();

$ampmgruser  = get_var( $AGI, "AMPMGRUSER" );
$ampmgrpass  = issabelpbx_amportal_setting("AMPMGRPASS");
$astman = $AGI->new_AsteriskManager();
if (!$astman->connect("127.0.0.1", $ampmgruser , $ampmgrpass,'off')) {
	exit (1);
}

/*
[sub-park-user]
exten => s,1,Set(UEXTEN=UNKNOWN)
exten => s,n,Set(UNAME=UNKNOWN)
exten => s,n,Set(DEVS=${DB_KEYS(DEVICE)})
exten => s,n,While($["${SET(DEV=${POP(DEVS)})}" != ""])
exten => s,n,GotoIf($["${DB(DEVICE/${DEV}/dial)}" = "${CUT(CHANNEL(name),-,1)}"]?found)
exten => s,n,EndWhile
exten => s,n,Return()
exten => s,n(found),ExecIf($[${LEN(${DB(DEVICE/${DEV}/user)})} > 0]?Set(UEXTEN=${DB(DEVICE/${DEV}/user)}))
exten => s,n,ExecIf($[${LEN(${UEXTEN})} > 0]?Set(UNAME=${DB(AMPUSER/${UEXTEN}/cidname)}))
exten => s,n,Return()
*/

$chan_full  = get_var( $AGI, "CHANNEL(name)" );
$chan_arr = explode('-',$chan_full,2);
$channel = $chan_arr[0];

$all_devices = $astman->database_show('DEVICE');
foreach ($all_devices as $key => $dial) {
	$myvar = explode('/',trim($key,'/'));
	if (!empty($myvar[2]) && $myvar[2] == 'dial') {
		pu_verbose("checking " . $myvar[1], 6);
		if (strcasecmp($dial, $channel) == 0) {
			// encontramos un DEVICE cuyo dialstring coincide; con suerte tiene un usuario asignado
			$uexten = $astman->database_get("DEVICE/{$myvar[1]}", "user");
			if ($uexten != '') {
				$uname = $astman->database_get("AMPUSER/$uexten", "cidname");
				break;
			} else {
				$uexten = 'UNKNOWN';
				$uname = 'UNKNOWN';
				break;
			}
		}
	}
}
$AGI->set_variable('UEXTEN',$uexten);
$AGI->set_variable('UNAME',$uname);

function get_var( $agi, $value) {
	$r = $agi->get_variable( $value );
	
	if ($r['result'] == 1) {
		$result = $r['data'];
		return $result;
	}
	return '';
}

function pu_verbose($string, $level=3) {
	global $AGI;
	$AGI->verbose($string, $level);
}
