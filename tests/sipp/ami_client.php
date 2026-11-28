<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Cliente AMI para transport_scenarios.sh (escenario A). Se ejecuta dentro del contenedor
 * de la PBX como el usuario asterisk:
 *
 *   php ami_client.php raw USER SECRET [ACCIÓN...]
 *       Sesión TCP cruda a 127.0.0.1:5038: Login con USER/SECRET, luego cada
 *       ACTION (Ping, CoreStatus, Command, Originate). Imprime una línea por
 *       paso: "<paso>: <Response> | <Message>".
 *   php ami_client.php events USER SECRET on|off SECONDS READYFILE
 *       Login con "Events: on|off", crea READYFILE con touch, recopila eventos durante
 *       SECONDS e imprime "EVENTS <cantidad> <nombre=cantidad,...>".
 *   php ami_client.php getvar CHANNEL VARIABLE
 *       GetVar mediante el php-asmanager del framework ($astman del bootstrap).
 *   php ami_client.php restart DIR
 *       php-asmanager del framework ($astman del bootstrap, AMPMGRUSER) a través de un
 *       reinicio de Asterisk dirigido por el shell mediante archivos marcador en DIR:
 *       touch DIR/ready, esperar DIR/bounced (Asterisk reiniciado y totalmente
 *       arrancado) -> Command debe tener éxito mediante la reconexión de la biblioteca.
 *   php ami_client.php down DIR
 *       La misma biblioteca mientras Asterisk está detenido: touch DIR/ready, esperar
 *       DIR/down -> Command debe devolver false en un tiempo acotado (sin fatal),
 *       touch DIR/downdone, esperar DIR/up -> Command debe reconectar.
 */

function say($s) { echo $s, "\n"; @ob_flush(); flush(); }

function raw_read_packet($fp) {
    $pkt = array();
    while (($line = fgets($fp, 8192)) !== false) {
        $line = rtrim($line, "\r\n");
        if ($line === '') {
            if ($pkt) return $pkt;
            continue;
        }
        $p = strpos($line, ':');
        if ($p !== false) {
            $k = substr($line, 0, $p);
            $v = ltrim(substr($line, $p + 1));
            $pkt[$k] = isset($pkt[$k]) ? $pkt[$k] . "\n" . $v : $v;
        }
    }
    return $pkt ?: false;
}

function raw_action($fp, $action, $fields, $id) {
    $req = "Action: $action\r\nActionID: $id\r\n";
    foreach ($fields as $k => $v) $req .= "$k: $v\r\n";
    fwrite($fp, $req . "\r\n");
    // descartar eventos hasta la respuesta de este ActionID
    while (($pkt = raw_read_packet($fp)) !== false) {
        if (isset($pkt['Response']) && ($pkt['ActionID'] ?? '') === $id) return $pkt;
    }
    return false;
}

function raw_login($user, $secret, $events = 'off') {
    $fp = @fsockopen('127.0.0.1', 5038, $errno, $errstr, 5);
    if (!$fp) { say("CONNECT: failed ($errno) $errstr"); exit(3); }
    stream_set_timeout($fp, 10);
    fgets($fp); // banner
    $r = raw_action($fp, 'Login', array('Username' => $user, 'Secret' => $secret, 'Events' => $events), 'login');
    say('LOGIN: ' . ($r['Response'] ?? 'none') . ' | ' . ($r['Message'] ?? ''));
    return array($fp, ($r['Response'] ?? '') === 'Success');
}

$mode = $argv[1] ?? '';

if ($mode === 'raw') {
    list(, , $user, $secret) = $argv;
    list($fp, $ok) = raw_login($user, $secret);
    if (!$ok) exit(0);
    $actions = array(
        'Ping'       => array(),
        'CoreStatus' => array(),
        'Command'    => array('Command' => 'core show version'),
        'Originate'  => array('Channel' => 'Local/*43@from-internal', 'Application' => 'Wait',
                              'Data' => '1', 'Async' => 'true'),
    );
    foreach (array_slice($argv, 4) as $i => $a) {
        $r = raw_action($fp, $a, $actions[$a] ?? array(), "a$i");
        say("$a: " . ($r['Response'] ?? 'none') . ' | ' . ($r['Message'] ?? ''));
    }
    raw_action($fp, 'Logoff', array(), 'bye');
    fclose($fp);
    exit(0);
}

if ($mode === 'events') {
    list(, , $user, $secret, $ev, $secs, $ready) = $argv;
    list($fp, $ok) = raw_login($user, $secret, $ev);
    if (!$ok) exit(0);
    touch($ready);
    stream_set_timeout($fp, 1);
    $end = microtime(true) + (float)$secs;
    $count = array();
    while (microtime(true) < $end) {
        $pkt = raw_read_packet($fp);
        if ($pkt === false) {
            if (feof($fp)) break;
            continue;
        }
        if (isset($pkt['Event'])) $count[$pkt['Event']] = ($count[$pkt['Event']] ?? 0) + 1;
    }
    ksort($count);
    $list = array();
    foreach ($count as $k => $v) $list[] = "$k=$v";
    say('EVENTS ' . array_sum($count) . ' ' . implode(',', $list));
    fclose($fp);
    exit(0);
}

// modos del framework: $astman viene del bootstrap de TlaniaPBX (AMPMGRUSER)
$bootstrap_settings['tlaniapbx_auth'] = false;
require '/etc/tlaniapbx.conf';
if (!$astman) { say('BOOTSTRAP: no $astman'); exit(4); }

if ($mode === 'getvar') {
    $r = $astman->GetVar($argv[2], $argv[3]);
    say('GETVAR ' . $argv[3] . '=' . ($r['Value'] ?? '') . ' (' . ($r['Response'] ?? 'none') . ')');
    exit(0);
}

$wait = function ($f) {
    for ($i = 0; $i < 1200 && !file_exists($f); $i++) usleep(250000);
    return file_exists($f);
};
$uptime_ok = function ($r) {
    return is_array($r) && strpos($r['data'] ?? '', 'System uptime') !== false;
};

if ($mode === 'restart' || $mode === 'down') {
    $dir = $argv[2];
    say('BEFORE: ' . ($uptime_ok($astman->Command('core show uptime')) ? 'ok' : 'fail'));
    touch("$dir/ready");
    if ($mode === 'down') {
        if (!$wait("$dir/down")) { say('DOWN: shell never stopped Asterisk'); exit(5); }
        $t = microtime(true);
        $r = $astman->Command('core show uptime');
        say(sprintf('DOWN: %s in %.1fs', $r === false ? 'false' : 'unexpected ' . json_encode($r), microtime(true) - $t));
        touch("$dir/downdone");
    }
    $next = $mode === 'down' ? 'up' : 'bounced';
    if (!$wait("$dir/$next")) { say(strtoupper($next) . ': shell never brought Asterisk back'); exit(6); }
    $t = microtime(true);
    $r = $astman->Command('core show uptime');
    say(sprintf('%s: %s in %.1fs', strtoupper($next), $uptime_ok($r) ? 'reconnected' : 'fail ' . json_encode($r), microtime(true) - $t));
    exit(0);
}

say("usage: raw|events|getvar|restart|down");
exit(1);
