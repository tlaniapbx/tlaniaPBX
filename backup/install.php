<?php
if (!defined('TLANIAPBX_IS_AUTH')) { die('No direct script access allowed'); }

global $db, $amp_conf;

$autoincrement=(preg_match("/qlite/",$amp_conf["AMPDBENGINE"])) ? "AUTOINCREMENT":"AUTO_INCREMENT";
$sql[] = $bu_table = 'CREATE TABLE IF NOT EXISTS `backup` (
            `id` INTEGER PRIMARY KEY ' . $autoincrement . ' NOT NULL,
            `name` varchar(50) default NULL,
            `description` varchar(255) default NULL,
            `immortal` varchar(25) default NULL,
            `data` longtext default NULL
            )';

$sql[] = 'CREATE TABLE IF NOT EXISTS `backup_details` (
            `backup_id` int(11) NOT NULL,
            `key` varchar(50) default NULL,
            `index` varchar(25) default NULL,
            `value` varchar(250) default NULL
            )';

$sql[] = 'CREATE TABLE IF NOT EXISTS `backup_items` (
            `backup_id` int(11) NOT NULL,
            `type` varchar(50) default NULL,
            `path` text,
            `exclude` text
            )';

$sql[] = 'CREATE TABLE IF NOT EXISTS `backup_cache` (
            `id` varchar(50) NOT NULL UNIQUE,
            `manifest` longtext
            )';

$sql[] = 'CREATE TABLE IF NOT EXISTS `backup_servers` (
            `id` INTEGER PRIMARY KEY ' . $autoincrement . ' NOT NULL,
            `name` varchar(50) default NULL,
            `desc` varchar(255) default NULL,
            `type` varchar(50) default NULL,
            `readonly` varchar(250) default NULL,
            `immortal` varchar(25) default NULL,
            `data` longtext default NULL
            )';

$sql[] = 'CREATE TABLE IF NOT EXISTS `backup_server_details` (
            `server_id` int(11) NOT NULL,
            `key` varchar(50) default NULL,
            `value` varchar(250) default NULL
            )';

$sql[] = 'CREATE TABLE IF NOT EXISTS `backup_templates` (
            `id` INTEGER PRIMARY KEY ' . $autoincrement . ' NOT NULL,
            `name` varchar(50) default NULL,
            `desc` varchar(255) default NULL,
            `immortal` varchar(25) default NULL,
            `data` longtext default NULL
            )';

$sql[] = 'CREATE TABLE IF NOT EXISTS `backup_template_details` (
            `template_id` int(11) NOT NULL,
            `type` varchar(50) default NULL,
            `path` text,
            `exclude` text
            )';

foreach($sql as $q) {
    db_e($db->query($q), 'die_tlaniapbx', 0, __("Can not create backup tables"));
}
unset($sql);
//#5751
//#7842 Se mueve arriba para que la columna email se agregue en instalaciones nuevas antes de insertar los valores por defecto.
if (!$db->getAll('SHOW COLUMNS FROM backup WHERE FIELD = "email"')) {
    sql('ALTER TABLE backup ADD COLUMN `email` longtext default NULL');
}

