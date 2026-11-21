<?php
out('Remove all User Management tables');
$tables = array('tlaniapbx_users', 'tlaniapbx_users_settings');
foreach ($tables as $table) {
	$sql = "DROP TABLE IF EXISTS {$table}";
	$result = $db->query($sql);
	if (DB::IsError($result)) {
		die_tlaniapbx($result->getDebugInfo());
	}
	unset($result);
}