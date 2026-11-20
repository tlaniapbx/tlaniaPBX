<?php

/***********************************************************************************************************
                                       Funciones de módulos
************************************************************************************************************/

/** Obtener el último archivo module.xml para esta versión de IssabelPBX. Se guarda
 * en caché en la base de datos durante
 * 5 minutos. Si se especifica $module, solo devuelve los datos de ese módulo.
 * Si el módulo no se encuentra (o no hay ninguno disponible por la razón
 * que sea), se devuelve null.
 *
 * Establece la variable global $module_getonlinexml_error en true si ocurrió un error al obtener el
 * módulo del repositorio, en false si no ocurrió ningún error, o en null si no
 * se consultó el repositorio. Tenga en cuenta que esto puede cambiar en el futuro si
 * decidimos que hace falta devolver más códigos de error, pero mientras sea un valor cero
 * de php (false, null, 0, etc.) significa que no ocurrió ningún error.
 */
function module_getonlinexml($module = false, $override_xml = false, &$sec_array=false) {
    global $amp_conf, $db, $module_getonlinexml_error;  // bueno, sí, esto es malo, pero no hay otra buena forma de hacerlo sin romper la compatibilidad hacia atrás
    $module_getonlinexml_error = null;
    $got_new = false;
    $skip_cache = false;

    $result = sql("SELECT * FROM module_xml WHERE id = 'xml'",'getRow',DB_FETCHMODE_ASSOC);
    $data = $result['data'];

    // Comprobar si el xml de módulos en caché es del mismo repositorio que se solicita; si
    // no, lo obtenemos de todos modos
    //
    $repo_url = ($override_xml === false) ? $amp_conf['MODULE_REPO'] : $override_xml;
    $result2 = sql("SELECT * FROM module_xml WHERE id = 'module_repo'",'getRow',DB_FETCHMODE_ASSOC);
    $last_repo = $result2['data'];
    if ($last_repo !== $repo_url) {
        sql("DELETE FROM module_xml WHERE id = 'module_repo'");
        $data4sql = $db->escapeSimple($repo_url);
        sql("INSERT INTO module_xml (id,time,data) VALUES ('module_repo',".time().",'".$data4sql."')");
        $skip_cache = true;
    }

    // si la época en la bd tiene más de 2 horas, o el xml tiene menos de 100 bytes, volver a obtener el
    // xml. Cambiado a 5 minutos mientras no esté en release. Volver a cambiarlo en la versión publicada.
    //
    // se usa para depuración, el tiempo en 0 para que siempre continúe
    $skip_cache |= $amp_conf['MODULEADMIN_SKIP_CACHE'];
    $version = getversion();
    // necesitamos conocer la versión mayor de issabelpbx en ejecución (p. ej. 2.1.2 es 2.1)
    preg_match('/(\d+\.\d+)/',$version,$matches);
    $base_version = $matches[1];
    if((time() - $result['time']) > 300 || $skip_cache || strlen($data) < 100 ) {
        if ($override_xml) {
            $fn = $override_xml."/modules-" . $base_version . ".xml";
        } else {
            // Pasamos true para agregar opciones que se adapten a necesidades futuras, como las versiones de php, para obtener tarballs correctamente procesados con
            // zend de la misma versión para los módulos que usan zend.
            //
            $fn = generate_module_repo_url("/modules-" . $base_version . ".xml", true);
            // echo "(From default)"; //debug
        }
        //$fn = "/usr/src/issabelpbx-modules/modules.xml";


        $data = file_get_contents_url($fn);
        $module_getonlinexml_error = ($data === false)?true:false;


        $old_xml = array();
        $got_new = false;
        if (!empty($data)) {
            // Comparar la descarga con nuestro XML actual para ver si algo cambió, para el sistema de notificaciones.
            //
            $sql = "SELECT data FROM module_xml WHERE id = 'xml'";
            $old_xml = sql($sql, "getOne");
            $got_new = true;
            // eliminar el xml antiguo
            sql("DELETE FROM module_xml WHERE id = 'xml'");
            // actualizar la bd con el xml nuevo
            $data4sql = $db->escapeSimple($data);
            sql("INSERT INTO module_xml (id,time,data) VALUES ('xml',".time().",'".$data4sql."')");
        }
    }

    if (empty($data)) {
        // sin datos, probablemente no se pudo conectar en línea y no hay nada en caché
        return null;
    }

    $parser = new xml2ModuleArray($data);
    $xmlarray = $parser->parseAdvanced($data);

    if ($got_new) {
        module_update_notifications($old_xml, $xmlarray, ($old_xml == $data));
    }

    if (is_array($sec_array) && !empty($xmlarray['xml']['security'])) {
        foreach ($xmlarray['xml']['security']['issue'] as $issue) {
            $sec_array[$issue['id']] = $issue;
        }
    }

    $exposures = module_get_security($xmlarray, $base_version);
    module_update_security_notifications($exposures);

    if (isset($xmlarray['xml']['module'])) {

        if ($module != false) {
            foreach ($xmlarray['xml']['module'] as $mod) {
                if ($module == $mod['rawname']) {
                    return $mod;
                }
            }
            return null;
        } else {
            $modules = array();
            foreach ($xmlarray['xml']['module'] as $mod) {
                $modules[$mod['rawname']] = $mod;
                if (isset($exposures[$mod['rawname']])) {
                    $modules[$mod['rawname']]['vulnerabilities'] = $exposures[$mod['rawname']];
                }
            }
            return $modules;
        }
    }
    return null;
}

/** Devolver cualquier vulnerabilidad de seguridad existente en los módulos instalados actualmente, si está
 * presente en el xmlarray
 *
 * @param array el array xml analizado que contiene la información de seguridad
 * @param string la versión base actual de issabelpbx si ya está disponible, o dejarla fuera
 * @return array un array de módulos vulnerables junto con algunos datos de la vulnerabilidad
 */
function module_get_security($xmlarray, $base_version=null) {

    if ($base_version === null) {
        $version = getversion();
        // necesitamos conocer la versión mayor de issabelpbx en ejecución (p. ej. 2.1.2 es 2.1)
        preg_match('/(\d+\.\d+)/',$version,$matches);
        $base_version = $matches[1];
    }

    if (!empty($xmlarray['xml']['security'])) {
        $exposures = array();
        $modinfo = module_getinfo();

        // comprobar cada vulnerabilidad listada para ver si hay módulos vulnerables en esta versión
        //
        foreach ($xmlarray['xml']['security']['issue'] as $sinfo) {
            $vul = $sinfo['id'];
            if (!empty($sinfo['versions']['v' . $base_version])) {
                // Si esta versión tiene vulnerabilidades, comprobar cada módulo vulnerable para ver si tenemos alguno
                if (strtolower($sinfo['versions']['v' . $base_version]['vulnerable']) == 'yes' &&
                    !empty($sinfo['versions']['v' . $base_version]['fixes']))
                    foreach ($sinfo['versions']['v' . $base_version]['fixes'] as $rmod => $mver) {
                        $rmod = trim($rmod);
                        $mver = trim($mver);
                        // Si tenemos $rmod en nuestro sistema, comprobaremos si es una versión vulnerable
                        //
                        if (!empty($modinfo[trim($rmod)])) {
                            $thisver = isset($modinfo[$rmod]['dbversion']) ? $modinfo[$rmod]['dbversion'] : $modinfo[$rmod]['version'];
                            if (version_compare_issabel($thisver, $mver, 'lt')) {
                                if (!isset($exposures[$rmod])) {
                                    // Primera exposición que vemos que afecta a este módulo, así que se guarda en el hash
                                    //
                                    $exposures[$rmod] = array('vul' => array($vul), 'minver' => $mver, 'curver' => $thisver);
                                } else {
                                    // Ya sabemos que este módulo es susceptible, así que comprobar si hace falta una versión superior a la
                                    // ya registrada para asegurar este módulo
                                    //
                                    $exposures[$rmod]['vul'][] = $vul;
                                    if (version_compare_issabel($mver, $exposures[$rmod]['minver'], 'gt')) {
                                        $exposures[$rmod]['minver'] = $mver;
                                    }
                                }
                            }
                        }
                    }
            }
        }
        return $exposures;
    }
}


/**  Determina si hay actualizaciones que aún no conocemos y las publica en
 *   el servidor de notificaciones.
 *
 */
function module_update_notifications(&$old_xml, &$xmlarray, $passive) {
    global $db;

    $notifications =& notifications::create($db);

    $reset_value = $passive ? 'PASSIVE' : false;
    $old_parser = new xml2ModuleArray($old_xml);
    $old_xmlarray = $old_parser->parseAdvanced($old_xml);

    $new_modules = array();
    if (count($xmlarray)) {
        foreach ($xmlarray['xml']['module'] as $mod) {
            $new_modules[$mod['rawname']] = $mod;
        }
    }
    $old_modules = array();
    if (count($old_xmlarray)) {
        foreach ($old_xmlarray['xml']['module'] as $mod) {
            $old_modules[$mod['rawname']] = $mod;
        }
    }

    // Si las claves (rawnames) son diferentes, hay módulos nuevos; crear una notificación. La primera
    // vez, si el xml está vacío, omitir la notificación
    if(count($old_modules)>0) {
        $diff_modules = array_diff_key($new_modules, $old_modules);
        $cnt = count($diff_modules);
        if ($cnt) {
            $active_repos = module_get_active_repos();
            $extext = __("The following new modules are available for download. Click delete icon on the right to remove this notice.")."<br />";
            foreach ($diff_modules as $modname=>$nada) {
                $mod = $new_modules[$modname];
                if (!isset($mod['repo'])) { $mod['repo']='unset'; }
                // Si es un módulo nuevo en un repositorio que no nos interesa, no enviar una notificación.
                if (isset($active_repos[$mod['repo']]) && $active_repos[$mod['repo']]) {
                    $extext .= $mod['rawname']." (".$mod['version'].")<br />";
                } else {
                    $cnt--;
                }
            }
            if ($cnt) {
                $notifications->add_notice('issabelpbx', 'NEWMODS', sprintf(__('%s New modules are available'),$cnt), $extext, '', $reset_value, true);
            }
        }
    }

    // Ahora comprobar si alguno de los módulos instalados necesita actualización
    //
    module_upgrade_notifications($new_modules, $reset_value);
}

