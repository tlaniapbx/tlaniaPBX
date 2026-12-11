<?php
/*
 * Tlania PBX
 * Open Source IP Telephony and Unified Communications
 * https://github.com/tlaniapbx
 *
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Cliente de la interfaz de administración de Asterisk (AMI) para la interfaz web.
 *
 * Implementación original de Tlania (sala limpia), escrita a partir de la especificación de la
 * interfaz pública y de los puntos de llamada del repositorio. Conserva la ruta, el nombre de la
 * clase (AGI_AsteriskManager) y la API pública que usan bootstrap.php, superfecta y los módulos.
 *
 * El archivo se incluye tanto desde el ámbito global (bootstrap.php) como desde dentro de una
 * función (pruebas, superfecta): por eso solo se leen variables con isset() y no se crean
 * variables auxiliares en el ámbito de quien lo incluye.
 */

/* Configuración: solo cuando el marco todavía no se ha inicializado. */
if (empty($bootstrap_settings['amportal_conf_initialized'])) {
	$bootstrap_settings['skip_astman'] = true;
	$restrict_mods = true;
	if (!@include_once(getenv('TLANIAPBX_CONF') ? getenv('TLANIAPBX_CONF') : '/etc/tlaniapbx.conf')) {
		include_once('/etc/asterisk/tlaniapbx.conf');
	}
}

/* Constantes públicas; protegidas con defined() porque la clase AGI de phpagi define varias iguales. */
if (!defined('AST_CONFIG_DIR')) {
	define('AST_CONFIG_DIR', !empty($amp_conf['ASTETCDIR']) ? $amp_conf['ASTETCDIR'] : '/etc/asterisk');
}
if (!defined('AST_SPOOL_DIR')) {
	define('AST_SPOOL_DIR', !empty($asterisk_conf['astspooldir']) ? $asterisk_conf['astspooldir']
		: (!empty($amp_conf['ASTSPOOLDIR']) ? $amp_conf['ASTSPOOLDIR'] : '/var/spool/asterisk'));
}
if (!defined('AST_TMP_DIR')) {
	define('AST_TMP_DIR', AST_SPOOL_DIR.'/tmp/');
}
if (!defined('DEFAULT_PHPAGI_CONFIG')) {
	define('DEFAULT_PHPAGI_CONFIG', AST_CONFIG_DIR.'/phpagi.conf');
}
if (!defined('AST_DIGIT_ANY')) {
	define('AST_DIGIT_ANY', '0123456789#*');
}
if (!defined('AGI_PORT')) {
	define('AGI_PORT', 4573);
}
if (!defined('AGIRES_OK')) {
	define('AGIRES_OK', 200);
}
if (!defined('AST_STATE_DOWN')) {
	define('AST_STATE_DOWN', 0);
}
if (!defined('AST_STATE_RESERVED')) {
	define('AST_STATE_RESERVED', 1);
}
if (!defined('AST_STATE_OFFHOOK')) {
	define('AST_STATE_OFFHOOK', 2);
}
if (!defined('AST_STATE_DIALING')) {
	define('AST_STATE_DIALING', 3);
}
if (!defined('AST_STATE_RING')) {
	define('AST_STATE_RING', 4);
}
if (!defined('AST_STATE_RINGING')) {
	define('AST_STATE_RINGING', 5);
}
if (!defined('AST_STATE_UP')) {
	define('AST_STATE_UP', 6);
}
if (!defined('AST_STATE_BUSY')) {
	define('AST_STATE_BUSY', 7);
}
if (!defined('AST_STATE_DIALING_OFFHOOK')) {
	define('AST_STATE_DIALING_OFFHOOK', 8);
}
if (!defined('AST_STATE_PRERING')) {
	define('AST_STATE_PRERING', 9);
}

/* Una segunda carga (o la clase homónima de phpagi ya cargada) no debe terminar en error fatal. */
if (class_exists('AGI_AsteriskManager', false)) {
	return;
}

