<?php
// vim: set ai ts=4 sw=4 ft=php:
//	License for all code of this IssabelPBX module can be found in the license file inside the module directory
//	Copyright 2013 Schmooze Com Inc.
//

class Userman implements BMO {
	private $registeredFunctions = array();
	private $message = '';
	private $userTable = 'tlaniapbx_users';
	private $userSettingsTable = 'tlaniapbx_users_settings';
	private $brand = 'TlaniaPBX';
	private $db;
	private $TlaniaPBX;

	public function __construct($tlaniapbx = null) {
		if ($tlaniapbx == null) {
			include(dirname(__FILE__).'/DB_Helper.class.php');
			$this->db = new Database();
		} else {
			$this->TlaniaPBX = $tlaniapbx;
			$this->db = $tlaniapbx->Database;
		}

		if (!defined('DASHBOARD_TLANIAPBX_BRAND')) {
			if (!empty($_SESSION['DASHBOARD_TLANIAPBX_BRAND'])) {
				define('DASHBOARD_TLANIAPBX_BRAND', $_SESSION['DASHBOARD_TLANIAPBX_BRAND']);
			} else {
				define('DASHBOARD_TLANIAPBX_BRAND', 'TlaniaPBX');
			}
		} else {
			$_SESSION['DASHBOARD_TLANIAPBX_BRAND'] = DASHBOARD_TLANIAPBX_BRAND;
		}

		$this->brand = DASHBOARD_TLANIAPBX_BRAND;
	}

	function &create() {
		static $obj;
		if (!isset($obj) || !is_object($obj)) {
			$obj = new Userman();
		}
		return $obj;
	}

	public function install() {

	}
	public function uninstall() {

	}
	public function backup(){

	}
	public function restore($backup){

	}
	public function genConfig() {

	}

	public function writeConfig($conf){
	}

	public function setMessage($message,$type='info') {
		$this->message = array(
			'message' => $message,
			'type' => $type
		);
		return true;
	}

	public function doConfigPageInit($display) {
		if(isset($_REQUEST['action']) && $_REQUEST['action'] == 'deluser') {
			$ret = $this->deleteUserByID($_REQUEST['user']);
			$this->message = array(
				'message' => $ret['message'],
				'type' => $ret['type']
			);
			return true;
		}
		if(isset($_POST['submit'])) {
			switch($_POST['type']) {
				case 'user':
					$username = !empty($_POST['username']) ? $_POST['username'] : '';
					$password = !empty($_POST['password']) ? $_POST['password'] : '';
					$description = !empty($_POST['description']) ? $_POST['description'] : '';
					$prevUsername = !empty($_POST['prevUsername']) ? $_POST['prevUsername'] : '';
					$assigned = !empty($_POST['assigned']) ? $_POST['assigned'] : array();
					$extraData = array(
						'fname' => isset($_POST['fname']) ? $_POST['fname'] : '',
						'lname' => isset($_POST['lname']) ? $_POST['lname'] : '',
						'title' => isset($_POST['title']) ? $_POST['title'] : '',
						'email' => isset($_POST['email']) ? $_POST['email'] : '',
						'cell' => isset($_POST['cell']) ? $_POST['cell'] : '',
						'work' => isset($_POST['work']) ? $_POST['work'] : '',
						'home' => isset($_POST['home']) ? $_POST['home'] : ''
					);
					$default = !empty($_POST['defaultextension']) ? $_POST['defaultextension'] : 'none';
					if(empty($password)) {
						$this->message = array(
							'message' => __('The Password Can Not Be blank!'),
							'type' => 'danger'
						);
						return false;
					}
					if(!empty($username) && empty($prevUsername)) {
						$ret = $this->addUser($username, $password, $default, $description, $extraData);
						if($ret['status']) {
							$this->setGlobalSettingByID($ret['id'],'assigned',$assigned);
							$this->message = array(
								'message' => $ret['message'],
								'type' => $ret['type']
							);
						} else {
							$this->message = array(
								'message' => $ret['message'],
								'type' => $ret['type']
							);
						}
					} elseif(!empty($username) && !empty($prevUsername)) {
						$password = ($password != '******') ? $password : null;
						$ret = $this->updateUser($prevUsername, $username, $default, $description, $extraData, $password);
						if($ret['status']) {
							$this->setGlobalSettingByID($ret['id'],'assigned',$assigned);
							$this->message = array(
								'message' => $ret['message'],
								'type' => $ret['type']
							);
						} else {
							$this->message = array(
								'message' => $ret['message'],
								'type' => $ret['type']
							);
						}
					} else {
						$this->message = array(
							'message' => __('Username Can Not Be Blank'),
							'type' => 'danger'
						);
						return false;
					}
					if($_POST['sendEmail'] == 'yes') {
						$this->sendWelcomeEmail($username, $password);
					}
				break;
				case 'general':
					$this->setGlobalsetting('emailbody',$_POST['email']);
					$this->message = array(
						'message' => __('Saved'),
						'type' => 'success'
					);
				break;
			}
		}
	}

