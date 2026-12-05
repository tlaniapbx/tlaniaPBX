<?php 
/*
 * Tlania PBX
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Modified by Tlania: product name changed to Tlania; comments translated to Spanish; security and SQL fixes.
 * Modifications Copyright (c) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: Copyright 2022 Issabel Foundation
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
if (!defined('TLANIAPBX_IS_AUTH')) { die('No direct script access allowed'); }
//  License for all code of this IssabelPBX module can be found in the license file inside the module directory
//  Copyright 2022 Issabel Foundation

$tabindex = 0;
isset($_REQUEST['action'])?$action = $_REQUEST['action']:$action='';
isset($_REQUEST['extdisplay'])?$extdisplay = $_REQUEST['extdisplay']:$extdisplay='';

$dispnum = "miscdests"; //usado para el switch en config.php

switch ($action) {
    case "add":
        $_REQUEST['extdisplay'] = miscdests_add($_REQUEST['description'],$_REQUEST['destdial']);
        needreload();
        $_SESSION['msg']=base64_encode(_dgettext('amp','Item has been added'));
        $_SESSION['msgtype']='success';
        $_SESSION['msgtstamp']=time();
        redirect_standard();
    break;
    case "delete":
        miscdests_del($extdisplay);
        needreload();
        $_SESSION['msg']=base64_encode(_dgettext('amp','Item has been deleted'));
        $_SESSION['msgtype']='warning';
        $_SESSION['msgtstamp']=time();
        redirect_standard();
    break;
    case "edit":  //simplemente eliminar y volver a agregar
        miscdests_update($extdisplay,$_REQUEST['description'],$_REQUEST['destdial']);
        needreload();
        $_SESSION['msg']=base64_encode(_dgettext('amp','Item has been saved'));
        $_SESSION['msgtype']='success';
        $_SESSION['msgtstamp']=time();
        redirect_standard('extdisplay');
    break;
}
$rnavitems = array();
$miscdests = miscdests_list() ?: array();
foreach ($miscdests as $miscdest) {
    $rnavitems[]=array($miscdest[0],htmlspecialchars((string)$miscdest[1], ENT_QUOTES, 'UTF-8'),htmlspecialchars((string)$miscdest[0], ENT_QUOTES, 'UTF-8'),'');
}
drawListMenu($rnavitems, $type, $display, $extdisplay);
?>
<div class='content'>
<?php
if ($extdisplay){
    //obtener los detalles de este meetme
    $thisMiscDest = miscdests_get($extdisplay);
    //crear variables
    $description = "";
    $destdial = "";
    extract($thisMiscDest);
}

$helptext = __("Misc Destinations are for adding destinations that can be used by other TlaniaPBX modules, generally used to route incoming calls. If you want to create feature codes that can be dialed by internal users and go to various destinations, please see the <strong>Misc Applications</strong> module.").' '.__('If you need access to a Feature Code, such as *98 to dial voicemail or a Time Condition toggle, these destinations are now provided as Feature Code Admin destinations. For upgrade compatibility, if you previously had configured such a destination, it will still work but the Feature Code short cuts select list is not longer provided.');
$help = '<div class="infohelp">?<span style="display:none;">'.$helptext.'</span></div>';

echo "<div class='is-flex'><h2>".($extdisplay ? __('Edit Misc Destination').': '.$description : __("Add Misc Destination"))."</h2>$help</div>\n";

if ($extdisplay) { 
    $usage_list = framework_display_destination_usage(miscdests_getdest($extdisplay));
    if (!empty($usage_list)) {
        echo ipbx_usage_info($usage_list['text'],$usage_list['tooltip']);
    }
}
?>
<form autocomplete="off" id="mainform" name="editMD" method="post" onsubmit="return editMD_onsubmit(this);">
    <input type="hidden" name="display" value="<?php echo $dispnum?>">
    <input type="hidden" name="action" value="<?php echo ($extdisplay ? 'edit' : 'add') ?>">

<?php if ($extdisplay){ ?>
    <input type="hidden" name="id" value="<?php echo $extdisplay; ?>">
<?php } ?>

<table class='table is-borderless is-narrow'>
<tr><td colspan="2"><h5><?php echo _dgettext('amp','General Settings');?></h5></td></tr>
<tr>
    <td><a href="#" class="info"><?php echo __("Description")?><span><?php echo __("Give this Misc Destination a brief name to help you identify it.")?></span></a></td>
    <td><input autofocus type="text" name="description" value="<?php echo (isset($description) ? $description : ''); ?>" tabindex="<?php echo ++$tabindex;?>" class='input w100'></td>
</tr>
<tr>
    <td><a href="#" class="info"><?php echo __("Dial")?><span><?php echo __("Enter the number this destination will simulate dialing, exactly as you would dial it from an internal phone. When you route a call to this destination, it will be as if the caller dialed this number from an internal phone.") ?></span></a></td>
    <td>
        <input type="text" name="destdial" value="<?php echo (isset($destdial) ? $destdial : ''); ?>" tabindex="<?php echo ++$tabindex;?>" class='input w100'>&nbsp;&nbsp;
    </td>
</tr>
</table>
</form>

<script>

function editMD_onsubmit(theForm) {

    var msgInvalidDescription = "<?php echo __('Please enter a valid Description'); ?>";
    var msgInvalidDial = "<?php echo __('Please enter a valid Dial string'); ?>";

    defaultEmptyOK = false;

    <?php if (function_exists('module_get_field_size')) { ?>
        var sizeDisplayName = "<?php echo module_get_field_size('miscdests', 'description', 100); ?>";
        if (!isCorrectLength(theForm.description.value, sizeDisplayName))
            return warnInvalid(theForm.description, "<?php echo __('The description provided is too long.'); ?>")
    <?php } ?>
    
    if (!isAlphanumeric(theForm.description.value))
        return warnInvalid(theForm.description, msgInvalidDescription);

    // recorrer el texto y quitar las partes {} para verificar solo los dígitos marcados reales
    var fldText = theForm.destdial.value;
    var chkText = "";

    if ( (fldText.indexOf("{") > -1) && (fldText.indexOf("}") > -1) ) { // tiene uno o más conjuntos de {mod:fc}

        var inbraces = false;
        for (var i=0; i<fldText.length; i++) {
            if ( (fldText.charAt(i) == "{") && (inbraces == false) ) {
                inbraces = true;
            } else if ( (fldText.charAt(i) == "}") && (inbraces == true) ) {
                inbraces = false;
            } else if ( inbraces == false ) {
                chkText += fldText.charAt(i);
            }
        }

        // si no hay nada en chkText pero sí en fldText
        // entonces el campo debe contener solo un featurecode, por lo tanto
        // ¡realmente hay algo ahí!
        if ( (chkText == "") & (fldText != "") )
            chkText = "0";

    } else {
        chkText = fldText;
    }
    // ahora hacer la verificación usando la variable chkText creada arriba
    if (!isDialDigits(chkText))
        return warnInvalid(theForm.destdial, msgInvalidDial);

    $.LoadingOverlay('show');
    return true;
}
<?php echo js_display_confirmation_toasts(); ?>
</script>
</div> <!-- fin del div content, asegúrese de incluir las etiquetas script antes -->
<?php echo form_action_bar($extdisplay); ?>
