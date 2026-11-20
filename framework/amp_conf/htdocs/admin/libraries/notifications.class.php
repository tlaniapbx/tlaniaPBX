<?php
/**
* Notificaciones de IssabelPBX
*
* @package IssabelPBX
*/

define("NOTIFICATION_TYPE_CRITICAL", 100);
define("NOTIFICATION_TYPE_SECURITY", 200);
define("NOTIFICATION_TYPE_UPDATE",  300);
define("NOTIFICATION_TYPE_ERROR",    400);
define("NOTIFICATION_TYPE_WARNING" , 500);
define("NOTIFICATION_TYPE_NOTICE",   600);

/**
* Clase de notificaciones de IssabelPBX
*
* @package IssabelPBX
*/
class notifications{

	var $not_loaded = true;
	var $notification_table = array();
	var $_db;
		
	/** 
	* Crear la clase Notification de forma estática, comprobando que la clase no se haya cargado ya
	*
	* @param object Objeto de base de datos
	* @return object Objeto Notification
	*/
	public static function &create(&$db) {
		static $obj;
		if (!isset($obj)) {
			$obj = new notifications($db);
		}
		return $obj;
	}

	/** 
	* Crear la clase Notification
	*
	* @param object Objeto de base de datos
	*/
	function __construct(&$db) {
		$this->_db =& $db;
	}

    /**
    * Comprobar si la notificación ya existe
    * 
    * @param string $module Nombre raw del módulo que lo solicita
    * @param string $id ID de la notificación
    * @return int Devuelve el número de notificaciones por módulo e id
    */
      function exists($module, $id) {
        $count = sql("SELECT count(*) FROM notifications WHERE `module` = '$module' AND `id` = '$id'", 'getOne');
        return ($count);
      }

