<?php
//se habilitará cuando yo (u otra persona) lo revise para asegurar que no rompemos nada
//require_once(getenv('TLANIAPBX_CONF') ? getenv('TLANIAPBX_CONF') : '/etc/tlaniapbx.php');

if (!function_exists('tlaniapbx_amportal_setting')) {
	/* Lee un ajuste de amportal.conf como lo hace load_amportal_conf de
	 * tlaniapbx_engine (amportal_generate lo escribe, retrieve_conf lo reescribe en cada
	 * recarga): líneas KEY=value (se acepta un prefijo "export " y espacios
	 * alrededor de "="), gana la última; un valor dentro de un único
	 * par de comillas dobles o simples se toma literalmente; de lo contrario
	 * se descartan los espacios sin escapar al final y cada "\c" se lee como "c"
	 * (amportal_generate escribe "\\", "\ " y un "\"" o "\'" inicial).
	 * AMPDBPASS y AMPMGRPASS no son globales del dialplan: Asterisk las imprimiría
	 * en el log completo. Devuelve '' cuando falta el archivo o la clave,
	 * o el valor está vacío, y entonces lo informa una vez por clave y archivo en
	 * stderr (el log de Asterisk para un AGI), nombrando la clave y el archivo,
	 * nunca un valor. */
	function tlaniapbx_amportal_setting($key, $file = '/etc/amportal.conf') {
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
				@fwrite($stderr, "tlaniapbx_amportal_setting: $key not loaded: $why\n");
			}
		}
		return $value;
	}
}

class Dir{
	//manejador de la clase agi
	var $agi;
	//variables iniciales pasadas por agi
	var $agivar;	
	//manejador de la clase del asterisk manager
	var $ami;
	//manejador del objeto de base de datos pear::db
	var $db;
	//opciones del directorio con el que trabajamos actualmente
	var $dir;
	//el directorio actual con el que trabajamos
	var $directory;
	//cadena que estamos buscando
	var $searchstring;
	//TODO: ¿para qué sirve esta variable?
	var $vmbasedir='';

	// determina si el anuncio es el predeterminado para poder elegir si se reproduce o no la
	// grabación "welcome-to-the-directory"
	var $default_annoucement = false;
	
	//esta función la ejecuta php automáticamente al inicializar la clase
	function __construct(){
		$this->agi=$this->__construct_agi();
		//$this->ami=$this->__construct_ami();
		$this->db=$this->__construct_db();
		//$this->agivars=$this->__construct_inital_vars();
		$this->directory=$this->agivar['dir'];
		$this->dir=$this->__construct_dir_opts();
	}
	
	//obtiene el manejador agi/variables agi iniciales, llamado por __construct()
	function __construct_agi(){
		require_once('phpagi.php');
		$agi=new AGI();
		foreach($agi->request as $key => $value){//quita el prefijo agi_ de las claves
			if(substr($key,0,4)=='agi_'){
				$opts[substr($key,4)]=$value;
			}
		}

		foreach($opts as $key => $value){//obtiene las variables pasadas
			if(substr($key,0,4)=='arg_'){
				$expld=explode('=',$value);
				$opts[$expld[0]]=$expld[1];
				unset($opts[$key]);
			}
		}
		
		array_shift($_SERVER['argv']);
		foreach($_SERVER['argv'] as $arg){
			$arg=explode('=',$arg);
			//quita el '--' inicial
			if(substr($arg['0'],0,2) == '--'){$arg['0']=substr($arg['0'],2);}
			$opts[$arg['0']]=isset($arg['1'])?$arg['1']:null;
		}
		$this->agivar=$opts;
		return $agi;
	}
	
	//obtiene el manejador ami, llamado por __construct()
	function __construct_ami(){
		require_once('phpagi-asmanager.php');
		$ami=new AGI_AsteriskManager();
		return $ami;
	}	
	
