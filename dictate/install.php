<?php
if (!defined('ISSABELPBX_IS_AUTH')) { die('No direct script access allowed'); }
//solo para traducción
if (false) {
__("Dictation");
__("Perform dictation");
__("Email completed dictation");
}

// Registra el Feature Code - Realizar dictado
$fcc = new featurecode('dictate', 'dodictate');
$fcc->setDescription('Perform dictation');
$fcc->setDefault('*34');
$fcc->update();
unset($fcc);

// Enviar el dictado por email al usuario
$fcc = new featurecode('dictate', 'senddictate');
$fcc->setDescription('Email completed dictation');
$fcc->setDefault('*35');
$fcc->update();
unset($fcc);


?>
