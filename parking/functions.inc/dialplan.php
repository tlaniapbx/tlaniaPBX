<?php
if (!defined('ISSABELPBX_IS_AUTH')) { die('No direct script access allowed'); }

/*     Genera el dialplan de los componentes de "parking"
    Lo invocamos con retrieve_conf
*/

/** parking_get_config
 * Short generación del dialplan de este módulo
 * Long generación del dialplan así como poblado de conf_classes, etc.
 * de los que este módulo es responsable.
 */

function parking_get_config($engine) {
    global $db;
    global $amp_conf;
    global $ext;  // ¿es esta la mejor forma de pasar esto?
    global $asterisk_conf;
    global $core_conf;
    global $version;

    switch($engine) {
    case "asterisk":

        // Algunos contextos usados en todas partes:
        //
        $por = 'park-orphan-routing';
        $ph  = 'park-hints';
        $pd  = 'park-dial';
        $lots = parking_get();

        parking_generate_parkedcallstimeout();
        parking_generate_park_dial($pd, $por);

        foreach($lots as $lot) {

            parking_generate_parked_call();

            $fcc = new featurecode('parking', 'parkedcall');
            $parkfetch_code = $fcc->getCodeActive();
            unset($fcc);

            // Hay que configurar featurecode.conf para el lote de parking:
            //
            $parkpos1    = (int)$lot['parkpos'];    // PHP 8: '' + n es un TypeError
            $parkpos2    = $parkpos1 + (int)$lot['numslots'] - 1;

            // Un poco confuso: park_context es cuando llamamos para estacionar, y por varias pruebas parece querer 'default'
            // hint_context es básicamente el contexto real, es decir, lo que fijamos en el archivo de configuración y a lo que apuntan los hints
            //
            $park_context = 'default';

            $alphaname = preg_replace("/[^A-za-z0-9]/","",$lot['name']);

            if($lot['defaultlot']=='no') {
                $hint_context = 'parkedcalls_'.$alphaname;
            } else {
                $hint_context = 'parkedcalls';
            }

            $ast_ge_11 = version_compare($version,'11','gt');

            $lotname = 'parkinglot_'.$alphaname;

            if ($ast_ge_11) {

                if($lot['defaultlot']=='no') {

                    $core_conf->addParkingGeneralSection($lotname,'parkext', $lot['parkext']);
                    $core_conf->addParkingGeneralSection($lotname,'parkpos', $parkpos1."-".$parkpos2);
                    $core_conf->addParkingGeneralSection($lotname,'context', $hint_context);
                    $core_conf->addParkingGeneralSection($lotname,'parkext_exclusive', 'yes');
                    $core_conf->addParkingGeneralSection($lotname,'parkingtime', $lot['parkingtime']);
                    $core_conf->addParkingGeneralSection($lotname,'comebacktoorigin', 'no'); //Poner esto en no, ya que podemos gestionar nuestro propio comebacktoorigin interno
                    $core_conf->addParkingGeneralSection($lotname,'parkedplay', $lot['parkedplay']);
                    $core_conf->addParkingGeneralSection($lotname,'courtesytone', 'beep');
                    $core_conf->addParkingGeneralSection($lotname,'parkedcalltransfers', $lot['parkedcalltransfers']);
                    $core_conf->addParkingGeneralSection($lotname,'parkedcallreparking', $lot['parkedcallreparking']);
                    $core_conf->addParkingGeneralSection($lotname,'parkedmusicclass', $lot['parkedmusicclass']);
                    $core_conf->addParkingGeneralSection($lotname,'findslot', $lot['findslot']);
     
                } else {
    
                    $core_conf->addParkingGeneral('parkext', $lot['parkext']);
                    $core_conf->addParkingGeneral('parkpos', $parkpos1."-".$parkpos2);
                    $core_conf->addParkingGeneral('context', $hint_context);
                    $core_conf->addParkingGeneral('parkext_exclusive', 'yes');
                    $core_conf->addParkingGeneral('parkingtime', $lot['parkingtime']);
                    $core_conf->addParkingGeneral('comebacktoorigin', 'no'); //Poner esto en no, ya que podemos gestionar nuestro propio comebacktoorigin interno
                    $core_conf->addParkingGeneral('parkedplay', $lot['parkedplay']);
                    $core_conf->addParkingGeneral('courtesytone', 'beep');
                    $core_conf->addParkingGeneral('parkedcalltransfers', $lot['parkedcalltransfers']);
                    $core_conf->addParkingGeneral('parkedcallreparking', $lot['parkedcallreparking']);
                    $core_conf->addParkingGeneral('parkedmusicclass', $lot['parkedmusicclass']);
                    $core_conf->addParkingGeneral('findslot', $lot['findslot']);
                }
            } else {
    
                if($lot['defaultlot']=='no') {
    
                    $core_conf->addFeatureGeneralSection($lotname,'parkext', $lot['parkext']);
                    $core_conf->addFeatureGeneralSection($lotname,'parkpos', $parkpos1."-".$parkpos2);
                    $core_conf->addFeatureGeneralSection($lotname,'context', $hint_context);
                    $core_conf->addFeatureGeneralSection($lotname,'parkext_exclusive', 'yes');
                    $core_conf->addFeatureGeneralSection($lotname,'parkingtime', $lot['parkingtime']);
                    $core_conf->addFeatureGeneralSection($lotname,'comebacktoorigin', 'no'); //Poner esto en no, ya que podemos gestionar nuestro propio comebacktoorigin interno
                    $core_conf->addFeatureGeneralSection($lotname,'parkedplay', $lot['parkedplay']);
                    $core_conf->addFeatureGeneralSection($lotname,'courtesytone', 'beep');
                    $core_conf->addFeatureGeneralSection($lotname,'parkedcalltransfers', $lot['parkedcalltransfers']);
                    $core_conf->addFeatureGeneralSection($lotname,'parkedcallreparking', $lot['parkedcallreparking']);
                    $core_conf->addFeatureGeneralSection($lotname,'parkedmusicclass', $lot['parkedmusicclass']);
                    $core_conf->addFeatureGeneralSection($lotname,'findslot', $lot['findslot']);
     
                } else {
    
                    $core_conf->addFeatureGeneral('parkext', $lot['parkext']);
                    $core_conf->addFeatureGeneral('parkpos', $parkpos1."-".$parkpos2);
                    $core_conf->addFeatureGeneral('context', $hint_context);
                    $core_conf->addFeatureGeneral('parkext_exclusive', 'yes');
                    $core_conf->addFeatureGeneral('parkingtime', $lot['parkingtime']);
                    $core_conf->addFeatureGeneral('comebacktoorigin', 'no'); //Poner esto en no, ya que podemos gestionar nuestro propio comebacktoorigin interno
                    $core_conf->addFeatureGeneral('parkedplay', $lot['parkedplay']);
                    $core_conf->addFeatureGeneral('courtesytone', 'beep');
                    $core_conf->addFeatureGeneral('parkedcalltransfers', $lot['parkedcalltransfers']);
                    $core_conf->addFeatureGeneral('parkedcallreparking', $lot['parkedcallreparking']);
                    $core_conf->addFeatureGeneral('parkedmusicclass', $lot['parkedmusicclass']);
                    $core_conf->addFeatureGeneral('findslot', $lot['findslot']);
                }
            }
    
            $ext->addInclude('from-internal-additional', $ph, _dgettext('parking','Park Hints'));
            $ext->addInclude($ph, $hint_context, $lot['name']);

            // Cada lote necesita una tabla de enrutamiento para manejar llamadas huérfanas en caso
            // de que la llamada expire; si estaban enrutadas para volver al
            // originador, las enrutamos al ${PLOT} establecido previamente
    
            if ($lot['comebacktoorigin'] == 'yes') {

                // Si no proporcionaron un destino, hay que crear un contexto para
                // manejar las llamadas huérfanas; exigiremos destinos, pero esto es una solución provisional
                // para ser amables con los clientes y los sistemas defectuosos.
                //
                if (!$lot['dest']) {
                    $ext->add($por, $lot['parkext'], '', new ext_noop('ERROR: No Alternate Destination Available for Orphaned Call'));
                    $ext->add($por, $lot['parkext'], '', new ext_playback('sorry&an-error-has-occured'));
                    $ext->add($por, $lot['parkext'], '', new ext_hangup(''));
                } else {
                    $ext->add($por, $lot['parkext'], '', new ext_goto($lot['dest']));
                }
            }

            // Configurar los elementos específicos del contexto park-return-routing para cada lote; trataremos
            // el enrutamiento por ranura hacia esta extensión en el bucle por ranura de abajo
            //
            parking_generate_sub_return_routing($lot, $pd, $parkpos1, $parkpos2);

            // Ahora hay que crear los hints y las ranuras de parking específicas para recoger las llamadas, ya que 
            // no usamos el ParkedCall() generado dinámicamente 
            // 
            $hv_all = '';
            for ($slot = $parkpos1; $slot <= $parkpos2; $slot++) {
    
                $ext->add($ph, $slot, '', new ext_macro('parked-call',$slot . ',' . ($lot['defaultlot']=='no' ? $lotname : 'default'). ',' . $hint_context));
    
                if ($lot['generatehints'] == 'yes') {
                    $hv = "park:$slot@$hint_context";
                    $hv_all .= $hv.'&';
                    $ext->addHint($ph, $slot, $hv);
                }
            }
            $hv_all = rtrim($hv_all,'&');
            if ($parkfetch_code != '') {
                $ext->add($ph, $parkfetch_code, '', new ext_macro('parked-call', ',' . ($lot['defaultlot']=='no' ? $lotname : 'default'). ',' . $hint_context));
                $ext->add($ph, $parkfetch_code.$lot['parkext'], '', new ext_macro('parked-call', ',' . ($lot['defaultlot']=='no' ? $lotname : 'default'). ',' . $hint_context));
                if ($lot['generatehints'] == 'yes') {
                    $ext->addHint($ph, $parkfetch_code, $hv_all);
                    $ext->addHint($ph, $parkfetch_code.$lot['parkext'], $hv_all);
                }
    
                if ($amp_conf['USEDEVSTATE']) {
                    $device_list = core_devices_list("all", 'full', true);
					if(is_array($device_list)) {
	                    foreach ($device_list as $device) {
    	                    if ($device['tech'] == 'sip' || $device['tech'] == 'iax2' || $device['tech'] == 'pjsip') {
        	                    $ext->add($ph, $parkfetch_code.$device['id'], '', new ext_macro('parked-call', ',' . ($lot['defaultlot']=='no' ? $lotname : 'default'). ',' . $hint_context));
            	                $ext->addHint($ph, $parkfetch_code.$device['id'], "Custom:PARK".$device['id']);
                	        }
                  	  }
                    }
                }
            }
    
            if ($lot['autocidpp'] == 'exten' || $lot['autocidpp'] == 'name') {
                parking_generate_sub_park_user($lot);
            }
        }
    }
}

