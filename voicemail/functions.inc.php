<?php
/*
 * Tlania PBX
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Modified by Tlania: product name changed to Tlania; comments translated to Spanish; ported to PHP 8.5 and Asterisk 24; security and SQL fixes; bug fixes.
 * Modifications Copyright (c) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: Copyright 2006-2013 Schmooze Com Inc.
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
if (!defined('TLANIAPBX_IS_AUTH')) { die('No direct script access allowed'); }
//    License for all code of this IssabelPBX module can be found in the license file inside the module directory
//    Copyright 2006-2013 Schmooze Com Inc.
//

class vmxObject {

    var $exten;

    // constructor
    function __construct($myexten) {
        $this->exten = $myexten;
    }
        
    function isInitialized($mode="unavail") {
        global $astman;
        if ($astman && ($mode == "unavail" || $mode == "busy")) {
            $vmx_state=trim($astman->database_get("AMPUSER",$this->exten."/vmx/$mode/state"));
            if (isset($vmx_state) && ($vmx_state == 'enabled' || $vmx_state == 'disabled') || $vmx_state == 'blocked') {
                return true;
            } else {
                return false;
            }
        }
        return false;
    }
    function isEnabled($mode="unavail") {
        global $astman;
        if ($astman && ($mode == "unavail" || $mode == "busy")) {
            $vmx_state=trim($astman->database_get("AMPUSER",$this->exten."/vmx/$mode/state"));
            if (isset($vmx_state) && ($vmx_state == 'enabled' || $vmx_state == 'disabled')) {
                return true;
            } else {
                return false;
            }
        }
        return false;
    }

    function disable() {
        $ret = $this->setState('blocked','unavail');
        return $this->setState('blocked','busy') && $ret;
    }

    function getState($mode="unavail") {
        global $astman;
        if ($astman && ($mode == "unavail" || $mode == "busy")) {
            return trim($astman->database_get("AMPUSER",$this->exten."/vmx/$mode/state"));
        } else {
            return false;
        }
    }

    function setState($state="enabled", $mode="unavail") {
        global $astman;
        if ($astman && ($mode == "unavail" || $mode == "busy")) {
            $astman->database_put("AMPUSER", $this->exten."/vmx/$mode/state", "$state");
            return true;
        } else {
            return false;
        }
    }

    function getVmPlay($mode="unavail") {
        global $astman;
        if ($astman && ($mode == "unavail" || $mode == "busy")) {
            return (trim($astman->database_get("AMPUSER",$this->exten."/vmx/$mode/vmxopts/timeout")) != 's');
        } else {
            return false;
        }
    }

    function setVmPlay($opts=true, $mode="unavail") {
        global $astman;
        if ($astman && ($mode == "unavail" || $mode == "busy")) {
            $val = $opts ? '' : 's';
            $astman->database_put("AMPUSER", $this->exten."/vmx/$mode/vmxopts/timeout", $val);
            return true;
        } else {
            return false;
        }
    }

    function hasFollowMe() {
        global $astman;
        if ($astman) {
            return ($astman->database_get("AMPUSER",$this->exten."/followme/ddial")) == "" ? false : true;
        } else {
            return false;
        }
    }

    function isFollowMe($digit="1", $mode="unavail") {
        global $astman;
        if ($astman && ($mode == "unavail" || $mode == "busy")) {
            return $astman->database_get("AMPUSER",$this->exten."/vmx/$mode/$digit/ext") == 'FM'.$this->exten ? true : false;
        } else {
            return false;
        }
    }

    function setFollowMe($digit="1", $mode="unavail", $context='ext-findmefollow', $priority='1') {
        global $astman;
        if ($astman && ($mode == "unavail" || $mode == "busy")) {
            $astman->database_put("AMPUSER", $this->exten."/vmx/$mode/$digit/ext", "FM".$this->exten);
            $astman->database_put("AMPUSER", $this->exten."/vmx/$mode/$digit/context", $context);
            $astman->database_put("AMPUSER", $this->exten."/vmx/$mode/$digit/pri", $priority);
            return true;
        } else {
            return false;
        }
    }

    function getMenuOpt($digit="0", $mode="unavail") {
        global $astman;
        if ($astman && ($mode == "unavail" || $mode == "busy")) {
            return trim($astman->database_get("AMPUSER",$this->exten."/vmx/$mode/$digit/ext"));
        } else {
            return false;
        }
    }

    function setMenuOpt($opt="", $digit="0", $mode="unavail", $context="from-internal", $priority="1") {
        global $astman;
        if ($astman && ($mode == "unavail" || $mode == "busy")) {
            if ($opt != "" && ctype_digit($opt)) {
                $astman->database_put("AMPUSER", $this->exten."/vmx/$mode/$digit/ext", $opt);
                $astman->database_put("AMPUSER", $this->exten."/vmx/$mode/$digit/context", $context);
                $astman->database_put("AMPUSER", $this->exten."/vmx/$mode/$digit/pri", $priority);
            } else {
                $astman->database_deltree("AMPUSER/".$this->exten."/vmx/$mode/$digit");
            }
            return true;
        } else {
            return false;
        }
    }
}

function voicemail_get_config($engine) {
    $modulename = 'voicemail';
    
    // Esto genera el dialplan
    global $ext;  
    switch($engine) {
        case "asterisk":
            if (is_array($featurelist = featurecodes_getModuleFeatures($modulename))) {
                foreach($featurelist as $item) {
                    $featurename = $item['featurename'];
                    $fname = $modulename.'_'.$featurename;
                    if (function_exists($fname)) {
                        $fcc = new featurecode($modulename, $featurename);
                        $fc = $fcc->getCodeActive();
                        unset($fcc);
                        
                        if ($fc != '')
                            $fname($fc);
                    } else {
                        $ext->add('from-internal-additional', 'debug', '', new ext_noop($modulename.": No func $fname"));
                        var_dump($item);
                    }    
                }
            }

            // Parche temporal hasta que quitemos estos como globales de VMX Locater y otros lugares
            // Sin embargo, si los quitamos, DEBEMOS hacer algunos cambios en el dialplan actualmente comentado
            // en el código de vmx locater en core
            $settings = voicemail_admin_get();
            foreach ($settings as $k => $v) {
                $ext->addGlobal($k, $v);
                // Nunca mostrar credenciales en la consola ni en tlaniapbx.log; el global conserva el valor real.
                $shown = preg_match('/PASS|SECRET/i', $k) ? '********' : $v;
                out(sprintf(__("Added to globals: %s"),"$k = $shown"));
            }
        break;
    }
}

function voicemail_directdialvoicemail($c) {
    global $ext;

    $userlist = core_users_list();
    if (is_array($userlist)) {
        foreach($userlist as $item) {
            $exten = core_users_get($item[0]);
            $vm = ((($exten['voicemail'] == "novm") || ($exten['voicemail'] == "disabled") || ($exten['voicemail'] == "")) ? "novm" : $exten['extension']);

            if($vm != "novm") {
                $context = 'ext-local';
                $exten_num = $exten['extension'];
                // Normalmente se invoca desde macro-exten-vm, pero si el destino de follow-me debe ir por esta ruta
                $ext->add($context, $c.$exten_num, '', new ext_macro('vm',$vm.',DIRECTDIAL,${IVR_RETVM}'));
                $ext->add($context, $c.$exten_num, '', new ext_goto('1','vmret'));

                $ivr_context = 'from-did-direct-ivr';
                $ext->add($ivr_context, $c.$exten_num, '', new ext_macro('blkvm-clr'));
                $ext->add($ivr_context, $c.$exten_num, '', new ext_setvar('__NODEST', ''));
                $ext->add($ivr_context, $c.$exten_num, '', new ext_macro('vm',$vm.',DIRECTDIAL,${IVR_RETVM}'));
                $ext->add($ivr_context, $c.$exten_num, '', new ext_gotoif('$["${IVR_RETVM}" = "RETURN" & "${IVR_CONTEXT}" != ""]','ext-local,vmret,playret'));
            }
        }
    }
}

function voicemail_myvoicemail($c) {
    global $ext;
    global $core_conf;

    $id = "app-vmmain"; // El contexto a incluir

    $ext->addInclude('from-internal-additional', $id, _dgettext('voicemail','Voicemail')); // Agregar el include desde from-internal

    $ext->add($id, $c, '', new ext_answer('')); // $cmd,1,Answer
    $ext->add($id, $c, '', new ext_wait('1')); // $cmd,n,Wait(1)
    $ext->add($id, $c, '', new ext_macro('user-callerid')); // $cmd,n,Macro(user-callerid)
    $ext->add($id, $c, '', new ext_macro('get-vmcontext','${AMPUSER}')); 
    $ext->add($id, $c, 'check', new ext_vmexists('${AMPUSER}@${VMCONTEXT}')); // n,VoiceMailMain(${VMCONTEXT})
    $ext->add($id, $c, '', new ext_gotoif('$["${VMBOXEXISTSSTATUS}" = "SUCCESS"]', 'mbexist'));
    $ext->add($id, $c, '', new ext_vmmain('')); // n,VoiceMailMain(${VMCONTEXT})
    $ext->add($id, $c, '', new ext_gotoif('$["${IVR_RETVM}" = "RETURN" & "${IVR_CONTEXT}" != ""]','playret'));
    $ext->add($id, $c, '', new ext_macro('hangupcall')); // $cmd,n,Macro(user-callerid)
    $ext->add($id, $c, 'mbexist', new ext_vmmain('${AMPUSER}@${VMCONTEXT}'),'check',101); // n,VoiceMailMain(${VMCONTEXT})
    $ext->add($id, $c, '', new ext_gotoif('$["${IVR_RETVM}" = "RETURN" & "${IVR_CONTEXT}" != ""]','playret'));
    $ext->add($id, $c, '', new ext_macro('hangupcall')); // $cmd,n,Macro(user-callerid)
    $ext->add($id, $c, 'playret', new ext_playback('beep&you-will-be-transfered-menu&silence/1'));
    $ext->add($id, $c, '', new ext_goto('1','return','${IVR_CONTEXT}'));

    // Ahora agregar a sip_general_addtional.conf, solo cuando existe chan_sip (ya no existe en Asterisk 21+).
    // Cuando AMI no está disponible durante la generación de configuración, recurrir a la versión de Asterisk para que el
    // ajuste no se descarte silenciosamente en sistemas con chan_sip.
    //
    global $astman;
    if (function_exists('core_chan_sip_available')) {
        $chan_sip = core_chan_sip_available();
    } else {
        $engineinfo = function_exists('engine_getinfo') ? engine_getinfo() : array();
        $astver = isset($engineinfo['version']) ? $engineinfo['version'] : '';
        if ($astver !== '' && version_compare($astver, '21', 'ge')) {
            $chan_sip = false;
        } elseif (is_object($astman) && $astman->connected()) {
            $chan_sip = (bool) $astman->mod_loaded('chan_sip');
        } else {
            $chan_sip = true;
        }
    }
    if ($chan_sip && isset($core_conf) && is_a($core_conf, "core_conf") && method_exists($core_conf, 'addSipGeneral')) {
        $core_conf->addSipGeneral('vmexten',$c);
    }
}

function voicemail_dialvoicemail($c) {
    global $ext,$amp_conf,$astman;

    $id = "app-dialvm"; // El contexto a incluir

    $ext->addInclude('from-internal-additional', $id, _dgettext('voicemail','Dial Voicemail')); // Agregar el include desde from-internal

    $ext->add($id, $c, '', new ext_macro('user-callerid'));
    $ext->add($id, $c, '', new ext_answer(''));
    $ext->add($id, $c, 'start', new ext_wait('1'));
    $ext->add($id, $c, '', new ext_noop($id.': Asking for mailbox'));
    $ext->add($id, $c, '', new ext_read('MAILBOX', 'vm-login', '', '', 3, 2));
    $ext->add($id, $c, 'check', new ext_noop($id.': Got Mailbox ${MAILBOX}'));
    $ext->add($id, $c, '', new ext_macro('get-vmcontext','${MAILBOX}')); 
    $ext->add($id, $c, '', new ext_vmexists('${MAILBOX}@${VMCONTEXT}'));
    $ext->add($id, $c, '', new ext_gotoif('$["${VMBOXEXISTSSTATUS}" = "SUCCESS"]', 'good', 'bad'));
    $ext->add($id, $c, '', new ext_macro('hangupcall'));
    $ext->add($id, $c, 'good', new ext_noop($id.': Good mailbox ${MAILBOX}@${VMCONTEXT}'));
    $ext->add($id, $c, '', new ext_vmmain('${MAILBOX}@${VMCONTEXT}'));
    $ext->add($id, $c, '', new ext_gotoif('$["${IVR_RETVM}" = "RETURN" & "${IVR_CONTEXT}" != ""]','playret'));
    $ext->add($id, $c, '', new ext_macro('hangupcall'));
    $ext->add($id, $c, 'bad', new ext_noop($id.': BAD mailbox ${MAILBOX}@${VMCONTEXT}'));
    $ext->add($id, $c, '', new ext_wait('1'));
    $ext->add($id, $c, '', new ext_noop($id.': Asking for password so people can\'t probe for existence of a mailbox'));
    $ext->add($id, $c, '', new ext_read('FAKEPW', 'vm-password', '', '', 3, 2));
    $ext->add($id, $c, '', new ext_noop($id.': Asking for mailbox again'));
    $ext->add($id, $c, '', new ext_read('MAILBOX', 'vm-incorrect-mailbox', '', '', 3, 2));
    $ext->add($id, $c, '', new ext_goto('check'));
     $ext->add($id, $c, '', new ext_macro('hangupcall'));
    $ext->add($id, $c, 'playret', new ext_playback('beep&you-will-be-transfered-menu&silence/1'));
    $ext->add($id, $c, '', new ext_goto('1','return','${IVR_CONTEXT}'));

    //res_mwi_blf permite suscribirse a los hints de voicemail; el siguiente código genera el dialplan para hacerlo
        $resmwiblf_check = $astman->send_request('Command', array('Command' => 'module show like res_mwi_blf'));
        $resmwiblf_module = preg_match('/[1-9] modules loaded/', $resmwiblf_check['data']);
        
    if ($resmwiblf_module && $amp_conf['USERESMWIBLF']) {
                $userlist = core_users_list();
                if (is_array($userlist)) {
                        foreach($userlist as $item) {
                                $exten = core_users_get($item[0]);
                                $vm = ((($exten['voicemail'] == "novm") || ($exten['voicemail'] == "disabled") || ($exten['voicemail'] == "")) ? "novm" : $exten['extension']);

                                if($vm != "novm") {
                                        $ext->add($id, $c.$vm, '', new ext_goto('1','dvm${EXTEN:'.strlen($c).'}'));
                                        $ext->addHint($id, $c.$vm, "MWI:$vm@".$exten['voicemail']);
                                }
                        }
                }
        $c = '_dvm.';
        } else {
        // Nótese que este tiene parámetros. Así que hay que agregar '_' al inicio y '.' al final
            // de $c
        $c = "_$c.";
    }
    
    $ext->add($id, $c, '', new ext_answer('')); // $cmd,1,Answer
    $ext->add($id, $c, '', new ext_wait('1')); // $cmd,n,Wait(1)
    // ¿Qué longitud tiene el comando? Hay que quitarlo del frente
    $clen = strlen($c)-2;
    $ext->add($id, $c, '', new ext_macro('get-vmcontext','${EXTEN:'.$clen.'}')); 
    $ext->add($id, $c, '', new ext_vmmain('${EXTEN:'.$clen.'}@${VMCONTEXT}')); // n,VoiceMailMain(${VMCONTEXT})
    $ext->add($id, $c, '', new ext_gotoif('$["${IVR_RETVM}" = "RETURN" & "${IVR_CONTEXT}" != ""]','${IVR_CONTEXT},return,1'));
    $ext->add($id, $c, '', new ext_macro('hangupcall')); // $cmd,n,Macro(user-callerid)
}

function voicemail_configpageinit($pagename) {
    global $currentcomponent;
    global $amp_conf;

    $action = isset($_REQUEST['action'])?$_REQUEST['action']:null;
    $extdisplay = isset($_REQUEST['extdisplay'])?$_REQUEST['extdisplay']:null;
    $extension = isset($_REQUEST['extension'])?$_REQUEST['extension']:null;
    $tech_hardware = isset($_REQUEST['tech_hardware'])?$_REQUEST['tech_hardware']:null;

       // Solo queremos enganchar las páginas 'users' o 'extensions'. 
    if ($pagename != 'users' && $pagename != 'extensions')  {
        return true; 
    }

    if ($tech_hardware != null || $extdisplay != '' || $pagename == 'users') {
        // Función JS necesaria para comprobar voicemail = Enabled
        $js = 'return (theForm.vm.value == "enabled");';
        $currentcomponent->addjsfunc('isVoiceMailEnabled(value,theForm)',$js);

        // JS para verificar que una contraseña vacía esté bien
        $msg = _dgettext('voicemail','Voicemail is enabled but the Voicemail Password field is empty.  Are you sure you wish to continue?');
        $js = 'if(theForm.vmpwd.value.match(/^[0-9A-D\*#]*$/i)) {return true;}else{return false;}';
        $js = 'if (theForm.vmpwd.value == "") { if(confirm("'.$msg.'")) { return true } else { return false; }} else { '.$js.' };';
        $currentcomponent->addjsfunc('isValidVoicemailPass(notused,theForm)', $js);

        $js = 'if(theForm.vmpwd.value.match(/^[0-9A-D\*#]*$/i)) {return true;}else{return false;}';
        $currentcomponent->addjsfunc('isValidVoicemailPass(notused,theForm)', $js);
        $js = "
        if (document.getElementById('vm').value == 'disabled') {
            var dval=true;
            document.getElementById('vmx_state').value='';
            if ($.fn.buttonset) { $('.radioset').buttonset('refresh'); }
        } else {
            var dval=false;
        }
        document.getElementById('vmpwd').disabled=dval;
        document.getElementById('email').disabled=dval;
        document.getElementById('pager').disabled=dval;
        document.getElementById('attach0').disabled=dval;
        document.getElementById('attach1').disabled=dval;
        document.getElementById('saycid0').disabled=dval;
        document.getElementById('saycid1').disabled=dval;
        document.getElementById('envelope0').disabled=dval;
        document.getElementById('envelope1').disabled=dval;
        document.getElementById('delete0').disabled=dval;
        document.getElementById('delete1').disabled=dval;
        ";
        $vmops_imapuser = isset($vmops_imapuser) ? $vmops_imapuser : '';
        $vmops_imappassword = isset($vmops_imappassword) ? $vmops_imappassword : '';
        if ($amp_conf['VM_SHOW_IMAP'] || $vmops_imapuser || $vmops_imappassword) {
            $js .="
            document.getElementById('imapuser').disabled=dval; 
            document.getElementById('imappassword').disabled=dval; 
            ";
        }
        $js .= "
        document.getElementById('options').disabled=dval;
        document.getElementById('vmcontext').disabled=dval;
        document.getElementById('vmx_state').disabled=dval;
        if ($.fn.buttonset) { $('.radioset').buttonset('refresh'); }
        return true;
        ";
        $currentcomponent->addjsfunc('voicemailEnabled(notused,theForm)', $js);
    
        $js = "
            if (document.getElementById('vmx_state').value == 'checked') {
                var dval=false;
            } else {
                var dval=true;
            }
            document.getElementById('vmx_unavail_enabled').disabled=dval;
            document.getElementById('vmx_busy_enabled').disabled=dval;
            document.getElementById('vmx_play_instructions').disabled=dval;
        ";
        $vmxobj = new vmxObject($extdisplay);
        $follow_me_disabled = !$vmxobj->hasFollowMe();

        if (!$follow_me_disabled) {
        $js .= "
            document.getElementById('vmx_option_1_system_default').disabled=dval;
        ";
        }
        $js .= "
            document.getElementById('vmx_option_1_number').disabled=dval;
            document.getElementById('vmx_option_2_number').disabled=dval;
    
            if (document.getElementById('vm').value == 'disabled') {
                document.getElementById('vmx_option_0_number').disabled = true;
                document.getElementById('vmx_option_0_system_default').disabled=true;
            } else {
                document.getElementById('vmx_option_0_system_default').disabled=false;
                if (document.getElementById('vmx_option_0_system_default').checked) {
                    document.getElementById('vmx_option_0_number').disabled = true;
                } else {
                    document.getElementById('vmx_option_0_number').disabled = false;
                }
            }
        ";
                    
        if (!$follow_me_disabled) {
            $js .= "
            if (document.getElementById('vmx_state').value == 'checked') {
                if (document.getElementById('vmx_option_1_system_default').checked) {
                    document.getElementById('vmx_option_1_number').disabled = true;
                } else {
                    document.getElementById('vmx_option_1_number').disabled = false;
                }
            }
            ";
        }

        $js .= 
            "
            return true;
        ";
        $currentcomponent->addjsfunc('vmx_disable_fields(notused)', $js);
    }

    // En un usuario 'nuevo', 'tech_hardware' está definido y no hay extensión. Enganchar la página. 
    if ($tech_hardware != null ) { 
        voicemail_applyhooks(); 
    } elseif ($action=="add") { 
    // No necesitamos mostrar nada en un 'add', pero sí procesar los datos devueltos. 
        // ** ADVERTENCIA **
        // El buzón debe procesarse antes de agregar/eliminar usuarios, por lo tanto $sortorder = 1
        //
        // Más chapucería de components: como esto se invoca primero, hay que determinar si
        // hay un conflicto independiente del componente de usuario para saber si debemos
        // volver a mostrar o no. Ya que estamos, no agregaremos la función process si hay
        // un conflicto
        //
        if ($_REQUEST['display'] == 'users') {
            $usage_arr = framework_check_extension_usage($_REQUEST['extension']);
            if (empty($usage_arr)) {
                $currentcomponent->addprocessfunc('voicemail_configprocess', 1);
            } else {
                voicemail_applyhooks(); 
            }
        } else {
            $currentcomponent->addprocessfunc('voicemail_configprocess', 1);
        }
    } elseif ($extdisplay != '' || $pagename == 'users') { 
    // Ahora se está viendo una extensión, así que hay que mostrar _y_ procesar. 
        voicemail_applyhooks(); 
        $currentcomponent->addprocessfunc('voicemail_configprocess', 1);
    } 
}

function voicemail_applyhooks() {
    global $currentcomponent;

    // Configurar dos listas de opciones que necesitamos
    // Lista Enable / Disable
    $currentcomponent->addoptlistitem('vmena', 'enabled', __('Enabled'));
    $currentcomponent->addoptlistitem('vmena', 'disabled', __('Disabled'));
    $currentcomponent->setoptlistopts('vmena', 'sort', false);
    // Lista Enable / Disable de vmx
    $currentcomponent->addoptlistitem('vmxena', '', __('Disabled'));
    $currentcomponent->addoptlistitem('vmxena', 'checked', __('Enabled'));
    $currentcomponent->setoptlistopts('vmxena', 'sort', false);
    // Lista de botones de radio Yes / No
    $currentcomponent->addoptlistitem('vmyn', 'yes', __('yes'));
    $currentcomponent->addoptlistitem('vmyn', 'no', __('no'));
    $currentcomponent->setoptlistopts('vmyn', 'sort', false);

    // Agregar la función 'process'
    $currentcomponent->addguifunc('voicemail_configpageload');
}

/**
 * Opciones del buzón con las cuatro que se muestran en la página de la extensión (attach, saycid,
 * envelope, delete), con valor 'no' por defecto cuando voicemail.conf no las establece.
 */