class AGI_AsteriskManager
{
	/** @var array secciones del archivo ini; config['asmanager'] tiene server, port, username, secret... */
	public $config;
	/** @var resource|false|null flujo TCP hacia Asterisk; false tras un fallo o una desconexión */
	public $socket = null;
	public $server;
	public $port;
	/** @var object|null objeto AGI padre; si existe, log() delega en su conlog() */
	public $pagi = null;
	public $username = null;
	public $secret = null;
	public $events = null;
	/** @var int intentos de reconexión por petición fallida */
	public $reconnects = 2;
	/** @var array nombre de evento en minúsculas => lista de callbacks ('*' = todos) */
	public $event_handlers = array();
	public $log_level = false;
	public $useCaching = false;
	/** @var array|null copia en memoria de la AstDB (resultado completo de database_show()) */
	public $memAstDB = null;
	/**
	 * Segundos máximos de espera al leer del socket. Sin este límite, un Asterisk que acepta la
	 * conexión pero no responde dejaría colgada la petición web para siempre. Se eligen 60 s: de
	 * sobra para comandos de CLI lentos (recargas) y por debajo de los tiempos de espera de un proxy.
	 * Al vencer, wait_response() devuelve false (o array() si se le permitió el tiempo de espera).
	 */
	public $read_timeout = 60;

	public function __construct($config = NULL, $optconfig = array())
	{
		$this->config = array();
		if ($config !== null && is_file($config)) {
			$this->config = (array) parse_ini_file($config, true);
		} elseif (is_file(DEFAULT_PHPAGI_CONFIG)) {
			$this->config = (array) parse_ini_file(DEFAULT_PHPAGI_CONFIG, true);
		}
		if (!isset($this->config['asmanager']) || !is_array($this->config['asmanager'])) {
			$this->config['asmanager'] = array();
		}
		if (is_array($optconfig)) {
			foreach ($optconfig as $key => $val) {
				$this->config['asmanager'][$key] = $val;
			}
		}
		$defaults = array('server' => 'localhost', 'port' => 5038, 'username' => 'phpagi', 'secret' => 'phpagi');
		foreach ($defaults as $key => $val) {
			if (!isset($this->config['asmanager'][$key])) {
				$this->config['asmanager'][$key] = $val;
			}
		}
		$cfg = $this->config['asmanager'];
		if (isset($cfg['cachemode'])) {
			$this->useCaching = (bool) $cfg['cachemode'];
		}
		$this->log_level = (isset($cfg['log_level']) && is_numeric($cfg['log_level'])) ? $cfg['log_level'] : false;
		if (isset($cfg['reconnects'])) {
			$this->reconnects = (int) $cfg['reconnects'];
		}
	}

	/* ------------------------------------------------------------------ */
	/* Transporte                                                          */
	/* ------------------------------------------------------------------ */

	/** Devuelve true cuando hay un socket abierto utilizable. */
	private function socket_alive()
	{
		return $this->socket && is_resource($this->socket) && !feof($this->socket);
	}

	/** Escribe toda la cadena en el socket; false si el socket no sirve o la escritura falla. */
	private function write_all($data)
	{
		if (!$this->socket || !is_resource($this->socket)) {
			return false;
		}
		$len = strlen($data);
		$done = 0;
		while ($done < $len) {
			$n = @fwrite($this->socket, substr($data, $done));
			if ($n === false || $n === 0) {
				return false;
			}
			$done += $n;
		}
		return true;
	}

	/** Cierra el socket sin enviar Logoff (conexión ya inservible o desincronizada). */
	private function drop_socket()
	{
		if ($this->socket && is_resource($this->socket)) {
			@fclose($this->socket);
		}
		$this->socket = false;
	}

	/** Devuelve true si el texto contiene un retorno de carro o un salto de línea. */
	private static function has_line_break($text)
	{
		return strpbrk((string) $text, "\r\n") !== false;
	}

