<?php

class Backup {

	/**
	 * Contiene una lista de rutas a aplicaciones que podríamos necesitar
	 * @param var
	 */
	public $apps;


	/**
	 * Contiene la configuración de este backup
	 * @param var
	 */
	public $b;

	/**
	 * Contiene una lista de todos los servidores
	 * @param var
	 */
	public $s;

	/**
	 * Contiene una lista de todas las plantillas
	 * @param var
	 */
	public $t;

	/**
	 * Configuración de IssabelPBX, manejadores de base de datos y el lock del backup
	 */
	public $amp_conf;
	public $db;
	public $cdrdb;
	public $lock;
	public $lock_file;

	function __construct($b, $s, $t = '') {
		global $amp_conf, $db, $cdrdb;
		$this->b						= $b;
		$this->s						= $s;
		//$this->t						= $t;
		$this->amp_conf					= $amp_conf;

		$this->b['_ctime']				= time();
		$this->b['_file']				= date("Ymd-His-") . $this->b['_ctime'] . '-' . rand();
		$this->b['_dirname']			= trim(preg_replace('/[^a-zA-Z0-9]+/', '_', $this->b['name']), '_');
		$this->db						= $db;
		$this->cdrdb					= $cdrdb;
		$this->amp_conf['CDRDBTYPE']	= $this->cdrdb->dsn['phptype'];
		$this->amp_conf['CDRDBHOST']	= $this->cdrdb->dsn['hostspec'];
		$this->amp_conf['CDRDBUSER']	= $this->cdrdb->dsn['username'];
		$this->amp_conf['CDRDBPASS']	= $this->cdrdb->dsn['password'];
		$this->amp_conf['CDRDBPORT']	= $this->cdrdb->dsn['port'];
		$this->amp_conf['CDRDBNAME']	= $this->cdrdb->dsn['database'];

		//propiedades por defecto
		$this->b['prebu_hook']			= isset($b['prebu_hook'])	? $b['prebu_hook']	: '';
		$this->b['postbu_hook']			= isset($b['postbu_hook'])	? $b['postbu_hook']	: '';
		$this->b['prere_hook']			= isset($b['prere_hook'])	? $b['prere_hook']	: '';
		$this->b['postre_hook']			= isset($b['postre_hook'])	? $b['postre_hook']	: '';
		$this->b['email']				= isset($b['email'])		? $b['email']		: '';
		$this->b['error'] = false;

		ksort($this->b);
	}

	function __destruct() {
		//elimina los archivos y directorios temporales
		if (!empty($this->b['_tmpfile']) && file_exists($this->b['_tmpfile'])) {
			unlink($this->b['_tmpfile']);
		}

		//elimina el lock de archivo y libera el manejador de archivo
		if (isset($this->lock) && $this->lock) {
			flock($this->lock, LOCK_UN);
			fclose($this->lock);
			unlink($this->lock_file);
		}

		if (is_dir($this->b['_tmpdir'])) {
			$cmd = 'rm -rf ' . escapeshellarg($this->b['_tmpdir']);
			exec($cmd);
		}

		/*
		 * limpia los archivos de backup obsoletos (de más de un día)
		 * son los archivos que se descargaron de un servidor remoto
		 * normalmente los backups se eliminan tras una restauración
		 * pero el usuario abortó la restauración o decidió no continuar
		 */
		$files = scandir($this->amp_conf['ASTSPOOLDIR'] . '/tmp/');
		foreach ($files as $file) {
			$f = explode('-', $file);
			if ($f[0] == 'backuptmp' && $f[2] < strtotime('yesterday')) {
				unlink($this->amp_conf['ASTSPOOLDIR'] . '/tmp/' . $file);
			}
		}

	}

	function init() {
		$this->b['_dirpath']	= $this->amp_conf['ASTSPOOLDIR'] . '/backup/' . $this->b['_dirname'];
		$this->b['_tmpdir']		= $this->amp_conf['ASTSPOOLDIR'] . '/tmp/backup-' . $this->b['id'];
		$this->b['_tmpfile']	= $this->amp_conf['ASTSPOOLDIR'] . '/tmp/' . $this->b['_file'] . '.tgz';
		$this->lock_file		= $this->b['_tmpdir'] . '/.lock';

		//crea el directorio de backup
		if (!(is_dir($this->b['_tmpdir']))) {
			mkdir($this->b['_tmpdir'], 0755, true);
		}
	}


