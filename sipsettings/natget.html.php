<?php
/* $Id:$ */
if (!defined('ISSABELPBX_IS_AUTH')) { die('No direct script access allowed'); }

    global $amp_conf;
    $output = array();
    $localnet = array();
    // Servidor de detección de la IP pública (Tlania T3.6): ajuste NAT_IP_DETECTION_URL, vacío
    // por defecto; sin él no se consulta ningún servicio externo.
    $fn = trim((string)(isset($amp_conf['NAT_IP_DETECTION_URL']) ? $amp_conf['NAT_IP_DETECTION_URL'] : ''));

    $json_array['status'] = __('Failed to auto-detect settings');
    $json_array['externip'] = '';

    if ($fn === '' || !preg_match('|^https?://|i', $fn)) {
        $json_array['status'] = __('No IP detection server configured: set "STUN/IP detection server" (NAT_IP_DETECTION_URL) in Advanced Settings, or enter the external IP address by hand.');
        $json_array['localnet'] = $localnet;
        header("Content-type: application/json");
        echo json_encode($json_array);
        return;
    }

    $ip_xml = (string)file_get_contents_url($fn);

    preg_match('|^(\d{1,3}\.\d{1,3}\.\d{1,3}\.\d{1,3})$|',$ip_xml,$matches);
    if (isset($matches[1])) {
        $json_array['externip'] = $matches[1];
        $json_array['status'] = __('Failed to auto-detect local network settings');

        // TODO: ¿Todavía se puede encontrar una mejor forma de hallar la ruta para enrutar el comando?
        //
        if (is_executable('/sbin/route')) {
            $routecmd = "/sbin/route -nv";
        } elseif (is_executable('/bin/route')) {
            $routecmd = "/bin/route -nv";
        } else {
            $routecmd = "route -nv";
        }
        exec($routecmd,$output,$retcode);
        foreach ($output as $line) {
            preg_match('/^\s*(\d{1,3}\.\d{1,3}\.\d{1,3}\.\d{1,3})\s*(\d{1,3}\.\d{1,3}\.\d{1,3}\.\d{1,3})\s*(\d{1,3}\.\d{1,3}\.\d{1,3}\.\d{1,3})/',$line,$matches);
            if (isset($matches[3]) && $matches[2] == '0.0.0.0' && substr($matches[1],0,4) != '169.') {
                $localnet[$matches[1]] = $matches[3];
                $json_array['status'] = 'success';
            }
        }
    } else {
        $json_array['status'] = __('Failed to auto-detect settings');
    }
    $json_array['localnet'] = $localnet;

    header("Content-type: application/json"); 
    echo json_encode($json_array);
