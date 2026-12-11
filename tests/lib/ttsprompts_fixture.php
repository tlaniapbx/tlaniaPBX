<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Utilerías compartidas por las pruebas tests/ttsprompts_*_test.php:
 *  - check() con salida PASS/FAIL y el contador de fallas;
 *  - dobles del marco (__, _dgettext, DB, modgettext, featurecode, needreload);
 *  - un adaptador PEAR DB sobre PDO (SQLite en memoria) con las tablas recordings y ttsprompts;
 *  - un directorio de trabajo mktemp -d con un Piper falso y un sox falso (programas PHP) que registran su argv,
 *    su entrada estándar y cuántas veces se ejecutaron, y un directorio de voces con dos voces.
 * Nada se escribe en el árbol del repositorio; el directorio de trabajo se borra al salir.
 */
error_reporting(E_ALL);
$failures = 0;
function check($name, $ok, $detail = '')
{
	global $failures;
	echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
	if (!$ok) {
		$failures++;
	}
}
function finish()
{
	global $failures;
	echo $failures ? "FAILED: $failures\n" : "ALL PASS\n";
	exit($failures ? 1 : 0);
}
set_error_handler(function ($errno, $errstr, $errfile, $errline) {
	if (!(error_reporting() & $errno)) {
		return true;
	}
	check('no PHP warnings', false, "$errstr (".basename($errfile).":$errline)");
	return true;
});

if (!defined('TLANIAPBX_IS_AUTH')) {
	define('TLANIAPBX_IS_AUTH', true);
}
define('DB_FETCHMODE_ORDERED', 1);
define('DB_FETCHMODE_ASSOC', 2);
define('DB_OK', 1);
function __($s) { return $s; }
function _dgettext($d, $s) { return $s; }
function die_tlaniapbx($m) { throw new RuntimeException((string)$m); }
$reloads = 0;
function needreload() { global $reloads; $reloads++; }
class DB_Error {
	private $m;
	function __construct($m) { $this->m = $m; }
	function getMessage() { return $this->m; }
	function getDebugInfo() { return $this->m; }
}
class DB {
	static function IsError($v) { return $v instanceof DB_Error; }
}
class modgettext {
	static function push_textdomain($d) {}
	static function pop_textdomain() {}
}
/* Doble de la API de ajustes del marco: registra cada define_conf_setting() y, como el real con un ajuste nuevo,
   pone su valor en $amp_conf si aún no estaba. */
define('CONF_TYPE_BOOL', 'bool');
define('CONF_TYPE_TEXT', 'text');
define('CONF_TYPE_DIR', 'dir');
define('CONF_TYPE_INT', 'int');
define('CONF_TYPE_SELECT', 'select');
class tlaniapbx_conf {
	public static $defined = array();
	static function &create() { static $o = null; if ($o === null) { $o = new tlaniapbx_conf(); } return $o; }
	function define_conf_setting($keyword, $vars, $commit = false) {
		global $amp_conf;
		self::$defined[$keyword] = $vars + array('commit' => $commit);
		if (!isset($amp_conf[$keyword])) {
			$amp_conf[$keyword] = $vars['value'];
		}
	}
}
class featurecode {
	function __construct($m, $f) {}
	function delete() {}
	function setDescription($d) {}
	function setDefault($d) {}
	function setProvideDest() {}
	function update() {}
}
class notifications {
	static function create($db) { return new notifications(); }
	function add_error() {}
}
class PdoDB {
	public $pdo;
	public $log = array();
	public $failOn = null;   // subcadena de SQL que provoca un error (para probar la reversión)
	function __construct($pdo) { $this->pdo = $pdo; }
	private function run($sql, $params) {
		$this->log[] = $sql;
		if ($this->failOn !== null && strpos($sql, $this->failOn) !== false) {
			throw new PDOException('injected failure');
		}
		$st = $this->pdo->prepare($sql);
		$st->execute(array_values(is_array($params) ? $params : array()));
		return $st;
	}
	function query($sql, $params = array()) {
		try { $this->run($sql, $params); return DB_OK; } catch (PDOException $e) { return new DB_Error($e->getMessage()); }
	}
	function getOne($sql, $params = array()) {
		try { $v = $this->run($sql, $params)->fetchColumn(); return $v === false ? null : $v; } catch (PDOException $e) { return new DB_Error($e->getMessage()); }
	}
	function getRow($sql, $a = array(), $b = null) {
		$mode = is_int($a) ? $a : (is_int($b) ? $b : DB_FETCHMODE_ORDERED);
		try { $r = $this->run($sql, is_array($a) ? $a : array())->fetch($mode === DB_FETCHMODE_ASSOC ? PDO::FETCH_ASSOC : PDO::FETCH_NUM); return $r === false ? null : $r; } catch (PDOException $e) { return new DB_Error($e->getMessage()); }
	}
	function getAll($sql, $a = array(), $b = null) {
		$mode = is_int($a) ? $a : (is_int($b) ? $b : DB_FETCHMODE_ORDERED);
		try { return $this->run($sql, is_array($a) ? $a : array())->fetchAll($mode === DB_FETCHMODE_ASSOC ? PDO::FETCH_ASSOC : PDO::FETCH_NUM); } catch (PDOException $e) { return new DB_Error($e->getMessage()); }
	}
	function escapeSimple($s) { return substr($this->pdo->quote((string)$s), 1, -1); }
	function insert_id() { return $this->pdo->lastInsertId(); }
	function IsError($v) { return DB::IsError($v); }
}
function sql($sql, $type = 'query', $fetchmode = null) {
	global $db;
	$r = $type === 'query' ? $db->query($sql) : $db->$type($sql, $fetchmode);
	if (DB::IsError($r)) {
		die_tlaniapbx($r->getMessage()."\n$sql");
	}
	return $r;
}

