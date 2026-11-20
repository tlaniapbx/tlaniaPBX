<?php
//	License for all code of this IssabelPBX module can be found in the license file inside the module directory
//  Portions Copyright (C) 2011 Igor Okunev
//  Portions Copyright (C) 2011 Mikael Carlsson
//	Copyright 2013 Schmooze Com Inc.
//
if (!defined('ISSABELPBX_IS_AUTH')) { die('No direct script access allowed'); }

global $amp_conf, $db;
// ¿Se especificó una contraseña de cifrado? Si no, usar la suministrada.
$REC_CRYPT_PASSWORD = (isset($amp_conf['AMPPLAYKEY']) && trim($amp_conf['AMPPLAYKEY']) != "")?trim($amp_conf['AMPPLAYKEY']):'TheWindCriesMary';
$dispnum = "cdr";
$db_result_limit = 100;

// Verificar si la base de datos y/o la tabla cdr están definidas; si no, usar la configuración predeterminada
$db_name = !empty($amp_conf['CDRDBNAME'])?$amp_conf['CDRDBNAME']:"asteriskcdrdb";
$db_table_name = !empty($amp_conf['CDRDBTABLENAME'])?$amp_conf['CDRDBTABLENAME']:"cdr";
$system_monitor_dir = isset($amp_conf['ASTSPOOLDIR'])?$amp_conf['ASTSPOOLDIR']."/monitor":"/var/spool/asterisk/monitor";

// si CDRDBHOST y CDRDBTYPE no están vacíos se asume una conexión externa y no se usa la conexión predeterminada
//
if (!empty($amp_conf["CDRDBHOST"]) && !empty($amp_conf["CDRDBTYPE"])) {
	// Solo servidores MySQL/MariaDB: PEAR DB está incluido con su controlador mysqli
	// únicamente (no existe controlador mysql ni pgsql en PHP 8 / en este paquete).
	$db_hash = array('mysql' => 'mysqli', 'mysqli' => 'mysqli');
	$cdr_db_type = strtolower(trim((string)$amp_conf["CDRDBTYPE"]));
	if (!isset($db_hash[$cdr_db_type])) {
		die_issabelpbx(sprintf(__("Unsupported Remote CDR DB Type (CDRDBTYPE) '%s': only 'mysql' (MySQL/MariaDB) is supported. Fix it in Advanced Settings."), preg_replace('/[^A-Za-z0-9_.-]/', '?', $cdr_db_type)));
	}
	$db_type = $db_hash[$cdr_db_type];
	$db_host = trim((string)$amp_conf["CDRDBHOST"]);
	$db_user = empty($amp_conf["CDRDBUSER"]) ? $amp_conf["AMPDBUSER"] : $amp_conf["CDRDBUSER"];
	$db_pass = empty($amp_conf["CDRDBPASS"]) ? $amp_conf["AMPDBPASS"] : $amp_conf["CDRDBPASS"];
	// DSN en arreglo: la contraseña se pasa tal cual (la forma URL decodifica %xx y
	// depende de cómo se separen @ : / ? #).
	$datasource = array(
		'phptype'  => $db_type,
		'username' => $db_user,
		'password' => $db_pass,
		'database' => $db_name,
	);
	// CDRDBHOST puede ser "host", "host:port", "[ipv6]", "[ipv6]:port" o
	// "unix(/path/to/socket)", como en la forma de DSN en cadena que PEAR DB analizaba antes
	// (issabelpbx_db_host_dsn() está definida en bootstrap.php)
	$datasource = array_merge($datasource, issabelpbx_db_host_dsn($db_host));
	// un CDRDBPORT no numérico se ignora (antes se convertía en el puerto 0)
	if (isset($amp_conf["CDRDBPORT"]) && ctype_digit(trim((string)$amp_conf["CDRDBPORT"]))) {
		$datasource['port'] = (int) trim((string)$amp_conf["CDRDBPORT"]);
	}
	unset($cdr_db_type);
	$dbcdr = DB::connect($datasource); // intentar la conexión
	if(DB::isError($dbcdr)) {
		die_issabelpbx($dbcdr->getDebugInfo());
	}
} else {
	$dbcdr = $db;
}

if (!function_exists('cdr_db_error')) {
	/**
	 * Informa de una consulta CDR fallida: muestra $text en la página y registra el mensaje
	 * de PEAR DB (la consulta y el error del servidor, nunca el DSN ni las credenciales)
	 * para que un resultado vacío no se confunda con "sin llamadas".
	 */
	function cdr_db_error($error, $text) {
		echo "<p class=\"center title\">" . htmlspecialchars($text) . "</p>";
		if (function_exists('issabelpbx_log')) {
			issabelpbx_log(IPBX_LOG_ERROR, 'cdr: ' . $text . ': ' . $error->getMessage() . ' ' . $error->getDebugInfo());
		}
	}
}

// Para usar en el cifrado/descifrado de la ruta y el nombre de archivo de las grabaciones
include_once("crypt.php");
switch ($action) {
	case 'cdr_play':
	case 'cdr_audio':
  	include_once("$action.php");
		exit;
		break;
	case 'download_audio':
			$file = $db->getOne('SELECT recordingfile FROM ' . $db_name.'.'.$db_table_name . ' WHERE uniqueid = ?',
			 array($_REQUEST['cdr_file']));
			db_e($file);
			if ($file) {
				$rec_parts = explode('-',$file);
				$fyear = substr($rec_parts[3],0,4);
				$fmonth = substr($rec_parts[3],4,2);
				$fday = substr($rec_parts[3],6,2);
				$monitor_base = $amp_conf['MIXMON_DIR'] ? $amp_conf['MIXMON_DIR'] : $amp_conf['ASTSPOOLDIR'] . '/monitor'; 
				$file = "$monitor_base/$fyear/$fmonth/$fday/" . $file;
				download_file($file, '', '', true);
			}
			exit;
		break;
	default:
		break;
}

// ISSABELPBX-8845: cada valor de la solicitud llega al SQL de abajo solo como parámetro
// de marcador de PEAR DB o a través de una lista blanca, por lo que los valores se conservan tal
// como se escribieron (sin escape aquí). Los valores que no son cadena (p. ej. cnam[]=x) se descartan para que
// el manejo de cadenas de abajo nunca reciba un arreglo.
foreach ($_POST as $k => $v) {
	if (!is_string($v)) {
		$_POST[$k] = '';
	}
}

$h_step = 30;
?>
<div class='content'>
	<h2><?php echo __('CDR Reports'); ?></h2>
	<div id="maincdr">
	<table class="table is-borderless is-narrow notfixed cdr">
	<tr><td>
		<form method="post" enctype="application/x-www-form-urlencoded" id='mainform'>
		<fieldset>
		<legend class="title"><?php echo __("Call Detail Record Search")?></legend>
			<table class='table is-narrow is-borderless notfixed cdr'>
			<tr>
				<th><?php echo __("Order By")?></th>
				<th><?php echo __("Search conditions")?></th>
				<th><?php echo __("Extra options")?></th>
			</tr>
			<tr>
				<?php $calldate_tooltip = __("Select time span for your report. You can select Date, Month, Year, Hour and Minute to narrow your search");?>
				<td><input <?php if (empty($_POST['order']) || $_POST['order'] == 'calldate') { echo 'checked="checked"'; } ?> type="radio" name="order" value="calldate" />&nbsp;<?php echo "<a href=\"#\" class=\"info\">".__("Call Date")."<span>".$calldate_tooltip."</span></a>"?></td>
				<td>
				<input type="text" name="dates" class="input" value='<?php echo isset($_POST['dates'])?htmlspecialchars($_POST['dates'], ENT_QUOTES):'';?>'>
<!--
				<input type="text" name="startday" id="startday" size="2" maxlength="2" value="<?php if (isset($_POST['startday'])) { echo htmlspecialchars($_POST['startday']); } else { echo '01'; } ?>" />
				<select name="startmonth" id="startmonth">
<?php
				$months = array('01' => __('January'), '02' => __('February'), '03' => __('March'), '04' => __('April'), '05' => __('May'), '06' => __('June'), '07' => __('July'), '08' => __('August'), '09' => __('September'), '10' => __('October'), '11' => __('November'), '12' => __('December'));
				foreach ($months as $i => $month) {
					if ((empty($_POST['startmonth']) && date('m') == $i) || (isset($_POST['startmonth']) && $_POST['startmonth'] == $i)) {
						echo "<option value=\"$i\" selected=\"selected\">$month</option>\n";
					} else {
						echo "<option value=\"$i\">$month</option>\n";
					}
				}
?>
				</select>
				<select name="startyear" id="startyear">
<?php
				for ( $i = 2000; $i <= date('Y'); $i++) {
					if ((empty($_POST['startyear']) && date('Y') == $i) || (isset($_POST['startyear']) && $_POST['startyear'] == $i)) {
						echo "<option value=\"$i\" selected=\"selected\">$i</option>\n";
					} else {
						echo "<option value=\"$i\">$i</option>\n";
					}
				}
?>
				</select>
				<input type="text" name="starthour" id="starthour" size="2" maxlength="2" value="<?php if (isset($_POST['starthour'])) { echo htmlspecialchars($_POST['starthour']); } else { echo '00'; } ?>" />
				<input type="text" name="startmin" id="startmin" size="2" maxlength="2" value="<?php if (isset($_POST['startmin'])) { echo htmlspecialchars($_POST['startmin']); } else { echo '00'; } ?>" /><?php echo __("To")?>:
				<input type="text" name="endday" id="endday" size="2" maxlength="2" value="<?php if (isset($_POST['endday'])) { echo htmlspecialchars($_POST['endday']); } else { echo '31'; } ?>" />
				<select name="endmonth" id="endmonth">
<?php
				foreach ($months as $i => $month) {
				if ((empty($_POST['endmonth']) && date('m') == $i) || (isset($_POST['endmonth']) && $_POST['endmonth'] == $i)) {
	                echo "<option value=\"$i\" selected=\"selected\">$month</option>\n";
					} else {
	               		echo "<option value=\"$i\">$month</option>\n";
	        		}
				}
