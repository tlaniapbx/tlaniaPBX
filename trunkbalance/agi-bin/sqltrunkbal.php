<?php	

/* $Id: sql.php 7805 2009-06-09 11:05:41Z xrobau $ */

// SQL Abstraction Layer for AGI Applications
// Original Release by Rob Thomas (xrobau@gmail.com)
// Copyright Rob Thomas (2009)
//
//    This program is part of IssabelPBX
//
//    IssabelPBX is free software: you can redistribute it and/or modify
//    it under the terms of the GNU Affero General Public License as
//    published by the Free Software Foundation, either version 3 of the
//    License, or (at your option) any later version.
//
//    IssabelPBX is distributed in the hope that it will be useful,
//    but WITHOUT ANY WARRANTY; without even the implied warranty of
//    MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
//    GNU Affero General Public License for more details.
//
//    You should have received a copy of the GNU Affero General Public License
//    along with IssabelPBX.  If not, see <http://www.gnu.org/licenses/>.
//
//
//  -- Usage --
//  Simply include this file in any AGI scripts that require database access.
//  It automatically determines the type of database being used (MySQL/sqlite)
//  and offers an abstraction layer to access the database.
//
//  Note that this DOES NOT use PEAR. Deliberate design decision, as Pear/DB
//  is depreciated anyway. It shouldn't bother you, and by not using it, we
//  speed things up. Speed is important in an AGI.
//
//  Commands:
//
//  $AGI = new AGI();
//  $db = new AGIDB($AGI);
//
//  $result = $db->escape($sql)
//	Escapes any characters that could confuse the database and lead to SQL injection problems.
//	You should use this on ANY browser-supplied or user-supplied input.
//	
//  $result = $db->sql($sql, $type)
//	Returns the result of the SQL command $sql.  This will die noisily if you 
//	try to do something that isn't portable between databases (eg ALTER TABLE 
//	or use CREATE with 'auto_increment') - use the alternate commands below, 
//	or design your database to be portable.
//	$type specifies the return type - 
//		ASSOC for an Associative array 
//		NUM for a numeric array. 
//		BOTH for both in the same result
//
//	Note this returns the ENTIRE result. So for example taken from routepermissions:
//
//	$res = $db->sql("SELECT allowed,faildest FROM routepermissions WHERE exten='$cidnum' and routename='$routename'", "BOTH");
//
//	if allowed and faildest return 'NO' and 'ext-vm,300', the result would look like this:
//	$result = {
//			[0] =>  {  
//					[0] = 'NO',		// Only these with 'NUM' type
//					[1] = 'ext-vm,300',
//					'allowed' => 'NO',	// Only these with 'ASSOC' type
//					'faildest => 'ext-vm,300',
//				}
//		  }
//	
//	if ($res[0]['allowed'] == 'NO') {
//		$agi->goto($res[0]['faildest']);
//	}
//
//
//  $result = $db->rename_table($from, $to)
//	Renames a table. Result is not null if an error occured, and the errorstr
//	is in $result.
//
//  $result = $db->add_col($tablename, $colname, $type)
//	Add a column called $col_name of type $type to table $tablename. Result is not
//	null if an error occured, and the errorstr is in $result.
//
//  $result = $db->drop_col($tablename, $colname)
//	Drops a column from table $tablename. Actually drops the column if using MySQL,
//	recreates the table if using SQLite.
//
//  $result = $db->alter_col($tablename, $colname, $type)
//	Changes the type of a column. Changes it directly in MySQL, recreates the table
//	if using SQLite
//

