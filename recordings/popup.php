<?php
if (!defined('TLANIAPBX_IS_AUTH')) { die('No direct script access allowed'); }

/**
 * @file
 * ventana emergente para reproducir la grabación
 */

include_once("crypt.php");

?>

<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="http://www.w3.org/1999/xhtml">
	<head>
		<TITLE>TlaniaPBX Recording Review</TITLE>
			<style type="text/css">
				.popup_download {
					color: #105D90; 
					margin: 5px; 
					font-size: 12px; 
					text-align: left;
				}
			</style>
		<meta http-equiv="content-type" content="text/html; charset=UTF-8">
	</head>
	<body>

<?php


  $crypt = new Crypt();

	$REC_CRYPT_PASSWORD = (isset($amp_conf['AMPPLAYKEY']) && trim($amp_conf['AMPPLAYKEY']) != "")?trim($amp_conf['AMPPLAYKEY']):'moufdsuu3nma0';

  $path = $crypt->decrypt($_REQUEST['recordingpath'],$REC_CRYPT_PASSWORD).$_REQUEST['recording'];

  // quitar ".." de la ruta por seguridad
  $path = preg_replace('/\.\./','',$path);
	$ufile = basename($path);
  
  // Ver si el archivo existe; de lo contrario, probar con extensiones
  if (is_file("$path.wav")) { $path="$path.wav"; }
  elseif (is_file("$path.Wav")) { $path="$path.Wav"; }
  elseif (is_file("$path.WAV")) { $path="$path.WAV"; }
  elseif (is_file("$path.mp3")) { $path="$path.mp3"; }
  elseif (is_file("$path.gsm")) { $path="$path.gsm"; }
  elseif (is_file("$path.sln")) { $path="$path.sln"; }
  elseif (is_file("$path.alaw")) { $path="$path.alaw"; }
  else {
		echo("<br /><h1 class='popup_download'>".sprintf(__("No compatible wav, mp3 or gsm format found to play:<br /><br />%s"),htmlspecialchars($ufile, ENT_QUOTES, 'UTF-8'))."</h1><br>");
		exit;
	}

  $file = urlencode($crypt->encrypt($path,$REC_CRYPT_PASSWORD));

  if (isset($file)) {
    echo("<br>");
    echo("<embed src='".htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES, 'UTF-8')."?display=recordings&action=audio&recording=$file' width=300, height=20 autoplay=true loop=false></embed><br>");
    echo("<br><h1 class='popup_download'>playing: ".htmlspecialchars($ufile, ENT_QUOTES, 'UTF-8')."</h1><br>");
  }
?>
  </body>
</html>

