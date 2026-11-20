<?php
if (!defined('ISSABELPBX_IS_AUTH')) { die('No direct script access allowed'); }

// No molestarse en desinstalar los códigos de función, ahora module_uninstall lo hace

sql('DROP TABLE IF EXISTS `timegroups_groups`');
sql('DROP TABLE IF EXISTS `timegroups_detail`');
sql('DROP TABLE IF EXISTS `timeconditions`');
