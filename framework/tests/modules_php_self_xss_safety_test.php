<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Prueba de regresión de XSS reflejado por $_SERVER['PHP_SELF'] en los módulos
 * (continuación de la falla PBZ-027, que se corrigió en Grabaciones).
 *
 * PHP_SELF incluye la ruta adicional (PATH_INFO) que escribe el navegador:
 * /admin/config.php/"><script>...</script>?display=queues llega a PHP_SELF tal cual.
 * Varios módulos lo imprimían sin escapar en el action de formularios, en enlaces
 * (algunos con el atributo sin comillas) y dentro de cadenas de JavaScript.
 *
 * Cada punto se renderiza de verdad: se toma del archivo del módulo la línea que lo
 * imprime (o la que arma el enlace y la que lo imprime), se ejecuta con variables de
 * ejemplo y un PHP_SELF hostil, y se analiza el HTML resultante: el valor hostil debe
 * quedar completo dentro de su atributo o de su cadena de JavaScript. Con el PHP_SELF
 * normal (/admin/config.php) la salida debe ser la misma de antes.
 *
 * Uso: php -d error_reporting=-1 framework/tests/modules_php_self_xss_safety_test.php
 * Imprime una línea PASS/FAIL por cada aserción; termina con código 1 si alguna aserción falla.
 */

error_reporting(E_ALL);
$failures = 0;
function check($name, $ok, $detail = '') {
	global $failures;
	echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
	if (!$ok) {
		$failures++;
	}
}

function __($s) { return $s; }

$root = realpath(__DIR__.'/../..');
$plain = '/admin/config.php';
/* Comillas dobles y simples, cierre de etiqueta y espacio (para atributos sin comillas). */
$hostile = '/admin/config.php/"\'><script>alert(1)</script> onmouseover=alert(3) x=';

/* Variables que las líneas de los módulos esperan encontrar. */
$sample_vars = array(
	'module_page' => 'dashboard',
	'device_item' => array('id' => '101'),
	'did' => array('extension' => '5551234', 'cidnum' => ''),
	'deviceInfo' => array('user' => '101'),
	'did_dest' => array('from-did-direct', '101', '1'),
	'display' => 'trunks',
	'query' => 'display=customcontexts&extdisplay=ctx',
	'timecondition_id' => '3',
	'viewing_itemid' => '101',
	'extdisplay' => '101',
	'dispnum' => 'findmefollow',
	'result' => array('grpnum' => '600'),
	'link' => array('url_query' => 'display=timegroups&extdisplay=2'),
	'thisItem' => array('time' => '2'),
	'tabindex' => 0,
	'label' => 'L',
	'tlabel' => 'Goto Current Time Group',
	'trunk' => null,
);

/*
 * Cada punto: archivo, pasos y qué revisar.
 * Paso: array(modo, ancla). El ancla es una subcadena (o una expresión regular si
 * empieza con '/') que debe aparecer en exactamente una línea del archivo.
 *   php  -> la línea es una sentencia PHP
 *   tpl  -> la línea es HTML con <?php ... ?>
 *   str  -> la línea es parte de una cadena PHP entre comillas dobles
 *   code -> código propio de la prueba (por ejemplo, imprimir como gui_link)
 * kind: 'attr' (atributo HTML attr de la etiqueta tag) o 'js' (cadena de JavaScript).
 * plain: salida esperada con PHP_SELF normal (attr) o URL resultante (js).
 */
