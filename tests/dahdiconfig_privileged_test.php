<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Desde 2.12.0.35/.36, /etc/dahdi y /etc/wanpipe pertenecen a root, igual que
 * /etc/modprobe.d/dahdi.conf. La página de DAHDI ya no los escribe ni ejecuta dahdi_genconf
 * (que renombra dentro de /etc/dahdi) como usuario web: lo solicita al helper de root de tlania-system
 * (/usr/bin/tlania-helper dahdiconfig --genconf | --write-modules | --write-modprobe |
 * --write-wanpipe), que valida cada valor. El aviso de propiedad ya no indica al usuario ejecutar
 * "amportal chown" para archivos que deben seguir siendo de root.
 *
 * La clase se ejecuta con sustitutos (notificaciones, sql, la llamada al helper); no se necesita una PBX.
 * Uso: php tests/dahdiconfig_privileged_test.php   (termina con código 1 si hay algún FAIL)
 */
error_reporting(E_ALL);
$fails = 0;
function check($name, $ok, $detail = '')
{
    global $fails;
    echo ($ok ? 'PASS' : 'FAIL').": $name".($ok || $detail === '' ? '' : " -- $detail")."\n";
    if (!$ok) $fails++;
}

$root = dirname(__DIR__).'/dahdiconfig';
$class = file_get_contents("$root/includes/dahdi_cards.class.php");
$sangoma = file_get_contents("$root/modules/sangoma.module");

/* ---------- fuente: nada propiedad de root se escribe ni se regenera como usuario web ---------- */
check('class: no exec of dahdi_genconf as the web user', strpos($class, "exec('/usr/sbin/dahdi_genconf") === FALSE);
check('class: write_dahdi_modules/write_modprobe do not file_put_contents',
    !preg_match('/function write_dahdi_modules.*?file_put_contents.*?function write_modprobe/s', $class)
    && !preg_match('/function write_modprobe\(\).*file_put_contents/s', $class));
check('sangoma.module: no file_put_contents of /etc/wanpipe/global.conf', strpos($sangoma, 'file_put_contents') === FALSE);

/* ---------- stubs ---------- */
function __($s) { return $s; }
if (!function_exists('_')) { function _($s) { return $s; } }
function dahdiconfig_getinfo($i) { return '2.11.1'; }
$GLOBALS['helper_calls'] = array();
$GLOBALS['helper_result'] = array(0, '');
// la llamada de la página al helper de root: se registra, nunca se ejecuta
function dahdiconfig_privileged(array $args, &$output = NULL)
{
    $GLOBALS['helper_calls'][] = $args;
    $output = $GLOBALS['helper_result'][1];
    return $GLOBALS['helper_result'][0];
}
class notifications
{
    public $errors = array();
    static $inst;
    public static function &create(&$db) { if (!self::$inst) self::$inst = new notifications(); return self::$inst; }
    function add_error($m, $id, $t, $x = '', $l = '', $r = false, $c = false) { $this->errors[$id] = array($t, $x); }
    function exists($m, $id) { return isset($this->errors[$id]); }
    function delete($m, $id) { unset($this->errors[$id]); }
}
$GLOBALS['sql_rows'] = array();
function sql($q, $type = 'query', $mode = NULL)
{
    if (strpos($q, 'dahdi_advanced_modules') !== FALSE) return $GLOBALS['sql_rows'];
    if (strpos($q, "module_name` = 'sangoma'") !== FALSE) return $GLOBALS['sangoma_settings'];
    return NULL;
}
define('DB_FETCHMODE_ASSOC', 2);
$db = NULL;

require "$root/includes/dahdi_cards.class.php";
require "$root/modules/sangoma.module";
$T = rtrim(sys_get_temp_dir(), '/').'/dahdiconfig-priv-test.'.bin2hex(random_bytes(6));
mkdir($T, 0700);
register_shutdown_function(function () use ($T) { exec('rm -rf '.escapeshellarg($T)); });
$amp_conf = array('DAHDIDISABLEWRITE' => FALSE, 'AMPASTERISKUSER' => 'asterisk',
    'DAHDIMODULESLOC' => "$T/modules", 'DAHDISYSTEMLOC' => "$T/system.conf", 'DAHDIMODPROBELOC' => "$T/dahdi.conf");
$cards = (new ReflectionClass('dahdi_cards'))->newInstanceWithoutConstructor();
$nt = notifications::create($db);

function last_call() { $c = $GLOBALS['helper_calls']; return end($c); }

