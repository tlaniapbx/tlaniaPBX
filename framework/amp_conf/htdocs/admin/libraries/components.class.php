<?php
/*
 * Tlania PBX
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Modified by Tlania: text boxes for passwords and PINs, not only secrets, are hidden until the field is focused.
 * Modifications Copyright (c) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
// Esto es una variable global que usa gettabindex()
//
$_guielement_tabindex = 1;
$_guielement_formfields = 0;

class component {
    var $_compname; // Nombre del componente (p. ej. users, devices, etc.)
    var $_type; // Nombre del tipo de este componente (p. ej. setup, tool, etc.)
    
    var $_guielems_top; // Array de guielements
    var $_guielems_middle; // Array de guielements
    var $_guielems_bottom; // Array de guielements
    
    var $_jsfuncs; // Array de funciones JavaScript
    var $_guifuncs; // Array de funciones gui
    var $_processfuncs; // Array de funciones process

    var $_sorted_guielems;
    var $_sorted_jsfuncs;
    var $_sorted_guifuncs;
    var $_sorted_processfuncs;
    
    var $_lists; // Array de listas
    
    var $_opts; //array de opciones configurables

    var $_delete_disabled = false;

    function __construct($compname, $type = 'setup') {
        global $display;
        $this->_compname = $compname;
        $this->_type = $type;
        
        $this->_sorted_guielems = true;
        $this->_sorted_jsfuncs = true;
        $this->_sorted_guifuncs = true;
        $this->_sorted_processfuncs = true;
        
        //establecer la sección como oculta si el usuario lo solicita
        $user_hidden = isset($_COOKIE['guielToggle']) ? json_decode($_COOKIE['guielToggle']) : array();
        foreach($user_hidden as $k => $v) {
            list($page, $section) = explode('#', $k);
            if ($page == $display) {
                $this->_opts[$section]['guielToggle'] = $v ? true :false;
            }
        }
    }

    function disableDelete() {
        $this->_delete_disabled = true;
    }

    /*
     * Alternar el estado abierto:
     * true = abierto, false =
     * cerrado; no sobrescribe los ajustes del usuario
     */
    function sectionToggle($section, $state = false) {
        $section = preg_replace('/[^A-Za-z]/', '' ,$section);
        if (!isset($this->_opts[$section]['guielToggle'])) {
            $this->_opts[$section]['guielToggle'] = $state;
        }
    }
    
    function addguielem($section, $guielem, $sortorder = 5, $placement = null) {
        // Tenga en cuenta que placement solo se usa en 'middle', p. ej. un módulo con nombre
        if ( $sortorder < 0 || $sortorder > 9 ) {
            trigger_error('$sortorder must be between 0 and 9 in component->addguielem()');
            return;
        }

        switch ($section) {
            case '_top':
                $this->_guielems_top[$sortorder][] = $guielem;
                break;
            case '_bottom':
                $this->_guielems_bottom[$sortorder][] = $guielem;
                break;
            default:
                $this->_guielems_middle[$section][$sortorder][] = $guielem;
                if (!isset($this->_guielems_middle[$section]['placement'])) {
                    if ($placement === null) {
                        $this->_guielems_middle[$section]['placement'] = $sortorder;
                    } else {
                        $this->_guielems_middle[$section]['placement'] = $placement;
                    }
                }
                break;
        }
        
        $this->_sorted_guielems = false;
    }

    function delguielem($section, $elemname) {
        switch ($section) {
            case '_top':
                    foreach ($this->_guielems_top as $index1 => $elements) {
                        foreach ($elements as $index2 => $element) {
                            if ($element->_elemname == $elemname) {
                                unset($this->_guielems_top[$index1][$index2]);
                                return true;
                            }
                        }
                    }
                break;
            case '_bottom':
                    foreach ($this->_guielems_bottom as $index1 => $elements) {
                        foreach ($elements as $index2 => $element) {
                            if ($element->_elemname == $elemname) {
                                unset($this->_guielems_bottom[$index1][$index2]);
                                return true;
                            }
                        }
                    }
                break;
            default:
                    if (isset($this->_guielems_middle[$section])) {
                        foreach ($this->_guielems_middle[$section] as $index1 => $elements) {
                            foreach ($elements as $index2 => $element) {
                                if ($element->_elemname == $elemname) {
                                    unset($this->_guielems_bottom[$index1][$index2]);
                                    return true;
                                }
                            }
                        }
                    }
            }
        return false;
    }

    function addjsfunc($function, $jstext, $sortorder = 5) {
        if ( $sortorder < 0 || $sortorder > 9 ) {
            trigger_error('$sortorder must be between 0 and 9 in component->addjsfunc()');
            return;
        }
        
        $this->_jsfuncs[$function][$sortorder][] = $jstext;
        
        $this->_sorted_jsfuncs = false;
    }

    function addguifunc($function, $sortorder = 5) {
        if ( $sortorder < 0 || $sortorder > 9 ) {
                trigger_error('$sortorder must be between 0 and 9 in component->addguifunc()');
                return;
        }
        if ( !function_exists($function) ) {
            trigger_error("$function does not exist");
            return;
        }

        $this->_guifuncs[$sortorder][] = $function;

        $this->_sorted_guifuncs = false;
    }

    function addprocessfunc($function, $sortorder = 5) {
        if ( $sortorder < 0 || $sortorder > 9 ) {
                trigger_error('$sortorder must be between 0 and 9 in component->addprocessfunc()');
                return;
        }
        if ( !function_exists($function) ) {
            trigger_error("$function does not exist");
            return;
        }

        $this->_processfuncs[$sortorder][] = $function;

        $this->_sorted_processfuncs = false;
    }

    function addoptlist($listname, $sort = true) {
        if ( (isset($listname) ? $listname : '') == '') {
            trigger_error('missing $listname in component->addoptlist()');
            return;
        } elseif (isset($this->_lists[$listname]) && is_array($this->_lists[$listname]) ) {
            trigger_error("list $listname already exists");
        }
        
        // ¿esta lista necesita ordenarse?
        $this->_lists[$listname]['sort'] = $sort;
        // realmente nada, pero aquí habrá un array después de addlistitem
        $this->_lists[$listname]['array'] = array();
    }
    
    function setoptlistopts($listname, $opt, $val) {
        $this->_lists[$listname][$opt] = $val;
    }
    
    function addoptlistitem($listname, $value, $text, $uselang = true) {
        // se debe agregar la lista antes de usarla
        if ( !isset($this->_lists[$listname]) ) {
            $this->addoptlist($listname);
        }

        // agregar el elemento
        $this->_lists[$listname]['array'][] = array('text' => $text, 'value' => $value);
    }
    
    function getoptlist($listname) {
        if ( isset($this->_lists[$listname]['array']) ) {
            // ordenar el array por texto
            if ( $this->_lists[$listname]['sort'] ) {
                asort($this->_lists[$listname]['array']);
            }

            // ¡y devolverlo!
            return $this->_lists[$listname]['array'];
        } else {
            trigger_error("'$listname' does not exist in component->getoptlist()");
            return null;
        }
    }
    
    function addgeneralarray($arrayname) {
        if ( (isset($arrayname) ? $arrayname : '') == '') {
            trigger_error('missing $arrayname in component->addarray()');
            return;
        } elseif ( isset($this->_lists[$arrayname]) && is_array($this->_lists[$arrayname]) ) {
            trigger_error("array $arrayname already exists");
        }
        
        // realmente nada, pero aquí habrá un array después de addlistitem
        $this->_lists[$arrayname] = array();
    }
    
    function addgeneralarrayitem($arrayname, $arraykey, $item) {
        if ( !isset($this->_lists[$arrayname]) ) {
            $this->addgeneralarray($arrayname);
        }
        
        $this->_lists[$arrayname][$arraykey] = $item;
    }
    
    function getgeneralarray($arrayname) {
        if ( isset($this->_lists[$arrayname]) ) {
            return $this->_lists[$arrayname];
        } else {
            trigger_error("'$arrayname' does not exist in component->getgeneralarray()");
            return null;
        }
    }
    
    function getgeneralarrayitem($arrayname, $arraykey) {
        if ( isset($this->_lists[$arrayname][$arraykey]) ) {
            return $this->_lists[$arrayname][$arraykey];
        } else {
            trigger_error("'$arraykey' does not exist in array '$arrayname'");
            return null;
        }
    }
    
    function sortguielems() {
        // ordenar los elementos gui superiores
        if ( is_array($this->_guielems_top) )
            ksort($this->_guielems_top);
        
        // ordenar los elementos gui intermedios
        if ( is_array($this->_guielems_middle) ) {
            foreach ( array_keys($this->_guielems_middle) as $section ) {
                ksort($this->_guielems_middle[$section]);
            }
            ksort($this->_guielems_middle);
        }
                
        // ordenar los elementos gui inferiores
        if ( is_array($this->_guielems_top) )
            ksort($this->_guielems_top);
        
        
        $this->_sorted_guielems = true;
    }
    
    function sortjsfuncts() {
        // ordenar las funciones js
        if ( is_array($this->_jsfuncs) ) {
            foreach ( array_keys($this->_jsfuncs) as $function ) {
                ksort($this->_jsfuncs[$function]);
            }
            ksort($this->_jsfuncs);
        }
        
        $this->_sorted_jsfuncs = true;    
    }

    function sortguifuncs() {
        // ordenar las funciones process
        if ( is_array($this->_guifuncs) ) {
            ksort($this->_guifuncs);
        }

        $this->_sorted_guifuncs = true;
    }

    function sortprocessfuncs() {
        // ordenar las funciones process
        if ( is_array($this->_processfuncs) ) {
            ksort($this->_processfuncs);
        }

        $this->_sorted_processfuncs = true;
    }
    
    function generateconfigpage($itemid) {
        $htmlout = '';
        $formname = "frm_$this->_compname";
        $hasoutput = false;
        
        if ( !$this->_sorted_guielems ) 
            $this->sortguielems();


        // Inicio del formulario

        // PHP_SELF incluye la ruta adicional (PATH_INFO) que escribe el navegador. La opción form_action
        // también es una URL (no HTML): ambas se escapan para el atributo.
        $form_action = htmlspecialchars(isset($this->_opts['form_action']) ? $this->_opts['form_action'] : $_SERVER['PHP_SELF'], ENT_QUOTES, 'UTF-8');
        $htmlout .= "<form class=\"popover-form checksubmit\" data-target=\"$formname\" name=\"$formname\" id=\"$formname\" action=\"".$form_action."\" method=\"post\" onsubmit=\"return ".$formname."_onsubmit(this);\">\n";
        $htmlout .= "<input type=\"hidden\" name=\"display\" value=\"$this->_compname\" />\n";
        $htmlout .= "<input type=\"hidden\" name=\"type\" value=\"$this->_type\" />\n\n";

        // Inicio de la tabla
        $htmlout .= "<table class='table is-borderless is-narrow'><!-- start of table $formname -->\n";

        $mitabindex = 0;
        $autofocus  = 1;

        // Elementos Gui / validación JavaScript, parte
        // superior
        if ( is_array($this->_guielems_top) ) {
            $hasoutput = true;
            foreach ( array_keys($this->_guielems_top) as $sortorder ) {
                foreach ( array_keys($this->_guielems_top[$sortorder]) as $idx ) {
                    $elem    = $this->_guielems_top[$sortorder][$idx];
                    $tmphtml = $elem->generatehtml();
                    // reemplazar cada {tabindex} por un valor incremental
                    do {
                        $pos = strpos($tmphtml, '{tabindex}');
                        if ($pos !== false) {
                            $mitabindex++;
                            $tmphtml = substr_replace($tmphtml, $mitabindex, $pos, 10);
                        }
                    } while($pos!==false);
                    $htmlout .= $tmphtml;
                    $this->addjsfunc('onsubmit(theForm)', $elem->generatevalidation());
                }
            }
        }

        // Parte intermedia
        if ( is_array($this->_guielems_middle) ) {
            $hasoutput = true;
            for ($placement = 0; $placement < 10; $placement++) {
                foreach ( array_keys($this->_guielems_middle) as $section ) {
                    if ($this->_guielems_middle[$section]['placement'] !== $placement)
                        continue;
                    // Encabezado de $section
                    $htmlout .= "\t<tr class=\"guielToggle\" data-toggle_class=\"".preg_replace('/[^A-Za-z]/', '' ,$section)."\">\n";
                    $htmlout .= "\t\t<td colspan=\"2\">";
                    if ($section) {
                        $mysec = preg_replace('/[^A-Za-z]/', '' ,$section);
                        $state = isset($this->_opts[$mysec]['guielToggle']) && $this->_opts[$mysec]['guielToggle'] == false
                            ? '<i class="fa fa-plus-square-o"></i> ' : '<i class="fa fa-minus-square-o"></i> ';
                        $htmlout .= "<h5>" 
                                . "<span class=\"guielToggleBut\">$state</span>" 
                                . __($section) 
                                . "</h5>";
                    }

                    $htmlout .= "</td>\n";
                    $htmlout .= "\t</tr>\n";
                    
                    // Elementos
                    foreach ( array_keys($this->_guielems_middle[$section]) as $sortorder ) {
                        if ($sortorder == 'placement') 
                            continue;
                        foreach ( array_keys($this->_guielems_middle[$section][$sortorder]) as $idx ) {
                            $elem = $this->_guielems_middle[$section][$sortorder][$idx];
                            $tmphtml = $elem->generatehtml(preg_replace('/[^A-Za-z]/', '' ,$section));

                            // reemplazar cada {tabindex} por un valor incremental
                            do {
                                $pos = strpos($tmphtml, '{tabindex}');
                                if ($pos !== false) {
                                    $mitabindex++;
                                    $tmphtml = substr_replace($tmphtml, $mitabindex, $pos, 10);
                                }
                            } while($pos!==false);

                            if($autofocus==1) {
                                if(preg_match("/<input/",$tmphtml) && !preg_match("/hidden/",$tmphtml)) {
                                    $tmphtml = preg_replace("/<input/","<input autofocus",$tmphtml);
                                    $autofocus++;
                                }
                            }
                            $htmlout .= $tmphtml;
                            $this->addjsfunc('onsubmit(theForm)', $elem->generatevalidation());
                        }
                    }
                }
            }
            // Espaciador antes de la parte inferior
            if ( is_array($this->_guielems_bottom) ) {
                $htmlout .= "\t<tr>\n";
                $htmlout .= "\t\t<td colspan=\"2\">";
                $htmlout .= "</td>\n";
                $htmlout .= "\t</tr>\n";
            }
        }

        // Parte inferior
        if ( is_array($this->_guielems_bottom) ) {
            $hasoutput = true;
            foreach ( array_keys($this->_guielems_bottom) as $sortorder ) {
                foreach ( array_keys($this->_guielems_bottom[$sortorder]) as $idx ) {
                    $elem = $this->_guielems_bottom[$sortorder][$idx];
                    $tmphtml = $elem->generatehtml();
                    // reemplazar cada {tabindex} por un valor incremental
                    do {
                        $pos = strpos($tmphtml, '{tabindex}');
                        if ($pos !== false) {
                            $mitabindex++;
                            $tmphtml = substr_replace($tmphtml, $mitabindex, $pos, 10);
                        }
                    } while($pos!==false);
                    $htmlout .= $tmphtml;
                    $this->addjsfunc('onsubmit(theForm)', $elem->generatevalidation());
                }
            }
        }
        
        // Fin de la tabla

        $htmlout .= "</table><!-- end of table $formname -->\n\n";

        // Fin del formulario
        $htmlout .= "\n</form>\n\n";

        if ( !$this->_sorted_jsfuncs )
            $this->sortjsfuncts();

        // Las funciones JS deben ser globales, no específicas del fragmento; ponerlas antes del div de contenido (unpoly.js)
        $htmlout .= "<script>\n";
        if ( is_array($this->_jsfuncs) ) {
            foreach ( array_keys($this->_jsfuncs) as $function ) {
                // Funciones
                $htmlout .= "function ".$formname."_$function {\n";
                foreach ( array_keys($this->_jsfuncs[$function]) as $sortorder ) {
                    foreach ( array_keys($this->_jsfuncs[$function][$sortorder]) as $idx ) {
                        $func = $this->_jsfuncs[$function][$sortorder][$idx];
                        $htmlout .= ( isset($func) ) ? "$func" : '';
                    }
                }
                if ( $function == 'onsubmit(theForm)' )
                    $htmlout .= "\t\$.LoadingOverlay('show');\n";
                    $htmlout .= "\treturn true;\n";
                $htmlout .= "}\n";
            }
        }
        // toast js_display_confirmation
        $htmlout .= js_display_confirmation_toasts();
        $htmlout .= "</script>\n";

        $htmlout .= "</div> <!-- end 'content' div -->\n"; // fin del div de contenido

        // No poner un botón de envío si no se generaron campos de formulario
        //
        if (guielement::getformfields()) {
            $tmphtml = form_action_bar($itemid,$formname,$this->_delete_disabled);
            // reemplazar cada {tabindex} por un valor incremental
            do {
                $pos = strpos($tmphtml, '{tabindex}');
                if ($pos !== false) {
                    $mitabindex++;
                    $tmphtml = substr_replace($tmphtml, $mitabindex, $pos, 10);
                }
            } while($pos!==false);
            $htmlout .= $tmphtml;
        }
    
        if ( $hasoutput ) {
            return $htmlout;
        } else {
            return '';
        }
    }

    function processconfigpage() {
        if ( !$this->_sorted_processfuncs )
            $this->sortprocessfuncs();

        if ( is_array($this->_processfuncs) ) {
            foreach ( array_keys($this->_processfuncs) as $sortorder ) {
                foreach ( $this->_processfuncs[$sortorder] as $func ) {
                    $func($this->_compname);
                }
            }
        }
    }
    
    function buildconfigpage() {
        if ( !$this->_sorted_guifuncs ) {
            $this->sortguifuncs();
        }

        if ( is_array($this->_guifuncs) ) {
            foreach ( array_keys($this->_guifuncs) as $sortorder ) {
                foreach ( $this->_guifuncs[$sortorder] as $func ) {
                    $modparts = explode("_",$func,2);
                    $thismod = $modparts[0];

                    modgettext::push_textdomain($thismod);
                    $func($this->_compname);
                    modgettext::pop_textdomain();
                }
            }
        }
    }

    function isequal($compname, $type) {
        return $this->_compname == $compname && $this->_type == $type;
    }
}

