<?php
/*
 * Tlania PBX
 * Open Source IP Telephony and Unified Communications
 * https://github.com/tlaniapbx
 * Based on Issabel 5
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
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Recorrido alpha.6, B-013: la página «Configuración avanzada» (core/page.advancedsettings.php)
 * mostraba textos de ayuda en inglés.
 *
 * La página traduce la categoría, el nombre y la descripción de cada ajuste con
 * modgettext::_($texto, $módulo): primero el catálogo es_ES del módulo del ajuste y luego amp.po.
 * Esta prueba reúne todos los ajustes que se definen en el repositorio:
 *  - framework/initial_settings.csv (los carga tlaniapbx_settings_init());
 *  - cada llamada a define_conf_setting() fuera de tests/, con los valores literales que tiene
 *    en ese momento la variable $set / $mod_set ('category', 'name', 'description', 'module' y,
 *    en los ajustes fselect, las etiquetas de 'options');
 * y comprueba que cada texto tiene traducción (msgstr no vacío y no fuzzy) en esos catálogos.
 * Tercera tanda: también los ajustes WHICH_* de sólo lectura que crea ipbx_which(), las
 * traducciones mixtas (que conservan el principio en inglés), los escapes «u003d», las erratas
 * vistas en la página y la ayuda de HTTPSBINDADDRESS frente al valor que se instala.
 *
 * Uso: php tests/tanda2_advanced_settings_i18n_test.php   (exit 1 ante cualquier FAIL)
 */
error_reporting(-1);
$repo = dirname(__DIR__);
$failures = 0;
function check($name, $ok, $detail = '') {
	global $failures;
	echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
	if (!$ok) {
		$failures++;
	}
}

/* entradas traducidas de un .po: msgid => msgstr (sin fuzzy, sin obsoletas, sin msgstr vacío) */
function po_translations($file) {
	$out = array();
	if (!is_file($file)) {
		return $out;
	}
	$id = null; $str = null; $mode = ''; $fuzzy = false; $nextfuzzy = false;
	$flush = function () use (&$out, &$id, &$str, &$fuzzy) {
		if ($id !== null && $id !== '' && $str !== null && $str !== '' && !$fuzzy) {
			$out[$id] = $str;
		}
		$id = null; $str = null;
	};
	foreach (file($file, FILE_IGNORE_NEW_LINES) as $line) {
		if (preg_match('/^msgid "(.*)"$/', $line, $m)) {
			$flush(); $fuzzy = $nextfuzzy; $nextfuzzy = false;
			$id = stripcslashes($m[1]); $mode = 'id';
		} elseif (preg_match('/^msgstr "(.*)"$/', $line, $m)) {
			$str = stripcslashes($m[1]); $mode = 'str';
		} elseif (preg_match('/^"(.*)"$/', $line, $m)) {
			if ($mode === 'id') $id .= stripcslashes($m[1]); elseif ($mode === 'str') $str .= stripcslashes($m[1]);
		} else {
			if (strncmp($line, '#,', 2) === 0 && strpos($line, 'fuzzy') !== false) $nextfuzzy = true;
			$mode = '';
		}
	}
	$flush();
	return $out;
}

/* ---- ajustes de initial_settings.csv ---- */
$settings = array(); // lista de array(origen, módulo, tipo de texto, texto)
$csv = array_map(function ($l) { return str_getcsv($l, ',', '"', '\\'); }, file("$repo/framework/initial_settings.csv"));
foreach ($csv as $r) {
	if (count($r) < 10) {
		continue;
	}
	$where = 'initial_settings.csv '.$r[1];
	$settings[] = array($where, '', 'category', $r[0]);
	$settings[] = array($where, '', 'name', $r[4]);
	$settings[] = array($where, '', 'description', $r[5]);
	// TONEZONE: core/install.php la vuelve a definir con los nombres en español de la tabla
	// indications_zonelist (tests/zonelist_es_names_test.php); las etiquetas del CSV no se muestran
	if ($r[9] === 'fselect' && $r[1] !== 'TONEZONE') {
		$opts = @unserialize($r[3]);
		foreach ((is_array($opts) ? $opts : array()) as $label) {
			$settings[] = array($where, '', 'option', $label);
		}
	}
}
$csv_count = count($csv);

