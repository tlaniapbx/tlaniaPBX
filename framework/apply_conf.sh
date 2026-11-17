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
	# include config file
	echo "Reading $AMPCONFIG"
else
	echo "Bootstrapping Configuration Settings"
fi

# Settings are read as data, never run as shell code: sourcing amportal.conf or
# executing the gen_amp_conf.php output turned passwords with & | \ ' or spaces
# into shell syntax (and backslash-escaped values). Only the settings this
# script uses are taken.
set_setting() {
	case "$1" in
		ASTETCDIR|AMPMGRUSER|AMPMGRPASS|AMPWEBADDRESS|AMPSBIN)
			printf -v "$1" '%s' "$2"
			;;
	esac
}

# amportal.conf lines KEY=VALUE, value up to ';' (as install_amp's
# install_parse_amportal_conf does), decoded as issabelpbx_engine's
# load_amportal_conf does, since amportal_generate escapes for it: a value
# inside one matching pair of quotes is taken literally; otherwise unescaped
# blanks at its end are dropped and every "\c" is read as "c" ("\\" is "\",
# "\ " a blank). A value without quotes or backslashes is unchanged.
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

# issabelpbx settings, bootstrapped from $ISSABELPBX_CONF, as NUL-separated
# KEY VALUE pairs so no value can be confused with another setting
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

# get settings from db/config file
if [ -n "$AMPCONFIG" ]; then # If told to parse out of file, go for it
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

# rewrite_conf FILE AWKPROGRAM: keep FILE.bak (the file as it was before this
# run), then rewrite FILE in place (owner and mode kept). Values reach awk only
# through ENVIRON, never through the program text, so passwords containing
# / & \ | @ : ? # spaces or quotes are written literally and cannot inject
# sed/awk code (unlike interpolating them into a sed expression).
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

# ';' starts a comment in manager.conf: Asterisk would silently truncate the
# secret (or the [user] header) there; a line break would end the line.
case "$AMPMGRUSER$AMPMGRPASS" in
	*$'\n'*|*$'\r'*|*';'*)
		echo "AMPMGRUSER/AMPMGRPASS must not contain ';' or line breaks (';' starts a comment in manager.conf); $ASTETCDIR/manager.conf not changed"
		exit 1
		;;
esac

echo "$ASTETCDIR/manager.conf user: [$AMPMGRUSER] secret: [***]"
# secret = <AMPMGRPASS>; [general] stays, every other [context] becomes [AMPMGRUSER]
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