    /**
      * Agregar un mensaje de notificación crítica
      * 
      * @param string $module Nombre raw del módulo que lo solicita
      * @param string $id ID de la notificación
      * @param string $display_text El texto que se mostrará como asunto/encabezado del mensaje
      * @param string $extended_text El texto extendido de la notificación cuando se expande
      * @param string $link El enlace asociado a la notificación
      * @param bool $reset Restablecer la notificación al actualizar el módulo
      * @param bool $candelete Si el usuario puede eliminar la notificación en la página de notificaciones
      * @return int Devuelve el número de notificaciones por módulo e id
      */
	function add_critical($module, $id, $display_text, $extended_text="", $link="", $reset=true, $candelete=false) {
		$this->_add_type(NOTIFICATION_TYPE_CRITICAL, $module, $id, $display_text, $extended_text, $link, $reset, $candelete);
        $this->_issabelpbx_log(IPBX_LOG_CRITICAL, $module, $id, $display_text, $extended_text);
	}
	/**
      * Agregar un mensaje de notificación de seguridad
      * 
      * @param string $module Nombre raw del módulo que lo solicita
      * @param string $id ID de la notificación
      * @param string $display_text El texto que se mostrará como asunto/encabezado del mensaje
      * @param string $extended_text El texto extendido de la notificación cuando se expande
      * @param string $link El enlace asociado a la notificación
      * @param bool $reset Restablecer la notificación al actualizar el módulo
      * @param bool $candelete Si el usuario puede eliminar la notificación en la página de notificaciones
      * @return int Devuelve el número de notificaciones por módulo e id
      */
	function add_security($module, $id, $display_text, $extended_text="", $link="", $reset=true, $candelete=false) {
		$this->_add_type(NOTIFICATION_TYPE_SECURITY, $module, $id, $display_text, $extended_text, $link, $reset, $candelete);
        $this->_issabelpbx_log(IPBX_LOG_SECURITY, $module, $id, $display_text, $extended_text);
	}
	/**
      * Agregar un mensaje de notificación de actualización
      * 
      * @param string $module Nombre raw del módulo que lo solicita
      * @param string $id ID de la notificación
      * @param string $display_text El texto que se mostrará como asunto/encabezado del mensaje
      * @param string $extended_text El texto extendido de la notificación cuando se expande
      * @param string $link El enlace asociado a la notificación
      * @param bool $reset Restablecer la notificación al actualizar el módulo
      * @param bool $candelete Si el usuario puede eliminar la notificación en la página de notificaciones
      * @return int Devuelve el número de notificaciones por módulo e id
      */
	function add_update($module, $id, $display_text, $extended_text="", $link="", $reset=false, $candelete=false) {
		$this->_add_type(NOTIFICATION_TYPE_UPDATE, $module, $id, $display_text, $extended_text, $link, $reset, $candelete);
        $this->_issabelpbx_log(IPBX_LOG_UPDATE, $module, $id, $display_text, $extended_text);
	}
	/**
      * Agregar un mensaje de notificación de error
      * 
      * @param string $module Nombre raw del módulo que lo solicita
      * @param string $id ID de la notificación
      * @param string $display_text El texto que se mostrará como asunto/encabezado del mensaje
      * @param string $extended_text El texto extendido de la notificación cuando se expande
      * @param string $link El enlace asociado a la notificación
      * @param bool $reset Restablecer la notificación al actualizar el módulo
      * @param bool $candelete Si el usuario puede eliminar la notificación en la página de notificaciones
      * @return int Devuelve el número de notificaciones por módulo e id
      */
	function add_error($module, $id, $display_text, $extended_text="", $link="", $reset=false, $candelete=false) {
		$this->_add_type(NOTIFICATION_TYPE_ERROR, $module, $id, $display_text, $extended_text, $link, $reset, $candelete);
        $this->_issabelpbx_log(IPBX_LOG_ERROR, $module, $id, $display_text, $extended_text);
	}
	/**
      * Agregar un mensaje de notificación de advertencia
      * 
      * @param string $module Nombre raw del módulo que lo solicita
      * @param string $id ID de la notificación
      * @param string $display_text El texto que se mostrará como asunto/encabezado del mensaje
      * @param string $extended_text El texto extendido de la notificación cuando se expande
      * @param string $link El enlace asociado a la notificación
      * @param bool $reset Restablecer la notificación al actualizar el módulo
      * @param bool $candelete Si el usuario puede eliminar la notificación en la página de notificaciones
      * @return int Devuelve el número de notificaciones por módulo e id
      */
	function add_warning($module, $id, $display_text, $extended_text="", $link="", $reset=false, $candelete=false) {
		$this->_add_type(NOTIFICATION_TYPE_WARNING, $module, $id, $display_text, $extended_text, $link, $reset, $candelete);
        $this->_issabelpbx_log(IPBX_LOG_WARNING, $module, $id, $display_text, $extended_text);
	}
	/**
      * Agregar un mensaje de notificación de aviso
      * 
      * @param string $module Nombre raw del módulo que lo solicita
      * @param string $id ID de la notificación
      * @param string $display_text El texto que se mostrará como asunto/encabezado del mensaje
      * @param string $extended_text El texto extendido de la notificación cuando se expande
      * @param string $link El enlace asociado a la notificación
      * @param bool $reset Restablecer la notificación al actualizar el módulo
      * @param bool $candelete Si el usuario puede eliminar la notificación en la página de notificaciones
      * @return int Devuelve el número de notificaciones por módulo e id
      */
	function add_notice($module, $id, $display_text, $extended_text="", $link="", $reset=false, $candelete=true) {
		$this->_add_type(NOTIFICATION_TYPE_NOTICE, $module, $id, $display_text, $extended_text, $link, $reset, $candelete);
        $this->_issabelpbx_log(IPBX_LOG_NOTICE, $module, $id, $display_text, $extended_text);
	}

    /**
      * Listar todos los mensajes críticos
      * 
      * @param bool $show_reset Mostrar los mensajes que se pueden restablecer
      * @return array Devuelve la lista de mensajes
      */
	function list_critical($show_reset=false) {
		return $this->_list(NOTIFICATION_TYPE_CRITICAL, $show_reset);
	}
	/**
      * Listar todos los mensajes de seguridad
      * 
      * @param bool $show_reset Mostrar los mensajes que se pueden restablecer
      * @return array Devuelve la lista de mensajes
      */
	function list_security($show_reset=false) {
		return $this->_list(NOTIFICATION_TYPE_SECURITY, $show_reset);
	}
	/**
      * Listar todos los mensajes de actualización
      * 
      * @param bool $show_reset Mostrar los mensajes que se pueden restablecer
      * @return array Devuelve la lista de mensajes
      */
	function list_update($show_reset=false) {
		return $this->_list(NOTIFICATION_TYPE_UPDATE, $show_reset);
	}
	/**
      * Listar todos los mensajes de error
      * 
      * @param bool $show_reset Mostrar los mensajes que se pueden restablecer
      * @return array Devuelve la lista de mensajes
      */
	function list_error($show_reset=false) {
		return $this->_list(NOTIFICATION_TYPE_ERROR, $show_reset);
	}
	/**
      * Listar todos los mensajes de advertencia
      * 
      * @param bool $show_reset Mostrar los mensajes que se pueden restablecer
      * @return array Devuelve la lista de mensajes
      */
	function list_warning($show_reset=false) {
		return $this->_list(NOTIFICATION_TYPE_WARNING, $show_reset);
	}
	/**
      * Listar todos los mensajes de aviso
      * 
      * @param bool $show_reset Mostrar los mensajes que se pueden restablecer
      * @return array Devuelve la lista de mensajes
      */
	function list_notice($show_reset=false) {
		return $this->_list(NOTIFICATION_TYPE_NOTICE, $show_reset);
	}
	/**
      * Listar todos los mensajes
      * 
      * @param bool $show_reset Mostrar los mensajes que se pueden restablecer
      * @return array Devuelve la lista de mensajes
      */
	function list_all($show_reset=false) {
		return $this->_list("", $show_reset);
	}


