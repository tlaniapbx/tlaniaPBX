<?php
// vim: set ai ts=4 sw=4 ft=php:

/**
 * DB_Helper de BMO
 */
if (!class_exists('DB_Helper')) {
	class DB_Helper {

		private static $db;
		private static $dbname = "kvstore";
		private static $getPrep;

		private static $checked = false;

		private static $dbGet;
		private static $dbGetAll;
		private static $dbDel;
		private static $dbAdd;
		private static $dbDelId;

		public function __construct() {
			self::checkDatabase();
		}

		/** Este es nuestro pseudo-__construct, llamado cada vez que se llama a nuestras funciones públicas. */
		private static function checkDatabase() {
			// ¿Ya nos ejecutamos?
			if (self::$checked != false)
				return;

			if (!isset(self::$db))
				self::$db = new Database();

			// Definiciones
			$create = "CREATE TABLE IF NOT EXISTS ".self::$dbname." ( `module` CHAR(64) NOT NULL, `key` CHAR(255) NOT NULL, `val` LONGBLOB, `type` CHAR(16) DEFAULT NULL, `id` CHAR(255) DEFAULT NULL)";
			$index['index2'] = "ALTER TABLE ".self::$dbname." ADD INDEX index2 (`key`)";
			$index['index4'] = "ALTER TABLE ".self::$dbname." ADD UNIQUE INDEX index4 (`module`, `key`, `id`)";
			$index['index6'] = "ALTER TABLE ".self::$dbname." ADD INDEX index6 (`module`, `id`)";

			// Verifica que exista nuestra tabla de Clave/Valor.
			try {
				$res = self::$db->query("SELECT * FROM `".self::$dbname."` LIMIT 1");
			} catch (Exception $e) {
				if ($e->getCode() == "42S02") { // La tabla no existe
					self::$db->query($create);
				} else {
					print "I have ".$e->getCode()." as an error<br>\nI don't know what that means.<br/>";
					exit;
				}
			}

			// Verifica los índices.
			// TODO: Esto solo funciona en MySQL
			$res = self::$db->query("SHOW INDEX FROM `".self::$dbname."`");
			$out = $res->fetchAll(PDO::FETCH_COLUMN|PDO::FETCH_GROUP, 2);
			foreach ($out as $i => $null) {
				// ¿No conocemos este índice? (¿Estamos actualizando?)
				if (!isset($index[$i])) {
					self::$db->query("ALTER TABLE ".self::$dbname." DROP INDEX $i");
				}
			}

			// Ahora asegura que existan todos nuestros índices.
			foreach ($index as $i => $sql) {
				if (!isset($out[$i])) {
					self::$db->query($sql);
				}
			}

			// Agrega nuestros procedimientos almacenados
			self::$dbGet = self::$db->prepare("SELECT `val`, `type` FROM `".self::$dbname."` WHERE `module` = :mod AND `key` = :key AND `id` = :id");
			self::$dbGetAll = self::$db->prepare("SELECT `key` FROM `".self::$dbname."` WHERE `module` = :mod AND `id` = :id");
			self::$dbDel = self::$db->prepare("DELETE FROM `".self::$dbname."` WHERE `module` = :mod AND `key` = :key  AND `id` = :id");
			self::$dbAdd = self::$db->prepare("INSERT INTO `".self::$dbname."` ( `module`, `key`, `val`, `type`, `id` ) VALUES ( :mod, :key, :val, :type, :id )");
			self::$dbDelId = self::$db->prepare("DELETE FROM `".self::$dbname."` WHERE `module` = :mod AND `id` = :id");

			// Ahora que esto se ejecutó, todo ESTÁ BIEN.
			self::$checked = true;
		}

		/**
		 * Solicita una variable almacenada previamente
		 *
		 * getConfig solicita la variable almacenada con la clave $var y la devuelve.
		 * Tenga en cuenta que devolverá un arreglo o un StdObject si se le entregó un arreglo
		 * u objeto, respectivamente.
		 *
		 * El segundo parámetro opcional permite especificar una subagrupación: si
		 * hace setConfig('foo', 'bar'), entonces getConfig('foo') == 'bar'. Sin embargo,
		 * si hace getConfig('foo', 1), devolverá (bool) false.
		 *
		 * @param string $var Clave a solicitar (no null)
		 * @param string $id ID opcional de subgrupo. 
		 * @return bool|string|array|StdObject Devuelve lo que se entregó a setConfig, o bool false si no existe
		 */
		public function getConfig($var = null, $id = "noid") {
			if ($var === null)
				throw new Exception("Can't getConfig for null");

			// Llama a nuestro __construct de mentira
			self::checkDatabase();

			// ¿Quién pregunta?
			$mod = get_class($this);
			$query[':mod'] = $mod;
			$query[':id'] = $id;
			$query[':key'] = $var;

			self::$dbGet->execute($query);
			$res = self::$dbGet->fetchAll();
			if (isset($res[0])) {
				// ¡Encontrado!
				if ($res[0]['type'] == "json-obj") {
					return json_decode($res[0]['val']);
				} elseif ($res[0]['type'] == "json-arr") {
					return json_decode($res[0]['val'], true);
				} else {
					return $res[0]['val'];
				}
			}

			// No tenemos resultado. ¿Quizá haya un valor por defecto?
			if (property_exists($mod, "dbDefaults")) {
				$def = $mod::$dbDefaults;
				if (isset($def[$var]))
					return $def[$var];
			}

			return false;
		}

		/**
		 * Almacena una variable, arreglo u objeto.
		 *
		 * setConfig almacena $val bajo $key, en un formato que lo devolverá
		 * casi idéntico cuando lo devuelva getConfig.
		 *
		 * El tercer parámetro opcional permite especificar una subagrupación: si
		 * hace setConfig('foo', 'bar'), entonces getConfig('foo') == 'bar'. Sin embargo,
		 * getConfig('foo', 1) === (bool) false.
		 *
		 * @param string $key Clave a la que asignar $var (no null)
		 * @param string $var Valor a asignar a $key. Puede ser (bool) false, lo que eliminará la clave.
		 * @param string $id ID opcional de subgrupo. 
		 * @return true
		 */
		public function setConfig($key = null, $val = false, $id = "noid") {

			if ($key === null)
				throw new Exception("Can't setConfig null");

			// Nuestro __construct(); de mentira
			self::checkDatabase();

			// Empieza a construir la consulta
			$query[':key'] = $key;
			$query[':id'] = $id;

			// ¿Qué módulo está llamando a esto?
			$query[':mod'] = get_class($this);

			// Elimina los que coincidían previamente
			$res = self::$dbDel->execute($query);

			if ($val === false) // Solo se quería eliminar
				return true;

			if (is_array($val)) {
				$query[':val'] = json_encode($val);
				$query[':type'] = "json-arr";
			} elseif (is_object($val)) {
				$query[':val'] = json_encode($val);
				$query[':type'] = "json-obj";
			} else {
				$query[':val'] = $val;
				$query[':type'] = null;
			}

			self::$dbAdd->execute($query);
			return true;
		}

		/**
		 * Devuelve un arreglo asociativo de todos los pares clave=>valor referenciados por $id
		 *
		 * Si no se proporcionó $id, devuelve todos los pares que no se establecieron con un $id.
		 * No confíe en que devuelva el arreglo en ningún orden. Si desea usar
		 * un conjunto ordenado, use IDs y ordene con base en ellos.
		 *
		 * @param string $id ID opcional de subgrupo. 
		 * @return array
		 */
		public function getAll($id = "noid") {

			// Nuestro __construct(); de mentira
			self::checkDatabase();

			// fetchAll básico.
			$query[':mod'] = get_class($this);
			$query[':id'] = $id;

			self::$dbGetAll->execute($query);
			$out = self::$dbGetAll->fetchAll(PDO::FETCH_COLUMN, 0);
			foreach ($out as $k) {
				$retarr[$k] = $this->getConfig($k, $id);
			}

			if (isset($retarr)) {
				return $retarr;
			} else {
				return array();
			}
		}

		/**
		 * Devuelve un arreglo estándar de todos los IDs, excluyendo 'noid'.
		 * Por la ambigüedad de las fuentes (con LL en minúscula e I en mayúscula que se ven idénticas en algunas situaciones) esto usa 'ids' en minúscula.
		 *
		 * @return array
		 */
		public function getAllids() {

			// Nuestro __construct(); de mentira
			self::checkDatabase();

			$mod = get_class($this);
			$ret = self::$db->query("SELECT DISTINCT(`id`) FROM `".self::$dbname."` WHERE `module` = '$mod' AND `id` <> 'noid' ")->fetchAll(PDO::FETCH_COLUMN, 0);
			return $ret;
		}

		/**
		 * Elimina todas las entradas que coinciden con el ID especificado
		 *
		 * Normalmente se usa para quitar un elemento.
		 *
		 * @param string $id ID opcional de subgrupo. 
		 * @return void
		 */
		public function delById($id = null) {

			self::checkDatabase();

			if ($id === null) {
				throw new Exception("Coder error. You can't delete a blank ID");
			}

			$query[':mod']= get_class($this);
			$query[':id'] = $id;
			self::$dbDelId->execute($query);
		}
	}
}

