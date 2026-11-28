<?php /* $Id */
//Copyright (C) 2009 Astrogen LLC (Philippe Lindheimer) (p_lindheimer at yahoo dot com)
//
//This program is free software; you can redistribute it and/or
//modify it under the terms of the GNU General Public License
//version 2.
//
//This program is distributed in the hope that it will be useful,
//but WITHOUT ANY WARRANTY; without even the implied warranty of
//MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
//GNU General Public License for more details.

function accountcodepreserve_hookGet_config($engine) {
	global $ext;
	global $astman;
  global $active_modules;
	switch($engine) {
		case "asterisk":

      /* establece la variable de canal heredable con el accountcode del destinatario, si existe. Así estará disponible en cualquier llamada
         saliente por troncal, reemplazando el código del usuario que realiza la llamada. De este modo, en un caso de CF el resultado es el accountcode del usuario CF.
         En llamadas típicas, el destinatario será ARG2 de macro-exten-vm, así que si viene de ahí se usa ese valor. De lo contrario será la
         EXTEN que llamó a esta macro (por ejemplo un followme), por lo que se usa la extensión llamante de la pila de Gosub (STACK_PEEK); el
         ARG2 del destinatario en macro-exten-vm se lee de su frame con LOCAL_PEEK, ya que Gosub lo enmascara.
       */
			$priority = 'report2';
      $ext->splice('macro-user-callerid', 's', $priority,new ext_execif('$["${CALLEE_ACCOUNCODE}" = ""]', 'Set', '__CALLEE_ACCOUNCODE=${DB(AMPUSER/${IF($["${STACK_PEEK(1,c,1)}"="macro-exten-vm"]?${LOCAL_PEEK(1,ARG2)}:${STACK_PEEK(1,e,1)})}/accountcode)}'));

      /* comprueba y establece el accountcode en cada ruta (para no tener que hacerlo en cada troncal en caso de troncales de failover)
       */
      if (function_exists('core_routing_getroutepatternsbyid')) {

        // versión de esquema 2.8+
        //
        $routes = core_routing_list();
        foreach ($routes as $route) {
          $patterns = core_routing_getroutepatternsbyid($route['route_id']);
          $context = 'outrt-'.$route['route_id'];
          foreach ($patterns as $pattern) {
            $fpattern = core_routing_formatpattern($pattern);
            $extension = $fpattern['dial_pattern'];
            $ext->splice($context, $extension, 2, new ext_execif('$[ "${CALLEE_ACCOUNCODE}" != "" ] ','Set','CDR(accountcode)=${CALLEE_ACCOUNCODE}'));
          }
        }
      } else {

        // versión de esquema 2.7-
        //
        $route_list = core_routing_getroutenames();
        foreach($route_list as $route) {
          $context = 'outrt-'.$route[0];
          $patterns = core_routing_getroutepatterns($route[0]);
          foreach($patterns as $rt) {
            //quita el pipe, ya que es lo que usamos como extensión del dialplan
            $extension = str_replace('|','',$rt);
            // Si hay comodines, agrega un _ al inicio
            if (preg_match("/\.|z|x|\[|\]/i", $extension)) { 
              $extension = "_".$extension;
            }
            $ext->splice($context, $extension, 0, new ext_execif('$[ "${CALLEE_ACCOUNCODE}" != "" ] ','Set','CDR(accountcode)=${CALLEE_ACCOUNCODE}'));
          }
        }
      }

      /* Ahora busca cada dispositivo que tenga un accountcode y crea la clave AMPUSER/user/accountcode para ese usuario según el
         primer dispositivo que veamos asociado a él. Si varios dispositivos apuntan al mismo usuario, el código usado será solo uno de ellos.

         TODO: esto funciona para el modo extension, suponiendo que siempre hay una relación 1 a 1 entre dispositivo y usuario. Para el modo
               deviceanduser sería necesario guardar los accountcodes en el usuario y no en el dispositivo. Y entonces macro-user-callerid
               tendría que establecer el accountcode de cada usuario en todas las llamadas, tal como lo hace el módulo de idioma. (Lo que implica
               agregar un nuevo campo al usuario. No sería difícil: casi un copiar y pegar del código del módulo de idioma
               que maneja el gui hook del usuario para el idioma en extensions/users.
       */
      $account_codes = array();
      $devices = core_devices_list('all','full',true) ?: array(); // null cuando no hay dispositivos
      foreach ($devices as $device) {
        if ($device['user'] != 'none' && $device['tech'] != 'custom') {
          $dev_props = core_devices_get($device['user']);
          if (isset($dev_props['accountcode']) && $dev_props['accountcode'] != '') {
            $account_codes[$device['user']] = $dev_props['accountcode'];
          }
        }
      }
      foreach ($account_codes as $user => $accountcode) {
		  $astman->database_put("AMPUSER",$user."/accountcode",$accountcode);
      }
      unset($account_codes);
      unset($devices);
		break;
	}
}
?>