?>
</select>
<select name="endyear" id="endyear">
<?php
for ( $i = 2000; $i <= date('Y'); $i++) {
        if ((empty($_POST['endyear']) && date('Y') == $i) || (isset($_POST['endyear']) && $_POST['endyear'] == $i)) {
                echo "        <option value=\"$i\" selected=\"selected\">$i</option>\n";
        } else {
                echo "        <option value=\"$i\">$i</option>\n";
        }
}
?>
</select>
	<input type="text" name="endhour" id="endhour" size="2" maxlength="2" value="<?php if (isset($_POST['endhour'])) { echo htmlspecialchars($_POST['endhour']); } else { echo '23'; } ?>" />:
	<input type="text" name="endmin" id="endmin" size="2" maxlength="2" value="<?php if (isset($_POST['endmin'])) { echo htmlspecialchars($_POST['endmin']); } else { echo '59'; } ?>" />
-->
	</td>
<td rowspan="10" valign='top' align='right'>
<fieldset>
<table>
<tr>
<td><?php echo __("Report type")?> : </td>
<td>
<input <?php if ( (empty($_POST['need_html']) && empty($_POST['need_chart']) && empty($_POST['need_chart_cc']) && empty($_POST['need_csv'])) || ( ! empty($_POST['need_html']) &&  $_POST['need_html'] == 'true' ) ) { echo 'checked="checked"'; } ?> type="checkbox" name="need_html" value="true" /> : <?php echo __("CDR search")?><br />
<input <?php if ( ! empty($_POST['need_csv']) && $_POST['need_csv'] == 'true' ) { echo 'checked="checked"'; } ?> type="checkbox" name="need_csv" value="true" /> : <?php echo __("CSV file")?><br/>
<input <?php if ( ! empty($_POST['need_chart']) && $_POST['need_chart'] == 'true' ) { echo 'checked="checked"'; } ?> type="checkbox" name="need_chart" value="true" /> : <?php echo __("Call Graph")?><br />
<!--
<input <?php if ( ! empty($_POST['need_chart_cc']) && $_POST['need_chart_cc'] == 'true' ) { echo 'checked="checked"'; } ?> type="checkbox" name="need_chart_cc" value="true" /> : <?php echo __("Concurrent Calls")?><br />
-->
</td>
</tr>
<tr>
<td><label for="Result limit"><?php echo __("Result limit")?></label></td>
<td>
<input value="<?php
if (isset($_POST['limit']) ) {
        echo htmlspecialchars($_POST['limit']);
} else {
        echo $db_result_limit;
} ?>" name="limit" class="valueinput" />
</td>
</tr>
</table>
</fieldset>
</td>
</tr>
<tr>
<?php $cnum_tooltip = __("Search for calls based on CallerID Number. You can enter multiple numbers separated by a comma. This field support Asterisk regular expression. Example<br>");?>
<?php $cnum_tooltip .= __("<b>_2XXN, _562., _.0075</b> = search for any match of these numbers<br>");?>
<?php $cnum_tooltip .= __("<b>_!2XXN, _562., _.0075</b> = Search for any match <b>except</b> for these numbers");?>
<?php $cnum_tooltip .= __("<br>Asterisk pattern matching<br>");?>
<?php $cnum_tooltip .= __("<b>X</b> = matches any digit from 0-9<br>");?>
<?php $cnum_tooltip .= __("<b>Z</b> = matches any digit from 1-9<br>");?>
<?php $cnum_tooltip .= __("<b>N</b> = matches any digit from 2-9<br>");?>
<?php $cnum_tooltip .= __("<b>[1237-9]</b> = matches any digit or letter in the brackets<br>(in this example, 1,2,3,7,8,9)<br>");?>
<?php $cnum_tooltip .= __("<b>.</b> = wildcard, matches one or more characters<br>");?>
<td><input <?php if (isset($_POST['order']) && $_POST['order'] == 'cnum') { echo 'checked="checked"'; } ?> type="radio" name="order" value="cnum" />&nbsp;<label for="cnum"><?php echo "<a href=\"#\" class=\"info\">".__("CallerID Number")."<span>$cnum_tooltip</span></a>"?></label></td>
<td><input class="valueinput" type="text" name="cnum" id="cnum" value="<?php if (isset($_POST['cnum'])) { echo htmlspecialchars($_POST['cnum']); } ?>" />
<?php echo __("Not")?><input <?php if ( isset($_POST['cnum_neg'] ) && $_POST['cnum_neg'] == 'true' ) { echo 'checked="checked"'; } ?> type="checkbox" name="cnum_neg" value="true" />
<?php echo __("Begins With")?><input <?php if (empty($_POST['cnum_mod']) || $_POST['cnum_mod'] == 'begins_with') { echo 'checked="checked"'; } ?> type="radio" name="cnum_mod" value="begins_with" />
<?php echo __("Contains")?><input <?php if (isset($_POST['cnum_mod']) && $_POST['cnum_mod'] == 'contains') { echo 'checked="checked"'; } ?> type="radio" name="cnum_mod" value="contains" />
<?php echo __("Ends With")?><input <?php if (isset($_POST['cnum_mod']) && $_POST['cnum_mod'] == 'ends_with') { echo 'checked="checked"'; } ?> type="radio" name="cnum_mod" value="ends_with" />
<?php echo __("Exactly")?><input <?php if (isset($_POST['cnum_mod']) && $_POST['cnum_mod'] == 'exact') { echo 'checked="checked"'; } ?> type="radio" name="cnum_mod" value="exact" />
</td>
</tr>

<tr>
<?php $cnam_tooltip = __("Select CallerID Name to search for.");?>
<td><input <?php if (isset($_POST['order']) && $_POST['order'] == 'cnam') { echo 'checked="checked"'; } ?> type="radio" name="order" value="cnam" />&nbsp;<label for="cnam"><?php echo "<a href=\"#\" class=\"info\">".__("CallerID Name")."<span>$cnam_tooltip</span></a>"?></label></td>
<td><input class="valueinput" type="text" name="cnam" id="cnam" value="<?php if (isset($_POST['cnam'])) { echo htmlspecialchars($_POST['cnam']); } ?>" />
<?php echo __("Not")?><input <?php if ( isset($_POST['cnam_neg'] ) && $_POST['cnam_neg'] == 'true' ) { echo 'checked="checked"'; } ?> type="checkbox" name="cnam_neg" value="true" />
<?php echo __("Begins With")?><input <?php if (empty($_POST['cnam_mod']) || $_POST['cnam_mod'] == 'begins_with') { echo 'checked="checked"'; } ?> type="radio" name="cnam_mod" value="begins_with" />
<?php echo __("Contains")?><input <?php if (isset($_POST['cnam_mod']) && $_POST['cnam_mod'] == 'contains') { echo 'checked="checked"'; } ?> type="radio" name="cnam_mod" value="contains" />
<?php echo __("Ends With")?><input <?php if (isset($_POST['cnam_mod']) && $_POST['cnam_mod'] == 'ends_with') { echo 'checked="checked"'; } ?> type="radio" name="cnam_mod" value="ends_with" />
<?php echo __("Exactly")?><input <?php if (isset($_POST['cnam_mod']) && $_POST['cnam_mod'] == 'exact') { echo 'checked="checked"'; } ?> type="radio" name="cnam_mod" value="exact" />
</td>
</tr>

<tr>
<?php $obcnum_tooltip = __("Search for calls based on outbound CID used. You can enter multiple numbers separated by a comma. This field support Asterisk regular expression. Example<br>");?>
<?php $obcnum_tooltip .= __("<b>_2XXN, _562., _.0075</b> = search for any match of these numbers<br>");?>
<?php $obcnum_tooltip .= __("<b>_!2XXN, _562., _.0075</b> = Search for any match <b>except</b> for these numbers");?>
<?php $obcnum_tooltip .= __("<br>Asterisk pattern matching<br>");?>
<?php $obcnum_tooltip .= __("<b>X</b> = matches any digit from 0-9<br>");?>
<?php $obcnum_tooltip .= __("<b>Z</b> = matches any digit from 1-9<br>");?>
<?php $obcnum_tooltip .= __("<b>N</b> = matches any digit from 2-9<br>");?>
<?php $obcnum_tooltip .= __("<b>[1237-9]</b> = matches any digit or letter in the brackets<br>(in this example, 1,2,3,7,8,9)<br>");?>
<?php $obcnum_tooltip .= __("<b>.</b> = wildcard, matches one or more characters<br>");?>
<td><input <?php if (isset($_POST['order']) && $_POST['order'] == 'outbound_cnum') { echo 'checked="checked"'; } ?> type="radio" name="order" value="outbound_cnum" />&nbsp;<label for="outbound_cnum"><?php echo "<a href=\"#\" class=\"info\">".__("Outbound CallerID Number")."<span>$obcnum_tooltip</span></a>"?></label></td>
<td><input class="valueinput" type="text" name="outbound_cnum" id="outbound_cnum" value="<?php if (isset($_POST['outbound_cnum'])) { echo htmlspecialchars($_POST['outbound_cnum']); } ?>" />
<?php echo __("Not")?>:<input <?php if ( isset($_POST['outbound_cnum_neg'] ) && $_POST['outbound_cnum_neg'] == 'true' ) { echo 'checked="checked"'; } ?> type="checkbox" name="outbound_cnum_neg" value="true" />
<?php echo __("Begins With")?>:<input <?php if (empty($_POST['outbound_cnum_mod']) || $_POST['outbound_cnum_mod'] == 'begins_with') { echo 'checked="checked"'; } ?> type="radio" name="outbound_cnum_mod" value="begins_with" />
<?php echo __("Contains")?>:<input <?php if (isset($_POST['outbound_cnum_mod']) && $_POST['outbound_cnum_mod'] == 'contains') { echo 'checked="checked"'; } ?> type="radio" name="outbound_cnum_mod" value="contains" />
<?php echo __("Ends With")?>:<input <?php if (isset($_POST['outbound_cnum_mod']) && $_POST['outbound_cnum_mod'] == 'ends_with') { echo 'checked="checked"'; } ?> type="radio" name="outbound_cnum_mod" value="ends_with" />
<?php echo __("Exactly")?>:<input <?php if (isset($_POST['outbound_cnum_mod']) && $_POST['outbound_cnum_mod'] == 'exact') { echo 'checked="checked"'; } ?> type="radio" name="outbound_cnum_mod" value="exact" />
</td>
</tr>

