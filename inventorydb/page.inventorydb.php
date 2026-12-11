<?php
/*
 * Tlania PBX
 * Open Source IP Telephony and Unified Communications
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Modifications Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * Modified for Tlania: first modification 2026-11-15, last modification 2026-11-19.
 *
 * SPDX-FileCopyrightText: Copyright (C) 2006 Richard Neese (r.neese@gmail.com)
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-2.0-or-later
 */
//inventoryDB 1.0.0 escrito por Richard Neese 2006-05-24
//Copyright (C) 2006 Richard Neese (r.neese@gmail.com)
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

//Establece todas las variables para que no haya un montón de errores en el error_log de httpd

// todo valor que se imprime en la página (request, DB) pasa por $esc
$esc = function ($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); };
$display = isset($_REQUEST['display'])?$_REQUEST['display']:'inventorydb';
// config.php incluye la página sin un $tabindex en el ámbito
$tabindex = isset($tabindex) ? (int)$tabindex : 0;
$extdisplay = isset($_REQUEST['extdisplay'])?$_REQUEST['extdisplay']:'';
$type = isset($_REQUEST['type'])?$_REQUEST['type']:'tool';
$action = isset($_REQUEST['action'])?$_REQUEST['action']:'';
$empnum = isset($_REQUEST['empnum'])?$_REQUEST['empnum']:'';
$empname = isset($_REQUEST['empname'])?$_REQUEST['empname']:'';
$building = isset($_REQUEST['building'])?$_REQUEST['building']:'';
$floor = isset($_REQUEST['floor'])?$_REQUEST['floor']:'';
$room = isset($_REQUEST['room'])?$_REQUEST['room']:'';
$section = isset($_REQUEST['section'])?$_REQUEST['section']:'';
$cubicle = isset($_REQUEST['cubicle'])?$_REQUEST['cubicle']:'';
$desk = isset($_REQUEST['desk'])?$_REQUEST['desk']:'';
$exten = isset($_REQUEST['exten'])?$_REQUEST['exten']:'';
$phusername = isset($_REQUEST['phusername'])?$_REQUEST['phusername']:'';
$phpassword = isset($_REQUEST['phpassword'])?$_REQUEST['phpassword']:'';
$mac = isset($_REQUEST['mac'])?$_REQUEST['mac']:'';
$serial = isset($_REQUEST['serial'])?$_REQUEST['serial']:'';
$device = isset($_REQUEST['device'])?$_REQUEST['device']:'';
$distdate = isset($_REQUEST['distdate'])?$_REQUEST['distdate']:'';
$ip = isset($_REQUEST['ip'])?$_REQUEST['ip']:'';
$pbxbox = isset($_REQUEST['pbxbox'])?$_REQUEST['pbxbox']:'';
$extrainfo = isset($_REQUEST['extrainfo'])?$_REQUEST['extrainfo']:'';

$dispnum='inventorydb';

if(!isset($action))
	$action='';
// El nombre del empleado es obligatorio: sin él se guardaba un registro vacío.
if (($action == 'add' || $action == 'edit') && trim($empname) === '') {
	$_SESSION['msg']=base64_encode(__('Please enter the employee name.'));
	$_SESSION['msgtype']='error';
	$_SESSION['msgtstamp']=time();
	$action='';
}
switch($action) {
	case "add":
		inventorydb_add($empnum, $empname, $building, $floor, $room, $section, $cubicle, $desk, $exten, $phusername, $phpassword, $mac, $serial, $device, $distdate, $ip, $pbxbox, $extrainfo);
		$empnum='';
		$empname='';
		$building='';
		$floor='';
		$room='';
		$section='';
		$cubicle='';
		$desk='';
		$exten='';
		$phusername='';
		$phpassword='';
		$mac='';
		$serial='';
		$device='';
		$distdate='';
		$ip='';
		$pbxbox='';
		$extrainfo='';
		//needreload();
		//por ahora... no se escriben archivos de configuración... no hace falta recargar
		$_SESSION['msg']=base64_encode(_dgettext('amp','Item has been added'));
		$_SESSION['msgtype']='success';
		$_SESSION['msgtstamp']=time();
		redirect_standard();
	break;
	case "del":
		inventorydb_del($extdisplay);
		//needreload();
		$_SESSION['msg']=base64_encode(_dgettext('amp','Item has been deleted'));
		$_SESSION['msgtype']='warning';
		$_SESSION['msgtstamp']=time();
		redirect_standard();
	break;
	case "edit":
		inventorydb_edit($extdisplay, $empnum, $empname, $building, $floor, $room, $section, $cubicle, $desk, $exten, $phusername, $phpassword, $mac, $serial, $device, $distdate, $ip, $pbxbox, $extrainfo);
		//needreload();
		$_SESSION['msg']=base64_encode(_dgettext('amp','Item has been saved'));
		$_SESSION['msgtype']='success';
		$_SESSION['msgtstamp']=time();
		redirect_standard('extdisplay');
	break;

}
?>
</div>
<div class="rnav">
<?php
// Arreglo rápido para la localización
__("Add");
$inventorys=inventorydb_list();
$inventorys = array_map(function ($r) use ($esc) {
	$r[2] = $esc($r[0]);	// drawListMenu() imprime la etiqueta sin escapar
	$r[1] = $esc($r[1]);
	return $r;
}, (array)$inventorys);
drawListMenu($inventorys, $type, $dispnum, $extdisplay);
?>
</div>