/* ---------- write_dahdi_modules ---------- */
// /etc/dahdi/modules de root tal como lo lee la página (una entrada sys: nombra un módulo de este archivo)
file_put_contents("$T/root-modules", "wctdm24xxp\nwct4xxp\nwctdm\n");
$cards->root_modules_file = "$T/root-modules";
$GLOBALS['helper_calls'] = array();
$r = $cards->write_dahdi_modules(array('order' => array('sys::wctdm24xxp' => 'true', 'sys::wct4xxp' => 'false',
    'ud::wcopenpci' => 'true')));
check('modules: one helper call with the ordered entries',
    $r === TRUE && $GLOBALS['helper_calls'] === array(array('--write-modules', 'sys:wctdm24xxp:1', 'sys:wct4xxp:0', 'ud:wcopenpci:1')),
    json_encode($GLOBALS['helper_calls']));
check('modules: modules file not written by the page', !file_exists("$T/modules"));
$GLOBALS['helper_calls'] = array();
$cards->write_dahdi_modules(array('reset' => '1'));
check('modules: reset goes through the helper', last_call() === array('--write-modules', '--reset'));
$GLOBALS['helper_calls'] = array();
$cards->write_dahdi_modules(array('order' => array('bogus' => 'true', 'sys::wct;id' => 'true', 'sys::wctdm' => 'true')));
check('modules: malformed keys are not passed on', last_call() === array('--write-modules', 'sys:wctdm:1'), json_encode(last_call()));
$GLOBALS['helper_result'] = array(1, 'ERR: unknown DAHDI module x');
$r = $cards->write_dahdi_modules(array('order' => array('ud::x' => 'true')));
check('modules: helper failure -> FALSE and a notification with its message',
    $r === FALSE && isset($nt->errors['MODULESCONF']) && strpos(implode(' ', $nt->errors['MODULESCONF']), 'unknown DAHDI module x') !== FALSE);
$GLOBALS['helper_result'] = array(0, '');
$cards->write_dahdi_modules(array('order' => array('sys::wctdm' => 'true')));
check('modules: a later success clears the notification', !isset($nt->errors['MODULESCONF']));
$amp_conf['DAHDIDISABLEWRITE'] = TRUE;
$GLOBALS['helper_calls'] = array();
$cards->write_dahdi_modules(array('order' => array('sys::wctdm' => 'true')));
$cards->write_dahdi_modules(array('reset' => '1'));
$amp_conf['DAHDIDISABLEWRITE'] = FALSE;
check('modules: DAHDIDISABLEWRITE -> no helper call', $GLOBALS['helper_calls'] === array());

/* tlania-system 5.0.0.40: una entrada "sys:NOMBRE:x" cuyo módulo no está en /etc/dahdi/modules de root
 * hace que el helper falle dejando el archivo sin cambios; la página envía ese módulo como "ud:" (se
 * agrega bajo "# UserDefined") y conserva "sys:" solo para los nombres que leyó del archivo de root. */
file_put_contents("$T/root-modules", "# header\n\n# Digium TE205P\nwct4xxp\n\n#wctdm24xxp   # comment\n\n# UserDefined\nmymod\n");
$cards->root_modules_file = "$T/root-modules";
$GLOBALS['helper_calls'] = array();
$cards->write_dahdi_modules(array('order' => array('sys::wctdm24xxp' => 'true', 'sys::wcte13xp' => 'false',
    'sys::wct4xxp' => 'true', 'ud::mymod' => 'false', 'ud::newmod' => 'true')));
check('modules: modules in root\'s file (active or commented) go as sys:, a stock module missing from it as ud:, order kept',
    $GLOBALS['helper_calls'] === array(array('--write-modules', 'sys:wctdm24xxp:1', 'ud:wcte13xp:0', 'sys:wct4xxp:1',
        'ud:mymod:0', 'ud:newmod:1')), json_encode($GLOBALS['helper_calls']));
$cards->root_modules_file = "$T/no-such-file";
$GLOBALS['helper_calls'] = array();
$cards->write_dahdi_modules(array('order' => array('sys::wctdm' => 'true')));
check('modules: unreadable root file -> every module goes as ud:', last_call() === array('--write-modules', 'ud:wctdm:1'),
    json_encode(last_call()));
$GLOBALS['helper_calls'] = array();
$cards->write_dahdi_modules(array('reset' => '1', 'order' => array('sys::wctdm' => 'true')));
check('modules: reset -> --write-modules --reset first, with no entries', last_call() === array('--write-modules', '--reset'),
    json_encode(last_call()));
$cards->root_modules_file = "$T/root-modules";