function parking_generate_sub_park_user() {
    global $db;
    global $amp_conf;
    global $ext;  // ¿es esta la mejor forma de pasar esto?
    global $asterisk_conf;
    global $version;

    $ast_ge_10 = version_compare($version,'10','ge');

    $spu = 'sub-park-user';
    $exten = 's';

     if ($ast_ge_10) {
        $ext->add($spu, $exten, '', new ext_set('UEXTEN', 'UNKNOWN'));
        $ext->add($spu, $exten, '', new ext_set('UNAME', 'UNKNOWN'));
        $ext->add($spu, $exten, '', new ext_set('DEVS', '${DB_KEYS(DEVICE)}'));
        $ext->add($spu, $exten, '', new ext_while('$["${SET(DEV=${POP(DEVS)})}" != ""]'));
        $ext->add($spu, $exten, '', new ext_gotoif('$["${DB(DEVICE/${DEV}/dial)}" = "${CUT(CHANNEL(name),-,1)}"]','found'));
        $ext->add($spu, $exten, '', new ext_endwhile(''));
        $ext->add($spu, $exten, '', new ext_return(''));
        $ext->add($spu, $exten, 'found', new ext_execif('$[${LEN(${DB(DEVICE/${DEV}/user)})} > 0]','Set','UEXTEN=${DB(DEVICE/${DEV}/user)}'));
        $ext->add($spu, $exten, '', new ext_execif('$[${LEN(${UEXTEN})} > 0]','Set','UNAME=${DB(AMPUSER/${UEXTEN}/cidname)}'));
        $ext->add($spu, $exten, '', new ext_return(''));
    } else {
        $ext->add($spu, $exten, '', new ext_agi('parkuser.php'));
        $ext->add($spu, $exten, '', new ext_return(''));
    }
}