<div class="content">
<?php
if($action=='del'){
	echo "<br><h3>ID ".$esc($extdisplay)." ".__("deleted")."!</h3><br><Br><br><br><br><br><br>";
}
else if(!isset($extdisplay)) {


	echo "<h2>".__("Add a user")."</h2>";
//	echo "<li><a href=\"".$_SERVER['PHP_SELF']."?$action=add\";>Add</a><br>";

}
else {
	$delURL = $_SERVER['PHP_SELF']."?".$_SERVER['QUERY_STRING']."&action=del&extdisplay=$extdisplay";

	//Si tenemos algunos datos, los carga... esto significa que estamos editando.
	if($extdisplay!=""){
		$inventoryInfo=inventorydb_get($extdisplay);
		$empnum=$inventoryInfo['empnum'] ?? '';
		$empname=$inventoryInfo['empname'] ?? '';
		$building=$inventoryInfo['building'] ?? '';
		$floor=$inventoryInfo['floor'] ?? '';
		$room=$inventoryInfo['room'] ?? '';
		$section=$inventoryInfo['section'] ?? '';
		$cubicle=$inventoryInfo['cubicle'] ?? '';
		$desk=$inventoryInfo['desk'] ?? '';
		$exten=$inventoryInfo['exten'] ?? '';
		$phusername=$inventoryInfo['phusername'] ?? '';
		$phpassword=$inventoryInfo['phpassword'] ?? '';
		$mac=$inventoryInfo['mac'] ?? '';
		$serial=$inventoryInfo['serial'] ?? '';
		$device=$inventoryInfo['device'] ?? '';
		$distdate=$inventoryInfo['distdate'] ?? '';		
		$ip=$inventoryInfo['ip'] ?? '';
		$pbxbox=$inventoryInfo['pbxbox'] ?? '';
		$extrainfo=$inventoryInfo['extrainfo'] ?? '';
	}

	if(isset($inventoryInfo) && is_array($inventoryInfo)){
		$action="edit";
		echo "<h2> ".$esc($extdisplay)." ".htmlspecialchars($empname, ENT_QUOTES)."</h2>";
		echo "<p><a href=\"".htmlspecialchars($delURL, ENT_QUOTES)."\">".__("Delete inventory")."</a></p>";
	}
	else {
		echo "<h2>".__("Add inventory")."</h2>";
	}

}

echo "<form name=\"addNew\" action=\"".htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES, 'UTF-8')."\" method=\"post\" onsubmit=\"return addNew_onsubmit();\">";
echo "<input type=hidden name=extdisplay value=\"".$esc($extdisplay)."\">\n";
echo "<input type=hidden name=action value=\"";
echo ($action=="" ? "add" : $action);
echo "\">\n";
echo "<input type=hidden name=display value=\"inventorydb\">";
echo "<input type=hidden name=type value=\"tool\">";

echo "<table>";

echo "<tr><td colspan=2><h5>";
echo ($extdisplay ? __('Edit inventory') : __('Add inventory'));
echo "</h5></td></tr>\n";