class guielement {
    var $_elemname;
    var $_html;
    var $_javascript;
    var $_opts;
    
    function __construct($elemname, $html = '', $javascript = '') {
        global $CC;
        // nombre que será la etiqueta id
        $this->_elemname = $elemname;

        // normalmente $html será la salida real de la página; obviamente aquí, en la clase base, no tiene sentido.
        // Esto implica, claro, que este constructor DEBE llamarse antes de cualquier código de constructor de clases hijas; de
        // lo contrario $html quedará en blanco
        $this->_html = $html;
        $this->_javascript = $javascript;
        

        $this->_opts = & $CC->_opts;
    }
    
    function generatehtml() {
        return $this->_html;
    }
    
    function generatevalidation() {
        return $this->_javascript;
    }
    static function gettabindex() {
        global $_guielement_tabindex;
        return ++$_guielement_tabindex;
    }
    function settabindex($new_tab) {
        global $_guielement_tabindex;
        $_guielement_tabindex = $new_tab;
    }
    function incrementfields() {
        global $_guielement_formfields;
        $_guielement_formfields++;
    }
    static function getformfields() {
        global $_guielement_formfields;
        return $_guielement_formfields;
    }
}

// Campo oculto. Este
// es un caso raro, ya que no es ni guiinput ni guitext.
/**
 * 
 * @param $table bool si este elemento está en una tabla o no. Por defecto es true.
*/
class gui_hidden extends guielement {
    function __construct($elemname, $currentvalue = '', $table=true) {
        // llamar al constructor de la clase padre
        guielement::__construct($elemname, '', '');
        
        $this->_html = "<input type=\"hidden\" name=\"$this->_elemname\" id=\"$this->_elemname\" value=\"" . htmlentities((string)$currentvalue) . "\">";
        
        // convertirlo en una fila nueva
        if($table) {
            $this->_html = "\t<tr class='is-hidden'>\n\t\t<td colspan=2>" . $this->_html . "</td>\n\t</tr>\n";
        }
    }
}