	/**
	 * Envía una acción AMI y devuelve la respuesta (array) o false si falla el transporte.
	 *
	 * Seguridad: AMI es un protocolo de líneas «Clave: valor». Un CR o LF dentro de la acción, de
	 * una clave o de un valor permitiría inyectar cabeceras o acciones completas (por ejemplo, un
	 * Originate escondido en un comando de CLI armado con datos del usuario). Por eso esas
	 * peticiones se rechazan sin enviar nada y se devuelve una respuesta de error con la misma
	 * forma que las de Asterisk: array('Response' => 'Error', 'Message' => ...).
	 */
	public function send_request($action, $parameters = array(), $retry = true)
	{
		if (!is_array($parameters)) {
			$parameters = array();
		}
		$lines = array('Action: '.$action);
		$logged = $lines;
		$unsafe = self::has_line_break($action);
		foreach ($parameters as $key => $value) {
			$unsafe = $unsafe || self::has_line_break($key);
			if (is_array($value)) {
				foreach ($value as $k => $v) {
					$unsafe = $unsafe || self::has_line_break($k) || self::has_line_break($v);
					$lines[] = $key.': '.$k.'='.$v;
					$logged[] = $key.': '.$k.'='.$v;
				}
				continue;
			}
			$unsafe = $unsafe || self::has_line_break($value);
			$lines[] = $key.': '.$value;
			/* el secreto del login nunca llega a la bitácora */
			$logged[] = $key.': '.(strcasecmp((string) $key, 'Secret') === 0 ? '********' : $value);
		}
		if ($unsafe) {
			$this->log('Petición AMI rechazada: contiene un salto de línea (acción '.str_replace(array("\r", "\n"), ' ', (string) $action).')');
			return array('Response' => 'Error', 'Message' => 'Petición rechazada: un parámetro contiene un salto de línea');
		}
		$request = implode("\r\n", $lines)."\r\n\r\n";
		$this->log('Enviando petición AMI: '.implode(' | ', $logged), 10);

		$response = false;
		if ($this->socket_alive() && $this->write_all($request)) {
			$response = $this->wait_response();
		}

		$left = (int) $this->reconnects;
		while ($response === false && $retry && $left > 0) {
			$this->log('Sin respuesta de Asterisk; se intenta reconectar');
			$this->disconnect();
			if ($this->connect($this->server.':'.$this->port, $this->username, $this->secret, $this->events)) {
				if ($this->write_all($request)) {
					$response = $this->wait_response();
				}
			} elseif ($left > 1) {
				$this->log('No se pudo reconectar con Asterisk; nuevo intento en 1 segundo');
				sleep(1);
			} else {
				$this->log('No se pudo reconectar con Asterisk y no quedan intentos');
			}
			$left--;
		}

		if ($action === 'Command' && is_array($response) && empty($response['data']) && !empty($response['Output'])) {
			$response['data'] = $response['Output'];
			unset($response['Output']);
		}
		return $response;
	}

	/**
	 * Lee una línea del socket y la devuelve sin tocar; false al llegar al fin del flujo o al
	 * vencer read_timeout ($timed_out indica cuál de los dos ocurrió).
	 */
	private function read_line(&$timed_out)
	{
		$timed_out = false;
		if (!$this->socket || !is_resource($this->socket)) {
			return false;
		}
		$line = fgets($this->socket, 4096);
		if ($line === false) {
			$meta = stream_get_meta_data($this->socket);
			$timed_out = !empty($meta['timed_out']);
			return false;
		}
		return $line;
	}