	public function myShowPage() {
		if(!function_exists('core_users_list')) {
			return __("Module Core is disabled. Please enable it");
		}
		global $module_hook;
		if (!defined('DASHBOARD_TLANIAPBX_BRAND')) {
			if (!empty($_SESSION['DASHBOARD_TLANIAPBX_BRAND'])) {
				define('DASHBOARD_TLANIAPBX_BRAND', $_SESSION['DASHBOARD_TLANIAPBX_BRAND']);
			} else {
				define('DASHBOARD_TLANIAPBX_BRAND', 'TlaniaPBX');
			}
		} else {
			$_SESSION['DASHBOARD_TLANIAPBX_BRAND'] = DASHBOARD_TLANIAPBX_BRAND;
		}
		$action = !empty($_REQUEST['action']) ? $_REQUEST['action'] : '';
		$html = '';

		$users = $this->getAllUsers();

		$html .= load_view(dirname(__FILE__).'/views/rnav.php',array("users"=>$users));
		switch($action) {
			case 'showuser':
			case 'adduser':
				if($action == 'showuser' && !empty($_REQUEST['user'])) {
					$user = $this->getUserByID($_REQUEST['user']);
					$assigned = $this->getGlobalSettingByID($_REQUEST['user'],'assigned');
					$assigned = !(empty($assigned)) ? $assigned : array();
					$default = $user['default_extension'];
				} else {
					$user = array();
					$assigned = array();
					$default = null;
				}
				$ipbxusers = array();
				$dipbxusers = array();
				$cul = array();
				foreach((core_users_list() ?: array()) as $list) { // null cuando no hay extensiones
					$cul[$list[0]] = array(
						"name" => $list[1],
						"vmcontext" => $list[2]
					);
				}
				foreach($cul as $e => $u) {
					$ipbxusers[] = array("ext" => $e, "name" => $u['name'], "selected" => in_array($e,$assigned));
				}

				$iuext = $this->getAllInUseExtensions();
				$dipbxusers[] = array("ext" => 'none', "name" => 'none', "selected" => false);
				foreach($cul as $e => $u) {
					if($e != $default && in_array($e,$iuext)) {
						continue;
					}
					$dipbxusers[] = array("ext" => $e, "name" => $u['name'], "selected" => ($e == $default));
				}
				$html .= load_view(dirname(__FILE__).'/views/users.php',array("dipbxusers" => $dipbxusers, "ipbxusers" => $ipbxusers, "hookHtml" => $module_hook->hookHtml, "user" => $user, "message" => $this->message));
			break;
			case 'general':
				$html .= load_view(dirname(__FILE__).'/views/general.php',array("email" => $this->getGlobalsetting('emailbody'), "message" => $this->message, "brand" => $this->brand));
			break;
			default:
				$html .= load_view(dirname(__FILE__).'/views/welcome.php',array());
			break;
		}

		return $html;
	}

	/**
	 * Registra una llamada enganchable
	 *
	 * Esto registra una función global en una acción de hook
	 *
	 * @param string $action Acción de hook de: addUser,updateUser o delUser
	 * @return bool
	 */
	public function registerHook($action,$function) {
		$this->registeredFunctions[$action][] = $function;
		return true;
	}

	/**
	 * Get All Users
	 *
	 * Obtiene una lista de todos los usuarios de User Manager y sus datos
	 *
	 * @return array
	 */
	public function getAllUsers() {
		$sql = "SELECT * FROM ".$this->userTable." ORDER BY username";
		$sth = $this->db->prepare($sql);
		$sth->execute();
		return $sth->fetchAll(PDO::FETCH_ASSOC);
	}

