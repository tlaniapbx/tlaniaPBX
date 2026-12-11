<?php
//This file is part of IssabelPBX.

/********************************************************************************************************************/
/* tlaniapbxlib.install.php
 *
 * Estos los usan install_amp y el script de instalación de framework para ejecutar actualizaciones
 *
 * Estas variables deben definirse fuera de esta biblioteca. El propósito
 * es permitir que la biblioteca la usen tanto install_amp
 * como framework, que potencialmente accederían a ellas desde ubicaciones distintas.
 *
 * Ejemplos:
 *
 * UPGRADE_DIR     dirname(__FILE__)."/upgrades"
 * MODULE_DIR      dirname(__FILE__)."/amp_conf/htdocs/admin/modules/"
 *
 * o (en framework, por ejemplo)
 *
 * MODULE_DIR      dirname(__FILE__)."/htdocs/admin/modules/"
 *
 * $debug = false;
 * $dryrun = false;
 */

// install_amp no hace bootstrap, así que gettextinc.php (que define __()) no está cargado; las
// clases que usa (tlaniapbx_conf) llaman a __() en sus mensajes de validación. Sin esta versión sin
// traducción, un ajuste importado que no valida (valor vacío con emptyok=0) era un error fatal en
// lugar de un estado registrado. En la GUI gettextinc.php ya se cargó y se respeta.
if (!function_exists('__')) {
    function __($msgid) {
        return $msgid;
    }
}

function upgrade_all($version) {

    // **** Leer el directorio upgrades/

    outn("Checking for upgrades..");

    // leer la lista de versiones desde upgrades/
    $versions = array();
    $dir = opendir(UPGRADE_DIR);
    while ($file = readdir($dir)) {
        if (($file[0] != ".") && is_dir(UPGRADE_DIR."/".$file)) {
            $versions[] = $file;
        }
    }
    closedir($dir);

    // callback para usar version_compare() de php para ordenar
    usort($versions, "version_compare_tlania");


    // encontrar versiones superiores a la versión actual
    $starting_version = false;
    foreach ($versions as $check_version) {
        if (version_compare_tlania($check_version, $version) > 0) { // si check_version < version
            $starting_version = $check_version;
            break;
        }
    }

    // ejecutar todas las actualizaciones de la lista de versiones superiores
    if ($starting_version) {
        $pos = array_search($starting_version, $versions);
        $upgrades = array_slice($versions, $pos); // obtener la lista de versiones, empezando en $starting_version
        out(count($upgrades)." found");
        run_upgrade($upgrades);

        /* Establecer la versión base de los módulos clave, actualmente core y framework, a la
         * versión empaquetada con este tarball, si la hay. Se espera que los scripts
         * de empaquetado hagan que los números de versión de estos módulos sean iguales
         * a la versión publicada más un '.0', que puede incrementarse para correcciones entregadas por el
         * sistema en línea entre las versiones principales.
         *
         * se agregó con function_exists porque, si esto se ejecuta desde framework, no hace
         * falta restablecer la versión base.
         */
        if (function_exists('set_base_version')) {
            set_base_version();
        }

    } else {
        out("No further upgrades necessary");
    }

}

//----------------------------------
// dependencias para upgrade_all


/** Invocar las actualizaciones
 * @param $versions array Los scripts de actualización de versión a ejecutar
 */
function run_upgrade($versions) {
    global $dryrun;

    foreach ($versions as $version) {
        out("Upgrading to ".$version."..");
        install_upgrade($version);
        if (!$dryrun) {
            setversion($version);
        }
        out("Upgrading to ".$version."..OK");
    }
}

//obtener el número de versión
function install_getversion() {
    global $db;
    $sql = "SELECT value FROM admin WHERE variable = 'version'";
    $results = $db->getAll($sql);
    if(DB::IsError($results)) {
        return false;
    }
    return $results[0][0];
}

/** Módulos que el paquete agregó después de la lista $base_modules de install_amp,
 *  por lote. install_amp instala cada lote una vez: con los módulos base en una
 *  instalación nueva, y en la primera actualización hecha por un install_amp que conozca
 *  el lote (registrado en admin.pkg_modules_batch), de modo que un módulo que el administrador eliminó
 *  después no se vuelva a traer. motif y digium_phones no están en la
 *  lista: Asterisk 24 no tiene chan_motif/res_xmpp, y res_digium_phone es un binario cerrado que
 *  el paquete no incluye; ambos siguen siendo instalables a mano.
 */
function install_added_module_batches() {
    return array(
        1 => array('accountcodepreserve', 'asternicivr', 'customerdb', 'dahdiconfig', 'dictate', 'directory',
            'dundicheck', 'fax', 'fw_langpacks', 'inventorydb', 'pbdirectory', 'phpagiconf',
            'queuemetrics', 'restart', 'superfecta'),
    );
}

/** array(módulos de los lotes más nuevos que $done, número de lote a registrar).
 *  $done es el valor almacenado de admin.pkg_modules_batch (false cuando no está establecido). */
function install_pending_added_modules($done) {
    $done = (int)$done;
    $modules = array();
    $last = $done;
    foreach (install_added_module_batches() as $n => $list) {
        if ($n > $done) {
            $modules = array_merge($modules, $list);
            $last = max($last, $n);
        }
    }
    return array($modules, $last);
}

/** Módulos que el paquete tlaniapbx ya no incluye y que install_amp instala cuando su paquete
 *  opcional los dejó en el árbol de fuentes. tts y digium_phones contienen archivos GPL-2.0-only
 *  (sin «or later») que no pueden combinarse con el framework GPL-3.0-or-later (UL-058, decisión
 *  D3 «Mixto»): viajan en tlaniapbx-module-tts y tlaniapbx-module-digium-phones, que ni tlaniapbx
 *  ni el metapaquete tlania traen. digium_phones no está en la lista: como antes, se instala a mano
 *  (res_digium_phone es un binario cerrado que Tlania no incluye). ttsprompts (GPL-3.0-or-later) es
 *  opcional por decisión de producto: viaja en tlaniapbx-module-ttsprompts, que recomienda el motor
 *  Piper (tlania-piper) y las voces (tlania-piper-voices-es-mx).
 */
function install_optional_packaged_modules() {
    return array('tts', 'ttsprompts');
}

/** array(módulos opcionales por instalar, valor por registrar en admin.pkg_optional_mods).
 *  $sourcedir es el árbol de fuentes (/usr/src/tlaniaPBX); $recorded, el valor almacenado (false
 *  cuando no está establecido). Un módulo se instala una sola vez mientras su paquete está presente,
 *  de modo que si el administrador lo elimina sigue eliminado; al quitar el paquete se borra del
 *  registro, y volver a instalar el paquete lo instala otra vez.
 */
function install_pending_optional_modules($sourcedir, $recorded) {
    $done = ($recorded === false || $recorded === null || $recorded === '') ? array() : explode(',', (string)$recorded);
    $modules = array();
    $present = array();
    foreach (install_optional_packaged_modules() as $m) {
        if (!is_dir($sourcedir.'/'.$m)) {
            continue;
        }
        $present[] = $m;
        if (!in_array($m, $done, true)) {
            $modules[] = $m;
        }
    }
    return array($modules, implode(',', $present));
}

//establecer el número de versión
function setversion($version) {
    global $db;
    $sql = "UPDATE admin SET value = '".$version."' WHERE variable = 'version'";
    debug($sql);
    $result = $db->query($sql);
    if(DB::IsError($result)) {
        die($result->getMessage());
    }
}

/** Instalar una versión particular
 */
function install_upgrade($version) {
    global $db;
    global $dryrun;
    global $amp_conf;

    $db_engine = $amp_conf["AMPDBENGINE"];

    if (is_dir(UPGRADE_DIR."/".$version)) {
        // primero los scripts sql
        $dir = opendir(UPGRADE_DIR."/".$version);
        while ($file = readdir($dir)) {
            if (($file[0] != ".") && is_file(UPGRADE_DIR."/".$version."/".$file)) {
                if ( (strtolower(substr($file,-4)) == ".sqlite") && ($db_engine == "sqlite") ) {
                    install_sqlupdate( $version, $file );
                }
                elseif ((strtolower(substr($file,-4)) == ".sql") &&
                    ( ($db_engine  == "mysql")  ||  ($db_engine  == "pgsql") || ($db_engine == "sqlite3") ) ) {
                        install_sqlupdate( $version, $file );
                    }
            }
        }

        // ahora los scripts que no son sql
        $dir = opendir(UPGRADE_DIR."/".$version);
        while ($file = readdir($dir)) {
            if (($file[0] != ".") && is_file(UPGRADE_DIR."/".$version."/".$file)) {
                if ((strtolower(substr($file,-4)) == ".sql") || (strtolower(substr($file,-7)) == ".sqlite")) {
                    // los scripts sql se trataron primero
                } else if (strtolower(substr($file,-4)) == ".php") {
                    out("-> Running PHP script ".UPGRADE_DIR."/".$version."/".$file);
                    if (!$dryrun) {
                        run_included(UPGRADE_DIR."/".$version."/".$file);
                    }

                } else if (is_executable(UPGRADE_DIR."/".$version."/".$file)) {
                    out("-> Executing ".UPGRADE_DIR."/".$version."/".$file);
                    if (!$dryrun) {
                        exec(UPGRADE_DIR."/".$version."/".$file);
                    }
                } else {
                    error("-> Don't know what to do with ".UPGRADE_DIR."/".$version."/".$file);
                }
            }
        }

    }
}


