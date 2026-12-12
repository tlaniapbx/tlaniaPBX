<?php
/* $Id:$ */

//usado para obtener información del módulo
function dialplaninjection_getmodulevalue($id) {
    global $db;
    $sql = "select value from dialplaninjection_module where id = '$id'";
    $results = $db->getAll($sql);
    if(DB::IsError($results))
        $results = null;
    return isset($results)?$results[0][0]:null;
}

//usado para obtener información del módulo
function dialplaninjection_setmodulevalue($id,$value) {
    global $db;
    $sql = "update dialplaninjection_module set value = '$value' where id = '$id'";
    $db->query($sql);
}

//después de crear el dialplan y dejarlo listo
function dialplaninjection_hookGet_config($engine) {
    global $db;
    global $ext;
    switch($engine) {
    case 'asterisk':

        break;
    }
}

//
function dialplaninjection_getinjections() {
    global $db;
    $tmparray=array();
    $sql = "select id, description, exten from dialplaninjection_dialplaninjections order by description";
    $results = $db->getAll($sql);
    if(DB::IsError($results))
        $results = array();   // PHP 8: foreach sobre null genera una advertencia
    foreach ($results as $val) {
        $exten = ($val[2])?'('.$val[2].') ':'';
        $tmparray[] = array($val[0], $exten.$val[1]);
    }
    return $tmparray;
}

//
function dialplaninjection_getcommands($injectionid) {
    global $db;
    $sql = "select id, command, sort from dialplaninjection_commands where injectionid = $injectionid order by sort";
    $results = $db->getAll($sql);
    if(DB::IsError($results))
        $results = array();   // PHP 8: foreach sobre null genera una advertencia
    $tmparray = array();
    foreach ($results as $val)
        $tmparray[] = array($val[0], $val[1], $val[2]);
    return $tmparray;
}

//obtener las etiquetas de línea de la inyección especificada para los destinos
function dialplaninjection_getcommandlabels($injectionid) {
    global $db;
    $sql = "SELECT substring(command,2,instr(command,'),')-2) as label FROM dialplaninjection_commands WHERE dialplaninjection_commands.injectionid = $injectionid and substring(command,1,1) = '(' and  substring(command,2,instr(command,'),')-2) <> ''";
    $results = $db->getAll($sql);
    if(DB::IsError($results))
        $results = array();   // PHP 8: foreach sobre null genera una advertencia
    $tmparray = array();
    foreach ($results as $val)
        $tmparray[] = array($val[0]);
    return $tmparray;
}

//
function dialplaninjection_commandtypes() {
    global $db;
    $sql = "select command, description from dialplaninjection_commands_list order by description";
    $results = $db->getAll($sql);
    if(DB::IsError($results))
        $results = array();   // PHP 8: foreach sobre null genera una advertencia
    $tmparray = array();
    foreach ($results as $val) {
        // Festival ya no se ofrece (la fila puede seguir en la tabla hasta reinstalar el módulo)
        if (stripos((string)$val[0], 'Festival(') === 0) {
            continue;
        }
        $tmparray[] = array($val[0], $val[1]);
    }
    return $tmparray;
}

