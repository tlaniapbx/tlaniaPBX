<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Columnas de la importación (tts-piper S6, T6): install.php agrega legacy_tts_id y legacy_repoint a una tabla
 * ttsprompts creada sin ellas, conserva las filas, puede correr dos veces, y nunca importa nada por sí solo. Sin
 * la tabla del módulo anterior, la lista de mensajes viejos es null y la página no ofrece la importación.
 *
 * Uso: php tests/ttsprompts_import_schema_test.php   (termina con código 1 si hay algún FAIL; necesita pdo_sqlite)
 */
require __DIR__.'/lib/ttsprompts_fixture.php';
$repo = dirname(__DIR__);
$dir = ttsp_workdir();
$amp_conf = ttsp_amp_conf($dir);
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db = new PdoDB($pdo);
$pdo->exec("CREATE TABLE recordings (id integer NOT NULL PRIMARY KEY AUTOINCREMENT, displayname VARCHAR(50),
	filename BLOB, description VARCHAR(254), fcode TINYINT(1) DEFAULT 0, fcode_pass VARCHAR(20) NULL)");
// la tabla como la creaba la versión anterior de install.php
$pdo->exec("CREATE TABLE ttsprompts (id INTEGER NOT NULL PRIMARY KEY AUTOINCREMENT, description VARCHAR(100) NOT NULL DEFAULT '',
	engine VARCHAR(30) NOT NULL DEFAULT 'piper', voice VARCHAR(100) NOT NULL DEFAULT '', prompt_text TEXT NOT NULL,
	cache_key CHAR(64) NOT NULL DEFAULT '', recording_id INTEGER NOT NULL DEFAULT 0, post_dest VARCHAR(255) NOT NULL DEFAULT '')");
$pdo->exec("INSERT INTO ttsprompts (description, engine, voice, prompt_text, cache_key, recording_id, post_dest) VALUES ('Uno', 'piper', 'v', 'texto', 'k', 7, 'app-blackhole,hangup,1')");
$row = $pdo->query('SELECT * FROM ttsprompts')->fetch(PDO::FETCH_ASSOC);

function columns($pdo) { return array_column($pdo->query('PRAGMA table_info(ttsprompts)')->fetchAll(PDO::FETCH_ASSOC), 'name'); }
function run_install() { global $db, $amp_conf, $repo; include $repo.'/ttsprompts/install.php'; }

try {
	run_install();
	$ok = true;
} catch (Throwable $e) {
	$ok = $e->getMessage();
}
check('install upgrades a table without the new columns', $ok === true, (string)$ok);
check('the new columns exist', in_array('legacy_tts_id', columns($pdo), true) && in_array('legacy_repoint', columns($pdo), true), implode(',', columns($pdo)));
try {
	run_install();
	$ok = true;
} catch (Throwable $e) {
	$ok = $e->getMessage();
}
check('install can run twice', $ok === true, (string)$ok);
$after = $pdo->query('SELECT * FROM ttsprompts')->fetch(PDO::FETCH_ASSOC);
check('the existing row keeps its data', array_intersect_key($after, $row) === $row && $after['legacy_tts_id'] === null && $after['legacy_repoint'] === null, json_encode($after));
check('the columns are added once', count(array_keys(columns($pdo), 'legacy_tts_id')) === 1);

// una instalación nueva tiene las columnas desde el principio
$pdo2 = new PDO('sqlite::memory:');
$pdo2->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db = new PdoDB($pdo2);
run_install();
run_install();
check('a fresh install has the new columns', in_array('legacy_tts_id', columns($pdo2), true) && in_array('legacy_repoint', columns($pdo2), true));

// con el módulo anterior instalado, install no importa nada
ttsp_legacy_tables($pdo2, array(array('Viejo', 'flite', 'Hola.', 'app-blackhole,hangup,1')));
run_install();
check('install never imports legacy messages', (int)$pdo2->query('SELECT COUNT(*) FROM ttsprompts')->fetchColumn() === 0);

// sin la tabla del módulo anterior
$db = new PdoDB($pdo);
$active_modules = array('recordings' => array('type' => 'setup'), 'ttsprompts' => array('type' => 'setup'));
require $repo.'/recordings/functions.inc.php';
require $repo.'/ttsprompts/functions.inc.php';
check('without the legacy table the legacy list is null', ttsprompts_legacy_list() === null);
check('without the legacy table nothing is imported', ttsprompts_imported_map() === array());
$type = 'setup'; $display = 'ttsprompts'; $extdisplay = '';
function drawListMenu($r) {}
function drawselects($goto, $i) { return ''; }
function form_action_bar($x) { return ''; }
function js_display_confirmation_toasts() { return ''; }
$_POST = $_REQUEST = array();
ob_start();
include $repo.'/ttsprompts/page.ttsprompts.php';
$html = ob_get_clean();
check('without the legacy table the page does not offer the import', strpos($html, 'view=import') === false && strpos($html, 'Import messages from the previous module') === false);
$_REQUEST = array('view' => 'import');
ob_start();
include $repo.'/ttsprompts/page.ttsprompts.php';
$html = ob_get_clean();
check('the import view without legacy messages says so', strpos($html, 'There are no messages from the previous module.') !== false && strpos($html, 'legacy_ids') === false);

finish();