/*
************************************************************
** guiinput es la clase base de todos los campos de formulario **
************************************************************
*/

class guiinput extends guielement {
    var $currentvalue;
    var $prompttext;
    var $helptext;
    var $jsvalidation;
    var $jsvalidationtest;
    var $failvalidationmsg;
    var $canbeempty;
    
    var $html_input;
    
    function __construct($elemname, $currentvalue = '', $prompttext = '', $helptext = '', $jsvalidation = '', $failvalidationmsg = '', $canbeempty = true, $jsvalidationtest='') {

        // llamar al constructor de la clase padre
        guielement::__construct($elemname, '', '');
        
        // valor actual del campo
        $this->currentvalue = $currentvalue;
        // esto aparecerá en la columna izquierda
        $this->prompttext = $prompttext;
        // tooltip sobre prompttext (opcional)
        $this->helptext = $helptext;
        // campo de validación JavaScript sobre el elemento
        $this->jsvalidation = $jsvalidation;
        // prueba de validación JavaScript
        $this->jsvalidationtest = $jsvalidationtest;
        // Mensaje a usar si falla la validación anterior (se fuerza el uso de gettext)
        $this->failvalidationmsg = $failvalidationmsg;
        // ¿Puede estar vacío este campo?
        $this->canbeempty = $canbeempty;
        
        // este será el html que compone el elemento de entrada
        $this->html_input = '';
        guielement::incrementfields();
    }
    
