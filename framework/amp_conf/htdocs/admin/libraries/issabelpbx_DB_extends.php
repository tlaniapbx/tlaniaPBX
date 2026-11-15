<?php
// issabelPBX only talks to MariaDB through mysqli (the legacy mysql and
// sqlite2 PHP extensions no longer exist on PHP 8).
if(!class_exists('issabelpbx_DB_mysqli') && class_exists('DB_mysqli')) {
	class issabelpbx_DB_mysqli extends DB_mysqli
	{
		function insert_id() {
			$result = @mysqli_insert_id($this->connection);
			if (!$result) {
				return $this->mysqliRaiseError();
			} else {
				return $result;
			}
		}
	}
}
