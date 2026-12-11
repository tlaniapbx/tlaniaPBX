<?php
// Solo con tarjetas digitales: en un equipo analógico la caja quedaba vacía (DAHDI-09).
$digital_spans = $dahdi_cards->get_spans();
if (!empty($digital_spans)) {
?>
<div class='box'>
<h2><?php echo __('Digital Hardware')?></h2>
<div class="table-container">
<table class="table is-striped notfixed" id="digital_cards_table" cellpadding="5" cellspacing="1" border="0">
        <thead>
        <tr>
                <th><?php echo __('Span')?></th>
                <th><?php echo __('Alarms')?></th>
                <th><?php echo __('Framing/Coding')?></th>
                <th><?php echo __('Channels Used/Total')?></th>
                <th><?php echo __('D-Channel')?></th>
                <th><?php echo __('Signaling')?></th>
                <th><?php echo __('Action')?></th>
        </tr>
        </thead>
        <tbody>
	<?php $ctr = 1;
	foreach($digital_spans as $key=>$span) {
		$name_split = explode('/', $span['name']);
		$devicetype = $span['devicetype'];
		$name = "{$span['manufacturer']} - {$span['description']} [{$span['dsid']}]";
	?>
	<tr>
		<td><?php echo $name?></td>
		<td id="digital_alarms_<?php echo $key; ?>_label"><?php echo $span['alarms']?></td>
		<td id="digital_framingcoding_<?php echo $key; ?>_label"><?php echo !empty($span['framing']) ? $span['framing'] : __('N/A')?><?php echo !empty($span['coding']) ? "/".$span['coding'] : ''?></td>
		<td id="digital_totchans_<?php echo $key; ?>_label"><?php echo $span['totchans']."/".$span['totchans']?></td>
		<td id="digital_dchan_<?php echo $key; ?>_label"><?php echo ((isset($span['reserved_ch']))?$span['reserved_ch']:__("Not Yet Defined"))?></td>
		<td id="digital_signalling_<?php echo $key; ?>_label"><?php echo ((isset($span['signalling']))?$span['signalling']:__("Not Yet Defined"))?></td>
		<td><a href="#" onclick="dahdi_modal_settings('digital','<?php echo $key?>');"><?php echo __('Edit')?></a></td>
	</tr>
	<?php $ctr++;
	} ?>
        </tbody>
</table>
</div>
</div>
<?php } ?>
