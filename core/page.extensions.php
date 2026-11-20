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
    // drawListMenu() imprime la etiqueta sin escapar
    $esc_tech = htmlspecialchars((string)$midev_tech, ENT_QUOTES, 'UTF-8');
    $esc_ext  = htmlspecialchars((string)$data[0], ENT_QUOTES, 'UTF-8');
    $esc_name = htmlspecialchars((string)$data[1], ENT_QUOTES, 'UTF-8');
    // los dispositivos chan_sip almacenados se conservan pero se marcan cuando chan_sip no está disponible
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
// Si esto es un popOver, hay que configurarlo para que la selección del tipo de dispositivo no provoque
// el cierre del popover porque config.php cree que fue la función de proceso. Quizá
// lo mejor sería registrar un error o poner algún mecanismo adecuado
// ya que esto es un poco chapucero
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
