<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Página de troncales (core/page.trunks.php):
 * - PBZ-007: en una troncal PJSIP el formulario tiene dos campos «Nombre de la troncal»; si faltaba el
 *   nombre interno (sección Configuración PJSIP) el aviso decía solo «Nombre de línea troncal no válido»,
 *   sin decir qué campo. El aviso de PJSIP debe nombrar la sección; las demás tecnologías conservan el suyo.
 * - PBZ-011: la lista lateral cortaba el nombre a 15 caracteres («Pasarela Grands (pjsip)»); debe
 *   mostrar el nombre completo.
 *
 * Usage: php tests/trunk_pjsip_name_and_list_test.php   (exit 1 on any FAIL)
 */
function po_entries($file)
{
    $out = array(); $id = null; $str = null; $mode = '';
    $flush = function () use (&$out, &$id, &$str) { if ($id !== null && $id !== '' && $str !== null) $out[$id] = $str; $id = null; $str = null; };
    foreach (file($file, FILE_IGNORE_NEW_LINES) as $line) {
        if (preg_match('/^msgid "(.*)"$/', $line, $m)) { $flush(); $id = stripcslashes($m[1]); $mode = 'id'; }
        elseif (preg_match('/^msgstr "(.*)"$/', $line, $m)) { $str = stripcslashes($m[1]); $mode = 'str'; }
        elseif (preg_match('/^"(.*)"$/', $line, $m)) { if ($mode === 'id') $id .= stripcslashes($m[1]); elseif ($mode === 'str') $str .= stripcslashes($m[1]); }
    }
    $flush();
    return $out;
}
$fail = 0;
function check($ok, $msg) { global $fail; echo ($ok ? 'PASS' : 'FAIL').": $msg\n"; if (!$ok) $fail = 1; }

$root = dirname(__DIR__);
$src  = file_get_contents($root.'/core/page.trunks.php');
$amp  = po_entries($root.'/framework/amp_conf/htdocs/admin/i18n/es_ES/LC_MESSAGES/amp.po');

/* PBZ-007 */
$pj = strpos($src, '<?php } else if ($tech == "pjsip") { ?>');
check($pj !== false, 'validation has a PJSIP branch');
$pjbranch = $pj === false ? '' : substr($src, $pj, strpos($src, '<?php } ?>', $pj) - $pj);
check(strpos($pjbranch, 'warnInvalid(theForm.channelid, msgInvalidPjsipTrunkName)') !== false,
      'PJSIP branch warns with msgInvalidPjsipTrunkName');
check(preg_match('/var msgInvalidPjsipTrunkName = "<\?php echo __\(\'([^\']+)\'\); \?>";/', $src, $m) === 1,
      'msgInvalidPjsipTrunkName is defined from a translatable msgid');
$pjmsgid = isset($m[1]) ? $m[1] : '';
check($pjmsgid !== '' && strpos($pjmsgid, 'PJSIP Settings') !== false, 'the PJSIP msgid names the «PJSIP Settings» section');
check(isset($amp[$pjmsgid]) && strpos($amp[$pjmsgid], 'Configuración PJSIP') !== false,
      'amp.po translates it naming the «Configuración PJSIP» section');
// comportamiento previo: las otras tecnologías siguen con su aviso
$first = strpos($src, '<?php if ($tech != "enum" && $tech != "custom" && $tech != "dundi" && $tech != "pjsip") { ?>');
check($first !== false && strpos(substr($src, $first, 300), 'warnInvalid(theForm.channelid, msgInvalidTrunkName)') !== false,
      'SIP/IAX/DAHDi branch still warns with msgInvalidTrunkName');
check(strpos($src, "var msgInvalidTrunkName = \"<?php echo __('Invalid Trunk Name entered'); ?>\";") !== false,
      'msgInvalidTrunkName keeps its msgid');

/* PBZ-011: ejecuta el código real que arma la lista lateral */
$start = strpos($src, '$alltrunks=array();');
$call  = strpos($src, 'drawListMenu($alltrunks', $start);
$code  = substr($src, $start, strpos($src, "\n", $call) - $start);
$long  = str_repeat('x', 40);
$rows  = array(
    array('trunkid' => 1, 'name' => 'Pasarela Grandstream', 'channelid' => 'gs', 'tech' => 'pjsip', 'disabled' => 'off'),
    array('trunkid' => 2, 'name' => '', 'channelid' => 'canal-interno-largo', 'tech' => 'sip', 'disabled' => 'on'),
    array('trunkid' => 3, 'name' => 'Proveedor ENUM largo', 'channelid' => '', 'tech' => 'enum', 'disabled' => 'off'),
    array('trunkid' => 4, 'name' => 'Proveedor DUNDi largo', 'channelid' => '', 'tech' => 'dundi', 'disabled' => 'off'),
    array('trunkid' => 5, 'name' => '', 'channelid' => 'g0', 'tech' => 'dahdi', 'disabled' => 'off'),
    array('trunkid' => 6, 'name' => $long.'<b>', 'channelid' => 'c', 'tech' => 'custom', 'disabled' => 'off'),
);
function core_trunks_getDetails() { global $rows; return $rows; }
function __($s) { return $s; }
function drawListMenu($r) { global $menu; $menu = $r; }
$chan_sip_available = false; $type = 'setup'; $display = 'trunks'; $extdisplay = '';
eval($code);
$labels = array();
foreach ($menu as $row) $labels[$row[0]] = $row[1];
check($labels[1] === 'Pasarela Grandstream (pjsip)', 'long PJSIP trunk name is shown in full: '.$labels[1]);
check($labels[2] === 'canal-interno-largo (sip) - unsupported', 'unnamed trunk falls back to the full channel id: '.$labels[2]);
check($labels[3] === 'Proveedor ENUM largo ENUM', 'ENUM trunk name in full: '.$labels[3]);
check($labels[4] === 'Proveedor DUNDi largo (DUNDi)', 'DUNDi trunk name in full: '.$labels[4]);
check($labels[5] === 'Channel g0 (dahdi)', 'unnamed DAHDi trunk keeps «Channel <id>»: '.$labels[5]);
check($labels[6] === $long.'&lt;b&gt; (custom)', 'labels stay HTML-escaped: '.$labels[6]);
check($menu[1][3] === 'disabled' && $menu[0][2] === '', 'disabled class and empty id prefix kept');

exit($fail);
