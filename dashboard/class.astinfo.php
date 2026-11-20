<?php
if (!defined('ISSABELPBX_IS_AUTH')) { die('No direct script access allowed'); }

class astinfo {
    var $astman;
       var $version;
    
    function __construct(&$astman) {
        $this->astman =& $astman;
        $arr = engine_getinfo();
        $this->version = $arr['version'];
    }
    
    function get_channel_totals() {
        if (!$this->astman) {
            return array(
                'external_calls'=>0,
                'internal_calls'=>0,
                'total_calls'=>0,
                'total_channels'=>0,
            );
        }
        if (version_compare($this->version, "1.6", "ge")) {
            $response = $this->astman->send_request('Command',array('Command'=>"core show channels"));
        } else {
            $response = $this->astman->send_request('Command',array('Command'=>"show channels"));
        }
        $astout = explode("\n",$response['data']);
        
        $external_calls = 0;
        $internal_calls = 0;
        $total_calls    = 0;
        $total_channels = 0;
        
        foreach ($astout as $line) {
            if (preg_match('/s@macro-dialout/', $line)) {
                $external_calls++;
            } else if (preg_match('/s@macro-dial:/', $line)) {
                $internal_calls++;
            } else if (preg_match('/^(\d+) active channel/i', $line, $matches)) {
                $total_channels = $matches[1];
            } else if (preg_match('/^(\d+) active call/i', $line, $matches)) {
                $total_calls = $matches[1];
            }
        }
        return array(
            'external_calls'=>$external_calls,
            'internal_calls'=>$internal_calls,
            'total_calls'=>$total_calls,
            'total_channels'=>$total_channels,
        );
    }
    