$gui_link = 'echo "<a class=\'button is-rounded is-small\' href=\"$%s\" id=\"x\">L</a>";';
$spots = array(
	'queues form' => array('file' => 'queues/page.queues.php', 'kind' => 'attr', 'tag' => 'form', 'attr' => 'action',
		'steps' => array(array('tpl', 'name="editQ" action=')),
		'plain' => '    <form class="popover-form" id="mainform" autocomplete="off" name="editQ" action="/admin/config.php" method="post" onsubmit="return checkQ(editQ);">'),
	'customerdb form' => array('file' => 'customerdb/page.customerdb.php', 'kind' => 'attr', 'tag' => 'form', 'attr' => 'action',
		'steps' => array(array('php', 'echo "<form name=\"addNew\" action=')),
		'plain' => '<form name="addNew" action="/admin/config.php" method="post" onsubmit="return addNew_onsubmit();">'),
	'inventorydb form' => array('file' => 'inventorydb/page.inventorydb.php', 'kind' => 'attr', 'tag' => 'form', 'attr' => 'action',
		'steps' => array(array('php', 'echo "<form name=\"addNew\" action=')),
		'plain' => '<form name="addNew" action="/admin/config.php" method="post" onsubmit="return addNew_onsubmit();">'),
	'restart form' => array('file' => 'restart/page.restart.php', 'kind' => 'attr', 'tag' => 'form', 'attr' => 'action',
		'steps' => array(array('php', "<form name='restart' action=")),
		'plain' => "<form name='restart' action='/admin/config.php' method='post'>\n"),
	'printextensions form' => array('file' => 'printextensions/page.printextensions.php', 'kind' => 'attr', 'tag' => 'form', 'attr' => 'action',
		'steps' => array(array('php', '<form name="print" action='), array('code', 'echo $rnav_txt;')),
		'plain' => '<div class="rnav"><form name="print" action="/admin/config.php" target="_blank" method="post">'),
	'findmefollow delete form' => array('file' => 'findmefollow/page.findmefollow.php', 'kind' => 'attr', 'tag' => 'form', 'attr' => 'action',
		'steps' => array(array('str', '<form name=delete action=')),
		'plain' => '            <form name=delete action="/admin/config.php" method=POST>'),
	/* El atributo href iba sin comillas: ahora lleva comillas dobles (único cambio con PHP_SELF normal). */
	'findmefollow edit user link' => array('file' => 'findmefollow/page.findmefollow.php', 'kind' => 'attr', 'tag' => 'a', 'attr' => 'href',
		'steps' => array(array('php', "display=users&extdisplay='.\$extdisplay"), array('php', 'echo "<p><a href=')),
		'plain' => '<p><a href="/admin/config.php?display=users&extdisplay=101" class=\'button is-small is-rounded\'>L</a></p>'),
	'findmefollow edit extension link' => array('file' => 'findmefollow/page.findmefollow.php', 'kind' => 'attr', 'tag' => 'a', 'attr' => 'href',
		'steps' => array(array('php', "display=extensions&extdisplay='.\$extdisplay"), array('php', 'echo "<p><a href=')),
		'plain' => '<p><a href="/admin/config.php?display=extensions&extdisplay=101" class=\'button is-small is-rounded\'>L</a></p>'),
	'findmefollow link in extensions' => array('file' => 'findmefollow/functions.inc.php', 'kind' => 'attr', 'tag' => 'a', 'attr' => 'href',
		'steps' => array(array('php', '$grpURL = '), array('code', sprintf($gui_link, 'grpURL'))),
		'plain' => '<a class=\'button is-rounded is-small\' href="/admin/config.php?display=findmefollow&extdisplay=GRP-101" id="x">L</a>'),
	'core device edit link' => array('file' => 'core/functions.inc.php', 'kind' => 'attr', 'tag' => 'a', 'attr' => 'href',
		'steps' => array(array('php', "display=devices&skip=0&extdisplay='.\$device_item"), array('code', sprintf($gui_link, 'editURL'))),
		'plain' => '<a class=\'button is-rounded is-small\' href="/admin/config.php?display=devices&skip=0&extdisplay=101" id="x">L</a>'),
	'core DID link' => array('file' => 'core/functions.inc.php', 'kind' => 'attr', 'tag' => 'a', 'attr' => 'href',
		'steps' => array(array('php', 'display=did&&extdisplay='), array('code', sprintf($gui_link, 'addURL'))),
		'plain' => '<a class=\'button is-rounded is-small\' href="/admin/config.php?display=did&&extdisplay=5551234/" id="x">L</a>'),
	'core device delete link' => array('file' => 'core/functions.inc.php', 'kind' => 'attr', 'tag' => 'a', 'attr' => 'href',
		'steps' => array(array('php', "['QUERY_STRING'].'&action=del'"), array('code', sprintf($gui_link, 'delURL'))),
		/* Toda la URL (también QUERY_STRING) se escapa: & sale como &amp;, que el navegador
		 * decodifica al mismo href de antes (plain_value). */
		'plain' => '<a class=\'button is-rounded is-small\' href="/admin/config.php?display=devices&amp;extdisplay=101&amp;action=del" id="x">L</a>',
		'plain_value' => '/admin/config.php?display=devices&extdisplay=101&action=del',
		'cases' => array(
			array(array('QUERY_STRING' => 'a="><svg onload=alert(1)>'), '/admin/config.php?a="><svg onload=alert(1)>&action=del'),
			array(array('QUERY_STRING' => 'x=1&y=</script>'), '/admin/config.php?x=1&y=</script>&action=del'),
		)),
	'core device user link' => array('file' => 'core/functions.inc.php', 'kind' => 'attr', 'tag' => 'a', 'attr' => 'href',
		'steps' => array(array('php', "display=users&skip=0&extdisplay='.\$deviceInfo"), array('code', sprintf($gui_link, 'editURL'))),
		'plain' => '<a class=\'button is-rounded is-small\' href="/admin/config.php?display=users&skip=0&extdisplay=101" id="x">L</a>'),
	/* El atributo href iba sin comillas: ahora lleva comillas simples (único cambio con PHP_SELF normal). */
	'core DID user link' => array('file' => 'core/page.did.php', 'kind' => 'attr', 'tag' => 'a', 'attr' => 'href',
		'steps' => array(array('php', "display=users&extdisplay='.\$did_dest[1]"), array('php', "is-rounded' href=")),
		'plain' => "<a class='button is-small is-rounded' href='/admin/config.php?display=users&extdisplay=101'>L</a></p>"),
	'core DID extension link' => array('file' => 'core/page.did.php', 'kind' => 'attr', 'tag' => 'a', 'attr' => 'href',
		'steps' => array(array('php', "display=extensions&extdisplay='.\$did_dest[1]"), array('php', "is-rounded' href=")),
		'plain' => "<a class='button is-small is-rounded' href='/admin/config.php?display=extensions&extdisplay=101'>L</a></p>"),
	'core add trunk link' => array('file' => 'core/page.trunks.php', 'kind' => 'attr', 'tag' => 'a', 'attr' => 'href',
		'steps' => array(array('php', '$baseURL   ='), array('code', '$trunk = array("url" => $baseURL."tech=SIP");'),
			array('php', 'echo "<a href=\'".$trunk[\'url\']')),
		'plain' => "<a href='/admin/config.php?display=trunks&tech=SIP'><button class='button is-link is-light'>L</button></a><br /><br />"),
	'customcontexts duplicate link' => array('file' => 'customcontexts/functions.inc.php', 'kind' => 'attr', 'tag' => 'a', 'attr' => 'href',
		'steps' => array(array('php', "&action=dup'"), array('code', sprintf($gui_link, 'dupURL'))),
		'plain' => '<a class=\'button is-rounded is-small\' href="/admin/config.php?display=customcontexts&extdisplay=ctx&action=dup" id="x">L</a>'),
	'customcontexts sort link' => array('file' => 'customcontexts/functions.inc.php', 'kind' => 'attr', 'tag' => 'a', 'attr' => 'href',
		'steps' => array(array('php', '/^\s*\$sortURL = .*showsort=1/'), array('code', sprintf($gui_link, 'sortURL'))),
		'plain' => '<a class=\'button is-rounded is-small\' href="/admin/config.php?display=customcontexts&extdisplay=ctx&showsort=1" id="x">L</a>'),
	'daynight time condition link' => array('file' => 'daynight/page.daynight.php', 'kind' => 'attr', 'tag' => 'a', 'attr' => 'href',
		'steps' => array(array('php', 'display=timeconditions&extdisplay=$timecondition_id'), array('tpl', '<a href="<?php echo $tcURL ?>">')),
		'plain' => "                <a href=\"/admin/config.php?display=timeconditions&extdisplay=3\">L</a><br />"),
	'ringgroups link in extensions' => array('file' => 'ringgroups/functions.inc.php', 'kind' => 'attr', 'tag' => 'a', 'attr' => 'href',
		'steps' => array(array('php', "display=ringgroups&extdisplay='.\$result['grpnum']"), array('code', sprintf($gui_link, 'addURL'))),
		'plain' => '<a class=\'button is-rounded is-small\' href="/admin/config.php?display=ringgroups&extdisplay=600" id="x">L</a>'),
	'timeconditions used-by link' => array('file' => 'timeconditions/functions.inc.php', 'kind' => 'attr', 'tag' => 'a', 'attr' => 'href',
		'steps' => array(array('php', '$timegroup_link ='), array('code', sprintf($gui_link, 'timegroup_link'))),
		'plain' => '<a class=\'button is-rounded is-small\' href="/admin/config.php?display=timegroups&extdisplay=2" id="x">L</a>'),
	'timeconditions time group button' => array('file' => 'timeconditions/page.timeconditions.php', 'kind' => 'attr', 'tag' => 'a', 'attr' => 'href',
		'steps' => array(array('php', "display=timegroups&extdisplay='.\$thisItem"), array('php', '$label = "<a href=\'$grpURL\''),
			array('code', 'echo $label;')),
		'plain' => "<a href='/admin/config.php?display=timegroups&extdisplay=2' tabindex=1 class='button is-small is-rounded'> <span class='icon is-small'><i class='fa fa-clock-o'></i></span><span>Goto Current Time Group</span></a>"),
	'dashboard info request' => array('file' => 'dashboard/page.index.php', 'kind' => 'js', 'prefix' => 'url:', 'suffix' => ',',
		'steps' => array(array('tpl', 'info=info&restrictmods')),
		'plain' => '/admin/config.php?type=tool&display=dashboard&quietmode=1&info=info&restrictmods=core/dashboard'),
	'dashboard stats request' => array('file' => 'dashboard/page.index.php', 'kind' => 'js', 'prefix' => 'url:', 'suffix' => ',',
		'steps' => array(array('tpl', 'info=stats&restrictmods')),
		'plain' => '/admin/config.php?type=tool&display=dashboard&quietmode=1&info=stats&restrictmods=core/dashboard'),
	'dashboard syslog request' => array('file' => 'dashboard/page.index.php', 'kind' => 'js', 'prefix' => "\$('#syslog').load(", 'suffix' => '+showall',
		'steps' => array(array('tpl', 'info=syslog&showall')),
		'plain' => '/admin/config.php?type=tool&display=dashboard&quietmode=1&restrictmods=core/dashboard&info=syslog&showall='),
	'pjsipsettings NAT request' => array('file' => 'sipsettings/page.pjsipsettings.php', 'kind' => 'js', 'prefix' => 'url:', 'suffix' => ',',
		'steps' => array(array('tpl', '/^\s*url: .*PHP_SELF/')),
		'plain' => '/admin/config.php'),
	'sipsettings NAT request' => array('file' => 'sipsettings/page.sipsettings.php', 'kind' => 'js', 'prefix' => 'url:', 'suffix' => ',',
		'steps' => array(array('tpl', '/^\s*url: .*PHP_SELF/')),
		'plain' => '/admin/config.php'),
	'directory form' => array('file' => 'directory/page.directory.php', 'kind' => 'attr', 'tag' => 'form', 'attr' => 'action',
		'steps' => array(array('php', "/echo '<form action=\"' \\. .*REQUEST_URI/")),
		'plain' => '<form action="/admin/config.php?display=directory&amp;extdisplay=1" method="post">',
		'plain_value' => '/admin/config.php?display=directory&extdisplay=1'),
);

