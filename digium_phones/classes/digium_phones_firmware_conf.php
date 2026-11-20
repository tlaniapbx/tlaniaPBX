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

/**
 * Un archivo de configuración de firmware que viene con un tarball.
 */
class digium_phones_firmware_conf {

	/**
	 * Constructor
	 * @param string @path Ruta completa al archivo de configuración de firmware a cargar
	 */
	public function __construct($path) {
		$this->path = $path;
		$this->contexts = array();
		if (file_exists($path)) {
			$this->read_file();
		}
	}

	/**
	 * Obtiene la ubicación del directorio del archivo conf
	 * @return string La ruta al archivo conf
	 */
	public function get_directory() {
		return dirname($this->path);
	}

	/**
	 * Obtiene la última versión leída del archivo.
	 * @return string La versión del archivo de configuración.
	 */
	public function get_version() {
		return $this->version;
	}

	/**
	 * Agrega firmware para algún tipo de teléfono digium
	 * @param string $phone_type El modelo de teléfono al que corresponde el firmware
	 * @param string $version La versión del firmware
	 * @param string $file El nombre del archivo de firmware
	 */
	public function add_firmware($phone_type, $version, $file) {
		if (in_array($phone_type, $this->contexts)) {
			unset($this->contexts[$phone_type]);
		}
		$context = array();
		$context['version'] = $version;
		$context['file'] = $file;
		$this->contexts[$phone_type] = $context;
		$this->version = $version;
	}

	/**
	 * Obtiene los contextos del archivo conf
	 * @return string Los contextos del archivo
	 */
	public function get_contexts() {
		return $this->contexts;
	}

	/**
	 * Sincroniza los contextos actuales con el disco
	 * @return boolean True si tuvo éxito, false en caso de error
	 */
	public function synchronize() {
		if (count($this->contexts) != 0) {
			$this->write_file();
			return true;
		}
		return false;
	}

	private function write_file() {
		$output = array();
		foreach ($this->contexts as $key => $context) {
			$output[] = $key;
			$output[] = 'version='.$context['version'];
			$output[] = 'file='.$context['file'];
			$output[] = '';
		}
		file_put_contents($this->path, implode("\n", $output));
	}

	private function read_file() {
		$file_contents = file($this->path, FILE_IGNORE_NEW_LINES);
		$context = '';
		$version = '';
		$file = '';
		foreach ($file_contents as $line) {
			if (strpos($line, '[') !== false) {
				$context = $line;
				continue;
			} elseif (($ind = strpos($line, '=')) !== false) {
				$type = substr($line, 0, $ind);
				if ($type == 'file') {
					$file = substr($line, $ind + 1);
				} elseif ($type == 'version') {
					$version = substr($line, $ind + 1);
				}
			}
			if ($context != '' and $version != '' and $file != '') {
				$this->add_firmware($context, $version, $file);
				$context = '';
				$version = '';
				$file = '';
			}
		}
	}

	private $contexts;
	private $path;
	private $version;
}

