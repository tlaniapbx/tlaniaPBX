<?php

/**
 * @author Tony Shiffer, Jerry Swordsteel, jjacobs, patrick_elx
 * @version 3
 */
require_once(dirname(__FILE__) . "/config.php");
//Determina si es CLI o HTTP
if (php_sapi_name() == 'cli' && empty($_SERVER['REMOTE_ADDR'])) {
    $cli = true;
    /**
     * Opciones de CLI:
     * d = Depuración
     * s = Esquema (Scheme)
     * m = ID de multifecta
     * r = Fuente (para Multifecta)
     * t = información de la troncal (desde agi)
     * 
     * Información de la troncal:
     * channel = Canal del que entró la llamada
     * language = idioma del canal
     * type = SIP/IAX/DAHDI/ZAP
     * uniqueid = Valor único de Asterisk
     * callerid = CID de Asterisk
     * calleridname = CNAME de Asterisk
     * did = DID del canal
     * context = contexto del canal
     */
    $shortopts = "d:s:m:r:t:";
    $options = getopt($shortopts);
    if (isset($options)) {
        //Agrega el "base_" a todo excepto ALL
        $scheme_name_request = ($options['s'] == 'ALL') ? 'ALL' : "base_" . $options['s'];
        //Debug pasa a 0 si no está establecido
        $debug = isset($options['d']) ? $options['d'] : 0;

        //Valores de la troncal AGI
        $trunk_info_temp = isset($options['t']) ? unserialize(base64_decode($options['t'])) : array();
        if (!isset($options['m'])) {
            $trunk_info = array(
                'channel' => $trunk_info_temp['agi_channel'],
                'language' => $trunk_info_temp['agi_language'],
                'type' => $trunk_info_temp['agi_type'],
                'uniqueid' => $trunk_info_temp['agi_uniqueid'],
                'callerid' => $trunk_info_temp['agi_callerid'],
                'calleridname' => $trunk_info_temp['agi_calleridname'],
                'did' => $trunk_info_temp['agi_extension'],
                'context' => $trunk_info_temp['agi_context']
            );
        } else {
            $trunk_info = isset($options['t']) ? unserialize(base64_decode($options['t'])) : array();
        }
        
        //Solo Multifecta
        $multifecta_id = isset($options['m']) ? $options['m'] : false;
        $source = isset($options['r']) ? $options['r'] : false;
    }
} else {
    $cli = false;
    if (isset($_REQUEST['scheme'])) {
        if ($_REQUEST['scheme'] == 'ALL') {
            $scheme_name_request = 'ALL';
        } else {
            $_REQUEST['scheme'] = str_replace('base_', '', $_REQUEST['scheme']);
            $scheme_name_request = "base_" . trim($_REQUEST['scheme']);
        }
    } else {
        $scheme_name_request = '';
    }
    $debug = isset($_REQUEST['debug']) ? $_REQUEST['debug'] : 0;

    $trunk_info = array(
        'channel' => 'NA',
        'language' => 'NA',
        'type' => 'NA',
        'uniqueid' => rand(),
        'callerid' => (isset($_REQUEST['thenumber'])) ? $_REQUEST['thenumber'] : '',
        'calleridname' => 'unknown',
        'did' => (isset($_REQUEST['thedid'])) ? $_REQUEST['thedid'] : '',
        'context' => 'from-superfecta'
    );
}

//¡Quita todos los caracteres inválidos del número! (\D = cualquier cosa que no sea un dígito)
$trunk_info['callerid'] = preg_replace('/\D/i', '', $trunk_info['callerid']);
$trunk_info['did'] = preg_replace('/\D/i', '', $trunk_info['did']);

