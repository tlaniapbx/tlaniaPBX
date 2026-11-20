<?php
// Siembra los fixtures de la prueba de actualización mediante las funciones reales de issabelPBX,
// las que llaman las páginas de Extensions y Trunks: una extensión PJSIP 7001 con un
// buzón de voz y una troncal PJSIP "upgtrunk". Se ejecuta dentro del contenedor como el
// usuario asterisk (como php-fpm): runuser -u asterisk -- php seed.php
// Idempotente: no hace nada cuando los fixtures ya existen.
$bootstrap_settings['issabelpbx_auth'] = false;
if (!@include_once('/etc/issabelpbx.conf')) {
    fwrite(STDERR, "seed: cannot bootstrap issabelPBX\n");
    exit(1);
}

$ext = '7001';
$done = array();

if (!core_users_get($ext)) {
    // lo que la página Extensions envía para una nueva extensión PJSIP
    $_REQUEST = array(
        'display' => 'extensions', 'action' => 'add', 'tech' => 'pjsip',
        'extension' => $ext, 'name' => 'Upgrade Test', 'outboundcid' => '',
        'sipname' => '', 'ringtimer' => '0', 'callwaiting' => 'enabled',
        'pinless' => 'disabled', 'cfringtimer' => '0',
        'concurrency_limit' => '0', 'answermode' => 'disabled',
        'cid_masquerade' => '', 'password' => '', 'dialopts' => '',
        'noanswer' => '', 'noanswer_dest' => '', 'noanswer_cid' => '',
        'busy_dest' => '', 'busy_cid' => '', 'chanunavail_dest' => '',
        'chanunavail_cid' => '', 'newdid' => '', 'newdidcid' => '',
        'newdid_name' => '', 'recording_in_external' => 'dontcare',
        'recording_out_external' => 'dontcare',
        'recording_in_internal' => 'dontcare',
        'recording_out_internal' => 'dontcare',
        'recording_ondemand' => 'disabled', 'recording_priority' => '10',
        'voicemail' => 'default', 'vm' => 'enabled', 'vmcontext' => 'default',
        'vmpwd' => '7001', 'email' => 'upgrade-test@example.invalid',
        'pager' => '', 'options' => '', 'attach' => 'attach=no',
        'saycid' => 'saycid=no', 'envelope' => 'envelope=no',
        'delete' => 'delete=no', 'emergency_cid' => '',
        'devinfo_secret' => 'UpgTest7001xyz', 'devinfo_dtmfmode' => 'rfc4733',
        'devinfo_context' => 'from-internal', 'devinfo_host' => 'dynamic',
        'devinfo_type' => 'friend', 'devinfo_nat' => 'yes',
        'devinfo_disallow' => 'all', 'devinfo_allow' => 'ulaw&alaw',
        'devinfo_dial' => '', 'devinfo_mailbox' => '',
        'devinfo_max_contacts' => '1',
    );
    if (!core_users_add($_REQUEST)) {
        fwrite(STDERR, "seed: core_users_add failed\n");
        exit(1);
    }
    if (!core_devices_add($ext, 'pjsip', '', 'fixed', $ext, 'Upgrade Test', '')) {
        fwrite(STDERR, "seed: core_devices_add failed\n");
        exit(1);
    }
    voicemail_mailbox_add($ext, $_REQUEST);
    $done[] = 'extension';
}

if (!$db->getOne("SELECT COUNT(*) FROM trunks WHERE channelid='upgtrunk'")) {
    // el userconfig que la página Trunks construye a partir de sus campos pjsip_*
    $userconfig = "context=from-pstn\ntransport=transport-udp\nserver=203.0.113.10\n"
        ."port=5060\nusername=upgtrunk\nsecret=UpgTrunkSecret9\nauthentication=outbound\n"
        ."registration=none\nqualify_frequency=60\ndtmf_mode=auto\ncodecs=ulaw,alaw\n";
    core_trunks_add('pjsip', 'upgtrunk', '', '', '', '', '', $userconfig, '', '', '', 'off', 'upgtrunk', '', 'off', false);
    $done[] = 'trunk';
}

needreload();
echo "seed: ".(count($done) ? implode(',', $done)." added" : "already present")."\n";