function voicemail_vmops_defaults($vmoptions) {
    $defaults = array('attach' => 'no', 'saycid' => 'no', 'envelope' => 'no', 'delete' => 'no');
    return array_merge($defaults, is_array($vmoptions) ? $vmoptions : array());
}

function voicemail_configpageload() {
    global $currentcomponent;
    global $amp_conf;

    // Inicializar variables desde $_REQUEST[]
    $action = isset($_REQUEST['action'])?$_REQUEST['action']:null;
    $ext = isset($_REQUEST['extdisplay'])?$_REQUEST['extdisplay']:null;
    $extn = isset($_REQUEST['extension'])?$_REQUEST['extension']:null;
    $display = isset($_REQUEST['display'])?$_REQUEST['display']:null;

    if ($ext==='') {
        $extdisplay = $extn;
    } else {
        $extdisplay = $ext;
    }

    if ($action != 'del') {
        $vmbox = voicemail_mailbox_get($extdisplay);
        if ( $vmbox == null ) {
            $vm = false;
            $incontext = 'default';
            $vmpwd = null;
            $name = null;
            $email = null;
            $pager = null;
            $vmoptions = null;

            $vmx_state = '';
        } else {
            $incontext = isset($vmbox['vmcontext'])?$vmbox['vmcontext']:'default';
            $vmpwd = $vmbox['pwd'];
            $name = $vmbox['name'];
            $email = $vmbox['email'];
            $pager = $vmbox['pager'];
            $vmoptions = $vmbox['options'];
            $vm = true;

            $vmxobj = new vmxObject($extdisplay);
            $vmx_state = ($vmxobj->isEnabled()) ? 'checked' : '';
            unset($vmxobj);
        }

        //recorrer todas las opciones
        $options="";
        if ( isset($vmoptions) && is_array($vmoptions) ) {
            $alloptions = array_keys($vmoptions);
            if (isset($alloptions)) {
                foreach ($alloptions as $option) {
                    if ( ($option!="attach") && ($option!="envelope") && ($option!="saycid") && ($option!="delete") && ($option!="imapuser") && ($option!="imappassword") && ($option!='') )
                        $options .= $option.'='.$vmoptions[$option].'|';
                }
                $options = rtrim($options,'|');
                // quitar el signo = si no hay opciones establecidas
                $options = rtrim($options,'=');
                
            }
            extract(voicemail_vmops_defaults($vmoptions), EXTR_PREFIX_ALL, "vmops");
        } else {
            $vmops_attach = 'no';
            $vmops_saycid = 'no';
            $vmops_envelope = 'no';
            $vmops_delete = 'no';
            $vmops_imapuser = null;
            $vmops_imappassword = null;
        }

        if (empty($vmcontext)) 
            $vmcontext = (isset($_REQUEST['vmcontext']) ? $_REQUEST['vmcontext'] : $incontext);
        if (empty($vmcontext))
            $vmcontext = 'default';
        
        if ( $vm==true ) {
            $vmselect = "enabled";
        } else {
            $vmselect = "disabled";
        }

        $fc_vm = featurecodes_getFeatureCode('voicemail', 'dialvoicemail');

        $msgInvalidVmPwd = __("Please enter a valid Voicemail Password, using digits only");
        $msgInvalidEmail = __("Please enter a valid Email Address");
        $msgInvalidPager = __("Please enter a valid Pager Email Address");
        $msgInvalidVMContext = __("VM Context cannot be blank");
        $vmops_imapuser = isset($vmops_imapuser) ? $vmops_imapuser : '';
        $vmops_imappassword = isset($vmops_imappassword) ? $vmops_imappassword : '';

        $section = __("Voicemail");
        $currentcomponent->addguielem($section, new gui_selectbox('vm', $currentcomponent->getoptlist('vmena'), $vmselect, __('Status'), '', false,"frm_{$display}_voicemailEnabled() && frm_{$display}_vmx_disable_fields()"));
        $disable = ($vmselect == 'disabled');
        $currentcomponent->addguielem($section, new gui_textbox('vmpwd', $vmpwd, __('Voicemail Password'), sprintf(__("This is the password used to access the Voicemail system.%sThis password can only contain numbers.%sA user can change the password you enter here after logging into the Voicemail system (%s) with a phone."),"<br /><br />","<br /><br />",$fc_vm), "frm_{$display}_isVoiceMailEnabled() && !frm_{$display}_isValidVoicemailPass()", $msgInvalidVmPwd, false,0,$disable));
        $currentcomponent->addguielem($section, new gui_textbox('email', $email, __('Email Address'), __("The email address that Voicemails are sent to."), "frm_{$display}_isVoiceMailEnabled() && !isEmail()", $msgInvalidEmail, true, 0, $disable));
        $currentcomponent->addguielem($section, new gui_textbox('pager', $pager, __('Pager Email Address'), __("Pager/mobile email address that short Voicemail notifications are sent to."), "frm_{$display}_isVoiceMailEnabled() && !isEmail()", $msgInvalidEmail, true, 0, $disable));
        $currentcomponent->addguielem($section, new gui_radio('attach', $currentcomponent->getoptlist('vmyn'), $vmops_attach, __('Email Attachment'), __("Option to attach Voicemails to email."),$disable));
        $currentcomponent->addguielem($section, new gui_radio('saycid', $currentcomponent->getoptlist('vmyn'), $vmops_saycid, __('Play CID'), __("Read back caller's telephone number prior to playing the incoming message, and just after announcing the date and time the message was left."), $disable));
        $currentcomponent->addguielem($section, new gui_radio('envelope', $currentcomponent->getoptlist('vmyn'), $vmops_envelope, __('Play Envelope'), __("Envelope controls whether or not the Voicemail system will play the message envelope (date/time) before playing the Voicemail message. This setting does not affect the operation of the envelope option in the advanced Voicemail menu."), $disable));
        $currentcomponent->addguielem($section, new gui_radio('delete', $currentcomponent->getoptlist('vmyn'), $vmops_delete, __('Delete Voicemail'), __("If set to \"yes\" the message will be deleted from the Voicemailbox (after having been emailed). Provides functionality that allows a user to receive their Voicemail via email alone, rather than having the Voicemail able to be retrieved from the Webinterface or the Extension handset.  CAUTION: MUST HAVE attach Voicemail to email SET TO YES OTHERWISE YOUR MESSAGES WILL BE LOST FOREVER."), $disable));
    if ($amp_conf['VM_SHOW_IMAP'] || $vmops_imapuser || $vmops_imappassword) {
          $currentcomponent->addguielem($section, new gui_textbox('imapuser', $vmops_imapuser, __('IMAP Username'), sprintf(__("This is the IMAP username, if using IMAP storage"),"<br /><br />"),'','',true,0,$disable));
          $currentcomponent->addguielem($section, new gui_textbox('imappassword', $vmops_imappassword, __('IMAP Password'), sprintf(__("This is the IMAP password, if using IMAP storage"),"<br /><br />"),'','',true,0,$disable));
    }
        $currentcomponent->addguielem($section, new gui_textbox('options', $options, __('VM Options'), sprintf(__("Separate options with pipe ( | )%sie: review=yes|maxmessage=60"),"<br /><br />"),'','',true,0,$disable));
        $currentcomponent->addguielem($section, new gui_textbox('vmcontext', $vmcontext, __('VM Context'), __("This is the Voicemail Context which is normally set to default. Do not change unless you understand the implications."), "frm_{$display}_isVoiceMailEnabled() && isEmpty()", $msgInvalidVMContext, false,0,$disable));

        $section = __("VmX Locater");
        $currentcomponent->addguielem($section, new gui_selectbox('vmx_state', $currentcomponent->getoptlist('vmxena'), $vmx_state, __('VmX Locater&trade;'), __("Enable/Disable the VmX Locater feature for this user. When enabled all settings are controlled by the user in the User Portal (ARI). Disabling will not delete any existing user settings but will disable access to the feature"), false, "frm_{$display}_vmx_disable_fields()",$disable),5,6);

        $vmxhtml = voicemail_draw_vmxgui($extdisplay, $disable);
                $mysec = preg_replace('/[^A-Za-z]/', '' ,$section);
        $vmxhtml = '<tr class="'.$mysec.'"><td colspan="2"><table>'.$vmxhtml.'</table></td></tr>';

        $msgValidNumber = __("Please enter a valid phone number using number digits only");
        $vmxcustom_validate = "
        defaultEmptyOK = true;
        if (!theForm.vmx_option_0_system_default.checked && !isInteger(theForm.vmx_option_0_number.value)) 
            return warnInvalid(theForm.vmx_option_0_number, '$msgValidNumber');
        if (theForm.vmx_option_1_system_default != undefined && !theForm.vmx_option_1_system_default.checked && !isInteger(theForm.vmx_option_1_number.value)) 
            return warnInvalid(theForm.vmx_option_1_number, '$msgValidNumber');
        if (!isInteger(theForm.vmx_option_2_number.value)) 
            return warnInvalid(theForm.vmx_option_2_number, '$msgValidNumber');
        ";

        $currentcomponent->addguielem($section, new guielement('vmxcustom', $vmxhtml, "$vmxcustom_validate"),6,6);
    }
}