    /**
      * Restablecer el estado (oculta/visible) de las notificaciones del módulo y el id
      * 
      * @param string $module Nombre raw del módulo que lo solicita
      * @param string $id ID de la notificación
      */
	function reset($module, $id) {
		$module        = q($module);
		$id            = q($id);

		$sql = "UPDATE notifications SET reset = 1 WHERE module = $module AND id = $id";
		sql($sql);
	}
    /**
      * Eliminar a la fuerza las notificaciones de todos los niveles especificados
      * 
      * @param NOTIFICAION LEVEL o vacío para TODOS los niveles
      */
	function delete_level($level="") {

		$sql = "DELETE FROM notifications";
		if ($level == '') {
			$level        = q($level);
			$sql .= ' ' . "WHERE level = $level";
		}
		sql($sql);
	}

    /**
      * Eliminar a la fuerza las notificaciones del módulo y el id
      * 
      * @param string $module Nombre raw del módulo que lo solicita
      * @param string $id ID de la notificación
      */
	function delete($module, $id) {
		$module        = q($module);
		$id            = q($id);

		$sql = "DELETE FROM notifications WHERE module = $module AND id = $id";
		sql($sql);
	}

    /**
      * Eliminar las notificaciones del módulo y el id si lo permite `candelete`
      * 
      * @param string $module Nombre raw del módulo que lo solicita
      * @param string $id ID de la notificación
      */
	function safe_delete($module, $id) {
		$module        = q($module);
		$id            = q($id);

		$sql = "DELETE FROM notifications WHERE module = $module AND id = $id AND candelete = 1";
		sql($sql);
	}

    /**
		 * Ignorar todas las notificaciones futuras de este tipo y eliminar
		 * las que haya actualmente
		 * 
		 * @param string $module Nombre raw del módulo que lo solicita
		 * @param string $id ID de la notificación
		 */
	function ignore_forever($module, $id) {

		$issabelpbx_conf =& issabelpbx_conf::create();
		$setting = "NOTIFICATION_IGNORE_{$module}_{$id}";

		if (!$issabelpbx_conf->conf_setting_exists($setting)) {
			$set['value'] = true;
			$set['defaultval'] =& $set['value'];
			$set['options'] = '';
			$set['readonly'] = 1;
			$set['hidden'] = 1;
			$set['level'] = 10;
			$set['module'] = '';
			$set['category'] = 'Internal Use';
			$set['emptyok'] = 0;
			$set['name'] = "Ignore Notifications $module-$id";
			$set['description'] = "Always ignore notifications for $module-$id";
			$set['type'] = CONF_TYPE_BOOL;
			$issabelpbx_conf->define_conf_setting($setting,$set,true);
		} else {
			$issabelpbx_conf->set_conf_values(array($setting => true), true, true);
		}
		$this->delete($module, $id);
		return true;
	}

    /**
		 * Volver a prestar atención a este tipo de notificación
		 * 
		 * Deshace el efecto del método ignore_forever
		 * 
		 * @param string $module Nombre raw del módulo que lo solicita
		 * @param string $id ID de la notificación
		 */
	function undo_ignore_forever($module, $id) {

		$issabelpbx_conf =& issabelpbx_conf::create();
		$setting = "NOTIFICATION_IGNORE_{$module}_{$id}";

		$issabelpbx_conf->remove_conf_setting($setting);
	}


	/* Funciones internas
	 */