/** Comparar los módulos instalados (habilitados o deshabilitados) con el xml para generar o
 *  actualizar la tabla de notificaciones de qué módulos tienen actualizaciones disponibles. Si la
 *  lista está vacía, eliminar la notificación.
 */
function module_upgrade_notifications(&$new_modules, $passive_value) {
    global $db;
    $notifications =& notifications::create($db);

    $installed_status = array(MODULE_STATUS_ENABLED, MODULE_STATUS_DISABLED);
    $modules_local = module_getinfo(false, $installed_status);

    $modules_upgradable = array();
    foreach (array_keys($modules_local) as $name) {
        if (isset($new_modules[$name])) {
            if (version_compare_issabel($modules_local[$name]['version'], $new_modules[$name]['version']) < 0) {
                $modules_upgradable[] = array(
                    'name' => $name,
                    'local_version' => $modules_local[$name]['version'],
                    'online_version' => $new_modules[$name]['version'],
                );
            }
        }
    }
    $cnt = count($modules_upgradable);
    if ($cnt) {
        if ($cnt == 1) {
            $text = __("There is 1 module available for online upgrade");
        } else {
            $text = sprintf(__("There are %s modules available for online upgrades"),$cnt);
        }
        $extext = "";
        foreach ($modules_upgradable as $mod) {
            $extext .= sprintf(__("%s (current: %s)"), $mod['name'].' '.$mod['online_version'], $mod['local_version'])."\n";
        }
        $notifications->add_update('issabelpbx', 'NEWUPDATES', $text, $extext, '', $passive_value);
    } else {
        $notifications->delete('issabelpbx', 'NEWUPDATES');
    }
}

/** Actualiza el panel de notificaciones con cualquier módulo vulnerable conocido presente
 * en el sistema. Como son notificaciones de seguridad, si está habilitado
 * se enviarán correos informando de los problemas.
 *
 * @param array array de información de vulnerabilidades devuelto por module_get_security()
 */
function module_update_security_notifications($exposures) {
    global $db;
    $notifications =& notifications::create($db);

    if (!empty($exposures)) {
        $cnt = count($exposures);
        if ($cnt == 1) {
            $text = __("There is 1 module vulnerable to security threats");
        } else {
            $text = sprintf(__("There are %s modules vulnerable to security threats"), $cnt);
        }
        $extext = "";
        foreach($exposures as $m => $vinfo) {
            $extext .= sprintf(
                __("%s (Cur v. %s) should be upgraded to v. %s to fix security issues: %s\n"),
                $m, $vinfo['curver'], $vinfo['minver'], implode(', ',$vinfo['vul'])
            );
        }
        $notifications->add_security('issabelpbx', 'VULNERABILITIES', $text, $extext, '');
    } else {
        $notifications->delete('issabelpbx', 'VULNERABILITIES');
    }
}

function module_get_active_repos() {
    global $active_repos;
    if (!isset($active_repos) || !$active_repos) {
        $repos_serialized = sql("SELECT `data` FROM `module_xml` WHERE `id` = 'repos_serialized'","getOne");
        if (isset($repos_serialized) && $repos_serialized) {
            $active_repos = unserialize($repos_serialized);
        } else {
            $active_repos = array('standard' => 1);
            module_set_active_repos($active_repos);
        }
        return $active_repos;
    } else {
        return $active_repos;
    }
}

function module_set_active_repos($repos) {
    global $active_repos;
    global $db;
    $active_repos = $repos;
    $repos_serialized = $db->escapeSimple(serialize($repos));
    sql("REPLACE INTO `module_xml` (`id`, `time`, `data`) VALUES ('repos_serialized', '".time()."','".$repos_serialized."')");
}

/** Recorre el directorio de módulos y la base de datos de módulos y devuelve toda la información
 * disponible sobre uno o todos los módulos
 * @param string (opcional) El nombre del módulo a consultar, o false para todos los módulos
 * @param mixed (opcional) Los estados a mostrar, usando las constantes MODULE_STATUS_*. Puede ser
 *                un valor o un array de valores.
 */
function module_getinfo($module = false, $status = false, $forceload = false) {

    global $amp_conf, $db;
    $modules = array();

    if ($module) {
        // obtener información de un solo módulo
        $xml = _module_readxml($module);
        if (!is_null($xml)) {
            $modules[$module] = $xml;
            // si el estado es cualquier otro, se actualizará más abajo al leer la bd
            $modules[$module]['status'] = MODULE_STATUS_NOTINSTALLED;
        }

        // consulta para obtener solo este
        $sql = 'SELECT * FROM modules WHERE modulename = "'.$module.'"';
    } else {
        // crear la modulelist para que sea estática y no haga falta recrearla
        // en llamadas posteriores
        //
        $modulelist =& modulelist::create($db);
        if ($forceload) {
            $modulelist->invalidate();
        }
        if (!$modulelist->is_loaded()) {
            // inicializar la lista con el módulo "builtin"
            $module_list = array('builtin');

            // leer el directorio de módulos para obtener los nombres de los módulos
            $dir = opendir($amp_conf['AMPWEBROOT'].'/admin/modules');
            while ($file = readdir($dir)) {
                if (($file != ".") && ($file != "..") && ($file != "CVS") &&
                    ($file != ".svn") && ($file != "_cache") &&
                    is_dir($amp_conf['AMPWEBROOT'].'/admin/modules/'.$file)) {
                        $module_list[] = $file;
                    }
            }

            // leer el xml de cada uno
            foreach ($module_list as $file) {
                $xml = _module_readxml($file);
                if (!is_null($xml)) {
                    $modules[$file] = $xml;
                    // si el estado es cualquier otro, se actualizará más abajo al leer la bd
                    $modules[$file]['status'] = MODULE_STATUS_NOTINSTALLED;
                    // Creo que esta es la fuente de leer cada módulo desde un archivo. Se asume que todos los módulos
                    // del repositorio en línea siempre tendrán un repositorio definido, pero los locales pueden no tenerlo, así que hay que
                    // definirlo aquí.

                    //TODO: ¿deberíamos tener una lista maestra de repositorios soportados y validar contra ella, o hacerlo dinámicamente como
                    //      hacemos con otras cosas?
                    if (!isset($modules[$file]['repo']) || !$modules[$file]['repo']) {
                        $modules[$file]['repo'] = 'local';
                    }
                }
            }
            closedir($dir);

            // consulta para obtener todo
            $sql = 'SELECT * FROM modules';
        }
    }
    // determinar detalles de este módulo desde la base de datos;
    // modulename debe coincidir con el nombre del directorio

    if ($module || !$modulelist->is_loaded()) {
        $results = $db->getAll($sql,DB_FETCHMODE_ASSOC);
        if(DB::IsError($results)) {
            die_issabelpbx($sql."<br>\n".$results->getMessage());
        }

        if (is_array($results)) {
            foreach($results as $row) {
                if (isset($modules[ $row['modulename'] ])) {
                    if ($row['enabled'] != 0) {

                        // comprobar si el archivo y las versiones registradas son la
                        // misma versión; version_compare devuelve 0 si no hay diferencia
                        if (version_compare_issabel($row['version'], $modules[ $row['modulename'] ]['version']) == 0) {
                            $modules[ $row['modulename'] ]['status'] = MODULE_STATUS_ENABLED;
                        } else {
                            $modules[ $row['modulename'] ]['status'] = MODULE_STATUS_NEEDUPGRADE;
                        }

                    } else {
                        $modules[ $row['modulename'] ]['status'] = MODULE_STATUS_DISABLED;
                    }
                } else {
                    // no hay directorio para esta entrada de la bd
                    $modules[ $row['modulename'] ]['status'] = MODULE_STATUS_BROKEN;
                    $modules[ $row['modulename'] ]['repo'] = 'broken';
                }
                $modules[ $row['modulename'] ]['dbversion'] = $row['version'];
            }
        }

        // el módulo "builtin" siempre está habilitado
        $modules['builtin']['status'] = MODULE_STATUS_ENABLED;
    }
    if (!$module && !$modulelist->is_loaded()) {
        $modulelist->initialize($modules);
    }

    if ($status === false) {
        if (!$module) {
            return $modulelist->module_array;
        } else {
            return $modules;
        }
    } else {
        if (!$module) {
            $modules =  $modulelist->module_array;
        }
        if (!is_array($status)) {
            // hacer un array de un elemento para poder usar in_array más abajo
            $status = array($status);
        }
        foreach (array_keys($modules) as $name) {
            if (!in_array($modules[$name]['status'], $status)) {
                // no se encontró en el array $status, eliminarlo
                unset($modules[$name]);
            }
        }
        return $modules;
    }
}

/** Comprobar si un módulo cumple las dependencias.
 * @param mixed El nombre del módulo, o el Array de modulexml
 * @return mixed Devuelve true si se cumplen las dependencias, o un
 *                array con una lista de errores legibles si no.
 *                NOTA: debe usar comprobación estricta de tipos (===) para
 *                comprobar true, porque array() == true.
 */
