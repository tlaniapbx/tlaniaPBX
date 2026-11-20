<?php

/**
 * short Generador de etiquetas de IssabelPBX. long
 * Función usada para generar 'etiquetas' de IssabelPBX que pueden mostrar una ventana de
 * ayuda al pasar el ratón por encima
 *
 * @author Moshe Brevda <mbrevda@gmail.com>
 * @param string $text
 * @param string $help
 * @return string
 * @todo cambiar el formato para aprovechar el atributo data de html. ¡No hacen falta spans!
 *
 * {@source } 
 */
function ipbx_label($text, $help = '') {
	if ($help) {
		$ret = '<a href="#" class="info" tabindex="-1">'
				. $text
				. '<span>'
				. $help
				. '</span></a>';
	} else {
		$ret = $text;
	}
	
	return $ret;
}

/**
 * Campo de texto con casilla de habilitar/deshabilitar
 *
 * @access	public
 * @param	mixed
 * @param	string
 * @param	string
 * @param	string
 * @param	string
 * @param	bool
 * @return	string
 */
function ipbx_form_input_check($data = '', $value = '', $extra = '', $label = 'Enable', $disabled_value = 'DEFAULT', $check_enables = true) {
	if (!is_array($data)) {
		$data['name'] = $data['id'] = $data;
	}
	if (!isset($data['id'])) {
		$data['id'] = $data['name'];
	}
	if (!isset($data['value'])) {
		$data['value'] = $value;
	}
	if (!empty($data['disabled'])) {
		$data['value'] = $disabled_value;
    }
    $data['class']='input mr-2';
    $data['style']='width:auto;';

  $cbdata['name'] = $data['name'] . '_cb';
  $cbdata['id'] = $data['id'] . '_cb';
  $cbdata['checked'] = isset($data['disabled']) ? !$data['disabled'] : true;
	$cbdata['data-disabled'] = $disabled_value;
	if ($check_enables) {
  	$cbdata['class'] = "input_checkbox_toggle_false mr-1 ml-1";
	} else {
  	$cbdata['class'] = "input_checkbox_toggle_true mr-1 ml-1";
  	$cbdata['checked'] = ! $cbdata['checked'];
	}
	return form_input($data) . form_checkbox($cbdata) . form_label($label, $cbdata['id']);
}
// ------------------------------------------------------------------------

/*
 * $goto es el ajuste del destino goto actual
 * $i es el número del conjunto de destinos (se usa al dibujar varios conjuntos de destinos en un solo formulario, p. ej. recepcionista digital)
 * asegurar que cualquier formulario que incluya esto llame a la función JavaScript setDestinations() al enviarse.
 * p. ej.: si el nombre del formulario es "edit" y se llamó a drawselects con $i=2, usar onsubmit="setDestinations(edit,2)"
 * $table especifica si los destinos se dibujarán en un nuevo <tr> y <td>
 * 
 */   

