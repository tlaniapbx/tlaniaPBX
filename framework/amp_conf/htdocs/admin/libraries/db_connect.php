<?php

// PEAR DB 1.12.3 is vendored in libraries/pear (no distribution packages it
// on EL10); PEAR.php itself comes from php-pear. Prepend the vendored copy so
// it wins over any system DB.php, also for code that later does
// require_once('DB.php').
$issabelpbx_pear_dir = __DIR__ . '/pear';
if (strpos(get_include_path(), $issabelpbx_pear_dir) === false) {
    set_include_path($issabelpbx_pear_dir . PATH_SEPARATOR . get_include_path());
}
unset($issabelpbx_pear_dir);
require_once('DB.php');
require_once(__DIR__ . '/issabelpbx_DB.php');

switch ($amp_conf['AMPDBENGINE']) {
    case "pgsql":
        die_issabelpbx("pgsql support is deprecated. Please use mysql or mysqli only.");
        break;
    case "mysqli":
    case "mysql":
        /* Array DSN, not "mysqli://user:pass@host/db": PEAR DB parses the
        string form as a URL, so a password containing @ : / ? or # broke
        the connection. An optional ":port" suffix on AMPDBHOST is still
        honoured, as the string form did. */
        $datasource = array(
            'phptype'  => 'mysqli',
            'username' => $amp_conf['AMPDBUSER'],
            'password' => $amp_conf['AMPDBPASS'],
            'hostspec' => $amp_conf['AMPDBHOST'],
            'database' => $amp_conf['AMPDBNAME'],
        );
        if (preg_match('/^([^:]+):(\d+)$/', (string)$datasource['hostspec'], $issabelpbx_host)) {
            $datasource['hostspec'] = $issabelpbx_host[1];
            $datasource['port']     = $issabelpbx_host[2];
        }
        unset($issabelpbx_host);
        $db = issabelpbx_DB::connect($datasource); // attempt connection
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

        /* on centos this extension is not loaded by default */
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

// if connection failed show error
// don't worry about this for now, we get to it in the errors section
if(DB::isError($db)) {
    die_issabelpbx($db->getMessage());
}
