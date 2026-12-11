<?php 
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
/* $Id $ */
if (!defined('TLANIAPBX_IS_AUTH')) { die('No direct script access allowed'); }
//    License for all code of this IssabelPBX module can be found in the license file inside the module directory
//    Copyright 2013 Schmooze Com Inc.
//

/* paging_init - Se ejecuta cada vez que se carga la página, comprueba
   que la base de datos esté actualizada y cargada; si no,
   la puebla. Espero que aquí vaya código adicional para 
   comprobar actualizaciones de versión, etc., de la base de datos de paging, para
   facilitar las actualizaciones. */

//    Genera el dialplan de paging - se invoca desde retrieve_conf

function paging_get_config($engine) {
    global $db, $ext, $chan_dahdi, $version, $amp_conf, $conferences_conf;
    switch($engine) {
        case "asterisk":
            $ast_ge_14 = version_compare($version, "1.4", "ge");
            $ast_ge_10 = version_compare($version, '10', 'ge');

            // configuración para intercom
            $fcc = new featurecode('paging', 'intercom-prefix');
            $intercom_code = $fcc->getCodeActive();
            unset($fcc);

            // Como esto va por channel local, establecer ALERT_INFO y SIPADDHEADER, que se fijarán en dialparties.agi
            // no tiene sentido ni establecer aquí las cabeceras, se perderán en channel local
            //

            /* Configurar esto una vez aquí y en intercom para que la macro autoanswer no tenga
             * que pasar por esto en cada extensión, lo que causa mucha sobrecarga
             * con grupos de paging grandes
             */

            $has_answermacro = false;

            // Solo valores de cabecera: func-set-sipheader los guarda en HASH(__SIPHEADERS,<name>)
            // y func-apply-sipheaders agrega el nombre de la cabecera.
            $alertinfo = 'Ring Answer';
            $callinfo  = '<uri>\;answer-after=0';
            $sipuri    = 'intercom=true';
            $doptions = 'A(beep)';
            $vxml_url = '';
            $dtime = '5';
            $custom_vars = array();
            $autoanswer_arr = paging_get_autoanswer_defaults();

            foreach ($autoanswer_arr as $autosetting) {
                switch (trim($autosetting['var'])) {
                    case 'ALERTINFO':
                        $alertinfo = paging_header_value('Alert-Info', $autosetting['setting']);
                        break;
                    case 'CALLINFO':
                        $callinfo = paging_header_value('Call-Info', $autosetting['setting']);
                        break;
                    case 'SIPURI':
                        $sipuri = trim($autosetting['setting']);
                        break;
                    case 'VXML_URL':
                        $vxml_url = trim($autosetting['setting']);
                        break;
                    case 'DOPTIONS':
                        $doptions = trim($autosetting['setting']);
                        break;
                    case 'DTIME':
                        $dtime = trim($autosetting['setting']);
                        break;
                    default:
                        $key = trim($autosetting['var']);
                        $custom_vars[$key] = trim($autosetting['setting']);
                        if (ltrim($custom_vars[$key],'_') == "ANSWERMACRO") {
                            $has_answermacro = true;
                        }
                        break;
                }
            }

            $apppaging = 'app-paging';
            if (!empty($intercom_code)) {
                $code = '_'.$intercom_code.'.';
                $context = 'ext-intercom';
                $ext->add($context, $code, '', new ext_macro('user-callerid'));
                $ext->add($context, $code, '', new ext_setvar('dialnumber', '${EXTEN:'.strlen($intercom_code).'}'));
                $ext->add($context, $code, '', new ext_setvar('INTERCOM_CALL', 'TRUE'));
                $ext->add($context, $code, '', new ext_gosub('1','s','sub-record-check','exten,${dialnumber}'));
                $ext->add($context, $code, '', new ext_gotoif('$["${DB(AMPUSER/${AMPUSER}/intercom/block)}" = "blocked"]', 'end'));
                $ext->add($context, $code, '', new ext_gotoif('$["${DB(DND/${dialnumber})}" = "YES"]', 'end'));
                $ext->add($context, $code, '', new ext_gotoif('$["${DB(AMPUSER/${dialnumber}/intercom/${AMPUSER})}" = "allow" ]', 'allow'));
                $ext->add($context, $code, '', new ext_gotoif('$["${DB(AMPUSER/${dialnumber}/intercom/${AMPUSER})}" = "deny" ]', 'nointercom'));
                $ext->add($context, $code, '', new ext_gotoif('$["${DB(AMPUSER/${dialnumber}/intercom)}" = "disabled" ]', 'nointercom'));
                $ext->add($context, $code, 'allow', new ext_dbget('DEVICES','AMPUSER/${dialnumber}/device'));
                $ext->add($context, $code, '', new ext_gotoif('$["${DEVICES}" = "" ]', 'end'));
                $ext->add($context, $code, '', new ext_setvar('LOOPCNT', '${FIELDQTY(DEVICES,&)}'));

                /* Configurar esto para que macro-autoanswer no tenga que
                 */
                $ext->add($context, $code, '', new ext_setvar('_SIPURI', ''));
                if (trim($alertinfo) != "") {
                    $ext->add($context, $code, '', new ext_setvar('_ALERTINFO', $alertinfo));
                }
                if (trim($callinfo) != "") {
                    $ext->add($context, $code, '', new ext_setvar('_CALLINFO', $callinfo));
                }
                if (trim($sipuri) != "") {
                    $ext->add($context, $code, '', new ext_setvar('_SIPURI', $sipuri));
                }
                if (trim($vxml_url) != "") {
                    $ext->add($context, $code, '', new ext_setvar('_VXML_URL', $vxml_url));
                }
                if (trim($doptions) != "") {
                    $ext->add($context, $code, '', new ext_setvar('_DOPTIONS', $doptions));
                }
                foreach ($custom_vars as $key => $value) {
                    $ext->add($context, $code, '', new ext_setvar('_'.ltrim($key,'_'), $value));
                }
                $ext->add($context, $code, '', new ext_setvar('_DTIME', $dtime));
                $ext->add($context, $code, '', new ext_setvar('_ANSWERMACRO', ''));

                $ext->add($context, $code, '', new ext_gotoif('$[${LOOPCNT} > 1 ]', 'pagemode'));
                $ext->add($context, $code, '', new ext_macro('autoanswer','${DEVICES}'));

                // la opción 'j' de ChanIsAvail (salto de prioridad) ya no existe; ramificar con AVAILORIGCHAN
                $ext->add($context, $code, 'check', new ext_chanisavail('${DIAL}', 's'));
                $ext->add($context, $code, '', new ext_gotoif('$["${AVAILORIGCHAN}" = ""]', 'end'));
                $ext->add($context, $code, '', new ext_noop_trace('AVAILCHAN: ${AVAILCHAN}, AVAILORIGCHAN: ${AVAILORIGCHAN}, AVAILSTATUS: ${AVAILSTATUS}',5));
                $dopt = '';
                if ($amp_conf['AST_FUNC_CONNECTEDLINE']) {
                    $len = strlen($code)-2;
                    $dopt = 'I';
                    $ext->add($context, $code, '', new ext_gotoif('$["${DB(AMPUSER/${EXTEN:' . $len . '}/cidname)}" = ""]','godial'));
                    $ext->add($context, $code, '', new ext_set('CONNECTEDLINE(name,i)', '${DB(AMPUSER/${EXTEN:' . $len . '}/cidname)}'));
                    $ext->add($context, $code, '', new ext_set('CONNECTEDLINE(num)', '${EXTEN:' . $len . '}'));
                }
                $ext->add($context, $code, 'godial', new ext_dial('${DIAL}','${DTIME},' . $dopt . '${DOPTIONS}${INTERCOM_EXT_DOPTIONS}b(autoanswer^s^1(${ALERTINFO},${CALLINFO}))'));


        $ext->add($context, $code, 'end', new ext_execif('$[${INTERCOM_RETURN}]', 'Return'));
                $ext->add($context, $code, '', new ext_busy());
                $ext->add($context, $code, '', new ext_macro('hangupcall'));

                $ext->add($context, $code, 'pagemode', new ext_setvar('ITER', '1'));
                $ext->add($context, $code, '', new ext_setvar('DIALSTR', ''));
                $ds = $amp_conf['ASTCONFAPP'] == 'app_confbridge' ? '${DIALSTR}-${CUT(DEVICES,&,${ITER})}' 
                    : '${DIALSTR}&LOCAL/PAGE${CUT(DEVICES,&,${ITER})}@'.$apppaging;
                $ext->add($context, $code, 'begin', new ext_chanisavail('${DB(DEVICE/${CUT(DEVICES,&,${ITER})}/dial)}','s'));
                $ext->add($context, $code, '', new ext_gotoif('$["${AVAILORIGCHAN}" = ""]', 'skip'));
                $ext->add($context, $code, '', new ext_setvar('DIALSTR', $ds));
                $ext->add($context, $code, 'skip', new ext_setvar('ITER', '$[${ITER} + 1]'));
                $ext->add($context, $code, '', new ext_gotoif('$[${ITER} <= ${LOOPCNT}]', 'begin'));
                $ext->add($context, $code, '', new ext_setvar('DIALSTR', '${DIALSTR:1}'));
                $ext->add($context, $code, '', new ext_gotoif('$["${DIALSTR}" = ""]', 'end2'));
                $ext->add($context, $code, '', new ext_setvar('_AMPUSER', '${AMPUSER}'));
                if ($amp_conf['ASTCONFAPP'] == 'app_confbridge') {
                    $ext->add($context, $code, '', new ext_gosub('1', 'page', false, '${DIALSTR}'));
                } else {
                    $ext->add($context, $code, '', new ext_page('${DIALSTR},d'));
                }
           $ext->add($context, $code, 'end2', new ext_execif('$[${INTERCOM_RETURN}]', 'Return'));
                $ext->add($context, $code, '', new ext_busy());
                $ext->add($context, $code, '', new ext_macro('hangupcall'));

                $ext->add($context, $code, 'nointercom', new ext_noop('Intercom disallowed by ${dialnumber}'));
                $ext->add($context, $code, '', new ext_execif('$[${INTERCOM_RETURN}]', 'Return'));
                $ext->add($context, $code, '', new ext_playback('intercom&for&extension'));
                $ext->add($context, $code, '', new ext_saydigits('${dialnumber}'));
                $ext->add($context, $code, '', new ext_playback('is&disabled'));
                $ext->add($context, $code, '', new ext_congestion());

                if ($amp_conf['ASTCONFAPP'] == 'app_confbridge') {
                    $sub = 'page';
                    $ext->add($context, $sub, '', new ext_set('PAGE_CONF', '${EPOCH}${RAND(100,999)}'));
                    $ext->add($context, $sub, '', new ext_set('PAGEMODE', 'PAGE'));
                    $ext->add($context, $sub, '', new ext_set('PAGE_MEMBERS', '${ARG1}'));
                    $ext->add($context, $sub, '', new ext_set('PAGE_CONF_OPTS', 'duplex'));
                    $ext->add($context, $sub, '', new ext_agi('page.agi'));            
                    if ($ast_ge_10) { 
                        $ext->add($context, $sub, '', new ext_set('CONFBRIDGE(user,template)', 'page_user_duplex'));
                        $ext->add($context, $sub, '', new ext_set('CONFBRIDGE(user,admin)', 'yes'));
                        $ext->add($context, $sub, '', new ext_set('CONFBRIDGE(user,marked)', 'yes'));
                        $ext->add($context, $sub, '', new ext_meetme('${PAGE_CONF}',',','admin_menu'));
                    } else {
                        $ext->add($context, $sub, '', new ext_meetme('${PAGE_CONF}', 'doqwxAG'));
                    }
                    $ext->add($context, $sub, '', new ext_hangup());
                }

                $extintercomusers = 'ext-intercom-users';
                $userlist = core_users_list();
                if (is_array($userlist)) {
                    foreach($userlist as $item) {
                        $ext_intercom_code = $intercom_code.$item[0];
                        $ext->add($extintercomusers, $ext_intercom_code, '', new ext_goto($context.',${EXTEN},1'));
                    }
                }

                $context = $extintercomusers;
                $ext->addInclude('from-internal-additional', $context, _dgettext('paging','Paging and Intercom Users'));
            }
            
            $fcc = new featurecode('paging', 'intercom-on');
            $oncode = $fcc->getCodeActive();
            unset($fcc);

            if ($oncode) {
                $ext->add($context, $oncode, '', new ext_answer(''));
                $ext->add($context, $oncode, '', new ext_wait('1'));
                $ext->add($context, $oncode, '', new ext_macro('user-callerid'));
                $ext->add($context, $oncode, '', new ext_setvar('DB(AMPUSER/${AMPUSER}/intercom)', 'enabled'));
                $ext->add($context, $oncode, '', new ext_playback('intercom&enabled'));
                $ext->add($context, $oncode, '', new ext_macro('hangupcall'));

                $target = '${EXTEN:'.strlen($oncode).'}';
                $oncode = "_".$oncode.".";
                $ext->add($context, $oncode, '', new ext_answer(''));
                $ext->add($context, $oncode, '', new ext_wait('1'));
                $ext->add($context, $oncode, '', new ext_macro('user-callerid'));
                $ext->add($context, $oncode, '', new ext_gotoif('$["${DB(AMPUSER/${AMPUSER}/intercom/'.$target.')}" = "allow" ]}','unset'));
                $ext->add($context, $oncode, '', new ext_gotoif('$[${DB_EXISTS(AMPUSER/${EXTEN:3}/device)} != 1]','invaliduser'));
                $ext->add($context, $oncode, '', new ext_dbput('AMPUSER/${AMPUSER}/intercom/'.$target, 'allow'));
                $ext->add($context, $oncode, '', new ext_playback('intercom&enabled&for&extension&number'));
                $ext->add($context, $oncode, '', new ext_saydigits($target));
                $ext->add($context, $oncode, '', new ext_macro('hangupcall'));
                $ext->add($context, $oncode, 'unset', new ext_dbdeltree('AMPUSER/${AMPUSER}/intercom/'.$target));
                $ext->add($context, $oncode, '', new ext_playback('intercom&enabled&cancelled&for&extension&number'));
                $ext->add($context, $oncode, '', new ext_saydigits($target));
                $ext->add($context, $oncode, '', new ext_macro('hangupcall'));
                $ext->add($context, $oncode, 'invaliduser', new ext_playback('extension&number'));
                $ext->add($context, $oncode, '', new ext_saydigits($target));
                $ext->add($context, $oncode, '', new ext_playback('is&invalid'));
                $ext->add($context, $oncode, '', new ext_macro('hangupcall'));
            }
            
            $fcc = new featurecode('paging', 'intercom-off');
            $offcode = $fcc->getCodeActive();
            unset($fcc);
    
            if ($offcode) {
                $ext->add($context, $offcode, '', new ext_answer(''));
                $ext->add($context, $offcode, '', new ext_wait('1'));
                $ext->add($context, $offcode, '', new ext_macro('user-callerid'));
                $ext->add($context, $offcode, '', new ext_setvar('DB(AMPUSER/${AMPUSER}/intercom)', 'disabled'));
                $ext->add($context, $offcode, '', new ext_playback('intercom&disabled'));
                $ext->add($context, $offcode, '', new ext_macro('hangupcall'));

                $target = '${EXTEN:'.strlen($offcode).'}';
                $offcode = "_".$offcode.".";
                $ext->add($context, $offcode, '', new ext_answer(''));
                $ext->add($context, $offcode, '', new ext_wait('1'));
                $ext->add($context, $offcode, '', new ext_macro('user-callerid'));
                $ext->add($context, $offcode, '', new ext_gotoif('$["${DB(AMPUSER/${AMPUSER}/intercom/'.$target.')}" = "deny" ]}','unset2'));
                $ext->add($context, $offcode, '', new ext_gotoif('$[${DB_EXISTS(AMPUSER/${EXTEN:3}/device)} != 1]','invaliduser2'));
                $ext->add($context, $offcode, '', new ext_dbput('AMPUSER/${AMPUSER}/intercom/'.$target, 'deny'));
                $ext->add($context, $offcode, '', new ext_playback('intercom&disabled&for&extension&number'));
                $ext->add($context, $offcode, '', new ext_saydigits($target));
                $ext->add($context, $offcode, '', new ext_macro('hangupcall'));
                $ext->add($context, $offcode, 'unset2', new ext_dbdeltree('AMPUSER/${AMPUSER}/intercom/'.$target));
                $ext->add($context, $offcode, '', new ext_playback('intercom&disabled&cancelled&for&extension&number'));
                $ext->add($context, $offcode, '', new ext_saydigits($target));
                $ext->add($context, $offcode, '', new ext_macro('hangupcall'));
                $ext->add($context, $offcode, 'invaliduser2', new ext_playback('extension&number'));
                $ext->add($context, $offcode, '', new ext_saydigits($target));
                $ext->add($context, $offcode, '', new ext_playback('is&invalid'));
                $ext->add($context, $offcode, '', new ext_macro('hangupcall'));
            }

            /* Crear macro-autoanswer, que intentará establecer de forma inteligente los
               parámetros requeridos para manejar el paging. Eventualmente usará
                 la información conocida del dispositivo.

                Esta macro hace lo siguiente:

                Entrada:  número de dispositivo de TlaniaPBX a llamar que requiere autoanswer
                Salida: variable de canal ${DIAL} con la cadena de marcación a llamar
                        Cabeceras SIP apropiadas agregadas
                                Otros requisitos especiales que pueden ser personalizados para este dispositivo

                1. Establecer ${DIAL} con la cadena de marcación del dispositivo
                2. Si hay una macro específica del dispositivo definida en el objeto DEVICE
                   (DEVICE/<devicenum>/autoanswer/macro), ejecutar esa macro y terminar
                3. Intentar identificar por su useragent los endpoints que puedan necesitar
                   cambios conocidos y hacer esos cambios. Se generan a partir de la
                     tabla paging_autoanswer para que los usuarios puedan ampliarlos, si hay alguno
                5. Establecer las variables y terminar, salvo que haya un ANSWERMACRO específico del
                   useragent, en cuyo caso se llama y se termina.

                Esta macro se invoca para intercom y paging para intentar habilitar el
                auto-answer del dispositivo destino. Los dispositivos con necesidades especiales se pueden manejar
                con la macro específica del dispositivo. Por ejemplo, si tiene un dispositivo que
                no puede hacer auto-answer salvo configurando específicamente una tecla de línea en
                el dispositivo que siempre contesta, podría usar una macro específica del dispositivo
                para cambiar la cadena de marcación. Si tuviera un conjunto de tales dispositivos, podría
                estandarizar los números de dispositivo (p. ej. nnnn para llamadas normales y 2nnnn
                para llamadas con auto-answer). Luego podría crear una macro de propósito general
                para modificar la cadena de marcación en consecuencia. Las herramientas de aprovisionamiento podrán
                aprovechar la posibilidad de establecer y crear tal capacidad.
                Si tiene un conjunto de dispositivos que se pueden identificar con un useragent SIP
                puede usar una macro general sin definir información en cada dispositivo.
             */

            $autoanswer_arr = paging_get_autoanswer_useragents();

            $macro = 'macro-autoanswer';
            $ext->add($macro, "s", '', new ext_setvar('DIAL', '${DB(DEVICE/${ARG1}/dial)}'));

            // Si estamos en modo de compatibilidad DAHDI, hay que sustituir ZAP por DAHDI
            if ($chan_dahdi) {
                $ext->add($macro, "s", '', new ext_execif('$["${DIAL:0:3}" = "ZAP"]', 'Set','DIAL=DAHDI${DIAL:3}'));
            }
            $ext->add($macro, "s", '', new ext_gotoif('$["${DB(DEVICE/${ARG1}/autoanswer/macro)}" != "" ]', 'macro'));

            // Si no hay variables de auto-answer específicas del teléfono, no importa qué teléfono sea más abajo
            //
            if (!empty($autoanswer_arr)) {
                // SIPPEER() era solo de chan_sip. Con PJSIP el user agent pertenece al contacto
                // registrado: leer el primer contacto del AOR (con el nombre del dispositivo) y su user_agent.
                $ext->add($macro, "s", '', new ext_setvar('phone', ''));
                // los dispositivos chan_sip (Asterisk <= 20 con chan_sip cargado) conservan la consulta SIPPEER().
                // Se decide al generar el dialplan: SIPPEER() no existe sin chan_sip.
                $chan_sip_ok = function_exists('core_chan_sip_available') ? core_chan_sip_available()
                    : (isset($version) && version_compare($version, '21', 'lt'));
                if ($chan_sip_ok) {
                    $ext->add($macro, "s", '', new ext_gotoif('$["${DIAL:0:4}" != "SIP/"]', 'pjsipua'));
                    $ext->add($macro, "s", '', new ext_setvar('phone', '${SIPPEER(${CUT(DIAL,/,2)},useragent)}'));
                    $ext->add($macro, "s", '', new ext_goto('uadone'));
                }
                $ext->add($macro, "s", 'pjsipua', new ext_gotoif('$["${DIAL:0:6}" != "PJSIP/"]', 'uadone'));
                $ext->add($macro, "s", '', new ext_setvar('PAGE_UA_CONTACTS', '${PJSIP_AOR(${CUT(DIAL,/,2)},contact)}'));
                $ext->add($macro, "s", '', new ext_gotoif('$["${PAGE_UA_CONTACTS}" = ""]', 'uadone'));
                $ext->add($macro, "s", '', new ext_setvar('phone', '${PJSIP_CONTACT(${CUT(PAGE_UA_CONTACTS,\\,,1)},user_agent)}'));
                $ext->add($macro, "s", 'uadone', new ext_noop('phone user agent: ${phone}'));
            }
            // Antes se establecían aquí todas las variables (ALERTINFO, CALLINFO, etc.). Eso se movió a cada
            // grupo de paging y a la macro principal de intercom, ya que era redundante para cada teléfono y causaba mucha sobrecarga
            // con grupos de paging grandes.
            //

            // Los valores predeterminados están listos, ahora hacer ajustes específicos para los teléfonos detectados
            // Estos también provienen de la tabla SQL, donde las instalaciones pueden hacer personalizaciones
            //
            foreach ($autoanswer_arr as $autosetting) {
                $useragent   = trim($autosetting['useragent']);
                $autovar     = trim($autosetting['var']);
                $data        = trim($autosetting['setting']);
                if (ltrim($autovar,'_') == 'ALERTINFO') {
                    $data = paging_header_value('Alert-Info', $data);
                } elseif (ltrim($autovar,'_') == 'CALLINFO') {
                    $data = paging_header_value('Call-Info', $data);
                }
                switch (ltrim($autovar,'_')) {
                    case 'ANSWERMACRO':
                        $has_answermacro = true;
                        // continúa al siguiente caso (fall through), sin break a propósito
                    case 'ALERTINFO':
                    case 'CALLINFO':
                    case 'SIPURI':
                    case 'VXML_URL':
                    case 'DOPTIONS':
                    case 'DTIME':
                    default:
                        if (trim($data) != "") {
                            $ext->add($macro, "s", '', new ext_execif('$["${phone:0:'.strlen($useragent).'}" = "'.$useragent.'"]', 'Set',$autovar.'='.$data));
                        }
                        break;
                }
            }

            // Ya hechos los ajustes, establecer las cabeceras y terminar
            //
            if ($has_answermacro) {
                $ext->add($macro, "s", '', new ext_gotoif('$["${ANSWERMACRO}" != ""]','macro2'));
            }
            $ext->add($macro, "s", '', new ext_gosubif('$["${ALERT_INFO}"!="" & "${HASH(SIPHEADERS,Alert-Info)}"=""]', 'func-set-sipheader,s,1', false, 'Alert-Info,${ALERT_INFO}', false));
            $ext->add($macro, "s", '', new ext_gosubif('$["${CALLINFO}"!="" & "${HASH(SIPHEADERS,Call-Info)}"=""]', 'func-set-sipheader,s,1',false,'Call-Info,${CALLINFO}', false));
            $ext->add($macro, "s", '', new ext_execif('$["${SIPURI}" != ""]', 'Set','__SIP_URI_OPTIONS=${SIPURI}'));
            // Macro() regresaba al llamante al final de una macro; con el
            // port a Gosub, las ramas etiquetadas de abajo (colocadas con un
            // salto de prioridad) se alcanzaban por caída directa, lo que colgaba la
            // pierna del paging. Ahora cada ruta retorna explícitamente.
            $ext->add($macro, "s", '', new ext_return());
            $ext->add($macro, "s", 'macro', new ext_macro('${DB(DEVICE/${ARG1}/autoanswer/macro)}','${ARG1}'), 'n',2);
            $ext->add($macro, "s", '', new ext_return());
            if ($has_answermacro) {
                $ext->add($macro, "s", 'macro2', new ext_macro('${ANSWERMACRO}','${ARG1}'), 'n',2);
                $ext->add($macro, "s", '', new ext_return());
            }


            // Macro para aplicar las cabeceras SIP al canal.
            //   function ext_gosubif($condition, $true_priority, $false_priority = false, $true_args = '', $false_args = '') {
            //
            $ext->add("autoanswer", "s", '', new ext_gosubif('$["${ARG1}" != ""]', 'func-set-sipheader,s,1', false, 'Alert-Info,${ARG1}'));
            $ext->add("autoanswer", "s", '', new ext_gosubif('$["${ARG2}" != ""]', 'func-set-sipheader,s,1', false, 'Call-Info,${ARG2}'));
            $ext->add("autoanswer", "s", '', new ext_gosub('func-apply-sipheaders,s,1'));
            $ext->add("autoanswer", "s", '', new ext_return());

            //cosas de auto answer
            //establecer las variables de autoanswer
            if (!empty($custom_vars)) {
                foreach ($custom_vars as $key => $value) {
                    $ext->add($apppaging, '_AUTOASWER.', '', new ext_setvar('_'.ltrim($key,'_'), $value));
                }
                $ext->add($apppaging, '_AUTOASWER.', '', new ext_macro('autoanswer','${EXTEN:9}'));
                $ext->add($apppaging, '_AUTOASWER.', '', new ext_return());
            }

            // Configurar variables antes del script AGI
            //
            $ext->add($apppaging, 'ssetup', '', new ext_set('_SIPURI', ''));
            if (isset($alertinfo) && trim($alertinfo) != "") {
                $ext->add($apppaging, 'ssetup', '', new ext_set('_ALERTINFO', $alertinfo));
            }
            
            if (isset($callinfo) && trim($callinfo) != "") {
                $ext->add($apppaging, 'ssetup', '', new ext_set('_CALLINFO', $callinfo));
            }
            if (isset($sipuri) && trim($sipuri) != "") {
                $ext->add($apppaging, 'ssetup', '', new ext_set('_SIPURI', $sipuri));
            }
            if (isset($vxml_url) && trim($vxml_url) != "") {
                $ext->add($apppaging, 'ssetup', '', new ext_set('_VXML_URL', $vxml_url));
            }
            if (isset($doptions) && trim($doptions) != "") {
                $ext->add($apppaging, 'ssetup', '', new ext_set('_DOPTIONS', $doptions));
            }
            $ext->add($apppaging, 'ssetup', '', new ext_set('_DTIME', $dtime));
            $ext->add($apppaging, 'ssetup', '', new ext_set('_ANSWERMACRO', ''));

            $page_opts = $amp_conf['ASTCONFAPP'] == 'app_confbridge' ? '1qs' : '1dqsx';
            $ext->add($apppaging, 'ssetup', '', new ext_set('PAGE_CONF', '${EPOCH}${RAND(100,999)}'));
            $ext->add($apppaging, 'ssetup', '', new ext_return());
                
            // Versión normal del paging (ahora también usada para Force)
            // Si había custom_vars, invocar primero la subrutina AUTOASWER; de lo contrario ir
            // directo a macro-autoanswer
            if (!empty($custom_vars)) {
                $ext->add($apppaging, "_PAGE.", 'SKIPCHECK', new ext_gosub('AUTOASWER${EXTEN:4},1'));
            } else {
                $ext->add($apppaging, "_PAGE.", 'SKIPCHECK', new ext_macro('autoanswer', '${EXTEN:4}'));
            }
            $ext->add($apppaging, "_PAGE.", '', new ext_dial('${DIAL}','${DTIME},${DOPTIONS}b(autoanswer^s^1(${ALERTINFO},${CALLINFO}))'));
            $ext->add($apppaging, "_PAGE.", 'skipself', new ext_hangup());

            // Probar la versión ChanSpy
            $ext->add($apppaging, "_SPAGE.", 'chanspy', new ext_chanspy('${SP_DEVICE}-','qW'));
            $ext->add($apppaging, "_SPAGE.", '', new ext_hangup());

            $apppagegroups = 'app-pagegroups';
            // Ahora obtener una lista de todos los grupos de paging...
            $sql = "SELECT page_group, force_page, duplex FROM paging_config";
            $paging_groups = $db->getAll($sql, DB_FETCHMODE_ASSOC);
            
            if (!$paging_groups) {
                break;//no hace falta continuar si no tenemos grupos de paging
            }

            // Si es Asterisk 10 y app_confbridge:
            //
            // Común a admin:
            //  d: conferencia agregada dinámicamente
            //  o: optimización de hablantes (no mezclar a los que no hablan)
            //  q: modo silencioso, sin sonidos de entrada/salida
            //  x: cerrar la conferencia cuando sale el último usuario marcado
            //
            // No en Admin:
            //  1: ???
            //  s: presentar menú

            if ($amp_conf['ASTCONFAPP'] == 'app_confbridge' && $ast_ge_10 
                && isset($conferences_conf) && is_a($conferences_conf, "conferences_conf")) {
                $pu = 'page_user';
                $pud = 'page_user_duplex';
                foreach (array($pu, $pud) as $u) {
                    $conferences_conf->addConfUser($u, 'quiet', 'yes');
                    $conferences_conf->addConfUser($u, 'announce_user_count', 'no');
                    $conferences_conf->addConfUser($u, 'wait_marked', 'yes');
                    $conferences_conf->addConfUser($u, 'end_marked', 'yes');
                    $conferences_conf->addConfUser($u, 'dsp_drop_silence', 'yes');
                    $conferences_conf->addConfUser($u, 'announce_join_leave', 'no');
                    $conferences_conf->addConfUser($u, 'admin', 'no');
                    $conferences_conf->addConfUser($u, 'marked', 'no');
                }
                $conferences_conf->addConfUser($pu, 'startmuted', 'yes');
            }

            foreach ($paging_groups as $thisgroup) {
                $grp=trim($thisgroup['page_group']);
                switch ($thisgroup['force_page']) {
                case 1:
                    $pagemode = 'FPAGE';
                break;
                case 2:
                    $pagemode = 'SPAGE';
                break;
                case 0:
                default:
                    $pagemode = 'PAGE';
                break;
                }

                $sql = 'SELECT ext FROM paging_groups WHERE page_number = ?';
                $all_exts = $db->getCol($sql, 0, array($grp));
                if ($db->IsError($all_exts)) {
                    die_tlaniapbx($all_exts->getDebugInfo());
                }
                    
                // Crear el contexto de paging usado en la aplicación de paging para que cada teléfono haga auto-answer
                //agregar ext-paging con gotos a nuestro contexto app-paging y un hint para el paging
                $extpaging = 'ext-paging';
                $ext->add($extpaging, $grp, '', new ext_goto($apppagegroups . ',' . $grp . ',1'));
                $ext->addInclude('from-internal-noxfer-additional',$extpaging, _dgettext('paging','Paging and Intercom'));
                $ext->addHint($extpaging, $grp, 'Custom:PAGE' . $grp);
                    
                //dialplan de app-page
                    
                $ext->add($apppagegroups, $grp, '', new ext_macro('user-callerid'));
                $ext->add($apppagegroups, $grp, '', new ext_set('_PAGEGROUP', $grp));
                    
                //si el grupo de paging está en uso, ir a busy
                $ext->add($apppagegroups, $grp, 'busy-check', new ext_gotoif('$[${TRYLOCK(apppagegroups'. $grp .')}]', '', 'busy'));
                    
                //poner el blf en uso
                $ext->add($apppagegroups, $grp, 'devstate', new ext_setvar('DEVICE_STATE(Custom:PAGE' . $grp .')', 'INUSE'));
                    
                $ext->add($apppagegroups, $grp, '', new ext_answer(''));
                $ext->add($apppagegroups, $grp, '', new ext_gosub('1','ssetup', $apppaging));
                $ext->add($apppagegroups, $grp, '', new ext_set('PAGEMODE', $pagemode));
                $ext->add($apppagegroups, $grp, '', new ext_set('PAGE_MEMBERS', implode('-', $all_exts)));
                if ($amp_conf['ASTCONFAPP'] == 'app_confbridge' && $ast_ge_10) { 
                    $ext->add($apppagegroups, $grp, '', new ext_set('PAGE_CONF_OPTS', ($thisgroup['duplex'] ? 'duplex' : '')));
                } else {
                    $ext->add($apppagegroups, $grp, '', new ext_set('PAGE_CONF_OPTS', $page_opts . (!$thisgroup['duplex'] ? 'm' : '')));
                }
                $ext->add($apppagegroups, $grp, 'agi', new ext_agi('page.agi'));            

                //no podemos usar originate desde el dialplan porque el comando de dialplan no es asíncrono
                //nos gustaría poder hacerlo...
                //este código está aquí como señal de esperanza -MB
                /*foreach ($page_members as $member) {
                        $ext->add($apppagegroups, $grp, 'page', new ext_originate($member,'app','meetme', '${PAGE_CONF}\,${PAGE_CONF_OPTS}'));
                }*/                    
                // TODO este es el maestro, así que establecer lo apropiado
                //      Esto es lo que tienen todos los demás: 1doqsx
                //      Común:
                //        d: conferencia agregada dinámicamente
                //        o: optimización de hablantes (no mezclar a los que no hablan)
                //        q: modo silencioso, sin sonidos de entrada/salida
                //        x: cerrar la conferencia cuando sale el último usuario marcado
                //      Agregado:
                //          w: W() esperar hasta que entre un usuario marcado a la conferencia
                //          A: establecer modo marcado
                //          G: G() reproducir un anuncio de introducción en la conferencia
                //      Eliminado:
                //        1: ???
                //        s: presentar menú
                //
                //
                if ($amp_conf['ASTCONFAPP'] == 'app_confbridge' && $ast_ge_10) { 
                    $ext->add($apppagegroups, $grp, '', new ext_set('CONFBRIDGE(user,template)', $pud));
                    $ext->add($apppagegroups, $grp, '', new ext_set('CONFBRIDGE(user,admin)', 'yes'));
                    $ext->add($apppagegroups, $grp, '', new ext_set('CONFBRIDGE(user,marked)', 'yes'));
                    // TODO: ¿debería no tener menú?
                    $ext->add($apppagegroups, $grp, 'page', new ext_meetme('${PAGE_CONF}',',','admin_menu'));
                } else {
                    $ext->add($apppagegroups, $grp, 'page', new ext_meetme('${PAGE_CONF}', 'dqwxAG'));
                }
                $ext->add($apppagegroups, $grp, '', new ext_hangup());
                $ext->add($apppagegroups, $grp, 'busy', new ext_set('PAGE${PAGEGROUP}BUSY', 'TRUE'));
                $ext->add($apppagegroups, $grp, 'play-busy', new ext_busy(3));
                $ext->add($apppagegroups, $grp, 'busy-hang', new ext_goto('app-pagegroups,h,1'));
            }
            
            //h
            $ext->add($apppagegroups, 'h', '', 
                new ext_execif('$[${ISNULL(${PAGE${PAGEGROUP}BUSY})}]', 'Set', 'DEVICE_STATE(Custom:PAGE${PAGEGROUP})=NOT_INUSE'));
            
            //reproducción del paging
            $c = 'app-page-stream';
            $ext->add($c, 's', '', new ext_wait(1));
            $ext->add($c, 's', '', new ext_answer());

            // TODO: PAGE_CONF_OPTS se restablece en el script agi, así que usar simplemente el contexto adecuado si es 10+confbridge sin mute
            // x: cerrar la conferencia cuando sale el último usuario marcado
            // q: modo silencioso, sin sonidos de entrada/salida
            //
            // TODO: Idealmente lo que queremos es marcar el stream y esperar eso; si no hay stream, no esperar al usuario marcado. Sin embargo,
            //       parece que para terminar una conferencia hay que hacer kick después del último usuario marcado, ya que no tiene que haber
            //       un admin, hasta donde puedo ver.
            //
            //
            if ($amp_conf['ASTCONFAPP'] == 'app_confbridge' && $ast_ge_10) { 
                $ext->add($c, 's', '', new ext_set('CONFBRIDGE(user,template)', $pud));
                $ext->add($c, 's', '', new ext_set('CONFBRIDGE(user,marked)', 'yes'));
                $ext->add($c, 's', '', new ext_meetme('${PAGE_CONF}','',''));
            } else {
                $ext->add($c, 's', '', new ext_meetme('${PAGE_CONF}', '${PAGE_CONF_OPTS}'));
            }
            $ext->add($c, 's', '', new ext_hangup());
            
        break;
    }
}

