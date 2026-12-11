<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Validación de la beta.1: en Añadir troncal PJSIP, si se escribía el Usuario y después se cambiaba
 * Autenticación, enable_disable_auth() lo borraba: con «Entrante», «Ambos» o «Ninguna» vaciaba el campo
 * y con «Saliente» lo reponía con el valor guardado (vacío en una troncal nueva). La central registraba
 * entonces con el nombre de la troncal y el proveedor respondía 403.
 * Regla: cambiar Autenticación o Registro no pierde lo escrito en Usuario, Contraseña ni Servidor.
 * Con «Entrante», «Ambos» y «Ninguna» el Usuario se sigue desactivando y vaciando (muestra su aviso y no
 * se envía), pero lo escrito vuelve al elegir otra vez «Saliente».
 * Con node se ejecutan las funciones reales de core/page.trunks.php con un doble mínimo de jQuery
 * (SKIP si no hay node); sin node quedan las comprobaciones estáticas.
 *
 * Usage: php tests/trunk_pjsip_username_kept_test.php   (exit 1 on any FAIL)
 */
$fails = 0;
function check($name, $ok, $detail = '') { global $fails; echo ($ok ? 'PASS' : 'FAIL').": $name".($ok || $detail === '' ? '' : " -- $detail")."\n"; if (!$ok) $fails++; }

$src = file_get_contents(dirname(__DIR__).'/core/page.trunks.php');
$auth = preg_match('/\nfunction enable_disable_auth\(value\) \{.*?\n\}/s', $src, $m) === 1 ? $m[0] : '';
$reg = preg_match('/\nfunction enable_disable_reg\(value\) \{.*?\n\}/s', $src, $m) === 1 ? $m[0] : '';

/* ---------- estático ---------- */
check('page.trunks.php defines enable_disable_auth()', $auth !== '');
check('page.trunks.php defines enable_disable_reg()', $reg !== '');
check('enable_disable_auth() remembers the typed username before clearing it', strpos($auth, "data('typedvalue', ") !== false);
check('enable_disable_auth() never touches the secret or the server', strpos($auth, 'pjsip_secret') === false && strpos($auth, 'pjsip_server') === false);
check('enable_disable_reg() only enables or disables server and port (never changes their value)',
    strpos($reg, '.val(') === false && strpos($reg, "\$('#pjsip_server').prop('disabled',true);") !== false);
check('the Authentication and Registration selects still call their handlers',
    preg_match("/\\\$\('#pjsip_authentication'\)\.on\('change', function\(\) \{\s*enable_disable_auth\(this\.value\);/", $src) === 1
    && preg_match("/\\\$\('#pjsip_registration'\)\.on\('change', function\(\) \{\s*enable_disable_reg\(this\.value\);/", $src) === 1);