if (!function_exists('issabelpbx_amportal_setting')) {
	/* Read one setting from amportal.conf the way issabelpbx_engine's
	 * load_amportal_conf does (amportal_generate writes it, rewritten by
	 * retrieve_conf on every reload): KEY=value lines (an "export " prefix
	 * and blanks around "=" accepted), the last one wins; a value inside one
	 * matching pair of double or single quotes is taken literally, otherwise
	 * unescaped blanks at its end are dropped and every "\c" is read as "c"
	 * (amportal_generate writes "\\", "\ " and a leading "\"" or "\'").
	 * AMPDBPASS and AMPMGRPASS are not dialplan globals: Asterisk would print
	 * them in the full log. Returns '' when the file or the key is missing,
	 * or the value is empty, and then reports it once per key and file on
	 * stderr (the Asterisk log for an AGI), naming the key and the file,
	 * never a value. */
	function issabelpbx_amportal_setting($key, $file = '/etc/amportal.conf') {
		static $reported = array();
		$lines = is_readable($file) ? file($file, FILE_IGNORE_NEW_LINES) : false;
		$value = '';
		foreach ($lines === false ? array() : $lines as $line) {
			$line = ltrim(rtrim($line, "\r"));
			if (!preg_match('/^(?:export[[:space:]]+)?([^=]*)=(.*)$/s', $line, $m) || rtrim($m[1]) !== $key) {
				continue;
			}
			$value = ltrim($m[2]);
			$q = substr($value, 0, 1);
			if (strlen($value) >= 2 && ($q === '"' || $q === "'") && substr($value, -1) === $q) {
				$value = substr($value, 1, -1);
			} else {
				preg_match('/^(.*[^[:space:]])?([[:space:]]*)$/s', $value, $t);
				$value = isset($t[1]) ? $t[1] : '';
				if (isset($t[2]) && $t[2] !== '' && substr($value, -1) === '\\') {
					$value .= $t[2][0];
				}
				$value = preg_replace('/\\\\(.?)/s', '$1', $value);
			}
		}
		if ($value === '' && !isset($reported[$file."\0".$key])) {
			$reported[$file."\0".$key] = true;
			$why = $lines === false ? "$file is not readable" : "$key is empty or not set in $file";
			$stderr = defined('STDERR') ? STDERR : @fopen('php://stderr', 'w');
			if ($stderr) {
				@fwrite($stderr, "issabelpbx_amportal_setting: $key not loaded: $why\n");
			}
		}
		return $value;
	}
}

class AGIDB {
  // Database Variables from [globals]. Self explanatory.
  private $dbhost;
  private $dbuser;
  private $dbpass;
  private $dbfile;
  public $dbname;

  private $agi; // A copy of the AGI class already running
  private $db;  // 'mysql' (mysqli) or 'sqlite' (SQLite3 class). Set in sql_database_connect, so we
		// know which commands to use. 

  // Public things that you might need to access

  public $errstr; 	// Holder for error string
  public $numrows; 	// Number of rows returned in the query

  // Just in case someone REALLY wants to work around all the sanity checks here, these
  // two variables are public, so you can use them if you REALLY must.
  public $dbtype;
  public $dbhandle; 

  function __construct($AGI=null) { 
	// This gets called when 'new AGIDB(..)' is run.

	if (!class_exists('AGI')) {
		// Running from the command line.. Hardcode everything, don't
		// use AGI
		$this->dbtype = 'sqlite3';
		$this->dbfile = '/var/lib/asterisk/issabelpbx.db';
		$this->dbhost = 'localhost';
		$this->dbuser = 'asterisk';
		$this->dbpass = 'asterisk';
		$this->dbname = 'asterisk';
		$this->agi = null;
	} else {
		$this->agi = $AGI; // Grab a copy of the AGI class.
		// Load up the variables we'll need later.
		$this->dbtype = $this->get_var("AMPDBENGINE");
		$this->dbhost = $this->get_var("AMPDBHOST");
		$this->dbuser = $this->get_var("AMPDBUSER");
		$this->dbpass = issabelpbx_amportal_setting("AMPDBPASS");
		$this->dbfile = $this->get_var("AMPDBFILE");
		$this->dbname = $this->get_var("AMPDBNAME");
	}
	// Don't connect to the database on startup, as you want the AGI
	// to be up and running as fast as possible. Connect on the first
	// SQL command.
	$this->dbhandle = null;
  }

