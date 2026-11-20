<?php
//This file is part of IssabelPBX.

/********************************************************************************************************************/
/* issabelpbxlib.install.php
 *
 * These are used by install_amp and the framework install script to run updates
 *
 * These variables are required to be defined outside of this library. The purpose
 * of this is to allow the library to be used by both install_amp as well as the
 * framework which would potentially be accessing these from different locations.
 *
 * Examples:
 *
 * UPGRADE_DIR     dirname(__FILE__)."/upgrades"
 * MODULE_DIR      dirname(__FILE__)."/amp_conf/htdocs/admin/modules/"
 *
 * or (in framework for instance)
 *
 * MODULE_DIR      dirname(__FILE__)."/htdocs/admin/modules/"
 *
 * $debug = false;
 * $dryrun = false;
 */

function upgrade_all($version) {

    // **** Read upgrades/ directory

    outn("Checking for upgrades..");

    // read versions list from upgrades/
    $versions = array();
    $dir = opendir(UPGRADE_DIR);
    while ($file = readdir($dir)) {
        if (($file[0] != ".") && is_dir(UPGRADE_DIR."/".$file)) {
            $versions[] = $file;
        }
    }
    closedir($dir);

    // callback to use php's version_compare() to sort
    usort($versions, "version_compare_issabel");


    // find versions that are higher than the current version
    $starting_version = false;
    foreach ($versions as $check_version) {
        if (version_compare_issabel($check_version, $version) > 0) { // if check_version < version
            $starting_version = $check_version;
            break;
        }
    }

    // run all upgrades from the list of higher versions
    if ($starting_version) {
        $pos = array_search($starting_version, $versions);
        $upgrades = array_slice($versions, $pos); // grab the list of versions, starting at $starting_version
        out(count($upgrades)." found");
        run_upgrade($upgrades);

        /* Set the base version of key modules, currently core and framework, to the
         * Version packaged with this tarball, if any. The expectation is that the
         * packaging scripts will make these module version numbers the same as the
         * release plus a '.0' which can be incremented for bug fixes delivered through
         * the online system between main releases.
         *
         * added if function_exists because if this is being run from framework there is no
         * need to reset the base version.
         */
        if (function_exists('set_base_version')) {
            set_base_version();
        }

    } else {
        out("No further upgrades necessary");
    }

}

//----------------------------------
// dependencies for upgrade_all


/** Invoke upgrades
 * @param $versions array    The version upgrade scripts to run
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

//get the version number
function install_getversion() {
    global $db;
    $sql = "SELECT value FROM admin WHERE variable = 'version'";
    $results = $db->getAll($sql);
    if(DB::IsError($results)) {
        return false;
    }
    return $results[0][0];
}

/** Modules the package added after install_amp's $base_modules list, by
 *  batch. install_amp installs each batch once: with the base modules on a new
 *  install, and on the first upgrade by an install_amp that knows the batch
 *  (recorded in admin.pkg_modules_batch), so a module the admin deleted later
 *  is not brought back. motif and digium_phones are not listed: Asterisk 24
 *  has no chan_motif/res_xmpp, and res_digium_phone is a closed binary the
 *  package does not ship; both stay installable by hand.
 */
function install_added_module_batches() {
    return array(
        1 => array('accountcodepreserve', 'asternicivr', 'customerdb', 'dahdiconfig', 'dictate', 'directory',
            'dundicheck', 'fax', 'fw_langpacks', 'inventorydb', 'pbdirectory', 'phpagiconf', 'phpinfo',
            'queuemetrics', 'restart', 'superfecta'),
    );
}

/** array(modules of the batches newer than $done, batch number to record).
 *  $done is the stored admin.pkg_modules_batch value (false when unset). */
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

//set the version number
function setversion($version) {
    global $db;
    $sql = "UPDATE admin SET value = '".$version."' WHERE variable = 'version'";
    debug($sql);
    $result = $db->query($sql);
    if(DB::IsError($result)) {
        die($result->getMessage());
    }
}

/** Install a particular version
 */
