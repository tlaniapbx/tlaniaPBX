<?php

/**
 * \file
 * IssabelPBX Digium Phones Config Module
 *
 * Copyright (c) 2011, Digium, Inc.
 *
 * Author: Jason Parker <jparker@digium.com>
 *
 * This program is free software, distributed under the terms of
 * the GNU General Public License Version 2. 
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program. If not, see <http://www.gnu.org/licenses/>.
 *
 * This module is included by module_admin prior to retrieve_conf
 * generating new configuration files.
 */

require_once dirname(__FILE__).'/digium_phones_firmware_package.php';

/**
 * Un objeto que administra el firmware del sistema.
 */
class digium_phones_firmware_manager {
	public $error_msg = '';

	public function __construct($phones) {
		$this->packages = array();
		$this->versions = array();
		$this->phones = $phones;
		$this->error_msg = '';
	}

	/**
	 * Obtiene los paquetes de firmware cargados actualmente
	 * @return firmware_package Un arreglo de objetos de paquete de firmware
	 */
	public function get_packages() {
		return $this->packages;
	}

	/**
	 * Actualiza todos los paquetes de firmware que están actualmente en la base de datos
	 */
	public function refresh_packages() {
		global $db;

		$this->packages = digium_phones_firmware_package::retrieve_packages();
		foreach ($this->packages as $package) {
			if (!(in_array($package->get_version(), $this->versions))) {
				$this->versions[] = $package->get_version();
			}
		}
	}

	/**
	 * Crea un nuevo paquete de firmware a partir de un archivo conf.
	 * @param string $firmware_conf La ruta completa y el nombre del archivo conf de firmware a cargar.
	 * @return Un objeto de firmware si tuvo éxito, NULL si falló
	 */
	public function create_package($firmware_conf) {
		global $db;

		$path_tokens = explode('/', $firmware_conf->get_directory());
		$package = new digium_phones_firmware_package($path_tokens[count($path_tokens) - 1],
			$firmware_conf->get_directory(),
			$firmware_conf->get_version(),
			'');
		foreach ($firmware_conf->get_contexts() as $key => $context) {
			$phone_model = trim(trim($key,"]"),"[");
			if (!($package->create_firmware($context['file'],
				$phone_model))) {
				echo 'Failed to create firmware for '.$context['file'];
				return NULL;
			}
		}
		$sql = "INSERT INTO digium_phones_firmware_packages (unique_id, name, version, file_path) VALUES(\"{$package->get_unique_id()}\", \"{$db->escapeSimple($package->get_name())}\", \"{$db->escapeSimple($package->get_version())}\", \"{$db->escapeSimple($package->get_file_path())}\")";
		$result = $db->query($sql);
		if (DB::IsError($result)) {
			echo $result->getDebugInfo();
			return NULL;
		}
		unset($result);
		$this->packages[] = $package;
		$this->versions[] = $package->get_version();
		needreload();
		return $package;
	}

	private function find_package_by_file_path($file_path) {
		foreach ($this->packages as $package) {
			if ($package->get_file_path() === $file_path) {
				return $package;
			}
		}
		return NULL;
	}

	/**
	 * Obtiene un firmware por su id único
	 * @return firmware_package NULL en caso de error, el objeto de paquete de firmware si tuvo éxito
	 */
	public function get_package_by_id($id) {
		foreach ($this->packages as $package) {
			if ($package->get_unique_id() === $id) {
				return $package;
			}
		}
		return NULL;
	}

	/**
	 * Obtiene el paquete por su nombre para mostrar
	 * @param $name El nombre del paquete
	 * @return firmware_package El paquete si tuvo éxito, NULL si falló
	 */
	public function get_package_by_name($name) {
		foreach ($this->packages as $package) {
			if ($package->get_name() === $name) {
				return $package;
			}
		}
		return NULL;
	}


	/**
	 * Toma una ubicación del sistema de archivos y sincroniza el firmware que reside allí.
	 * Tenga en cuenta que se asume que se extrajo un tarball que contiene un archivo
	 * conf de firmware.
	 * @param $path Ruta completa al firmware
	 * @return boolean True si tuvo éxito, False si falló
	 */
	public function synchronize_file_location($path) {
		// Verifica si tenemos un digium_phones_firmware.conf
		$conf_name = $path.'/digium_phones_firmware.conf';
		if (!file_exists($conf_name)) {
			$this->error_msg = 'Could not find digium_phones_firmware.conf in tarball';
			return false;
		}
		require_once dirname(__FILE__).'/digium_phones_firmware_conf.php';
		$conf_file = new digium_phones_firmware_conf($conf_name);
		if (!$conf_file) {
			$this->error_msg = 'Failed to load configuration file';
			return false;
		}
		$package = $this->create_package($conf_file);
		if (!$package) {
			$this->error_msg = 'Failed creating firmware package from configuration file';
			return false;
		}

		// mueve los objetos de firmware a la ruta descargable
		$http_path = digium_phones_get_http_path();
		$dest = $http_path . trim($package->get_name(), '/');
		if (!$package->set_file_path($dest)) {
			return false;
		}
		$this->error_msg = '';
		return true;
	}