	//obtiene el manejador de base de datos, llamado por __construct()
  // TODO: mysql fijo en el código, resolver sqlite...
  //
	function __construct_db(){
		// PEAR DB viene incluido en las librerías del framework (sin paquete EL10);
		// se antepone a include_path como hace libraries/db_connect.php.
		$webroot = $this->agi_get_var('AMPWEBROOT');
		$pear_dir = ($webroot != '' ? $webroot : '/var/www/html') . '/admin/libraries/pear';
		if (is_dir($pear_dir) && strpos(get_include_path(), $pear_dir) === false) {
			set_include_path($pear_dir . PATH_SEPARATOR . get_include_path());
		}
		require_once("DB.php");
		// PEAR DB 1.12 no tiene driver "mysql"; db_connect.php también lo asigna a mysqli.
		$engine = $this->agi_get_var('AMPDBENGINE');
		if ($engine == 'mysql') {
			$engine = 'mysqli';
		}
		$dsn=array(
			'phptype'  => $engine,
			'hostspec' => $this->agi_get_var('AMPDBHOST'),
			'database' => $this->agi_get_var('AMPDBNAME'),
			'username' => $this->agi_get_var('AMPDBUSER'),
			'password' => tlaniapbx_amportal_setting('AMPDBPASS'),
		);
		$db=DB::connect($dsn);
		return $db;
	}
	
	//obtiene las opciones asociadas al directorio actual
 	// TODO: manejar fallos de getRow
	function __construct_dir_opts(){
		$sql='SELECT * FROM directory_details WHERE ID = ?';
		$row=$this->db->getRow($sql,array($this->directory),DB_FETCHMODE_ASSOC);
		//TODO: Verificación de errores

		$this->default_annoucement = $row['announcement'] === '0' ? true : false;

		//Si hay valores no predeterminados (id distinto de cero), busca los archivos
 		//
		if ($row['announcement'] || $row['repeat_recording'] || $row['invalid_recording']) {
			$sql='SELECT id, filename from recordings where id in ('.$row['announcement'].','.$row['repeat_recording'].','.$row['invalid_recording'].')';
			$res=$this->db->getAll($sql,DB_FETCHMODE_ASSOC);
			if(DB::IsError($res)) {
				dbug("FATAL: got error from getAll query",1);
				dbug($res->getDebugInfo());
			}
			$rec_file = array();
			foreach ($res as $entry) {
				//TODO: verificar si el archivo existe, lo que implica separar por & y revisar cada uno
				$rec_file[$entry['id']] = $entry['filename'];
			}
			unset($res);
		}
		$row['announcement'] = $row['announcement']&&isset($rec_file[$row['announcement']])?$rec_file[$row['announcement']]:'cdir-please-enter-first-three';
		$row['repeat_recording'] = $row['repeat_recording']&&isset($rec_file[$row['repeat_recording']])?$rec_file[$row['repeat_recording']]:'cdir-sorry-no-entries';
		$row['invalid_recording'] = $row['invalid_recording']&&isset($rec_file[$row['invalid_recording']])?$rec_file[$row['invalid_recording']]:'cdir-transferring-further-assistance';
		return $row;
	}

	function default_annoucement() {
		return $this->default_annoucement;
	}

	//obtiene una variable de canal
	function agi_get_var($var){
		global $agi_cache;
		if (isset($agi_cache[$var])) {
			return $agi_cache[$var];
		}
		$ret=$this->agi->get_variable($var);
		if($ret['result']==1){
			$result=$ret['data'];
			$agi_cache[$var] = $result;
			return $result;
		}else{
			return '';
		}
	}

	// Devuelve null si no se presionó nada, false en caso de error, de lo contrario la tecla
	// TODO: hacer que se pueda pasar un arreglo:
	//
	function getKeypress($filename, $pressables='', $timeout=2000){
		if (!is_array($filename)) {
			$filename = array($filename);
		}
		foreach ($filename as $chunk) {
			$ret=is_int($chunk)?$this->agi->say_number($chunk,$pressables):$this->agi->stream_file($chunk,$pressables);
			if(!empty($ret['result'])) {break;}
		}
		if(empty($ret['result'])){
			$ret=$this->agi->wait_for_digit($timeout);
		}
		switch ($ret['result']) {
			case 0:
				return null;
			case -1:
				return false;
			default:
				return chr($ret['result']);
		}
	}
	
