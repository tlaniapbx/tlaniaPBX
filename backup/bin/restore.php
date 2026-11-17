#!/usr/bin/env php
<?php
$restrict_mods						= array('backup' => true, 'core' => true);
$bootstrap_settings['cdrdb']		= true;
$bootstrap_settings['issabelpbx_auth']	= false;
if (!@include_once(getenv('ISSABELPBX_CONF') ? getenv('ISSABELPBX_CONF') : '/etc/issabelpbx.conf')) {
	include_once('/etc/asterisk/issabelpbx.conf');
}


/**
 * OPTIONS
 * opts - if we have opts, run the backup from it, passing the file back when finisehed
 * id - if we have an id. If we do, just run a "regular" backup, using the id for options
 *    and pulling all other data from the database
 * astdb - tools for handeling the astdb
 */

$getopt = (function_exists('_getopt') ? '_' : '') . 'getopt';
$vars = $getopt($short = '', $long = array('restore::', 'items::', 'manifest::', 'allow-restore-hooks'));

//restore hooks are read from the manifest inside the tarball being restored,
//so they only run when explicitly allowed (see --allow-restore-hooks)
$allow_restore_hooks = isset($vars['allow-restore-hooks']);

$issabelpbx_conf =& issabelpbx_conf::create();
$lang = $issabelpbx_conf->get_conf_setting('LANGUAGE');
$module = 'backup';
if($lang!='') {
    T_setlocale(LC_MESSAGES,  $lang);
    //putenv("LANGUAGE=".$lang);
    $result_textdomain = modgettext::textdomain($module);
}