function voicemail_draw_vmxgui($extdisplay, $disable) {
    global $display;
    $vmxobj = new vmxObject($extdisplay);

    $dval = $vmxobj->isEnabled() ? '' : 'disabled="disabled"';

    $vmx_unavail_enabled_value = $vmxobj->getState("unavail") == "enabled" ? "checked" : "";
    $vmx_unavail_enabled_text_box_options = $dval;

    $vmx_busy_enabled_value = $vmxobj->getState("busy") == "enabled" ? "checked" : "";
    $vmx_busy_enabled_text_box_options = $dval;

    $vmx_play_instructions= $vmxobj->getVmPlay() ? "checked" : "";
    $vmx_play_instructions_text_box_options = $dval;

    $follow_me_disabled = !$vmxobj->hasFollowMe();
    if (!$follow_me_disabled) {
        $vmx_option_1_system_default_text_box_options = $dval;
        if ($vmxobj->isFollowMe()) {
            $vmx_option_1_number_text_box_options = 'disabled="disabled"';
            $vmx_option_1_number = '';
            $vmx_option_1_system_default = 'checked';
        } else {
            $vmx_option_1_number_text_box_options = $dval;
            $vmx_option_1_number = $vmxobj->getMenuOpt(1);
            $vmx_option_1_system_default = '';
        }
    } else {
        $vmx_option_1_number_text_box_options = $dval;
        $vmx_option_1_number = $vmxobj->getMenuOpt(1);
    }
 
    $vmx_option_0_system_default_text_box_options = ($disable) ? 'disabled="disabled"' : '';
    $vmx_option_0_number = $vmxobj->getMenuOpt(0);
    if ($vmx_option_0_number == "") {
        $vmx_option_0_number_text_box_options = 'disabled="disabled"';
        $vmx_option_0_system_default = 'checked';
    } else {
        $vmx_option_0_number_text_box_options = ($disable) ? 'disabled="disabled"' : '';
        $vmx_option_0_system_default = '';
    }
    $vmx_option_2_number_text_box_options = $dval;
    $vmx_option_2_number = $vmxobj->getMenuOpt(2);

    $tabindex_text = "tabindex='{tabindex}'";
    $set_vmx_text = 
        "
            <tr>
                <td><a href='#' class='info'>" . _dgettext('voicemail',"Use When") . "<span>" . __("Menu options below are available during your personal Voicemail greeting playback. <br/><br/>Check both to use at all times.") . "<br></span></a></td> <td>
                    <input $tabindex_text $vmx_unavail_enabled_text_box_options $vmx_unavail_enabled_value type=checkbox name='vmx_unavail_enabled' id='vmx_unavail_enabled' value='checked'>
                    <small>" . __("unavailable") . "</small>
                    <input $tabindex_text $vmx_busy_enabled_text_box_options $vmx_busy_enabled_value type=checkbox name='vmx_busy_enabled' id='vmx_busy_enabled' value='checked'>
                    <small>" . __("busy") . "</small>
                </td>
            </tr>
            <tr>
                <td><a href='#' class='info'>" . _dgettext('voicemail',"Voicemail Instructions") ."<span>" . __("Uncheck to play a beep after your personal Voicemail greeting.") . "<br></span></a></td>
                <td>
                    <input $tabindex_text $vmx_play_instructions_text_box_options $vmx_play_instructions type=checkbox name='vmx_play_instructions' id='vmx_play_instructions' value='checked'>
                    <small>" . __("Standard Voicemail prompts.") . "</small>
                </td>
            </tr>
        </table>
        <br>
        <br>
        <table class='settings'>
            <tr>
                <td><a href='#' class='info'>" . __("Press 0:") . "<span>" . __("Pressing 0 during your personal Voicemail greeting goes to the Operator. Uncheck to enter another destination here. This feature can be used while still disabling VmX to allow an alternative Operator extension without requiring the VmX feature for the user.") . "<br></span></a>
                </td>
                <td>
                    <input $tabindex_text $vmx_option_0_number_text_box_options name='vmx_option_0_number' id='vmx_option_0_number' type='text' size=24 value='$vmx_option_0_number'>
                </td>
                <td>
                    <input $tabindex_text $vmx_option_0_system_default_text_box_options $vmx_option_0_system_default type=checkbox name='vmx_option_0_system_default' id='vmx_option_0_system_default' value='checked' OnClick=\"frm_{$display}_vmx_disable_fields();\">
                    <small>" . __("Go To Operator") . "</small>
                </td>
            </tr>
            <tr>
                <td><a href='#' class='info'>" . __("Press 1:") . "<span>";
            
    if ($follow_me_disabled) {
        $set_vmx_text .= __("The remaining options can have internal extensions, ringgroups, queues and external numbers that may be rung. It is often used to include your cell phone. You should run a test to make sure that the number is functional any time a change is made so you don't leave a caller stranded or receiving invalid number messages.");
        } else {
        $set_vmx_text .= __("Enter an alternate number here, then change your personal Voicemail greeting to let callers know to press 1 to reach that number. <br/><br/>If you'd like to use your Follow Me List, check \"Send to Follow Me\" and disable Follow Me above.");
        }
    
    $set_vmx_text .=  
        "            <br></span></a>
                </td>
                <td>
                    <input $tabindex_text $vmx_option_1_number_text_box_options  name='vmx_option_1_number' id='vmx_option_1_number' type='text' size=24 value='$vmx_option_1_number'>
                </td>
                <td>";
                
    if (!$follow_me_disabled) {
        $set_vmx_text .=  "<input $tabindex_text $vmx_option_1_system_default_text_box_options $vmx_option_1_system_default type=checkbox name='vmx_option_1_system_default' id='vmx_option_1_system_default' value='checked' OnClick=\"frm_{$display}_vmx_disable_fields(); \"><small>" . __("Send to Follow-Me") . "</small>";
    }

    $set_vmx_text .=  
                "    
                </td>
            </tr>
            <tr>
                <td><a href='#' class='info'>" . __("Press 2:") . "<span>" . __("Use any extensions, ringgroups, queues or external numbers. <br/><br/>Remember to re-record your personal Voicemail greeting and include instructions. Run a test to make sure that the number is functional.") . "<br></span></a></td>
                <td>
                    <input $tabindex_text $vmx_option_2_number_text_box_options name='vmx_option_2_number' id='vmx_option_2_number' type='text' size=24 value='$vmx_option_2_number'>
                </td>
<td></td>
            </tr>
        ";
    return $set_vmx_text;
}

