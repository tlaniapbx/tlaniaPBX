<?php /* $Id$ */
/*
 * Tlania PBX
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Modified by Tlania: refuse to save an outbound route without a dial pattern or a trunk, and explain why.
 * Modifications Copyright (c) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2006-2014 Schmooze Com Inc.
 * SPDX-FileCopyrightText: 2005 Ron Hartmann (rhartmann@vercomsystems.com)
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
//	License for all code of this IssabelPBX module can be found in the license file inside the module directory
//	Copyright 2006-2014 Schmooze Com Inc.
//    Copyright (C) 2005 Ron Hartmann (rhartmann@vercomsystems.com)
//
if (!defined('TLANIAPBX_IS_AUTH')) { die('No direct script access allowed'); }
$tabindex = 0;
$display='routing'; 
$extdisplay=isset($_REQUEST['extdisplay'])?$_REQUEST['extdisplay']:'';
$action = isset($_REQUEST['action'])?$_REQUEST['action']:'';
// Ahora comprobar si se presionó el botón Copy Route, en cuyo caso se duplica la ruta
//
if (isset($_REQUEST['copyroute'])) {
  $action = 'copyroute';
}

$repotrunkdirection = isset($_REQUEST['repotrunkdirection'])?$_REQUEST['repotrunkdirection']:'';

//esto era efectivamente la secuencia, ahora pasa a ser el route_id y el valor pasado tendrá que cambiar
$repotrunkkey = isset($_REQUEST['repotrunkkey'])?$_REQUEST['repotrunkkey']:'0';

// Comprobar si subieron un archivo CSV para los patrones de su ruta
//
if (isset($_FILES['pattern_file']) && $_FILES['pattern_file']['tmp_name'] != '') {
  $fh = fopen($_FILES['pattern_file']['tmp_name'], 'r');
  if ($fh !== false) {
    $csv_file = array();
    $index = array();

    // Comprobar la primera fila, ignorando las filas vacías, y configurar los índices
    //
    while (($row = fgetcsv($fh, 5000, ",", "\"", "\\")) !== false) {
      if (count($row) == 1 && $row[0] == '') {
        continue;
      } else {
        $count = count($row) > 4 ? 4 : count($row);
        for ($i=0;$i<$count;$i++) {
          switch (strtolower($row[$i])) {
          case 'prepend':
          case 'prefix':
          case 'match pattern':
          case 'callerid':
            $index[strtolower($row[$i])] = $i;
          break;
          default:
          break;
          }
        }
        // Si no hay encabezados, asumir el orden estándar
        if (count($index) == 0) {
          $index['prepend'] = 0;
          $index['prefix'] = 1;
          $index['match pattern'] = 2;
          $index['callerid'] = 3;
          if ($count == 4) {
            $csv_file[] = $row;
          }
        }
        break;
      }
    }
    $row_count = count($index);
    while (($row = fgetcsv($fh, 5000, ",", "\"", "\\")) !== false) {
      if (count($row) == $row_count) {
        $csv_file[] = $row;
      }
    }
  }
}

//
// Usar un hash del valor insertado para eliminar duplicados
$dialpattern_insert = array();
$p_idx = 0;
$n_idx = 0;

// Si hay un archivo CSV, reemplaza cualquier patrón existente
//
if (!empty($csv_file)) {
  foreach ($csv_file as $row) {
    $this_prepend = isset($index['prepend']) ? htmlspecialchars(trim($row[$index['prepend']])) : '';
    $this_prefix = isset($index['prefix']) ? htmlspecialchars(trim($row[$index['prefix']])) : '';
    $this_match_pattern = isset($index['match pattern']) ? htmlspecialchars(trim($row[$index['match pattern']])) : '';
    $this_callerid = isset($index['callerid']) ? htmlspecialchars(trim($row[$index['callerid']])) : '';

    if ($this_prepend != '' || $this_prefix  != '' || $this_match_pattern != '' || $this_callerid != '') {
      $dialpattern_insert[] = array(
        'prepend_digits' => $this_prepend,
        'match_pattern_prefix' => $this_prefix,
        'match_pattern_pass' => $this_match_pattern,
        'match_cid' => $this_callerid,
      );
    }
  }
} else if (isset($_POST["prepend_digit"])) {
  $prepend_digit = $_POST["prepend_digit"];
  $pattern_prefix = $_POST["pattern_prefix"];
  $pattern_pass = $_POST["pattern_pass"];
  $match_cid = $_POST["match_cid"];

  foreach (array_keys($prepend_digit) as $key) {
    if ($prepend_digit[$key]!='' || $pattern_prefix[$key]!='' || $pattern_pass[$key]!='' || $match_cid[$key]!='') {

      $dialpattern_insert[] = array(
        'prepend_digits' => htmlspecialchars(trim($prepend_digit[$key])),
        'match_pattern_prefix' => htmlspecialchars(trim($pattern_prefix[$key])),
        'match_pattern_pass' => htmlspecialchars(trim($pattern_pass[$key])),
        'match_cid' => htmlspecialchars(trim($match_cid[$key])),
      );
    }
  }
}

if ( isset($_REQUEST['reporoutedirection']) && $_REQUEST['reporoutedirection'] != '' && isset($_REQUEST['reporoutekey']) && $_REQUEST['reporoutekey'] != '') {
  $_REQUEST['route_seq'] = core_routing_setrouteorder($_REQUEST['reporoutekey'], $_REQUEST['reporoutedirection']);
}

$trunkpriority = array();
if (isset($_REQUEST["trunkpriority"])) {
	$trunkpriority = $_REQUEST["trunkpriority"];


	if (!$trunkpriority) {
		$trunkpriority = array();
	}
	// eliminar entradas en blanco y reordenar
	if($repotrunkkey=="") $repotrunkkey=0;
	foreach (array_keys($trunkpriority) as $key) {
		if ($trunkpriority[$key] == '') {
			// eliminar esta vacía
			unset($trunkpriority[$key]);
			
		} else if (($key==($repotrunkkey-1)) && ($repotrunkdirection=="up")) {
			// intercambiar esta con la anterior (subir)
			$temptrunk = $trunkpriority[$key];
			$trunkpriority[ $key ] = $trunkpriority[ $key+1 ];
			$trunkpriority[ $key+1 ] = $temptrunk;
			
		} else if (($key==($repotrunkkey)) && ($repotrunkdirection=="down")) {
			// intercambiar esta con la siguiente (bajar)
			$temptrunk = $trunkpriority[ $key+1 ];
			$trunkpriority[ $key+1 ] = $trunkpriority[ $key ];
			$trunkpriority[ $key ] = $temptrunk;
		}
	}
	unset($temptrunk);
	$trunkpriority = array_unique(array_values($trunkpriority)); // resecuenciar nuestros números
  if ($action == '') {
    $action = "updatetrunks";
  }

}

$routename = isset($_REQUEST['routename']) ? $_REQUEST['routename'] : '';
$routepass = isset($_REQUEST['routepass']) ? $_REQUEST['routepass'] : '';
$emergency = isset($_REQUEST['emergency']) ? $_REQUEST['emergency'] : '';
$intracompany = isset($_REQUEST['intracompany']) ? $_REQUEST['intracompany'] : '';
$mohsilence = isset($_REQUEST['mohsilence']) ? $_REQUEST['mohsilence'] : '';
$outcid = isset($_REQUEST['outcid']) ? $_REQUEST['outcid'] : '';
$outcid_mode = isset($_REQUEST['outcid_mode']) ? $_REQUEST['outcid_mode'] : '';
$time_group_id = isset($_REQUEST['time_group_id']) ? $_REQUEST['time_group_id'] : '';
$route_seq = isset($_REQUEST['route_seq']) ? $_REQUEST['route_seq'] : '';

$goto = isset($_REQUEST['goto0'])?$_REQUEST['goto0']:'';
$dest = $goto ? $_REQUEST[$goto . '0'] : '';

//si se envía el formulario, actualizar la base de datos
switch ($action) {
	case 'ajaxroutepos':
		core_routing_setrouteorder($repotrunkkey, $repotrunkdirection);
    	needreload();
    	header("Content-type: application/json"); 
    	echo json_encode($json_array);
		exit;

	break;
  case "copyroute":
    $routename .= "_copy_$extdisplay";
    $extdisplay='';
    $route_seq++;
  // Continuar ahora con addtrunk...
  //
	case "addroute":
    $route_errors = core_routing_input_errors($dialpattern_insert, $trunkpriority);
    if ($route_errors) {
      // no se guarda: el formulario vuelve a mostrarse con lo capturado
      $extdisplay = '';
      $dialpattern_array = $dialpattern_insert;
      break;
    }
    $extdisplay = core_routing_addbyid($routename, $outcid, $outcid_mode, $routepass, $emergency, $intracompany, $mohsilence, $time_group_id, $dialpattern_insert, $trunkpriority, $route_seq, $dest);
    $_REQUEST['extdisplay'] = $extdisplay; //no sé si esto hace falta o es útil
		needreload();
        $_SESSION['msg']=base64_encode(_dgettext('amp','Item has been added'));
        $_SESSION['msgtype']='success';
        $_SESSION['msgtstamp']=time();
		redirect_standard('extdisplay');
	break;
	case "editroute":
        $route_errors = core_routing_input_errors($dialpattern_insert, $trunkpriority);
        if ($route_errors) {
            break;
        }
        core_routing_editbyid($extdisplay, $routename, $outcid, $outcid_mode, $routepass, $emergency, $intracompany, $mohsilence, $time_group_id, $dialpattern_insert, $trunkpriority, $route_seq, $dest);
		needreload();
        $_SESSION['msg']=base64_encode(_dgettext('amp','Item has been saved'));
        $_SESSION['msgtype']='success';
        $_SESSION['msgtstamp']=time();
		redirect_standard('extdisplay');
	break;
	case "updatetrunks":
    core_routing_updatetrunks($extdisplay, $trunkpriority, true);
		needreload();
	break;
	case "delete":
		core_routing_delbyid($extdisplay);
		// reordenar las rutas para asegurar que no haya números saltados.
		// ejemplo: si tenemos 001-test1, 002-test2 y 003-test3 y se elimina 002-test2
		// no queremos que las rutas queden como 001-test1, 003-test3; hay que reordenarlas
		// para que queden 001-test1, 002-test3
		needreload();
        $_SESSION['msg']=base64_encode(_dgettext('amp','Item has been deleted'));
        $_SESSION['msgtype']='warning';
        $_SESSION['msgtstamp']=time();
		redirect_standard();
	break;
	case 'prioritizeroute':
		needreload();
	break;
	case 'populatenpanxx':
    $dialpattern_array = $dialpattern_insert;
		if (preg_match("/^([2-9]\d\d)-?([2-9]\d\d)$/", $_REQUEST["npanxx"], $matches)) {
			// lo primero que hacemos es tomar el exch:
			$ch = curl_init();
			curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
			curl_setopt($ch, CURLOPT_URL, "http://www.localcallingguide.com/xmllocalprefix.php?npa=".$matches[1]."&nxx=".$matches[2]);
			curl_setopt($ch, CURLOPT_USERAGENT, "Mozilla/5.0 (Linux; TlaniaPBX Local Trunks Configuration)");
			$str = curl_exec($ch);
			unset($ch); // curl_close() no hace nada desde PHP 8.0 y está obsoleto desde 8.5

			// rápido y sucio - tomado de PEAR
			require_once($amp_conf['AMPWEBROOT'] . '/admin/modules/core/XML_Parser.php');
			require_once($amp_conf['AMPWEBROOT'] . '/admin/modules/core/XML_Unserializer.php');

			$xml = new xml_unserializer;
			$xml->unserialize($str);
			$xmldata = $xml->getUnserializedData();

      $hash_filter = array(); //evitar duplicados
			if (isset($xmldata['lca-data']['prefix'])) {
				// hacemos los bucles por separado para que los patrones queden agrupados
				
				// coincidir con 1+NPA+NXX (quitando el 1)
				foreach ($xmldata['lca-data']['prefix'] as $prefix) {
          if (isset($hash_filter['1'.$prefix['npa'].$prefix['nxx']])) {
            continue;
          } else {
            $hash_filter['1'.$prefix['npa'].$prefix['nxx']] = true;
          }
          $dialpattern_array[] = array(
            'prepend_digits' => '',
            'match_pattern_prefix' => '1',
            'match_pattern_pass' => htmlspecialchars($prefix['npa'].$prefix['nxx']).'XXXX',
            'match_cid' => '',
          );
				}
				// coincidir con NPA+NXX
				foreach ($xmldata['lca-data']['prefix'] as $prefix) {
          if (isset($hash_filter[$prefix['npa'].$prefix['nxx']])) {
            continue;
          } else {
            $hash_filter[$prefix['npa'].$prefix['nxx']] = true;
          }
          $dialpattern_array[] = array(
            'prepend_digits' => '',
            'match_pattern_prefix' => '',
            'match_pattern_pass' => htmlspecialchars($prefix['npa'].$prefix['nxx']).'XXXX',
            'match_cid' => '',
          );
				}
				// coincidir con 7 dígitos
				foreach ($xmldata['lca-data']['prefix'] as $prefix) {
          if (isset($hash_filter[$prefix['nxx']])) {
            continue;
          } else {
            $hash_filter[$prefix['nxx']] = true;
          }
          $dialpattern_array[] = array(
            'prepend_digits' => '',
            'match_pattern_prefix' => '',
            'match_pattern_pass' => htmlspecialchars($prefix['nxx']).'XXXX',
            'match_cid' => '',
          );
				}
        unset($hash_filter);
			} else {
				$errormsg = __("Error fetching prefix list for: "). $_REQUEST["npanxx"];
			}
			
		} else {
			// qué horrible mensaje de error... :p
			$errormsg = __("Invalid format for NPA-NXX code (must be format: NXXNXX)");
		}
		
		if (isset($errormsg)) {
			echo "<script language=\"javascript\">alert('".addslashes($errormsg)."');</script>";
			unset($errormsg);
		}
	break;
}

// La ruta no se guardó: se explica por qué.
if (!empty($route_errors)) {
	echo "<script>$(function() { sweet_alert(".json_encode(__('The route was not saved:')."\n".implode("\n", $route_errors))."); });</script>";
}

?>

<script>
$(function(){
    Sortable.create(rnavul, { 
    animation: 150,
        onEnd: function(ui) {
            const urlParams = new URLSearchParams($(ui.item).find('a').attr('href').split('?')[1]);
            var repotrunkkey = urlParams.get('extdisplay');
            var repotrunkdirection=$(ui.item).index();
        $.ajax({
            type: 'POST',
            url: location.href,
            data: "action=ajaxroutepos&quietmode=1&skip_astman=1&restrictmods=core&repotrunkkey="+repotrunkkey+"&repotrunkdirection="+repotrunkdirection,
            dataType: 'json',
            success: function(data) {
                toggle_reload_button('show');
                sweet_toast('success',ipbx.msg.framework.item_modified);
            },
            error: function(data) {
              sweet_alert("<?php echo __("An unknown error occurred repositioning routes, refresh your browser to see the current correct route positions") ?>");
              return false;
            }
        });
        }
    });
});
</script>
<?php
$rnaventries = array();
$reporoutedirection = isset($_REQUEST['reporoutedirection'])?$_REQUEST['reporoutedirection']:'';
$reporoutekey = isset($_REQUEST['reporoutekey'])?$_REQUEST['reporoutekey']:'';
$routepriority = core_routing_list();
$positions=count($routepriority);
foreach($routepriority as $key=>$tresult) {
    $rnaventries[] = array($tresult['route_id'],'<i class="fa fa-arrows-v"></i> '.htmlspecialchars((string)$tresult['name'], ENT_QUOTES, 'UTF-8'),'','');
}
drawListMenu($rnaventries, $type, $display, $extdisplay);
?>

<div class='content'>

<?php 
$last_seq = count($routepriority)-1;
if ($action == 'populatenpanxx') {
	echo "<h2>".__("Edit Outbound Route")."</h2>";
} else if ($extdisplay != '') {
	
	// cargar desde la bd
  $route_info = core_routing_get($extdisplay);
  $dialpattern_array = core_routing_getroutepatternsbyid($extdisplay);
  $trunkpriority = core_routing_getroutetrunksbyid($extdisplay);
	
  $routepass = $route_info['password'];
  $emergency = $route_info['emergency_route'];
  $intracompany = $route_info['intracompany_route'];
  $mohsilence = $route_info['mohclass'];
  $outcid = $route_info['outcid'];
  $outcid_mode = $route_info['outcid_mode'];
  $time_group_id = $route_info['time_group_id'];
  $route_seq = $route_info['seq'];
  $routename = $route_info['name'];
  $dest = $route_info['dest'];
	echo "<h2>".__("Edit Outbound Route").": ".$routename."</h2>";
} else {	
  $route_seq = $last_seq+1;
  if (!isset($dialpattern_array)) {
    $dialpattern_array = array();
  }
	echo "<h2>".__("Add Outbound Route")."</h2>";
}
//
// construir el arreglo asociativo de troncales
$trunks = array();
$trunkstate = array();
foreach ((core_trunks_listbyid() ?: array()) as $temp) {
	$trunks[$temp['trunkid']] = $temp['name'];
	$trunkstate[$temp['trunkid']] = $temp['disabled'];
}
?>

	<form enctype="multipart/form-data" autocomplete="off" id="mainform" name="routeEdit" action="config.php" method="POST" onsubmit="return routeEdit_onsubmit(this)">
		<input type="hidden" name="display" value="<?php echo $display?>"/>
		<input type="hidden" name="extdisplay" value="<?php echo $extdisplay ?>"/>
		<input type="hidden" id="action" name="action" value="<?php echo ($extdisplay ? 'editroute' : 'addroute'); ?>" />

		<input type="hidden" id="repotrunkdirection" name="repotrunkdirection" value="">
		<input type="hidden" id="repotrunkkey" name="repotrunkkey" value="">
		<input type="hidden" id="reporoutedirection" name="reporoutedirection" value="">
		<input type="hidden" id="reporoutekey" name="reporoutekey" value="">
        <table class='table is-narrow is-borderless'>

<?php if($extdisplay!='') { ?>
		<tr>
			<td colspan="2">
              <button type='submit' name="copyroute" class="button is-rounded is-small"><span class="icon is-small is-left"><i class="fa fa-plus"></i></span><span><?php echo __("Duplicate Route")?></span></button>
			</td>
        </tr>
<?php } ?>


    <tr>
      <td colspan="2"><h5><?php echo _dgettext('amp','General Settings') ?></h5></td>
    </tr>

		<tr>
			<td>
				<a href=# class="info"><?php echo __("Route Name")?><span><?php echo __("Name of this route. Should be used to describe what type of calls this route matches (for example, 'local' or 'longdistance').")?><br></span></a>
			</td>
			<td>
				<input type="text" class='input w100' name="routename" value="<?php echo htmlspecialchars($routename);?>" tabindex="<?php echo ++$tabindex;?>"/>
			</td>
		</tr>

		<tr>
      <td><a href=# class="info"><?php echo __("Route CID")?><span><?php echo __("Optional Route CID to be used for this route. If set, this will override all CIDS specified except:<ul><li>extension/device EMERGENCY CIDs if this route is checked as an EMERGENCY Route</li><li>trunk CID if trunk is set to force it's CID</li><li>Forwarded call CIDs (CF, Follow Me, Ring Groups, etc)</li><li>Extension/User CIDs if checked</li></ul>")?></span></a></td>
			<td>
        <input type="text" class="input" style='width:inherit;' name="outcid" value="<?php echo htmlspecialchars($outcid)?>" tabindex="<?php echo ++$tabindex;?>"/>
        <input type='checkbox' tabindex="<?php echo ++$tabindex;?>" name='outcid_mode' id="outcid_mode" value='override_extension' <?php if ($outcid_mode == 'override_extension') { echo 'CHECKED'; }?>><a href=# class="info"><small><?php echo __("Override Extension")?></small><span><?php echo __("If checked the extension's Outbound CID will be ignored in favor of this CID. The extension's Emergency CID will still be used if the route is an Emergency Route and the Extension has a defined Emergency CID.")?></span></a>
      </td>
		</tr>

		<tr>
			<td><a href=# class="info"><?php echo __("Route Password")?><span><?php echo __("Optional: A route can prompt users for a password before allowing calls to progress.  This is useful for restricting calls to international destinations or 1-900 numbers.<br><br>A numerical password, or the path to an Authenticate password file can be used.<br><br>Leave this field blank to not prompt for password.")?></span></a></td>
			<td><input type="text" class="input confidential" name="routepass" value="<?php echo $routepass;?>" tabindex="<?php echo ++$tabindex;?>"/></td>
		</tr>

		<tr>
      <td><a href=# class="info"><?php echo __("Route Type")?><span><?php echo __("Optional: Selecting Emergency will enforce the use of a device's Emergency CID setting (if set).  Select this option if this route is used for emergency dialing (ie: 911).").'<br />'.__("Optional: Selecting Intra-Company will treat this route as an intra-company connection, preserving the internal CallerID information instead of the outbound CID of either the extension or trunk.")?></span></a></td>
      <td>
        <input type="checkbox" name="emergency" value="YES" <?php echo ($emergency ? "CHECKED" : "") ?>  tabindex="<?php echo ++$tabindex;?>"/><small><?php echo __("Emergency") ?></small>
        <input type="checkbox" name="intracompany" value="YES" <?php echo ($intracompany ? "CHECKED" : "") ?>  tabindex="<?php echo ++$tabindex;?>"/><small><?php echo __("Intra-Company") ?></small>
      </td>
		</tr>

<?php   if (function_exists('music_list')) { ?>
    <tr>
      <td><a href="#" class="info"><?php echo __("Music On Hold?")?><span><?php echo __("You can choose which music category to use. For example, choose a type appropriate for a destination country which may have announcements in the appropriate language.")?></span></a></td>
      <td>
        <select name="mohsilence" tabindex="<?php echo ++$tabindex;?>" class='componentSelect'>
        <?php
          $tresults = music_list();
          $cur = (isset($mohsilence) && $mohsilence != "" ? $mohsilence : 'default');
          if (isset($tresults[0])) {
            foreach ($tresults as $tresult) {
              $ttext = $tresult;
              if($tresult == 'none') $ttext = __("none");
              if($tresult == 'default') $ttext = __("default");
              echo '<option value="'.$tresult.'"'.($tresult == $cur ? ' SELECTED' : '').'>'.$ttext."</option>\n";
            }
          }
        ?>		
        </select>		
      </td>
    </tr>
<?php } ?>

<?php if (function_exists('timeconditions_timegroups_drawgroupselect')) { ?>
    <tr>
      <td><a href="#" class="info"><?php echo __("Time Group")?><span><?php echo __("If this route should only be available during certain times then Select a Time Group created under Time Groups. The route will be ignored outside of times specified in that Time Group. If left as default of Permanent Route then it will always be available.")?></span></a></td>
      <td><?php echo timeconditions_timegroups_drawgroupselect('time_group_id', $time_group_id, true, '', __('---Permanent Route---')); ?></td>
    </tr>
		<tr>
<?php } ?>

		<tr>
			<td><a href="#" class="info"><?php echo __("Route Position")?><span><?php echo __("Where to insert this route or relocate it relative to the other routes.")?></span></a></td>
			<td>
				<select name="route_seq" tabindex="<?php echo ++$tabindex;?>" class='componentSelect'>
				<?php
          if ($route_seq != 0) {
            echo '<option value="0"'.($route_seq == 0 ? ' SELECTED' : '').'>'.sprintf(__('First before %s'),$routepriority[0]['name'])."</option>\n";
          }
          foreach ($routepriority as $key => $route) {
            if ($key == 0 && $route_seq != 0) continue;
            if ($key == ($route_seq+1)) continue;
            if ($route_seq == $key) {
              echo '<option value="'.$key.'" SELECTED>'.__('---No Change---')."</option>\n";
            } else {
              echo '<option value="'.$key.'">'.sprintf(__('Before %s'),$route['name'])."</option>\n";
            }
          }
          if ($extdisplay == '' | $route_seq != $last_seq) {
            echo '<option value="bottom"'.($route_seq == count($routepriority) ? ' SELECTED' : '').'>'.sprintf(__('Last after %s'),$routepriority[$last_seq]['name'])."</option>\n";
          }
				?>		
				</select>		
			</td>
		</tr>
<?php
	if (!empty($module_hook->hookHtml)) {
?>
    <tr>
      <td colspan="2"><h5><?php echo __("Additional Settings") ?></h5></td>
    </tr>
<?php
	  echo process_tabindex($module_hook->hookHtml,$tabindex);
  }
?>
    <tr>
      <td colspan="2"><h5>
      <a href=# class="info"><?php echo __("Dial Patterns that will use this Route")?><span>
      <?php echo __("A Dial Pattern is a unique set of digits that will select this route and send the call to the designated trunks. If a dialed pattern matches this route, no subsequent routes will be tried. If Time Groups are enabled, subsequent routes will be checked for matches outside of the designated time(s).")?><br /><br /><b><?php echo __("Rules")?></b><br />
      <b>X</b>&nbsp;&nbsp;&nbsp; <?php echo __("matches any digit from 0-9")?><br />
      <b>Z</b>&nbsp;&nbsp;&nbsp; <?php echo __("matches any digit from 1-9")?><br />
      <b>N</b>&nbsp;&nbsp;&nbsp; <?php echo __("matches any digit from 2-9")?><br />
      <b>[1237-9]</b>&nbsp;   <?php echo __("matches any digit in the brackets (example: 1,2,3,7,8,9)")?><br />
      <b>.</b>&nbsp;&nbsp;&nbsp; <?php echo __("wildcard, matches one or more dialed digits")?> <br />
      <b><?php echo __("prepend:")?></b>&nbsp;&nbsp;&nbsp; <?php echo __("Digits to prepend to a successful match. If the dialed number matches the patterns specified by the subsequent columns, then this will be prepended before sending to the trunks.")?><br />
      <b><?php echo __("prefix:")?></b>&nbsp;&nbsp;&nbsp; <?php echo __("Prefix to remove on a successful match. The dialed number is compared to this and the subsequent columns for a match. Upon a match, this prefix is removed from the dialed number before sending it to the trunks.")?><br />
      <b><?php echo __("match pattern:")?></b>&nbsp;&nbsp;&nbsp; <?php echo __("The dialed number will be compared against the  prefix + this match pattern. Upon a match, the match pattern portion of the dialed number will be sent to the trunks")?><br />
      <b><?php echo __("CallerID:")?></b>&nbsp;&nbsp;&nbsp; <?php echo __("If CallerID is supplied, the dialed number will only match the prefix + match pattern if the CallerID being transmitted matches this. When extensions make outbound calls, the CallerID will be their extension number and NOT their Outbound CID. The above special matching sequences can be used for CallerID matching similar to other number matches.")?><br />
      </span></a>
      </h5></td>
    </tr>

    <tr><td colspan="2"><div class="dialpatterns"><table>
<?php
  $pp_tit = __("prepend");
  $pf_tit = __("prefix");
  $mp_tit = __("match pattern");
  $ci_tit = __("CallerID");

  $dpt_title_class = 'dpt-title';
  foreach ($dialpattern_array as $idx => $pattern) {
    $tabindex++;
    if ($idx == 50) {
      $dpt_title_class = 'dpt-title dpt-nodisplay';
    }
    $dpt_class = $pattern['prepend_digits'] == '' ? $dpt_title_class : 'dpt-value';
    echo <<< END
    <tr>
      <td colspan="2">
        (<input title="$pp_tit" type="text" size="8" id="prepend_digit_$idx" name="prepend_digit[$idx]" class="dial-pattern $dpt_class" value="{$pattern['prepend_digits']}" tabindex="$tabindex">) +
END;
    $tabindex++;
    $dpt_class = $pattern['match_pattern_prefix'] == '' ? $dpt_title_class : 'dpt-value';
    echo <<< END
        <input title="$pf_tit" type="text" size="6" id="pattern_prefix_$idx" name="pattern_prefix[$idx]" class="$dpt_class" value="{$pattern['match_pattern_prefix']}" tabindex="$tabindex"> |
END;
    $tabindex++;
    $dpt_class = $pattern['match_pattern_pass'] == '' ? $dpt_title_class : 'dpt-value';
    echo <<< END
        [<input title="$mp_tit" type="text" size="20" id="pattern_pass_$idx" name="pattern_pass[$idx]" class="$dpt_class" value="{$pattern['match_pattern_pass']}" tabindex="$tabindex"> /
END;
    $tabindex++;
    $dpt_class = $pattern['match_cid'] == '' ? $dpt_title_class : 'dpt-value';
    echo <<< END
        <input title="$ci_tit" type="text" size="10" id="match_cid_$idx" name="match_cid[$idx]" class="$dpt_class" value="{$pattern['match_cid']}" tabindex="$tabindex">]
END;
?>


<button type='button' class='button is-small is-danger has-tooltip-right' data-tooltip='<?php echo __('Delete')?>' onclick='patternsRemove(<?php echo __("$idx") ?>)'><span class='icon is-small'><i class='fa fa-trash'></i></span></button>




      </td>
    </tr>
<?php
  }
  $next_idx = count($dialpattern_array);
?>
    <tr>
      <td colspan="2">
        (<input placeholder="<?php echo $pp_tit?>" type="text" size="8" id="prepend_digit_<?php echo $next_idx?>" name="prepend_digit[<?php echo $next_idx?>]" class="dial-pattern dpt-title" value="" tabindex="<?php echo ++$tabindex;?>">) +
        <input placeholder="<?php echo $pf_tit?>" type="text" size="6" id="pattern_prefix_<?php echo $next_idx?>" name="pattern_prefix[<?php echo $next_idx?>]" class="dpt-title" value="" tabindex="<?php echo ++$tabindex;?>"> |
        [<input placeholder="<?php echo $mp_tit?>" type="text" size="20" id="pattern_pass_<?php echo $next_idx?>" name="pattern_pass[<?php echo $next_idx?>]" class="dpt-title" value="" tabindex="<?php echo ++$tabindex;?>"> /
        <input placeholder="<?php echo $ci_tit?>" type="text" size="10" id="match_cid_<?php echo $next_idx?>" name="match_cid[<?php echo $next_idx?>]" class="dpt-title" value="" tabindex="<?php echo ++$tabindex;?>">]
<button type='button' class='button is-small is-danger has-tooltip-right' data-tooltip='<?php echo __('Delete')?>' onclick='patternsRemove(<?php echo __("$next_idx") ?>)'><span class='icon is-small'><i class='fa fa-trash'></i></span></button>

      </td>
    </tr>
    <tr id="last_row"></tr> 
    </table></div></tr>
    <tr><td colspan="2">
      <input type="button" id="dial-pattern-add" class='button is-small is-rounded' value="<?php echo __("+ Add More Dial Pattern Fields")?>" />
    </td></tr>
<?php
  $tabindex += 2000; // dejar espacio para la inserción dinámica de nuevos campos
?>
		<tr>
			<td>
			<a href=# class="info"><?php echo __("Dial patterns wizards")?><span>
					<?php echo __("These options provide a quick way to add outbound dialing rules. Follow the prompts for each.")?><br>
					<strong><?php echo __("Lookup local prefixes")?></strong> <?php echo __("This looks up your local number on www.localcallingguide.com (NA-only), and sets up so you can dial either 7, 10 or 11 digits (5551234, 6135551234, 16135551234) to access this route.")?><br>
					<strong><?php echo __("Upload from CSV")?></strong> <?php echo sprintf(__("Upload patterns from a CSV file replacing existing entries. If there are no headers then the file must have 4 columns of patterns in the same order as in the GUI. You can also supply headers: %s, %s, %s and %s in the first row. If there are less then 4 recognized headers then the remaining columns will be blank"),'<strong>prepend</strong>','<strong>prefix</strong>','<strong>match pattern</strong>','<strong>callerid</strong>')?><br>
					</span></a>
			<input id="npanxx" name="npanxx" type="hidden" />
			<script language="javascript">
			
			function populateLookup() {
<?php 
	if (function_exists("curl_init")) { // curl está instalado
?>				
				//var npanxx = prompt("What is your areacode + prefix (NPA-NXX)?", document.getElementById('areacode').value);
				do {
					var npanxx = <?php echo 'prompt("'.__("What is your areacode + prefix (NPA-NXX)?\\n\\n(Note: this database contains North American numbers only, and is not guaranteed to be 100% accurate. You will still have the option of modifying results.)\\n\\nThis may take a few seconds.").'")' ?>;
					if (npanxx == null) return;
				} while (!npanxx.match("^[2-9][0-9][0-9][-]?[2-9][0-9][0-9]$") && <?php echo '!alert("'.__("Invalid NPA-NXX. Must be of the format \'NXX-NXX\'").'")'?>);
				
				document.getElementById('npanxx').value = npanxx;
				document.getElementById('mainform').action.value = "populatenpanxx";
        clearPatterns();
				document.getElementById('mainform').submit();
<?php  
	} else { // curl no está instalado
?>
				<?php echo "alert('".__("Error: Cannot continue!\\n\\nPrefix lookup requires cURL support in PHP on the server. Please install or enable cURL support in your PHP installation to use this function. See http://www.php.net/curl for more information.")."')"?>;
<?php 
	}
?>
			}

			function insertCode() {
        // ocultar el cuadro de archivo si no se estableció nada
        if ($('#pattern_file').val() == '') {
          $('#pattern_file').hide();
        }
				code = document.getElementById('inscode').value;
				insert = '';
				switch(code) {
					case "local":
            insert = '<?php echo __("NXXXXXX") ?>';
					break;
					case "local10":
            insert = '<?php echo __("NXXXXXX,NXXNXXXXXX") ?>';
					break;
					case 'tollfree':
            insert = '<?php echo __("1800NXXXXXX,1888NXXXXXX,1877NXXXXXX,1866NXXXXXX,1855NXXXXXX,1844NXXXXXX") ?>';
					break;
					case "ld":
            insert = '<?php echo __("1NXXNXXXXXX") ?>';
					break;
					case "int":
            insert = '<?php echo __("011.") ?>';
					break;
					case 'info':
            insert = '<?php echo __("411,311") ?>';
					break;
					case 'emerg':
            insert = '<?php echo __("911") ?>';
					break;
					case 'lookup':
						populateLookup();
						insert = '';
					break;
					case 'csv':
            $('#pattern_file').show().trigger('click');
            return true;
					break;
				}

        patterns = insert.split(',')
        for (var i in patterns) {
          addCustomField("","",patterns[i],"");
        }

				// reset element
				document.getElementById('inscode').value = '';
			}
			
			--></script>
			<td>
				<select onChange="insertCode();" id="inscode" class='componentSelect'>
			<option value=""><?php echo __("(pick one)")?></option>
			<option value="local"><?php echo __("Local 7 digit")?></option>
			<option value="local10"><?php echo __("Local 7/10 digit")?></option>
			<option value="tollfree"><?php echo __("Toll-free")?></option>
			<option value="ld"><?php echo __("Long-distance")?></option>
			<option value="int"><?php echo __("International")?></option>
			<option value="info"><?php echo __("Information")?></option>
			<option value="emerg"><?php echo __("Emergency")?></option>
			<option value="lookup"><?php echo __("Lookup local prefixes")?></option>
			<option value="csv"><?php echo __("Upload from CSV")?></option>
				</select>
        <input type="file" name="pattern_file" id="pattern_file" tabindex="<?php echo ++$tabindex;?>"/>
			</td>
		</tr>
		<?php if (isset($extdisplay) && !empty($extdisplay) && !empty($dialpattern_array)) {?>
		<tr>
		    <td><a href=# class="info"><?php echo __("Export Dialplans as CSV")?><span><?php echo sprintf(__("Export patterns as a CSV file with headers listed as: %s, %s, %s and %s in the first row."),'<strong>prepend</strong>','<strong>prefix</strong>','<strong>match pattern</strong>','<strong>callerid</strong>')?></span><a></td>
            <td><input type="button" class="button is-small is-rounded" onclick="parent.location='config.php?quietmode=1&amp;handler=file&amp;file=export.html.php&amp;module=core&amp;display=routing&amp;extdisplay=<?php echo $extdisplay;?>'" value="<?php echo __('Export')?>"></td>
		</tr>
		<?php } ?>
    <tr>
      <td colspan="2"><h5><a href=# class="info"><?php echo __("Trunk Sequence for Matched Routes")?><span><?php echo __("The Trunk Sequence controls the order of trunks that will be used when the above Dial Patterns are matched. <br><br>For Dial Patterns that match long distance numbers, for example, you'd want to pick the cheapest routes for long distance (ie, VoIP trunks first) followed by more expensive routes (POTS lines).")?><br></span></a></h5></td>
    </tr>
<?php 
$key = -1;
$positions=count($trunkpriority);
foreach ($trunkpriority as $key=>$trunk) {
?>
		<tr>
			<td><?php echo $key; ?>&nbsp;&nbsp;
		    <select id='trunkpri<?php echo $key ?>' name="trunkpriority[<?php echo $key ?>]" style="background: <?php echo ($trunkstate[$trunk] ?? '')=="off"?"#FFF":"#DDD" ?> ;" onChange="showDisable(<?php echo $key ?>); return true;" class='componentSelectAutoWidth'>
				<option value=""></option>
				<?php 
				foreach ($trunks as $name=>$display_description) {
					if ($trunkstate[$name] == 'off') {
						echo "<option id=\"trunk".$key."\" name=\"trunk".$key."\" value=\"".$name."\" style=\"_background: #EEE;\" ".($name == $trunk ? "selected" : "").">".str_replace('AMP:', '', $display_description)."</option>";
					} else {
						echo "<option id=\"trunk".$key."\" name=\"trunk".$key."\" value=\"".$name."\" style=\"_background: #DDD;\" ".($name == $trunk ? "selected" : "").">".str_replace('AMP:', '', $display_description)."</option>";
					}
				}
				?>
				</select>
				
<button type='button' class='button is-small is-danger has-tooltip-right' data-tooltip='<?php echo __('Delete')?>' onclick='deleteTrunk(<?php echo $key ?>)'><span class='icon is-small'><i class='fa fa-trash'></i></span></button>

			<?php   // subir
			if ($key > 0) {?>
				<img src="images/resultset_up.png" onclick="repositionTrunk('<?php echo $key ?>','up')" alt="<?php echo __("Move Up")?>" style="cursor:pointer; float:none; margin-left:0px; margin-bottom:0px;" width="12px" height="12px">
			<?php  } else { ?>
				<img src="images/blank.gif" style="float:none; margin-left:0px; margin-bottom:0px;" width="9" height="11">
			<?php  }
			
			// bajar
			
			if ($key < ($positions-1)) {?>
				<img src="images/resultset_down.png" onclick="repositionTrunk('<?php echo $key ?>','down')" alt="<?php echo __("Move Down")?>"  style="cursor:pointer; float:none; margin-left:0px; margin-bottom:0px;" width="12px" height="12px">
			<?php  } else { ?>
				<img src="images/blank.gif" style="float:none; margin-left:0px; margin-bottom:0px;" width="9" height="11">
			<?php  } ?>
			</td>
		</tr>
<?php 
} // foreach

$key += 1; // este será el siguiente valor de clave
$name = "";

// mostrar 1 casilla adicional si se está editando, o una por cada troncal (hasta un máximo de 3)
$num_new_boxes = ($extdisplay ? 1 : ((count($trunks) > 3) ? 3 : count($trunks)));

for ($i=0; $i < $num_new_boxes; $i++) {
?>
		<tr>
			<td><?php echo $key; ?>&nbsp;&nbsp;
				<select id='trunkpri<?php echo $key ?>' name="trunkpriority[<?php echo $key ?>]" class='componentSelectAutoWidth'>
				<option value="" SELECTED></option>
				<?php 
				foreach ($trunks as $name=>$display_description) {
					if ($trunkstate[$name] == 'off') {
					echo "<option value=\"".$name."\">".str_replace('AMP:', '', $display_description)."</option>";
					} else {
					echo "<option value=\"".$name."\" style=\"background: #DDD;\" >*".ltrim($display_description,"AMP:")."*</option>";
					}
				}
				?>
				</select>
			</td>
		</tr>
<?php 
	$key++;
} //para 0..$num_new_boxes?>

    <tr>
      <td colspan="2"><h5><a href=# class="info"><?php echo __("Optional Destination on Congestion")?><span><?php echo __("If all the trunks fail because of Asterisk 'CONGESTION' dialstatus you can optionally go to a destination such as a unique recorded message or anywhere else. This destination will NOT be engaged if the trunk is reporting busy, invalid numbers or anything else that would imply the trunk was able to make an 'intelligent' choice about the number that was dialed. The 'Normal Congestion' behavior is to play the 'All Circuits Busy' recording or other options configured in the Route Congestion Messages module when installed.")?><br></span></a></h5></td>
    </tr>
<?php
echo drawselects(!empty($dest)?$dest:null,0,false,true,__("Normal Congestion"),false);
?>

		</table>
 
</form>
<script>

$(function(){
  /* Add a Custom Var / Val textbox */
  $("#dial-pattern-add").on('click',function(){
    addCustomField('','','','');
  });
  $('#pattern_file').hide();
}); 