	/**
	 * Obtiene la información de un usuario por la extensión por defecto
	 *
	 * Esto obtiene la información del usuario que tiene dicha extensión definida como su extensión por defecto
	 *
	 * @param string $extension El usuario (del modo Device/User) o la extensión a la que está asociado este usuario
	 * @return bool
	 */
	public function getUserByDefaultExtension($extension) {
		$sql = "SELECT * FROM ".$this->userTable." WHERE default_extension = :extension";
		$sth = $this->db->prepare($sql);
		$sth->execute(array(':extension' => $extension));
		$user = $sth->fetch(PDO::FETCH_ASSOC);
		return $user;
	}

	/**
	 * Obtiene la información de un usuario por nombre de usuario
	 *
	 * Esto obtiene la información de un usuario por su nombre de usuario
	 *
	 * @param string $username El nombre de usuario de User Manager
	 * @return bool
	 */
	public function getUserByUsername($username) {
		$sql = "SELECT * FROM ".$this->userTable." WHERE username = :username";
		$sth = $this->db->prepare($sql);
		$sth->execute(array(':username' => $username));
		$user = $sth->fetch(PDO::FETCH_ASSOC);
		return $user;
	}

	/**
	 * Obtiene la información de un usuario por ID de usuario
	 *
	 * Esto obtiene la información del usuario por el ID de usuario de User Manager
	 *
	 * @param string $id El ID del usuario de User Manager
	 * @return bool
	 */
	public function getUserByID($id) {
		$sql = "SELECT * FROM ".$this->userTable." WHERE id = :id";
		$sth = $this->db->prepare($sql);
		$sth->execute(array(':id' => $id));
		$user = $sth->fetch(PDO::FETCH_ASSOC);
		return $user;
	}

	/**
	 * Obtiene la información de un usuario por nombre de usuario
	 *
	 * Esto obtiene la información del usuario por nombre de usuario.
	 * ¡¡Esto nunca debe llamarse externamente fuera de User Manager!!
	 *
	 * @param string $id El ID del usuario de User Manager
	 * @return array
	 */
	public function deleteUserByID($id) {
		$user = $this->getUserByID($id);
		if(!$user) {
			return array("status" => false, "type" => "danger", "message" => __("User Does Not Exist"));
		}
		$sql = "DELETE FROM ".$this->userTable." WHERE `id` = :id";
		$sth = $this->db->prepare($sql);
		$sth->execute(array(':id' => $id));

		$sql = "DELETE FROM ".$this->userSettingsTable." WHERE `uid` = :uid";
		$sth = $this->db->prepare($sql);
		$sth->execute(array(':uid' => $id));
		$this->callHooks('delUser',array("id" => $id));
		return array("status" => true, "type" => "success", "message" => __("User Successfully Deleted"));
	}

	/**
	 * Agrega un usuario a User Manager
	 *
	 * Esto agrega un nuevo usuario a user manager
	 *
	 * @param string $username El nombre de usuario
	 * @param string $password La contraseña del usuario
	 * @param string $default La extensión por defecto del usuario; hay una restricción de integridad, por lo que no puede haber duplicados
	 * @param string $description una descripción breve de esta cuenta
	 * @param array $extraData Un hash de datos adicionales sobre esta cuenta (trabajo, email, teléfono, etc)
	 * @param bool $encrypt Si se cifra o no la contraseña. Si es false, el sistema asumirá igualmente que está hasheada con sha1, así que solo sirve para importar cuentas con contraseñas sha1 previas
	 * @return array
	 */
	public function addUser($username, $password, $default='none', $description='', $extraData=array(), $encrypt = true) {
		global $module_hook;
		if(empty($username) || empty($password)) {
			return array("status" => false, "type" => "danger", "message" => __("Username/Password Can Not Be Blank!"));
		}
		if($this->getUserByUsername($username)) {
			return array("status" => false, "type" => "danger", "message" => sprintf(__("User '%s' Does Not Exist"),$username));
		}
		$sql = "INSERT INTO ".$this->userTable." (`username`,`password`,`description`,`default_extension`) VALUES (:username,:password,:description,:default_extension)";
		$sth = $this->db->prepare($sql);
		$password = ($encrypt) ? sha1($password) : $password;
		$sth->execute(array(':username' => $username, ':password' => $password, ':description' => $description, ':default_extension' => $default));

		$id = $this->db->lastInsertId();
		$this->updateUserExtraData($id,$extraData);
		$this->callHooks('addUser',array("id" => $id, "username" => $username, "description" => $description, "password" => $password, "encrypted" => $encrypt, "extraData" => $extraData));
		return array("status" => true, "type" => "success", "message" => __("User Successfully Added"), "id" => $id);
	}