	function readContact($con, $keys='#'){
		switch($con['audio']){
			case 'vm':
				$vm_dir = $this->agi->database_get('AMPUSER',$con['dial'].'/voicemail');
				$vm_dir = $vm_dir['data'];
				dbug('got directory ' . $vm_dir . ' for user ' . $con['dial']);
				//verifica si hay un greet.* y lo reproduce. De lo contrario, recurre a deletrear el nombre

				if ($vm_dir && $vm_dir != 'novm') {
					if (!$this->vmbasedir) {
						$this->vmbasedir = $this->agi_get_var('ASTSPOOLDIR').'/voicemail/';
					}
					
					$dir=scandir($this->vmbasedir.$vm_dir.'/'.$con['dial']);
					foreach($dir as $file){
						dbug("looking for vm file $file using: ".basename($file),6);
						if(substr($file,0,5) == 'greet' && is_file($this->vmbasedir.$vm_dir.'/'.$con['dial'].'/'.$file)){
							$ret=$this->agi->stream_file($this->vmbasedir.$vm_dir.'/'.$con['dial'].'/greet',$keys);
							if ($ret['result']) {
								$ret['result']=chr($ret['result']);
							}
							break 2;	
						}	
					}
				}
				//continúa si no tuvo éxito
			case 'spell':
				foreach(str_split(strtolower($con['name']),1) as $char){
					dbug('saying '.$char.' from string '.strtolower($con['name']));
					switch(true){
						case ctype_alpha($char):
							$ret = $this->agi->evaluate('SAY ALPHA '.$char.' '.$keys);
							dbug("returned from SAY ALPHA with code/result {$ret['code']}/{$ret['result']}",6);
							break;
						case ctype_digit($char):
							$ret = $this->agi->say_digits($char, $keys);
							break;
						case ctype_space($char)://pausa
							$ret = $this->agi->wait_for_digit(750);
							break;					
					}
					if(trim($ret['result'])) {
						$ret['result'] = chr($ret['result']);
						break;
					}
				}
				break;
			case 'tts':
				// el nombre se dice con tlania-tts (motor de «Mensajes de voz sintetizada»); el audio queda en
				// caché en sounds/custom
				$sound = $this->tts_sound($con['name']);
				if ($sound !== null) {
					$ret = $this->agi->stream_file($sound, $keys);
					if ($ret['result']) {
						$ret['result'] = chr($ret['result']);
					}
					break;
				}
				//respaldo: flite, como antes (no llamamos a la app flite directamente porque todavía usa | como
				//separador de parámetros)
				$tmp = $this->agi_get_var('ASTSPOOLDIR') . '/tmp/directory-tts-' . time() . rand(100, 999);
				system('flite -t ' . escapeshellarg($con['name']) . ' -o ' . escapeshellarg($tmp . '.wav'), $exit_code);
				if ($exit_code === 0) {
						$ret = $this->agi->stream_file($tmp, $keys);
						if ($ret['result']) {
							$ret['result'] = chr($ret['result']);
						}
						unlink($tmp . '.wav');
				} else {
					$ret = array('result' => '');
				}
	
				break;
			default:
				if(is_numeric($con['audio'])){
					$sql='SELECT filename from recordings where id = ?';
					$rec=$this->db->getOne($sql, array($con['audio']));
					dbug("got record id: {$con['audio']} file(s): $rec");
					if($rec){
						$rec=explode('&',$rec);
						foreach($rec as $r){
							$ret=$this->agi->stream_file($r,$keys);
							if(trim($ret['result'])){$ret['result']=chr($ret['result']);break;}
						}
					} else {
						//TODO: manejar el error
						dbug("ERROR: unknown/undefined sound file");
					}
				}
				break; 
			}
			return $ret;
		}
	