/* Formularios armados con form_open($_SERVER['REQUEST_URI']) del ayudante de formularios. */
foreach (array('backup/views/backup/backup.php', 'backup/views/restore/backup_list.php',
		'backup/views/restore/browseserver.php', 'backup/views/restore/restore.php',
		'backup/views/servers/email.php', 'backup/views/servers/ftp.php', 'backup/views/servers/local.php',
		'backup/views/servers/mysql.php', 'backup/views/servers/ssh.php', 'backup/views/templates/template.php',
		'logfiles/views/settings.php', 'paging/views/page_group.php', 'paging/views/settings.php') as $file) {
	$spots["$file form"] = array('file' => $file, 'kind' => 'attr', 'tag' => 'form', 'attr' => 'action',
		'steps' => array(array('code', '$html = "";'), array('php', '/form_open(_multipart)?\\(.*REQUEST_URI/'),
			array('code', 'echo strstr($html, "\n", true);')),
		'plain_value' => '/admin/config.php?display=directory&extdisplay=1');
}

/* Casos de REQUEST_URI hostil para los formularios que lo imprimen (con PHP_SELF normal). */
foreach ($spots as $name => $spot) {
	if (strpos(implode(' ', array_column($spot['steps'], 1)), 'REQUEST_URI') !== false) {
		$spots[$name]['no_self'] = true;
		$spots[$name]['cases'] = array(
			array(array('REQUEST_URI' => '/admin/config.php?a="><svg onload=alert(1)>'), '/admin/config.php?a="><svg onload=alert(1)>'),
			array(array('REQUEST_URI' => '/admin/config.php?x=1&y=</script>'), '/admin/config.php?x=1&y=</script>'),
		);
	}
}

