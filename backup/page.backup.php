<?php

if (!defined('ISSABELPBX_IS_AUTH')) { die('No direct script access allowed'); }
$get_vars = array(
				'action'			=> '',
				'applyconfigs'		=> '',
				'bu_server'			=> '',
				'cron_dom'			=> array(),
				'cron_dow'			=> array(),
				'cron_hour'			=> array(),
				'cron_minute'		=> array(),
				'cron_month'		=> array(),
				'cron_random'		=> '',
				'cron_schedule'		=> '',
				'desc'				=> '',
				'delete_amount'		=> '',
				'delete_time_type'	=> '',
				'delete_time'		=> '',
				'disabletrunks'		=> '',
				'display'			=> '',
				'exclude'			=> '',
				'host'				=> '',
				'id'				=> '',
				'items'				=> array(),
				'menu'				=> '',
				'name'				=> '',
				'email'				=> '',
				'path'				=> '',
				'postbu_hook'		=> '',
				'postre_hook'		=> '',
				'prebu_hook'		=> '',
				'prere_hook'		=> '',
				'restore'			=> '',
				'storage_servers'	=> array(),
				'submit'			=> '',
				'type'				=> ''
				);

foreach ($get_vars as $k => $v) {
	$var[$k] = isset($_REQUEST[$k]) ? $_REQUEST[$k] : $v;
}

//establece la acción a delete si se presionó delete en lugar de submit
if ($var['submit'] == __('Delete') && $var['action'] == 'save') {
	$var['action'] = 'delete';
} elseif($var['submit'] == __('Run now') && $var['action'] == 'save') {
	$var['action'] = 'run';
}

if($var['action']=='') { $var['action']='edit'; }

//acciones de la acción
switch ($var['action']) {
	case 'ajax_save':
		//limpia todos los buffers, no queremos devolver nada de html
		while (ob_get_level()) {
			ob_end_clean();
		}
		$var['id'] = backup_put_backup($var);
		exit();//no hace falta hacer nada más, salir
	case 'save':
        $var['id'] = backup_put_backup($var);
        $_SESSION['msg']=base64_encode(_dgettext('amp','Item has been saved'));
        $_SESSION['msgtype']='success';
        $_SESSION['msgtstamp']=time();
        $_REQUEST['action']='edit';
        unset($_REQUEST['type']);
        redirect_standard('id','action');
		break;
	case 'delete':
		$var['id'] = backup_del_backup($var['id']);
		break;
	case 'run':
		//no detenerse hasta que terminemos todo
		//¡el backup se completará AUNQUE EL USUARIO NAVEGUE FUERA DE LA PÁGINA!
		ignore_user_abort(true);

		//limpia todos los buffers, interferirían con el stream
		while (ob_get_level()) {
			ob_end_clean();
		}

		ob_start();
		header('Content-Type: text/event-stream');
		header('Cache-Control: no-cache');
		$cmd = $amp_conf['AMPBIN'] . '/backup.php --id='
				. escapeshellcmd($var['id']) . ' 2>&1';

		//inicia la ejecución del backup
		$run = popen($cmd, 'r');
		while (($msg = fgets($run)) !== false) {
			//dbug('backup', $msg);
			//envía los resultados al usuario
			backup_log($msg);
		}

		pclose($run);

		//envía un mensaje al navegador de que terminamos
		backup_log('END');

		exit();
		break;
}

//rnav
//esto debe estar aquí para poder mostrar el rnav reflejando cualquier acción del switch 'action actions'
$var['backup'] = backup_get_backup('all');
echo load_view(dirname(__FILE__) . '/views/rnav/backup.php', $var);

//acción de vista
switch ($var['action']) {
	case 'edit':
	case 'save':
		$var['servers'] = backup_get_server('all');
		$var['templates'] = backup_get_template('all_detailed');
		$var = array_merge($var, backup_get_backup($var['id']));
		echo load_view(dirname(__FILE__) . '/views/backup/backup.php', $var);
		break;
	default:
		echo load_view(dirname(__FILE__) . '/views/backup/backups.php', $var);
		break;
}
