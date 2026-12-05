<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Con DEVICE_STRONG_SECRETS activo, guardar un dispositivo SIP/PJSIP o IAX2 con una contraseña
 * débil mostraba «Por favor, introduzca una contraseña para este dispositivo» (el mensaje de
 * contraseña vacía): weakSecret() formaba parte de la misma validación del campo y el formulario
 * mostraba el mensaje genérico del campo, que además desaparecía a los 5 segundos.
 *
 * Esta prueba comprueba:
 *  (a) la validación del campo «secret» solo cubre el caso vacío y conserva su mensaje;
 *  (b) la contraseña débil tiene su propio mensaje, ligado a la opción «secret» de IAX2 y SIP
 *      (PJSIP reutiliza la de SIP) solo cuando DEVICE_STRONG_SECRETS está activo;
 *  (c) core_devices_configpageload() agrega la comprobación al envío del formulario después de
 *      las validaciones de los campos;
 *  (d) con node: el JavaScript generado, junto con isEmpty() y weakSecret() reales de pbxlib.js,
 *      muestra el mensaje vacío sin cambios, el mensaje de contraseña débil sin temporizador
 *      (persistente) y deja guardar una contraseña fuerte o sin cambios (SKIP si no hay node);
 *  (e) el mensaje nuevo tiene traducción en amp.po (es_ES) y el catálogo compila con msgfmt -c.
 *
 * Uso: php tests/core_weak_secret_message_test.php   (termina con código 1 si hay algún FAIL)
 */
error_reporting(E_ALL);
$fails = 0;
function check($name, $ok, $detail = '')
{
    global $fails;
    echo ($ok ? 'PASS' : 'FAIL').": $name".($ok || $detail === '' ? '' : " -- $detail")."\n";
    if (!$ok) $fails++;
}

$root = dirname(__DIR__);
$core = file_get_contents($root.'/core/functions.inc.php');
$pbxlib = file_get_contents($root.'/framework/amp_conf/htdocs/admin/assets/js/pbxlib.js');
$po_file = $root.'/framework/amp_conf/htdocs/admin/i18n/es_ES/LC_MESSAGES/amp.po';

const EMPTY_MSG = 'Please enter a Secret for this device';
const WEAK_MSG = 'The secret is weak: use at least six characters, including at least two numbers and two letters.';

function func_body($src, $name)
{
    $start = strpos($src, "function $name(");
    if ($start === false) return '';
    $end = strpos($src, "\nfunction ", $start + 10);
    return substr($src, $start, ($end === false ? strlen($src) : $end) - $start);
}

function __($s) { return $s; }

$init = func_body($core, 'core_devices_configpageinit');
$load = func_body($core, 'core_devices_configpageload');

/* (a) y (b): el bloque real de mensajes y validación, ejecutado con y sin DEVICE_STRONG_SECRETS. */
$a = strpos($init, '$msgInvalidChannel =');
$b = strpos($init, '// zap');
$block = ($a !== false && $b !== false) ? substr($init, $a, $b - $a) : '';
check('secret validation block found in core_devices_configpageinit()', $block !== '');
function run_block($block, $strong)
{
    $amp_conf = array('DEVICE_STRONG_SECRETS' => $strong);
    eval($block);
    return get_defined_vars();
}
$on = run_block($block, true);
$off = run_block($block, false);
check('empty-secret message is unchanged', ($on['msgInvalidSecret'] ?? null) === EMPTY_MSG);
check('field validation only covers the empty secret (strong secrets on)',
    isset($on['secret_validation']) && strpos($on['secret_validation'], 'weakSecret') === false
    && strpos($on['secret_validation'], 'isEmpty() && !confirm(') !== false, $on['secret_validation'] ?? '');
check('field validation is the same with strong secrets off',
    isset($off['secret_validation']) && $off['secret_validation'] === ($on['secret_validation'] ?? null));

preg_match_all('/^\s*\$tmparr\[\'secret\'\] = array\(.*\);$/m', $init, $m);
check('two secret options (IAX2, SIP/PJSIP)', count($m[0]) === 2, count($m[0]).' found');
foreach ($m[0] as $i => $line) {
    foreach (array('on' => $on, 'off' => $off) as $mode => $vars) {
        $tmparr = array();
        $tt = 'tt';
        extract($vars);
        eval($line);
        $opt = $tmparr['secret'];
        check("secret option #$i keeps the empty-secret failvalidationmsg ($mode)", $opt['failvalidationmsg'] === EMPTY_MSG);
        check("secret option #$i weak-secret message ($mode)",
            ($opt['weaksecretmsg'] ?? '') === ($mode === 'on' ? WEAK_MSG : ''), var_export($opt['weaksecretmsg'] ?? null, true));
    }
}

/* (c) */
check('configpageload adds the weak-secret check after the field validations',
    preg_match('/if \(!empty\(\$devoptarr\[\'weaksecretmsg\'\]\)\)\s*\{\s*\$currentcomponent->addjsfunc\(\'onsubmit\(theForm\)\', core_devices_weak_secret_js\(\$devopname, \$devoptarr\[\'weaksecretmsg\'\]\), 6\);/', $load) === 1);

