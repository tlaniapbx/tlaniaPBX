<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Los helpers de CodeIgniter de la GUI de administración (html_helper, form_helper, Table, Email) son
 * los archivos de CodeIgniter 3.x (MIT), cargados de forma independiente con los sustitutos de
 * helpers/ci_compat.php y las sobrescrituras de Tlania de helpers/tlania_form_overrides.php. Esta
 * prueba fija:
 *  - el estado de licenciamiento: los cuatro archivos son los de licencia MIT y no queda texto de la
 *    licencia de CodeIgniter 2.x;
 *  - la salida en la que se apoya la GUI: tabindex en entradas, listas desplegables y botones,
 *    form_switch, el tamaño predeterminado de textarea, la clase de tabla de Bulma,
 *    heading/ul/ol/br/img, form_open y similares;
 *  - CI_Email construyendo un mensaje con el protocolo sendmail sin red.
 *
 * Uso: php -d error_reporting=-1 tests/ci3_helpers_test.php
 *      php tests/ci3_helpers_test.php --dump <old|new> <directorio de helpers>   (JSON de la batería,
 *      para comparar dos conjuntos de archivos de helpers; "old" los carga con los sustitutos que el
 *      framework usaba para las copias de CodeIgniter 2.x)
 * Imprime una línea PASS/FAIL por cada aserción; termina con código 1 si alguna aserción falla.
 */
error_reporting(-1);
set_error_handler(function ($no, $str, $file, $line) {
    fwrite(STDERR, "PHP diagnostic: $str at " . basename($file) . ":$line\n");
    $GLOBALS['php_diag'][] = $str;
    return true;
});
$php_diag = array();
$repo = dirname(__DIR__);
$helpers = $repo . '/framework/amp_conf/htdocs/admin/helpers';

/* Los sustitutos que el framework definía alrededor de las copias de CodeIgniter 2.x (functions.inc.php). */
function load_old_flavor($dir)
{
    if (!defined('BASEPATH')) { define('BASEPATH', ''); }
    if (!defined('FOPEN_READ')) { define('FOPEN_READ', 'rb'); }
    if (!function_exists('log_message')) { function log_message() {} }
    if (!function_exists('config_item')) { function config_item() {} }
    if (!function_exists('get_instance')) {
        function &get_instance() { $def = new ci_def(); return $def; }
    }
    if (!class_exists('ci_def')) {
        class ci_def { public $lang; public $config; public $uri;
            function __construct() { $this->lang = new ci_lan_def(); $this->config = new ci_config(); $this->uri = new ci_uri_string(); } }
        class ci_lan_def { function load() { return false; } function line() { return false; } }
        class ci_config { function __construct() {} function site_url($v) { return $v; } function item() { return false; } }
        class ci_uri_string { function uri_string() { return false; } }
    }
    require_once $dir . '/html_helper.php';
    require_once $dir . '/form_helper.php';
    require_once $dir . '/Table.php';
    require_once $dir . '/Email.php';
}

function load_new_flavor($dir)
{
    require_once $dir . '/ci_compat.php';
    require_once $dir . '/html_helper.php';
    require_once $dir . '/tlania_form_overrides.php';
    require_once $dir . '/form_helper.php';
    require_once $dir . '/Table.php';
    require_once $dir . '/Email.php';
}

