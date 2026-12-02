<?php
/*
 * Lo incluyen las pruebas PHP que verifican el .deb de tlaniapbx construido (sin analizar el spec).
 * Los paquetes provienen de $TLANIA_DEB_DIR (exportado por .github/ci/deb13.sh); una prueba que los
 * necesita falla, nunca omite, cuando no está definido o falta el paquete.
 * tlaniapbx_deb() devuelve array('deb' => ruta, 'version' => ..., 'entries' => array(ruta =>
 * "<modo> <propietario>")) o una cadena con el motivo por el que no puede leer el paquete.
 */
function tlaniapbx_deb() {
	static $cache = null;
	if ($cache !== null) return $cache;
	$top = dirname(__DIR__, 2);
	$dir = getenv('TLANIA_DEB_DIR');
	if ($dir === false || $dir === '') return $cache = 'TLANIA_DEB_DIR is not set (directory of the built .deb packages)';
	if (is_file("$top/debian/changelog")) {
		$ver = trim((string)shell_exec('dpkg-parsechangelog -l '.escapeshellarg("$top/debian/changelog").' -S Version 2>/dev/null'));
	} else {
		$ver = trim((string)@file_get_contents("$top/PACKAGE-VERSION"));   // árbol instalado
	}
	if ($ver === '') return $cache = "cannot read the package version in $top";
	$deb = "$dir/tlaniapbx_{$ver}_all.deb";
	if (!is_file($deb)) return $cache = "built package $deb not found";
	$entries = array();
	foreach (explode("\n", (string)shell_exec('dpkg-deb -c '.escapeshellarg($deb))) as $l) {
		$f = preg_split('/\s+/', $l, 6);
		if (count($f) < 6) continue;
		$entries[rtrim(preg_replace('/^\./', '', $f[5]), '/')] = $f[0].' '.$f[1];
	}
	return $cache = array('deb' => $deb, 'version' => $ver, 'entries' => $entries);
}
// un campo de control del paquete construido
function tlaniapbx_deb_field($name) {
	$d = tlaniapbx_deb();
	return is_array($d) ? trim((string)shell_exec('dpkg-deb -f '.escapeshellarg($d['deb']).' '.escapeshellarg($name))) : '';
}
// el contenido de un archivo del paquete construido
function tlaniapbx_deb_cat($path) {
	$d = tlaniapbx_deb();
	return is_array($d) ? (string)shell_exec('dpkg-deb --fsys-tarfile '.escapeshellarg($d['deb']).' | tar -xOf - '.escapeshellarg('.'.$path).' 2>/dev/null') : '';
}