// Este es el hook para 'destinations'
function paging_destinations() {
    $results = paging_list();
    // devolver un arreglo asociativo con destino y descripción
        $extens = array();
    if (isset($results)) {
        foreach($results as $result){
            $desc = $result['description'] ? $result['description'] : __('Page Group') . ' ' . $result['page_group'];
            $extens[] = array('destination' => 'app-pagegroups,' . $result['page_group'] . ',1', 'description' => $desc);
        }
        return $extens;
    } else {
        return null;
    }
}

function paging_getdest($exten) {
    return array('pagegroups,'.$exten.',1');
}

/**
 * Devuelve el valor de un ajuste de cabecera SIP sin su prefijo "Name:".
 *
 * Las filas de paging_autoanswer históricamente guardan líneas de cabecera completas como
 * "Alert-Info: Ring Answer" (la forma SIPAddHeader de chan_sip). Las cabeceras
 * ahora se establecen mediante HASH(__SIPHEADERS,<name>) y func-apply-sipheaders, que
 * agrega el nombre de la cabecera, por lo que el prefijo no debe llegar al dialplan.
 * Las filas almacenadas no se tocan; el prefijo se quita al generar.
 */
function paging_header_value($name, $setting) {
    $setting = trim((string)$setting);
    $prefix = $name . ':';
    if (strncasecmp($setting, $prefix, strlen($prefix)) == 0) {
        $setting = trim(substr($setting, strlen($prefix)));
    }
    return $setting;
}