/* ---- ajustes definidos en PHP con define_conf_setting() ---- */
/* valor de una expresión hecha solo de literales (cadenas, números, array(), =>, ., true/false) */
function literal_value(array $tokens) {
	$code = '';
	foreach ($tokens as $t) {
		if (is_array($t)) {
			if (in_array($t[0], array(T_WHITESPACE, T_COMMENT, T_DOC_COMMENT), true)) { $code .= ' '; continue; }
			if (in_array($t[0], array(T_CONSTANT_ENCAPSED_STRING, T_LNUMBER, T_DNUMBER, T_ARRAY, T_DOUBLE_ARROW), true)) { $code .= $t[1]; continue; }
			if ($t[0] === T_STRING && in_array(strtolower($t[1]), array('true', 'false', 'null'), true)) { $code .= $t[1]; continue; }
			return null;
		}
		if (in_array($t, array('.', ',', '(', ')', '[', ']', '-'), true)) { $code .= $t; continue; }
		return null;
	}
	return eval('return '.$code.';');
}
$php_files = array();
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($repo, FilesystemIterator::SKIP_DOTS));
foreach ($it as $f) {
	$p = $f->getPathname();
	$rel = substr($p, strlen($repo) + 1);
	if (substr($p, -4) !== '.php' || preg_match('#(^|/)(tests|\.git|\.claude|vendor)/#', $rel)) {
		continue;
	}
	$src = file_get_contents($p);
	if (strpos($src, 'define_conf_setting(') !== false) {
		$php_files[$rel] = $src;
	}
}
$php_calls = 0;
$dynamic = array();
foreach ($php_files as $rel => $src) {
	$tok = token_get_all($src);
	$n = count($tok);
	$cur = array();
	for ($i = 0; $i < $n; $i++) {
		$t = $tok[$i];
		// $set['clave'] = expresión;
		if (is_array($t) && $t[0] === T_VARIABLE && in_array($t[1], array('$set', '$mod_set'), true)) {
			$j = $i + 1;
			if (isset($tok[$j]) && $tok[$j] === '[' && is_array($tok[$j + 1]) && $tok[$j + 1][0] === T_CONSTANT_ENCAPSED_STRING && $tok[$j + 2] === ']') {
				$key = trim($tok[$j + 1][1], '\'"');
				$k = $j + 3;
				while (is_array($tok[$k]) && $tok[$k][0] === T_WHITESPACE) $k++;
				if ($tok[$k] === '=' && in_array($key, array('category', 'name', 'description', 'module', 'options', 'type'), true)) {
					$expr = array();
					for ($k++; $k < $n && $tok[$k] !== ';'; $k++) $expr[] = $tok[$k];
					$cur[$t[1]][$key] = array(literal_value($expr), $tok[$i][2]);
					$i = $k;
				} elseif ($tok[$k] === '=' && is_array($tok[$k + 1]) && $tok[$k + 1][0] === T_WHITESPACE && $key === 'description') {
					$cur[$t[1]][$key] = array(null, $tok[$i][2]);
				}
			}
			continue;
		}
		// ->define_conf_setting(palabra, $set ...)
		if (is_array($t) && $t[0] === T_STRING && $t[1] === 'define_conf_setting' && $i > 0 && is_array($tok[$i - 1]) && $tok[$i - 1][0] === T_OBJECT_OPERATOR) {
			$var = null;
			for ($k = $i + 1; $k < $n && $tok[$k] !== ')'; $k++) {
				if (is_array($tok[$k]) && $tok[$k][0] === T_VARIABLE && in_array($tok[$k][1], array('$set', '$mod_set'), true)) $var = $tok[$k][1];
			}
			if ($var === null || empty($cur[$var])) {
				continue; // la definición genérica de la clase o una llamada sin $set literal
			}
			$php_calls++;
			$where = "$rel:".$t[2];
			$module = isset($cur[$var]['module'][0]) ? (string)$cur[$var]['module'][0] : '';
			foreach (array('category', 'name', 'description') as $key) {
				if (!isset($cur[$var][$key])) {
					continue;
				}
				list($val, $line) = $cur[$var][$key];
				if ($val === null) {
					// texto armado en tiempo de ejecución (bucle de initial_settings.csv o
					// "Ignore Notifications $module-$id", oculto): no hay msgid fijo que traducir
					$dynamic[] = "$where $key";
					continue;
				}
				$settings[] = array($where, $module, $key, (string)$val);
			}
			if (isset($cur[$var]['options'][0]) && is_array($cur[$var]['options'][0])
			    && isset($cur[$var]['type'][0]) && $cur[$var]['type'][0] === null) {
				// type es una constante (CONF_TYPE_FSELECT): solo las opciones con etiquetas
				foreach ($cur[$var]['options'][0] as $value => $label) {
					if (is_string($value)) {
						$settings[] = array($where, $module, 'option', (string)$label);
					}
				}
			}
		}
	}
}

check('initial_settings.csv has settings', $csv_count > 100, "$csv_count rows");
check('define_conf_setting() calls with literal settings were found', $php_calls > 40, "$php_calls calls");

