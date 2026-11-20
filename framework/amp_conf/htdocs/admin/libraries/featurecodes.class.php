<?php
class featurecode {
	var $_modulename;	// Nombre del módulo
	var $_featurename;	// Nombre de la función
	var $_description;	// Descripción (es decir, lo que verá el usuario)
	var $_defaultcode;	// Código por defecto si el usuario no elige uno
	var $_customcode;	// Código personalizado
	var $_enabled;		// Habilitado/Deshabilitado (0=deshabilitado; 1=habilitado; -1=desconocido)
	var $_providedest;		// 1=proporcionar a los módulos un destino de featurecode para este código
	var $_loaded;		// Si este feature code se cargó correctamente desde la base de datos
	var $_overridecodes;		// Anular los valores por defecto de featurecodes.conf

	// CONSTRUCTOR
	function __construct($modulename, $featurename) {
		global $amp_conf;

		if ($modulename == '' || $featurename == '')
			die_issabelpbx('feature code class must be called with ModuleName and FeatureName');

		$fd = $amp_conf['ASTETCDIR'].'/issabelpbx_featurecodes.conf';
		$this->_overridecodes = array();
		if (file_exists($fd)) {
			$this->_overridecodes = parse_ini_file($fd,true);
		}

		$this->_modulename = $modulename;
		$this->_featurename = $featurename;
		$this->_enabled = -1;  // -1 significa no inicializado
		$this->_providedest = 0;  // sin destino por defecto
		$this->_loaded = false;
	}

	// ¿YA SE INICIALIZÓ? ????
	function isReady() {
		return (!($this->_enabled == -1));
	}
	
	// FUNCIÓN DE INICIALIZACIÓN -- LEE DE LA BASE DE DATOS SI HAY DATOS
	// $opt = 0 -- llamado por código de usuario (es decir, fuera de esta clase)
	// $opt = 1 -- llamado automáticamente por esta clase
	// $opt = 2 -- llamado por código de usuario, se ejecuta aunque ya se haya llamado una vez
	function init($opt = 0) {
		if ($this->isReady()) {
			if ($opt < 2)
				die_issabelpbx('FeatureCode: init already called!');
		}
			
		$s = "SELECT description, defaultcode, customcode, enabled, providedest ";
		$s .= "FROM featurecodes ";
		$s .= "WHERE modulename = ".sql_formattext($this->_modulename)." AND featurename = ".sql_formattext($this->_featurename)." ";
		
		$res = sql($s, "getRow");
		if (is_array($res)) { // se encontró algo, leerlo
			$this->_description = $res[0];
			if (isset($this->_overridecodes[$this->_modulename][$this->_featurename]) && trim($this->_overridecodes[$this->_modulename][$this->_featurename]) != '') {
				$this->_defaultcode = $this->_overridecodes[$this->_modulename][$this->_featurename];
				if ($this->_defaultcode != $res[1]) {
					$sql = 'UPDATE featurecodes SET defaultcode = '.sql_formattext($this->_defaultcode). 
						'WHERE modulename = '.sql_formattext($this->_modulename). ' AND featurename = '.sql_formattext($this->_featurename);
					sql($sql, 'query');
				}
			} else {
				$this->_defaultcode = $res[1];
			}
			$this->_customcode = $res[2];
			$this->_enabled = $res[3];
			$this->_providedest = $res[4];
			
			$this->_loaded = true;

			return true;
		} else {
			
			return false;
		}
	}
	
	// FUNCIÓN DE ACTUALIZACIÓN -- ESCRIBE LOS DATOS ACTUALES DE VUELTA A LA BASE DE DATOS
	function update() {
		global $amp_conf;
		if ($this->_enabled == -1) {
			// no se estableció explícitamente; el valor por defecto antiguo era habilitar por defecto, y conservaremos ese comportamiento
			$this->_enabled = 1;
		}

		if (!$this->isReady())
			die_issabelpbx('FeatureCode: class function init never called...will not update');

		
		if ($this->_loaded) {
			$sql = 'UPDATE featurecodes SET '.
			       'description = '.sql_formattext($this->_description).', '.
			       'defaultcode = '.sql_formattext($this->_defaultcode).', '.
			       'customcode = '.sql_formattext($this->_customcode).', '.
			       'enabled = '.sql_formattext($this->_enabled).', '.
			       'providedest = '.sql_formattext($this->_providedest).' '.
			       'WHERE modulename = '.sql_formattext($this->_modulename).
			       ' AND featurename = '.sql_formattext($this->_featurename);
		} else {
			$sql = 'INSERT INTO featurecodes (modulename, featurename, description, defaultcode, customcode, enabled, providedest) '.
        'VALUES ('.sql_formattext($this->_modulename).', '.sql_formattext($this->_featurename).', '.sql_formattext($this->_description).', '.sql_formattext($this->_defaultcode).', '.sql_formattext($this->_customcode).', '.sql_formattext($this->_enabled).', '.sql_formattext($this->_providedest).') ';
		}

		sql($sql, 'query');
		
		return true;
	}
	