function paging_get_autoanswer_defaults($orderd = false) {
    global $db;

    $sql = "SELECT * FROM paging_autoanswer WHERE useragent = 'default'";
    $results = $db->getAll($sql,DB_FETCHMODE_ASSOC);
    if(DB::IsError($results)) {
        $results = array();
    } 
    if ($orderd) {
        foreach ($results as $r) {
            $res[$r['var']] = $r['setting'];    
        }
        $results = $res;
    }
    return $results;
}

function paging_set_autoanswer_defaults($data) {
    global $db;
    
    if (!is_array($data)) {
        return false;
    }    
    
    foreach ($data as $k => $v) {
        $put[] = array('default', $k, $v);
    }
    
    $sql = "REPLACE INTO paging_autoanswer (useragent, var, setting) VALUES (?, ?, ?)";
    $sql = $db->prepare($sql);
    $res = $db->executeMultiple($sql, $put);
    db_e($res);
    
    return true;
}

function paging_get_autoanswer_useragents($useragent = '') {
    global $db;

    $sql = "SELECT * FROM paging_autoanswer WHERE useragent != 'default' ";
    if ($useragent != "") {
        $sql .= "AND useragent = $useragent ";
    }
    $results = $db->getAll($sql,DB_FETCHMODE_ASSOC);
    if(DB::IsError($results)) {
        $results = array();
    } 
    return $results;
}

