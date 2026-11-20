<?php
define("LOCAL_PATH", str_replace("includes","",dirname(__FILE__)));
global $amp_conf;

if(!isset($amp_conf) OR empty($amp_conf)) {
    if(file_exists("/etc/issabelpbx.conf")) {
            //Esto es IssabelPBX 2.9+
            $bootstrap_settings['issabelpbx_auth'] = false;
            require_once("/etc/issabelpbx.conf");
    } elseif(file_exists("/etc/asterisk/issabelpbx.conf")) {
            //Esto es IssabelPBX 2.9+
            $bootstrap_settings['issabelpbx_auth'] = false;
            require_once("/etc/asterisk/issabelpbx.conf");
    } else {
            //Esto es > IssabelPBX 2.8
            $functions_location = str_replace("modules/superfecta/includes", "", dirname(__FILE__))."functions.inc.php";
            require_once($functions_location);
            // PEAR DB viene incluido en admin/libraries/pear (ver libraries/db_connect.php)
            $pear_location = str_replace("modules/superfecta/includes", "", dirname(__FILE__))."libraries/pear";
            if (strpos(get_include_path(), $pear_location) === false) {
                set_include_path($pear_location . PATH_SEPARATOR . get_include_path());
            }
            require_once 'DB.php';
            define("AMP_CONF", "/etc/amportal.conf");
            $amp_conf = parse_amportal_conf(AMP_CONF);
            if(count($amp_conf) == 0) {
                    fatal("FAILED");
            }
            $dsn = array(
                'phptype'  => 'mysqli', // solo se incluye el driver mysqli
                'username' => $amp_conf['AMPDBUSER'],
                'password' => $amp_conf['AMPDBPASS'],
                'hostspec' => $amp_conf['AMPDBHOST'],
                'database' => $amp_conf['AMPDBNAME'],
            );
            $options = array();
            $db = DB::connect($dsn, $options);
            if(PEAR::isError($db)){
                    die($db->getMessage());
            }

            //se conecta al asterisk manager
            // La librería propia del framework: un find recursivo también encuentra copias obsoletas
            // (p. ej. modules/framework/amp_conf/...) y devolvía la última coincidencia.
            $phpasman_location = rtrim($amp_conf['AMPWEBROOT'], '/').'/admin/libraries/php-asmanager.php';
            if (file_exists($phpasman_location)) {

                if (!class_exists('AGI_AsteriskManager')) {
                    require_once($phpasman_location);
                }
                $astman = new AGI_AsteriskManager();

                // intenta conectarse al proxy del asterisk manager
                if (empty($amp_conf["ASTMANAGERPROXYPORT"]) || !$res = $astman->connect("127.0.0.1:" . $amp_conf["ASTMANAGERPROXYPORT"], $amp_conf["AMPMGRUSER"], $amp_conf["AMPMGRPASS"], 'off')) {
                    // intenta conectarse directamente a asterisk, si no hay proxy o si el proxy falló
                    if (!$res = $astman->connect("127.0.0.1:" . $amp_conf["ASTMANAGERPORT"], $amp_conf["AMPMGRUSER"], $amp_conf["AMPMGRPASS"], 'off')) {
                        // no se pudo conectar en absoluto
                        die('Could Not Connect to Asterisk Manager!');
                    }
                }
            } else {
                die('Could Not Load php-asmanager.php!');
            }
    
    }
} else {
    global $db,$amp_conf,$astman;
    
    if (!is_object($astman)) {
        // La librería propia del framework: un find recursivo también encuentra copias obsoletas
        // (p. ej. modules/framework/amp_conf/...) y devolvía la última coincidencia.
        $phpasman_location = rtrim($amp_conf['AMPWEBROOT'], '/').'/admin/libraries/php-asmanager.php';
        if (file_exists($phpasman_location)) {
            if (!class_exists('AGI_AsteriskManager')) {
                require_once($phpasman_location);
            }
            $astman = new AGI_AsteriskManager();

            // intenta conectarse al proxy del asterisk manager
            if (empty($amp_conf["ASTMANAGERPROXYPORT"]) || !$res = $astman->connect("127.0.0.1:" . $amp_conf["ASTMANAGERPROXYPORT"], $amp_conf["AMPMGRUSER"], $amp_conf["AMPMGRPASS"], 'off')) {
                // intenta conectarse directamente a asterisk, si no hay proxy o si el proxy falló
                if (!$res = $astman->connect("127.0.0.1:" . $amp_conf["ASTMANAGERPORT"], $amp_conf["AMPMGRUSER"], $amp_conf["AMPMGRPASS"], 'off')) {
                    // no se pudo conectar en absoluto
                    die('Could Not Connect to Asterisk Manager!');
                }
            }
        } else {
            die('Could Not Load php-asmanager.php!');
        }
    }
}
