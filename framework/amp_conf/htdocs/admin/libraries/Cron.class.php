<?php

// Clase Cron. Agrega y elimina entradas del Crontab.
// 
// Si se ejecuta como root, puede administrar a cualquier usuario:
//   $cron = new Cron('username');
//
// De lo contrario administra al usuario actual.
//
// $cron->add("@monthly /bin/true");
// $cron->remove("@monthly /bin/true");
// $cron->add(array("magic" => "@monthly", "command" => "/bin/true"));
// $cron->add(array("hour" => "1", "command" => "/bin/true"));
// $cron->removeAll("/bin/true");

class Cron {

	private $user;

	public function __construct($user = 'asterisk') {

		$this->user = $user;

		// Si no somos root, solo podemos editar nuestro propio cron.
		if (posix_geteuid() != 0) {
			$userArray = posix_getpwuid(posix_geteuid());
			if ($userArray['user'] != $user)
				throw new Exception("Trying to edit user $user, when I'm running as ".$userArray['user']);
		}
	}

	// Devuelve un array con todas las líneas del usuario
	public function getAll() {
		exec('/usr/bin/crontab -u '.$this->user.' -l 2>&1', $output, $ret);
		if (preg_match('/^no crontab for/', $output[0]))
			return array();

		return $output;
	}

	// Devuelve true o false según si la línea existe exactamente en el crontab de este usuario
	public function checkLine($line = null) {
		if ($line == null)
			throw new Exception("Null handed to checkLine");

		$allLines = $this->getAll();
		return in_array($line, $allLines);
	}

	// Agrega la línea exacta dada al crontab de este usuario
	public function addLine($line) {
		$line = trim($line);
		$backup = $this->getAll();
		$newCrontab = $backup;

		if (!$this->checkLine($line)) {
			$newCrontab[] = $line;
			$this->installCrontab($newCrontab);
			if ($this->checkLine($line))
				return true;
			// No se guardó. ¿Qué pasó? Volver a poner la original.
			$this->installCrontab($backup);
			throw new Exception("Cron line added didn't remain in crontab on final check");
		} else {
			// Ya estaba ahí.
			return true;
		}
	}

	// Elimina la línea dada (si existe) del crontab de este usuario.
	// Nota: solo eliminará la primera si hay duplicados. Devuelve true
	// si se eliminó, false si no se encontró.
	public function remove($line) {
		$line = trim($line);
		$backup = $this->getAll();
		$newCrontab = $backup;

		$ret = array_search($line, $newCrontab);
		if ($ret !== false) {
			unset($newCrontab[$ret]);
			$this->installCrontab($newCrontab);
			return true;
		} else {
			return false;
		}
	}

	// Agrega una entrada a Cron. Toma una cadena directa o un array con las siguientes opciones:
	// O bien (una cadena):
	//   * * * * * /bin/command/to/run
	// or
	//  array (
	//    array("command" => "/bin/command/to/run", "minute" => "1"), // Ejecuta el comando al minuto 1 de cada hora
	//    array("command" => "/bin/command/to/run", "magic" => "@hourly"), // Lo ejecuta cada hora
	//    "* * * * * /bin/command/to/run",
	//    array("@monthly /bin/command/to/run"), // Lo ejecuta mensualmente
	//  )
	//
	//  Vea el final de 'man 5 crontab' para los comandos de extensión que puede usar.
	// 
	// crontab hace comprobaciones al importar un crontab. Si esto lanza una excepción por no
	// poder agregar una entrada, revise el archivo de errores /tmp/cron.error para ver los motivos.

	public function add() {
		// Toma un array o una serie de parámetros
		$args = func_get_args();
		if (!isset($args[0]))
			throw new Exception("add takes at least one parameter");

		if (is_array($args[0])) {
			$addArray[] = $args[0];
		} else {
			$addArray[] = array($args[0]);
		}

		foreach ($addArray as $add) {
			if (isset($add[0])) {
				$this->addLine($add[0]);
				continue;
			} else if (is_array($add)) {
				if (!isset($add['command']))
					throw new Exception("No command to execute by cron");

				if (isset($add['magic'])) {
					$newline = $add['magic']." ";
				} else {
					$cronTime = array("minute", "hour", "dom", "month", "dow");
					foreach ($cronTime as $check) {
						if (isset($add[$check])) {
							$cronEntry[$check] = $add[$check];
						} else {
							$cronEntry[$check] = "*";
						}
					}
					$newline = implode(" ", $cronEntry);
				}
				if ($newline == "* * * * *")
					throw new Exception("Can't add * * * * * programatically. Add it as a line. Probably a bug");

				$newline .= " ".$add['command'];
				$this->addLine($newline);
			}
		}
	}

	// Elimina toda referencia a $cmd en cron
	public function removeAll($cmd) {
		$crontab = $this->getAll();
		$changed = false;
		foreach ($crontab as $i => $v) {
			if (preg_match("/^#/", $v))
				continue;
			$cronline = preg_split("/\s/", $v);
			if ($cronline[0][0] == "@") {
				array_shift($cronline);
			} else {
				// Qué feo.
				array_shift($cronline);
				array_shift($cronline);
				array_shift($cronline);
				array_shift($cronline);
				array_shift($cronline);
			}
			if (in_array($cmd, $cronline)) {
				unset($crontab[$i]);
				$changed = true;
			}
		}
		if ($changed)
			$this->installCrontab($crontab);
	}
	
	// Importar realmente el contenido al crontab
	private function installCrontab($arr) {
		// Ejecutar crontab, pasándole el array por stdin
		$fds = array( array('pipe', 'r'), array('pipe', 'w'), array('file', '/tmp/cron.error', 'a') );
		$rsc = proc_open('/usr/bin/crontab -u '.$this->user.' -', $fds, $pipes);
		if (!is_resource($rsc))
			throw new Exception("Unable to run crontab");

		fwrite($pipes[0], join("\n", $arr)."\n");
		fclose($pipes[0]);
	}

	// Autopruebas. Ejecútelas para verificar el estado de esta clase.
	public function tests() {
		$this->add("@monthly /bin/false");
		if (!$this->checkLine("@monthly /bin/false"))
			throw new Exception("1: Line didn't exist when it should");
		$this->remove("@monthly /bin/false");
		if ($this->checkLine("@monthly /bin/false"))
			throw new Exception("2: Line existed when it should");
		$this->add(array("@monthly /bin/false"));
		if (!$this->checkLine("@monthly /bin/false"))
			throw new Exception("3: Line didn't exist when it should");
		$this->add(array("magic" => "@daily", "command" => "/bin/false"));
		if (!$this->checkLine("@monthly /bin/false"))
			throw new Exception("4: Line didn't exist when it should");
		$this->add(array("hour" => "1", "command" => "/bin/false"));
		if (!$this->checkLine("* 1 * * * /bin/false"))
			throw new Exception("5: Line didn't exist when it should");
		$this->removeAll("/bin/false");
		if ($this->checkLine("@monthly /bin/false"))
			throw new Exception("6: Line existed when it shouldn't");
		if ($this->checkLine("* 1 * * * /bin/false"))
			throw new Exception("7: Line didn't exist when it should");
		return true;
	}
}