	/**
	 * Lee un paquete completo (hasta la línea vacía). Devuelve array($type, $params) o
	 * false/'timeout' si el flujo terminó o venció el tiempo de espera.
	 */
	private function read_packet()
	{
		$params = array();
		$type = null;
		while (true) {
			$raw = $this->read_line($timed_out);
			if ($raw === false) {
				return $timed_out ? 'timeout' : false;
			}
			$line = trim($raw);
			if ($line === '') {
				break;
			}
			$colon = strpos($line, ':');
			$is_field = ($colon !== false && $colon > 0);
			if ($type === null) {
				$type = $is_field ? strtolower(substr($line, 0, $colon)) : '';
			}
			if (!$is_field) {
				continue;
			}
			$key = substr($line, 0, $colon);
			$value = (string) substr($line, $colon + 2);

			/* Salida moderna de Command (Asterisk 24): una línea «Output:» por línea de CLI. Se
			 * acumulan todas en data tras la línea sintética «Privilege: Command», la que
			 * devolvían las versiones antiguas y de la que dependen los llamadores. */
			if ($key === 'Output' && isset($params['Message']) && $params['Message'] === 'Command output follows') {
				if (!isset($params['data'])) {
					$params['data'] = "Privilege: Command\n";
				}
				$params['data'] .= trim(preg_replace('/^Output:\s*/', '', $line))."\n";
				continue;
			}
			$params[$key] = $value;

			/* Forma heredada: «Response: Follows» y el cuerpo en crudo hasta «--END ...». */
			if (count($params) === 1 && $value === 'Follows') {
				$params['data'] = '';
				while (true) {
					$body = $this->read_line($timed_out);
					if ($body === false) {
						return $timed_out ? 'timeout' : false;
					}
					if (strncmp($body, '--END ', 6) === 0) {
						break;
					}
					$params['data'] .= $body;
				}
			}
		}
		if (isset($params['Message']) && $params['Message'] === 'Command output follows' && !isset($params['data'])) {
			$params['data'] = "Privilege: Command\n";
		}
		return array((string) $type, $params);
	}

	/**
	 * Espera la siguiente respuesta de Asterisk. Los eventos que llegan antes se entregan a los
	 * manejadores registrados. Devuelve el array de la respuesta, el del evento si
	 * $return_on_event, array() si vence el tiempo con $allow_timeout, o false si el socket
	 * falta, se cerró o venció el tiempo sin $allow_timeout (en ese caso se cierra el socket:
	 * una respuesta tardía quedaría desfasada respecto de la siguiente petición).
	 */
	public function wait_response($allow_timeout = false, $return_on_event = false)
	{
		while (true) {
			if (!$this->socket_alive()) {
				$this->log('Socket AMI cerrado o inexistente al esperar respuesta');
				return false;
			}
			@stream_set_timeout($this->socket, max(1, (int) $this->read_timeout));
			$packet = $this->read_packet();
			if ($packet === 'timeout') {
				if ($allow_timeout) {
					return array();
				}
				$this->log('Tiempo de espera agotado al leer de Asterisk ('.(int) $this->read_timeout.' s)');
				$this->drop_socket();
				return false;
			}
			if ($packet === false) {
				$this->log('Asterisk cerró la conexión AMI');
				return false;
			}
			list($type, $params) = $packet;
			switch ($type) {
				case 'event':
					$this->process_event($params);
					if ($return_on_event) {
						return $params;
					}
					break;
				case 'response':
				case 'message':
					return $params;
				case '':
					if ($allow_timeout) {
						return array();
					}
					break;
				default:
					$this->log('Paquete AMI de tipo desconocido: '.$type);
					break;
			}
		}
	}

	/**
	 * Conecta y hace login. $server admite «host» o «host:puerto». Devuelve true o false.
	 */
	public function connect($server = NULL, $username = NULL, $secret = NULL, $events = 'on')
	{
		if ($this->socket && is_resource($this->socket)) {
			$this->disconnect();
		}
		$cfg = $this->config['asmanager'];
		$server = ($server === null) ? (string) $cfg['server'] : (string) $server;
		$this->username = ($username === null) ? $cfg['username'] : $username;
		$this->secret = ($secret === null) ? $cfg['secret'] : $secret;
		$this->events = ($events === null) ? 'on' : $events;

		if (strpos($server, ':') !== false) {
			$parts = explode(':', $server, 2);
			$this->server = $parts[0];
			$this->port = (int) $parts[1];
		} else {
			$this->server = $server;
			$this->port = (int) $cfg['port'];
		}
		if ($this->server === '' || $this->port <= 0) {
			$this->log('Servidor o puerto AMI vacío o no válido');
			$this->socket = false;
			return false;
		}

		$errno = 0;
		$errstr = '';
		$sock = @fsockopen($this->server, $this->port, $errno, $errstr);
		if (!$sock) {
			$this->log('No se pudo conectar con '.$this->server.':'.$this->port." ($errno: $errstr)");
			$this->socket = false;
			return false;
		}
		$this->socket = $sock;
		@stream_set_timeout($this->socket, max(1, (int) $this->read_timeout));

		$banner = fgets($this->socket, 4096);
		if ($banner === false || trim($banner) === '') {
			$this->log('Asterisk no envió el saludo de AMI en '.$this->server.':'.$this->port);
			$this->drop_socket();
			return false;
		}

		$res = $this->send_request('login',
			array('Username' => $this->username, 'Secret' => $this->secret, 'Events' => $this->events), false);
		if (!is_array($res) || !isset($res['Response']) || $res['Response'] !== 'Success') {
			$this->log('Failed to login: '.(is_array($res) && isset($res['Message']) ? $res['Message'] : 'sin respuesta'));
			$this->disconnect();
			return false;
		}
		return true;
	}

