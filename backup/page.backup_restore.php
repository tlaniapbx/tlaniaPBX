<?php 
if (!defined('ISSABELPBX_IS_AUTH')) { die('No direct script access allowed'); }
$get_vars = array(
				'action'			=> '',
				'display'			=> '',
				'id'				=> '',
				'path'				=> '',
				'restore_path'		=> '',
				'restore_source'	=> '',
				'restore'			=> '',
				'submit'			=> '',
				'upload'			=> ''
				);

foreach ($get_vars as $k => $v) {
	$var[$k] = isset($_REQUEST[$k]) ? $_REQUEST[$k] : $v;
}

//establece la acción a delete si se presionó delete en lugar de submit
if ($var['submit'] == __('Download') && $var['action'] == 'backup_list') {
	$var['action'] = 'download';
}

//establece la acción a view si solo se estableció el id
if ($var['action'] == '' && $var['id']) {
	$var['action'] = 'browseserver';
}

//acciones de la acción
switch ($var['action']) {
	case 'download':
		$var['restore_path'] = backup_restore_locate_file($var['id'], $var['restore_path']);
		$_SESSION['backup_restore_path'] = $var['restore_path'];
		download_file($var['restore_path']);
		break;
	case 'upload':

		//asegura que se haya subido nuestro archivo
		if (!is_uploaded_file($_FILES['upload']['tmp_name'])) {
			$var['action'] = '';
            $_SESSION['msg']=base64_encode(__('Error uploading file!'));
            $_SESSION['msgtype']='error';
            $_SESSION['msgtstamp']=time();
            redirect_standard('');
			break;
		}
		
		//asegura que el archivo subido sea un tar válido
		exec(ipbx_which('tar') . ' -tf ' . escapeshellarg($_FILES['upload']['tmp_name']), $array, $ret_code);
		if ($ret_code !== 0) {
            $var['action'] = '';
            $_SESSION['msg']=base64_encode(__('Error verifying uploaded file!'));
            $_SESSION['msgtype']='error';
            $_SESSION['msgtstamp']=time();
            redirect_standard('');
			break;
		}
		
		$dest = $amp_conf['ASTSPOOLDIR'] 
				. '/tmp/' 
				. 'backuptmp-suser-'
				. time() . '-'
                . basename($_FILES['upload']['name']);

		move_uploaded_file($_FILES['upload']['tmp_name'], $dest);
		
		//$var['restore_path'] = $dest;
		$_SESSION['backup_restore_path'] = $dest;
		break;
	case 'list_dir':
		echo json_encode(backup_jstree_list_dir($var['id'], $var['path']));
		exit;
		break;
	case 'backup_list':
		//prepara el archivo y asegura que sea local
		if(!isset($_SESSION['backup_restore_path'])) {
			$var['restore_path'] = backup_restore_locate_file($var['id'], $var['restore_path']);
			
			/*
			 * dado que esta es una ruta de archivo absoluta
			 * y dado que ya no vamos a sanear ni verificar esta ruta
			 * se guarda en la sesión para que el usuario no pueda manipularla
			 */
			$_SESSION['backup_restore_path'] = $var['restore_path'];
		}
		break;
	case 'restore':
	case 'restore_post':
	case 'restore_get':
		//no limpia $_SESSION['backup_restore_path'], lo que ocurre en cada acción
		//que no tenga un case aquí
		break;
	default:
		//si backup_restore_path ya está establecido, probablemente ya no lo queremos. Lo elimina
		if (isset($_SESSION['backup_restore_path'])) {
			unset($_SESSION['backup_restore_path']);
		}
		break;
}

//rnav
$var['servers'] = backup_get_server('all');
echo load_view(dirname(__FILE__) . '/views/rnav/restore.php', $var);;


//acciones de vista
switch ($var['action']) {
	case 'browseserver':
		echo load_view(dirname(__FILE__) . '/views/restore/browseserver.php', $var);
		break;
	case 'upload':
	case 'backup_list':
		$var['servers'] = backup_get_server('all');
		$var['templates'] = backup_get_template('all_detailed');
		
		//traduce las variables
		//TODO: hacer esto anónimo cuando requiramos php 5.3
		function callback(&$var) {
			$var = backup___($var);
		}
		array_walk_recursive($var['servers'], 'callback');
		array_walk_recursive($var['templates'], 'callback');
		
		if (is_array($_SESSION['backup_restore_path'])) {
			//TODO: si $var['restore_path'] es un arreglo, significa que contiene un error + mensaje
			// de error. Hacer algo con el mensaje de error
			echo __('Invalid backup for or undefined error');
			break;
		}
		
		//intenta obtener un manifiesto y continúa si se obtuvo
		if ($var['manifest'] = backup_get_manifest_tarball($_SESSION['backup_restore_path'])) {
			echo load_view(dirname(__FILE__) . '/views/restore/backup_list.php', $var);
			break;
		}
		
		//no obtuvimos un manifiesto. ¿Quizá es un backup legacy?
		$var['restore_path']	= backup_migrate_legacy($_SESSION['backup_restore_path']);
		$var['manifest']		= backup_get_manifest_tarball($var['restore_path']);
		if ($var['restore_path'] && $var['manifest']) {
			$_SESSION['backup_restore_path'] = $var['restore_path'];
			echo load_view(dirname(__FILE__) . '/views/restore/backup_list.php', $var);
			break;
		}
		
		//¿sigue aquí? Vaya, algo está realmente roto
		echo __('Invalid backup for or undefined error');

		dbug($_SESSION['backup_restore_path'], $var);
		break;
	case 'restore_post':
		while (ob_get_level()) {
			ob_end_clean();
        }
        session_write_close(); // si la sesión está bloqueada, no podemos actualizarla
        session_start();
        $_SESSION['backup_restore_data'] = $var['restore'];
        session_write_close();
		exit();
		break;
	case 'restore':
	case 'restore_get':
		
		//si la acción es restore_get, obtiene los datos de restauración de la sesión
		$restore = $var['action'] == 'restore_get' && isset($_SESSION['backup_restore_data']) 
					? $_SESSION['backup_restore_data']
					: $var['restore'];

		//no detenerse hasta que terminemos todo
        //¡la restauración se completará AUNQUE EL USUARIO NAVEGUE FUERA DE LA PÁGINA!
        ignore_user_abort(true); 
 
        //limpia todos los buffers, interferirían con el stream
        while (ob_get_level()) { 
            ob_end_clean(); 
        } 
  
        ob_start(); 
        header('Content-Type: text/event-stream'); 
        header('Cache-Control: no-cache');
        $cmd = $amp_conf['AMPBIN'] . '/restore.php --restore=' . escapeshellarg($_SESSION['backup_restore_path'])
                . ' --items=' 
                . base64_encode(serialize($restore))
                . ' 2>&1';
        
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
	default:
		echo load_view(dirname(__FILE__) . '/views/restore/restore.php', $var);
		break;
}
?>
