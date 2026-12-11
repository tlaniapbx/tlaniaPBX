<?php
/*
 * Tlania PBX
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Modified by Tlania: product name changed to Tlania; comments translated to Spanish; ported to PHP 8.5 and Asterisk 24; bug fixes.
 * Modifications Copyright (c) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: Copyright 2018 Issabel Foundation.
 * SPDX-FileCopyrightText: Copyright 2013 Schmooze Com Inc.
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
/* $Id:$ */
if (!defined('TLANIAPBX_IS_AUTH')) { die('No direct script access allowed'); }
//    License for all code of this IssabelPBX module can be found in the license file inside the module directory
//    Copyright 2018 Issabel Foundation.
//    Copyright 2013 Schmooze Com Inc.
//
// Usar hookGet_config para que todos (como core) hayan escrito sus
// configuraciones de SIP y luego se puedan quitar las que se van a sobrescribir
//

/* Valores de campo para el campo type */
define('SIP_NORMAL','0');
define('SIP_CODEC','1');
define('SIP_VIDEO_CODEC','2');
define('SIP_CUSTOM','9');

class sipsettings_validate {
    var $errors = array();

    /* verifica si el valor es un entero */
    function is_int($value, $item, $message, $negative=false) {
        $value = trim($value);
        if ($value != '' && $negative) {
            $tmp_value = substr($value,0,1) == '-' ? substr($value,1) : $value;
            if (!ctype_digit($tmp_value)) {
                $this->errors[] = array('id' => $item, 'value' => $value, 'message' => $message);
            }
        } elseif (!$negative) {
            if (!ctype_digit($value) || ($value < 0 )) {
                $this->errors[] = array('id' => $item, 'value' => $value, 'message' => $message);
            }
        }
        return $value;
    }

    /* verifica si el valor es un puerto válido entre 1024 y 65535 */
    function is_ip_port($value, $item, $message) {
        $value = trim($value);
        if ($value != '' && (!ctype_digit($value) || $value < 1024 || $value > 65535)) {
            $this->errors[] = array('id' => $item, 'value' => $value, 'message' => $message);
        }
        return $value;
    }

    /* verifica si el valor tiene un formato de ip válido */
    function is_ip($value, $item, $message, $ipv6_ok=false) {
        $value = trim($value);
        if ($value != '' && !preg_match('|^\d{1,3}\.\d{1,3}\.\d{1,3}\.\d{1,3}$|',$value,$matches)) {
            $regex = '/^\s*((?=.*::.*)(::)?([0-9A-F]{1,4}(:(?=[0-9A-F])|(?!\2)(?!\5)(::)|\z)){0,7}|((?=.*::.*)(::)?([0-9A-F]{1,4}(:(?=[0-9A-F])|(?!\7)(?!\10)(::))){0,5}|([0-9A-F]{1,4}:){6})((25[0-5]|(2[0-4]|1[0-9]|[1-9]?)[0-9])(\.(?=.)|\z)){4}|([0-9A-F]{1,4}:){7}[0-9A-F]{1,4})\s*$/i';
            if ($ipv6_ok && ($value == '::' || preg_match($regex,$value, $matches))) {
                return $value;
            } else {
                $this->errors[] = array('id' => $item, 'value' => $value, 'message' => $message);
            }
        }
        return $value;
    }

    /* verifica si el valor tiene un formato de máscara de red ip válido */
    function is_netmask($value, $item, $message) {
        $value = trim($value);
        if ($value != '' && !(preg_match('|^\d{1,3}\.\d{1,3}\.\d{1,3}\.\d{1,3}$|',$value,$matches) || (ctype_digit($value) && $value >= 0 && $value <= 24))) {
            $this->errors[] = array('id' => $item, 'value' => $value, 'message' => $message);
        }
        return $value;
    }

    /* verifica si el valor tiene un formato alfanumérico válido */
    function is_alphanumeric($value, $item, $message) {
        $value = trim($value);
        if ($value != '' && !preg_match("/^\s*([a-zA-Z0-9.&\-@_!<>!\"\']+)\s*$/",$value,$matches)) {
            $this->errors[] = array('id' => $item, 'value' => $value, 'message' => $message);
        }
        return $value;
    }

