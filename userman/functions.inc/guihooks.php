<?php
//	License for all code of this IssabelPBX module can be found in the license file inside the module directory
//	Copyright 2013 Schmooze Com Inc.
//
function userman_configpageinit($pagename) {
	global $currentcomponent;
	global $amp_conf;

	$action = isset($_REQUEST['action'])?$_REQUEST['action']:null;
	$extdisplay = isset($_REQUEST['extdisplay'])?$_REQUEST['extdisplay']:null;
	$extension = isset($_REQUEST['extension'])?$_REQUEST['extension']:null;
	$tech_hardware = isset($_REQUEST['tech_hardware'])?$_REQUEST['tech_hardware']:null;

	if(version_compare_tlania(getVersion(), '12.0', '<') && $pagename == 'userman') {
		$userman = setup_userman();
		$userman->doConfigPageInit($_REQUEST['display']);
	}

	// Solo queremos enganchar las páginas 'users' o 'extensions'.
	if ($pagename != 'users' && $pagename != 'extensions')  {
		return true;
	}


	//$currentcomponent->addprocessfunc('userman_configprocess', 1);

	if ($tech_hardware != null || $extdisplay != '' || $pagename == 'users' || $action == 'add') {
		// En un usuario 'new' tech_hardware está establecido y no hay extensión. Engancha la página.
		if ($tech_hardware != null ) {
			userman_applyhooks();
		} elseif ($action == 'add') {
			$currentcomponent->addprocessfunc('userman_configprocess', 1);
		} elseif ($extdisplay != '' || $pagename == 'users') {
			// Ahora estamos viendo una extensión, así que hay que mostrar _y_ procesar.
			userman_applyhooks();
			$currentcomponent->addprocessfunc('userman_configprocess', 1);
		}
	}
}

function userman_applyhooks() {
	global $currentcomponent;
	$currentcomponent->addguifunc('userman_configpageload');
}