//do restore
if (isset($vars['restore'], $vars['items'])) {
	$items = unserialize(base64_decode($vars['items']), array('allowed_classes' => false));

    if (!$items || !is_array($items)) {
        backup_log(__('Nothing to restore!'));
        print_r($vars);
		exit();
	}
	
	backup_log(__('Initializing Restore...'));

	if (!file_exists($vars['restore'])) {
		backup_log(__('Backup file not found! Aborting.'));
		return false;
	}
	//TODO: should we use the manifest to ensure that all 
	//files exists before trying to restore them?
	$manifest = backup_get_manifest_tarball($vars['restore']);
	
	//run hooks
	//hooks come from the manifest inside the tarball being restored, so refuse
	//to execute them unless --allow-restore-hooks was passed
	if (isset($manifest['hooks']['pre_restore']) && $manifest['hooks']['pre_restore']) {
		if ($allow_restore_hooks) {
			backup_log(__('Running pre-restore scripts...'));
			exec($manifest['hooks']['pre_restore']);
		} else {
			backup_log(__('Refusing to run pre-restore hook stored in the backup file '
						. '(hooks embedded in a backup can run arbitrary commands). '
						. 'Run restore.php with --allow-restore-hooks to allow it.'));
		}
	}
	backup_log(__('Running pre-restore hooks, if any...'));
	mod_func_iterator('backup_pre_restore_hook', $manifest);
	
	if (isset($items['files']) && $items['files']) {
		backup_log(__('Restoring files...'));

		if (count($items['files']) > 500) {
			backup_log(__('A large number of files have been selected for restore. Please be '
						. 'patient - this process will take a while.'));
		}
		$cmd[] = ipbx_which('tar');
		$cmd[] = 'zxf';
		$cmd[] = escapeshellarg($vars['restore']);
		//switch to root so that files get put back where they belong
		//aslo, dont preseve access/modified times, as we may not always have the perms to do this
		//across the entire heirachy of a file we are restoring
		$cmd[] = '--atime-preserve -m -C /';
		$valid_paths = 0;
		foreach ($items['files'] as $f) {
			$path = backup_restore_item_path($f);
			if ($path === false) {
				backup_log(__('Skipping restore of invalid file path: ') . var_export($f, true));
				continue;
			}
			$cmd[] = escapeshellarg('./' . $path);
			$valid_paths++;
		}
		//never run tar with no member list: that would extract the whole tarball
		if ($valid_paths) {
			exec(implode(' ', $cmd));
			backup_log(__('File restore complete!'));
		} else {
			backup_log(__('No valid file paths to restore, skipping file restore.'));
		}
		unset($cmd);
	}
	unset($manifest['file_list']);
	//dbug('$manifest', $manifest);
	
	//restore cdr's if requested
	if (isset($items['cdr']) && $items['cdr'] == 'true') {
		backup_log(__('Restoring CDR\'s...'));
		$s = explode('-', $manifest['fpbx_cdrdb']);
		$file = $manifest['mysql'][$s[1]]['file'];
		$cdr_stat_time = time();//last time we sent status update
		$notifed_for = array();//precentages we sent status updates for

		 //create cdrdb handler
		// same DSN as bootstrap's $cdrdb (CDRDB* settings, AMPDB* fallback,
		// mysql -> mysqli, unix(socket) / [ipv6]:port / host:port hosts)
		$dsn = issabelpbx_cdrdb_dsn($amp_conf);
		$cdrdb = DB::connect($dsn);
		$path = $amp_conf['ASTSPOOLDIR'] . '/tmp/' . time() . '.sql';
		
		//get db
		$cmd[] = ipbx_which('tar');
		$cmd[] = 'zxOf';
		$cmd[] = escapeshellarg($vars['restore']);
		$cmd[] = escapeshellarg('./' . $file);
		$cmd[] = '>';
		$cmd[] = $path;

		exec(implode(' ', $cmd), $file);
		unset($cmd);
		
		backup_log(__('Getting CDR size...'));
		$cmd[] = ipbx_which('wc');
		$cmd[] = ' -l';
		$cmd[] = $path;

		exec(implode(' ', $cmd), $lines);
		unset($cmd);

		$lines = explode(' ', $lines[0]);
		$lines = $lines[0];
		
		$pretty_lines = number_format($lines);

		//TODO: should restore-to server should be configurable from the gui at restore time?
		$buffer = array();
		$file = fopen($path, 'r');
		$linecount = 0;
		while(($line = fgets($file)) !== false) {
			$line = trim($line);
			$linecount++;

			switch (true) {
				case ($line == ''):
				//clear the buffer every time we hit a blank line
					$flush = true;
					break;
				case (substr($line, -1) == ';'):
					//clear the buffer if the end of this line is the end of a statement
					$buffer[] = $line;
					$flush = true;
					break;
				default:
					$flush = false;
					$buffer[] = $line;
					break;
			}


			//if $flush is true, we need to flush the buffer
			if ($flush) {
				//dont spill the buffer if its emtpy
				if ($buffer) {
					$q = $cdrdb->query(implode("\n", $buffer));
					db_e($q);
					//dbug($cdrdb->last_query);
					//once commited, clear the buffer
					$buffer = array();
					//and reset php's timeout, as large cdr's can take quite some time
					set_time_limit(30);
				}
				$flush = false;
			}

			//update the user once every 5% or at least every 60 seconds
			//an empty dump has no lines - avoid DivisionByZeroError, report 0%
			$precent = $lines > 0 ? floor((1 - ($lines - $linecount) / $lines) * 100) : 0;
			$next_due = time() >= $cdr_stat_time + 60;
			if (
				$precent > 1
				&& $next_due
				&& ($precent % 5 === 0 
					&& !in_array($precent, $notifed_for)
					|| $next_due)
			) {
				backup_log(__('Processed ' . $precent
						. '% of CDR\'s (' 
						. number_format($linecount) 
						. '/' . $pretty_lines . ' lines)'));
				
				//reset status update time
				$cdr_stat_time = time();
				if ($precent % 5 === 0) {
					$notifed_for[] = $precent;
				}
			}
		}
		if (!in_array(100, $notifed_for)) {
			backup_log(__('Processed 100% of CDR\'s!'));
		}

		fclose($file);
		unlink($path);
		backup_log(__('CDR\'s restore complete'));
	}
	
	//restore settings
	if (isset($items['settings']) && $items['settings'] == 'true') {
		backup_log(__('Restoring settings...'));
		if ($manifest['fpbx_db'] != '') {
			$s = explode('-', $manifest['fpbx_db']);
			$file = $manifest['mysql'][$s[1]]['file'];
			$settings_stat_time = time();//last time we sent status update
			$notifed_for = array();//precentages we sent status updates for
			$path = $amp_conf['ASTSPOOLDIR'] . '/tmp/' . time() . '.sql';
		
			//get db
			$cmd[] = ipbx_which('tar');
			$cmd[] = 'zxOf';
			$cmd[] = escapeshellarg($vars['restore']);
			$cmd[] = escapeshellarg('./' . $file);
			$cmd[] = '>';
			$cmd[] = $path;
		
			exec(implode(' ', $cmd), $file);
			unset($cmd);
		
			backup_log(__('Getting Settings size...'));
			$cmd[] = ipbx_which('wc');
			$cmd[] = ' -l';
			$cmd[] = $path;
		
			exec(implode(' ', $cmd), $lines);
			unset($cmd);

			$lines = explode(' ', $lines[0]);
			$lines = $lines[0];

			$pretty_lines = number_format($lines);
			$buffer = array();
			$file = fopen($path, 'r');
			$linecount = 0;
		
			//TODO: should restore-to server should be configurable from the gui at restore time?
			while(($line = fgets($file)) !== false) {
				$line = trim($line);
				$linecount++;

				switch (true) {
					case ($line == ''):
					//clear the buffer every time we hit a blank line
						$flush = true;
						break;
					case (substr($line, -1) == ';'):
						//clear the buffer if the end of this line is the end of a statement
						$buffer[] = $line;
						$flush = true;
						break;
					default:
						$flush = false;
						$buffer[] = $line;
						break;
				}


				//if $flush is true, we need to flush the buffer
				if ($flush) {
					//dont spill the buffer if its emtpy
					if ($buffer) {
						$q = $db->query(implode("\n", $buffer));
						db_e($q);
						//dbug($db->last_query);
						//once commited, clear the buffer
						$buffer = array();
						//and reset php's timeout, as large queries can take quite some time
						set_time_limit(30);
					}
					$flush = false;
				}

				//update the user once every 5% or at least every 60 seconds
				//an empty dump has no lines - avoid DivisionByZeroError, report 0%
				$precent = $lines > 0 ? floor((1 - ($lines - $linecount) / $lines) * 100) : 0;
				$next_due = time() >= $settings_stat_time + 60;
				if (
					$precent > 1
					&& $next_due
					&& ($precent % 5 === 0 
						&& !in_array($precent, $notifed_for)
						|| $next_due)
				) {
					backup_log(__('Processed ' . $precent
							. '% of Settings\' (' 
							. number_format($linecount) 
							. '/' . $pretty_lines . ' lines)'));

					//reset status update time
					$settings_stat_time = time();
					if ($precent % 5 === 0) {
						$notifed_for[] = $precent;
					}
				}
			}
			if (!in_array(100, $notifed_for)) {
				backup_log(__('Processed 100% of Settings!'));
			}

			fclose($file);
			unlink($path);
		}
	
		//restore astdb
		if ($manifest['astdb'] != '') {
			backup_log(__('Restoring astDB...'));
			$cmd[] = ipbx_which('tar');
			$cmd[] = 'zxOf';
			$cmd[] = escapeshellarg($vars['restore']);
			$cmd[] = escapeshellarg('./' . $manifest['astdb']);
			exec(implode(' ', $cmd), $file);
			astdb_put(unserialize($file[0], array('allowed_classes' => false)), array('RINGGROUP', 'BLKVM', 'FM', 'dundi'));
			unset($cmd);
		}
		
		backup_log(__('Settings restore complete'));
	}
	//dbug($file);
	
	//run hooks
	//hooks come from the manifest inside the tarball being restored, so refuse
	//to execute them unless --allow-restore-hooks was passed
	if (isset($manifest['hooks']['post_restore']) && $manifest['hooks']['post_restore']) {
		if ($allow_restore_hooks) {
			backup_log(__('Running post restore script...'));
			exec($manifest['hooks']['post_restore']);
		} else {
			backup_log(__('Refusing to run post-restore hook stored in the backup file '
						. '(hooks embedded in a backup can run arbitrary commands). '
						. 'Run restore.php with --allow-restore-hooks to allow it.'));
		}
	}

	backup_log(__('Running post-restore hooks, if any...'));
	mod_func_iterator('backup_post_restore_hook', $manifest);
	
	//ensure that manager username and password are whatever we think they should be
	//the DB is authoritative, fetch whatever we have set there
	backup_log(__('Cleaning up...'));
	$issabelpbx_conf =& issabelpbx_conf::create();
	ipbx_ami_update($issabelpbx_conf->get_conf_setting('AMPMGRUSER', true), 
					$issabelpbx_conf->get_conf_setting('AMPMGRPASS', true));
	
	// Update AstDB
	core_users2astdb();
	core_devices2astdb();

	needreload();
	
	//delete backup file if it was a temp file
	if (dirname($vars['restore']) == $amp_conf['ASTSPOOLDIR'] . '/tmp/') {
		unlink($vars['restore']);
	}
	
	/* 
	 * cleanup stale backup files (older than one day)
	 * usually, backups will be deleted after a restore
	 * However, files that were downloaded from a remote server and
	 * the user aborted the restore should be cleaned up here
	 */
	$files = scandir($amp_conf['ASTSPOOLDIR'] . '/tmp/');
	foreach ($files as $file) {
		$f = explode('-', $file);
		if ($f[0] == 'backuptmp' && $f[2] < strtotime('yesterday')) {
			unlink($amp_conf['ASTSPOOLDIR'] . '/tmp/' . $file);
		}
	}
	
	backup_log(__('Restore complete!'));
	backup_log(__('Reloading...'));
	do_reload();
	backup_log(__('Done!'));
	exit();
//show manifest
} elseif(isset($vars['manifest'])) {
	print_r(backup_get_manifest_tarball($vars['manifest']));

//show options
} else {
	show_opts();
}