    function generatevalidation() {
        $output = '';
        
        if ($this->jsvalidation != '' ) {
            // Un nombre como «includes[app-blacklist]» no es un identificador de JavaScript:
            // «theForm.includes[app-blacklist]» se leería como una resta. Esos campos se
            // buscan en theForm.elements; los demás conservan la forma de siempre.
            if (preg_match('/^[A-Za-z_$][A-Za-z0-9_$]*$/', $this->_elemname)) {
                $thefld = "theForm." . $this->_elemname;
            } else {
                $thefld = "theForm.elements['" . addcslashes($this->_elemname, "\\'") . "']";
            }
            if(!$this->jsvalidationtest){
                $thefldvalue = $thefld . ".value";
            }else{
                $thefldvalue =$this->jsvalidationtest;
            }
        
            if ($this->canbeempty) {
                $output .= "\tdefaultEmptyOK = true;\n";
            } else {
                $output .= "\tdefaultEmptyOK = false;\n";
            }

            $output .= "\tif (" . str_replace("()", "(" . $thefldvalue . ",theForm)", $this->jsvalidation) . ") \n";
            $output .= "\t\treturn warnInvalid(" . $thefld . ", \"" . $this->failvalidationmsg . "\");\n";
            $output .= "\n";
        }
        
        return $output;
    }
    
