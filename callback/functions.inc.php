<?php /* $Id */
if (!defined('ISSABELPBX_IS_AUTH')) { die('No direct script access allowed'); }
//	License for all code of this IssabelPBX module can be found in the license file inside the module directory
//	Copyright 2013 Schmooze Com Inc.
//
// returns a associative arrays with keys 'destination' and 'description'
function callback_destinations() {
	//get the list of meetmes
	$results = callback_list();

	// return an associative array with destination and description
	if (isset($results)) {
		foreach($results as $result){
				$extens[] = array('destination' => 'callback,'.$result['callback_id'].',1', 'description' => $result['description']);
		}
		return $extens;
	} else {
		return null;
	}
}

function callback_getdest($exten) {
	return array('callback,'.$exten.',1');
}

function callback_getdestinfo($dest) {
	global $active_modules;
	if (substr(trim($dest),0,9) == 'callback,') {
		$exten = explode(',',$dest);
		$exten = $exten[1];
		$thisexten = callback_get($exten);
		if (empty($thisexten)) {
			return array();
		} else {
			//$type = isset($active_modules['announcement']['type'])?$active_modules['announcement']['type']:'setup';
			return array('description' => sprintf(__("Callback: %s"),$thisexten['description']),
			             'edit_url' => 'config.php?display=callback&itemid='.urlencode($exten),
								  );
		}
	} else {
		return false;
	}
}

function callback_check_destinations($dest=true) {
	global $active_modules, $db;

	$destlist = array();
	if (is_array($dest) && empty($dest)) {
		return $destlist;
	}
	$sql = "SELECT callback_id, destination, description FROM callback ";
	if ($dest !== true) {
		$sql .= "WHERE destination in ('".implode("','",array_map(array($db,'escapeSimple'),(array)$dest))."')";
	}
	$results = sql($sql,"getAll",DB_FETCHMODE_ASSOC);

	$type = isset($active_modules['callback']['type'])?$active_modules['callback']['type']:'setup';

	foreach ($results as $result) {
		$thisdest = $result['destination'];
		$thisid   = $result['callback_id'];
		$destlist[] = array(
			'dest' => $thisdest,
			'description' => sprintf(__("Callback: %s"),$result['description']),
			'edit_url' => 'config.php?display=callback&type='.$type.'&itemid='.urlencode($thisid),
		);
	}
	return $destlist;
}

function callback_change_destination($old_dest, $new_dest) {
	callback_db_query('UPDATE callback SET destination = ? WHERE destination = ?', array($new_dest, $old_dest));
}

/* Run a parameterized statement (PEAR DB "?" placeholders) and stop on errors
   like sql() does. $type is "query" or "getRow". */
function callback_db_query($sql, $params, $type = 'query') {
	global $db;
	if ($type == 'getRow') {
		$results = $db->getRow($sql, $params, DB_FETCHMODE_ASSOC);
	} else {
		$results = $db->query($sql, $params);
	}
	if (DB::IsError($results)) {
		die_issabelpbx($results->getDebugInfo() . "SQL - <br /> $sql");
	}
	return $results;
}

/* Column values of a callback form POST. The destination is the field named by
   goto0 (drawselects convention); an empty description defaults to it. */
function callback_post_values($post) {
	$vals = array();
	foreach (array('description', 'callbacknum', 'deptname', 'sleep') as $key) {
		$vals[$key] = isset($post[$key]) ? $post[$key] : '';
	}
	// sleep is an INT column: an empty or non-numeric delay is 0 (MariaDB's
	// default STRICT_TRANS_TABLES rejects '' instead of storing 0)
	$vals['sleep'] = callback_system_safe_sleep($vals['sleep']);
	$goto = isset($post['goto0']) ? $post['goto0'] : '';
	$vals['destination'] = ($goto != '' && isset($post[$goto])) ? $post[$goto] : '';
	if (empty($vals['description'])) {
		$vals['description'] = $vals['destination'];
	}
	return $vals;
}


/* Characters allowed in the values handed to the callback System() command:
   digits, letters and the dialable symbols for the number to call, periods
   for the context.exten.priority destination. Everything else, including
   shell and dialplan metacharacters, is stripped. The dialplan filters the
   runtime values with the same whitelist through FILTER(). */