exit();

function show_opts() {
	$e[] = 'restore.php';
	$e[] = '';
	$e[] = 'options:';
	$e[] = "\t" . '--restore=</path/to/backup/file>. '
				. 'Add --opts=<base64 encodes, serialized, array of options>';
	$e[] = "\t" . '--manifest=</path/to/file>';
	$e[] = "\t" . '--allow-restore-hooks. Run pre/post-restore hooks embedded in the '
				. 'backup file being restored (disabled by default: those hooks can '
				. 'run arbitrary commands)';
	$e[] = '';
	$e[] = '';
	echo implode("\n", $e);
}

/*
 * validates one file path from the --items file list: it must be a relative
 * path inside the tarball, with no '.' or '..' segment (no directory
 * traversal), built from Unicode letters/digits and [ ._/@+()-] so real
 * MoH/recording names (Música/canción (1).wav) restore; shell
 * metacharacters and control characters are refused even though the tar
 * sink escapeshellarg()s the path. returns the clean relative path, or
 * false if the entry must not be restored
 */
function backup_restore_item_path($f) {
	if (!is_string($f) || !mb_check_encoding($f, 'UTF-8')) {
		return false;
	}

	//the tar command prefixes './' itself
	$f = trim($f, '/');

	$segments = explode('/', $f);
	if ($f === ''
		|| !preg_match('#^[\p{L}\p{N} ._/@+()-]+$#u', $f)
		|| in_array('.', $segments, true)
		|| in_array('..', $segments, true)
		|| in_array('', $segments, true)
	) {
		return false;
	}

	return $f;
}