function patternsRemove(idx) {
  $("#prepend_digit_"+idx).parent().parent().remove();
}

function addCustomField(prepend_digit, pattern_prefix, pattern_pass, match_cid) {
  var idx = $(".dial-pattern").length;
  var idxp = idx - 1;
  var tabindex = parseInt($("#match_cid_"+idxp).attr('tabindex')) + 1;
  var tabindex1 = tabindex + 2;
  var tabindex2 = tabindex + 3;
  var tabindex3 = tabindex + 4;
  var dpt_title = 'dpt-title';
  var dpt_prepend_digit = prepend_digit == '' ? dpt_title : 'dpt-value';
  var dpt_pattern_prefix = pattern_prefix == '' ? dpt_title : 'dpt-value';
  var dpt_pattern_pass = pattern_pass == '' ? dpt_title : 'dpt-value';
  var dpt_match_cid = match_cid == '' ? dpt_title : 'dpt-value';

  var new_insert = $("#last_row").before('\
  <tr>\
    <td colspan="2">\
    (<input placeholder="<?php echo $pp_tit?>" type="text" size="8" id="prepend_digit_'+idx+'" name="prepend_digit['+idx+']" class="dial-pattern '+dpt_prepend_digit+'" value="'+prepend_digit+'" tabindex="'+tabindex+'">) +\
    <input placeholder="<?php echo $pf_tit?>" type="text" size="6" id="pattern_prefix_'+idx+'" name="pattern_prefix['+idx+']" class="'+dpt_pattern_prefix+'" value="'+pattern_prefix+'" tabindex="'+tabindex1+'"> |\
    [<input placeholder="<?php echo $mp_tit?>" type="text" size="20" id="pattern_pass_'+idx+'" name="pattern_pass['+idx+']" class="'+dpt_pattern_pass+'" value="'+pattern_pass+'" tabindex="'+tabindex2+'"> /\
    <input placeholder="<?php echo $ci_tit?>" type="text" size="10" id="match_cid_'+idx+'" name="match_cid['+idx+']" class="'+dpt_match_cid+'" value="'+match_cid+'" tabindex="'+tabindex3+'">] \
    <button type="button" class="button is-small is-danger has-tooltip-right" data-tooltip="<?php echo __('Delete')?>" onclick="patternsRemove('+idx+')"><span class="icon is-small""><i class="fa fa-trash"></i></span></button>\
    </td>\
  </tr>\
  ').prev();

  return idx;
}

