#!/usr/bin/env php
<?php
$restrict_mods						= array('backup' => true, 'core' => true);
$bootstrap_settings['cdrdb']		= true;
$bootstrap_settings['issabelpbx_auth']	= false;
if (!@include_once(getenv('ISSABELPBX_CONF') ? getenv('ISSABELPBX_CONF') : '/etc/issabelpbx.conf')) {
	include_once('/etc/asterisk/issabelpbx.conf');
}

//asegura que el módulo de backup esté disponible antes de continuar
$mod_info = module_getinfo('backup', MODULE_STATUS_ENABLED);

if (!isset($mod_info['backup'])) {
	echo __('Backup module not found or is disabled. Aborting!' . PHP_EOL);
	exit(1);
}
/**
 * OPCIONES
 * opts - si hay opts, ejecuta el backup a partir de ellas, devolviendo el archivo al terminar
 * id - si hay un id, ejecuta un backup "regular" usando el id para las opciones
 *    y obteniendo el resto de los datos de la base de datos
 * astdb - herramientas para manejar la astdb
 */

$getopt = (function_exists('_getopt') ? '_' : '') . 'getopt';
$vars = $getopt($short = '', $long = array('opts::', 'id::', 'astdb::', 'data::'));

$issabelpbx_conf =& issabelpbx_conf::create();
$lang = $issabelpbx_conf->get_conf_setting('LANGUAGE');
$module = 'backup';
if($lang!='') {
    T_setlocale(LC_MESSAGES,  $lang);
    //putenv("LANGUAGE=".$lang);
    $result_textdomain = modgettext::textdomain($module);
}