/* ---------- ejecución con node ---------- */
$node = trim((string)shell_exec('command -v node 2>/dev/null'));
if ($auth === '' || $reg === '') {
    check('the handlers run under node', false, 'function missing');
} elseif ($node === '') {
    echo "SKIP: enable_disable_auth()/enable_disable_reg() behaviour (node not installed)\n";
} else {
    // Los textos traducidos se imprimen con PHP: se sustituyen por su msgid.
    $code = preg_replace("/<\?php echo __\('([^']*)'\); \?>/", '$1', $auth.$reg);
    $script = <<<'JS'
var els, out = {};
function el(value) { return {value: value, disabled: false, placeholder: '', attr: {originalvalue: value}, store: {}}; }
function reset(original) {
  els = {pjsip_username: el(original), pjsip_secret: el('s3cr3t'), pjsip_registration: el('send'),
         pjsip_server: el('sip.example.invalid'), pjsip_port: el('5060')};
}
function wrap(e) {
  return {
    prop: function (k, v) { if (arguments.length < 2) { return e[k]; } e[k] = v; return this; },
    attr: function (k, v) { if (arguments.length < 2) { return e[k]; } e[k] = v; return this; },
    val: function (v) { if (arguments.length < 1) { return e.value; } e.value = (v === undefined || v === null) ? '' : String(v); return this; },
    data: function (k, v) { if (arguments.length < 2) { return k in e.store ? e.store[k] : e.attr[k]; } e.store[k] = v; return this; },
    trigger: function () { return this; }
  };
}
function $(sel) { return sel === 'select' ? wrap({}) : wrap(els[sel.slice(1)]); }
function snap() { var u = els.pjsip_username; return {v: u.value, off: u.disabled, ph: u.placeholder, reg: els.pjsip_registration.disabled}; }
__CODE__
// Troncal nueva: Usuario, luego Autenticación (orden de la guía).
reset(''); enable_disable_auth('outbound'); els.pjsip_username.value = 'rp-usuario';
enable_disable_auth('inbound'); out.newInbound = snap();
enable_disable_auth('outbound'); out.newBackOutbound = snap();
reset(''); enable_disable_auth('outbound'); els.pjsip_username.value = 'rp-usuario';
enable_disable_auth('outbound'); out.newSameOutbound = snap();
reset(''); enable_disable_auth('outbound'); els.pjsip_username.value = 'rp-usuario';
enable_disable_auth('none'); out.newNone = snap();
enable_disable_auth('both'); out.newBoth = snap();
enable_disable_auth('outbound'); out.newNoneBack = snap();
out.secretKept = els.pjsip_secret.value; out.serverKept = els.pjsip_server.value;
// Troncal guardada con «Ambos»: al abrirla el Usuario sale vacío y desactivado; «Saliente» repone el guardado.
reset('saved-user'); enable_disable_auth('both'); out.editBoth = snap();
enable_disable_auth('outbound'); out.editBothToOutbound = snap();
// Troncal guardada con «Saliente»: se corrige el Usuario y se cambia Autenticación de ida y vuelta.
reset('saved-user'); enable_disable_auth('outbound'); out.editOutbound = snap();
els.pjsip_username.value = 'new-user'; enable_disable_auth('both'); enable_disable_auth('outbound'); out.editChanged = snap();
// Registro: «Recibir» desactiva Servidor y Puerto sin borrarlos; «Enviar» los vuelve a activar.
reset('rp-usuario'); enable_disable_reg('receive');
out.regReceive = [els.pjsip_server.disabled, els.pjsip_port.disabled, els.pjsip_server.value, els.pjsip_port.value, els.pjsip_username.value];
enable_disable_reg('send');
out.regSend = [els.pjsip_server.disabled, els.pjsip_port.disabled, els.pjsip_server.value, els.pjsip_port.value];
console.log(JSON.stringify(out));
JS;
    $tmp = tempnam(sys_get_temp_dir(), 'trunkuser').'.js';
    file_put_contents($tmp, str_replace('__CODE__', $code, $script));
    $raw = (string)shell_exec(escapeshellarg($node).' '.escapeshellarg($tmp).' 2>&1');
    @unlink($tmp); @unlink(substr($tmp, 0, -3));
    $r = json_decode($raw, true);
    check('node: the handlers run', is_array($r), trim($raw));
    if (is_array($r)) {
        $j = function ($v) { return json_encode($v); };
        // Regla reparada
        check('node: Inbound disables and empties the username and shows the trunk-name hint',
            $r['newInbound'] === ['v' => '', 'off' => true, 'ph' => 'Username is trunk name', 'reg' => false], $j($r['newInbound']));
        check('node: back to Outbound restores the typed username', $r['newBackOutbound']['v'] === 'rp-usuario' && $r['newBackOutbound']['off'] === false, $j($r['newBackOutbound']));
        check('node: Outbound selected again keeps the typed username', $r['newSameOutbound']['v'] === 'rp-usuario' && $r['newSameOutbound']['off'] === false, $j($r['newSameOutbound']));
        check('node: None disables and empties the username and disables Registration',
            $r['newNone'] === ['v' => '', 'off' => true, 'ph' => 'Authentication disabled', 'reg' => true], $j($r['newNone']));
        check('node: None then Both still disables the username', $r['newBoth']['v'] === '' && $r['newBoth']['off'] === true && $r['newBoth']['reg'] === false, $j($r['newBoth']));
        check('node: None, Both, then Outbound restores the typed username and enables Registration',
            $r['newNoneBack'] === ['v' => 'rp-usuario', 'off' => false, 'ph' => '', 'reg' => false], $j($r['newNoneBack']));
        check('node: changing Authentication keeps the secret and the server', $r['secretKept'] === 's3cr3t' && $r['serverKept'] === 'sip.example.invalid');
        check('node: a corrected username survives Both and back to Outbound', $r['editChanged']['v'] === 'new-user' && $r['editChanged']['off'] === false, $j($r['editChanged']));
        // Comportamiento previo
        check('node: a saved Both trunk opens with the username empty and disabled', $r['editBoth']['v'] === '' && $r['editBoth']['off'] === true, $j($r['editBoth']));
        check('node: switching a saved Both trunk to Outbound shows the saved username', $r['editBothToOutbound']['v'] === 'saved-user' && $r['editBothToOutbound']['off'] === false, $j($r['editBothToOutbound']));
        check('node: a saved Outbound trunk opens with its username', $r['editOutbound']['v'] === 'saved-user' && $r['editOutbound']['off'] === false, $j($r['editOutbound']));
        check('node: Receive disables server and port and keeps their values (and the username)',
            $r['regReceive'] === [true, true, 'sip.example.invalid', '5060', 'rp-usuario'], $j($r['regReceive']));
        check('node: Send enables server and port again with their values', $r['regSend'] === [false, false, 'sip.example.invalid', '5060'], $j($r['regSend']));
    }
}

echo $fails === 0 ? "RESULT: all passed\n" : "RESULT: $fails failed\n";
exit($fails === 0 ? 0 : 1);