function drawselects($goto, $i, $show_custom=false, $table=true, $nodest_msg='', $required = false, $output_array = false, $reset = false) {
    global $tabindex, $active_modules, $drawselect_destinations, $drawselects_module_hash, $fw_popover;
    static $drawselects_id_hash;

    if(isset($tabindex)) {
        // tiene tabinex global, del módulo y no de core
        $tabindexhtml = ' tabindex="' . ++$tabindex . '" ';
    } else {
        $tabindexhtml = ' tabindex="{tabindex}"';
    }

    if ($reset) {
        unset($drawselect_destinations);
        unset($drawselects_module_hash);
        unset($drawselect_id_hash);
    }
    //last_dest de la sesión php
    $fw_popover = isset($fw_popover) ? $fw_popover : FALSE;

    $html=$destmod=$errorclass=$errorstyle='';

    if ($nodest_msg == '') {
        $nodest_msg = '== '._dgettext('amp','choose one').' ==';
    }

    if ($table) {
        $html.='<tr><td colspan=2>';
    }//envolver en etiquetas de tabla si se solicita

    if(!isset($drawselect_destinations)){ 
        $popover_hash = array();
        $add_a_new = _dgettext('amp','Add new %s &#8230;');
        //comprobar si hay funciones de destino específicas del módulo
        foreach($active_modules as $rawmod => $module){
            $funct = strtolower($rawmod.'_destinations');
            $popover_hash = array();

            //si existe la función modulename_destinations(), ejecutarla y mostrar sus selecciones
            if (function_exists($funct)) {
                modgettext::push_textdomain($rawmod);
                $destArray = $funct(); //devuelve un array con 'destination' y 'description', y opcionalmente 'category'
                modgettext::pop_textdomain();
                if(is_Array($destArray)) {
                    foreach($destArray as $dest){
                        $cat=(isset($dest['category'])?$dest['category']:_dgettext($rawmod,$module['displayname']));
                        $ds_id = (isset($dest['id']) ? $dest['id'] : $rawmod);
                        $popover_hash[$ds_id] = $cat;
                        $drawselect_destinations[$cat][] = $dest;
                        $drawselects_module_hash[$cat] = $rawmod.'_'.md5($cat);
                        $drawselects_id_hash[$cat] = $ds_id;
                    }
                } 
                if (isset($module['popovers']) && !$fw_popover) {
                    modgettext::push_textdomain($rawmod);
                    $funct = strtolower($rawmod.'_destination_popovers');
                    modgettext::pop_textdomain();
                    if (function_exists($funct)) {
                        $protos = $funct();
                        foreach ($protos as $ds_id => $cat) {
                            $popover_hash[$ds_id] = $cat;
                            $drawselects_module_hash[$cat] = $rawmod;
                            $drawselects_id_hash[$cat] = $ds_id;
                        }
                    } else if (empty($destArray)) {
                        // Hay popovers en XML, no había destinos y no existe la función mod_destination_popovers(), así
                        // que generar el "Agregar una nueva" selección.
                        //
                        $cat = _dgettext($rawmod,$module['displayname']);
                        $drawselects_module_hash[$cat] = $rawmod;
                        $drawselects_id_hash[$cat] = $rawmod;
                        $drawselect_destinations[$cat][99999] = array(
                            "destination" => "popover",
                            "description" => sprintf($add_a_new, $cat)
                        );
                    }
                }
                // si tenemos un popver_hash, ya sea de valores reales o de mod_destination_popovers(), creamos
                // la opción 'Agregar una nueva opción'
                foreach ($popover_hash as $ds_id => $cat) {
                    if (isset($module['popovers'][$ds_id]) && !$fw_popover) {
                        $drawselect_destinations[$cat][99999] = array(
                            "destination" => "popover",
                            "description" => sprintf($add_a_new, $cat),
                            "category" => $cat
                        ); 
                    } 
                }
            }
        }
        //ordenar los destinos alfabéticamente

        ksort($drawselect_destinations);
        ksort($drawselects_module_hash);
    }

    $ds_array = $drawselect_destinations;

    //establecer las variables como arrays para el caso raro (¿imposible?) en que no haya ninguno
    if (!isset($drawselect_destinations)) {
        $drawselect_destinations = array();
    }
    if (!isset($drawselects_module_hash)) {
        $drawselects_module_hash = array();
    }

    //obtener el nombre del módulo de destino si tenemos un $goto; agregar custom si hay un problema
    if($goto){
        foreach($drawselects_module_hash as $mod => $description){
            foreach($drawselect_destinations[$mod] as $destination){
                if($goto==$destination['destination']){
                    $destmod=$mod;
                }
            }
        }
        if($destmod==''){//si no encontramos coincidencia, mostrar destino de error
            $destmod='Error';
            $drawselect_destinations['Error'][]=array('destination'=>$goto, 'description'=>'Bad Dest: '.$goto, 'class'=>'drawselect_error');
            $drawselects_module_hash['Error']='error';
            $drawselects_id_hash['Error']='error';
        }
        //Establecer los valores 'data-last' para que el popover vuelva a los últimos valores guardados
        $data_last_cat = str_replace(' ', '_', $destmod);
        $data_last_dest = $goto;
    } else {
        //Establecer los valores 'data-last' para que el popover vuelva a vacío porque esta es una 'ruta' nueva
        $data_last_cat = '';
        $data_last_dest = '';
    }

    //dibujar el cuadro de selección "padre"
    $style=' style="'.(($destmod=='Error')?'background-color:red;':'background-color:white;').'"';
    $style='';
    $error_class =($destmod=='Error')?'error':'';
    $html.='<select data-last="'.$data_last_cat.'" name="goto' . $i . '" id="goto' . $i . '" class="destdropdown '.$error_class.'" ' . $style . $tabindexhtml
        . ($required ? ' required ' : '') //validación html5
        . ' data-id="' . $i . '" '
        . '>';
    $html.='<option value="" class="valid-destination">'.$nodest_msg.'</option>';
    foreach($drawselects_module_hash as $mod => $disc){

        $label_text = $mod;
        $selected=($mod==$destmod)?' SELECTED ':' ';
        $style='';
        //		$style=' style="'.(($mod=='Error')?'background-color:red;':'background-color:white;').'"';
        $style=' class="'.(($mod=='Error')?'invalid-destination':'valid-destination').'"';
        $option_value = $drawselects_module_hash[$mod].$i;
        //$html.='<option value="'.str_replace(' ','_',$mod).'"'.$selected.$style.'>'.$label_text." ($mod, $destmod, $disc)</option>";
        $html.='<option value="'.$option_value.'"'.$selected.$style.'>'.$label_text."</option>";
    }
    $html.='</select> ';

    if(isset($tabindex)) {
        // tiene tabinex global, del módulo y no de core
        $tabindexhtml = ' tabindex="' . ++$tabindex . '" ';
    } else {
        $tabindexhtml = ' tabindex="{tabindex}"';
    }
    //dibujar los cuadros de selección "hijos"

    foreach($drawselect_destinations as $cat=>$destination) {
        //        $style=(($cat==$destmod)?'':'display:none;');
        $style='';
        if ($cat == 'Error') {
            $style.=' ' . $errorstyle;
        }//agregar estilo de error
        $style=' style="'.(($cat=='Error')?'background-color:red;':$style).'"';

        // si $fw_popover está establecido, estamos en un popover, así que no permitimos otro nivel
        //
        $rawmod = $drawselects_module_hash[$cat];
        $ds_id = $drawselects_id_hash[$cat];
        $rawmodmatch = preg_match("/_/",$rawmod)?substr($rawmod,0,strpos($rawmod,'_')):$rawmod;

        if (isset($active_modules[$rawmodmatch]['popovers'][$ds_id]) && !$fw_popover) {
            $args = array();
            foreach ($active_modules[$rawmodmatch]['popovers'][$ds_id] as $k => $v) {
                $args[] = $k . '=' . $v;
            }
            $data_url = 'data-url="config.php?' . implode('&', $args) . '" ';
            $data_class = 'data-class="' . $ds_id . '" ';
            $data_mod = 'data-mod="' . $rawmodmatch . '" ';

        } else {
            $data_url = '';
            $data_mod = '';
            if (isset($active_modules[$rawmodmatch]['popovers']) && !$fw_popover) {
                $data_class = 'data-class="' . $ds_id . '" ';
            } else {
                $data_class = '';
            }
        }
        $class_tag = ' class="destdropdown2 ' . $rawmod . ' goto'.$i;
        $class_tag .=(($cat==$destmod)?'':' is-hidden '); // clase hidden en lugar de display none
        $class_tag .= $rawmod == $ds_id ? '"' : ' ' . $ds_id . '"';


        $name_tag = str_replace(' ', '_', $rawmod) . $i;
        $id_tag = $rawmod.$i;
        $html.='<select ' . $data_url . $data_class . $data_mod . 'data-last="'.$data_last_dest.'" name="' . $name_tag 
            . '" id="' . $id_tag . '" ' . $tabindexhtml . $style . $class_tag . ' data-id="' . $i . '" ' . '>';
        foreach ($destination as $key => $dest) {
            $selected=($goto==$dest['destination'])?'SELECTED ':' ';
            $ds_array[$cat][$key]['selected'] = ($goto == $dest['destination']) ? true : false;
            $child_label_text=$dest['description'];
            //			$style=' style="'.(($cat=='Error')?'background-color:red;':'background-color:transparent;').'"';
            $style=' class="'.(($mod=='Error')?'invalid-destination':'valid-destination').'"';
            $html.='<option value="'.$dest['destination'].'" '.$selected.$style.'>'.$child_label_text.'</option>';
        }
        $html.='</select>';
    }
    if (isset($drawselect_destinations['Error'])) {
        unset($drawselect_destinations['Error']);
    }
    if (isset($drawselects_module_hash['Error'])) {
        unset($drawselects_module_hash['Error']);
    }
    if ($table) {
        $html.='</td></tr>';
    }//envolver en etiquetas de tabla si se solicita
    return $output_array ? $ds_array : $html;
}

