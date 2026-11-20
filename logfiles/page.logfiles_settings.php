<?php
require_once(dirname(__FILE__) .'/header.php');
$opts = logfiles_get_opts();
$opts['logfiles'][] = 	//siempre agregar una fila en blanco, funcionará como valor predeterminado cuando no haya nada establecido
	$logfiles[] = array(
						'name'		=> '', 
						'debug'		=> '', 
						'dtmf'		=> 'off', 
						'error'		=> '', 
						'fax'		=> 'off', 
						'notice'	=> '', 
						'verbose'	=> '', 
						'warning'	=> '',
						'security'	=> 'off'
			);
$var = array_merge($var, $opts);
//dbug('passing to view', $var);
echo load_view(dirname(__FILE__) . '/views/settings.php', $var);