function module_checkdepends($modulename) {

    // comprobar si se nos pasó un array modulexml o una cadena (nombre);
    // asegurar que $modulexml sea el array del módulo y $modulename sea el nombre (como cadena)
    if (is_array($modulename)) {
        $modulexml = $modulename;
        $modulename = $modulename['rawname'];
    } else {
        $modulexml = module_getinfo($modulename);
    }

    $errors = array();

    // manejo especial para engine
    $engine_dependency = false; // si encontramos CUALQUIER dependencia de engine que comprobar
    $engine_matched = false; // si coincidió una dependencia de engine
    $engine_errors = array(); // las cadenas de error para los engines

    if (isset($modulexml['depends'])) {
        foreach ($modulexml['depends'] as $type => $requirements) {
            // si es un solo elemento, convertirlo en array para poder usar el
            // mismo código que para varios elementos; esto es porque si hay <module>a</module><module>b</module> obtendremos array('module' => array('a','b'))
            if (!is_array($requirements)) {
                $requirements = array($requirements);
            }

            foreach ($requirements as $value) {
                switch ($type) {
                case 'version':
                    if (preg_match('/^(lt|le|gt|ge|==|=|eq|!=|ne)?\s*(\d*[beta|alpha|rc|RC]?\d+(\.[^\.]+)*)$/i', $value, $matches)) {
                        // matches[1] = operador, [2] = versión
                        $installed_ver = getversion();
                        $operator = (!empty($matches[1]) ? $matches[1] : 'ge'); // por defecto >=
                        $compare_ver = $matches[2];
                        if (version_compare_issabel($installed_ver, $compare_ver, $operator) ) {
                            // la versión es correcta
                        } else {
                            $errors[] = _module_comparison_error_message('IssabelPBX', $compare_ver, $installed_ver, $operator);
                        }
                    }
                    break;
                case 'phpversion':
                        /* formatos aceptados
                           <depends>
                               <phpversion>5.1.0<phpversion> TRUE: si php es >= 5.1.0
                                 <phpversion>gt 5.1.0<phpversion> TRUE: si php es > 5.1.0
                            </depends>
                         */
                    if (preg_match('/^(lt|le|gt|ge|==|=|eq|!=|ne)?\s*(\d*[beta|alpha|rc|RC]?\d+(\.[^\.]+)*)$/i', $value, $matches)) {
                        // matches[1] = operador, [2] = versión
                        $installed_ver = phpversion();
                        $operator = (!empty($matches[1]) ? $matches[1] : 'ge'); // por defecto >=
                        $compare_ver = $matches[2];
                        if (version_compare($installed_ver, $compare_ver, $operator) ) {
                            // la versión de php es correcta
                        } else {
                            $errors[] = _module_comparison_error_message('PHP', $compare_ver, $installed_ver, $operator);
                        }
                    }
                    break;
                case 'phpcomponent':
                        /* formatos aceptados
                           <depends> <phpcomponent>zlib<phpversion>
                               TRUE: si la extensión zlib está cargada <phpcomponent>zlib 1.2<phpversion> TRUE:
                               si la extensión zlib está cargada y es >= 1.2 <phpcomponent>zlib gt
                                1.2<phpversion> TRUE: si la extensión zlib está cargada y es > 1.2
                           </depends>
                         */
                    $phpcomponents = explode('||',$value);
                    $newerrors = array();
                    foreach($phpcomponents as $value) {
                        if (preg_match('/^([a-z0-9_]+|Zend (Optimizer|Guard Loader))(\s+(lt|le|gt|ge|==|=|eq|!=|ne)?\s*(\d+(\.\d*[beta|alpha|rc|RC]*\d+)+))?$/i', $value, $matches)) {
                            // matches[1] = nombre de la extensión, [3]=operador de comparación, [4] = versión
                            $compare_ver = isset($matches[4]) ? $matches[4] : '';
                            if (extension_loaded($matches[1])) {
                                if (empty($compare_ver)) {
                                    // la extensión está cargada y no se especificó versión
                                } else {
                                    if (($installed_ver = phpversion($matches[1])) != '') {
                                        $operator = (!empty($matches[3]) ? $matches[3] : 'ge'); // por defecto >=
                                        if (version_compare($installed_ver, $compare_ver, $operator) ) {
                                            // la versión es correcta
                                        } else {
                                            $newerrors[] = _module_comparison_error_message("PHP Component ".$matches[1], $compare_ver, $installed_ver, $operator);
                                        }
                                    } else {
                                        $newerrors[] = _module_comparison_error_message("PHP Component ".$matches[1], $compare_ver, "<no version info>", $operator);
                                    }
                                }
                            } else {
                                if ($compare_version == '') {
                                    $newerrors[] = sprintf(__('PHP Component %s is required but missing from you PHP installation.'), $matches[1]);
                                } else {
                                    $newerrors[] = sprintf(__('PHP Component %s version %s is required but missing from you PHP installation.'), $matches[1], $compare_version);
                                }
                            }
                        }
                    }
                    if (count($newerrors) == count($phpcomponents)) {
                        $errors = array_merge($errors,$newerrors);
                    }
                    break;
                case 'module':
                    // Modificar para permitir versiones como 2.3.0beta1.2
                    if (preg_match('/^([a-z0-9_]+)(\s+(lt|le|gt|ge|==|=|eq|!=|ne)?\s*(\d+(\.\d*[beta|alpha|rc|RC]*\d+)+))?$/i', $value, $matches)) {
                        // matches[1] = nombre del módulo, [3]=operador de comparación, [4] = versión
                        $modules = module_getinfo($matches[1]);
                        if (isset($modules[$matches[1]])) {
                            $needed_module = "<strong>".(isset($modules[$matches[1]]['name'])?$modules[$matches[1]]['name']:$matches[1])."</strong>";
                            switch ($modules[$matches[1]]['status'] ) {
                            case MODULE_STATUS_ENABLED:
                                if (!empty($matches[4])) {
                                    // también se comprueba la versión
                                    $installed_ver = $modules[$matches[1]]['dbversion'];
                                    $compare_ver = $matches[4];
                                    $operator = (!empty($matches[3]) ? $matches[3] : 'ge'); // por defecto >=

                                    if (version_compare_issabel($installed_ver, $compare_ver, $operator) ) {
                                        // la versión es correcta
                                    } else {
                                        $errors[] = _module_comparison_error_message($needed_module.' module', $compare_ver, $installed_ver, $operator);
                                    }
                                }
                                break;
                            case MODULE_STATUS_BROKEN:
                                $errors[] = sprintf(__('Module %s is required, but yours is broken. You should reinstall '.
                                    'it and try again.'), $needed_module);
                                break;
                            case MODULE_STATUS_DISABLED:
                                $errors[] = sprintf(__('Module %s is required, but yours is disabled.'), $needed_module);
                                break;
                            case MODULE_STATUS_NEEDUPGRADE:
                                $errors[] = sprintf(__('Module %s is required, but yours is disabled because it needs to '.
                                    'be upgraded. Please upgrade %s first, and then try again.'),
                                $needed_module, $needed_module);
                                break;
                            default:
                            case MODULE_STATUS_NOTINSTALLED:
                                $errors[] = sprintf(__('Module %s is required, yours is not installed.'), $needed_module);
                                break;
                            }
                        } else {
                            $errors[] = sprintf(__('Module %s is required.'), $matches[1]);
                        }
                    }
                    break;
                case 'file': // el archivo existe
                    // reemplazar los %VARIABLES% de amp_conf incrustados en la cadena





                    $file = _module_ampconf_string_replace($value);

                    if (!file_exists( $file )) {
                        $errors[] = sprintf(__('File %s must exist.'), $file);
                    }
                    break;
                case 'engine':
                    /****************************
                     *  NOTA: esta comprobación tiene un manejo especial. Queremos combinar las condiciones con "OR", en lugar
                     *        de "AND" como el resto.
                     */

                    // encontramos al menos un engine, así que marcar que coincidimos con este
                    $engine_dependency = true;

                    if (preg_match('/^([a-z0-9_]+)(\s+(lt|le|gt|ge|==|=|eq|!=|ne)?\s*(\d+(\.[^\.]+)*))?$/i', $value, $matches)) {
                        // matches[1] = engine, [3]=operador de comparación, [4] = versión
                        $operator = (!empty($matches[3]) ? $matches[3] : 'ge'); // por defecto >=

                        $engine = engine_getinfo();
                        if (($engine['engine'] == $matches[1]) &&
                            (empty($matches[4]) || version_compare($engine['version'], $matches[4], $operator))
                        ) {

                            $engine_matched = true;
                        } else {
                            // agregarlo a los mensajes de error
                            if ($matches[4]) {
                                // versión especificada
                                $operator_friendly = str_replace(array('gt','ge','lt','le','eq','ne'), array('>','>=','<','<=','=','not ='), $operator);
                                $engine_errors[] = $matches[1].' ('.$operator_friendly.' '.$matches[4].')';
                            } else {
                                // sin versión
                                $engine_errors[] = $matches[1];
                            }
                        }
                    }
                    break;
                }
            }
        }

        // manejo especial para engine:
        // si hicimos al menos una comprobación de dependencia de engine y no coincidió ninguna, tenemos un error
        if ($engine_dependency && !$engine_matched) {

            $engineinfo = engine_getinfo();
            $yourengine = $engineinfo['engine'].' '.$engineinfo['version'];
            // imprimirlo de forma legible
            if (count($engine_errors) == 1) {
                $errors[] = sprintf(__('Requires engine %s, you have: %s'),$engine_errors[0],$yourengine);
            } else {
                $errors[] = sprintf(__('Requires one of the following engines: %s; you have: %s'),implode(', ', $engine_errors),$yourengine);
            }
        }
    }

    if (count($errors) > 0) {
        return $errors;
    } else {
        return true;
    }
}

function _module_comparison_error_message($module, $reqversion, $version, $operator) {
    switch ($operator) {
    case 'lt': case '<':
        return sprintf(__('A %s version below %s is required, you have %s'), $module, $reqversion, $version);
        break;
    case 'le': case '<=':
        return sprintf(__('%s version %s or below is required, you have %s'), $module, $reqversion, $version);
        break;
    case 'gt': case '>':
        return sprintf(__('A %s version newer than %s required, you have %s'), $module, $reqversion, $version);
        break;
    case 'ne': case '!=': case '<>':
        return sprintf(__('Your %s version (%s) is incompatible.'), $version, $reqversion);
        break;
    case 'eq': case '==': case '=':
        return sprintf(__('Only %s version %s is compatible, you have %s'), $module, $reqversion, $version);
        break;
    default:
    case 'ge': case '>=':
        return sprintf(__('%s version %s or higher is required, you have %s'), $module, $reqversion, $version);
    }
}

/** Encuentra todos los módulos habilitados que dependen de un módulo dado
 * @param mixed El nombre del módulo, o el Array de modulexml
 * @return array Array con la lista de módulos, o false si no hay dependencias
 */