if($amp_conf["AMPDBENGINE"] == "mysqli") {

    //migración a 2.7
    $migrate=$db->getAll('show tables like "Backup"');
    if($db->IsError($migrate)) {
        die_tlaniapbx(__("Can't check for Backup table")."\n".$migrate->getMessage());
    }
    if(count($migrate) > 0){//migra a la nueva estructura de backup
        $sql=$db->query('insert into backup (name, voicemail, recordings, configurations, cdr, fop, minutes, hours, days, months, weekdays, command, method, id) select * from Backup;');
        if ($db->IsError($sql)) {
            out(__('ERROR: failed to migrate from old "Backup" table to new "backup" table'));
            out(__('This error can result from a previous incomplete/failed install of'));
            out(__('this module. You should probably uninstall and reinstall this module'));
            out(__('doing so will result in a loss of all your backup settings though previous'));
            out(__('backup data will be preserved.'));
            out(__("Failure Message:")."\n".$sql->getMessage());
        } else {
            //obtiene los datos de amportal y llena la tabla con ellos
            //ftp
            if (isset($amp_conf['FTPBACKUP']) && $amp_conf['FTPBACKUP'] == strtolower('yes')) {
                $data['ftpuser']=$amp_conf['FTPUSER'];
                $data['ftppass']=$amp_conf['FTPPASSWORD'];
                $data['ftphost']=$amp_conf['FTPSERVER'];
                $data['ftpdir']=$amp_conf['FTPSUBDIR'];
            }
            //ssh
            if(isset($amp_conf['SSHBACKUP']) && $amp_conf['SSHBACKUP']==strtolower('yes')){
                $data['sshuser']=$amp_conf['SSHUSER'];
                $data['sshkey']=$amp_conf['SSHRSAKEY'];
                $data['sshhost']=$amp_conf['SSHSERVER'];
                $data['sshdir']=$amp_conf['SSHSUBDIR'];
            }
            //incluidos y excluidos
            if (isset($amp_conf['AMPPROVROOT']) && $amp_conf['AMPPROVROOT']!='') {
                $data['include']=str_replace(' ',"\n",$amp_conf['AMPPROVROOT']);
                if(isset($amp_conf['AMPPROVEXCLUDELIST']) && $amp_conf['AMPPROVEXCLUDELIST']!=''){
                    $data['exclude']=str_replace('',"\r",trim($opts['AMPPROVEXCLUDELIST']));
                }
                if(isset($amp_conf['AMPPROVEXCLUDE']) && $amp_conf['AMPPROVEXCLUDE']!=''){
                    @$data['exclude']=implode("\r",file($amp_conf['AMPPROVEXCLUDE']));
                }
            }
            if(isset($data)){
                $db_parms=$data;
                $data='';
                //no incluye valores vacíos en la consulta
                foreach(array_keys($db_parms) as $key){
                    if($db_parms[$key]!=''){
                        $data.=$key.'="'.$db->escapeSimple($db_parms[$key]).'",';
                    }
                }
                $data=substr($data,0,-1);//quita la coma final
                $sql='UPDATE backup set '.$data;
                $check = $db->query($sql);
                if($db->IsError($check)) {
                    die_tlaniapbx(__('Can not migrate Backup table'));
                }

                out(__('Backup migration completed'));
            }else{
                out(__('Nothing to migrate'));
            }
            $sql='DROP TABLE Backup';
            $check = $db->query($sql);
            if($db->IsError($check)) {
                out(__('ERROR: Failed to remove old "Backup" table. You should uninstall'));
                out(__('and then re-install this module. Settings will be lost but old'));
                out(__('backup data will be retained.'));
            }else{
                out(__('Old Backup table removed'));
            }
        }
    }
}

