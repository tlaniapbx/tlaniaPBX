#!/usr/bin/env php
<?php
$restrict_mods                          = array('queues' => true, 'core' => true);
$bootstrap_settings['cdrdb']            = true;
$bootstrap_settings['tlaniapbx_auth']     = false;
if (!@include_once(getenv('TLANIAPBX_CONF') ? getenv('TLANIAPBX_CONF') : '/etc/tlaniapbx.conf')) {
        include_once('/etc/asterisk/tlaniapbx.conf');
}

//asegurar que el módulo queues esté disponible antes de continuar
$mod_info = module_getinfo('queues', MODULE_STATUS_ENABLED);

if (!isset($mod_info['queues'])) {
        echo __('Queues module not found or is disabled. Aborting!' . PHP_EOL);
        exit(1);
}

/**
 * OPTIONS
 * id - si tenemos un id, es el id de la cola, así que se reinician las estadísticas de la cola
 */

$getopt = (function_exists('_getopt') ? '_' : '') . 'getopt';
$vars = $getopt($short = '', $long = array('opts::','id::'));

if (isset($vars['id']) && $vars['id'] && is_numeric($vars['id'])) {

	if ($amp_conf['AMPENGINE'] == 'asterisk' && isset($astman) && $astman->connected()) {

                $cmd = 'queue reset stats ' . $vars['id'];
                $response = $astman->send_request('Command', array('Command' => $cmd));

        }

} else {
	show_opts();
}

exit();

function show_opts() {
        $e[] = 'queue_reset_stats.php';
        $e[] = '';
        $e[] = 'options:';
        $e[] = "\t" . '--id=<id number> - a valid queue number';
        $e[] = '';
        $e[] = '';
        echo implode("\n", $e);
}
