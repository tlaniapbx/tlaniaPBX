#!/usr/bin/php -q
<?php

/*** *** *** *** *** *** *** *** *** *** *** *** *** *** *** *** *** *** *** *** *** *** *** *** 

PBX Open Source Software Allinace

This program is free software; you can redistribute it and/or
modify it under the terms of the GNU General Public License
as published by the Free Software Foundation; either version 2
of the License, or (at your option) any later version.

This program is distributed in the hope that it will be useful,
but WITHOUT ANY WARRANTY; without even the implied warranty of
MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
GNU General Public License for more details.

Este script funciona junto con el módulo de balanceo de troncales (Trunk Balancing) versión 1.1.2 o superior;
el módulo debe estar instalado y habilitado con troncales balanceadas definidas. Ejecutar este script en el
host TlaniaPBX permite habilitar o deshabilitar una troncal balanceada definida.

Usage:
Primer argumento: 	Troncal balanceada #, entero tal como aparece en la GUI - OBLIGATORIO
Segundo argumento:	Acción; las acciones válidas son enable, disable o toggle - Predeterminada: toggle



Last edited by lgaetz August 30, 2013
Script version: 0.0.2

/*** *** *** *** *** *** *** *** *** *** *** *** *** *** *** *** *** *** *** *** *** *** *** ***/


// incluir el bootstrap de TlaniaPBX, requiere TlaniaPBX 2.9+
if (!@include_once(getenv('TLANIAPBX_CONF') ? getenv('TLANIAPBX_CONF') : '/etc/tlaniapbx.conf')) { 
      include_once('/etc/asterisk/tlaniapbx.conf'); 
}

If ($argc == 1) {
	// enviar al log de asterisk una línea indicando argumentos insuficientes
	exit;
}


$id = $argv[1];  //ID de trunkbalance pasado como argumento
$action = isset($argv[2]) ? $argv[2] : '';  //acción opcional pasada como argumento


$tb = trunkbalance_get($id);
$tbchange = false;


if (is_array($tb)) {
	switch ($action) {
		
		case "enable":
			if ($tb['disabled'] != "on") {
				$tb['disabled'] = 'on';
				$tbchange = true;
			}
		break;
		
		case "disable":
			if ($tb['disabled'] == "on") {
				$tb['disabled'] = null;
				$tbchange = true;
			}
		break;
		
		default:
			if ($tb['disabled'] == "on") {
				$tb['disabled'] = null;
				$tbchange = true;
			}
			else {
				$tb['disabled'] = "on";
				$tbchange = true;
			}
		break;
	}
}

// si se requieren cambios en el trunk, se escriben aquí
if ($tbchange) {
	trunkbalance_edit($id,$tb);
	// registrar en el log de asterisk que cambió el estado de la troncal balanceada $id 
}
?>