if (!class_exists('Database')) {
	class Database extends PDO {
		public function __construct() {
			global $amp_conf;
			$dsn = "mysql:host=".$amp_conf['AMPDBHOST'].";dbname=".$amp_conf['AMPDBNAME'];
			$username = $amp_conf['AMPDBUSER'];
			$password = $amp_conf['AMPDBPASS'];
			parent::__construct($dsn, $username, $password);
			$this->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
		}

		/**
		 * COMPAT: Consulta la base de datos usando PDO
		 *
		 * Este es un hook de compatibilidad de IssabelPBX para la función global 'sql' que
		 * antes usaba PEAR::DB
		 *
		 * @param $sql string Cadena SQL a ejecutar
		 * @param $type string Tipo de consulta
		 * @param $fetchmode int Uno de los métodos PDO::FETCH_ (ver http://www.php.net/manual/en/pdo.constants.php para más información)
		 */

		public function sql($sql = null, $type = "query", $fetchmode = PDO::FETCH_BOTH) {
			if (!$sql)
				throw new Exception("No SQL Given to Database->sql()");

			switch ($type) {
			case "query":
				// Tenga en cuenta que el PDO::query básico no hace fetch. Así que no hace falta $fetchmode
				$res = $this->sql_query($sql);
				break;
			case "getAll":
				// Devuelve el conjunto de resultados completo
				$res = $this->sql_getAll($sql, $fetchmode);
				break;
			case "getOne":
				// Devuelve el primer elemento de la primera fila
				$res = $this->sql_getOne($sql);
				break;
			default:
				throw new Exception("Unknown SQL query type of $type");
			}

			return $res;
		}

		/**
		 * Devuelve un objeto PDOStatement
		 *
		 * Esto es por compatibilidad con código antiguo. Espero que nunca se use,
		 * ya que PDO tiene formas mucho más inteligentes de hacer las cosas.
		 *
		 * @param $sql string Cadena SQL
		 * @return object Objeto PDOStatement
		 */
		private function sql_query($sql) {
			return $this->query($sql);
		}

		/**
		 * Ejecuta una consulta SQL y devuelve todos los resultados
		 *
		 * Esto siempre debería devolver exactamente el mismo resultado que la consulta getAll de $db de PEAR.
		 *
		 * @param $sql string Cadena SQL
		 * @param $fetchmode int Método PDO::FETCH_*
		 * @return array|object Resultado de la consulta SQL
		 */
		private function sql_getAll($sql, $fetchmode) {
			$res = $this->query($sql);
			return $res->fetchAll($fetchmode);
		}

		/**
		 * Ejecuta una consulta SQL y devuelve el primer elemento de la primera fila.
		 *
		 * @param $sql string Cadena SQL
		 * @return string
		 */

		private function sql_getOne($sql) {
			$res = $this->query($sql);
			$line = $res->fetch(PDO::FETCH_NUM);
			if (isset($line[0]))
				return $line[0];

			return false;
		}

		/**
		 * COMPAT: getMessage - devuelve un mensaje de error
		 *
		 * Esto lanzará una excepción, ya que no debería usarse y es un remanente del objeto $db de PEAR.
		 */
		public function getMessage() {
			// Hay una llamada PDO para esto.. creo.
			throw new Exception("getMessage was called on the DB Object");
		}

		/**
		 * COMPAT: isError - verifica si la última consulta tuvo éxito.
		 *
		 * Esto lanzará una excepción, ya que no debería usarse y es un remanente del objeto $db de PEAR.
		 */
		public function isError($result) {
			// Debería verificar que $result es un objeto y que es un objeto PDOStatement, creo.
			throw new Exception("isError was called on the DB Object");
		}

		/**
		 * COMPAT: escapeSimple - Envuelve entre comillas la cadena suministrada.
		 *
		 * Esto envuelve entre comillas la cadena solicitada y la devuelve. Es una mala idea. Debería usar
		 * consultas preparadas para esto. En algún momento quedará obsoleto y será eliminado.
		 */
		public function escapeSimple($str = null) {
			// Usando PDO::quote
			return $this->quote($str);
		}

		/**
		 * HELPER: getOne - Devuelve el primer resultado
		 *
		 * Devuelve el primer resultado de la primera fila de la consulta. Atajo útil cuando se hace
		 * una consulta que solo necesita un elemento devuelto.
		 */
		public function getOne($sql = null) {
			if ($sql === null)
				throw new Exception("No SQL given to getOne");

			return $this->sql_getOne($sql);
		}
	}
}