 	/**
       * Agregar un mensaje de notificación
       * 
       * @param const $level Nivel de notificación
       * @param string $module Nombre raw del módulo que lo solicita
       * @param string $id ID de la notificación
       * @param string $display_text El texto que se mostrará como asunto/encabezado del mensaje
       * @param string $extended_text El texto extendido de la notificación cuando se expande
       * @param string $link El enlace asociado a la notificación
       * @param bool $reset Restablecer la notificación al actualizar el módulo
       * @param bool $candelete Si el usuario puede eliminar la notificación en la página de notificaciones
       * @return int Devuelve el número de notificaciones por módulo e id
       * @ignore 
       */
	function _add_type($level, $module, $id, $display_text, $extended_text="", $link="", $reset=false, $candelete=false) {
		global $amp_conf;
		if (!empty($amp_conf["NOTIFICATION_IGNORE_{$module}_{$id}"])) {
			return null;
		}

		if ($this->not_loaded) {
			$this->notification_table = $this->_list("",true);
			$this->not_loaded = false;
		}

		$existing_row = false;
		foreach ($this->notification_table as $row) {
			if ($row['module'] == $module && $row['id'] == $id ) {
				$existing_row = $row;
				break;
			}
		}
		// Se encontró una fila existente: comprobar si algo cambió o si se supone que debemos restablecerla
		//
		$candelete = $candelete ? 1 : 0;
		if ($existing_row) {

			if (($reset && $existing_row['reset'] == 1) || $existing_row['level'] != $level || $existing_row['display_text'] != $display_text || $existing_row['extended_text'] != $extended_text || $existing_row['link'] != $link || $existing_row['candelete'] == $candelete) {

				// Si $reset tiene el caso especial PASSIVE, las actualizaciones no cambiarán su valor en un update
				//
				$reset_value = ($reset == 'PASSIVE') ? $existing_row['reset'] : 0;

				$module        = q($module);
				$id            = q($id);
				$level         = q($level);
				$display_text  = q($display_text);
				$extended_text = q($extended_text);
				$link          = q($link);
				$now = time();
				$sql = "UPDATE notifications SET
					level = $level,
					display_text = $display_text,
					extended_text = $extended_text,
					link = $link,
					reset = $reset_value,
					candelete = $candelete,
					timestamp = $now
					WHERE module = $module AND id = $id
				";
				sql($sql);

				// TODO: realmente debería agregar esto a la caché interna, pero ¿con qué
				//       frecuencia se llama esto como para que sea un problema?
				$this->not_loaded = true;
			}
		} else {
			// No hay fila existente, así que insertar esta nueva
			//
			$now           = time();
			$module        = q($module);
			$id            = q($id);
			$level         = q($level);
			$display_text  = q($display_text);
			$extended_text = q($extended_text);
			$link          = q($link);
			$sql = "INSERT INTO notifications 
				(module, id, level, display_text, extended_text, link, reset, candelete, timestamp)
				VALUES 
				($module, $id, $level, $display_text, $extended_text, $link, 0, $candelete, $now)
			";
			sql($sql);

			// TODO: realmente debería agregar esto a la caché interna, pero ¿con qué
			//       frecuencia se llama esto como para que sea un problema?
			$this->not_loaded = true;
		}
	}

	/**
      * Listar mensajes por nivel
      * 
      * @param const $level Nivel de notificación a mostrar (puede estar vacío para todos)
      * @param bool $show_reset Mostrar los mensajes que se pueden restablecer
      * @return array Devuelve la lista de mensajes
      * @ignore
      */
	function _list($level, $show_reset=false) {

		$level = q($level);
		$where = array();

		if (!$show_reset) {
			$where[] = "reset = 0";
		}

		switch ($level) {
			case NOTIFICATION_TYPE_CRITICAL:
			case NOTIFICATION_TYPE_SECURITY:
			case NOTIFICATION_TYPE_UPDATE:
			case NOTIFICATION_TYPE_ERROR:
			case NOTIFICATION_TYPE_WARNING:
			case NOTIFICATION_TYPE_NOTICE:
				$where[] = "level = $level ";
				break;
			default:
		}
		$sql = "SELECT * FROM notifications ";
		if (count($where)) {
			$sql .= " WHERE ".implode(" AND ", $where);
		}
		$sql .= " ORDER BY level, module";

		$list = sql($sql,"getAll",DB_FETCHMODE_ASSOC);
		return $list;
	}

	/**
      * Registro (logging) de IssabelPBX
      * 
      * @param const $level Nivel de notificación a mostrar (puede estar vacío para todos)
      * @param string $module Nombre raw del módulo que lo solicita
      * @param string $id ID de la notificación
      * @param string $display_text El texto que se mostrará como asunto/encabezado del mensaje
      * @ignore
      */
  function _issabelpbx_log($level, $module, $id, $display_text, $extended_text=null) {
    global $amp_conf;
    if ($amp_conf['LOG_NOTIFICATIONS']) {
			if ($extended_text) {
				$display_text .= " ($extended_text)";
			}
			issabelpbx_log($level,"[NOTIFICATION]-[$module]-[$id] - $display_text");
		}
	}
	/** 
	* Devuelve el número de notificaciones activas
	*
	* @return int Número de notificaciones activas
	*/
	function get_num_active() {
		$sql = "SELECT COUNT(id) FROM notifications WHERE reset = 0";
		return sql($sql,'getOne');
	}
}