    /* dispara un error de validación para agregarlo a esta clase */
    function log_error($value, $item, $message) {
        $this->errors[] = array('id' => $item, 'value' => $value, 'message' => $message);
        return $value;
    }
}

function sipsettings_hookGet_config($engine) {
    global $core_conf;
    global $ext;  // ¿es esta la mejor forma de pasar esto?
    $sip_settings=array();

    switch($engine) {
    case "asterisk":
        if (isset($core_conf) && is_a($core_conf, "core_conf")) {
            $raw_settings = sipsettings_get(true);

        /* TODO: Este es código de concepto de ejemplo

           Los únicos conflictos reales son los códecs (principalmente porque
           se verá feo). Así que deberíamos quitarlos pero
           dejar el resto. Si lo sobrescribimos, qué le vamos a hacer

         */
            $idx = 0;
            foreach ($core_conf->_sip_general as $entry) {
                switch (strtolower($entry['key'])) {
                case 'allow':
                case 'disallow':
                    unset($core_conf->_sip_general[$idx]);
                    break;
                default:
                    // no hacer nada
                }
                $idx++;
            }

            foreach ($raw_settings as $var) {
                switch ($var['type']) {
                case SIP_NORMAL:
                    $interim_settings[$var['keyword']] = $var['data'];
                    break;

                case SIP_CODEC:
                    $codecs[$var['keyword']] = $var['data'];
                    break;

                case SIP_VIDEO_CODEC:
                    $video_codecs[$var['keyword']] = $var['data'];
                    break;

                case SIP_CUSTOM:
                    $sip_settings[] = array($var['keyword'], $var['data']);
                    break;
                default:
                    // El error debería estar arriba
                }
            }
            unset($raw_settings);

            /* Primero los códecs */
            $core_conf->addSipGeneral('disallow','all');
            asort($codecs);
            foreach ($codecs as $codec => $enabled) {
                if ($enabled != '') {
                    $core_conf->addSipGeneral('allow',$codec);
                }
            }
            unset($codecs);

            if(isset($interim_settings['videosupport'])) {
                if ($interim_settings['videosupport'] == 'yes') {
                    asort($video_codecs);
                    foreach ($video_codecs as $codec => $enabled) {
                        if ($enabled != '') {
                            $core_conf->addSipGeneral('allow',$codec);
                        }
                    }
                }
            }
            unset($video_codecs);

            /* a continuación determinar qué hay que escribir (manejar cosas como combinaciones de nat, etc. */

            $nat_mode = isset($interim_settings['nat_mode'])?$interim_settings['nat_mode']:'';
            $jbenable = isset($interim_settings['jbenable'])?$interim_settings['jbenable']:'';

            if (is_array($interim_settings)) foreach ($interim_settings as $key => $value) {
                switch ($key) {
                case 'nat_mode':
                    break;

                case 'externhost_val':
                    if ($nat_mode == 'externhost' && $value != '') {
                        $sip_settings[] = array('externhost', $value);
                    }
                    break;

                case 'externrefresh':
                    if ($nat_mode == 'externhost' && $value != '') {
                        $sip_settings[] = array($key, $value);
                    }
                    break;

                case 'externip_val':
                    if ($nat_mode == 'externip' && $value != '') {
                        $sip_settings[] = array('externip', $value);
                    }
                    break;

                case 'rtpstart':
                case 'rtpend':
                    $core_conf->addRtpAdditional('general', array($key => $value));
                    break;

                case 'jbforce':
                case 'jbimpl':
                case 'jbmaxsize':
                case 'jbresyncthreshold':
                case 'jblog':
                    if ($jbenable == 'yes' && $value != '') {
                        $sip_settings[] = array($key, $value);
                    }
                    break;

                case 'sip_language':
                    if ($key != '') {
                        $sip_settings[] = array('language', $value);
                        $ext->addGlobal('SIPLANG',$value);
                    }
                    break;
                case 't38pt_udptl':
                    if ($value != 'no') {
                        $sip_settings[] = array('t38pt_udptl', 'yes,redundancy,maxdatagram=400');
                    }
                    break;
                case 'ALLOW_SIP_ANON':
                    $ext->addGlobal($key,$value);
                    break;

                default:
                    if (substr($key,0,9) == "localnet_" && $value != '') {
                        if ($nat_mode != 'public') {
                            $seq = substr($key,9);
                            $network = "$value/".$interim_settings["netmask_$seq"];
                            $sip_settings[] = array('localnet', $network);
                        }
                    } else if (substr($key,0,8) == "netmask_") {
                        // no hacer nada, ya se maneja arriba
                    } else {
                        $sip_settings[] = array($key, $value);
                    }
                }
            }
            unset($interim_settings);
            if (is_array($sip_settings)) foreach ($sip_settings as $entry) {
                if ($entry[1] != '') {
                    $core_conf->addSipGeneral($entry[0],$entry[1]);
                }
            }
        }
        break;
    }

    return true;
}