	/**
	 * Elimina un paquete de firmware
	 * @param firmware_package $package El objeto de paquete a eliminar
	 * @return True si tuvo éxito, False si falló
	 */
	public function delete_package($package) {
		global $db;

		$sql = "DELETE FROM digium_phones_firmware WHERE package_id=\"{$package->get_unique_id()}\"";
		$result = $db->query($sql);
		if (DB::IsError($result)) {
			echo $result->getDebugInfo();
			return false;
		}
		unset($result);

		$sql = "DELETE FROM digium_phones_firmware_packages WHERE unique_id=\"{$package->get_unique_id()}\"";
		$result = $db->query($sql);
		if (DB::IsError($result)) {
			echo $result->getDebugInfo();
			return false;
		}
		unset($result);

		// Quita el paquete de los dispositivos
		$devices = $this->phones->get_devices();
		foreach ($devices as $device) {
			if (!in_array('settings', $device) or
				!in_array('firmware_package_id', $device['settings'])) {
				continue;
			}
			if ($device['settings']['firmware_package_id'] === $package->get_unique_id()) {
				unset($device['settings']['firmware_package_id']);
			}
		}

		foreach ($package->get_firmware() as $firmware) {
			unlink($package->get_file_path().'/'.$firmware->get_file_name());
		}
		rmdir($package->get_file_path());
		$pos = array_search($package, $this->packages);
		unset($this->packages[$pos]);
		needreload();
		return true;
	}

	public function version_exists($value) {
		foreach ($this->versions as $version) {
			if (strncmp($version, $value, strlen($value)) === 0) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Obtiene el objeto JSON del servidor de Digium que especifica
	 * qué firmware está disponible
	 * @return array El objeto JSON.
	 */
	public function get_new_firmware_info() {
		$url = "http://downloads.digium.com/pub/telephony/res_digium_phone/firmware/dpma-firmware.json";
		$request = file_get_contents($url);
		$request = str_replace(array("\n", "\t"), "", $request);
		/* json_decode existe en PHP desde 2006 */
		$json = json_decode($request, true);

		if ($json == null) {
			return null;
		}

		$json['tarball'] = str_replace('{version}', $json['version'], $json['tarball']);
		return $json;
	}

	/**
	 * Obtiene la lista de versiones de firmware y quita las versiones ya descargadas.
	 * Esto reemplaza a get_new_firmware_info()
	 * @return contenido de dpma-firmware.json como arreglo anidado
	 */
	public function get_firmware_version_info($dpma_version) {
		$url = "http://downloads.digium.com/pub/telephony/res_digium_phone/firmware/dpma-firmware.json";
		$request = file_get_contents($url);
		$json = json_decode($request, true);

		if (empty($json['versions'])) {
			$json['versions'] = null;
			return $json;
		}

		$dpma_version=explode('.', $dpma_version);
		$is_22_or_later = False;
		if ($dpma_version[0] > 2) {
			$is_22_or_later = True;
		} else if ($dpma_version[0] == 2 && $dpma_version[1] >= 2) {
			$is_22_or_later = True;
		}

		if ($is_22_or_later && !empty($json['versions2'])) {
			/* incluye las versiones de fw 2.0 para dpma 2.2 o posterior */
			foreach (array_reverse($json['versions2']) as $version) {
				array_unshift($json['versions'], $version);
			}
		}

		foreach ($json['versions'] as $index => $version) {
			if ($this->version_exists($version['version'])) {
				unset($json['versions'][$index]);
			}
		}
		return $json;
	}


	/**
	 * Extrae el archivo de firmware y lo carga (sync)
	 * @param string $archive Ruta al archivo comprimido (se eliminará)
	 * @return true si tuvo éxito, false y $this->error_msg si no
	 */
	public function untar_firmware_and_load($archive, $path = '/tmp') {
		$this->error_msg = '';
		$output = '';
		$exitcode = 0;

		$path = $path.'/digium_phones_'.time();
		mkdir($path);
		if (!is_dir($path)) {
			$this->error_msg = 'Failed to create temp directory '.$path;
			unlink($archive);
			return false;
		}

		exec('tar xf '.$archive.' -C '.$path.' 2>&1', $output, $exitcode);
		unlink($archive);
		if ($exitcode != 0) {
			$this->error_msg = 'Failed to extract archive: tar exited '.$exitcode;
			if ($output)
				$this->error_msg .= "\n".implode("\n", $output);
			return false;
		}

		// elimina cualquier combinación de extensiones permitidas
		$expected_subdir = basename($archive, '.tar.gz');
		$expected_subdir = basename($expected_subdir, '.tgz');
		$expected_subdir = basename($expected_subdir, '.tar');
		$path_to_contents = $path . '/' . $expected_subdir;

		if (!is_dir($path_to_contents)) {
			$this->error_msg = 'Failed to find directory in archive: '.$expected_subdir;
			return false;
		}

		$synced = $this->synchronize_file_location($path_to_contents);

		// elimina cualquier sobrante
		exec('rm -rf '.$path);

		return $synced;
	}

	private $versions;
	private $packages;
	private $phones;
}