	/**
	 * Actualiza un usuario en User Manager
	 *
	 * Esto actualiza un usuario en User Manager
	 *
	 * @param string $username El nombre de usuario
	 * @param string $password La contraseña del usuario
	 * @param string $default La extensión por defecto del usuario; hay una restricción de integridad, por lo que no puede haber duplicados
	 * @param string $description una descripción breve de esta cuenta
	 * @param array $extraData Un hash de datos adicionales sobre esta cuenta (trabajo, email, teléfono, etc)
	 * @param string $password La contraseña actualizada; si es null, la contraseña no se actualiza
	 * @return array
	 */
	public function updateUser($prevUsername, $username, $default='none', $description='', $extraData=array(), $password=null) {
		$user = $this->getUserByUsername($prevUsername);
		if(!$user || empty($user)) {
			return array("status" => false, "type" => "danger", "message" => sprintf(__("User '%s' Does Not Exist"),$user));
		}
		if(isset($password) && (sha1($password) != $user['password'])) {
			$sql = "UPDATE ".$this->userTable." SET `username` = :username, `password` = :password, `description` = :description, `default_extension` = :default_extension WHERE `username` = :prevusername";
			$sth = $this->db->prepare($sql);
			$sth->execute(array(':username' => $username, ':prevusername' => $prevUsername, ':description' => $description, ':password' => sha1($password), ':default_extension' => $default));
		} elseif(($prevUsername != $username) || ($user['description'] != $description) || $user['default_extension'] != $default) {
			if(($prevUsername != $username) && $this->getUserByUsername($username)) {
				return array("status" => false, "type" => "danger", "message" => sprintf(__("User '%s' Already Exists"),$username));
			}
			$sql = "UPDATE ".$this->userTable." SET `username` = :username, `description` = :description, `default_extension` = :default_extension WHERE `username` = :prevusername";
			$sth = $this->db->prepare($sql);
			$sth->execute(array(':username' => $username, ':prevusername' => $prevUsername, ':description' => $description, ':default_extension' => $default));
		}
		$message = __("Updated User");

		$this->updateUserExtraData($user['id'],$extraData);

		$this->callHooks('updateUser',array("id" => $user['id'], "prevUsername" => $prevUsername, "username" => $username, "description" => $description, "password" => $password, "extraData" => $extraData));
		return array("status" => true, "type" => "success", "message" => $message, "id" => $user['id']);
	}

	/**
	 * Actualiza los datos adicionales del usuario
	 *
	 * Esto actualiza los datos adicionales del usuario
	 * (fname,lname,title,email,cell,work,home,department)
	 *
	 * @param int $id El ID de usuario de User Manager
	 * @param array $data Un hash de datos a actualizar (ver arriba)
	 */
	public function updateUserExtraData($id,$data=array()) {
		if(empty($data)) {
			return true;
		}
		$sql = "UPDATE ".$this->userTable." SET `fname` = :fname, `lname` = :lname, `title` = :title, `email` = :email, `cell` = :cell, `work` = :work, `home` = :home, `department` = :department WHERE `id` = :uid";
		$defaults = $this->getUserByID($id);
		$sth = $this->db->prepare($sql);
		$fname = isset($data['fname']) ? $data['fname'] : $defaults['fname'];
		$lname = isset($data['lname']) ? $data['lname'] : $defaults['lname'];
		$title = isset($data['title']) ? $data['title'] : $defaults['title'];
		$email = isset($data['email']) ? $data['email'] : $defaults['email'];
		$cell = isset($data['cell']) ? $data['cell'] : $defaults['cell'];
		$home = isset($data['home']) ? $data['home'] : $defaults['home'];
		$work = isset($data['work']) ? $data['work'] : $defaults['work'];
		$department = isset($data['department']) ? $data['department'] : $defaults['work'];
		$sth->execute(array(':fname' => $fname, ':lname' => $lname, ':title' => $title, ':email' => $email, ':cell' => $cell, ':work' => $work, ':home' => $home, ':department' => $department, ':uid' => $id));
	}