function pjsipsettings_get($raw=false) {

    $sql = "SELECT `keyword`, `data`, `type`, `seq` FROM `pjsipsettings` WHERE keyword<>'codecs' ORDER BY `type`, `seq`";
    $raw_settings = sql($sql,"getAll",DB_FETCHMODE_ASSOC);

    // Sacar esto de la tabla admin, donde es un caso especial por la migración desde General Settings
    //
    $sql = "SELECT `variable` keyword, `value` data FROM `admin` WHERE `variable` = 'ALLOW_SIP_ANON'";
    $sip_anon = sql($sql,"getRow",DB_FETCHMODE_ASSOC);
    if (!empty($sip_anon)) {
        $sip_anon['type'] = SIP_NORMAL;
        $sip_anon['seq'] = 10;
        $raw_settings[] = $sip_anon;
    }

    /* Dar solo la tabla SQL si es más conveniente (como en hookGet_config */
    if ($raw) {
        return $raw_settings;
    }

    /* Inicializar primero y luego reemplazar con la BD, para asegurar que haya valores predeterminados */

    $pjsip_settings['nat']               = 'no';
    $pjsip_settings['nat_mode']          = 'externip';
    $pjsip_settings['externip_val']      = '';
    $pjsip_settings['externhost_val']    = '';
    $pjsip_settings['externrefresh']     = '120';
    $pjsip_settings['localnet_0']        = '';
    $pjsip_settings['netmask_0']         = '255.255.255.0';

    $pjsip_settings['codecs']            =  array(
        'ulaw'     => '1',
        'alaw'     => '2',
        'slin'     => '',
        'g726'     => '',
        'gsm'      => '3',
        'g729'     => '',
        'ilbc'     => '',
        'g723'     => '',
        'g726aal2' => '',
        'adpcm'    => '',
        'lpc10'    => '',
        'speex'    => '',
        'g722'     => '',
        'siren7'   => '',
        'siren14'  => '',
        'speex16'  => '',
        'slin16'   => '',
        'g719'     => '',
        'speex32'  => '',
        'slin12'   => '',
        'slin24'   => '',
        'slin32'   => '',
        'slin44'   => '',
        'slin48'   => '',
        'slin96'   => '',
        'slin192'  => '',
        'opus'     => '',
        'silk8'    => '',
        'silk12'   => '',
        'silk16'   => '',
        'silk24'   => '',
    );

    $pjsip_settings['registertimeout']   = '20';
    $pjsip_settings['registerattempts']  = '0';
    $pjsip_settings['maxexpiry']         = '3600';
    $pjsip_settings['minexpiry']         = '60';
    $pjsip_settings['defaultexpiry']     = '120';

    $pjsip_settings['context']           = '';
    $pjsip_settings['ALLOW_SIP_ANON']    = 'no';
    $pjsip_settings['bindaddr']          = '0.0.0.0';
    $pjsip_settings['bindport']          = (function_exists('core_pjsip_default_bindport') ? core_pjsip_default_bindport() : '5060');
    $pjsip_settings['tlsbindaddr']       = '0.0.0.0';
    $pjsip_settings['tlsbindport']       = (function_exists('core_pjsip_default_tlsbindport') ? core_pjsip_default_tlsbindport() : '5061');
    $pjsip_settings['certfile']          = '/etc/asterisk/keys/asterisk.pem';
    $pjsip_settings['sip_language']      = '';

    $pjsip_settings['allowguest']        = 'no';

    foreach ($raw_settings as $var) {
        switch ($var['type']) {
        case SIP_NORMAL:
            $pjsip_settings[$var['keyword']]                 = $var['data'];
            break;
        case SIP_CODEC:
            $pjsip_settings['codecs'][$var['keyword']]       = $var['data'];
            break;

 
        default:
            // El error debería estar arriba
        }
    }
    unset($raw_settings);

    return $pjsip_settings;
}