<tr>
<?php $did_tooltip = __("Search for a DID.");?>
<td><input <?php if (isset($_POST['order']) && $_POST['order'] == 'did') { echo 'checked="checked"'; } ?> type="radio" name="order" value="did" />&nbsp;<label for="did"><?php echo "<a href=\"#\" class=\"info\">".__("DID")."<span>$did_tooltip</span></a>"?></label></td>
<td><input class="valueinput" type="text" name="did" id="did" value="<?php if (isset($_POST['did'])) { echo htmlspecialchars($_POST['did']); } ?>" />
<?php echo __("Not")?><input <?php if ( isset($_POST['did_neg'] ) && $_POST['did_neg'] == 'true' ) { echo 'checked="checked"'; } ?> type="checkbox" name="did_neg" value="true" />
<?php echo __("Begins With")?><input <?php if (empty($_POST['did_mod']) || $_POST['did_mod'] == 'begins_with') { echo 'checked="checked"'; } ?> type="radio" name="did_mod" value="begins_with" />
<?php echo __("Contains")?><input <?php if (isset($_POST['did_mod']) && $_POST['did_mod'] == 'contains') { echo 'checked="checked"'; } ?> type="radio" name="did_mod" value="contains" />
<?php echo __("Ends With")?><input <?php if (isset($_POST['did_mod']) && $_POST['did_mod'] == 'ends_with') { echo 'checked="checked"'; } ?> type="radio" name="did_mod" value="ends_with" />
<?php echo __("Exactly")?><input <?php if (isset($_POST['did_mod']) && $_POST['did_mod'] == 'exact') { echo 'checked="checked"'; } ?> type="radio" name="did_mod" value="exact" />
</td>
</tr>
<tr>
<?php $destination_tooltip = __("Search for destination calls. You can enter multiple sources separated by a comma. This field support Asterisk regular expression. Example<br>");?>
<?php $destination_tooltip .= __("<b>_2XXN, _562., _.0075</b> = search for any match of these numbers<br>");?>
<?php $destination_tooltip .= __("<b>_!2XXN, _562., _.0075</b> = Search for any match <b>except</b> for these numbers");?>
<?php $destination_tooltip .= __("<br>Asterisk pattern matching<br>");?>
<?php $destination_tooltip .= __("<b>X</b> = matches any digit from 0-9<br>");?>
<?php $destination_tooltip .= __("<b>Z</b> = matches any digit from 1-9<br>");?>
<?php $destination_tooltip .= __("<b>N</b> = matches any digit from 2-9<br>");?>
<?php $destination_tooltip .= __("<b>[1237-9]</b> = matches any digit or letter in the brackets<br>(in this example, 1,2,3,7,8,9)<br>");?>
<?php $destination_tooltip .= __("<b>.</b> = wildcard, matches one or more characters<br>");?>
<td><input <?php if (isset($_POST['order']) && $_POST['order'] == 'dst') { echo 'checked="checked"'; } ?> type="radio" name="order" value="dst" />&nbsp;<label for="dst"><?php echo "<a href=\"#\" class=\"info\">".__("Destination")."<span>$destination_tooltip</span></a>"?></label></td>
<td><input class="valueinput" type="text" name="dst" id="dst" value="<?php if (isset($_POST['dst'])) { echo htmlspecialchars($_POST['dst']); } ?>" />
<?php echo __("Not")?><input <?php if ( isset($_POST['dst_neg'] ) &&  $_POST['dst_neg'] == 'true' ) { echo 'checked="checked"'; } ?> type="checkbox" name="dst_neg" value="true" />
<?php echo __("Begins With")?><input <?php if (empty($_POST['dst_mod']) || $_POST['dst_mod'] == 'begins_with') { echo 'checked="checked"'; } ?> type="radio" name="dst_mod" value="begins_with" />
<?php echo __("Contains")?><input <?php if (isset($_POST['dst_mod']) && $_POST['dst_mod'] == 'contains') { echo 'checked="checked"'; } ?> type="radio" name="dst_mod" value="contains" />
<?php echo __("Ends With")?><input <?php if (isset($_POST['dst_mod']) && $_POST['dst_mod'] == 'ends_with') { echo 'checked="checked"'; } ?> type="radio" name="dst_mod" value="ends_with" />
<?php echo __("Exactly")?><input <?php if (isset($_POST['dst_mod']) && $_POST['dst_mod'] == 'exact') { echo 'checked="checked"'; } ?> type="radio" name="dst_mod" value="exact" />
</td>
</tr>
<?php
	// TODO: hacer esto configurable, ya que requiere una consulta CNAM saliente
?>
<tr>
<?php $dstcnam_tooltip = __("Select Destination Caller Name to search for.");?>
<td><input <?php if (isset($_POST['order']) && $_POST['order'] == 'dst_cnam') { echo 'checked="checked"'; } ?> type="radio" name="order" value="dst_cnam" />&nbsp;<label for="dst_cnam"><?php echo "<a href=\"#\" class=\"info\">".__("Destination CallerID Name")."<span>$dstcnam_tooltip</span></a>"?></label></td>
<td><input class="valueinput" type="text" name="dst_cnam" id="dst_cnam" value="<?php if (isset($_POST['dst_cnam'])) { echo htmlspecialchars($_POST['dst_cnam']); } ?>" />
<?php echo __("Not")?><input <?php if ( isset($_POST['dst_cnam_neg'] ) && $_POST['dst_cnam_neg'] == 'true' ) { echo 'checked="checked"'; } ?> type="checkbox" name="dst_cnam_neg" value="true" />
<?php echo __("Begins With")?><input <?php if (empty($_POST['dst_cnam_mod']) || $_POST['dst_cnam_mod'] == 'begins_with') { echo 'checked="checked"'; } ?> type="radio" name="dst_cnam_mod" value="begins_with" />
<?php echo __("Contains")?><input <?php if (isset($_POST['dst_cnam_mod']) && $_POST['dst_cnam_mod'] == 'contains') { echo 'checked="checked"'; } ?> type="radio" name="dst_cnam_mod" value="contains" />
<?php echo __("Ends With")?><input <?php if (isset($_POST['dst_cnam_mod']) && $_POST['dst_cnam_mod'] == 'ends_with') { echo 'checked="checked"'; } ?> type="radio" name="dst_cnam_mod" value="ends_with" />
<?php echo __("Exactly")?><input <?php if (isset($_POST['dst_cnam_mod']) && $_POST['dst_cnam_mod'] == 'exact') { echo 'checked="checked"'; } ?> type="radio" name="dst_cnam_mod" value="exact" />
</td>
</tr>

<tr>
<?php $userfield_tooltip = __("Search for userfield data (if enabled).");?>
<td><input <?php if (isset($_POST['order']) && $_POST['order'] == 'userfield') { echo 'checked="checked"'; } ?> type="radio" name="order" value="userfield" />&nbsp;<label for="userfield"><?php echo "<a href=\"#\" class=\"info\">".__("Userfield")."<span>$userfield_tooltip</span></a>"?></label></td>
<td><input class="valueinput" type="text" name="userfield" id="userfield" value="<?php if (isset($_POST['userfield'])) { echo htmlspecialchars($_POST['userfield']); } ?>" />
<?php echo __("Not")?><input <?php if (  isset($_POST['userfield_neg'] ) && $_POST['userfield_neg'] == 'true' ) { echo 'checked="checked"'; } ?> type="checkbox" name="userfield_neg" value="true" />
<?php echo __("Begins With")?><input <?php if (empty($_POST['userfield_mod']) || $_POST['userfield_mod'] == 'begins_with') { echo 'checked="checked"'; } ?> type="radio" name="userfield_mod" value="begins_with" />
<?php echo __("Contains")?><input <?php if (isset($_POST['userfield_mod']) && $_POST['userfield_mod'] == 'contains') { echo 'checked="checked"'; } ?> type="radio" name="userfield_mod" value="contains" />
<?php echo __("Ends With")?><input <?php if (isset($_POST['userfield_mod']) && $_POST['userfield_mod'] == 'ends_with') { echo 'checked="checked"'; } ?> type="radio" name="userfield_mod" value="ends_with" />
<?php echo __("Exactly")?><input <?php if (isset($_POST['userfield_mod']) && $_POST['userfield_mod'] == 'exact') { echo 'checked="checked"'; } ?> type="radio" name="userfield_mod" value="exact" />
</td>
</tr>
<tr>
<?php $accountcode_tooltip = __("Search for accountcode.");?>
<td><input <?php if (isset($_POST['order']) && $_POST['order'] == 'accountcode') { echo 'checked="checked"'; } ?> type="radio" name="order" value="accountcode" />&nbsp;<label for="userfield"><?php echo "<a href=\"#\" class=\"info\">".__("Account Code")."<span>$accountcode_tooltip</span></a>"?></label></td>
<td><input class="valueinput" type="text" name="accountcode" id="accountcode" value="<?php if (isset($_POST['accountcode'])) { echo htmlspecialchars($_POST['accountcode']); } ?>" />
<?php echo __("Not")?><input <?php if ( isset($_POST['accountcode_neg'] ) &&  $_POST['accountcode_neg'] == 'true' ) { echo 'checked="checked"'; } ?> type="checkbox" name="accountcode_neg" value="true" />
<?php echo __("Begins With")?><input <?php if (empty($_POST['accountcode_mod']) || $_POST['accountcode_mod'] == 'begins_with') { echo 'checked="checked"'; } ?> type="radio" name="accountcode_mod" value="begins_with" />
<?php echo __("Contains")?><input <?php if (isset($_POST['accountcode_mod']) && $_POST['accountcode_mod'] == 'contains') { echo 'checked="checked"'; } ?> type="radio" name="accountcode_mod" value="contains" />
<?php echo __("Ends With")?><input <?php if (isset($_POST['accountcode_mod']) && $_POST['accountcode_mod'] == 'ends_with') { echo 'checked="checked"'; } ?> type="radio" name="accountcode_mod" value="ends_with" />
<?php echo __("Exactly")?><input <?php if (isset($_POST['accountcode_mod']) && $_POST['accountcode_mod'] == 'exact') { echo 'checked="checked"'; } ?> type="radio" name="accountcode_mod" value="exact" />
</td>
</tr>
<tr>
<?php $duration_tooltip = __("Search for calls that matches the call length specified.");?>
<td><input <?php if (isset($_POST['order']) && $_POST['order'] == 'duration') { echo 'checked="checked"'; } ?> type="radio" name="order" value="duration" />&nbsp;<label><?php echo "<a href=\"#\" class=\"info\">".__("Duration")."<span>$duration_tooltip</span></a>"?></label></td>
<td><?php echo __("Between")?>&nbsp;
<input class="valueinput" type="text" name="dur_min" value="<?php if (isset($_POST['dur_min'])) { echo htmlspecialchars($_POST['dur_min']); } ?>" size="3" maxlength="5" />
&nbsp;<?php echo __("And")?>&nbsp;
<input class="valueinput" type="text" name="dur_max" value="<?php if (isset($_POST['dur_max'])) { echo htmlspecialchars($_POST['dur_max']); } ?>" size="3" maxlength="5" />
<?php echo __("Seconds")?>
</td>
</tr>
<tr>
<?php $disposition_tooltip = __("Search for calls that matches either ANSWERED, BUSY, FAILED or NO ANSWER.");?>
<td><input <?php if (isset($_POST['order']) && $_POST['order'] == 'disposition') { echo 'checked="checked"'; } ?> type="radio" name="order" value="disposition" />&nbsp;<label for="disposition"><?php echo "<a href=\"#\" class=\"info\">".__("Disposition")."<span>$disposition_tooltip</span></a>"?></label></td>
<td>