	/** Cierra la sesión (Logoff) si hay conexión; siempre deja socket en false. */
	public function disconnect()
	{
		if ($this->socket && is_resource($this->socket)) {
			if (!feof($this->socket)) {
				$this->Logoff();
			}
			$this->drop_socket();
		}
		$this->socket = false;
	}

	public function connected()
	{
		return (bool) $this->socket;
	}

	/**
	 * Bitácora. Delegada en pagi->conlog() si hay objeto AGI; si no, según log_level, con dbug()
	 * del marco o error_log(). send_request() ya oculta el secreto del login antes de llamarla.
	 */
	public function log($message, $level = 1)
	{
		if ($this->pagi !== null && is_object($this->pagi) && method_exists($this->pagi, 'conlog')) {
			$this->pagi->conlog($message, $level);
			return;
		}
		if (is_numeric($this->log_level) && $level <= $this->log_level) {
			if (function_exists('dbug')) {
				dbug('php-asmanager log', $message);
			} else {
				error_log(date('r').' - '.$message);
			}
		}
	}

	/* ------------------------------------------------------------------ */
	/* Eventos                                                             */
	/* ------------------------------------------------------------------ */

	public function add_event_handler($event, $callback)
	{
		$this->event_handlers[strtolower($event)][] = $callback;
		return true;
	}

	/** Llama a los manejadores del evento y luego a los de '*'; devuelve el valor del último. */
	public function process_event($parameters)
	{
		$name = isset($parameters['Event']) ? strtolower($parameters['Event']) : '';
		$this->log('Evento AMI recibido: '.$name, 4);
		$handlers = array();
		if ($name !== '*' && isset($this->event_handlers[$name])) {
			$handlers = $this->event_handlers[$name];
		}
		if (isset($this->event_handlers['*'])) {
			$handlers = array_merge($handlers, $this->event_handlers['*']);
		}
		$ret = false;
		foreach ($handlers as $handler) {
			if (is_callable($handler)) {
				$ret = call_user_func($handler, $name, $parameters, $this->server, $this->port);
			}
		}
		return $ret;
	}

	/* ------------------------------------------------------------------ */
	/* Acciones                                                            */
	/* ------------------------------------------------------------------ */

	/** Envía $action con los campos obligatorios y añade los opcionales que no estén vacíos. */
	private function action($action, array $fields = array(), array $optional = array(), $retry = true)
	{
		foreach ($optional as $key => $value) {
			if ($value) {
				$fields[$key] = $value;
			}
		}
		return $this->send_request($action, $fields, $retry);
	}

	public function Logoff()
	{
		return $this->send_request('Logoff', array(), false);
	}

	public function Command($command, $actionid = NULL)
	{
		return $this->action('Command', array('Command' => $command), array('ActionID' => $actionid));
	}

	public function GetVar($channel, $variable, $actionid = NULL)
	{
		return $this->action('GetVar', array('Channel' => $channel, 'Variable' => $variable), array('ActionID' => $actionid));
	}

	public function SetVar($channel, $variable, $value)
	{
		return $this->send_request('SetVar', array('Channel' => $channel, 'Variable' => $variable, 'Value' => $value));
	}

