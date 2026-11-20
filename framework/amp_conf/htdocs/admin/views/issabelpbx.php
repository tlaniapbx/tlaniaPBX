<?php
/** Vista principal de IssabelPBX: configura la página HTML base y el encabezado de IssabelPBX
 */
// COMPONENTES PERSONALIZABLES
//

// obtener la información de versión para usarla en el versionado de imágenes, css, etc.
//


?>
<script src="//ajax.googleapis.com/ajax/libs/jqueryui/1.8.9/jquery-ui.min.js"></script>
<script  >window.jQuery.ui || document.write('<script src="assets/js/jquery-ui-1.8.x.min.js"><\/script>')</script>
<?php
if (isset($amp_conf['DEVEL']) && $amp_conf['DEVEL']) {
	$benchmark_time = number_format(microtime_float() - $benchmark_starttime, 4);
	echo '<div id="benchmark_time">Page loaded in ' . $benchmark_time . 's</div>';
}
// Las versiones de producción deben incluir la biblioteca javascript consolidada empaquetada, pero si
// no está presente (útil para desarrollo), incluir cada biblioteca individual a continuación
if ($amp_conf['USE_PACKAGED_JS'] && file_exists("assets/js/pbxlib.js")) {
	$pbxlibver = '.' . filectime("assets/js/pbxlib.js");
	$html .= '<script src="assets/js/pbxlib.js'
			. $version_tag . $pbxlibver . '"></script>';
} else {
	/*
	 * archivos de
	 * abajo: jquery.cookie.js - para establecer
	 * cookies jquery.toggleval.3.0.js - similar al placeholder de formularios html5. obsoleto interface.dim.js
	 * - bloqueo de interfaz (reload, modadmin) tabber-minimized.js -
	 * se usa en la administración de módulos (ocultar contenido)
	 */
	echo ' <script src="assets/js/menu.js' . $version_tag . '"></script>'
	 	. '<script src="assets/js/jquery.cookie.js' . $version_tag . '"></script>'
	 	. '<script src="assets/js/script.legacy.js' . $version_tag . '"></script>'
	 	. '<script src="assets/js/jquery.toggleval.3.0.js' . $version_tag . '"></script>'
	 	. '<script src="assets/js/interface.dim.js' . $version_tag . '"></script>'
	 	. '<script src="assets/js/tabber-minimized.js' . $version_tag . '"></script>';
}

if (isset($module_name) && $module_name != '') {
	echo framework_include_js($this_time_append, $version_tag);
}
?>