/* la lista de módulos que muestra la página sigue la regla de líneas del helper: "nombre  # nota" es
 * un módulo activo cuyo comentario se conserva (antes se omitía, por lo que el helper lo descartaba
 * por no estar en la lista), "#nombre" uno deshabilitado; un nombre deshabilitado que el helper no
 * conoce no se puede habilitar */
file_put_contents("$T/modules", "# Digium cards\nwctdm  # note\n#mylocal\n#wcte13xp\t# spare\n\n# UserDefined\nmymod\n");
$mods = $cards->get_all_modules();
check('list: modules in file order, comments are not modules', array_keys($mods) === array('wctdm', 'mylocal', 'wcte13xp', 'mymod'),
    json_encode(array_keys($mods)));
check('list: "wctdm  # note" is an active sys module', ($mods['wctdm'] ?? NULL) === array('status' => TRUE, 'type' => 'sys', 'can_enable' => TRUE),
    json_encode($mods['wctdm'] ?? NULL));
check('list: commented unknown "#mylocal" is disabled and cannot be enabled',
    ($mods['mylocal'] ?? NULL) === array('status' => FALSE, 'type' => 'sys', 'can_enable' => FALSE), json_encode($mods['mylocal'] ?? NULL));
check('list: commented known driver can be enabled', !empty($mods['wcte13xp']['can_enable']) && empty($mods['wcte13xp']['status']));
check('list: module under "# UserDefined" is ud', ($mods['mymod']['type'] ?? '') === 'ud');
$cards->root_modules_file = "$T/modules";
$order = array();
foreach ($mods as $n => $i) $order[$i['type'].'::'.$n] = $i['status'] ? 'true' : 'false';
$GLOBALS['helper_calls'] = array();
$cards->write_dahdi_modules(array('order' => $order));
check('list: saving the list unchanged sends every module, "wctdm  # note" and "#mylocal" as sys:',
    last_call() === array('--write-modules', 'sys:wctdm:1', 'sys:mylocal:0', 'sys:wcte13xp:0', 'ud:mymod:1'), json_encode(last_call()));
$cards->root_modules_file = "$T/root-modules";
ob_start();
include "$root/views/dahdi_modules_settings.php";
$html = ob_get_clean();
check('view: the checkbox of "#mylocal" is disabled, the known driver\'s is not',
    preg_match('/id="input-mylocal"[^>]*\bdisabled\b/', $html) === 1 && preg_match('/id="input-wcte13xp"[^>]*\bdisabled\b/', $html) === 0
    && preg_match('/id="input-wctdm"[^>]*checked/', $html) === 1, $html);
$GLOBALS['helper_result'] = array(1, 'ERR: unknown DAHDI module mylocal');
$r = $cards->write_dahdi_modules(array('order' => array('sys::mylocal' => 'true')));
check('list: the helper refusing to enable an unknown module -> FALSE and its message',
    $r === FALSE && strpos(implode(' ', $nt->errors['MODULESCONF'] ?? array()), 'unknown DAHDI module mylocal') !== FALSE);
$GLOBALS['helper_result'] = array(0, '');
// la lista de controladores conocidos de la página es la del helper (tlania-system, checkout hermano)
$helper = dirname(dirname(__DIR__)).'/tlania-system/setup/usr/share/tlania/privileged/dahdiconfig';
if (is_file($helper) && preg_match('/function dahdi_known_modules\([^)]*\)\s*\{\s*\$known = array\((.*?)\);/s', file_get_contents($helper), $hm)) {
    preg_match_all("/'([a-z0-9_]+)'/", $hm[1], $hn);
    $a = $hn[1]; $b = dahdi_cards::KNOWN_DRIVERS; sort($a); sort($b);
    check('list: KNOWN_DRIVERS is the helper\'s built-in list', $a === $b, json_encode(array_values(array_diff($a, $b))).' '.json_encode(array_values(array_diff($b, $a))));
} else {
    echo "SKIP: ../tlania-system helper not found (KNOWN_DRIVERS not compared)\n";
}

/* ---------- write_modprobe ---------- */
$GLOBALS['sql_rows'] = array(
    array('module_name' => 'wctdm24xxp', 'settings' => json_encode(array('opermode_checkbox' => 1, 'opermode' => 'FCC',
        'alawoverride_checkbox' => 0, 'mwi_checkbox' => 0, 'additionals' => array('debug' => '1')))),
    array('module_name' => 'wcte13xp', 'settings' => json_encode(array('mwi_checkbox' => 0))));
$GLOBALS['helper_calls'] = array();
$r = $cards->write_modprobe();
check('modprobe: one helper call with module:key=value entries',
    $r === TRUE && $GLOBALS['helper_calls'] === array(array('--write-modprobe', 'wctdm24xxp:opermode=FCC', 'wctdm24xxp:debug=1')),
    json_encode($GLOBALS['helper_calls']));