// Esta función obtiene el tamaño de campo MySQL del nombre de
// campo indicado. Es útil para conocer el límite de ciertos campos en
// MySQL y así hacer validaciones de cadenas para asegurar que no
// sean demasiado largas. Esto ayuda a evitar que MySQL tenga que recortar automáticamente
// cadenas largas, lo que causa problemas al cortar abruptamente caracteres multibyte.
// El tercer argumento defaultsize es solo para prevenir el futuro por si alguien
// decide cambiar cosas en MySQL que de otro modo devolverían null y
// causarían un error.
function module_get_field_size($tablename, $fieldname, $defaultsize) {
    global $db;

    $sql = "SELECT character_maximum_length FROM information_schema.columns WHERE table_name = ? AND column_name = ?";

    $results = $db->getAll($sql, array($tablename, $fieldname));

    if(DB::IsError($results)) {
        $results = null;
    }

    return isset($results)?$results[0][0]:$defaultsize;
}

function js_display_confirmation_toasts() {
    $out='';
    if(!isset($_SERVER['HTTP_X_UP_MODE'])) { // es una carga de página completa, no un fragmento de unpoly
        if(isset($_SESSION['msg'])) {
            if($_SESSION['msg']!='') {
                $tstamp = isset($_SESSION['msgtstamp'])?$_SESSION['msgtstamp']:time();
                $timer  = isset($_SESSION['msgtimer'])?$_SESSION['msgtimer']:3000;
                $type   = isset($_SESSION['msgtype'])?htmlspecialchars($_SESSION['msgtype']):'success';
                $msg    = json_encode(base64_decode($_SESSION['msg']));
                $now = time();
                if($now <= $tstamp + ($timer/1000)) {
                    $out.= "\$( function() {\n";
                    $out.= "sweet_toast('$type',".$msg.",$timer);\n";
                    $out.= "});\n";
                }
            }
        } 
    }
    return $out;
}