var theForm = document.getElementById('mainform');

if (theForm.routename.value == "") {
	theForm.routename.focus();
} else {
	theForm.outcid.focus();
}

function showDisable(key) {
<?php
	$bgmap = 'bgc = {';
	foreach ($trunks as $name=>$display_description) {
		$bgmap .= " \"$name\":";
		$bgmap .= ($trunkstate[$name] == 'off')?'"#FFF",':'"#DDD",';
	}
	echo rtrim($bgmap,',')." };\n";
?>
	if (document.getElementById('trunkpri'+key).value =='') {
		document.getElementById('trunkpri'+key).style.background = '#FFF';
	} else {
		document.getElementById('trunkpri'+key).style.background = bgc[document.getElementById('trunkpri'+key).value];
	}
}

function routeEdit_onsubmit(theForm) {
	var msgInvalidRouteName = "<?php echo __('Route name is invalid, please try again'); ?>";
	var msgInvalidRoutePwd = "<?php echo __('Route password must be numeric or leave blank to disable'); ?>";
	var msgInvalidOutboundCID = "<?php echo __('Invalid Outbound CallerID'); ?>";

	var rname = theForm.routename.value;
	if (!rname.match('^[a-zA-Z0-9][a-zA-Z0-9_\-]+$'))
		return warnInvalid(theForm.routename, msgInvalidRouteName);
	
	defaultEmptyOK = true;
	if (!isInteger(theForm.routepass.value))
		return warnInvalid(theForm.routepass, msgInvalidRoutePwd);
	if (!isCallerID(theForm.outcid.value))
		return warnInvalid(theForm.outcid, msgInvalidOutboundCID);
	
	defaultEmptyOK = false;
  /* TODO: agregar algún tipo de validación de los patrones de marcado
	if (!isDialpattern(theForm.dialpattern.value))
		return warnInvalid(theForm.dialpattern, msgInvalidDialPattern);
    */
	
  // una ruta sin troncal no puede sacar llamadas
  var msgNoTrunk = "<?php echo __('Select at least one trunk for the route.'); ?>";
  var trunk_ok = false;
  $("select[name^='trunkpriority']").each(function() {
    if ($(this).val()) {
      trunk_ok = true;
      return false;
    }
  });
  if (!trunk_ok) {
    return warnInvalid($("select[name^='trunkpriority']").get(0), msgNoTrunk);
  }

  clearPatterns();
  return validatePatterns();
}