function module_reversedepends($modulename) {
    // comprobar si se nos pasó un array modulexml o una cadena (nombre);
    // asegurar que $modulename sea el nombre (como cadena)
    if (is_array($modulename)) {
        $modulename = $modulename['rawname'];
    }

    $modules = module_getinfo(false, MODULE_STATUS_ENABLED);

    $depends = array();

    foreach (array_keys($modules) as $name) {
        if (isset($modules[$name]['depends'])) {
            foreach ($modules[$name]['depends'] as $type => $requirements) {
                if ($type == 'module') {
                    // si es un solo elemento, convertirlo en array para poder usar el
                    // mismo código que para varios elementos; esto es porque si hay <module>a</module><module>b</module> obtendremos array('module' => array('a','b'))
                    if (!is_array($requirements)) {
                        $requirements = array($requirements);
                    }

                    foreach ($requirements as $value) {
                        if (preg_match('/^([a-z0-9_]+)(\s+(>=|>|=|<|<=|!=)?\s*(\d(\.\d)*))?$/i', $value, $matches)) {
                            // matches[1] = nombre del módulo, [3]=operador de comparación, [4] = versión

                            // nota: aquí no comprobamos la versión. Normalmente esta función se usa al
                            // desinstalar un módulo, así que de todos modos no importa mucho,
                            // y la dependencia de versión ya debió comprobarse al instalar el módulo
                            if ($matches[1] == $modulename) {
                                $depends[] = $name;
                            }
                        }
                    }
                }
            }
        }
    }

    return (count($depends) > 0) ? $depends : false;
}

/** Habilita un módulo
 * @param string El nombre del módulo a habilitar
 * @param bool Si es true, omite las comprobaciones de estado y dependencias
 * @return mixed True si tuvo éxito, array de mensajes de error si no
 */
function module_enable($modulename, $force = false) { // antes era enableModule
    $modules = module_getinfo($modulename);

    if ($modules[$modulename]['status'] == MODULE_STATUS_ENABLED) {
        return array(__("Module ".$modulename." is already enabled"));
    }

    // no tiene sentido omitir esto con $force; p. ej. no podemos habilitar un módulo no instalado o roto
    if ($modules[$modulename]['status'] != MODULE_STATUS_DISABLED) {
        return array(__("Module ".$modulename." cannot be enabled"));
    }

    if (!$force) {
        if (($errors = module_checkdepends($modules[$modulename])) !== true) {
            return $errors;
        }
    }

    // deshabilitado (pero no necesita actualización ni instalación) y cumple las dependencias
    _module_setenabled($modulename, true);
    needreload();
    return true;
}

/** Descarga la última versión de un módulo
 * y la extrae en el directorio
 * @param string El nombre del módulo a instalar
 * @param bool Si es true, omite las comprobaciones de estado y dependencias
 * @param string El nombre de una función callback a llamar con las actualizaciones de progreso.
 function($action, $params). Acciones posibles:
 getinfo: al descargar modules.xml; downloading: al
 descargar el archivo; los parámetros incluyen 'read' y 'total'; untar:
 antes de descomprimir;
 done: al completar
 * @return mixed True si tuvo éxito, array de mensajes de error si no
 */

// antes era fetchModule
function module_download($modulename, $force = false, $progress_callback = null, $override_svn = false, $override_xml = false) {
    global $amp_conf;

    if ($time_limit = ini_get('max_execution_time')) {
        set_time_limit($time_limit);
    }

    // tamaño de los bloques de descarga
    // para fread(); básicamente controla con qué frecuencia se llama a progress_callback
    $download_chunk_size = 12*1024;

    // invocar el callback de progreso
    if (function_exists($progress_callback)) {
        $progress_callback('getinfo', array('module'=>$modulename));
    }

    $res = module_getonlinexml($modulename, $override_xml);
    if ($res == null) {
        return array(__("Module not found in repository"));
    }

    $file = basename($res['location']);
    $filename = $amp_conf['AMPWEBROOT']."/admin/modules/_cache/".$file;
    // si no forzamos la descarga y existe un archivo con el nombre de destino..
    if (!$force && file_exists($filename)) {
        // ¡Puede que ya lo tengamos! Comprobemos el MD5.
        $filedata = "";
        if ( $fh = @ fopen($filename, "r") ) {
            while (!feof($fh)) {
                $filedata .= fread($fh, 8192);
            }
            fclose($fh);
        }

        if (isset($res['md5sum']) && $res['md5sum'] == md5 ($filedata)) {
            // Nota: si no hay información de MD5, se volverá a descargar
            // cada vez. De lo contrario no hay forma de evitar una
            // descarga corrupta

            // invocar el callback de progreso
            if (function_exists($progress_callback)) {
                $progress_callback('untar', array('module'=>$modulename, 'size'=>filesize($filename)));
            }

            /* Descomprimiremos el tarball en el directorio de caché y, una vez que tenga éxito, eliminaremos el módulo antiguo
             * antes de mover el nuevo. Así, cosas como los archivos eliminados terminan eliminadas en lugar de quedar sueltas
             *
             * TODO: guardar el módulo antiguo que se reemplaza, si hay uno.
             */
            exec("rm -rf ".$amp_conf['AMPWEBROOT']."/admin/modules/_cache/$modulename", $output, $exitcode);
            if ($exitcode != 0) {
                return array(sprintf(__('Could not remove %s to install new version'), $amp_conf['AMPWEBROOT'].'/admin/modules/_cache/'.$modulename));
            }
            exec("tar zxf ".escapeshellarg($filename)." -C ".escapeshellarg($amp_conf['AMPWEBROOT'].'/admin/modules/_cache/'), $output, $exitcode);
            if ($exitcode != 0) {
                issabelpbx_log(IPBX_LOG_ERROR,sprintf(__("failed to open %s module archive into _cache directory."),$filename));
                return array(sprintf(__('Could not untar %s to %s'), $filename, $amp_conf['AMPWEBROOT'].'/admin/modules/_cache'));
            } else {
                // como la descompresión tuvo éxito, eliminar el tarball para que no se acumulen
                if (unlink($filename) === false) {
                    issabelpbx_log(IPBX_LOG_WARNING,sprintf(__("failed to delete %s from cache directory after opening module archive."),$filename));
                }
            }
            exec("rm -rf ".$amp_conf['AMPWEBROOT']."/admin/modules/$modulename", $output, $exitcode);
            if ($exitcode != 0) {
                return array(sprintf(__('Could not remove old module %s to install new version'), $amp_conf['AMPWEBROOT'].'/admin/modules/'.$modulename));
            }
            exec("mv ".$amp_conf['AMPWEBROOT']."/admin/modules/_cache/$modulename ".$amp_conf['AMPWEBROOT']."/admin/modules/$modulename", $output, $exitcode);
            if ($exitcode != 0) {
                return array(sprintf(__('Could not move %s to %s'), $amp_conf['AMPWEBROOT']."/admin/modules/_cache/$modulename", $amp_conf['AMPWEBROOT'].'/admin/modules/'));
            }

            // invocar progress_callback
            if (function_exists($progress_callback)) {
                $progress_callback('done', array('module'=>$modulename));
            }

            return true;
        } else {
            unlink($filename);
        }
    }

    if (!($fp = @fopen($filename,"w"))) {
        return array(sprintf(__("Error opening %s for writing"), $filename));
    }

    if ($override_svn) {
        $url_list = array($override_svn.$res['location']);
    } else {
        $url_list = generate_module_repo_url("/pbxmodules/".$res['location'], true);
    }

    // Comprobar cada URL hasta que get_headers_assoc() devuelva algo inteligible. Luego usamos esa URL y
    // esperamos que el archivo esté allí; no comprobaremos otras.
    //
    $headers = false;
    foreach ($url_list as $u) {
        $headers = get_headers_assoc($u);
        if (!empty($headers)) {
            $url = $u;
            break;
        }
        issabelpbx_log(IPBX_LOG_ERROR,sprintf(__('Failed download module tarball from %s, server may be down'),$u));
    }
    if (!$headers || !$url) {
        return array(sprintf(__("Unable to connect to servers from URLs provided: %s"), implode(',',$url_list)));
    }

    // TODO: ¿queremos hacer esto más robusto a partir de este
    // punto? En este punto nos hemos decidido por una URL específica a la que podemos llegar; si el
    // archivo no está allí, no probaremos otros servidores. Se asume que ningún servidor de respaldo lo tendrá tampoco en
    // este punto. Si quisiéramos hacerlo más robusto, podríamos volver atrás y probar otros servidores. Este código está algo enredado,
    // así que una mejor factorización podría ayudar.
    //
    $totalread = 0;
    // invocar progress_callback
    if (function_exists($progress_callback)) {
        $progress_callback('downloading', array('module'=>$modulename, 'read'=>$totalread, 'total'=>$headers['content-length']));
    }

    // Comprobar primero MODULEADMINWGET para no ejecutar fopen() si está establecido
    //
    if ($amp_conf['MODULEADMINWGET'] || !$dp = @fopen($url,'r')) {
        exec("wget --tries=1 --timeout=600 -O $filename $url 2> /dev/null", $filedata, $retcode);
        if ($retcode != 0) {
            return array(sprintf(__("Error opening %s for reading"), $url));
        } else {
            if (!$dp = @fopen($filename,'r')) {
                return array(sprintf(__("Error opening %s for reading"), $url));
            }
        }
    }

    $filedata = '';
    while (!feof($dp)) {
        $data = fread($dp, $download_chunk_size);
        $filedata .= $data;
        $totalread += strlen($data);
        if (function_exists($progress_callback)) {
            $progress_callback('downloading', array('module'=>$modulename, 'read'=>$totalread, 'total'=>$headers['content-length']));
        }
    }
    fwrite($fp,$filedata);
    fclose($dp);
    fclose($fp);


    if (is_readable($filename) !== TRUE ) {
        return array(sprintf(__('Unable to save %s'),$filename));
    }

    // Comprobar la información de MD5 contra lo que hay en el XML del módulo
    if (!isset($res['md5sum']) || empty($res['md5sum'])) {
        //echo "<div class=\"error\">".__("Unable to Locate Integrity information for")." {$filename} - ".__("Continuing Anyway")."</div>";
    } else if ($res['md5sum'] != md5 ($filedata)) {
        unlink($filename);
        return array(sprintf(__('File Integrity failed for %s - aborting'), $filename));
    }

    // invocar el callback de progreso
    if (function_exists($progress_callback)) {
        $progress_callback('untar', array('module'=>$modulename, 'size'=>filesize($filename)));
    }

    /* Descomprimiremos el tarball en el directorio de caché y, una vez que tenga éxito, eliminaremos el módulo antiguo
     * antes de mover el nuevo. Así, cosas como los archivos eliminados terminan eliminadas en lugar de quedar sueltas
     *
     * TODO: guardar el módulo antiguo que se reemplaza, si hay uno.
     *
     */
    exec("rm -rf ".$amp_conf['AMPWEBROOT']."/admin/modules/_cache/$modulename", $output, $exitcode);
    if ($exitcode != 0) {
        return array(sprintf(__('Could not remove %s to install new version'), $amp_conf['AMPWEBROOT'].'/admin/modules/_cache/'.$modulename));
    }
    exec("tar zxf ".escapeshellarg($filename)." -C ".escapeshellarg($amp_conf['AMPWEBROOT'].'/admin/modules/_cache/'), $output, $exitcode);
    if ($exitcode != 0) {
        issabelpbx_log(IPBX_LOG_ERROR,sprintf(__("failed to open %s module archive into _cache directory."),$filename));
        return array(sprintf(__('Could not untar %s to %s'), $filename, $amp_conf['AMPWEBROOT'].'/admin/modules/_cache'));
    } else {
        // como la descompresión tuvo éxito, eliminar el tarball para que no se acumulen
        if (unlink($filename) === false) {
            issabelpbx_log(IPBX_LOG_WARNING,sprintf(__("failed to delete %s from cache directory after opening module archive."),$filename));
        }
    }
    exec("rm -rf ".$amp_conf['AMPWEBROOT']."/admin/modules/$modulename", $output, $exitcode);
    if ($exitcode != 0) {
        return array(sprintf(__('Could not remove old module %s to install new version'), $amp_conf['AMPWEBROOT'].'/admin/modules/'.$modulename));
    }
    exec("mv ".$amp_conf['AMPWEBROOT']."/admin/modules/_cache/$modulename ".$amp_conf['AMPWEBROOT']."/admin/modules/$modulename", $output, $exitcode);
    if ($exitcode != 0) {
        return array(sprintf(__('Could not move %s to %s'), $amp_conf['AMPWEBROOT']."/admin/modules/_cache/$modulename", $amp_conf['AMPWEBROOT'].'/admin/modules/'));
    }

    // invocar progress_callback
    if (function_exists($progress_callback)) {
        $progress_callback('done', array('module'=>$modulename));
    }

    return true;
}