    function generatehtml($section='') {
        // esto crea efectivamente la plantilla usando prompttext y html_input;
        // se espera que la clase hija establezca $html_input
        
        $output = '';
        
        // iniciar nueva fila
        if ($section) {
            $mysec = preg_replace('/[^A-Za-z]/', '' ,$section);
            $output .= '<tr class="' . $section . '" '
                    . ((isset($this->_opts[$mysec]['guielToggle']) && $this->_opts[$mysec]['guielToggle'] == false) 
                        ? ' style="display:none" ' 
                        : '')
                    .' >' . "\n";
        } else {
            $output .= "\t<tr>\n";
        }

        // prompt en la primera columna
        $output .= "\t\t<td>";
        if ($this->helptext != '') {
            $output .= ipbx_label($this->prompttext,$this->helptext);
        } else {
            $output .= $this->prompttext;
        }
        $output .= "</td>\n";

        // entrada real en la segunda columna
        $extraclass = (preg_match("/js-copybtn/",$this->html_input))?"class=\"is-flex\"":"";
        $output .= "\t\t<td $extraclass>";
        $output .= $this->html_input;
        $output .= "</td>\n";
        
        // terminar esta fila
        $output .= "\t</tr>\n";
        
        return $output;
    }
}

// Cuadro de texto
class gui_textbox extends guiinput {
    function __construct($elemname, $currentvalue = '', $prompttext = '', $helptext = '', $jsvalidation = '', $failvalidationmsg = '', $canbeempty = true, $maxchars = 0, $disable=false, $extraclass='input w100') {
        // llamar al constructor de la clase padre
        $jsvalidationtest='';
        parent::__construct($elemname, $currentvalue, $prompttext, $helptext, $jsvalidation, $failvalidationmsg, $canbeempty, $jsvalidationtest);
                $html_input_extra = '';
                // Secretos, contraseñas y PIN: texto oculto hasta enfocar el campo o pasar el ratón
                if(preg_match("/(secret|password|pwd|pin)$/",$elemname)) {
                    $extraclass = ($extraclass<>'')?"$extraclass confidential":"confidential";
                }
                if(preg_match("/secret$/",$elemname)) {
                    $html_input_extra = "<p class='js-copybtn' title='".__('Copy to Clipboard')."'><i class='fa fa-clipboard fa-fw'></i></p>";
                } 

        $maxlength = ($maxchars > 0) ? " maxlength=\"$maxchars\"" : '';
        $disable_state = $disable ? 'disabled="disabled"':'';
        $this->html_input = "<input class='$extraclass' type=\"text\" name=\"$this->_elemname\" id=\"$this->_elemname\" size=\"35\" $disable_state $maxlength tabindex=\"{tabindex}\" value=\"" . htmlspecialchars((string)$this->currentvalue) . "\">".$html_input_extra;
    }
}

