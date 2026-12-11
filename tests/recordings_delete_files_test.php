<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Grabaciones del sistema, validación beta.1 (PY-1):
 *  - al eliminar una grabación su archivo seguía en /var/lib/asterisk/sounds/custom/;
 *  - los botones de cada archivo («Eliminar», «Mover arriba», «Mover abajo») llevaban el valor en inglés.
 *
 * La prueba ejecuta el recordings_delete_with_files() real sobre un directorio de sonidos temporal y comprueba:
 *  - se borra del disco el archivo que el módulo escribió en custom/ (subido o grabado), en todos sus formatos;
 *  - no se borra si otra grabación lo usa (sola o dentro de una compuesta);
 *  - no se borran sonidos del sistema ni archivos de subcarpetas de custom/ (los escribe otro módulo, p. ej. tts);
 *  - no se borran los custom/ttsp-* del módulo ttsprompts, y recordings_del(), que ttsprompts llama,
 *    sigue sin tocar el disco (comportamiento previo);
 *  - la fila y el código de función se siguen borrando (comportamiento previo);
 *  - los botones de cada archivo pasan su texto por la traducción;
 *  - el aviso al eliminar dice lo que ocurre ahora y está traducido en es_ES.
 *
 * Uso: php tests/recordings_delete_files_test.php   (termina con 1 ante cualquier FAIL)
 */
error_reporting(E_ALL);
$repo = dirname(__DIR__);
$fails = 0;
function check($name, $ok, $detail = '') { global $fails; echo ($ok ? 'PASS' : 'FAIL').": $name".($ok || $detail === '' ? '' : " -- $detail")."\n"; if (!$ok) $fails++; }

/* --- entorno mínimo para cargar recordings/functions.inc.php --- */
define('TLANIAPBX_IS_AUTH', true);
define('DB_FETCHMODE_ASSOC', 2);
$tmp = sys_get_temp_dir().'/rec_del_'.getmypid();
mkdir("$tmp/sounds/custom/tts", 0700, true);
mkdir("$tmp/sounds/es", 0700, true);
register_shutdown_function(function () use ($tmp) { exec('rm -rf '.escapeshellarg($tmp)); });
$asterisk_conf = array('astdatadir' => $tmp);
$amp_conf = array('ASTSPOOLDIR' => "$tmp/spool");

$rows = array();          // id => filename
$deleted_fc = array();
class DB { static function IsError($r) { return false; } }
class FakeDb {
	function getRow($q) { global $rows; return preg_match("/where id='(\d+)'/i", $q, $m) && isset($rows[$m[1]]) ? array('id' => $m[1], 'filename' => $rows[$m[1]]) : null; }
	function escapeSimple($s) { return addslashes($s); }
}
$db = new FakeDb();
/* como sql() del framework: tipo de consulta y modo llegan a PEAR (solo se admite lo que el módulo usa) */
function sql($q, $mode = 'query', $fetchmode = null) {
	global $rows;
	if (preg_match("/^DELETE FROM recordings WHERE id = '(\d+)'/", $q, $m)) { unset($rows[$m[1]]); return true; }
	if (preg_match('/^SELECT filename FROM recordings$/', $q) && $mode === 'getAll' && $fetchmode === DB_FETCHMODE_ASSOC) {
		return array_map(function ($f) { return array('filename' => $f); }, array_values($rows));
	}
	throw new Exception("unexpected SQL: $q ($mode)");
}
class featurecode {
	private $f;
	function __construct($m, $f) { $this->f = $f; }
	function delete() { global $deleted_fc; $deleted_fc[] = $this->f; }
}
require "$repo/recordings/functions.inc.php";

$snd = "$tmp/sounds/";
function put($f) { global $snd; file_put_contents($snd.$f, 'x'); }
function has($f) { global $snd; return file_exists($snd.$f); }

/* el archivo propio, en dos formatos */
put('custom/RY-uno.wav'); put('custom/RY-uno.gsm');
$rows = array(1 => 'install done', 2 => 'custom/RY-uno');
recordings_delete_with_files(2);
check('deleting a recording removes its own file from custom/ (every format)', !has('custom/RY-uno.wav') && !has('custom/RY-uno.gsm'));
check('the recording row is deleted (previous behaviour)', !isset($rows[2]));
check('its feature code is deleted (previous behaviour)', in_array('edit-recording-2', $deleted_fc, true));

