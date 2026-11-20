<?php

class issabelpbx_db extends DB {
    static function &connect($dsn, $options = array())
    {
        $dsninfo = DB::parseDSN($dsn);
        $type = $dsninfo['phptype'];

        if($type=="mysqli") {
            mysqli_report(MYSQLI_REPORT_OFF);
        }

        if (!is_array($options)) {
            /*
             * Por compatibilidad hacia atrás. $options solía ser booleano,
             * indicando si la conexión debía ser persistente.
             */
            $options = array('persistent' => $options);
        }

        if (isset($options['debug']) && $options['debug'] >= 2) {
            // exponer los errores de php con un nivel de depuración suficiente
            include_once "DB/{$type}.php";
        } else {
            @include_once "DB/{$type}.php";
        }

        $classname = "DB_{$type}";
        if (!class_exists($classname)) {
            // $dsn puede ser un array; nunca mostrar la contraseña
            $tmp = PEAR::raiseError(null, DB_ERROR_NOT_FOUND, null, null,
                                    "Unable to include the DB/{$type}.php"
                                    . " file for '"
                                    . DB::getDSNString($dsn, true) . "'",
                                    'DB_Error', true);
            return $tmp;
        }

        include(dirname(__FILE__).'/issabelpbx_DB_extends.php');

        $classname = class_exists('issabelpbx_'.$classname) ? 'issabelpbx_'.$classname : $classname;
        @$obj = new $classname;

        foreach ($options as $option => $value) {
            $test = $obj->setOption($option, $value);
            if (DB::isError($test)) {
                return $test;
            }
        }

        $err = $obj->connect($dsninfo, $obj->getOption('persistent'));
        if (DB::isError($err)) {
            // tampoco agregar nunca la contraseña de un DSN en cadena al error
            $err->addUserInfo(DB::getDSNString($dsn, true));
            return $err;
        }

        return $obj;
    }
}