    function get_connections($devices = false) {
        if (!$devices) {
            $devices = array();
        }
        
        $return = array(
            'sip_users_online' => 0,
            'sip_users_offline' => 0,
            'sip_users_total' => 0,
            'sip_trunks_online' => 0,
            'sip_trunks_offline' => 0,
            'sip_trunks_total' => 0,
            'sip_registrations_online' => 0,
            'sip_registrations_offline' => 0,
            'sip_registrations_total' => 0,
            
            'iax2_users_online' => 0,
            'iax2_users_offline' => 0,
            'iax2_users_total' => 0,
            'iax2_trunks_online' => 0,
            'iax2_trunks_offline' => 0,
            'iax2_trunks_total' => 0,
            'iax2_registrations_online' => 0,
            'iax2_registrations_offline' => 0,
            'iax2_registrations_total' => 0,

            //totales
            'users_online' => 0,
            'users_offline' => 0,
            'users_total' => 0,
            'trunks_online' => 0,
            'trunks_offline' => 0,
            'trunks_total' => 0,
            'registrations_online' => 0,
            'registrations_offline' => 0,
            'registrations_total' => 0,
        );

        if (!$this->astman) {
            return $return;
        }

        // PJSIP es la única pila SIP en Asterisk 21+; sus conteos van en las claves sip_*
        $this->count_pjsip_connections($devices, $return);

        // chan_sip solo existe en Asterisk < 21
        if ($this->astman->mod_loaded('chan_sip')) {
            $response = $this->astman->send_request('Command',array('Command'=>"sip show peers"));
            $astout = explode("\n",$response['data']);    
            foreach ($astout as $line) {
                $line = trim(str_replace('//','/',$line),'/');
                if (preg_match('/^(([a-z0-9\-_]+)(\/([a-z0-9\-_]+))?)\s+(\([a-z]+\)|\d{1,3}(\.\d{1,3}){3})/i', $line, $matches)) {
                    //coincidencias: [2] = nombre, [4] = usuario, [5] = host, [6] = parte de la ip (si es IP)

                    // tiene una dirección IP listada, así que está en línea
                    $online = !empty($matches[6]); 

                    if (!isset($devices[$matches[2]])) {
                        // esto es un trunk
                        //TODO: ¿hacer coincidir también la tecnología del trunk? 
                        $return['sip_trunks_'.($online?'online':'offline')]++;
                    } else {
                        $return['sip_users_'.($online?'online':'offline')]++;
                    }
                }
            }
        
        
            $response = $this->astman->send_request('Command',array('Command'=>"sip show registry"));
            $astout = explode("\n",$response['data']);
            $pos = false;
            foreach ($astout as $line) {
                if (trim($line) != '') {
                    if ($pos===false) {
                        // buscar la posición de "State" en la primera línea
                        $pos = strpos($line,"State");
                    } else {
                        // en las líneas siguientes, comprobar si dice "Registered" en esa posición
                        if (substr($line,$pos,10) == "Registered") {
                            $return['sip_registrations_online']++;
                        } elseif (strlen($line) > $pos) {
                            $return['sip_registrations_offline']++;
                        }
                    }
                }
            }
        }

        $response = $this->astman->send_request('Command',array('Command'=>"iax2 show peers"));
        $astout = explode("\n",$response['data']);
        foreach ($astout as $line) {
            if (preg_match('/^(([a-z0-9\-_]+)(\/([a-z0-9\-_]+))?)\s+(\([a-z]+\)|\d{1,3}(\.\d{1,3}){3})/i', $line, $matches)) {
                //coincidencias: [2] = nombre, [4] = usuario, [5] = host, [6] = parte de la ip (si es IP)

                // tiene una dirección IP listada, así que está en línea
                $online = !empty($matches[6]); 

                if (!isset($devices[$matches[2]])) {
                    // esto es un trunk
                    //TODO: ¿hacer coincidir también la tecnología del trunk? 
                    $return['iax2_trunks_'.($online?'online':'offline')]++;
                } else {
                    $return['iax2_users_'.($online?'online':'offline')]++;
                }
            }
        }
        
        
        $response = $this->astman->send_request('Command',array('Command'=>"iax2 show registry"));
        $astout = explode("\n",$response['data']);
        $pos = false;
        foreach ($astout as $line) {
            if (trim($line) != '') {
                if ($pos===false) {
                    // buscar la posición de "State" en la primera línea
                    $pos = strpos($line,"State");
                } else {
                    // en las líneas siguientes, comprobar si dice "Registered" en esa posición
                    if (substr($line,$pos,10) == "Registered") {
                        $return['iax2_registrations_online']++;
                    } elseif (strlen($line) > $pos) {
                        $return['iax2_registrations_offline']++;
                    }
                }
            }
        }

        $return['sip_users_total'] = $return['sip_users_online'] + $return['sip_users_offline'];
        $return['sip_trunks_total'] = $return['sip_trunks_online'] + $return['sip_trunks_offline'];
        $return['sip_registrations_total'] = $return['sip_registrations_online'] + $return['sip_registrations_offline'];

        $return['iax2_users_total'] = $return['iax2_users_online'] + $return['iax2_users_offline'];
        $return['iax2_trunks_total'] = $return['iax2_trunks_online'] + $return['iax2_trunks_offline'];
        $return['iax2_registrations_total'] = $return['iax2_registrations_online'] + $return['iax2_registrations_offline'];

        $return['users_online'] = $return['sip_users_online'] + $return['iax2_users_online'];
        $return['users_offline'] = $return['sip_users_offline'] + $return['iax2_users_offline'];
        $return['users_total'] = $return['users_online'] + $return['users_offline'];
        
        $return['trunks_online'] = $return['sip_trunks_online'] + $return['iax2_trunks_online'];
        $return['trunks_offline'] = $return['sip_trunks_offline'] + $return['iax2_trunks_offline'];
        $return['trunks_total'] = $return['trunks_online'] + $return['trunks_offline'];

        $return['registrations_online'] = $return['sip_registrations_online'] + $return['iax2_registrations_online'];
        $return['registrations_offline'] = $return['sip_registrations_offline'] + $return['iax2_registrations_offline'];
        $return['registrations_total'] = $return['registrations_online'] + $return['registrations_offline'];

        return $return;
    }
    