/* El ayudante de formularios de tipo CodeIgniter que usan backup, logfiles y paging. */
define('BASEPATH', __DIR__);
require_once $root.'/framework/amp_conf/htdocs/admin/helpers/ci_compat.php';
require_once $root.'/framework/amp_conf/htdocs/admin/helpers/form_helper.php';

/* Devuelve la única línea del archivo que contiene el ancla. */
function anchor_line($file, $anchor, &$error) {
	$hits = array();
	foreach (file($file, FILE_IGNORE_NEW_LINES) as $line) {
		$match = ($anchor[0] === '/') ? preg_match($anchor, $line) === 1 : strpos($line, $anchor) !== false;
		if ($match) {
			$hits[] = $line;
		}
	}
	if (count($hits) !== 1) {
		$error = count($hits).' lines match '.$anchor;
		return null;
	}
	return $hits[0];
}

/* Ejecuta los pasos de un punto con un PHP_SELF dado y devuelve la salida. */
function render_spot($root, array $spot, $self, array $vars, &$error, array $server = array()) {
	$code = '';
	foreach ($spot['steps'] as $step) {
		list($mode, $anchor) = $step;
		if ($mode === 'code') {
			$code .= $anchor."\n";
			continue;
		}
		$line = anchor_line($root.'/'.$spot['file'], $anchor, $error);
		if ($line === null) {
			return null;
		}
		if ($mode === 'tpl') {
			$code .= '?>'.$line."<?php\n";
		} elseif ($mode === 'str') {
			$code .= 'echo "'.$line."\";\n";
		} else {
			$code .= $line."\n";
		}
	}
	$_SERVER['PHP_SELF'] = $self;
	$_SERVER['QUERY_STRING'] = 'display=devices&extdisplay=101';
	$_SERVER['REQUEST_URI'] = '/admin/config.php?display=directory&extdisplay=1';
	foreach ($server as $k => $v) {
		$_SERVER[$k] = $v;
	}
	$amp_conf = array('AMPEXTENSIONS' => 'extensions');
	extract($vars);
	ob_start();
	try {
		eval($code);
	} catch (Throwable $e) {
		ob_end_clean();
		$error = get_class($e).': '.$e->getMessage();
		return null;
	}
	return ob_get_clean();
}

