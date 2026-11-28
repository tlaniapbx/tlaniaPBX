/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
// Prueba de WebRTC con un navegador real (Chromium sin cabeza, cámara y micrófono falsos) contra la VM:
// registra una extensión PJSIP WebRTC por WSS y llama al *43 (prueba de eco), comprobando que el medio
// va por DTLS-SRTP con ICE. La clave sale de la variable de entorno WS_SECRET, nunca de argv.
// Uso: WS_EXT=7906 WS_SECRET=... node test.js [host]   (o ./run.sh, que trae la clave de la VM)
const puppeteer = require('puppeteer-core');
const fs = require('fs');
const path = require('path');
const http = require('http');

const HOST = process.argv[2] || process.env.VM;
if (!HOST) { console.error('falta el host: pasarlo como argumento o en VM'); process.exit(2); }
const EXT = process.env.WS_EXT || '7906';
const SECRET = process.env.WS_SECRET;
if (!SECRET) { console.error('falta WS_SECRET'); process.exit(2); }
const jssip = fs.readFileSync(path.join(__dirname, 'jssip.bundle.js'), 'utf8');

(async () => {
  // una página servida desde http://localhost es un contexto seguro (about:blank no lo es y no tiene getUserMedia)
  const srv = http.createServer((q, r) => { r.setHeader('content-type', 'text/html'); r.end('<!doctype html><title>t</title>'); });
  await new Promise((r) => srv.listen(0, '127.0.0.1', r));
  const base = `http://localhost:${srv.address().port}/`;
  const browser = await puppeteer.launch({
    executablePath: '/usr/bin/chromium',
    headless: true,
    acceptInsecureCerts: true,
    args: ['--no-sandbox', '--use-fake-ui-for-media-stream', '--use-fake-device-for-media-stream',
           '--ignore-certificate-errors', '--autoplay-policy=no-user-gesture-required',
           '--allow-running-insecure-content',
           // Chromium >= 14x bloquea que una página sin origen conocido (about:blank) abra conexiones a IPs de la
           // red local (ERR_BLOCKED_BY_LOCAL_NETWORK_ACCESS_CHECKS): solo para este navegador de pruebas
           '--disable-features=LocalNetworkAccessChecks,BlockInsecurePrivateNetworkRequests,PrivateNetworkAccessSendPreflights,PrivateNetworkAccessRespectPreflightResults'],
  });
  const page = await browser.newPage();
  page.on('console', (m) => { const t = m.text(); if (t.startsWith('[t]')) console.log(t); });
  await page.goto(base);
  await page.addScriptTag({ content: jssip });
  const res = await page.evaluate(async (host, ext, secret) => {
    const log = (...a) => console.log('[t]', ...a);
    const out = { registered: false, answered: false, failed: null, secure: null, steps: [] };
    const wait = (ms) => new Promise((r) => setTimeout(r, ms));
    const socket = new JsSIP.WebSocketInterface(`wss://${host}:8089/ws`);
    const ua = new JsSIP.UA({ sockets: [socket], uri: `sip:${ext}@${host}`, password: secret, register: true,
                              user_agent: 'tlania-webrtc-test' });
    const registered = new Promise((res, rej) => {
      ua.on('registered', () => res(true));
      ua.on('registrationFailed', (e) => rej(new Error('registrationFailed: ' + (e.cause || '') + ' ' + (e.response ? e.response.status_code : ''))));
      setTimeout(() => rej(new Error('registro: tiempo agotado')), 15000);
    });
    ua.on('connecting', () => log('ws: conectando'));
    ua.on('connected', () => log('ws: conectado'));
    ua.on('disconnected', (e) => log('ws: desconectado error=' + e.error + ' code=' + e.code + ' reason=' + e.reason));
    ua.on('newMessage', () => {});
    ua.start();
    try { await registered; out.registered = true; out.steps.push('registrado por WSS'); log('registrado'); }
    catch (e) { out.failed = String(e.message || e); ua.stop(); return out; }

    const sess = ua.call(`sip:*43@${host}`, {
      mediaConstraints: { audio: true, video: false },
      pcConfig: { iceServers: [] },
      rtcOfferConstraints: { offerToReceiveAudio: true },
    });
    const pc = () => sess.connection;
    let ncand = 0;
    sess.on('icecandidate', (e) => {
      ncand++; log('ice candidato:', e.candidate && e.candidate.candidate ? e.candidate.candidate.slice(0, 80) : '(fin)');
      if (ncand >= 1) setTimeout(() => e.ready(), 1500);   // no esperar a que termine toda la recolección
    });
    sess.on('sdp', (e) => log('sdp', e.originator, e.type, (e.sdp.match(/a=setup:\w+/) || [''])[0], (e.sdp.match(/m=audio [^\r\n]*/) || [''])[0]));
    sess.on('progress', () => log('progreso (180/183)'));
    const done = new Promise((res) => {
      sess.on('confirmed', () => { out.answered = true; out.steps.push('llamada contestada (200 OK + ACK)'); log('confirmada'); res(); });
      sess.on('failed', (e) => { out.failed = 'llamada falló: ' + (e.cause || '') + ' ' + (e.message && e.message.status_code || ''); res(); });
      sess.on('ended', () => res());
      setTimeout(res, 20000);
    });
    await done;
    if (out.answered) {
      await wait(6000);          // deja correr el audio de la prueba de eco
      const stats = await pc().getStats();
      let sent = 0, recv = 0, dtls = null, cipher = null, ice = null, pair = null, codec = null;
      stats.forEach((s) => {
        if (s.type === 'outbound-rtp' && s.kind === 'audio') sent += s.packetsSent || 0;
        if (s.type === 'inbound-rtp' && s.kind === 'audio') recv += s.packetsReceived || 0;
        if (s.type === 'transport') { dtls = s.dtlsState; cipher = s.srtpCipher; ice = s.iceState; }
        if (s.type === 'candidate-pair' && s.nominated) pair = (s.state || '') + ' rtt=' + s.currentRoundTripTime;
        if (s.type === 'codec' && !codec) codec = s.mimeType;
      });
      out.packetsSent = sent; out.packetsReceived = recv; out.dtlsState = dtls; out.srtpCipher = cipher;
      out.iceTransportState = ice; out.candidatePair = pair; out.codec = codec;
      sess.terminate();
      await wait(1500);
    }
    ua.stop();
    return out;
  }, HOST, EXT, SECRET);
  console.log('RESULT ' + JSON.stringify(res));
  await browser.close();
  srv.close();
  process.exit(res.registered && res.answered && res.packetsReceived > 0 && res.dtlsState === 'connected' ? 0 : 1);
})().catch((e) => { console.error('ERROR', e.message); process.exit(3); });
