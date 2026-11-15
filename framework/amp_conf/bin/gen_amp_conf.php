#!/usr/bin/php -q
<?php
	$current_user = posix_getpwuid(posix_geteuid());
	if ($current_user['uid'] !== 0) {
		die('Forbidden - must be root');
	}
  // Generate the list of variables as shell code for the caller to eval:
  //   eval "$(gen_amp_conf.php)"
  // Every value is single-quoted (escapeshellarg), so spaces, quotes, $, `,
  // ;, & or line breaks in a value are kept literally and never run as code.
  $bootstrap_settings['issabelpbx_auth'] = false;
  $bootstrap_settings['skip_astman'] = true;//no need for astman here
  $restrict_mods = true;//no need for modules here
  if (!@include_once(getenv("ISSABELPBX_CONF") ? getenv("ISSABELPBX_CONF") : "/etc/issabelpbx.conf")) {
    include_once("/etc/asterisk/issabelpbx.conf");
  }
  foreach($amp_conf as $key => $val) {
    $key = trim($key);
    if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $key)) {
      continue; // not a valid shell variable name
    }
    if (is_bool($val)) {
      echo "export " . $key . "=" . ($val?"TRUE":"FALSE") ."\n";
    } elseif (is_scalar($val) || $val === null) {
      echo "export " . $key . "=" . escapeshellarg((string)$val) ."\n";
    }
  }