// Cuadro de texto con casilla de habilitar/deshabilitar al final
class gui_textbox_check extends gui_textbox {
    function __construct($elemname, $currentvalue = '', $prompttext = '', $helptext = '', $jsvalidation = '', $failvalidationmsg = '', $canbeempty = true, $maxchars = 0, $disable=false, $label='Enable', $disabled_value='DEFAULT', $check_enables='true') {
        // llamar al constructor de la clase padre
        if ($disable) {
            $currentvalue = $disabled_value;
        }
        parent::__construct($elemname, $currentvalue, $prompttext, $helptext, $jsvalidation, $failvalidationmsg, $canbeempty, $maxchars, $disable, 'input mr-2');

        $cb_state = $disable && $check_enables || !$disable && !$check_enables ? '':' CHECKED';

        $OnClickClass = "class=\"input_checkbox_toggle_" . ($check_enables ? 'false':'true') . " mr-1 ml-1\"";

        $cbid = $this->_elemname . '_cb';
        $this->html_input .= "<input type=\"checkbox\" name=\"$cbid\" id=\"$cbid\" data-disabled=\"$disabled_value\" {$OnClickClass}{$cb_state}> <label for=\"$cbid\">$label</label>\n";

    }
}

// Contraseña
class gui_password extends guiinput {
    function __construct($elemname, $currentvalue = '', $prompttext = '', $helptext = '', $jsvalidation = '', $failvalidationmsg = '', $canbeempty = true, $maxchars = 0, $disable=false) {
        // llamar al constructor de la clase padre
        $parent_class = get_parent_class($this);
        parent::__construct($elemname, $currentvalue, $prompttext, $helptext, $jsvalidation, $failvalidationmsg, $canbeempty);
        
        $maxlength = ($maxchars > 0) ? " maxlength=\"$maxchars\"" : '';
        $disable_state = $disable ? 'disabled="disabled"':'';
        $this->html_input = "<input type=\"password\" name=\"$this->_elemname\" id=\"$this->_elemname\" $disable_state $maxlength tabindex=\"{tabindex}\" value=\"" . htmlentities((string)$this->currentvalue) . "\">";
    }
}

// Cuadro de selección
class gui_selectbox extends guiinput {
    function __construct($elemname, $valarray, $currentvalue = '', $prompttext = '', $helptext = '', $canbeempty = true, $onchange = '', $disable=false, $class='componentSelect') {
        if (!is_array($valarray)) {
            trigger_error('$valarray must be a valid array in gui_selectbox');
            return;
        }
        
        // actualmente no hay funciones de validación disponibles para los cuadros de selección;
        // se usa el $canbeempty normal para indicar si se ofrece una opción en blanco
        $parent_class = get_parent_class($this);
        parent::__construct($elemname, $currentvalue, $prompttext, $helptext);

        $this->html_input = $this->buildselectbox($valarray, $currentvalue, $canbeempty, $onchange, $disable, $class);
    }
    