<select name="disposition" id="disposition" class='componentSelectAutoWidthNoSearch'>
<option <?php if (empty($_POST['disposition']) || $_POST['disposition'] == 'all') { echo 'selected="selected"'; } ?> value="all"><?php echo __("All Dispositions")?></option>
<option <?php if (isset($_POST['disposition']) && $_POST['disposition'] == 'ANSWERED') { echo 'selected="selected"'; } ?> value="ANSWERED"><?php echo __("Answered")?></option>
<option <?php if (isset($_POST['disposition']) && $_POST['disposition'] == 'BUSY') { echo 'selected="selected"'; } ?> value="BUSY"><?php echo __("Busy")?></option>
<option <?php if (isset($_POST['disposition']) && $_POST['disposition'] == 'FAILED') { echo 'selected="selected"'; } ?> value="FAILED"><?php echo __("Failed")?></option>
<option <?php if (isset($_POST['disposition']) && $_POST['disposition'] == 'NO ANSWER') { echo 'selected="selected"'; } ?> value="NO ANSWER"><?php echo __("No Answer")?></option>
</select>
<?php echo __("Not")?><input <?php if ( isset($_POST['disposition_neg'] ) && $_POST['disposition_neg'] == 'true' ) { echo 'checked="checked"'; } ?> type="checkbox" name="disposition_neg" value="true" />
</td>
</tr>
<tr>
<td>
<label><?php echo __('Sort direction');?></label>
<select name="sort" id="sort" class='componentSelectAutoWidthNoSearch'>
<option <?php if (isset($_POST['sort']) && $_POST['sort'] == 'ASC') { echo 'selected="selected"'; } ?> value="ASC"><?php echo __("Oldest First")?></option>
<option <?php if (empty($_POST['sort']) || $_POST['sort'] == 'DESC') { echo 'selected="selected"'; } ?> value="DESC"><?php echo __("Newest First")?></option>
</select>
</td>
<td><table width="100%"><tr><td>
<label for="group"><?php echo __("Group by")?></label>
<select name="group" id="group" class='componentSelect'>
<optgroup label="<?php echo __("Account Information")?>">
<option <?php if (isset($_POST['group']) && $_POST['group'] == 'accountcode') { echo 'selected="selected"'; } ?> value="accountcode"><?php echo __("Account Code")?></option>
<option <?php if (isset($_POST['group']) && $_POST['group'] == 'userfield') { echo 'selected="selected"'; } ?> value="userfield"><?php echo __("User Field")?></option>
</optgroup>
<optgroup label="<?php echo __("Date/Time")?>">
<option <?php if (isset($_POST['group']) && $_POST['group'] == 'minutes1') { echo 'selected="selected"'; } ?> value="minutes1"><?php echo __("Minute")?></option>
<option <?php if (isset($_POST['group']) && $_POST['group'] == 'minutes10') { echo 'selected="selected"'; } ?> value="minutes10"><?php echo __("10 Minutes")?></option>
<option <?php if (isset($_POST['group']) && $_POST['group'] == 'hour') { echo 'selected="selected"'; } ?> value="hour"><?php echo __("Hour")?></option>
<option <?php if (isset($_POST['group']) && $_POST['group'] == 'hour_of_day') { echo 'selected="selected"'; } ?> value="hour_of_day"><?php echo __("Hour of day")?></option>
<option <?php if (isset($_POST['group']) && $_POST['group'] == 'day_of_week') { echo 'selected="selected"'; } ?> value="day_of_week"><?php echo __("Day of week")?></option>
<option <?php if (empty($_POST['group']) || $_POST['group'] == 'day') { echo 'selected="selected"'; } ?> value="day"><?php echo __("Day")?></option>
<option <?php if (isset($_POST['group']) && $_POST['group'] == 'week') { echo 'selected="selected"'; } ?> value="week"><?php echo __("Week ( Sun-Sat )")?></option>
<option <?php if (isset($_POST['group']) && $_POST['group'] == 'month') { echo 'selected="selected"'; } ?> value="month"><?php echo __("Month")?></option>
</optgroup>
<optgroup label="<?php echo __("Telephone Number")?>">
<option <?php if (isset($_POST['group']) && $_POST['group'] == 'dst') { echo 'selected="selected"'; } ?> value="dst"><?php echo __("Destination Number")?></option>
<option <?php if (isset($_POST['group']) && $_POST['group'] == 'did') { echo 'selected="selected"'; } ?> value="did"><?php echo __("DID")?></option>
<option <?php if (isset($_POST['group']) && $_POST['group'] == 'cnum') { echo 'selected="selected"'; } ?> value="cnum"><?php echo __("Caller ID Number")?></option>
<option <?php if (isset($_POST['group']) && $_POST['group'] == 'cnam') { echo 'selected="selected"'; } ?> value="cnam"><?php echo __("Caller ID Name")?></option>
<option <?php if (isset($_POST['group']) && $_POST['group'] == 'outbound_cnum') { echo 'selected="selected"'; } ?> value="outbound_cnum"><?php echo __("Outbound Caller ID Number")?></option>
<option <?php if (isset($_POST['group']) && $_POST['group'] == 'outbound_cnam') { echo 'selected="selected"'; } ?> value="outbound_cnam"><?php echo __("Outbound Caller ID Name")?></option>
<option <?php if (isset($_POST['group']) && $_POST['group'] == 'dst_cnam') { echo 'selected="selected"'; } ?> value="dst_cnam"><?php echo __("Destination Caller ID Name")?></option>
</optgroup>
<optgroup label="<?php echo __("Tech info")?>">
<option <?php if (isset($_POST['group']) && $_POST['group'] == 'disposition') { echo 'selected="selected"'; } ?> value="disposition">Disposition</option>
<option <?php if (isset($_POST['group']) && $_POST['group'] == 'disposition_by_day') { echo 'selected="selected"'; } ?> value="disposition_by_day">Disposition by Day</option>
<option <?php if (isset($_POST['group']) && $_POST['group'] == 'disposition_by_hour') { echo 'selected="selected"'; } ?> value="disposition_by_hour">Disposition by Hour</option>
<option <?php if (isset($_POST['group']) && $_POST['group'] == 'dcontext') { echo 'selected="selected"'; } ?> value="dcontext">Destination context</option>
</optgroup>
</select></td><td align="left" width="40%">
</td></td></table>
</td>
</tr>
</table>
</fieldset>
</form>
</td>
</tr>
</table>

<div id='action-bar' class=''>
    <div id='action-buttons'>
      <a id='collapseactionmenuicon' class='action_menu_icon'><i class='fa fa-angle-double-right'></i></a>
<input type="submit" id='mainformsubmit' class="button is-small is-rounded" value="<?php echo __("Search")?>" />
</div></div>
<?php