//permitir que la recarga obtenga nuestra configuración
//
function dialplaninjection_get_config($engine) {
    global $ext;
    switch($engine) {
    case 'asterisk':
        global $db;
        $ext->addInclude('from-internal-additional','ext-injections',_dgettext('dialplaninjection','Dialplan Injection'));
        $sql = "select id, description, destination, exten from dialplaninjection_dialplaninjections";
        $results = $db->getAll($sql);
        if(DB::IsError($results))
            $results = array();   // PHP 8: foreach sobre null genera una advertencia
        foreach ($results as $val) {
            $injection = $val[0];

            $ext->_exts['ext-injections'][] = null;
            //        $ext->_exts['dialplaninjections'][] = null;
            //        $ext->addInclude('dialplaninjections','injection-'.$injection);
            if ($val[3]) {
                $pattern = trim($val[3]);
                // quitar los espacios en blanco
                if ($pattern <> "") {
                    // quitar los guiones bajos iniciales (eso se hace en el backend)
                    if ($pattern[0] == "_") $pattern = substr($pattern,1);
                    if (false !== ($pos = strpos($pattern,"|"))) {
                        // tenemos un | que significa no pasar los dígitos
                        // (es decir, 9|NXXXXXX debe usar el patrón _9NXXXXXX pero pasar solo NXXXXXX, sin el 9 inicial)

                        $pattern = str_replace("|","",$pattern); // quitar todos los |
                        $exten = "EXTEN:".$pos; // cortar el dígito inicial
                    } else {
                        // pasamos el número marcado completo tal cual
                        $exten = "EXTEN";
                    }

                    if (!preg_match("/^[0-9*]+$/",$pattern)) {
                        // nota: # no está aquí, ya que asterisk no lo reconoce como un dígito normal, por lo que requiere coincidencia con patrón _

                        // no son estrictamente dígitos, así que debe tener patrones; anteponer _
                        $pattern = "_".$pattern;
                    }
                    //                $ext->add('ext-injections', $val[3], '', new ext_goto('1','injection-'.$injection, 'dialplaninjections'));
                    $ext->addInclude('ext-injections','ext-injection-'.$injection);
                    $ext->add('ext-injection-'.$injection,$pattern, '', new ext_goto('1','${'.$exten.'}','injection-'.$injection));
                }
            }
            //        $ext->add('dialplaninjections', 'injection-'.$injection, '', new ext_noop('Entering Injection: '.$val[1]));
            $ext->add('injection-'.$injection, '_.', '', new ext_noop('Entering Injection: '.$val[1]));
            $sql = "select command from dialplaninjection_commands where injectionid = $injection order by sort";
            $results2 = $db->getAll($sql);
            if(DB::IsError($results2))
                $results2 = null;
            foreach ($results2 as $command) {
                if (substr($command[0],0,1) == '(') {
                    $pos = strpos($command[0],'),');
                    if ($pos === false) {
                        $cmdtext = $command[0];
                        $cmdlabel = '';
                    } else {
                        $cmdtext = substr($command[0],$pos + 2);
                        $cmdlabel = substr($command[0],1,$pos - 1);
                    }
                } else {
                    $cmdtext = $command[0];
                    $cmdlabel = '';
                }
                //            $ext->add('dialplaninjections', 'injection-'.$injection, '', new extension($command[0]));
                $ext->add('injection-'.$injection, '_.', $cmdlabel, new extension($cmdtext));
            }
            $goto = explode(',',$val[2]);
            //        $ext->add('dialplaninjections', 'injection-'.$injection, '', new ext_goto($goto[2],$goto[1],$goto[0]));
            $ext->add('injection-'.$injection, '_.', '', new ext_goto($goto[2],$goto[1],$goto[0]));
            $ext->add('injection-'.$injection,'h', '', new ext_macro('hangupcall'));
        }
        break;
    }
}

// devuelve un arreglo asociativo con las claves 'destination' y 'description'
// permite elegir dialplaninjection como destinos
function dialplaninjection_destinations() {
    $injections =  dialplaninjection_getinjections();
    $extens = array();
    if (is_array($injections)) {
        foreach ($injections as $r) {
            //            $extens[] = array('destination' => 'dialplaninjections,injection-'.$r[0].',1', 'description' => $r[1]);
            $extens[] = array('destination' => 'injection-'.$r[0].',${EXTEN},1', 'description' => $r[1]);
            $labels = dialplaninjection_getcommandlabels($r[0]);
            foreach ($labels as $label) {
                $extens[] = array('destination' => 'injection-'.$r[0].',${EXTEN},'.$label[0], 'description' => $r[1].'-'.$label[0]);
            }
        }
    }

    return $extens;
}


//---------------------------------------------

//auxiliar de la página dialplaninjection
//usamos estilos de la gui, por lo que hay muy poco en la página
//
function dialplaninjection_configpageinit($dispnum) {
    global $currentcomponent;
    switch ($dispnum) {
    case 'dialplaninjection':
        $commandslist = dialplaninjection_commandtypes();
        foreach ($commandslist as $val) {
            $currentcomponent->addoptlistitem('commandslist', $val[0], $val[1]);
        }
        $currentcomponent->setoptlistopts('commandslist', 'sort', false);
        $currentcomponent->addguifunc('dialplaninjection_configpageload');
        $currentcomponent->addprocessfunc('dialplaninjection_configprocess', 5);
        break;
    }
}

