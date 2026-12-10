<?php 
/* $Id: */
if (!defined('TLANIAPBX_IS_AUTH')) { die('No direct script access allowed'); }

//Ambos se usan para el switch de config.php
$display = isset($_REQUEST['display'])?$_REQUEST['display']:'restart';

$action = isset($_REQUEST['action'])?$_REQUEST['action']:'';
$restartlist = isset($_REQUEST['restartlist'])?$_REQUEST['restartlist']:'';
$restarted = false;
$nothing_selected = false;
$selected = array();
$tabindex = 0;

switch ($action) {
	case "restart":
		$restarted = false;
		if(is_array($restartlist) && sizeof($restartlist))  {
			foreach($restartlist as $device)  {
				restart_device($device);
			}
			$restarted = true;
		} else {
			$nothing_selected = true;
		}
		break;
}

?>
<div class='content'>
<?php

    echo "<h2>".__("Restart Phones")."</h2>";
	echo "<form name='restart' action='".htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES, 'UTF-8')."' method='post'>\n";
	echo "<input type='hidden' name='action' value='restart'>\n";
	echo "<input type='hidden' name='display' value='".htmlspecialchars($display, ENT_QUOTES)."'>\n";

    echo "<table class='table is-borderless'>";
	if($nothing_selected)  {
		echo "<tr><td><div class='notification is-warning'>".__("No phone was selected. Select at least one device to restart.")."</div></td></tr>";
	}
	if($restarted)  {
		echo "<tr><td><b>".__("Restart requests sent!")."</b><br/><br/></td></tr>";
	}
	else  {
		echo "<tr><td><b>".__("Warning: The restart mechanism behavior is vendor specific.  Some vendors only restart the phone if there is a change to the phone configuration or if an updated firmware is available via tftp/ftp/http"). "</b><br/><br/></td></tr>";
		
	}

?>
	<tr><td valign='top'><a href='#' class='info'><?php echo __("Device List")."<span><br>".__("Select Device(s) to restart.  Currently, only Aastra, Snom, Polycom, Grandstream and Cisco devices are supported.  All other devices will not show up in this list.  Click the \"Select All\" button to restart all supported devices. ") ?> 
	<br><br></span></a></td>
	<tr>
	<td valign="top"> 
	
	<select class='componentSelect' multiple="multiple" name="restartlist[]" id="xtnlist"  tabindex="<?php echo ++$tabindex;?>">
	<?php 
	if (is_null($selected)) $selected = array();
	foreach ((core_devices_list() ?: array()) as $device) {
		if($ua = get_device_useragent($device[0]))  {
			echo '<option value="'.$device[0].'" ';
			if (array_search($device[0], $selected) !== false) echo ' selected="selected" ';
			echo '>'.$device[0].' - '.$device[1].' - '.ucfirst($ua).' Device</option>';
		}
	}
	?>
	</select>		
	</td></tr>
	<tr><td><input type="button" class="button is-rounded is-small" name="Button" value="<?php echo __('Select All'); ?>" onclick="selectAll('xtnlist',true)" /></td></tr>

<?php
			// implementación del hook del módulo
			// el objeto se inicializó en config.php
			echo $module_hook->hookHtml;
?>
	
	<tr>
	<td colspan="2"><br><h6><input class='button is-rounded is-info is-light' type="submit" name="Submit" type="button" value="<?php echo __("Restart Phones")?>" tabindex="<?php echo ++$tabindex;?>"></h6></td>
	</tr>
	</table>
	</form>
	<script>


	function selectAll(selectBox,selectAll) {
		// ¿se nos pasó un ID?
		if (typeof selectBox == "string") {
			selectBox = document.getElementById(selectBox);
		}
		// ¿el cuadro de selección es de selección múltiple?
		if (selectBox.type == "select-multiple") {
			for (var i = 0; i < selectBox.options.length; i++) {
				selectBox.options[i].selected = selectAll;
			}
        }
        $('select').trigger('chosen:updated');
	}
    </script>
</div>