	/**
	 * Obtiene los dispositivos asignados (Extensiones o Usuarios (modo device/user)) de este usuario
	 *
	 * Obtiene los dispositivos asignados (Extensiones o Usuarios (modo device/user)) de este usuario como un arreglo hash
	 *
	 * @param int $id El ID del usuario de User Manager
	 * @return array
	 */
	public function getAssignedDevices($id) {
		return $this->getGlobalSettingByID($id,'assigned');
	}

	/**
	 * Establece los dispositivos asignados (Extensiones o Usuarios (modo device/user)) de este usuario
	 *
	 * Establece los dispositivos asignados (Extensiones o Usuarios (modo device/user)) de este usuario como un arreglo hash
	 *
	 * @param int $id El ID del usuario de User Manager
	 * @param array $devices Los dispositivos a agregar a este usuario como un arreglo
	 * @return array
	 */
	public function setAssignedDevices($id,$devices=array()) {
		return $this->setGlobalSettingByID($id,'assigned',$devices);
	}

	/**
	 * Obtiene los subajustes definidos globalmente
	 *
	 * Obtiene todos los subajustes definidos globalmente
	 *
	 * @param int $uid El ID del usuario de User Manager
	 * @return mixed false si no hay nada, de lo contrario un arreglo
	 */
	public function getAllGlobalSettingsByID($uid) {
		$sql = "SELECT a.val, a.type, a.key FROM ".$this->userSettingsTable." a, ".$this->userTable." b WHERE b.id = a.uid AND b.id = :id AND a.module = 'global'";
		$sth = $this->db->prepare($sql);
		$sth->execute(array(':id' => $uid));
		$result = $sth->fetch(\PDO::FETCH_ASSOC);
		if($result) {
			$fout = array();
			foreach($result as $res) {
				$fout[$res['key']] = ($result['type'] == 'json-arr' && $this->isJson($result['type'])) ? json_decode($result['type'],true) : $result;
			}
			return $fout;
		}
		return false;
	}

	/**
	 * Obtiene un único ajuste de un usuario
	 *
	 * Obtiene un único subajuste definido globalmente
	 *
	 * @param int $uid El ID del usuario de User Manager
	 * @param string $setting La palabra clave que referencia dicho ajuste
	 * @return mixed false si no hay nada, de lo contrario un arreglo
	 */
	public function getGlobalSettingByID($uid,$setting) {
		$sql = "SELECT a.val, a.type FROM ".$this->userSettingsTable." a, ".$this->userTable." b WHERE b.id = a.uid AND b.id = :id AND a.key = :setting AND a.module = 'global'";
		$sth = $this->db->prepare($sql);
		$sth->execute(array(':id' => $uid, ':setting' => $setting));
		$result = $sth->fetch(\PDO::FETCH_ASSOC);
		if($result) {
			return ($result['type'] == 'json-arr' && $this->isJson($result['val'])) ? json_decode($result['val'],true) : $result['val'];
		}
		return false;
	}

	/**
	 * Establece un subajuste definido globalmente
	 *
	 * Establece un subajuste definido globalmente
	 *
	 * @param int $uid El ID del usuario de User Manager
	 * @param string $setting La palabra clave que referencia dicho ajuste
	 * @param mixed $value Puede ser un arreglo, booleano, cadena o entero
	 * @return mixed false si no hay nada, de lo contrario un arreglo
	 */
	public function setGlobalSettingByID($uid,$setting,$value) {
		if(is_bool($value)) {
			$value = ($value) ? 1 : 0;
		}
		$type = is_array($value) ? 'json-arr' : null;
		$value = is_array($value) ? json_encode($value) : $value;
		$sql = "REPLACE INTO ".$this->userSettingsTable." (`uid`, `module`, `key`, `val`, `type`) VALUES(:uid, :module, :setting, :value, :type)";
		$sth = $this->db->prepare($sql);
		$sth->execute(array(':uid' => $uid, ':module' => 'global', ':setting' => $setting, ':value' => $value, ':type' => $type));
	}

