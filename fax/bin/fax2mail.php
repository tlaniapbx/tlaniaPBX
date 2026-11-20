#!/usr/bin/php
<?php
//include issabelpbx configuration 
$restrict_mods = array('fax' => true);
if (!@include_once(getenv('ISSABELPBX_CONF') ? getenv('ISSABELPBX_CONF') : '/etc/issabelpbx.conf')) {
    include_once('/etc/asterisk/issabelpbx.conf');
}

$var['hostname'] 	= gethostname();
$var['from']		= sql('SELECT value FROM fax_details WHERE `key` = "sender_address"','getOne');
$var['from']		= $var['from'] ? $var['from'] : 'fax@issabel.pbx';
$var['subject']		= '';
$var 				= array_merge($var, get_opt());
// opciones sin las cuales se puede llamar a fax2mail
$var 				+= array('callerid' => '', 'delete' => '', 'attachformat' => '', 'exten' => '', 'dest' => '', 'status' => '', 'to' => '', 'file' => '');
$var['callerid']	= $var['callerid'] === true ? '' : $var['callerid'];//evita que el callerid quede en blanco
$var['keep_file']	= $var['delete'] == 'true' ? false : true;
$var['attachformat']	= $var['attachformat'] ? $var['attachformat'] : 'pdf';

//verifica de nuevo algunas de las opciones
foreach ($var as $k => $v) {
	switch ($k) {
		case 'file':
			if (!file_exists($var['file'])) {
				die_fax('email-fax dying, file ' . $var['file'] . ' not found!');
			}
			break;
		case 'to':
			if(!$var['to']) {
				die_fax('email-fax dying, no destination found ($var[\'to\'] is empty)');
			}
			break;
		case 'subject':
			if (!$var['subject']) {
				if (isset($var['direction']) && $var['direction'] == 'outgoing') {
					$var['subject'] = 'Outgoing fax results';
				} else {
					if ($var['callerid']) {
						$var['subject'] = 'New fax from: ' . $var['callerid'];
					} else {
						$var['subject'] = 'New fax received';
					}
				}
				
			}
			break;
	}
}

if (isset($var['direction']) && $var['direction'] == 'outgoing') {
	$msg = 'Sent to ' . $var['dest'] . "\n";
	$msg .= 'Status: ' . $var['status'] . "\n";
	$msg .= 'At: ' . date('r') . "\n";
	$msg .= 'On: ' . $var['hostname'] . "\n";
	if ($var['exten']) {
		$msg .= 'For extension: ' . $var['exten'] . "\n";
	}
} else {
	$msg = 'Enclosed, please find a new fax ';
	if ($var['callerid']) {
		$msg .= 'from: ' . $var['callerid'] ;
	} 
	$msg .= "\n";
	$msg .= 'Received & processed: ' . date('r') . "\n";
	$msg .= 'On: ' . $var['hostname'] . "\n";
	$msg .= 'Via: ' . $var['dest'] . "\n";
	if ($var['exten']) {
		$msg .= 'For extension: ' . $var['exten'] . "\n";
	}
}


//construye el email
$email = new CI_Email();

$email->from($var['from']);
$email->to($var['to']);
$email->subject($var['subject']);
$email->message($msg);

$tif = $var['file'];
switch ($var['attachformat']) {
case 'both':
	$pdf = fax_file_convert('tif2pdf', $var['file'], '', true);
	$email->attach($pdf);
	$email->attach($tif);
	break;
case 'tif':
	$email->attach($tif);
	break;
case 'pdf':
	$pdf = fax_file_convert('tif2pdf', $var['file'], '', true);
	$email->attach($pdf);
	break;
}

$email->send();

if ($var['keep_file'] === false) {
	unlink($tif);
}

function die_fax($error) {
	dbug('email-fax', $error);
	die($error);
}

/**
 * Analiza $GLOBALS['argv'] en busca de parámetros y los asigna a un arreglo.
 *
 * Soporta:
 * -e
 * -e <valor>
 * --parametro-largo
 * --parametro-largo=<valor>
 * --parametro-largo <valor>
 * <valor>
 *
 * @param array $noopt Lista de parámetros sin valores
 */
function get_opt($noopt = array()) {
	$result = array();
	$params = array_values($GLOBALS['argv']);
	$count = count($params);

	for ($i = 0; $i < $count; $i++) {
		$p = (string)$params[$i];
		if ($p === '') {
			$result[] = $p;
			continue;
		}
		if ($p[0] == '-') {
			$pname = substr($p, 1);
			$value = true;
			if ($pname !== '' && $pname[0] == '-') {
				// opción larga (--<param>)
				$pname = substr($pname, 1);
				if (strpos($p, '=') !== false) {
					// valor especificado en línea (--<param>=<valor>)
					list($pname, $value) = explode('=', substr($p, 2), 2);
				}
			}
			// verifica si el siguiente parámetro es un descriptor o un valor
			$nextparm = ($i + 1 < $count) ? (string)$params[$i + 1] : false;
			if (!in_array($pname, $noopt) && $value === true && $nextparm !== false && ($nextparm === '' || $nextparm[0] != '-')) {
				$value = $nextparm;
				$i++;
			}
			$result[$pname] = $value;
		} else {
			// el parámetro no pertenece a ninguna opción
			$result[] = $p;
		}
	}
	return $result;
}

?>