function sipsettings_get($raw=false) {

    $sql = "SELECT `keyword`, `data`, `type`, `seq` FROM `sipsettings` ORDER BY `type`, `seq`";
    $raw_settings = sql($sql,"getAll",DB_FETCHMODE_ASSOC);

    // Sacar esto de la tabla admin, donde es un caso especial por la migración desde General Settings
    //
    $sql = "SELECT `variable` keyword, `value` data FROM `admin` WHERE `variable` = 'ALLOW_SIP_ANON'";
    $sip_anon = sql($sql,"getRow",DB_FETCHMODE_ASSOC);
    if (!empty($sip_anon)) {
        $sip_anon['type'] = SIP_NORMAL;
        $sip_anon['seq'] = 10;
        $raw_settings[] = $sip_anon;
    }

    /* Dar solo la tabla SQL si es más conveniente (como en hookGet_config */
    if ($raw) {
        return $raw_settings;
    }

    /* Inicializar primero y luego reemplazar con la BD, para asegurar que haya valores predeterminados */

    $sip_settings['nat']               = 'yes';
    $sip_settings['nat_mode']          = 'externip';
    $sip_settings['externip_val']      = '';
    $sip_settings['externhost_val']    = '';
    $sip_settings['externrefresh']     = '120';
    $sip_settings['localnet_0']        = '';
    $sip_settings['netmask_0']         = '255.255.255.0';

    $sip_settings['codecs']            =  array(
        'ulaw'     => '1',
        'alaw'     => '2',
        'slin'     => '',
        'g726'     => '',
        'gsm'      => '3',
        'g729'     => '',
        'ilbc'     => '',
        'g723'     => '',
        'g726aal2' => '',
        'adpcm'    => '',
        'lpc10'    => '',
        'speex'    => '',
        'g722'     => '',
        'siren7'   => '',
        'siren14'  => '',
        'speex16'  => '',
        'slin16'   => '',
        'g719'     => '',
        'speex32'  => '',
        'slin12'   => '',
        'slin24'   => '',
        'slin32'   => '',
        'slin44'   => '',
        'slin48'   => '',
        'slin96'   => '',
        'slin192'  => '',
        'opus'     => '',
        'silk8'    => '',
        'silk12'   => '',
        'silk16'   => '',
        'silk24'   => '',
    );

    $sip_settings['g726nonstandard']   = 'no';
    $sip_settings['t38pt_udptl']       = 'no';

    $sip_settings['video_codecs']      = array(
        'h261'  => '',
        'h263'  => '',
        'h263p' => '',
        'h264'  => '',
        'mpeg4' => '',
        'vp8'   => '',
    );

    $sip_settings['videosupport']      = 'no';
    $sip_settings['maxcallbitrate']    = '384';

    $sip_settings['canreinvite']       = 'no';
    $sip_settings['rtptimeout']        = '30';
    $sip_settings['rtpholdtimeout']    = '300';
    $sip_settings['rtpkeepalive']      = '0';

    $sip_settings['checkmwi']          = '10';
    $sip_settings['notifyringing']     = 'yes';
    $sip_settings['notifyhold']        = 'yes';

    $sip_settings['registertimeout']   = '20';
    $sip_settings['registerattempts']  = '0';
    $sip_settings['maxexpiry']         = '3600';
    $sip_settings['minexpiry']         = '60';
    $sip_settings['defaultexpiry']     = '120';

    $sip_settings['jbenable']          = 'no';
    $sip_settings['jbforce']           = 'no';
    $sip_settings['jbimpl']            = 'fixed';
    $sip_settings['jbmaxsize']         = '200';
    $sip_settings['jbresyncthreshold'] = '1000';
    $sip_settings['jblog']             = 'no';

    $sip_settings['sip_language']      = '';
    $sip_settings['context']           = '';
    $sip_settings['ALLOW_SIP_ANON']    = 'no';
    $sip_settings['bindaddr']          = '';
    $sip_settings['bindport']          = '5060';
    $sip_settings['tlsbindport']       = '5061';
    $sip_settings['allowguest']        = 'no';
    $sip_settings['srvlookup']         = 'no';
    $sip_settings['callevents']        = 'yes';
    $sip_settings['websocket_enabled']  = 'yes';

    $sip_settings['sip_custom_key_0']  = '';
    $sip_settings['sip_custom_val_0']  = '';

    foreach ($raw_settings as $var) {
        switch ($var['type']) {
        case SIP_NORMAL:
            $sip_settings[$var['keyword']]                 = $var['data'];
            break;

        case SIP_CODEC:
            $sip_settings['codecs'][$var['keyword']]       = $var['data'];
            break;

        case SIP_VIDEO_CODEC:
            $sip_settings['video_codecs'][$var['keyword']] = $var['data'];
            break;

        case SIP_CUSTOM:
            $sip_settings['sip_custom_key_'.$var['seq']]   = $var['keyword'];
            $sip_settings['sip_custom_val_'.$var['seq']]   = $var['data'];
            break;

        default:
            // El error debería estar arriba
        }
    }
    unset($raw_settings);

    return $sip_settings;
}

