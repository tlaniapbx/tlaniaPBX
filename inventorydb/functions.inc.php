<?php

function inventorydb_list(){
	$sql = "SELECT id, empname FROM inventorydb";
	$results= sql($sql, "getAll");

	foreach($results as $result){
		$inventorys[] = array($result[0],$result[1]);
	}
	return isset($inventorys)?$inventorys:null;
}

function inventorydb_get($extdisplay){
	global $db;
	$sql="SELECT * FROM inventorydb where id=?";
	$results=$db->getRow($sql, array($extdisplay), DB_FETCHMODE_ASSOC);
	if($db->IsError($results)) {
		die_issabelpbx($results->getDebugInfo());
	}
	return isset($results)?$results:null;
}

function inventorydb_add($empnum, $empname, $building, $floor, $room, $section, $cubicle, $desk, $exten, $phusername, $phpassword, $mac, $serial, $device, $distdate, $ip, $pbxbox, $extrainfo){
	global $db;
	$sql  = "INSERT INTO inventorydb(empnum, empname, building, floor, room, section,";
	$sql .= "cubicle, desk, exten, phusername, phpassword, mac, serial, device,";
	
	$sql .= "distdate, ip, pbxbox, extrainfo)";
		
	$sql .= "VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
	$results=$db->query($sql, array($empnum, $empname, $building, $floor, $room, $section, $cubicle, $desk, $exten, $phusername, $phpassword, $mac, $serial, $device, $distdate, $ip, $pbxbox, $extrainfo));
	if($db->IsError($results)) {
		die_issabelpbx($results->getDebugInfo());
	}
}

function inventorydb_del($extdisplay){
	global $db;
	$sql="DELETE FROM inventorydb where id=?";
	$results=$db->query($sql, array($extdisplay));
	if($db->IsError($results)) {
		die_issabelpbx($results->getDebugInfo());
	}
}

function inventorydb_edit($extdisplay, $empnum, $empname, $building, $floor, $room, $section, $cubicle, $desk, $exten, $phusername, $phpassword, $mac, $serial, $device, $distdate, $ip, $pbxbox, $extrainfo){
	global $db;
	$sql="UPDATE inventorydb set empnum=? where id=?";
	$results=$db->query($sql, array($empnum, $extdisplay));
	if($db->IsError($results)) {
		die_issabelpbx($results->getDebugInfo());
	}
	$sql="UPDATE inventorydb set empname=? where id=?";
	$results=$db->query($sql, array($empname, $extdisplay));
	if($db->IsError($results)) {
		die_issabelpbx($results->getDebugInfo());
	}
	$sql="UPDATE inventorydb set building=? where id=?";
	$results=$db->query($sql, array($building, $extdisplay));
	if($db->IsError($results)) {
		die_issabelpbx($results->getDebugInfo());
	}
	$sql="UPDATE inventorydb set floor=? where id=?";
	$results=$db->query($sql, array($floor, $extdisplay));
	if($db->IsError($results)) {
		die_issabelpbx($results->getDebugInfo());
	}
        $sql="UPDATE inventorydb set room=? where id=?";
        $results=$db->query($sql, array($room, $extdisplay));
        if($db->IsError($results)) {
		die_issabelpbx($results->getDebugInfo());
	}
	$sql="UPDATE inventorydb set section=? where id=?";
	$results=$db->query($sql, array($section, $extdisplay));
	if($db->IsError($results)) {
		die_issabelpbx($results->getDebugInfo());
	}
	$sql="UPDATE inventorydb set cubicle=? where id=?";
	$results=$db->query($sql, array($cubicle, $extdisplay));
	if($db->IsError($results)) {
		die_issabelpbx($results->getDebugInfo());
	}
	$sql="UPDATE inventorydb set desk=? where id=?";
	$results=$db->query($sql, array($desk, $extdisplay));
	if($db->IsError($results)) {
		die_issabelpbx($results->getDebugInfo());
	}
	$sql="UPDATE inventorydb set exten=? where id=?";
	$results=$db->query($sql, array($exten, $extdisplay));
	if($db->IsError($results)) {
		die_issabelpbx($results->getDebugInfo());
	}
	$sql="UPDATE inventorydb set phusername=? where id=?";
	$results=$db->query($sql, array($phusername, $extdisplay));
	if($db->IsError($results)) {
		die_issabelpbx($results->getDebugInfo());
	}
	$sql="UPDATE inventorydb set phpassword=? where id=?";
	$results=$db->query($sql, array($phpassword, $extdisplay));
	if($db->IsError($results)) {
		die_issabelpbx($results->getDebugInfo());
	}
	$sql="UPDATE inventorydb set mac=? where id=?";
	$results=$db->query($sql, array($mac, $extdisplay));
	if($db->IsError($results)) {
		die_issabelpbx($results->getDebugInfo());
	}
	$sql="UPDATE inventorydb set serial=? where id=?";
	$results=$db->query($sql, array($serial, $extdisplay));
	if($db->IsError($results)) {
		die_issabelpbx($results->getDebugInfo());
	}
	$sql="UPDATE inventorydb set device=? where id=?";
	$results=$db->query($sql, array($device, $extdisplay));
	if($db->IsError($results)) {
		die_issabelpbx($results->getDebugInfo());
	}
	$sql="UPDATE inventorydb set distdate=? where id=?";
	$results=$db->query($sql, array($distdate, $extdisplay));
	if($db->IsError($results)) {
		die_issabelpbx($results->getDebugInfo());
	}
	$sql="UPDATE inventorydb set ip=? where id=?";
	$results=$db->query($sql, array($ip, $extdisplay));
	if($db->IsError($results)) {
		die_issabelpbx($results->getDebugInfo());
	}
	$sql="UPDATE inventorydb set pbxbox=? where id=?";
	$results=$db->query($sql, array($pbxbox, $extdisplay));
	if($db->IsError($results)) {
		die_issabelpbx($results->getDebugInfo());
	}
	$sql="UPDATE inventorydb set extrainfo=? where id=?";
	$results=$db->query($sql, array($extrainfo, $extdisplay));
	if($db->IsError($results)) {
		die_issabelpbx($results->getDebugInfo());
	}

}
?>
