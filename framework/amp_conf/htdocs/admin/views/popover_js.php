<?php

/* Si se muestra popOver, agregamos un script js para preparar la página, por ejemplo
 * quitando rnav, agregando el campo oculto fw_popover_process, etc. Si se está procesando la página,
 * necesitamos obtener el último drawselects con el destino goto elegido si lo tenemos y
 * enviarlo de vuelta. Esto podría ser más eficiente obteniendo solo las opciones del destino
 * y posiblemente las categorías relacionadas, pero la sobrecarga es mínima para obtener una sola
 * copia de la estructura del cuadro de selección.
 */
$html = '';
switch($popover_mode) {
case 'display':
	$html .= "<script>ispopover=true;</script>";
	break;
case 'process':
	// Antes de llamar a drawselects necesitamos:
	//  - establecer el 'entorno' como el de la página padre para la que se genera
	//  - decirle que descarte sus estructuras internas en caché y las
	// regenere. Esto es necesario porque las funciones callback que usa drawselects pueden
	// generar resultados que dependen del contexto según el módulo/página display que llama
	//
	global $module_name, $module_page;
	$module_name_bak = $module_name;
	$module_page_bak = $module_page;
	$module_name = $_SESSION['module_name'];
	$module_page = $_SESSION['module_page'];
	$gotodest = fwmsg::get_dest();
	$drawselects_json = json_encode(drawselects($gotodest, 0, false, false, '', false, false, true));
	$html .= '<script>parent.closePopOver(' . $drawselects_json . ');</script>';
	$module_name = $module_name_bak;
	$module_page = $module_page_bak;
	break;
}
$html .= "\n";
echo $html;

