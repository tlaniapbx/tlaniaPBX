<?php
/*
 * devuelve un objeto json de un directorio en un formato compatible con jstree
 *
 */
function backup_jstree_list_dir($id, $path = '') {

	//sanea la ruta
	$path = trim($path, '/');
	$path = str_replace(array('..', ':'), '', trim($path, '/'));
	//el entrecomillado para el shell se aplica en el punto de ejecución de abajo (escapeshellarg)

	$ret = array();

	$s = backup_get_server($id);
	if(!$s) {
		$ret[] = array('data' => __('error/not found!'));
	}

	switch ($s['type']) {
		case 'local':
			$s['path'] = backup___($s['path']);
			$dir = scandir($s['path'] . '/' . $path);
			foreach ($dir as $file) {

				//¡fuera los puntos!
				if (in_array($file, array('.', '..'))) {
					continue;
				}

				//si este archivo es un directorio, lo hace expandible
				if (is_dir($s['path'] . '/' . $path . '/' . $file)) {
					$ret[] = array(
								'attr'	=> array('data-path' => $path . '/' . $file),
								'data'	=> $file,
								'state'	=> 'closed'
								);
				} else {
					if (substr($file, -7) == '.tar.gz' || substr($file, -4) == '.tgz') {
						$ret[] = array(
									'attr' => array(
												'data-manifest'	=>
													json_encode(backup_get_manifest_db($file)),
												'data-path'		=> $path . '/' . $file,

												),
									'data' => array(
												'title' => $file,
												'icon'	=> 'noicon'
									)
									);
					}
				}
			}
			break;
		case 'ftp':
			//sustituye las variables si es necesario
			$s['host'] = backup___($s['host']);
			$s['port'] = backup___($s['port']);
			$s['user'] = backup___($s['user']);
			$s['password'] = backup___($s['password']);
			$s['path'] = backup___($s['path']);
			$path = trim($path, '/') . '/';
			$ftp = ftp_connect($s['host'], $s['port']);
			if (ftp_login($ftp, $s['user'], $s['password'])) {
				ftp_pasv($ftp, ($s['transfer'] == 'passive'));
				ftp_chdir($ftp, $s['path'] . '/' . $path);
				$ls = ftp_nlist($ftp,  '');
				$dir = ftp_rawlist($ftp, '-d1 */');
				foreach ($ls as $file) {
					//determina si es un directorio o no, en lugar de usar rawlist
					if (@ftp_chdir($ftp, '/'.$s['path'].'/'.$file)) {
						$ret[] = array(
									'attr'	=> array('data-path' => $path . '/' . $file),
									'data'	=> $file,
									'state'	=> 'closed'
									);
					} else {
						if (substr($file, -7) == '.tar.gz' || substr($file, -4) == '.tgz') {
							$ret[] = array(
										'attr' => array(
													'data-manifest' => json_encode(backup_get_manifest_db($file)),
													'data-path' => $path . '/' . $file
													),
										'data' => $file
										);
						}
					}
				}
				//dbug('ftp ls', $ls);
				//dbug('ftp dir ' . $s['path'] . '/' . $path, $dir);
				//libera el manejador
				ftp_close($ftp);
			} else {
				$ret[] = array('data' => __('FTP Connection error!'));
				dbug('ftp connect error');
			}
			break;
		case 'ssh':
			$s['path'] = backup___($s['path']);
			$s['user'] = backup___($s['user']);
			$s['host'] = backup___($s['host']);
			$remote = 'cd ' . escapeshellarg($s['path'] . '/' . $path)
					. ' && { find * -maxdepth 0 -type f -exec echo f:"{}" \\; ;'
					. ' find * -maxdepth 0 -type d -exec echo d:"{}" \\; ; }';
			exec(backup_ssh_command($s['key'], $s['user'], $s['host'], $s['port'], $remote), $ls);
			foreach ($ls as $file) {
				$f = explode(':', $file);
				if ($f[0] == 'd') {
					$ret[] = array(
								'attr'	=> array('data-path' => $path . '/' . $f[1]),
								'data'	=> $f[1],
								'state'	=> 'closed'
								);
				} elseif ($f[0] == 'f') {
					if (substr($f[1], -7) == '.tar.gz' || substr($f[1], -4) == '.tgz') {
						$ret[] = array(
									'attr' => array(
												'data-manifest' => json_encode(backup_get_manifest_db($f[1])),
												'data-path' => $path . '/' . $f[1]
												),
									'data' => $f[1]
									);
					}
				}
			}
			break;
	}

	return $ret;
}