/* Atributo de la primera etiqueta $tag, ya decodificado como lo hace el navegador. */
function html_attr($html, $tag, $attr, &$extra) {
	$doc = new DOMDocument();
	libxml_use_internal_errors(true);
	$doc->loadHTML('<!DOCTYPE html><html><body>'.$html.'</body></html>');
	libxml_clear_errors();
	$extra = array();
	$xp = new DOMXPath($doc);
	foreach ($xp->query('//@*') as $a) {
		if (stripos($a->nodeName, 'on') === 0 && $a->nodeName !== 'onsubmit') {
			$extra[] = $a->nodeName;
		}
	}
	foreach (array('script', 'svg') as $t) {
		if ($xp->query('//'.$t)->length > 0) {
			$extra[] = $t;
		}
	}
	$el = $doc->getElementsByTagName($tag)->item(0);
	return ($el && $el->hasAttribute($attr)) ? $el->getAttribute($attr) : null;
}

/* Valor de la expresión de JavaScript "a" + "b" ... después de $prefix; null si no es una
 * concatenación de cadenas seguida de $suffix (es decir, si algo cerró la cadena). */
function js_string_expr($line, $prefix, $suffix) {
	$pos = strpos($line, $prefix);
	if ($pos === false) {
		return null;
	}
	$rest = ltrim(substr($line, $pos + strlen($prefix)));
	$value = '';
	while (true) {
		if (!preg_match('/^"((?:[^"\\\\]|\\\\.)*)"\s*/', $rest, $m)) {
			return null;
		}
		$part = json_decode('"'.$m[1].'"');
		if (!is_string($part)) {
			return null;
		}
		$value .= $part;
		$rest = substr($rest, strlen($m[0]));
		if (strpos($rest, $suffix) === 0) {
			return $value;
		}
		if ($rest === '' || $rest[0] !== '+') {
			return null;
		}
		$rest = ltrim(substr($rest, 1));
	}
}