    // Construir el cuadro de selección
    function buildselectbox($valarray, $currentvalue, $canbeempty, $onchange, $disable, $class) {
        $output = '';
        $onchange = ($onchange != '') ? " onchange=\"$onchange\"" : '';
        
        $disable_state = $disable ? 'disabled="disabled"':'';
        $output .= "\n\t\t\t<select name=\"$this->_elemname\" id=\"$this->_elemname\" class=\"$class\" tabindex=\"{tabindex}\" $disable_state $onchange >\n";
        // incluir opción en blanco si hace falta
        if ($canbeempty)
            $output .= "<option value=\"\">&nbsp;</option>";            

        // construir las opciones
        foreach ($valarray as $item) {
            $itemvalue = (isset($item['value']) ? $item['value'] : '');
            $itemtext = (isset($item['text']) ? $item['text'] : '');
            $itemselected = ((string) $currentvalue == (string) $itemvalue) ? ' selected' : '';
            
            $output .= "\t\t\t\t<option value=\"$itemvalue\"$itemselected>$itemtext</option>\n";
        }
        $output .= "\t\t\t</select>\n\t\t";
        
        return $output;
    }
}

class gui_checkbox extends guiinput {
    function __construct($elemname, $checked=false, $prompttext='', $helptext='', $value='on', $post_text = '', $jsonclick = '', $disable=false) {
        $parent_class = get_parent_class($this);
        parent::__construct($elemname, '', $prompttext, $helptext);

        $itemchecked = $checked ? 'checked' : '';
        $disable_state = $disable ? 'disabled="disabled"' : '';
        $js_onclick_include = ($jsonclick != '') ? 'onclick="' . $jsonclick. '"' : '';

        $this->html_input = "<input type=\"checkbox\" name=\"$this->_elemname\" id=\"$this->_elemname\" $disable_state tabindex=\"{tabindex}\" value=\"$value\" $js_onclick_include $itemchecked/>$post_text\n";
    }
}

class gui_switch extends guiinput {
    function __construct($elemname, $checked=false, $prompttext='', $helptext='', $value='on', $post_text = '', $jsonclick = '', $disable=false) {
        $parent_class = get_parent_class($this);
        parent::__construct($elemname, '', $prompttext, $helptext);

        $itemchecked = $checked ? " checked='checked' " : '';
        $disable_state = $disable ? ' disabled="disabled" ' : '';
        $js_onclick_include = ($jsonclick != '') ? 'onclick="' . $jsonclick. '"' : '';

        $this->html_input = "<div class='field'><input type='checkbox' class='switch' id='$this->_elemname' name='$this->_elemname' value='$value' $itemchecked tabindex='{tabindex}' $js_onclick_include /><label style='height:auto; line-height:1em; padding-left:3em;' for='$this->_elemname'>&nbsp;</label></div>";

    }
}

class gui_radio extends guiinput {
    function __construct($elemname, $valarray, $currentvalue = '', $prompttext = '', $helptext = '', $disable=false) {
        if (!is_array($valarray)) {
            trigger_error('$valarray must be a valid array in gui_radio');
            return;
        }

        $parent_class = get_parent_class($this);
        parent::__construct($elemname, $currentvalue, $prompttext, $helptext);

        $this->html_input = $this->buildradiobuttons($valarray, $currentvalue, $disable);
    }
    
    function buildradiobuttons($valarray, $currentvalue, $disable=false) {
        $output = '';
        $output .= '<fieldset class="radio">';
        $output .= '<div class="radiotoggle">';

        
        $count = 0;
        foreach ($valarray as $item) {
            $itemvalue = (isset($item['value']) ? $item['value'] : '');
            $itemtext = (isset($item['text']) ? $item['text'] : '');
            $itemchecked = ((string) $currentvalue == (string) $itemvalue) ? ' checked="checked"' : '';
            
            $disable_state = $disable ? 'disabled="disabled"':'';
            $output .= "<input type=\"radio\" name=\"$this->_elemname\" id=\"$this->_elemname$count\" $disable_state tabindex=\"{tabindex}\" value=\"$this->_elemname=$itemvalue\"$itemchecked/><label for=\"$this->_elemname$count\">$itemtext</label>\n";
            $count++;
        }
        $output .= '</div>';
        $output .= '</fieldset>';
        return $output;
    }
}

class gui_drawselects extends guiinput {
    function __construct($elemname, $index, $dest, $prompttext = '', $helptext = '', $required = false, $failvalidationmsg='', $nodest_msg='') {
        $parent_class = get_parent_class($this);
        $jsvalidation = isset($jsvalidation) ? $jsvalidation : '';
        $jsvalidationtest = isset($jsvalidationtest) ? $jsvalidationtest : '';
        parent::__construct($elemname, '', $prompttext, $helptext, $jsvalidation, $failvalidationmsg, '', $jsvalidationtest);
        
        $this->html_input=drawselects($dest, $index, false, false, $nodest_msg, $required);

        //asociar un valor a este elemento para poder encontrar su valor
        $this->html_input.="<input type=hidden name='$elemname' id='$elemname' value='goto".$index."'/>\n";
    }    
}