/*
 * obtiene un manifiesto de la db
 * Nota: los manifiestos en caché en la db tienen información limitada
 * para un manifiesto completo y actualizado, extráigalo del tarball
 */
function backup_get_manifest_db($bu) {
	global $db;
	if (substr($bu, -4) == '.tgz') {
		$bu = substr($bu, 0, -4);
	}

	$sql = 'SELECT manifest from backup_cache WHERE id = ?';
	$ret = $db->getOne($sql, $bu);
	if ($db->IsError($ret)){
		die_issabelpbx($ret->getDebugInfo());
	}

	if ($ret) {
		return unserialize($ret);
	} else {
		return __('manifest not found');
	}

}

/*
 * extrae un manifiesto de un tarball
 */
function backup_get_manifest_tarball($bu) {
	$cmd[] = ipbx_which('tar');
	$cmd[] = 'zxOf ' . escapeshellarg($bu);
	$cmd[] = './manifest';
	$cmd[] = '2> /dev/null';
	exec(implode(' ', $cmd), $manifest, $ret);
	if ($ret === 0) {
		return unserialize($manifest[0]);
	} else {
		return false;
	}
}

/*
 * devuelve una lista html no ordenada de archivos en formato jstree
 */
function backup_jstree_ul_backup_files($files, $path = '') {
	$ret = '';
	$ret .= '<ul>';
	foreach ($files as $dir => $f) {
		if (is_array($f)) {
			$ret .= '<li'
					. ' data-path="' . $path . '/' . $dir . '"'
					//. ' data-name="' . $dir . '"'
					//. ' data-node-type="branch"'
					.' >';
			$ret .= '<a href="#">' . $dir . '</a>';
			$ret .= $dir;
			$ret .= backup_jstree_list_backup_files($f, $path . '/' . $dir);
		} else {
			$ret .= '<li'
					. ' data-path="' . $path . '/' . $f . '"'
					//. ' data-name="' . $f . '"'
					//. ' data-node-type="leaf"'
					.' >';
			$ret .= '<a href="#">' . $f . '</a>';
		}
		$ret .= '</li>'."\n";
	}
	$ret .= '</ul>';
	//dbug('ret', $ret);
	return $ret;
}

/*
 * devuelve un objeto json de archivos en formato jstree
 */
function backup_jstree_json_backup_files($files, $path = '') {
	$ret = array();
	foreach ($files as $dir => $f) {
		if (is_array($f)) {
			$ret[] = array(
						'attr'	=> array('data-path' => $path . '/' . $dir),
						'data'	=> $dir,
						'state'	=> 'closed',
						'children' => array(backup_jstree_json_backup_files($f, $path . '/' . $dir))
						);
		} else {
			$ret[] = array(
						'attr'	=> array('data-path' => $path . '/' . $f),
						'data'	=> array('title' => $f, 'icon' => 'noicon'),
						//'state'	=> 'closed'
						);
 		}

	}

	return $ret;
}

/**
 * asegura que el archivo de backup sea local; lo descarga y lo hace local si es necesario
 */