function callback_system_safe_chars($value) {
	return preg_replace('/[^0-9A-Za-z+*#.\-]/', '', (string)$value);
}

/* Callback delay in seconds as passed to the callback System() command:
   digits only, empty or hostile values become 0. */
function callback_system_safe_sleep($value) {
	$sleep = preg_replace('/[^0-9]/', '', (string)$value);
	return ($sleep === '') ? '0' : $sleep;
}

/* 	Generates dialplan for callback
	We call this with retrieve_conf
*/
function callback_get_config($engine) {
	global $ext;  // is this the best way to pass this?
	global $amp_conf;
	switch($engine) {
		case "asterisk":
			$timelist = callback_list();
			if(is_array($timelist)) {
				foreach($timelist as $item) {
					//$thisitem = callback_get(ltrim($item['callback_id']));
					// add dialplan
					
					// use callbacknum if avail, otherwise use cidnum
					$callback_num = (empty($item['callbacknum']) ? '${CALLERID(number)}' : callback_system_safe_chars($item['callbacknum']));
					$ext->add('callback', $item['callback_id'], '', new ext_setvar("CALL",$callback_num));
					
					//substitute commas with periods to keep asterisk dialplan variables happy
					$callback_destination = callback_system_safe_chars(str_replace(",",".",$item['destination']));
					$ext->add('callback', $item['callback_id'], '', new ext_setvar("DESTINATION",$callback_destination));
					
					// set sleep time
					$sleep = callback_system_safe_sleep(empty($item['sleep']) ? '0' : $item['sleep']);
					$ext->add('callback', $item['callback_id'], '', new ext_setvar("SLEEP",$sleep));
					
					// kick off the callback script - run in background (&) so we can hangup
					// CALL may hold the caller-provided CID number at runtime, so filter it
					// to the callback_system_safe_chars() whitelist right where the System()
					// arguments are built (same approach the fax module uses)
					$ext->add('callback', $item['callback_id'], '', new ext_system((empty($amp_conf['ASTVARLIBDIR']) ? '/var/lib/asterisk' : $amp_conf['ASTVARLIBDIR']).'/bin/callback ${FILTER(0-9a-zA-Z+*#,${CALL})} ${DESTINATION} ${SLEEP} &'));
					
					//hangup
					$ext->add('callback', $item['callback_id'], '', new ext_hangup(''));
				}
				
			}
		break;
	}
}

//get the existing meetme extensions
function callback_list() {
	$results = sql("SELECT * FROM callback","getAll",DB_FETCHMODE_ASSOC);
	if(is_array($results)){
		foreach($results as $result){
			// check to see if we have a dept match for the current AMP User.
			if (checkDept($result['deptname'])){
				// return this item's dialplan destination, and the description
				$allowed[] = $result;
			}
		}
	}
	if (isset($allowed)) {
		return $allowed;
	} else { 
		return null;
	}
}

function callback_get($id){
	//get all the variables for the meetme
	$results = callback_db_query('SELECT * FROM callback WHERE callback_id = ?', array($id), 'getRow');
	return $results;
}

function callback_del($id){
	$results = callback_db_query('DELETE FROM callback WHERE callback_id = ?', array($id));
}

function callback_add($post){
	global $db, $amp_conf;
	if(!callback_chk($post))
		return false;
	$v = callback_post_values($post);
	$results = callback_db_query('INSERT INTO callback (description,callbacknum,destination,deptname,sleep) values (?,?,?,?,?)',
		array($v['description'], $v['callbacknum'], $v['destination'], $v['deptname'], $v['sleep']));
	$id = $db->insert_id();
	return($id);
}

function callback_edit($id,$post){
	if(!callback_chk($post))
		return false;
	$v = callback_post_values($post);
	$results = callback_db_query('UPDATE callback SET description = ?, callbacknum = ?, destination = ?, deptname = ?, sleep = ? WHERE callback_id = ?',
		array($v['description'], $v['callbacknum'], $v['destination'], $v['deptname'], $v['sleep'], $id));
}

// ensures post vars is valid
function callback_chk($post){
	return true;
}
?>