function voicemail_configprocess() {
    //crear variables a partir del request
    extract($_REQUEST);
    $action = isset($_REQUEST['action'])?$_REQUEST['action']:null;
    $extdisplay = isset($_REQUEST['extdisplay'])?$_REQUEST['extdisplay']:null;
    // La barra de acciones envía action=delete al eliminar la extensión.
    if ($action == 'delete' && isset($_REQUEST['display']) && ($_REQUEST['display'] == 'extensions' || $_REQUEST['display'] == 'users')) {
        $action = 'del';
    }
    
    //si se envía el formulario, actualizar la base de datos
    switch ($action) {
        case "add":
            if (!isset($GLOBALS['abort']) || $GLOBALS['abort'] !== true) {
                $usage_arr = framework_check_extension_usage($_REQUEST['extension']);
                if (!empty($usage_arr)) {
                    $GLOBALS['abort'] = true;
                } else {
                    voicemail_mailbox_add($extdisplay, $_REQUEST);
                    needreload();
                }
            }
        break;
        case "del":
            // llamar a remove antes de del, necesita conocer la información de contexto
            //
            voicemail_mailbox_remove($extdisplay);
            voicemail_mailbox_del($extdisplay);
            needreload();
        break;
        case "edit":
            if (!isset($GLOBALS['abort']) || $GLOBALS['abort'] !== true) {
                voicemail_mailbox_del($extdisplay);
                if ( $vm != 'disabled' )
                    voicemail_mailbox_add($extdisplay, $_REQUEST);
                needreload();
            }
        break;
    }
}

