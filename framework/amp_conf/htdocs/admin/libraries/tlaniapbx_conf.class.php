<?php /* $Id */
/** Clase tlaniapbx_conf. Esta clase
 * representa la evolución de los ajustes de $amp_conf que originalmente
 * se analizaban de la tabla amportal.conf. Es una parte integral de
 * la capacidad de bootstrap de TlaniaPBX, que ahora depende de un
 * archivo de bootstrap tlaniapbx.conf muy corto que contiene las credenciales de la
 * base de datos y alguna información básica de rutas necesaria para
 * comenzar.
 *
 * La clase se usa para ayudar con muchos de los
 * parámetros de configuración avanzados y detallados que pueden ajustar todo tipo
 * de comportamientos en TlaniaPBX, así como ajustes críticos como las ubicaciones de
 * directorios y las credenciales del Asterisk manager.
 *
 * Estos ajustes se pueden ver y cambiar en la página de Advanced
 * Settings de TlaniaPBX Core.
 */
/**
 * tipos de configuración; aquí y en todas las funciones que
 * llaman se debe usar la constante.
 */
define("CONF_TYPE_BOOL",   'bool');
define("CONF_TYPE_TEXT",   'text');
define("CONF_TYPE_DIR",    'dir');
define("CONF_TYPE_INT",    'int');
define("CONF_TYPE_SELECT", 'select');
define("CONF_TYPE_FSELECT",'fselect');

// Para traducción (deben estar en inglés en la BD y traducirse al sacarlas). TODO:
// ¿hay un lugar mejor para ponerlas, como en el script de instalación?
//
if (false) {
  __('No Description Provided');
  __('Undefined Category');
}

class tlaniapbx_conf {
  /** $legacy_conf_defaults los usa parse_amprotal_conf para
   * asegurar que un sistema que se migra tenga definidos todos los ajustes esperados
   * de $amp_conf, ya que el código espera que estén ahí.
   */
  var $legacy_conf_defaults = array(
  'AMPDBENGINE'    => array(CONF_TYPE_SELECT, 'mysql'),
  'AMPDBNAME'      => array(CONF_TYPE_TEXT, 'asterisk'),
  'AMPENGINE'      => array(CONF_TYPE_SELECT, 'asterisk'),
  'ASTMANAGERPORT' => array(CONF_TYPE_INT, '5038'),
  'ASTMANAGERHOST' => array(CONF_TYPE_TEXT, 'localhost'),
  'AMPDBHOST'      => array(CONF_TYPE_TEXT, 'localhost'),
  'AMPDBUSER'      => array(CONF_TYPE_TEXT, 'asteriskuser'),
  'AMPDBPASS'      => array(CONF_TYPE_TEXT, 'amp109'),
  'AMPMGRUSER'     => array(CONF_TYPE_TEXT, 'admin'),
  'AMPMGRPASS'     => array(CONF_TYPE_TEXT, 'amp111'),
  'AMPSYSLOGLEVEL' => array(CONF_TYPE_SELECT, 'FILE'),
  'NOOPTRACE'      => array(CONF_TYPE_INT, '1'),
  'ARI_ADMIN_PASSWORD' => array(CONF_TYPE_TEXT, 'ari_password'),
  'CFRINGTIMERDEFAULT' => array(CONF_TYPE_SELECT, '0'),

  'AMPASTERISKWEBUSER'    => array(CONF_TYPE_TEXT, 'asterisk'),
  'AMPASTERISKWEBGROUP'    => array(CONF_TYPE_TEXT, 'asterisk'),
  'AMPASTERISKUSER'    => array(CONF_TYPE_TEXT, 'asterisk'),
  'AMPASTERISKGROUP'    => array(CONF_TYPE_TEXT, 'asterisk'),
  // NULL: el valor predeterminado viene de la capa de plataforma ($platform_conf_defaults)
  'AMPDEVUSER'       => array(CONF_TYPE_TEXT, null),
  'AMPDEVGROUP'    => array(CONF_TYPE_TEXT, null),

  'ASTETCDIR'      => array(CONF_TYPE_DIR, '/etc/asterisk'),
  'ASTMODDIR'      => array(CONF_TYPE_DIR, '/usr/lib/asterisk/modules'),
  'ASTVARLIBDIR'   => array(CONF_TYPE_DIR, '/var/lib/asterisk'),
  'ASTDATADIR'     => array(CONF_TYPE_DIR, '/var/lib/asterisk'),
  'ASTAGIDIR'      => array(CONF_TYPE_DIR, '/var/lib/asterisk/agi-bin'),
  'ASTSPOOLDIR'    => array(CONF_TYPE_DIR, '/var/spool/asterisk/'),
  'ASTRUNDIR'      => array(CONF_TYPE_DIR, '/var/run/asterisk'),
  'ASTLOGDIR'      => array(CONF_TYPE_DIR, '/var/log/asterisk'),
  'AMPBIN'         => array(CONF_TYPE_DIR, '/var/lib/asterisk/bin'),
  'AMPSBIN'        => array(CONF_TYPE_DIR, '/usr/sbin'),
  'AMPWEBROOT'     => array(CONF_TYPE_DIR, '/var/www/html'),
  'MOHDIR'         => array(CONF_TYPE_DIR, 'mohmp3'),
  'IPBXDBUGFILE'    => array(CONF_TYPE_DIR, '/tmp/tlaniapbx_debug.log'),

  'ENABLECW'       => array(CONF_TYPE_BOOL, true),
  'CWINUSEBUSY'    => array(CONF_TYPE_BOOL, true),
  'AMPBADNUMBER'   => array(CONF_TYPE_BOOL, true),
  'DEVEL'          => array(CONF_TYPE_BOOL, false),
  'DEVELRELOAD'    => array(CONF_TYPE_BOOL, false),
  'CUSTOMASERROR'  => array(CONF_TYPE_BOOL, true),
  'DYNAMICHINTS'   => array(CONF_TYPE_BOOL, false),
  'BADDESTABORT'   => array(CONF_TYPE_BOOL, false),
  'SERVERINTITLE'  => array(CONF_TYPE_BOOL, false),
  'USEDEVSTATE'    => array(CONF_TYPE_BOOL, false),
  'MODULEADMINWGET'=> array(CONF_TYPE_BOOL, false),
  'AMPDISABLELOG'  => array(CONF_TYPE_BOOL, true),
  'CHECKREFERER'   => array(CONF_TYPE_BOOL, true),
  'RELOADCONFIRM'  => array(CONF_TYPE_BOOL, true),
  'DIVERSIONHEADER' => array(CONF_TYPE_BOOL, false),
  'ZAP2DAHDICOMPAT' => array(CONF_TYPE_BOOL, false),
  'XTNCONFLICTABORT' => array(CONF_TYPE_BOOL, false),
  'AMPENABLEDEVELDEBUG' => array(CONF_TYPE_BOOL, false),
  'DISABLECUSTOMCONTEXTS' => array(CONF_TYPE_BOOL, false),

  // Time Conditions (nuevo en 2.9)
  'TCINTERVAL'     => array(CONF_TYPE_INT, '60'),
  'TCMAINT'        => array(CONF_TYPE_BOOL, true),

  // Queues
  'USEQUEUESTATE'  => array(CONF_TYPE_BOOL, false),

  // Day Night (nuevo en 2.9)
  'DAYNIGHTTCHOOK' => array(CONF_TYPE_BOOL, false),

  // Music
  'AMPMPG123'      => array(CONF_TYPE_BOOL, true),
  );