// Determinar todos los eventos CEL asociados con este uid y luego obtener todos los registros CDR relacionados con este flujo de eventos
// para mostrarlos abajo
//
if ($amp_conf['CEL_ENABLED'] && !isset($_POST['need_html']) && $action == 'cel_show') {
	echo '<a id="CEL"></a>';
	$cdr_uids = array();

	$uid = isset($_REQUEST['uid']) && is_string($_REQUEST['uid']) ? $_REQUEST['uid'] : '';

	$db_cel_name = !empty($amp_conf['CELDBNAME'])?$amp_conf['CELDBNAME']:"asteriskcdrdb";
	$db_cel_table_name = !empty($amp_conf['CELDBTABLENAME'])?$amp_conf['CELDBTABLENAME']:"cel";
	$cel = cdr_get_cel($uid, $db_cel_name . '.' . $db_cel_table_name);
	$tot_cel_events = count($cel);

	if ( $tot_cel_events ) {
		echo "<p class=\"center title\">".sprintf(__("Call Event Log - Search returned %s events"),$tot_cel_events)."</p>";
		echo "<table id=\"cdr_table\" class=\"cdr table notfixed is-narrow is-borderless\">";

		$i = $h_step - 1;
		foreach($cel as $row) {

			// acumular todos los id para la consulta CDR
			//
			$cdr_uids[] = $row['uniqueid'];
			$cdr_uids[] = $row['linkedid'];

			++$i;
			if ($i == $h_step) {
			?>
				<tr>
				<th class="record_col"><?php echo __("Time")?></th>
				<th class="record_col"><?php echo __("Event")?></th>
				<th class="record_col"><?php echo __("CNAM")?></th>
				<th class="record_col"><?php echo __("CNUM")?></th>
				<th class="record_col"><?php echo __("ANI")?></th>
				<th class="record_col"><?php echo __("DID")?></th>
				<th class="record_col"><?php echo __("AMA")?></th>
				<th class="record_col"><?php echo __("exten")?></th>
				<th class="record_col"><?php echo __("context")?></th>
				<th class="record_col"><?php echo __("App")?></th>
				<th class="record_col"><?php echo __("channel")?></th>
				<th class="record_col"><?php echo __("UserDefType")?></th>
				<th class="record_col"><?php echo __("EventExtra")?></th>
				<th class="img_col"><a href="#CEL" title="Go to the top of the CEL table"><img src="images/scrollup.gif" alt="CEL Table" /></a></th>
				</tr>
				<?php
				$i = 0;
			}

			echo "  <tr class=\"record\">\n";
			cdr_formatCallDate($row['eventtime']);
			cdr_cel_formatEventType($row['eventtype']);
			cdr_formatCNAM($row['cid_name']);
			cdr_formatCNUM($row['cid_num']);
			cdr_formatANI($row['cid_ani']);
			cdr_formatDID($row['cid_dnid']);
			cdr_formatAMAFlags($row['amaflags']);
			cdr_formatExten($row['exten']);
			cdr_formatContext($row['context']);
			cdr_formatApp($row['appname'], $row['appdata']);
			cdr_cel_formatChannelName($row['channame']);
			cdr_cel_formatUserDefType($row['userdeftype']);
			cdr_cel_formatEventExtra($row['eventextra']);
			echo "    <td></td>\n";
			echo "    <td></td>\n";
			echo "  </tr>\n";
		}
		echo "</table>";
	}
	// ahora determinar la consulta CDR que se usará abajo, en el mismo código que normalmente
	// muestra los datos del CDR; en este caso, todos los registros relacionados que participan en
	// este flujo de eventos.
	//
	$cdr_uids = array_values(array_unique($cdr_uids));
	if (!$cdr_uids) {
		$cdr_uids = array('');
	}
	$where = "WHERE `uniqueid` IN (" . implode(',', array_fill(0, count($cdr_uids), '?')) . ")";
	$query = "SELECT `calldate`, `clid`, `did`, `src`, `dst`, `dcontext`, `channel`, `dstchannel`, `lastapp`, `lastdata`, `duration`, `billsec`, `disposition`, `amaflags`, `accountcode`, `uniqueid`, `userfield`, unix_timestamp(calldate) as `call_timestamp`, `recordingfile`, `cnum`, `cnam`, `outbound_cnum`, `outbound_cnam`, `dst_cnam` FROM $db_name.$db_table_name $where";
	$resultscdr = $dbcdr->getAll($query, $cdr_uids, DB_FETCHMODE_ASSOC);
}

echo '<a id="CDR"></a>';

// El selector de rango de fechas envía "YYYY-MM-DD HH:mm - YYYY-MM-DD HH:mm". Sin
// un valor válido (primera visita o un envío mal formado) se usa hoy por omisión, que es
// también el rango predeterminado del selector. Las partes se convierten a int para poder
// pasarlas a mktime() e interpolarlas de forma segura en el SQL de abajo.
$cdr_dates = isset($_POST['dates']) ? trim((string) $_POST['dates']) : '';
$cdr_date_re = '/^(\d{4})-(\d{1,2})-(\d{1,2}) (\d{1,2}):(\d{1,2}) - (\d{4})-(\d{1,2})-(\d{1,2}) (\d{1,2}):(\d{1,2})$/';
if (preg_match($cdr_date_re, $cdr_dates, $cdr_m)) {
	list(, $startyear, $startmonth, $startday, $starthour, $startmin,
		$endyear, $endmonth, $endday, $endhour, $endmin) = array_map('intval', $cdr_m);
} else {
	list($startyear, $startmonth, $startday) = array_map('intval', explode('-', date('Y-m-d')));
	list($endyear, $endmonth, $endday) = array($startyear, $startmonth, $startday);
	list($starthour, $startmin, $endhour, $endmin) = array(0, 0, 23, 59);
}
unset($cdr_dates, $cdr_date_re, $cdr_m);

$start_timestamp = mktime( $starthour, $startmin, 59, $startmonth, $startday, $startyear );
$startdate = sprintf("'%04d-%02d-%02d %02d:%02d:00'", $startyear, $startmonth, $startday, $starthour, $startmin);
$end_timestamp = mktime( $endhour, $endmin, 59, $endmonth, $endday, $endyear );
$enddate = sprintf("'%04d-%02d-%02d %02d:%02d:59'", $endyear, $endmonth, $endday, $endhour, $endmin);

$date_range = "calldate BETWEEN $startdate AND $enddate";

// Construir la parte de filtro de la cláusula WHERE. El texto SQL se arma solo
// con constantes y nombres de la lista blanca; cada valor de la solicitud se pasa como
// parámetro de marcador de PEAR DB en $where_params (en el mismo orden que los "?").
// El SQL no debe contener un ? ! o & literal (tokens de marcador de PEAR DB).
$cdr_filter_columns = array(
	'cnum'          => array('cnum', 'src'),        // también busca en el canal de origen
	'outbound_cnum' => array('outbound_cnum'),
	'cnam'          => array('cnam'),
	'dst_cnam'      => array('dst_cnam'),
	'did'           => array('did'),
	'dst'           => array('dst', 'dstchannel'),  // también busca en el canal de destino
	'userfield'     => array('userfield'),
	'accountcode'   => array('accountcode'),
);
// Campos que aceptan varios valores separados por comas.
$multi = array('dst', 'cnum', 'outbound_cnum');
// Modos que un cliente puede elegir. RLIKE (asterisk-regexp) nunca se toma de la
// solicitud: solo cdr_asterisk_pattern_to_regexp() lo selecciona, para un valor que
// es un patrón de Asterisk (_2XXN, _!562.), y construye sus expresiones regulares limitadas.
$cdr_mods = array('begins_with', 'contains', 'ends_with', 'exact');
$cdr_filter_errors = array();

$where_sql = '';
$where_params = array();
foreach ($cdr_filter_columns as $key => $columns) {
	if (!isset($_POST[$key])) {
		continue;
	}
	$value = is_array($_POST[$key]) ? '' : (string) $_POST[$key];
	$mod = (isset($_POST[$key.'_mod']) && in_array($_POST[$key.'_mod'], $cdr_mods, true)) ? $_POST[$key.'_mod'] : 'begins_with';
	$neg = isset($_POST[$key.'_neg']) && $_POST[$key.'_neg'] == 'true';
	$pattern = in_array($key, $multi) ? cdr_asterisk_pattern_to_regexp($value) : null;
	if (is_string($pattern)) {
		$cdr_filter_errors[] = $pattern;
		continue;
	}
	if (is_array($pattern)) {
		$mod = 'asterisk-regexp';
		$neg = $neg || $pattern['neg'];
		$value = $pattern['terms'] ? $value : '';
	} elseif (in_array($key, $multi) && '__' == substr($value, 0, 2)) {
		$value = substr($value, 1); // "__" busca un "_" inicial literal
	}
	if (is_blank($value)) {
		unset($_POST[$key.'_mod']);
		continue;
	}
	$joiner = ' OR ';
	$terms = array();
	switch ($mod) {
		case 'asterisk-regexp':
			$op = $neg ? 'NOT RLIKE' : 'RLIKE';
			if ($neg) {
				$joiner = ' AND ';
			}
			$terms = $pattern['terms'];
		break;
		case 'exact':
			$op = $neg ? '<>' : '=';
			$terms[] = $value;
		break;
		default: // begins_with, contains, ends_with
			$op = $neg ? 'NOT LIKE' : 'LIKE';
			$values = in_array($key, $multi) ? explode(',', $value) : array($value);
			foreach ($values as $v) {
				// % y _ escritos por el usuario son caracteres literales, no comodines.
				$v = addcslashes($v, '\\%_');
				if ($mod == 'contains') {
					$terms[] = '%' . $v . '%';
				} elseif ($mod == 'ends_with') {
					$terms[] = '%' . $v;
				} else {
					$terms[] = $v . '%';
				}
			}
		break;
	}
	if (!$terms) {
		continue;
	}
	$column_sql = array();
	foreach ($columns as $column) {
		$term_sql = array();
		foreach ($terms as $term) {
			$term_sql[] = "$column $op ?";
			$where_params[] = $term;
		}
		$column_sql[] = '(' . implode($joiner, $term_sql) . ')';
	}
	$where_sql .= ' AND (' . implode(' OR ', $column_sql) . ')';
}
if ($cdr_filter_errors) {
	// Un patrón rechazado no devuelve llamadas (en lugar de descartar el filtro en silencio).
	foreach ($cdr_filter_errors as $cdr_filter_error) {
		echo '<p class="center title">' . htmlspecialchars($cdr_filter_error) . '</p>';
	}
	$where_sql .= ' AND 1=0';
}

if (!empty($_POST['disposition']) && $_POST['disposition'] != 'all') {
	$neg = isset($_POST['disposition_neg']) && $_POST['disposition_neg'] == 'true';
	$where_sql .= $neg ? ' AND disposition <> ?' : ' AND disposition = ?';
	$where_params[] = $_POST['disposition'];
}

if (isset($_POST['dur_min']) && !is_blank($_POST['dur_max'] ?? '')) {
	$where_sql .= ' AND duration BETWEEN ? AND ?';
	$where_params[] = (int) $_POST['dur_min'];
	$where_params[] = (int) $_POST['dur_max'];
}
unset($key, $columns, $value, $mod, $neg, $joiner, $terms, $op, $values, $v, $column, $column_sql, $term, $term_sql, $pattern, $cdr_filter_error);