function install_upgrade($version) {
    global $db;
    global $dryrun;
    global $amp_conf;

    $db_engine = $amp_conf["AMPDBENGINE"];

    if (is_dir(UPGRADE_DIR."/".$version)) {
        // sql scripts first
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

        // now non sql scripts
        $dir = opendir(UPGRADE_DIR."/".$version);
        while ($file = readdir($dir)) {
            if (($file[0] != ".") && is_file(UPGRADE_DIR."/".$version."/".$file)) {
                if ((strtolower(substr($file,-4)) == ".sql") || (strtolower(substr($file,-7)) == ".sqlite")) {
                    // sql scripts were dealt with first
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
    // diff, ignore whitespace and be quiet; $file2 (the installed copy) is in
    // a directory the asterisk user controls, so diff runs as that user
    $output = array();
    $retVal = install_read_as_user(array('diff', '-wq', '--', $file2, $file1), 'exec', $output);
    return ($retVal != 0);
}

/**
 * Run a command that only reads files in directories the install user
 * controls (diff, grep): through install_run_as_user() when the installer
 * runs as root, so a symlink, FIFO or device planted there is opened with that
 * user's rights and never root's; directly otherwise (non-root installs, like
 * install_file_ops()). The command is bounded by timeout(1) ($seconds), so a
 * FIFO cannot hang the installer. Same $mode, $output and return value as
 * install_run_as_user() (124: timed out, 126: refused, nothing ran).
 *
 * @return int the exit status of the command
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
 * Shell command that runs $argv as $user (the unprivileged asterisk user),
 * the way run_as_asterisk does in amportal and issabelpbx_engine: runuser
 * drops root, setsid detaches the command from root's controlling terminal
 * (no TIOCSTI into root's tty) and -w returns its exit status. Every argument
 * is passed literally (escapeshellarg). install_amp runs as root and the
 * tools in AMPBIN, module install.php files and the PHP bootstrap they load
 * are writable by the asterisk user, so they must never run as root.
 *
 * @param string $user  user name; refused (false) unless it is a plain name
 * @param array  $argv  command and arguments
 * @return string|false the command line, or false when $user is not usable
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
 * Run $argv as the install user ($runas_uid, set by root on the install_amp
 * command line, default asterisk) through install_as_user_command(). $mode is
 * 'exec' (output collected in $output), 'system' or 'passthru'. The user must
 * exist and have a uid and primary gid other than 0; otherwise nothing runs
 * and 126 is returned, like run_as_asterisk.
 *
 * @return int the exit status of the command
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
 * The install_as_user_command() line for $argv as the install user ($runas_uid,
 * default asterisk), or false (recorded as an install error) when that user
 * does not exist or has uid/gid 0.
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
 * install_run_as_user() with $input on the command's standard input; its
 * standard output and error are returned in $output (one string).
 *
 * @return int the exit status of the command (126: refused, nothing ran)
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
    // the command reads all of its input before it writes anything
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

/** Print a line through install_amp's out() when there is one. */
function install_say($msg) {
    if (function_exists('out')) {
        out($msg);
    } else {
        fwrite(STDERR, $msg."\n");
    }
}

/**
 * Report an install error: printed now as "ERROR: ...", and kept so that
 * install_finish() reports it again and makes install_amp exit 1.
 */
function install_error($msg) {
    global $install_errors;
    if (!isset($install_errors) || !is_array($install_errors)) {
        $install_errors = array();
    }
    $install_errors[] = $msg;
    install_say("ERROR: ".$msg);
}

/** End of install_amp: list the recorded errors and exit 1 when there is any. */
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
 * Run an install step as the install user (install_run_as_user) and record a
 * non-zero exit status as an install error naming $what. Returns the status.
 */
function install_step(array $argv, $what, $mode = 'exec', &$output = null) {
    $output = array();
    $retval = install_run_as_user($argv, $mode, $output);
    // 126 (refused drop) is already recorded by install_user_command_checked()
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

/** True when this process runs as root. */
function install_is_root() {
    return function_exists('posix_geteuid') && posix_geteuid() === 0;
}

/*
 * File operations in directories the asterisk user controls.
 *
 * AMPWEBROOT, AMPBIN, ASTETCDIR, ASTVARLIBDIR ... are owned by the asterisk
 * user and their paths come from asterisk-writable settings (amportal.conf,
 * asterisk.conf). A write by root there follows whatever symlink that user
 * planted (onto /etc/shadow, /etc/profile.d, ...). install_file_ops() runs a
 * list of operations as the install user when the caller is root (in one
 * PHP process started through install_run_as_user_stdin(), from this
 * root-owned file), and in-process otherwise (the framework module installer
 * already runs as asterisk). The operations never write through a symlink at
 * the destination: files are written to a new temporary file (O_EXCL) and
 * renamed over it, which replaces a link instead of following it.
 *
 * Operations (arrays):
 *   mkdir   path, mode (int), recursive (bool)
 *   copy    src, dst, mode (int|null: keep the existing file's mode),
 *           backup (string|null: rename an existing dst to dst.backup first)
 *   symlink target, dst (replaces dst)
 *   write   dst, data (base64), mode (int|null)
 *   read    path; the result (base64) is in results[index]
 *   md5     path; results[index] is the md5 of a regular file, else 'none'
 * Returns array('errors' => list of messages, 'results' => array,
 * 'failed' => indices of the operations that failed).
 */
/**
 * Root side of install_file_ops(): when the first missing component of $dir
 * sits in a directory that only root can write (root-owned, not group or
 * world writable, not a symlink), create that single directory as root and
 * lchown it to the install user. Deeper levels are left to the worker.
 * Anything else (existing dir, asterisk-writable parent) is left alone.
 * Returns null, or an error message when the directory was created but could
 * not be handed to the install user (it is then removed again: a root-owned
 * directory there would make every later write into it fail silently).
 */
function install_root_prepare_parent($dir) {
    global $runas_uid, $runas_gid;
    static $done = array();
    $dir = rtrim($dir, '/');
    if ($dir === '' || $dir[0] !== '/' || isset($done[$dir])) {
        return null;
    }
    $done[$dir] = true;
    // find the first missing component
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
        return null; // not a root-only directory: the worker decides
    }
    if (!@mkdir($missing, 0755)) {
        return null; // the worker reports what it cannot create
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
    // the asterisk worker cannot create the first missing directory under a
    // root-only parent (e.g. /var/www/html, reset to root:root 755 by
    // systemd-tmpfiles at every boot): root creates just that one level and
    // hands it to the install user; it cannot be swapped because asterisk
    // cannot write the parent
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
    // no -n: shared extensions (json on some PHP builds) come from the
    // root-owned php.ini/php.d; only the prepend/append hooks are cleared
    $rc = install_run_as_user_stdin(array($php, '-d', 'auto_prepend_file=', '-d', 'auto_append_file=', '-d', 'display_errors=stderr', '-r',
        'require $argv[1]; exit(install_file_ops_worker());', __FILE__), $input, $output);
    // the worker's output is untrusted (it runs as the asterisk user): JSON only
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
    // which operations failed: indices from the worker, every one when it
    // reported errors without a usable list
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

/** Entry point of the file operation worker: JSON operations on stdin. */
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

/** Run file operations in this process (see install_file_ops()). */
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

/** One file operation; returns null or an error message. */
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
        // regular files only (never a link, FIFO or device); null otherwise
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
 * Write a new $dst: $fill($handle) writes the content into a new temporary
 * file next to it (created with O_EXCL, never an existing file or link),
 * which is then renamed over $dst. A symlink at $dst is replaced, not
 * followed. $mode null keeps the mode of an existing regular file (0666 minus
 * the umask for a new one). Returns null or an error message.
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

/** Write $data to $path as the install user (see install_file_ops()). */
function install_write_file_as_user($path, $data, $mode = null) {
    $r = install_file_ops(array(array('op' => 'write', 'dst' => $path, 'data' => base64_encode($data), 'mode' => $mode)));
    foreach ($r['errors'] as $err) {
        install_error($err);
    }
    return !count($r['errors']);
}

/** Read $path as the install user; false (error recorded) when it cannot. */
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
 * Run the operations recursive_copy() queued. Those whose destination is a
 * root-only system sbin directory (amportal into AMPSBIN) run here as root;
 * all others go through install_file_ops(). Errors are recorded (at most 20
 * printed one by one). Returns the number of failed operations.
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
 * Add the destinations of the failed operations of $ops (install_file_ops()
 * result $r) to $install_file_queue_failed (path => true).
 */
function install_file_queue_note_failed(array $ops, array $r) {
    global $install_file_queue_failed;
    $failed = isset($r['failed']) && is_array($r['failed']) ? $r['failed'] : array();
    if (!count($failed) && count($r['errors'])) {
        $failed = array_keys($ops); // no detail: every one may have failed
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
 * The md5 map to save after the configuration files were copied: the newly
 * shipped md5 ($new, path => md5) of each file, except where the copy to its
 * destination ($dst_of, path => destination) failed: the destination still
 * holds what the previous install shipped, so its previous entry ($prev) is
 * kept (none when there was none). Saving only what really landed keeps the
 * next upgrade from taking the copied files for locally modified ones.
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
 * The real path of $dir when it is a system sbin directory that only root can
 * change (every component root-owned, not group/world writable), else false.
 * Only there does root itself write (amportal); AMPSBIN comes from the
 * asterisk-writable amportal.conf, hence the fixed list.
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
 * chown -R a directory amp_mkdir_root() created to the IssabelPBX user:
 * never through a shell, and never following symlinks.
 */
function amp_mkdir_chown($directory) {
    global $runas_uid, $runas_gid;
    exec('chown -R -P -- '.escapeshellarg($runas_uid.':'.$runas_gid).' '.escapeshellarg($directory));
}

/**
 * Create a directory whose path comes from settings the asterisk user
 * controls (asterisk.conf, amportal.conf): as that user when running as root
 * (install_file_ops), so it is created only where that user could create it
 * and is owned by it. Returns false (error recorded) when it fails.
 */
function amp_mkdir($directory, $mode = "0755", $recursive = false) {
    debug("mkdir ".$directory.", ".$mode);
    sscanf($mode, "%o", $modenum); //assumes all inputs are octal
    $r = install_file_ops(array(array('op' => 'mkdir', 'path' => $directory, 'mode' => $modenum, 'recursive' => (bool) $recursive)));
    foreach ($r['errors'] as $err) {
        install_error($err);
    }
    return !count($r['errors']);
}

/**
 * Create a directory root typed in the interactive install_amp questions
 * (AMPWEBROOT, AMPBIN, AMPSBIN): as root, then chown -R to the IssabelPBX
 * user unless $chown is false (AMPSBIN stays root's).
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
 * Recursive Read Links
 *
 * This function is used to recursively read symlink until we reach a real directory
 *
 * @author Bryan Walters <bryan.walters@schmoozecom.com>
 * @params string $source - The original file we are replacing
 * @returns array of the original source we read in and the real directory for it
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
 * Substitute Read Links
 *
 * This function is used to substitute symlinks, to real directories where information is stored
 *
 * @author Bryan Walters <bryan.walters@schmoozecom.com>
 * @params string $source - The original file we are replacing
 * @params array $links - A list of possible replacements
 * @return string of the real file path to the given source
 */
function substitute_readlinks($source,$links) {
    foreach ($links as $key => $value) {
        if (strpos($source, $key) !== false) {
            $source = str_replace($key, $value, $source);
            return $source;
        }
    }
}

/** Recursively copy a directory
 *
 * The destinations are in directories the asterisk user controls (and come
 * from its settings): the copies, links and directories are queued and run
 * by install_run_file_queue() through install_file_ops() once the top-level
 * call has walked the whole tree, so as root they are made as that user and
 * a symlink planted at a destination is replaced, never written through.
 * Returns array(number of files, number copied, number of failed operations).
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

    // total # files, # actually copied
    $num_files = $num_copied = 0;

    if ($dirsource && ($dirsource[0] != "/")) $dirsource = "/".$dirsource;

    if (is_dir($dirsourceparent.$dirsource)) $dir_handle = opendir($dirsourceparent.$dirsource);

    while (isset($dir_handle) && ($file = readdir($dir_handle))) {
        if (($file!=".") && ($file!="..") && ($file != "CVS") && ($file != ".svn") && (!preg_match("/\.git/",$file))) {
            $source = $dirsourceparent.$dirsource."/".$file;
            $is_dir = is_dir($source);
            // a directory is mapped with a trailing '/', so a top-level
            // "htdocs" maps to AMPWEBROOT like the files below it do
            $destination =  $dirdest.$dirsource."/".$file.($is_dir ? "/" : "");

            if ($dirsource == "" && $file == "moh" && !$install_moh) {
                // skip to the next dir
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
                // amp_conf/sounds too: unmapped it went to /sounds
                if(basename($dirsourceparent)=='framework' || basename($dirsourceparent)=='amp_conf') {
                    $pos = strpos($destination,"/sounds");
                    $destination=substr(str_replace("/sounds",trim($asterisk_conf["astdatadir"])."/sounds",$destination),(int)$pos);
                    $pos = 0;
                }
            }
            // the following are configurable in asterisk.conf
            $destination=str_replace("/astetc",trim($asterisk_conf["astetcdir"]),$destination);
            $destination=str_replace("/astvarlib",trim($asterisk_conf["astvarlibdir"]),$destination);
            $destination=str_replace("/moh",trim($asterisk_conf["astdatadir"])."/$moh_subdir",$destination);
            if ($is_dir && strlen($destination) > 1) {
                $destination = rtrim($destination, "/");
            }

            // if this is a directory, ensure destination exists
            if ($is_dir) {
                if (!is_dir($destination)) {
                    if ((!$dryrun) && ($destination != "")) {
                        $install_copy_queue[] = array('op' => 'mkdir', 'path' => $destination, 'mode' => 0750, 'recursive' => true);
                    }
                }
            }

            //var_dump($md5sums);
            if (!$is_dir) {
                $md5_source = preg_replace("|^/?amp_conf/|", "/", $source);
                $config_file = basename($dirsourceparent) == 'amp_conf' && preg_match('#^/astetc(/|$)#', $dirsource);
                $install_new = false;

                if ($config_file && preg_match('/_custom\.conf$/', $file)) {
                    // the admin's own file: never written
                    debug("not touching ".$destination);
                    continue;
                }
                // retrieve_conf output (*_additional.conf) and files core
                // regenerates (indications.conf) are not admin config
                if ($config_file && !preg_match('/_additional\.conf$/', $file) && $file !== 'indications.conf') {
                    // configuration (not regenerated by retrieve_conf)
                    $overwrite = install_config_overwrite($source, $destination, $md5_source, $md5sums, $install_new);
                } elseif ($check_md5s && !is_link($destination) && file_exists($destination) && isset($md5sums[$md5_source])
                    && ($dst_md5 = install_file_md5_as_user($destination)) !== null && $dst_md5 != $md5sums[$md5_source]) {
                    // a link at the destination is replaced without reading it;
                    // the destination is read as the install user (asterisk
                    // owns the directory: a link or FIFO swapped in is never
                    // opened by root), and what is not a regular file (no md5)
                    // is simply replaced
                    // double check using diff utility (and ignoring whitespace)
                    // This is a somewhat edge case (eg, the file doesn't match
                    // it's md5 sum from the previous version, but no substantial
                    // changes exist compared to the current version), but it
                    // prevents a useless prompt to the user.
                    if (checkDiff($source, $destination)) {
                        $overwrite = ask_overwrite($source, $destination);
                    } else {
                        debug("NOTE: MD5 for ".$destination." was different, but `diff` did not detect any (non-whitespace) changes: overwriting");
                        $overwrite = true;
                    }
                } else {
                    $overwrite = true;
                }

                // These are modified by apply_conf.sh, there may be others that fit in this category also. This keeps these from
                // being symlinked and then developers inadvertently checking in the changes when they should not have.
                //
                $never_symlink = array("manager.conf", "vm_email.inc");

                $num_files++;
                if ($overwrite) {
                    debug(($make_links ? "link" : "copy")." ".$source." -> ".$destination);
                    if (!$dryrun) {
                        $op = array('dst' => $destination);
                        // root itself writes only into a root-only system
                        // sbin directory (amportal), everything else as the
                        // asterisk user
                        // only amp_conf/sbin/amportal, and only into the real
                        // AMPSBIN: an asterisk-owned dir symlinked to
                        // /usr/local/sbin must not get root-owned tools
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
                            // no .old_<date> backups: a configuration file
                            // the admin changed is kept (.ipbxnew next to it)
                        }
                        $install_copy_queue[] = $op;
                        $num_copied++;
                    }
                } else {
                    debug("not overwriting ".$destination);
                    if ($install_new && !$dryrun) {
                        // the new shipped version next to the kept file,
                        // one .ipbxnew replaced at each upgrade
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
 * Overwrite decision for a configuration file shipped in amp_conf/astetc,
 * like RPM %config(noreplace) (every rpm -U re-runs install_amp):
 *  - no destination (fresh install, or removed): written;
 *  - destination equal to the new shipped version: nothing to do;
 *  - destination equal to the version the previous install shipped
 *    ($install_config_md5_prev, the map install_config_md5_save() wrote; the
 *    legacy upgrades/<version>.md5 in $md5sums otherwise): updated;
 *  - otherwise (firstboot, the GUI or the admin changed it, or no record
 *    exists): kept, and when the shipped version changed, $install_new is
 *    set so the caller writes it next to it as <file>.ipbxnew; the file is
 *    listed in $install_config_kept (path => whether a .ipbxnew is written).
 * --force-overwrite ($check_md5s false) and a link at the destination (it is
 * replaced, never read) keep the plain overwrite. The new shipped md5 is
 * recorded in $install_config_md5_new either way. The destination lives in
 * an asterisk-owned directory: it is read as that user (install_file_ops).
 *
 * @return bool true to write the shipped file over the destination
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
    // fresh install (empty IssabelPBX DB): what is there with no record was
    // left by the Asterisk package (sample configs), not by an admin
    if ($prev === null && !empty($install_config_fresh)) {
        return true;
    }
    // changed locally (or unknown): keep it
    $install_new = ($prev === null || $prev !== $src_md5);
    if (!is_array($install_config_kept)) {
        $install_config_kept = array();
    }
    $install_config_kept[$destination] = $install_new;
    return false;
}

/**
 * md5 of a regular file in a directory the asterisk user controls, read as
 * that user when the caller is root; null when it is not a regular file or
 * cannot be read.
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
 * Write the md5 map of the shipped configuration files (read back with
 * read_md5_file() at the next install). $file is in the root-owned source
 * tree (upgrades/), so root writes it directly. Returns false on failure.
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
    // 0644 whatever root's umask: install_modules copies the framework tree,
    // this file included, as the asterisk user (it holds only md5s)
    if (@file_put_contents($tmp, $data) !== strlen($data) || !@chmod($tmp, 0644) || !@rename($tmp, $file)) {
        @unlink($tmp);
        return false;
    }
    return true;
}

/**
 * install_step() with $input on the command's standard input instead of in
 * its arguments (secrets must not show in ps). Returns the exit status.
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

/** Set AMPMGRPASS as the install user, the password on stdin (not argv). */
function install_set_manager_password($ampbin, $password) {
    return install_step_stdin(array($ampbin."/issabelpbx_setting", 'AMPMGRPASS', '-'), $password."\n", "issabelpbx_setting AMPMGRPASS");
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

/** Include a .php file
 * This is a function just to keep a separate context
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
    // run sql script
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
/*                          ISSABELPBX SETTINGS (AMPORTAL.CONF) DEFINED HERE                                           */
/********************************************************************************************************************/
//
// TODO: find a good way to extract the required localization strings for the tools to pickup
//
// issabelpbx_settings_init()
// this is where we initialize all the issabelpbx_settings (amportal.conf). This will be run with install_amp and every
// time we run the framework installer, so new settings can be added here that are framework wide. It may make send to
// break this out separately but for now we'll keep it here since this is already part of the infrastructure that is
// used by both install_amp and the framework install/upgrade script.
//
// The following mysql query exports the csv file:
//
// select category,keyword,value,options,name,description,emptyok,level,readonly,type from issabelpbx_settings where module ='' order by category,keyword INTO OUTFILE '/tmp/settings.csv' FIELDS ENCLOSED BY '"' TERMINATED BY ',' ESCAPED BY '"' LINES TERMINATED BY '\n';
//
function issabelpbx_settings_init($commit_to_db = false) {
    global $amp_conf;

    // install_amp runs as root: load the classes from this (root-owned)
    // source tree, never from AMPWEBROOT, which the asterisk user can write
    // and whose path comes from the asterisk-writable amportal.conf
    if (!class_exists('issabelpbx_conf')) {
        include_once (__DIR__.'/amp_conf/htdocs/admin/libraries/issabelpbx_conf.class.php');
    }

    $issabelpbx_conf =& issabelpbx_conf::create();

    // explicit escape: omitting it is deprecated on PHP 8.4+ (same parsing as before)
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
        $issabelpbx_conf->define_conf_setting($keyword,$set);
    }


    // The following settings are used in various modules prior to 2.9. If they are found in amportal.conf then we
    // retain their values until the individual modules are updated and their install scripts run where a full
    // configuration (descriptions, defaults, etc.) will be provided and maintained. This provides just enough to
    // carry the setting through the migration since most upgrades will run framework or install_amp followed by the
    // module install scripts.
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
        if (isset($amp_conf[$setting])  && !$issabelpbx_conf->conf_setting_exists($setting)) {
            $val = $amp_conf[$setting];

            // since this came from a conf file, change any 'false' that will otherwise turn to true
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
            $issabelpbx_conf->define_conf_setting($setting,$mod_set);
        }
    }

    if ($commit_to_db) {
        $issabelpbx_conf->commit_conf_settings();
    }

    //Make sure we don't set the value again because we dont need to do that
    //also to prevent against loops
    if($issabelpbx_conf->get_conf_setting('CRONMAN_UPDATES_CHECK') && file_exists(__DIR__.'/amp_conf/htdocs/admin/libraries/cronmanager.class.php')) {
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

/** Make sure /etc/odbc.ini defines the unixODBC DSNs that res_odbc.conf points
 *  at: core generates res_odbc_additional.conf with the connections "asterisk"
 *  (dsn "asterisk") and "asteriskcdrdb" (dsn "MySQL-asteriskcdrdb"), which feed
 *  cdr_adaptive_odbc, cel_odbc and func_odbc.
 *
 *  Idempotent: DSN sections already present in the file are never touched, only
 *  the missing ones are appended. No credentials are written here (res_odbc
 *  passes username/password itself), but sites may add them by hand: a new file
 *  is created 0640 root:<asterisk group>; an existing file keeps its owner,
 *  group and mode. The file is only touched when DSNs are missing, and then it
 *  is replaced atomically (temporary file in the same directory + rename), or
 *  rewritten in place when the directory is not writable but the file is.
 *
 *  Returns 'added' when DSNs were written, 'unchanged' when nothing was
 *  missing, 'error' when the file could not be read or written.
 */
/**
 * Rewrite $file in place with $new (no temporary file possible: its directory
 * is not writable) and verify it by reading it back. On a failed or short
 * write the $original content is written back, so a full disk does not leave
 * a truncated odbc.ini; when the file still holds $original (the write failed
 * before changing it) nothing is restored. $write($file, $content) returns true on a complete
 * write; it defaults to file_put_contents() with LOCK_EX (tests inject one).
 * Returns true when $file now holds $new.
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
        return false; // nothing was written (e.g. it could not be opened): no restore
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

    // MariaDB Connector/ODBC (mariadb-connector-odbc); fall back to the
    // driver name unixODBC's stock odbcinst.ini registers for it.
    $driver = 'MariaDB';
    foreach (array('/usr/lib64/libmaodbc.so', '/usr/lib/libmaodbc.so', '/usr/lib64/mariadb/libmaodbc.so') as $lib) {
        if (file_exists($lib)) {
            $driver = $lib;
            break;
        }
    }
    $socket = '';
    if ($host == 'localhost') {
        foreach (array('/var/lib/mysql/mysql.sock', '/run/mysqld/mysqld.sock') as $sock) {
            if (file_exists($sock)) {
                $socket = $sock;
                break;
            }
        }
    }

    // write through a symlink to its target, rename() would replace the link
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
            . "Description = IssabelPBX connection to the '$database' database\n"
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
        // unixODBC ships it 0644: drop group write and the world bits, keep
        // it readable by the asterisk group (res_odbc reads it as that user)
        $mode = fileperms($file) & 07750 | 0040;
        $uid = fileowner($file);
        $gid = filegroup($file);
        if ($gid === 0 && !empty($amp_conf['AMPASTERISKGROUP'])) {
            $gid = $amp_conf['AMPASTERISKGROUP'];
        } elseif ($gid === 0) {
            $gid = 'asterisk';
        }
    } else {
        // credentials may be added here by hand: never world readable
        $mode = 0640;
        $uid = 'root';
        $gid = !empty($amp_conf['AMPASTERISKGROUP']) ? $amp_conf['AMPASTERISKGROUP'] : 'asterisk';
    }

    $tmp = dirname($file) . '/.' . basename($file) . '.' . bin2hex(random_bytes(6));
    $fh = @fopen($tmp, 'x');
    $ok = $fh !== false;
    if ($ok) {
        // restrict before any (possibly sensitive) existing content is copied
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
        // the directory is not writable (no temporary file possible) but
        // the file is: rewrite it in place, restricting its mode first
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
