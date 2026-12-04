<?php /* $Id */
/*
 * Tlania PBX
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Modified by Tlania: empty-state message when there are no extensions.
 * Modifications Copyright (c) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: Copyright (C) 2008 Philippe Lindheimer & Bandwidth.com (plindheimer at bandwidth dot com)
 * SPDX-FileCopyrightText: Copyright (C) 2011 Mikael Carlsson (mickecarlsson at gmail dot com)
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-2.0-only
 */
if (!defined('TLANIAPBX_IS_AUTH')) { die('No direct script access allowed'); }
// Copyright (C) 2008 Philippe Lindheimer & Bandwidth.com (plindheimer at bandwidth dot com)
// Copyright (C) 2011 Mikael Carlsson (mickecarlsson at gmail dot com)
//
// This program is free software; you can redistribute it and/or
// modify it under the terms of the GNU General Public License
// as published by the Free Software Foundation, version 2
// of the License.
//
// This program is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.

// TODO:
// Localización
// obtener todas las configuraciones de astdb para las extensiones - HECHO
// hacer clic en el interruptor de bulltest/checks cambia el estado
// lo mismo para VmX: habilitar o deshabilitar o, si hay tiempo, cambiar destinos
// hacer la tabla desplazable manteniendo visibles los encabezados

$dispnum = 'extensionsettings';
$extension = __("Extension");
$vmxlocator = __("VmX Locator");
$followme   = __("Follow-Me");
$callstatus = __("Call status");
$status     =__("Status");

global $active_modules;

$html_txt = '<div class="content">';

if (!$extdisplay) {
        $html_txt .= '<h2>'.__("TlaniaPBX Extension Settings").'</h2>';
}
$full_list = framework_check_extension_usage(true);
// No desperdiciar llamadas a astman, obtener todas las claves de familia en una sola llamada
// Obtener todas las configuraciones de AMPUSER
$ampuser = $astman->database_show("AMPUSER");
// Obtener todas las configuraciones de CW
$cwsetting = $astman->database_show("CW");
// obtener todas las configuraciones de CF
$cfsetting = $astman->database_show("CF");
// obtener todas las configuraciones de CFB
$cfbsetting = $astman->database_show("CFB");
// obtener todas las configuraciones de CFU
$cfusetting = $astman->database_show("CFU");
// obtener todas las configuraciones de DND
$dndsetting = $astman->database_show("DND");