function module_handleupload($uploaded_file) {
    global $amp_conf;
    $errors = array();

    if (!isset($uploaded_file['tmp_name']) || !file_exists($uploaded_file['tmp_name'])) {
        $errors[] = __("Error finding uploaded file - check your PHP and/or web server configuration");
        return $errors;
    }

    if (!preg_match('/\.(tar\.gz|tgz|tar)$/', $uploaded_file['name'])) {
        $errors[] = __("File must be in tar or tar+gzip (.tar, .tgz or .tar.gz) format");
        return $errors;
    }

    if (!preg_match('/^([A-Za-z][A-Za-z0-9_]+)\-([0-9a-zA-Z]+(\.[0-9a-zA-Z]+)*)\.(tar\.gz|tgz|tar)$/', $uploaded_file['name'], $matches)) {
        $errors[] = __("Filename not in correct format: must be modulename-version.[tar|tar.gz|tgz] (eg. custommodule-0.1.tgz)");
        return $errors;
    } else {
        $modulename = $matches[1];
        $moduleversion = $matches[2];
    }

    $temppath = $amp_conf['AMPWEBROOT'].'/admin/modules/_cache/'.uniqid("upload");
    if (! @mkdir($temppath) ) {
        return array(sprintf(__("Error creating temporary directory: %s"), $temppath));
    }
    $filename = $temppath.'/'.$uploaded_file['name'];

    move_uploaded_file($uploaded_file['tmp_name'], $filename);

    $tar_z_arg = substr($uploaded_file['name'],-4) == '.tar' ? '' : 'z';
    exec("tar ".$tar_z_arg."tf ".escapeshellarg($filename), $output, $exitcode);
    if ($exitcode != 0) {
        $errors[] = __("Error untaring uploaded file. Must be a tar or tar+gzip file");
        return $errors;
    }

    foreach ($output as $line) {
        // asegurar que todas las líneas empiecen con "modulename/"
        if (!preg_match('/^'.$modulename.'\//', $line)) {
            $errors[] = 'File extracting to invalid location: '.$line;
        }
    }
    if (count($errors)) {
        return $errors;
    }

    /* Descomprimiremos el tarball en el directorio de caché y, una vez que tenga éxito, eliminaremos el módulo antiguo
     * antes de mover el nuevo. Así, cosas como los archivos eliminados terminan eliminadas en lugar de quedar sueltas
     *
     * TODO: guardar el módulo antiguo que se reemplaza, si hay uno.
     *
     */
    exec("rm -rf ".$amp_conf['AMPWEBROOT']."/admin/modules/_cache/$modulename", $output, $exitcode);
    if ($exitcode != 0) {
        return array(sprintf(__('Could not remove %s to install new version'), $amp_conf['AMPWEBROOT'].'/admin/modules/_cache/'.$modulename));
    }
    exec("tar ".$tar_z_arg."xf ".escapeshellarg($filename)." -C ".escapeshellarg($amp_conf['AMPWEBROOT'].'/admin/modules/_cache/'), $output, $exitcode);
    if ($exitcode != 0) {
        issabelpbx_log(IPBX_LOG_ERROR,sprintf(__("failed to open %s module archive into _cache directory."),$filename));
        return array(sprintf(__('Could not untar %s to %s'), $filename, $amp_conf['AMPWEBROOT'].'/admin/modules/_cache'));
    } else {
        // como la descompresión tuvo éxito, eliminar el tarball para que no se acumulen
        if (unlink($filename) === false) {
            issabelpbx_log(IPBX_LOG_WARNING,sprintf(__("failed to delete %s from cache directory after opening module archive."),$filename));
        }
    }
    exec("rm -rf ".$amp_conf['AMPWEBROOT']."/admin/modules/$modulename", $output, $exitcode);
    if ($exitcode != 0) {
        return array(sprintf(__('Could not remove old module %s to install new version'), $amp_conf['AMPWEBROOT'].'/admin/modules/'.$modulename));
    }
    exec("mv ".$amp_conf['AMPWEBROOT']."/admin/modules/_cache/$modulename ".$amp_conf['AMPWEBROOT']."/admin/modules/$modulename", $output, $exitcode);
    if ($exitcode != 0) {
        return array(sprintf(__('Could not move %s to %s'), $amp_conf['AMPWEBROOT']."/admin/modules/_cache/$modulename", $amp_conf['AMPWEBROOT'].'/admin/modules/'));
    }

    exec("rm -rf ".$temppath, $output, $exitcode);
    if ($exitcode != 0) {
        $errors[] = sprintf(__('Error removing temporary directory: %s'), $temppath);
    }

    if (count($errors)) {
        return $errors;
    }

    // finalmente, la instalación del módulo tuvo éxito
    return true;
}

/** Instala o actualiza un módulo desde su directorio.
 * Comprueba las dependencias y lo habilita
 * @param string El nombre del módulo a instalar
 * @param bool Si es true, omite las comprobaciones de estado y dependencias
 * @return mixed True si tuvo éxito, array de mensajes de error si no
 */
function module_install($modulename, $force = false) {
    global $db, $amp_conf;

    if ($time_limit = ini_get('max_execution_time')) {
        set_time_limit($time_limit);
    }

    $modules = module_getinfo($modulename);

    // asegurar primero que tenemos un directorio
    $dir = $amp_conf['AMPWEBROOT'].'/admin/modules/'.$modulename;
    if (!is_dir($dir)) {
        return array(__("Cannot find module"));
    }

    // leer el archivo module.xml
    $modules = module_getinfo($modulename);
    if (!isset($modules[$modulename])) {
        return array(__("Could not read module.xml"));
    }

    // no forzar esta parte: no podemos instalar un módulo roto (con archivos faltantes)
    if ($modules[$modulename]['status'] == MODULE_STATUS_BROKEN) {
        return array(__("Module ".$modules[$modulename]['rawname']." is broken and cannot be installed. You should try to download it again."));
    }

    if (!$force) {

        if (!in_array($modules[$modulename]['status'], array(MODULE_STATUS_NOTINSTALLED, MODULE_STATUS_NEEDUPGRADE))) {
            //return array(__("This module is already installed."));
            // Esto realmente no es un error, simplemente salimos
            return true;
        }

        // comprobar dependencias
        if (is_array($errors = module_checkdepends($modules[$modulename]))) {
            return $errors;
        }
    }

    // Comprobar si otro módulo quiere que se rechace esta
    // instalación. El módulo debe tener un callback: [modulename]_module_install_check_callback() que reciba un único array
    // de módulos de module_getinfo() sobre el módulo a instalar y debe devolver
    // el booleano true si la instalación puede continuar, o un mensaje que indique
    // por qué la instalación debe fallar
    //
    $rejects = array();

    //Necesitamos incluir los archivos de desarrollador antes de que ocurra el callback durante una instalación
    if (!_module_runscripts_include($modules, 'install')) {
        return array(__("Failed to run installation scripts"));
    }

    foreach (mod_func_iterator('module_install_check_callback', $modules) as $mod => $res) {
        if ($res !== true) {
            $rejects[] = $res;
        }
    }
    if (!empty($rejects)) {
        return $rejects;
    }

    // ejecutar los scripts
    if (!_module_runscripts($modulename, 'install', $modules)) {
        return array(__("Failed to run installation scripts"));
    }

    if ($modules[$modulename]['status'] == MODULE_STATUS_NOTINSTALLED) {
        // personalizar la consulta INSERT
        $sql = "INSERT INTO modules (modulename, version, enabled) values ('".$db->escapeSimple($modules[$modulename]['rawname'])."','".$db->escapeSimple($modules[$modulename]['version'])."', 1);";
    } else {
        // solo hace falta actualizar la versión
        $sql = "UPDATE modules SET version='".$db->escapeSimple($modules[$modulename]['version'])."' WHERE modulename = '".$db->escapeSimple($modules[$modulename]['rawname'])."'";
    }

    // ejecutar la consulta
    $results = $db->query($sql);
    if(DB::IsError($results)) {
        return array(sprintf(__("Error updating database. Command was: %s; error was: %s "), $sql, $results->getMessage()));
    }

    // el módulo ahora está instalado y habilitado; invalidar la clase modulelist, ya que ahora está obsoleta
    $modulelist =& modulelist::create($db);
    $modulelist->invalidate();

    // editar la tabla de notificaciones para listar las actualizaciones restantes disponibles, o
    // limpiarla si no queda ninguna. Requiere una copia del module_xml más reciente para
    // comparar con los módulos instalados.
    //
    $sql = 'SELECT data FROM module_xml WHERE id = "xml"';
    $data = sql($sql, "getOne");
    $parser = new xml2ModuleArray($data);
    $xmlarray = $parser->parseAdvanced($data);
    $new_modules = array();
    if (count($xmlarray)) {
        foreach ($xmlarray['xml']['module'] as $mod) {
            $new_modules[$mod['rawname']] = $mod;
        }
    }
    module_upgrade_notifications($new_modules, 'PASSIVE');
    needreload();

    return true;
}

