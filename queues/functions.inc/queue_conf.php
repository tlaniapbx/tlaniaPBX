<?php
if (!defined('ISSABELPBX_IS_AUTH')) { die('No direct script access allowed'); }

class queues_conf {

	private static $obj;
	var $_queues_general = array();
	var $_queues_additional = array();

	// llamada ::create() mágica de IssabelPBX
	public static function create() {
		if (!isset(self::$obj))
			self::$obj = new queues_conf();

		return self::$obj;
	}

	// Cargar el objeto estático al crearse.
	public function __construct() {
		self::$obj = $this;
	}

	// devolver un arreglo de nombres de archivo a escribir
	// archivos con nombre como pinset_N
	function get_filename() {
		$files = array(
			'queues_additional.conf',
			'queues_general_additional.conf',
			);
		return $files;
	}
	
	// devolver la salida que va en cada uno de los archivos
	function generateConf($file) {
		global $version;

		switch ($file) {
			case 'queues_additional.conf':
				return $this->generate_queues_additional($version);
				break;
			case 'queues_general_additional.conf':
				return $this->generate_queues_general_additional($version);
				break;
		}
	}

	function addQueuesGeneral($key, $value) {
		$this->_queues_general[] = array('key' => $key, 'value' => $value);
	}

	function addQueuesAdditional($section, $key, $value) {
		$this->_queues_additional[$section][] = array('key' => $key, 'value' => $value);
	}