function userman_configpageload() {
	global $currentcomponent;
	global $amp_conf;
	global $astman;
	$userman = setup_userman();
	// Inicializa las variables desde $_REQUEST[]
	$action = isset($_REQUEST['action'])?$_REQUEST['action']:null;
	$ext = isset($_REQUEST['extdisplay'])?$_REQUEST['extdisplay']:null;
	$extn = isset($_REQUEST['extension'])?$_REQUEST['extension']:null;
	$display = isset($_REQUEST['display'])?$_REQUEST['display']:null;

	if ($ext==='') {
		$extdisplay = $extn;
	} else {
		$extdisplay = $ext;
	}

	if ($action != 'del') {
		$usersC = array();
		foreach((core_users_list() ?: array()) as $user) { // null cuando no hay extensiones
			$usersC[] = $user[0];
		}
		if($extdisplay != '') {
			$section = __("User Manager Settings");
			$userM = $userman->getUserByDefaultExtension($extdisplay);
			if(!empty($userM)) {
				$selarray = array(
					array(
						"value" => 'none',
						"text" => __('None')
					),
					array(
						"value" => 'add',
						"text" => __('Create New User')
					),
					array(
						"value" => $userM['id'],
						"text" => $userM['username'] . " (" . __("Linked") . ")"
					)
				);
			} else {
				$selarray = array(
					array(
						"value" => 'none',
						"text" => __('None')
					),
					array(
						"value" => 'add',
						"text" => __('Create New User')
					)
				);
			}
			$userarray = array();
			$uUsers = array();
			foreach($userman->getAllUsers() as $user) {
				$uUsers[] = $user['username'];
				if($user['default_extension'] != 'none' && in_array($user['default_extension'],$usersC)) {
					continue;
				}
				$userarray[] = array(
						"value" => $user['id'],
						"text" => $user['username']
				);
			}
			$selarray = array_merge($selarray,$userarray);
			if(!empty($userM)) {
				$currentcomponent->addguielem($section, new gui_link('userman|'.$extdisplay, sprintf(__('Linked to User %s'),$userM['username']), '?display=userman&action=showuser&user='.$userM['id']));
				$currentcomponent->addguielem($section, new gui_selectbox('userman|assign', $selarray, $userM['id'], __('Link to a Different Default User:'), __('Select a user that this extension should be linked to in User Manager, else select Create New User to have User Manager autogenerate a new user that will be linked to this extension'), false, 'frm_extensions_usermanPassword();'));
			} else {
				$currentcomponent->addguielem($section, new gui_selectbox('userman|assign', $selarray, '', __('Link to a Default User:'), __('Select a user that this extension should be linked to in User Manager, else select Create New User to have User Manager autogenerate a new user that will be linked to this extension'), false, 'frm_'.$display.'_usermanPassword();'));
			}
			$currentcomponent->addjsfunc('usermanUsername()',"if(\$('#userman_username_cb').prop('checked')) {var users = ".json_encode($uUsers)."; if(isEmpty(\$('#userman_username').val()) || users.indexOf(\$('#userman_username').val()) >= 0) {return true;}} return false;");
			$currentcomponent->addjsfunc('usermanPassword()',"if(\$('#userman\\\|assign').val() != 'add') {\$('#userman\\\|password').attr('disabled',true);if($('#userman_username_cb').prop('checked')) { $('#userman_username_cb').click() }\$('#userman_username_cb').attr('disabled',true);} else {\$('#userman\\\|password').attr('disabled',false);\$('#userman_username_cb').attr('disabled',false)}");
			$currentcomponent->addguielem($section, new gui_textbox_check('userman_username','', __('Username'), __('If Create New User is selected this will be the username. If blank the username will be the same number as this device'),'frm_'.$display.'_usermanUsername()', __("Please select a valid username for New User Creation"),false,0,true,__('Use Custom Username'),""));
			$currentcomponent->addguielem($section, new gui_textbox('userman|password',md5(uniqid()), __('Password For New User'), __('If Create New User is selected this will be the autogenerated users new password'),'','',false,0,true));
		} else {
			$section = __("User Manager Settings");
			$selarray = array(
				array(
					"value" => 'none',
					"text" => __('None')
				),
				array(
					"value" => "add",
					"text" => __('Create New User')
				)
			);
			$uUsers = array();
			foreach($userman->getAllUsers() as $user) {
				$uUsers[] = $user['username'];
				if($user['default_extension'] != 'none' && in_array($user['default_extension'],$usersC)) {
					continue;
				}
				$selarray[] = array(
						"value" => $user['id'],
						"text" => $user['username']
				);
			}
			$currentcomponent->addjsfunc('usermanUsername()',"if(\$('#userman_username_cb').prop('checked')) {var users = ".json_encode($uUsers)."; if(isEmpty(\$('#userman_username').val()) || users.indexOf(\$('#userman_username').val()) >= 0) {return true;}} return false;");
			$currentcomponent->addjsfunc('usermanPassword()',"if(\$('#userman\\\|assign').val() != 'add') {\$('#userman\\\|password').attr('disabled',true);if($('#userman_username_cb').prop('checked')) { $('#userman_username_cb').click() }\$('#userman_username_cb').attr('disabled',true);} else {\$('#userman\\\|password').attr('disabled',false);\$('#userman_username_cb').attr('disabled',false)}");
			$currentcomponent->addguielem($section, new gui_selectbox('userman|assign', $selarray, 'add', __('Link to a Default User:'), __('Select a user that this extension should be linked to in User Manager, else select None to have no association to a user'), false, 'frm_extensions_usermanPassword()'));
			$currentcomponent->addguielem($section, new gui_textbox_check('userman_username','', __('Username'), __('If Create New User is selected this will be the username. If blank the username will be the same number as this device'),'frm_extensions_usermanUsername()', __("Please select a valid username for New User Creation"),false,0,true,__('Use Custom Username'),""));
			$currentcomponent->addguielem($section, new gui_textbox('userman|password',md5(uniqid()), __('Password'), __('If Create New User is selected this will be the autogenerated users new password')));
		}
	} else {
		//desasigna todas las extensiones de este usuario
		foreach($userman->getAllUsers() as $user) {
			$assigned = $userman->getGlobalSettingByID($user['id'],'assigned');
			$assigned = array_diff($assigned, array($extdisplay));
			$userman->setGlobalSettingByID($user['id'],'assigned',$assigned);
		}
	}
}