//migración a 2.9
$sql    = 'describe backup';
$fields    = $db->getAssoc($sql);
if (!array_key_exists('remotesshhost',$fields) && array_key_exists('command',$fields)) {
    // Esto solo debería hacer falta una vez.
    // Pero la migración original no lo hizo y no hay problema en depurar la base de datos de todos modos
    outn(__('Replacing ampbackup.pl in db..'));
    $sql=$db->query("UPDATE backup SET command = REPLACE(command,'ampbackup.pl','ampbackup.php')");
    if($db->IsError($sql)) {
        out(__('an error has occurred, update not done'));
        out($sql->getMessage());
    } else {
        out(__('ok'));
    }

    // Elimina retrieve_backup_cron_from_mysql.pl si todavía está y es un enlace
    //
    if (is_link($amp_conf['AMPBIN'].'/retrieve_backup_cron_from_mysql.pl') && readlink($amp_conf['AMPBIN'].'/retrieve_backup_cron_from_mysql.pl') == $amp_conf['AMPWEBROOT'].'/admin/modules/backup/bin/retrieve_backup_cron_from_mysql.pl') {
        outn(__("removing retrieve_backup_cron_from_mysql.pl.."));
        if (unlink($amp_conf['AMPBIN'].'/retrieve_backup_cron_from_mysql.pl')) {
            out(__("removed"));
        } else {
            out(__("failed"));
        }
    }

    //revisa los campos de backup remoto
    $sql    = 'describe backup';
    $fields    = $db->getAssoc($sql);
    if (!array_key_exists('remotesshhost',$fields)) {
        out(__('Migrating backup table...'));
        $sql = 'alter table backup add remotesshhost varchar(50) default NULL,
                add remotesshuser varchar(50) default NULL,
                add remotesshkey varchar(150) default NULL,
                add remoterestore varchar(5) default NULL';
        $q = $db->query($sql);
        if ($db->IsError($q)) {
            out(__('WARNING: backup table not migrated'));
        } else {
            out(__('Successfully migrated backup table!'));
        }
    }

    //revisa el campo overwritebackup
    $sql='describe backup';
    $fields=$db->getAssoc($sql);
    if(!array_key_exists('overwritebackup',$fields)){
        out(__('Migrating backup table...'));
        $sql='alter table backup add overwritebackup varchar(5) default NULL';
        $q=$db->query($sql);
        if($db->IsError($q)){
            out(__('WARNING: backup table not migrated'));
        } else {
            out(__('Successfully migrated backup table!'));
        }
    }

    if (!is_dir($amp_conf['ASTVARLIBDIR'].'/backups')) {
        outn(__('Creating backups directory..'));
        if (mkdir($amp_conf['ASTVARLIBDIR'].'/backups')) {
            out(__('ok'));
        } else {
            out(__('failed'));
            out(sprintf(__('WARNING: failed to create backup directory: %s'),$amp_conf['ASTVARLIBDIR'].'/backups'));
        }
    }

}

//migración a 2.10