//renderizar realmente la página de dialplaninjection
function dialplaninjection_configpageload() {
    global $currentcomponent;
    $extdisplay = isset($_REQUEST['extdisplay'])?$_REQUEST['extdisplay']:null;
    $action= isset($_REQUEST['action'])?$_REQUEST['action']:null;
    if ($action == 'delete') {
        //$currentcomponent->addguielem('_top', new gui_pageheading('title', __("Injection").": $extdisplay"." deleted!", false), 0);
        $_SESSION['msg']=base64_encode(_dgettext('amp','Item has been deleted'));
        $_SESSION['msgtype']='warning';
        $_SESSION['msgtstamp']=time();
        redirect_standard();
    }
    else
    {
        //es necesario obtener el nombre/tipo de la página dinámicamente
        $descerr = __('Description must be alpha-numeric and may not be left blank!');
        //exten también debería tener una función js para verificar el rango; en espera por ahora porque ahora se permiten patrones.
        $extenerr = 'Extension must be a dial pattern!';
        $query = ($_SERVER['QUERY_STRING'])?$_SERVER['QUERY_STRING']:'type=setup&display=dialplaninjection&extdisplay='.$extdisplay;
        $info = '';
        if (!$extdisplay) {
            $currentcomponent->addguielem('_top', new gui_pageheading('title', __("Add Injection"), false), 0);
            $currentcomponent->addguielem(_dgettext('amp','General Settings'), new gui_textbox('description', '', __('Description'), __('This will display as the name of this injection.'), '!isAlphanumeric() || isWhitespace()', $descerr, false), 1);
            $currentcomponent->addguielem(_dgettext('amp','General Settings'), new gui_textbox('extension', '', __('Extension'), __('If selected, will allow dialing this injection directly. (May be left blank and may be a pattern. You may use a pipe | to strip the preceeding digits.)'), '!isDialpattern()', $extenerr, true), 1);
            $selhtml = drawselects(null,0);
            $currentcomponent->addguielem(__('Destination'), new guielement('dest0', $selhtml, ''),4);
        }
        else
        {
            $savedinjection = dialplaninjection_get($extdisplay);
            $description = $savedinjection[1];
            $injection = $savedinjection[0];
            $destination = $savedinjection[2];
            $exten = $savedinjection[3];
            $selhtml = drawselects($destination ,0);
            $currentcomponent->addguielem(__('Destination'), new guielement('dest0', $selhtml, ''),4);
            $currentcomponent->addguielem('_top', new gui_hidden('extdisplay', $injection));
            $currentcomponent->addguielem('_top', new gui_pageheading('title', __("Edit Injection").": $description", false), 0);
            $currentcomponent->addguielem(_dgettext('amp','General Settings'), new gui_textbox('description', $description, __('Description'), __('This will display as the name of this injection.'), '!isAlphanumeric() || isWhitespace()', $descerr, false), 1);
            $currentcomponent->addguielem(_dgettext('amp','General Settings'), new gui_textbox('extension', $exten, __('Extension'), __('If selected, will allow dialing this injection directly. (May be left blank and may be a pattern. You may use a pipe | to strip the preceeding digits.)'), '!isDialpattern()', $extenerr, true), 1);
            $cmdlist = dialplaninjection_getcommands($injection);
            $cmdtext='';
            foreach ($cmdlist as $val) {
                //                $currentcomponent->addguielem('Commands', new gui_textbox('commands['.$val[0].']', $val[1], 'Command', 'This command will be injected into the dialplan.', '','', false),3);
                $cmdtext .= $val[1]."\n";
            }
            $commandsdesc = __('These command will be injected into the dialplan. There is no need to type the extension or priority, just type the commands.');
            $commandshtml = '<tr><td valign="top"><a href="#" class="info">'.__('Commands').'<span>'.$commandsdesc.'</span></a></td><td><textarea class="textarea" wrap="off" id="commands" name="commands">'.$cmdtext.'</textarea></td></tr>';
            $currentcomponent->addguielem(__('Commands'), new guielement('commandsbox',$commandshtml,''), 3);
            $currentcomponent->addguielem(__('Commands'), new gui_selectbox('newcommand', $currentcomponent->getoptlist('commandslist'), '', __('New Command'), __('Choose a command type from the list and submit to add a new command.'),true,"javascript:document.frm_dialplaninjection.commands.value += '\\n' + document.frm_dialplaninjection.newcommand.options[document.frm_dialplaninjection.newcommand.selectedIndex].value;",false,'componentSelectSearch'));
        }
    }
    $currentcomponent->addguielem('_top', new gui_hidden('action', ($extdisplay ? 'edit' : 'add')));
}