//Termina si el esquema es desconocido
if ((trim($scheme_name_request) == '') OR ($scheme_name_request == 'ALL')) {
    if ((!$cli) OR ($scheme_name_request == 'ALL')) {
        $sql = 'SELECT source, value FROM superfectaconfig WHERE field =  \'order\' and value+0 > 0 ORDER BY  abs(`superfectaconfig`.`value`) ASC';
        $data = $db->getAll($sql, array(), DB_FETCHMODE_ASSOC);
        foreach ($data as $list) {
            $scheme_name_array[$i] = $list['source'];
            $i++;
        }
    } else {
        die('No Scheme Assigned/Known!');
    }
} else {
    $scheme_name_array[0] = $scheme_name_request;
}

if (empty($trunk_info['callerid']) && !is_int($trunk_info['callerid'])) {
    if (!$cli) {
        die('Invalid Number');
    } else {
        echo base64_encode(serialize(array(
            'message' => 'Invalid Number'
        )));
    }
}
foreach ($scheme_name_array as $list) {
    $scheme_name = $list;

    //Obtiene los parámetros del esquema
    $param = array();
    $query = "SELECT * FROM superfectaconfig";

    $res = $db->getAll($query,DB_FETCHMODE_ASSOC);
    foreach($res as $idx=>$row) {
        $param[$row['source']][$row['field']] = $row['value'];
    }

    if (!array_key_exists($scheme_name, $param)) {
        die('Scheme Does not Exist!');
    }

    $scheme_param = $param[$scheme_name];

    require_once(dirname(__FILE__) . '/superfecta_base.php');

    $options = array(
        'db' => $db,
        'amp_conf' => $amp_conf,
        'astman' => $astman,
        'debug' => $debug,
        'scheme_name' => $scheme_name,
        'scheme_parameters' => $scheme_param,
        'path_location' => dirname(dirname(__FILE__)) . '/sources',
        'trunk_info' => $trunk_info
    );
	
    switch ($scheme_param['processor'] ?? '') {
        case 'superfecta_multi.php':
            require_once(dirname(__FILE__) . '/processors/superfecta_multi.php');
            $options['multifecta_id'] = isset($multifecta_id) ? $multifecta_id : null;
            $options['source'] = isset($source) ? $source : null;
            $superfecta = NEW superfecta_multi($options);
            break;
        case 'superfecta_single.php':
        default:
            require_once(dirname(__FILE__) . '/processors/superfecta_single.php');
            $superfecta = NEW superfecta_single($options);
            break;
    }
    $superfecta->setCLI($cli);
    $superfecta->setDID($trunk_info['did']);

    //Solo queremos ejecutar todo esto si es un multifecta padre o el código original (single-fecta); no hace falta ejecutarlo para cada hijo
    if (($superfecta->isDebug()) && ($superfecta->is_master())) {
        // Si se está depurando, reporta todos los errores
        if ($superfecta->isDebug(3)) {
            error_reporting(E_ALL | E_NOTICE); //strict da demasiada información! :-( 
        } else {
            error_reporting(E_ALL); // -1 no me dejaba ver el bosque por los árboles.
        }
        ini_set('display_errors', '1');
        $superfecta->outn("<strong>Debug is on and set at level " . $superfecta->getDebug() . "</strong>");
        $superfecta->outn("<strong>The Original Number: </strong>" . $trunk_info['callerid']);
        $superfecta->outn("<strong>The Scheme: </strong>" . $superfecta->scheme_name);
        $superfecta->outn("<strong>Scheme Type: </strong>" . $superfecta->type . "FECTA");
        $superfecta->outn("<strong>SPAM Destination: </strong>" . ($scheme_param['spam_destination'] ?? ''));
        $superfecta->out("<strong>is CLI: </strong>");
        $superfecta->outn($cli ? 'true' : 'false');
        $start_time_whole = $superfecta->mctime_float();
        $end_time_whole = 0;
        $superfecta->outn("<strong>Debugging Enabled, will not stop after first result.</strong>");
        $superfecta->outn("<strong>Scheme Variables:</strong><pre>" . print_r($superfecta->scheme_param, TRUE) . "</pre>");
        $superfecta->outn("<strong>Trunk Variables:</strong><pre>" . print_r($trunk_info, TRUE) . "</pre>");
        $superfecta->debug_log[] = "[". time()."][0] Trunk Values:".print_r($trunk_info, TRUE);
    } elseif ($superfecta->is_master()) {
        $superfecta->debug_log[] = "[". time()."][0] Trunk Values:".print_r($trunk_info, TRUE);
    }
    
    //Quita +1 o +2 o etc....
    $trunk_info['callerid'] = preg_replace('/^\+[1-9]/', '', $trunk_info['callerid']);
    
    $superfecta->set_CurlTimeout($scheme_param['Curl_Timeout']);

    $run_this_scheme = true;

    //Solo queremos ejecutar todo esto si es un multifecta padre o el código original (single-fecta); no hace falta ejecutarlo para cada hijo
    if ($superfecta->is_master()) {
        // Determina si este es el DID correcto, si este esquema está limitado a un DID.
        $rule_match = $superfecta->match_pattern_all((isset($scheme_param['DID'])) ? $scheme_param['DID'] : '', $trunk_info['did']);
        if ($rule_match['number']) {
            $superfecta->outn("Matched DID Rule: '" . $rule_match['pattern'] . "' with '" . $rule_match['number'] . "'");
        } elseif ($rule_match['status']) {
            $superfecta->outn("No matching DID rules.");
            $run_this_scheme = false;
        }

        // Determina si el CID coincide con algún patrón definido para este esquema
        $rule_match = $superfecta->match_pattern_all((isset($scheme_param['CID_rules'])) ? $scheme_param['CID_rules'] : '', $trunk_info['callerid']);
        if ($rule_match['number'] && $run_this_scheme) {
            $superfecta->outn("Matched CID Rule: '" . $rule_match['pattern'] . "' with '" . $rule_match['number'] . "'");
            $trunk_info['callerid'] = $rule_match['number'];
        } elseif ($rule_match['status'] && $run_this_scheme) {
            $superfecta->outn("No matching CID rules.");
            $run_this_scheme = false;
        }

        //si la búsqueda de prefijo está habilitada, la busca y trunca el resultado a 10 caracteres
        ///Limpiar esto: establecer valores NULL en lugar de vacíos y luego no verificar ''
        $superfecta->set_Prefix('');
        if ((isset($scheme_param['Prefix_URL'])) && (trim($scheme_param['Prefix_URL']) != '')) {
            $start_time = $superfecta->mctime_float();

            $superfecta->set_Prefix($superfecta->get_url_contents(str_replace("[thenumber]", $trunk_info['callerid'], $scheme_param['Prefix_URL'])));

            $superfecta->outn("Prefix Url defined ...");
            if ($superfecta->prefix != '') {
                $superfecta->outn("returned: " . $superfecta->get_Prefix());
            } else {
                $superfecta->outn("result was empty");
            }
            $superfecta->outn("result <img src='images/scrollup.gif'> took " . number_format((mctime_float() - $start_time), 4) . " seconds.");
        }

        $superfecta->set_TrunkInfo($trunk_info);
        if ($run_this_scheme) {
            if (!$cli) {
                $callerid = $superfecta->web_debug();
            } else {
                $callerid = $superfecta->get_results();
            }

            if (!empty($callerid)) {
                //$first_caller_id = _utf8_decode($first_caller_id);
                $callerid = trim(strip_tags($callerid));
                if ($superfecta->isCharSetIA5()) {
                    $callerid = $superfecta->stripAccents($callerid);
                }
                //¿Por qué?
                $callerid = preg_replace("/[\";']/", "", $callerid);
                //limita el caller id a los primeros 60 caracteres
                $callerid = substr($callerid, 0, 60);
            }

            //Envía el resultado a los post procesadores de cada módulo
            $superfecta->send_results($callerid);

            //Establece el texto de Spam
            $spam_text = ($superfecta->isSpam()) ? $scheme_param['SPAM_Text'] : '';

            //Establece el destino de Spam
            $spam_dest = (!empty($scheme_param['spam_interceptor']) && ($scheme_param['spam_interceptor'] == 'Y')) ? $scheme_param['spam_destination'] : '';
            $spam_dest = ($superfecta->get_SpamCount() >= ($scheme_param['SPAM_threshold'] ?? null)) ? $spam_dest : '';

            //Envía los datos finales
            if (!$superfecta->isDebug()) {
                if ($cli) {
                    if ($callerid != '') {
                        $final_data['cid'] = $spam_text . " " . $superfecta->get_Prefix() . $callerid;
                        $final_data['destination'] = $spam_dest;
                        $final_data['success'] = TRUE;
                        echo base64_encode(serialize($final_data));
                        if(!empty($superfecta->debug_log)) {
                            file_put_contents(dirname(dirname(__FILE__))."/logs/debug-log-".time(), implode("\n", $superfecta->debug_log));
                        }
                        //Esto nos saca del bucle para no recibir varios resultados devueltos como: AndrewNAGY,ANDREWAndrewWIRELESS CALLER
                        break;
                    }
                } else {
                    //Seguimos en modo web, solo que no queremos que se muestre basura. Así que mostremos solo el esquema
                    $superfecta->outn($scheme_name . ": " . $spam_text . " " . $superfecta->get_Prefix() . $callerid);
                }
            } else {
                if (!empty($spam_dest)) {
                    $superfecta->outn("<b>SPAM Call sent to:</b> " . $spam_dest);
                }
                $superfecta->out("<b>Returned Result would be: ");
                $callerid = mb_convert_encoding($spam_text . " " . $superfecta->get_Prefix() . $callerid, "UTF-8", "ISO-8859-1");
                $superfecta->outn($callerid);
                $end_time_whole = ($end_time_whole == 0) ? $superfecta->mctime_float() : $end_time_whole;
                $superfecta->outn("result <img src='images/scrollup.gif'> took " . number_format(($end_time_whole - $start_time_whole), 4) . " seconds.</b>");
                $superfecta->outn("<hr>");
            }
            
            //Log de depuración
            if(!empty($superfecta->debug_log)) {
				if(!file_exists(dirname(dirname(__FILE__))."/logs")) {
					mkdir(dirname(dirname(__FILE__))."/logs");
				}
                file_put_contents(dirname(dirname(__FILE__))."/logs/debug-log-".time(), implode("\n", $superfecta->debug_log));
            }
        }
    } elseif (($superfecta->type == 'MULTI') && ($superfecta->multi_type == 'CHILD')) {
        if (!$cli) {
            $callerid = $superfecta->web_debug();
        } else {
            $callerid = $superfecta->get_results();
        }
    }
	//limpieza
	if(file_exists(dirname(dirname(__FILE__))."/logs")) {
		$files = glob(dirname(dirname(__FILE__))."/logs/*"); // obtiene todos los nombres de archivo
		foreach($files as $file){ // itera los archivos
		  if(is_file($file))
		    unlink($file); // elimina el archivo
		}
	}
	if(file_exists(dirname(dirname(__FILE__)).'/log')) {
		unlink(dirname(dirname(__FILE__)).'/log');
	}
}

function FnDeprecated($fnName) {
    die("<strong>Error - </strong>Function <strong>{$fnName}</strong> is deprecated.");
}

function cisf_find_area($area_array, $full_number) {
    FnDeprecated(__FUNCTION__);
}

function cisf_url_encode_array($arr) {
    FnDeprecated(__FUNCTION__);
}

function get_url_contents($url, $post_data=false, $referrer=false, $cookie_file=false, $useragent=false) {
    FnDeprecated(__FUNCTION__);
}

function mctime_float() {
    FnDeprecated(__FUNCTION__);
}

function match_pattern_all($array, $number) {
    FnDeprecated(__FUNCTION__);
}

function match_pattern($pattern, $number) {
    FnDeprecated(__FUNCTION__);
}

function stripAccents($string) {
    FnDeprecated(__FUNCTION__);
}

function isutf8($string) {
    FnDeprecated(__FUNCTION__);
}

function _utf8_decode($string) {
    FnDeprecated(__FUNCTION__);
}