    /**
     * Cuenta los endpoints PJSIP (usuarios/trunks, en línea/fuera de línea) y los registros
     * salientes a partir de la salida de la CLI "pjsip show endpoints/registrations".
     */
    function count_pjsip_connections($devices, &$return) {
        $response = $this->astman->send_request('Command',array('Command'=>"pjsip show endpoints"));
        $astout = explode("\n", isset($response['data']) ? $response['data'] : '');
        foreach ($astout as $line) {
            // " Endpoint:  101/101            Not in use    0 of inf"
            if (!preg_match('/^\s*Endpoint:\s+([^\s\/<]+)\S*\s+(.+?)\s{2,}\d+\s+of\s+\S+\s*$/', $line, $matches)) {
                continue;
            }
            $state = trim($matches[2]);
            $online = ($state != 'Unavailable' && $state != 'Invalid' && $state != 'Unknown');
            if (!isset($devices[$matches[1]])) {
                $return['sip_trunks_'.($online?'online':'offline')]++;
            } else {
                $return['sip_users_'.($online?'online':'offline')]++;
            }
        }

        $response = $this->astman->send_request('Command',array('Command'=>"pjsip show registrations"));
        $astout = explode("\n", isset($response['data']) ? $response['data'] : '');
        foreach ($astout as $line) {
            // " trunk/sip:provider:5060      trunk-auth      Registered     (exp. 3591s)"
            $line = trim($line);
            if ($line == '' || $line[0] == '<' || $line[0] == '=' || stripos($line, 'objects found') !== false
                || !preg_match('/^\S+\/sip/i', $line)) {
                continue;
            }
            if (preg_match('/\sRegistered(\s|$)/', $line)) {
                $return['sip_registrations_online']++;
            } else {
                $return['sip_registrations_offline']++;
            }
        }
    }

    function get_uptime() {
        /*
        System uptime: 1 week, 4 days, 22 hours, 29 minutes, 21 seconds
        Last reload: 1 week, 1 day, 6 hours, 14 minutes, 49 seconds
        */
        $output = array(
            'system' => '',
            'reload' => '',
        );

        if (!$this->astman) {
            return $output;
        }

        if (version_compare($this->version, "1.6", "ge")) {
            $response = $this->astman->send_request('Command',array('Command'=>"core show uptime"));
        } else {
            $response = $this->astman->send_request('Command',array('Command'=>"show uptime"));
        }
        $astout = explode("\n",$response['data']);


        // Solo traducir y hacer el preg_replace si es otro idioma, ya que es una operación algo costosa
        //
        if (!isset($_COOKIE['lang']) || $_COOKIE['lang'] == "en_US") {
            $translate = false;
        } else {
            $translate = true;
            $units = array(
                '/\bseconds\b/', '/\bsecond\b/',
                '/\bminutes\b/', '/\bminute\b/',
                '/\bhours\b/', '/\bhour\b/',
                '/\bdays\b/', '/\bday\b/',
                '/\bweeks\b/', '/\bweek\b/',
                '/\byears\b/', '/\byear\b/',
            );
            $tunits = array(
                __('seconds'), __('second'),
                __('minutes'), __('minute'),
                __('hours'), __('hour'),
                __('days'), __('day'),
                __('weeks'), __('week'),
                __('years'), __('year'),
            );
        }
        foreach ($astout as $line) {
            if (preg_match('/^System uptime: (.*)$/i',$line,$matches)) {
                $output["system"] = preg_replace('/,\s+(\d+ seconds?)?\s*$/', '', $matches[1]);                
                if ($translate) {
                    $output["system"] = preg_replace($units,$tunits,$output["system"]);
                }
            } else if (preg_match('/^Last reload: (.*)$/i',$line,$matches)) {
                $output["reload"] = preg_replace('/,\s+(\d+ seconds?)?\s*$/', '', $matches[1]);
                if ($translate) {
                    $output["reload"] = preg_replace($units,$tunits,$output["reload"]);
                }
            }
        }
        
        return $output;
    }
    
    function check_asterisk() {
        if (!$this->astman) {
            return false;
        }
        if (version_compare($this->version, "1.6", "ge")) {
            $response = $this->astman->send_request('Command',array('Command'=>"core show version"));
        } else {
            $response = $this->astman->send_request('Command',array('Command'=>"show version"));
        }
        $astout = explode("\n",$response['data']);
        if(count($astout)==1) { $astout[1]=$astout[0]; } // asterisk 16 tiene una sola línea
        if (!preg_match('/^Asterisk /i', $astout[1])) {
            return false;
        } else {
            return $astout[1];
        }
    }
}

?>