function checkDiff($file1, $file2) {
    // diff, ignorar espacios en blanco y en silencio; $file2 (la copia instalada) está en un
    // directorio que controla el usuario asterisk, así que diff se ejecuta como ese usuario
    $output = array();
    $retVal = install_read_as_user(array('diff', '-wq', '--', $file2, $file1), 'exec', $output);
    return ($retVal != 0);
}

/**
 * Ejecutar un comando que solo lee archivos en directorios que controla el usuario
 * de instalación (diff, grep): mediante install_run_as_user() cuando el instalador se ejecuta como root, de
 * modo que un enlace simbólico, FIFO o dispositivo plantado allí se abra con los derechos
 * de ese usuario y nunca con los de root; directamente en caso contrario (instalaciones
 * no root, como install_file_ops()). El comando está acotado por timeout(1) ($seconds), de modo que
 * un FIFO no pueda colgar el instalador. Mismos $mode, $output y valor de retorno
 * que install_run_as_user() (124: se agotó el tiempo, 126: rechazado, no se ejecutó nada).
 *
 * @return int el estado de salida del comando
 */
function install_read_as_user(array $argv, $mode = 'exec', &$output = null, $seconds = 60) {
    $argv = array_merge(array('timeout', (string) (int) $seconds), $argv);
    if (install_is_root()) {
        return install_run_as_user($argv, $mode, $output);
    }
    $cmd = implode(' ', array_map('escapeshellarg', $argv));
    $retval = 0;
    if ($mode === 'passthru') {
        passthru($cmd, $retval);
    } elseif ($mode === 'system') {
        system($cmd, $retval);
    } else {
        if (!is_array($output)) {
            $output = array();
        }
        exec($cmd, $output, $retval);
    }
    return $retval;
}

/**
 * Comando de shell que ejecuta $argv como $user (el usuario asterisk sin privilegios),
 * como lo hace run_as_asterisk en amportal e tlaniapbx_engine: runuser abandona root, setsid separa
 * el comando de la terminal de control de root (sin TIOCSTI en la
 * tty de root) y -w devuelve su estado de salida. Cada argumento se pasa
 * literalmente (escapeshellarg). install_amp se ejecuta como root y las herramientas de AMPBIN, los
 * archivos install.php de los módulos y el bootstrap PHP que cargan son escribibles
 * por el usuario asterisk, por lo que nunca deben ejecutarse como root.
 *
 * @param string $user nombre de usuario; se rechaza (false) a menos que sea un nombre simple
 * @param array $argv comando y argumentos
 * @return string|false la línea de comandos, o false cuando $user no es utilizable
 */
function install_as_user_command($user, array $argv) {
    if (!is_string($user) || !preg_match('/^[A-Za-z_][A-Za-z0-9_.-]*\$?$/', $user) || !count($argv)) {
        return false;
    }
    $cmd = 'setsid -w runuser -u '.escapeshellarg($user).' --';
    foreach ($argv as $arg) {
        $cmd .= ' '.escapeshellarg((string) $arg);
    }
    return $cmd;
}

/**
 * Ejecutar $argv como el usuario de instalación ($runas_uid, establecido por root en la
 * línea de comandos de install_amp, por defecto asterisk) mediante install_as_user_command(). $mode es 'exec' (salida
 * recogida en $output), 'system' o 'passthru'. El usuario debe existir y tener un
 * uid y un gid primario distintos de 0; de lo contrario no se
 * ejecuta nada y se devuelve 126, como run_as_asterisk.
 *
 * @return int el estado de salida del comando
 */
function install_run_as_user(array $argv, $mode = 'exec', &$output = null) {
    $cmd = install_user_command_checked($argv);
    if ($cmd === false) {
        return 126;
    }
    $retval = 0;
    if ($mode === 'system') {
        system($cmd, $retval);
    } elseif ($mode === 'passthru') {
        passthru($cmd, $retval);
    } else {
        if (!is_array($output)) {
            $output = array();
        }
        exec($cmd, $output, $retval);
    }
    return $retval;
}

/**
 * La línea install_as_user_command() para $argv como el usuario de instalación ($runas_uid, por defecto
 * asterisk), o false (registrado como un error de instalación) cuando ese usuario no
 * existe o tiene uid/gid 0.
 *
 * @return string|false
 */
function install_user_command_checked(array $argv) {
    global $runas_uid;
    $user = isset($runas_uid) ? (string) $runas_uid : 'asterisk';
    $pw = function_exists('posix_getpwnam') ? posix_getpwnam($user) : false;
    $cmd = install_as_user_command($user, $argv);
    if ($cmd === false || !is_array($pw) || $pw['uid'] === 0 || $pw['gid'] === 0) {
        install_error("will not run ".(count($argv) ? $argv[0] : '(nothing)')." as '$user' (unknown user, uid/gid 0 or not a user name)");
        return false;
    }
    return $cmd;
}

/**
 * install_run_as_user() con $input en la entrada estándar del comando; su salida estándar
 * y de error se devuelven en $output (una sola cadena).
 *
 * @return int el estado de salida del comando (126: rechazado, no se ejecutó nada)
 */
function install_run_as_user_stdin(array $argv, $input, &$output = null) {
    $output = '';
    $cmd = install_user_command_checked($argv);
    if ($cmd === false) {
        return 126;
    }
    $proc = proc_open($cmd.' 2>&1', array(0 => array('pipe', 'r'), 1 => array('pipe', 'w')), $pipes);
    if (!is_resource($proc)) {
        return 127;
    }
    // el comando lee toda su entrada antes de escribir nada
    $len = strlen($input);
    for ($off = 0; $off < $len; $off += $n) {
        $n = @fwrite($pipes[0], substr($input, $off, 65536));
        if (!$n) {
            break;
        }
    }
    fclose($pipes[0]);
    $output = (string) stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    return proc_close($proc);
}

/** Imprimir una línea mediante out() de install_amp cuando exista. */
function install_say($msg) {
    if (function_exists('out')) {
        out($msg);
    } else {
        fwrite(STDERR, $msg."\n");
    }
}

/**
 * Informar un error de instalación: se imprime ahora como "ERROR: ...", y se guarda para
 * que install_finish() lo informe de nuevo y haga que install_amp termine con 1.
 */
function install_error($msg) {
    global $install_errors;
    if (!isset($install_errors) || !is_array($install_errors)) {
        $install_errors = array();
    }
    $install_errors[] = $msg;
    install_say("ERROR: ".$msg);
}

/** Fin de install_amp: listar los errores registrados y terminar con 1 si hay alguno. */
function install_finish() {
    global $install_errors;
    if (!empty($install_errors)) {
        install_say(count($install_errors)." error(s) during the install:");
        foreach ($install_errors as $msg) {
            install_say(" - ".$msg);
        }
        exit(1);
    }
}

/**
 * Ejecutar un paso de instalación como el usuario de instalación (install_run_as_user) y registrar un estado de
 * salida distinto de cero como un error de instalación que nombra $what. Devuelve el estado.
 */
function install_step(array $argv, $what, $mode = 'exec', &$output = null) {
    $output = array();
    $retval = install_run_as_user($argv, $mode, $output);
    // 126 (abandono de privilegios rechazado) ya lo registra install_user_command_checked()
    if ($retval != 0 && $retval != 126) {
        install_error("$what failed (exit $retval)");
        foreach ((array) $output as $line) {
            install_say("  ".$line);
        }
    } elseif ($retval == 126) {
        install_say("  ($what not done)");
    }
    return $retval;
}

/** True cuando este proceso se ejecuta como root. */
function install_is_root() {
    return function_exists('posix_geteuid') && posix_geteuid() === 0;
}

/*
 * Operaciones de archivos en directorios que controla el usuario asterisk.
 *
 * AMPWEBROOT, AMPBIN, ASTETCDIR, ASTVARLIBDIR ... son propiedad del usuario asterisk y sus rutas
 * vienen de ajustes escribibles por asterisk (amportal.conf, asterisk.conf). Una escritura de root
 * allí sigue cualquier enlace simbólico que ese usuario haya plantado (hacia /etc/shadow, /etc/profile.d,
 * ...). install_file_ops() ejecuta una lista de operaciones como el usuario de instalación cuando
 * quien llama es root (en un solo proceso PHP iniciado mediante install_run_as_user_stdin(),
 * desde este archivo propiedad de root), y en el propio proceso en
 * caso contrario (el instalador del módulo framework ya se ejecuta como asterisk). Las
 * operaciones nunca escriben a través de un enlace simbólico en el destino: los
 * archivos se escriben en un nuevo archivo temporal (O_EXCL) y se renombran
 * sobre él, lo que reemplaza un enlace en lugar de seguirlo.
 *
 * Operaciones (arrays): mkdir
 *   path, mode (int), recursive (bool) copy src,
 *   dst, mode (int|null: conservar el modo del archivo existente), backup
 *           (string|null: renombrar primero un dst existente a dst.backup) symlink target,
 *   dst (reemplaza dst) write dst,
 *   data (base64), mode (int|null) read path; el
 *   resultado (base64) está en results[index] md5 path; results[index]
 *   es el md5 de un archivo regular, o 'none' en caso
 * contrario. Devuelve array('errors' => lista de mensajes, 'results' => array,
 * 'failed' => índices de las operaciones que fallaron).
 */