/** Deshabilita un módulo, pero sigue instalado
 * @param string El nombre del módulo a deshabilitar
 * @param bool Si es true, omite las comprobaciones de estado y dependencias
 * @return mixed True si tuvo éxito, array de mensajes de error si no
 */
function module_disable($modulename, $force = false) { // antes era disableModule
    $modules = module_getinfo($modulename);
    if (!isset($modules[$modulename])) {
        return array(__("Specified module not found"));
    }

    if (!$force) {
        if ($modules[$modulename]['status'] != MODULE_STATUS_ENABLED) {
            return array(__("Module not enabled: cannot disable"));
        }

        if ( ($depmods = module_reversedepends($modulename)) !== false) {
            return array(__("Cannot disable: The following modules depend on this one: ").implode(',',$depmods));
        }
    }

    _module_setenabled($modulename, false);
    needreload();
    return true;
}

/** Desinstala un módulo, pero los archivos permanecen
 * @param string El nombre del módulo a desinstalar
 * @param bool Si es true, omite las comprobaciones de estado y dependencias
 * @return mixed True si tuvo éxito, array de mensajes de error si no
 */
function module_uninstall($modulename, $force = false) {
    global $db;
    global $amp_conf;

    $modules = module_getinfo($modulename);
    if (!isset($modules[$modulename])) {
        return array(__("Specified module not found"));
    }

    if (!$force) {
        if ($modules[$modulename]['status'] == MODULE_STATUS_NOTINSTALLED) {
            return array(__("Module not installed: cannot uninstall"));
        }

        if ( ($depmods = module_reversedepends($modulename)) !== false) {
            return array(__("Cannot disable: The following modules depend on this one: ").implode(',',$depmods));
        }
    }

    // Comprobar si otro módulo quiere que se rechace esta
    // desinstalación. El módulo debe tener un callback: [modulename]_module_uninstall_check_callbak() que reciba un único array de
    // módulos de module_getinfo() sobre el módulo a desinstalar y debe devolver el
    // booleano true si la desinstalación puede continuar, o un mensaje que indique
    // por qué la desinstalación debe fallar
    //
    $rejects = array();
    foreach (mod_func_iterator('module_uninstall_check_callback', $modules) as $mod => $res) {
        if ($res !== true) {
            $rejects[] = $res;
        }
    }
    if (!empty($rejects)) {
        return $rejects;
    }

    $sql = "DELETE FROM modules WHERE modulename = '".$db->escapeSimple($modulename)."'";
    $results = $db->query($sql);
    if(DB::IsError($results)) {
        return array(__("Error updating database: ").$results->getMessage());
    }
    // el módulo ya no está: invalidar la lista de módulos en
    // caché (como hacen la instalación y habilitar/deshabilitar); de lo contrario module_getinfo(false,
    // MODULE_STATUS_ENABLED) sigue devolviéndolo y retrieve_conf ejecuta sus hooks contra tablas eliminadas
    $modulelist =& modulelist::create($db);
    $modulelist->invalidate();

    if (!_module_runscripts($modulename, 'uninstall', $modules)) {
        return array(__("Failed to run un-installation scripts"));
    }

    // Ahora asegurar que todos los feature codes estén desinstalados por si el módulo no lo hizo ya
    //
    require_once(dirname(__FILE__) . '/featurecodes.class.php'); //TODO: ¿hace falta esto, ahora que tenemos bootstrap? -MB
    featurecodes_delModuleFeatures($modulename);

    $issabelpbx_conf =& issabelpbx_conf::create();
    $issabelpbx_conf->remove_module_settings($modulename);
    $mod_asset_dir = $amp_conf['AMPWEBROOT'] . "/admin/assets/" . $modulename;
    if (is_link($mod_asset_dir)) {
        @unlink($mod_asset_dir);
    }

    needreload();
    return true;
}

/** Elimina un módulo por completo
 * @param string El nombre del módulo a eliminar
 * @param bool Si es true, omite las comprobaciones de estado y dependencias
 * @return mixed True si tuvo éxito, array de mensajes de error si no
 */
function module_delete($modulename, $force = false) {
    global $amp_conf;

    $modules = module_getinfo($modulename);
    if (!isset($modules[$modulename])) {
        return array(__("Specified module not found"));
    }

    if ($modules[$modulename]['status'] != MODULE_STATUS_NOTINSTALLED) {
        if (is_array($errors = module_uninstall($modulename, $force))) {
            return $errors;
        }
    }

    // eliminar el directorio del módulo.
    //TODO: hacerlo en php puro
    $dir = $amp_conf['AMPWEBROOT'].'/admin/modules/'.$modulename;
    if (!is_dir($dir)) {
        return array(sprintf(__("Cannot delete directory %s"), $dir));
    }
    if (strpos($dir,"..") !== false) {
        die_issabelpbx("Security problem, denying delete");
    }
    exec("rm -r ".escapeshellarg($dir),$output, $exitcode);
    if ($exitcode != 0) {
        return array(sprintf(__("Error deleting directory %s (code %d)"), $dir, $exitcode));
    }

    // la desinstalación habrá llamado a needreload() si era necesario
    return true;
}

/** Solo para uso interno */
function _module_setenabled($modulename, $enabled) {
    global $db;
    $sql = 'UPDATE modules SET enabled = '.($enabled ? '1' : '0').' WHERE modulename = "'.$db->escapeSimple($modulename).'"';
    $results = $db->query($sql);
    if(DB::IsError($results)) {
        die_issabelpbx($sql."<br>\n".$results->getMessage());
    }
    $modulelist =& modulelist::create($db);
    $modulelist->invalidate();
}

function _module_readxml($modulename) {
    global $amp_conf;
    switch ($modulename) {
    case 'builtin': // manejo especial
        $dir = $amp_conf['AMPWEBROOT'];
        $xmlfile = $dir.'/admin/module-builtin.xml';
        break;
    default:
        $dir = $amp_conf['AMPWEBROOT'].'/admin/modules/'.$modulename;
        $xmlfile = $dir.'/module.xml';
        break;
    }

    if (file_exists($xmlfile)) {
        ini_set('user_agent','Wget/1.10.2 (Red Hat modified)');
        $data = file_get_contents($xmlfile);
        //$parser = new xml2ModuleArray($data);
        //$xmlarray = $parser->parseModulesXML($data);
        $parser = new xml2Array($data);
        $xmlarray = $parser->data;
        if (isset($xmlarray['module'])) {
            // agregar primero un par de campos
            $xmlarray['module']['name'] = str_replace("\n&\n","&",$xmlarray['module']['name']);
            $xmlarray['module']['displayname'] = $xmlarray['module']['name'];
            if (isset($xmlarray['module']['description'])) {
                $xmlarray['module']['description'] = trim(str_replace("\n","",$xmlarray['module']['description']));
            }
            if (isset($xmlarray['module']['methods'])) {
                $defpri = 300;
                $mod_meths = $xmlarray['module']['methods'];
                unset($xmlarray['module']['methods']);
                foreach ($mod_meths as $type => $methods) {
                    if (is_array($methods)) {
                        foreach ($methods as $i => $method) {
                            $path = '/module/methods/' . $type . '/' .$i;
                            $pri = isset($parser->attributes[$path]['pri'])
                                ? $parser->attributes[$path]['pri']
                                : $defpri;
                            $pri = ctype_digit($pri) && $pri > 0
                                ? $pri
                                : $defpri;
                            $xmlarray['module']['methods'][$type][$pri][]
                                = $method;
                        }
                    } else {
                        $path = '/module/methods/' . $type;
                        $pri = isset($parser->attributes[$path]['pri'])
                            ? $parser->attributes[$path]['pri']
                            : $defpri;
                        $pri = ctype_digit($pri) && $pri > 0
                            ? $pri
                            : $defpri;

                        $xmlarray['module']['methods'][$type][$pri][]
                            = $methods;
                    }
                }
            }
            if (isset($xmlarray['module']['menuitems'])) {

                foreach ($xmlarray['module']['menuitems'] as $item=>$displayname) {
                    $displayname = str_replace("\n&\n","&",$displayname);
                    $xmlarray['module']['menuitems'][$item] = $displayname;
                    $path = '/module/menuitems/'.$item;

                    // buscar categoría
                    if (isset($parser->attributes[$path]['category'])) {
                        $category = str_replace("\n&\n","&",$parser->attributes[$path]['category']);
                    } else if (isset($xmlarray['module']['category'])) {
                        $category = str_replace("\n&\n","&",$xmlarray['module']['category']);
                    } else {
                        $category = 'Basic';
                    }

                    // buscar tipo
                    if (isset($parser->attributes[$path]['type'])) {
                        $type = $parser->attributes[$path]['type'];
                    } else if (isset($xmlarray['module']['type'])) {
                        $type = $xmlarray['module']['type'];
                    } else {
                        $type = 'setup';
                    }

                    // prioridad de orden
                    if (isset($parser->attributes[$path]['sort'])) {
                        // limitar a -10 a 10
                        if ($parser->attributes[$path]['sort'] > 10) {
                            $sort = 10;
                        } else if ($parser->attributes[$path]['sort'] < -10) {
                            $sort = -10;
                        } else {
                            $sort = $parser->attributes[$path]['sort'];
                        }
                    } else {
                        $sort = 0;
                    }

                    // configurar el array de elementos básico
                    $xmlarray['module']['items'][$item] = array(
                        'name' => $displayname,
                        'type' => $type,
                        'category' => $category,
                        'sort' => $sort,
                    );

                    // agregar valores opcionales:
                    $optional_attribs = array(
                        'href', // href personalizado
                        'target', // marco de destino personalizado
                        'display', // anulación de display=
                        'needsenginedb', // establecer en true si se requiere acceso a la bd del engine (p. ej. acceso a astman)
                        'needsenginerunning', // establecer en true si es necesario para ejecutar
                        'access', // establecer en all si todos los usuarios deben tener acceso siempre
                        'hidden', //mantener oculto de la gui en todo momento, pero accesible si sabes cómo...
                        'requires_auth', //opción para deshabilitar la comprobación de autenticación
                        'beta', //opción para mostrar una advertencia Beta en la página
                    );
                    foreach ($optional_attribs as $attrib) {
                        if (isset($parser->attributes[$path][ $attrib ])) {
                            $xmlarray['module']['items'][$item][ $attrib ] = $parser->attributes[$path][ $attrib ];
                        }
                    }
                }
            }
            return $xmlarray['module'];
        }
    }
    return null;
}

