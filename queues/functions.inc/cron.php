<?php

function queues_set_backup_cron() {
    global $amp_conf;

    //eliminar todos los respaldos obsoletos
    edit_crontab($amp_conf['AMPBIN'] . '/queue_reset_stats.php');

    //obtener nuestra lista de colas
    $queues_list = queues_list(true);
    $queues = array();
    foreach($queues_list as $key => $value) {
        //obtener los detalles de la cola
        $queues[$value[0]] = queues_get($value[0],false);
    }

    foreach ($queues as $qid => $q) {


        $cron_vars = array('cron_minute', 'cron_hour', 'cron_dow', 'cron_month', 'cron_dom');
        foreach ($cron_vars as $value) {
            if (isset($q[$value])) {
                $q[$value] = array($q[$value]);
            }
        }
        if (!isset($q['cron_schedule'])) {
            $q['cron_schedule'] = 'never';
        }

        $cron = array();
        $cron['command'] = $amp_conf['AMPBIN'] . '/queue_reset_stats.php --id=' . $qid;
        if (!isset($q['cron_random']) || $q['cron_random'] != 'true') {
            switch ($q['cron_schedule']) {
            case 'never':
                $cron = array();
                break;
            case 'hourly':
            case 'daily':
            case 'weekly':
            case 'monthly':
            case 'annually':
            case 'reboot':
                $cron['event']		= $q['cron_schedule'];
                break;
            case 'custom':
                // conservar 'command': edit_crontab() descarta las entradas que no lo tienen
                $cron['minute']		= isset($q['cron_minute'])	? implode(',', $q['cron_minute'])	: '*';
                $cron['dom']		= isset($q['cron_dom'])		? implode(',', $q['cron_dom'])		: '*';
                $cron['dow']		= isset($q['cron_dow'])		? implode(',', $q['cron_dow'])		: '*';
                $cron['hour']		= isset($q['cron_hour'])	? implode(',', $q['cron_hour'])		: '*';
                $cron['month']		= isset($q['cron_month'])	? implode(',', $q['cron_month'])	: '*';
                break;
            default:
                $cron = array();
                break;
            }
        } else {
            // Caída intencional (fallthrough): cada período más amplio agrega su campo sobre
            // los de los períodos más estrechos y sobre 'command'; nunca reiniciar $cron aquí.
            switch ($q['cron_schedule']) {
            case 'annually':
                $cron['month']		= rand(1, 12);
            case 'monthly':
                // 1..28 existe en todos los meses, por lo que el reinicio siempre se dispara
                $cron['dom']		= rand(1, 28);
            case 'weekly':
                if(!in_array($q['cron_schedule'], array('annually', 'monthly'))) {
                    $cron['dow']	= rand(0, 6);
                }
            case 'daily':
                $hour				= rand(0, 7) + 21;
                $cron['hour']		= $hour > 23 ? $hour - 23 : $hour;
            case 'hourly':
                $cron['minute']		= rand(0, 59);
                break;
            default:
                $cron = array();
                break;
            }
        }

        if ($cron) {
            //dbug('calling cron with ', $cron);
            edit_crontab('', $cron);
        }

    }
}



?>