function backup_restore_locate_file($id, $path) {
	global $amp_conf;
	$path = trim($path, '/');
	$path = str_replace(array('..', ':'), '', trim($path, '/'));
	// cada punto de ejecución de shell de $path lo entrecomilla con escapeshellarg(); un
	// escapeshellcmd() adicional aquí convertiría sus barras invertidas en bytes literales del nombre

	$s = backup_get_server($id);
	if (!$s) {
		return array('error_msg' => __('Backup Server not found!'));
	}

	//dest es donde pondremos los archivos de backup traídos de otros servidores
	$dest = $amp_conf['ASTSPOOLDIR']
			. '/tmp/'
			. 'backuptmp-s' . $id .'-'
			. time() . '-'
			. basename($path);

	switch ($s['type']) {
		case 'local':
			$s['path'] = backup___($s['path']);
			$path = $s['path'] . '/' . $path;
			break;
		case 'ftp':
			//sustituye las variables si es necesario
			$s['host'] = backup___($s['host']);
			$s['port'] = backup___($s['port']);
			$s['user'] = backup___($s['user']);
			$s['password'] = backup___($s['password']);
			$s['path'] = backup___($s['path']);
			$ftp = ftp_connect($s['host'], $s['port']);
			if (ftp_login($ftp, $s['user'], $s['password'])) {
				ftp_pasv($ftp, ($s['transfer'] == 'passive'));
				if (ftp_get($ftp, $dest, $s['path'] . '/' . $path, FTP_BINARY)) {
					$path = $dest;
				} else {
					return array('error_msg' => __('Failed to retrieve file from server!'));
				}
				ftp_close($ftp);
			} else {
				dbug('ftp connect error');
			}
			break;
		case 'ssh':
			$s['path'] = backup___($s['path']);
			$s['user'] = backup___($s['user']);
			$s['host'] = backup___($s['host']);
			$cmd[] = ipbx_which('scp');
			$cmd[] = '-o StrictHostKeyChecking=no -i';
			$cmd[] = escapeshellarg($s['key']);
			$cmd[] = '-P ' . escapeshellarg($s['port']);
			$cmd[] = escapeshellarg($s['user']) . '\@' . escapeshellarg($s['host'])
					. ':' . escapeshellarg($s['path'] . '/' . $path);
			$cmd[] = escapeshellarg($dest);

			exec(implode(' ', $cmd), $foo, $ret);
			unset($cmd);
			if ($ret === 0) {
				$path = $dest;
			} 	else {
					return array('error_msg' => __('Failed to retrieve file from server!'));
				}
			break;
	}

	if (file_exists($path)) {
		return $path;
	} else {
		return array('error_msg' => __('File not found! ' . $path));
	}
}

/*
 * actualiza los backups legacy para que sean compatibles con la nueva forma de hacer las cosas
 */