foreach ($full_list as $key => $value) {
  $vmxcolor = "BLACK;\"";
  $sub_heading_id = $txtdom = $active_modules[$key]['rawname'];
  if ($active_modules[$key]['rawname'] != 'core' || ($quietmode && !isset($_REQUEST[$sub_heading_id]))) {
    continue; // solo queremos core
  }
  if ($txtdom == 'core') {
    $active_modules[$key]['name'] = 'Extensions';
    $core_heading = $sub_heading =  modgettext::_($active_modules[$key]['name'], $txtdom);
  } else {
    $sub_heading =  modgettext::_($active_modules[$key]['name'], $txtdom);
  }
  $module_select[$sub_heading_id] = $sub_heading;
  $html_txt_arr[$sub_heading] =   "<div class=\"$sub_heading_id\"><table id=\"set_table\" class='table is-borderless is-narrow is-striped notfixed'><tr>";
  $html_txt_arr[$sub_heading] .=  "<tr><td><strong>".$extension."</strong></td>";
  $html_txt_arr[$sub_heading] .=  "<td colspan=\"7\" align=\"center\"><strong>".$vmxlocator."</strong></td>";
  $html_txt_arr[$sub_heading] .=  "<td colspan=\"2\" align=\"center\"><strong>".$followme."</strong></td>";
  $html_txt_arr[$sub_heading] .=  "<td colspan=\"5\" align=\"center\"><strong>".$callstatus."</strong></td>";
  $html_txt_arr[$sub_heading] .=  "</tr><td>&nbsp;</td>";
  $html_txt_arr[$sub_heading] .=  "<td align=\"center\"><strong>".$status."</strong></td>";
  $html_txt_arr[$sub_heading] .=  "<td align=\"center\"><strong>".__('Busy')."</strong></td>";
  $html_txt_arr[$sub_heading] .=  "<td align=\"center\"><strong>".__('Unavail')."</strong></td>";
  $html_txt_arr[$sub_heading] .=  "<td align=\"center\"><strong>".__('Operator')."</strong></td>";
  $html_txt_arr[$sub_heading] .=  "<td align=\"center\"><strong>".__('Press 0')."</strong></td>";
  $html_txt_arr[$sub_heading] .=  "<td align=\"center\"><strong>".__('Press 1')."</strong></td>";
  $html_txt_arr[$sub_heading] .=  "<td align=\"center\"><strong>".__('Press 2')."</strong></td>";
  $html_txt_arr[$sub_heading] .=  "<td align=\"center\"><strong>FM</strong></td>";
  $html_txt_arr[$sub_heading] .=  "<td align=\"center\"><strong>FM-list</strong></td>";
  $html_txt_arr[$sub_heading] .=  "<td align=\"center\"><strong>CW</strong></td>";
  $html_txt_arr[$sub_heading] .=  "<td align=\"center\"><strong>DND</strong></td>";
  $html_txt_arr[$sub_heading] .=  "<td align=\"center\"><strong>CF</strong></td>";
  $html_txt_arr[$sub_heading] .=  "<td align=\"center\"><strong>CFB</strong></td>";
  $html_txt_arr[$sub_heading] .=  "<td align=\"center\"><strong>CFU</strong></td></tr>\n";

  foreach ($value as $exten => $item) {
    $vmxzero = "";
    $vmxbusy = "<i class='fa fa-square-o'></i>";
    $vmxunavail = "<i class='fa fa-square-o'></i>";
    $description = explode(":",$item['description'],2);
	//Parche para el problema de claves numéricas negativas de PHP 5.3
	//https://bugs.php.net/bug.php?id=51008
	preg_match('/display=(\d+)&/i',$item['edit_url'],$matches);
	$exten = !empty($matches[1]) ? $matches[1] : $exten;
	//end hack
    $html_txt_arr[$sub_heading] .= "<tr><td><a data-tooltip='".(trim($description[1])==''?$exten:$description[1])."' href=\"".$item['edit_url']."\" class=\"has-tooltip-right\">".$exten."</a></td>";
    // ¿VmX está habilitado? Revisar solo busy; si VmX está habilitado, en uno de los estados hay "disabled", "enabled" o "blocked".
    if ( isset($ampuser['/AMPUSER/'.$exten.'/vmx/busy/state'])) {
      // Tenemos uno de los estados; si es "blocked", poner el icono correspondiente
      if ($ampuser['/AMPUSER/'.$exten.'/vmx/busy/state'] == "blocked" ) {
        $vmxstate = "<i class='fa fa-square-o'></i>";
        //$vmxcolor = "\"RED\"";
        $vmxcolor = "GREY;\"";
      } else {
        $vmxstate = "<i class='fa fa-check-square-o'></i>";
      }
      // Obtener los estados de VmX; tenemos Busy o Unavailable habilitado
      if ($ampuser['/AMPUSER/'.$exten.'/vmx/busy/state'] == "enabled") {
        $vmxbusy = "<i class='fa fa-check-square-o'></i>";
      } else {
        $vmxbusy = "<i class='fa fa-square-o'></i>";
      }
      if (isset($ampuser['/AMPUSER/'.$exten.'/vmx/unavail/state']) && $ampuser['/AMPUSER/'.$exten.'/vmx/unavail/state'] == "enabled") {
        $vmxunavail = "<i class='fa fa-check-square-o'></i>";
      } else {
      }
      // ¿Hay un número VmX Busy/Unavail para 0? Si lo hay, mostrarlo; de lo contrario mostrar "Operator"
      if( isset($ampuser['/AMPUSER/'.$exten.'/vmx/busy/0/ext'])) {
        $vmxzero = $ampuser['/AMPUSER/'.$exten.'/vmx/busy/0/ext'];
        $vmxoperator = "<i class='fa fa-square-o'></i>";
      } else {
        $vmxzero = "Operator";
        $vmxoperator = "<i class='fa fa-check-square-o'></i>";
      }
      // ¿Hay un VmX Busy/Unavail para 1? Solo hace falta revisar Busy, ya que el número es el mismo para busy y unavail
      if( isset($ampuser['/AMPUSER/'.$exten.'/vmx/busy/1/ext'])) {
        $vmxone = $ampuser['/AMPUSER/'.$exten.'/vmx/busy/1/ext'];
      } else {
        $vmxone = "";
      }
      // ¿Hay un número VmX Busy/Unavailable para 2?
      if( isset($ampuser['/AMPUSER/'.$exten.'/vmx/busy/2/ext'])) {
        $vmxtwo = $ampuser['/AMPUSER/'.$exten.'/vmx/busy/2/ext'];
      } else {
        $vmxtwo = "";
      }
    } else {
      $vmxstate = "<i class='fa fa-square-o'></i>";
      $vmxoperator = "<i class='fa fa-square-o'></i>";

      $vmxone = $vmxtwo = "";
    };

    $html_txt_arr[$sub_heading] .= "<td align=\"center\">".$vmxstate."</td>";
    $html_txt_arr[$sub_heading] .= "<td align=\"center\">".$vmxbusy."</td>";
		$html_txt_arr[$sub_heading] .= "<td align=\"center\">$vmxunavail</td>";
		$html_txt_arr[$sub_heading] .= "<td align=\"center\">$vmxoperator</td>";
    $html_txt_arr[$sub_heading] .= "<td>".$vmxzero."</td>";
    $html_txt_arr[$sub_heading] .= "<td>".$vmxone."</td>";
		$html_txt_arr[$sub_heading] .= "<td>".$vmxtwo."</td>";
    // ¿La extensión tiene followme habilitado?
    $fm = "<i class='fa fa-square-o'></i>";
    $fmstate = false;
    if( isset($ampuser['/AMPUSER/'.$exten.'/followme/ddial'])) {
      if( $ampuser['/AMPUSER/'.$exten.'/followme/ddial'] == "DIRECT" || $ampuser['/AMPUSER/'.$exten.'/followme/ddial'] == "EXTENSION") {
        $fm = "<i class='fa fa-check-square-o'></i>";
        $fmstate = true;
      } else {
        $fm = "<i class='fa fa-square-o'></i>";
        $fmstate = false;
      }
    }
    $html_txt_arr[$sub_heading] .= "<td align=\"center\">".$fm."</td>";
    // Si follow-me está habilitado, obtener la lista de follow-me
    if($fmstate && isset($ampuser['/AMPUSER/'.$exten.'/followme/grplist'])) {
      $fmlist = str_replace("-","<br>",$ampuser['/AMPUSER/'.$exten.'/followme/grplist']);
    } else {
    $fmlist = "";
		}
    $html_txt_arr[$sub_heading] .= "<td>".$fmlist."</td>";
    $fmlist = ""; // Vaciar la lista
    // Ahora obtener CW, CF, CFB y CFU si están establecidos
    if( isset($cwsetting['/CW/'.$exten]) && $cwsetting['/CW/'.$exten] == "ENABLED" ) {
        $cw = "<i class='fa fa-check-square-o'></i>";
    } else {
        $cw = "<i class='fa fa-square-o'></i>";
    }
    if( isset($dndsetting['/DND/'.$exten]) && $dndsetting['/DND/'.$exten] == "YES" ) {
        $dnd = "<i class='fa fa-check-square-o'></i>";
    } else {
        $dnd = "<i class='fa fa-square-o'></i>";
    }
    if( isset($cfsetting['/CF/'.$exten])) {
      $cf = $cfsetting['/CF/'.$exten];
    } else {
      $cf = "";
    }
		if( isset($cfbsetting['/CFB/'.$exten])) {
			$cfb = $cfbsetting['/CFB/'.$exten];
    } else {
      $cfb = "";
    }
    if( isset($cfusetting['/CFU/'.$exten])) {
      $cfu = $cfusetting['/CFU/'.$exten];
    } else {
      $cfu = "";
    }
    $html_txt_arr[$sub_heading] .= "<td align=\"center\">".$cw."</td>";
		$html_txt_arr[$sub_heading] .= "<td align=\"center\">".$dnd."</td>";
		$html_txt_arr[$sub_heading] .= "<td>".$cf."</td>";
    $html_txt_arr[$sub_heading] .= "<td>".$cfb."</td>";
    $html_txt_arr[$sub_heading] .= "<td>".$cfu."</td>";
    $html_txt_arr[$sub_heading] .= "</tr>\n";
  }
  $html_txt_arr[$sub_heading] .= "</table>";
}

function core_top($a, $b) {
        global $core_heading;

        if ($a == $core_heading) {
                return -1;
        } elseif ($b == $core_heading) {
                return 1;
        } elseif ($a != $b) {
                return $a < $b ? -1 : 1;
        } else {
                return 0;
        }
}

// aún no hay extensiones ni dispositivos: no se agregó nada a la lista
if (!isset($html_txt_arr) || !is_array($html_txt_arr)) {
        $html_txt_arr = array();
}
if (!isset($module_select) || !is_array($module_select)) {
        $module_select = array();
}
uksort($html_txt_arr, 'core_top');
if (!$quietmode) {
        //asort($module_select);
        uasort($module_select, 'core_top');
}

if (isset($sub_heading) && isset($html_txt_arr[$sub_heading])) {
        $html_txt_arr[$sub_heading] .= "</table></div>";
}
$html_txt .= implode("\n",$html_txt_arr);
// sin extensiones el bucle no arma ninguna tabla: mostrar un aviso en lugar de una página vacía
if (empty($html_txt_arr)) {
        $html_txt .= '<article class="message is-info"><div class="message-body">'.__("There are no extensions yet.").'</div></article>';
}
echo $html_txt."</div>";
?>