	/**
 	* Obtiene todos los subajustes definidos por nombre de módulo
	 *
	 * Obtiene todos los subajustes definidos por nombre de módulo
	 *
	 * @param int $uid El ID del usuario de User Manager
	 * @param string $module El rawname del módulo (en realidad puede ser cualquier cosa, otro ID de referencia)
	 * @return mixed false si no hay nada, de lo contrario un arreglo
	 */
	public function getAllModuleSettingsByID($uid,$module) {
		$sql = "SELECT a.val, a.type, a.key FROM ".$this->userSettingsTable." a, ".$this->userTable." b WHERE b.id = :id AND b.id = a.uid AND a.module = :module";
		$sth = $this->db->prepare($sql);
		$sth->execute(array(':id' => $uid, ':module' => $module));
		$result = $sth->fetch(\PDO::FETCH_ASSOC);
		if($result) {
			$fout = array();
			foreach($result as $res) {
				$fout[$res['key']] = ($result['type'] == 'json-arr' && $this->isJson($result['val'])) ? json_decode($result['val'],true) : $result['val'];
			}
			return $fout;
		}
		return false;
	}

	/**
	 * Obtiene un único ajuste de un usuario por módulo
	 *
	 * Obtiene un único subajuste definido por módulo
	 *
	 * @param int $uid El ID del usuario de User Manager
	 * @param string $module El rawname del módulo (en realidad puede ser cualquier cosa, otro ID de referencia)
	 * @param string $setting La palabra clave que referencia dicho ajuste
	 * @return mixed false si no hay nada, de lo contrario un arreglo
	 */
	public function getModuleSettingByID($uid,$module,$setting) {
		$sql = "SELECT a.val, a.type FROM ".$this->userSettingsTable." a, ".$this->userTable." b WHERE b.id = :id AND b.id = a.uid AND a.module = :module AND a.key = :setting";
		$sth = $this->db->prepare($sql);
		$sth->execute(array(':id' => $uid, ':setting' => $setting, ':module' => $module));
		$result = $sth->fetch(\PDO::FETCH_ASSOC);
		if($result) {
			return ($result['type'] == 'json-arr' && $this->isJson($result['val'])) ? json_decode($result['val'],true) : $result['val'];
		}
		return false;
	}

	/**
	 * Establece un subajuste de módulo
	 *
	 * Establece un subajuste definido por módulo
	 *
	 * @param int $uid El ID del usuario de User Manager
	 * @param string $module El rawname del módulo (en realidad puede ser cualquier cosa, otro ID de referencia)
	 * @param string $setting La palabra clave que referencia dicho ajuste
	 * @param mixed $value Puede ser un arreglo, booleano, cadena o entero
	 * @return mixed false si no hay nada, de lo contrario un arreglo
	 */
	public function setModuleSettingByID($uid,$module,$setting,$value) {
		if(is_bool($value)) {
			$value = ($value) ? 1 : 0;
		}
		$type = is_array($value) ? 'json-arr' : null;
		$value = is_array($value) ? json_encode($value) : $value;
		$sql = "REPLACE INTO ".$this->userSettingsTable." (`uid`, `module`, `key`, `val`, `type`) VALUES(:id, :module, :setting, :value, :type)";
		$sth = $this->db->prepare($sql);
		$sth->execute(array(':id' => $uid, ':module' => $module, ':setting' => $setting, ':value' => $value, ':type' => $type));
	}

	/**
	 * Verifica las credenciales contra el nombre de usuario con un sha de la contraseña
	 * @param {string} $username      El nombre de usuario
	 * @param {string} $password_sha1 El sha
	 */
	public function checkCredentials($username, $password_sha1) {
		$sql = "SELECT id, password FROM ".$this->userTable." WHERE username = :username";
		$sth = $this->db->prepare($sql);
		$sth->execute(array(':username' => $username));
		$result = $sth->fetch(\PDO::FETCH_ASSOC);
		if(!empty($result) && ($password_sha1 == $result['password'])) {
			return $result['id'];
		}
		return false;
	}