function parking_generate_sub_return_routing($lot, $pd) {
    global $ext;

    $parkpos1    = (int)$lot['parkpos'];    // PHP 8: '' + n es un TypeError
    $parkpos2    = $parkpos1 + (int)$lot['numslots'] - 1;

    $prr = 'park-return-routing';
    $pexten = $lot['parkext'];

    $ext->add($prr, $pexten, '', new ext_set('PLOT',$pexten));
    if ($lot['alertinfo']) {
        // SIPRemoveHeader/SIPAddHeader eran solo de chan_sip: sobrescribir la cabecera en el hash SIPHEADERS
        // que el manejador pre-dial func-apply-sipheaders de core aplica (PJSIP_HEADER) en el canal marcado
        $ext->add($prr, $pexten, '', new ext_set('HASH(__SIPHEADERS,Alert-Info)', str_replace(';', '\;', $lot['alertinfo'])));
    }

    // Las opciones de Prepend son la ranura de parking donde fueron estacionadas, o el número de extensión o el nombre de usuario de quien las estacionó
    //
    switch ($lot['autocidpp']) {
    case 'slot':
        $autopp = '${PARKINGSLOT}:';
        break;
    case 'exten':
        $ext->add($prr, $pexten, '', new ext_gosub('1','s','sub-park-user'));
        $autopp = '${UEXTEN}:';
        break;
    case 'name':
        $ext->add($prr, $pexten, '', new ext_gosub('1','s','sub-park-user'));
        $autopp = '${UNAME}:';
        break;
    default:
        $autopp = '';
        break;
    }
    if ($lot['cidpp'] || $autopp != '') {
        $cidpp = $lot['cidpp'] . $autopp;
        $ext->add($prr, $pexten, '', new ext_execif('$[${LEN(${PREPARK_CID})} = 0]','Set','PREPARK_CID=${CALLERID(name)}'));
        $ext->add($prr, $pexten, '', new ext_set('CALLERID(name)',$cidpp . '${PREPARK_CID}'));
    }
    if ($lot['announcement_id']) {
        $parkingannmsg = recordings_get_file($lot['announcement_id']);
        $ext->add($prr, $pexten, '', new ext_playback($parkingannmsg));
    }

    // Si comeback to origin está activado, enviar la llamada de vuelta al destino del parking
    // Esta es nuestra solución para poder enviar Alert-Info y Prepend en una solicitud de comeback to origin
    // El método predeterminado de Asterisk no nos permite enviar ni configurar alert-info ni prepend
    if ($lot['comebacktoorigin'] == 'yes') {
        $ext->add($prr, $pexten, '', new ext_goto($pd . ',${PARK_TARGET},1'));
    }
    
    // Si comeback to origin no estaba activado o si ya lo intentamos.
    if (!$lot['dest']) {
        $ext->add($prr, $pexten, '', new ext_noop('ERROR: No Alternate Destination Available for Orphaned Call'));
        $ext->add($prr, $pexten, '', new ext_playback('sorry&an-error-has-occured'));
        $ext->add($prr, $pexten, '', new ext_hangup(''));
    } else {
        $ext->add($prr, $pexten, '', new ext_goto($lot['dest'] ? $lot['dest'] : $pd . ',${PARK_TARGET},1'));
    }

    // Enrutar park-return-routing desde la ranura hacia PARK_TARGET:
    for ($slot = $parkpos1; $slot <= $parkpos2; $slot++) {
        $ext->add($prr, $slot, '', new ext_goto('1', $pexten));
    }
}