//número de empleado
$employee = __("Employee #");
$employeehelp = __("Employee Number");
echo "<tr ";
echo ($extdisplay ? '' : '');
echo "><td>";
echo "<a href=\"#\" class=\"info\">".$employee."\n";
echo "<span>".$employeehelp."</span></a>\n";
echo "</td><td>\n";
echo "<input name=\"empnum\" value=\"".$esc($empnum)."\" tabindex=".++$tabindex.">\n";
echo "</td></tr>\n";

//nombre del empleado
$employeename = __("Employee Name");
$employeenamehelp = __("The Name for the Employee");
echo "<tr><td>\n";
echo "<a href=\"#\" class=\"info\">".$employeename."\n";
echo "<span>".$employeenamehelp."</span></a>\n";
echo "</td>";
echo "<td>";
echo "<input type=text name=\"empname\" value=\"".$esc($empname)."\" tabindex=".++$tabindex.">\n";
echo "</td></tr>\n";

//edificio
$buildingloc = __("Building Located");
$buildinglochelp = __("Building where the phone is located");
echo "<tr><td>\n";
echo "<a href=\"#\" class=\"info\">".$buildingloc."\n";
echo "<span>".$buildinglochelp."</span></a>\n";
echo "</td><td>\n";
echo "<input name=\"building\" value=\"".$esc($building)."\" tabindex=".++$tabindex.">\n";
echo "</td></tr>\n";

//piso
$floorno = __("Floor #");
$floornohelp = __("Floor # phone is on"); 
echo "<tr><td>\n";
echo "<a href=\"#\" class=\"info\">".$floorno."\n";
echo "<span>".$floornohelp."</span></a>\n";
echo "</td><td>\n";
echo "<input name=\"floor\" value=\"".$esc($floor)."\" tabindex=".++$tabindex.">\n";
echo "</td><tr>\n";

//sala
$roomno = __("Room #");
$roomnohelp = __("Room phone is in");
echo "<tr><td>\n";
echo "<a href=\"#\" class=\"info\">".$roomno."\n";
echo "<span>".$roomnohelp."</span></a>\n";
echo "</td><td>\n";
echo "<input name=\"room\" value=\"".$esc($room)."\" tabindex=".++$tabindex.">\n";
echo "</td></tr>\n";

//sección
$sectionno = __("Floor Section #");
$sectionnohelp = __("Floor Section # the phone is in");
echo "<tr><td>\n";
echo "<a href=\"#\" class=\"info\">".$sectionno."\n";
echo "<span>".$sectionnohelp."</span></a>\n";
echo "</td><td>\n";
echo "<input name=\"section\" value=\"".$esc($section)."\" tabindex=".++$tabindex.">\n";
echo "</td></tr>\n";

//cubículo
$cubicleno = __("Cubicle #");
$cubiclenohelp = __("Cubicle phone is in");
echo "<tr><td>\n";
echo "<a href=\"#\" class=\"info\">".$cubicleno."\n";
echo "<span>".$cubiclenohelp."</span></a>\n";
echo "</td><td>\n";
echo "<input name=\"cubicle\" value=\"".$esc($cubicle)."\" tabindex=".++$tabindex.">\n";
echo "</td></tr>\n";

//escritorio
$deskno = __("Desk #");
$desknohelp = __("Desk Number phone is on");
echo "<tr><td>\n";
echo "<a href=\"#\" class=\"info\">".$deskno."\n";
echo "<span>".$desknohelp."</span></a>\n";
echo "</td><td>\n";
echo "<input name=\"desk\" value=\"".$esc($desk)."\" tabindex=".++$tabindex.">\n";
echo "</td></tr>\n";

//exten
$extenno = __("Extension #");
$extennohelp = __("Exten Assigned to the phone");
echo "<tr><td>\n";
echo "<a href=\"#\" class=\"info\">".$extenno."\n";
echo "<span>".$extennohelp."</span></a>\n";
echo "</td><td>\n";
echo "<input name=\"exten\" value=\"".$esc($exten)."\" tabindex=".++$tabindex.">\n";
echo "</td></tr>\n";

//usuario del teléfono
$phuser = __("Phone UserName");
$phuserhelp = __("Phone Admin Username");
echo "<tr><td>\n";
echo "<a href=\"#\" class=\"info\">".$phuser."\n";
echo "<span>".$phuserhelp."</span></a>\n";
echo "</td><td>\n";
echo "<input name=\"phusername\" value=\"".$esc($phusername)."\" tabindex=".++$tabindex.">\n";
echo "</td></tr>\n";