function clearPatterns() {
  $(".dpt-display").each(function() {
    if($(this).val() == $(this).data("defText")) {
      $(this).val("");
    }
  });
  return true;
}

function validatePatterns() {
  var one_good = false;
  var culprit;
  var msgInvalidDialPattern;
  defaultEmptyOK = false;

  $(".dpt-display, .dpt-value").each(function() {
    if ($(this).val().trim() == '') {
    } else if (!isDialpattern($(this).val())) {
      culprit = this;
      return false;
    } else {
      one_good = true;
    }
  });

  if (culprit == undefined && !one_good) {
    if ($('#inscode').val() == 'csv') {
      return true;
    }
    culprit = $('.toggleval:visible').get(0);
	  msgInvalidDialPattern = "<?php echo __('No dial pattern, there must be at least one'); ?>";
  } else {
	  msgInvalidDialPattern = "<?php echo __('Dial pattern is invalid'); ?>";
  }
  if (culprit != undefined) {
    return warnInvalid(culprit, msgInvalidDialPattern);
  } else {
    return true;
  }
}

//TODO: maybe add action vs. it being blank and assumed above?
function repositionTrunk(key,direction) {
  switch (direction) {
  case 'up':
  case 'down':
    document.getElementById('repotrunkdirection').value=direction;
    document.getElementById('repotrunkkey').value=key;
    clearPatterns();
    $.LoadingOverlay('show');
    $('#mainform').trigger('submit');
    break;
  }
}

function deleteTrunk(key) {
	document.getElementById('trunkpri'+key).value = '';
    clearPatterns();
    $.LoadingOverlay('show');
    $('#mainform').trigger('submit');
}

function repositionRoute(key,direction){
  switch (direction) {
  case 'up':
  case 'down':
  case 'top':
  case 'bottom':
    document.getElementById('reporoutedirection').value=direction;
    document.getElementById('reporoutekey').value=key;
    document.getElementById('action').value='prioritizeroute';
    clearPatterns();
    $.LoadingOverlay('show');
    $('#mainform').trigger('submit');
    break;
  }
}

<?php echo js_display_confirmation_toasts(); ?>
</script>
</div> <!-- fin del div content, asegurarse de incluir las etiquetas script antes -->
<?php echo form_action_bar($extdisplay); ?>
