<?php /* $Id$ */
if (!defined('ISSABELPBX_IS_AUTH')) { die('No direct script access allowed'); }
?>

<script src='/admin/modules/core/assets/js/extensions/copy2clipboard.js'></script>
<?php 
$extens = core_users_list();
if($extens===null) $extens=array();
$rnaventries = array();
$sip_unsupported = !core_chan_sip_available();
foreach($extens as $idx=>$data) {
    $midev = core_devices_get($data[0]);
    $midev_tech = isset($midev['tech']) ? $midev['tech'] : '';
    // drawListMenu() prints the label unescaped
    $esc_tech = htmlspecialchars((string)$midev_tech, ENT_QUOTES, 'UTF-8');
    $esc_ext  = htmlspecialchars((string)$data[0], ENT_QUOTES, 'UTF-8');
    $esc_name = htmlspecialchars((string)$data[1], ENT_QUOTES, 'UTF-8');
    // stored chan_sip devices are kept but flagged when chan_sip is not available
    if ($sip_unsupported && $midev_tech == 'sip') {
        $rnaventries[]=array($data[0],$esc_name,'<span class="tag is-danger tagfixed" title="'.__("Unsupported: chan_sip is not available").'">'.$esc_tech.'</span> '.$esc_ext);
    } else {
        $rnaventries[]=array($data[0],$esc_name,'<span class="tag is-white tagfixed">'.$esc_tech.'</span> '.$esc_ext);
    }
}
drawListMenu($rnaventries, $type, $display, $extdisplay);
?>
<div class='content'>
<?php
// If this is a popOver, we need to set it so the selection of device type does not result
// in the popover closing because config.php thinks it was the process function. Maybe
// the better way to do this would be to log an error or put some proper mechanism in place
// since this is a bit of a kludge
//
if (!empty($_REQUEST['fw_popover']) && empty($_REQUEST['tech_hardware'])) {
?>
	<script>
		$(document).ready(function(){
			$('[name="fw_popover_process"]').val('');
			$('<input>').attr({type: 'hidden', name: 'fw_popover'}).val('1').appendTo('.popover-form');
		});
	</script>
<?php
}