function paging_list() {
    global $db;

    $sql = "SELECT page_group, description FROM paging_config ORDER BY page_group";
    $results = $db->getAll($sql,DB_FETCHMODE_ASSOC);
    if(DB::IsError($results)) {
        $results = null;
    } else {
        $default = paging_get_default();
        foreach ($results as $key => $list) {
            $results[$key][0] = $list['page_group'];
            if ($list['page_group'] === $default) {
                $results[$key]['is_default'] = true;
            } else {
                $results[$key]['is_default'] = false;
            }
        }
    }
    return $results;
}

function paging_check_extensions($exten=true) {
    global $active_modules;

    $extenlist = array();
    if (is_array($exten) && empty($exten)) {
        return $extenlist;
    }

    $sql = "SELECT page_group, description FROM paging_config ";
    if (is_array($exten)) {
        $sql .= "WHERE page_group in ('".implode("','",$exten)."')";
    }
    $sql .= " ORDER BY page_group";
    $results = sql($sql,"getAll",DB_FETCHMODE_ASSOC);

    $type = isset($active_modules['paging']['type'])?$active_modules['paging']['type']:'setup';
    foreach ($results as $result) {
        $thisexten = $result['page_group'];
        $extenlist[$thisexten]['description'] = __("Page Group: ").$result['description'];
        $extenlist[$thisexten]['status'] = 'INUSE';
        $extenlist[$thisexten]['edit_url'] = 'config.php?type='.urlencode($type).'setup&display=paging&selection='.urlencode($thisexten).'&action=modify';
    }
    return $extenlist;
}

