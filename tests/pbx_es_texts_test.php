<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Textos de la PBX:
 * - PBZ-003: el aviso de Administración de módulos «Online module updates are disabled: modules are
 *   updated with apt.» salía en inglés; amp.po debe traducirlo (el msgid no cambia).
 * - PBZ-006: erratas en el catálogo de managersettings: «via http/https» y «on el Epoch».
 * - PBA-004 (b): la ventana de DAHDi debe advertir que hace falta el paquete tlania-dahdi
 *   (módulos del kernel compilados con DKMS).
 *
 * Usage: php tests/pbx_es_texts_test.php   (exit 1 on any FAIL)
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
$amp  = po_entries($root.'/framework/amp_conf/htdocs/admin/i18n/es_ES/LC_MESSAGES/amp.po');
$mgr  = po_entries($root.'/managersettings/i18n/es_ES/LC_MESSAGES/managersettings.po');
$dpo  = po_entries($root.'/dahdiconfig/i18n/es_ES/LC_MESSAGES/dahdiconfig.po');

/* PBZ-003 */
$apt = 'Online module updates are disabled: modules are updated with apt.';
check(strpos(file_get_contents($root.'/framework/amp_conf/htdocs/admin/page.modules.php'), '__("'.$apt.'")') !== false,
      'page.modules.php keeps the msgid «'.$apt.'»');
check(isset($amp[$apt]) && $amp[$apt] !== '' && strpos($amp[$apt], 'apt') !== false && strpos($amp[$apt], 'disabled') === false,
      'amp.po translates it into Spanish: '.(isset($amp[$apt]) ? $amp[$apt] : '(missing)'));

/* PBZ-006 */
$all = implode("\n", $mgr);
check(strpos($all, 'via http') === false, 'managersettings.po has no «via http» (accent missing)');
check(strpos($all, 'on el') === false, 'managersettings.po has no «on el»');
$http = "You can  make the manager interface available over http/https if Asterisk's http server is enabled in  http.conf";
check(isset($mgr[$http]) && strpos($mgr[$http], 'vía HTTP/HTTPS') !== false, 'AMI over HTTP help says «vía HTTP/HTTPS»');
$ts = 'Add a Unix epoch timestamp to events (not action responses)';
check(isset($mgr[$ts]) && strpos($mgr[$ts], 'Epoch') !== false && strpos($mgr[$ts], 'header') === false,
      'timestamp help is proper Spanish: '.(isset($mgr[$ts]) ? $mgr[$ts] : '(missing)'));

/* PBA-004 (b) */
$page = file_get_contents($root.'/dahdiconfig/page.dahdi.php');
$d0 = strpos($page, '<div id="dahdi-write"');
$dialog = $d0 === false ? '' : substr($page, $d0, strpos($page, '</div>', strpos($page, '</i>', $d0)) - $d0);
check(preg_match("/__\\('([^']*tlania-dahdi[^']*)'\\)/", $dialog, $m) === 1, 'the write dialog names the tlania-dahdi package');
$msgid = isset($m[1]) ? $m[1] : '';
check($msgid !== '' && strpos($msgid, 'DKMS') !== false, 'the notice says the kernel modules come from DKMS');
check(isset($dpo[$msgid]) && strpos($dpo[$msgid], 'tlania-dahdi') !== false && strpos($dpo[$msgid], 'DKMS') !== false,
      'dahdiconfig.po translates the notice');
// comportamiento previo: la ventana sigue listando los archivos y remitiendo a Ajustes avanzados
check(strpos($dialog, "__(\"Because of this the module's configuration file write ability is disabled by default. You can enable it in this window or you can later enable it under Advanced Settings\")") !== false,
      'the dialog still offers enabling (text unchanged)');
check(strpos($dialog, "\$amp_conf['DAHDISYSTEMLOC']") !== false, 'the dialog still lists the overwritten files');

exit($fail);
