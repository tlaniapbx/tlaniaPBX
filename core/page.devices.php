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
    // stored chan_sip devices are kept but flagged when chan_sip is not available
    if ($sip_unsupported && $midev_tech == 'sip') {
        $rnaventries[]=array($data[0],$data[1],'<span class="tag is-danger tagfixed" title="'.__("Unsupported: chan_sip is not available").'">'.$midev_tech.'</span> '.$data[0]);
    } else {
        $rnaventries[]=array($data[0],$data[1],'<span class="tag is-white tagfixed">'.$midev_tech.'</span> '.$data[0]);
    }
}
drawListMenu($rnaventries, $type, $display, $extdisplay);
?>
<div class='content'>
