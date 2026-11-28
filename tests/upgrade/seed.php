<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
// Siembra los fixtures de la prueba de actualización mediante las funciones reales de tlaniaPBX,
// las que llaman las páginas de Extensions, Trunks y Queues: una extensión PJSIP 7001 con un
// buzón de voz, una troncal PJSIP "upgtrunk", una cola 7100 con 7001 como miembro y tres
// registros CDR en asteriskcdrdb.cdr (uniqueid upgtest-*). Se ejecuta dentro del contenedor como
// el usuario asterisk (como php-fpm): runuser -u asterisk -- php seed.php
// Idempotente: no hace nada cuando los fixtures ya existen.
$bootstrap_settings['tlaniapbx_auth'] = false;
if (!@include_once('/etc/tlaniapbx.conf')) {
    fwrite(STDERR, "seed: cannot bootstrap tlaniaPBX\n");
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

if (!$db->getOne("SELECT COUNT(*) FROM queues_config WHERE extension='7100'")) {
    // lo que la página Queues envía para una cola nueva con un miembro estático
    $_REQUEST = array(
        'maxlen' => '0', 'joinempty' => 'yes', 'leavewhenempty' => 'no', 'strategy' => 'ringall',
        'timeout' => '15', 'retry' => '5', 'wrapuptime' => '0', 'announcefreq' => '0',
        'announceholdtime' => 'no', 'announceposition' => 'no', 'pannouncefreq' => '0',
        'monitor-format' => '', 'eventwhencalled' => 'no', 'eventmemberstatus' => 'no',
        'weight' => '0', 'reportholdtime' => 'no', 'autopause' => 'no', 'autopausedelay' => '0',
        'servicelevel' => '60', 'memberdelay' => '0', 'timeoutrestart' => 'no',
        'skip_joinannounce' => '', 'music' => 'default', 'rtone' => '0',
    );
    if (queues_add('7100', 'Upgrade Queue', '', '', 'app-blackhole,hangup,1', '', '',
            array('Local/7001@from-queue/n,0'), '', '0', '', '0', '', '0', '0', array()) === false) {
        fwrite(STDERR, "seed: queues_add failed\n");
        exit(1);
    }
    $done[] = 'queue';
}

// registros CDR (los escribe Asterisk por ODBC; aquí directamente, con uniqueid propios)
if (!$db->getOne("SELECT COUNT(*) FROM asteriskcdrdb.cdr WHERE uniqueid LIKE 'upgtest-%'")) {
    for ($i = 1; $i <= 3; $i++) {
        $r = $db->query("INSERT INTO asteriskcdrdb.cdr (calldate, clid, src, dst, dcontext, channel,"
            ." lastapp, duration, billsec, disposition, uniqueid, linkedid) VALUES"
            ." ('2026-11-2$i 10:00:00', '\"Upgrade Test\" <7001>', '7001', '710$i', 'from-internal',"
            ." 'PJSIP/7001-0000000$i', 'Dial', ".(10 * $i).", ".(5 * $i).", 'ANSWERED', 'upgtest-$i', 'upgtest-$i')");
        if (DB::IsError($r)) {
            fwrite(STDERR, "seed: CDR insert failed: ".$r->getMessage()."\n");
            exit(1);
        }
    }
    $done[] = 'cdr';
}

needreload();
echo "seed: ".(count($done) ? implode(',', $done)." added" : "already present")."\n";
