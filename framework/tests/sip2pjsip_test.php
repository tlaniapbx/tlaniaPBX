<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * sip2pjsip convierte los dispositivos chan_sip en PJSIP. Tras restaurar un respaldo de un Tlania en EL8,
 * los dispositivos tech=sip quedaban en la base sin ningún endpoint PJSIP y la extensión no funcionaba
 * (se vio con un respaldo sintético en un servidor de prueba: la 7950 sin endpoint). Aquí se prueban las reglas de
 * conversión; la parte de base de datos se probó en un servidor de prueba con una extensión real.
 *
 * Uso: php framework/tests/sip2pjsip_test.php   (exit 1 si falla)
 */
error_reporting(E_ALL);
define('SIP2PJSIP_NO_MAIN', true);
$bin = dirname(__DIR__).'/amp_conf/bin/sip2pjsip';
require $bin;
$failures = 0;
function check($name, $ok, $detail = '')
{
    global $failures;
    echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
    if (!$ok) $failures++;
}

// las palabras clave que el formulario de la GUI guarda para un dispositivo PJSIP (volcado de una extensión real en un servidor de prueba)
$gui = array('secret', 'dtmfmode', 'context', 'trustrpid', 'sendrpid', 'qualifyfreq', 'transport', 'rtcp_mux', 'callgroup',
    'pickupgroup', 'disallow', 'allow', 'dial', 'accountcode', 'mailbox', 'deny', 'permit', 'ice_support', 'use_avpf',
    'dtls_cert_file', 'dtls_private_key', 'dtls_ca_file', 'dtls_setup', 'dtls_verify', 'media_encryption', 'message_context',
    'subscribe_context', 'allow_subscribe', 'stir_shaken', 'nat', 'max_contacts', 'remove_existing', 'qualify_timeout',
    'authenticate_qualify', 'direct_media', 'media_use_received_transport', 'outbound_proxy', 'account', 'callerid');

// una extensión chan_sip típica, como la deja un Tlania en EL8
$old = array('secret' => 'LegacySecret.7950', 'dtmfmode' => 'rfc2833', 'canreinvite' => 'no', 'context' => 'from-internal',
    'host' => 'dynamic', 'type' => 'friend', 'nat' => 'yes', 'port' => '5060', 'qualify' => 'yes', 'callgroup' => '',
    'pickupgroup' => '', 'disallow' => '', 'allow' => '', 'dial' => 'SIP/7950', 'accountcode' => '', 'mailbox' => '7950@device',
    'deny' => '0.0.0.0/0.0.0.0', 'permit' => '0.0.0.0/0.0.0.0', 'username' => '7950', 'transport' => 'udp',
    'encryption' => 'no', 'icesupport' => 'no', 'avpf' => 'no', 'callerid' => 'Legacy SIP <7950>', 'vmexten' => '');
$new = sip2pjsip_convert('7950', $old);

check('the converted device has exactly the keywords the GUI stores for a PJSIP device', array_keys($new) == $gui && count(array_diff($gui, array_keys($new))) == 0,
    implode(',', array_diff(array_keys($new), $gui)).' / '.implode(',', array_diff($gui, array_keys($new))));
check('the secret is kept', $new['secret'] === 'LegacySecret.7950');
check('dial becomes PJSIP/<id>', $new['dial'] === 'PJSIP/7950');
check('the mailbox loses the @device suffix', $new['mailbox'] === '7950');
check('transport udp becomes transport-udp', $new['transport'] === 'transport-udp');
check('the caller id is kept', $new['callerid'] === 'Legacy SIP <7950>');
check('the context is kept', $new['context'] === 'from-internal');
check('chan_sip-only keywords (type, host, port, username, qualify, canreinvite) are not copied',
    !array_intersect(array('type', 'host', 'port', 'username', 'qualify', 'canreinvite', 'encryption', 'icesupport', 'avpf'), array_keys($new)));
check('nat=yes stays yes', $new['nat'] === 'yes');
check('canreinvite=no gives direct_media=no', $new['direct_media'] === 'no');
check('allow and disallow are passed through (empty = the global ones)', $new['allow'] === '' && $new['disallow'] === '');