function paging_get_devs($grp) {
    global $db;

    $sql = "SELECT ext FROM paging_groups where page_number=?";
    $results = $db->getAll($sql, array($grp));
    if(DB::IsError($results)) 
        $results = array();
    foreach ($results as $val)
        $tmparray[] = $val[0];
    return $tmparray;
}

function paging_get_pagingconfig($grp) {
    global $db;

    // Por si alguien intenta pasarse de listo con una inyección SQL.
    $grp = $db->escapeSimple($grp); 

    $sql = "SELECT * FROM paging_config WHERE page_group='$grp'";
    $results = $db->getRow($sql, DB_FETCHMODE_ASSOC);
    if(DB::IsError($results)) {
        $results = null;
    }
    $sql = "SELECT * FROM admin WHERE variable='default_page_grp' AND value='$grp'";
    $default_group = $db->getRow($sql, DB_FETCHMODE_ASSOC);
    if(DB::IsError($default_group)) {
        $results['default_group'] = 0;
    } else {
        $results['default_group'] = empty($default_group) ? 0 : $default_group['value'];
    }
    return $results;
}

function paging_modify($oldxtn, $xtn, $plist, $force_page, $duplex, $description='', $default_group=0) {
    global $db;

    // Por si alguien intenta pasarse de listo con una inyección SQL.
    $xtn = $db->escapeSimple($xtn);

    // Eliminarlo si existe.
    paging_del($oldxtn);

    // Ahora agregarlo todo de nuevo.
    paging_add($xtn, $plist, $force_page, $duplex, $description, $default_group);

    // Y necesitamos una recarga.
    needreload();

}