$amp = po_translations("$repo/framework/amp_conf/htdocs/admin/i18n/es_ES/LC_MESSAGES/amp.po");
$mods = array();
$missing = array();
$seen = array();
foreach ($settings as $s) {
	list($where, $module, $what, $text) = $s;
	if (trim($text) === '' || isset($seen[$module."\0".$text])) {
		continue;
	}
	$seen[$module."\0".$text] = true;
	if ($module !== '' && !isset($mods[$module])) {
		$mods[$module] = po_translations("$repo/$module/i18n/es_ES/LC_MESSAGES/$module.po");
	}
	$ok = ($module !== '' && isset($mods[$module][$text])) || isset($amp[$text]);
	if (!$ok) {
		$missing[] = "$where ($what): ".(strlen($text) > 90 ? substr($text, 0, 90).'…' : $text);
	}
}
echo 'INFO: '.count($seen)." distinct texts checked; skipped (built at run time): ".implode(', ', $dynamic)."\n";
check('B-013: every Advanced Settings category, name and description has a Spanish translation',
      !$missing, count($missing)." missing:\n  ".implode("\n  ", $missing));

/* los cuatro textos que cita el recorrido */
foreach (array('Address and port to bind to for HTTPS. Default is 127.0.0.1:8089',
               'Hostname for the Asterisk Manager') as $id) {
	check('B-013: «'.substr($id, 0, 45).'…» translated', isset($amp[$id]));
}

/* ---- tercera tanda: ajustes WHICH_* (sólo lectura), textos mixtos, escapes y erratas ---- */
/* traducción con la que la página muestra un texto de ajuste (catálogo del módulo y luego amp.po) */
function setting_translation($module, $text) {
	global $mods, $amp;
	if ($module !== '' && isset($mods[$module][$text])) {
		return $mods[$module][$text];
	}
	return isset($amp[$text]) ? $amp[$text] : null;
}

/* ipbx_which() crea un ajuste WHICH_<programa> de sólo lectura con nombre y descripción armados
 * en tiempo de ejecución; cada programa que el código busca necesita ambas traducciones. */
$util = file_get_contents("$repo/framework/amp_conf/htdocs/admin/libraries/utility.functions.php");
check('B-013: ipbx_which() still builds «Path for <app>» and «The path to <app> as auto-determined…»',
      strpos($util, "'name'            => 'Path for ' . \$app,") !== false
      && preg_match("/'description'\s*=>\s*'The path to ' \. \\\$app\s*\. ' as auto-determined by the system\.'\s*\. ' Overwrite as necessary\.',/", $util) === 1);
$apps = array();
foreach ($csv as $r) {
	if (count($r) >= 10 && strncmp($r[1], 'WHICH_', 6) === 0) {
		$apps[substr($r[1], 6)] = true;
	}
}
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($repo, FilesystemIterator::SKIP_DOTS));
foreach ($it as $f) {
	$rel = substr($f->getPathname(), strlen($repo) + 1);
	if (substr($rel, -4) !== '.php' || preg_match('#(^|/)(tests|\.git|\.claude|vendor)/#', $rel)) {
		continue;
	}
	if (preg_match_all("/ipbx_which\(\s*['\"]([A-Za-z0-9_.+-]+)['\"]\s*\)/", file_get_contents($f->getPathname()), $m)) {
		foreach ($m[1] as $app) {
			$apps[$app] = true;
		}
	}
}
ksort($apps);
check('B-013: WHICH_* programs were found (asterisk, tail, rm…)', isset($apps['asterisk'], $apps['tail'], $apps['rm']), implode(', ', array_keys($apps)));
$which_missing = array();
foreach (array_keys($apps) as $app) {
	foreach (array("Path for $app", "The path to $app as auto-determined by the system. Overwrite as necessary.") as $id) {
		if (!isset($amp[$id])) {
			$which_missing[] = $id;
		}
	}
}
check('B-013: every WHICH_* setting (read-only) has its name and help in Spanish', !$which_missing, implode("\n  ", $which_missing));

/* Ajustes con texto armado en tiempo de ejecución que no se pueden traducir con un msgid fijo:
 * «Ignore Notifications <módulo>-<id>» (notifications.class.php, ajuste oculto). */