function form_action_bar($extdisplay, $formname='', $delete_disabled=false, $reset_disabled=false, $delete_text='') {

    global $tabindex;

    $target='';
    if($formname!='') { $target = "data-target=\"$formname\""; }

    if(isset($tabindex)) {
        // tiene tabinex global, del módulo y no de core
        $tabindexhtml = ' tabindex="' . ++$tabindex . '" ';
    } else {
        $tabindexhtml = ' tabindex="{tabindex}" ';
    }

    $out = "
      <div id='action-bar' class=''>
        <div id='action-buttons'>
          <a id='collapseactionmenuicon' class='action_menu_icon'><i class='fa fa-angle-double-right'></i></a>
          <input name='btnsubmit' ".$tabindexhtml.$target." id='mainformsubmit' type='submit' value='"._dgettext('amp','Submit')."' class='button is-rounded is-light is-small is-link'>
          &nbsp;
    ";
    if(!$extdisplay) {
        if(!$reset_disabled) {
            $out .=" <input name='reset' ".$tabindexhtml.$target." type='submit' id='mainformreset' value='"._dgettext('amp','Reset')."' class='button is-rounded is-light is-small is-link'> ";
        }
    } else {
        $disabled = ($delete_disabled) ? ' disabled="disabled "':'';
        $extratext = ($delete_text!='')? ' data-text="'.base64_encode($delete_text).'" ' : '';
        $out .= " <input $disabled name='delete' ".$tabindexhtml.$target.$extratext." type='submit' id='mainformdelete' value='"._dgettext('amp','Delete')."' class='button is-rounded is-light is-small is-danger'> ";
    }
    $out.= "&nbsp;<input name='hback' {$tabindexhtml}{$target} type='button' onClick='javascript:history.back()' value='"._dgettext('amp','Back')."' class='button is-rounded is-light is-small is-link'>";
    $out .= "
        </div>
      </div>
    ";
    return $out;

}

function ipbx_yesno_checkbox($name,$currentvalue,$disabled=false) {
    global $tabindex;
    return ipbx_radio($name,array(array('value'=>1,'text'=>_dgettext('amp','Yes')),array('value'=>0,'text'=>_dgettext('amp','No'))),($currentvalue ? 1:0),false);
}

function ipbx_radio($name,$valarray, $currentvalue, $disable=false) {
    global $tabindex;

    $output = '<fieldset class="radio">';
    $output .= '<div class="radiotoggle">';

    $count = 0;
    foreach ($valarray as $item) {
        $itemvalue = (isset($item['value']) ? $item['value'] : '');
        $itemtext = (isset($item['text']) ? $item['text'] : '');
        $itemchecked = ((string) $currentvalue == (string) $itemvalue) ? ' checked="checked"' : '';

        $disable_state = $disable ? 'disabled="disabled"':'';
        $output .= "<input type=\"radio\" name=\"$name\" id=\"$name$count\" $disable_state tabindex=\"".++$tabindex."\" value=\"$itemvalue\"$itemchecked/><label for=\"$name$count\">$itemtext</label>\n";
        $count++;
    }
    $output .= '</div>';
    $output .= '</fieldset>';
    return $output;
}

function ipbx_usage_info($text,$tooltip) {
    return "<div class='tag is-success is-light'><a href='#' class='info'>$text:<span>$tooltip</span></a></div>";
}

function ipbx_extension_conflict($conflict_url) {
    $out  = "<div class='notification is-warning column is-three-quarters'><h6>"._dgettext("amp","Conflicting Extensions")."</h6>";
    $out .= implode('<br>',$conflict_url);
    $out .= "</div>\n";
    return $out;
}
