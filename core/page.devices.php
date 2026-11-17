<?php
if (!defined('ISSABELPBX_IS_AUTH')) { die('No direct script access allowed'); }
?>
<?php
$devices = core_devices_list();
if($devices===null) $devices=array();
$rnaventries = array();
$sip_unsupported = !core_chan_sip_available();
foreach($devices as $idx=>$data) {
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