function voicemail_mailbox_get($mbox) {
    $uservm = voicemail_getVoicemail();
    $vmcontexts = array_keys($uservm);

    foreach ($vmcontexts as $vmcontext) {
        if(isset($uservm[$vmcontext][$mbox])){
            $vmbox['vmcontext'] = $vmcontext;
            $vmbox['pwd'] = $uservm[$vmcontext][$mbox]['pwd'];
            $vmbox['name'] = $uservm[$vmcontext][$mbox]['name'];
            $vmbox['email'] = str_replace('|',',',$uservm[$vmcontext][$mbox]['email']);
            $vmbox['pager'] = $uservm[$vmcontext][$mbox]['pager'];
            $vmbox['options'] = $uservm[$vmcontext][$mbox]['options'];
            return $vmbox;
        }
    }
    
    return null;
}

function voicemail_mailbox_remove($mbox) {
    global $amp_conf;
    $uservm = voicemail_getVoicemail();
    $vmcontexts = array_keys($uservm);

    $return = true;

    foreach ($vmcontexts as $vmcontext) {
        if(isset($uservm[$vmcontext][$mbox])){
            // Tlania: se llama en cada borrado de extensión; la ruta va escapada para el shell y un
            // nombre vacío, con «/» o que empiece con «.» nunca se borra
            if ((string)$mbox === '' || strpbrk((string)$mbox, '/\\') !== false || $mbox[0] === '.') {
                $return = false;
                continue;
            }

            $vm_dir = $amp_conf['ASTSPOOLDIR']."/voicemail/$vmcontext/$mbox";
            exec("rm -rf ".escapeshellarg($vm_dir),$output,$ret);
            if ($ret) {
                $return = false;
                $text   = sprintf(__("Failed to delete vmbox: %s@%s"),$mbox, $vmcontext);
                $etext  = sprintf(__("failed with retcode %s while removing %s:"),$ret, $vm_dir)."<br>";
                $etext .= implode("<br>",$output);
                $nt =& notifications::create($db);
                $nt->add_error('voicemail', 'MBOXREMOVE', $text, $etext, '', true, true);
                //
                // TODO: esto no funciona pero deberíamos dar algún tipo de retroalimentación de que falló
                //
                // echo "<script>javascript:alert('$text\n".__("See notification panel for details")."')</script>";
            }
        }
    }
    return $return;    
}

function voicemail_mailbox_del($mbox) {
    $uservm = voicemail_getVoicemail();
    $vmcontexts = array_keys($uservm);

    foreach ($vmcontexts as $vmcontext) {
        if(isset($uservm[$vmcontext][$mbox])){
            unset($uservm[$vmcontext][$mbox]);
            voicemail_saveVoicemail($uservm);
            return true;
        }
    }
    
    return false;    
}

function voicemail_mailbox_add($mbox, $mboxoptsarray) {
    global $astman;

    //comprobar si el buzón VM ya existe
    if ( voicemail_mailbox_get($mbox) != null ) {
        trigger_error("Voicemail mailbox '$mbox' already exists, call to voicemail_mailbox_add failed");
        die_tlaniapbx('voicemail_mailbox_add failed: the voicemail mailbox already exists');
    }
    
    $uservm = voicemail_getVoicemail();
    extract($mboxoptsarray);
    
    if ($vm != 'disabled')
    { 
        // un cliente que omite campos opcionales (options, email, pager) no debe
        // provocar advertencias de variables no definidas ni str_replace() sobre null
        foreach (array('options', 'email', 'pager') as $vmfield) {
            if (!isset($$vmfield)) $$vmfield = '';
        }
        // sin contexto (campo deshabilitado u omitido) el buzón va en default, como muestra el
        // formulario; con la clave vacía se escribía una sección «[]» que deja sin buzón a todos
        if (!isset($vmcontext) || trim((string) $vmcontext) === '') {
            $vmcontext = 'default';
        }
        // hay que comprobar si se ingresó alguna opción en el campo de texto
        if ($options!=''){
            $options = explode("|",$options);
            foreach($options as $option) {
                $vmoption = explode("=",$option,2);
                if (count($vmoption) == 2 && $vmoption[0] !== '') {
                    $vmoptions[$vmoption[0]] = $vmoption[1];
                }
            }
        }
        $imapuser = isset($imapuser) ? $imapuser : '';
        $imappassword = isset($imappassword) ? $imappassword : '';
        if ($imapuser != '' && $imappassword != '') { 
            $vmoptions['imapuser'] = $imapuser; 
            $vmoptions['imappassword'] = $imappassword; 
        } 
        // la GUI envía cada una como "key=yes|no"; un cliente que omite una recibe "no"
        foreach (array('attach', 'saycid', 'envelope', 'delete') as $vmkey) {
            $vmval = isset($$vmkey) ? (string) $$vmkey : '';
            if (preg_match('/^'.$vmkey.'=(yes|no)$/', $vmval, $vmm)) {
                $vmoptions[$vmkey] = $vmm[1];
            } else {
                $vmoptions[$vmkey] = 'no';
            }
        }
            
        $uservm[$vmcontext][$extension] = array(
            'mailbox' => $extension, 
            'pwd' => $vmpwd,
            'name' => $name,
            'email' => str_replace(',','|',$email),
            'pager' => $pager,
            'options' => $vmoptions
            );
    }
    voicemail_saveVoicemail($uservm);

    $vmxobj = new vmxObject($extension);

    // La extensión de operador puede establecerse incluso sin VmX habilitado, para que pueda
    // usarse como una forma alternativa de proporcionar una extensión de operador a un usuario
    // sin VmX habilitado.
    //
    if (isset($vmx_option_0_system_default) && $vmx_option_0_system_default != '') {
        $vmxobj->setMenuOpt("",0,'unavail');
        $vmxobj->setMenuOpt("",0,'busy');
    } else {
    if (!isset($vmx_option_0_number)) {
          $vmx_option_0_number = '';
    }
        $vmx_option_0_number = preg_replace("/[^0-9]/" ,"", $vmx_option_0_number);
        $vmxobj->setMenuOpt($vmx_option_0_number,0,'unavail');
        $vmxobj->setMenuOpt($vmx_option_0_number,0,'busy');
    }

    if (isset($vmx_state) && $vmx_state) {

        if (isset($vmx_unavail_enabled) && $vmx_unavail_enabled != '') {
            $vmxobj->setState('enabled','unavail');
        } else {
            $vmxobj->setState('disabled','unavail');
        }

        if (isset($vmx_busy_enabled) && $vmx_busy_enabled != '') {
            $vmxobj->setState('enabled','busy');
        } else {
            $vmxobj->setState('disabled','busy');
        }

        if (isset($vmx_play_instructions) && $vmx_play_instructions== 'checked') {
            $vmxobj->setVmPlay(true,'unavail');
            $vmxobj->setVmPlay(true,'busy');
        } else {
            $vmxobj->setVmPlay(false,'unavail');
            $vmxobj->setVmPlay(false,'busy');
        }

        if (isset($vmx_option_1_system_default) && $vmx_option_1_system_default != '') {
            $vmxobj->setFollowMe(1,'unavail');
            $vmxobj->setFollowMe(1,'busy');
        } else {
            $vmx_option_1_number = preg_replace("/[^0-9]/" ,"", $vmx_option_1_number);
            $vmxobj->setMenuOpt($vmx_option_1_number,1,'unavail');
            $vmxobj->setMenuOpt($vmx_option_1_number,1,'busy');
        }
        if (isset($vmx_option_2_number)) {
            $vmx_option_2_number = preg_replace("/[^0-9]/" ,"", $vmx_option_2_number);
            $vmxobj->setMenuOpt($vmx_option_2_number,2,'unavail');
            $vmxobj->setMenuOpt($vmx_option_2_number,2,'busy');
        }
    } else {
        if ($vmxobj->isInitialized()) {
            $vmxobj->disable();
        }
    }
}

function voicemail_check_correct_voicemailconf() {
    // La instalación de Asterisk puede escribir un voicemail.conf con datos de ejemplo; queremos reemplazarlo por 
    // el archivo .template de tlaniaPBX
    global $amp_conf;

    $vmtemplate = rtrim($amp_conf["ASTETCDIR"],"/")."/voicemail.conf.template";
    $vmfile     = rtrim($amp_conf["ASTETCDIR"],"/")."/voicemail.conf";

    if(is_file($vmfile) && is_file($vmtemplate)) {
        exec("grep vm_email $vmfile", $output, $return);
        if($return==1) {
            unlink($vmfile);
            copy($vmtemplate,$vmfile);
        }
    }
}

