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
 * SPDX-FileCopyrightText: Copyright (C) 2006 Keith Dowell (snowolfex@yahoo.com)
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-2.0-or-later
 */
//CustomerDB 1.00 escrito por Keith Dowell 2006-04-07
//Copyright (C) 2006 Keith Dowell (snowolfex@yahoo.com)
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
$display = isset($_REQUEST['display'])?$_REQUEST['display']:'customerdb';
// config.php incluye la página sin un $tabindex en el ámbito
$tabindex = isset($tabindex) ? (int)$tabindex : 0;
$type = isset($_REQUEST['type'])?$_REQUEST['type']:'tool';
$extdisplay = isset($_REQUEST['extdisplay'])?$_REQUEST['extdisplay']:'';

$action = isset($_REQUEST['action'])?$_REQUEST['action']:'';
$name = isset($_REQUEST['name'])?$_REQUEST['name']:'';
$addr1 = isset($_REQUEST['addr1'])?$_REQUEST['addr1']:'';
$addr2 = isset($_REQUEST['addr2'])?$_REQUEST['addr2']:'';
$city = isset($_REQUEST['city'])?$_REQUEST['city']:'';
$state = isset($_REQUEST['state'])?$_REQUEST['state']:'LA';
$zip = isset($_REQUEST['zip'])?$_REQUEST['zip']:'';
$sip = isset($_REQUEST['sip'])?$_REQUEST['sip']:'';
$did = isset($_REQUEST['did'])?$_REQUEST['did']:'';
$device = isset($_REQUEST['device'])?$_REQUEST['device']:'';
$ip = isset($_REQUEST['ip'])?$_REQUEST['ip']:'';
$serial = isset($_REQUEST['serial'])?$_REQUEST['serial']:'';
$account = isset($_REQUEST['account'])?$_REQUEST['account']:'';
$email = isset($_REQUEST['email'])?$_REQUEST['email']:'';
$username = isset($_REQUEST['username'])?$_REQUEST['username']:'';
$password = isset($_REQUEST['password'])?$_REQUEST['password']:'';

$dispnum='customerdb';

if(!isset($action))
	$action='';
switch($action) {
	case "add":
		customerdb_add($name, $addr1, $addr2, $city, $state, $zip, $sip, $did, $device, $ip, $serial, $account, $email, $username, $password);
		$name='';
		$addr1='';
		$addr2='';
		$city='';
		$state='';
		$zip='';
		$sip='';
		$did='';
		$ip='';
		$serial='';
		$account='';
		$email='';
		$device='';
		$username='';
		$password='';
		//needreload(); 
		//por ahora... no se escriben archivos de configuración... no hace falta recargar
		$_SESSION['msg']=base64_encode(_dgettext('amp','Item has been added'));
		$_SESSION['msgtype']='success';
		$_SESSION['msgtstamp']=time();
		redirect_standard();
	break;
	case "del":
		customerdb_del($extdisplay);
		//needreload();
		$_SESSION['msg']=base64_encode(_dgettext('amp','Item has been deleted'));
		$_SESSION['msgtype']='warning';
		$_SESSION['msgtstamp']=time();
		redirect_standard();
	break;
	case "edit":
		customerdb_edit($extdisplay, $name, $addr1, $addr2, $city, $state, $zip, $sip, $did, $device, $ip, $serial, $account, $email, $username, $password);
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
$customers=customerdb_list();
$customers = array_map(function ($r) use ($esc) {
	$r[2] = $esc($r[0]);	// drawListMenu() imprime la etiqueta sin escapar
	$r[1] = $esc($r[1]);
	return $r;
}, (array)$customers);
drawListMenu($customers, $type, $dispnum, $extdisplay);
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
		$customerInfo=customerdb_get($extdisplay);
		$name=$customerInfo['name'] ?? '';
		$addr1=$customerInfo['addr1'] ?? '';
		$addr2=$customerInfo['addr2'] ?? '';
		$city=$customerInfo['city'] ?? '';
		$state=$customerInfo['state'] ?? '';
		$zip=$customerInfo['zip'] ?? '';
		$sip=$customerInfo['sip'] ?? '';
		$did=$customerInfo['did'] ?? '';
		$device=$customerInfo['device'] ?? '';
		$serial=$customerInfo['serial'] ?? '';
		$ip=$customerInfo['ip'] ?? '';
		$account=$customerInfo['account'] ?? '';
		$email=$customerInfo['email'] ?? '';
		$username=$customerInfo['username'] ?? '';
		$password=$customerInfo['password'] ?? '';
	}
		
	
	if(isset($customerInfo) && is_array($customerInfo)){
		$action="edit";
		echo "<h2> ".$esc($extdisplay)." ".htmlspecialchars($name, ENT_QUOTES)."</h2>";
		echo "<p><a href=\"".htmlspecialchars($delURL, ENT_QUOTES)."\" onclick=\"return confirm(".htmlspecialchars(json_encode(__("Are you sure you want to delete this customer?")), ENT_QUOTES).");\">".__("Delete Customer")."</a></p>";
	}
	else {
		echo "<h2>".__("Add Customer")."</h2>";
	}

}