//si se pasó la opción id
if (isset($vars['id']) && $vars['id']) {
	//bu = configuración del backup
	//s = servidores
	//b = objeto de backup
	if ($bu = backup_get_backup($vars['id'])) {
		//no ejecutar si no se encontraron servidores de almacenamiento
		if (!isset($bu['storage_servers']) || count($bu['storage_servers']) < 1) {
			backup_log(__('No storage servers found! Aborting.'));
			exit();
		}
		$s = backup_get_server('all_detailed');
		$b = new Backup($bu, $s);
		backup_log(__('Initializing Backup') . ' ' .$vars['id']);
		backup_clear_log();
		$b->init();
		if ($b->b['bu_server'] == "0") {
			//obtiene un lock para evitar que los backups se ejecuten de forma concurrente
			while (!$b->acquire_lock()) {
				backup_log(__('waiting for lock...'));
				sleep(10);
			}
			backup_log(__('Backup Lock acquired!'));

			backup_log(__('Running pre-backup hooks...'));
			$b->run_hooks('pre-backup');

			backup_log(__('Adding items...'));
			$b->add_items();

			backup_log(__('Building manifest...'));
			$b->build_manifest();
			$b->save_manifest('local');
			$b->save_manifest('db');

			backup_log(__('Creating backup...'));
			$b->create_backup_file();
		} else {//ejecuta el backup de forma remota
			$opts = array(
					'bu'	=> $bu,
					's'		=> $s,
					'b'		=> $b
			);

			//no ejecutar si no hay elementos para respaldar
			if (!$opts['bu']['items']) {
				backup_log(__('No items in backup set. Aborting.'));
				exit();
			}
			backup_log(__('Connecting to remote server...'));
			$cmd[] = ipbx_which('ssh');
			$cmd[] = '-o StrictHostKeyChecking=no -i';
			$cmd[] = escapeshellarg(backup___($s[$b->b['bu_server']]['key']));
			$cmd[] = '-p';
			$cmd[] = escapeshellarg($s[$b->b['bu_server']]['port']);
			$cmd[] = escapeshellarg(backup___($s[$b->b['bu_server']]['user']))
					. '\@'
					. escapeshellarg(backup___($s[$b->b['bu_server']]['host']));
			$cmd[] = '\'php -r "';
			$escape = '$bootstrap_settings["issabelpbx_auth"] = false;
				$bootstrap_settings["skip_astman"] = true;
				$restrict_mods = true;
				if (!@include_once(getenv("ISSABELPBX_CONF") ? getenv("ISSABELPBX_CONF") : "/etc/issabelpbx.conf")) {
					include_once("/etc/asterisk/issabelpbx.conf");
				}
				system($amp_conf["AMPBIN"] . "/backup.php --opts=' . base64_encode(serialize($opts)) . '");
				';
			$cmd[] = addcslashes(str_replace(array("\n", "\t"), '', $escape), '"$');
			$cmd[] = '"\'';
			$cmd[] = '> ' . escapeshellarg($b->b['_tmpfile']);
			//backup_log(implode(' ', $cmd));
			exec(implode(' ', $cmd), $ret, $status);
			if ($status !== 0) {
				backup_log(__('Something went wrong when connecting to remote server. Aborting!'));
				exit($status);
			}
			unset($cmd);

			backup_log(__('Verifying received file...'));
			$cmd[] = ipbx_which('tar');
			$cmd[] = '-zxOf';
			$cmd[] = escapeshellarg($b->b['_tmpfile']);
			$cmd[] = '&> /dev/null';
			exec(implode(' ', $cmd), $ret, $status);
			unset($cmd);

			if ($status !== 0) {

				//lee las primeras 10 líneas del archivo
				//usa la forma "antigua" de leer un archivo, ya que
				//garantiza que no se cargue más de una línea a la vez
				$file = fopen($b->b['_tmpfile'], 'r');
				$linecount = 0;
				backup_log(__('File verification failed. '));
				backup_log(__('Here are the first few lines of the file '
				. 'as sent by the remote server:'));
				backup_log('');

				while(($line = fgets($file)) !== false && $linecount < 10) {
					backup_log(' > ' . $line);
					$linecount++;
				}

				exit(1);
			}

			backup_log(__('Processing received file...'));
			$b->b['manifest'] = backup_get_manifest_tarball($b->b['_tmpfile']);
			$b->save_manifest('db');
		}

		backup_log(__('Storing backup...'));
		$b->store_backup();

		backup_log(__('Running post-backup hooks...'));
		$b->run_hooks('post-backup');

		if ($b->b['bu_server'] == "0") { //¿backup local? Terminamos
			if ($b->b['error'] !== false) {
				backup_log(__('Backup completed with errors!'));
			} else {
				backup_log(__('Backup successfully completed!'));
			}
		} else {
			if ($b->b['restore']) {
				if (isset($b->b['manifest']['file_list'])) {
					foreach ($b->b['manifest']['file_list'] as $dir => $file) {
						$files[] = $dir;
					}
				}
				$restore['settings'] = true;
				if (isset($files)) {
					$restore['files'] = $files;
				}

				//comprueba si hay un cdr que restaurar
				if ($b->b['manifest']['fpbx_cdrdb'] != '') {
					$restore['cdr'] = true;
				}

				backup_log(__('Restoring backup...'));
				$cmd = escapeshellarg($amp_conf['AMPBIN'] . '/restore.php')
						. ' --restore=' . escapeshellarg($b->b['_tmpfile'])
						. ' --items=' . escapeshellarg(base64_encode(serialize($restore)));
				system($cmd);
			}

			backup_log(__('Running post-backup hooks...'));
			$b->run_hooks('post-backup');

			//deshabilita las troncales registradas si se solicitó
			if ($b->b['disabletrunks'] == 'true' && function_exists('core_trunks_disable')) {
				//deshabilita las troncales registradas
				core_trunks_disable('reg', true);
			}

			//aplica las configuraciones si se solicitó
			if ($b->b['applyconfigs'] == 'true') {
				do_reload(true);
			}

			if ($b->b['error'] !== false) {
				backup_log(__('Backup completed with errors!'));
			} else {
				backup_log(__('Backup successfully completed!'));
			}
		}

	} else { //backup inválido
		backup_log('backup id ' . $vars['id'] . ' not found!');
	}
	if(is_object($b) && method_exists($b,'emailCheck')){
		$b->emailCheck();
	}
//si se pasó la opción opts, usada para el backup remoto (warm spare)
} elseif(isset($vars['opts']) && $vars['opts']) {
	//r = opciones remotas
	if(!$r = unserialize(base64_decode($vars['opts']))) {
		echo 'invalid opts';
		exit(1);
	}
	$b = new Backup($r['bu'], $r['s']);
	$b->b['_ctime']		= $r['b']->b['_ctime'];
	$b->b['_file']		= $r['b']->b['_file'];
	$b->b['_dirname']	= $r['b']->b['_dirname'];
	backup_clear_log();
	$b->init();
	$b->run_hooks('pre-backup');
	$b->add_items();
	$b->build_manifest();
	$b->save_manifest('local');
	$b->create_backup_file(true);
	exit();
} elseif(isset($vars['astdb']) && $vars['astdb']) {
	switch ($vars['astdb']) {
		case 'dump':
			echo astdb_get(array('RG', 'BLKVM', 'FM', 'dundi'));
			break;
		case 'restore':
			if (is_file($vars['data'])) {
				$vars['data'] = file_get_contents($vars['data']);
			}
			astdb_put(unserialize($vars['data'], array('allowed_classes' => false)), array('RINGGROUP', 'BLKVM', 'FM', 'dundi'));
			break;
	}
} else {
	show_opts();
}

exit();

function show_opts() {
	$e[] = 'backup.php';
	$e[] = '';
	$e[] = 'options:';
	$e[] = "\t" . '--id=<id number> - a valid backup id';
	$e[] = "\t" . '--astdb=<restore|dump> - dump or restore the astdb';
	$e[] = "\t" . '--data=<data> a serilialized string of the astdb dumb to restore.';
	$e[] = "\t\t" . ' Can also point to a file contianing the serializes string';
	$e[] = '';
	$e[] = '';
	echo implode("\n", $e);
}