  function sql_database_connect() {
	// Connect to 'the database' - whatever it may be. Return a handle to use.

  	// Determine DB type
	if ($this->dbtype == 'mysql') {
		// mysqli throws by default since PHP 8.1; keep the legacy return-code flow
		mysqli_report(MYSQLI_REPORT_OFF);
		$dbhandle = @mysqli_connect($this->dbhost, $this->dbuser, $this->dbpass);
		if (!$dbhandle) {
			$this->errstr = 'SEVERE: AGI could not connect to MySQL Database. '.mysqli_connect_error();
			$this->debug($this->errstr, 1);
			return null;
		}
		$this->debug("Connected to MySQL database OK.", 4);
		$selected = mysqli_select_db($dbhandle, $this->dbname);
		if (!$selected) {
			$this->errstr = 'SEVERE: AGI could not select MySQL Database "'.$this->dbname.'" - '.mysqli_error($dbhandle);
			$this->debug($this->errstr, 1);
			return null;
		}
		$this->debug("Selected database OK.", 4);
		$this->errstr = null;
		$this->db = "mysql";
		return $dbhandle;
	} elseif ($this->dbtype == 'sqlite3') {
		// Database is SQLite. It's preferrable to use the inbuilt PHP5 sqlite3 class, so
		// check if that exist first. Requires PHP 5.3.0
		if (class_exists('SQLite3')) {
			$dbhandle = new SQLite3($this->dbfile, SQLITE3_OPEN_READWRITE);
			if (!$dbhandle) {
				$this->errstr = 'SEVERE: AGI could not connect to (native) SQLite Database "'.
					$this->dbfile.'"';
				$this->debug($this->errstr, 1);
				return null;
			}
			$this->debug("Connected to SQLite database OK (native sqlite).", 4);
			$this->errstr = null;
			$this->db = "sqlite";
			return $dbhandle;
		}
		$this->errstr = 'SEVERE: the SQLite3 PHP class is not available';
		$this->debug($this->errstr, 1);
		return null;
	} else {
		$this->errstr = 'SEVERE: Unknown database type: "'.$this->dbtype.'"';
		$this->debug($this->errstr, 1);
		return null;
	}
  }

  function sql($command, $type = "BLANK", $override=false) {

	$this->debug("Running SQL Command $command", 4);
	// Ensure we're connected to the database.
	if ($this->dbhandle == null) {
		if (!$this->dbhandle = $this->sql_database_connect()) {
			$this->debug('SEVERE: Unable to connect to database.', 1);
			return false;
		}
	}

	// Check for non-portable stuff. 
	if ($override != true) {
		$result = $this->sql_check($command);
		// sql_check returns a sanitized SQL command, or false if error.
		if ($result == false) {
			return false;
		}
	} else {
		$result = $command;
	}

	// Check the TYPE
	switch ($type) {
		case "BLANK":
			$this->debug("WARNING: Please provide the type of the query for SQL command '$result'. Defaulting to BOTH", 2);
			$type = "BOTH";
			break;
		case "ASSOC":
		case "NUM":
		case "BOTH":
		case "NONE":
			break;
		default:
			$this->errstr = "SEVERE: Uknown Query type '$type' for query '$result'";
			$this->debug($this->errstr, 1);
			return false;
	}

	// Actually do the SQL

	$sqlresult = null;

	switch ($this->db) {
		case "mysql":
			$res = mysqli_query($this->dbhandle, $result);
			if (!$res) {
				$this->errstr = "MySQL Error: ".mysqli_error($this->dbhandle)." with query $result";
				$this->debug($this->errstr, 1);
				return false;
			}
			// Statements without a result set (INSERT, UPDATE, ...)
			if ($res === true) {
				$this->numrows = 0;
				return true;
			}
			// Loop through the returned result set, loading it into the array to return
			// to the caller.
			$this->numrows = mysqli_num_rows($res);
			// Return the correct type.
			if ($type == "NONE") {
				mysqli_free_result($res);
				return true;
			}
			if ($type == "NUM") {
				$mode = MYSQLI_NUM;
			} elseif ($type == "ASSOC") {
				$mode = MYSQLI_ASSOC;
			} else {
				$mode = MYSQLI_BOTH;
			}
			// Like the former mysql_* loop, the result ends with one false entry
			// (callers count rows as count($result) - 1).
			for ($i = 0; $i <= $this->numrows; $i++) {
				$row = mysqli_fetch_array($res, $mode);
				$sqlresult[$i] = ($row === null) ? false : $row;
			}
			mysqli_free_result($res);
			return $sqlresult;
		case "sqlite":
			$res = $this->dbhandle->query($result);
			if (!$res) {
				$this->errstr = "SQLite3 Error: '".$this->dbhandle->lastErrorMsg()."' with query '$result'";
				$this->debug($this->errstr, 1);
				return false;
			}
			// Loop through the returned result set, loading it into the array to return
			// to the caller.
			// Return the correct type.
			if ($type == "NONE") {
				return true;
			}
			$i = 0;
			if ($type == "NUM") {
				while ($sqlresult[$i++] = $res->fetchArray(SQLITE3_NUM));
			} elseif ($type == "ASSOC") {
				while ($sqlresult[$i++] = $res->fetchArray(SQLITE3_ASSOC));
			} else {
				while ($sqlresult[$i++] = $res->fetchArray(SQLITE3_BOTH));
			}
			$res->finalize();
			$this->numrows = $i;
			return $sqlresult;
		default:
			$this->debug("SEVERE: Database type '".$this->db."' NOT SUPPORTED (sql)", 0);
			return false;
	}
  }