class gui_textarea extends guiinput {
    function __construct($elemname, $currentvalue = '', $prompttext = '', $helptext = '', $jsvalidation = '', $failvalidationmsg = '', $canbeempty = true, $maxchars = 0) {
        // llamar al constructor de la clase padre
        $parent_class = get_parent_class($this);
        parent::__construct($elemname, $currentvalue, $prompttext, $helptext, $jsvalidation, $failvalidationmsg, $canbeempty);
        
        $maxlength = ($maxchars > 0) ? " maxlength=\"$maxchars\"" : '';
    
        $list = explode("\n",$this->currentvalue);
        $rows = count($list); 
        $rows = (($rows > 20) ? 20 : $rows);

        $this->html_input = "<textarea rows=\"$rows\" cols=\"24\" name=\"$this->_elemname\" id=\"$this->_elemname\"$maxlength>" . htmlentities((string)$this->currentvalue) . "</textarea>";
    }
}

/*
************************************************************
** guitext es la clase base de todos los campos de texto (p. ej. h1) **
************************************************************
*/

class guitext extends guielement {
    var $html_text;

    function __construct($elemname, $html_text = '') {
        // llamar al constructor de la clase padre
        guielement::__construct($elemname, '', '');
        
        $this->html_text = $html_text;
    }
    
    function generatehtml($section = '') {
        // esto crea efectivamente la plantilla usando html_text;
        // se espera que la clase hija establezca $html_text
        
        $output = '';
        
        // iniciar nueva fila
        if ($section) {
            $mysec = preg_replace('/[^A-Za-z]/', '' ,$section);
            $output .= '<tr class="' . $section . '" '
                    . ((isset($this->_opts[$mysec]['guielToggle']) && $this->_opts[$mysec]['guielToggle'] == false) 
                        ? ' style="display:none" ' 
                        : '')
                    .' >' . "\n";
        } else {
            $output .= "\t<tr>\n";
        }
        

        // entrada real en la segunda columna
        $output .= "\t\t<td colspan=\"2\">";
        $output .= $this->html_text;
        $output .= "</td>\n";
        
        // terminar esta fila
        $output .= "\t</tr>\n";
        
        return $output;
    }    
}

// Etiqueta: básicamente solo texto
class gui_label extends guitext {
    function __construct($elemname, $text, $uselang = true, $extraclass='') {
        // llamar al constructor de la clase padre
        $parent_class = get_parent_class($this);
        parent::__construct($elemname, $text);
        
        // aquí no hace falta nada realmente, ya que es solo el texto que se
        // pasó, pero supongo que deberíamos hacer algo con el nombre del elemento
        $this->html_text = "<span class='box $extraclass' id=\"$this->_elemname\">$text</span>";
    }
}

// Encabezado principal de la página
class gui_pageheading extends guitext {
    function __construct($elemname, $text, $uselang = true, $help='') {
        // llamar al constructor de la clase padre
        $parent_class = get_parent_class($this);
        parent::__construct($elemname, $text);

        // H2
        if($help!='') {
            $this->html_text = "<div class='is-flex'><h2 id=\"$this->_elemname\">$text</h2>".$help."</div>";
        } else {
            $this->html_text = "<h2 id=\"$this->_elemname\">$text</h2>";
        }
    }
}

// Encabezado de segundo nivel / subencabezado
class gui_subheading extends guitext {
    function __construct($elemname, $text, $uselang = true) {
        // llamar al constructor de la clase padre
        $parent_class = get_parent_class($this);
        parent::__construct($elemname, $text);

        // H3
        $this->html_text = "<h3 id=\"$this->_elemname\">$text</h3>";        
    }
}

// URL / Enlace
class gui_link extends guitext {
    function __construct($elemname, $text, $url, $uselang = true) {
        
        // llamar al constructor de la clase padre
        $parent_class = get_parent_class($this);
        parent::__construct($elemname, $text);

        // Etiqueta A
        $this->html_text = "<a class='button is-rounded is-small' href=\"$url\" id=\"$this->_elemname\">$text</a>";
    }
}
class gui_link_label extends guitext {
    function __construct($elemname, $text, $tooltip, $uselang = true) {
        // llamar al constructor de la clase padre
        $parent_class = get_parent_class($this);
        parent::__construct($elemname, $text);

        // Etiqueta A
        $this->html_text = "<div class='tag is-success is-light'><a href='#' id='".$this->_elemname."' class='info'>$text:<span>$tooltip</span></a></div>";

    }
}

?>