foreach ($spots as $name => $spot) {
	$err = '';
	/* Los formularios con REQUEST_URI no usan PHP_SELF: solo sus casos y la salida normal. */
	$out = empty($spot['no_self']) ? render_spot($root, $spot, $hostile, $sample_vars, $err) : '';
	check("$name: renders with a hostile PHP_SELF", $out !== null, $err);
	if ($out === null) {
		continue;
	}
	check("$name: no raw <script> from PHP_SELF", stripos($out, '<script>alert(1)</script>') === false, trim($out));
	if (!empty($spot['no_self'])) {
		/* sin PHP_SELF */
	} elseif ($spot['kind'] === 'attr') {
		$extra = array();
		$value = html_attr($out, $spot['tag'], $spot['attr'], $extra);
		check("$name: hostile PHP_SELF stays inside the {$spot['attr']} attribute",
			is_string($value) && strpos($value, $hostile) === 0, trim($out));
		check("$name: PHP_SELF adds no element or event attribute", $extra === array(), implode(',', $extra));
	} else {
		$value = js_string_expr($out, $spot['prefix'], $spot['suffix']);
		check("$name: hostile PHP_SELF stays inside the JavaScript string",
			is_string($value) && strpos($value, $hostile) === 0, trim($out));
		check("$name: no closing </script> from PHP_SELF", stripos($out, '</script') === false, trim($out));
	}

	/* QUERY_STRING / REQUEST_URI hostiles: el valor completo queda dentro del atributo. */
	foreach (isset($spot['cases']) ? $spot['cases'] : array() as $case) {
		list($server, $expect) = $case;
		$label = key($server).'='.current($server);
		$out = render_spot($root, $spot, $plain, $sample_vars, $err, $server);
		$extra = array();
		$value = ($out === null) ? null : html_attr($out, $spot['tag'], $spot['attr'], $extra);
		check("$name: hostile $label stays inside the {$spot['attr']} attribute", $value === $expect, var_export($out, true));
		check("$name: hostile $label adds no element or event attribute", $out !== null && $extra === array(), implode(',', $extra));
	}

	/* Comportamiento previo: con el PHP_SELF normal la salida no cambia. */
	$out = render_spot($root, $spot, $plain, $sample_vars, $err);
	if ($spot['kind'] === 'attr') {
		if (isset($spot['plain'])) {
			check("$name: plain PHP_SELF output unchanged", $out === $spot['plain'], var_export($out, true));
		}
		if (isset($spot['plain_value'])) {
			$extra = array();
			$value = ($out === null) ? null : html_attr($out, $spot['tag'], $spot['attr'], $extra);
			check("$name: plain request keeps the same {$spot['attr']} URL", $value === $spot['plain_value'], var_export($out, true));
		}
	} else {
		$value = ($out === null) ? null : js_string_expr($out, $spot['prefix'], $spot['suffix']);
		check("$name: plain PHP_SELF request URL unchanged", $value === $spot['plain'], var_export($out, true));
	}
}

echo $failures ? "FAILED: $failures\n" : "ALL PASS\n";
exit($failures ? 1 : 0);