//migra los backups anteriores a 2.10
if ($db->getOne('SELECT COUNT(*) FROM backup_templates') < 1) {
    // Directorio TFTP de la plantilla "Full Backup": dir.tftp_root de la capa de plataforma de Tlania
    if (!class_exists('TlaniaPlatform', false)) {
        require_once '/usr/share/tlania/libs/TlaniaPlatform.class.php';
    }
    // No sé cuál de estos hace falta, pero incluir functions.inc.php no funcionará al actualizar desde versiones anteriores, ya que la versión antigua
    // ya estará allí.
    $dir = dirname(__FILE__);
    require_once($dir . '/functions.inc/class.backup.php');
    require_once($dir . '/functions.inc/backup.php');
    require_once($dir . '/functions.inc/servers.php');
    require_once($dir . '/functions.inc/templates.php');
    require_once($dir . '/functions.inc/restore.php');

    //crea los servidores por defecto
    $server['legacy'] = array(
                    'id'        => '',
                    'name'        => 'Legacy Backup',
                    'desc'        => __('Location of backups pre 2.10'),
                    'immortal'    => '',
                    'type'        => 'local',
                    'path'        => '__ASTVARLIBDIR__/backups',
    );

    $server['local'] = array(
                    'id'        => '',
                    'name'        => 'Local Storage',
                    'desc'        => __('Storage location for backups'),
                    'immortal'    => 'true',
                    'type'        => 'local',
                    'path'        => '__ASTSPOOLDIR__/backup',
    );

    $server['mysql'] = array(
                    'id'        => '',
                    'name'        => 'Config server',
                    'desc'        => __('PBX config server, generally a local database server'),
                    'immortal'    => 'true',
                    'type'        => 'mysql',
                    'host'        => '__AMPDBHOST__',
                    'port'        => 3306,
                    'user'        => '__AMPDBUSER__',
                    'password'    => '__AMPDBPASS__',
                    'dbname'    => '__AMPDBNAME__',
    );

    $server['cdr'] = array(
                    'id'        => '',
                    'name'        => 'CDR server',
                    'desc'        => __('CDR server, generally a local database server'),
                    'immortal'    => 'true',
                    'type'        => 'mysql',
                    'host'        => '__CDRDBHOST__',
                    'port'        => '__CDRDBPORT__',
                    'user'        => '__CDRDBUSER__',
                    'password'    => '__CDRDBPASS__',
                    'dbname'    => '__CDRDBNAME__',
    );

    foreach ($server as $not_this => $t) {
        $server[$not_this] = backup_put_server($t);
    }
    sql('UPDATE backup_servers SET readonly = \'a:1:{i:0;s:1:"*";}\'');
    sql('UPDATE backup_servers SET immortal = "true"');
    $createdby = serialize(array('created_by' => 'install.php'));
    sql('UPDATE backup_servers SET data = \'' . $createdby . '\'');

    out(__('added default backup servers'));

    //crea las plantillas por defecto
    $temp['basic'] = array(
                    'id'        => '',
                    'name'        => 'Config Backup',
                    'desc'        => __('Configurations only'),
                    'immortal'    => 'true',
                    'type'        => array(
                                    'mysql',
                                    'astdb'
                    ),
                    'path'        => array(
                                    'server-' . $server['mysql'],
                                    ''
                    ),
                    'exclude'    => array(
                                    '',
                                    ''
                    )
    );
    $temp['full']                = $temp['basic'];
    $temp['full']['name']        = 'Full Backup';
    $temp['full']['desc']        = __('A full backup of core settings and web files, doesn\'t include system sounds or recordings.');

    $temp['full']['type'][]        = 'mysql';
    $temp['full']['path'][]        = 'server-' . $server['cdr'];
    $temp['full']['exclude'][]    = '';

    $temp['full']['type'][]        = 'mysql';
    $temp['full']['path'][]        = 'server-' . $server['mysql'];
    $temp['full']['exclude'][]    = '';

    $temp['full']['type'][]        = 'astdb';
    $temp['full']['path'][]        = '';
    $temp['full']['exclude'][]    = '';

    $temp['full']['type'][]        = 'dir';
    $temp['full']['path'][]        = '__ASTETCDIR__';
    $temp['full']['exclude'][]    = '';

    $temp['full']['type'][]        = 'dir';
    $temp['full']['path'][]        = '__AMPWEBROOT__';
    $temp['full']['exclude'][]    = '';

    $temp['full']['type'][]        = 'dir';
    $temp['full']['path'][]        = '__AMPBIN__';
    $temp['full']['exclude'][]    = array(
                                    '__ASTDATADIR__/moh',
                                    '__ASTDATADIR__/sounds'
                                    );

    $temp['full']['type'][]        = 'dir';
    $temp['full']['path'][]        = '/etc/dahdi';
    $temp['full']['exclude'][]    = '';

    $temp['full']['type'][]        = 'dir';
    $temp['full']['path'][]        = TlaniaPlatform::get('dir.tftp_root');
    $temp['full']['exclude'][]    = '';


    $temp['cdr'] = array(
                    'id'        => '',
                    'name'        => 'CDR\'s',
                    'desc'        =>    __('Call Detail Records'),
                    'immortal'    => 'true',
                    'type'        => array(
                                    'mysql',
                    ),
                    'path'        => array(
                                    'server-' . $server['cdr'],
                    ),
                    'exclude'    => array(
                                    '',
                    )
    );

    $temp['voicemail'] = array(
                    'id'        => '',
                    'name'        => 'Voice Mail',
                    'desc'        => __('Voice Mail Storage'),
                    'immortal'    => 'true',
                    'type'        => array(
                                    'dir',
                    ),
                    'path'        => array(
                                    '__ASTSPOOLDIR__/voicemail',
                    ),
                    'exclude'    => array(
                                    '',
                    )
    );

    $temp['recordings'] = array(
                    'id'        => '',
                    'name'        => 'System Audio',
                    'desc'        => __('All system audio - including IVR prompts and Music On Hold.'
                                    . ' DOES NOT BACKUP VOICEMAIL'),
                    'immortal'    => 'true',
                    'type'        => array(
                                    'dir',
                                    'dir'
                    ),
                    'path'        => array(
                                    '__ASTDATADIR__/moh',
                                    '__ASTDATADIR__/sounds/custom',
                    ),
                    'exclude'    => array(
                                    '',
                                    ''
                    )
    );

    $temp['safe_backup'] = array(
                    'id'        => '',
                    'name'        => 'Exclude Backup Settings',
                    'desc'        =>    __('Exclude Backup\'s settings so that they dont get restored, usefull for a remote restore'),
                    'immortal'    => 'true',
                    'type'        => array(
                                    'mysql',
                    ),
                    'path'        => array(
                                    'server-' . $server['mysql'],
                    ),
                    'exclude'    => array(
                                    "backup\n"
                                    . "backup_cache\n"
                                    . "backup_details\n"
                                    . "backup_items\n"
                                    . "backup_server_details\n"
                                    . "backup_servers\n"
                                    . "backup_template_details\n"
                                    . "backup_templates\n"
                    )
    );

    foreach ($temp as $that => $t) {
        $temp[$that] = backup_put_template($t);
    }

    //bloquea todo esto para que sean de solo lectura
    sql('UPDATE backup_templates SET immortal = "true"');
    $createdby = serialize(array('created_by' => 'install.php'));
    sql('UPDATE backup_templates SET data = \'' . $createdby . '\'');
    out(__('added default backup templates'));


    $sql    = 'describe backup';
    $fields    = $db->getAssoc($sql);
    db_e($fields);
    if (array_key_exists('command', $fields)) {
        //migra la tabla backup
        $sql = 'SELECT * FROM backup';
        $backup = $db->getAll($sql, DB_FETCHMODE_ASSOC);
        sql('RENAME TABLE backup TO backup_old', 'query');
        sql($bu_table);



        //si actualmente hay backups, los migra
        if (count($backup)) {
            foreach ($backup as $b) {
                out('migrating backup ' . $b['name']);
                //prepara los valores antiguos
                $b['minutes']                = trim($b['minutes'], ':');
                $b['days']                    = trim($b['days'], ':');
                $b['weekdays']                = trim($b['weekdays'], ':');
                $b['hours']                    = trim($b['hours'], ':');
                $b['months']                = trim($b['months'], ':');

                //prepara el arreglo para la inserción
                $new['name']                = __('MIGRATED') . ' ' . $b['name'];
                $new['id']                    = '';
                $new['desc']                = __('migrated backup') . ' ' . $b['name'];

                if (substr($b['command'], 0, 9) == '0 0 0 0 0') {//antes "now"
                    $new['cron_schedule']    = 'never';
                } else {
                    $new['cron_schedule']    = 'custom';
                    $new['cron_minute']        = explode('::', $b['minutes']);
                    $new['cron_dom']        = explode('::', $b['days']);
                    $new['cron_dow']        = explode('::', $b['weekdays']);
                    $new['cron_hour']        = explode('::', $b['hours']);
                    $new['cron_month']        = explode('::', $b['months']);
                }

                //incluir elementos
                foreach ($b as $k => $v) {
                    if (!isset($v) || $v != 'yes') {
                        continue;
                    }
                    switch ($k) {
                        case 'voicemail':
                            $new['type'][]        = 'dir';
                            $new['path'][]        = '__ASTSPOOLDIR__/voicemail';
                            $new['exclude'][]    = '';
                            break;
                        case 'recordings':
                            $new['type'][]        = 'dir';
                            $new['path'][]        = '__ASTDATADIR__/moh';
                            $new['exclude'][]    = '';

                            $new['type'][]        = 'dir';
                            $new['path'][]        = '__ASTDATADIR__/sounds/custom';
                            $new['exclude'][]    = '';
                            break;
                        case 'configurations':
                            $new['type'][]        = 'mysql';
                            $new['path'][]        = 'server-' . $server['mysql'];
                            $new['exclude'][]    = '';

                            $new['type'][]        = 'astdb';
                            $new['path'][]        = '';
                            $new['exclude'][]    = '';

                            $new['type'][]        = 'dir';
                            $new['path'][]        = '__ASTETCDIR__';
                            $new['exclude'][]    = '';
                            break;
                        case 'cdr':
                            $new['type'][]        = 'mysql';
                            $new['path'][]        = 'server-' . $server['cdr'];
                            if ($b['overwritebackup'] == 'yes') {
                                $new['exclude'][]    = "backup\n"
                                                    . "backup_cache\n"
                                                    . "backup_details\n"
                                                    . "backup_items\n"
                                                    . "backup_server_details\n"
                                                    . "backup_servers\n"
                                                    . "backup_template_details\n"
                                                    . "backup_templates\n";
                            } else {
                                $new['exclude'][]    = '';
                            }

                            break;
                        case 'fop':
                            $new['type'][]        = 'dir';
                            $new['path'][]        = '__AMPWEBROOT__/panel';
                            $new['exclude'][]    = '';
                            break;
                        case 'admin':
                            $new['type'][]        = 'dir';
                            $new['path'][]        = '__AMPWEBROOT__/admin';
                            $new['exclude'][]    = '';
                            break;
                    }

                }

                //incluir/excluir
                $includes = explode("\n", $b['include']);
                foreach ($includes as $include) {
                    $new['type'][]            = 'dir';
                    $new['path'][]            = $include;
                    $new['exclude'][]        = $b['exclude'];
                }

                //almacenamiento
                //siempre asume local
                $new['storage_servers'][]    = $server['local'];
                $new['bu_server']             = 0;//no es remoto. Se restablecerá más tarde si hace falta

                //servidor ftp
                if ($b['ftpuser'] && $b['ftppass'] && $b['ftphost']) {
                    $s = array(
                                'id'        => '',
                                'name'        => 'Migrated FTP server',
                                'desc'        => __('Migrated FTP server for backup ') . $b['name'],
                                'type'        => 'ftp',
                                'host'        => $b['ftphost'],
                                'port'        => 21,
                                'user'        => $b['ftpuser'],
                                'password'    => $b['ftppass'],
                                'path'        => $b['ftpdir'],
                    );
                    $new['storage_servers'][] = backup_put_server($s);
                }

                //servidor ssh
                if ($b['sshkey'] && $b['sshhost'] ) {
                    $s = array(
                                'id'        => '',
                                'name'        => 'Migrated SSH server',
                                'desc'        => __('Migrated SSH server for backup ') . $b['name'],
                                'type'        => 'ssh',
                                'host'        => $b['sshhost'],
                                'port'        => 22,
                                'user'        => $b['sshuser'],
                                'key'        => $b['sshkey'],
                                'path'        => $b['sshdir'],
                    );
                    $new['storage_servers'][] = backup_put_server($s);
                }

                //servidor de email
                if ($b['sshkey'] && $b['sshhost'] ) {
                    $s = array(
                                'id'        => '',
                                'name'        => 'Migrated EMAIL server',
                                'desc'        => __('Migrated EMAIL server for backup ') . $b['name'],
                                'type'        => 'email',
                                'addr'        => $b['emailaddr'],
                                'maxsize'    => string2bytes($b['emailmaxsize'], $b['emailmaxtype'])
                    );
                    $new['storage_servers'][]= backup_put_server($s);
                }

                //servidor ssh remoto
                if ($b['remoterestore']) {
                    $s = array(
                                'id'        => '',
                                'name'        => 'Migrated SSH server',
                                'desc'        => __('Migrated remote SSH server for backup ')
                                                . $b['name'],
                                'type'        => 'ssh',
                                'host'        => $b['remotesshhost'],
                                'port'        => 22,
                                'user'        => $b['remotesshuser'],
                                'key'        => $b['remotesshkey'],
                                'path'        => '',
                    );
                    $s = backup_put_server($s);
                    $new['storage_servers'][] = $s;
                    $new['bu_server'] = $s;
                }

                //inserta el backup
                backup_put_backup($new);
                unset($new);
            }

            //elimina la tabla temporal de backup
            sql('DROP TABLE backup_old');
        }

    } else {//no hay elementos que migrar, solo instala un backup por defecto

        //elimina la ubicación legacy de backups
        backup_del_server($server['legacy']);

        //agrega un backup por defecto
        $new['id']                    = '';
        $new['name']                  = 'Default backup';
        $new['desc']                  = __('Default backup; automatically installed');
        $new['cron_schedule']         = 'monthly';
        $new['type'][]                = 'mysql';
        $new['path'][]                = 'server-' . $server['mysql'];
        $new['exclude'][]             = '';
        $new['type'][]                = 'astdb';
        $new['path'][]                = '';
        $new['email']                 = '';
        $new['exclude'][]             = '';
        $new['storage_servers'][]     = $server['local'];
        $new['bu_server']             = 0;
        $new['delete_amount']         = 12;

        //inserta el backup
        backup_put_backup($new);
        $createdby = serialize(array('created_by' => 'install.php'));
        sql('UPDATE backup SET data = \'' . $createdby . '\'');
        unset($new);
    }

}