echo "<form name=\"addNew\" action=\"".htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES, 'UTF-8')."\" method=\"post\" onsubmit=\"return addNew_onsubmit();\">";
echo "<input type=hidden name=type value='tool'>\n";
echo "<input type=hidden name=extdisplay value=\"".$esc($extdisplay)."\">\n";
echo "<input type=hidden name=action value=\"";
echo ($action=="" ? "add" : $action);
echo "\">\n";
echo "<input type=hidden name=display value=\"customerdb\">";

echo "<table>";
	
echo "<tr><td colspan=2><h5>";
echo ($extdisplay ? __('Edit Customer') : __('Add Customer'));
echo "</h5></td></tr>\n";

//Nombre
echo "<tr ";
echo ($extdisplay ? '' : '');
echo "><td>";
echo "<a href=\"#\" class=\"info\" >".__("Name")."\n";
echo "<span>".__("Name of business or person (REQUIRED)")."</span></a>\n";
echo "</td>";
echo "<td>";
echo "<input type=text name=\"name\" value=\"".$esc($name)."\" tabindex=".++$tabindex.">\n";
echo "</td></tr>\n";

//Dirección línea 1
echo "<tr><td>\n";
echo "<a href=\"#\" class=\"info\">".__("Address 1")."\n";
echo "<span>".__("Address Line 1 (REQUIRED)")."</span></a>\n";
echo "</td><td>\n";
echo "<input type=text tabindex=".++$tabindex." name=\"addr1\" value=\"".$esc($addr1)."\"\n";
echo "</td></tr>\n";

//Dirección línea 2
echo "<tr><td>\n";
echo "<a href=\"#\" class=\"info\">".__("Address 2")."\n";
echo "<span>".__("Address Line 2")."</span></a>\n";
echo "</td><td>\n";
echo "<input type=text tabindex=".++$tabindex." name=\"addr2\" value=\"".$esc($addr2)."\">\n";
echo "</td><tr>\n";

//Ciudad
echo "<tr><td>\n";
echo "<a href=\"#\" class=\"info\">".__("City")."\n";
echo "<span>".__("City (REQUIRED)")."</span></a>\n";
echo "</td><td>\n";
echo "<input type=text name=\"city\" value=\"".$esc($city)."\" tabindex=".++$tabindex.">\n";
echo "</td></tr>\n";