// ORDER BY / sort / group by solo aceptan los valores que ofrece el formulario.
$cdr_order_columns = array('calldate', 'cnum', 'cnam', 'outbound_cnum', 'did', 'dst', 'dst_cnam', 'userfield', 'accountcode', 'duration', 'disposition');
$cdr_group_values = array('accountcode', 'userfield', 'minutes1', 'minutes10', 'hour', 'hour_of_day', 'day_of_week', 'day', 'week', 'month',
	'dst', 'did', 'cnum', 'cnam', 'outbound_cnum', 'outbound_cnam', 'dst_cnam', 'disposition', 'disposition_by_day', 'disposition_by_hour', 'dcontext');
$order = 'ORDER BY ' . ((isset($_POST['order']) && in_array($_POST['order'], $cdr_order_columns, true)) ? $_POST['order'] : 'calldate');
$sort = (isset($_POST['sort']) && strtoupper($_POST['sort']) == 'ASC') ? 'ASC' : 'DESC';
$group = (isset($_POST['group']) && in_array($_POST['group'], $cdr_group_values, true)) ? $_POST['group'] : 'day';

// LIMIT: cualquier entero positivo, usado tal cual (como antes); cualquier otra cosa usa el valor predeterminado.
$result_limit = $db_result_limit;
if (isset($_POST['limit']) && ctype_digit(trim($_POST['limit'])) && (int) trim($_POST['limit']) > 0) {
	$result_limit = (int) trim($_POST['limit']);
}

// Construir la parte "WHERE" de la consulta
$where = "WHERE $date_range $where_sql";

if ( isset($_POST['need_csv']) && $_POST['need_csv'] == 'true' ) {
	$query = "(SELECT calldate, clid, did, src, dst, dcontext, channel, dstchannel, lastapp, lastdata, duration, billsec, disposition, amaflags, accountcode, uniqueid, userfield, cnum, cnam, outbound_cnum, outbound_cnam, dst_cnam FROM $db_name.$db_table_name $where $order $sort LIMIT $result_limit)";
	$resultcsv = $dbcdr->getAll($query, $where_params, DB_FETCHMODE_ASSOC);
	if (DB::isError($resultcsv)) {
		// ningún archivo CSV: una exportación vacía parecería "sin llamadas"
		cdr_db_error($resultcsv, __("Database error, the CSV export could not be completed"));
	} else {
		cdr_export_csv($resultcsv);
	}
}

if ( empty($resultcdr) && isset($_POST['need_html']) && $_POST['need_html'] == 'true' ) {
	$query = "SELECT `calldate`, `clid`, `did`, `src`, `dst`, `dcontext`, `channel`, `dstchannel`, `lastapp`, `lastdata`, `duration`, `billsec`, `disposition`, `amaflags`, `accountcode`, `uniqueid`, `userfield`, unix_timestamp(calldate) as `call_timestamp`, `recordingfile`, `cnum`, `cnam`, `outbound_cnum`, `outbound_cnam`, `dst_cnam`  FROM $db_name.$db_table_name $where $order $sort LIMIT $result_limit";

	$resultscdr = $dbcdr->getAll($query, $where_params, DB_FETCHMODE_ASSOC);
}
if (isset($resultscdr) && DB::isError($resultscdr)) {
	cdr_db_error($resultscdr, __("Database error, the search could not be completed"));
	unset($resultscdr);
}
if ( isset($resultscdr) ) {
	$tot_calls_raw = sizeof($resultscdr);
} else {
	$tot_calls_raw = 0;
}
if ( $tot_calls_raw ) {
	// Esto es un poco un hack: si arriba se generaron datos CEL, estos son simplemente los registros relacionados con ese CEL
	// flujo de eventos.
	//
	if (!isset($cel)) {
		echo "<p class=\"center title\">".sprintf(__("Call Detail Record - Search returned %s calls"),$tot_calls_raw)."</p>";
	} else {
		echo "<p class=\"center title\">".__("Related Call Detail Records") . "</p>";
	}
	echo "<table id=\"cdr_table\" class=\"table is-borderless is-narrow notfixed cdr\">";

	$i = $h_step - 1;
	$id = -1;  // contador para el índice de grabación
	foreach($resultscdr as $row) {
		++$id;  // Empezar en la fila 1 de la tabla
		++$i;
		if ($i == $h_step) {
		?>
			<tr>
			<th class="record_col"><?php echo __("Call Date")?></th>
			<th class="record_col"><?php echo __("Recording")?></th>
			<th class="record_col"><?php echo __("Uniqueid")?></th>
			<th class="record_col"><?php echo __("CallerID")?></th>
			<th class="record_col"><?php echo __("Outbound CallerID")?></th>
			<th class="record_col"><?php echo __("DID")?></th>
			<th class="record_col"><?php echo __("App")?></th>
			<th class="record_col"><?php echo __("Destination")?></th>
			<th class="record_col"><?php echo __("Disposition")?></th>
			<th class="record_col"><?php echo __("Duration")?></th>
			<th class="record_col"><?php echo __("Userfield")?></th>
			<th class="record_col"><?php echo __("Account")?></th>
			<th class="img_col"><a href="#CDR" title="Go to the top of the CDR table"><img src="images/scrollup.gif" alt="CDR Table" /></a></th>
			<th class="img_col"><a href="#Graph" title="Go to the top of the CDR graph"><img src="images/scrolldown.gif" alt="CDR Graph" /></a></th>
			</tr>
			<?php
			$i = 0;
			++$id;
		}

		/* Si el CDR indica que hay una grabación de la llamada, nos aseguramos de que exista y de que el archivo esté ahí; si no, se deja en blanco. En algunos casos
		 * una grabación pudo haberse planeado pero no realizado, así que esto asegura que no haya enlaces muertos.
		 */
		if ($row['recordingfile']) {
			$rec_parts = explode('-',$row['recordingfile']);
			$fyear = substr($rec_parts[3],0,4);
			$fmonth = substr($rec_parts[3],4,2);
			$fday = substr($rec_parts[3],6,2);
			$monitor_base = $amp_conf['MIXMON_DIR'] ? $amp_conf['MIXMON_DIR'] : $amp_conf['ASTSPOOLDIR'] . '/monitor';
			$recordingfile = "$monitor_base/$fyear/$fmonth/$fday/" . $row['recordingfile'];
			if (!file_exists($recordingfile)) {
				$recordingfile = '';
			}
		} else {
			$recordingfile = '';
		}

		echo "  <tr class=\"record\">\n";
		cdr_formatCallDate($row['calldate']);
		cdr_formatRecordingFile($recordingfile, $row['recordingfile'], $id, $row['uniqueid']);
		cdr_formatUniqueID($row['uniqueid']);

		$tcid = $row['cnam'] == '' ? '<' . $row['cnum'] . '>' : $row['cnam'] . ' <' . $row['cnum'] . '>';
		if ($row['outbound_cnum'] != '') {
			$cid = '<' . $row['outbound_cnum'] . '>';
			if ($row['outbound_cnam'] != '') {
				$cid = $row['outbound_cnam'] . ' ' . $cid;
			}
		} else {
			$cid = $tcid;
		}
		// para registros heredados
		if ($cid == '<>') {
			$cid = $row['src'];
			$tcid = $row['clid'];
		}
		//cdr_formatSrc($cid, $tcid);
		if ($row['cnum'] != '' || $row['cnum'] != '') {
			cdr_formatCallerID($row['cnam'], $row['cnum'], $row['channel']);
		} else {
			cdr_formatSrc($row['src'], $row['clid']);
		}
		cdr_formatCallerID($row['outbound_cnam'], $row['outbound_cnum'], $row['dstchannel']);
		cdr_formatDID($row['did']);
		cdr_formatApp($row['lastapp'], $row['lastdata']);
		cdr_formatDst($row['dst'], $row['dst_cnam'], $row['dstchannel'], $row['dcontext']);
		cdr_formatDisposition($row['disposition'], $row['amaflags']);
		cdr_formatDuration($row['duration'], $row['billsec']);
		cdr_formatUserField($row['userfield']);
		cdr_formatAccountCode($row['accountcode']);
		echo "    <td></td>\n";
		echo "    <td></td>\n";
		echo "  </tr>\n";
	}
	echo "</table>";
}
?>

<!-- Mostrar la gráfica de uso de llamadas -->
<?php

echo '<a id="Graph"></a>';

//NUEVAS GRÁFICAS
$group_by_field = $group;
// ConcurrentCalls
$group_by_field_php = array( '', 32, '' );