function voicemail_saveVoicemail($vmconf) {
    global $amp_conf;

    // por si alguien intenta ser astuto y no llama primero a getVoicemail()..
    if ($vmconf == null) die_tlaniapbx('Error: Trying to write null Voicemail file! I refuse to contiune!');
    
    // sí, esto está fijo en el código.. ¿es algo malo?
    write_voicemailconf(rtrim($amp_conf["ASTETCDIR"],"/")."/voicemail.conf", $vmconf, $section);
}

function voicemail_getVoicemail() {
    global $amp_conf;

    $vmconf  = null;
    $section = null;

    voicemail_check_correct_voicemailconf();

    // sí, esto está fijo en el código.. ¿es algo malo?
    parse_voicemailconf(rtrim($amp_conf["ASTETCDIR"],"/")."/voicemail.conf", $vmconf, $section);

    return $vmconf;
}

//----------------------------------------------------------------------------------------------------------
// Fusionado del módulo vmadmin
//

function voicemail_get_title($action, $context="", $account="") {
    $title = "<h2>" . __("Voicemail Administration") . "</h2>";
    return $title;
}
function voicemail_get_scope($extension) {
    if (!empty($extension)) {
        return "account";
    } else {
        return "system";
    }
}
function voicemail_update_settings($action, $context="", $extension="", $args=null) {
    global $astman;
    global $tz_settings;
    global $gen_settings;

    voicemail_check_correct_voicemailconf();

    /* Asegurar que obtengamos los datos más actualizados de voicemail.conf. */
    if ($action != 'dialplan') {
        $vmconf = voicemail_getVoicemail();
    } else {
        $vmconf = null;
    }
    if ($vmconf !== null) {
        switch ($action) {
            case "tz":
                /* Primero actualizar todas las opciones de zonemessages que ya están en vmconf */
                foreach ($vmconf["zonemessages"] as $key => $val) {
                    $id = "tz__$key";
                    $vmconf["zonemessages"][$key]    = isset($args[$id])?$args[$id]:$vmconf["zonemessages"][$key];
                    /* Es malo tener campos vacíos en vmconf. */
                    /* Y eliminar también los campos borrados.     */
                    if (empty($vmconf["zonemessages"][$key]) || ($args["tzdel__$key"] == "true")) {
                        unset($vmconf["zonemessages"][$key]);
                    }
                }
                    /* Agregar el campo nuevo, si se especificó uno */
                    if (!empty($args["tznew_name"]) && !empty($args["tznew_def"])) {
                        $vmconf["zonemessages"][$args["tznew_name"]] = $args["tznew_def"];
                    }
                    unset($args[$id]);
                /* A continuación registrar las opciones nuevas de zonemessages que estaban en la página pero aún no en vmconf. */
                foreach ($tz_settings as $key) {
                    $id = "tz__$key";
                    if (isset($args[$id]) && !empty($args[$id])) {
                        $vmconf["zonemessages"][$key] = $args[$id];
                    }
                }
                break;
            case "settings":
                if (empty($extension) && $action == "settings") {
                    /* Primero actualizar todas las opciones generales que ya están en vmconf */
                    foreach ($vmconf["general"] as $key => $val) {
                        $id = "gen__$key";
                        if(isset($args[$id])) {
                            if($key=='emailbody') {
                                $final = preg_replace("/\r\n|\r|\n/","\\n",$args[$id]);
                                $final = preg_replace("/\t/","\\t",$final);
                                $args[$id]=$final;
                            }
                        }
                        $vmconf["general"][$key] = isset($args[$id])?$args[$id]:$vmconf["general"][$key];
                        /* Es malo tener campos vacíos en vmconf. */
                        /* también asegurar que no queden campos booleanos sin definir */
                        if (empty($vmconf["general"][$key]) || $vmconf["general"][$key] == 'undefined' && $gen_settings[$key]['type'] == 'flag') {
                            unset($vmconf["general"][$key]);
                        }
                        unset($args[$id]);
                    }
                    /* A continuación registrar las opciones generales nuevas que estaban en la página pero aún no en vmconf. */
                    foreach ($gen_settings as $key => $descrip) {
                        $id = "gen__$key";
                        if (isset($args[$id]) && !empty($args[$id])) {
                            $vmconf["general"][$key] = $args[$id];
                        }
                    }
                } else if (!empty($extension)) {
                    global $acct_settings;            /* Necesitamos esto para conocer el tipo de cada opción (valor de texto o flag) */
                    /* Eliminar los ajustes antiguos del usuario. */
                    voicemail_mailbox_del($extension);
                    /* Preparar los valores de los nuevos ajustes del usuario.               */
                    /* Cada cuenta de Voicemail tiene una línea en voicemail.conf así: */
                    /* extension => password,name,email,pager,options          */
                    /* Encargarse de contraseña, nombre, email y pager.                  */
                    $pwd = isset($args["acct__pwd"])?$args["acct__pwd"]:"";
                    unset($args["acct__pwd"]);
                    if (isset($args["acct__name"]) && $args["acct__name"] != "") {
                        $name = $args["acct__name"];
                    } else {
                        $this_exten = core_users_get($extension);
                        $name = $this_exten["name"];
                    }
                    unset($args["acct__name"]);
                    $email = isset($args["acct__email"])?$args["acct__email"]:"";
                    unset($args["acct__email"]);
                    $pager = isset($args["acct__pager"])?$args["acct__pager"]:"";
                    unset($args["acct__pager"]);

                    /* Ahora manejar las opciones. */
                    $options = array();
                    foreach ($acct_settings as $key => $descrip) {
                        $id = "acct__$key";
                        if (isset($args[$id]) && !empty($args[$id]) && $args[$id] != "undefined") {
                            $options[$key] = $args[$id];
                        }
                    }
                    /* Quitar el número call me de las opciones - eso se establece en la ast db */
                    unset($options["callmenum"]);
                    /* Valores de la cuenta nueva en vmconf */
                    $vmconf[$context][$extension] = array(
                                        "mailbox"    => $extension,
                                        "pwd"         => $pwd,
                                        "name"         => $name,
                                        "email"     => $email,
                                        "pager"     => $pager,
                                        "options"     => $options
                                         );
                    $callmenum = (isset($args["acct__callmenum"]) && !empty($args["acct__callmenum"]))?$args["acct__callmenum"]:$extension;
                    // Guardar el número call me.
                    $cmd = "database put AMPUSER $extension/callmenum $callmenum";
                    $astman->send_request("Command", array("Command" => $cmd));
                }
                break;
            case "bsettings":
                if (!empty($extension)) {
                    /* Obtener los ajustes antiguos del usuario, ya que solo estamos reemplazando los ajustes básicos. */
                    $vmbox = voicemail_mailbox_get($extension);
                    /* Eliminar los ajustes antiguos del usuario. */
                    voicemail_mailbox_del($extension);

                    /* Preparar los valores de los nuevos ajustes BÁSICOS del usuario.          */
                    /* Cada cuenta de Voicemail tiene una línea en voicemail.conf así: */
                    /* extension => password,name,email,pager,options          */
                    /* Encargarse de contraseña, nombre, email y pager.                  */
                    $pwd = isset($args["acct__pwd"])?$args["acct__pwd"]:"";
                    unset($args["acct__pwd"]);
                    if (isset($args["acct__name"]) && $args["acct__name"] != "") {
                        $name = $args["acct__name"];
                    } else {
                        $this_exten = core_users_get($extension);
                        $name = $this_exten["name"];
                    }
                    unset($args["acct__name"]);
                    $email = isset($args["acct__email"])?$args["acct__email"]:"";
                    unset($args["acct__email"]);
                    $pager = isset($args["acct__pager"])?$args["acct__pager"]:"";
                    unset($args["acct__pager"]);

                    /* ESTOS PROVIENEN DE LOS AJUSTES ANTIGUOS DEL USUARIO.                     */
                    $options = $vmbox["options"];    /* Un arreglo */
                    /* Actualizar las cuatro opciones listadas en la página "bsettings" según sea necesario. */
                    $basic_opts_list = array("attach", "saycid", "envelope", "delete");
                    foreach ($basic_opts_list as $basic_opt) {
                        $id = "acct__" . $basic_opt;
                        if (isset($args[$id]) && !empty($args[$id]) && $args[$id] != "undefined") {
                            $options[$basic_opt] = $args[$id];
                        } else if ($args[$id] == "undefined") {
                            unset($options[$basic_opt]);
                        }
                    }
                    /* Quitar el número call me de las opciones - eso se establece en la ast db. No debería estar aquí de todos modos, ya que las opciones vienen de los ajustes antiguos... */
                    unset($options["callmenum"]);
                    /* Valores de la cuenta nueva en vmconf */
                    $vmconf[$context][$extension] = array(
                                        "mailbox"    => $extension,
                                        "pwd"         => $pwd,
                                        "name"         => $name,
                                        "email"     => $email,
                                        "pager"     => $pager,
                                        "options"     => $options
                                         );
                    $callmenum = (isset($args["acct__callmenum"]) && !empty($args["acct__callmenum"]))?$args["acct__callmenum"]:$extension;
                    // Guardar el número call me.
                    $cmd = "database put AMPUSER $extension/callmenum $callmenum";
                    $astman->send_request("Command", array("Command" => $cmd));
                }
                break;
            default:
                return false;
        }
        voicemail_saveVoicemail($vmconf);
        $astman->send_request("Command", array("Command" => "reload app_voicemail.so"));
        return true;

        // Caso especial del dialplan, ya que no hay configuraciones relacionadas con voicemail.conf
    } else if ($action == 'dialplan') {

        // hay que establecer valores predeterminados para las casillas a menos que las cambiemos a botones de radio
        //
        $cb = array('VM_OPTS', 'VMX_OPTS_LOOP', 'VMX_OPTS_DOVM');
        foreach ($cb as $cbs) {
            if (!isset($args[$cbs])) {
                $args[$cbs] = '';
            }
        }
        return voicemail_admin_update($args);
    }
    return false;
}

