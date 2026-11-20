<?php

// PEAR DB 1.12.3 se incluye vendorizado en libraries/pear (ninguna distribución lo empaqueta en
// EL10); PEAR.php en sí viene de php-pear. Anteponer la copia vendorizada para que
// gane sobre cualquier DB.php del sistema, también para el código
// que luego haga require_once('DB.php').
$issabelpbx_pear_dir = __DIR__ . '/pear';
if (strpos(get_include_path(), $issabelpbx_pear_dir) === false) {
    set_include_path($issabelpbx_pear_dir . PATH_SEPARATOR . get_include_path());
}
unset($issabelpbx_pear_dir);
require_once('DB.php');
require_once(__DIR__ . '/issabelpbx_DB.php');
require_once(__DIR__ . '/db_host_dsn.php');

switch ($amp_conf['AMPDBENGINE']) {
    case "pgsql":
        die_issabelpbx("pgsql support is deprecated. Please use mysql or mysqli only.");
        break;
    case "mysqli":
    case "mysql":
        /* DSN en array, no "mysqli://user:pass@host/db": PEAR DB analiza la forma de
        cadena como una URL, por lo que una contraseña con @ :
        / ? o # rompía la conexión. AMPDBHOST se divide como CDRDBHOST:
        unix(/socket), [ipv6]:port, [ipv6], host:port o un host simple. */
        $datasource = array_merge(array(
            'phptype'  => 'mysqli',
            'username' => $amp_conf['AMPDBUSER'],
            'password' => $amp_conf['AMPDBPASS'],
            'database' => $amp_conf['AMPDBNAME'],
        ), issabelpbx_db_host_dsn($amp_conf['AMPDBHOST']));
        $db = issabelpbx_DB::connect($datasource); // intentar la conexión
        $db->query('SET NAMES utf8mb4');
        //$db->query('SET collation_connection = utf8mb4_unicode_ci');
        break;
    case "sqlite":
        die_issabelpbx("SQLite2 support is deprecated. Please use sqlite3 only.");
        break;
    case "rqlite":
	    $datasource = "rqlite:///localhost:4001";
	    $db = issabelpbx_DB::connect($datasource,array());
		    break;
    case "sqlite3":

        /* en centos esta extensión no se carga por defecto */
        if (! extension_loaded('sqlite3') && ! extension_loaded('SQLITE3'))
            die_issabelpbx('sqlite3.so extension must be loaded to run with sqlite3');

        if (! @require_once('DB/sqlite3.php') )
        {
            die_issabelpbx("Your PHP installation has no PEAR/SQLite3 support. Please install php-sqlite3 and php-pear.");
        }

        $datasource = "sqlite3:///" . $amp_conf['AMPDBFILE'] . "?mode=0666";
                $options = array(
                          'debug'       => 4,
                    'portability' => DB_PORTABILITY_NUMROWS
        );
        $db = issabelpbx_DB::connect($datasource, $options);
        break;

    default:
        die_issabelpbx( "Unknown SQL engine: [" . $amp_conf['AMPDBENGINE'] . "]");
}

// si la conexión falla, mostrar el
// error; no preocuparse por esto por ahora, lo vemos en la sección de errores
if(DB::isError($db)) {
    die_issabelpbx($db->getMessage());
}