/* Cada llamada que hace el repositorio, con entradas fijas. El contador de tabindex se reinicia en cada caso. */
function battery()
{
    $out = array();
    $c = function ($name, $fn) use (&$out) {
        $GLOBALS['tabindex'] = 0;
        try {
            $out[$name] = (string) $fn();
        } catch (Throwable $e) {
            $out[$name] = 'EXCEPTION ' . get_class($e) . ': ' . $e->getMessage();
        }
    };
    // html_helper
    $c('heading', function () { return heading('Title', 2); });
    $c('heading_attr', function () { return heading('Title', 3, 'class="a"'); });
    $c('ul', function () { return ul(array('a', 'b')); });
    $c('ul_nested_attr', function () { return ul(array('a', array('b1', 'b2')), 'class="l"'); });
    $c('ol', function () { return ol(array('x', 'y')); });
    $c('br', function () { return br(2); });
    $c('nbs', function () { return nbs(3); });
    $c('img_abs', function () { return img('http://host/p/y.png'); });
    $c('img_array', function () { return img(array('src' => 'http://host/a.png', 'alt' => 'A')); });
    // form_helper
    $c('form_open', function () { return form_open('post.php'); });
    $c('form_open_attr', function () { return form_open('p', array('id' => 'f', 'class' => 'c')); });
    $c('form_open_hidden', function () { return form_open('p', array(), array('h' => 'v')); });
    $c('form_open_multipart', function () { return form_open_multipart('up.php'); });
    $c('form_open_string_attr', function () { return form_open('/admin/config.php?display=x', 'id="mainform" onsubmit="return edit_onsubmit(this)" '); });
    $c('form_open_empty_attr_hidden', function () { return form_open('/admin/config.php', '', array('action' => 'save')); });
    $c('form_open_multipart_string', function () { return form_open_multipart('/r', ' name="upload" id="upload" class="mx-2" '); });
    $c('img_relative', function () { return img('images/a.png'); });
    $c('form_hidden', function () { return form_hidden('a', 'b'); });
    $c('form_hidden_array', function () { return form_hidden(array('a' => '1', 'b' => '2')); });
    $c('form_input', function () { return form_input('n', 'v'); });
    $c('form_input_array', function () { return form_input(array('name' => 'n', 'value' => 'v', 'class' => 'c')); });
    $c('form_input_extra', function () { return form_input('n', 'v', 'id="i"'); });
    $c('form_input_twice', function () { return form_input('a', '1') . form_input('b', '2'); });
    $c('form_password', function () { return form_password('p', 'x'); });
    $c('form_upload', function () { return form_upload('f'); });
    $c('form_textarea', function () { return form_textarea('t', 'abc'); });
    $c('form_textarea_array', function () { return form_textarea(array('name' => 't', 'value' => 'a<b', 'rows' => '3')); });
    $c('form_dropdown', function () { return form_dropdown('d', array('a' => 'A', 'b' => 'B'), 'b'); });
    $c('form_dropdown_group', function () { return form_dropdown('d', array('x' => array('1' => 'one', '2' => 'two'), 'y' => 'Y'), array('2')); });
    $c('form_dropdown_extra', function () { return form_dropdown('d', array('a' => 'A'), array('a'), 'id="x"'); });
    $c('form_dropdown_multi', function () { return form_dropdown('d', array('a' => 'A', 'b' => 'B', 'c' => 'C'), array('a', 'c')); });
    $c('form_multiselect', function () { return form_multiselect('m[]', array('a' => 'A', 'b' => 'B'), array('b')); });
    $c('form_checkbox', function () { return form_checkbox('c', '1', true); });
    $c('form_radio', function () { return form_radio('r', 'x', false); });
    $c('form_submit', function () { return form_submit('s', 'Go'); });
    $c('form_reset', function () { return form_reset('r', 'Reset'); });
    $c('form_button', function () { return form_button('b', 'Click'); });
    $c('form_button_array', function () { return form_button(array('name' => 'b', 'content' => 'Hi')); });
    $c('form_label', function () { return form_label('Name', 'id1'); });
    $c('form_fieldset', function () { return form_fieldset('Legend') . form_fieldset_close(); });
    $c('form_close', function () { return form_close(); });
    $c('form_prep', function () { return form_prep('<a href="x">&amp;</a>'); });
    $c('form_switch', function () { return preg_replace('/id=["\'][0-9a-f]{7}["\']|for=["\'][0-9a-f]{7}["\']/', 'ID', form_switch('sw', '1', true)); });
    $c('set_value', function () { return set_value('nofield', 'dflt'); });
    $c('set_select', function () { return set_select('nofield', 'x', true); });
    $c('set_checkbox', function () { return set_checkbox('nofield', 'x', true); });
    $c('set_radio', function () { return set_radio('nofield', 'x', true); });
    $c('validation_errors', function () { return validation_errors(); });
    // CI_Table
    $c('table', function () {
        $t = new CI_Table();
        $t->set_heading('A', 'B');
        $t->add_row('1', '2');
        $t->add_row(array('data' => '3', 'class' => 'k'), '4');
        return $t->generate();
    });
    $c('table_template', function () {
        $t = new CI_Table();
        $t->set_template(array('table_open' => '<table id="t">'));
        $t->set_heading(array('X', 'Y'));
        $t->add_row('1', '2');
        return $t->generate();
    });
    $c('table_empty', function () { $t = new CI_Table(); return $t->generate(); });
    // CI_Email mediante el protocolo sendmail, capturando lo que se enviaría por la tubería a sendmail
    $c('email', function () {
        $dir = sys_get_temp_dir() . '/ci_email_' . getmypid();
        @mkdir($dir);
        $capture = $dir . '/mail.txt';
        $script = $dir . '/fakesendmail';
        file_put_contents($script, "#!/bin/sh\ncat > '$capture'\n");
        chmod($script, 0755);
        $att = $dir . '/fax.tif';
        file_put_contents($att, "II*\0fakefax");
        $e = new CI_Email();
        $e->initialize(array('protocol' => 'sendmail', 'mailpath' => $script, 'charset' => 'utf-8'));
        $e->from('fax@example.com');
        $e->to('dest@example.com');
        $e->subject('New fax');
        $e->message("Enclosed, please find a new fax\nLine two");
        $e->attach($att);
        $ok = $e->send(false);
        $raw = is_file($capture) ? file_get_contents($capture) : 'NO CAPTURE';
        $raw = str_replace("\r\n", "\n", $raw);
        foreach (glob($dir . '/*') as $f) { @unlink($f); }
        @rmdir($dir);
        $keep = array();
        foreach (explode("\n", $raw) as $line) {
            if (preg_match('/^(From|To|Subject|MIME-Version|Content-Type|Content-Disposition|Content-Transfer-Encoding|Reply-To|X-Priority|User-Agent):/i', $line)) {
                $keep[] = preg_replace('/boundary="[^"]+"/', 'boundary="B"', trim($line));
            }
        }
        $body_has_text = (strpos($raw, 'Enclosed, please find a new fax') !== false) ? 'text-in-body' : 'text-missing';
        $body_has_att = (strpos($raw, 'fax.tif') !== false) ? 'attachment-named' : 'attachment-missing';
        return ($ok ? 'sent' : 'not-sent') . "\n" . implode("\n", $keep) . "\n" . $body_has_text . ' ' . $body_has_att;
    });
    return $out;
}

