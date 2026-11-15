<?php
// The upgradephp polyfills (php-upgrade/upgrade.php and php-upgrade/ext/*)
// only emulated functions that are native since PHP 5.x/7.x, so they are no
// longer loaded. The gettext emulation stays as a fallback for hosts without
// the gettext extension; it defines nothing when the extension is present.
require_once(__DIR__ . '/php-upgrade/ext/gettext.php');
