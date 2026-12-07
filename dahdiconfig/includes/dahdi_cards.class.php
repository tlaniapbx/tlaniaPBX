<?php
/*
 * Tlania PBX
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Modified by Tlania: privileged helper for root-owned files; Spanish defaults; Mexican tone region by default.
 * Modifications Copyright (c) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * /etc/dahdi (salvo system.conf), /etc/modprobe.d/dahdi.conf y /etc/wanpipe son de root: root carga
 * los módulos que lista /etc/dahdi/modules y modprobe aplica dahdi.conf. La página no
 * los escribe ni ejecuta dahdi_genconf (renombra dentro de /etc/dahdi) como el usuario web: se lo
 * pide al helper privilegiado de tlania-system, que valida cada valor.
 * Devuelve el código de salida del helper; $output recibe lo que imprimió.
 */
if (!function_exists('dahdiconfig_privileged')) {
	function dahdiconfig_privileged(array $args, &$output = NULL) {
		$output = '';
		$proc = @proc_open(array_merge(array('/usr/bin/tlania-helper', 'dahdiconfig'), $args),
			array(0 => array('file', '/dev/null', 'r'), 1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes);
		if (!is_resource($proc)) {
			$output = 'cannot run /usr/bin/tlania-helper';
			return -1;
		}
		$output = trim(stream_get_contents($pipes[1])."\n".stream_get_contents($pipes[2]));
		fclose($pipes[1]);
		fclose($pipes[2]);
		return proc_close($proc);
	}
}

/**
* DAHDI CARDS
*
* Esta clase contiene todas las funciones necesarias para administrar el hardware DAHDi.
*/
class dahdi_cards {
	public $original_global = array();
	public $original_modprobe = array();
	public $original_system = array();
	public $systemsettings_conf = '';
	// el /etc/dahdi/modules de root que reescribe el helper (siempre esa ruta, no DAHDIMODULESLOC)
	public $root_modules_file = '/etc/dahdi/modules';
	public $has_echo_can = false;
	private $analog_ports = array();	// almacena la información de todos los puertos analógicos
	private $systemsettings = array(
		'tone_region' => 'mx'
	);
	private $modprobe = array(		// arreglo de valores de modprobe
		'module_name'=>'wctdm24xxp',
		'opermode_checkbox'=>FALSE,
		'opermode'=>'USA',
		'alawoverride_checkbox'=>FALSE,
		'alawoverride'=>0,
		'fxs_honor_mode_checkbox'=>FALSE,
		'fxs_honor_mode'=>0,
		'boostringer_checkbox'=>FALSE,
		'boostringer'=>0,
		'fastringer_checkbox'=>FALSE,
		'fastringer'=>0,
		'lowpower_checkbox'=>FALSE,
		'lowpower'=>0,
		'ringdetect_checkbox'=>FALSE,
		'ringdetect'=>0,
		'mwi_checkbox'=>FALSE,
		'mwi'=>'none',
		'neon_voltage'=>'',
		'neon_offlimit'=>'',
		'echocan_nlp_type'=>0,
		'echocan_nlp_threshold'=>'',
		'echocan_nlp_max_supp'=>'',
		'mode_checkbox' => FALSE,
		'mode'=>'any',
		'defaultlinemode_checkbox' => FALSE,
		'defaultlinemode' => 'T1'
	);
	private $globalsettings = array(		// arreglo global de valores
		'language'=>'es',		// igual que "defaultlanguage = es" de asterisk.conf
		'busydetect'=>'yes',
		'busycount'=>'10',
		'usecallerid'=>'yes',
		'callwaiting'=>'yes',
		'usecallingpres'=>'yes',
		'threewaycalling'=>'yes',
		'transfer'=>'yes',
		'cancallforward'=>'yes',
		'callreturn'=>'yes',
		'echocancel'=>'yes',
		'echocancelwhenbridged'=>'no',
		'echotraining'=>'no',
		'immediate'=>'no',
		'faxdetect'=>'no',
		'rxgain'=>'0.0',
		'txgain'=>'0.0'
	);
	private $configured_hdwr = array(); 	// El hardware ya configurado
	private $channels = array();
	private $chan_dahdi_conf;		// /etc/asterisk/chan_dahdi_additional.conf
	private $dahdi_scan;			// La salida de un escaneo de DAHDi
	private $detected_hdwr = array();	// Hardware existente en el sistema
	private $drivers_list = array(); // Lista de drivers disponibles
	private $echocans = array(		// Lista de posibles cancelaciones de eco
		'mg2'=>0,
		'kb1'=>1,
		'sec'=>2,
		'sec2'=>3,
		'hpec'=>4
	);
	private $error_msg = '';		// El último mensaje de error
	private $fxo_ports = array();
	private $fxs_ports = array();
	private $groups = array();		// Grupos de DAHDi
	private $hardware = array();
	private $has_analog_hdwr = FALSE;	// Si el sistema tiene hardware analógico
	private $has_vpm = FALSE;		// Si el sistema tiene cancelación de eco
	private $has_digital_hdwr = FALSE;	// Si el sistema tiene hardware digital
	private $has_gsm_hdwr = FALSE;	// Si el sistema tiene hardware digital
	private $hdwr_changes = FALSE;		// Si el hardware ha cambiado desde la última configuración
	private $module_name = 'wctdm24xxp';	// El módulo usado
	private $ports_signalling = array(	// La señalización de los puertos
		'ls' => array(),
		'ks' => array()
	);
	private $spancount = array();		// Por ubicación
	private $spans = array();		// Los spans actuales
	private $system_conf;			// /etc/dahdi/system.conf
	private $header;    //encabezado del archivo de configuración
	public $modules = array();

	/**
	 * Constructor
	 */
	public function __construct () {
		foreach (glob(dirname(dirname(__FILE__))."/modules/*.module") as $filename) {
			require_once($filename);
			$name = basename($filename,'.module');
			if (class_exists('dahdi_'.$name)) {
				$class = 'dahdi_'.$name;
				$this->modules[$name] = new $class();
			}
		}

		global $amp_conf;
		if (!is_file($amp_conf['DAHDISYSTEMLOC']) && file_exists('/usr/sbin/dahdi_genconf')) {
			if(file_exists('/etc/dahdi/system.conf') && is_readable('/etc/dahdi/system.conf')) {
				$contents = file_get_contents('/etc/dahdi/system.conf');
				if(empty($contents)) {
					dahdiconfig_privileged(array('--genconf'));
				}
			} else {
				dahdiconfig_privileged(array('--genconf'));
			}
		}

		$this->check_file_ownership();

		//Lee los módulos activos disponibles
		if(file_exists($amp_conf['DAHDIMODULESLOC'])) {
			$handle = fopen($amp_conf['DAHDIMODULESLOC'], "r");
			while (($buffer = fgets($handle, 4096)) !== false) {
				if(!preg_match('/#/',$buffer)) {
					$buffer = trim($buffer);
					if(!empty($buffer)) {
						$this->drivers_list[] = $buffer;
					}
				}
			}
			fclose($handle);

		}

		$this->header = array();
		$this->header[] = "# -------------------------------------------------------------------------------;";
		$this->header[] = "# Do NOT edit this file as it is auto-generated by TlaniaPBX. All modifications to ;";
		$this->header[] = "# this file must be done via the web gui. There are alternative files to make    ;";
		$this->header[] = "# custom modifications in the matching *_custom.conf file.                       ;";
		$this->header[] = "# -------------------------------------------------------------------------------;";
		$this->header[] = "#";
		$this->header[] = "";

		$this->header = implode("\n", $this->header);

		$this->original_global = array_keys($this->globalsettings);
		$this->original_modprobe = array_keys($this->modprobe);
		$this->original_system = array_keys($this->systemsettings);

		$this->load();
	}

	/**
	 * Aviso de dueño de los archivos DAHDI. system.conf es del usuario web (el hook de dahdiconfig
	 * se lo da en 'amportal chown'); /etc/dahdi/modules y /etc/modprobe.d/dahdi.conf deben ser de
	 * root y la página los cambia con el helper privilegiado, así que 'amportal chown' no aplica.
	 */
	public function check_file_ownership() {
		global $amp_conf, $db;
		$nt =& notifications::create($db);
		$me = $amp_conf['AMPASTERISKUSER'];
		$owners = array($amp_conf['DAHDISYSTEMLOC'] => $me, $amp_conf['DAHDIMODULESLOC'] => 'root',
			$amp_conf['DAHDIMODPROBELOC'] => 'root');
		$check = array_keys($owners);
		foreach($check as $list) {
			// Sin DAHDI instalado los archivos no existen: no hay nada que revisar.
			if (!file_exists($list)) {
				continue;
			}
			$owner = $owners[$list];
			$id = str_replace("/","",$list);
			$o = posix_getpwuid(fileowner($list));
			if($o !== false && $o['name'] == $owner) {
				if($nt->exists('dahdiconfig', $id)) {
					$nt->delete('dahdiconfig', $id);
				}
			} elseif($owner == 'root') {
				$nt->add_error('dahdiconfig', $id, sprintf(__('File %s is not owned by %s'), $list, 'root'), sprintf(__("Root loads kernel modules according to this file and the DAHDi Config Module changes it through the Tlania privileged helper. As root, run 'chown root:root %s'"), $list), "", false, true);
			} else {
				$nt->add_error('dahdiconfig', $id, sprintf(__('File %s is not owned by %s'), $list, $me), sprintf(__("Please run '%s', then go back into the DAHDi Config Module"),'amportal chown'), "", false, true);
			}
		}
	}

	/*
	 * Controladores DAHDI que el helper de tlania-system conoce siempre (dahdi_known_modules() en
	 * setup/usr/share/tlania/privileged/dahdiconfig; tests/dahdiconfig_privileged_test.php compara
	 * las dos listas). Además conoce los módulos activos de /etc/dahdi/modules. Un módulo
	 * comentado que no está aquí no se puede activar desde la página: lo agrega root a mano.
	 */
	const KNOWN_DRIVERS = array(
		'dahdi', 'dahdi_dummy', 'dahdi_dynamic', 'dahdi_dynamic_eth', 'dahdi_dynamic_ethmf',
		'dahdi_dynamic_loc', 'dahdi_transcode', 'dahdi_vpmadt032_loader',
		'dahdi_echocan_hpec', 'dahdi_echocan_jpah', 'dahdi_echocan_kb1', 'dahdi_echocan_mg2',
		'dahdi_echocan_oslec', 'dahdi_echocan_sec', 'dahdi_echocan_sec2',
		'pciradio', 'tor2', 'wcopenpci', 'wctc4xxp', 'wcb4xxp', 'wcfxo', 'wctdm', 'wctdm24xxp',
		'wcaxx', 'wct1xxp', 'wct4xxp', 'wcte11xp', 'wcte12xp', 'wcte13xp', 'wcte43x',
		'xpp', 'xpp_usb', 'xpd_fxs', 'xpd_fxo', 'xpd_pri', 'xpd_bri', 'xpd_echo',
		'opvxd115', 'opvxa24xx', 'opvxa1200', 'zaphfc', 'tor3e', 'r1t1', 'rxt1', 'rcbfx',
	);

	/**
	 * Módulos de /etc/dahdi/modules en orden: NOMBRE => status (activo), type (ud si la línea de
	 * arriba es "# UserDefined", si no sys) y can_enable (activo o controlador conocido por el
	 * helper). Una línea de módulo es "nombre" o "#nombre" (comentado), con o sin comentario al
	 * final ("nombre  # nota"), la misma regla que el helper; lo demás son comentarios.
	 */
	public function get_all_modules() {
		global $amp_conf;
		$module_file = is_readable($amp_conf['DAHDIMODULESLOC']) ? file_get_contents($amp_conf['DAHDIMODULESLOC']) : '';
		$list = explode("\n", str_replace("\r", '', $module_file));
		$modules = array();
		$prev = '';
		foreach($list as $item) {
			$item = trim($item);
			if(preg_match('/^(#?)([a-z0-9_]{1,64})(\s+#.*)?$/D', $item, $m) && !isset($modules[$m[2]])) {
				$active = ($m[1] === '');
				$modules[$m[2]] = array('status' => $active, 'type' => ($prev == '# UserDefined') ? 'ud' : 'sys',
					'can_enable' => $active || in_array($m[2], self::KNOWN_DRIVERS, true));
			}
			if($item !== '') {
				$prev = $item;
			}
		}
		return $modules;
	}

	/**
	 * Calc Bchan Fxx
	 *
	 * Calcula las cadenas bchan y fxx para un span dado
	 */
	public function calc_bchan_fxx($num,$signalling=NULL,$startchan=NULL,$usedchans=NULL) {
		$span = $this->spans[$num];

		$y = !empty($startchan) ? $startchan : $span['min_ch'];
		$x = !empty($usedchans) ? ($y + $usedchans) -1 : ($y + $span['totchans'])-1;
		$r = $span['reserved_ch'];
		$u = !empty($usedchans) ? $usedchans - 1 : ($y + $span['totchans']);

		$x = (((($y < $r) && ($x > $r)) || ($r == ($span['min_ch']+$u))) && ($u+1 < $span['totchans'])) ? $x+1 : $x;

		$x = ($x <= $span['max_ch']) ? $x : $span['max_ch'];

		$span['signalling'] = !empty($span['signalling']) ? $span['signalling'] : 'pri_net';
		$sig = !empty($signalling) ? $signalling : $span['signalling'];
		if(substr($sig,0,3) == 'pri' || substr($sig,0,3) == 'bri') {
			$o = "";
			for($i=$y;$i<=$x;$i++) {
				switch($i) {
					case $y:
					$o .= ($r != $i) ? $i : '';
					break;
					case $r - 1:
					$o .= "-".$i;
					break;
					case $r + 1:
					$o .= ($r != $y) ? ",".$i : $i;
					break;
					case $x:
					$o .= ($r != $i) ? "-".$i : '';
					break;
				}
			}
		} else {
			if($x == $r) {
				$o = $y;
			} else {
				$o = $y . "-" . $x;
			}
		}
		return array(
			'fxx' => $o,
			'endchan' => ($x == $r) ? $y : $x,
			'startchan' => $y
		);
	}

	/**
	 * Detect Hardware Changes
	 *
	 * Compara el hardware conocido con el hardware actual del sistema e informa
	 * si hay cambios
	 *
	 * @access public
	 * @return bool
	 */
	public function detect_hdwr_changes() {
		if ( count($this->detected_hdwr) != count($this->configured_hdwr)) {
			return TRUE;
		}

		foreach ($this->detected_hdwr as $location=>$detected) {
			if ( ! isset($this->configured_hdwr[$location])) {
				return TRUE;
			}

			$configured = $this->configured_hdwr[$location];

			$fields = array('device', 'basechan', 'type');
			foreach ($fields as $fld) {
				if ($configured[$fld] == $detected[$fld]) {
					continue;
				}

				if ($fld == 'analog' && $detected[$fld] == 'analog') {
					if (gettype($configured[$fld]) != gettype($detected[$fld])) {
						return TRUE;
					} else if (count($configured[$fld]) != count($detected[$fld])) {
						return TRUE;
					}


					for($i=0; $i<count($detected['port']); $i++) {
						if ($configured['port'][$i] == $detected['port'][$i]) {
							continue;
						}

						return TRUE;
					}

					continue;
				}

				return TRUE;
			}
		}

		return FALSE;
	}

	public function get_drivers_list() {
		return $this->drivers_list;
	}

	/**
	 * Get Advanced
	 *
	 * Obtiene un parámetro avanzado
	 */
	public function get_globalsettings($param) {
		return isset($this->globalsettings[$param]) ? $this->globalsettings[$param] : '';
	}

	public function get_systemsettings($param) {
		return isset($this->systemsettings[$param]) ? $this->systemsettings[$param] : '';
	}

	public function get_modprobe($param) {
		return isset($this->modprobe[$param]) ? $this->modprobe[$param] : '';
	}

	/**
	 * Get All Advanced
	 *
	 * Obtiene todos los parámetros avanzados
	 */
	public function get_all_globalsettings() {
		return $this->globalsettings;
	}

	public function get_all_systemsettings() {
		return $this->systemsettings;
	}

	public function get_all_modprobe($module=NULL) {
		if($module == 'wctc4xxp') {
			$o = array();
			$o['module_name'] = $module;
			$o['mode'] = $this->modprobe['mode'];
			$o['mode_checkbox'] = $this->modprobe['mode_checkbox'];
			return $o;
		} else {
			$o = $this->modprobe;
			unset($o['mode']);
			unset($o['mode_checkbox']);
			return $o;
		}
	}

	/**
	 * Get Analog Ports
	 *
	 * Obtiene toda la información de los puertos analógicos
	 */
	public function get_analog_ports() {
		return $this->analog_ports;
	}

	/**
	 * Get Channels
	 *
	 * Obtiene el arreglo de canales
	 *
	 * @access public
	 * @return array
	 */
	public function get_channels() {
		return $this->channels;
	}

	/**
	 * Get Hardware
	 *
	 * Obtiene el arreglo de hardware
	 *
	 * @access public
	 * @return array
	 */
	public function get_hardware() {
		return $this->hardware;
	}

	/**
	 * Get FXO Ports
	 *
	 * Obtiene los puertos FXO
	 *
	 * @access public
	 * @return array
	 */
	public function get_fxo_ports() {
		return $this->fxo_ports;
	}

	/**
	 * Get FXS Ports
	 *
	 * Obtiene los puertos FXS
	 *
	 * @access public
	 * @return array
	 */
	public function get_fxs_ports() {
		return $this->fxs_ports;
	}

	/**
	 * Get FX(O|S)LS ports
	 *
	 * Obtiene todos los puertos FXO y FXS con señalización loop start
	 *
	 * @access public
	 * @return array
	 */
	public function get_ls_ports() {
		return $this->ports_signalling['ls'];
	}

	/**
	 * Get Port
	 *
	 * Obtiene el arreglo asociativo del puerto analógico asociado
	 * al número de puerto dado
	 */
	public function get_port($num) {
		return $this->analog_ports[$num];
	}

	/**
	 * Get Span Count
	 *
	 * Obtiene la cantidad de spans por ubicación
	 *
	 * @access public
	 * @return array
	 */
	public function get_span_count($loc) {
		return $this->spancount[$loc];
	}

	/**
	 * Get Spans
	 *
	 * Obtiene los spans digitales
	 *
	 * @access public
	 * @return array
	 */
	public function get_spans() {
		return $this->spans;
	}

	/**
	 * Get Span
	 *
	 * Obtiene un span digital y toda su información
	 */
	public function get_span($num) {
		return $this->spans[$num];
	}

	/**
	 * Has VPM
	 *
	 * Devuelve si las tarjetas tienen un módulo vpm
	 */
	public function has_vpm() {
		return $this->has_vpm;
	}

	/**
	 * Hardware Changes
	 *
	 * Devuelve si el hardware ha cambiado o no
	 *
	 * @access public
	 * @return bool
	 */
	public function hdwr_changes() {
		return $this->hdwr_changes;
	}

	/**
	 * Load
	 *
	 * Carga toda la información de las distintas ubicaciones (base de datos, system.conf, chan_dahdi.conf)
	 */
	public function load() {
		global $db;

		$this->read_configured_hdwr();
		$this->read_dahdi_scan();

		$this->hdwr_changes = $this->detect_hdwr_changes();
		if ($this->hdwr_changes && file_exists('/usr/sbin/dahdi_genconf') && file_exists('/usr/sbin/dahdi_cfg')) {
			dahdiconfig_privileged(array('--genconf'));
			$this->apply_dahdi_cfg();
			$this->read_dahdi_scan();
			$this->write_detected();
			$this->write_spans();
			$this->write_analog_signalling();
		}


		$this->read_system_conf();
		$this->read_chan_dahdi_conf();
		$this->read_dahdi_modprobe();
		$this->read_dahdi_globalsettings();
		$this->read_dahdi_systemsettings();
		$this->read_dahdi_analog();
		$this->read_dahdi_spans();
	}

	/**
	 * Apply DAHDi Config
	 *
	 * Aplica system.conf a los spans (dahdi_cfg) por medio del helper privilegiado: como usuario
	 * web dahdi_cfg falla sin aviso si /dev/dahdi/ctl no es suyo. Si falla deja un aviso con el
	 * mensaje del helper.
	 *
	 * @access public
	 * @return bool
	 */
	public function apply_dahdi_cfg() {
		global $db;
		$nt =& notifications::create($db);
		if(dahdiconfig_privileged(array('--cfg'), $output) != 0) {
			$nt->add_error('dahdiconfig', 'DAHDICFG', __('Unable to apply the DAHDi configuration (dahdi_cfg)'), sprintf(__("The Tlania privileged helper (tlania-system) refused or failed: %s"), $output), "", false, true);
			return false;
		}
		if($nt->exists('dahdiconfig', 'DAHDICFG')) {
			$nt->delete('dahdiconfig', 'DAHDICFG');
		}
		return true;
	}

	/**
	 * Read Configured Hardware
	 *
	 * Consulta la base de datos y lee el hardware configurado
	 */
	public function read_configured_hdwr() {
		global $db;

		$sql = "SELECT * FROM dahdi_configured_locations ORDER BY basechan";

		$results = $db->getAll($sql, DB_FETCHMODE_ASSOC);
		if (DB::IsError($results)) {
			die_tlaniapbx($results->getDebugInfo());
			return false;
		}

		foreach ($results as $row) {
			if ( ! isset($this->configured_hdwr[$row['location']])) {
				$this->configured_hdwr[$row['location']] = array();
			}

			$this->configured_hdwr[$row['location']]['device'] = $row['device'];
			$this->configured_hdwr[$row['location']]['basechan'] = $row['basechan'];
			$this->configured_hdwr[$row['location']]['type'] = $row['type'];
		}
	}

	/**
	 * Read DAHDi Advanced
	 *
	 * Carga toda la información de configuración de /etc/dahdi/system.conf
	 */
	public function read_dahdi_modprobe() {
		global $db;

		if(isset($_REQUEST['module_name'])) {
			$sql = "SELECT settings FROM dahdi_advanced_modules WHERE module_name = '".$db->escapeSimple($_REQUEST['module_name'])."'";
			$module_name = $_REQUEST['module_name'];
		} else {
			$sql = "SELECT settings FROM dahdi_advanced_modules WHERE module_name = '".$this->modprobe['module_name']."'";
			$module_name = $this->modprobe['module_name'];
		}
		$settings = sql($sql, 'getOne');
		if($settings) {
			$this->modprobe = json_decode($settings,TRUE);
			$this->modprobe['module_name'] = $module_name;
		}
	}

	public function read_all_dahdi_modprobe() {
		$sql = "SELECT module_name, settings FROM dahdi_advanced_modules";
		$settings = sql($sql, 'getAll', DB_FETCHMODE_ASSOC);
		if($settings) {
			return $settings;
		} else {
			return FALSE;
		}
	}

	public function read_dahdi_globalsettings() {
		$tone_sql = "SELECT keyword, val, default_val FROM dahdi_advanced WHERE type='chandahdi'";
		$settings = sql($tone_sql, 'getAll', DB_FETCHMODE_ASSOC);
		if($settings) {
			foreach($settings as $set) {
				$key = $set['keyword'];
				$this->globalsettings[$key] = isset($set['val']) ? $set['val'] : $set['default_val'];
			}
		}
	}

	public function read_dahdi_systemsettings() {
		$tone_sql = "SELECT keyword, val, default_val FROM dahdi_advanced WHERE type='system'";
		$settings = sql($tone_sql, 'getAll', DB_FETCHMODE_ASSOC);
		if($settings) {
			foreach($settings as $set) {
				$key = $set['keyword'];
				$this->systemsettings[$key] = isset($set['val']) ? $set['val'] : $set['default_val'];
			}
		}
	}

	public function read_dahdi_analog() {
		global $db;

		$sql = 'SELECT * FROM dahdi_analog';

		$results = $db->getAll($sql, DB_FETCHMODE_ASSOC);
		if (DB::IsError($results)) {
			die_tlaniapbx($results->getDebugInfo());
			return false;
		}

		foreach($results as $res) {
			$this->analog_ports[$res['port']] = $res;
			if ($res['signalling'] == 'ls') {
				$this->ports_signalling['ls'][] = $res['port'];
			} else {
				$this->ports_signalling['ks'][] = $res['port'];
			}
		}
	}

	/**
	 * Read DAHDi Spans
	 *
	 * Lee de la base de datos toda la información de dahdi_spans
	 */
	public function read_dahdi_spans() {
		global $db;

		$sql = 'SELECT * FROM dahdi_spans';

		$results = $db->getAll($sql, DB_FETCHMODE_ASSOC);
		if (DB::IsError($results)) {
			die_tlaniapbx($results->getDebugInfo());
			return false;
		}

		foreach ($results as $span) {
			foreach ($span as $key=>$val) {
				if ($val == '') {
					continue;
				}
				$this->spans[$span['span']][$key] = $val;
			}
			$this->spans[$span['span']]['context'] = (isset($this->spans[$span['span']]['context']) && !empty($this->spans[$span['span']]['context'])) ? $this->spans[$span['span']]['context'] : 'from-digital';
			if(!empty($this->spans[$span['span']]['additional_groups'])) {

			} else {
				$o = $this->calc_bchan_fxx($span['span']);
				$this->spans[$span['span']]['additional_groups'] = json_encode(array(0 => array(
					"group" => 0,
					"context" => 'from-digital',
					"usedchans" => $this->spans[$span['span']]['totchans'],
					"startchan" => $this->spans[$span['span']]['min_ch'],
					"endchan" => $this->spans[$span['span']]['max_ch'],
					"fxx" => $o['fxx']
				)));
			}
		}
	}

	/**
	 * Read System Conf
	 *
	 * Carga toda la información de configuración de /etc/dahdi/system.conf
	 */
	public function read_system_conf() {
		//return false;

		//TODO: bucle infinito
		$nomore = false;
		$ctr = 0;
		do {
			$this->systemsettings_conf = is_readable('/etc/dahdi/system.conf') ? file_get_contents('/etc/dahdi/system.conf') : false;
			if (! $this->systemsettings_conf) {
				return FALSE;
			}

			$lines = explode("\n", $this->systemsettings_conf);

			$hasaline = false;
			foreach ($lines as $line) {
				// es un comentario, como esta línea
				if (substr($line,0,1) == '#' || trim($line) == '') {
					continue;
				}
				$hasaline = true;
				break;
			}

			if ( ! $hasaline) {
				if(!file_exists('/usr/sbin/dahdi_genconf')) {
					break;
				}
				$return_var = dahdiconfig_privileged(array('--genconf'));
				if($return_var != 0) {
					//Si genconf devuelve un error debemos abortar; de lo contrario entraremos en un bucle infinito
					break;
				}
			}

			$ctr++;
			if ($ctr > 2) {
				$nomore = true;
			}
		} while ( !$hasaline || $nomore);

		if ( ! $hasaline) {
			return false;
		}

		for($i=0;$i<count($lines);$i++) {

			$line = $lines[$i];
			if ($line == '' || (strpos($line, '#') === 0)) {
				continue;
			}

			$begin = substr($line, 0, 5);
			switch($begin) {
				case 'fxoks':
				case 'fxsks':
					$ks_ports = explode('=',$line);
					$ks_ports = $ks_ports[1];
					$this->ports_signalling['ks'] = array_merge($this->ports_signalling['ks'], dahdi_chans2array($ks_ports));
				break;
				case 'fxols':
				case 'fxsls':
					$ls_ports = explode('=',$line);
					$ls_ports = $ls_ports[1];
					$this->ports_signalling['ls'] = array_merge($this->ports_signalling['ls'], dahdi_chans2array($ls_ports));
				break;
				case 'echoc': //cancelador de eco
					$this->has_echo_can = true;
				break;
				case 'span=':
					$info = explode('=', $line);
					list($num, $timing, $lbo, $framing, $coding) = explode(',', $info[1]);
					$spaninfo = explode(',', $info[1]);
					$yellow = isset($spaninfo[5]) ? $spaninfo[5] : '';
					$this->spans[$num]['timing'] = $timing;
					$this->spans[$num]['lbo'] = $lbo;
					$this->spans[$num]['framing'] = $framing;
					$this->spans[$num]['coding'] = $coding.(($yellow)?"/$yellow":"");
				break;
				default:
			}
		}

		// escribe echo can si no existe, solo para ABE ???
	}

	/**
	 * Read Chan Dahdi Conf
	 *
	 * Lee chan_dahdi_additional.conf y obtiene la información útil
	 */
	public function read_chan_dahdi_conf() {
		global $db;

		$sql = 'SELECT * FROM dahdi WHERE id = -1 AND keyword != "account" AND flags != 1';
		$results = $db->getAll($sql, DB_FETCHMODE_ASSOC);
		if (DB::IsError($results)) {
			return($results->getMessage());
		}

		$additional = array();
		foreach ($results as $result) {
			$additional[$result['keyword']] = $result['data'];
		}

		unset($results);
		unset($result);

		$sql = 'SELECT * FROM dahdi WHERE keyword != "account" and flags != 1';
		$results = $db->getAll($sql, DB_FETCHMODE_ASSOC);
		if (DB::IsError($results)) {
			return($results->getMessage());
		}

		$accounts = array();
		foreach ($results as $result) {
			if ( ! isset($accounts[$result['id']])) {
				$accounts[$result['id']] = array();
			}

			switch($result['keyword']) {
				case 'record_in':
				case 'record_out':
				case 'dial':
				break;
				default:
				$accounts[$result['id']][$result['keyword']] = $result['data'];
			}
		}

		unset($results);
		unset($result);
		unset($sql);

		foreach ($accounts as $account) {
			$account = array_merge($account, $additional);
			$this->channels[$account['channel']] = $account;
		}

		$sql = 'SELECT * FROM dahdi_spans';
		$results = $db->getAll($sql, DB_FETCHMODE_ASSOC);
		if (DB::IsError($results)) {
			die_tlaniapbx($results->getDebugInfo());
		}

		$flds = array('framing', 'signalling', 'coding', 'definedchans', 'switchtype', 'syncsrc', 'lbo', 'pridialplan', 'prilocaldialplan', 'additional_groups');
		foreach ($results as $span) {
			foreach ($flds as $fld) {
				if ( ! $span[$fld]) {
					continue;
				}

				$this->spans[$span['span']][$fld] = $span[$fld];

			}
		}

		return true;
	}

	/**
	 * Read DAHDi Scan
	 *
	 * Lee toda la información que entrega el script DAHDi Scan
	 */
	public function read_dahdi_scan() {
		if(!file_exists('/usr/sbin/dahdi_scan')) {
			return false;
		}
		exec('/usr/sbin/dahdi_scan',$dahdi_scan_output,$return_var);
		if($return_var != '0') {
			return false;
		}
		unset($this->fxo_ports);
		unset($this->fxs_ports);
		$this->fxo_ports = array();
		$this->fxs_ports = array();

		foreach ($dahdi_scan_output as $line) {
			if ($line == '') {
				continue;
			} else if (preg_match('/^\[([-a-zA-Z0-9_][-a-zA-Z0-9_]*)\]/', $line, $matches)) {
				$cxt = $matches[1];
				$cxts[$cxt] = array();
				continue;
			}

			list($var, $val) = explode('=', $line);

			if ($var == 'port' && strpos($val, 'FXO')) {
				$num = explode(',',$val);
				$num = $num[0];
				$this->fxo_ports[] = $num;
			} else if ($var == 'port' && strpos($val, 'FXS')) {
				$num = explode(',',$val);
				$num = $num[0];
				$this->fxs_ports[] = $num;
			}

			if ($var == 'type' && strpos($val,'analog') !== FALSE) {
				$this->has_analog_hdwr = TRUE;
			} else if ($var == 'type' && strpos($val, 'digital') !== FALSE) {
				$this->has_digital_hdwr = TRUE;
			}

			if($var == 'devicetype' && strpos($val,'W400') !== FALSE) {
				$this->has_gsm_hdwr = TRUE;
			}
		}

		/* Si hay un DAHDI_Dummy, no hay hardware que analizar */
		if (isset($cxts)) foreach ($cxts as $cxt) {
			if ((!array_key_exists('description', $cxt)) || (strpos($cxt['description'],'DAHDI_DUMMY') === false)) {
				continue;
			}
			return false;
		}

		$spans = dahdi_config2array($dahdi_scan_output);

		if (count($spans) == 0) {
			$this->has_digital_hdwr = FALSE;
			$this->has_analog_hdwr = FALSE;
			$this->has_gsm_hdwr = FALSE;
			return;
		}

		foreach ($spans as $key=>$span) {
			if (strpos($span['devicetype'], 'VPMADT032') !== FALSE) {
				$this->has_vpm = true;
			}

			if ($span['type'] == 'analog' && strpos($span['devicetype'],'W400') === FALSE) {
				$this->hardware[$span['location']] = array();
				$this->hardware[$span['location']]['device'] = $span['devicetype'];
				$this->hardware[$span['location']]['basechan'] = $span['basechan'];
				$this->hardware[$span['location']]['type'] = $span['type'];
				$this->detected_hdwr[$span['location']] = $this->hardware[$span['location']];
				continue;
			}



			if (strpos($span['description'], 'ztdummy') !== false) {
				continue;
			}

			$this->spans[$key] = array();
			foreach ($span as $attr=>$val) {
				$this->spans[$key]['dsid'] = $key;
				$this->spans[$key][$attr] = $span[$attr];
				$this->spans[$key]['type'] = (isset($this->spans[$key]['devicetype']) && ($this->spans[$key]['devicetype'] == 'W400')) ? 'gsm' : (isset($this->spans[$key]['type']) ? $this->spans[$key]['type'] : '');
				switch($attr) {
					case 'location':
						if ( ! isset($this->spancount[$val]) ) {
							$this->spancount[$val] = 0;
						}

						$this->spancount[$val]++;

						if (!isset($this->hardware[$val]) ) {
							$this->hardware[$val] = array();
							$this->hardware[$val]['device'] = $span['devicetype'];
							$this->hardware[$val]['basechan'] = $span['basechan'];
							$this->hardware[$val]['type'] = $span['type'];
							$this->detected_hdwr[$span['location']] = $this->hardware[$span['location']];
						}
					break;
					case 'totchans':
						list($dummy, $this->spans[$key]['spantype']) = explode('-',$span['type']);
						$this->spans[$key]['min_ch'] = $span['basechan'];
						$this->spans[$key]['max_ch'] = $span['basechan'] + $span['totchans'] - 1;

						switch ($span['totchans']) {
							case 2:
								$this->spans[$key]['definedchans'] = 1;
								$this->spans[$key]['reserved_ch'] = $span['basechan'] + 1;
							break;
							case 3:
								$this->spans[$key]['definedchans'] = 2;
								$this->spans[$key]['reserved_ch'] = $span['basechan'] + 2;
							break;
							case 24:
								$this->spans[$key]['definedchans'] = 23;
								$this->spans[$key]['reserved_ch'] = $span['basechan'] + 23;
							break;
							case 31:
								$this->spans[$key]['definedchans'] = 31;
								$this->spans[$key]['reserved_ch'] = $span['basechan'] + 15;
							break;
							default:
								$this->spans[$key]['definedchans'] = 0;
							break;
						}
					break;
					case 'lbo':
						switch($val){
							//TODO: ¿localizamos "feet"?
							case '0 db (CSU)/0-133 feet (DSX-1)':
								$this->spans[$key]['lbo'] = 0;
							break;
							case '133-266 feet (DSX-1)':
								$this->spans[$key]['lbo'] = 1;
							break;
							case '266-399 feet (DSX-1)':
								$this->spans[$key]['lbo'] = 2;
							break;
							case '399-533 feet (DSX-1)':
								$this->spans[$key]['lbo'] = 3;
							break;
							case '533-655 feet (DSX-1)':
								$this->spans[$key]['lbo'] = 4;
							break;
							case '-7.5db (CSU)':
								$this->spans[$key]['lbo'] = 5;
							break;
							case '-15db (CSU)':
								$this->spans[$key]['lbo'] = 6;
							break;
							case '-22.5db (CSU)':
								$this->spans[$key]['lbo'] = 7;
							break;
							default:
								$this->spans[$key]['lbo'] = 0;
							break;
						}
					break;
					default:
					break;
				}
			}
		}
	}

	/**
	 * Set Analog Signalling
	 *
	 * Toma el número de puerto y la señalización (ls/ks) y actualiza el
	 * arreglo ports_signalling
	 */
	public function set_analog_signalling($num, $port) {
		$opp = ($port['signalling'] == 'ks') ? 'ls' : 'ks';
		$key = array_search($num, $this->ports_signalling[$opp]);
		if ($key) {
			unset($this->ports_signalling[$opp][$key]);
		}

		if ( ! in_array($num, $this->ports_signalling[$port['signalling']])) {
			$this->ports_signalling[$port['signalling']][] = $num;
		}

		$this->analog_ports[$num]['group'] = $port['group'];
		$this->analog_ports[$num]['context'] = $port['context'];

		needreload();
	}

	/**
	 * Update DAHDi Advanced
	 *
	 * Actualiza la base de datos de dahdi advanced y luego actualiza los archivos correspondientes
	 *
	 * @access public
	 * @param array $params Un arreglo de parámetros
	 * @return bool
	 */
	public function update_dahdi_modprobe($params) {
		global $db;

		if(isset($params['module_name'])) {
			$module_name = $params['module_name'];
			unset($params['module_name']);
			$sql = "REPLACE INTO dahdi_advanced_modules (module_name, settings) VALUES ('".$db->escapeSimple($module_name)."', '".$db->escapeSimple(json_encode($params))."')";
			sql($sql);
			needreload();
		}
	}

	public function update_dahdi_modules($params) {
		global $db;

		//Me pregunto si deberíamos escribir esto en la DB... pero no.
		//Deberíamos escribirlo directamente en el archivo, porque si el usuario cambia cosas manualmente necesitamos conocer esos cambios al instante.
		//Agregaremos aquí la función de escritura y las haremos funciones separadas por si queremos cambiar esto en el futuro.
		$this->write_dahdi_modules($params);
	}

	public function update_dahdi_globalsettings($params) {
		global $db;
		foreach($params as $k => $v) {
			if(isset($v) && ($v != "")) {
				$additional = array_key_exists($k,$this->globalsettings) ? 0 : 1;
				$sql = "REPLACE INTO dahdi_advanced (val, keyword, additional, type) VALUES ('".$db->escapeSimple($v)."', '".$db->escapeSimple($k)."', ".$additional.", 'chandahdi')";
				sql($sql);
				needreload();
			}
		}
	}

	public function update_dahdi_systemsettings($params) {
		global $db;
		foreach($params as $k => $v) {
			if(isset($v) && ($v != "")) {
				$additional = array_key_exists($k,$this->systemsettings) ? 0 : 1;
				$sql = "REPLACE INTO dahdi_advanced (val, keyword, additional, type) VALUES ('".$db->escapeSimple($v)."', '".$db->escapeSimple($k)."', ".$additional.", 'system')";
				sql($sql);
				needreload();
			}
		}
	}

	/**
	 * Update Span
	 *
	 * Actualiza la información del span y la escribe en los archivos correspondientes
	 */
	public function update_span($editspan) {
		$num = $editspan['span'];

		if ($editspan['fac'] == 'CCS/HDB3/CRC4') {
			$this->spans[$num]['framing'] = 'CCS/HDB3';
			$this->spans[$num]['coding'] = 'CRC4';
		} else {
			list($framing, $coding) = explode('/',$editspan['fac']);
			$this->spans[$num]['framing'] = $framing;
			$this->spans[$num]['coding'] = $coding;
		}

		$this->spans[$num]['fac'] = $editspan['fac'];
		$this->spans[$num]['signalling'] = $editspan['signalling'];
		$this->spans[$num]['syncsrc'] = $editspan['syncsrc'];
		$this->spans[$num]['switchtype'] = $editspan['switchtype'];
		$this->spans[$num]['lbo'] = $editspan['lbo'];
		$this->spans[$num]['pridialplan'] = $editspan['pridialplan'];
		$this->spans[$num]['prilocaldialplan'] = $editspan['prilocaldialplan'];
		$this->spans[$num]['group'] = $editspan['group'];
		$this->spans[$num]['context'] = $editspan['context'];
		$this->spans[$num]['reserved_ch'] = $editspan['reserved_ch'];
		$this->spans[$num]['priexclusive'] = $editspan['priexclusive'];
		$this->spans[$num]['rxgain'] = !empty($editspan['rxgain']) ? $editspan['rxgain'] : '0.0';
		$this->spans[$num]['txgain'] = !empty($editspan['txgain']) ? $editspan['txgain'] : '0.0';
		$this->spans[$num]['additional_groups'] = !empty($editspan['additional_groups']) ? $editspan['additional_groups'] : json_encode(array());

		$this->write_spans();
		$this->write_system_conf();

		needreload();
	}

	/**
	 * Write Analog Signalling
	 *
	 * Toma los puertos analógicos y los escribe en la tabla dahdi_analog
	 */
	public function write_analog_signalling() {
		global $db;

		$sql = 'TRUNCATE dahdi_analog';

		$result = $db->query($sql);
		if (DB::IsError($result)) {
			die_tlaniapbx($result->getDebugInfo());
		}
		unset($result);

		$ports = array();
		foreach ($this->fxo_ports as $fxo) {
			if (in_array($fxo, $this->ports_signalling['ls'])) {
				$sig = 'ls';
			} else {
				$sig = 'ks';
			}

			$group = (isset($this->analog_ports[$fxo]['group']))?$this->analog_ports[$fxo]['group']:0;
			$context = (isset($this->analog_ports[$fxo]['context']))?$this->analog_ports[$fxo]['context']:'from-analog';

			$ports[] = "($fxo, 'fxo', '$sig', '".$db->escapeSimple($group)."', '".$db->escapeSimple($context)."')";
		}

		foreach ($this->fxs_ports as $fxs) {
			if (in_array($fxs, $this->ports_signalling['ls'])) {
				$sig = 'ls';
			} else {
				$sig = 'ks';
			}

			$group = (isset($this->analog_ports[$fxs]['group']))?$this->analog_ports[$fxs]['group']:0;
			$context = (isset($this->analog_ports[$fxs]['context']))?$this->analog_ports[$fxs]['context']:'from-analog';

			$ports[] = "($fxs, 'fxs', '$sig', '".$db->escapeSimple($group)."', '".$db->escapeSimple($context)."')";
		}

		if (sizeof($ports) <= 0) {
			return true;
		}

		$sql = 'INSERT INTO dahdi_analog (port, type, signalling, `group`, context) VALUES '.implode(', ',$ports);

		$result = $db->query($sql);
		if (DB::IsError($result)) {
			die_tlaniapbx($result->getDebugInfo());
		}

		return true;
	}

	/**
	 * Write Detected
	 *
	 * Escribe el hardware detectado en la tabla dahdi_configured_locations
	 */
	public function write_detected() {
		global $db;

		$sql = "TRUNCATE TABLE dahdi_configured_locations";
		$result = $db->query($sql);
		if (DB::IsError($result)) {
			die_tlaniapbx($result->getDebugInfo());
		}
		unset($result);

		//Si no hay hardware recién detectado
		//devuelve false; de lo contrario fallará
		//al intentar agregar nada a la db
		//hay que vaciar las ubicaciones configuradas en cualquier caso
		//de lo contrario nuestros grupos no se regeneran
		if(empty($this->detected_hdwr)) {
			return false;
		}

		$flds = array('location', 'device', 'basechan', 'type');
		$inserts = array();
		foreach ($this->detected_hdwr as $loc=>$hdwr) {
			$insert = array();
			foreach ($flds as $fld) {
				if ($fld == 'location') {
					$insert[] = "'$loc'";
				} else {
					$insert[] = "'{$hdwr[$fld]}'";
				}
			}

			$inserts[] = '('.implode(', ',$insert).')';
		}
		$sql = 'INSERT INTO dahdi_configured_locations ('.implode(', ',$flds).') VALUES '.implode(', ',$inserts);

		$result = $db->query($sql);
		if (DB::IsError($result)) {
			die_tlaniapbx($result->getDebugInfo());
		}

		return true;
	}

	/**
	 * Write Spans
	 *
	 * Escribe los spans actuales en la base de datos
	 */
	public function write_spans() {
		global $db;

		$sql = "TRUNCATE dahdi_spans";
		$result = $db->query($sql);
		if (DB::IsError($result)) {
			die_tlaniapbx($result);
		}
		unset($result);

		$flds = array('span', 'manufacturer', 'framing', 'definedchans', 'coding', 'signalling', 'switchtype', 'syncsrc', 'lbo', 'pridialplan', 'prilocaldialplan', 'group', 'context', 'reserved_ch', 'priexclusive','additional_groups','type','txgain','rxgain');

		$sql = 'INSERT INTO dahdi_spans (`'.implode('`, `',$flds).'`) VALUES ';

		$inserts = array();
		foreach ($this->spans as $key=>$span) {
			$values = array();
			if(preg_match('/(.*)\-.*/i',$span['type'],$matches)) {
				$span['type'] = $matches[1];
			}
			foreach ($flds as $fld) {
				if ($fld == 'span') {
					$values[] = "'$key'";
				} else {
					$values[] = "'{$span[$fld]}'";
				}
			}

			$inserts[] = '('.implode(', ',$values).')';
			unset($values);
		}
		$sql .= implode(', ', $inserts);

		$result = $db->query($sql);
		if (DB::IsError($result)) {
			//die_tlaniapbx($result->getDebugInfo());
		}
		unset($result);
	}

	/**
	 * Write System Conf
	 *
	 * Toma toda la información recibida y escribe un nuevo /etc/dahdi/system.conf
	 */
	public function write_system_conf() {
		$fxx = array();
		$output = array();
		$bchan = '';
		$dchan = '';
		$hardhdlc = '';

		global $amp_conf;
		$file = $amp_conf['DAHDISYSTEMLOC'];

		global $db;
		$nt =& notifications::create($db);
		if ( ! is_writable($file)) {
			$nt->add_error('dahdiconfig', 'SYSTEMCONF', sprintf(__('Unable to write to %s'),$file), sprintf(__("Please change permissions on %s"),$file), "", false, true);
			return false;
		} else {
			if($nt->exists('dahdiconfig', 'SYSTEMCONF')) {
				$nt->delete('dahdiconfig', 'SYSTEMCONF');
			}
		}

		foreach ($this->spans as $num=>$span) {
			if (empty($span['signalling'])) {
				continue;
			}
			if ($span['type'] == 'gsm') {
				//continue;
			}

			$span['fac'] = str_replace('/',',',$span['framing']).','.$span['coding'];
			$span['lbo'] = ($span['lbo']) ? $span['lbo'] : 0;
			$span['syncsrc'] = (isset($span['syncsrc'])) ? $span['syncsrc'] : 1;

			$spanline = "{$num},{$span['syncsrc']},{$span['lbo']},{$span['fac']}";

			if ($span['type'] != 'gsm') {
				$output[] = "span={$spanline}";
			}
			$ofxx = $this->calc_bchan_fxx($num);
			$chan = $ofxx['fxx'];
			if ( substr($span['signalling'],0,3) != 'pri' && substr($span['signalling'],0,3) != 'bri' && substr($span['signalling'],0,3) != 'gsm') {
				if (substr($span['signalling'],0,2) == 'fx') {
					$fx = str_replace('_','',$span['signalling']);
				} else {
					$fx = 'e&m';
				}
				$data = json_decode($span['additional_groups'], true);
				foreach($data as $s){
					if (strtolower($s['group'] == 's')){
						continue;
					}
					if ($fxx[$fx]) {
						$fxx[$fx] .= $s['startchan'].'-'.$s['endchan'];
					} else {
						$fxx[$fx] = $s['startchan'].'-'.$s['endchan'].',';
					}
				}

			} else if (substr($span['signalling'],0,3) == 'pri' && !preg_match('/sangoma/i',$span['manufacturer'])) {
				$bchan .= ($bchan) ? ",$chan" : "$chan";
				$dchan .= ($dchan) ? ",{$span['reserved_ch']}" : "{$span['reserved_ch']}";
			} else {
				$bchan .= ($bchan) ? ",$chan" : "$chan";
				$hardhdlc .= ($hardhdlc) ? ",{$span['reserved_ch']}" : "{$span['reserved_ch']}";
			}

			$this->spans[$num]['dahdichanstring'] = $chan;
		}

		foreach ($fxx as $e=>$val) {
			$output[]  = "$e={$val}";
			$output[]  = 'echocanceller='.$amp_conf['DAHDIECHOCAN'].','.$val;

		}

		if ($bchan) {
			$output[] = "bchan={$bchan}";
		}

		if ($dchan) {
			$output[]  = "dchan={$dchan}";
		}

		if ($hardhdlc) {
			$output[]  = "hardhdlc={$hardhdlc}";
		}

		$fxols = array();
		$fxoks = array();
		$fxsls = array();
		$fxsks = array();

		foreach ($this->fxo_ports as $fxo) {
			if (in_array($fxo, $this->ports_signalling['ls'])) {
				$fxols[] = $fxo;
			} else {
				$fxoks[] = $fxo;
			}
		}

		foreach ($this->fxs_ports as $fxs) {
			if (in_array($fxs, $this->ports_signalling['ls'])) {
				$fxsls[] = $fxs;
			} else {
				$fxsks[] = $fxs;
			}
		}

		if ($fxols) {
			$output[] = "fxsls=".dahdi_array2chans($fxols);
			$output[]  = 'echocanceller='.$amp_conf['DAHDIECHOCAN'].','.dahdi_array2chans($fxols);

		}
		if ($fxoks) {
			$output[] = "fxsks=".dahdi_array2chans($fxoks);
			$output[]  = 'echocanceller='.$amp_conf['DAHDIECHOCAN'].','.dahdi_array2chans($fxoks);

		}
		if ($fxsls) {
			$output[] = "fxols=".dahdi_array2chans($fxsls);
			$output[]  = 'echocanceller='.$amp_conf['DAHDIECHOCAN'].','.dahdi_array2chans($fxsls);
		}
		if ($fxsks) {
			$output[] = "fxoks=".dahdi_array2chans($fxsks);
			$output[]  = 'echocanceller='.$amp_conf['DAHDIECHOCAN'].','.dahdi_array2chans($fxsks);

		}

		$output[] = "loadzone={$this->systemsettings['tone_region']}";
		$output[] = "defaultzone={$this->systemsettings['tone_region']}";

		foreach($this->get_all_systemsettings() as $k => $v) {
			if(!in_array($k,$this->original_system))
			$output[] = $k."=".$v;
		}

		$output = implode("\n", $output);
		file_put_contents($file,$this->header.$output);

		return true;
	}

	public function write_modules() {
		foreach($this->modules as $mod_name => $module) {
			if(method_exists($module,'get_filename')) {
				foreach($module->get_filename() as $file) {
					if(method_exists($module,'generateConf')) {
						$module->generateConf($file);
					}
				}
			}
		}
		return true;
	}

	/**
	 * Nombres de módulo del /etc/dahdi/modules de root, activos ("nombre") o comentados
	 * ("#nombre"), con o sin comentario al final ("nombre  # ..."): las líneas que el helper
	 * ubica en el archivo. Vacío si no se puede leer.
	 */
	public function read_root_module_names() {
		$names = array();
		$text = is_readable($this->root_modules_file) ? (string)@file_get_contents($this->root_modules_file) : '';
		foreach (explode("\n", str_replace("\r", '', $text)) as $line) {
			if (preg_match('/^#?([a-z0-9_]{1,64})(\s+#.*)?$/D', trim($line), $m)) {
				$names[$m[1]] = true;
			}
		}
		return $names;
	}

	/**
	 * Escribe /etc/dahdi/modules por medio del helper privilegiado: le pasa la lista ordenada
	 * TIPO:NOMBRE:ESTADO (sys o ud, 1 activo, 0 comentado); el helper conserva los comentarios,
	 * agrega los ud nuevos bajo "# UserDefined" y valida cada nombre. Desde tlania-system
	 * 5.0.0.40 un "sys" que no está en el archivo de root hace fallar la acción, así que un
	 * módulo que la página no encuentra ahí (la página mostró otro DAHDIMODULESLOC, el archivo
	 * cambió desde que se cargó la página) se manda como "ud".
	 */
	public function write_dahdi_modules($settings) {
		global $amp_conf;

		if(!empty($settings['reset'])) {
			if(!$amp_conf['DAHDIDISABLEWRITE']) {
				return $this->run_privileged('MODULESCONF', '/etc/dahdi/modules', array('--write-modules', '--reset'));
			}
			return true;
		}

		if(empty($settings['order'])) {
			return false;
		}

		$args = array('--write-modules');
		$in_root = $this->read_root_module_names();
		foreach($settings['order'] as $key => $state) {
			if(preg_match('/^(sys|ud)::([a-z0-9_]{1,64})$/D', (string)$key, $m)) {
				$type = ($m[1] == 'sys' && isset($in_root[$m[2]])) ? 'sys' : 'ud';
				$args[] = $type.':'.$m[2].':'.($state == 'true' ? '1' : '0');
			}
		}
		if(count($args) == 1) {
			return false;
		}
		if(!$amp_conf['DAHDIDISABLEWRITE']) {
			return $this->run_privileged('MODULESCONF', '/etc/dahdi/modules', $args);
		}
		return true;
	}

	/**
	 * Ejecuta una acción del helper privilegiado; si falla deja un aviso con su mensaje.
	 */
	private function run_privileged($id, $file, array $args) {
		global $db;
		$nt =& notifications::create($db);
		if(dahdiconfig_privileged($args, $output) != 0) {
			$nt->add_error('dahdiconfig', $id, sprintf(__('Unable to write to %s'),$file), sprintf(__("The Tlania privileged helper (tlania-system) refused or failed: %s"), $output), "", false, true);
			return false;
		}
		if($nt->exists('dahdiconfig', $id)) {
			$nt->delete('dahdiconfig', $id);
		}
		return true;
	}

	/**
	 * Write Modprobe
	 *
	 * Escribe todas las opciones de modprob en modprobe.conf
	 */
	public function write_modprobe() {
		global $amp_conf;

		$dahdi_ge_260 = version_compare(dahdiconfig_getinfo('version'),'2.6.0','ge');
		// el helper escribe siempre /etc/modprobe.d/dahdi.conf (nunca una ruta que dé el usuario web)
		$file = '/etc/modprobe.d/dahdi.conf';
		// MÓDULO:CLAVE=VALOR por opción; el helper las agrupa en líneas "options" y valida todo
		$args = array('--write-modprobe');
		// las opciones que el helper rechazaría (mismas reglas que su --write-modprobe) se omiten
		// y se avisan: una fila mala guardada en la base ya no impide guardar todas las demás
		$skipped = array();

		$sql = "SELECT * FROM dahdi_advanced_modules";
		$options = sql($sql, 'getAll', DB_FETCHMODE_ASSOC);

		foreach((array)$options as $data) {
			$settings = json_decode($data['settings'],TRUE);
			if (!is_array($settings)) {
				continue;
			}
			$options = array();

			$opts = array('opermode'=>'opermode', 'alawoverride'=>'alawoverride', 'boostringer'=>'boostringer', 'lowpower'=>'lowpower', 'fastringer'=>'fastringer', 'ringdetect'=>'fwringdetect', 'fxs_honor_mode'=>'fxshonormode', 'mode'=>'mode', 'defaultlinemode'=>'default_linemode');
			if($dahdi_ge_260 && $data['module_name'] != 'wctdm') {
				unset($opts['ringdetect']);
			}
			foreach ($opts as $opt=>$name) {
				if (!empty($settings["{$opt}_checkbox"])) {
					$options[] = array($name, $settings[$opt]);
				}
			}

			if (!empty($settings["mwi_checkbox"])) {
				if ($settings['mwi'] == 'neon') {
					$options[] = array('neonmwi_monitor', 1);
					if (!empty($settings['neon_voltage'])) {
						$options[] = array('neonmwi_level', $settings['neon_voltage']);
					}
					if (!empty($settings['neon_offlimit'])) {
						$options[] = array('neonmwi_offlimit', $settings['neon_offlimit']);
					}
				} else {
					$options[] = array('neonmwi_monitor', 0);
				}
			}

			$opts = array('echocan_nlp_type'=>'vpmnlptype', 'echocan_nlp_threshold'=>'vpmnlpthresh', 'echocan_nlp_max_supp'=>'vpmnlpmaxsupp');
			foreach ($opts as $adv=>$opt) {
				if (!empty($settings[$adv])) {
					$options[] = array($opt, $settings[$adv]);
				}
			}

			if(isset($settings['additionals'])) {
				foreach($settings['additionals'] as $key=>$val) {
					$options[] = array($key, $val);
				}
			}

			foreach ($options as $kv) {
				$entry = $data['module_name'].':'.$kv[0].'='.(is_scalar($kv[1]) ? (string)$kv[1] : '');
				if (preg_match('/^[a-z0-9_]{1,64}:[a-z_][a-z0-9_]{0,63}=[A-Za-z0-9_.,+-]{1,64}$/D', $entry)) {
					$args[] = $entry;
				} else {
					$skipped[] = $entry;
				}
			}
		}

		if(!$amp_conf['DAHDIDISABLEWRITE']) {
			global $db;
			$nt =& notifications::create($db);
			if (count($skipped) > 0) {
				$nt->add_error('dahdiconfig', 'MODPROBESKIP', __('Some DAHDi module options were not saved'), sprintf(__('These options are not valid (module and option names: lowercase letters, digits and _; values: letters, digits and . , + - _) and were left out of %s: %s. Fix them in the Modprobe Settings.'), $file, implode(', ', $skipped)), "", false, true);
			} elseif ($nt->exists('dahdiconfig', 'MODPROBESKIP')) {
				$nt->delete('dahdiconfig', 'MODPROBESKIP');
			}
			return $this->run_privileged('MODPROBECONF', $file, $args);
		}

		return true;
	}
}