	/**
	 * Establece un ajuste global de User Manager
	 * @param {[type]} $key   [descripción]
	 * @param {[type]} $value [descripción]
	 */
	public function setGlobalsetting($key, $value) {
		$settings = $this->getGlobalsettings();
		$settings[$key] = $value;
		$sql = "REPLACE INTO module_xml (`id`, `data`) VALUES('userman_data', ?)";
		$sth = $this->db->prepare($sql);
		return $sth->execute(array(json_encode($settings)));
	}

	/**
	 * Obtiene un ajuste global de User Manager
	 * @param {[type]} $key [descripción]
	 */
	public function getGlobalsetting($key) {
		$sql = "SELECT data FROM module_xml WHERE id = 'userman_data'";
		$sth = $this->db->prepare($sql);
		$sth->execute();
		$result = $sth->fetch(\PDO::FETCH_ASSOC);
		$results = !empty($result['data']) ? json_decode($result['data'], true) : array();
		return !empty($results[$key]) ? $results[$key] : null;
	}

	/**
	 * Obtiene todos los ajustes globales de user manager
	 */
	public function getGlobalsettings() {
		$sql = "SELECT data FROM module_xml WHERE id = 'userman_data'";
		$sth = $this->db->prepare($sql);
		$sth->execute();
		$result = $sth->fetch(\PDO::FETCH_ASSOC);
		return !empty($result['data']) ? json_decode($result['data'], true) : array();
	}

	/**
	 * Envía un email de bienvenida
	 * @param {string} $username El nombre de usuario al que se envía
	 * @param {string} $password =              null Si desea enviar la contraseña, establézcala aquí
	 */
	public function sendWelcomeEmail($username, $password =  null) {
		global $amp_conf;
		$user = $this->getUserByUsername($username);
		if(empty($user) || empty($user['email'])) {
			return false;
		}
		$user['host'] = 'http://'.$_SERVER["SERVER_NAME"];
		$user['brand'] = $this->brand;

		$user['password'] = !empty($password) ? $password : "<" . __('hidden') . ">";

		$user['modules'] = $this->callHooks('welcome',array('id' => $user['id'], 'brand' => $user['brand'], 'host' => $user['host']));
		$user['services'] = '';
		foreach($user['modules'] as $mod) {
			$user['services'] = $mod . "\n";
		}

		$dbemail = $this->getGlobalsetting('emailbody');
		$template = !empty($dbemail) ? $dbemail : file_get_contents(__DIR__.'/views/emails/welcome_text.tpl');
		preg_match_all('/%([\w|\d]*)%/',$template,$matches);

		foreach($matches[1] as $match) {
			$replacement = !empty($user[$match]) ? $user[$match] : '';
			$template = str_replace('%'.$match.'%',$replacement,$template);
		}
		$email_options = array('useragent' => $this->brand, 'protocol' => 'mail');
		$email = new CI_Email();
		$from = !empty($amp_conf['AMPUSERMANEMAILFROM']) ? $amp_conf['AMPUSERMANEMAILFROM'] : ipbx_default_mail_from('userman');

		$email->from($from);
		$email->to($user['email']);
		$email->subject(sprintf(__('Your %s Account'),$this->brand));
		$email->message($template);
		$email->send();
	}

	private function isJson($string) {
		json_decode($string);
		return (json_last_error() == JSON_ERROR_NONE);
	}

	private function getAllInUseExtensions() {
		$sql = 'SELECT default_extension FROM '.$this->userTable;
		$sth = $this->db->prepare($sql);
		$sth->execute();
		$devices = $sth->fetchAll(PDO::FETCH_ASSOC);
		$used = array();
		foreach($devices as $device) {
			if($device['default_extension'] == 'none') {
				continue;
			}
			$used[] = $device['default_extension'];
		}
		return $used;
	}

	private function callHooks($action,$data=null) {
		$ret = array();
		if(isset($this->registeredFunctions[$action])) {
			foreach($this->registeredFunctions[$action] as $function) {
				if(function_exists($function) && !empty($data['id'])) {
					$ret[$function] = $function($data['id'], $_REQUEST['display'], $data);
				}
			}
		}
		return $ret;
	}
}
