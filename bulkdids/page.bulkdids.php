<?php
/*
 * Tlania PBX
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Modified by Tlania: product name changed to Tlania; comments translated to Spanish; ported to PHP 8.5 and Asterisk 24.
 * Modifications Copyright (c) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: Copyright 2006 Seth Sargent, Steven Ward
 * SPDX-FileCopyrightText: Portions Copyright 2009, 2011 Mikael Carlsson, mickecamino@gmail.com
 * SPDX-FileCopyrightText: Copyright 2013 Schmooze Com Inc.
 * SPDX-FileCopyrightText: Copyright 2022 Issabel Foundation
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
if (!defined('TLANIAPBX_IS_AUTH')) { die('No direct script access allowed'); }
//  License for all code of this IssabelPBX module can be found in the license file inside the module directory
//  Copyright 2006 Seth Sargent, Steven Ward
//  Portions Copyright 2009, 2011 Mikael Carlsson, mickecamino@gmail.com
//  Copyright 2013 Schmooze Com Inc.
//  Copyright 2022 Issabel Foundation
include('bulkdids.inc.php');
$tabindex = isset($tabindex) ? $tabindex : 0;

set_time_limit(3000);

function bulkdids_fatal($text)  {
    $clean = str_replace("</script>","",str_replace("<script>javascript:alert('","",$text));
    return "\t".$clean."\n";
}

// $change se usa como indicador de si se necesita o no una recarga. Si no
// se hacen cambios, no se solicitará recargar.
$change = false;
$output = "";

$csv_type = isset($_REQUEST["csv_type"]) ? $_REQUEST["csv_type"] : "";
if ($csv_type == "output") {
    bulkdids_exportdids_all();
} elseif ($csv_type == "input") {

    if (!$_SESSION["AMP_user"]->checkSection("did")) {
        $output = "<h3>".__("Access denied due to Administrator restrictions")."</h3>";
    } else {

        $aFields = array (
            "action" => array(false, -1),
            "DID" => array(false, -1),
            "description" => array(false, -1),
            "destination" => array(false, -1),
            "cidnum" => array(false, -1),
            "pricid" => array(false, -1),
            "alertinfo" => array(false, -1),
            "grppre" => array(false, -1),
            "mohclass" => array(false, -1),
            "ringing" => array(false, -1),
            "delay_answer" => array(false, -1),
            "privacyman" => array(false, -1),
            "pmmaxretries" => array(false, -1),
            "pmminlength" => array(false, -1),
            "cidlookup" => array(false, -1),
            "langcode" => array(false, 1),
            "faxdetect" => array(false, -1),
            "faxdetectiontype" => array(false, -1),
            "faxdetectiontime" => array(false, -1),
            "faxdestination" => array(false, -1));

        $fh = fopen($_FILES["csvFile"]["tmp_name"], "r");
        if ($fh == NULL) {
            $file_ok = FALSE;
        } else {
            $file_ok = TRUE;
        }

        $k = 0;
        $i = 0;

        while ($file_ok && (($aInfo = fgetcsv($fh, 2000, ",", "\"", "\\")) !== FALSE)) {
            $k++;
            if (empty($aInfo[0])) {
                continue;
            }

            // Si es la primera fila, hay que revisar cada campo listado (son los encabezados)
            if ($i==0) {
                for ($j=0; $j<count($aInfo); $j++) {
                    $aKeys = array_keys($aFields);
                    foreach ($aKeys as $sKey) {
                        if ($aInfo[$j] == $sKey) {
                            $aFields[$sKey][0] = true;
                            $aFields[$sKey][1] = $j;
                        }
                    }
                }
                $i++;
                $output .= sprintf(__("Row %s: Headers parsed."),$k)."<br>";
                continue;
            }

            if ($aFields["action"][0]) {
                $vars["action"] = trim($aInfo[$aFields["action"][1]]);
            }

            if ($aFields["DID"][0]) {
                $vars["extension"]  = trim($aInfo[$aFields["DID"][1]]);
            }

            if ($aFields["description"][0]) {
                $vars["description"] = trim($aInfo[$aFields["description"][1]]);
            }

            if ($aFields["destination"][0]) {
                $vars["destination"] = trim($aInfo[$aFields["destination"][1]]);
            }

            if ($aFields["cidnum"][0]) {
                $vars["cidnum"] = trim($aInfo[$aFields["cidnum"][1]]);
            }

            if ($aFields["pricid"][0]) {
                $vars["pricid"] = trim($aInfo[$aFields["pricid"][1]]);
            }

            if ($aFields["alertinfo"][0]) {
                $vars["alertinfo"] = trim($aInfo[$aFields["alertinfo"][1]]);
            }

            if ($aFields["grppre"][0]) {
                $vars["grppre"] = trim($aInfo[$aFields["grppre"][1]]);
            }

            if ($aFields["mohclass"][0] && $aInfo[$aFields["mohclass"][1]]) {
                $vars["mohclass"] = trim($aInfo[$aFields["mohclass"][1]]);
            }
            else  {
                $vars["mohclass"] = "default";
            }
            if ($aFields["ringing"][0]) {
                $vars["ringing"] = trim($aInfo[$aFields["ringing"][1]]);
            }

            if ($aFields["delay_answer"][0]) {
                $vars["delay_answer"] = trim($aInfo[$aFields["delay_answer"][1]]);
            }
            // Si privacyman está habilitado, revisar pmmaxretries y pmminlength
            if ($aFields["privacyman"][0]) {
                $vars["privacyman"] = trim($aInfo[$aFields["privacyman"][1]]);

                if ($aFields["pmmaxretries"][0]) {
                    $vars["pmmaxretries"] = trim($aInfo[$aFields["pmmaxretries"][1]]);
                    if($vars["pmmaxretries"] > "10") $vars["pmmaxretries"] = "10";
                }

                if ($aFields["pmminlength"][0]) {
                    $vars["pmminlength"] = trim($aInfo[$aFields["pmminlength"][1]]);
                    if($vars["pmminlength"] > "15") $vars["pmminlength"] = "15";
                }
            }

            if ($aFields["cidlookup"][0]) {
                $vars["cidlookup"] = trim($aInfo[$aFields["cidlookup"][1]]);
            }

            if ($aFields["langcode"][0]) {
                $vars["langcode"] = trim($aInfo[$aFields["langcode"][1]]);
            }

            if ($aFields["faxdetect"][0]) {
                $vars["faxdetect"] = trim(strtolower($aInfo[$aFields["faxdetect"][1]]));
            }
            if ($aFields["faxdetectiontype"][0]) {
                $vars["faxdetectiontype"] = trim(strtolower($aInfo[$aFields["faxdetectiontype"][1]]));
            }
            if ($aFields["faxdetectiontime"][0]) {
                $vars["faxdetectiontime"] = trim($aInfo[$aFields["faxdetectiontime"][1]]);
                if ($vars["faxdetectiontime"] < 2) {
                    $vars["faxdetectiontime"] = 2;
                } elseif ($vars["faxdetectiontime"] > 10) {
                    $vars["faxdetectiontime"] = 10;
                }
            }
            if ($aFields["faxdestination"][0]) {
                $vars["faxdestination"] = trim($aInfo[$aFields["faxdestination"][1]]);
            }

            $vars["faxexten"] = "default";
            $vars["display"]    = "bulkdids";
            $vars["type"]    = "tool";

            $_REQUEST = $vars;

            // Rechazar la fila antes de crear o reemplazar la ruta (B-004)
            if (in_array($vars["action"], array("add", "edit"), true)) {
                $row_errors = bulkdids_row_errors($vars);
                if (!empty($row_errors)) {
                    foreach ($row_errors as $row_error) {
                        $output .= sprintf(__("Row %s: %s"), $k, $row_error)."<br>";
                    }
                    continue;
                }
            }

            switch ($vars["action"]) {
            case "add":
                ob_start("bulkdids_fatal");
                if(!core_did_add($vars,($vars["destination"]?$vars["destination"]:false)))  {
//                    $output .= "ERROR: ".$vars["extension"]." ".$vars["description"].". See error above<br>";
                    $output .= sprintf(__("Error: %s %s (see error above)."),$vars['extension'],$vars['description'])."<br>";

                }
                else  {
//                    $output .= "Row $k: Added: " . $vars["extension"];
//                    $output .= "<br />";
                    $output .= sprintf(__("Row %s: Added: %s"),$k,$vars['extension'])."<br>";
                }
                // Agregar idioma
                if (isset($vars["langcode"]) && $bulkdids_lang_exists == TRUE) {
                    languages_incoming_update($vars["langcode"],$vars["extension"],$vars["cidnum"]);
                }
                // Agregar la fuente de CID Lookup si existe; si no, omitirla
                if (isset($vars["cidlookup"]) && $vars["cidlookup"] !== '' && $bulkdids_cidlookup_exists == TRUE) {
                    // ¿Hay un cidlookup definido para el índice indicado?
                    if (cidlookup_get($vars["cidlookup"])) {
                        cidlookup_did_add($vars["cidlookup"],$vars["extension"],$vars["cidnum"]);
                    } else {
//                        $output .= "WARNING: Row $k: " . $vars["extension"] . " CID Lookup NOT added, index ".$vars["cidlookup"]." does NOT exist<BR>";
                        $output .= sprintf(__("Warning: Row %s: %s CID Lookup NOT added, index %s does not exist"),$k,$vars['extension'],$vars['cidlookup'])."<br>";
                    }
                }
                //Agregar información de fax entrante
                if (isset($vars["faxdetect"]) && $vars["faxdetect"] == "yes" && $bulkdids_fax_exists == TRUE) {
                    fax_save_incoming($vars["cidnum"],$vars["extension"],true,$vars["faxdetectiontype"],$vars["faxdetectiontime"],$vars["faxdestination"],null);
                }
                ob_end_flush();

                // iniciar la salida de estado para esta fila
                $change = true;
                break;
            case "edit":
                if (core_did_get($vars["extension"],$vars["cidnum"])) {
                    core_did_del($vars["extension"],$vars["cidnum"]);
                    $error = ob_start("bulkdids_fatal");
                    if(!core_did_add($vars,($vars["destination"]?$vars["destination"]:false)))  {
                        //$output .= "ERROR: ".$vars["extension"]." ".$vars["description"].". See error above<br>";
                        $output .= sprintf(__("Error: %s %s (see error above)."),$vars['extension'],$vars['description'])."<br>";
                    }
                    else  {
                        // Editar idioma
                        if (isset($vars["langcode"]) && $bulkdids_lang_exists == TRUE) {
                            languages_incoming_update($vars["langcode"],$vars["extension"],$vars["cidnum"]);
                        }
                        // Editar la fuente de CID Lookup si existe; si no, omitirla
                        if (isset($vars["cidlookup"]) && $vars["cidlookup"] !== '' && $bulkdids_cidlookup_exists == TRUE) {
                            if (cidlookup_get($vars["cidlookup"])) {
                                cidlookup_did_del($vars["extension"],$vars["cidnum"]);
                                cidlookup_did_add($vars["cidlookup"],$vars["extension"],$vars["cidnum"]);
                            } else {
                                //$output .= "WARNING: Row $k: " . $vars["extension"] . " CID Lookup NOT added, index ".$vars["cidlookup"]." does NOT exist<BR>";
                                $output .= sprintf(__("Warning: Row %s: %s CID Lookup NOT added, index %s does not exist"),$k,$vars['extension'],$vars['cidlookup'])."<br>";
                            }
                        }
                        if ($bulkdids_fax_exists == TRUE) {
                            fax_delete_incoming($vars["extension"]."/".$vars["cidnum"]);
                            if (isset($vars["faxdetect"]) && $vars["faxdetect"] == "yes") {
                                fax_save_incoming($vars["cidnum"],$vars["extension"],true,$vars["faxdetectiontype"],$vars["faxdetectiontime"],$vars["faxdestination"],null);
                            }
                        }
//                        $output .= "Row $k: Edited: " . $vars["extension"] . "<BR>";
                        $output .= sprintf(__("Row %s: Edited: %s"),$k,$vars['extension'])."<br>";
                    }

                    ob_end_flush();
                    $change = true;
                } else { $output .= sprintf(__("Row %s: DID (%s) not found, skipping..."),$k, $vars['cidnum'])."<br>"; ob_end_flush(); }
                break;
            case "del":
                if (core_did_get($vars["extension"],$vars["cidnum"])) {
                    core_did_del($vars["extension"],$vars["cidnum"]);
                    $change = true;
                }
                // Eliminar idioma
                if (isset($vars["langcode"]) && $bulkdids_lang_exists == TRUE) {
                    languages_incoming_delete($vars["extension"],$vars["cidnum"]);
                }
                // Eliminar la fuente de CID Lookup
                if (isset($vars["cidlookup"]) && $bulkdids_cidlookup_exists == TRUE) {
                    cidlookup_did_del($vars["extension"],$vars["cidnum"]);
                }
                if ($bulkdids_fax_exists == TRUE) {
                    fax_delete_incoming($vars["extension"]."/".$vars["cidnum"]);
                }
                $output .= sprintf(__("Row %s: Deleted: %s"),$k,$vars['extension'])."<br>";
                break;
            default:
                $output .= sprintf(__("Row %s: Unrecognized action: the only actions recognized are add, edit, del."),$k)."<br>";
                break;
            }

            if ($change) {
                needreload();
            }
        } // fin del bucle while
    }
    $output.=__("Finished")."<br>";
    // dentro de .content: pbxlib.js (doready) muestra «Aplicar Cambios» solo en ese contenedor;
    // el </div> que sigue al guion del final de la página lo cierra
    print "<div class='content'>".$output;

} else {

    $table_output = "";
    $table_rows = bulkdids_generate_table_rows();
    if ($table_rows === NULL) {
        $table_output = "Table unavailable";
    } else {
        $table_output .=    "<table class='rules table is-borderless is-narrow notfixed' rules='rows'>";
        $table_output .=    "<tr valign='top'>
                        <th align='left' valign='top'>#</th>
                        <th align='left' valign='top'>".__('Field')."</th>
                        <th align='left' valign='top'>".__('Default')."</th>
                        <th align='left' valign='top'>".__('Allowed')."</th>
                        <th align='left' valign='top'>".__('Field Details')."</th>
                        <th align='left' valign='top'>".__('Description')."</th>
                    </tr>";
        $i = 1;
        foreach ($table_rows as $row) {
            $table_output .= "<tr>";
            $table_output .= "<td valign='top'>" . $i . "</td>";
            $i++;
            foreach ($row as $col) {
                $text = ($col!='')?__($col):'';
                $table_output .= "<td valign='top'>" . $text . "</td>";
            }
            $table_output .= "</tr>";
        }
        $table_output .= "</table>";
    }

$helptext = __("Manage DIDs in bulk using CSV files.");
$help = '<div class="infohelp">?<span style="display:none;">'.$helptext.'</span></div>';

echo "<div class='content'>";
?>
<form name="uploadcsv" method="post" enctype="multipart/form-data">
<input id="csv_type" name="csv_type" type="hidden" value="none" />
<?php
echo "<div class='is-flex'><h2>".__("Bulk DIDs")."</h2>$help</div>";

$blurb = "Start by downloading the %s (right-click > save as) or clicking the Export DIDs button.";
$blurb2 = "Modify the CSV file to add, edit, or delete DIDs as desired. Then load the CSV file. After the CSV file is processed, the action taken for each row will be displayed.";

echo "<div class='mx-2 mb-3'><p>".sprintf(__($blurb),'<a href="modules/bulkdids/template.csv">'.__('Template CSV file').'</a>').'</p>';
?>
<input type="submit" onclick="document.getElementById('csv_type').value='output';" class='button is-small is-rounded' value="<?php echo __('Export DIDs')?>" />
<?php
echo "<p class='mt-3'>".__($blurb2)."</p></div>\n";
?>

<div class="file has-name is-fullwidth has-addons">
  <label class="file-label">
    <input class="file-input" type="file" name="csvFile" id="csvFile">
    <span class="file-cta">
      <span class="file-icon">
        <i class="fa fa-upload"></i>
      </span>
      <span class="file-label">
<?php echo __('Choose a CSV file...')?>
      </span>
    </span>
    <span class="file-name" id="selected_file_name">
    </span>
  </label>
  <div class='control'><input type='submit' class='button is-info' value="<?php echo __("Upload")?>" onclick="document.getElementById('csv_type').value='input'; $.LoadingOverlay('show')" tabindex="<?php echo ++$tabindex;?>"/></div>
</div>

<!--
&nbsp;&nbsp;CSV File to Load: <input name="csvFile" type="file" />
<input type="submit" onclick="document.getElementById('csv_type').value='input';"  value="<?php echo __('Load File')?>" />
-->

</form>
<div class="box">
<h3><?php echo __('Bulk DIDs CSV File Columns');?></h3>
<p>
<?php echo __('The table below explains each column in the CSV file. You can change the column order of the CSV file as you like, however, the column names must be preserved.');?>
</p>
<?php
    print $table_output;
}
?>
</div>

<script>
$(function(){
    const fileInput = document.querySelector("input[type=file]");
    if(fileInput!==null) {
      fileInput.onchange = () => {
        if (fileInput.files.length > 0) {
          const fileName = document.querySelector(".file-name");
          fileName.textContent = fileInput.files[0].name;
        }
      }
    }
})
</script>
</div>