switch ($group) {
	case "disposition_by_day":
	    $graph_col_title = 'Disposition by day';
	    $group_by_field_php = array('%Y-%m-%d / ',17,'');
	    $group_by_field = "CONCAT(DATE_FORMAT(calldate, '$group_by_field_php[0]'),disposition)";
	break;
	case "disposition_by_hour":
	    $graph_col_title = 'Disposition by hour';
	    $group_by_field_php = array( '%Y-%m-%d %H / ', 20, '' );
	    $group_by_field = "CONCAT(DATE_FORMAT(calldate, '$group_by_field_php[0]'),disposition)";
	break;
	case "disposition":
	    $graph_col_title = 'Disposition';
	break;
	case "dcontext":
	    $graph_col_title = 'Destination context';
	break;
	case "accountcode":
		$graph_col_title = __("Account Code");
	break;
	case "dst":
		$graph_col_title = __("Destination Number");
	break;
	case "did":
		$graph_col_title = __("DID");
	break;
	case "cnum":
		$graph_col_title = __("Caller ID Number");
	break;
	case "cnam":
		$graph_col_title = __("Caller ID Name");
	break;
	case "outbound_cnum":
		$graph_col_title = __("Outbound Caller ID Number");
	break;
	case "outbound_cnam":
		$graph_col_title = __("Outbound Caller ID Name");
	break;
	case "dst_cnam":
		$graph_col_title = __("Destination Caller ID Name");
	break;
	case "userfield":
		$graph_col_title = __("User Field");
	break;
	case "hour":
		$group_by_field_php = array( '%Y-%m-%d %H', 13, '' );
		$group_by_field = "DATE_FORMAT(calldate, '$group_by_field_php[0]')";
		$graph_col_title = __("Hour");
	break;
	case "hour_of_day":
		$group_by_field_php = array('%H',2,'');
		$group_by_field = "DATE_FORMAT(calldate, '$group_by_field_php[0]')";
		$graph_col_title = __("Hour of day");
	break;
	case "week":
		$group_by_field_php = array('%V',2,'');
		$group_by_field = "DATE_FORMAT(calldate, '$group_by_field_php[0]') ";
		$graph_col_title = __("Week ( Sun-Sat )");
	break;
	case "month":
		$group_by_field_php = array('%Y-%m',7,'');
		$group_by_field = "DATE_FORMAT(calldate, '$group_by_field_php[0]')";
		$graph_col_title = __("Month");
	break;
	case "day_of_week":
		$group_by_field_php = array('%w - %A',20,'');
		$group_by_field = "DATE_FORMAT( calldate, '%W' )";
		$graph_col_title = __("Day of week");
	break;
	case "minutes1":
		$group_by_field_php = array( '%Y-%m-%d %H:%M', 16, '' );
		$group_by_field = "DATE_FORMAT(calldate, '%Y-%m-%d %H:%i')";
		$graph_col_title = __("Minute");
	break;
	case "minutes10":
		$group_by_field_php = array('%Y-%m-%d %H:%M',15,'0');
		$group_by_field = "CONCAT(SUBSTR(DATE_FORMAT(calldate, '%Y-%m-%d %H:%i'),1,15), '0')";
		$graph_col_title = __("10 Minutes");
	break;
	case "day":
	default:
		$group_by_field_php = array('%Y-%m-%d',10,'');
		$group_by_field = "DATE_FORMAT(calldate, '$group_by_field_php[0]')";
		$graph_col_title = __("Day");
}

if ( isset($_POST['need_chart']) && $_POST['need_chart'] == 'true' ) {
	$query2 = "SELECT $group_by_field AS group_by_field, count(*) AS total_calls, sum(duration) AS total_duration FROM $db_name.$db_table_name $where GROUP BY group_by_field ORDER BY group_by_field ASC LIMIT $result_limit";
	$result2 = $dbcdr->getAll($query2, $where_params, DB_FETCHMODE_ASSOC);
	if (DB::isError($result2)) {
		cdr_db_error($result2, __("Database error, the call graph could not be completed"));
		$result2 = array();
	}

	$tot_calls = 0;
	$tot_duration = 0;
	$max_calls = 0;
	$max_duration = 0;
	$tot_duration_secs = 0;
	$result_array = array();
	foreach($result2 as $row) {
		$tot_duration_secs += $row['total_duration'];
		$tot_calls += $row['total_calls'];
		if ( $row['total_calls'] > $max_calls ) {
			$max_calls = $row['total_calls'];
		}
		if ( $row['total_duration'] > $max_duration ) {
			$max_duration = $row['total_duration'];
		}
		array_push($result_array,$row);
	}
	$tot_duration = sprintf('%02d', intval($tot_duration_secs/60)).':'.sprintf('%02d', intval($tot_duration_secs%60));

	if ( $tot_calls ) {
		$html = "<p class=\"center title\">".__("Call Detail Record - Call Graph by")." ".$graph_col_title."</p><table class=\"cdr\">";
		$html .= "<tr><th class=\"end_col\">". $graph_col_title . "</th>";
		$html .= "<th class=\"center_col\">".__("Total Calls").": ". $tot_calls ." / ".__("Max Calls").": ". $max_calls ." / ".__("Total Duration").": ". $tot_duration ."</th>";
		$html .= "<th class=\"end_col\">".__("Average Call Time")."</th>";
		$html .= "<th class=\"img_col\"><a href=\"#CDR\" title=\"".__("Go to the top of the CDR table")."\"><img src=\"images/scrollup.gif\" alt=\"CDR Table\" /></a></th>";
		$html .= "<th class=\"img_col\"><a href=\"#Graph\" title=\"".__("Go to the CDR Graph")."\"><img src=\"images/scrolldown.gif\" alt=\"CDR Graph\" /></a></th>";
		$html .= "</tr>";
		echo $html;

		foreach ($result_array as $row) {
			$avg_call_time = sprintf('%02d', intval(($row['total_duration']/$row['total_calls'])/60)).':'.sprintf('%02d', intval($row['total_duration']/$row['total_calls']) % 60);
			$bar_calls = $row['total_calls']/$max_calls*100;
			$percent_tot_calls = intval($row['total_calls']/$tot_calls*100);
			$bar_duration = $row['total_duration']/$max_duration*100;
			$percent_tot_duration = intval($row['total_duration']/$tot_duration_secs*100);
			$html_duration = sprintf('%02d', intval($row['total_duration']/60)).':'.sprintf('%02d', intval($row['total_duration']%60));
			echo "  <tr>\n";
			echo "    <td class=\"end_col\">".htmlspecialchars((string) $row['group_by_field'])."</td><td class=\"center_col\"><div class=\"bar_calls\" style=\"width : $bar_calls%\">".$row['total_calls']." - $percent_tot_calls%</div><div class=\"bar_duration\" style=\"width : $bar_duration%\">$html_duration - $percent_tot_duration%</div></td><td class=\"chart_data\">$avg_call_time</td>\n";
			echo "    <td></td>\n";
			echo "    <td></td>\n";
			echo "  </tr>\n";
		}
		echo "</table>";
	}
}
if ( isset($_POST['need_chart_cc']) && $_POST['need_chart_cc'] == 'true' ) {
	$date_range = "( (calldate BETWEEN $startdate AND $enddate) or (calldate + interval duration second  BETWEEN $startdate AND $enddate) or ( calldate + interval duration second >= $enddate AND calldate <= $startdate ) )";
	$where = "WHERE $date_range $where_sql";

	$tot_calls = 0;
	$max_calls = 0;
	$result_array_cc = array();
	$result_array = array();
	if ( strpos($group_by_field,'DATE_FORMAT') === false ) {
		/* campos que no son de fecha y hora */
		$query3 = "SELECT $group_by_field AS group_by_field, count(*) AS total_calls, unix_timestamp(calldate) AS ts, duration FROM $db_name.$db_table_name $where GROUP BY group_by_field, unix_timestamp(calldate) ORDER BY group_by_field ASC LIMIT $result_limit";
		$result3 = $dbcdr->getAll($query3, $where_params, DB_FETCHMODE_ASSOC);
		if (DB::isError($result3)) {
			cdr_db_error($result3, __("Database error, the concurrent calls graph could not be completed"));
			$result3 = array();
		}
		$group_by_str = '';
		foreach($result3 as $row) {
			if ( $group_by_str != $row['group_by_field'] ) {
				$group_by_str = $row['group_by_field'];
				$result_array = array();
			}
			for ( $i=$row['ts']; $i<=$row['ts']+$row['duration']; ++$i ) {
				if ( isset($result_array[ "$i" ]) ) {
					$result_array[ "$i" ] += $row['total_calls'];
				} else {
					$result_array[ "$i" ] = $row['total_calls'];
				}
				if ( $max_calls < $result_array[ "$i" ] ) {
					$max_calls = $result_array[ "$i" ];
				}
				if ( ! isset($result_array_cc[ $row['group_by_field'] ]) || $result_array_cc[ $row['group_by_field'] ][1] < $result_array[ "$i" ] ) {
					$result_array_cc[$row['group_by_field']][0] = $i;
					$result_array_cc[$row['group_by_field']][1] = $result_array[ "$i" ];
				}
			}
			$tot_calls += $row['total_calls'];
		}
	} else {
		/* campos de datos */
		$query3 = "SELECT unix_timestamp(calldate) AS ts, duration FROM $db_name.$db_table_name $where ORDER BY unix_timestamp(calldate) ASC LIMIT $result_limit";
		$result3 = $dbcdr->getAll($query3, $where_params, DB_FETCHMODE_ASSOC);
		if (DB::isError($result3)) {
			cdr_db_error($result3, __("Database error, the concurrent calls graph could not be completed"));
			$result3 = array();
		}
		$group_by_str = '';
		foreach($result3 as $row) {
			$group_by_str_cur = substr(cdr_strftime($group_by_field_php[0],$row['ts']),0,$group_by_field_php[1]) . $group_by_field_php[2];
			if ( $group_by_str_cur != $group_by_str ) {
				if ( $group_by_str ) {
					for ( $i=$start_timestamp; $i<$row['ts']; ++$i ) {
						if ( ! isset($result_array_cc[ "$group_by_str" ]) || ( isset($result_array["$i"]) && $result_array_cc[ "$group_by_str" ][1] < $result_array["$i"] ) ) {
							$result_array_cc[ "$group_by_str" ][0] = $i;
							$result_array_cc[ "$group_by_str" ][1] = isset($result_array["$i"]) ? $result_array["$i"] : 0;
						}
						unset( $result_array[$i] );
					}
					$start_timestamp = $row['ts'];
				}
				$group_by_str = $group_by_str_cur;
			}
			for ( $i=$row['ts']; $i<=$row['ts']+$row['duration']; ++$i ) {
				if ( isset($result_array["$i"]) ) {
					++$result_array["$i"];
				} else {
					$result_array["$i"]=1;
				}
				if ( $max_calls < $result_array["$i"] ) {
					$max_calls = $result_array["$i"];
				}
			}
			$tot_calls++;
		}
		for ( $i=$start_timestamp; $i<=$end_timestamp; ++$i ) {
			$group_by_str = substr(cdr_strftime($group_by_field_php[0],$i),0,$group_by_field_php[1]) . $group_by_field_php[2];
			if ( ! isset($result_array_cc[ "$group_by_str" ]) || ( isset($result_array["$i"]) && $result_array_cc[ "$group_by_str" ][1] < $result_array["$i"] ) ) {
				$result_array_cc[ "$group_by_str" ][0] = $i;
				$result_array_cc[ "$group_by_str" ][1] = isset($result_array["$i"]) ? $result_array["$i"] : 0;
			}
		}
	}
	if ( $tot_calls ) {
		$html = "<p class=\"center title\">".__("Call Detail Record - Concurrent Calls by")." ".$graph_col_title."</p><table class=\"cdr\">";
		$html .= "<tr><th class=\"end_col\">". $graph_col_title . "</th>";
		$html .= "<th class=\"center_col\">".__("Total Calls").": ". $tot_calls ." / ".__("Max Calls").": ". $max_calls ."</th>";
		$html .= "<th class=\"end_col\">".__("Time")."</th>";
		$html .= "</tr>";
		echo $html;

		ksort($result_array_cc);

		foreach ( array_keys($result_array_cc) as $group_by_key ) {
			$full_time = cdr_strftime( '%Y-%m-%d %H:%M:%S', $result_array_cc[ "$group_by_key" ][0] );
			$group_by_cur = $result_array_cc[ "$group_by_key" ][1];
			$bar_calls = $group_by_cur/$max_calls*100;
			echo "  <tr>\n";
			echo "    <td class=\"end_col\">".htmlspecialchars((string) $group_by_key)."</td><td class=\"center_col\"><div class=\"bar_calls\" style=\"width : $bar_calls%\">&nbsp;$group_by_cur</div></td><td>$full_time</td>\n";
			echo "  </tr>\n";
		}

		echo "</table>";
	}
}

