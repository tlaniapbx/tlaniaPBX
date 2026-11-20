#!/bin/bash

if [ -z "$ISSABELPBX_CONF" ]; then
	if [ -e "/etc/issabelpbx.conf" ]; then
		ISSABELPBX_CONF="/etc/issabelpbx.conf"
	elif [ -e "/etc/asterisk/issabelpbx.conf" ]; then
		ISSABELPBX_CONF="/etc/asterisk/issabelpbx.conf"
	else
		ISSABELPBX_CONF="/etc/issabelpbx.conf"
	fi
fi

if [ "$1" == "-h" ]
then
	echo "Usage: "
	echo "   "$0" [config]"
	echo
	echo "If config file is not specified, IssabelPBX must be installed and"
	echo "the script will bootstrap the information"
	echo
	exit
fi

if [ -n "$1" ]
then
	AMPCONFIG=$1
	if [ ! -e "$AMPCONFIG" ]
	then
		echo "Cannot find $AMPCONFIG"
		exit
	fi
	# incluir el archivo de configuración
	echo "Reading $AMPCONFIG"
else
	echo "Bootstrapping Configuration Settings"
fi

# Los ajustes se leen como datos, nunca se ejecutan como código shell: hacer source de amportal.conf
# o ejecutar la salida de gen_amp_conf.php convertía las contraseñas con & | \ ' o espacios
# en sintaxis de shell (y valores con escape de barra invertida). Solo se toman los
# ajustes que usa este script.
set_setting() {
	case "$1" in
		ASTETCDIR|AMPMGRUSER|AMPMGRPASS|AMPWEBADDRESS|AMPSBIN)
			printf -v "$1" '%s' "$2"
			;;
	esac
}

