#!/usr/bin/php
<?php

/*
 * Este script se ejecuta para disparar una advertencia de IssabelPBX a los usuarios que superan los
 * límites de uso del nivel Hobbyist de OpenCNAM (ver: https://www.opencnam.com para más
 * información).
 *
 * Este script está pensado para ejecutarse como script independiente desde el código del dialplan.
 */


// Inicializar el framework de IssabelPBX.
if (!@include_once(getenv('ISSABELPBX_CONF') ? getenv('ISSABELPBX_CONF') : '/etc/issabelpbx.conf')) {
    include_once('/etc/asterisk/issabelpbx.conf');
}


/*
 * Dispara una advertencia de IssabelPBX avisando al usuario que superó sus
 * límites de uso disponibles de OpenCNAM y que necesita crear una cuenta del nivel
 * Professional para seguir obteniendo la información del nombre del Caller ID.
 */
$nt = notifications::create($db);
$nt->add_warning('cidlookup', 'USAGELIMITS', __("OpenCNAM Throttle Reached!"), __("You have gone past the free OpenCNAM usage limits.<br/><br/>To continue getting caller ID name information, you need to create an OpenCNAM Professional Account.<br/><br/>You can create an OpenCNAM account at: <a href=\"https://www.opencnam.com/register\">https://www.opencnam.com/register</a>.<br/><br/>Once you have created an account, visit the CallerID Lookup Sources menu and enter your OpenCNAM Professional Tier credentials.<br/>"));

?>