	/**
	 * Dos formas: diez argumentos posicionales (channel, exten, context, priority, timeout,
	 * callerid, variable, account, application, data), de los que se envían los no vacíos; o un
	 * array asociativo de campos AMI como primer argumento. Cualquier otra forma devuelve false.
	 */
	public function Originate($channel, $exten = NULL, $context = NULL, $priority = NULL, $timeout = NULL,
		$callerid = NULL, $variable = NULL, $account = NULL, $application = NULL, $data = NULL)
	{
		if (func_num_args() === 10) {
			return $this->action('Originate', array(), array('Channel' => $channel, 'Exten' => $exten,
				'Context' => $context, 'Priority' => $priority, 'Timeout' => $timeout, 'CallerID' => $callerid,
				'Variable' => $variable, 'Account' => $account, 'Application' => $application, 'Data' => $data));
		}
		if (is_array($channel)) {
			return $this->send_request('Originate', $channel);
		}
		return false;
	}

	public function Reload($module = NULL, $actionid = NULL)
	{
		return $this->action('Reload', array(), array('ActionID' => $actionid, 'Module' => $module));
	}

	public function mixmonitor($channel, $file, $options = '', $postcommand = '', $actionid = NULL)
	{
		if (trim((string) $channel) === '' || trim((string) $file) === '') {
			return false;
		}
		$cmd = 'mixmonitor start '.trim($channel).' '.trim($file);
		if ($options || $postcommand) {
			$cmd .= ','.trim((string) $options);
			if ($postcommand) {
				$cmd .= ','.trim($postcommand);
			}
		}
		return $this->Command($cmd, $actionid);
	}

	public function stopmixmonitor($channel, $actionid = NULL)
	{
		if (trim((string) $channel) === '') {
			return false;
		}
		return $this->Command('mixmonitor stop '.trim($channel), $actionid);
	}

	public function Events($eventmask)
	{
		$this->events = $eventmask;
		return $this->send_request('Events', array('EventMask' => $eventmask));
	}

	public function AbsoluteTimeout($channel, $timeout)
	{
		return $this->send_request('AbsoluteTimeout', array('Channel' => $channel, 'Timeout' => $timeout));
	}

	public function ExtensionState($exten, $context, $actionid = NULL)
	{
		return $this->action('ExtensionState', array('Exten' => $exten, 'Context' => $context), array('ActionID' => $actionid));
	}

	public function Hangup($channel)
	{
		return $this->send_request('Hangup', array('Channel' => $channel));
	}

	public function IAXPeers()
	{
		return $this->send_request('IAXPeers');
	}

	public function PresenceState($provider)
	{
		return $this->send_request('PresenceState', array('Provider' => $provider));
	}

	public function ListCommands($actionid = NULL)
	{
		return $this->action('ListCommands', array(), array('ActionID' => $actionid));
	}

	public function MailboxCount($mailbox, $actionid = NULL)
	{
		return $this->action('MailboxCount', array('Mailbox' => $mailbox), array('ActionID' => $actionid));
	}

	public function MailboxStatus($mailbox, $actionid = NULL)
	{
		return $this->action('MailboxStatus', array('Mailbox' => $mailbox), array('ActionID' => $actionid));
	}

	public function MessageSend($to, $from, $body, $variable = NULL)
	{
		return $this->action('MessageSend', array('To' => $to, 'From' => $from, 'Base64Body' => base64_encode((string) $body)),
			array('Variable' => $variable));
	}

	public function ParkedCalls($actionid = NULL)
	{
		return $this->action('ParkedCalls', array(), array('ActionID' => $actionid));
	}

	public function Ping()
	{
		return $this->send_request('Ping');
	}

	public function QueueAdd($queue, $interface, $penalty = 0)
	{
		return $this->action('QueueAdd', array('Queue' => $queue, 'Interface' => $interface), array('Penalty' => $penalty));
	}

	public function QueueRemove($queue, $interface)
	{
		return $this->send_request('QueueRemove', array('Queue' => $queue, 'Interface' => $interface));
	}

	public function Queues()
	{
		return $this->send_request('Queues');
	}

	public function QueueStatus($actionid = NULL)
	{
		return $this->action('QueueStatus', array(), array('ActionID' => $actionid));
	}