//manejar el botón de envío de la página de dialplaninjections
function dialplaninjection_configprocess() {
    $action= isset($_REQUEST['action'])?$_REQUEST['action']:null;
    $injection= isset($_REQUEST['extdisplay'])?$_REQUEST['extdisplay']:null;
    $description= isset($_REQUEST['description'])?$_REQUEST['description']:null;
    $exten= isset($_REQUEST['extension'])?$_REQUEST['extension']:null;
    $commands= isset($_REQUEST['commands'])?$_REQUEST['commands']:null;
    $destination= isset($_REQUEST["goto0"])?$_REQUEST[$_REQUEST['goto0']]:null;

    //addslashes
    switch ($action) {
    case 'add':
        dialplaninjection_add($description,$destination, $exten);
        $_SESSION['msg']=base64_encode(_dgettext('amp','Item has been added'));
        $_SESSION['msgtype']='success';
        $_SESSION['msgtstamp']=time();
        redirect_standard();
        break;
    case 'edit':
        dialplaninjection_edit($injection,$description,$destination, $exten);
        $arraycommands = explode("\n",$commands);
        dialplaninjection_editcommands($injection,$arraycommands);
        $_SESSION['msg']=base64_encode(_dgettext('amp','Item has been saved'));
        $_SESSION['msgtype']='success';
        $_SESSION['msgtstamp']=time();
        redirect_standard('extdisplay');
        break;
    case 'delete':
        dialplaninjection_del($injection);
        break;
    }
}

//recuperar una sola dialplaninjection para la página de dialplaninjection
function dialplaninjection_get($injection) {
    global $db;
    $sql = "select id, description, destination, exten from dialplaninjection_dialplaninjections where id = $injection";
    $results = $db->getAll($sql);
    if(DB::IsError($results)) {
        $results = null;
    }
    $tmparray = array($results[0][0], $results[0][1], $results[0][2], $results[0][3]);
    return $tmparray;
}

//agregar una nueva dialplaninjection para la página de dialplaninjection
function dialplaninjection_add($description, $destination, $exten) {
    global $db;
    $description = addslashes($description);
    $sql = "insert into dialplaninjection_dialplaninjections (description, destination, exten) values ('$description', '$destination', '$exten')";
    $db->query($sql);
    needreload();
}

//eliminar una sola dialplaninjection desde la página de dialplaninjection
function dialplaninjection_del($injection) {
    global $db;
    $sql = "delete from dialplaninjection_dialplaninjections where id = $injection";
    $db->query($sql);
    $sql = "delete from dialplaninjection_commands where injectionid = $injection";
    $db->query($sql);
    needreload();
}

//actualizar una sola dialplaninjection desde la página de dialplaninjection
function dialplaninjection_edit($injection,$description,$destination,$exten) {
    global $db;
    $description = addslashes($description);
    $exten = ((!isset($exten)) || ($exten == ''))?null:$exten;
    $sql = "update dialplaninjection_dialplaninjections set description = '$description', destination = '$destination', exten = '$exten' where id = $injection";
    $db->query($sql);
    needreload();
}

//agregar un nuevo comando para la página de dialplaninjection
function dialplaninjection_addcommand($injection,$command) {
    global $db;
    $command= addslashes($command);
    $sql = "insert into dialplaninjection_commands (injectionid, command) values ($injection, '$command')";
    $db->query($sql);
    needreload();
}

//actualizar los comandos de una sola dialplaninjection desde la página de dialplaninjection
function dialplaninjection_editcommands($injection,$commands) {
    global $db;
    $sql = "delete from dialplaninjection_commands where injectionid = $injection;";
    $db->query($sql);
    $sort=1;
    foreach ($commands as $val) {
        $val = trim($val);
        if (isset($val) && $val <> '') {
            $val= addslashes($val);
            $sql = "insert into dialplaninjection_commands (injectionid, command, sort) VALUES ($injection, '$val', $sort);";
            $db->query($sql);
            $sort=$sort+1;
        }
    }
    needreload();
}

?>