// Agregar un sipsettings
function sipsettings_edit($sip_settings) {
    global $db;
    global $amp_conf;
    $save_settings = array();
    $save_to_admin = array(); // Usado solo por ALLOW_SIP_ANON por ahora
    $vd = new  sipsettings_validate();

    $codecs = $sip_settings['codecs'];
    $video_codecs = $sip_settings['video_codecs'];
    unset($sip_settings['codecs']);
    unset($sip_settings['video_codecs']);

    // TODO: aquí es donde se construirá la validación antes de guardar
    //
    $bindport='';
    $integer_msg = __("%s must be a non-negative integer");
    foreach ($sip_settings as $key => $val) {
        switch ($key) {
        case 'bindaddr':
            $msg = __("Bind Address (bindaddr) must be an IP address.");
            $ipv6_ok = version_compare($amp_conf['ASTVERSION'],'1.8','ge');
            $save_settings[] = array($key,$db->escapeSimple($vd->is_ip($val,$key,$msg,$ipv6_ok)),'2',SIP_NORMAL);
            break;

        case 'bindport':
            $msg = __("Bind Port (bindport) must be between 1024..65535, default 5060");
            $save_settings[] = array($key,$db->escapeSimple($vd->is_ip_port($val, $key, $msg)),'1',SIP_NORMAL);
            $bindport = $val;
            break;

        case 'tlsbindport':
            $msg = __("TLS Bind Port (tlsbindport) must be between 1024..65535, default 5061");
            $save_settings[] = array($key,$db->escapeSimple($vd->is_ip_port($val, $key, $msg)),'1',SIP_NORMAL);
            $tlsbindport = $val;
            break;

        case 'rtpholdtimeout':
            // validación: debe ser > $sip_settings['rtptimeout'] (y por supuesto un número válido)
            //$vd->log_error();
            if ($val < $sip_settings['rtptimeout']) {
                $msg = __("rtpholdtimeout must be higher than rtptimeout");
                $vd->log_error($val, $key, $msg);
            }
            $msg = sprintf($integer_msg,$key);
            $save_settings[] = array($key,$db->escapeSimple($vd->is_int($val, $key, $msg)),'10',SIP_NORMAL);
            break;

        case 'rtptimeout':
        case 'rtpkeepalive':
        case 'checkmwi':
        case 'registertimeout':
        case 'minexpiry':
        case 'maxexpiry':
        case 'defaultexpiry':
            $msg = sprintf($integer_msg,$key);
            $save_settings[] = array($key,$db->escapeSimple($vd->is_int($val,$key,$msg)),'10',SIP_NORMAL);
            break;

        case 'maxcallbitrate':
        case 'registerattempts':
            $msg = sprintf($integer_msg,$key);
            $save_settings[] = array($key,$db->escapeSimple($vd->is_int($val,$key,$msg)),'10',SIP_NORMAL);
            break;


        case 'sip_language':
            $msg = ("Language must be alphanumeric and installed");
            $save_settings[] = array($key,$db->escapeSimple($vd->is_alphanumeric($val,$key,$msg)),'0',SIP_NORMAL);
            break;

        case 'context':
            $msg = sprintf(__("%s must be alphanumeric"),$key);
            $save_settings[] = array($key,$db->escapeSimple($vd->is_alphanumeric($val,$key,$msg)),'0',SIP_NORMAL);
            break;

        case 'externrefresh':
            $msg = sprintf($integer_msg,$key);
            $save_settings[] = array($key,$db->escapeSimple($vd->is_int($val,$key,$msg)),'41',SIP_NORMAL);
            break;

        case 'nat':
            $save_settings[] = array($key,$val,'39',SIP_NORMAL);
            break;

        case 'externip_val':
            if (trim($val) == '' && $sip_settings['nat_mode'] == 'externip') {
                $msg = __("External IP can not be blank");
                $vd->log_error($val, $key, $msg);
            }
            $save_settings[] = array($key,$val,'40',SIP_NORMAL);
            break;

        case 'externhost_val':
            if (trim($val) == '' && $sip_settings['nat_mode'] == 'externhost') {
                $msg = __("Dynamic Host can not be blank");
                $vd->log_error($val, $key, $msg);
            }
            $save_settings[] = array($key,$val,'40',SIP_NORMAL);
            break;

        case 'jbenable':
            $save_settings[] = array($key,$val,'4',SIP_NORMAL);
            break;

        case 'jbforce':
        case 'jbimpl':
        case 'jblog':
            $save_settings[] = array($key,$val,'5',SIP_NORMAL);
            break;

        case 'jbmaxsize':
        case 'jbresyncthreshold':
            $msg = sprintf($integer_msg,$key);
            $save_settings[] = array($key,$db->escapeSimple($vd->is_int($val,$key,$msg)),'5',SIP_NORMAL);
            break;

        case 'nat_mode':
        case 'g726nonstandard':
        case 't38pt_udptl':
        case 'videosupport':
        case 'canreinvite':
        case 'notifyringing':
        case 'notifyhold':
        case 'allowguest':
        case 'srvlookup':
            $save_settings[] = array($key,$val,'10',SIP_NORMAL);
            break;

        case 'ALLOW_SIP_ANON':
            $save_to_admin[] = array($key,$val);
            break;
        default:
            if (substr($key,0,9) == "localnet_") {
                // validar la ip de esto y guardarlo
                $seq = substr($key,9);
                $msg = __("Localnet setting must be an IP address");
                $save_settings[] = array($key,$db->escapeSimple($vd->is_ip($val,$key,$msg)),(42+$seq),SIP_NORMAL);
            } else if (substr($key,0,8) == "netmask_") {
                // validar la ip de esto y guardarlo
                $seq = substr($key,8);
                $msg = __("Localnet netmask must be formatted properly (e.g. 255.255.255.0 or 24)");
                $save_settings[] = array($key,$db->escapeSimple($vd->is_netmask($val,$key,$msg)),$seq,SIP_NORMAL);
            } else if (substr($key,0,15) == "sip_custom_key_") {
                $seq = substr($key,15);
                $save_settings[] = array($db->escapeSimple($val),$db->escapeSimple($sip_settings["sip_custom_val_$seq"]),($seq),SIP_CUSTOM);
            } else if (substr($key,0,15) == "sip_custom_val_") {
                // omitirlo, se buscará cuando se vea el sip_custom_key
            } else {
                $save_settings[] = array($key,$val,'0',SIP_NORMAL);
            }
        }
    }

    /* si hubo errores de validación, se devolverán y no se procederá a guardar */
    if (count($vd->errors)) {
        return $vd->errors;
    } else {
        $seq = 0;
        foreach ($codecs as $key => $val) {
            $save_settings[] = array($db->escapeSimple($key),$db->escapeSimple($val),$seq++,SIP_CODEC);
        }
        $seq = 0;
        foreach ($video_codecs as $key => $val) {
            $save_settings[] = array($db->escapeSimple($key),$db->escapeSimple($val),$seq++,SIP_VIDEO_CODEC);
        }

        // TODO: normalmente no me gusta hacer delete/insert, pero de lo contrario habría que hacer un update por cada
        //       configuración individual y luego un insert si no había nada que actualizar. Así es más limpio
        //       esta vez.
        //

        sql("DELETE FROM `sipsettings` WHERE 1");
        $compiled = $db->prepare('INSERT INTO `sipsettings` (`keyword`, `data`, `seq`, `type`) VALUES (?,?,?,?)');
        $result = $db->executeMultiple($compiled,$save_settings);
        if(DB::IsError($result)) {
            die_tlaniapbx($result->getDebugInfo()."<br><br>".'error adding to sipsettings table');
        }
        if (!empty($save_to_admin)) {
            $compiled = $db->prepare("REPLACE INTO `admin` (`variable`, `value`) VALUES (?,?)");
            $result = $db->executeMultiple($compiled,$save_to_admin);
            if(DB::IsError($result)) {
                die_tlaniapbx($result->getDebugInfo()."<br><br>".'error adding to sipsettings table');
            }
        }

        if($bindport<>'') {
            $sql = "SELECT id FROM devices WHERE tech='sip'";

            $results = $db->getAll($sql, DB_FETCHMODE_ASSOC);
            if(DB::IsError($results)) {
                die($results->getMessage());
            }
            foreach($results as $result) {
                $sql = "UPDATE sip SET data='".$bindport."' WHERE keyword='port' AND id='".$result['id']."'";
                $results = $db->query($sql);
                if (DB::IsError($results)) {
                    die_tlaniapbx($results->getMessage()."<br><br>".$sql);
                }
            }
        }
 
        return true;
    }
}