# líneas KEY=VALUE de amportal.conf, valor hasta ';' (como hace install_parse_amportal_conf de
# install_amp), decodificado como lo hace load_amportal_conf de issabelpbx_engine, ya que amportal_generate
# escapa para él: un valor dentro de un par de comillas se
# toma literalmente; de lo contrario se descartan los espacios finales sin escapar
# y cada "\c" se lee como "c" ("\\" es "\", "\ "
# un espacio). Un valor sin comillas ni barras invertidas no cambia.
amportal_conf_value() {
	local val=$1 out q
	q=${val:0:1}
	if [[ ${#val} -ge 2 && ( $q == '"' || $q == "'" ) && ${val: -1} == "$q" ]]; then
		val=${val:1:${#val}-2}
	else
		[[ $val =~ ^(.*[^[:space:]])?([[:space:]]*)$ ]]
		val=${BASH_REMATCH[1]}
		out=${BASH_REMATCH[2]}
		[[ -n $out && $val == *\\ ]] && val+=${out:0:1}
		val=${val//'\\'/$'\001'}
		val=${val//'\'/}
		val=${val//$'\001'/'\'}
	fi
	printf '%s' "$val"
}

load_amportal_conf() {
	local line re='^[[:space:]]*([A-Za-z0-9_]+)[[:space:]]*=[[:space:]]*([^;]*)'
	while IFS= read -r line || [ -n "$line" ]; do
		line=${line%$'\r'}
		if [[ $line =~ $re ]]; then
			set_setting "${BASH_REMATCH[1]}" "$(amportal_conf_value "${BASH_REMATCH[2]}")"
		fi
	done < "$1"
}

# ajustes de issabelpbx, con bootstrap desde $ISSABELPBX_CONF, como pares KEY VALUE separados
# por NUL para que ningún valor se confunda con otro ajuste
load_issabelpbx_settings() {
	local key val
	while IFS= read -r -d '' key && IFS= read -r -d '' val; do
		set_setting "$key" "$val"
	done < <(php -r '
		$bootstrap_settings["issabelpbx_auth"] = false;
		$bootstrap_settings["skip_astman"] = true;
		$restrict_mods = true;
		ob_start();
		if (!@include_once(getenv("ISSABELPBX_CONF") ? getenv("ISSABELPBX_CONF") : "/etc/issabelpbx.conf")) {
			include_once("/etc/asterisk/issabelpbx.conf");
		}
		ob_end_clean();
		foreach (array("ASTETCDIR", "AMPMGRUSER", "AMPMGRPASS", "AMPWEBADDRESS", "AMPSBIN") as $k) {
			if (isset($amp_conf[$k]) && is_scalar($amp_conf[$k])) {
				echo $k, "\0", $amp_conf[$k], "\0";
			}
		}
	')
}

# obtener los ajustes de la bd o del archivo de configuración
if [ -n "$AMPCONFIG" ]; then # Si se indica analizar desde el archivo, hacerlo
	load_amportal_conf "$AMPCONFIG"
elif [[ -e $ISSABELPBX_CONF ]]; then
	export ISSABELPBX_CONF
	load_issabelpbx_settings
else 
	echo;
	echo "IssabelPBX config file not found!";
	echo "specificy amportal.conf as argument if IssabelPBX is not yet installed";
	exit;
fi

echo "Updating configuration..."

# rewrite_conf FILE AWKPROGRAM: conservar FILE.bak (el archivo como estaba antes de esta ejecución), luego reescribir
# FILE en el lugar (se conservan propietario y modo). Los valores llegan a awk solo
# mediante ENVIRON, nunca mediante el texto del programa, de modo que las contraseñas con /
# & \ | @ : ? # espacios o comillas se escriben literalmente y
# no pueden inyectar código sed/awk (a diferencia de interpolarlas en una expresión sed).
rewrite_conf() {
	local file=$1 prog=$2 tmp
	if [ ! -f "$file" ]; then
		echo "Cannot find $file"
		return 1
	fi
	tmp=$(mktemp "$file.XXXXXX") || return 1
	if awk "$prog" "$file" > "$tmp"; then
		cp -p "$file" "$file.bak" && cat "$tmp" > "$file"
		rm -f "$tmp"
	else
		rm -f "$tmp"
		echo "Failed to update $file"
		return 1
	fi
}

# ';' inicia un comentario en manager.conf: Asterisk truncaría en silencio el secret
# (o el encabezado [user]) allí; un salto de línea terminaría la línea.
case "$AMPMGRUSER$AMPMGRPASS" in
	*$'\n'*|*$'\r'*|*';'*)
		echo "AMPMGRUSER/AMPMGRPASS must not contain ';' or line breaks (';' starts a comment in manager.conf); $ASTETCDIR/manager.conf not changed"
		exit 1
		;;
esac

echo "$ASTETCDIR/manager.conf user: [$AMPMGRUSER] secret: [***]"
# secret = <AMPMGRPASS>; [general] se queda, cada otro [context] se convierte en [AMPMGRUSER]
AMPMGRUSER="$AMPMGRUSER" AMPMGRPASS="$AMPMGRPASS" rewrite_conf "$ASTETCDIR/manager.conf" '
	match($0, /secret[ \t]*=.*$/) {
		print substr($0, 1, RSTART - 1) "secret = " ENVIRON["AMPMGRPASS"]
		next
	}
	match($0, /[ \t]*\[general\].*$/) {
		print substr($0, 1, RSTART - 1) "[general]"
		next
	}
	match($0, /\[.*\]/) {
		$0 = substr($0, 1, RSTART - 1) "[" ENVIRON["AMPMGRUSER"] "]" substr($0, RSTART + RLENGTH)
	}
	{ print }
'

if [ -e "$ASTETCDIR/vm_email.conf" ]; then
	echo "$ASTETCDIR/vm_email.inc"
	if [ "xx$AMPWEBADDRESS" = "xx" ]; then
		echo "You might need to modify /etc/asterisk/vm_email.inc manually"
	else
		echo "used web address: [$AMPWEBADDRESS] for path"
		AMPWEBADDRESS="$AMPWEBADDRESS" rewrite_conf "$ASTETCDIR/vm_email.inc" '
			match($0, /http:\/\/.*\/recordings/) {
				$0 = substr($0, 1, RSTART - 1) "http://" ENVIRON["AMPWEBADDRESS"] "/recordings" substr($0, RSTART + RLENGTH)
			}
			{ print }
		'
	fi
fi


if [ -x $AMPSBIN/amportal ]; then 
	echo "Adjusting File Permissions.."
	$AMPSBIN/amportal chown
fi

asterisk -rx'manager reload'
echo "Done"