check('modprobe: dahdi.conf not written by the page', !file_exists("$T/dahdi.conf"));
$GLOBALS['helper_result'] = array(1, 'ERR: invalid modprobe entry');
check('modprobe: helper failure -> FALSE and a notification',
    $cards->write_modprobe() === FALSE && isset($nt->errors['MODPROBECONF']));
$GLOBALS['helper_result'] = array(0, '');

/* una opción que el helper rechazaría ya no bloquea todos los guardados: la página la omite (mismas
 * reglas que el helper: módulo ^[a-z0-9_]{1,64}$, clave ^[a-z_][a-z0-9_]{0,63}$, valor
 * ^[A-Za-z0-9_.,+-]{1,64}$) y la nombra en un aviso */
$GLOBALS['sql_rows'] = array(
    array('module_name' => 'wctdm24xxp', 'settings' => json_encode(array('opermode_checkbox' => 1, 'opermode' => 'FCC',
        'additionals' => array('bad key' => '1', 'debug' => 'x;reboot', 'Upper' => '1', 'fine' => '2')))),
    array('module_name' => 'Bad-Mod', 'settings' => json_encode(array('opermode_checkbox' => 1, 'opermode' => 'FCC'))),
    array('module_name' => 'wcte13xp', 'settings' => json_encode(array('lowpower_checkbox' => 1, 'lowpower' => ''))));
$nt->errors = array();
$GLOBALS['helper_calls'] = array();
$r = $cards->write_modprobe();
check('modprobe: invalid options are skipped, the valid ones still saved',
    $r === TRUE && $GLOBALS['helper_calls'] === array(array('--write-modprobe', 'wctdm24xxp:opermode=FCC', 'wctdm24xxp:fine=2')),
    json_encode($GLOBALS['helper_calls']));
$skip = isset($nt->errors['MODPROBESKIP']) ? implode(' ', $nt->errors['MODPROBESKIP']) : '';
check('modprobe: the skipped options are named in a notice',
    strpos($skip, 'wctdm24xxp:bad key=1') !== FALSE && strpos($skip, 'wctdm24xxp:debug=x;reboot') !== FALSE
    && strpos($skip, 'wctdm24xxp:Upper=1') !== FALSE && strpos($skip, 'Bad-Mod:opermode=FCC') !== FALSE
    && strpos($skip, 'wcte13xp:lowpower') !== FALSE, $skip);
$GLOBALS['sql_rows'] = array(array('module_name' => 'wctdm24xxp', 'settings' => json_encode(array('opermode_checkbox' => 1, 'opermode' => 'FCC'))));
$cards->write_modprobe();
check('modprobe: a save with nothing skipped clears the notice', !isset($nt->errors['MODPROBESKIP']));

/* ---------- sangoma generateConf ---------- */
$GLOBALS['sangoma_settings'] = json_encode(array('dahdimode' => 'yes', 't1mode' => 'E1'));
$GLOBALS['helper_calls'] = array();
(new dahdi_sangoma())->generateConf('/etc/wanpipe/global.conf');
check('sangoma: DAHDI mode goes through the helper', last_call() === array('--write-wanpipe', 'yes', 'E1'), json_encode(last_call()));
$GLOBALS['sangoma_settings'] = json_encode(array('dahdimode' => 'no', 't1mode' => 'T1'));
(new dahdi_sangoma())->generateConf('/etc/wanpipe/global.conf');
check('sangoma: leaving DAHDI mode goes through the helper', last_call() === array('--write-wanpipe', 'no'));
$GLOBALS['sangoma_settings'] = json_encode(array('dahdimode' => 'yes', 't1mode' => 'X1;id'));
$GLOBALS['helper_calls'] = array();
(new dahdi_sangoma())->generateConf('/etc/wanpipe/global.conf');
check('sangoma: an invalid T1/E1 value is not passed on', $GLOBALS['helper_calls'] === array());

/* ---------- regenerating system.conf ---------- */
check('class: genconf through the helper', substr_count($class, "dahdiconfig_privileged(array('--genconf')") >= 3);

/* ---------- aplicación de los spans: dahdi_cfg mediante el helper (tlania-system 5.0.0.42) ---------- */
// load() ejecutaba /usr/sbin/dahdi_cfg como usuario web en hardware nuevo: como /dev/dahdi/ctl no era
// escribible por él, fallaba en silencio y los spans no se aplicaban
check('class: no exec of /usr/sbin/dahdi_cfg', strpos($class, "exec('/usr/sbin/dahdi_cfg") === FALSE
    && preg_match('/\b(exec|system|passthru|shell_exec|popen|proc_open|pcntl_exec)\s*\([^;]*dahdi_cfg/', $class) === 0
    && preg_match('/`[^`]*dahdi_cfg/', $class) === 0);