foreach (array('force_rport,comedia' => 'yes', 'force_rport' => 'yes', 'comedia' => 'yes', 'no' => 'no', 'never' => 'no') as $in => $out) {
    check("nat=$in gives nat=$out", sip2pjsip_convert('1', array('nat' => $in))['nat'] === $out);
}
check('canreinvite=yes gives direct_media=yes', sip2pjsip_convert('1', array('canreinvite' => 'yes'))['direct_media'] === 'yes');
check('encryption=yes (SDES) gives media_encryption=sdes', sip2pjsip_convert('1', array('encryption' => 'yes'))['media_encryption'] === 'sdes');
$w = sip2pjsip_convert('1', array('dtlsenable' => 'yes', 'avpf' => 'yes', 'icesupport' => 'yes', 'rtcp_mux' => 'yes', 'dtlssetup' => 'actpass', 'dtlsverify' => 'no'));
check('a WebRTC chan_sip device keeps ICE, AVPF, rtcp_mux and gets DTLS', $w['ice_support'] === 'yes' && $w['use_avpf'] === 'yes' && $w['rtcp_mux'] === 'yes' && $w['media_encryption'] === 'dtls');
check('a device with no value for a setting gets the GUI default', sip2pjsip_convert('1', array())['qualifyfreq'] === '60' && sip2pjsip_convert('1', array())['max_contacts'] === '1');
foreach (array('tcp' => 'transport-tcp', 'tls' => 'transport-tls', 'ws' => 'transport-ws', 'weird' => 'transport-udp', 'udp,tcp' => 'transport-udp', 'transport-wss' => 'transport-wss') as $in => $out) {
    check("transport $in gives $out", sip2pjsip_transport($in) === $out);
}
check('the plan never prints the secret', strpos(sip2pjsip_describe('7950', $old, $new), 'LegacySecret') === false);
check('the plan lists what changes', strpos(sip2pjsip_describe('7950', $old, $new), 'mailbox 7950@device -> 7950') !== false);

// por la línea de comandos: un argumento desconocido es un error de uso y no toca nada
$out = array(); exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg($bin).' --nope 2>&1', $out, $rc);
check('an unknown option exits with 2 and prints the usage', $rc === 2 && strpos(implode("\n", $out), 'usage: sip2pjsip') !== false);
check('the script is executable', is_executable($bin));
// el .deb construido ($TLANIA_DEB_DIR; falla cuando no está definido)
require_once dirname(__DIR__, 2).'/tests/lib/deb.php';
$deb = tlaniapbx_deb();
check('the package installs it root-owned 0755 in /usr/libexec/tlaniapbx, the same file (never run the asterisk-writable AMPBIN copy as root)',
    is_array($deb) && ($deb['entries']['/usr/libexec/tlaniapbx/sip2pjsip'] ?? '') === '-rwxr-xr-x root/root'
    && tlaniapbx_deb_cat('/usr/libexec/tlaniapbx/sip2pjsip') === file_get_contents($bin),
    is_string($deb) ? $deb : ($deb['entries']['/usr/libexec/tlaniapbx/sip2pjsip'] ?? 'missing'));
check('the ids are validated before they reach the Asterisk CLI', strpos(file_get_contents($bin), "preg_match('/^[0-9A-Za-z_-]+$/D'") !== false);