/**
 * Lado root de install_file_ops(): cuando el primer componente faltante de $dir está en un
 * directorio que solo root puede escribir (propiedad de root, sin escritura de grupo
 * ni de todos, no un enlace simbólico), crear ese único directorio como root y
 * hacer lchown al usuario de instalación. Los niveles más profundos se dejan al
 * worker. Cualquier otro caso (directorio existente, padre escribible por asterisk) se deja intacto.
 * Devuelve null, o un mensaje de error cuando el directorio se creó pero no
 * se pudo entregar al usuario de instalación (entonces se elimina de nuevo: un directorio
 * propiedad de root allí haría fallar en silencio toda escritura posterior en él).
 */
function install_root_prepare_parent($dir) {
    global $runas_uid, $runas_gid;
    static $done = array();
    $dir = rtrim($dir, '/');
    if ($dir === '' || $dir[0] !== '/' || isset($done[$dir])) {
        return null;
    }
    $done[$dir] = true;
    // encontrar el primer componente faltante
    $missing = $dir;
    $parent = dirname($missing);
    while (!file_exists($parent) && !is_link($parent) && $parent !== '/') {
        $missing = $parent;
        $parent = dirname($missing);
    }
    if (file_exists($missing) || is_link($missing)) {
        return null;
    }
    clearstatcache();
    $st = @lstat($parent);
    if ($st === false || is_link($parent) || !is_dir($parent)
        || $st['uid'] !== 0 || ($st['mode'] & 0022) !== 0) {
        return null; // no es un directorio exclusivo de root: lo decide el worker
    }
    if (!@mkdir($missing, 0755)) {
        return null; // el worker informa lo que no puede crear
    }
    $user = isset($runas_uid) && $runas_uid !== '' ? $runas_uid : 'asterisk';
    $group = isset($runas_gid) && $runas_gid !== '' ? $runas_gid : $user;
    if (@lchown($missing, $user) && @lchgrp($missing, $group)) {
        return null;
    }
    $err = "cannot give $missing to $user:$group";
    if (!@rmdir($missing)) {
        $err .= " (and cannot remove it: it stays root-owned)";
    }
    return $err;
}

function install_file_ops(array $ops) {
    if (!count($ops)) {
        return array('errors' => array(), 'results' => array(), 'failed' => array());
    }
    $ops = array_values($ops);
    if (!install_is_root()) {
        return install_apply_file_ops($ops);
    }
    // el worker asterisk no puede crear el primer directorio faltante bajo un
    // padre exclusivo de root (p. ej. /var/www/html, restablecido a root:root 755 por
    // systemd-tmpfiles en cada arranque): root crea solo ese nivel y lo entrega
    // al usuario de instalación; no se puede intercambiar porque asterisk no puede
    // escribir en el padre
    $prep_errors = array();
    foreach ($ops as $op) {
        foreach (array('path', 'dst') as $k) {
            if (isset($op[$k]) && is_string($op[$k]) && $op[$k] !== '') {
                $err = install_root_prepare_parent($op['op'] === 'mkdir' && $k === 'path' ? $op[$k] : dirname($op[$k]));
                if ($err !== null) {
                    $prep_errors[] = $err;
                }
            }
        }
    }
    $all = array_keys($ops);
    $input = json_encode($ops, JSON_UNESCAPED_SLASHES);
    if ($input === false) {
        return array('errors' => array_merge($prep_errors, array('file operations not run: a path is not valid UTF-8')),
            'results' => array(), 'failed' => $all);
    }
    $php = PHP_BINARY != '' ? PHP_BINARY : 'php';
    // sin -n: las extensiones compartidas (json en algunos builds de PHP)
    // vienen del php.ini/php.d propiedad de root; solo se limpian los hooks prepend/append
    $rc = install_run_as_user_stdin(array($php, '-d', 'auto_prepend_file=', '-d', 'auto_append_file=', '-d', 'display_errors=stderr', '-r',
        'require $argv[1]; exit(install_file_ops_worker());', __FILE__), $input, $output);
    // la salida del worker no es de confianza (se ejecuta como el usuario asterisk): solo JSON
    $result = null;
    $other = array();
    foreach (explode("\n", $output) as $line) {
        if (strpos($line, install_file_ops_mark()) === 0) {
            $result = json_decode(substr($line, strlen(install_file_ops_mark())), true);
        } elseif (trim($line) !== '') {
            $other[] = $line;
        }
    }
    if (!is_array($result) || !isset($result['errors']) || !is_array($result['errors'])) {
        $why = $rc == 126 ? 'privilege drop refused' : "exit $rc".(count($other) ? ': '.implode(' | ', array_slice($other, 0, 5)) : '');
        return array('errors' => array_merge($prep_errors, array(count($ops)." file operation(s) not done ($why)")),
            'results' => array(), 'failed' => $all);
    }
    foreach ($other as $line) {
        install_say($line);
    }
    $result['errors'] = array_merge($prep_errors, array_map('strval', $result['errors']));
    if (!isset($result['results']) || !is_array($result['results'])) {
        $result['results'] = array();
    }
    // qué operaciones fallaron: los índices del worker, todos si informó
    // errores sin una lista utilizable
    $failed = array();
    if (isset($result['failed']) && is_array($result['failed'])) {
        foreach ($result['failed'] as $i) {
            if (is_int($i) && isset($ops[$i])) {
                $failed[$i] = $i;
            }
        }
    }
    if (!count($failed) && count($result['errors']) > count($prep_errors)) {
        $failed = $all;
    }
    $result['failed'] = array_values($failed);
    return $result;
}

function install_file_ops_mark() {
    return 'IPBX-FILE-OPS-RESULT ';
}

/** Punto de entrada del worker de operaciones de archivos: operaciones JSON por stdin. */
function install_file_ops_worker() {
    $ops = json_decode((string) stream_get_contents(STDIN), true);
    if (is_array($ops)) {
        $result = install_apply_file_ops($ops);
    } else {
        $result = array('errors' => array('invalid file operation list'), 'results' => array());
    }
    echo install_file_ops_mark(), json_encode($result, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE), "\n";
    return count($result['errors']) ? 1 : 0;
}

/** Ejecutar las operaciones de archivos en este proceso (ver install_file_ops()). */
function install_apply_file_ops(array $ops) {
    $errors = array();
    $results = array();
    $failed = array();
    foreach ($ops as $i => $op) {
        $result = null;
        $err = is_array($op) ? install_apply_file_op($op, $result) : 'invalid file operation';
        if ($err !== null) {
            $errors[] = $err;
            $failed[] = $i;
        } elseif ($result !== null) {
            $results[$i] = $result;
        }
    }
    return array('errors' => $errors, 'results' => $results, 'failed' => $failed);
}

/** Una operación de archivo; devuelve null o un mensaje de error. */
function install_apply_file_op(array $op, &$result) {
    $kind = isset($op['op']) ? $op['op'] : '';
    $mode = isset($op['mode']) ? (int) $op['mode'] : null;
    switch ($kind) {
    case 'mkdir':
        $path = (string) $op['path'];
        clearstatcache(true, $path);
        if (is_dir($path)) {
            return null;
        }
        return @mkdir($path, $mode === null ? 0755 : $mode, !empty($op['recursive'])) ? null : "cannot create directory $path";
    case 'copy':
        $dst = (string) $op['dst'];
        if (isset($op['backup']) && (string) $op['backup'] !== '' && (is_link($dst) || file_exists($dst))) {
            if (!@rename($dst, $dst.$op['backup'])) {
                return "cannot rename $dst to $dst".$op['backup'];
            }
        }
        $in = @fopen((string) $op['src'], 'rb');
        if ($in === false) {
            return "cannot read ".$op['src'];
        }
        $err = install_replace_file($dst, function ($fh) use ($in) {
            return stream_copy_to_stream($in, $fh) !== false;
        }, $mode);
        fclose($in);
        return $err;
    case 'symlink':
        $dst = (string) $op['dst'];
        if (is_link($dst) || file_exists($dst)) {
            if (!is_link($dst) && is_dir($dst)) {
                return "cannot link $dst: it is a directory";
            }
            if (!@unlink($dst)) {
                return "cannot remove $dst";
            }
        }
        return @symlink((string) $op['target'], $dst) ? null : "cannot link $dst";
    case 'write':
        $data = base64_decode((string) $op['data'], true);
        if ($data === false) {
            return "invalid data for ".$op['dst'];
        }
        return install_replace_file((string) $op['dst'], function ($fh) use ($data) {
            return fwrite($fh, $data) === strlen($data);
        }, $mode);
    case 'read':
        $path = (string) $op['path'];
        $data = is_dir($path) ? false : @file_get_contents($path);
        if ($data === false) {
            return "cannot read $path";
        }
        $result = base64_encode($data);
        return null;
    case 'md5':
        // solo archivos regulares (nunca un enlace, FIFO o dispositivo); null en caso contrario
        $path = (string) $op['path'];
        clearstatcache(true, $path);
        $st = @lstat($path);
        $result = ($st !== false && ($st['mode'] & 0170000) === 0100000) ? @md5_file($path) : false;
        $result = $result === false ? 'none' : $result;
        return null;
    }
    return "unknown file operation '$kind'";
}

