#!/usr/bin/env php
<?php
$restrict_mods						= array('backup' => true, 'core' => true);
$bootstrap_settings['cdrdb']		= true;
$bootstrap_settings['issabelpbx_auth']	= false;
if (!@include_once(getenv('ISSABELPBX_CONF') ? getenv('ISSABELPBX_CONF') : '/etc/issabelpbx.conf')) {
	include_once('/etc/asterisk/issabelpbx.conf');
}


/**
 * OPCIONES
 * opts - si hay opts, ejecuta el backup a partir de ellas, devolviendo el archivo al terminar
 * id - si hay un id, ejecuta un backup "regular" usando el id para las opciones
 *    y obteniendo el resto de los datos de la base de datos
 * astdb - herramientas para manejar la astdb
 */

$getopt = (function_exists('_getopt') ? '_' : '') . 'getopt';
$vars = $getopt($short = '', $long = array('restore::', 'items::', 'manifest::', 'allow-restore-hooks'));

//los hooks de restauración se leen del manifiesto dentro del tarball que se restaura,
//por lo que solo se ejecutan cuando se permite explícitamente (ver --allow-restore-hooks)
$allow_restore_hooks = isset($vars['allow-restore-hooks']);

$issabelpbx_conf =& issabelpbx_conf::create();
$lang = $issabelpbx_conf->get_conf_setting('LANGUAGE');
$module = 'backup';
if($lang!='') {
    T_setlocale(LC_MESSAGES,  $lang);
    //putenv("LANGUAGE=".$lang);
    $result_textdomain = modgettext::textdomain($module);
}