  function rename_table($from, $to) {
	switch ($this->db) {
		case "mysql":
		case "sqlite":
		case "sqlite3":
			$this->sql("DROP TABLE `$to`", "NONE", true);
			$sql = "ALTER TABLE `$from` RENAME TO `$to`";
			if(!$res = $this->sql($sql, "NONE", true)) {
				print "Error in sql `$sql` - ".$this->errstr."\n";
				return false;
			} else {
				return true;
			}
		default:
			$this->debug("SEVERE: Database type '".$this->db."' NOT SUPPORTED (rename_table)", 0);
			return false;
	}
  }

  function add_col($tablename, $colname, $type) {
	switch ($this->db) {
		case "mysql":
		case "sqlite":
		case "sqlite3":
			return $this->sql("ALTER TABLE `$tablename` ADD COLUMN `$colname`", "NONE", true);
		default:
			$this->debug("SEVERE: Database type '".$this->db."' NOT SUPPORTED (add_col)", 0);
			return false;
	}
  }

  function drop_col($tablename, $colname) {

	// Ensure we're connected to the database.
	if ($this->dbhandle == null) {
		if (!$this->dbhandle = $this->sql_database_connect()) {
			$this->debug('SEVERE: Unable to connect to database.', 1);
			return false;
		}
	}

	switch ($this->db) {
		case "mysql":
			return $this->sql("ALTER TABLE `$tablename` DROP COLUMN `$colname`");
		case "sqlite":
		case "sqlite3":
		// As SQLite doesn't support much in the way of 'alter table', we need to do some fiddling.
		// We need to rename the table, create a new one without the col that they want deleted,
		// copy everything from the old table, then delete the old table.
		// We use the magic 'sqlite_master' table to get the information about the table.
		// Note we CAN'T use $this->sql (aka, sqlite3_exec) because it segvs when using the
		// sqlite_master table. I don't know enough about sqlite to be able to fix it. This 
		// works though.

			// We're using the SQLite3 class, which works normally.
			$res = $this->sql("select `tbl_name`,`sql` from `sqlite_master` where `tbl_name`='$tablename'"
				, "ASSOC", true);
			$sqlarr = $res[0];

			$sqlCreate = $sqlarr['sql'];
			// This deletes any line that starts with any number of space characters
			// (^\s+), then has a back tick (`), the name ($colname), another tick
			// (`) and anything else (.+) until the end of the line ($) including the
			// new line character (\n), and it needs to be multiline aware (m)
			$sqlStripped = preg_replace("/^\s+`$colname`.+$\n/m", "", $sqlCreate);
			if ($sqlStripped == $sqlCreate) {
				// Nothing to remove.
				$this->debug("Column $colname doesn't exist in table $tablename", 4);
				return true;
			}

			// Rename table
			$this->rename_table($tablename, "{$tablename}_temp");

			// Create new table without $colname
			if (!$this->sql($sqlStripped, "NONE", true)) {
				$this->debug("SQL Command Failed: $sqlStripped\n".$this->errstr."\n");
			}

			// Split the CREATE command into col names and types
			preg_match_all('/\n\s+(`.+`)\s(.+)/', $sqlStripped, $arrNewTableInfo);

			// Join the table names back together, so we can use them in the query
			// below.
			$strAllCols = implode(",", $arrNewTableInfo[1]);

			// Copy everything from the old table to the new
			$sql = "INSERT INTO `$tablename` SELECT $strAllCols FROM {$tablename}_temp";
			if (!$this->sql($sql, "NONE", true)) {
				$this->debug("SQL Command Failed: $sqlStripped\n".$this->errstr."\n");
			}

			// Delete the old table
			$sql = "DROP TABLE {$tablename}_temp";
			if (!$this->sql($sql, "NONE", true)) {
				$this->debug("SQL Command Failed: $sql\n".$this->errstr."\n");
			}
			break;
		default:
			$this->debug("SEVERE: Database type '".$this->db."' NOT SUPPORTED (drop_col)", 0);
			return false;
	}
  }