/* Directorio de trabajo con el Piper y el sox falsos, voces y el árbol de sonidos de Asterisk. */
function ttsp_workdir()
{
	$base = getenv('TMPDIR') ?: sys_get_temp_dir();
	$dir = rtrim($base, '/').'/ttsp-test-'.bin2hex(random_bytes(6));
	mkdir($dir, 0700);
	foreach (array('bin', 'voices', 'log', 'ast/sounds/custom', 'spool/tmp', 'etc') as $d) {
		mkdir("$dir/$d", 0755, true);
	}
	$php = PHP_BINARY;
	// Piper falso: registra argv (JSON) y la entrada estándar, cuenta sus ejecuciones y escribe un WAV válido
	// en la ruta de -f; TTSP_FAKE_MODE=fail|empty|nowrite cambia su comportamiento
	file_put_contents("$dir/bin/piper", "#!$php\n".'<?php
$log = getenv("TTSP_FAKE_LOG");
$n = (int)@file_get_contents("$log/piper.count") + 1;
file_put_contents("$log/piper.count", (string)$n);
file_put_contents("$log/piper.argv.$n", json_encode(array_slice($argv, 1)));
file_put_contents("$log/piper.stdin.$n", stream_get_contents(STDIN));
// TTSP_FAKE_LOCK=<archivo>: registra si otro proceso tiene ese candado mientras Piper corre
$lockfile = (string)getenv("TTSP_FAKE_LOCK");
if ($lockfile !== "") {
	$lf = @fopen($lockfile, "c");
	file_put_contents("$log/piper.lock.$n", $lf && !flock($lf, LOCK_EX | LOCK_NB) ? "held" : "free");
}
$mode = (string)getenv("TTSP_FAKE_MODE");
if ($mode === "fail") { fwrite(STDERR, "<script>alert(1)</script> model error"); exit(3); }
$i = array_search("-f", $argv, true);
$out = $i === false ? "" : $argv[$i + 1];
if ($mode === "nowrite") { exit(0); }
if ($mode === "empty") { file_put_contents($out, ""); exit(0); }
$rate = 22050; $data = "";
for ($k = 0; $k < 4410; $k++) { $data .= pack("v", (int)(8000 * sin($k / 10)) & 0xffff); }
file_put_contents($out, "RIFF".pack("V", 36 + strlen($data))."WAVEfmt ".pack("VvvVVvv", 16, 1, 1, $rate, $rate * 2, 2, 16)."data".pack("V", strlen($data)).$data);
');
	// sox falso: registra argv, falla con TTSP_FAKE_SOX=fail (o fail-sln16: solo el .sln16) y si no escribe un archivo no vacío en la salida
	// (el argumento que precede al efecto gain)
	file_put_contents("$dir/bin/sox", "#!$php\n".'<?php
$log = getenv("TTSP_FAKE_LOG");
$n = (int)@file_get_contents("$log/sox.count") + 1;
file_put_contents("$log/sox.count", (string)$n);
file_put_contents("$log/sox.argv.$n", json_encode(array_slice($argv, 1)));
$g = array_search("gain", $argv, true);
$out = $argv[$g - 1];
$mode = (string)getenv("TTSP_FAKE_SOX");
if ($mode === "fail" || ($mode === "fail-sln16" && substr($out, -6) === ".sln16")) { fwrite(STDERR, "sox FAIL formats"); exit(2); }
$data = str_repeat("\x01\x00", 800);
if (substr($out, -4) === ".wav") {
	file_put_contents($out, "RIFF".pack("V", 36 + strlen($data))."WAVEfmt ".pack("VvvVVvv", 16, 1, 1, 8000, 16000, 2, 16)."data".pack("V", strlen($data)).$data);
} else {
	file_put_contents($out, $data.$data);
}
');
	chmod("$dir/bin/piper", 0755);
	chmod("$dir/bin/sox", 0755);
	foreach (array('es_MX-claude-high' => array('es_MX', 'Español', 'Mexico', 'claude', 'high'),
		'es_MX-ald-medium' => array('es_MX', 'Español', 'Mexico', 'ald', 'medium')) as $id => $v) {
		file_put_contents("$dir/voices/$id.onnx", "model $id");
		file_put_contents("$dir/voices/$id.onnx.json", json_encode(array(
			'language' => array('code' => $v[0], 'name_native' => $v[1], 'country_english' => $v[2]),
			'dataset' => $v[3], 'audio' => array('quality' => $v[4], 'sample_rate' => 22050))));
	}
	putenv("TTSP_FAKE_LOG=$dir/log");
	putenv('TTSP_FAKE_MODE');
	putenv('TTSP_FAKE_SOX');
	putenv('TTSP_FAKE_LOCK');
	register_shutdown_function(function () use ($dir) { ttsp_rmtree($dir); });
	return $dir;
}

function ttsp_rmtree($dir)
{
	if (strpos(basename($dir), 'ttsp-test-') !== 0 || !is_dir($dir) || is_link($dir)) {
		return;
	}
	$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
	foreach ($it as $f) {
		if ($f->isDir() && !$f->isLink()) {
			@chmod($f->getPathname(), 0700);
			@rmdir($f->getPathname());
		} else {
			@unlink($f->getPathname());
		}
	}
	@rmdir($dir);
}

/* Ajustes del módulo apuntando al directorio de trabajo. */
function ttsp_amp_conf($dir, $extra = array())
{
	return array_merge(array(
		'AMPDBENGINE' => 'sqlite3',
		'TTSPROMPTS_PIPER_BIN' => "$dir/bin/piper",
		'TTSPROMPTS_PIPER_VOICES' => "$dir/voices",
		'TTSPROMPTS_SOX_BIN' => "$dir/bin/sox",
		'TTSPROMPTS_TIMEOUT' => '20',
		'ASTDATADIR' => "$dir/ast",
		'ASTSPOOLDIR' => "$dir/spool",
		'ASTETCDIR' => "$dir/etc",
	), $extra);
}

function ttsp_count($dir, $what)
{
	return (int)@file_get_contents("$dir/log/$what.count");
}

/* Base de datos SQLite en memoria con las tablas recordings (como recordings/install.php) y ttsprompts (con
   el install.php del módulo). */
function ttsp_database()
{
	global $db, $amp_conf;
	if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		check('pdo_sqlite is available', false);
		finish();
	}
	$pdo = new PDO('sqlite::memory:');
	$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$db = new PdoDB($pdo);
	$pdo->exec("CREATE TABLE recordings (id integer NOT NULL PRIMARY KEY AUTOINCREMENT, displayname VARCHAR(50),
		filename BLOB, description VARCHAR(254), fcode TINYINT(1) DEFAULT 0, fcode_pass VARCHAR(20) NULL)");
	$pdo->exec("INSERT INTO recordings (displayname, filename, description) VALUES ('__invalid', 'install done', '')");
	include dirname(__DIR__, 2).'/ttsprompts/install.php';
	return $pdo;
}

/* Tablas tts y tts_engines del módulo anterior (con su install.php) y una fila por mensaje de $rows:
   array(descripción, motor, texto, destino). Devuelve los tts_id en el mismo orden. */
function ttsp_legacy_tables($pdo, $rows)
{
	global $db, $amp_conf;
	include dirname(__DIR__, 2).'/tts/install.php';
	$pdo->exec("INSERT INTO tts_engines (ttsengine_description, ttsengine_engine, ttsengine_cmd, ttsengine_template) VALUES ('Flite', 'flite', 'flite -t', 'es-ES')");
	$ids = array();
	$st = $pdo->prepare('INSERT INTO tts (tts_description, tts_engine, tts_parameters, tts_text, dest) VALUES (?, ?, NULL, ?, ?)');
	foreach ($rows as $r) {
		$st->execute($r);
		$ids[] = (int)$pdo->lastInsertId();
	}
	return $ids;
}

/* Volcado exacto de las tablas del módulo anterior, para comparar antes y después. */
function ttsp_legacy_dump($pdo)
{
	$out = '';
	foreach (array('tts' => 'tts_id', 'tts_engines' => 'ttsengine_id') as $t => $k) {
		$out .= $t."\n".serialize($pdo->query("SELECT * FROM $t ORDER BY $k")->fetchAll(PDO::FETCH_ASSOC))."\n";
	}
	return $out;
}
