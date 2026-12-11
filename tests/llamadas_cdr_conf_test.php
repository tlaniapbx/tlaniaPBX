<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/*
 * T5-02: /etc/asterisk/cdr.conf quedaba vacío (retrieve_conf solo lo creaba con touch), así que
 * Asterisk no registraba en el CDR las llamadas a una extensión ocupada ni las que fallan por
 * congestión. Ahora se distribuye en amp_conf/astetc con unanswered y congestion activados; en una
 * actualización, install_amp reemplaza un cdr.conf vacío (o solo con comentarios) y conserva uno
 * que el administrador editó. Los demás archivos de configuración se comportan como antes.
 */

$failures = 0;
function check($name, $ok, $detail = '') {
	global $failures;
	echo ($ok ? 'PASS' : 'FAIL').": $name".($ok || $detail === '' ? '' : " ($detail)")."\n";
	if (!$ok) $failures++;
}
function out($m) {}
function outn($m) {}
function debug($m) {}

$repo = dirname(__DIR__);
$shipped = "$repo/framework/amp_conf/astetc/cdr.conf";

// 1. El archivo distribuido
check('cdr.conf is shipped in amp_conf/astetc', is_file($shipped));
$conf = is_file($shipped) ? parse_ini_string(preg_replace('/^\s*;.*$/m', '', file_get_contents($shipped)), true, INI_SCANNER_RAW) : false;
$g = is_array($conf) && isset($conf['general']) ? $conf['general'] : array();
check('cdr.conf [general] enables the CDR', isset($g['enable']) && $g['enable'] === 'yes');
check('cdr.conf [general] logs unanswered calls', isset($g['unanswered']) && $g['unanswered'] === 'yes');
check('cdr.conf [general] logs congestion', isset($g['congestion']) && $g['congestion'] === 'yes');
check('cdr.conf has no other section', is_array($conf) && array_keys($conf) === array('general'));

// 2. Actualización: install_config_overwrite() sin registro previo del archivo (lo creó retrieve_conf)
require_once "$repo/framework/libtlaniapbx.install.php";
$tmp = sys_get_temp_dir().'/tlania-llamadas-cdr-'.getmypid();
mkdir($tmp, 0700, true);
register_shutdown_function(function () use ($tmp) {
	foreach (glob("$tmp/*") as $f) unlink($f);
	rmdir($tmp);
});
$check_md5s = true;
$install_config_md5_prev = array();
$install_config_fresh = false;
$install_config_kept = array();
$src = is_file($shipped) ? $shipped : "$tmp/src-cdr.conf";
if (!is_file($src)) file_put_contents($src, "[general]\nenable=yes\n");

function decide($src, $dst_content, $md5_source) {
	global $tmp, $install_config_kept;
	$dst = "$tmp/dst-".basename($md5_source);
	file_put_contents($dst, $dst_content);
	$install_config_kept = array();
	$new = null;
	$r = install_config_overwrite($src, $dst, $md5_source, array(), $new);
	return array($r, $install_config_kept);
}

list($r) = decide($src, '', '/astetc/cdr.conf');
check('upgrade replaces an empty cdr.conf', $r === true);
list($r) = decide($src, "; vacío\n\n   ;; otro comentario\n", '/astetc/cdr.conf');
check('upgrade replaces a cdr.conf with only comments and blank lines', $r === true);
list($r, $kept) = decide($src, "[general]\nunanswered=no\n", '/astetc/cdr.conf');
check('upgrade keeps an admin-edited cdr.conf', $r === false && count($kept) === 1, var_export($kept, true));
list($r, $kept) = decide($src, "[general]\nenable=yes\n; mi nota\n", '/astetc/cdr.conf');
check('upgrade keeps a cdr.conf that has settings and comments', $r === false && count($kept) === 1);

// el comportamiento anterior de los demás archivos de configuración no cambia
list($r, $kept) = decide($src, '', '/astetc/enum.conf');
check('another empty config file without a record is still kept', $r === false && count($kept) === 1);
list($r) = decide($src, file_get_contents($src), '/astetc/cdr.conf');
check('a cdr.conf equal to the shipped one is left alone', $r === false);

exit($failures ? 1 : 0);
