<?php
/*
 * Tlania PBX
 * Open Source IP Telephony and Unified Communications
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Recorrido alpha.6, revisión transversal T6-01: un usuario web de un grupo sin permisos de la PBX
 * (Operator, Extensión) abría /admin/config.php sin display y veía «Estado del sistema de TlaniaPBX».
 * El puente de sesión de Tlania arma $_SESSION['AMP_user'] solo con las secciones que el grupo tiene,
 * pero el tablero se declara access="all" y config.php lo servía a cualquier sesión.
 *
 * La prueba ejecuta el config.php real en un proceso aparte, con un tlaniapbx.conf de prueba
 * (TLANIAPBX_CONF) que fija los módulos activos y sustituye vistas y manejadores por marcas:
 *  (a) sin sesión: ningún display entrega contenido de la PBX;
 *  (b) sesión sin secciones de la PBX: display vacío, index, extensions, uno desconocido y los
 *      manejadores (handler=file, handler=reload) responden «sin acceso»;
 *  (c) administrador ('*' o las secciones que concede el puente): tablero, páginas y manejadores
 *      siguen igual;
 *  (d) sin cambios: un usuario con algunas secciones ve las suyas y recibe «sin acceso» en las demás.
 *
 * Uso: php framework/tests/transversales_pbx_entry_access_safety_test.php   (exit 1 ante cualquier FAIL)
 */
error_reporting(-1);
$repo = dirname(__DIR__, 2);
$admin = $repo.'/framework/amp_conf/htdocs/admin';
$fails = 0;
function check($name, $ok, $detail = '') {
    global $fails;
    echo ($ok ? 'PASS' : 'FAIL').": $name".($ok || $detail === '' ? '' : " -- $detail")."\n";
    if (!$ok) $fails++;
}

$tmp = sys_get_temp_dir().'/transversales_pbx_entry_'.getmypid().'_'.mt_rand();
mkdir($tmp.'/web/modules/dashboard', 0700, true);
mkdir($tmp.'/web/modules/core', 0700, true);
file_put_contents($tmp.'/web/modules/dashboard/page.index.php', "<?php echo \"PAGE:dashboard\\n\";\n");
file_put_contents($tmp.'/web/modules/core/page.extensions.php', "<?php echo \"PAGE:extensions\\n\";\n");
file_put_contents($tmp.'/web/modules/core/page.trunks.php', "<?php echo \"PAGE:trunks\\n\";\n");

// tlaniapbx.conf de prueba: lo incluye config.php en lugar de bootstrap.php
file_put_contents($tmp.'/tlaniapbx.conf', <<<'PHP'
<?php
$amp_conf = array(
    'CHECKREFERER' => false, 'AMPEXTENSIONS' => 'extensions', 'AUTHTYPE' => 'database',
    'RELOADCONFIRM' => true, 'DEVEL' => false,
    'VIEW_NOACCESS' => 'noaccess', 'VIEW_WELCOME' => 'welcome', 'VIEW_WELCOME_NOMANAGER' => 'welcome_nomanager',
    'VIEW_LOGIN' => 'login', 'VIEW_OBE' => 'obe', 'VIEW_BAD_REFFERER' => 'badrefer',
    'VIEW_MENUITEM_DISABLED' => 'disabled',
);
$astman = true;
$active_modules = array(
    'dashboard' => array('rawname' => 'dashboard', 'items' => array(
        'dashboard' => array('name' => 'TlaniaPBX System Status', 'display' => 'index', 'access' => 'all'))),
    'core' => array('rawname' => 'core', 'items' => array(
        'extensions' => array('name' => 'Extensions'),
        'trunks' => array('name' => 'Trunks'))),
);
// lo mismo que deja gui_auth.php / el puente de Tlania
if (isset($_SESSION['AMP_user'])) { define('TLANIAPBX_IS_AUTH', 'TRUE'); } else { $no_auth = true; }
function show_view($v, $a = array()) { echo "VIEW:$v\n"; }
function load_view($v, $a = array()) { return "VIEW:$v\n"; }
function fileRequestHandler($h, $m = false, $f = false) { echo "HANDLER:$h\n"; }
function module_run_notification_checks() {}
function getAmpAdminUsers() { return array('admin'); }
function framework_obe_intialize_validate() { return array(); }
function whatsMyIP() { return ''; }
function __($s) { return $s; }
class moduleHook { function install_hooks() {} function process_hooks() {} }
class modgettext { static function textdomain($d) {} static function push_textdomain($d) {} static function pop_textdomain() {} }
PHP
);