function pjsipsettings_edit($pjsip_settings) {
    global $db;
    global $amp_conf;
    $save_settings = array();
    $save_to_admin = array(); // Usado solo por ALLOW_SIP_ANON por ahora
    $vd = new  sipsettings_validate();

    $codecs = (isset($pjsip_settings['codecs']) && is_array($pjsip_settings['codecs'])) ? $pjsip_settings['codecs'] : array();
    $video_codecs = array(); // la página PJSIP no tiene lista de códecs de video
    // La lista de códecs se guarda aparte, una fila por códec; si se queda entre los ajustes generales
    // llega a la base de datos como un arreglo y el INSERT falla después del DELETE.
    unset($pjsip_settings['codecs']);

    // TODO: aquí es donde se construirá la validación antes de guardar
    //
    $integer_msg = __("%s must be a non-negative integer");
    foreach ($pjsip_settings as $key => $val) {
        switch ($key) {
        case 'bindaddr':
            $msg = __("Bind Address (bindaddr) must be an IP address.");
            $ipv6_ok = version_compare($amp_conf['ASTVERSION'],'1.8','ge');
            $save_settings[] = array($key,$db->escapeSimple($vd->is_ip($val,$key,$msg,$ipv6_ok)),'2',SIP_NORMAL);
            break;

        case 'bindport':
            $msg = __("Bind Port (bindport) must be between 1024..65535, default 5060");
            $save_settings[] = array($key,$db->escapeSimple($vd->is_ip_port($val, $key, $msg)),'1',SIP_NORMAL);
            break;

        case 'rtpholdtimeout':
            // validación: debe ser > $pjsip_settings['rtptimeout'] (y por supuesto un número válido)
            //$vd->log_error();
            if ($val < $pjsip_settings['rtptimeout']) {
                $msg = __("rtpholdtimeout must be higher than rtptimeout");
                $vd->log_error($val, $key, $msg);
            }
            $msg = sprintf($integer_msg,$key);
            $save_settings[] = array($key,$db->escapeSimple($vd->is_int($val, $key, $msg)),'10',SIP_NORMAL);
            break;

        case 'rtptimeout':
        case 'rtpkeepalive':
        case 'checkmwi':
        case 'registertimeout':
        case 'minexpiry':
        case 'maxexpiry':
        case 'defaultexpiry':
            $msg = sprintf($integer_msg,$key);
            $save_settings[] = array($key,$db->escapeSimple($vd->is_int($val,$key,$msg)),'10',SIP_NORMAL);
            break;

        case 'maxcallbitrate':
        case 'registerattempts':
            $msg = sprintf($integer_msg,$key);
            $save_settings[] = array($key,$db->escapeSimple($vd->is_int($val,$key,$msg)),'10',SIP_NORMAL);
            break;


        case 'sip_language':
            $msg = ("Language must be alphanumeric and installed");
            $save_settings[] = array($key,$db->escapeSimple($vd->is_alphanumeric($val,$key,$msg)),'0',SIP_NORMAL);
            break;

        case 'context':
            $msg = sprintf(__("%s must be alphanumeric"),$key);
            $save_settings[] = array($key,$db->escapeSimple($vd->is_alphanumeric($val,$key,$msg)),'0',SIP_NORMAL);
            break;

        case 'externrefresh':
            $msg = sprintf($integer_msg,$key);
            $save_settings[] = array($key,$db->escapeSimple($vd->is_int($val,$key,$msg)),'41',SIP_NORMAL);
            break;

        case 'nat':
            $save_settings[] = array($key,$val,'39',SIP_NORMAL);
            break;

        case 'externip_val':
            if (trim($val) == '' && $pjsip_settings['nat_mode'] == 'externip') {
                $msg = __("External IP can not be blank");
                $vd->log_error($val, $key, $msg);
            }
            $save_settings[] = array($key,$val,'40',SIP_NORMAL);
            break;

        case 'externhost_val':
            if (trim($val) == '' && $pjsip_settings['nat_mode'] == 'externhost') {
                $msg = __("Dynamic Host can not be blank");
                $vd->log_error($val, $key, $msg);
            }
            $save_settings[] = array($key,$val,'40',SIP_NORMAL);
            break;
        case 'allowguest':
            $save_settings[] = array($key,$val,'10',SIP_NORMAL);
            break;
        case 'ALLOW_SIP_ANON':
            $save_to_admin[] = array($key,$val);
            break;
        default:
            if (substr($key,0,9) == "localnet_") {
                // validar la ip de esto y guardarlo
                $seq = substr($key,9);
                $msg = __("Localnet setting must be an IP address");
                $save_settings[] = array($key,$db->escapeSimple($vd->is_ip($val,$key,$msg)),(42+$seq),SIP_NORMAL);
            } else if (substr($key,0,8) == "netmask_") {
                // validar la ip de esto y guardarlo
                $seq = substr($key,8);
                $msg = __("Localnet netmask must be formatted properly (e.g. 255.255.255.0 or 24)");
                $save_settings[] = array($key,$db->escapeSimple($vd->is_netmask($val,$key,$msg)),$seq,SIP_NORMAL);
            } else if (substr($key,0,15) == "sip_custom_key_") {
                $seq = substr($key,15);
                $save_settings[] = array($db->escapeSimple($val),$db->escapeSimple($pjsip_settings["sip_custom_val_$seq"]),($seq),SIP_CUSTOM);
            } else if (substr($key,0,15) == "sip_custom_val_") {
                // omitirlo, se buscará cuando se vea el sip_custom_key
            } else {
                $save_settings[] = array($key,$val,'0',SIP_NORMAL);
            }
        }
    }

    /* si hubo errores de validación, se devolverán y no se procederá a guardar */
    if (count($vd->errors)) {
        return $vd->errors;
    } else {
        $seq = 0;
        foreach ($codecs as $key => $val) {
            $save_settings[] = array($db->escapeSimple($key),$db->escapeSimple($val),$seq++,SIP_CODEC);
        }
        $seq = 0;
        foreach ($video_codecs as $key => $val) {
            $save_settings[] = array($db->escapeSimple($key),$db->escapeSimple($val),$seq++,SIP_VIDEO_CODEC);
        }

        // Se borra y se vuelve a insertar todo dentro de una transacción: si la escritura falla, los
        // ajustes anteriores se conservan.
        sql("START TRANSACTION");
        try {
            sql("DELETE FROM `pjsipsettings` WHERE 1");
            $compiled = $db->prepare('INSERT INTO `pjsipsettings` (`keyword`, `data`, `seq`, `type`) VALUES (?,?,?,?)');
            $result = $db->executeMultiple($compiled,$save_settings);
            if (!DB::IsError($result) && !empty($save_to_admin)) {
                $compiled = $db->prepare("REPLACE INTO `admin` (`variable`, `value`) VALUES (?,?)");
                $result = $db->executeMultiple($compiled,$save_to_admin);
            }
        } catch (Throwable $e) {
            sql("ROLLBACK");
            throw $e;
        }
        if (DB::IsError($result)) {
            sql("ROLLBACK");
            die_tlaniapbx($result->getDebugInfo()."<br><br>".'error adding to pjsipsettings table');
        }
        sql("COMMIT");

        return true;
    }
}

