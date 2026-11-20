#!/usr/bin/php -q
<?php
	// Se ejecuta como root o como el usuario asterisk (AMPASTERISKUSER,
	// por defecto asterisk): amportal lo ejecuta con ese usuario porque el
	// PHP que incluye (/etc/issabelpbx.conf, AMPWEBROOT/admin/bootstrap.php) es escribible por él. Esto no
	// es un límite de seguridad (leer issabelpbx.conf sí lo es); evita
	// que otros usuarios lo ejecuten por error.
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
  // Genera la lista de variables como código shell para que
  // el llamador la cargue con load_amp_conf_settings (amportal, issabelpbx_engine):
  //  - una línea `export NAME=value` por ajuste y luego la línea de marca de fin;
  //    el llamador no ejecuta nada a menos que la salida tenga exactamente esta forma, así que
  //    un aviso de PHP u otro texto en stdout nunca se evalúa como código shell;
  //  - los valores se recortan y se entrecomillan con comillas simples (escapeshellarg), de modo que espacios,
  //    comillas, $, `, ; o & se conservan literalmente y nunca se ejecutan como código; un
  //    salto de línea dentro de un valor se escribe como $'\n' para mantener una línea por ajuste.
  $bootstrap_settings['issabelpbx_auth'] = false;
  $bootstrap_settings['skip_astman'] = true;//no se necesita astman aquí
  $restrict_mods = true;//no se necesitan módulos aquí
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
      continue; // no es un nombre de variable de shell válido
    }
    if (preg_match('/^(PATH|IFS|ENV|BASH_ENV|BASHOPTS|SHELLOPTS|BASH_XTRACEFD|BASH_LOADABLES_PATH|POSIXLY_CORRECT|CDPATH|GLOBIGNORE|PS4|PROMPT_COMMAND|HOME|SHELL|TMPDIR|PYTHONPATH|PYTHONSTARTUP|PERL5LIB|PERL5OPT|NODE_OPTIONS|PHPRC|PHP_INI_SCAN_DIR|GCONV_PATH|OPENSSL_CONF|PYTHONHOME|PERL5DB|RUBYOPT|NODE_PATH|FUNCNEST|BASH_COMPAT|BASH_ARGV0|EXECIGNORE|TMOUT|HISTFILE|LD_.*|BASH_FUNC_.*)$/i', $key)) {
      continue; // cambiaría cómo se ejecuta el shell root que carga esta salida
    }
    if (is_bool($val)) {
      echo "export " . $key . "=" . ($val?"TRUE":"FALSE") ."\n";
    } elseif (is_scalar($val) || $val === null) {
      $val = trim((string)$val);
      if (strpos($val, "\0") !== false) {
        continue; // no se puede pasar a un shell (escapeshellarg lo rechaza)
      }
      echo "export " . $key . "=" . str_replace("\n", "'\$'\\n''", escapeshellarg($val)) ."\n";
    }
  }
  echo "# gen_amp_conf.php: end of settings\n";