// --apply: la transacción, con SQLite en memoria (las mismas sentencias SQL que en MariaDB)
function fresh_db()
{
    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec('CREATE TABLE sip (id VARCHAR(20), keyword VARCHAR(30), data VARCHAR(255), flags INT)');
    $pdo->exec('CREATE TABLE devices (id VARCHAR(20), tech VARCHAR(10), dial VARCHAR(50))');
    foreach (array('good', 'bad') as $id) {
        $pdo->exec("INSERT INTO devices VALUES ('$id', 'sip', 'SIP/$id')");
        $pdo->exec("INSERT INTO sip VALUES ('$id', 'secret', 's-$id', 1), ('$id', 'type', 'friend', 2), ('$id', 'host', 'dynamic', 3)");
    }
    $pdo->exec("INSERT INTO devices VALUES ('9000', 'pjsip', 'PJSIP/9000')");
    $pdo->exec("INSERT INTO sip VALUES ('9000', 'secret', 'keepme', 2)");
    return $pdo;
}
function plan_for($ids, $pdo)
{
    $plan = array();
    foreach ($ids as $id) {
        $old = array();
        foreach ($pdo->query("SELECT keyword, data FROM sip WHERE id = '$id'")->fetchAll(PDO::FETCH_ASSOC) as $r) $old[$r['keyword']] = $r['data'];
        $plan[$id] = array($old, sip2pjsip_convert($id, $old));
    }
    return $plan;
}
$pdo = fresh_db();
sip2pjsip_apply($pdo, plan_for(array('good'), $pdo));
check('apply: the device becomes pjsip with dial PJSIP/<id>', $pdo->query("SELECT tech||' '||dial FROM devices WHERE id='good'")->fetchColumn() === 'pjsip PJSIP/good');
check('apply: its sip rows are replaced by the 39 pjsip rows, flags start at 2 (flags=1 rows are skipped by pjsip.conf)',
    (int)$pdo->query("SELECT COUNT(*) FROM sip WHERE id='good'")->fetchColumn() === 39 && (int)$pdo->query("SELECT MIN(flags) FROM sip WHERE id='good'")->fetchColumn() === 2);
check('apply: the secret survives', $pdo->query("SELECT data FROM sip WHERE id='good' AND keyword='secret'")->fetchColumn() === 's-good');
check('apply: chan_sip-only rows are gone', (int)$pdo->query("SELECT COUNT(*) FROM sip WHERE id='good' AND keyword IN ('type','host')")->fetchColumn() === 0);
check('apply: devices that were not in the plan are untouched',
    $pdo->query("SELECT tech FROM devices WHERE id='bad'")->fetchColumn() === 'sip' && $pdo->query("SELECT data FROM sip WHERE id='9000' AND keyword='secret'")->fetchColumn() === 'keepme');

// si falla una sentencia no queda nada a medias, tampoco los dispositivos anteriores del mismo plan
$pdo = fresh_db();
$pdo->exec("CREATE TRIGGER boom BEFORE INSERT ON sip WHEN NEW.id = 'bad' AND NEW.keyword = 'callerid' BEGIN SELECT RAISE(ABORT, 'boom'); END");
$threw = false;
try { sip2pjsip_apply($pdo, plan_for(array('good', 'bad'), $pdo)); } catch (PDOException $e) { $threw = true; }
check('apply: a failing statement throws', $threw);
check('apply: and rolls back everything, including the device converted before it',
    $pdo->query("SELECT tech FROM devices WHERE id='good'")->fetchColumn() === 'sip'
    && (int)$pdo->query("SELECT COUNT(*) FROM sip WHERE id='good'")->fetchColumn() === 3
    && (int)$pdo->query("SELECT COUNT(*) FROM sip WHERE id='bad'")->fetchColumn() === 3);
check('apply: the UPDATE only touches devices that are still tech=sip', strpos(file_get_contents($bin), "AND tech = 'sip'") !== false);

$src = file_get_contents($bin);
check('devices with an id that is not extension-shaped are reported, not dropped silently', strpos($src, 'is NOT converted, fix it by hand') !== false);
check('a failed astdb update is reported with the command to run by hand', strpos($src, 'could not update the Asterisk database') !== false && strpos($src, "asterisk -rx 'database put DEVICE") !== false);

