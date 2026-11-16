<?php

function customerdb_list(){
	$sql = "SELECT id, name FROM customerdb";
	$results= sql($sql, "getAll");

	foreach($results as $result){
		$customers[] = array($result[0],$result[1]);
	}
	return isset($customers)?$customers:null;
}

function customerdb_get($extdisplay){
	global $db;
	$sql="SELECT * FROM customerdb where id=?";
	$results=$db->getRow($sql, array($extdisplay), DB_FETCHMODE_ASSOC);
	if($db->IsError($results)) {
		die_issabelpbx($results->getDebugInfo());
	}
	return isset($results)?$results:null;
}

function customerdb_add($name, $addr1, $addr2, $city, $state, $zip, $sip, $did, $device, $ip, $serial, $account, $email, $username, $password){
	global $db;
	$sql="INSERT INTO customerdb (name, addr1, addr2, city, state, zip, sip, did, device, ip, serial, account, email, username, password) values (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
	$results=$db->query($sql, array($name, $addr1, $addr2, $city, $state, $zip, $sip, $did, $device, $ip, $serial, $account, $email, $username, $password));
	if($db->IsError($results)) {
		die_issabelpbx($results->getDebugInfo());
	}
}

function customerdb_del($extdisplay){
	global $db;
	$sql="DELETE FROM customerdb where id=?";
	$results=$db->query($sql, array($extdisplay));
	if($db->IsError($results)) {
		die_issabelpbx($results->getDebugInfo());
	}
}

function customerdb_edit($extdisplay, $name, $addr1, $addr2, $city, $state, $zip, $sip, $did, $device, $ip, $serial, $account, $email, $username, $password){
	global $db;
	$sql="UPDATE customerdb set name=? where id=?";
	$results=$db->query($sql, array($name, $extdisplay));
	if($db->IsError($results)) {
		die_issabelpbx($results->getDebugInfo());
	}
	$sql="UPDATE customerdb set addr1=? where id=?";
	$results=$db->query($sql, array($addr1, $extdisplay));
	if($db->IsError($results)) {
		die_issabelpbx($results->getDebugInfo());
	}
	$sql="UPDATE customerdb set addr2=? where id=?";
	$results=$db->query($sql, array($addr2, $extdisplay));
	if($db->IsError($results)) {
		die_issabelpbx($results->getDebugInfo());
	}
	$sql="UPDATE customerdb set city=? where id=?";
	$results=$db->query($sql, array($city, $extdisplay));
	if($db->IsError($results)) {
		die_issabelpbx($results->getDebugInfo());
	}
	$sql="UPDATE customerdb set state=? where id=?";
	$results=$db->query($sql, array($state, $extdisplay));
	if($db->IsError($results)) {
		die_issabelpbx($results->getDebugInfo());
	}
	$sql="UPDATE customerdb set zip=? where id=?";
	$results=$db->query($sql, array($zip, $extdisplay));
	if($db->IsError($results)) {
		die_issabelpbx($results->getDebugInfo());
	}
	$sql="UPDATE customerdb set sip=? where id=?";
	$results=$db->query($sql, array($sip, $extdisplay));
	if($db->IsError($results)) {
		die_issabelpbx($results->getDebugInfo());
	}
	$sql="UPDATE customerdb set did=? where id=?";
	$results=$db->query($sql, array($did, $extdisplay));
	if($db->IsError($results)) {
		die_issabelpbx($results->getDebugInfo());
	}
	$sql="UPDATE customerdb set device=? where id=?";
	$results=$db->query($sql, array($device, $extdisplay));
	if($db->IsError($results)) {
		die_issabelpbx($results->getDebugInfo());
	}
	$sql="UPDATE customerdb set serial=? where id=?";
	$results=$db->query($sql, array($serial, $extdisplay));
	if($db->IsError($results)) {
		die_issabelpbx($results->getDebugInfo());
	}
	$sql="UPDATE customerdb set ip=? where id=?";
	$results=$db->query($sql, array($ip, $extdisplay));
	if($db->IsError($results)) {
		die_issabelpbx($results->getDebugInfo());
	}
	$sql="UPDATE customerdb set account=? where id=?";
	$results=$db->query($sql, array($account, $extdisplay));
	if($db->IsError($results)) {
		die_issabelpbx($results->getDebugInfo());
	}
	$sql="UPDATE customerdb set email=? where id=?";
	$results=$db->query($sql, array($email, $extdisplay));
	if($db->IsError($results)) {
		die_issabelpbx($results->getDebugInfo());
	}
	$sql="UPDATE customerdb set username=? where id=?";
	$results=$db->query($sql, array($username, $extdisplay));
	if($db->IsError($results)) {
		die_issabelpbx($results->getDebugInfo());
	}
	$sql="UPDATE customerdb set password=? where id=?";
	$results=$db->query($sql, array($password, $extdisplay));
	if($db->IsError($results)) {
		die_issabelpbx($results->getDebugInfo());
	}
}

function customerdb_getsip(){
	$sql="SELECT DISTINCT id from sip order by id";
	$results=sql($sql, "getAll");
	return isset($results)?$results:null;
}

function customerdb_getdid(){
	$sql="SELECT extension from incoming order by extension";
	$results=sql($sql, "getAll");
	return isset($results)?$results:null;
}	
?>
