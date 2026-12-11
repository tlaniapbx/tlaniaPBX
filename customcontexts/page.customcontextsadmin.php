<?php /* $Id: page.customcontextsadmin.php $ */
/*
 * Tlania PBX
 * Open Source IP Telephony and Unified Communications
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Modified by Tlania: the class list shows the factory class descriptions translated.
 * Modifications Copyright (c) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-2.0-or-later
 */
if (!defined('TLANIAPBX_IS_AUTH')) { die('No direct script access allowed'); }
//
//This program is free software; you can redistribute it and/or
//modify it under the terms of the GNU General Public License
//as published by the Free Software Foundation; either version 2
//of the License, or (at your option) any later version.
//
//This program is distributed in the hope that it will be useful,
//but WITHOUT ANY WARRANTY; without even the implied warranty of
//MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
//GNU General Public License for more details.

$dispnum = 'customcontextsadmin'; //usado para el switch en config.php

//isset($_REQUEST['action'])?$action = $_REQUEST['action']:$action='';


?>

<?php 
$contexts = customcontexts_getcontextslist();
$rnavitems=array();
foreach($contexts as $idx=>$context) {
   // las clases de fábrica se guardan en inglés al instalar; se muestran traducidas
   $rnavitems[]=array($context[0],htmlspecialchars(customcontexts_description_label($context[1]), ENT_QUOTES, 'UTF-8'),'');
}
drawListMenu($rnavitems, $type, $display, $extdisplay);
echo "<div class='content'>";
?>