	function generate_queues_additional($ast_version) {

		global $db;
		global $amp_conf;

		$additional = "";
		$output = "";
		// A Asterisk 1.4 no le gustan las asignaciones en blanco, así que no ponerlas
		//
		$ver12 = version_compare($ast_version, '1.4', 'lt');
		$ver16 = version_compare($ast_version, '1.6', 'ge');
		$ast_ge_14_25 = version_compare($ast_version,'1.4.25','ge');
		$ast_ge_18 = version_compare($ast_version,'1.8','ge');
		// Asterisk 12 eliminó eventwhencalled/eventmemberstatus (los eventos
		// siempre se envían) y Asterisk 21 eliminó monitor-type (solo MixMonitor):
		// app_queue registra "Unknown keyword" por cada uno de ellos en cada recarga
		$ast_ge_12 = version_compare($ast_version,'12','ge');
		$ast_ge_21 = version_compare($ast_version,'21','ge');
		
		// heredado, pero por si alguien lo usaba lo dejamos
		//TODO: abstraer getters/setters de la lógica de negocio
		$sql = "SELECT keyword,data FROM queues_details WHERE id='-1' AND keyword <> 'account'";
		$results = $db->getAll($sql, DB_FETCHMODE_ASSOC);
		if($db->IsError($results)) {
			die($results->getMessage());
		}
		foreach ($results as $result) {
			if (!$ver12 && trim($result['data']) == '') {
				continue;
			}
			$additional .= $result['keyword']."=".$result['data']."\n";
		}

		if ($ast_ge_14_25) {
			$devices = array();
			$device_results = core_devices_list('all','full',true);
			if (is_array($device_results)) {
				foreach ($device_results as $device) {
					if (!isset($devices[$device['user']]) && $device['devicetype'] == 'fixed') {
						$devices[$device['user']] = $device['dial'];
					}
				}
				unset($device_results);
			}
		}
		if ($amp_conf['USEQUEUESTATE'] || $ast_ge_14_25) {
			$users = array();
			$user_results = core_users_list();
			if (is_array($user_results)) {
				foreach ($user_results as $user) {
					$users[$user[0]] = $user[1];
				}
				unset($user_results);
			}
 		}
		$results = queues_list(true);
		foreach ($results as $result) {
			$output .= "[".$result[0]."]\n";

			// pasar el 2.º parámetro 'true' le indica a queues_get que devuelva solo los parámetros requeridos por queue_conf
			// y nada más
			//
			$results2 = queues_get($result[0], true);

			// memebers es un arreglo de miembros, así que lo apartamos y lo quitamos
			// y luego generamos cada uno más adelante
			//
			$members = $results2['member'];
			unset($results2['member']);

			foreach ($results2 as $keyword => $data) {
				if ($ver12){
					switch($keyword){
						case 'ringinuse': 
						case 'autofill': 
							break;
						case 'retry': 
							if ($data == 'none') {
								$data = 0;
							}
							// sin break, pasa al default (fallthrough)
						default:
							$output .= $keyword."=".$data."\n";
							break;
					}
				}else{
					switch($keyword){
						case (trim($data) == ''):
						case 'monitor-join': 
						case 'answered_elsewhere': 
						case 'skip_joinannounce': 
							break;
						case 'eventwhencalled':
						case 'eventmemberstatus':
							if ($ast_ge_12) {
								break;
							}
							$output .= $keyword."=".$data."\n";
							break;
						case 'monitor-format':
							if (!$ast_ge_21 && strtolower($data) != 'no'){
								$output .= "monitor-type=mixmonitor\n";
							}
							break;
						case 'announce-position':
							if ($ver16) {
								$output .= $keyword."=".$data."\n";
							}
							break;
						case 'retry': 
							if ($data == 'none') {
								$data = 0;
							}
							// sin break, pasa al default (fallthrough)
						default:
							if (strpos($keyword, 'cron_') === FALSE) {
								$output .= $keyword."=".$data."\n";
							}
							break;
					}
				}
			}
			
			// Ahora extraer todos los miembros, una línea por cada uno
			//
			if ($ast_ge_18 || $amp_conf['USEQUEUESTATE']) {
				foreach ($members as $member) {
					preg_match("/^[a-zA-Z].*\/([\d]+)\@*/",$member,$matches);
					if (isset($matches[1]) && isset($users[$matches[1]])) {
						$name = $users[$matches[1]];
						$name = str_replace(',','\,',$name);
            
						$qnostate = queues_get_qnostate($matches[1]);
						if ($qnostate == 'ignorestate') {
							issabelpbx_log(IPBX_LOG_NOTICE,"Ignoring State information for Queue Member: ".$matches[1]);
							$output .= "member=$member,$name\n";
						} else {
							$output .= "member=$member,$name,hint:".$matches[1]."@ext-local\n";
						}
					} else {
						$output .= "member=".$member."\n";
					}
				}
 			} else if ($ast_ge_14_25) {
				foreach ($members as $member) {
					preg_match("/^Local\/([\d]+)\@*/",$member,$matches);
					if (isset($matches[1]) && isset($devices[$matches[1]])) {
						$name = $users[$matches[1]];
						$name = str_replace(',','\,',$name);
						$qnostate = queues_get_qnostate($matches[1]);
						if ($qnostate == 'ignorestate') {
							issabelpbx_log(IPBX_LOG_NOTICE,"Ignoring State information for Queue Member: ".$matches[1]);
							$output .= "member=$member,$name\n";
						} else {
							$output .= "member=$member,$name,".$devices[$matches[1]]."\n";
						}
					} else {
						$output .= "member=".$member."\n";
					}
				}
			} else {
				foreach ($members as $member) {
					$output .= "member=".$member."\n";
				}
			}

			if (isset($this->_queues_additional[$result[0]])) {
				foreach($this->_queues_additional[$result[0]] as $qsetting) {
					$output .= $qsetting['key'] . "=" . $qsetting['value'] . "\n";
				}
			}

			$output .= $additional."\n";
		}

		// Antes de devolver los resultados, hacer una comprobación de integridad para ver
		// si hay grabaciones compuestas truncadas y, de ser así,
		// crear una notificación.
		//
		$nt = notifications::create($db);

		$compound_recordings = queues_check_compoundrecordings();
		if (empty($compound_recordings)) {
			$nt->delete('queues', 'COMPOUNDREC');
		} else {
			$str = __('Warning, there are compound recordings configured in '
				. 'one or more Queue configurations. Queues can not play these '
				. 'so they have been truncated to the first sound file. You '
				. 'should correct this problem.<br />Details:<br /><br />');
			foreach ($compound_recordings as $item) {
				$str .= sprintf(__("Queue - %s (%s): %s<br />"), $item['extension'], $item['descr'], $item['error']);
			}
			$nt->add_error('queues', 'COMPOUNDREC', __("Compound Recordings in Queues Detected"), $str);
		}
		return $output;
	}

	function generate_queues_general_additional($ast_version) {
		$output = '';

		if (isset($this->_queues_general) && is_array($this->_queues_general)) {
			foreach ($this->_queues_general as $values) {
				$output .= $values['key']."=".$values['value']."\n";
			}
		}
		return $output;
	}
}
?>