function paging_del($xtn) {
    global $db;
    $sql = "DELETE FROM paging_groups WHERE page_number='$xtn'";
    $res = $db->query($sql);
    if (DB::isError($res)) {
        var_dump($res);
        die_tlaniapbx("Error in paging_del(): ");
    }
    
    $sql = "DELETE FROM paging_config WHERE page_group='$xtn'";
    $res = $db->query($sql);
    if (DB::isError($res)) {
        var_dump($res);
        die_tlaniapbx("Error in paging_del(): ");
    }
    sql("DELETE FROM `admin` WHERE variable = 'default_page_grp' AND value = '$xtn'");
    
    needreload();
}

function paging_add($xtn, $plist, $force_page, $duplex, $description, $default_group) {
    global $db;

    // $plist contiene una cadena de extensiones, con \n como separador. 
    // Dividirla primero.
    if (is_array($plist)) {
        $xtns = $plist;
    } else {
        $xtns = explode("\n",$plist);
    }
    foreach (array_keys($xtns) as $val) {
        $val = $db->escapeSimple(trim($xtns[$val]));
        // Comprobar la validez de la entrada.
        
        $sql = "INSERT INTO paging_groups(page_number, ext) VALUES ('$xtn', '$val')";
        $db->query($sql);
    }
    
    $description = $db->escapeSimple(trim($description));
    $sql = "INSERT INTO paging_config(page_group, force_page, duplex, description) VALUES ('$xtn', '$force_page', '$duplex', '$description')";
    $db->query($sql);
    
    if ($default_group) {
        sql("DELETE FROM `admin` WHERE variable = 'default_page_grp'");
        sql("INSERT INTO `admin` (variable, value) VALUES ('default_page_grp', '$xtn')");
    } else {
        sql("DELETE FROM `admin` WHERE variable = 'default_page_grp' AND value = '$xtn'");
    }
    
    needreload();
}