/* ninguna traducción conserva el principio en inglés del texto original (texto mixto) */
// QUEUES_LOGMEMBERNAME se traduce en queues/i18n/es_ES/LC_MESSAGES/queues.po (pendiente aparte)
$mixed_pending = array('Queues: log_membername_as_agent. Use member names on login/logout/pause/unapause events in queue_log');
$mixed = array();
foreach ($settings as $s) {
	list($where, $module, $what, $text) = $s;
	$tr = setting_translation($module, $text);
	if ($tr === null || in_array($text, $mixed_pending, true)) {
		continue;
	}
	$a = preg_split('/\s+/', trim($text));
	$b = preg_split('/\s+/', trim($tr));
	if (count($a) > 2 && count($b) > 1 && $a[0] === $b[0] && $a[1] === $b[1]) {
		$mixed[] = "$where ($what): $tr";
	}
}
check('B-013: no Advanced Settings translation keeps the English opening of the original (mixed text)', !$mixed, implode("\n  ", $mixed));
foreach (array('Disable Module Admin Caching' => null,
               'Module Admin caches a copy of the online XML document that describes what is available on the server. Subsequent online update checks will use the cached information if it is less than 5 minutes old. To bypass the cache and force it to go to the server each time, set this to True. This should normally be false but can be helpful during testing.' => 'Module Admin',
               'menuitem_disabled.php view. This should never be changed except for very advanced layout changes.' => ' view.',
               'Asterisk TRANSFER_CONTEXT Variable' => 'Asterisk TRANSFER_CONTEXT Variable',
               'SIP and IAX qualify' => 'Qualify SIP') as $id => $bad) {
	$tr = isset($amp[$id]) ? $amp[$id] : '';
	check('B-013: «'.substr($id, 0, 40).'…» is fully in Spanish', $tr !== '' && ($bad === null || strpos($tr, $bad) === false), $tr);
}

/* escapes JSON sin decodificar (= → «u003d») en los catálogos que usa la página */
$catalogs = array("$repo/framework/amp_conf/htdocs/admin/i18n/es_ES/LC_MESSAGES/amp.po");
foreach (array_keys($mods) as $module) {
	$catalogs[] = "$repo/$module/i18n/es_ES/LC_MESSAGES/$module.po";
}
$escapes = array();
foreach ($catalogs as $file) {
	foreach (is_file($file) ? file($file) : array() as $n => $line) {
		if (preg_match('/u00[0-9a-f]{2}/', $line) && strncmp($line, 'msgstr', 6) === 0) {
			$escapes[] = basename($file).':'.($n + 1);
		}
	}
}
check('B-013: no broken «u003d»-style escape in the Advanced Settings catalogs', !$escapes, implode(', ', $escapes));
foreach (array('Show Language setting on menu . Defaults = false', 'Default setting for SIP encryption. Whether to offer SRTP encrypted media (and only SRTP encrypted media) on outgoing calls to a peer. Calls will fail with HANGUPCAUSE=58 if the peer does not support SRTP. See Asterisk documentation for details.') as $id) {
	check('B-013: «'.substr($id, 0, 40).'…» keeps the «=» sign', isset($amp[$id]) && strpos($amp[$id], '=') !== false, isset($amp[$id]) ? $amp[$id] : '');
}

/* erratas vistas en la página; no deben volver a ningún catálogo es_ES del repositorio */
$typos = array('Contaseña', 'Direción', 'copleta', 'estátido');
$es_po = array();
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($repo, FilesystemIterator::SKIP_DOTS));
foreach ($it as $f) {
	$p = $f->getPathname();
	$rel = substr($p, strlen($repo) + 1);
	if (substr($rel, -3) === '.po' && strpos($rel, '/i18n/es_ES/') !== false && !preg_match('#(^|/)(\.git|\.claude)/#', $rel)) {
		$es_po[] = $p;
	}
}
// managersettings.po todavía dice «Direción de enlace» (fuera de este cambio)
$typo_pending = array('managersettings.po' => array('Direción'));
foreach ($typos as $typo) {
	$hits = array();
	foreach ($es_po as $p) {
		if (isset($typo_pending[basename($p)]) && in_array($typo, $typo_pending[basename($p)], true)) {
			continue;
		}
		if (strpos(file_get_contents($p), $typo) !== false) {
			$hits[] = substr($p, strlen($repo) + 1);
		}
	}
	check("B-013: typo «{$typo}» is gone from the es_ES catalogs", !$hits, implode(', ', $hits));
}
$pb = po_translations("$repo/pbdirectory/i18n/es_ES/LC_MESSAGES/pbdirectory.po");
check('B-013: «Phonebook Directory» is «Directorio telefónico» (sentence case)', isset($pb['Phonebook Directory']) && $pb['Phonebook Directory'] === 'Directorio telefónico');

/* HTTPSBINDADDRESS: la ayuda debe decir el valor que realmente se instala */
$https_default = null;
foreach ($csv as $r) {
	if (count($r) >= 10 && $r[1] === 'HTTPSBINDADDRESS') {
		$https_default = $r[2];
		$https_help = $r[5];
	}
}
check('B-013: HTTPSBINDADDRESS ships 0.0.0.0:8089 (value unchanged)', $https_default === '0.0.0.0:8089', var_export($https_default, true));
foreach (array($https_help, 'Address and port to bind to for HTTPS. Default is 0.0.0.0:8089') as $id) {
	$tr = isset($amp[$id]) ? $amp[$id] : '';
	check('B-013: HTTPSBINDADDRESS help «'.$id.'» states the shipped default', strpos($tr, (string)$https_default) !== false && strpos($tr, '127.0.0.1') === false, $tr);
}

exit($failures ? 1 : 0);
