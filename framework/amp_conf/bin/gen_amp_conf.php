#!/usr/bin/php -q
<?php
	// Runs as root or as the asterisk user (AMPASTERISKUSER, default
	// asterisk): amportal runs it as that user because the PHP it includes
	// (/etc/issabelpbx.conf, AMPWEBROOT/admin/bootstrap.php) is writable by
	// it. This is not a security boundary (reading issabelpbx.conf is); it
	// keeps other users from running it by mistake.
	$current_uid = posix_geteuid();
	$asterisk_name = getenv('AMPASTERISKUSER');
	if (!is_string($asterisk_name) || $asterisk_name === '') {
		$asterisk_name = 'asterisk';
	}
	$asterisk_user = posix_getpwnam($asterisk_name);
	if ($current_uid !== 0 && ($asterisk_user === false || $asterisk_user['uid'] !== $current_uid)) {
		fwrite(STDERR, "Forbidden - must be run as root or as the asterisk user ($asterisk_name)\n");
		exit(1);
	}
  // Generate the list of variables as shell code for the caller to load with
  // load_amp_conf_settings (amportal, issabelpbx_engine):
  //  - one `export NAME=value` line per setting, then the end marker line;
  //    the caller runs nothing unless the output has exactly this shape, so a
  //    PHP notice or other text on stdout is never evaluated as shell code;
  //  - values are trimmed and single-quoted (escapeshellarg), so spaces,
  //    quotes, $, `, ; or & are kept literally and never run as code; a line
  //    break inside a value is written as $'\n' to keep one line per setting.
  $bootstrap_settings['issabelpbx_auth'] = false;
  $bootstrap_settings['skip_astman'] = true;//no need for astman here
  $restrict_mods = true;//no need for modules here
  if (!@include_once(getenv("ISSABELPBX_CONF") ? getenv("ISSABELPBX_CONF") : "/etc/issabelpbx.conf")) {
    include_once("/etc/asterisk/issabelpbx.conf");
  }
  if (!isset($amp_conf) || !is_array($amp_conf)) {
    fwrite(STDERR, "IssabelPBX settings (\$amp_conf) could not be loaded\n");
    exit(1);
  }
  foreach($amp_conf as $key => $val) {
    $key = trim($key);
    if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $key)) {
      continue; // not a valid shell variable name
    }
    if (preg_match('/^(PATH|IFS|ENV|BASH_ENV|BASHOPTS|SHELLOPTS|BASH_XTRACEFD|BASH_LOADABLES_PATH|POSIXLY_CORRECT|CDPATH|GLOBIGNORE|PS4|PROMPT_COMMAND|HOME|SHELL|TMPDIR|PYTHONPATH|PYTHONSTARTUP|PERL5LIB|PERL5OPT|NODE_OPTIONS|PHPRC|PHP_INI_SCAN_DIR|GCONV_PATH|OPENSSL_CONF|PYTHONHOME|PERL5DB|RUBYOPT|NODE_PATH|FUNCNEST|BASH_COMPAT|BASH_ARGV0|EXECIGNORE|TMOUT|HISTFILE|LD_.*|BASH_FUNC_.*)$/i', $key)) {
      continue; // would change how the root shell that loads this output runs
    }
    if (is_bool($val)) {
      echo "export " . $key . "=" . ($val?"TRUE":"FALSE") ."\n";
    } elseif (is_scalar($val) || $val === null) {
      $val = trim((string)$val);
      if (strpos($val, "\0") !== false) {
        continue; // cannot be passed to a shell (escapeshellarg rejects it)
      }
      echo "export " . $key . "=" . str_replace("\n", "'\$'\\n''", escapeshellarg($val)) ."\n";
    }
  }
  echo "# gen_amp_conf.php: end of settings\n";