/**
 * Escribir un nuevo $dst: $fill($handle) escribe el contenido en un nuevo archivo temporal junto
 * a él (creado con O_EXCL, nunca un archivo o enlace existente), que luego
 * se renombra sobre $dst. Un enlace simbólico en $dst se reemplaza, no se
 * sigue. $mode null conserva el modo de un archivo regular existente (0666 menos la
 * umask para uno nuevo). Devuelve null o un mensaje de error.
 */
function install_replace_file($dst, $fill, $mode = null) {
    clearstatcache(true, $dst);
    if (!is_link($dst) && is_dir($dst)) {
        return "cannot write $dst: it is a directory";
    }
    if ($mode === null) {
        $st = @lstat($dst);
        $mode = ($st !== false && ($st['mode'] & 0170000) === 0100000) ? $st['mode'] & 0777 : 0666 & ~umask();
    }
    $tmp = dirname($dst).'/.'.basename($dst).'.ipbx-'.bin2hex(random_bytes(6));
    $fh = @fopen($tmp, 'x');
    if ($fh === false) {
        return "cannot write $dst (cannot create a file in ".dirname($dst).")";
    }
    $ok = @chmod($tmp, 0600) && $fill($fh) && fflush($fh);
    $ok = fclose($fh) && $ok;
    $ok = $ok && @chmod($tmp, $mode) && @rename($tmp, $dst);
    if (!$ok) {
        @unlink($tmp);
        return "cannot write $dst";
    }
    return null;
}

/** Escribir $data en $path como el usuario de instalación (ver install_file_ops()). */
function install_write_file_as_user($path, $data, $mode = null) {
    $r = install_file_ops(array(array('op' => 'write', 'dst' => $path, 'data' => base64_encode($data), 'mode' => $mode)));
    foreach ($r['errors'] as $err) {
        install_error($err);
    }
    return !count($r['errors']);
}

/** Leer $path como el usuario de instalación; false (error registrado) cuando no se puede. */
function install_read_file_as_user($path) {
    $r = install_file_ops(array(array('op' => 'read', 'path' => $path)));
    foreach ($r['errors'] as $err) {
        install_error($err);
    }
    if (count($r['errors']) || !isset($r['results'][0])) {
        return false;
    }
    return base64_decode((string) $r['results'][0], true);
}

/**
 * Ejecutar las operaciones que puso en cola recursive_copy(). Aquellas cuyo destino es un
 * directorio sbin del sistema exclusivo de root (amportal en AMPSBIN) se ejecutan aquí como root;
 * todas las demás pasan por install_file_ops(). Los errores se registran (se imprimen como
 * máximo 20, una por una). Devuelve el número de operaciones fallidas.
 */
function install_run_file_queue(array $queue) {
    $user_ops = array();
    $root_ops = array();
    foreach ($queue as $op) {
        if (!empty($op['as_root'])) {
            unset($op['as_root']);
            $root_ops[] = $op;
        } else {
            $user_ops[] = $op;
        }
    }
    global $install_file_queue_failed;
    $install_file_queue_failed = array();
    $r = install_file_ops($user_ops);
    $errors = $r['errors'];
    install_file_queue_note_failed($user_ops, $r);
    if (count($root_ops)) {
        $r = install_apply_file_ops($root_ops);
        $errors = array_merge($errors, $r['errors']);
        install_file_queue_note_failed($root_ops, $r);
    }
    foreach (array_slice($errors, 0, 20) as $err) {
        install_error($err);
    }
    if (count($errors) > 20) {
        install_error((count($errors) - 20)." more file operation error(s)");
    }
    return count($errors);
}

/**
 * Agregar los destinos de las operaciones fallidas de $ops (resultado
 * $r de install_file_ops()) a $install_file_queue_failed (path => true).
 */
function install_file_queue_note_failed(array $ops, array $r) {
    global $install_file_queue_failed;
    $failed = isset($r['failed']) && is_array($r['failed']) ? $r['failed'] : array();
    if (!count($failed) && count($r['errors'])) {
        $failed = array_keys($ops); // sin detalle: puede que hayan fallado todas
    }
    foreach ($failed as $i) {
        if (!isset($ops[$i])) {
            continue;
        }
        foreach (array('dst', 'path') as $k) {
            if (isset($ops[$i][$k]) && is_string($ops[$i][$k])) {
                $install_file_queue_failed[$ops[$i][$k]] = true;
            }
        }
    }
}

/**
 * El mapa de md5 a guardar después de copiar los archivos de configuración:
 * el md5 recién distribuido ($new, path => md5) de cada archivo, salvo donde
 * falló la copia a su destino ($dst_of, path => destino): el destino sigue
 * conteniendo lo que distribuyó la instalación anterior, así que se conserva su entrada previa
 * ($prev) (ninguna si no había). Guardar solo lo que realmente se copió evita
 * que la próxima actualización tome los archivos copiados por archivos modificados localmente.
 */
function install_config_md5_merge(array $new, $prev, array $dst_of, array $failed) {
    $map = array();
    foreach ($new as $path => $md5) {
        if (isset($dst_of[$path]) && isset($failed[$dst_of[$path]])) {
            if (is_array($prev) && isset($prev[$path])) {
                $map[$path] = $prev[$path];
            }
        } else {
            $map[$path] = $md5;
        }
    }
    return $map;
}

/**
 * La ruta real de $dir cuando es un directorio sbin del sistema que solo
 * root puede cambiar (todos los componentes propiedad de root, sin escritura de grupo/todos),
 * o false en caso contrario. Solo allí escribe root mismo (amportal); AMPSBIN viene
 * de amportal.conf, escribible por asterisk, de ahí la lista fija.
 */
function install_root_sbin_dir($dir) {
    $real = realpath($dir);
    if ($real === false || !in_array($real, array('/usr/sbin', '/usr/local/sbin', '/sbin'), true)) {
        return false;
    }
    for ($p = $real; ; $p = dirname($p)) {
        $st = @lstat($p);
        if ($st === false || $st['uid'] !== 0 || ($st['mode'] & 0022)) {
            return false;
        }
        if ($p === '/') {
            return $real;
        }
    }
}

/**
 * chown -R a un directorio que creó amp_mkdir_root() hacia el usuario de TlaniaPBX:
 * nunca mediante un shell y nunca siguiendo enlaces simbólicos.
 */
function amp_mkdir_chown($directory) {
    global $runas_uid, $runas_gid;
    exec('chown -R -P -- '.escapeshellarg($runas_uid.':'.$runas_gid).' '.escapeshellarg($directory));
}

/**
 * Crear un directorio cuya ruta viene de ajustes que controla el
 * usuario asterisk (asterisk.conf, amportal.conf): como ese usuario cuando se ejecuta como root
 * (install_file_ops), de modo que se cree solo donde ese usuario podría crearlo
 * y sea propiedad suya. Devuelve false (error registrado) cuando falla.
 */
function amp_mkdir($directory, $mode = "0755", $recursive = false) {
    debug("mkdir ".$directory.", ".$mode);
    sscanf($mode, "%o", $modenum); //asume que todas las entradas son octales
    $r = install_file_ops(array(array('op' => 'mkdir', 'path' => $directory, 'mode' => $modenum, 'recursive' => (bool) $recursive)));
    foreach ($r['errors'] as $err) {
        install_error($err);
    }
    return !count($r['errors']);
}

/**
 * Crear un directorio que root escribió en las preguntas interactivas de install_amp (AMPWEBROOT,
 * AMPBIN, AMPSBIN): como root, luego chown -R al usuario de TlaniaPBX a menos
 * que $chown sea false (AMPSBIN sigue siendo de root).
 */
function amp_mkdir_root($directory, $mode = "0755", $chown = true) {
    debug("mkdir ".$directory.", ".$mode);
    sscanf($mode, "%o", $modenum);
    $ret = @mkdir($directory, $modenum, true);
    if ($ret && $chown) {
        amp_mkdir_chown($directory);
    }
    return $ret;
}

/**
 * Lectura recursiva de enlaces
 *
 * Esta función se usa para leer recursivamente un enlace simbólico hasta llegar a un directorio real
 *
 * @author Bryan Walters <bryan.walters@schmoozecom.com>
 * @params string $source - El archivo original que estamos reemplazando
 * @returns array con la fuente original que leímos y el directorio real correspondiente
 */
function recursive_readlink($source){
    $dir = dirname($source);
    $links = array();
    $ldir = null;

    while (!in_array($dir,array('.','..','','/')) && strpos('.git',$dir) == false) {
        if ($dir == $ldir) {
            break;
        }
        if (is_link($dir)) {
            $ldir = readlink($dir);
            $file = str_replace($dir, $ldir, $source);
            if (!is_link($ldir) && file_exists($file)) {
                $links[$source] = $file;
            }
        } else {
            if (file_exists($source) && !is_link(dirname($source))) {
                break;
            }
            $ldir = dirname($dir);
            $file = str_replace($dir, $ldir, $source);
            if (!is_link($ldir) && file_exists($file)) {
                $links[$source] = $file;
            }
        }
        $ldir = $dir;
        $dir = dirname($dir);
    }

    return $links;
}