function parking_generate_parked_call() {
    global $ext;
    global $version;

    // macro-parked-call
    // recoger una llamada estacionada desde una ranura especificada
    //
    // NOTE: considerar cambiar esto a una subrutina
    //
    $pc = 'macro-parked-call';
    $exten = 's';
    $ast_ge_13 = version_compare($version,'13','gt');
    $ast_le_11 = version_compare($version,'11','le');

    //
    // Determinar desde el canal estacionado si se estaba grabando previamente y, de ser así, seguir haciéndolo
    //
    if ($ast_ge_13) {
        $ext->add($pc, $exten, '', new ext_agi('parkfetch.agi,${ARG1},${ARG2}'));
    } else {
        $ext->add($pc, $exten, '', new ext_agi('parkfetch.agi,${ARG1}'));
    }
    $ext->add($pc, $exten, '', new ext_gotoif('$["${REC_STATUS}" != "RECORDING"]','next'));
    if ($ast_le_11) {
        $ext->add($pc, $exten, '', new ext_set('AUDIOHOOK_INHERIT(MixMonitor)','yes'));
    }
    $ext->add($pc, $exten, '', new ext_set('CDR(recordingfile)','${CALLFILENAME}.${MON_FMT}'));
    $ext->add($pc, $exten, '', new ext_mixmonitor('${MIXMON_DIR}${YEAR}/${MONTH}/${DAY}/${CALLFILENAME}.${MIXMON_FORMAT}','a','${MIXMON_POST}'));
    $ext->add($pc, $exten, 'next', new ext_set('CCSS_SETUP','TRUE'));
    $ext->add($pc, $exten, '', new ext_macro('user-callerid'));
    $ext->add($pc, $exten, '', new ext_gotoif('$["${ARG1}" = "" | ${DIALPLAN_EXISTS(${IF($["${ARG2}" = "default"]?parkedcalls:${ARG3})},${ARG1},1)} = 1]','pcall')); //falla aquí cuando ${ARG2} está definido en ext_parkedcall
    $ext->add($pc, $exten, '', new ext_resetcdr(''));
    $ext->add($pc, $exten, '', new ext_set('CDR_PROP(disable)', '1'));
    $ext->add($pc, $exten, '', new ext_wait('1'));
    $ext->add($pc, $exten, '', new ext_noop_trace('User: ${CALLERID(all)} tried to pickup non-existent Parked Call Slot ${ARG1}'));
    $ext->add($pc, $exten, '', new ext_playback('pbx-invalidpark'));
    $ext->add($pc, $exten, '', new ext_wait('1'));
    $ext->add($pc, $exten, '', new ext_hangup(''));
    $ext->add($pc, $exten, 'pcall', new ext_noop('User: ${CALLERID(all)} attempting to pick up Parked Call Slot ${ARG1}'));

    // ParkedCalls no puede manejar la recogida del lote predeterminado como contexto 'parkedcalls', quiere 'default'
    //
    if ($ast_ge_13) {
        $ext->add($pc, $exten, '', new ext_parkedcall('${ARG2},${ARG1}'));
    } else {
        $ext->add($pc, $exten, '', new ext_parkedcall('${ARG1},${ARG2}'));
    }
    $ext->add($pc, 'h', '', new ext_macro('hangupcall'));
}