  function alter_col($tablename, $colname, $type) {

	// Ensure we're connected to the database.
	if ($this->dbhandle == null) {
		if (!$this->dbhandle = $this->sql_database_connect()) {
			$this->debug('SEVERE: Unable to connect to database.', 1);
			return false;
		}
	}

	switch ($this->db) {
		case "mysql":
			return $this->sql("ALTER TABLE `$tablename` CHANGE `$colname` `$colname` $type");
		case "sqlite":
		case "sqlite3":
		// As per remove_col - SQLite doesn't support ALTER TABLE properly. We have to work 
		// around it's limitations.
			// We're using the SQLite3 class, which works normally.
			$res = $this->sql("select `tbl_name`,`sql` from `sqlite_master` where `tbl_name`='$tablename'"
				, "ASSOC", true);
			$sqlarr = $res[0];

			$sqlCreate = $sqlarr['sql'];

			// Extract the col types for all the cols in the $sqlCreate string
			preg_match_all('/\n\s+`(.+)`\s(.+)[,?$]/', $sqlCreate, $arrNewTableInfo);

			// Which loads the col NAMES into $arr[1] and col TYPES into $arr[2]
			// For ease of use, we'll just make it assocative. 
			$i = 0;
			foreach ($arrNewTableInfo[1] as $name) {
				$arrAssocTypes[$name] = $arrNewTableInfo[2][$i++];
			}

			// and NOW we know what the types are for each name.  Lets make sure
			// that the col you want to change actually exists.
			if (!isset($arrAssocTypes[$colname])) {
				$this->debug("SQL Error - Tried to change col $colname, but it doesn't exist", 2);
				print_r($arrAssocTypes);
				return false;
			}

			// Now we need to replace the type of the col in $sqlCreate with the correct one.
			$strOld = "`$colname` ".$arrAssocTypes[$colname];
			$strNew = "`$colname` ".$type;
			$sqlNewCreate = str_replace($strOld, $strNew, $sqlCreate);

			// Right. So we've got the new table definition in $sqlNewCreate, now all we need
			// to do is move the old table out of the way, create the new table, and copy 
			// everything across.
			$this->rename_table($tablename, "{$tablename}_temp");
			$this->sql($sqlNewCreate, "NONE", true);

			// Create the list of cols to use on the import.
			$strAllCols = implode(",", $arrNewTableInfo[1]);

			// Copy everything from the old table to the new
			$sql = "INSERT INTO `$tablename` SELECT $strAllCols FROM {$tablename}_temp";
			if (!$this->sql($sql, "NONE", true)) {
				$this->debug("SQL Command Failed: $sql\n".$this->errstr."\n");
			}
			break;
		default:
			$this->debug("SEVERE: Database type '".$this->db."' NOT SUPPORTED (escape)", 0);
			return false;
	}
  }

			
	
  function get_var($value) {
        $r = $this->agi->get_variable( $value );

        if ($r['result'] == 1) {
                $result = $r['data'];
                return $result;
        }
        return '';
  }

  function sql_check($sql) {
	// Anything starting with ALTER is right out. 
	if (preg_match('/^ALTER/', $sql)) {
		$this->debug("SEVERE PROGRAMMING ERROR: Do not use ALTER in SQL Queries. ".
			"Use SQL Class functions. ABORTING.", 0);
		exit;
	}
	// Make sure that at least one pair of backticks has been found.
	if (!preg_match('/\`.+\`/', $sql)) {
		$this->debug("SEVERE PROGRAMMING ERROR: For portability, COLUMNS must be ".
			"surrounded by BACK TICKS (`), yet none were found. Continuing.", 0);
	}
	if (!preg_match('/\'.+\'/', $sql)) {
		$this->debug("SEVERE PROGRAMMING ERROR: For portability, FIELDS must be ".
			"surrounded by SINGLE QUOTES ('), yet none were found. Continuing.", 0);
	}
	return $sql;
  }

  // Escape magic characters that are important to databases
  function escape($str) {

	// Ensure we're connected to the database.
	if ($this->dbhandle == null) {
		if (!$this->dbhandle = $this->sql_database_connect()) {
			$this->debug('SEVERE: Unable to connect to database.', 1);
			return false;
		}
	}

	switch ($this->db) {
		case "mysql":
			return mysqli_real_escape_string($this->dbhandle, $str);
		case "sqlite":
		case "sqlite3":
			// SQLite only needs to care about single ticks - "'". Escape
			// that with another tick.
			return str_replace("'", "''", $str);
		default:
			$this->debug("SEVERE: Database type '".$this->db."' NOT SUPPORTED (escape)", 0);
			return false;
	}
  }
	
  function debug($string, $level=3) {
	if (class_exists('AGI')) {
        	$this->agi->verbose($string, $level);
	} else {
		print "$string\n";
	}
  }

		

}

?>
