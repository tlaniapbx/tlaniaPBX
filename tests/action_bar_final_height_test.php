<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * UI-1 (validación de la beta.1): en formularios largos (Grupos horarios, Control de flujo de llamadas) la barra
 * Enviar/Restaurar/Volver quedaba a medias bajo el borde inferior al abrir la página. positionActionBar() decide si
 * la barra se «bloquea» encima del pie según el alto de #page, pero solo corría al compilar la barra, al desplazar y
 * al redimensionar la ventana: el alto que usaba era el de la página antes de terminar de crecer, y la barra quedaba
 * bloqueada con un alto viejo. Ahora también se recalcula al terminar la carga (window load) y cuando #page cambia
 * de alto (ResizeObserver, vigilado por watchActionBarPage() desde el compilador de #action-bar).
 * - Sin bucle: el observador solo llama a positionActionBar() cuando el alto de #page cambia; la barra está fuera
 *   del flujo (fixed o absolute), así que colocarla no cambia ese alto.
 * - Sin ResizeObserver no falla: queda el recálculo al cargar.
 * Con node se ejecuta watchActionBarPage() real con dobles de prueba (SKIP si no hay node).
 *
 * Usage: php tests/action_bar_final_height_test.php   (exit 1 on any FAIL)
 */
$fails = 0;
function check($name, $ok, $detail = '') { global $fails; echo ($ok ? 'PASS' : 'FAIL').": $name".($ok || $detail === '' ? '' : " -- $detail")."\n"; if (!$ok) $fails++; }

$js = file_get_contents(dirname(__DIR__).'/framework/amp_conf/htdocs/admin/assets/js/pbxlib.js');

/* ---------- enganches ---------- */
$watch = preg_match('/\nfunction watchActionBarPage\(\)\s*\{.*?\n\}/s', $js, $m) === 1 ? $m[0] : '';
check('pbxlib.js defines watchActionBarPage()', $watch !== '');
check('watchActionBarPage() degrades without ResizeObserver', strpos($watch, "typeof window.ResizeObserver !== 'function'") !== false);
check('watchActionBarPage() only recalculates when the height of #page changes',
    preg_match('/if\s*\(\s*h\s*===\s*actionBarPageHeight\s*\)\s*\{\s*return;\s*\}/', $watch) === 1 && strpos($watch, 'positionActionBar();') !== false);
check('watchActionBarPage() disconnects the previous observer (one per page)', strpos($watch, 'actionBarPageObserver.disconnect();') !== false);
$compiler = preg_match("/up\.compiler\('#action-bar', function\(element,data\) \{(.*?)\n\}\);/s", $js, $c) === 1 ? $c[1] : '';
check('the #action-bar compiler starts watching the page height', strpos($compiler, 'watchActionBarPage();') !== false);
check('the action bar is placed again when the page finishes loading', preg_match("/\\\$\(window\)\.on\('load',\s*positionActionBar\);/", $js) === 1);

/* ---------- comportamiento previo ---------- */
check('scroll and resize still place the action bar',
    preg_match("/\\\$\(window\)\.on\('scroll',function\(event\)\{\s*positionActionBar\(\);\s*\}\);/", $js) === 1
    && preg_match("/\\\$\(window\)\.on\('resize',function\(event\)\{\s*positionActionBar\(\);\s*\}\);/", $js) === 1);
$pos = preg_match('/\nfunction positionActionBar\(\)\{.*?\n\}/s', $js, $p) === 1 ? $p[0] : '';
check('positionActionBar() keeps its lock rule (locked above the footer only when the bar reaches it)',
    strpos($pos, '$("#action-bar").removeClass("locked");') !== false && strpos($pos, 'actionBarOffset-=60;') !== false
    && strpos($pos, 'if(pageHeight-actionBarOffset<=0){') !== false && strpos($pos, "window.location.search.indexOf('fw_popover')<=0") !== false);
check('the compiler still places the bar once', strpos($compiler, 'positionActionBar();') !== false);

/* ---------- ejecución con node ---------- */
$node = trim((string)shell_exec('command -v node 2>/dev/null'));
if ($watch === '') {
    check('watchActionBarPage() runs under node', false, 'function missing');
} elseif ($node === '') {
    echo "SKIP: watchActionBarPage() behaviour (node not installed)\n";
} else {
    $vars = preg_match('/\nvar actionBarPageObserver[^\n]*\n/', $js, $v) === 1 ? $v[0] : '';
    check('the observer state is declared once', $vars !== '');
    $script = <<<'JS'
var calls = 0, observers = [], out = {};
function positionActionBar() { calls++; }
var page = {id: 'page'};
var window = {};
var document = {getElementById: function (id) { return id === 'page' ? page : null; }};
function ResizeObserver(cb) { this.cb = cb; this.target = null; this.off = false; observers.push(this); }
ResizeObserver.prototype.observe = function (t) { this.target = t; };
ResizeObserver.prototype.disconnect = function () { this.off = true; };
function fire(o, h) { o.cb([{target: o.target, contentRect: {height: h}}]); }
__CODE__
window.ResizeObserver = ResizeObserver;
watchActionBarPage();
var o = observers[0];
out.observesPage = o && o.target === page;
fire(o, 701.7); out.afterFirst = calls;
fire(o, 701.7); fire(o, 701.9); out.sameHeight = calls;          // mismo alto (redondeado): no recalcula
fire(o, 1431.6); out.afterGrow = calls;
watchActionBarPage();                                           // la barra se compila otra vez (navegación de Unpoly)
out.oneObserver = observers.length === 2 && observers[0].off === true && observers[1].off === false;
fire(observers[1], 1431.6); out.afterRewatch = calls;           // el observador nuevo arranca sin alto previo
delete window.ResizeObserver;
try { watchActionBarPage(); out.noObserverOk = observers.length === 2; } catch (e) { out.noObserverOk = false; }
page = null; window.ResizeObserver = ResizeObserver;
try { watchActionBarPage(); out.noPageOk = observers.length === 2; } catch (e) { out.noPageOk = false; }
console.log(JSON.stringify(out));
JS;
    $tmp = tempnam(sys_get_temp_dir(), 'actionbar').'.js';
    file_put_contents($tmp, str_replace('__CODE__', $vars.$watch, $script));
    $raw = (string)shell_exec(escapeshellarg($node).' '.escapeshellarg($tmp).' 2>&1');
    @unlink($tmp); @unlink(substr($tmp, 0, -3));
    $r = json_decode($raw, true);
    check('node: watchActionBarPage() runs', is_array($r), trim($raw));
    if (is_array($r)) {
        check('node: the observer watches #page', $r['observesPage'] === true);
        check('node: the first size report places the bar', $r['afterFirst'] === 1, (string)$r['afterFirst']);
        check('node: the same height does not place it again (no loop)', $r['sameHeight'] === 1, (string)$r['sameHeight']);
        check('node: a taller page places the bar again', $r['afterGrow'] === 2, (string)$r['afterGrow']);
        check('node: watching again keeps a single observer', $r['oneObserver'] === true);
        check('node: the new observer places the bar on its first report', $r['afterRewatch'] === 3, (string)$r['afterRewatch']);
        check('node: without ResizeObserver nothing fails and nothing is observed', $r['noObserverOk'] === true);
        check('node: without #page nothing fails and nothing is observed', $r['noPageOk'] === true);
    }
}

echo $fails === 0 ? "RESULT: all passed\n" : "RESULT: $fails failed\n";
exit($fails === 0 ? 0 : 1);
