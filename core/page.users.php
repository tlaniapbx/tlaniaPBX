<?php /* $Id: page.users.php 1131 2006-03-14 13:47:35Z mheydon1973 $ */
//Copyright (C) 2004 Coalescent Systems Inc. (info@coalescentsystems.ca)
//

if (!defined('ISSABELPBX_IS_AUTH')) { die('No direct script access allowed'); }
?>

<?php
$extens = core_users_list();

if($extens===null) $extens=array();
$rnaventries = array();
foreach($extens as $idx=>$data) {
    $rnaventries[]=array($data[0],htmlspecialchars((string)$data[1], ENT_QUOTES, 'UTF-8'),htmlspecialchars((string)$data[0], ENT_QUOTES, 'UTF-8'));
}
drawListMenu($rnaventries, $type, $display, $extdisplay);

?>

<div class='content'>

<?php
// Las funciones Javascript podrían ponerse en configpageinit, pero personalmente prefiero
// codificar JavaScript en una página web //
?>

<script language="javascript">
<!--

function checkBlankUserPwd() {
    msgConfirmBlankUserPwd = "<?php echo __('You have not entered a User Password.  While this is acceptable, this user will not be able to login to an AdHoc device.\n\nAre you sur
e you wish to leave the User Password empty?'); ?>";

    // revisar la contraseña y avisar si no se ingresó ninguna
    if (isEmpty(theForm.password.value)) {
        var cnf = confirm(msgConfirmBlankUserPwd);
        if (!cnf) {
            theForm.password.focus();
            return false;
        }
    }
    return true;
}

//-->
</script>
