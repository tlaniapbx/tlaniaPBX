<?php
/*
 * Database host/DSN helpers shared by libraries/db_connect.php (AMPDB, loaded
 * before bootstrap.php has parsed amportal.conf), bootstrap.php ($cdrdb),
 * backup/bin/restore.php and the cdr module. Function definitions only, safe
 * to require_once from anywhere.
 */

if (!function_exists('issabelpbx_db_host_dsn')) {
    /**
     * Split a database host setting (CDRDBHOST, AMPDBHOST) into PEAR DB array
     * DSN keys. Accepted forms, as the string DSN form PEAR DB parsed:
     * "unix(/path/to/socket)", "[ipv6]:port", "[ipv6]", "host:port" and a
     * plain host (an unbracketed IPv6 address is a plain host). A port found
     * in the value is returned as an int; callers let an explicit port
     * setting override it.
     */
    function issabelpbx_db_host_dsn($host) {
        $host = (string) $host;
        if (preg_match('/^unix\((.+)\)$/', $host, $m)) {
            return array('protocol' => 'unix', 'hostspec' => 'localhost', 'socket' => $m[1]);
        }
        if (preg_match('/^\[([^\]]+)\](?::(\d+))?$/', $host, $m)) {
            $dsn = array('hostspec' => $m[1]);
            if (isset($m[2]) && $m[2] !== '') {
                $dsn['port'] = (int) $m[2];
            }
            return $dsn;
        }
        if (preg_match('/^([^:]+):(\d+)$/', $host, $m)) {
            return array('hostspec' => $m[1], 'port' => (int) $m[2]);
        }
        return array('hostspec' => $host);
    }
}

if (!function_exists('issabelpbx_cdrdb_dsn')) {
    /**
     * PEAR DB array DSN for the CDR database ($cdrdb): each CDRDB* setting
     * falls back to its AMPDB* counterpart; an explicit CDRDBPORT wins over a
     * port given in the host value.
     */
    function issabelpbx_cdrdb_dsn($amp_conf) {
        $dsn = array(
            'phptype'  => !empty($amp_conf['CDRDBTYPE']) ? $amp_conf['CDRDBTYPE'] : $amp_conf['AMPDBENGINE'],
            'hostspec' => !empty($amp_conf['CDRDBHOST']) ? $amp_conf['CDRDBHOST'] : $amp_conf['AMPDBHOST'],
            'username' => !empty($amp_conf['CDRDBUSER']) ? $amp_conf['CDRDBUSER'] : $amp_conf['AMPDBUSER'],
            'password' => !empty($amp_conf['CDRDBPASS']) ? $amp_conf['CDRDBPASS'] : $amp_conf['AMPDBPASS'],
            'port'     => !empty($amp_conf['CDRDBPORT']) ? $amp_conf['CDRDBPORT'] : '3306',
            'database' => !empty($amp_conf['CDRDBNAME']) ? $amp_conf['CDRDBNAME'] : 'asteriskcdrdb',
        );
        // Only the mysqli PEAR DB driver is shipped; "mysql" (the usual CDRDBTYPE /
        // AMPDBENGINE value) names a driver that does not exist.
        if ($dsn['phptype'] == 'mysql') {
            $dsn['phptype'] = 'mysqli';
        }
        $dsn = array_merge($dsn, issabelpbx_db_host_dsn($dsn['hostspec']));
        if (!empty($amp_conf['CDRDBPORT'])) {
            $dsn['port'] = $amp_conf['CDRDBPORT'];
        }
        return $dsn;
    }
}