/**
 * Sustitución de enlaces leídos
 *
 * Esta función se usa para sustituir enlaces simbólicos por los directorios reales donde se almacena la información
 *
 * @author Bryan Walters <bryan.walters@schmoozecom.com>
 * @params string $source - El archivo original que estamos reemplazando
 * @params array $links - Una lista de posibles reemplazos
 * @return string con la ruta real del archivo de la fuente dada
 */
function substitute_readlinks($source,$links) {
    foreach ($links as $key => $value) {
        if (strpos($source, $key) !== false) {
            $source = str_replace($key, $value, $source);
            return $source;
        }
    }
}

/** Copiar un directorio de forma recursiva
 *
 * Los destinos están en directorios que controla el usuario asterisk (y vienen de
 * sus ajustes): las copias, enlaces y directorios se ponen en cola y los
 * ejecuta install_run_file_queue() mediante install_file_ops() una vez que la llamada de nivel superior recorrió
 * todo el árbol, de modo que como root se hacen como ese usuario y
 * un enlace simbólico plantado en un destino se reemplaza, nunca se escribe
 * a través de él. Devuelve array(número de archivos, número copiados, número de operaciones fallidas).
 */
function recursive_copy($dirsourceparent, $dirdest, &$md5sums, $dirsource = "") {
    global $dryrun;
    global $check_md5s;
    global $amp_conf;
    global $asterisk_conf;
    global $install_moh;
    global $make_links;
    global $install_copy_queue;
    static $depth = 0;

    if ($depth == 0) {
        $install_copy_queue = array();
    }
    $depth++;

    $moh_subdir = isset($amp_conf['MOHDIR']) ? trim(trim($amp_conf['MOHDIR']),'/') : 'mohmp3';
    $as_root = install_is_root();

    // total de archivos, # realmente copiados
    $num_files = $num_copied = 0;

    if ($dirsource && ($dirsource[0] != "/")) $dirsource = "/".$dirsource;

    if (is_dir($dirsourceparent.$dirsource)) $dir_handle = opendir($dirsourceparent.$dirsource);

    while (isset($dir_handle) && ($file = readdir($dir_handle))) {
        if (($file!=".") && ($file!="..") && ($file != "CVS") && ($file != ".svn") && (!preg_match("/\.git/",$file))) {
            $source = $dirsourceparent.$dirsource."/".$file;
            $is_dir = is_dir($source);
            // un directorio se mapea con una '/' final, de modo que un "htdocs" de
            // nivel superior se mapea a AMPWEBROOT como lo hacen los archivos de abajo
            $destination =  $dirdest.$dirsource."/".$file.($is_dir ? "/" : "");

            if ($dirsource == "" && $file == "moh" && !$install_moh) {
                // saltar al siguiente directorio
                continue;
            }

            if(basename($dirsourceparent)=='framework' || basename($dirsourceparent)=='amp_conf' || basename($dirsourceparent)=='core') {
                $destination=str_replace("/htdocs/",trim($amp_conf["AMPWEBROOT"])."/",$destination);
                $pos = strpos($destination,"/sbin");
                $destination=substr(str_replace("/sbin",trim($amp_conf["AMPSBIN"]),$destination),(int)$pos);
                $pos = 0;
                $pos = strpos($destination,"/bin");
                $destination=substr(str_replace("/bin",trim($amp_conf["AMPBIN"]),$destination),(int)$pos);
                $pos = 0;
                $pos = strpos($destination,"/agi-bin");
                $destination=substr(str_replace("/agi-bin",trim($asterisk_conf["astagidir"]),$destination),(int)$pos);
                $pos = 0;
                // amp_conf/sounds también: sin mapear iba a /sounds
                if(basename($dirsourceparent)=='framework' || basename($dirsourceparent)=='amp_conf') {
                    $pos = strpos($destination,"/sounds");
                    $destination=substr(str_replace("/sounds",trim($asterisk_conf["astdatadir"])."/sounds",$destination),(int)$pos);
                    $pos = 0;
                }
            }
            // los siguientes son configurables en asterisk.conf
            $destination=str_replace("/astetc",trim($asterisk_conf["astetcdir"]),$destination);
            $destination=str_replace("/astvarlib",trim($asterisk_conf["astvarlibdir"]),$destination);
            $destination=str_replace("/moh",trim($asterisk_conf["astdatadir"])."/$moh_subdir",$destination);
            if ($is_dir && strlen($destination) > 1) {
                $destination = rtrim($destination, "/");
            }

            // si es un directorio, asegurar que el destino exista
            if ($is_dir) {
                if (!is_dir($destination)) {
                    if ((!$dryrun) && ($destination != "")) {
                        // Apache (www-data en Debian) debe poder recorrer cada directorio del
                        // árbol web que PHP-FPM ejecuta como asterisk: 0755 ahí, 0750 en el resto
                        $webroot = rtrim(trim($amp_conf['AMPWEBROOT']), '/');
                        $in_web = $webroot !== '' && ($destination === $webroot || strpos($destination, $webroot.'/') === 0);
                        $install_copy_queue[] = array('op' => 'mkdir', 'path' => $destination, 'mode' => $in_web ? 0755 : 0750, 'recursive' => true);
                    }
                }
            }

            //var_dump($md5sums);
            if (!$is_dir) {
                $md5_source = preg_replace("|^/?amp_conf/|", "/", $source);
                $config_file = basename($dirsourceparent) == 'amp_conf' && preg_match('#^/astetc(/|$)#', $dirsource);
                $install_new = false;

                if ($config_file && preg_match('/_custom\.conf$/', $file)) {
                    // el archivo propio del administrador: nunca se escribe
                    debug("not touching ".$destination);
                    continue;
                }
                // la salida de retrieve_conf (*_additional.conf) y los archivos que
                // core regenera (indications.conf) no son configuración del administrador
                if ($config_file && !preg_match('/_additional\.conf$/', $file) && $file !== 'indications.conf') {
                    // configuración (no regenerada por retrieve_conf)
                    $overwrite = install_config_overwrite($source, $destination, $md5_source, $md5sums, $install_new);
                } elseif ($check_md5s && !is_link($destination) && file_exists($destination) && isset($md5sums[$md5_source])
                    && ($dst_md5 = install_file_md5_as_user($destination)) !== null && $dst_md5 != $md5sums[$md5_source]) {
                    // un enlace en el destino se reemplaza sin leerlo;
                    // el destino se lee como el usuario de instalación (asterisk
                    // es dueño del directorio: un enlace o FIFO intercambiado nunca
                    // lo abre root), y lo que no es un archivo regular
                    // (sin md5) simplemente se
                    // reemplaza; verificar de nuevo usando la utilidad diff (e ignorando espacios
                    // en blanco). Este es un caso algo extremo (p. ej.,
                    // el archivo no coincide con su suma md5 de la versión
                    // anterior, pero no existen cambios sustanciales respecto a la versión actual),
                    // pero evita un aviso inútil al usuario.
                    if (checkDiff($source, $destination)) {
                        $overwrite = ask_overwrite($source, $destination);
                    } else {
                        debug("NOTE: MD5 for ".$destination." was different, but `diff` did not detect any (non-whitespace) changes: overwriting");
                        $overwrite = true;
                    }
                } else {
                    $overwrite = true;
                }

                // Estos los modifica apply_conf.sh; puede haber otros que encajen en esta categoría. Esto evita que se
                // enlacen simbólicamente y que luego los desarrolladores confirmen por descuido los cambios cuando no deberían.
                //
                $never_symlink = array("manager.conf", "vm_email.inc");

                $num_files++;
                if ($overwrite) {
                    debug(($make_links ? "link" : "copy")." ".$source." -> ".$destination);
                    if (!$dryrun) {
                        $op = array('dst' => $destination);
                        // root mismo escribe solo en un directorio sbin del
                        // sistema exclusivo de root (amportal); todo lo demás, como
                        // el usuario
                        // asterisk. Solo amp_conf/sbin/amportal, y solo en el AMPSBIN real: un
                        // directorio propiedad de asterisk con enlace simbólico a
                        // /usr/local/sbin no debe recibir herramientas propiedad de root
                        $root_dir = false;
                        if ($as_root && preg_match('#(^|/)amp_conf/sbin/amportal$#', $source)) {
                            global $amp_conf;
                            $root_dir = install_root_sbin_dir(dirname($destination));
                            $real_sbin = !empty($amp_conf['AMPSBIN']) ? realpath($amp_conf['AMPSBIN']) : false;
                            if ($root_dir !== false && $root_dir !== $real_sbin) {
                                $root_dir = false;
                            }
                        }
                        if ($root_dir !== false) {
                            $op = array('dst' => $root_dir.'/'.basename($destination), 'as_root' => true);
                        }
                        if ($make_links && !in_array(basename($source),$never_symlink)) {
                            $links = recursive_readlink($source);
                            if (!empty($links)) {
                                $op['target'] = substitute_readlinks($source,$links);
                            } else {
                                $op['target'] = dirname(__FILE__)."/".$source;
                            }
                            $op['op'] = 'symlink';
                        } else {
                            $op['op'] = 'copy';
                            $op['src'] = $source;
                            $op['mode'] = (preg_match("/\/bin/",$source) || preg_match("/\/sbin/",$source)) ? 0755 : null;
                            // sin copias .old_<date>: se conserva un archivo de
                            // configuración que el administrador cambió (.ipbxnew a su lado)
                        }
                        $install_copy_queue[] = $op;
                        $num_copied++;
                    }
                } else {
                    debug("not overwriting ".$destination);
                    if ($install_new && !$dryrun) {
                        // la nueva versión distribuida junto al archivo conservado;
                        // un .ipbxnew se reemplaza en cada actualización
                        $install_copy_queue[] = array('op' => 'copy', 'src' => $source, 'dst' => $destination.'.ipbxnew', 'mode' => null);
                    }
                }
            } else {
                //echo "recursive_copy($dirsourceparent, $dirdest, $md5sums, $dirsource/$file)";
                list($tmp_num_files, $tmp_num_copied) = recursive_copy($dirsourceparent, $dirdest, $md5sums, $dirsource."/".$file);
                $num_files += $tmp_num_files;
                $num_copied += $tmp_num_copied;
            }
        }
    }

    if (isset($dir_handle)) closedir($dir_handle);

    $depth--;
    $num_failed = 0;
    if ($depth == 0) {
        $num_failed = install_run_file_queue($install_copy_queue);
        $install_copy_queue = array();
    }

    return array($num_files, $num_copied, $num_failed);
}

