<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Índice sobre asteriskcdrdb.cdr.dstchannel (reporte de Llamadas perdidas): el reporte busca los
 * tramos Local/…;2 por dstchannel y, sin índice, un mes de 127 mil llamadas tardaba 72 s.
 *  - framework/SQL/cdr_mysql_table.sql crea la tabla nueva con el índice;
 *  - cdr/install.php lo agrega a una tabla existente que no lo tiene (también a una tabla cdr
 *    restaurada o importada de otra central) y no hace nada si ya hay un índice cuya primera
 *    columna sea dstchannel, con cualquier nombre: una segunda instalación es una operación nula;
 *  - si no se pueden leer los índices o el ALTER falla, se informa y la instalación sigue;
 *  - la versión del módulo cdr sube para que una actualización ejecute install.php.
 *
 * Ejecuta el bloque real de cdr/install.php (desde «Índice de dstchannel» hasta el bloque de CEL)
 * con una base de datos simulada. Con TLANIA_TEST_MYSQL_DSN (por ejemplo
 * 'mysql:host=127.0.0.1;port=3306;dbname=prueba', usuario y contraseña en TLANIA_TEST_MYSQL_USER y
 * TLANIA_TEST_MYSQL_PASS) también lo ejecuta contra MariaDB real con el esquema de cdr_mysql_table.sql.
 * Uso: php framework/tests/cdr_dstchannel_index_test.php   (exit 1 ante cualquier FAIL)
 */
error_reporting(-1);
$repo = dirname(__DIR__, 2);
$failures = 0;
function check($name, $ok, $detail = '') {
	global $failures;
	echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
	if (!$ok) {
		$failures++;
	}
}
set_error_handler(function ($errno, $errstr, $errfile, $errline) {
	check('no PHP warnings', false, "$errstr (".basename($errfile).":$errline)");
	return true;
});

define('DB_FETCHMODE_ORDERED', 1);
define('DB_FETCHMODE_ASSOC', 2);
define('DB_OK', 1);
define('IPBX_LOG_ERROR', 'ERROR');
class DB_Error {
	private $m;
	function __construct($m) { $this->m = $m; }
	function getMessage() { return $this->m; }
}
class DB {
	static function IsError($v) { return $v instanceof DB_Error; }
}
function __($s) { return $s; }
function out($s) { echo "  | $s\n"; }
$logged = array();
function tlaniapbx_log($level, $msg) { global $logged; $logged[] = "$level $msg"; }

/* Base simulada: índices de la tabla cdr como filas de SHOW INDEX; ALTER … ADD INDEX los modifica. */
class FakeCdrDB {
	public $indexes;
	public $alters = array();
	public $failShow = false;
	public $failAlter = false;
	function __construct($indexes) { $this->indexes = $indexes; }
	function getAll($sql, $mode = DB_FETCHMODE_ORDERED) {
		if (!preg_match('/^SHOW INDEX FROM `asteriskcdrdb`\.`cdr`$/', $sql)) {
			return new DB_Error("unexpected query: $sql");
		}
		if ($this->failShow) {
			return new DB_Error("Table 'asteriskcdrdb.cdr' doesn't exist");
		}
		$rows = array();
		foreach ($this->indexes as $name => $cols) {
			foreach (array_values($cols) as $i => $c) {
				$rows[] = array('Table' => 'cdr', 'Key_name' => $name, 'Seq_in_index' => (string)($i + 1), 'Column_name' => $c);
			}
		}
		return $rows;
	}
	function query($sql) {
		$this->alters[] = $sql;
		if ($this->failAlter) {
			return new DB_Error('ALTER failed');
		}
		if (preg_match('/^ALTER TABLE `asteriskcdrdb`\.`cdr` ADD INDEX `(\w+)` \(`(\w+)`\)$/', $sql, $m)) {
			$this->indexes[$m[1]] = array($m[2]);
			return DB_OK;
		}
		return new DB_Error("unexpected query: $sql");
	}
}

$sql_file = file_get_contents("$repo/framework/SQL/cdr_mysql_table.sql");
check('cdr_mysql_table.sql: new cdr tables get KEY `dstchannel` (`dstchannel`)',
	preg_match('/^\s*KEY `dstchannel` \(`dstchannel`\),?\s*$/m', $sql_file) === 1);

$xml = simplexml_load_file("$repo/cdr/module.xml");
check('cdr module version bumped so upgrades run install.php', version_compare((string)$xml->version, '2.12.0.1', '>'));

$inst = file_get_contents("$repo/cdr/install.php");
$from = strpos($inst, '// Índice de dstchannel');
$to = strpos($inst, '$db_cel_name = ');
check('dstchannel index block found in cdr/install.php, before the CEL block', $from !== false && $to !== false && $to > $from);
if ($from === false || $to === false || $to < $from) {
	echo "$failures FAILED\n";
	exit(1);
}
$block = substr($inst, $from, $to - $from);

// Ejecuta el bloque de install.php con la conexión dada; devuelve la salida.
function run_block($dbcdr, $db_name = 'asteriskcdrdb', $db_table_name = 'cdr') {
	global $block;
	ob_start();
	try {
		eval($block);
	} catch (Throwable $e) {
		echo 'EXCEPTION: '.$e->getMessage();
	}
	return ob_get_clean();
}
$base = array('calldate' => array('calldate'), 'dst' => array('dst'), 'uniqueid' => array('uniqueid'),
	'linkseq' => array('linkedid', 'sequence'));

// tabla existente sin índice: se agrega una vez
$f = new FakeCdrDB($base);
$o = run_block($f);
check('existing table without the index: exactly one ALTER adds it',
	$f->alters === array('ALTER TABLE `asteriskcdrdb`.`cdr` ADD INDEX `dstchannel` (`dstchannel`)'), implode(' / ', $f->alters).' '.$o);
