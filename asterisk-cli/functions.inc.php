<?php
if (!defined('ISSABELPBX_IS_AUTH')) { die('No direct script access allowed'); }
//	License for all code of this IssabelPBX module can be found in the license file inside the module directory
//	Copyright (C) 2005, Xorcom
//	Copyright 2013 Schmooze Com Inc.
// Un comando de la CLI de Asterisk es de una sola línea: se eliminan CR/LF para que no se
// puedan encadenar acciones AMI adicionales mediante la acción Command.
function cli_sanitize_command($txtCommand) {
	return str_replace(array("\r","\n"), '', $txtCommand);
}
function cli_runcommand($txtCommand) {
	global $astman;

	$txtCommand = cli_sanitize_command($txtCommand);

	if ($astman) {

		$html_out = "<pre class='mb-3'>";
		$response = $astman->send_request('Command',array('Command'=>"$txtCommand"));
		$response = explode("\n",$response['data']);
		unset($response[0]); //eliminar la línea del comando Priviledge
		$response = implode("\n",$response);
		$html_out .= htmlspecialchars($response);
		$html_out .= "</pre>";
		return $html_out;
	}
}
?>