/**
 * Decisión de sobrescritura para un archivo de configuración distribuido en amp_conf/astetc, como
 * %config(noreplace) del RPM (cada rpm -U vuelve a ejecutar install_amp):
 *  - sin destino (instalación nueva, o eliminado): se escribe;
 *  - destino igual a la nueva versión distribuida: no hay nada que hacer;
 *  - destino igual a la versión que distribuyó
 *    la instalación anterior ($install_config_md5_prev, el mapa que escribió install_config_md5_save(); el
 *    upgrades/<version>.md5 heredado en $md5sums en caso contrario): se actualiza;
 *  - en caso contrario (firstboot, la GUI o el administrador lo cambió,
 *    o no existe registro): se conserva, y cuando la versión distribuida
 *    cambió se establece $install_new para que quien llama la escriba junto a
 *    él como <file>.ipbxnew; el archivo se lista en $install_config_kept (path => si
 * se escribe un .ipbxnew). --force-overwrite ($check_md5s false) y un enlace en el
 * destino (se reemplaza, nunca se lee) mantienen la sobrescritura simple. El nuevo
 * md5 distribuido se registra en $install_config_md5_new en ambos casos. El destino vive
 * en un directorio propiedad de asterisk: se lee como ese usuario (install_file_ops).
 *
 * @return bool true para escribir el archivo distribuido sobre el destino
 */
function install_config_overwrite($source, $destination, $md5_source, $md5sums, &$install_new) {
    global $check_md5s, $install_config_md5_prev, $install_config_md5_new, $install_config_kept, $install_config_fresh;
    global $install_config_md5_dst;
    $install_new = false;
    $src_md5 = md5_file($source);
    if (!is_array($install_config_md5_new)) {
        $install_config_md5_new = array();
    }
    if (!is_array($install_config_md5_dst)) {
        $install_config_md5_dst = array();
    }
    if ($src_md5 !== false) {
        $install_config_md5_new[$md5_source] = $src_md5;
        $install_config_md5_dst[$md5_source] = $destination;
    }
    if (!$check_md5s || is_link($destination) || !file_exists($destination)) {
        return true;
    }
    $dst_md5 = install_file_md5_as_user($destination);
    if ($dst_md5 !== null && $dst_md5 === $src_md5) {
        return false;
    }
    if (is_array($install_config_md5_prev) && isset($install_config_md5_prev[$md5_source])) {
        $prev = $install_config_md5_prev[$md5_source];
    } elseif (isset($md5sums[$md5_source])) {
        $prev = $md5sums[$md5_source];
    } else {
        $prev = null;
    }
    if ($dst_md5 !== null && $prev !== null && $dst_md5 === $prev) {
        return true;
    }
    // instalación nueva (BD de TlaniaPBX vacía): lo que hay sin registro lo
    // dejó el paquete de Asterisk (configs de ejemplo), no un administrador
    if ($prev === null && !empty($install_config_fresh)) {
        return true;
    }
    // cdr.conf lo creaba vacío retrieve_conf (touch): sin ningún ajuste (vacío o solo
    // comentarios y líneas en blanco) no es configuración del administrador
    if ($dst_md5 !== null && $md5_source === '/astetc/cdr.conf' && install_config_is_blank_as_user($destination)) {
        return true;
    }
    // cambiado localmente (o desconocido): conservarlo
    $install_new = ($prev === null || $prev !== $src_md5);
    if (!is_array($install_config_kept)) {
        $install_config_kept = array();
    }
    $install_config_kept[$destination] = $install_new;
    return false;
}

/**
 * md5 de un archivo regular en un directorio que controla el usuario asterisk, leído como
 * ese usuario cuando quien llama es root; null cuando no es un archivo regular o no
 * se puede leer.
 */
function install_file_md5_as_user($path) {
    $r = install_file_ops(array(array('op' => 'md5', 'path' => $path)));
    if (count($r['errors']) || !isset($r['results'][0]) || !is_string($r['results'][0])
        || !preg_match('/^[a-f0-9]{32}$/', $r['results'][0])) {
        return null;
    }
    return $r['results'][0];
}

/**
 * true cuando el archivo de configuración $path (un archivo regular) no tiene ningún ajuste: está
 * vacío o solo tiene comentarios («;») y líneas en blanco. Se lee como el usuario de instalación
 * (install_file_ops), igual que install_file_md5_as_user(); false si no se puede leer.
 */
function install_config_is_blank_as_user($path) {
    $r = install_file_ops(array(array('op' => 'read', 'path' => $path)));
    if (count($r['errors']) || !isset($r['results'][0]) || !is_string($r['results'][0])) {
        return false;
    }
    $data = base64_decode($r['results'][0], true);
    if ($data === false) {
        return false;
    }
    foreach (preg_split('/\r\n|\r|\n/', $data) as $line) {
        $line = trim($line);
        if ($line !== '' && $line[0] !== ';') {
            return false;
        }
    }
    return true;
}

/**
 * Escribir el mapa de md5 de los archivos de configuración distribuidos (se lee de
 * vuelta con read_md5_file() en la próxima instalación). $file está en el árbol de código
 * fuente propiedad de root (upgrades/), así que root lo escribe directamente. Devuelve false si falla.
 */
function install_config_md5_save($file, array $map) {
    ksort($map);
    $data = '';
    foreach ($map as $path => $md5) {
        if (preg_match('/^[a-f0-9]{32}$/', $md5) && strpbrk($path, "\r\n") === false) {
            $data .= $md5.'  '.ltrim($path, '/')."\n";
        }
    }
    $tmp = $file.'.tmp';
    @unlink($tmp);
    // 0644 sea cual sea la umask de root: install_modules copia el árbol de
    // framework, incluido este archivo, como el usuario asterisk (solo contiene md5)
    if (@file_put_contents($tmp, $data) !== strlen($data) || !@chmod($tmp, 0644) || !@rename($tmp, $file)) {
        @unlink($tmp);
        return false;
    }
    return true;
}

/**
 * install_step() con $input en la entrada estándar del comando en lugar de en sus
 * argumentos (los secretos no deben verse en ps). Devuelve el estado de salida.
 */
function install_step_stdin(array $argv, $input, $what) {
    $output = '';
    $retval = install_run_as_user_stdin($argv, $input, $output);
    if ($retval != 0 && $retval != 126) {
        install_error("$what failed (exit $retval)");
        foreach (explode("\n", trim($output)) as $line) {
            install_say("  ".$line);
        }
    } elseif ($retval == 126) {
        install_say("  ($what not done)");
    }
    return $retval;
}

/** Establecer AMPMGRPASS como el usuario de instalación, con la contraseña por stdin (no por argv). */
function install_set_manager_password($ampbin, $password) {
    return install_step_stdin(array($ampbin."/tlaniapbx_setting", 'AMPMGRPASS', '-'), $password."\n", "tlaniapbx_setting AMPMGRPASS");
}

function read_md5_file($filename) {
    $md5 = array();
    if (file_exists($filename)) {
        foreach (file($filename) as $line) {
            if (preg_match("/^([a-f0-9]{32})\s+(.*)$/", $line, $matches)) {
                $md5[ "/".$matches[2] ] = $matches[1];
            }
        }
    }
    return $md5;
}

/** Incluir un archivo .php.
 * Esto es una función solo para mantener un contexto separado
 */
function run_included($file) {
    global $db;
    global $amp_conf;

    include($file);
}

function install_sqlupdate( $version, $file )
{
    global $db;
    global $dryrun;

    out("-> Running SQL script ".UPGRADE_DIR."/".$version."/".$file);
    // ejecutar script sql
    $fd = fopen(UPGRADE_DIR."/".$version."/".$file, "r");
    $data = "";
    while (!feof($fd)) {
        $data .= fread($fd, 1024);
    }
    fclose($fd);

    preg_match_all("/((SELECT|INSERT|UPDATE|DELETE|CREATE|DROP|ALTER).*);\s*\n/Us", $data, $matches);

    foreach ($matches[1] as $sql) {
        debug($sql);
        if (!$dryrun) {
            $result = $db->query($sql);
            if(DB::IsError($result)) {
                fatal($result->getDebugInfo()."\" while running ".$file."\n");
            }
        }
    }
}