function userman_configprocess() {
	$action = isset($_REQUEST['action'])?$_REQUEST['action']:null;
	$extension = isset($_REQUEST['extdisplay'])?$_REQUEST['extdisplay']:null;
	// La barra de acciones envía action=delete al eliminar la extensión.
	if ($action == 'delete' && isset($_REQUEST['display']) && ($_REQUEST['display'] == 'extensions' || $_REQUEST['display'] == 'users')) {
		$action = 'del';
	}
	$userman = setup_userman();
	//si se está enviando el formulario, actualiza la base de datos
	switch ($action) {
		case "add":
			$extension = isset($_REQUEST['extension']) ? $_REQUEST['extension'] : null;
			if(isset($_REQUEST['userman|assign']) && !empty($extension)) {
				if($_REQUEST['userman|assign'] == 'add') {
					$username = (!empty($_REQUEST['userman_username_cb']) && !empty($_REQUEST['userman_username'])) ? $_REQUEST['userman_username'] : $extension;
					$ret = $userman->addUser($username, $_REQUEST['userman|password'], $extension, __('Autogenerated user on new device creation'));
					if($ret['status']) {
						$userman->setGlobalSettingByID($ret['id'],'assigned',array($extension));
					}
				} elseif($_REQUEST['userman|assign'] != 'none') {
					$user = $userman->getUserByID($_REQUEST['userman|assign']);
					//ejecuta esto al final para que los hooks de otros módulos reciban la información correcta
					$userman->updateUser($user['username'],$user['username'],$extension);
				}
			}
		break;
		case "edit":
			if(isset($_REQUEST['userman|assign']) && $_REQUEST['userman|assign'] == 'add') {
				$userO = $userman->getUserByDefaultExtension($extension);
				$username = (!empty($_REQUEST['userman_username_cb']) && !empty($_REQUEST['userman_username'])) ? $_REQUEST['userman_username'] : $extension;
				$ret = $userman->addUser($username, $_REQUEST['userman|password'], $extension, __('Autogenerated user on new device creation'));
				if($ret['status'] && !empty($userO)) {
					$userman->setGlobalSettingByID($ret['id'],'assigned',array($extension));
					$userman->updateUser($userO['username'],$userO['username'],'none');
				}
			} elseif(isset($_REQUEST['userman|assign']) && $_REQUEST['userman|assign'] != 'none') {
				$userO = $userman->getUserByDefaultExtension($extension);
				if(!empty($userO['id']) && ($userO['id'] != $_REQUEST['userman|assign'])) {
					$assigned = $userman->getGlobalSettingByID($userO['id'],'assigned');
					$assigned = array_diff($assigned, array($extension));
					$userman->setGlobalSettingByID($userO['id'],'assigned',$assigned);
					//ejecuta esto al final para que los hooks de otros módulos reciban la información correcta
					$userman->updateUser($userO['username'],$userO['username'],'none');

					$ret = $userman->getUserById($_REQUEST['userman|assign']);
					$assigned = $userman->getGlobalSettingByID($ret['id'],'assigned');
					if(is_array($assgined) && !in_array($extension,$assigned)) {
						$assigned[] = $extension;
						$userman->setGlobalSettingByID($ret['id'],'assigned',$assigned);
					} elseif(!is_array($assigned) || empty($assigned)) {
						$userman->setGlobalSettingByID($ret['id'],'assigned',array($extension));
					}
					//ejecuta esto al final para que los hooks de otros módulos reciban la información correcta
					$userman->updateUser($ret['username'],$ret['username'],$extension);
				} elseif(empty($userO['id'])) {
					$user = $userman->getUserByID($_REQUEST['userman|assign']);
					//ejecuta esto al final para que los hooks de otros módulos reciban la información correcta
					$ret = $userman->updateUser($user['username'],$user['username'],$extension);
					if($ret['status']) {
						$userman->setGlobalSettingByID($ret['id'],'assigned',array($extension));
					}
				}
			//Se establece en none, así que quita la extensión como predeterminada de este usuario
			//también quita la extensión de los dispositivos asignados, ya que probablemente lo hicimos
			} elseif(isset($_REQUEST['userman|assign']) && $_REQUEST['userman|assign'] == 'none') {
				$userO = $userman->getUserByDefaultExtension($extension);
				if(!empty($userO['id'])) {
					$assigned = $userman->getGlobalSettingByID($userO['id'],'assigned');
					$assigned = array_diff($assigned, array($extension));
					$userman->setGlobalSettingByID($userO['id'],'assigned',$assigned);
					//ejecuta esto al final para que los hooks de otros módulos reciban la información correcta
					$userman->updateUser($userO['username'],$userO['username'],'none');
				}
			}
		break;
		case "del":
			$userO = $userman->getUserByDefaultExtension($extension);
			if(!empty($userO['id'])) {
				$assigned = $userman->getGlobalSettingByID($userO['id'],'assigned');
				$assigned = array_diff($assigned, array($extension));
				$userman->setGlobalSettingByID($userO['id'],'assigned',$assigned);
				//ejecuta esto al final para que los hooks de otros módulos reciban la información correcta
				$userman->updateUser($userO['username'],$userO['username'],'none');
			}
		break;
	}
}
