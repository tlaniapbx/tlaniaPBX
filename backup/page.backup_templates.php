<?php 
if (!defined('ISSABELPBX_IS_AUTH')) { die('No direct script access allowed'); }
$get_vars = array(
				'action'	=> '',
				'desc'		=> '',
				'display'	=> '',
				'exclude'	=> '',
				'id'		=> '',
				'name'		=> '',
				'path'		=> '',
				'submit'	=> '',
				'type'		=> ''		
				);

foreach ($get_vars as $k => $v) {
	$var[$k] = isset($_REQUEST[$k]) ? $_REQUEST[$k] : $v;
}

//establece la acción a delete si se presionó delete en lugar de submit
if ($var['submit'] == __('Delete') && $var['action'] == 'save') {
	$var['action'] = 'delete';
}

if($var['action']=='') { $var['action']='edit'; }

//acciones de la acción
switch ($var['action']) {
	case 'save':
		$var['id'] = backup_put_template($var);
        $_SESSION['msg']=base64_encode(_dgettext('amp','Item has been saved'));
        $_SESSION['msgtype']='success';
        $_SESSION['msgtstamp']=time();
        $_REQUEST['action']='edit';
        redirect_standard('id','action');
		break;
	case 'delete':
		$var['id'] = backup_del_template($var['id']);
        $_SESSION['msg']=base64_encode(_dgettext('amp','Item has been deleted'));
        $_SESSION['msgtype']='warning';
        $_SESSION['msgtstamp']=time();
        $_REQUEST['action']='edit';
        redirect_standard('action');
		break;
}

//rnav
$var['templates'] = backup_get_template('all');
echo load_view(dirname(__FILE__) . '/views/rnav/templates.php', $var);


//acciones de vista
switch ($var['action']) {
	case 'edit':
	case 'save':
		$var = array_merge($var, backup_get_template($var['id']));
		
		//los id's de plantilla llevan como prefijo el nombre de su módulo por razones de hooking. Se limpia a partir de aquí
		if (strpos($var['id'], 'backup-') === 0) {
			$var['id'] = substr($var['id'], 7);
		}

		echo load_view(dirname(__FILE__) . '/views/templates/template.php', $var);
		break;
	default:
		echo load_view(dirname(__FILE__) . '/views/templates/templates.php', $var);
		break;
}
?>
