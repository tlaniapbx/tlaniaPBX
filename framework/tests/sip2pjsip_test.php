<?php
/*
 * sip2pjsip convierte los dispositivos chan_sip en PJSIP. Tras restaurar un respaldo de un Issabel en EL8,
 * los dispositivos tech=sip quedaban en la base sin ningún endpoint PJSIP y la extensión no funcionaba
 * (se vio con un respaldo sintético en la VM: la 7950 sin endpoint). Aquí se prueban las reglas de
 * conversión; la parte de base de datos se probó en la VM con una extensión real.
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

// las palabras clave que el formulario de la GUI guarda para un dispositivo PJSIP (volcado de una extensión real en la VM)
$gui = array('secret', 'dtmfmode', 'context', 'trustrpid', 'sendrpid', 'qualifyfreq', 'transport', 'rtcp_mux', 'callgroup',
    'pickupgroup', 'disallow', 'allow', 'dial', 'accountcode', 'mailbox', 'deny', 'permit', 'ice_support', 'use_avpf',
    'dtls_cert_file', 'dtls_private_key', 'dtls_ca_file', 'dtls_setup', 'dtls_verify', 'media_encryption', 'message_context',
    'subscribe_context', 'allow_subscribe', 'stir_shaken', 'nat', 'max_contacts', 'remove_existing', 'qualify_timeout',
    'authenticate_qualify', 'direct_media', 'media_use_received_transport', 'outbound_proxy', 'account', 'callerid');

// una extensión chan_sip típica, como la deja un Issabel en EL8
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
$spec = file_get_contents(dirname(__DIR__, 2).'/issabelPBX.spec');
check('the spec installs it root-owned in libexec and lists it in %files (never run the asterisk-writable AMPBIN copy as root)',
    strpos($spec, 'install -m 0755 framework/amp_conf/bin/sip2pjsip %{buildroot}%{_libexecdir}/issabelpbx/sip2pjsip') !== false
    && strpos($spec, '%attr(0755,root,root) %{_libexecdir}/issabelpbx/sip2pjsip') !== false);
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

echo $failures ? "$failures FAILED\n" : "ALL PASS\n";
exit($failures ? 1 : 0);