?>
</div>
<?php
/* Funciones para mostrar la tabla de CDR */
function cdr_formatCallDate($calldate) {
	echo "<td>".htmlspecialchars((string) $calldate)."</td>";
}

function cdr_formatUniqueID($uniqueid) {
	global $amp_conf;

	$system = explode('-', (string) $uniqueid, 2);
	$system[0] = htmlspecialchars($system[0]);
	$href_uid = urlencode((string) $uniqueid);
	$uniqueid = htmlspecialchars((string) $uniqueid);
	if ($amp_conf['CEL_ENABLED']) {
		$href=$_SERVER['SCRIPT_NAME']."?display=cdr&action=cel_show&uid=" . $href_uid;
		echo '<td title="' . __("UniqueID") . ": " . $uniqueid . '">' .
			'<a href="' . $href . '" >' . $system[0] . '</a></td>';
	} else {
		echo '<td title="' . __("UniqueID") . ": " . $uniqueid . '">' . $system[0] . '</td>';
	}
}

function cdr_formatChannel($channel) {
	$channel = htmlspecialchars((string) $channel);
	$chan_type = explode('/', $channel, 2);
	echo '<td title="' . __("Channel") . ": " . $channel . '">' . $chan_type[0] . "</td>";
}

function cdr_formatSrc($src, $clid) {
	if (empty($src)) {
		echo "<td class=\"record_col\">UNKNOWN</td>";
	} else {
		$clid = htmlspecialchars((string) $clid);
		echo '<td title="' . __("CallerID") . ": " . $clid . '">' . htmlspecialchars((string) $src) . "</td>";
	}
}

function cdr_formatCallerID($cnam, $cnum, $channel) {
	$dcnum = $cnum == '' && $cnam == '' ? '' : htmlspecialchars('<' . $cnum . '>');
	$dcnam = htmlspecialchars($cnam == '' ? '' : '"' . $cnam . ' "');
	echo '<td title="' .__("Channel") . ": " . htmlspecialchars((string) $channel) . '">' . $dcnam . $dcnum . '</td>';
}

function cdr_formatDID($did) {
	$did = htmlspecialchars($did);
	echo '<td title="' . __("DID") . ": " . $did . '">' . $did . "</td>";
}

function cdr_formatANI($ani) {
	$ani = htmlspecialchars($ani);
	echo '<td title="' . __("ANI") . ": " . $ani . '">' . $ani . "</td>";
}

function cdr_formatApp($app, $lastdata) {
	$app = htmlspecialchars($app);
	$lastdata = htmlspecialchars($lastdata);
	echo '<td title="' .  __("Application") . ": " . $app . "(" . $lastdata . ")" . '">'
	. $app . "</td>";
}

function cdr_formatDst($dst, $dst_cnam, $channel, $dcontext) {
	if ($dst == 's') {
		$dst .= ' [' . $dcontext . ']';
	}
	if ($dst_cnam != '') {
		$dst = '"' . $dst_cnam . '" ' . $dst;
	}
	echo '<td title="' . __("Channel") . ": " . htmlspecialchars((string) $channel) . ' ' . __("Destination Context") . ": " . htmlspecialchars((string) $dcontext) . '">'
		. htmlspecialchars((string) $dst) . "</td>";
}

function cdr_formatDisposition($disposition, $amaflags) {
	switch ($amaflags) {
		case 0:
			$amaflags = 'DOCUMENTATION';
			break;
		case 1:
			$amaflags = 'IGNORE';
			break;
		case 2:
			$amaflags = 'BILLING';
			break;
		case 3:
		default:
			$amaflags = 'DEFAULT';
	}
	echo '<td title="' . __("AMA Flag") . ": " . $amaflags . '">'
		. htmlspecialchars((string) $disposition) . "</td>";
}

function cdr_formatDuration($duration, $billsec) {
	$duration = sprintf('%02d', intval($duration/60)).':'.sprintf('%02d', intval($duration%60));
	$billduration = sprintf('%02d', intval($billsec/60)).':'.sprintf('%02d', intval($billsec%60));
	echo '<td title="' . __("Billing Duration") . ": " . $billduration . '">'
		. $duration . "</td>";
}

function cdr_formatUserField($userfield) {
	$userfield = htmlspecialchars($userfield);
	echo "<td>".$userfield."</td>";
}

function cdr_formatAccountCode($accountcode) {
	$accountcode = htmlspecialchars($accountcode);
	echo "<td>".$accountcode."</td>";
}

function cdr_formatRecordingFile($recordingfile, $basename, $id, $uid) {

	global $REC_CRYPT_PASSWORD;

	if ($recordingfile) {
		$crypt = new Crypt();
		// Cifrar el archivo completo
		$audio = urlencode($crypt->encrypt($recordingfile, $REC_CRYPT_PASSWORD));
		$recurl=$_SERVER['SCRIPT_NAME']."?display=cdr&action=cdr_play&recordingpath=$audio";
		$download_url=htmlspecialchars($_SERVER['SCRIPT_NAME']."?display=cdr&action=download_audio&cdr_file=" . urlencode((string) $uid));
		$basename = htmlspecialchars((string) $basename);
		$playbackRow = $id +1;
		//
		echo "<td title=\"$basename\"><a href=\"#\" onClick=\"javascript:cdr_play($playbackRow,'$recurl'); return false;\"><img src=\"assets/cdr/images/cdr_sound.png\" alt=\"Call recording\" /></a>
		<a href=\"$download_url\"><img src=\"assets/cdr/images/cdr_download.png\" alt=\"Call recording\" /></a></td>";

	} else {
		echo "<td></td>";
	}
}

/**
 * Reemplazo de strftime() (obsoleta desde PHP 8.1) para los formatos que esta página
 * comparte con MySQL DATE_FORMAT(): %Y %m %d %H %M %S %V %w %A.
 */
function cdr_strftime($format, $timestamp) {
	static $map = array('Y' => 'Y', 'm' => 'm', 'd' => 'd', 'H' => 'H', 'M' => 'i', 'S' => 's', 'V' => 'W', 'w' => 'w', 'A' => 'l', '%' => '%');
	$out = '';
	$len = strlen($format);
	for ($i = 0; $i < $len; $i++) {
		$c = $format[$i];
		if ($c == '%' && $i + 1 < $len && isset($map[$format[$i + 1]])) {
			$out .= date($map[$format[++$i]], (int)$timestamp);
		} else {
			$out .= $c;
		}
	}
	return $out;
}

function cdr_formatCNAM($cnam) {
	$cnam = htmlspecialchars($cnam);
	echo '<td title="' . __("Caller ID Name") . ": " . $cnam . '">' . $cnam . "</td>";
}

function cdr_formatCNUM($cnum) {
	$cnum = htmlspecialchars($cnum);
	echo '<td title="' . __("Caller ID Number") . ": " . $cnum . '">' . $cnum . "</td>";
}

function cdr_formatExten($exten) {
	$exten = htmlspecialchars($exten);
	echo '<td title="' . __("Dialplan exten") . ": " . $exten . '">' . $exten . "</td>";
}

function cdr_formatContext($context) {
	$context = htmlspecialchars($context);
	echo '<td title="' . __("Dialplan context") . ": " . $context . '">' . $context . "</td>";
}

function cdr_formatAMAFlags($amaflags) {
	switch ($amaflags) {
		case 0:
			$amaflags = 'DOCUMENTATION';
			break;
		case 1:
			$amaflags = 'IGNORE';
			break;
		case 2:
			$amaflags = 'BILLING';
			break;
		case 3:
		default:
			$amaflags = 'DEFAULT';
	}
	echo '<td title="' . __("AMA Flag") . ": " . $amaflags . '">'
		. $amaflags . "</td>";
}

// Formato específico de CEL:
//

function cdr_cel_formatEventType($eventtype) {
	$eventtype = htmlspecialchars($eventtype);
	echo "<td>".$eventtype."</td>";
}

function cdr_cel_formatUserDefType($userdeftype) {
	$userdeftype = htmlspecialchars($userdeftype);
	echo '<td title="' .  __("UserDefType") . ": " . $userdeftype . '">'
	. $userdeftype . "</td>";
}

function cdr_cel_formatEventExtra($eventextra) {
	$eventextra = htmlspecialchars($eventextra);
	echo '<td title="' .  __("Event Extra") . ": " . $eventextra . '">'
	. $eventextra . "</td>";
}

function cdr_cel_formatChannelName($channel) {
	$chan_type = explode('/', $channel, 2);
	$type = htmlspecialchars($chan_type[0]);
	$channel = htmlspecialchars($channel);
	echo '<td title="' . __("Channel") . ": " . $channel . '">' . $channel . "</td>";
}

echo "</div>";
echo "<script>
\$(document).ready(function() {
	ipbx.msg.framework.apply = '".__('Apply')."';
});
</script>
";