// Copiado temporalmente aquí, para quienes no han actualizado su
// módulo IVR..

function modules_getversion($modname) {
    return _modules_getversion($modname);
}

// Devuelve la versión de un módulo
function _modules_getversion($modname) {
    global $db;

    $sql = "SELECT version FROM modules WHERE modulename = '".$db->escapeSimple($modname)."'";
    $results = $db->getRow($sql,DB_FETCHMODE_ASSOC);
    if (isset($results['version']))
        return $results['version'];
    else
        return null;
}

/** Actualiza el campo de versión en la tabla
 * de módulos. Solo debe llamarse internamente
 */
function _modules_setversion($modname, $vers) {
    global $db;

    return ;
}

/** Incluir los archivos adicionales solicitados en module.xml para instalar y desinstalar
 * @param array El array modulexml
 * @param string La acción a realizar, 'install' o 'uninstall'
 * @return boolean Si la acción tuvo éxito; actualmente TRUE para no impedir la instalación
 */
function _module_runscripts_include($modulexml, $type) {
    global $amp_conf;

    foreach($modulexml as $modulename => $items) {
        $moduledir = $amp_conf["AMPWEBROOT"]."/admin/modules/".$modulename;
        if (isset($items['fileinclude'][$type]) && !empty($items['fileinclude'][$type])) {
            if(!is_array($items['fileinclude'][$type])) {
                $ret = _modules_doinclude($moduledir.'/'.$items['fileinclude'][$type], $modulename);
                if (!$ret) {
                    issabelpbx_log(IPBX_LOG_WARNING,sprintf(__("failed to include %s during %s of the %s module."),$items['fileinclude'][$type],$type,$modulename));
                }
            } else {
                foreach($items['fileinclude'][$type] as $key => $filename) {
                    $ret = _modules_doinclude($moduledir.'/'.$filename, $modulename);
                    if (!$ret) {
                        issabelpbx_log(IPBX_LOG_WARNING,sprintf(__("failed to include %s during %s of the %s module."),$filename,$type,$modulename));
                    }
                }
            }
        }
    }
    return true;
}

/** Ejecutar los scripts de instalación/desinstalación del módulo
 * @param string El nombre del módulo
 * @param string La acción a realizar, 'install' o 'uninstall'
 * @param array El array modulexml
 * @return boolean Si la acción tuvo éxito
 */
function _module_runscripts($modulename, $type, $modulexml = false) {
    global $amp_conf;
    $db_engine = $amp_conf["AMPDBENGINE"];

    $moduledir = $amp_conf["AMPWEBROOT"]."/admin/modules/".$modulename;
    if (!is_dir($moduledir)) {
        return false;
    }

    switch ($type) {
    case 'install':
        // instalar archivos sql
        $sqlfilename = "install.sql";
        $rc = true;

        if (is_file($moduledir.'/'.$sqlfilename)) {
            $rc = execSQL($moduledir.'/'.$sqlfilename);
        }

        //incluir los archivos adicionales que solicitó el desarrollador
        if ($modulexml !== false) {
            _module_runscripts_include($modulexml, $type);
        }

        // luego ejecutar los scripts .php
        return (_modules_doinclude($moduledir.'/install.php', $modulename) && $rc);
        break;
    case 'uninstall':
        //incluir los archivos adicionales que solicitó el desarrollador
        if ($modulexml !== false) {
            _module_runscripts_include($modulexml, $type);
        }

        // ejecutar primero los scripts .php de desinstalación
        $rc = _modules_doinclude($moduledir.'/uninstall.php', $modulename);

        $sqlfilename = "uninstall.sql";

        // luego desinstalar los archivos sql
        if (is_file($moduledir.'/'.$sqlfilename)) {
            return ($rc && execSQL($moduledir.'/'.$sqlfilename));
        } else {
            return $rc;
        }

        break;
    default:
        return false;
    }

    return true;
}

function _modules_doinclude($filename, $modulename) {
    // proporcionamos las siguientes variables al archivo incluido (además de $filename y $modulename)
    global $db, $amp_conf, $asterisk_conf;

    if (file_exists($filename) && is_file($filename)) {
        return include_once($filename);
    } else {
        return true;
    }
}

/* module_get_annoucements()

    Obtiene los anuncios, advertencias de seguridad, etc. que puedan estar relacionados con la versión actual de issabelpbx. También transmite un
    uniqueid para ayudar a rastrear el número de instalaciones que usan el sistema de administración de módulos en
    línea. El uniqueid usado es completamente anónimo y no es rastreable.
 */
function module_get_annoucements() {
    global $db;
    global $amp_conf;

    $fn = generate_module_repo_url("/version-".getversion().".html");
    $announcement = file_get_contents_url($fn);
    return $announcement;
}

/* Asume una entrada con el formato correcto, lo cual está bien
   ya que esta es una función privada y la comprobación de errores
     se hace mediante el escaneo regex de arriba

     Devuelve: un hash md5 aleatorio
 */
function _module_generate_random_id($type=null, $mac=null) {
    global $db;
    if (trim($mac) == "") {
        $sql = "SELECT * FROM module_xml WHERE id = 'randomid'";
        $result = sql($sql,'getRow',DB_FETCHMODE_ASSOC);
        if(!empty($result['data'])) {
            $id['uniqueid'] = $result['data'];
        } else {
            $id['uniqueid'] = md5(mt_rand());
            $data4sql = $db->escapeSimple($id['uniqueid']);
            sql("INSERT INTO module_xml (id,time,data) VALUES ('randomid',".time().",'".$data4sql."')");
        }
    } else {
        // Hash MD5 de la MAC para que no sea identificable
        //
        $id['uniqueid'] = md5($mac);
    }
    $id['type'] = $type;

    return $id;
}

function _module_regenerate_unique_id() {
    global $db;
    $install_hash = _module_generate_unique_id();
    $installid = $install_hash['uniqueid'];
    $type = $install_hash['type'];
    sql("DELETE FROM module_xml WHERE id = 'installid' OR id = 'type'");
    $data4sql = $db->escapeSimple($installid);
    sql("INSERT INTO module_xml (id,time,data) VALUES ('installid',".time().",'".$data4sql."')");
    $data4sql = $db->escapeSimple($type);
    sql("INSERT INTO module_xml (id,time,data) VALUES ('type',".time().",'".$data4sql."')");
    return $install_hash;
}

/* _module_generate_unique_id

    El propósito de esta función es generar un id único que intente regenerar
    el mismo id único en un sistema si se llama varias veces.
    El id es único pero no es identificable de ninguna manera, para que
    no se comprometa la privacidad.

    Devuelve:

    Array: ["uniqueid"] => unique_md5_hash
           ["type"]     => type_passed_in

 */
