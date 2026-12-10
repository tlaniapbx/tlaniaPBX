<?php /* $Id */
/*
 * Tlania PBX
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Modified by Tlania: product name changed to Tlania; comments translated to Spanish; security and SQL fixes; bug fixes.
 * Modifications Copyright (c) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: Copyright 2022 Issabel Foundation
 * SPDX-FileCopyrightText: Copyright 2013 Schmooze Com Inc.
 * SPDX-FileCopyrightText: Copyright (C) 2006 WeBRainstorm S.r.l. (ask@webrainstorm.it)
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
if (!defined('TLANIAPBX_IS_AUTH')) { die('No direct script access allowed'); }
//	License for all code of this IssabelPBX module can be found in the license file inside the module directory
//	Copyright 2022 Issabel Foundation
//	Copyright 2013 Schmooze Com Inc.
//  Copyright (C) 2006 WeBRainstorm S.r.l. (ask@webrainstorm.it)
//

$tabindex = 0;
isset($_REQUEST['action'])?$action = $_REQUEST['action']:$action='';
isset($_REQUEST['number'])?$number = $_REQUEST['number']:$number='';
isset($_REQUEST['name'])?$name = $_REQUEST['name']:$name='';
isset($_REQUEST['speeddial'])?$speeddial = $_REQUEST['speeddial']:$speeddial='';
isset($_REQUEST['gensd'])?$gensd = $_REQUEST['gensd']:$gensd='';

isset($_REQUEST['editnumber'])?$editnumber = $_REQUEST['editnumber']:$editnumber='';

$dispnum = "phonebook"; //usado para el switch en config.php

//si se envía el formulario, actualizar la base de datos

if(isset($_REQUEST['action'])) {
	// validar la entrada antes de guardar: nombre obligatorio, número y código válidos y sin repetir
	$entry_error = ($action == "add" || $action == "edit")
		? phonebook_entry_error($number, $name, $speeddial, $action == "edit" ? $editnumber : '') : '';
	if ($entry_error !== '') {
		$_SESSION['msg']=base64_encode($entry_error);
		$_SESSION['msgtype']='error';
		$_SESSION['msgtstamp']=time();
		redirect_standard('extdisplay');
		exit;
	}
	switch ($action) {
		case "add":
			phonebook_add($number, $name, $speeddial, $gensd);
            $_SESSION['msg']=base64_encode(_dgettext('amp','Item has been added'));
            $_SESSION['msgtype']='success';
            $_SESSION['msgtstamp']=time();
			redirect_standard();
		exit;
		break;
		case "delete":
			$numbers = phonebook_list();
			phonebook_del($number, $numbers[$number]['speeddial']);
            $_SESSION['msg']=base64_encode(_dgettext('amp','Item has been deleted'));
            $_SESSION['msgtype']='warning';
            $_SESSION['msgtstamp']=time();
			redirect_standard();
		break;
		case "edit":
			$numbers = phonebook_list();
			phonebook_del($editnumber, isset($numbers[$editnumber]['speeddial']) ? $numbers[$editnumber]['speeddial'] : '');
			phonebook_add($number, $name, $speeddial, $gensd);
            $_SESSION['msg']=base64_encode(_dgettext('amp','Item has been saved'));
            $_SESSION['msgtype']='success';
            $_SESSION['msgtstamp']=time();
            $_REQUEST['extdisplay'] = trim($number); // volver a la entrada con su número nuevo
			redirect_standard('extdisplay');
		break;
		case "empty":
			phonebook_empty();
		break;
		case "import":
			$i = 0; // líneas importadas
            if(is_uploaded_file($_FILES['csv']['tmp_name'])) {
                $lines = file($_FILES['csv']['tmp_name']);
				if (is_array($lines))	{
                    $n = count($lines); // total de líneas
                    foreach($lines as $line) {
						$fields = phonebook_fgetcsvfromline($line, 3);
                        $fields = array_map('trim', $fields);

						if (is_array($fields) && count($fields) == 3 
							&& is_numeric($fields[2]) 
							&&  ($fields[3] == '' || is_numeric($fields[3]))
						) {
							phonebook_del($fields[2], $numbers[$fields[2]]['speeddial']);
							phonebook_add(htmlentities($fields[2],ENT_QUOTES, 'UTF-8'),
							 				addslashes(htmlentities($fields[1],ENT_QUOTES, 'UTF-8')),
							 				htmlentities($fields[3],ENT_QUOTES, 'UTF-8'), true);
							$i++;
						}
                    }
					redirect_standard();
				}
			} else
				$n = 0; // total de líneas si no hay archivo
    break;
		case "export":
			header('Content-Type: text/csv');
			header('Content-disposition: attachment; filename=phonebook.csv');
			$numbers = phonebook_list();
			foreach ($numbers as $number => $values)
				printf("\"%s\";%s;%s\n", $values['name'], trim($number), $values['speeddial']);
            exit;
		break;
    }
}
$rnavitems = array();
$numbers = phonebook_list();
// las entradas importadas desde CSV se guardan codificadas con htmlentities(), las del formulario sin codificar: decodificar y luego escapar exactamente una vez
$pbesc = function ($v) { return htmlspecialchars(html_entity_decode((string)$v, ENT_QUOTES, 'UTF-8'), ENT_QUOTES, 'UTF-8'); };
foreach ($numbers as $num=>$values) {
    $rnavitems[]=array(trim($num),$pbesc($values['name'].' '.$num),$pbesc($values['speeddial']),'');
}
drawListMenu($rnavitems, $type, $display, $extdisplay);
?>
<div class='content'>
<?php

    
$helptext = __('Use this module to create system wide speed dial numbers that can be dialed from any phone.');
$help = '<div class="infohelp">?<span style="display:none;">'.$helptext.'</span></div>';


if ($extdisplay) {
    // cargar
    $name  = $numbers[$extdisplay]['name'];
    $sdial = $numbers[$extdisplay]['speeddial'];
} else {
    $name = '';
    $sdial = '';
}

echo "<div class='is-flex'><h2>".($extdisplay ? __('Edit Phonebook Entry').': '.$name : __("Add Phonebook Entry"))."</h2>$help</div>\n";
?>

<form id="mainform" autocomplete="off" name="edit" action="<?php $_SERVER['PHP_SELF'] ?>" method="post" onsubmit="return edit_onsubmit(this);">
<input type="hidden" name="display" value="<?php echo $dispnum?>">
<input type="hidden" name="action" value="<?php echo ($extdisplay) ? 'edit' : 'add'; ?>">
<input type="hidden" name="editnumber" value="<?php echo ($extdisplay)?$extdisplay:'';?>">

<table class='table is-borderless is-narrow'>
    <tr><td colspan="2"><h5><?php echo _dgettext('amp','General Settings');?></h5></td></tr>
	<tr>
		<td><a href="#" class="info"><?php echo __("Name")?><span><?php echo __("Enter the name")?></span></a></td>
        <td><input class='input' type="text" name="name" tabindex="<?php echo ++$tabindex;?>" value='<?php echo $name;?>'></td>
	</tr>
	
	<tr>
		<td><a href="#" class="info"><?php echo __("Number")?>
		<span><?php echo __("Enter the number (For CallerID lookup to work it should match the CallerID received from network)")?></span></a></td>
        <td><input class='input' type="text" name="number" tabindex="<?php echo ++$tabindex;?>" value='<?php echo $extdisplay;?>'></td>
	</tr>

	<tr>
		<td><a href="#" class="info"><?php echo __("Speed dial code")?><span><?php echo __("Enter a speed dial code<br/>Speeddial module is required to use speeddial codes")?></span></a></td>
        <td><input class='input' type="text" name="speeddial" tabindex="<?php echo ++$tabindex;?>" value='<?php echo $sdial;?>'></td>
	</tr>

    <tr>
		<td><a href="#" class="info"><?php echo __("Set Speed Dial?"); ?><span><?php echo __("Check to have a speed dial created automatically for this number"); ?></span></a></td>
        <td>
           <div class='field'><input type='checkbox' class='switch' id='gensd' name='gensd' value='yes' checked='checked' tabindex='<?php echo ++$tabindex;?>'/><label style='height:auto; line-height:1em; padding-left:3em;' for='gensd'>&nbsp;</label></div>
        </td>
    </tr>
</table>
</form>

<form autocomplete="off" enctype="multipart/form-data" name="import" id="importform" method="post" onsubmit='return import_onsubmit();'>
<input type="hidden" name="MAX_FILE_SIZE" value="30000">
<input type="hidden" name="display" value="<?php echo $dispnum?>">
<input type="hidden" name="action" value="import">

<table class='table is-borderless is-narrow'>

	<tr><td colspan="2"><h5><?php echo __("Import from CSV") ?></h5></td></tr>

        <tr>
                <td><a href="#" class="info"><?php echo __("File")?>
                <span><?php echo __("Import a CSV File formatted as follows:<br/>\"Name\";Number;Speeddial<br /> Names should be enclosed by '\"' and fields separated by ';' <br /><br /> Example:<br/>\"John Doe\";12345678;123")?></span></a></td>
                <td>
<!--input type="file" name="csv" tabindex="<?php echo ++$tabindex;?>"-->


<div class="file has-name is-fullwidth has-addons">
  <label class="file-label">
    <input class="file-input" type="file" name="csv" id="csv" tabindex="<?php echo ++$tabindex;?>">
    <span class="file-cta">
      <span class="file-icon">
        <i class="fa fa-upload"></i>
      </span>
      <span class="file-label"><?php echo __('Choose a file...');?></span>
    </span>
    <span class="file-name" id="selected_file_name">
    </span>
  </label>
  <div class="control"><input type="submit" class="button is-info" value="<?php echo __('Upload');?>"/></div>
</div>



                </td>
        </tr>

</table>
</form>
<script>

function import_onsubmit(theForm) {
    var msgInvalidFile = "<?php echo __("Please select a file"); ?>";

    if($('#csv').val()=='')
        return warnInvalid($('#csv')[0],msgInvalidFile);

    $.LoadingOverlay('show');
    return true;
}

function edit_onsubmit(theForm) {
	var msgInvalidNumber = "<?php echo __("Please enter a valid Number"); ?>";
	var msgInvalidName = "<?php echo __("Please enter a valid Name"); ?>";
	var msgInvalidCode = "<?php echo __("Please enter a valid Speeddial code or leave it empty"); ?>";
	defaultEmptyOK = false;
	if (!isInteger(theForm.number.value))
		return warnInvalid(theForm.number, msgInvalidNumber);

	if (isWhitespace(theForm.name.value)) return warnInvalid(theForm.name, msgInvalidName);
	
	defaultEmptyOK = true;
	if (!isInteger(theForm.speeddial.value))
		return warnInvalid(theForm.speeddial, msgInvalidCode);

    $.LoadingOverlay('show');    
	return true;
}

$(function(){
const fileInput = document.querySelector("input[type=file]");
  fileInput.onchange = () => {
    if (fileInput.files.length > 0) {
      const fileName = document.querySelector(".file-name");
      fileName.textContent = fileInput.files[0].name;
    }
}
})


<?php echo js_display_confirmation_toasts(); ?>
</script>
</div> <!-- fin del div content, asegúrese de incluir las etiquetas script antes -->
<?php echo form_action_bar($extdisplay); ?>