$helper = func_body($core, 'core_devices_weak_secret_js');
check('core_devices_weak_secret_js() exists', $helper !== '');
if ($helper !== '') {
    eval(substr($helper, 0, strrpos($helper, '}') + 1));
    /* Una traducción con bytes UTF-8 inválidos no debe dejar «text:» sin cadena: el JavaScript roto
     * anularía todo el onsubmit y el formulario se enviaría sin validar. */
    $badjs = core_devices_weak_secret_js('devinfo_secret', "Contrase\xf1a d\xe9bil");
    check('an invalid UTF-8 message still yields a JavaScript string', preg_match('/text:"[^"]*"\}/', $badjs) === 1, $badjs);
}

/* (d) */
$node = trim((string)shell_exec('command -v node 2>/dev/null'));
if ($helper === '' || !isset($on['secret_validation'])) {
    check('weak-secret JavaScript behaviour', false, 'helper or validation missing');
} elseif ($node === '') {
    echo "SKIP: weak-secret JavaScript behaviour (node not installed)\n";
} else {
    /* Igual que guitext::generatevalidation() en components.class.php. */
    $fieldjs = "\tif (".str_replace('()', '(theForm.devinfo_secret.value,theForm)', $on['secret_validation']).") \n"
        ."\t\treturn warnInvalid(theForm.devinfo_secret, \"".EMPTY_MSG."\");\n";
    $weakjs = core_devices_weak_secret_js('devinfo_secret', WEAK_MSG);
    $lib = func_body($pbxlib, 'warnInvalid')."\n".func_body($pbxlib, 'isEmpty')."\n";
    $ws = func_body($pbxlib, 'weakSecret');
    $lib .= substr($ws, 0, strpos($ws, "\n}") + 2)."\n";
    $js = 'var ipbx={msg:{framework:{weakSecret:{length:"len",types:"types"}}}};'
        .'var shown=[];var Swal={fire:function(o){shown.push(o);}};var confirmAnswer=false;'
        .'function confirm(){return confirmAnswer;}'
        .'var fields={};var document={getElementById:function(id){return fields[id];}};'
        .$lib
        ."function onsubmitStrong(theForm){\n$fieldjs$weakjs\treturn true;\n}\n"
        ."function onsubmitOff(theForm){\n$fieldjs\treturn true;\n}\n"
        .'function run(f,value,orig,answer){shown=[];confirmAnswer=answer;'
        .'fields.devinfo_secret={value:value,focus:function(){},select:function(){}};'
        .'fields.devinfo_secret_origional={value:orig};'
        .'var r=f({devinfo_secret:fields.devinfo_secret});var last=shown[shown.length-1]||null;'
        .'return {ok:r,text:last?last.text:null,timer:last?(last.timer===undefined?null:last.timer):null};}'
        .'var out={'
        .'emptyCancel:run(onsubmitStrong,"","",false),'
        .'emptyAccept:run(onsubmitStrong,"","",true),'
        .'short:run(onsubmitStrong,"ab1","",false),'
        .'oneDigit:run(onsubmitStrong,"abcdef1","",false),'
        .'strong:run(onsubmitStrong,"ab12cd","",false),'
        .'unchanged:run(onsubmitStrong,"abc","abc",false),'
        .'offWeak:run(onsubmitOff,"abc","",false),'
        .'offEmpty:run(onsubmitOff,"","",false)'
        .'};console.log(JSON.stringify(out));';
    $tmp = tempnam(sys_get_temp_dir(), 'weaksecret');
    file_put_contents($tmp, $js);
    $res = json_decode((string)shell_exec(escapeshellarg($node).' '.escapeshellarg($tmp).' 2>&1'), true);
    @unlink($tmp);
    check('generated JavaScript runs', is_array($res));
    $res = is_array($res) ? $res : array();
    $is = function ($k, $ok, $text, $persistent = null) use ($res) {
        $r = $res[$k] ?? null;
        $good = is_array($r) && $r['ok'] === $ok && $r['text'] === $text
            && ($persistent === null || ($r['timer'] === null) === $persistent);
        check("scenario $k", $good, json_encode($r));
    };
    $is('emptyCancel', false, EMPTY_MSG);
    $is('emptyAccept', true, null);
    $is('short', false, WEAK_MSG, true);
    $is('oneDigit', false, WEAK_MSG, true);
    $is('strong', true, null);
    $is('unchanged', true, null);
    $is('offWeak', true, null);
    $is('offEmpty', false, EMPTY_MSG);
}

/* (e) */
$po = file_get_contents($po_file);
check('weak-secret message translated in amp.po (es_ES)',
    strpos($po, 'msgid "'.WEAK_MSG."\"\nmsgstr \"La contraseña es débil: use al menos seis caracteres, con al menos dos números y dos letras.\"") !== false);
$msgfmt = trim((string)shell_exec('command -v msgfmt 2>/dev/null'));
if ($msgfmt === '') {
    echo "SKIP: msgfmt -c amp.po (gettext not installed)\n";
} else {
    $mo = tempnam(sys_get_temp_dir(), 'mo');
    exec(escapeshellarg($msgfmt).' -c -o '.escapeshellarg($mo).' '.escapeshellarg($po_file).' 2>&1', $out, $rc);
    @unlink($mo);
    check('amp.po (es_ES) compiles with msgfmt -c', $rc === 0, implode(' ', $out));
}

exit($fails ? 1 : 0);