file_put_contents($tmp.'/driver.php', <<<'PHP'
<?php
error_reporting(E_ALL);
set_error_handler(function ($no, $str, $file, $line) { echo "PHPERR: $str @ ".basename($file).":$line\n"; return true; });
$sc = json_decode(getenv('TRANSVERSALES_SCENARIO'), true);
$_GET = $_REQUEST = $sc['request'];
$_SESSION = array();
require_once getenv('TRANSVERSALES_ADMIN').'/libraries/ampuser.class.php';
if ($sc['sections'] !== null) {
    $u = (new ReflectionClass('ampuser'))->newInstanceWithoutConstructor();
    $u->username = 'admin';
    $u->_sections = $sc['sections'];
    $_SESSION['AMP_user'] = $u;
}
register_shutdown_function(function () { echo "CODE:".(int)http_response_code()."\n"; });
require getenv('TRANSVERSALES_ADMIN').'/config.php';
PHP
);

function run_config($sections, array $request) {
    global $tmp, $admin;
    $request['quietmode'] = '1';
    $env = array(
        'TRANSVERSALES_SCENARIO' => json_encode(array('sections' => $sections, 'request' => $request)),
        'TRANSVERSALES_ADMIN' => $admin,
        'TLANIAPBX_CONF' => $tmp.'/tlaniapbx.conf',
        'PATH' => getenv('PATH'),
    );
    $p = proc_open(array(PHP_BINARY, $tmp.'/driver.php'), array(1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes, $tmp.'/web', $env);
    $out = stream_get_contents($pipes[1]).stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    proc_close($p);
    return $out;
}

// contenido que solo debe ver quien tiene permiso de la PBX
function leaks($out) {
    return (bool)preg_match('/PAGE:|VIEW:welcome|HANDLER:/', $out);
}
function refused($out) {
    return !leaks($out) && (strpos($out, 'VIEW:noaccess') !== false || strpos($out, 'VIEW:login') !== false
        || strpos($out, 'CODE:403') !== false);
}
function show($out) { return trim(str_replace("\n", ' | ', $out)); }

$displays = array('' => array(), 'index' => array('display' => 'index'), 'extensions' => array('display' => 'extensions'),
    'unknown' => array('display' => 'zz-no-existe'));
$handlers = array(
    'handler=file' => array('handler' => 'file', 'module' => 'dashboard', 'file' => 'page.index.php'),
    'handler=reload' => array('handler' => 'reload'),
);

// (a) sin sesión
foreach ($displays as $label => $req) {
    $out = run_config(null, $req);
    check("no session, display '$label': refused", refused($out), show($out));
}

// (b) sesión del puente sin ninguna sección de la PBX (Operator / Extensión); también con solo las
//     secciones auxiliares que el puente agrega (99 = aplicar cambios, 999 = agregar dispositivos)
//     y con la sección vacía que deja un ampusers.sections vacío
foreach (array('no sections' => array(), 'auxiliary only' => array('99', '999'), 'empty string' => array('')) as $who => $sections) {
    foreach ($displays as $label => $req) {
        $out = run_config($sections, $req);
        check("$who, display '$label': refused", refused($out), show($out));
        check("$who, display '$label': no PHP notices", strpos($out, 'PHPERR') === false, show($out));
    }
    foreach ($handlers as $label => $req) {
        $out = run_config($sections, $req);
        check("$who, $label: refused with 403", !leaks($out) && strpos($out, 'CODE:403') !== false, show($out));
    }
}

// (c) administrador: sin cambios
$bridge_admin = array('extensions', 'trunks', '99', '999'); // el puente no concede 'dashboard' (sin embedcategory)
foreach (array('admin *' => array('*'), 'bridge admin' => $bridge_admin) as $who => $sections) {
    $out = run_config($sections, array());
    check("$who, display '': dashboard", strpos($out, 'PAGE:dashboard') !== false, show($out));
    $out = run_config($sections, array('display' => 'index'));
    check("$who, display 'index': dashboard", strpos($out, 'PAGE:dashboard') !== false, show($out));
    $out = run_config($sections, array('display' => 'extensions'));
    check("$who, display 'extensions': page", strpos($out, 'PAGE:extensions') !== false, show($out));
    $out = run_config($sections, array('display' => 'zz-no-existe'));
    check("$who, unknown display: noaccess as before", strpos($out, 'VIEW:noaccess') !== false && !leaks($out), show($out));
    foreach ($handlers as $label => $req) {
        $out = run_config($sections, $req);
        check("$who, $label: handled", strpos($out, 'HANDLER:'.$req['handler']) !== false, show($out));
    }
    check("$who: no PHP notices", strpos($out, 'PHPERR') === false, show($out));
}

// (d) la guarda por sección no cambia: con solo 'extensions', trunks sigue bloqueado
$out = run_config(array('extensions'), array('display' => 'trunks'));
check("partial user, display 'trunks': noaccess as before", strpos($out, 'VIEW:noaccess') !== false && !leaks($out), show($out));
$out = run_config(array('extensions'), array('display' => 'extensions'));
check("partial user, display 'extensions': page as before", strpos($out, 'PAGE:extensions') !== false, show($out));

// limpieza
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmp, FilesystemIterator::SKIP_DOTS),
    RecursiveIteratorIterator::CHILD_FIRST) as $f) {
    $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
}
rmdir($tmp);

echo $fails ? "\n$fails failure(s)\n" : "\nall passed\n";
exit($fails ? 1 : 0);
