<?php
if (!defined('TLANIAPBX_IS_AUTH')) { die('No direct script access allowed'); }
global $db;
global $amp_conf;

if(preg_match("/qlite/",$amp_conf["AMPDBENGINE"]))  {
	$sql = "
	CREATE TABLE IF NOT EXISTS `phpagiconf` (
		`phpagiid` INTEGER NOT NULL PRIMARY KEY AUTOINCREMENT,
		`debug` BOOL ,
		`error_handler` BOOL ,
		`err_email` VARCHAR( 50 ) ,
		`hostname` VARCHAR( 255 ) ,
		`tempdir` VARCHAR( 255 ) ,
		`festival_text2wave` VARCHAR( 255 ) ,
		`asman_server` VARCHAR( 255 ) ,
		`asman_port` INT NOT NULL ,
		`asman_user` VARCHAR( 50 ) ,
		`asman_secret` VARCHAR( 255 ) ,
		`cepstral_swift` VARCHAR( 255 ) ,
		`cepstral_voice` VARCHAR( 50 ) ,
		`setuid` BOOL ,
		`basedir` VARCHAR( 255 )
	);
	";
}
else  {
	$sql = "
	CREATE TABLE IF NOT EXISTS `phpagiconf` (
		`phpagiid` INT NOT NULL AUTO_INCREMENT PRIMARY KEY ,
		`debug` BOOL ,
		`error_handler` BOOL ,
		`err_email` VARCHAR( 50 ) ,
		`hostname` VARCHAR( 255 ) ,
		`tempdir` VARCHAR( 255 ) ,
		`festival_text2wave` VARCHAR( 255 ) ,
		`asman_server` VARCHAR( 255 ) ,
		`asman_port` INT NOT NULL ,
		`asman_user` VARCHAR( 50 ) ,
		`asman_secret` VARCHAR( 255 ) ,
		`cepstral_swift` VARCHAR( 255 ) ,
		`cepstral_voice` VARCHAR( 50 ) ,
		`setuid` BOOL ,
		`basedir` VARCHAR( 255 )
	);
	";
}
sql($sql);

// C-17: corrige una fila que aún tiene las credenciales de MariaDB como usuario AMI y
// regenera phpagi.conf (solo la página lo escribe; un reload no lo regenera).
if (!function_exists('phpagiconf_migrate_ami_credentials')) {
	require_once __DIR__.'/functions.inc.php';
}
phpagiconf_migrate_ami_credentials(!empty($amp_conf['ASTETCDIR']) ? $amp_conf['ASTETCDIR'] : '/etc/asterisk');
// R2-01: la instalación de fábrica deja la fila y la sección [asmanager] de phpagi.conf listas.
phpagiconf_install_defaults(!empty($amp_conf['ASTETCDIR']) ? $amp_conf['ASTETCDIR'] : '/etc/asterisk');

?>