if (($argv[1] ?? '') === '--dump') {
    $flavor = $argv[2];
    $dir = $argv[3];
    if ($flavor === 'old') { load_old_flavor($dir); } else { load_new_flavor($dir); }
    echo json_encode(battery(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), "\n";
    exit(0);
}

$pass = 0;
$fail = 0;
function ok($cond, $msg)
{
    global $pass, $fail;
    if ($cond) { $pass++; echo "PASS: $msg\n"; } else { $fail++; echo "FAIL: $msg\n"; }
}

// ---- licensing state
$files = array('Email.php', 'Table.php', 'form_helper.php', 'html_helper.php');
foreach ($files as $f) {
    $s = is_file("$helpers/$f") ? file_get_contents("$helpers/$f") : '';
    ok(strpos($s, '@license	https://opensource.org/licenses/MIT') !== false, "$f carries the CodeIgniter 3.x MIT license tag");
    ok(strpos($s, 'user_guide/license.html') === false && strpos($s, 'CodeIgniter License Agreement') === false, "$f has no CodeIgniter 2.x license reference");
}
ok(!is_file("$helpers/CodeIgniter-LICENSE.txt"), 'the CodeIgniter 2.x license agreement is not shipped next to the helpers');
ok(!is_file("$repo/LICENSES/LicenseRef-CodeIgniter-2011.txt"), 'LICENSES has no CodeIgniter 2.x license agreement');
ok(is_file("$helpers/CodeIgniter-LICENSE-MIT.txt") && strpos(file_get_contents("$helpers/CodeIgniter-LICENSE-MIT.txt"), 'The MIT License (MIT)') === 0, 'the MIT license text of CodeIgniter ships next to the helpers');
ok(is_file("$helpers/ci_compat.php") && is_file("$helpers/tlania_form_overrides.php"), 'the shim and override files exist');
$table_src = is_file("$helpers/Table.php") ? file_get_contents("$helpers/Table.php") : '';
ok(strpos($table_src, 'Tlania notice') !== false, 'Table.php, the one modified file, carries a modification notice');
foreach (array('Email.php', 'form_helper.php', 'html_helper.php') as $f) {
    $s = is_file("$helpers/$f") ? file_get_contents("$helpers/$f") : '';
    ok(strpos($s, 'Tlania notice') === false, "$f is the upstream file, unmodified");
}

// ---- conexión en functions.inc.php
$fi = file_get_contents($repo . '/framework/amp_conf/htdocs/admin/functions.inc.php');
$pos = function ($needle) use ($fi) { $p = strpos($fi, $needle); return $p === false ? -1 : $p; };
ok($pos("helpers/ci_compat.php") > -1 && $pos("helpers/ci_compat.php") < $pos("helpers/html_helper.php"), 'functions.inc.php loads the shims before the html helper');
ok($pos("helpers/tlania_form_overrides.php") > -1 && $pos("helpers/tlania_form_overrides.php") < $pos("helpers/form_helper.php"), 'functions.inc.php loads the Tlania form overrides before the upstream form helper');
ok(strpos($fi, 'class ci_def') === false && strpos($fi, 'function config_item') === false, 'functions.inc.php no longer carries hand-written framework stand-ins');
preg_match("/case 'CI_Email':(.*?)break;/s", $fi, $m1);
preg_match("/case 'CI_Table':(.*?)break;/s", $fi, $m2);
ok(isset($m1[1]) && strpos($m1[1], 'ci_compat.php') !== false && strpos($m1[1], 'helpers/Email.php') !== false, 'the CI_Email autoload case loads the shims and Email.php');
ok(isset($m2[1]) && strpos($m2[1], 'ci_compat.php') !== false && strpos($m2[1], 'helpers/Table.php') !== false, 'the CI_Table autoload case loads the shims and Table.php');

// ---- behaviour
if (!is_file("$helpers/ci_compat.php") || !is_file("$helpers/tlania_form_overrides.php")) {
    ok(false, 'cannot load the helpers: shim files missing');
    echo "RESULT: $pass passed, $fail failed\n";
    exit(1);
}
load_new_flavor($helpers);
$got = battery();
$want = json_decode(file_get_contents(__DIR__ . '/lib/ci3_helpers_expected.json'), true);
foreach ($want as $name => $expected) {
    ok(array_key_exists($name, $got) && $got[$name] === $expected, "output of $name" . (array_key_exists($name, $got) && $got[$name] !== $expected ? ': got ' . json_encode($got[$name]) . ' want ' . json_encode($expected) : ''));
}
ok(count($got) === count($want), 'every battery case has an expected output (' . count($got) . ' cases)');
ok(count($php_diag) === 0, 'no PHP warning, notice or deprecation while loading and running the helpers' . (count($php_diag) ? ': ' . $php_diag[0] : ''));

echo "RESULT: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