	/* Dice $text con tlania-tts (interfaz estable de tlaniapbx-module-ttsprompts: ElevenLabs con clave, si no
	 * Piper, si no flite) y devuelve el sonido en caché para stream_file, o null si no está instalado o ningún
	 * motor dio audio. Se ejecuta sin shell con el texto en la entrada estándar; su salida de error va al registro
	 * de Asterisk. TLANIA_TTS_BIN solo lo cambian las pruebas. */
	function tts_sound($text){
		$bin = getenv('TLANIA_TTS_BIN');
		$bin = is_string($bin) && $bin !== '' ? $bin : '/usr/bin/tlania-tts';
		if (!is_file($bin) || !is_executable($bin)) {
			dbug("tts: $bin not found, falling back to flite");
			return null;
		}
		$proc = proc_open(array($bin, '--sound', 'directory'), array(0 => array('pipe', 'r'), 1 => array('pipe', 'w')), $pipes);
		if (!is_resource($proc)) {
			return null;
		}
		fwrite($pipes[0], (string)$text);
		fclose($pipes[0]);
		$out = trim((string)stream_get_contents($pipes[1]));
		fclose($pipes[1]);
		$code = proc_close($proc);
		if ($code !== 0 || !preg_match('#^custom/ttsp-[0-9a-f]{16}$#', $out)) {
			dbug("tts: $bin exited with $code, falling back to flite");
			return null;
		}
		return $out;
	}

	function search($key,$count=0){
		if($key == ''){return false;}//requiere un término de búsqueda

		if(strstr($key,'0') !== false) {
			dbug("user pressed 0 - bailing out");
			$this->bail();
		}

		//la regex de la consulta coincide con la cadena de búsqueda al inicio de la cadena o después de un espacio
		$num= array('1','2','3','4','5','6','7','8','9','0','#');
		$alph=array("[ \s@,-\!/+=\.']",'[abcABC]','[defDEF]','[ghiGHI]','[jklJKL]','[mnoMNO]','[pqrsPQRS]','[tuvTUV]','[wxyzWXYZ]','','');
		$this->searchstring=$this->db->escapeSimple(str_replace($num,$alph,$key));
		dbug("search string for regex: {$this->searchstring}");

		//TODO: verificar errores en los resultados de la db y fallar con elegancia

		$vtable = '(SELECT DISTINCT a.audio, IF(a.name != "",a.name,b.name) name, IF(a.dial != "",a.dial,b.extension) dial FROM directory_entries a LEFT JOIN users b ON a.foreign_id = b.extension WHERE id = "'.$this->directory.'") v';
		if($count==1){
			$sql="SELECT COUNT(*) FROM $vtable WHERE name REGEXP \"(^| ){$this->searchstring}\"";
			$res=$this->db->getOne($sql);
			if(DB::IsError($res)) {
				dbug("FATAL: got error from COUNT(*) query");
				dbug($res->getDebugInfo());
			}
			dbug("Found $res possible matches from $key");
		}else{
			$sql="SELECT * FROM $vtable WHERE name REGEXP \"(^| ){$this->searchstring}\"";
			$res=$this->db->getAll($sql,DB_FETCHMODE_ASSOC);
			if(DB::IsError($res)) {
				dbug("FATAL: got error from getAll query");
				dbug($res->getDebugInfo());
			} else {
				dbug("Found the following matches:");
				foreach ($res as $ent) {
					dbug("name: {$ent['name']}, audio: {$ent['audio']}, dial: {$ent['dial']}");
				}
			}
		}
		return $res;
	}

	function bail() {
		//hace algo si salimos por demasiados intentos
		//
		dbug("User pressed zero, passing back recording of {$this->dir['invalid_recording']}");
		$this->agi->set_variable('DIR_INVALID_RECORDING',$this->dir['invalid_recording']);
		if($this->agivar['retivr'] == 'true' && $this->agi_get_var('IVR_CONTEXT')){
			$this->agi->set_extension('retivr');
		}else{
	 		$dest = explode(',',$this->dir['invalid_destination']);
			$this->agi->set_variable('DIR_INVALID_CONTEXT',$dest['0']);
			$this->agi->set_variable('DIR_INVALID_EXTEN',$dest['1']);
			$this->agi->set_variable('DIR_INVALID_PRI',$dest['2']);
			$this->agi->set_extension('invalid');
		}
		$this->agi->set_priority('1');
		exit;
	}
}

?>