  /** Valores predeterminados heredados que difieren según la plataforma: palabra clave => clave de la capa
   * de plataforma de Tlania (tlania-config-helpers). Se lee solo cuando falta el ajuste, de modo que los valores
   * guardados de una instalación existente nunca dependan de la capa.
   */
  var $platform_conf_defaults = array(
    'AMPDEVUSER'  => 'group.web',
    'AMPDEVGROUP' => 'group.web',
  );

  /** $db_conf_store es el almacén interno residente de ajustes
   * y está respaldada por la tabla SQL tlaniapbx_settings.
   *
   * indexado por keyword; los campos incluyen:
   *
   *                [keyword] Ajuste [value]
   *                Valor [defaultval] Valor
   *                por defecto [type] Tipo
   *                de ajuste, usa los defines de arriba
   *                [name] Descripción corta amigable [description] Descripción
   *                larga para el tooltip [category] Descripción de
   *                la categoría del ajuste [module] Módulo al
   *                que pertenece el ajuste, opcional [level] Nivel
   *                del ajuste [options] opciones
   *                de select, u opciones de validación [emptyok] booleano
   *                si el valor puede estar en blanco
   *                [readonly] booleano de solo lectura
   *                [hidden] booleano para campos ocultos [sortorder]
   *                clave de orden 'primary' para la presentación
   */
  var $db_conf_store;

  /** almacén simple clave => valor de ajustes. También se aumenta con los ajustes de
   * bootstrap, si se proporcionan, que no están incluidos en db_conf_store.
   */
  var $conf = array();

  /** $asterisk_conf heredado que debemos volver obsoleto
   */
  var $asterisk_conf = array();

  /** Esto se establecerá con cualquier update/define para dar información que puede usarse opcionalmente
   * dentro o fuera de la clase. La estructura debe ser:
   * $last_update_status[$keyword]['validated'] true/false
   * $last_update_status[$keyword]['saved']       true/false
   * $last_update_status[$keyword]['orig_value'] valor enviado
   * $last_update_status[$keyword]['saved_value'] valor enviado
   * $last_update_status[$keyword]['msg'] mensaje de error
   */
  var $last_update_status;

  /** Puntero de referencia interno a $last_update_status[$keyword] interno
   * p. ej. $this->_last_update_status =& $last_update_status[$keyword];
   */
  var $_last_update_status;

  // TODO: ¿mover a una variable estática
  /** en el método? rastreador interno usado por parse_amportal_conf
   */
  var $parsed_from_db = false;

  /** estado del archivo amportal.conf pasado y si se puede escribir en él
   */
  var $amportal_canwrite;


  /** Todo acceso a esta clase debe hacerse mediante el método estático create, para que se
   * cree y se use una sola copia en todo el sistema.
   *
   * @return obj devuelve un objeto de una instancia nueva o la actual
   *              de una clase tlaniapbx_conf.
   */
  static function &create() {
    static $obj;
    global $db;
    if (!isset($obj) || !is_object($obj)) {
      $obj = new tlaniapbx_conf();
    }
    return $obj;
  }

  /** Valor de una clave de la capa de plataforma de Tlania. La clase se carga solo desde su
   * ubicación propiedad de root (install_amp ejecuta este archivo como root); las pruebas la cargan antes.
   */
  static function platform_get($key) {
    if (!class_exists('TlaniaPlatform', false)) {
      require_once '/usr/share/tlania/libs/TlaniaPlatform.class.php';
    }
    return TlaniaPlatform::get($key);
  }

  /** constructor de php4
   */
  function tlaniapbx_conf() {
    $this->__construct();
  }

  /** constructor de tlaniapbx_conf. La
   * clase, al inicializarse, se puebla desde el almacén SQL con
   * cierto nivel de validación por si se colocaron datos corruptos
   * en el almacén desde fuentes externas. Sin embargo, no escribe
   * de vuelta al detectar datos corruptos.
   *
   * Junto con poblar el hash db_conf_store, también puebla por referencia
   * el hash conf clave => valor para que los cambios en
   * db_conf_store se reflejen. (Ya que $amp_conf debe asignarse como referencia
   * al hash conf).
   */
  function __construct() {
    global $db;

    if(!is_array($db->tableInfo('tlaniapbx_settings'))) {
       // la tabla no existe, crearla
       $sql = "CREATE TABLE `tlaniapbx_settings` (
          `keyword` varchar(50) NOT NULL DEFAULT '',
          `value` varchar(255) DEFAULT NULL,
          `name` varchar(80) DEFAULT NULL,
          `level` tinyint(1) DEFAULT '0',
          `description` text,
          `type` varchar(25) DEFAULT NULL,
          `options` text,
          `defaultval` varchar(255) DEFAULT NULL,
          `readonly` tinyint(1) DEFAULT '0',
          `hidden` tinyint(1) DEFAULT '0',
          `category` varchar(50) DEFAULT NULL,
          `module` varchar(25) DEFAULT NULL,
          `emptyok` tinyint(1) DEFAULT '1',
          `sortorder` int(11) DEFAULT '0',
          PRIMARY KEY (`keyword`)
        ) ";
        $res = $db->query($sql);

        // poblar la tabla de ajustes con valores por defecto sensatos
        if(is_readable('/var/www/html/admin/modules/framework/SQL/upgradefromfpbx.db')) {
            $lines = file('/var/www/html/admin/modules/framework/SQL/upgradefromfpbx.db');
            foreach($lines as $line) {
                if(preg_match("/^INSERT/",$line)) {
                    $res = $db->query($line);
                }
            }
        }
    }

