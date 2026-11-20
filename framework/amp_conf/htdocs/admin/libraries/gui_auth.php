<?php
// Establecer el idioma; debe establecerse aquí para la localización completa de la gui
set_language();

//pedir una contraseña si no hay ningún usuario establecido
if (!isset($_SESSION['AMP_user'])) {

    if(!isset($username)) $username='';
    if(!isset($password)) $password='';

    //|| (isset($_SESSION['AMP_user']->username) && $_SESSION['AMP_user']->username != $_SERVER['PHP_AUTH_USER'])) {
    //si no tenemos usuario/contraseña, pedirlos
    if (($username!='' && $password!='') || !count(getAmpAdminUsers())) {
        switch(strtolower($amp_conf['AUTHTYPE'])) {
            case 'database':
                $no_auth = true;
            break;
            case 'webserver':
                header('HTTP/1.0 401 Unauthorized');
            case 'none':
                break;
        }
    }

    //probar las credenciales
    switch (strtolower($amp_conf['AUTHTYPE'])) {
        case 'webserver':
            // manejador para cuando apache hace la autenticación
            $_SESSION['AMP_user'] = new ampuser($_SERVER['PHP_AUTH_USER']);
            if (!empty($_SESSION['AMP_user']->username)) {
                // usuario admin, otorgar acceso completo
                $_SESSION['AMP_user']->setAdmin();
            } else {
                unset($_SESSION['AMP_user']);
                $no_auth = true;
            }
            break;
        case 'none':
            $_SESSION['AMP_user'] = new ampuser($amp_conf['AMPDBUSER']);
            $_SESSION['AMP_user']->setAdmin();
            break;
        case 'database':
        default:
            // no ha iniciado sesión y proporcionó usuario/contraseña
	        if(is_array($password)) $password=$password[0];
            $_SESSION['AMP_user'] = new ampuser($username);
            if (!$_SESSION['AMP_user']->checkPassword(sha1($password))) {
                // falló la contraseña y también falló el respaldo del usuario admin
                unset($_SESSION['AMP_user']);
                $no_auth = true;
            } else {
                $display='index';
            }
            break;
    }
}

if (isset($_SESSION['AMP_user'])) {
    define('ISSABELPBX_IS_AUTH', 'TRUE');
}
?>