//realiza la restauración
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
	//TODO: ¿deberíamos usar el manifiesto para asegurar que todos los
	//archivos existen antes de intentar restaurarlos?
	$manifest = backup_get_manifest_tarball($vars['restore']);
	
	//ejecuta los hooks
	//los hooks vienen del manifiesto dentro del tarball que se restaura, así que se rechaza
	//ejecutarlos a menos que se pasara --allow-restore-hooks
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
		//cambia a root para que los archivos se restauren donde corresponde
		//además, no conserva los tiempos de acceso/modificación, ya que no siempre tendremos permisos para hacerlo
		//en toda la jerarquía del archivo que se restaura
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
		//nunca ejecutar tar sin lista de miembros: extraería todo el tarball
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
	
	//restaura los cdr si se solicitó
	if (isset($items['cdr']) && $items['cdr'] == 'true') {
		backup_log(__('Restoring CDR\'s...'));
		$s = explode('-', $manifest['fpbx_cdrdb']);
		$file = $manifest['mysql'][$s[1]]['file'];
		$cdr_stat_time = time();//última vez que se envió una actualización de estado
		$notifed_for = array();//porcentajes para los que se enviaron actualizaciones de estado

		 //crea el manejador de cdrdb
		// mismo DSN que el $cdrdb del bootstrap (ajustes CDRDB*, con AMPDB* como respaldo,
		// mysql -> mysqli, hosts unix(socket) / [ipv6]:puerto / host:puerto)
		$dsn = issabelpbx_cdrdb_dsn($amp_conf);
		$cdrdb = DB::connect($dsn);
		$path = $amp_conf['ASTSPOOLDIR'] . '/tmp/' . time() . '.sql';
		
		//obtiene la db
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

		//TODO: ¿debería poder configurarse desde la gui, al restaurar, el servidor al que se restaura?
		$buffer = array();
		$file = fopen($path, 'r');
		$linecount = 0;
		while(($line = fgets($file)) !== false) {
			$line = trim($line);
			$linecount++;

			switch (true) {
				case ($line == ''):
				//vacía el buffer cada vez que se llega a una línea en blanco
					$flush = true;
					break;
				case (substr($line, -1) == ';'):
					//vacía el buffer si el final de esta línea es el final de una sentencia
					$buffer[] = $line;
					$flush = true;
					break;
				default:
					$flush = false;
					$buffer[] = $line;
					break;
			}


			//si $flush es true, hay que vaciar el buffer
			if ($flush) {
				//no vacía el buffer si está vacío
				if ($buffer) {
					$q = $cdrdb->query(implode("\n", $buffer));
					db_e($q);
					//dbug($cdrdb->last_query);
					//una vez confirmado (commit), vacía el buffer
					$buffer = array();
					//y reinicia el timeout de php, ya que los cdr grandes pueden tardar bastante
					set_time_limit(30);
				}
				$flush = false;
			}

			//avisa al usuario cada 5% o al menos cada 60 segundos
			//un volcado vacío no tiene líneas: evita DivisionByZeroError e informa 0%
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
				
				//reinicia el tiempo de actualización de estado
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
	
	//restaura las configuraciones
	if (isset($items['settings']) && $items['settings'] == 'true') {
		backup_log(__('Restoring settings...'));
		if ($manifest['fpbx_db'] != '') {
			$s = explode('-', $manifest['fpbx_db']);
			$file = $manifest['mysql'][$s[1]]['file'];
			$settings_stat_time = time();//última vez que se envió una actualización de estado
			$notifed_for = array();//porcentajes para los que se enviaron actualizaciones de estado
			$path = $amp_conf['ASTSPOOLDIR'] . '/tmp/' . time() . '.sql';
		
			//obtiene la db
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
		
			//TODO: ¿debería poder configurarse desde la gui, al restaurar, el servidor al que se restaura?
			while(($line = fgets($file)) !== false) {
				$line = trim($line);
				$linecount++;

				switch (true) {
					case ($line == ''):
					//vacía el buffer cada vez que se llega a una línea en blanco
						$flush = true;
						break;
					case (substr($line, -1) == ';'):
						//vacía el buffer si el final de esta línea es el final de una sentencia
						$buffer[] = $line;
						$flush = true;
						break;
					default:
						$flush = false;
						$buffer[] = $line;
						break;
				}


				//si $flush es true, hay que vaciar el buffer
				if ($flush) {
					//no vacía el buffer si está vacío
					if ($buffer) {
						$q = $db->query(implode("\n", $buffer));
						db_e($q);
						//dbug($db->last_query);
						//una vez confirmado (commit), vacía el buffer
						$buffer = array();
						//y reinicia el timeout de php, ya que las consultas grandes pueden tardar bastante
						set_time_limit(30);
					}
					$flush = false;
				}

				//avisa al usuario cada 5% o al menos cada 60 segundos
				//un volcado vacío no tiene líneas: evita DivisionByZeroError e informa 0%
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

					//reinicia el tiempo de actualización de estado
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
	
		//restaura la astdb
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
	
	//ejecuta los hooks
	//los hooks vienen del manifiesto dentro del tarball que se restaura, así que se rechaza
	//ejecutarlos a menos que se pasara --allow-restore-hooks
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
	
	//asegura que el usuario y la contraseña del manager sean los que esperamos
	//la DB es la fuente de verdad: toma lo que esté configurado allí
	backup_log(__('Cleaning up...'));
	$issabelpbx_conf =& issabelpbx_conf::create();
	ipbx_ami_update($issabelpbx_conf->get_conf_setting('AMPMGRUSER', true), 
					$issabelpbx_conf->get_conf_setting('AMPMGRPASS', true));
	
	// Actualiza la AstDB
	core_users2astdb();
	core_devices2astdb();

	needreload();
	
	//elimina el archivo de backup si era un archivo temporal
	if (dirname($vars['restore']) == $amp_conf['ASTSPOOLDIR'] . '/tmp/') {
		unlink($vars['restore']);
	}
	
	/* 
	 * limpia los archivos de backup obsoletos (de más de un día)
	 * normalmente los backups se eliminan tras una restauración
	 * sin embargo, los archivos descargados de un servidor remoto cuando
	 * el usuario abortó la restauración deben limpiarse aquí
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
//muestra el manifiesto
} elseif(isset($vars['manifest'])) {
	print_r(backup_get_manifest_tarball($vars['manifest']));

//muestra las opciones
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
 * valida una ruta de archivo de la lista de archivos --items: debe ser una ruta relativa
 * dentro del tarball, sin segmentos '.' ni '..' (sin recorrido de
 * directorios), formada por letras/dígitos Unicode y [ ._/@+()-] para que los nombres reales de
 * MoH/grabaciones (Música/canción (1).wav) se restauren; los
 * metacaracteres de shell y los caracteres de control se rechazan aunque el
 * punto de ejecución de tar aplique escapeshellarg() a la ruta. devuelve la ruta relativa limpia, o
 * false si la entrada no debe restaurarse
 */
function backup_restore_item_path($f) {
	if (!is_string($f) || !mb_check_encoding($f, 'UTF-8')) {
		return false;
	}

	//el comando tar antepone './' por sí mismo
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