if(!preg_match("/qlite/",$amp_conf["AMPDBENGINE"]))  {
//agrega los campos de datos si no existen
//2.10 beta
if (!array_key_exists('data', $db->getAssoc('describe backup'))) {
    sql('ALTER TABLE backup ADD COLUMN `data` longtext default NULL');
}

if (!array_key_exists('data', $db->getAssoc('describe backup_servers'))) {
    sql('ALTER TABLE backup_servers ADD COLUMN `data` longtext default NULL');
}

if (!array_key_exists('data', $db->getAssoc('describe backup_templates'))) {
    sql('ALTER TABLE backup_templates ADD COLUMN `data` longtext default NULL');
}
}

//corrección para schmooze#1388: las exclusiones de __AMPBIN__ se estaban estableciendo como null
$ex = $db->getOne('SELECT exclude FROM backup_template_details '
    . 'WHERE template_id = 2 AND path =  "__AMPBIN__"');
db_e($ex);

if ($ex = 'N;') {
    $value = serialize(array(
            '__ASTDATADIR__/moh',
            '__ASTDATADIR__/sounds'
    ));
    $sql = 'UPDATE backup_template_details SET exclude = ? '
        . 'WHERE template_id = 2 AND path = "__AMPBIN__"';
    $res = $db->query($sql, array($value));
    db_e($res);
}

//corrección para #6083
$full_tlaniapbx_conf = $db->getOne('select path FROM backup_template_details '
            . 'WHERE template_id = 2 AND path = "/etc/tlaniapbx.conf"');

if ($full_tlaniapbx_conf) {
    sql('DELETE FROM backup_template_details WHERE type = "file" and path = "/etc/tlaniapbx.conf" and template_id = 2');
}

$tlaniapbx_conf =& tlaniapbx_conf::create();

// AMPBACKUPEMAILFROM
//
$set['value'] = '';
$set['defaultval'] =& $set['value'];
$set['readonly'] = 0;
$set['hidden'] = 0;
$set['level'] = 0;
$set['module'] = 'backup';
$set['category'] = 'Backup Module';
$set['emptyok'] = 1;
$set['name'] = 'Email "From:" Address';
$set['description'] = 'The From: field for emails when using the backup email feature.';
$set['type'] = CONF_TYPE_TEXT;
$tlaniapbx_conf->define_conf_setting('AMPBACKUPEMAILFROM',$set,true);
//TODO: delete sudo option
