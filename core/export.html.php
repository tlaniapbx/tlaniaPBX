<?php
/**
 * Exportación CSV de patrones de marcación de Core
 */
if (!defined('ISSABELPBX_IS_AUTH')) { die('No direct script access allowed'); }

$extdisplay = isset($_REQUEST['extdisplay']) && !empty($_REQUEST['extdisplay']) ? $_REQUEST['extdisplay'] : '';
$display = isset($_REQUEST['display']) && !empty($_REQUEST['display']) ? $_REQUEST['display'] : ''; 

$csvdata = array();
$header = array();
global $db;
switch($display) {
    case "routing":
        //Configurar los encabezados de columna.
        $header[0] = array("prepend", "prefix", "match pattern" , "callerid");
        
        //Obtener el nombre de la ruta
        $sql = "SELECT name FROM outbound_routes WHERE `route_id` = '".$db->escapeSimple($extdisplay)."'";
        $name = sql($sql,'getOne');
        if(isset($name) && !empty($name)) {
            //Obtener todos los patrones de marcación de esta ruta
            $sql = "SELECT prepend_digits, match_pattern_prefix, match_pattern_pass, match_cid  FROM outbound_route_patterns WHERE `route_id` = '".$db->escapeSimple($extdisplay)."'";
            $csvdata = sql($sql,'getAll');
        }
        break;
    case "trunks":
        $extdisplay = str_replace('OUT_','',$extdisplay);
        //Configurar los encabezados de columna.
        $header[0] = array("prepend", "prefix", "match pattern");
        
        //Obtener el nombre del troncal
        $sql = "SELECT name FROM trunks WHERE `trunkid` = '".$db->escapeSimple($extdisplay)."'";
        $name = sql($sql,'getOne');
        if(isset($name) && !empty($name)) {
            //Obtener todos los patrones de marcación de este troncal
            $sql = "SELECT prepend_digits, match_pattern_prefix, match_pattern_pass  FROM trunk_dialpatterns WHERE `trunkid` = '".$db->escapeSimple($extdisplay)."'";
            $csvdata = sql($sql,'getAll');
        }
        break;
}

if(!empty($header) && !empty($csvdata)) {
    $final_data = array_merge($header,$csvdata); //Combinar encabezados y datos

    header("Content-type: text/csv"); //Declarar al navegador que es un archivo CSV
    header('Content-Disposition: attachment; filename="'.$name.'_'.$display.'_dial_patterns.csv"'); //Indicar al navegador que es un adjunto (es decir, que no lo muestre)
    header("Cache-Control: no-cache, must-revalidate"); //Sin caché HTML 1.1, ¡¿quién usa eso?!
    header("Expires: Sat, 26 Jul 1997 05:00:00 GMT"); //Sin caché: establecer la fecha en el pasado.....

    $outstream = fopen("php://output",'w'); //Establecer la salida de PHP como flujo (stream)

    foreach ($final_data as $fields) {
        fputcsv($outstream, $fields, ',', '"', '\\'); //Enviar cada línea al stream
    }

    fclose($outstream); //Cerrar el stream
}