/********************************************************************************************************************/
/*                          AJUSTES DE TLANIAPBX (AMPORTAL.CONF) DEFINIDOS AQUÍ                                           */
/********************************************************************************************************************/
//
// TODO: encontrar una buena forma de extraer las cadenas de localización requeridas para que las recojan las herramientas
//
// tlaniapbx_settings_init()
// aquí es donde inicializamos todos los tlaniapbx_settings (amportal.conf). Esto se ejecutará con install_amp y cada vez que ejecutemos el
// instalador de framework, así que aquí se pueden agregar ajustes nuevos que valen para todo el framework. Podría
// tener sentido separarlo, pero por ahora lo dejamos aquí, ya que esto ya es parte de la infraestructura
// que usan tanto install_amp como el script de instalación/actualización de framework.
//
// La siguiente consulta mysql exporta el archivo csv:
//
// select category,keyword,value,options,name,description,emptyok,level,readonly,type from tlaniapbx_settings where module ='' order by category,keyword INTO OUTFILE '/tmp/settings.csv' FIELDS ENCLOSED BY '"' TERMINATED BY ',' ESCAPED BY '"' LINES TERMINATED BY '\n';
//
/** true si algún URL de MODULE_REPO (separados por comas) apunta a los servidores del
 *  upstream anterior (sus dominios .org y .com o un subdominio), el valor que traen los sistemas actualizados.
 */
function module_repo_points_to_old_upstream($value) {
    foreach (explode(',', (string)$value) as $url) {
        $host = strtolower((string)parse_url(trim($url), PHP_URL_HOST));
        if ($host !== '' && preg_match('/(^|\.)issabel\.(org|com)$/', $host)) {
            return true;
        }
    }
    return false;
}

function tlaniapbx_settings_init($commit_to_db = false) {
    global $amp_conf;

    // install_amp se ejecuta como root: cargar las clases desde este árbol de
    // código fuente (propiedad de root), nunca desde AMPWEBROOT, que el usuario asterisk
    // puede escribir y cuya ruta viene de amportal.conf, escribible por asterisk
    if (!class_exists('tlaniapbx_conf')) {
        include_once (__DIR__.'/amp_conf/htdocs/admin/libraries/tlaniapbx_conf.class.php');
    }

    $tlaniapbx_conf =& tlaniapbx_conf::create();

    // escape explícito: omitirlo está obsoleto en PHP 8.4+ (mismo análisis que antes)
    $csv = array_map(function ($l) { return str_getcsv($l, ',', '"', '\\'); }, file('initial_settings.csv'));

    foreach($csv as $val) {
        $set = array();
        $set['category']    = array_shift($val);
        $keyword            = array_shift($val);
        $set['value']       = array_shift($val);
        $set['defaultval']  =& $set['value'];
        $set['options']     = array_shift($val);
        $set['name']        = array_shift($val);
        $set['description'] = array_shift($val);
        $set['emptyok']     = array_shift($val);
        $set['level']       = array_shift($val);
        $set['readonly']    = array_shift($val);
        $set['type']        = array_shift($val);

        if($set['type']=='fselect') {
            $optarray = unserialize($set['options']);
            $set['options']=$optarray;
        }
        $tlaniapbx_conf->define_conf_setting($keyword,$set);
    }


    // Los siguientes ajustes se usan en varios módulos anteriores a 2.9. Si se encuentran en amportal.conf, conservamos sus valores
    // hasta que se actualicen los módulos individuales y se ejecuten sus scripts de instalación, donde se proporcionará y
    // mantendrá una configuración completa (descripciones, valores por defecto, etc.). Esto da lo justo para llevar el ajuste a través
    // de la migración, ya que la mayoría de las actualizaciones ejecutarán framework o install_amp seguidos de los scripts de
    // instalación de los módulos.
    //
    $module_migrate['AMPPLAYKEY'] = CONF_TYPE_TEXT;
    $module_migrate['AMPBACKUPEMAILFROM'] = CONF_TYPE_TEXT;
    $module_migrate['AMPBACKUPSUDO'] = CONF_TYPE_BOOL;
    $module_migrate['USEQUEUESTATE'] = CONF_TYPE_BOOL;
    $module_migrate['DASHBOARD_INFO_UPDATE_TIME'] = CONF_TYPE_INT;
    $module_migrate['DASHBOARD_STATS_UPDATE_TIME'] = CONF_TYPE_INT;
    $module_migrate['SSHPORT'] = CONF_TYPE_INT;
    $module_migrate['MAXCALLS'] = CONF_TYPE_INT;
    $module_migrate['AMPMPG123'] = CONF_TYPE_BOOL;

    $mod_set['value'] = '';
    $mod_set['defaultval'] = '';
    $mod_set['readonly'] = 0;
    $mod_set['hidden'] = 1;
    $mod_set['level'] = 10;
    $mod_set['module'] = '';
    $mod_set['category'] = 'Under Migration';
    $mod_set['emptyok'] = 1;
    $mod_set['description'] = 'This setting is being migrated and will be initialized by its module install script on upgrade.';
    foreach ($module_migrate as $setting => $type) {
        if (isset($amp_conf[$setting])  && !$tlaniapbx_conf->conf_setting_exists($setting)) {
            $val = $amp_conf[$setting];

            // como esto vino de un archivo conf, cambiar cualquier 'false' que de otro modo se convertiría en true
            //
            if ($type == CONF_TYPE_BOOL) switch (strtolower($val)) {
case 'false':
case 'no':
case 'off':
    $val = false;
    break;
            }
            $mod_set['value'] = $val;
            $mod_set['type'] = $type;
            $tlaniapbx_conf->define_conf_setting($setting,$mod_set);
        }
    }

    // un sistema actualizado conserva el repositorio de módulos del upstream anterior; se vacía
    // para que Module Admin no lo consulte (los módulos se actualizan con apt). Un repositorio
    // propio del administrador se respeta.
    if (module_repo_points_to_old_upstream($tlaniapbx_conf->get_conf_setting('MODULE_REPO'))) {
        $tlaniapbx_conf->set_conf_values(array('MODULE_REPO' => ''), false, true);
    }
    // los logos que apuntan al sitio del upstream anterior pasan al sitio del proyecto
    // (valor vacío) y el autor de los PDF de fax deja de ser ese sitio
    foreach (array('BRAND_IMAGE_TLANIAPBX_LINK_LEFT', 'BRAND_IMAGE_TLANIAPBX_LINK_FOOT') as $k) {
        if (module_repo_points_to_old_upstream($tlaniapbx_conf->get_conf_setting($k))) {
            $tlaniapbx_conf->set_conf_values(array($k => ''), false, true);
        }
    }
    if ($tlaniapbx_conf->get_conf_setting('PDFAUTHOR') === 'www.'.'issabel'.'.org') {
        $tlaniapbx_conf->set_conf_values(array('PDFAUTHOR' => 'TlaniaPBX'), false, true);
    }
    // el logotipo de la barra de menú que apuntaba al tema tania3 (ya no se instala) pasa al emblema del tema
    // tlania; un logotipo propio del administrador se respeta
    if ($tlaniapbx_conf->get_conf_setting('BRAND_IMAGE_TANGO_LEFT') === '../themes/tania3/images/tania/tania-mark.png') {
        $tlaniapbx_conf->set_conf_values(array('BRAND_IMAGE_TANGO_LEFT' => '../themes/tlania/images/tlania/logo/emblema.svg'), false, true);
    }

    if ($commit_to_db) {
        $tlaniapbx_conf->commit_conf_settings();
    }

    //Asegurar que no se establezca el valor de nuevo porque no hace falta,
    //y también para evitar bucles
    if($tlaniapbx_conf->get_conf_setting('CRONMAN_UPDATES_CHECK') && file_exists(__DIR__.'/amp_conf/htdocs/admin/libraries/cronmanager.class.php')) {
        if(!class_exists('cronmanager')) {
            include(__DIR__.'/amp_conf/htdocs/admin/libraries/cronmanager.class.php');
        }
        global $db;
        if(is_array($db->tableInfo('cronmanager'))) {
           $cm =& cronmanager::create($db);
           $cm->enable_updates();
        }
    }

}

/** Estado de tlaniapbx_settings para install_amp: false si la tabla no se puede leer; si no,
 *  array('present' => palabras clave guardadas, 'missing' => las de initial_settings.csv que faltan,
 *  'initialized' => true solo si no falta ninguna). commit_conf_settings() escribe un REPLACE por
 *  ajuste con autocommit: un install_amp matado a mitad de camino (corte de luz, kill -9) deja la
 *  tabla vacía o a medio llenar, y la ejecución siguiente debe tratarla como no inicializada
 *  (antes un count(*) >= 5 la daba por inicializada y fallaba con "Unknown Setting").
 */
function tlaniapbx_settings_state() {
    global $db;

    $present = $db->getCol("SELECT keyword FROM tlaniapbx_settings");
    if (DB::IsError($present) || !is_array($present)) {
        return false;
    }
    $wanted = array();
    // relativo como en tlaniapbx_settings_init(): install_amp hace chdir(__DIR__)
    foreach (file('initial_settings.csv') as $line) {
        $row = str_getcsv($line, ',', '"', '\\');
        if (isset($row[1]) && $row[1] !== '') {
            $wanted[] = $row[1];
        }
    }
    $missing = array_values(array_diff($wanted, $present));
    return array('present' => $present, 'missing' => $missing, 'initialized' => empty($missing));
}