function voicemail_admin_update($args) {
    global $db;

    $valid_settings = array(
        'VM_OPTS', 
        'VM_DDTYPE', 
        'VM_GAIN', 
        'OPERATOR_XTN',
        'VMX_OPTS_LOOP',
        'VMX_OPTS_DOVM',
        'VMX_TIMEOUT',
        'VMX_REPEAT',
        'VMX_LOOPS'
    );

    $update_arr = array();
    foreach ($args as $key => $value) {
        if (in_array($key, $valid_settings)) {
            $update_arr[] = array($key, $db->escapeSimple($value));
        }
    }
    if (empty($update_arr)) {
        return true;
    }

    $compiled = $db->prepare('REPLACE INTO `voicemail_admin` (`variable`, `value`) VALUES (?, ?)');
    $result = $db->executeMultiple($compiled,$update_arr);
    if(DB::IsError($result)) {
        //REGISTRAR ERROR AQUÍ
        dbug("FAILED ON INSERT TO voicemail_admin");
        return false;
    }
    return true;
}

function voicemail_admin_get($setting = false) {
    global $db;

    if ($setting !== false) {
        return sql("SELECT `value` FROM `voicemail_admin` WHERE `variable` = '$setting'", "getOne");
    }
    $sql = "SELECT * FROM `voicemail_admin`";
    $res = $db->getAll($sql, DB_FETCHMODE_ASSOC);

    // Esto no debería ocurrir, pero algunas instalaciones de install_amp, al menos durante el desarrollo, pueden
    // producirlo; es mejor evitar fallos en el log de install_amp
    //
    if(DB::IsError($res)) {
        $res = array();
    }
    $settings = array();
    foreach ($res as $s) {
        $settings[$s['variable']] = $s['value'];    
    }
    return $settings;
}

function voicemail_get_settings($vmconf, $action, $extension="") {
    $settings = array();
    switch ($action) {
        case "dialplan":
            // VALORES PREDETERMINADOS:
            $settings['VM_OPTS'] = '';
            $settings['VM_DDTYPE'] = 'b';
            $settings['VM_GAIN'] = '12';
            $settings['OPERATOR_XTN'] = '';
            $settings['VMX_OPTS_LOOP'] = '';
            $settings['VMX_OPTS_DOVM'] = '';
            $settings['VMX_TIMEOUT'] = '2';
            $settings['VMX_REPEAT'] = '1';
            $settings['VMX_LOOPS'] = '1';

            $vmsettings = voicemail_admin_get();
            // reemplazar los valores predeterminados con los valores presentes en la BD
            foreach ($vmsettings as $k => $v) {
                $settings[$k] = $vmsettings[$k];
            }
            break;
        case "tz":
            if (is_array($vmconf) && isset($vmconf["zonemessages"]) && is_array($vmconf["zonemessages"])) {
                foreach ($vmconf["zonemessages"] as $key => $val) {
                    $settings[$key] = $val;
                }
            }
            break;
        case "bsettings":
        case "settings":
            /* Los ajustes pueden aplicar a todo el sistema O a una cuenta específica.                */
            /* Especificar un contexto y una extensión indica que se piden ajustes específicos de cuenta. */
            if (!empty($extension)) {
                $vmbox = voicemail_mailbox_get($extension);
                if ($vmbox !== null) {
                    $settings["enabled"] = true;
                } else {
                    $settings["enabled"] = false;
                }
                $settings["vmcontext"] = $c = isset($vmbox["vmcontext"])?$vmbox["vmcontext"]:"default";
                $settings["pwd"] = isset($vmbox["pwd"])?$vmbox["pwd"]:"";
                $settings["name"] = (isset($vmbox["name"]) && $vmbox["name"] != "")?$vmbox["name"]:"";
                if ($settings["name"] == "") {
                    $this_exten = core_users_get($extension);
                    $settings["name"] = $this_exten["name"];
                }
                $settings["email"] = isset($vmbox["email"])?$vmbox["email"]:"";
                $settings["pager"] = isset($vmbox["pager"])?$vmbox["pager"]:"";
                $options = isset($vmbox["options"])?$vmbox["options"]:array();
                foreach ($options as $key => $val) {
                    $settings[$key] = $val;
                }

                /* Obtener el número Call Me */
                global $astman;
                $cmd         = "database get AMPUSER $extension/callmenum";
                $callmenum     = "";
                $results     = $astman->send_request("Command", array("Command" => $cmd));
                if (is_array($results))
                {
                    foreach ($results as $results_elem)
                    {
                        if (preg_match('/Value: [^\s]*/', $results_elem, $matches) > 0)
                        {
                            $parts = preg_split('/ /', trim($matches[0]));
                            $callmenum = $parts[1];
                            break;
                        }
                    }
                }
                $settings["callmenum"] = $callmenum;
                /* Fin - número Call Me obtenido */
            } else {
                if (is_array($vmconf) && is_array($vmconf["general"])) {
                    $settings = $vmconf["general"];
                                        if(isset($settings['emailbody'])) {
                                            $final = str_replace('\n',"\n",$settings['emailbody']);
                                            $final = str_replace('\t',"\t",$final);
                                            $settings['emailbody']=$final;
                                        }
                }
            }
            break;
        default:
            break;
    }
    return $settings;
}
function voicemail_update_usage($vmail_root,$vmail_info, $context, $extension, $args) {
    $take_action = false;

    if (isset($args["del_msgs"]) && $args["del_msgs"] == "true") {
        $msg = true;
        $take_action = true;
    } else {
        $msg = false;
    }
    if (isset($args["del_names"]) && $args["del_names"] == "true") {
        $name = true;
        $take_action = true;
    } else {
        $name = false;
    }
    if (isset($args["del_unavail"]) && $args["del_unavail"] == "true") {
        $unavail = true;
        $take_action = true;
    } else {
        $unavail = false;
    }
    if (isset($args["del_busy"]) && $args["del_busy"] == "true") {
        $busy = true;
        $take_action = true;
    } else {
        $busy = false;
    }
    if (isset($args["del_temp"]) && $args["del_temp"] == "true") {
        $temp = true;
        $take_action = true;
    } else {
        $temp = false;
    }
    if (isset($args["del_abandoned"]) && $args["del_abandoned"] == "true") {
        $abandoned = true;
        $take_action = true;
    } else {
        $abandoned = false;
    }
    if (!$take_action) {
        return;
    }
    $vmail_path = $vmail_root;
    $scope = "system";
    if (!empty($extension) && !empty($context)) {
        $scope = "account";
    }

    switch ($scope) {
        case "system":
            if ($msg) {
                exec ("rm -f $vmail_root/*/*/*/msg*");
            }
            foreach ($vmail_info["contexts"] as $c) {
                voicemail_del_greeting_files($vmail_root, $c, "", $name, $unavail, $busy, $temp, $abandoned);
            }
            break;
        case "account":
            if (isset($vmail_info["activated_info"][$extension]) && $vmail_info["activated_info"][$extension] == $context) {
                $vmail_path = $vmail_root . "/" . $context . "/" . $extension;
                if ($msg) {
                    exec ("rm -f $vmail_path/*/msg*");
                }
                voicemail_del_greeting_files($vmail_root, $context, $extension, $name, $unavail, $busy, $temp, $abandoned);
            }
            break;
    }
}
function voicemail_del_greeting_files($vmail_root, $context="", $exten="", $name=false, $unavail=false, $busy=false, $temp=false, $abandoned=false) {
    $path = $vmail_root;
    if (!empty($context) && !empty($exten)) {
        $path .= "/" . $context . "/" . $exten;
        $ab_name_cmd    = "$path/greet.tmp.*";
        $ab_temp_cmd    = "$path/temp.tmp.*";
        $ab_busy_cmd    = "$path/busy.tmp.*";
        $ab_unavail_cmd = "$path/unavail.tmp.*";
        $name_cmd       = "$path/greet.*";
        $unavail_cmd    = "$path/unavail.*";
        $busy_cmd       = "$path/busy.*";
        $temp_cmd       = "$path/temp.*";
    } else {
        $ab_name_cmd    = "$path/*/*/greet.tmp.*";
        $ab_temp_cmd    = "$path/*/*/temp.tmp.*";
        $ab_busy_cmd    = "$path/*/*/busy.tmp.*";
        $ab_unavail_cmd = "$path/*/*/unavail.tmp.*";
        $name_cmd       = "$path/*/*/greet.*";
        $unavail_cmd    = "$path/*/*/unavail.*";
        $busy_cmd       = "$path/*/*/busy.*";
        $temp_cmd       = "$path/*/*/temp.*";
    }
    
    if (is_dir($path)) {
        if ($abandoned) {
            /* Primero manejar los saludos abandonados.  Eliminar los saludos abandonados con al menos un día de antigüedad. */
            $ab_names       = voicemail_get_ab_greetings("greet", $ab_name_cmd);
            $ab_temps        = voicemail_get_ab_greetings("temp", $ab_temp_cmd);
            $ab_busys        = voicemail_get_ab_greetings("busy", $ab_busy_cmd);
            $ab_unavails     = voicemail_get_ab_greetings("unavail", $ab_unavail_cmd);
            $ab_greetings   = array_merge($ab_names, $ab_temps, $ab_busys, $ab_unavails);
            $current_time    = time();
            $one_day    = 24 * 60 * 60;
            foreach ($ab_greetings as $greeting_path) {
                if (time() - filemtime($greeting_path) > $one_day) {
                    exec("rm -f $greeting_path");
                }
            }
        }
        
        $names = ($name) ? voicemail_get_greetings("greet", $name_cmd) : array();
        $unavails = ($unavail) ? voicemail_get_greetings("unavail", $unavail_cmd) : array();
        $busys = ($busy) ? voicemail_get_greetings("busy", $busy_cmd) : array();
        $temps = ($temp) ? voicemail_get_greetings("temp", $temp_cmd) : array();
        
        $greetings   = array_merge($names, $temps, $busys, $unavails);
        if (!empty($greetings)) {
            foreach ($greetings as $greeting_path) {
                exec ("rm -f $greeting_path");
            }
        }
    }
}
function voicemail_get_storage($path) {
    $storage_result = array();
    $matches        = array();
        $storage = shell_exec('du -sh '.escapeshellarg($path)." | awk '{print \$1}'");
    return $storage;
}