// --upgrade: el %posttrans lo ejecuta tras install_amp. Plan (dry run) en el log, aplica solo si hay
// dispositivos convertibles, avisa al administrador con la tabla notifications y es idempotente.
function upgrade_db()
{
    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec('CREATE TABLE sip (id VARCHAR(20), keyword VARCHAR(30), data VARCHAR(255), flags INT)');
    $pdo->exec('CREATE TABLE devices (id VARCHAR(20), tech VARCHAR(10), dial VARCHAR(50))');
    $pdo->exec("CREATE TABLE trunks (trunkid INT, tech VARCHAR(20))");
    // el esquema de framework/SQL/newinstall.sqlite3.sql
    $pdo->exec("CREATE TABLE notifications (module varchar(24) NOT NULL default '', id varchar(24) NOT NULL default '',
        level int(11) NOT NULL default '0', display_text varchar(255) NOT NULL default '', extended_text blob NOT NULL,
        link varchar(255) NOT NULL default '', reset tinyint(4) NOT NULL default '0', candelete tinyint(4) NOT NULL default '0',
        timestamp int(11) NOT NULL default '0', PRIMARY KEY (module,id))");
    foreach (array('7950', '7951') as $id) {
        $pdo->exec("INSERT INTO devices VALUES ('$id', 'sip', 'SIP/$id')");
        $pdo->exec("INSERT INTO sip VALUES ('$id', 'secret', 's-$id', 1), ('$id', 'type', 'friend', 2), ('$id', 'host', 'dynamic', 3), ('$id', 'mailbox', '$id@device', 4)");
    }
    $pdo->exec("INSERT INTO devices VALUES ('bad id<b>', 'sip', 'SIP/bad')");
    $pdo->exec("INSERT INTO devices VALUES ('9000', 'pjsip', 'PJSIP/9000')");
    $pdo->exec("INSERT INTO sip VALUES ('9000', 'secret', 'keepme', 2)");
    $pdo->exec("INSERT INTO trunks VALUES (1, 'sip')");
    return $pdo;
}
$tmp = sys_get_temp_dir().'/sip2pjsip_test.'.getmypid();
@mkdir($tmp, 0700);
$log = "$tmp/sip2pjsip.log";
$calls = array();
$runner = function (array $cmd) use (&$calls) { $calls[] = implode(' ', $cmd); return 0; };
$pdo = upgrade_db();
ob_start(); $rc = sip2pjsip_upgrade($pdo, $log, $tmp, $runner, '/AMPBIN'); ob_end_clean();
$text = (string)@file_get_contents($log);
check('upgrade: exits 0', $rc === 0);
check('upgrade: every extension-shaped chan_sip device becomes pjsip',
    $pdo->query("SELECT GROUP_CONCAT(id||'='||tech||'/'||dial, ' ') FROM devices WHERE id IN ('7950','7951') ORDER BY id")->fetchColumn() === '7950=pjsip/PJSIP/7950 7951=pjsip/PJSIP/7951');
check('upgrade: their sip rows are the 39 pjsip rows', (int)$pdo->query("SELECT COUNT(*) FROM sip WHERE id='7950'")->fetchColumn() === 39);
check('upgrade: a pjsip device is untouched', $pdo->query("SELECT data FROM sip WHERE id='9000'")->fetchColumn() === 'keepme');
check('upgrade: the device with a bad id is left as sip', $pdo->query("SELECT tech FROM devices WHERE id='bad id<b>'")->fetchColumn() === 'sip');
check('upgrade: the log has the dry run plan before the apply',
    ($a = strpos($text, '7950: ')) !== false && ($b = strpos($text, '2 device(s) converted')) !== false && $a < $b && strpos($text, 'dry run') !== false);
check('upgrade: the log lists the skipped id and the sip trunk', strpos($text, "'bad id<b>'") !== false && strpos($text, '1 trunk(s) use tech=sip') !== false);
check('upgrade: the log has no secret', strpos($text, 's-7950') === false);
check('upgrade: the original rows are saved first (0600 JSON backup)',
    count($b = glob("$tmp/sip2pjsip-*.json")) === 1 && (fileperms($b[0]) & 0777) === 0600 && strpos(file_get_contents($b[0]), 's-7950') !== false);
check('upgrade: astdb dial updated, then retrieve_conf and core reload, in that order',
    $calls === array('asterisk -rx database put DEVICE 7950/dial PJSIP/7950', 'asterisk -rx database put DEVICE 7951/dial PJSIP/7951',
        '/AMPBIN/retrieve_conf', 'asterisk -rx core reload'), implode(' | ', $calls));
$n = $pdo->query("SELECT * FROM notifications WHERE module='core' AND id='SIP2PJSIP'")->fetch(PDO::FETCH_ASSOC);
check('upgrade: the admin gets a dashboard warning (notifications, level 500, deletable)',
    $n && (int)$n['level'] === 500 && (int)$n['candelete'] === 1 && strpos($n['extended_text'], $log) !== false, var_export($n, true));