	function acquire_lock() {
		//obtiene el manejador de archivo del archivo de lock

		//TODO: usar 'c+' cuando el proyecto requiera php > 5.2.8
		if (file_exists($this->lock_file)) {
			//obtiene el pid que estableció el lock y verifica que siga en ejecución
			$pid = file_get_contents($this->lock_file);

			exec(ipbx_which('ps') . ' h ' . escapeshellarg($pid), $ret, $status);
			//el código de salida ($status) será 0 si está en ejecución, o 1 si no se encuentra el pid
			if ($status === 0) {
				return false;
			} else {
				//si no vemos el proceso en ejecución, elimina el lock
				unlink($this->lock_file);
			}
		}

		$this->lock	= fopen($this->lock_file, 'x+');


		if (flock($this->lock, LOCK_EX | LOCK_NB)) {
			fwrite($this->lock, getmypid());
			return true;
		} else {
			fclose($this->lock);
			unlink($this->lock_file);
			return false;
		}
	}

	function add_items() {
		foreach ($this->b['items'] as $i) {
			switch ($i['type']) {
				case 'file':
					//sustituye la variable si es necesario
					$i['path'] = backup___($i['path']);

					//verifica que el archivo exista
					if (!file_exists($i['path'])) {
						break;
					}

					//asegura la estructura de directorios
					$dest = $this->b['_tmpdir'] . realpath($i['path']);
					if (!is_dir(dirname($dest))) {
						mkdir(dirname($dest), 0755, true);
					}

					//copia el archivo
					$cmd[] = ipbx_which('cp');
					$cmd[] = $i['path'];
					$cmd[] = $dest;

					exec(implode(' ', $cmd));
					unset($cmd);
					break;
				case 'dir':

					//sustituye la variable si es necesario
					$i['path'] = backup___($i['path']);

					//asegura que el directorio exista
					if (!is_dir($i['path'])) {
						break;
					}

					//asegura la estructura de directorios
					$dest = $this->b['_tmpdir'] . realpath($i['path']);
					if (!is_dir($dest)) {
						mkdir($dest, 0755, true);
					}

					//construye el comando. Usamos tar para copiar archivos por dos razones:
					//a. es recursivo
					//b. permite excluir archivos
					$cmd[] = ipbx_which('tar') . ' cf - ' . escapeshellarg($i['path']);
					if ($i['exclude']) {
						$excludes = is_array($i['exclude'])
									? $i['exclude']
									: explode("\n", $i['exclude']);
						foreach ($excludes as $x) {
							$cmd[] = " --exclude=" . escapeshellarg($x);
						}
					}
					$cmd[] = ' | ' . ipbx_which('tar') . ' xf - -C ' . escapeshellarg($this->b['_tmpdir']);
					exec(implode(' ', $cmd));
					unset($cmd);
					break;
				case 'mysql':
					//construye el comando
					$s = str_replace('server-', '', $i['path']);
					$sql_file = $this->b['_tmpdir'] . '/' . 'mysql-' . $s . '.sql';
					$cmd[] = ipbx_which('mysqldump');
					$cmd[] = '--host='		. escapeshellarg(backup___($this->s[$s]['host']));
					$cmd[] = '--port='		. escapeshellarg(backup___($this->s[$s]['port']));
					$cmd[] = '--user='		. escapeshellarg(backup___($this->s[$s]['user']));
					$cmd[] = '--password='	. escapeshellarg(backup___($this->s[$s]['password']));
					$cmd[] = escapeshellarg(backup___($this->s[$s]['dbname']));

					if ($i['exclude']) {
						foreach ($i['exclude'] as $x) {
							$cmd[] = '--ignore-table=' . escapeshellarg(backup___($this->s[$s]['dbname'])
									. '.' . backup___($x));
						}
					}
					$cmd[] = ' --opt --skip-comments --skip-extended-insert';

					// Hay que filtrar con grep los comentarios /* iniciales y los comandos SET, ya que causan problemas
					// restaurando mediante la clase $db de PEAR
					//
					$cmd[] = ' | ';
					$cmd[] = ipbx_which('grep');
					$cmd[] = "-v '^\/\*\|^SET'";
					$cmd[] = ' > ' .  escapeshellarg($sql_file);

					exec(implode(' ', $cmd), $file, $status);
					unset($cmd, $file);

					// elimina el archivo y registra la información del error si falló.
					//
					if ($status !== 0) {
						unlink($sql_file);
						$error_string = sprintf(
							__("Backup failed dumping SQL database [%s] to file [%s], "
							. "you have a corrupted backup from server [%s]."),
							backup___($this->s[$s]['dbname']), $sql_file, backup___($this->s[$s]['host'])
						);
						backup_log($error_string);
						issabelpbx_log(IPBX_LOG_FATAL, $error_string);
					}
					break;
				case 'astdb':
					$hard_exclude	= array('RG', 'BLKVM', 'FM', 'dundi');
					$exclude		= array_merge($i['exclude'], $hard_exclude);
					$astdb			= astdb_get($exclude);
					file_put_contents($this->b['_tmpdir'] . '/astdb', serialize($astdb));
					break;
			}
		}
	}