/** --set-tlaniapbx-settings: pasa a tlaniapbx_settings los valores de amportal.conf, solo de las
 *  palabras clave que no estaban guardadas antes de esta ejecución ($present): un valor que ya
 *  existía (de una instalación completa o de una ejecución anterior interrumpida) nunca se pisa.
 *  Devuelve las palabras clave establecidas.
 */
function tlaniapbx_settings_import($amp_conf_file, $present) {
    $tlaniapbx_conf =& tlaniapbx_conf::create();
    $present = array_flip($present);
    $set = array();
    foreach ($amp_conf_file as $keyword => $value) {
        if (isset($present[$keyword])) {
            out("tlaniapbx setting [$keyword] already stored, kept");
        } elseif ($tlaniapbx_conf->conf_setting_exists($keyword)) {
            $tlaniapbx_conf->set_conf_values(array($keyword => $value),true,true);
            out("tlaniapbx setting [$keyword] set to [$value]");
            $set[] = $keyword;
        } else {
            out("tlaniapbx setting [$keyword] DOES NOT EXIST, can't set to [$value]");
        }
    }
    return $set;
}

/** Asegurar que /etc/odbc.ini defina los DSN de unixODBC a
 *  los que apunta res_odbc.conf: core genera res_odbc_additional.conf con las
 *  conexiones "asterisk" (dsn "asterisk") y "asteriskcdrdb" (dsn "MySQL-asteriskcdrdb"), que
 *  alimentan cdr_adaptive_odbc, cel_odbc y func_odbc.
 *
 *  Idempotente: las secciones DSN ya presentes en el archivo nunca se tocan, solo se
 *  agregan las que faltan. Aquí no se escriben credenciales (res_odbc pasa usuario/contraseña
 *  por sí mismo), pero los sitios pueden agregarlas a mano: un archivo nuevo se
 *  crea 0640 root:<grupo asterisk>; un archivo existente conserva su propietario, grupo y modo.
 *  El archivo solo se toca cuando faltan DSN, y entonces se reemplaza de
 *  forma atómica (archivo temporal en el mismo directorio + rename), o se reescribe
 *  en el lugar cuando el directorio no es escribible pero el archivo sí.
 *
 *  Devuelve 'added' cuando se escribieron DSN, 'unchanged' cuando no faltaba nada,
 *  'error' cuando no se pudo leer o escribir el archivo.
 */
/**
 * Reescribir $file en el lugar con $new (no es posible un archivo temporal:
 * su directorio no es escribible) y verificarlo leyéndolo de vuelta. Ante una escritura
 * fallida o corta se vuelve a escribir el contenido $original, de modo que
 * un disco lleno no deje un odbc.ini truncado; cuando el archivo aún contiene $original
 * (la escritura falló antes de cambiarlo) no se restaura nada. $write($file, $content) devuelve true si la
 * escritura fue completa; por defecto es file_put_contents() con LOCK_EX (los tests inyectan uno).
 * Devuelve true cuando $file ahora contiene $new.
 */
function install_odbc_ini_write_in_place($file, $new, $original, $write = null) {
    if ($write === null) {
        $write = function ($file, $content) {
            return @file_put_contents($file, $content, LOCK_EX) === strlen($content);
        };
    }
    if ($write($file, $new) && @file_get_contents($file) === $new) {
        return true;
    }
    if (@file_get_contents($file) === $original) {
        return false; // no se escribió nada (p. ej. no se pudo abrir): sin restauración
    }
    if (!(@file_put_contents($file, $original, LOCK_EX) === strlen($original)
        && @file_get_contents($file) === $original)) {
        out("Could not restore the original content of $file after a failed write: check it by hand");
    }
    return false;
}

function install_odbc_ini($amp_conf, $file = '/etc/odbc.ini') {
    $host = !empty($amp_conf['AMPDBHOST']) ? $amp_conf['AMPDBHOST'] : 'localhost';
    $dsns = array(
        'asterisk' => !empty($amp_conf['AMPDBNAME']) ? $amp_conf['AMPDBNAME'] : 'asterisk',
        'MySQL-asteriskcdrdb' => !empty($amp_conf['CDRDBNAME']) ? $amp_conf['CDRDBNAME'] : 'asteriskcdrdb',
    );

    // MariaDB Connector/ODBC: primero la biblioteca del controlador de la capa de plataforma
    // (file.odbc_mariadb_driver, odbc-mariadb en Debian 13), luego los candidatos anteriores; sin
    // ninguno de ellos, el nombre de sección del controlador registrado en odbcinst.ini (odbc.mariadb_driver_name:
    // "MariaDB Unicode" en Debian 13).
    if (!class_exists('TlaniaPlatform', false)) {
        require_once '/usr/share/tlania/libs/TlaniaPlatform.class.php';
    }
    $driver = TlaniaPlatform::get('odbc.mariadb_driver_name');
    foreach (array(TlaniaPlatform::get('file.odbc_mariadb_driver'), '/usr/lib64/libmaodbc.so', '/usr/lib/libmaodbc.so', '/usr/lib64/mariadb/libmaodbc.so') as $lib) {
        if (file_exists($lib)) {
            $driver = $lib;
            break;
        }
    }
    $socket = '';
    if ($host == 'localhost') {
        foreach (array(TlaniaPlatform::get('file.mariadb_socket'), '/var/lib/mysql/mysql.sock', '/run/mysqld/mysqld.sock') as $sock) {
            if (file_exists($sock)) {
                $socket = $sock;
                break;
            }
        }
    }

    // escribir a través de un enlace simbólico hacia su destino; rename() reemplazaría el enlace
    if (is_link($file)) {
        $target = realpath($file);
        if ($target === false) {
            out("Could not resolve the $file symlink, ODBC DSNs not checked");
            return 'error';
        }
        $file = $target;
    }
    $exists = file_exists($file);
    $current = $exists ? @file_get_contents($file) : '';
    if ($current === false) {
        out("Could not read $file, ODBC DSNs not checked");
        return 'error';
    }
    preg_match_all('/^\s*\[([^\]]+)\]/m', $current, $m);
    $present = array_map('strtolower', array_map('trim', $m[1]));

    $add = '';
    foreach ($dsns as $dsn => $database) {
        if (in_array(strtolower($dsn), $present)) {
            continue;
        }
        $add .= "\n[$dsn]\n"
            . "Description = TlaniaPBX connection to the '$database' database\n"
            . "Driver = $driver\n"
            . "Server = $host\n"
            . ($socket != '' ? "Socket = $socket\n" : "Port = 3306\n")
            . "Database = $database\n"
            . "Charset = utf8mb4\n";
    }
    if ($add == '') {
        return 'unchanged';
    }
    $new = rtrim($current) == '' ? ltrim($add) : rtrim($current) . "\n" . $add;

    $euid = function_exists('posix_geteuid') ? posix_geteuid() : -1;
    if ($exists) {
        clearstatcache(true, $file);
        // unixODBC lo distribuye 0644: quitar la escritura de grupo y los bits de
        // todos, mantenerlo legible por el grupo asterisk (res_odbc lo lee como ese usuario)
        $mode = fileperms($file) & 07750 | 0040;
        $uid = fileowner($file);
        $gid = filegroup($file);
        if ($gid === 0 && !empty($amp_conf['AMPASTERISKGROUP'])) {
            $gid = $amp_conf['AMPASTERISKGROUP'];
        } elseif ($gid === 0) {
            $gid = 'asterisk';
        }
    } else {
        // se pueden agregar credenciales aquí a mano: nunca legible por todos
        $mode = 0640;
        $uid = 'root';
        $gid = !empty($amp_conf['AMPASTERISKGROUP']) ? $amp_conf['AMPASTERISKGROUP'] : 'asterisk';
    }

    $tmp = dirname($file) . '/.' . basename($file) . '.' . bin2hex(random_bytes(6));
    $fh = @fopen($tmp, 'x');
    $ok = $fh !== false;
    if ($ok) {
        // restringir antes de copiar cualquier contenido existente (posiblemente sensible)
        $ok = chmod($tmp, 0600)
            && fwrite($fh, $new) === strlen($new)
            && fflush($fh);
        $ok = fclose($fh) && $ok;
        if ($ok && $euid === 0) {
            $ok = chown($tmp, $uid) && chgrp($tmp, $gid);
        }
        $ok = $ok && chmod($tmp, $mode) && rename($tmp, $file);
        if (!$ok) {
            @unlink($tmp);
        }
    } elseif ($exists && is_writable($file)) {
        // el directorio no es escribible (no es posible un archivo temporal) pero
        // el archivo sí: reescribirlo en el lugar, restringiendo primero su modo
        $ok = @chmod($file, $mode);
        if ($ok && $euid === 0) {
            $ok = chown($file, $uid) && chgrp($file, $gid);
        }
        $ok = $ok && install_odbc_ini_write_in_place($file, $new, $current);
    }
    if (!$ok) {
        out("Could not write $file, ODBC DSNs missing: CDR/CEL will not reach the database");
        return 'error';
    }
    return 'added';
}