check('upgrade: the warning names the skipped id (HTML-escaped: the dashboard prints extended_text raw) and the trunks',
    $n && strpos($n['extended_text'], 'bad id&lt;b&gt;') !== false && strpos($n['extended_text'], '<b>') === false && strpos($n['extended_text'], '1 trunk') !== false);

// segunda ejecución: nada que hacer, nada cambia, ni retrieve_conf ni reload
$calls = array(); $before = $pdo->query("SELECT GROUP_CONCAT(id||keyword||data||flags) FROM sip")->fetchColumn();
ob_start(); $rc = sip2pjsip_upgrade($pdo, $log, $tmp, $runner, '/AMPBIN'); ob_end_clean();
check('upgrade again: exits 0 and changes nothing', $rc === 0 && $pdo->query("SELECT GROUP_CONCAT(id||keyword||data||flags) FROM sip")->fetchColumn() === $before);
check('upgrade again: no retrieve_conf, no reload, no new backup', $calls === array() && count(glob("$tmp/sip2pjsip-*.json")) === 1, implode(' | ', $calls));
check('upgrade again: the log says there is nothing to convert', substr_count((string)file_get_contents($log), 'No chan_sip devices to convert.') === 1);

// sin dispositivos chan_sip ni nada omitido: ningún aviso, y uno anterior se borra
$pdo = upgrade_db();
$pdo->exec("DELETE FROM devices WHERE tech = 'sip'"); $pdo->exec("DELETE FROM trunks");
$pdo->exec("INSERT INTO notifications VALUES ('core', 'SIP2PJSIP', 500, 'old', 'old', '', 0, 1, 0)");
$calls = array();
ob_start(); $rc = sip2pjsip_upgrade($pdo, "$tmp/clean.log", $tmp, $runner, '/AMPBIN'); ob_end_clean();
check('clean system: exits 0, runs nothing, clears the old warning',
    $rc === 0 && $calls === array() && (int)$pdo->query("SELECT COUNT(*) FROM notifications")->fetchColumn() === 0);

// la conversión falla: se revierte, se registra y el administrador ve un error
$pdo = upgrade_db();
$pdo->exec("CREATE TRIGGER boom BEFORE INSERT ON sip WHEN NEW.id = '7951' AND NEW.keyword = 'callerid' BEGIN SELECT RAISE(ABORT, 'boom'); END");
$calls = array();
ob_start(); $rc = sip2pjsip_upgrade($pdo, "$tmp/fail.log", $tmp, $runner, '/AMPBIN'); ob_end_clean();
$n = $pdo->query("SELECT level FROM notifications WHERE module='core' AND id='SIP2PJSIP'")->fetchColumn();
check('failed apply: exits 1, rolled back, error notification (400), no reload',
    $rc === 1 && $pdo->query("SELECT tech FROM devices WHERE id='7950'")->fetchColumn() === 'sip' && (int)$n === 400 && $calls === array()
    && strpos((string)file_get_contents("$tmp/fail.log"), 'rolled back') !== false);

// sin cambios en el modo manual: el dry run de siempre (sin --upgrade) no toca la base ni escribe log
$pdo = upgrade_db();
ob_start(); $rc = sip2pjsip_main(array('sip2pjsip'), $pdo); $o = ob_get_clean();
check('manual dry run as before: prints the plan and "would be converted", changes nothing',
    $rc === 0 && strpos($o, '2 device(s) would be converted. Run again with --apply to do it.') !== false
    && strpos($o, 'NOTE: 1 trunk(s) use tech=sip') !== false
    && (int)$pdo->query("SELECT COUNT(*) FROM devices WHERE tech='sip'")->fetchColumn() === 3
    && (int)$pdo->query("SELECT COUNT(*) FROM notifications")->fetchColumn() === 0);
array_map('unlink', glob("$tmp/*")); @rmdir($tmp);

echo $failures ? "$failures FAILED\n" : "ALL PASS\n";
exit($failures ? 1 : 0);