/* el mismo archivo usado por otra grabación, sola o compuesta */
put('custom/RY-com.wav');
$rows = array(3 => 'custom/RY-com', 4 => 'custom/RY-com');
recordings_delete_with_files(3);
check('a file another recording uses is kept', has('custom/RY-com.wav'));
$rows = array(5 => 'custom/RY-com', 6 => 'beep&custom/RY-com');
recordings_delete_with_files(5);
check('a file a compound recording uses is kept', has('custom/RY-com.wav'));
recordings_delete_with_files(6);
check('the file goes away with the last recording that uses it', !has('custom/RY-com.wav'));

/* sonidos del sistema y subcarpetas de custom/ */
put('es/beep.gsm'); put('custom/tts/abc.wav');
$rows = array(7 => 'es/beep', 8 => 'custom/tts/abc', 9 => 'beep');
recordings_delete_with_files(7); recordings_delete_with_files(8); recordings_delete_with_files(9);
check('a system sound is never deleted', has('es/beep.gsm'));
check('a file in a subfolder of custom/ (written by another module) is kept', has('custom/tts/abc.wav'));

/* grabación compuesta de archivos propios */
put('custom/RY-a.wav'); put('custom/RY-b.wav');
$rows = array(10 => 'custom/RY-a&custom/RY-b');
recordings_delete_with_files(10);
check('a compound recording removes each own file nobody else uses', !has('custom/RY-a.wav') && !has('custom/RY-b.wav'));

/* archivos de ttsprompts: ni la baja de la página ni recordings_del() (que ttsprompts usa) los borran */
put('custom/ttsp-0123456789abcdef.wav'); put('custom/RY-api.wav');
$rows = array(12 => 'custom/ttsp-0123456789abcdef');
recordings_delete_with_files(12);
check('a ttsprompts audio file (custom/ttsp-<hex>) is never deleted', has('custom/ttsp-0123456789abcdef.wav'));
$rows = array(13 => 'custom/RY-api');
recordings_del(13);
check('recordings_del() (called by ttsprompts) still leaves the disk alone (previous behaviour)', !isset($rows[13]) && has('custom/RY-api.wav'));
check('the delete action of the page deletes the files too',
	preg_match('/case "delete":\s*recordings_delete_with_files\(\$id\);/', file_get_contents("$repo/recordings/page.recordings.php")) === 1);

/* nombres que podrían salir del directorio de sonidos */
file_put_contents("$tmp/secret.wav", 'x');
$rows = array(11 => 'custom/../../secret');
recordings_delete_with_files(11);
check('a stored name with traversal never deletes outside custom/', file_exists("$tmp/secret.wav"));

/* --- página: botones por archivo y aviso al eliminar --- */
$page = file_get_contents("$repo/recordings/page.recordings.php");
check('the per-file buttons do not carry an untranslated English value',
	preg_match("/value='(Delete|Move Up|Move Down)'/", $page) === 0);
foreach (array('Delete', 'Move Up', 'Move Down') as $t) {
	check("the per-file «{$t}» button value goes through the translation",
		strpos($page, "value='\".__('$t').\"'") !== false);
}
$newWarn = 'The sound file is also deleted from the server, unless another recording uses it or it is a system sound.';
check('the delete confirmation no longer says the file is kept', preg_match('/\$warn_msg\s*=\s*__\("Note, does not delete file from computer"\)/', $page) === 0);
check('the delete confirmation says what happens to the file', strpos($page, '$warn_msg = __("'.$newWarn.'");') !== false);
$po = file_get_contents("$repo/recordings/i18n/es_ES/LC_MESSAGES/recordings.po");
$es = '';
if (preg_match('/^msgid "'.preg_quote($newWarn, '/').'"\nmsgstr ((?:"[^\n]*"\n?)+)/m', $po, $m)) {
	preg_match_all('/"([^\n]*)"/', $m[1], $parts);
	$es = implode('', $parts[1]);
}
check('the new confirmation is translated in es_ES', $es !== '' && $es !== $newWarn, $es);

echo $fails === 0 ? "RESULT: all passed\n" : "RESULT: $fails failed\n";
exit($fails === 0 ? 0 : 1);