function parking_generate_parkedcallstimeout() {
    global $ext;
    global $version;

    $ast_le_11 = version_compare($version,'11','le');
    // parkedcallstimeout:
    // Todas las llamadas estacionadas con timeout llegan aquí sin importar el lote, por lo que usamos este contexto para enrutar la llamada a su destino
    // configurado correctamente o de vuelta al originador mediante una tabla de enrutamiento basada en la ranura que devolvió la llamada
    //
    $pc = 'parkedcallstimeout';
    $exten = '_[0-9a-zA-Z*#].';

    $ext->add($pc, $exten, '', new ext_noop_trace('Slot: ${PARKING_SPACE} returned directed at ${EXTEN}'));
    $ext->add($pc, $exten, '', new ext_set('PARK_TARGET','${REPLACE(EXTEN,_,/)}'));
    $ext->add($pc, $exten, '', new ext_gotoif('$["${REC_STATUS}" != "RECORDING"]','next'));
    if ($ast_le_11) {
        $ext->add($pc, $exten, '', new ext_set('AUDIOHOOK_INHERIT(MixMonitor)','yes'));
    }
    $ext->add($pc, $exten, '', new ext_mixmonitor('${MIXMON_DIR}${YEAR}/${MONTH}/${DAY}/${CALLFILENAME}.${MIXMON_FORMAT}','a','${MIXMON_POST}'));
    $ext->add($pc, $exten, 'next', new ext_goto('1','${PARKING_SPACE}','park-return-routing'));
}

function parking_generate_park_dial($pd, $por) {
    global $ext;
    // park-dial
    // Este es un contexto especial donde se enrutan las llamadas que se devuelven a quien estacionó. La aplicación de parking inserta dinámicamente
    // extensiones en este contexto con la forma TECH_DEVICEID, pero si una llamada fallara por timeout o por otra causa
    // pasará a la prioridad 2 ... así que hay que capturarlo y luego enrutar la llamada al contexto park-orphan-routing para
    // determinar dónde está su destino final.
    //

    foreach (array('t', '_[0-9a-zA-Z*#].') as $exten) {
        $ext->add($pd, $exten, '', new ext_dial('${PARK_TARGET}','15,b(func-apply-sipheaders^s^1),tr'));
        $ext->add($pd, $exten, '', new ext_noop('WARNING: PARKRETURN to: [${EXTEN}] failed with: [${DIALSTATUS}]. Trying Alternate Dest On Parking Lot ${PARKINGSLOT}'));
        $ext->add($pd, $exten, '', new ext_goto('1', '${PLOT}', $por));
    }
}