function backup_migrate_legacy($bu) {
	global $amp_conf;
	$legacy_name = '';
	$name = pathinfo($bu, PATHINFO_BASENAME);
	if (substr($name, -7) != '.tar.gz' ) {
		return false;
	}

	//obtiene el nombre legacy según el directorio en el que se creó originalmente el backup legacy
	//esperamos ver algo como: /tmp/ampbackups.20110310.16.00.00/
	//en el tarball
	$cmd[] = ipbx_which('tar');
	$cmd[] = 'tf';
	$cmd[] = escapeshellarg($bu);
	exec(implode(' ', $cmd), $res);
	unset($cmd);

	foreach ($res as $r) {
		if (preg_match('/\/tmp\/ampbackups\.([\d]{8}(\.[\d]{2}){3})\//', $r, $legacy_name)) {
			if (isset($legacy_name[1])) {
				$legacy_name = $legacy_name[1];
				break;
			}
		}
	}
	if (!$legacy_name) {
		return false;
	}

	//crea el directorio donde se extraerá el tarball
	$dir = $amp_conf['ASTSPOOLDIR'] . '/tmp/' . $legacy_name;
	mkdir($dir, 0755, true);

	$cmd[] = ipbx_which('tar');
	$cmd[] = '-zxf';
	$cmd[] = escapeshellarg($bu);
	$cmd[] = ' -C ' . escapeshellarg($dir);
	exec(implode(' ', $cmd));
	unset($cmd);

	$dir2 = $dir . '/tmp/ampbackups.' . $legacy_name;

	//extrae los sub tarballs
	foreach (scandir($dir2) as $file) {
		if (substr($file, -7) == '.tar.gz') {
			$cmd[] = ipbx_which('tar');
			$cmd[] = '-zxf';
			$cmd[] = escapeshellarg($dir2 . '/' . $file);
			$cmd[] = ' -C ' . escapeshellarg($dir2);
			exec(implode(' ', $cmd));
			unset($cmd);

			unlink($dir2 . '/' . $file);
		}

	}

	//agrega los archivos al manifiesto
	$ret['file_list']	= scandirr($dir2);
	$ret['file_count']	= count($ret['file_list'], COUNT_RECURSIVE);
	$ret['fpbx_db']		= '';
	$ret['fpbx_cdrdb']	= '';

	//da formato a las db's y las agrega al manifiesto
	if (is_file($dir2 . '/astdb.dump')) {

		//renombra el archivo
		rename($dir2 . '/astdb.dump', $dir2 . '/astdb');

		//lo quita de file_list
		unset($ret['file_list'][array_search('astdb.dump', $ret['file_list'])]);

		//establece el manifiesto
		$ret['astdb'] = 'astdb';
	} elseif(is_file($dir2 . '/tmp/ampbackups.' . $legacy_name . '/astdb.dump')) {
		rename($dir2 . '/tmp/ampbackups.' . $legacy_name . '/astdb.dump', $dir2 . '/astdb');
		$ret['astdb'] = 'astdb';
	}

	//serializa la astdb
	if (!empty($ret['astdb'])) {
		$astdb = array();
		foreach(file($dir2 . '/astdb') as $line) {
			$line = explode('] [', trim($line, '[]/'));

			//descarta los valores inválidos
			if ($line[1] == '<bad value>') {
				continue;
			}

			//separa la clave
			list($family, $key) = explode('/', $line[0], 2);

			//agrega al arreglo de astdb
			$astdb[$family][$key] = trim(trim($line[1]), ']');
		}


		file_put_contents($dir2 . '/astdb', serialize($astdb));
	}

	//migra los archivos de mysql a un formato desde el que podamos restaurar
	$src = $dir2 . '/asterisk.sql';
	if (is_file($src)) {
		$dst = $dir2 . '/mysql-db.sql';

		unset($ret['file_list'][array_search('asterisk.sql', $ret['file_list'])]);//quita del manifiesto
		$ret['fpbx_db'] = 'mysql-db';
		$ret['mysql']['db'] = array('file' => 'mysql-db.sql');

		// quita los SET y comentarios que luego rompen las restauraciones con pear
		$cmd[] = ipbx_which('grep');
		$cmd[] = "-v '^\/\*\|^SET\|^--'";
		$cmd[] = escapeshellarg($src);
		$cmd[] = ' > ' .  escapeshellarg($dst);
		exec(implode(' ', $cmd), $file, $status);
		if ($status) {
			// El grep falló; si existe un archivo $dst lo elimina y, de cualquier modo, renombra $src
			issabelpbx_log(IPBX_LOG_ERROR,
				__("Failed converting asterisk.sql to proper format, renaming to mysql-db.sql in current state"));
			if (is_file($dst)) {
				unlink($dst);
			}
			rename($src,$dst);
		} else {
			unlink($src);
		}
		unset($cmd, $file);
	}

	$src = $dir2 . '/asteriskcdr.sql';
	if (is_file($src)) {
		$dst = $dir2 . '/mysql-cdr.sql';
		unset($ret['file_list'][array_search('asteriskcdr.sql', $ret['file_list'])]);//quita del manifiesto
		$ret['fpbx_cdrdb'] = 'mysql-cdr';
		$ret['mysql']['cdr'] = array('file' => 'mysql-cdr.sql');


		// quita los SET y comentarios que luego rompen las restauraciones con pear
		$cmd[] = ipbx_which('grep');
		$cmd[] = "-v '^\/\*\|^SET\|^--'";
		$cmd[] = escapeshellarg($src);
		$cmd[] = ' > ' .  escapeshellarg($dst);
		exec(implode(' ', $cmd), $file, $status);
		if ($status) {
			// El grep falló; si existe un archivo $dst lo elimina y, de cualquier modo, renombra $src
			issabelpbx_log(IPBX_LOG_ERROR, __("Failed converting asteriskcdr.sql to proper format, renaming to mysql-cdr.sql in current state"));
			if (is_file($dst)) {
				unlink($dst);
			}
			rename($src,$dst);
		} else {
			unlink($src);
		}
		unset($cmd, $file);
	}

	$ret['mysql_count']	= $ret['mysql'] ? count($ret['mysql']) : 0;
	$ret['astdb_count']	= $ret['astdb'] ? count($ret['astdb']) : 0;

	//elimina el directorio tmp del legacy
	system('rm -rf ' . escapeshellarg($dir2 . '/tmp'));
	unset($ret['file_list']['tmp']);

	//guarda el manifiesto
	file_put_contents($dir2 . '/manifest', serialize($ret));


	//construye el nuevo tarball
	$dest = $amp_conf['ASTSPOOLDIR']
			. '/tmp/'
			. 'backuptmp-slegacy-'
			. time() . '-'
			. $legacy_name
			. '.tgz';
	$cmd[] = ipbx_which('tar');
	$cmd[] = '-zcf';
	$cmd[] = escapeshellarg($dest);
	$cmd[] = '-C ' . escapeshellarg($dir2);
	$cmd[] = '.';
	exec(implode(' ', $cmd));
	unset($cmd);

	//elimina el directorio de trabajo tmp
	system('rm -rf ' . escapeshellarg($dir));

	return $dest;
}

