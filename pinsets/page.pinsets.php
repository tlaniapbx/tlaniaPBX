<?php /* $Id */
/*
 * Tlania PBX
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Modified by Tlania: the PIN list is hidden until the field is focused.
 * Modifications Copyright (c) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
if (!defined('TLANIAPBX_IS_AUTH')) { die('No direct script access allowed'); }
$tabindex = 0;
isset($_REQUEST['action'])?$action = $_REQUEST['action']:$action='';

//el elemento que se muestra actualmente
isset($_REQUEST['extdisplay'])?$extdisplay=$_REQUEST['extdisplay']:$extdisplay='';

$dispnum = "pinsets"; //usado para el switch en config.php

//si se envía el formulario, actualizar la base de datos
if(isset($_POST['action'])) {
    switch ($action) {
        case "add":
            pinsets_add($_POST);
            needreload();
            $_SESSION['msg']=base64_encode(_dgettext('amp','Item has been added'));
            $_SESSION['msgtype']='success';
            $_SESSION['msgtstamp']=time();
            redirect_standard();
        break;
        case "delete":
            pinsets_del($extdisplay);
            needreload();
            $_SESSION['msg']=base64_encode(_dgettext('amp','Item has been deleted'));
            $_SESSION['msgtype']='warning';
            $_SESSION['msgtstamp']=time();
            redirect_standard();
        break;
        case "edit":
            pinsets_edit($extdisplay,$_POST);
            needreload();
            $_SESSION['msg']=base64_encode(_dgettext('amp','Item has been saved'));
            $_SESSION['msgtype']='success';
            $_SESSION['msgtstamp']=time();
            redirect_standard('extdisplay');
        break;
    }
}

//obtener la lista de condiciones de tiempo

$rnaventries = array();
$pinsetss    = pinsets_list() ?: array();
foreach ($pinsetss as $pinsets) {
    $rnaventries[] = array($pinsets['pinsets_id'],htmlspecialchars((string)$pinsets['description'], ENT_QUOTES, 'UTF-8'),'');
}
drawListMenu($rnaventries, $type, $display, $extdisplay);
?>

<!-- menú del lado derecho -->
<!--div class="rnav"><ul>
    <li><a class="<?php echo ($extdisplay=='' ? 'current':'') ?>" href="config.php?display=<?php echo urlencode($dispnum)?>"><?php echo __("Add PIN Set")?></a></li>
<?php
if (isset($pinsetss)) {
    foreach ($pinsetss as $pinsets) {
        echo "<li><a class=\"".($extdisplay==$pinsets['pinsets_id'] ? 'current':'')."\" href=\"config.php?display=".urlencode($dispnum)."&extdisplay=".urlencode($pinsets['pinsets_id'])."\">{$pinsets['description']}</a></li>";
    }
}
?>
</ul></div-->
<div class='content'>
<?php
$helptext = __("PIN Sets are used to manage lists of PINs that can be used to access restricted features such as Outbound Routes. The PIN can also be added to the CDR record's 'accountcode' field."); 
$help = '<div class="infohelp">?<span style="display:none;">'.$helptext.'</span></div>';

if ($extdisplay){
    //obtener los detalles de esta condición de tiempo
    $thisItem = pinsets_get($extdisplay);
    echo "<div class='is-flex'><h2>".__("Edit PIN Set").": ".$thisItem['description']."</h2>$help</div>";
} else {
    echo "<div class='is-flex'><h2>".__("Add PIN Set")."</h2>$help</div>";

}

?>

<form id="mainform" autocomplete="off" name="edit" action="" method="post" onsubmit="return edit_onsubmit(this);">
    <input type="hidden" name="display" value="<?php echo $dispnum?>">
    <input type="hidden" name="action" value="<?php echo ($extdisplay ? 'edit' : 'add') ?>">
    <input type="hidden" name="deptname" value="<?php echo $_SESSION["AMP_user"]->_deptname ?>">

    <table class='table is-borderless is-narrow'>
    <tr><td colspan="2"><h5><?php echo _dgettext('amp','General Settings')?></h5></td></tr>

<?php if ($extdisplay){ ?>
        <input type="hidden" name="account" value="<?php echo $extdisplay; ?>">
<?php } ?>

    <tr>
        <td><?php echo __("PIN Set Description:")?></td>
        <td><input type="text" class="input w100" name="description" value="<?php echo (isset($thisItem['description']) ? $thisItem['description'] : ''); ?>" tabindex="<?php echo ++$tabindex;?>"></td>
    </tr>
    <tr>
        <td><a href="#" class="info"><?php echo __("Record In CDR?:")?><span><?php echo __("Select this box if you would like to record the PIN in the call detail records when used")?></span></a></td>
        <td><div class="field"><input type="checkbox" class="switch" id="chkaddtocdr" name="addtocdr" value="1" <?php echo (isset($thisItem['addtocdr']) && $thisItem['addtocdr'] == '1' ? 'CHECKED' : ''); ?> tabindex="<?php echo ++$tabindex;?>"><label for="chkaddtocdr"> </label></div></td>
    </tr>
    <tr>
        <td><a href="#" class="info"><?php echo __("PIN List:")?><span><?php echo __("Enter a list of one or more PINs.  One PIN per line.")?></span></a></td>
        <td>
            <textarea class="textarea confidential" name="passwords" tabindex="<?php echo ++$tabindex;?>"><?php echo (isset($thisItem['passwords']) ? $thisItem['passwords'] : ''); ?></textarea>
        </td>
    </tr>

    </table>
</form>
<script>

function edit_onsubmit(theForm) {

    defaultEmptyOK = false;

    <?php if (function_exists('module_get_field_size')) { ?>
        var sizeDisplayName = "<?php echo module_get_field_size('pinsets', 'description', 50); ?>";
        if (!isCorrectLength(theForm.description.value, sizeDisplayName))
            return warnInvalid(theForm.description, "<?php echo __('The PIN Set Description provided is too long.'); ?>")
    <?php } ?>

    if (!isAlphanumeric(theForm.description.value))
        return warnInvalid(theForm.description, "<?php echo __("Please enter a valid Description") ?>");

    $.LoadingOverlay('show');
    return true;
}

<?php echo js_display_confirmation_toasts(); ?>
</script>
</div>
<?php echo form_action_bar($extdisplay); ?>
</script>

