<?php
/**
 * Clase de mensajería y mensajes de error de IssabelPBX
 *
 * short sistema de mensajería y reporte de errores de módulos / framework
 *
 * @author Philippe Lindheimer
 */
class fwmsg {

	// Dónde se almacenan los errores
	//
	static private $errors = array();
	static private $dest_set = false;

	/**
	 * set_error()
	 * registrar brevemente un error en el framework para su procesamiento
	 *
	 * @access static public
	 * @param string
	 * @param string
	 *
	 * recibe una cadena y un id de elemento opcional del formulario donde ocurrió el error de
	 * validación del lado del servidor.
	 *
	 * TODO: ¿esto debe cambiarse para almacenarse en la sesión? Puede haber escenarios
	 *       en que deba conservarse entre redirecciones.
	 */
	static public function set_error($msg, $elem_id = false) {
		// TODO: ¿esto también tiene que establecerse en la SESSION?
		//       (escenarios como redirect_continue)
		self::$errors[] = array('msg' => $msg, 'elem_id' => $elem_id);
	}

	/**
	 * get_errors()
	 * devolver brevemente el array de errores reportados
	 *
	 * @access static public
	 * @return array
	 *
	 * devuelve el array de todos los errores registrados; para cada mensaje registrado tendrá el id de
	 * elemento que se pasó, o false (booleano) si no se pasó.
	 */
	static public function get_errors() {
		return self::$errors;
	}

	/**
	 * errors()
	 * devuelve true si hay errores reportados
	 *
	 * @access static public
	 * @return boolean
	 *
	 * si el array de errores está vacío devolverá false; de lo contrario, true
	 */
	static public function errors() {
		return !empty(self::$errors);
	}

	/**
	 * is_dest_set()
	 * devuelve true si se llamó a un set_dest() explícito en esta sesión
	 *
	 * @access static public
	 * @return boolean
	 *
	 * get_dest() guarda el destino en la SESSION para poder recuperarlo entre
	 * redirecciones durante el procesamiento. Esto indica si el destino actual en
	 * la sesión se acaba de establecer o no.
	 */
	static public function is_dest_set() {
		return self::$dest_set;
	}

	/**
	 * set_dest()
	 * establecer brevemente un destino recién creado
	 *
	 * @access static public
	 * @param string
	 *
	 * pasar el destino recién creado por una acción de agregar en un módulo. Se usa para que
	 * el framework pueda devolver el destino creado en los marcos popOver a la ventana padre y
	 * establecer la nueva selección. Pasa por la SESSION porque los módulos suelen hacer redirect()
	 */
	static public function set_dest($dest) {
		$_SESSION['fwmsg']['last_dest'] = $dest;
		self::$dest_set = true;
	}

	/**
	 * get_dest()
	 * obtener brevemente un destino recién creado
	 *
	 * @access static public
	 * @param boolean
	 * @return mixed
	 *
	 * devuelve el último destino establecido por un módulo, o false (booleano) si no se ha
	 * llamado a set_dest() para proporcionar un destino. Si el parámetro opcional $unset es true,
	 * se limpiará la variable $_SESSION. TODO: ¡esto
	 * no pertenece a una clase de mensajería!
	 */
	static public function get_dest($unset=false) {
		$last_dest = isset($_SESSION['fwmsg']['last_dest']) ? $_SESSION['fwmsg']['last_dest'] : false;
		if ($unset && isset($_SESSION['fwmsg']['last_dest'])) {
			unset($_SESSION['fwmsg']['last_dest']);
		}
		return $last_dest;
	}
}