//Estado
echo "<tr><td>\n";
echo "<a href=\"#\" class=\"info\">".__("State")."\n";
echo "<span>".__("State (REQUIRED)")."</span></a>\n";
echo "</td><td>\n";
$state=($extdisplay ? $state : "N/A");
// Primero los 32 estados de México (códigos ISO 3166-2:MX); los de EE. UU. y Australia se conservan para los registros existentes
$states = array('N/A',
	'AGU', 'BCN', 'BCS', 'CAM', 'CHP', 'CHH', 'CMX', 'COA', 'COL', 'DUR', 'GUA', 'GRO', 'HID', 'JAL', 'MEX', 'MIC',
	'MOR', 'NAY', 'NLE', 'OAX', 'PUE', 'QUE', 'ROO', 'SLP', 'SIN', 'SON', 'TAB', 'TAM', 'TLA', 'VER', 'YUC', 'ZAC',
	'AL', 'AK', 'AR', 'AZ', 'CA', 'CO', 'CT', 'DC', 'DE', 'FL', 'GA', 'HI', 'IA', 'ID', 'IL', 'IN', 'KS', 'KY', 'LA', 'MA','MD', 'ME', 'MI', 'MN', 'MO', 'MS', 'MT', 'NC', 'ND', 'NE', 'NH', 'NJ', 'NM', 'NV', 'NY', 'OH', 'OK', 'OR', 'PA', 'PR', 'RI', 'SC', 'SD', 'TN', 'TX', 'UT', 'VA', 'VT', 'WA', 'WV', 'WI', 'WY', 'TAS', 'VIC', 'NSW', 'ACT', 'QLD', 'NT', 'SA'); 
echo "&nbsp;&nbsp;<select name=\"state\" tabindex=".++$tabindex.">\n";
foreach ($states as $s){
	echo "<option value=\"".$esc($s)."\"";
	if($state==$s) echo " SELECTED";
	echo ">".$esc($s)."</option>\n";
}
echo "</select>\n";
echo "</td></tr>\n";

//Código postal
echo "<tr><td>\n";
echo "<a href=\"#\" class=\"info\">".__("Zip/Post Code")."\n";
echo "<span>".__("Zip (REQUIRED)")."</span></a>\n";
echo "</td><td>\n";
echo "<input type=text name=\"zip\" value=\"".$esc($zip)."\" tabindex=".++$tabindex.">\n";
echo "</td></tr>\n";

//Sip
echo "<tr><td align=left>\n";
echo "<input type=radio checked name=\"sipbtn\" onclick=\"switchit_sip();return true;\" tabindex=".++$tabindex."><a 
href=\"#\" class=\"info\">".__("Sip Account")."\n";
echo "<span>".__("Sip Account (must have this or a DID tied to the account)")."</span></a>\n";
echo "</td><td>\n";
$sips=customerdb_getsip();
echo "&nbsp;&nbsp;<select name=\"sip\" onchange=\"switchit_sip(); return true;\">\n";
echo "<option value=\"\">";
foreach ($sips as $sipid){
	echo "<option value=\"".$esc($sipid[0])."\"";
	if($sip==$sipid[0]) echo " SELECTED";
	echo ">".$esc($sipid[0])."</option>\n";
}
echo "</select>\n";
echo "</td></tr>\n";

//Did
echo "<tr><td>\n";
echo "<input type=radio name=\"didbtn\" onclick=\"switchit_did();return true;\"><a href=\"#\" class=\"info\">".__("DID Number")."\n";
echo "<span>".__("DID Number (must have this or sip tied to the account)")."</span></a>\n";
echo "</td><td>\n";
$dids=customerdb_getdid();
echo "&nbsp;&nbsp;<select name=\"did\" onchange=\"switchit_did(); return true;\">\n";
echo "<option value=\"\">";
foreach ($dids as $didnum){
	echo "<option value=\"".$esc($didnum[0])."\"";
	if($did==$didnum[0]) echo " SELECTED";
	echo ">".$esc($didnum[0])."</option>\n";
}
echo "</select>\n";
echo "</td></tr>\n";

//Dispositivo
echo "<tr><td>\n";
echo "<a href=\"#\" class=\"info\">".__("Device")."\n";
echo "<span>".__("Device (example... Linksys PAP-2, Sipura)")."</span></a>\n";
echo "</td><td>\n";
echo "<input type=text name=\"device\" value=\"".$esc($device)."\" tabindex=".++$tabindex.">\n";
echo "</td></tr>\n";

//Serie
echo "<tr><td>\n";
echo "<a href=\"#\" class=\"info\">".__("Serial")."\n";
echo "<span>".__("Serial Number")."</span></a>\n";
echo "</td><td>\n";
echo "<input name=\"serial\" value=\"".$esc($serial)."\" tabindex=".++$tabindex.">\n";
echo "</td></tr>\n";