	// ESTABLECER DESCRIPCIÓN
	function setDescription($description) {
		if (!$this->isReady())
			$this->init(1);

		if ($description == '') {
			unset($this->_description);
		} else {
			$this->_description = $description;
		}
	}
	
	// OBTENER DESCRIPCIÓN
	function getDescription() {
		if (!$this->isReady())
			$this->init(1);
		
		$desc = (isset($this->_description) ? $this->_description : '');
		
		return ($desc != '' ? $desc : $this->_featurename);
	}
	
	// ESTABLECER CÓDIGO POR DEFECTO
	function setDefault($defaultcode, $defaultenabled = true) {
		if (!$this->isReady())
			$this->init(1);
			
		if (isset($this->_overridecodes[$this->_modulename][$this->_featurename])) {
			$defaultcode = $this->_overridecodes[$this->_modulename][$this->_featurename];
		}

		if (trim($defaultcode) == '') {
			unset($this->_defaultcode);
		} else {
			$this->_defaultcode = $defaultcode;			
		}

		if ($this->_enabled == -1) {
			$this->_enabled = ($defaultenabled) ? 1 : 0;
		}

	}
	
	// OBTENER CÓDIGO POR DEFECTO
	function getDefault() {
		if (!$this->isReady())
			$this->init(1);
		
		$def = (isset($this->_defaultcode) ? $this->_defaultcode : '');
		
		return $def;
	}
	
	// ESTABLECER CÓDIGO PERSONALIZADO
	function setCode($customcode) {
		if (!$this->isReady())
			$this->init(1);

		if ($customcode == '') {
			unset($this->_customcode);
		} else {
			$this->_customcode = $customcode;
		}
	}
	
	// OBTENER FEATURE CODE -- POR DEFECTO O PERSONALIZADO SI SE ESTABLECIÓ;
	//                     DEVUELVE '' SI NO ESTÁ DISPONIBLE
	function getCode() {
		if (!$this->isReady())
			$this->init(1);

		$curcode = (isset($this->_customcode) ? $this->_customcode : '');
		$defcode = (isset($this->_defaultcode) ? $this->_defaultcode : '');
		
		return ($curcode == '' ? $defcode : $curcode);
	}
	
	// OBTENER FEATURE CODE SOLO SI ESTÁ HABILITADO
	function getCodeActive() {
		if ($this->isEnabled()) {
			return $this->getCode();
		} else {
			return '';
		}
	}
	
	// ESTABLECER HABILITADO
	function setEnabled($b = true) {
		if (!$this->isReady())
			$this->init(1);

		$this->_enabled = ($b ? 1 : 0);
	}
	
	// OBTENER HABILITADO
	function isEnabled() {
		if (!$this->isReady())
			$this->init(1);

		return ($this->_enabled == 1);
	}

	// ESTABLECER para proporcionar destinos
	function setProvideDest($b = true) {
		if (!$this->isReady())
			$this->init(1);

		$this->_providedest = ($b ? 1 : 0);
	}
	
	// OBTENER el estado de si se proporcionan providedests
	function isProvideDest() {
		if (!$this->isReady())
			$this->init(1);

		return ($this->_providedest == 1);
	}

	function delete() {
		$s = "DELETE ";
		$s .= "FROM featurecodes ";
		$s .= "WHERE modulename = ".sql_formattext($this->_modulename)." ";
		$s .= "AND featurename = ".sql_formattext($this->_featurename);
		sql($s, 'query');
		
		$this->_enabled = -1; // = not ready
		
		return true;
	}
}

?>
