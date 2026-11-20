<?php

// Este archivo recopila las configuraciones de usuario del módulo de llamadas de despertador (Wakeup) de IssabelPBX
// inicialmente el usuario las fijaba aquí, pero este archivo se ha
// modificado para obtener las configuraciones de usuario desde el módulo
// last edited Sept 26, 2011 by lgaetz

// Incluir la configuración del bootstrap de IssabelPBX
$bootstrap_settings['issabelpbx_auth'] = false;
if (!@include_once(getenv('ISSABELPBX_CONF') ? getenv('ISSABELPBX_CONF') : '/etc/issabelpbx.conf')) {
	include_once('/etc/asterisk/issabelpbx.conf');
}

//  Con el bootstrap de IssabelPBX, podemos reutilizar esta función que obtiene la configuración del módulo dada por el usuario
	$date = hotelwakeup_getconfig();

   	// ------------
	// Parámetros de CONFIGURACIÓN
	// ------------
	
	// Si la aplicación tiene problemas, se puede registrar en este archivo
	$parm_error_log =  $amp_conf['ASTLOGDIR'].'/wakeup.log';   
	
	// Establecer en 1 para activar el archivo de registro
	$parm_debug_on = 1;	  //  actualmente esta configuración no está definida en el módulo
	
	// Aquí es donde se crearán los archivos temporales de llamadas de despertador
	// $parm_temp_dir =  '/var/spool/asterisk/tmp';     // old setting
	$parm_temp_dir =  $amp_conf['ASTSPOOLDIR'].'/tmp';
	// Crear el directorio temporal de Wakeup si no existe, con 0775 (rwxrwxrx), limitado por el umask general
	if (!is_dir ($parm_temp_dir)) mkdir ($parm_temp_dir, 0775);
	
	// Aquí es donde se moverán los archivos de llamadas de despertador al terminar
	// $parm_call_dir = '/var/spool/asterisk/outgoing';    //old setting
	$parm_call_dir = $amp_conf['ASTSPOOLDIR'].'/outgoing';

	// Cuántas veces intentar la llamada
	//$parm_maxretries = 3;   // old setting
	$parm_maxretries = $date['maxretries'];

	// Cuánto tiempo mantener timbrando el teléfono
	// $parm_waittime = 60;		// old settings
	$parm_waittime = $date['waittime'];

	// Número de segundos entre reintentos
	// $parm_retrytime = 60;   // old setting
	$parm_retrytime = $date['retrytime'];

	// Caller ID de quien origina la llamada de despertador; cambiar a la extensión que se quiera mostrar en el teléfono
	// $parm_wakeupcallerid = '"Wake Up Call" ';   // old setting
	$parm_wakeupcallerid = $date['cnam']." <".$date['cid'].">";

	// Establecer en 1 para usar el Channel
	// Establecer en 0 para Caller ID; se asume que el Caller ID es solo un número ### o "Name Name" <##>
	// La gran diferencia es que con caller ID, wakeup llamará a CUALQUIER teléfono con ese número de extensión
	// mientras que con Channel solo despertará el canal específico
	$parm_chan_ext = 0;   // esta configuración no está definida en el módulo
	
	// Establecer en 1 para permitir ingresar 700# o 0700 como hora; con menos de 4 dígitos se puede pulsar la tecla #
	// Establecer en 0 si se requiere ingresar 4 dígitos para la hora: 0500, 1200 o 0000
	$parm_short_entry = 1;          // esta configuración no está definida en el módulo

	// ----------------------------------------------------
	// Qué aplicación ejecutar cuando se conecta la llamada.  
	//$parm_application = 'MusicOnHold';
	//$parm_data = '';
	
	// -- Usar esto para la aplicación ANNOY
	$parm_application = 'AGI';    // esta variable no está definida en el módulo, pero las versiones futuras la incluirán
	$parm_data = 'wakeconfirm.php';  // esta variable no está definida en el módulo, pero las versiones futuras la incluirán
	// ----------------------------------------------------
	
	// Qué método usar para ingresar la hora
	// 0 método actual; si es después de las 13:00 no pregunta am/pm
	// 1 hora militar, nunca pregunta am/pm
	// 2 siempre pregunta am/pm y solo acepta hasta 1259 para la hora
	$parm_prompt_ampm = 0;
	
	// Modo operador: permite que una extensión ingrese llamadas de despertador para otras extensiones
	//	$parm_operator_mode = 1;    // old method
	$parm_operator_mode = $date['operator_mode'];	
	
	// Extensiones de operador
	// Ingresar cualquier extensión autorizada a ingresar en modo operador; se usa el Caller ID para validar
	//	$parm_operator_extensions= array(  00, 00, 00);  // old method
		if(preg_match('/,/', $date['operator_extensions'])) {
			$poe = explode(',', preg_replace('/ /', '', $date['operator_extensions']));
		} else {
			$poe = array($date['operator_extensions']);
		}
	$parm_operator_extensions = $poe;

	// La longitud máxima de una extensión al ingresar por operador
	//	$parm_operator_ext_len = 3;   // old method
	$parm_operator_ext_len = $date['extensionlength'];

	//-------------------
	// FIN DE LOS PARÁMETROS DE CONFIGURACIÓN
	//-------------------

