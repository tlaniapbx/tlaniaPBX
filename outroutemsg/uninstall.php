<?php /* $Id: uninstall.php  $ */
if (!defined('TLANIAPBX_IS_AUTH')) { die('No direct script access allowed'); }

sql("DROP TABLE IF EXISTS `outroutemsg`");

?>
