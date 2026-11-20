<?php
// Los polyfills de upgradephp (php-upgrade/upgrade.php y php-upgrade/ext/*)
// solo emulaban funciones que son nativas desde PHP 5.x/7.x, así que ya no se
// cargan. La emulación de gettext se mantiene como respaldo para hosts sin
// la extensión gettext; no define nada cuando la extensión está presente.
require_once(__DIR__ . '/php-upgrade/ext/gettext.php');