function _module_generate_unique_id($type=null) {

    // Array de macs que requieren identificación para saber que no son
    // sistemas 'reales'. Ya sean configuraciones domésticas o entornos de prueba
    //
    $ids = array('080027' => 'virtualbox',
        '001C42' => 'parallels',
        '001C14' => 'vmware',
        '005056' => 'vmware',
        '000C29' => 'vmware',
        '000569' => 'vmware',
        '00163E' => 'xensource',
        '000F4B' => 'virtualiron4',
        '0003FF' => 'hyper-v'
    );
    $mac_address = array();
    $chosen_mac = null;

    // TODO: poner la ruta correcta en los lugares para ifconfig; probar varias ubicaciones donde pueda estar si el código de
    //       retorno no es 0.
    //
    exec('/sbin/ifconfig',$output, $return);

    if ($return != '0') {

        // OK, probar otra ruta
        //
        exec('ifconfig',$output, $return);

        if ($return != '0') {
            // No hay semilla disponible, así que devolver con una semilla aleatoria
            return _module_generate_random_id($type);
        }
    }

    // analizar la salida de ifconfig para obtener la lista de MACs devueltas
    //
    foreach ($output as $str) {
        // asegurar que cada línea contenga una MAC y una dirección IP válidas y luego
        //
        if (preg_match("/([0-9A-Fa-f]{2}(:[0-9A-Fa-f]{2}){5})/", $str, $mac)) {
            $mac_address[] = strtoupper(preg_replace("/:/","",$mac[0]));
        }
    }

    if (trim($type) == "") {
        foreach ($mac_address as $mac) {
            $id = substr($mac,0,6);

            // Si nos importa este id, elegirlo y establecer el tipo;
            // solo elegimos el primero que vemos
            //
            if (array_key_exists($id,$ids)) {
                $chosen_mac = $mac;
                $type = $ids[$id];
                break;
            }
        }
    }

    // Ahora, o tenemos una chosen_mac, o usaremos la primera mac, o, si algo salió mal y
    // no hay nada en el array (no se pudo encontrar una mac), lo haremos puramente aleatorio
    //
    if ($type == "vmware" || $type == "xensource") {
        // las máquinas vmware y xensource tendrán macs repetidas, así que hacerlo aleatorio
        return _module_generate_random_id($type);
    } else if ($chosen_mac != "") {
        return _module_generate_random_id($type, $chosen_mac);
    } else if (isset($mac_address[0])) {
        return _module_generate_random_id($type, $mac_address[0]);
    } else {
        return _module_generate_random_id($type);
    }
}

function module_run_notification_checks() {
    global $db;
    $modules_needup = module_getinfo(false, MODULE_STATUS_NEEDUPGRADE);
    $modules_broken = module_getinfo(false, MODULE_STATUS_BROKEN);

    $notifications =& notifications::create($db);
    if ($cnt = count($modules_needup)) {
        $text = (($cnt > 1) ? sprintf(__('You have %s disabled modules'), $cnt) : __('You have a disabled module'));
        $desc = __('The following modules are disabled because they need to be upgraded:')."\n".implode(", ",array_keys($modules_needup));
        $desc .= "\n\n".__('You should go to the module admin page to fix these.');
        $notifications->add_error('issabelpbx', 'modules_disabled', $text, $desc, '?type=tool&display=modules');
    } else {
        $notifications->delete('issabelpbx', 'modules_disabled');
    }
    if ($cnt = count($modules_broken)) {
        $text = (($cnt > 1) ? sprintf(__('You have %s broken modules'), $cnt) : __('You have a broken module'));
        $desc = __('The following modules are disabled because they are broken:')."\n".implode(", ",array_keys($modules_broken));
        $desc .= "\n\n".__('You should go to the module admin page to fix these.');
        $notifications->add_critical('issabelpbx', 'modules_broken', $text, $desc, '?type=tool&display=modules', false);
    } else {
        $notifications->delete('issabelpbx', 'modules_broken');
    }
}

/** Reemplaza las variables de una cadena con los valores de ampconf
 * p. ej., "%AMPWEBROOT%/admin" => "/var/www/html/admin"
 */
function _module_ampconf_string_replace($string) {
    $issabelpbx_conf =& issabelpbx_conf::create();

    $target = array();
    $replace = array();

    foreach ($issabelpbx_conf->conf as $key=>$value) {
        $target[] = '%'.$key.'%';
        $replace[] = $value;
    }

    return str_replace($target, $replace, $string);
}

/* Obtener la marca del archivo pbx-brand. Se puede anular estableciéndola
 * primero; se usa principalmente para modificar la marca actual y obtener
 * una versión específica que pueda existir en línea
 */
function _module_brandid($brand_override=false) {
    static $brand;
    if ($brand_override) {
        $brand = strtolower(trim($brand_override));
    }
    if (!empty($brand)) {
        return $brand;
    }

    $brandfile = "/etc/issabel/pbx-brand";
    // TODO: ¿registrar un error si el archivo no se puede leer o está en blanco?
    if (file_exists($brandfile)) {
        return strtolower(trim(file_get_contents($brandfile)));
    } else {
        return false;
    }
}

/* Obtener el deploymentid de zend.
 */
function _module_deploymentid() {
    if (function_exists('sysadmin_get_license')) {
        $lic = sysadmin_get_license();
        if (isset($lic['deploymentid'])) {
            return trim($lic['deploymentid']);
        }
    }
    return false;
}


function _module_distro_id() {
    static $pbx_type;
    static $pbx_version;

    if (isset($pbx_type)) {
        return array('pbx_type' => $pbx_type, 'pbx_version' => $pbx_version);
    }

    exec('lscpu 2>&1',$out,$ret);
    $cpu_arch = '';
    if(!$ret && !empty($out)) {
        foreach($out as $line) {
            if(preg_match('/architecture:(.*)/i',$line,$matches)) {
                $cpu_arch = trim($matches[1]);
                break;
            }
        }
    }

    // Trixbox
    if (file_exists('/etc/trixbox/trixbox-version')) {
        $pbx_type = 'trixbox';
        $pbx_version = trim(file_get_contents('/etc/trixbox/trixbox-version'));

        // AsteriskNOW
    } elseif (file_exists('/etc/asterisknow-version')) {
        $pbx_type = 'asterisknow';
        $pbx_version = trim(file_get_contents('/etc/asterisknow-version'));

        // Elastix
    } elseif (is_dir('/usr/share/elastix') || file_exists('/usr/share/elastix/pre_elastix_version.info')) {
        $pbx_type = 'elastix';
        $pbx_version = '';
        if (class_exists('PDO') && file_exists('/var/www/db/settings.db')) {
            $elastix_db = new PDO('sqlite:/var/www/db/settings.db');
            $result = $elastix_db->query("SELECT value FROM settings WHERE key='elastix_version_release'");
            if ($result !== false) foreach ($result as $row) {
                if (isset($row['value'])) {
                    $pbx_version = $row['value'];
                    break;
                }
            }
        }
        if (!$pbx_version && file_exists('/usr/share/elastix/pre_elastix_version.info')) {
            $pbx_version = trim(file_get_contents('/usr/share/elastix/pre_elastix_version.info'));
        }
        if (!$pbx_version) {
            $pbx_version = '2.X+';
        }
        // Issabel
    } elseif (is_dir('/usr/share/issabel')) {
        $pbx_type = 'issabel';
        $pbx_version = '';
        if (class_exists('PDO') && file_exists('/var/www/db/settings.db')) {
            $issabel_db = new PDO('sqlite:/var/www/db/settings.db');
            $result = $issabel_db->query("SELECT value FROM settings WHERE key='issabel_version_release'");
            if ($result !== false) foreach ($result as $row) {
                if (isset($row['value'])) {
                    $pbx_version = $row['value'];
                    break;
                }
            }
        }
        if (!$pbx_version && file_exists('/usr/share/issabel/pre_issabel_version.info')) {
            $pbx_version = trim(file_get_contents('/usr/share/issabel/pre_issabel_version.info'));
        }
        if (!$pbx_version) {
            $pbx_version = '4.0.0';
        }

    // PIAF
    } elseif (file_exists('/etc/pbx/.version') || file_exists('/etc/pbx/.color')) {
        $pbx_type = 'piaf';
        $pbx_version = '';
        if (file_exists('/etc/pbx/.version')) {
            $pbx_version = trim(file_get_contents('/etc/pbx/.version'));
        }
        if (file_exists('/etc/pbx/.color')) {
            $pbx_version .= '.' . trim(file_get_contents('/etc/pbx/.color'));
        }
        //esto probablemente no funcionará correctamente para sus cosas de beaglebone
        if(preg_match('/arm/i',$cpu_arch)) {
            $pbx_type = 'piaf-IncrediblePI';
        }
        if (!$pbx_version) {
            if (file_exists('/etc/pbx/ISO-Version')) {
                $pbx_ver_raw = trim(file_get_contents('/etc/pbx/ISO-Version'));
                $pbx_arr = explode('=',$pbx_ver_raw);
                $pbx_version = $pbx_arr[count($pbx_arr)-1];
            } else {
                $pbx_version = 'unknown';
            }
        }

        //raspbx
    } elseif(file_exists('/etc/raspbx/base_version') || file_exists('/etc/raspbx/installed_version')) {
        $pbx_type = 'raspbx';

        if (file_exists('/etc/raspbx/base_version')) {
            $pbx_version = trim(file_get_contents('/etc/raspbx/base_version'));
        }
        if (file_exists('/etc/raspbx/installed_version')) {
            $pbx_version .= '.' . trim(file_get_contents('/etc/raspbx/installed_version'));
        }
        if (!$pbx_version) {
            $pbx_version = 'unknown';
        }

        // PIAF antiguo o Fonica
    } elseif (file_exists('/etc/pbx/version') || file_exists('/etc/pbx/ISO-Version')) {
        $pbx_type = 'fonica';
        if (file_exists('/etc/pbx/ISO-Version')) {
            $pbx_ver_raw = trim(file_get_contents('/etc/pbx/ISO-Version'));
            $pbx_arr = explode('=',$pbx_ver_raw);
            $pbx_version = $pbx_arr[count($pbx_arr)-1];
            if (stristr($pbx_arr[0],'foncordiax') !== false) {
                $pbx_version .= '.pro';
            } else {
                $pbx_version = str_replace(' ','.',$pbx_version);
                if ($pbx_version != '1.0.standard') {
                    $pbx_type = 'piaf';
                }
            }
        } else {
            $pbx_version = 'unknown';
        }
    } else {
        $pbx_type = 'unknown';
        $pbx_version = 'unknown';
    }

    //Comprobación final si todavía es desconocido
    if($pbx_type == 'unknown') {
        exec('uname 2>&1',$kernel,$ret1);
        exec('uname -r 2>&1',$kernelv,$ret2);
        if(!$ret1 && !$ret2 && !empty($kernel) && !empty($kernelv)) {
            $pbx_type = 'unknown-'.$kernel[0];
            $pbx_version = $kernelv[0];
        }
    }

    return array('pbx_type' => $pbx_type, 'pbx_version' => $pbx_version);
}
