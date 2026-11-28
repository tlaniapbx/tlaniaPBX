<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Helpers de host/DSN de base de datos compartidos por libraries/db_connect.php
 * (AMPDB, cargado antes de que bootstrap.php analice amportal.conf), bootstrap.php ($cdrdb),
 * backup/bin/restore.php y el módulo cdr. Solo definiciones de funciones, seguro para
 * require_once desde cualquier lugar.
 */

if (!function_exists('tlaniapbx_db_host_dsn')) {
    /**
     * Divide un ajuste de host de base de datos (CDRDBHOST, AMPDBHOST) en claves DSN
     * en array de PEAR DB. Formas aceptadas, como la forma DSN en
     * cadena que analizaba PEAR DB: "unix(/path/to/socket)", "[ipv6]:port", "[ipv6]", "host:port" y un host simple
     * (una dirección IPv6 sin corchetes es un host simple). Un puerto encontrado en el
     * valor se devuelve como int; los llamadores dejan que un ajuste de
     * puerto explícito lo anule.
     */
    function tlaniapbx_db_host_dsn($host) {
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

if (!function_exists('tlaniapbx_cdrdb_dsn')) {
    /**
     * DSN en array de PEAR DB para la base de datos CDR ($cdrdb): cada
     * ajuste CDRDB* recurre a su equivalente AMPDB*; un CDRDBPORT explícito gana sobre un puerto
     * dado en el valor del host.
     */
    function tlaniapbx_cdrdb_dsn($amp_conf) {
        $dsn = array(
            'phptype'  => !empty($amp_conf['CDRDBTYPE']) ? $amp_conf['CDRDBTYPE'] : $amp_conf['AMPDBENGINE'],
            'hostspec' => !empty($amp_conf['CDRDBHOST']) ? $amp_conf['CDRDBHOST'] : $amp_conf['AMPDBHOST'],
            'username' => !empty($amp_conf['CDRDBUSER']) ? $amp_conf['CDRDBUSER'] : $amp_conf['AMPDBUSER'],
            'password' => !empty($amp_conf['CDRDBPASS']) ? $amp_conf['CDRDBPASS'] : $amp_conf['AMPDBPASS'],
            'port'     => !empty($amp_conf['CDRDBPORT']) ? $amp_conf['CDRDBPORT'] : '3306',
            'database' => !empty($amp_conf['CDRDBNAME']) ? $amp_conf['CDRDBNAME'] : 'asteriskcdrdb',
        );
        // Solo se incluye el driver mysqli de PEAR DB; "mysql" (el valor habitual
        // de CDRDBTYPE / AMPDBENGINE) nombra un driver que no existe.
        if ($dsn['phptype'] == 'mysql') {
            $dsn['phptype'] = 'mysqli';
        }
        $dsn = array_merge($dsn, tlaniapbx_db_host_dsn($dsn['hostspec']));
        if (!empty($amp_conf['CDRDBPORT'])) {
            $dsn['port'] = $amp_conf['CDRDBPORT'];
        }
        return $dsn;
    }
}