check('existing table without the index: index now present', isset($f->indexes['dstchannel']) && $f->indexes['dstchannel'] === array('dstchannel'));
check('existing table without the index: progress is reported', strpos($o, 'Adding dstchannel index to cdr') !== false, $o);

// segunda corrida (actualización con el índice ya creado): operación nula
$f->alters = array();
$o = run_block($f);
check('second run (upgrade, index already there): no ALTER', $f->alters === array(), implode(' / ', $f->alters));
check('second run: reports the index as present', strpos($o, 'dstchannel index already present.') !== false, $o);

// índice con otro nombre cuya primera columna es dstchannel (tabla importada o hecha a mano)
$f = new FakeCdrDB($base + array('idx_dstchannel' => array('dstchannel', 'calldate')));
run_block($f);
check('index with another name leading with dstchannel: no ALTER', $f->alters === array(), implode(' / ', $f->alters));

// dstchannel solo como segunda columna de un índice compuesto: no sirve, se agrega
$f = new FakeCdrDB($base + array('src_dst' => array('src', 'dstchannel')));
run_block($f);
check('dstchannel only as second column of a composite index: index added',
	$f->alters === array('ALTER TABLE `asteriskcdrdb`.`cdr` ADD INDEX `dstchannel` (`dstchannel`)'), implode(' / ', $f->alters));

// no se pueden leer los índices (tabla ausente, servidor remoto sin permiso): sin ALTER, sigue
$f = new FakeCdrDB($base);
$f->failShow = true;
$logged = array();
$o = run_block($f);
check('indexes cannot be read: no ALTER, install goes on', $f->alters === array() && strpos($o, 'EXCEPTION') === false, $o);
check('indexes cannot be read: error logged', count($logged) === 1 && strpos($logged[0], 'ERROR') === 0, implode(' / ', $logged));

// el ALTER falla: se informa y la instalación sigue (como con recordingfile)
$f = new FakeCdrDB($base);
$f->failAlter = true;
$logged = array();
$o = run_block($f);
check('ALTER fails: reported, logged, install goes on',
	strpos($o, 'Unable to add dstchannel index to cdr table') !== false && count($logged) === 1 && strpos($o, 'EXCEPTION') === false, $o);

// nombres de base y tabla de CDRDBNAME / CDRDBTABLENAME
$g = new class(array()) extends FakeCdrDB {
	function getAll($sql, $mode = DB_FETCHMODE_ORDERED) { $this->alters[] = $sql; return array(); }
	function query($sql) { $this->alters[] = $sql; return DB_OK; }
};
run_block($g, 'mycdr', 'calls');
check('uses CDRDBNAME / CDRDBTABLENAME',
	$g->alters === array('SHOW INDEX FROM `mycdr`.`calls`', 'ALTER TABLE `mycdr`.`calls` ADD INDEX `dstchannel` (`dstchannel`)'), implode(' / ', $g->alters));

// MariaDB real (opcional)
$dsn = getenv('TLANIA_TEST_MYSQL_DSN');
if ($dsn) {
	class PdoDB {
		public $pdo;
		function __construct($pdo) { $this->pdo = $pdo; }
		function query($sql) {
			try { $this->pdo->exec($sql); return DB_OK; } catch (PDOException $e) { return new DB_Error($e->getMessage()); }
		}
		function getAll($sql, $mode = DB_FETCHMODE_ORDERED) {
			try { return $this->pdo->query($sql)->fetchAll($mode === DB_FETCHMODE_ASSOC ? PDO::FETCH_ASSOC : PDO::FETCH_NUM); } catch (PDOException $e) { return new DB_Error($e->getMessage()); }
		}
	}
	$pdo = new PDO($dsn, getenv('TLANIA_TEST_MYSQL_USER') ?: null, getenv('TLANIA_TEST_MYSQL_PASS') ?: null,
		array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION));
	$dbname = $pdo->query('SELECT DATABASE()')->fetchColumn();
	$count = function ($table) use ($pdo, $dbname) {
		return (int)$pdo->query("SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = '$dbname'"
			." AND TABLE_NAME = '$table' AND COLUMN_NAME = 'dstchannel' AND SEQ_IN_INDEX = 1")->fetchColumn();
	};
	$pdo->exec('DROP TABLE IF EXISTS cdr');
	$pdo->exec($sql_file);
	check('live: new table from cdr_mysql_table.sql has one dstchannel index', $count('cdr') === 1);
	run_block(new PdoDB($pdo), $dbname, 'cdr');
	check('live: install.php on the new table adds nothing', $count('cdr') === 1);
	$pdo->exec('ALTER TABLE cdr DROP INDEX dstchannel');
	$pdo->exec("INSERT INTO cdr (calldate, dstchannel) VALUES (NOW(), 'Local/100@from-internal-0001;2')");
	run_block(new PdoDB($pdo), $dbname, 'cdr');
	check('live: install.php adds the index to an existing table without it', $count('cdr') === 1);
	run_block(new PdoDB($pdo), $dbname, 'cdr');
	check('live: second install.php run is a no-op', $count('cdr') === 1);
	check('live: rows kept', (int)$pdo->query('SELECT COUNT(*) FROM cdr')->fetchColumn() === 1);
	$pdo->exec('DROP TABLE cdr');
} else {
	echo "SKIP: live MariaDB checks (TLANIA_TEST_MYSQL_DSN not set)\n";
}

echo $failures ? "$failures FAILED\n" : "ALL PASS\n";
exit($failures ? 1 : 0);