	public function Redirect($channel, $extrachannel, $exten, $context, $priority)
	{
		return $this->send_request('Redirect', array('Channel' => $channel, 'ExtraChannel' => $extrachannel,
			'Exten' => $exten, 'Context' => $context, 'Priority' => $priority));
	}

	public function SetCDRUserField($userfield, $channel, $append = NULL)
	{
		return $this->action('SetCDRUserField', array('UserField' => $userfield, 'Channel' => $channel), array('Append' => $append));
	}

	public function Status($channel, $actionid = NULL)
	{
		return $this->action('Status', array('Channel' => $channel), array('ActionID' => $actionid));
	}

	/* Acciones sin equivalente en Asterisk 24 (chan_sip, Monitor, Zaptel). Se conservan como
	 * envoltorios mínimos para que un módulo de terceros que aún las llame no termine en error
	 * fatal; Asterisk responderá con un error. */

	public function SIPpeers()
	{
		return $this->send_request('SIPpeers');
	}

	public function Monitor($channel, $file = NULL, $format = NULL, $mix = NULL)
	{
		$fields = array('Channel' => $channel);
		if ($file !== null) {
			$fields['File'] = $file;
			$fields['Mix'] = $mix ? 'true' : 'false';
		}
		if ($format) {
			$fields['Format'] = $format;
		}
		return $this->send_request('Monitor', $fields);
	}

	public function StopMonitor($channel)
	{
		return $this->send_request('StopMonitor', array('Channel' => $channel));
	}

	public function ChangeMonitor($channel, $file)
	{
		return $this->send_request('ChangeMonitor', array('Channel' => $channel, 'File' => $file));
	}

	public function ZapDialOffhook($zapchannel = '', $number = '')
	{
		return $this->action('ZapDialOffhook', array(), array('ZapChannel' => $zapchannel, 'Number' => $number));
	}

	public function ZapDNDoff($zapchannel = '')
	{
		return $this->action('ZapDNDoff', array(), array('ZapChannel' => $zapchannel));
	}

	public function ZapDNDon($zapchannel = '')
	{
		return $this->action('ZapDNDon', array(), array('ZapChannel' => $zapchannel));
	}

	public function ZapHangup($zapchannel = '')
	{
		return $this->action('ZapHangup', array(), array('ZapChannel' => $zapchannel));
	}

	public function ZapTransfer($zapchannel = '')
	{
		return $this->action('ZapTransfer', array(), array('ZapChannel' => $zapchannel));
	}

	public function ZapShowChannels($actionid = NULL)
	{
		return $this->action('ZapShowChannels', array(), array('ActionID' => $actionid));
	}

	/* ------------------------------------------------------------------ */
	/* Sondas por CLI                                                      */
	/* ------------------------------------------------------------------ */

	/** Texto de CLI de un Command, o null si no hubo respuesta (Asterisk inaccesible). */
	private function cli_text($command)
	{
		$r = $this->send_request('Command', array('Command' => $command));
		return (is_array($r) && isset($r['data']) && is_string($r['data'])) ? $r['data'] : null;
	}

	/* Las sondas devuelven false cuando Asterisk no responde: no se puede afirmar que exista. */

	public function func_exists($func)
	{
		$text = $this->cli_text('core show function '.$func);
		return $text !== null && strpos($text, 'No function by that name registered') === false;
	}

	public function app_exists($app)
	{
		$text = $this->cli_text('core show applications like '.$app);
		return $text !== null && strpos($text, '0 Applications Matching') === false;
	}

	public function chan_exists($channel)
	{
		$text = $this->cli_text('core show channeltype '.$channel);
		return $text !== null && strpos($text, 'is not a registered channel driver') === false;
	}

	/** true solo si exactamente un módulo coincide («11 modules loaded» ya no cuenta). */
	public function mod_loaded($mod)
	{
		$text = $this->cli_text('module show like '.$mod);
		return $text !== null && preg_match('/(?<!\d)1 modules loaded/', $text) === 1;
	}

	public function set_global($var, $val)
	{
		static $prefix = null;
		if ($prefix === null) {
			global $amp_conf;
			$version = isset($amp_conf['ASTVERSION']) ? (string) $amp_conf['ASTVERSION'] : '';
			$prefix = ($version === '' || version_compare($version, '1.6.1', 'ge')) ? 'dialplan' : 'core';
		}
		return $this->Command($prefix.' set global '.$var.' '.$val);
	}