//IP
echo "<tr><td>\n";
echo "<a href=\"#\" class=\"info\">".__("IP Address")."\n";
echo "<span>".__("IP Address")."</span></a>\n";
echo "</td><td>\n";
echo "<input type=text name=\"ip\" value=\"".$esc($ip)."\" tabindex=".++$tabindex.">\n";
echo "</td></tr>\n";

//Cuenta
echo "<tr><td>\n";
echo "<a href=\"#\" class=\"info\">".__("Account")."\n";
echo "<span>".__("Account Number (internal use)")."</span></a>\n";
echo "</td><td>\n";
echo "<input name=\"account\" value=\"".$esc($account)."\" tabindex=".++$tabindex.">\n";
echo "</td></tr>\n";

//Email
echo "<tr><td>\n";
echo "<a href=\"#\" class=\"info\">".__("Email")."\n";
echo "<span>".__("Email Address")."</span></a>\n";
echo "</td><td>\n";
echo "<input name=\"email\" value=\"".$esc($email)."\" tabindex=".++$tabindex.">\n";
echo "</td></tr>\n";

//Usuario
echo "<tr><td>\n";
echo "<a href=\"#\" class=\"info\">".__("Username")."\n";
echo "<span>".__("Username for the device")."</span></a>\n";
echo "</td><td>\n";
echo "<input name=\"username\" value=\"".$esc($username)."\" tabindex=".++$tabindex.">\n";
echo "</td></tr>\n";

//Contraseña
echo "<tr><td>\n";
echo "<a href=\"#\" class=\"info\">".__("Password")."\n";
echo "<span>".__("Password for device")."</span></a>\n";
echo "</td><td>\n";
echo "<input name=\"password\" class=\"confidential\" value=\"".$esc($password)."\" tabindex=".++$tabindex.">\n";
echo "</td></tr>\n";

?>
<tr><td></td><td><input type=submit Value="<?php echo __('Submit Changes'); ?>" tabindex="<?php echo ++$tabindex;?>"></td></tr></table>

<script language="javascript">
var cform = document.addNew;
if(cform.name.value == ""){
	cform.name.focus();
}

if(cform.did.selectedIndex>0){
	cform.sipbtn.checked=false;
	cform.didbtn.checked=true;
}
else{
	if(cform.sip.selectedIndex>0){
		cform.sipbtn.checked=true;
		cform.didbtn.checked=false;
	}
	else{
		cform.sipbtn.checked=false;
		cform.didbtn.selected=false;
	}
}


function addNew_onsubmit() {

	var msgInvalidName = "<?php echo __("Please enter a name for this customer");?>";
	var msgInvalidAddr1 = "<?php echo  __("Please enter an address for this customer");?>";
	var msgInvalidCity = "<?php echo __("Pleast enter a city for this customer");?>";
	var msgInvalidZip = "<?php echo __("Please enter a zip for this customer");?>";
	var msgInvalidSipDid = "<?php echo __("You must choose either a sip or did number for this customer.");?>";

	if(isEmpty(cform.name.value)){
		return warnInvalid(cform.name, msgInvalidName);
	}
	if(isEmpty(cform.addr1.value)){
		return warnInvalid(cform.addr1, msgInvalidAddr1);
	}
	if(isEmpty(cform.city.value)){
		return warnInvalid(cform.city, msgInvalidCity);
	}
	if(isEmpty(cform.zip.value)){
		return warnInvalid(cform.zip, msgInvalidZip);
	}
	if(cform.sip.selectedIndex==0 && cform.did.selectedIndex==0){
		return warnInvalid(cform.sipbtn, msgInvalidSipDid);
	}
}

function switchit_sip() {
	cform.sipbtn.checked=true;
	cform.didbtn.checked=false;
	cform.did[0].selected=true;
}

function switchit_did() {
	cform.sipbtn.checked=false;
	cform.didbtn.checked=true;
	cform.sip[0].selected=true;
}

<?php echo js_display_confirmation_toasts(); ?>
</script>



</form>