	function run_hooks($hook) {
		switch ($hook) {
			case 'pre-backup':
				if (isset($this->b['prebu_hook']) && $this->b['prebu_hook']) {
					exec($this->b['prebu_hook']);
				}
				mod_func_iterator('backup_pre_backup_hook', $this);
				break;
			case 'post-backup':
				if (isset($this->b['postbu_hook']) && $this->b['postbu_hook']) {
					exec($this->b['postbu_hook']);
				}
				mod_func_iterator('backup_post_backup_hook', $this);
				break;
		}
	}

	function create_backup_file($to_stdout = false) {
		$this->build_manifest();
		$cmd[] = ipbx_which('tar');
		$cmd[] = 'zcf';
		$cmd[] = $to_stdout ? '-' : $this->b['_tmpfile'];
		$cmd[] = '-C ' . $this->b['_tmpdir'];
		$cmd[] = '.';
		//dbug('create_backup', implode(' ', $cmd));
		if ($to_stdout) {
			system(implode(' ', $cmd));
		} else {
			exec(implode(' ', $cmd));
		}

	}

	function store_backup() {
		foreach ($this->b['storage_servers'] as $s) {
			$s = $this->s[$s];
			switch ($s['type']) {
				case 'local':
					$path = backup___($s['path']) . '/' . $this->b['_dirname'];
					//asegura la estructura de directorios
					if (!is_dir($path)) {
						mkdir($path, 0755, true);
					}

					//preferiríamos usar el copy() nativo aquí, pero por defecto
					//php no soporta archivos > 2GB
					//vea aquí una posible solución:
					//http://ca3.php.net/manual/en/function.fopen.php#37791
					$cmd[] = ipbx_which('cp');
					$cmd[] = $this->b['_tmpfile'];
					$cmd[] = $path . '/' . $this->b['_file'] . '.tgz';

					exec(implode(' ', $cmd), $error, $status);
					unset($cmd);
					if ($status !== 0) {
						$this->b['error'] = 'Error copying ' . $this->b['_tmpfile']
								. ' to ' . $path . '/' . $this->b['_file']
								. '.tgz: ' . implode("\n", $error);
						backup_log($this->b['error']);
					}
					unset($error);
					//ejecuta mantenimiento en el directorio
					$this->maintenance($s['type'], $s);
					break;
				case 'email':
					//no ejecutar si el archivo es demasiado grande
					if (filesize($this->b['_tmpfile']) > $s['maxsize']) {
						break;
					}

					//TODO: establecer el agent a algo informativo, incluyendo las versiones de fpbx y backup
					$email_options = array('useragent' => 'issabelpbx', 'protocol' => 'mail');
					$email = new CI_Email();
					$from = $this->amp_conf['AMPBACKUPEMAILFROM']
							? $this->amp_conf['AMPBACKUPEMAILFROM']
							: ipbx_default_mail_from('backup');

					$msg[] = __('Name')			. ': ' . $this->b['name'];
					$msg[] = __('Created')		. ': ' . date('r', $this->b['_ctime']);
					$msg[] = __('Files')			. ': ' . $this->manifest['file_count'];
					$msg[] = __('Mysql Db\'s')	. ': ' . $this->manifest['mysql_count'];
					$msg[] = __('astDb\'s')		. ': ' . $this->manifest['astdb_count'];

					$email->from($from);
					$email->to(backup___($s['addr']));
					$email->subject(__('Backup') . ' ' . $this->b['name']);
					$email->message(implode("\n", $msg));
					$email->attach($this->b['_tmpfile']);
					$email->send();

					unset($msg);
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
						//elige el modo de transferencia pasivo/activo
						ftp_pasv($ftp, ($s['transfer'] == 'passive'));

						//cambia al directorio. Si falla, construye la estructura de directorios e inténtalo de nuevo
						if (!ftp_chdir($ftp, $s['path'] . '/' . $this->b['_dirname'])) {
							//asegura la estructura de directorios
							ftp_mkdir($ftp, $s['path']);
							ftp_mkdir($ftp, $s['path'] . '/' . $this->b['_dirname']);
							ftp_chdir($ftp, $s['path'] . '/' . $this->b['_dirname']);
						}

						//copia el archivo
						ftp_put($ftp, $this->b['_file'] . '.tgz', $this->b['_tmpfile'], FTP_BINARY);

						//ejecuta mantenimiento en el directorio
						$this->maintenance($s['type'], $s, $ftp);

						//libera el manejador
						ftp_close($ftp);
					} else {
						$this->b['error'] = __("Error connecting to the FTP Server...");
						backup_log($this->b['error']);
					}
					break;
				case 'ssh':
					//sustituye las variables si es necesario
					$s['path'] = backup___($s['path']);
					$s['user'] = backup___($s['user']);
					$s['host'] = backup___($s['host']);

					//asegura la estructura de directorios
					exec(backup_ssh_command($s['key'], $s['user'], $s['host'], $s['port'],
							'mkdir -p ' . escapeshellarg($s['path'] . '/' . $this->b['_dirname'])));

					//sube el archivo
					$cmd[] = ipbx_which('scp');
					$cmd[] = '-o StrictHostKeyChecking=no -i';
					$cmd[] = escapeshellarg($s['key']);
					$cmd[] = '-P ' . escapeshellarg($s['port']);
					$cmd[] = escapeshellarg($this->b['_tmpfile']);
					$cmd[] = escapeshellarg($s['user']) . '\@' . escapeshellarg($s['host'])
							. ':' . escapeshellarg($s['path'] . '/' . $this->b['_dirname']);

					exec(implode(' ', $cmd));
					unset($cmd);

					//ejecuta mantenimiento en el directorio
					$this->maintenance($s['type'], $s);
					break;
			}
		}
	}

	function build_manifest() {
		$ret['fpbx_db']		= '';
		$ret['fpbx_cdrdb']	= '';
		$ret['name']		= $this->b['name'];
		$ret['ctime']		= $this->b['_ctime'];
		$ret['hooks']		= array(
							'pre_backup'	=> $this->b['prebu_hook'],
							'post_backup'	=> $this->b['postbu_hook'],
							'pre_restore'	=> $this->b['prere_hook'],
							'post_restore'	=> $this->b['postre_hook']
		);
		//TODO: agregar las versiones de fpnx/asterisk/backup
		//TODO: agregar la versión del formato, igual a la versión del módulo backup
		//obtiene todos los archivos del directorio
		$ret['pbx_framework_version']	= get_framework_version();
		$ret['backup_version']			= modules_getversion('backup');
		$ret['pbx_version']				= getversion();
		$ret['file_list']				= scandirr($this->b['_tmpdir']);
		$ret['mysql']					= array();
		$ret['astdb']					= '';


		//quita los archivos de mysql/astdb, se agregan por separado
		foreach($ret['file_list'] as $key => $file) {
			if (!is_array($file)) {
				if ($file == 'astdb') {
					unset($ret['file_list'][$key]);
					$ret['astdb'] = 'astdb';
				} elseif (strpos($file, 'mysql-') === 0) {
					//obtiene el id del servidor
					$s = substr($file, 6);
					$s = substr($s, 0, -4);

					//obtiene las exclusiones
					foreach($this->b['items'] as $i) {
						if($i['type'] == 'mysql' && $i['path'] == 'server-' . $s) {
							$exclude = $i['exclude'];
							break;
						}
					}

					//construye el arreglo de este servidor
					$ret['mysql'][$s] = array(
								'file'		=> $file,
								'host'		=> backup___($this->s[$s]['host']),
								'port'		=> backup___($this->s[$s]['port']),
								'name'		=> backup___($this->s[$s]['name']),
								'dbname'	=> backup___($this->s[$s]['dbname']),
								'exclude'	=> $exclude
					);

					//si este servidor es el almacén de datos del servidor primario de issabelpbx, lo registra
					if ($ret['mysql'][$s]['dbname'] == $this->amp_conf['AMPDBNAME']) {

						//localhost y 127.0.0.1 son intercambiables, así que se prueban ambos escenarios
						if (in_array(strtolower($ret['mysql'][$s]['host']), array('localhost', '127.0.0.1'))
							&& in_array(strtolower($this->amp_conf['AMPDBHOST']), array('localhost', '127.0.0.1'))
							|| $ret['mysql'][$s]['host'] == $this->amp_conf['AMPDBHOST']
						) {
							$ret['fpbx_db'] = 'mysql-' . $s;
						}

						//si este servidor es el almacén de datos del servidor cdr primario de issabelpbx, lo registra
					} elseif($ret['mysql'][$s]['dbname'] == $this->amp_conf['CDRDBNAME']) {
						//localhost y 127.0.0.1 son intercambiables, así que se prueban ambos escenarios
						if (in_array(strtolower($ret['mysql'][$s]['host']), array('localhost', '127.0.0.1'))
							&& in_array(strtolower($this->amp_conf['CDRDBHOST']), array('localhost', '127.0.0.1'))
							|| $ret['mysql'][$s]['host'] == $this->amp_conf['CDRDBHOST']
						) {
							$ret['fpbx_cdrdb'] = 'mysql-' . $s;
						}
					}
					unset($ret['file_list'][$key]);
				} elseif ($file == '.lock') {
					unset($ret['file_list'][$key]);
				}
			}
		}

		$ret['hostname']	= php_uname("n");
		$ret['file_count']	= count($ret['file_list'], COUNT_RECURSIVE);
		$ret['mysql_count']	= $ret['mysql'] ? count($ret['mysql']) : 0;
        $ret['astdb_count'] = $ret['astdb']!='' ? 1 : 0;
		$ret['ftime']		= time();//hora de finalización

		$this->b['manifest'] = $ret;
	}

	function save_manifest($location) {
		switch ($location) {
			case 'local':
				file_put_contents($this->b['_tmpdir'] . '/manifest', serialize($this->b['manifest']));
				break;
			case 'db':
				$manifest = $this->b['manifest'];
				unset($manifest['file_list']);
				//guarda el manifiesto en la db
				//no guarda la lista de archivos en la db: es demasiado grande

				$sql = 'INSERT INTO backup_cache (id, manifest) VALUES (?, ?)';
				$q = $this->db->query($sql, array($this->b['_file'], serialize($manifest)));
				if ($this->db->IsError($q)){
					die_issabelpbx($q->getDebugInfo());
				}
				break;
		}
	}

	private function maintenance($type, $data, $handle = '') {
		if (!isset($this->b['delete_time'])  && !isset($this->b['delete_amount'])) {
			return true;
		}
		$delete = $dir = array();

		//obtiene la lista de archivos
		switch ($type) {
			case 'local':
				$dir = scandir(backup___($data['path']) . '/' . $this->b['_dirname']);
				break;
			case 'ftp':
				$dir = ftp_nlist($handle, '.');
				break;
			case 'ssh':
				exec(backup_ssh_command($data['key'], $data['user'], $data['host'], $data['port'],
						'ls -1 ' . escapeshellarg($data['path'] . '/' . $this->b['_dirname'])), $dir);
				break;
		}

		//sanea la lista de archivos
		foreach ($dir as $file) {
			//no incluye el backup actual ni los elementos especiales
			if (in_array($file, array('.', '..', $this->b['_file']))) {
				continue;
			}
			$f = explode('-', $file);

			//quita el sufijo del archivo
			$files[$f[2]] = $file;

		}


		//ordena la lista de archivos según la hora de creación del backup
		ksort($files, SORT_NUMERIC);

		//crea la lista de eliminación según la hora de creación
		if (isset($this->b['delete_time']) && $this->b['delete_time']) {
			$cut_line = strtotime($this->b['delete_time'] . ' ' . $this->b['delete_time_type'] . ' ago');
			foreach ($files as $epoch => $file) {
				if ($epoch < $cut_line) {
					$delete[$epoch] = $file;
				}
			}
		}

		//crea la lista de eliminación según la cantidad de archivos
		if (isset($this->b['delete_amount']) && $this->b['delete_amount']) {
			for ($i = 0; $i < $this->b['delete_amount']; $i++) {
				array_pop($files);
			}
			$delete = array_merge($files, $delete);
		}

		//ahora elimina los archivos reales
		foreach($delete as $key => $file) {
			switch($type) {
				case 'local':
					unlink(backup___($data['path']) . '/' . $this->b['_dirname'] . '/' . $file);
					unset($delete[$key]);
					break;
				case 'ftp':
					ftp_delete($handle, $file);
					unset($delete[$key]);
					break;
				case 'ssh':
					exec(backup_ssh_command($data['key'], $data['user'], $data['host'], $data['port'],
							'rm ' . escapeshellarg($data['path'] . '/' . $this->b['_dirname'] . '/' . $file)));
					unset($delete[$key]);
					break;
			}
		}

	}
	function emailCheck() {
		if(!empty($this->b['email'])) {
			$from = $this->amp_conf['AMPBACKUPEMAILFROM']
				? $this->amp_conf['AMPBACKUPEMAILFROM']
				: 'root@localhost';
			$subject = date("F j, Y, g:i a").'-'.$this->b['name'];
			backup_email_log($this->b['email'], $from, $subject);

		}
	}

}