	/* ------------------------------------------------------------------ */
	/* AstDB                                                               */
	/* ------------------------------------------------------------------ */

	/** Familia o clave de AstDB con los espacios convertidos en '/'. */
	private static function db_path($text)
	{
		return str_replace(' ', '/', (string) $text);
	}

	/** Carga toda la AstDB en memAstDB (solo con caché activa). */
	public function LoadAstDB()
	{
		$this->memAstDB = null;
		$this->memAstDB = $this->database_show();
	}

	/**
	 * Devuelve array('/FAMILIA/clave' => 'valor', ...). Nunca devuelve false: sin respuesta de
	 * Asterisk, un array vacío.
	 */
	public function database_show($family = '')
	{
		if ($this->useCaching && $this->memAstDB !== null) {
			if ($family === '' || $family === null) {
				return $this->memAstDB;
			}
			$exact = '/'.$family;
			if (array_key_exists($exact, $this->memAstDB)) {
				return array($exact => $this->memAstDB[$exact]);
			}
			$prefix = $exact.'/';
			$found = array();
			foreach ($this->memAstDB as $key => $value) {
				if (strncmp($key, $prefix, strlen($prefix)) === 0) {
					$found[$key] = $value;
				}
			}
			return $found;
		}

		$text = $this->cli_text('database show '.$family);
		$result = array();
		if ($text === null) {
			return $result;
		}
		$lines = explode("\n", $text);
		array_shift($lines); /* «Privilege: Command» */
		foreach ($lines as $line) {
			$pair = explode(':', $line, 2);
			if (count($pair) !== 2 || trim($pair[0]) === '') {
				continue;
			}
			$result[trim($pair[0])] = trim($pair[1]);
		}
		return $result;
	}

	public function database_put($family, $key, $value)
	{
		$family = self::db_path($family);
		$key = self::db_path($key);
		if (trim((string) $value) === '') {
			$value = '"'.$value.'"';
		}
		$text = $this->cli_text('database put '.$family.' '.$key.' '.$value);
		$ok = $text !== null && strpos($text, 'success') !== false;
		if ($ok && !empty($this->memAstDB)) {
			$this->memAstDB['/'.$family.'/'.$key] = (string) $value;
		}
		return $ok;
	}

	/** Valor guardado (puede ser ''), o false si la clave no existe o Asterisk no responde. */
	public function database_get($family, $key)
	{
		$family = self::db_path($family);
		$key = self::db_path($key);
		if ($this->useCaching) {
			if ($this->memAstDB === null) {
				$this->LoadAstDB();
			}
			$path = '/'.$family.'/'.$key;
			return isset($this->memAstDB[$path]) ? $this->memAstDB[$path] : false;
		}
		$text = $this->cli_text('database get '.$family.' '.$key);
		if ($text === null) {
			return false;
		}
		$pos = strpos($text, 'Value:');
		return $pos === false ? false : trim(substr($text, $pos + 6));
	}

	public function database_del($family, $key)
	{
		$family = self::db_path($family);
		$key = self::db_path($key);
		if (!empty($this->memAstDB)) {
			unset($this->memAstDB['/'.$family.'/'.$key]);
		}
		$text = $this->cli_text('database del '.$family.' '.$key);
		return $text !== null && strpos($text, 'removed') !== false;
	}

	/** Borra la familia completa; en la caché también se quitan todas sus claves hijas. */
	public function database_deltree($family)
	{
		$family = self::db_path($family);
		if (!empty($this->memAstDB)) {
			$prefix = '/'.$family.'/';
			unset($this->memAstDB['/'.$family]);
			foreach (array_keys($this->memAstDB) as $path) {
				if (strncmp($path, $prefix, strlen($prefix)) === 0) {
					unset($this->memAstDB[$path]);
				}
			}
		}
		$text = $this->cli_text('database deltree '.$family);
		return $text !== null && strpos($text, 'removed') !== false;
	}
}