function paging_check_default($extension) {
    $sql = "SELECT ext FROM paging_groups WHERE ext = '$extension' AND page_number = (SELECT value FROM admin WHERE variable = 'default_page_grp' limit 1)";
    $results = sql($sql,"getAll");
    return (count($results) ? 1 : 0);
}

function paging_get_default() {
    $default_group = sql("SELECT value FROM `admin` WHERE variable = 'default_page_grp' limit 1", "getOne");
  return $default_group;
}

function paging_set_default($extension, $value) {
    $default_group = sql("SELECT value FROM `admin` WHERE variable = 'default_page_grp' limit 1", "getOne");
    if ($default_group == '') {
        return false;
    }
    sql("DELETE FROM paging_groups WHERE ext = '$extension' AND page_number = '$default_group'");
    if ($value == 1) {
        sql("INSERT INTO paging_groups (page_number, ext) VALUES ('$default_group', '$extension')");
    }
}
    
function paging_configpageinit($pagename) {
    global $currentcomponent;

    $action = isset($_REQUEST['action'])?$_REQUEST['action']:null;
    $extdisplay = isset($_REQUEST['extdisplay'])?$_REQUEST['extdisplay']:null;
    $extension = isset($_REQUEST['extension'])?$_REQUEST['extension']:null;
    $tech_hardware = isset($_REQUEST['tech_hardware'])?$_REQUEST['tech_hardware']:null;

    // Solo queremos enganchar las páginas 'devices' o 'extensions'.
    if ($pagename != 'devices' && $pagename != 'extensions') {
        return true;
    }

    if ($tech_hardware != null && ($pagename == 'extensions' || $pagename == 'devices')) {
        paging_applyhooks();
        $currentcomponent->addprocessfunc('paging_configprocess', 8);
    } elseif ($action=="add") {
        // No necesitamos mostrar nada en un 'add', pero sí procesar los datos devueltos.
        $currentcomponent->addprocessfunc('paging_configprocess', 8);
    } elseif ($extdisplay != '') {
        // Ahora se está viendo una extensión, así que hay que mostrar _y_ procesar.
        paging_applyhooks();
        $currentcomponent->addprocessfunc('paging_configprocess', 8);
    }
}