function voicemail_get_usage($vmail_root,$vmail_info, $scope, &$acts_total, &$acts_act, &$acts_unact, &$disabled_count,
                            &$msg_total, &$msg_in, &$msg_other,&$name, &$unavail, &$busy, &$temp, &$abandoned,
                            &$storage, $context="", $extension="") {

    $msg_total = 0;
    $msg_in    = 0;
    $msg_other = 0;
    $name      = 0;
    $unavail   = 0;
    $busy      = 0;
    $temp      = 0;
    $abandoned = 0;
    switch ($scope) {
        case "system":
            $acts_act       = sizeof($vmail_info["activated_info"]);
            $acts_unact     = sizeof($vmail_info["unactivated_info"]);
            $disabled_count = sizeof($vmail_info["disabled_list"]);
            $acts_total = $acts_act + $acts_unact + $disabled_count;
            $storage    = voicemail_get_storage($vmail_root);
            foreach ($vmail_info["contexts"] as $c) {
                $count_msg_in  = 0;
                $count_msg_oth = 0;
                $count_name    = 0;
                $count_unavail = 0;
                $count_busy    = 0;
                $count_temp    = 0;
                $count_abandon = 0;
                $vmail_path = $vmail_root . "/" . $c;
                voicemail_file_usage($vmail_path, $count_msg_in, $count_msg_oth, $count_name, $count_unavail, $count_busy, $count_temp, $count_abandon);
                $msg_in    += $count_msg_in;
                $msg_other += $count_msg_oth;
                $name      += $count_name;
                $unavail   += $count_unavail;
                $busy      += $count_busy;
                $temp      += $count_temp;
                $abandoned += $count_abandon;
                
            }
            $msg_total = $msg_in + $msg_other;
            break;
        case "account":
            if (isset($vmail_info["activated_info"][$extension]) && $vmail_info["activated_info"][$extension] == $context) {
                $vmail_path = $vmail_root . "/" . $context . "/" . $extension;
                voicemail_file_usage($vmail_path, $msg_in, $msg_other, $name, $unavail, $busy, $temp, $abandoned, true);
                $storage    = voicemail_get_storage($vmail_path);
                $msg_total = $msg_in + $msg_other;
                $acts_act = 1;
                $acts_unact = 0;
            } else {
                $acts_unact = 1;
            }
            break;
        default:
            break;
    }
}
function voicemail_file_usage($path, &$inmsg_cnt, &$othmsg_cnt, &$greet_cnt, &$unavail_cnt, &$busy_cnt, &$temp_cnt, &$abandoned_cnt, $acct_flag=false) {
    if ($acct_flag) { /* específico de cuenta; la cuenta se incluye en la ruta pasada */
        # saludos, todos
        $greet_cmd    = "$path/greet.*";
        $unavail_cmd     = "$path/unavail.*";
        $busy_cmd    = "$path/busy.*";
        $temp_cmd    = "$path/temp.*";
    
        # saludos abandonados
        $agreet_cmd    = "$path/greet.tmp.*";
        $aunavail_cmd    = "$path/unavail.tmp.*";
        $abusy_cmd    = "$path/busy.tmp.*";
        $atemp_cmd    = "$path/temp.tmp.*";

        # mensajes de la bandeja de entrada
        $inmsg_cmd    = "$path/INBOX/msg*.txt";

        # todos los mensajes
        $allmsg_cmd    = "$path/*/msg*.txt";
    } else { /* todo el sistema */
        # saludos, todos
        $greet_cmd    = "$path/*/greet.*";
        $unavail_cmd     = "$path/*/unavail.*";
        $busy_cmd    = "$path/*/busy.*";
        $temp_cmd    = "$path/*/temp.*";
    
        # saludos abandonados
        $agreet_cmd    = "$path/*/greet.tmp.*";
        $aunavail_cmd    = "$path/*/unavail.tmp.*";
        $abusy_cmd    = "$path/*/busy.tmp.*";
        $atemp_cmd    = "$path/*/temp.tmp.*";

        # mensajes de la bandeja de entrada
        $inmsg_cmd    = "$path/*/INBOX/msg*.txt";

        # todos los mensajes
        $allmsg_cmd    = "$path/*/*/msg*.txt";
    }

    if (is_dir($path)) {
        $greet_cnt       = voicemail_count_greetings("greet", $greet_cmd);
        $temp_cnt        = voicemail_count_greetings("temp", $temp_cmd);
        $busy_cnt        = voicemail_count_greetings("busy", $busy_cmd);
        $unavail_cnt     = voicemail_count_greetings("unavail", $unavail_cmd);


        $agreet_cnt     = voicemail_count_ab_greetings("greet", $agreet_cmd);
        $aunavail_cnt     = voicemail_count_ab_greetings("unavail", $aunavail_cmd);
        $abusy_cnt     = voicemail_count_ab_greetings("busy", $abusy_cmd);
        $atemp_cnt     = voicemail_count_ab_greetings("temp", $atemp_cmd);


        $inmsg_cnt     = voicemail_count_msg($inmsg_cmd);
        $allmsg_cnt     = voicemail_count_msg($allmsg_cmd);
        
        $othmsg_cnt     = $allmsg_cnt - $inmsg_cnt;
        $abandoned_cnt     = $agreet_cnt + $abusy_cnt + $atemp_cnt + $aunavail_cnt;
        
    }

}
function voicemail_strip_exten_from_greet_path($greet_path) {
    $path_array = explode("/", $greet_path);
    $n = sizeof($path_array);
    $exten = $path_array[$n-2];
    return $exten;
}
function voicemail_count_greetings($greeting, $path) {
    /* obtener una lista de todos los archivos de saludo */
    $file_list = voicemail_get_greetings($greeting, $path);
    $greet_list = array();
    /* un saludo puede estar en varios formatos, lo que hace que el número de archivos sea mayor que el número de saludos */
    /* de saludos, así que crear un arreglo con una entrada por cada extensión que tiene el saludo */
    foreach ($file_list as $greeting_file) {
        $greet_list[voicemail_strip_exten_from_greet_path($greeting_file)] = true;
    }
    return sizeof($greet_list);
}
function voicemail_get_greetings($greeting, $path) {
    $results = array();
    $greet_list = array();
    
    foreach (glob($path) as $filename) {
        /* filtrar las grabaciones de saludos abandonados */
        $pat = "/.*" . $greeting . "\.tmp\..+/";
        if (!preg_match($pat, $filename))
            $greet_list[] = $filename;
    }
    return $greet_list;
}
function voicemail_count_ab_greetings($greeting, $cmd) {
    
    $file_list = voicemail_get_ab_greetings($greeting, $cmd);
    $greet_list = array();
    /* un saludo puede estar en varios formatos, lo que hace que el número de archivos sea mayor que el número de saludos */
    /* de saludos, así que crear un arreglo con una entrada por cada extensión que tiene el saludo */
    foreach ($file_list as $greeting_file) {
        $greet_list[voicemail_strip_exten_from_greet_path($greeting_file)] = true;
    }
    return sizeof($greet_list);
}
function voicemail_get_ab_greetings($greeting, $path) {
    $results = array();
    $greet_list = array();

    foreach (glob($path) as $filename) {
        $greet_list[] = $filename;
    }
    return $greet_list;    
}
function voicemail_count_msg($path) {
    $results = array();
    $msg_cnt = 0;
    
    /* Un mensaje puede grabarse en varios formatos, pero siempre hay un archivo de texto */
    /* por cada mensaje, así que contar los archivos de texto. */
    foreach (glob($path) as $r) {
        if (preg_match("/.+\/msg[0-9][0-9][0-9][0-9]\.txt\/{0,1}/", $r)) {
            $msg_cnt++;
        }
    }
    return $msg_cnt;
}
function voicemail_get_greeting_timestamps($vmail_root,$name=0, $unavail=0, $busy=0, $temp=0, $context="", $extension="") {
    if ($context == "" || $extension == "") {
        return null;
    }
    $vmail_path = $vmail_root . "/$context/$extension";
    $ts["name"] = 0;
    $ts["unavail"] = 0;
    $ts["busy"] = 0;
    $ts["temp"] = 0;
    if ($name) {
        $listing = array();
        exec("ls $vmail_path/greet.*", $listing);
        foreach ($listing as $entry) {
            if (!preg_match("/greet\.tmp\..+/", $entry)) {
                $ts["name"] = date("Y-m-d", filemtime("$entry"));
                break;
            }
        }
    }
    if ($unavail) {
        $listing = array();
        exec("ls $vmail_path/unavail.*", $listing);
        foreach ($listing as $entry) {
            if (!preg_match("/unavail\.tmp\..+/", $entry)) {
                $ts["unavail"] = date("Y-m-d", filemtime("$entry"));
                break;
            }
        }
    }
    if ($busy) {
        $listing = array();
        exec("ls $vmail_path/busy.*", $listing);
        foreach ($listing as $entry) {
            if (!preg_match("/busy\.tmp\..+/", $entry)) {
                $ts["busy"] = date("Y-m-d", filemtime("$entry"));
                break;
            }
        }
    }
    if ($temp) {
        $listing = array();
        exec("ls $vmail_path/temp.*", $listing);
        foreach ($listing as $entry) {
            if (!preg_match("/temp\.tmp\..+/", $entry)) {
                $ts["temp"] = date("Y-m-d", filemtime("$entry"));
                break;
            }
        }
    }
    return $ts;
}
?>