    $sql = 'SELECT * FROM tlaniapbx_settings ORDER BY category, sortorder, name';
    $db_raw = $db->getAll($sql, array(), DB_FETCHMODE_ASSOC);
    if(DB::IsError($db_raw)) {
      die_tlaniapbx(__('fatal error reading tlaniapbx_settings'));
    }
    unset($this->last_update_status);
    foreach($db_raw as $setting) {
      $this->last_update_status[$setting['keyword']]['validated'] = false;
      $this->last_update_status[$setting['keyword']]['saved'] = false;
      $this->last_update_status[$setting['keyword']]['orig_value'] = $setting['value'];
      $this->last_update_status[$setting['keyword']]['saved_value'] = $setting['value'];
      $this->last_update_status[$setting['keyword']]['msg'] = '';
      $this->_last_update_status =& $this->last_update_status[$setting['keyword']];

      $this->db_conf_store[$setting['keyword']] = $setting;
      $this->db_conf_store[$setting['keyword']]['modified'] = false;
      // configurar el array conf;
      // note también la asignación por referencia, si realmente es la fuente autoritativa
      $this->conf[$setting['keyword']] =& $this->db_conf_store[$setting['keyword']]['value'];

      // Se asume que los ajustes de la base de datos se validaron al ingresar. No lanzaremos errores
      // al leerlos de vuelta, pero el array last_update_status está disponible con fines de depuración para revisarlo.
      //
      if (!$setting['emptyok'] && $setting['value'] == '') {
        $this->db_conf_store[$setting['keyword']]['value'] = $this->_prepare_conf_value($setting['defaultval'], $setting['type'], $setting['emptyok'], $setting['options']);
      } else {
        $this->db_conf_store[$setting['keyword']]['value'] = $this->_prepare_conf_value($setting['value'], $setting['type'], $setting['emptyok'], $setting['options']);
      }
    }
    unset($db_raw);
  }

  /** Este método devuelve una copia del hash conf equivalente al hash de configuración $amp_conf que
   * se usa en todo TlaniaPBX para muchos ajustes. El método determinará si necesita analizar el $filename
   * pasado para obtener información autoritativa sobre los ajustes o si la información almacenada en la
   * base de datos es la autoritativa. Se considera que la base de datos es la
   * autoridad si el archivo pasado es escribible, a menos que $file_is_authority sea true, en cuyo caso
   * forzará el uso del archivo como la información correcta. Si $filename es la autoridad, sus
   * valores se escribirán de vuelta a la base de datos.
   *
   * Cuando sí lee del archivo amportal.conf suministrado, también se asegurará de que todos los
   * valores de $legacy_conf_defaults estén presentes y, si no, los establecerá. También analizará el archivo
   * asterisk.conf y establecerá los valores correspondientes. Esto se hace porque en todo TlaniaPBX se
   * espera que estos valores heredados estén establecidos y disponibles, ya que antes estaban presentes
   * mediante un array por defecto similar.
   *
   * También hay un array opcional $bootstrap_conf que se puede pasar. TlaniaPBX lo usa para suministrar los
   * valores del array bootstrap $amp_conf, configurado normalmente en /etc/tlaniapbx.conf. Estos valores se agregan al hash
   * $conf, que es el que se devuelve y se usa en el resto del código
   * para $amp_conf. Esto se hace para que TlaniaPBX tenga acceso a estas credenciales de base de datos que necesita
   * para configurar y pasar en lugares como retrieve_conf al generar el dialplan, donde se proporcionan algunas de
   * estas credenciales para que el código del dialplan, como los scripts AGI, pueda acceder a ellas.
   *
   * @param string El nombre de archivo, amportal.conf, a analizar potencialmente.
   * @param array El array de credenciales de bootstrap, opcional
   * @param bool Puede forzar el uso del archivo como autoridad si es true
   * @return array devuelve el hash que se usa para $amp_conf.
   */
  function parse_amportal_conf($filename, $bootstrap_conf = array(), $file_is_authority=false) {
      global $db;

      // si ya cargamos desde la bd, simplemente devolver lo que ya tenemos
      if ($this->parsed_from_db && !$file_is_authority) {
          return $this->conf;
      }

      /* valores por
       * defecto: esto define valores por defecto y formato para asegurar consistencia en todo el sistema, de
       * modo que los componentes no tengan que andar con miedo con estas variables.
       *
       * leeremos estos ajustes de la bd, pero solo cuando $filename sea escribible;
       * de lo contrario, leemos $filename
       */
      // Si el archivo conf no es escribible, lo usamos como maestro, así que analizarlo.
      if (!is_writable($filename) || $file_is_authority) {
          $file = file($filename);
          if (is_array($file)) {
              $write_back = false;
              foreach ($file as $line) {
                  if (preg_match("/^\s*([a-zA-Z0-9_]+)=([a-zA-Z0-9 .&-@=_!<>\"\']+)\s*$/",$line,$matches)) {
                      // sobrescribir cualquier cosa inicializada desde la bd con la fuente autoritativa del archivo conf; si es diferente
                      // del valor de la bd, escribirlo de vuelta a la bd. TODO:
                      // procesar cualquier dato que leamos del archivo conf con _preapre_conf_value, ya que aquí se escribe de
                      //       vuelta a la BD si es diferente de la BD.
                      //
                      if (!isset($this->conf[$matches[1]]) || $this->conf[$matches[1]] != $matches[2]) {
                          if (isset($this->db_conf_store[$matches[1]])) {
                              $this->db_conf_store[$matches[1]]['value'] = $matches[2];
                              $this->db_conf_store[$matches[1]]['modified'] = true;
                              $this->conf[$matches[1]] =& $this->db_conf_store[$matches[1]]['value'];
                              $write_back = true;
                          } else {
                              $this->conf[$matches[1]] = $matches[2];
                          }
                      }
                  }
              }
              $this->amportal_canwrite = false;
              if ($write_back) {
                  $this->commit_conf_settings();
              }
          } else {
              die_tlaniapbx(sprintf(__("Missing or unreadable config file [%s]...cannot continue"), $filename));
          }
          // Hay que manejar el período de transición en que los módulos agregan nuevos ajustes. Así que, una vez analizado el archivo,
          // igualmente leemos de la base de datos y agregamos lo que no esté allí desde el archivo conf.
          //
      } else {
          $this->amportal_canwrite = true;
          $this->parsed_from_db = true;
      }
      // Si se pasan ajustes de boostrap_conf, agregarlos a la clase
      //
      // TODO: hacer un método que también pueda hacer esto (y quizá usarlo aquí) para que parse_amportal_conf no sea la
      //       única forma de hacerlo.
      foreach ($bootstrap_conf as $key => $value) {
          if (!isset($this->conf[$key])) {
              $this->conf[$key] = $value;
          }
      }

      // Establecimos valores por defecto arriba desde la base de datos, así que todo lo que
      // necesitaba uno y tenía uno disponible se estableció allí. El único conflicto es si no
      // especificamos emptyok y, sin embargo, los heredados sí tienen un valor por defecto.
      //
      // parece que los únicos que no aceptan un valor vacío pero establecido son los directorios
      //
      // establecer valores
      // por defecto. TODO: ¿cambiar esto para usar _prepare_conf_value? TODO: tener
      // cuidado, ya que todos estos se ingresan de forma libre (p. ej. booleanos) y necesitan preacondicionamiento si vienen del archivo conf
      foreach ($this->legacy_conf_defaults as $key=>$arr) {

          switch ($arr[0]) {
              // para el tipo dir, asegurar que no haya '/' final para mantener la consistencia en todas partes
              //
          case CONF_TYPE_DIR:
              if (!isset($this->conf[$key]) || trim($this->conf[$key]) == '') {
                  $this->conf[$key] = $arr[1];
              } else {
                  $this->conf[$key] = rtrim($this->conf[$key],'/');
              }
              break;
              // booleanos: "yes",
              // "true", "on", true, 1 (sin distinguir mayúsculas) se tratarán como true, todo lo demás es false
              //
          case CONF_TYPE_BOOL:
              if (!isset($this->conf[$key])) {
                  $this->conf[$key] = $arr[1];
              } else {
                  $this->conf[$key] = ($this->conf[$key] === true || strtolower($this->conf[$key]) == 'true' || $this->conf[$key] === 1 || $this->conf[$key] == '1'
                      || strtolower($this->conf[$key]) == 'yes' ||  strtolower($this->conf[$key]) == 'on');
              }
              break;
          default:
              if (!isset($this->conf[$key])) {
                  $this->conf[$key] = isset($this->platform_conf_defaults[$key])
                      ? self::platform_get($this->platform_conf_defaults[$key]) : $arr[1];
              } else {
                  $this->conf[$key] = trim($this->conf[$key]);
              }
          }
      }

      $convert = array(
          'astetcdir'    => 'ASTETCDIR',
          'astmoddir'    => 'ASTMODDIR',
          'astvarlibdir' => 'ASTVARLIBDIR',
          'astdatadir'   => 'ASTDATADIR',
          'astagidir'    => 'ASTAGIDIR',
          'astspooldir'  => 'ASTSPOOLDIR',
          'astrundir'    => 'ASTRUNDIR',
          'astlogdir'    => 'ASTLOGDIR'
      );

      if(is_readable($this->conf['ASTETCDIR'].'/asterisk.conf')) {
          $file = file($this->conf['ASTETCDIR'].'/asterisk.conf');
          foreach ($file as $line) {
              if (preg_match("/^\s*([a-zA-Z0-9]+)\s* => \s*(.*)\s*([;#].*)?/",$line,$matches)) {
              $this->asterisk_conf[ $matches[1] ] = rtrim($matches[2],"/ \t");
              }
          }
      }

      // Ahora que analizamos asterisk.conf, hay que asegurar que $amp_conf sea consistente, así que simplemente se
      // establece a lo que encontramos, ya que es lo que asterisk usará de todos modos.
      //
      foreach ($convert as $ast_conf_key => $amp_conf_key) {
          if (isset($this->conf[$ast_conf_key])) {
              $this->conf[$amp_conf_key] = $this->asterisk_conf[$ast_conf_key];
          }
      }

      return $this->conf;
  }

  /** Generar un archivo amportal.conf a partir de los ajustes cargados en db_conf_store.
   *
   * @param bool true si se debe escribir un archivo detallado que incluya algo de documentación.
   * @return string devuelve el texto de amportal.conf que se puede escribir en un archivo.
   */
  function amportal_generate($verbose=true) {
      // se localizaron a propósito las líneas '---------'; si alguien traduce esto, quizá quiera mantenerlo 'ordenado'. Solo localizar
      // texto, no caracteres especiales, y no agregar el ";" final, ya que el texto localizado puede tener cualquier longitud
      $conf_string  = "#;--------------------------------------------------------------------------------\n";
      $conf_string .= "#; ";
      $conf_string .= __("Do NOT edit this file as it is auto-generated by TlaniaPBX. All modifications to");
      $conf_string .= "\n#; ";
      $conf_string .= __("this file must be done via the Web GUI. There are alternative files to make");
      $conf_string .= "\n#; ";
      $conf_string .= __("custom modifications in the matching *_custom.conf file.");
      $conf_string .= "\n";
      $conf_string .= "#;--------------------------------------------------------------------------------\n\n\n";
      $conf_string .= "#;--------------------------------------------------------------------------------\n#; ";
      $conf_string .= __("All settings can be set from the Advanced Settings page accessible in TlaniaPBX");
      $conf_string .=  "\n#;--------------------------------------------------------------------------------\n\n\n\n";
      $comments = '';

      // Nota: no se localiza el campo name, ¡esto es un archivo conf! NO TOCAR ESTO.
      $category = '';
      foreach ($this->conf as $keyword => $value) {
          if ($this->conf_setting_exists($keyword)) {
              if ($this->db_conf_store[$keyword]['hidden']) {
                  continue;
              }
              if ($this->db_conf_store[$keyword]['type'] == CONF_TYPE_BOOL) {
                  $default_val = $this->db_conf_store[$keyword]['defaultval'] ? 'TRUE' : 'FALSE';
                  $this_val    = $value ? 'TRUE' : 'FALSE';
              } else {
                  $default_val = $this->db_conf_store[$keyword]['defaultval'];
                  $this_val    = $value;
              }
          } else {
              $this_val = $value;
          }
          if ($verbose) {
              if ($this->conf_setting_exists($keyword)) {
                  $comments = '';
                  if ($this->db_conf_store[$keyword]['category'] != $category) {
                      $category = $this->db_conf_store[$keyword]['category'];
                      $comments = "#\n# --- CATEGORY: $category ---\n#\n\n";
                  }
                  $comments .= "# " . $this->db_conf_store[$keyword]['name'] . "\n";
                  $comments .= "# Default Value: $default_val\n";
              } else {
                  $comments = "#\n";
                  if ($category != 'Bootstrapped or Legacy Settings') {
                      $category = 'Bootstrapped or Legacy Settings';
                      $comments = "#\n# --- CATEGORY: $category ---\n#\n\n#\n";
                  }
              }
          }
          $conf_string .= $comments . "$keyword=" . $this->amportal_escape_value($this_val) . "\n\n";
      }
      return $conf_string;
  }

  /** Escapar un valor de amportal.conf para que sus lectores lo recuperen
   * exactamente: load_amportal_conf (tlaniapbx_engine, amportal), apply_conf.sh y las copias de tlaniapbx_amportal_setting() en los
   * AGI leen "\c" como "c" y quitan un par de comillas
   * envolventes. Una barra invertida se escribe "\\", un espacio en blanco
   * "\ " o "\<tab>" (también conserva los espacios iniciales/finales) y una comilla
   * inicial "\"" o "\'". Los valores sin estos caracteres se escriben
   * sin cambios.
   *
   * @param string el valor
   *
   * @return string el valor escapado
   */
  function amportal_escape_value($value) {
      $value = str_replace(array('\\', ' ', "\t"), array('\\\\', '\\ ', "\\\t"), (string) $value);
      if ($value !== '' && ($value[0] === '"' || $value[0] === "'")) {
          $value = '\\' . $value;
      }
      return $value;
  }


  /** Devuelve el estado determinado de si el archivo amportal.conf usado
   * para iniciar esta sesión es escribible. Debe haber llamado
   * a parse_amportal_conf() para que este ajuste tenga significado.
   *
   * @return bool si amportal.conf es escribible o no, si antes se
   *                llamó a parse_amportal_conf().
   */
  function amportal_canwrite() {
    return $this->amportal_canwrite;
  }

  /** Restablecer todos los ajustes de db_conf_store a sus valores por defecto y
   * opcionalmente confirmarlos de vuelta a la base de datos.
   *
   * @param bool Restablece todos los ajustes a sus valores por defecto.
   */
  function reset_all_conf_settings($commit=false) {
    $update_arr = array();
    foreach ($this->db_conf_store as $keyword => $atribs) {
      if (!$atribs['hidden']) {
        $update_arr[$keyword] = $atribs['defaultval'];
      }
      return $this->set_conf_values($update_arr,$commit,true);
    }
  }

  /** Devuelve el hash que se usa en varias partes de TlaniaPBX como $asterisk_conf. Este hash y su uso
   * deberían quedar obsoletos y eliminarse de TlaniaPBX, ya que toda la información está disponible en el principal
   * array $conf como ha estado en $amp_conf.
   *
   * @return array devuelve el hash que se usa para $asterisk_conf.
   */
  function get_asterisk_conf() {
      return $this->asterisk_conf;
  }

  /** Devuelve un hash del $db_conf_store completo, getter de ese objeto.
   *
   * @return array una copia de db_conf_store
   */
  function get_conf_settings() {
        $db_conf_store = $this->db_conf_store;
        foreach ($db_conf_store as $k => $s) {
            if ($s['type'] == CONF_TYPE_FSELECT) {
                $db_conf_store[$k]['options'] = unserialize($s['options']);
            }
        }
    return $db_conf_store;
  }

  /** Determina si un ajuste existe en la base de datos de configuración.
   *
   * @return bool True si el ajuste existe.
   */
  function conf_setting_exists($keyword) {
    return isset($this->db_conf_store[$keyword]);
  }

  /** Obtiene el valor actual de un ajuste de configuración del almacén de la base de datos.
   *
   * @param string El ajuste a obtener.
   * @param boolean Opcional: fuerza a obtener la variable real de la base de datos
   * @return mixed devuelve el valor del ajuste, o false (booleano) si el
   *                ajuste no existe. Como los booleanos de configuración se devuelven
   *                como '0' y '1', se pueden diferenciar de un false
   *                booleano verdadero (usar el operador ===) si un ajuste
   *                no existe.
   */
  function get_conf_setting($keyword, $passthru=false) {
        if ($passthru) {
            // Este es un caso especial, ¿necesito confirmar si el ajuste realmente
            // existe para poder devolver false (booleano) si no?
            //
            global $db;
            $sql = "SELECT `value` FROM tlaniapbx_settings WHERE `keyword` = '$keyword'";
            $value = $db->getOne($sql);
            if (isset($this->db_conf_store[$keyword])) {
                $this->db_conf_store[$keyword]['value'] = $value;
            }
            return $value;
        } elseif (isset($this->db_conf_store[$keyword])) {
            return $this->db_conf_store[$keyword]['value'];
        } else {
            return false;
        }
  }

  /** Obtiene el valor por defecto de un ajuste de configuración del almacén de la base de datos.
   *
   * @param string El ajuste a obtener.
   * @return mixed devuelve el valor por defecto del ajuste, o false (booleano) si
   *                el ajuste no existe. Como los booleanos de configuración se
   *                devuelven como '0' y '1', se pueden diferenciar de un
   *                false booleano verdadero (usar el operador ===) si un ajuste
   *                no existe.
   */
  function get_conf_default_setting($keyword) {
    if (isset($this->db_conf_store[$keyword])) {
      return $this->db_conf_store[$keyword]['defaultval'];
    } else {
      return false;
    }
  }

  /** Restablecer a sus valores por defecto todos los ajustes de configuración especificados en el array pasado.
   *
   * @param array Un array de los ajustes que deben restablecerse.
   * @param array Booleano en true si db_conf_store debe confirmarse en la base
   *                de datos después de restablecerlo.
   * @return int devuelve el número de ajustes que diferían de los valores
   *                actuales.
   */
  function reset_conf_settings($settings, $commit=false) {
    $update_arr = array();
    foreach ($settings as $keyword) {
      $update_arr[$keyword] = $this->db_conf_store[$keyword]['defaultval'];
    }
    return $this->set_conf_values($update_arr,$commit,true);
  }

  /** Establece valores del almacén de configuración, con una opción para confirmar y una opción para
   * anular los ajustes de solo lectura.
   *
   * @param array Un hash de ajustes clave/valor a actualizar.
   * @param bool Booleano en true si db_conf_store debe confirmarse en la base
   *                de datos después de restablecerlo.
   * @param bool Booleano en true si se permite cambiar los ajustes de
   *                solo lectura.
   * @return int devuelve el número de ajustes que diferían de los valores actuales y
   *                quedan marcados como sucios a menos que se escriban.
   */
  function set_conf_values($update_arr, $commit=false, $override_readonly=false) {
        global $amp_conf;
    $cnt = 0;
    if (!is_array($update_arr)) {
      die_tlaniapbx(__("called set_conf_values with a non-array"));
    }
    unset($this->last_update_status);
    foreach($update_arr as $keyword => $value) {
      if (!isset($this->db_conf_store[$keyword])) {
        die_tlaniapbx(sprintf(__("trying to set keyword [%s] to [%s] on uninitialized setting"),$keyword, $value));
      }
      $this->last_update_status[$keyword]['validated'] = false;
      $this->last_update_status[$keyword]['saved'] = false;
      $this->last_update_status[$keyword]['orig_value'] = $value;
      $this->last_update_status[$keyword]['saved_value'] = $value;
      $this->last_update_status[$keyword]['msg'] = '';
      $this->_last_update_status =& $this->last_update_status[$keyword];

      // El usuario y la contraseña de AMI van a manager.conf, donde ';' inicia
      // un comentario y un salto de línea termina la línea: Asterisk leería otro
      // usuario o secret distinto del almacenado y todo login AMI fallaría. Se rechaza (no
      // se almacena ni se aplica nada) sea cual sea la regex de
      // validación que lleve una fila antigua de tlaniapbx_settings.
      if (($keyword == 'AMPMGRUSER' || $keyword == 'AMPMGRPASS') && preg_match('/[;\r\n]/', (string) $value)) {
        $this->_last_update_status['saved_value'] = null;
        $this->_last_update_status['msg'] = __("Invalid value: ';' and line breaks are not allowed (';' starts a comment in manager.conf)");
        continue;
      }

      $prep_value = $this->_prepare_conf_value($value, $this->db_conf_store[$keyword]['type'], $this->db_conf_store[$keyword]['emptyok'], $this->db_conf_store[$keyword]['options']);
      if (!$this->_last_update_status['saved']) {
        // rechazado por la validación (p. ej. su regex): no se almacena, por lo tanto tampoco
        // $amp_conf ni los archivos dependientes (manager.conf) cambian
        continue;
      }

      // Si se informó como guardado, aunque no se haya validado, igualmente se pudo rectificar
      // en algo y por lo tanto se usará. Por ejemplo, si establecemos un entero
      // fuera de rango, igualmente se guardará el valor. Si la función que llama quiere
      // ser estricta, puede no proporcionar la marca commit y comprobar el estado de validación y
      // no guardar/confirmar el valor según sus propios criterios.
      //
      if ($this->_last_update_status['saved']
        && $prep_value != $this->db_conf_store[$keyword]['value']
        && ($prep_value !== '' || $this->db_conf_store[$keyword]['emptyok'])
        && ($override_readonly || !$this->db_conf_store[$keyword]['readonly'])) {

        $this->db_conf_store[$keyword]['value'] = $prep_value;
        $this->db_conf_store[$keyword]['modified'] = true;
        $cnt++;
      }

            // Asegurar que se actualice en amp_conf
            //
            $amp_conf[$keyword] = $prep_value;
            // Procesar algunas palabras clave específicas que requieren acciones adicionales
            //
            $this->_setting_change_special($keyword, $prep_value);

    }
    if ($commit) {
      $this->commit_conf_settings();
    }
    return $cnt;
  }

  /** Obtiene los resultados de la última actualización y se puede usar para obtener
   * errores, valores si los ajustes fueron alterados por la validación, etc.
   *
   * @return array devuelve el hash last_update_status
   */
  function get_last_update_status() {
    return $this->last_update_status;
  }

  // TODO: ¿debería eliminar (o ignorar) la necesidad de value? ¿O debería ofrecer la
  //      opción de establecer valores actual y por defecto diferentes, ya que hay algunos
  //      escenarios de migración que lo admitirían?
  /** Se usa para insertar o actualizar un ajuste existente, como en
   * un script de instalación. $vars incluirá algunos campos obligatorios y
   * somos estrictos con un die_freebpx() si faltan.
   *
   * el parámetro value no se alterará en memoria ni en la base de datos
   * si el ajuste ya fue definido, pero la mayoría de los demás ajustes se
   * pueden cambiar, con la excepción del ajuste type, que debe ser el mismo una vez
   * creado, o hay que eliminar el ajuste por completo si se va a cambiar
   * el tipo.
   *
   * @param string la keyword del ajuste
   * @param array un array de parámetros con todos
   *                los ajustes [value] obligatorio, valor del ajuste
   *                [name] obligatorio, descripción corta amigable [level] opcional, por
   *                defecto 0, nivel del ajuste [description] obligatorio, descripción
   *                larga para el tooltip [type] obligatorio, tipo de
   *                ajuste [options] condicional, obligatorio para selects,
   *                opcional para otros. Para INT un array de 2
   *                              posiciones indica el rango permitido,
   *                              para otros es una validación REGEX,
   *                              para BOOL, nada [emptyok] opcional, por defecto
   *                true, si el ajuste puede estar en blanco [defaultval]
   *                obligatorio e igual a value [readonly]
   *                opcional, por defecto false, si es de solo
   *                lectura [hidden] opcional, por defecto false, si está
   *                oculto [category] obligatorio, categoría del ajuste [module]
   *                opcional, nombre del módulo que posee el ajuste y
   *                              si el ajuste solo debe existir
   *                              cuando el módulo esté instalado. Si se
   *                              establece, desinstalar el módulo lo eliminará
   *                automáticamente. [sortorder] clave de orden 'primary' para la presentación
   * @param bool true si se debe confirmar de vuelta a la base de datos
   */
  function define_conf_setting($keyword,$vars,$commit=false) {
    global $amp_conf;

    unset($this->last_update_status);
    $this->last_update_status[$keyword]['validated'] = false;
    $this->last_update_status[$keyword]['saved'] = false;
    $this->last_update_status[$keyword]['orig_value'] = $vars['value'];
    $this->last_update_status[$keyword]['saved_value'] = $vars['value'];
    $this->last_update_status[$keyword]['msg'] = '';

    $this->_last_update_status =& $this->last_update_status[$keyword];

    $attributes = array(
        'keyword' => '',
        'value' => '',
        'name' => '',
        'level' => 0,
        'description' => 'No Description Provided', // No aplicar gettext a esto
        'type' => '',
        'options' => '',
        'defaultval' => '',
        'readonly' => 0,
        'hidden' => 0,
        'category' => 'Undefined Category', // No aplicar gettext a esto
        'module' => '',
        'emptyok' => 1,
        'sortorder' => 0,
        'modified' => false, // establecer en false para comparar con el array existente
      );
    // Debe tener tipo y valor; si no hay tipo, _prepared_conf_value lanzará un error
    $new_setting = !isset($this->db_conf_store[$keyword]);
    // Si no es un ajuste nuevo, asignar por defecto los valores apropiados que no se hayan establecido
    //
    if (!$new_setting) {
      if (!isset($vars['defaultval'])) {
        $vars['defaultval'] = $this->db_conf_store[$keyword]['defaultval'];
      }
      if (!isset($vars['name'])) {
        $vars['name'] = $this->db_conf_store[$keyword]['name'];
      }
      if (!isset($vars['level'])) {
        $vars['level'] = $this->db_conf_store[$keyword]['level'];
      }
      if (!isset($vars['type'])) {
        $vars['type'] = $this->db_conf_store[$keyword]['type'];
      }
      if (!isset($vars['description'])) {
        $vars['description'] = $this->db_conf_store[$keyword]['description'];
      }
      if (!isset($vars['options'])) {
        $vars['options'] = $this->db_conf_store[$keyword]['options'];
      }
      if (!isset($vars['readonly'])) {
        $vars['readonly'] = $this->db_conf_store[$keyword]['readonly'];
      }
      if (!isset($vars['hidden'])) {
        $vars['hidden'] = $this->db_conf_store[$keyword]['hidden'];
      }
      if (!isset($vars['category'])) {
        $vars['category'] = $this->db_conf_store[$keyword]['category'];
      }
      if (!isset($vars['sortorder'])) {
        $vars['sortorder'] = $this->db_conf_store[$keyword]['sortorder'];
      }
    }
    if (!$new_setting && $vars['type'] != $this->db_conf_store[$keyword]['type']) {
      die_tlaniapbx(sprintf(__("you can't convert an existing type, keyword [%s]"),$keyword));
    }
    if (!isset($vars['value']) || !isset($vars['defaultval'])) {
      die_tlaniapbx(sprintf(__("missing value and/or defaultval required for [%s]"),$keyword));
    } else {
      $attributes['keyword'] = $keyword;
      $attributes['type'] = $vars['type'];
    }
    switch ($vars['type']) {
    case CONF_TYPE_SELECT:
      if (!isset($vars['options']) || $vars['options'] == '') {
        die_tlaniapbx(sprintf(__("missing options for keyword [%s] required if type is select"),$keyword));
      } else {
        $opt_array =  is_array($vars['options']) ? $vars['options'] : explode(',',$vars['options']);
        foreach($opt_array as $av) {
          $trim_options[] = trim($av);
        }
        $attributes['options'] = implode(',',$trim_options);
        unset($opt_array);
        unset($trim_options);
      }
    break;
    case CONF_TYPE_FSELECT:
      if (!isset($vars['options']) || !is_array($vars['options'])) {
        die_tlaniapbx(sprintf(__("missing options array for keyword [%s] required if type is select"),$keyword));
      } else {
        $attributes['options'] = serialize($vars['options']);
            }
    break;
    case CONF_TYPE_INT:
      if (isset($vars['options']) && $vars['options'] != '') {
        $validate_options = !is_array($vars['options']) ? explode(',',$vars['options']) : $vars['options'];
        if (count($validate_options) != 2 || !is_numeric($validate_options[0]) || !is_numeric($validate_options[1])) {
          die_tlaniapbx(sprintf(__("invalid validation options provided for keyword %s: %s"),$keyword,implode(',',$validate_options)));
        } else {
          $attributes['options'] = (int) $validate_options[0] . ',' . (int) $validate_options[1];
        }
      }
    break;
    case CONF_TYPE_TEXT:
    case CONF_TYPE_DIR:
      if (isset($vars['options'])) {
        $attributes['options'] = $vars['options'];
      }
    break;
    }

    if (isset($vars['level'])) {
      $attributes['level'] = (int) $vars['level'] > 0 ? ((int) $vars['level'] < 10 ? (int) $vars['level'] : 10) : 0;
    }
    if (isset($vars['category']) && $vars['category']) {
      $attributes['category'] = $vars['category'];
    }
    $optional = array('readonly', 'hidden', 'emptyok');
    foreach ($optional as $atrib) {
      if (isset($vars[$atrib])) {
        $attributes[$atrib] = $vars[$atrib] ? '1' : '0';
      }
    }
    $optional = array('name', 'description', 'module', 'sortorder');
    foreach ($optional as $atrib) {
      if (isset($vars[$atrib])) {
        $attributes[$atrib] = $vars[$atrib];
      }
    }
    if ($attributes['name'] == '') {
      $attributes['name'] = $attributes['keyword'];
    }

    // validar aunque ya esté establecido, para detectar errores de código pronto aunque no lo usemos
    $value = $this->_prepare_conf_value($vars['value'], $vars['type'] ,$attributes['emptyok'], $attributes['options']);
    $attributes['value'] = $new_setting ? $value : $this->db_conf_store[$keyword];
    $attributes['defaultval'] = $this->_prepare_conf_value($vars['defaultval'], $vars['type'] ,$attributes['emptyok'], $attributes['options']);

    // Seamos realmente estrictos aquí: si algo violó la validación, fallamos. Este método
    // solo se llama para definir ajustes nuevos, esto detecta errores de programación desde el principio.
    //
    if (!$this->_last_update_status['validated']) {
      die_tlaniapbx(
        sprintf(__("method define_conf_setting() failed to pass validation for keyword [%s] setting value [%s], error msg if supplied [%s]"),
        $keyword, $vars['value'], $this->_last_update_status['msg'])
      );
    }

    if ($new_setting || $attributes != $this->db_conf_store[$keyword]) {
      if (!$new_setting) {
        unset($attributes['keyword']);
        unset($attributes['value']);
        unset($attributes['type']);
        unset($attributes['modified']);
      }
      foreach ($attributes as $key => $val) {
        $this->db_conf_store[$keyword][$key] = $val;
      }
      if ($new_setting) {
        $this->conf[$keyword] =& $this->db_conf_store[$keyword]['value'];
        $amp_conf[$keyword] =& $this->conf[$keyword];
      }
      $this->db_conf_store[$keyword]['modified'] = true;
    }
    if ($commit) {
      $this->commit_conf_settings();
    }
  }

  /** Elimina un conjunto de ajustes de db_conf_store; se usa en funciones como los
   * scripts de desinstalación si los ajustes ya no hacen falta.
   *
   * @param array array de ajustes a eliminar
   */
  function remove_conf_settings($settings) {
    global $db,$amp_conf;
    if (!is_array($settings)) {
      $settings = array($settings);
    }
    foreach ($settings as $setting) {
      if (isset($this->db_conf_store[$setting]) ) {
        unset($this->db_conf_store[$setting]);
      }
      if (isset($this->conf[$setting])) {
        unset($this->conf[$setting]);
      }
      //por compatibilidad con lo heredado
      if (isset($amp_conf[$setting])) {
        unset($amp_conf[$setting]);
      }
    }
    $sql = "DELETE FROM tlaniapbx_settings WHERE keyword in ('".implode("','",$settings)."')";
    $result = $db->query($sql);
    if(DB::IsError($result)) {
      die_tlaniapbx(__('fatal error deleting rows from tlaniapbx_settings, sql query: %s').$sql);
    }
  }

  /** Exactamente igual que el método remove_conf_setting(); se puede usar
   * cualquiera, ya que ambos detectan uno o varios ajustes.
   *
   * @param array array de ajustes a eliminar
   */
  function remove_conf_setting($setting) {
    return $this->remove_conf_settings($setting);
  }

  // TODO: modificar para eliminar también los ajustes en memoria
  //
  /** Elimina todos los ajustes con la propiedad de módulo indicada; se
   * usa en funciones como la desinstalación de módulos.
   *
   * @param array array de ajustes a eliminar
   */
  function remove_module_settings($module) {
    global $db;
    $sql = "DELETE FROM tlaniapbx_settings WHERE module = '$module'";
    $result = $db->query($sql);
    if(DB::IsError($result)) {
      die_tlaniapbx(__('fatal error deleting rows from tlaniapbx_settings, sql query: %s').$sql);
    }
  }

  /** Confirmar de vuelta a la base de datos todos los ajustes en memoria que se hayan marcado como modificados.
   *
   * @return int El número de ajustes modificados que se confirmaron.
   */
  function commit_conf_settings() {
    global $db;
    $update_array = array();
    if(empty($this->db_conf_store)) {
        return 0;
    }
    foreach ($this->db_conf_store as $keyword => $atrib) {
      if (!$atrib['modified']) {
        continue;
      }
      //TODO: confirmar que prepare con ? hace un escapeSimple() o equivalente; la documentación dice que sí
      $update_array[] = array(
        $keyword,
        $atrib['value'],
        $atrib['name'],
        $atrib['level'],
        $atrib['description'],
        $atrib['type'],
        $atrib['options'],
        $atrib['defaultval'],
        $atrib['readonly'],
        $atrib['hidden'],
        $atrib['category'],
        $atrib['module'],
        $atrib['emptyok'],
        $atrib['sortorder'],
      );
      $this->db_conf_store[$keyword]['modified'] = false;
    }
    if (empty($update_array)) {
      return 0;
    }
    $sql = 'REPLACE INTO tlaniapbx_settings
      (keyword, value, name, level, description, type, options, defaultval, readonly, hidden, category, module, emptyok, sortorder)
      VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)';
    $compiled = $db->prepare($sql);
    $result = $db->executeMultiple($compiled,$update_array);
    if(DB::IsError($result)) {
      die_tlaniapbx(__('fatal error updating tlaniapbx_settings table'));
    }
    return count($update_array);
  }

  /**
   *
   * MÉTODOS PRIVADOS (sin usar private de php para que siga siendo compatible con php4)
   *
   */

  /** prepara un valor para insertarlo en los ajustes de configuración usando la información
   * de tipo y las reglas de validación proporcionadas. Los enteros fuera de
   * rango se establecerán en el valor más bajo o más alto. Los
   * problemas de validación se registran y se pueden examinar con el método get_last_update_status().
   *
   * @param mixed entero, cadena o booleano a preparar
   * @param type el tipo que se valida
   * @param bool atributo emptyok de este ajuste
   * @param mixed cadena o array de opciones usado para validar el tipo
   *
   * @return string valor a insertar en el
   *                almacén; last_update_status se actualiza con los problemas relevantes
   */
  function _prepare_conf_value($value, $type, $emptyok, $options = false) {
    switch ($type) {

    case CONF_TYPE_BOOL:
      $ret = $value ? 1 : 0;
      $this->_last_update_status['validated'] = true;
      break;

    case CONF_TYPE_SELECT:
      $val_arr = explode(',',$options);
      if (in_array($value,$val_arr)) {
        $ret = $value;
        $this->_last_update_status['validated'] = true;
      } else {
        $ret = null;
        $this->_last_update_status['validated'] = false;
        $this->_last_update_status['msg'] = __("Invalid value supplied to select");
        $this->_last_update_status['saved_value'] = $ret;
        $this->_last_update_status['saved'] = false;
        //
        // NOTA: se retorna de la función antes de tiempo.
        return $ret;
      }
      break;

    case CONF_TYPE_FSELECT:
            if (!is_array($options)) {
                $options = unserialize($options);
            }
      if (array_key_exists($value, $options)) {
        $ret = $value;
        $this->_last_update_status['validated'] = true;
      } else {
        $ret = null;
        $this->_last_update_status['validated'] = false;
        $this->_last_update_status['msg'] = __("Invalid value supplied to select");
        $this->_last_update_status['saved_value'] = $ret;
        $this->_last_update_status['saved'] = false;
        //
        // NOTA: se retorna de la función antes de tiempo.
        return $ret;
      }
      break;

    case CONF_TYPE_DIR:
      // no consideramos un error de validación una '/' final en un directorio
      $value = rtrim($value,'/');
      // NOTA: continúa en CONF_TYPE_TEXT, SIN break a propósito.
      //       |
      //       |
      //       V
    case CONF_TYPE_TEXT:
      if ($value == '' && !$emptyok) {
        // el valor vacío se conserva tal cual (antes $ret quedaba sin definir y una fila
        // importada pasaba a NULL); set_conf_values() no lo guarda porque emptyok=0
        $ret = $value;
        $this->_last_update_status['validated'] = false;
        $this->_last_update_status['msg'] = __("Empty value not allowed for this field");
      } else if ($options != '' && $value != '') {
        if (preg_match($options,$value)) {
          $ret = $value;
          $this->_last_update_status['validated'] = true;
        } else {
          $ret = null;
          $this->_last_update_status['validated'] = false;
          $this->_last_update_status['msg'] = sprintf(__("Invalid value supplied violates the validation regex: %s"),$options);
          $this->_last_update_status['saved_value'] = $ret;
          $this->_last_update_status['saved'] = false;
          //
          // NOTA: se retorna de la función antes de tiempo.
          return $ret;
        }
      } else {
        $ret = $value;
        $this->_last_update_status['validated'] = true;
      }
      break;

    case CONF_TYPE_INT:
      $ret = !is_numeric($value) && $value != '' ? '' : $value;
      $ret = $emptyok && (string) trim($ret) === '' ? '' : (int) $ret;

      if ($options != '' && (string) $ret !== '') {
        $range = is_array($options) ? $options : explode(',',$options);
        switch ($ret) {
        case $ret < $range[0]:
          $ret = $range[0];
          $this->_last_update_status['validated'] = false;
          $this->_last_update_status['msg'] = sprintf(__("Value [%s] out of range, changed to [%s]"),$value,$ret);
        break;
        case $ret > $range[1]:
          $ret = $range[1];
          $this->_last_update_status['validated'] = false;
          $this->_last_update_status['msg'] = sprintf(__("Value [%s] out of range, changed to [%s]"),$value,$ret);
        break;
        default:
          $this->_last_update_status['validated'] = (string) $ret === (string) $value;
        break;
        }
      } else {
        $this->_last_update_status['validated'] = (string) $ret === (string) $value;
      }
      break;

    default:
      die_tlaniapbx(sprintf(__("unknown type: [%s]"),$type));
      break;
    }
    $this->_last_update_status['saved_value'] = $ret;
    $this->_last_update_status['saved'] = true;
    return $ret;
  }

    /** Tratar los casos especiales de ajustes que cambian y requieren acciones adicionales
     *
     * Algunos ajustes requieren acciones adicionales cuando cambian. Cada vez que establezcamos, restablezcamos, etc.
     * los ajustes, deberíamos llamar a esta función.
     *
     * @param string $keyword el ajuste que se debe atender
     * @param string $value el nuevo valor del ajuste que acaba de cambiar
     *
     * @return null
     */
    function _setting_change_special($keyword, $prep_value) {
        switch ($keyword) {
            case 'AMPMGRPASS':
                ipbx_ami_update(false, $prep_value);
            break;
            case 'AMPMGRUSER':
                ipbx_ami_update($prep_value, false);
            break;
            case 'ASTMGRWRITETIMEOUT':
                ipbx_ami_update(false, false, true);
            break;
            default:
            break;
        }
    }
}

/** OBSOLETO: usar $amp_conf proporcionado por bootstrap o la clase tlaniapbx_conf.
 * Esto debe estar en un if (!function_exists('parse_amportal_conf')) porque al actualizar de
 * 2.8 a 2.9 el antiguo functions.inc.php está cargado actualmente y
 * llama a funciones que incluyen esto.
 *
 * @param string nombre de archivo de amportal.conf a pasar al método parse_amportal_conf
 *
 * @return array array $amp_conf
 */
if (!function_exists('parse_amportal_conf')) {
  function parse_amportal_conf($conf) {
    global $db;

    if (!is_object($db)) {
      $restrict_mods = true;
      $bootstrap_settings['skip_astman'] = true;
      if (!@include_once(getenv('TLANIAPBX_CONF') ? getenv('TLANIAPBX_CONF') : '/etc/tlaniapbx.conf')) {
          include_once('/etc/asterisk/tlaniapbx.conf');
      }
    }

    $tlaniapbx_conf =& tlaniapbx_conf::create();

    tlaniapbx_log(IPBX_LOG_ERROR,'parse_amportal_conf() is deprecated. Use of bootstrap.php creates $amp_conf');
    return $tlaniapbx_conf->parse_amportal_conf($conf);
  }
}
?>