function paging_applyhooks() {
    global $currentcomponent;

    // Agregar la función 'process': se invoca cuando se carga la página, para engancharse a
    // la visualización de contenido en la página.
    $currentcomponent->addoptlistitem('page_group', '0', __("Exclude"));
    $currentcomponent->addoptlistitem('page_group', '1', __("Include"));
    $currentcomponent->setoptlistopts('page_group', 'sort', false);

    $currentcomponent->addguifunc('paging_configpageload');
}

/*
*/
// Se invoca antes de mostrar realmente la página, por lo que podemos usar addguielem().
function paging_configpageload() {
    global $currentcomponent;

    // Inicializar variables desde $_REQUEST[]
    $action = isset($_REQUEST['action']) ? $_REQUEST['action']:null;
    $extdisplay = isset($_REQUEST['extdisplay']) ? $_REQUEST['extdisplay']:null;
    $tech_hardware = isset($_REQUEST['tech_hardware']) ? $_REQUEST['tech_hardware']:'';
    
    // No mostrar esto si está en una página de 'Esta extensión ha sido eliminada'.
    if ($action != 'del' && $tech_hardware != 'virtual') {

        $default_group = sql("SELECT value FROM `admin` WHERE variable = 'default_page_grp'", "getOne");
        $section = __("Default Group Inclusion");
        if ($default_group != "") {
            $in_default_page_grp = paging_check_default($extdisplay);
            $currentcomponent->addguielem($section, new gui_selectbox('in_default_page_grp', $currentcomponent->getoptlist('page_group'), $in_default_page_grp, __('Default Page Group'), __('You can include or exclude this extension/device from being part of the default page group when creating or editing.'), false));
        } 
    }
}

function paging_configprocess() {
    global $db;

    //crear variables a partir del request
    //
    $action = isset($_REQUEST['action'])?$_REQUEST['action']:null;
    $ext = isset($_REQUEST['extdisplay'])?$_REQUEST['extdisplay']:null;
    $extn = isset($_REQUEST['extension'])?$_REQUEST['extension']:null;
    $in_default_page_grp = isset($_REQUEST['in_default_page_grp'])?$_REQUEST['in_default_page_grp']:false;

    if (($_REQUEST['display'] == 'devices') && $action == 'add') {
        $extdisplay = $_REQUEST['deviceid'];
    } else {
        $extdisplay = ($ext=='') ? $extn : $ext;
    }
    // La barra de acciones envía action=delete al eliminar la extensión o el dispositivo.
    if ($action == 'delete' && isset($_REQUEST['display']) && ($_REQUEST['display'] == 'extensions' || $_REQUEST['display'] == 'devices')) {
        $action = 'del';
    }

    if ($action == "add" || $action == "edit") {
        if (!isset($GLOBALS['abort']) || $GLOBALS['abort'] !== true) {
            if ($in_default_page_grp !== false) {
                paging_set_default($extdisplay, $in_default_page_grp);
            }
        }
    } elseif ($action == "del") {
        $sql = "DELETE FROM paging_groups WHERE ext = '$extdisplay'";
        sql($sql);
    }
}

?>