$direct = array();
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
foreach ($it as $f) {
    if (!$f->isFile() || !preg_match('/\.(php|module|inc)$/', $f->getFilename())) continue;
    foreach (file($f->getPathname()) as $n => $l) {
        // grep: una línea que nombra el binario dahdi_cfg es solo una comprobación file_exists() o un comentario
        if (strpos($l, 'sbin/dahdi_cfg') === FALSE) continue;
        $rest = preg_replace("/file_exists\('\/usr\/sbin\/dahdi_cfg'\)/", '', $l);
        if (preg_match('/^\s*(\*|\/\/|#|\/\*)/', $rest) || strpos($rest, 'sbin/dahdi_cfg') === FALSE) continue;
        $direct[] = substr($f->getPathname(), strlen($root) + 1).':'.($n + 1).': '.trim($l);
    }
}
check('grep: /usr/sbin/dahdi_cfg appears in the dahdiconfig module only in a file_exists() check', $direct === array(), implode(' | ', $direct));
check('class: load() applies the spans through apply_dahdi_cfg()',
    preg_match('/function load\(\).*?dahdiconfig_privileged\(array\(\'--genconf\'\)\);\s*\$this->apply_dahdi_cfg\(\);.*?function read_configured_hdwr/s', $class) === 1);
$nt->errors = array();
$GLOBALS['helper_calls'] = array();
$GLOBALS['helper_result'] = array(0, 'OK: dahdi_cfg applied /etc/dahdi/system.conf');
check('cfg: success -> TRUE', $cards->apply_dahdi_cfg() === TRUE);
check('cfg: one helper call, exactly --cfg', $GLOBALS['helper_calls'] === array(array('--cfg')), json_encode($GLOBALS['helper_calls']));
check('cfg: success leaves no notice', !isset($nt->errors['DAHDICFG']));
$GLOBALS['helper_result'] = array(5, 'ERR: dahdi_cfg failed (exit 5): DAHDI_SPANCONFIG failed on span 1');
check('cfg: helper failure -> FALSE', $cards->apply_dahdi_cfg() === FALSE);
$msg = isset($nt->errors['DAHDICFG']) ? implode(' ', $nt->errors['DAHDICFG']) : '';
check('cfg: helper failure -> a notice with the helper\'s message', strpos($msg, 'DAHDI_SPANCONFIG failed on span 1') !== FALSE
    && strpos($msg, 'exit 5') !== FALSE, $msg);
$GLOBALS['helper_result'] = array(0, '');
$cards->apply_dahdi_cfg();
check('cfg: a later success clears the notice', !isset($nt->errors['DAHDICFG']));

/* ---------- ownership notice ---------- */
foreach (array('modules', 'system.conf', 'dahdi.conf') as $f) file_put_contents("$T/$f", "#\n");
$me = posix_getpwuid(posix_geteuid())['name'];
$amp_conf['AMPASTERISKUSER'] = $me;
$nt->errors = array();
$nt->errors[str_replace('/', '', "$T/modules")] = array('stale', "Please run 'amportal chown'");
$cards->check_file_ownership();
$idm = str_replace('/', '', "$T/modules");
$ids = str_replace('/', '', "$T/system.conf");
$idp = str_replace('/', '', "$T/dahdi.conf");
if (posix_geteuid() != 0) {
    check('notice: modules not owned by root -> a notice that does not say amportal chown',
        isset($nt->errors[$idm]) && strpos(implode(' ', $nt->errors[$idm]), 'amportal chown') === FALSE
        && strpos(implode(' ', $nt->errors[$idm]), 'root') !== FALSE, json_encode($nt->errors[$idm] ?? NULL));
    check('notice: modprobe dahdi.conf not owned by root -> notice', isset($nt->errors[$idp])
        && strpos(implode(' ', $nt->errors[$idp]), 'amportal chown') === FALSE);
}
check('notice: system.conf owned by the web user -> no notice', !isset($nt->errors[$ids]));
$amp_conf['AMPASTERISKUSER'] = 'no-such-web-user';
$cards->check_file_ownership();
check('notice: system.conf not owned by the web user -> amportal chown advice (the hook gives it back)',
    isset($nt->errors[$ids]) && strpos(implode(' ', $nt->errors[$ids]), 'amportal chown') !== FALSE);

echo $fails ? "FAILED: $fails\n" : "ALL PASS\n";
exit($fails ? 1 : 0);
