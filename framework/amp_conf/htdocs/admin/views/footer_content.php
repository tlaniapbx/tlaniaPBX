<?php
global $amp_conf;
$html = '';
$version	 = get_framework_version();
$version_tag = '?load_version=' . urlencode($version);
if ($amp_conf['FORCE_JS_CSS_IMG_DOWNLOAD']) {
  $this_time_append	= '.' . time();
  $version_tag 		.= $this_time_append;
} else {
	$this_time_append = '';
}


// Logos personalizables en el pie de página,
//logo de ipbx

$html .= '<a target="_blank" href="' 
		. htmlspecialchars(ipbx_brand_link('BRAND_IMAGE_TLANIAPBX_LINK_FOOT'))
		. '" class ="footer-float-left">'
 	 	. '<img id="footer_logo1" src="'.$amp_conf['BRAND_IMAGE_TLANIAPBX_FOOT'].$version_tag
		. '" alt="'.$amp_conf['BRAND_TLANIAPBX_ALT_FOOT'] .'"/></a>';

//texto

$html .= '<span class="footer-float-left" id="footer_text">';
$html .= '<a href="' . TLANIAPBX_PROJECT_URL . '" target="_blank">TlaniaPBX</a> ' . br();
// Versión del paquete instalado (sin ella, la del módulo framework): solo en la oferta de código fuente;
// la línea de licencia muestra el nombre del producto sin la versión interna del paquete (A7-06)
$shown_version = tlaniapbx_package_version();
if ($shown_version === '') $shown_version = $version;
$html .= __('TlaniaPBX') . ' ' . __('is licensed under the')
		. '<a href="http://www.gnu.org/copyleft/gpl.html" target="_blank"> GPL</a>' . br();
$html .= 'Copyright&copy; 2004-'.date('Y',time());

// Sección 13 de la AGPL-3.0: el código fuente de la versión que corre, en cada página
$html .= br() . tlaniapbx_source_offer_html($shown_version);




//module license
if (!empty($active_modules[$module_name]['license'])) {
  $html .= br() . sprintf(__('Current module licensed under %s'),
  trim($active_modules[$module_name]['license']));
}

//benchmarking
if (isset($amp_conf['DEVEL']) && $amp_conf['DEVEL']) {
	$benchmark_time = number_format(microtime_float() - $benchmark_starttime, 4);
	$html .= '<br><span id="benchmark_time">Page loaded in ' . $benchmark_time . 's</span>';
}
$html .= '</span>';
/*
$html .= '<a target="_blank" href="' . $amp_conf['BRAND_IMAGE_SPONSOR_LINK_FOOT'] 
		. '" class="footer-float-left">'
		. '<img id="footer_logo" src="' . $amp_conf['BRAND_IMAGE_SPONSOR_FOOT'] . '" '
		. 'alt="' . $amp_conf['BRAND_SPONSOR_ALT_FOOT'] . '"/></a>';
*/
echo $html;
?>