//contraseña del teléfono
$phpass = __("Phone Password");
$phpasshelp = __(" Phone Admin Password");
echo "<tr><td>\n";
echo "<a href=\"#\" class=\"info\">".$phpass."\n";
echo "<span>".$phpasshelp."</span></a>\n";
echo "</td><td>\n";
echo "<input name=\"phpassword\" class=\"confidential\" value=\"".$esc($phpassword)."\" tabindex=".++$tabindex.">\n";
echo "</td></tr>\n";

//mac
$macaddr = __("MAC Address");
$macaddrhelp = __("MAC Address of the phone");
echo "<tr><td>\n";
echo "<a href=\"#\" class=\"info\">".$macaddr."\n";
echo "<span>".$macaddrhelp."</span></a>\n";
echo "</td><td>\n";
echo "<input name=\"mac\" value=\"".$esc($mac)."\" tabindex=".++$tabindex.">\n";
echo "</td></tr>\n";

//Serie
$serialno = __("Serial #");
$serialnohelp = __("Serial Number of the phone");
echo "<tr><td>\n";
echo "<a href=\"#\" class=\"info\">".$serialno."\n";
echo "<span>".$serialnohelp."</span></a>\n";
echo "</td><td>\n";
echo "<input name=\"serial\" value=\"".$esc($serial)."\" tabindex=".++$tabindex.">\n";
echo "</td></tr>\n";

//Dispositivo
$phdevice = __("Phone/Device");
$phdevicehelp = __("Device, example... Linksys PAP-2, Sipura");
echo "<tr><td>\n";
echo "<a href=\"#\" class=\"info\">".$phdevice."\n";
echo "<span>".$phdevicehelp."</span></a>\n";
echo "</td><td>\n";
echo "<input type=text name=\"device\" value=\"".$esc($device)."\" tabindex=".++$tabindex.">\n";
echo "</td></tr>\n";

//Fecha de distribución
$dateinst = __("Distributed Date");
$dateinsthelp = __("Distribution Date");
echo "<tr><td>\n";
echo "<a href=\"#\" class=\"info\">".$dateinst."\n";
echo "<span>".$dateinsthelp."</font></span></a>\n";
echo "</td><td>\n";
echo "<input name=\"distdate\" value=\"".$esc($distdate)."\" tabindex=".++$tabindex.">\n";
echo "</td></tr>\n";

//IP
$ipaddr = __("IP Address");
$ipaddrhelp = __("IP Address Assigned If not DHCP");
echo "<tr><td>\n";
echo "<a href=\"#\" class=\"info\">".$ipaddr."\n";
echo "<span>".$ipaddrhelp."</span></a>\n";
echo "</td><td>\n";
echo "<input name=\"ip\" value=\"".$esc($ip)."\" tabindex=".++$tabindex.">\n";
echo "</td></tr>\n";

//pbxbox
$pbxname = __("PBX Box Name");
$pbxnamehelp = __("PBX Box Name");
echo "<tr><td>\n";
echo "<a href=\"#\" class=\"info\">".$pbxname."\n";
echo "<span>".$pbxnamehelp."</span></a>\n";
echo "</td><td>\n";
echo "<input type=text name=\"pbxbox\" value=\"".$esc($pbxbox)."\" tabindex=".++$tabindex.">\n";
echo "</td></tr>\n";

//información adicional
$extra = __("Extra Info");
$extrahelp = __("Extra Information");
echo "<tr><td>\n";
echo "<a href=\"#\" class=\"info\">".$extra."\n";
echo "<span>".$extrahelp."</span></span></a>\n";
echo "</td><td>\n";
echo "<input name=\"extrainfo\" value=\"".$esc($extrainfo)."\" tabindex=".++$tabindex.">\n";
echo "</td></tr>\n";


?>
<tr><td></td><td><input type=submit Value="<?php echo __("Submit Changes")?>" tabindex="<?php echo ++$tabindex;?>"></td></tr></table>

<script>
function addNew_onsubmit() {
	var empname = document.forms['addNew'].empname;
	if (empname.value.trim() === '') {
		return warnInvalid(empname, <?php echo json_encode(__('Please enter the employee name.')); ?>);
	}
	return true;
}
<?php echo js_display_confirmation_toasts(); ?>
</script>



</form>
