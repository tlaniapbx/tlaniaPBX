#!/usr/bin/env bash
# Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
#
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-3.0-or-later
#
# Prueba determinista de la frontera root/asterisk en la instalación y en
# chown_asterisk de tlaniapbx_engine:
#  - install_amp (root, %post del RPM) ejecuta module_admin, tlaniapbx_setting,
#    retrieve_conf y touch solo mediante install_run_as_user (setsid -w
#    runuser), ejecuta el motor de /usr/libexec propiedad de root en lugar de
#    AMPSBIN/amportal, y carga sus clases desde el árbol fuente;
#  - setPerms de module_admin ejecuta el motor de /usr/libexec, solo como root;
#  - chown_asterisk solo cambia rutas cuya ruta real está dentro de los
#    directorios de TlaniaPBX, rechaza nombres de propietario que no son nombres, y
#    remove_dangling_links ejecuta find -L como el usuario asterisk.
#  - el directorio de sesiones PHP permitido es dir.php_sessions de la capa de plataforma
#    y la comprobación de SELinux de install_amp rechaza solo "Enforcing"
#    y dice "OK" en un sistema sin las herramientas de SELinux (Debian 13).
# La capa de plataforma viene del checkout hermano ../tlania-config_helpers; la prueba
# falla si no está.
# chown_asterisk se ejecuta contra comandos simulados chown/chmod/find/readlink/php
# que registran su argv (nada en el host cambia).
#
# Uso: bash framework/tests/install_privilege_test.sh
# Imprime una línea PASS/FAIL por cada aserción; termina con código 1 si alguna aserción falla.

here=$(cd "$(dirname "$0")" && pwd)
engine="$here/../amp_conf/bin/tlaniapbx_engine"
installamp="$here/../install_amp"
lib="$here/../libtlaniapbx.install.php"
module_admin="$here/../amp_conf/bin/module_admin"
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
layer=$(cd "$here/../../.." && pwd)/tlania-config_helpers
PSH=$layer/platform/platform.sh
DATA=$layer/platform/platform.d/debian13.conf
for f in "$PSH" "$DATA"; do
	if [ ! -f "$f" ]; then
		echo "FAIL: platform layer file $f is missing: clone tlania-config_helpers next to tlaniaPBX"
		exit 1
	fi
done
export TLANIA_PLATFORM_FILE=$DATA

failures=0
check() { # name, condition result (0 = ok), detail
	if [ "$2" -eq 0 ]; then
		echo "PASS: $1"
	else
		echo "FAIL: $1"
		[ -n "$3" ] && echo "  $3"
		failures=$((failures + 1))
	fi
}

extract() { # script, function name
	sed -n "/^$2() {\$/,/^}\$/p" "$1"
}

# Código PHP de install_amp sin líneas que sean solo comentarios
code=$(grep -vE '^[[:space:]]*(//|\*|/\*)' "$installamp")

# --- install_amp: herramientas de AMPBIN solo como el usuario asterisk ---------------------
bad=$(printf '%s\n' "$code" | grep -E '(exec|system|passthru)\(' | grep -E 'module_admin|tlaniapbx_setting|retrieve_conf')
# el subcomando "admin tlaniapbx_setting" del motor libexec cambia de privilegios por sí mismo
bad=$(printf '%s\n' "$bad" | grep -v 'ipbx_libexec."/tlaniapbx_engine")." admin tlaniapbx_setting' | sed '/^$/d')
[ -z "$bad" ]
check "install_amp: no exec/system/passthru of module_admin, tlaniapbx_setting or retrieve_conf as root" $? "$bad"
for tool in module_admin tlaniapbx_setting retrieve_conf; do
	# install_step = install_run_as_user más la comprobación del estado de salida
	# (tlaniapbx_setting AMPMGRPASS: install_set_manager_password, el
	# install_step_stdin de la biblioteca con la contraseña por stdin)
	printf '%s\n' "$code" | grep -qE "install_(run_as_user|step)\(.*AMPBIN.*/$tool|install_set_manager_password\(.*AMPBIN"
	check "install_amp: $tool runs through install_run_as_user/install_step" $?
done
n=$(printf '%s\n' "$code" | grep -cE "install_(run_as_user|step)\(array\(\\\$amp_conf\['AMPBIN'\]\.\"/module_admin\"")
[ "$n" -eq 5 ]
check "install_amp: all 5 module_admin calls (install, checkdepends, -f install x2, -f enable) drop" $? "found $n"
! printf '%s\n' "$code" | grep -qE 'sudo -u \$(runas_uid|asteriskuser)'
check "install_amp: no sudo -u string commands with settings in them" $?
! printf '%s\n' "$code" | grep -qE 'AMPSBIN"\]\."/amportal (chown|a r)'
check "install_amp: never runs AMPSBIN/amportal (path from amportal.conf) as root" $?
n=$(printf '%s\n' "$code" | grep -c 'install_engine_chown();')
[ "$n" -ge 4 ]
check "install_amp: ownership fixed by the libexec engine (install_engine_chown)" $? "found $n"
printf '%s\n' "$code" | grep -qE "exec\(escapeshellarg\(IPBX_LIBEXEC\.'/tlaniapbx_engine'\)\.' chown 2>&1'"
check "install_amp: install_engine_chown runs IPBX_LIBEXEC/tlaniapbx_engine chown" $?
grep -qF 'define("IPBX_LIBEXEC",  "/usr/libexec/tlaniapbx");' "$installamp"
check "install_amp: IPBX_LIBEXEC is the fixed /usr/libexec/tlaniapbx" $?
! printf '%s\n' "$code" | grep -qE 'exec\("chmod 755 '
check "install_amp: no shell chmod with AMPBIN/AMPSBIN paths" $?
printf '%s\n' "$code" | grep -qF "install_run_as_user(array('touch', '--', \$target)"
check "install_amp: missing #include files touched as the asterisk user, target as an argument" $?
# install_modules: module_admin install se ejecuta después de la copia y del chown
im=$(sed -n '/^function install_modules() {$/,/^}$/p' "$installamp")
c=$(printf '%s\n' "$im" | grep -n 'recursive_copy(' | head -1 | cut -d: -f1)
o=$(printf '%s\n' "$im" | grep -n 'install_engine_chown();' | head -1 | cut -d: -f1)
i=$(printf '%s\n' "$im" | grep -n '"/module_admin", .install.' | head -1 | cut -d: -f1)
[ -n "$c" ] && [ -n "$o" ] && [ -n "$i" ] && [ "$c" -lt "$o" ] && [ "$o" -lt "$i" ]
check "install_modules: copy (as asterisk), engine chown, then module_admin install as asterisk" $? "copy=$c chown=$o install=$i"
! printf '%s\n' "$im" | grep -qE '(^|[^a-z_])(chown|chgrp)\('
check "install_modules: root does not chown the module directory (created as asterisk)" $?

# --- libtlaniapbx.install.php: clases desde el árbol fuente -----------------
libcode=$(grep -vE '^[[:space:]]*(//|\*|/\*)' "$lib")
! printf '%s\n' "$libcode" | grep -qE "(include|require)(_once)? ?\(\\\$amp_conf\[.AMPWEBROOT.\]"
check "lib: install never includes PHP from AMPWEBROOT" $?
printf '%s\n' "$libcode" | grep -qF "include_once (__DIR__.'/amp_conf/htdocs/admin/libraries/tlaniapbx_conf.class.php');"
check "lib: tlaniapbx_conf.class.php from the root-owned source tree" $?

# --- install_as_user_command -------------------------------------------------
if command -v php >/dev/null 2>&1; then
	got=$(php -r 'function out($t) {} require $argv[1]; echo install_as_user_command("asterisk", array("/var/lib/asterisk/bin/module_admin", "install", "a b;id"));' "$lib")
	want="setsid -w runuser -u 'asterisk' -- '/var/lib/asterisk/bin/module_admin' 'install' 'a b;id'"
	[ "$got" = "$want" ]
	check "lib: install_as_user_command = setsid -w runuser -u user -- quoted argv" $? "got:  $got
  want: $want"
	# el comando ejecuta realmente el argv literalmente (sh lo vuelve a analizar)
	cmd=$(php -r 'function out($t) {} require $argv[1]; echo install_as_user_command("asterisk", array("printf", "[%s]", "a b;id", "x'"'"'y", "\$HOME"));' "$lib")
	cmd=${cmd#'setsid -w runuser -u '\''asterisk'\'' -- '}
	got=$(sh -c "$cmd")
	[ "$got" = "[a b;id][x'y][\$HOME]" ]
	check "lib: install_as_user_command arguments reach the command literally" $? "got: $got"
	for bad in root\;id '-r' 'a b' ''; do
		got=$(php -r 'function out($t) {} require $argv[1]; var_export(install_as_user_command($argv[2], array("/bin/true")));' "$lib" "$bad")
		[ "$got" = false ]
		check "lib: install_as_user_command refuses user '$bad'" $? "got: $got"
	done
	got=$(php -r 'function out($t) { echo "out: $t\n"; } require $argv[1]; $runas_uid = "root"; echo "rc=".install_run_as_user(array("/bin/echo", "RAN"));' "$lib")
	[[ $got == *"rc=126"* && $got != *RAN* ]]
	check "lib: install_run_as_user refuses uid 0, runs nothing (126)" $? "got: $got"
else
	echo "SKIP: php not available for install_as_user_command"
fi

# --- setPerms de module_admin ---------------------------------------------------
sp=$(sed -n '/^function setPerms() {$/,/^}$/p' "$module_admin" | grep -vE '^[[:space:]]*//')
printf '%s\n' "$sp" | grep -qF "system('/usr/libexec/tlaniapbx/tlaniapbx_engine chown');" &&
	! printf '%s\n' "$sp" | grep -q 'AMPBIN' &&
	printf '%s\n' "$sp" | grep -qF 'if (posix_geteuid() === 0) {'
check "module_admin: setPerms runs the /usr/libexec engine chown, only as root" $? "$sp"

# --- chown_asterisk / remove_dangling_links con stubs -----------------------
fns="$tmp/fns.sh"
for f in ipbx_platform_get ipbx_owned_path ipbx_owner_name_ok ipbx_cd_real ipbx_chown_r ipbx_chmod_r ipbx_chown_h chown_asterisk remove_dangling_links; do
	extract "$engine" "$f" >>"$fns"
done
grep -q '^chown_asterisk() {$' "$fns" && grep -q '^ipbx_owned_path() {$' "$fns"
check "engine: chown_asterisk and ipbx_owned_path defined" $?
grep -q '^ipbx_platform_get() {$' "$fns"
check "engine: ipbx_platform_get defined (platform layer reader)" $?
# la capa se lee solo desde su ruta instalada propiedad de root; la prueba la apunta al checkout hermano
grep -qF '/usr/share/tlania/platform.sh' "$fns" && sed -i "s#/usr/share/tlania/platform.sh#$PSH#g" "$fns"
check "engine: the platform layer comes from /usr/share/tlania/platform.sh" $?

mkdir -p "$tmp/bin"
for c in chown chmod find mv mkdir; do
	printf '#!/bin/sh\nprintf "%%s|" %s "$@" >>"$STUBLOG"\necho >>"$STUBLOG"\n' "$c" >"$tmp/bin/$c"
done
# readlink -f: ruta desde $READLINK_MAP (líneas "origen destino"), o si no la ruta
# sin barras finales
cat >"$tmp/bin/readlink" <<'EOF'
#!/bin/bash
p=${!#}
if [ -n "$READLINK_MAP" ]; then
	while read -r from to; do
		[ "$from" = "$p" ] && { echo "$to"; exit 0; }
	done <"$READLINK_MAP"
fi
while [ "${#p}" -gt 1 ] && [ "${p%/}" != "$p" ]; do p=${p%/}; done
echo "$p"
EOF
printf '#!/bin/sh\necho /var/lib/php/session\n' >"$tmp/bin/php"
chmod +x "$tmp/bin/"*

# run_chown <ajustes...>: ejecuta chown_asterisk con los ajustes por defecto
# sobrescritos por argumentos NOMBRE=valor; imprime el log de los stubs
run_engine() { # función, ajustes...
	local fn=$1
	shift
	(
		export STUBLOG="$tmp/log" READLINK_MAP="$tmp/map"
		: >"$STUBLOG"
		. "$fns"
		run_as_asterisk() { printf '%s|' run_as_asterisk "$@" >>"$STUBLOG"; echo >>"$STUBLOG"; }
		# las rutas no existen aquí: registrar el directorio al que se entra
		ipbx_cd_real() { printf 'cd|%s|' "$1" >>"$STUBLOG"; }
		call_hook() { return 1; }
		AMPASTERISKUSER=asterisk AMPASTERISKGROUP=asterisk
		AMPASTERISKWEBUSER=asterisk AMPASTERISKWEBGROUP=asterisk
		AMPDEVUSER=asterisk AMPDEVGROUP=asterisk
		TLANIAPBX_CONF=/etc/tlaniapbx.conf
		ASTRUNDIR=/var/run/asterisk ASTETCDIR=/etc/asterisk ASTVARLIBDIR=/var/lib/asterisk
		ASTDATADIR=/var/lib/asterisk ASTLOGDIR=/var/log/asterisk ASTSPOOLDIR=/var/spool/asterisk/
		AMPWEBROOT=/var/www/html AMPBIN=/var/lib/asterisk/bin ASTAGIDIR=/var/lib/asterisk/agi-bin
		IPBXDBUGFILE= IPBX_LOG_FILE= MOHDIR=mohmp3
		local kv
		for kv in "$@"; do
			printf -v "${kv%%=*}" '%s' "${kv#*=}"
		done
		PATH="$tmp/bin:$PATH" "$fn" >/dev/null 2>"$tmp/err"
		echo "rc=$?"
		# "cd|DIR|chown|-R|-P|--|OWNER|.|" (chown -R ejecutado dentro de DIR) se
		# muestra como "chown|-R|-P|--|OWNER|DIR|"
		sed 's#^cd|\([^|]*\)|\(chown|-R|-P|--|[^|]*|\)\.|$#\2\1|#' "$STUBLOG"
	)
}
: >"$tmp/map"

got=$(run_engine chown_asterisk)
for want in \
	'chown|-R|-P|--|asterisk:asterisk|/var/run/asterisk|' \
	'chown|-R|-P|--|asterisk:asterisk|/etc/asterisk|' \
	'run_as_asterisk|chmod|-R|--|g+w|/etc/asterisk|' \
	'run_as_asterisk|chmod|-R|--|o-rwx|/etc/asterisk|' \
	'chown|-R|-P|--|asterisk:asterisk|/var/lib/asterisk|' \
	'chown|-R|-P|--|asterisk:asterisk|/var/log/asterisk|' \
	'chown|-R|-P|--|asterisk:asterisk|/var/spool/asterisk|' \
	'chown|-R|-P|--|asterisk:asterisk|/var/www/html/admin|' \
	'chown|-R|-P|--|asterisk:asterisk|/var/lib/asterisk/bin|' \
	'chown|-R|-P|--|asterisk:asterisk|/var/lib/asterisk/agi-bin|' \
	'chown|-R|-P|--|asterisk:asterisk|/var/lib/php/session|' \
	'chown|-h|--|asterisk:asterisk|/var/www/html|' \
	'chown|-h|--|asterisk:asterisk|/etc/amportal.conf|' \
	'run_as_asterisk|find|/var/lib/asterisk/agi-bin/|-maxdepth|1|-type|f|-exec|chmod|u+x|{}|+|' \
	'run_as_asterisk|chmod|u+x|/var/lib/asterisk/mohmp3|'; do
	printf '%s\n' "$got" | grep -qxF -- "$want"
	check "chown_asterisk defaults: $want" $? "$got"
done
[[ $got == rc=0* ]]
check "chown_asterisk defaults: returns 0" $? "$got"

# ajustes hostiles: nada fuera de los directorios de TlaniaPBX cambia
printf '%s\n' '/var/www/html/admin /etc' '/var/lib/asterisk/agi-bin /usr/bin' >"$tmp/map"
got=$(run_engine chown_asterisk ASTETCDIR=/etc AMPWEBROOT=/ ASTVARLIBDIR=/var ASTDATADIR=/usr \
	ASTLOGDIR=/var/log ASTSPOOLDIR=/var/spool/../.. AMPBIN=/usr/bin ASTRUNDIR=/run \
	IPBXDBUGFILE=/etc/passwd MOHDIR=../../../etc/shadow)
# /etc/odbc.ini: una ruta fija que el motor entrega a asterisk cuando existe (nunca proviene de los ajustes)
outside=$(printf '%s\n' "$got" | grep -E '^(chown|chmod)\|' | grep -vE '\|(/etc/amportal\.conf|/etc/tlaniapbx\.conf|/etc/odbc\.ini|/var/lib/php/session|/dev/[A-Za-z0-9]+)\|$')
[ -z "$outside" ]
check "chown_asterisk: ASTETCDIR=/etc, AMPWEBROOT=/, /var, /usr, symlinked admin -> /etc: no chown/chmod as root" $? "$outside"
# /etc/dahdi/modules y /etc/wanpipe los lee root (modprobe, wanrouter): nunca se entregan al
# usuario web; solo /etc/dahdi/system.conf va a asterisk, mediante el gancho de dahdiconfig. Solo
# verificación de texto: dahdiconfig_hook_test.sh ejecuta chown_asterisk con el gancho y un /etc/dahdi existente
! grep -nE '^[^#]*chown[^#]*/etc/(dahdi|wanpipe)' "$engine"
check "the engine never hands /etc/dahdi or /etc/wanpipe to the web user (root reads them)" $? "$(grep -nE 'chown[^#]*/etc/(dahdi|wanpipe)' "$engine")"
grep -q "outside the TlaniaPBX directories" "$tmp/err"
check "chown_asterisk: refused paths are reported on stderr" $?
: >"$tmp/map"
got=$(run_engine chown_asterisk AMPWEBROOT=/var/www)
! printf '%s\n' "$got" | grep -qE '\|/var/www\|$'
check "chown_asterisk: AMPWEBROOT=/var/www itself is not handed over" $? "$got"

for bad in 'asterisk /etc' 'x:y' '-R' '' '../root'; do
	got=$(run_engine chown_asterisk "AMPASTERISKGROUP=$bad")
	[ "$got" = "rc=1" ]
	check "chown_asterisk: owner '$bad' refused before any chown" $? "$got"
done

got=$(run_engine remove_dangling_links)
! printf '%s\n' "$got" | grep -q '^find|'
check "remove_dangling_links: find never runs as root" $? "$got"
printf '%s\n' "$got" | grep -qxF 'run_as_asterisk|find|-L|/etc/asterisk|-type|l|-delete|' &&
	printf '%s\n' "$got" | grep -qxF 'run_as_asterisk|find|-L|/var/www/html|-type|l|-delete|'
check "remove_dangling_links: find -L ... -delete as the asterisk user" $? "$got"

# --- chown -R sobre el árbol real: un directorio intermedio cambiado por un enlace simbólico ----
# (ipbx_owned_path resolvió la ruta antes del cambio) nunca se recorre
sw="$tmp/swap"
mkdir -p "$sw/tree/mid/leaf/sub" "$sw/outside/leaf/sub" "$sw/bin"
printf '#!/bin/sh\nfor a; do :; done\nprintf "%%s %%s\\n" "$*" "$(readlink -f -- "$a")" >>"$STUBLOG"\n' >"$sw/bin/chown"
chmod +x "$sw/bin/chown"
swap_run() { # ruta resuelta
	(
		export STUBLOG="$sw/log"
		: >"$STUBLOG"
		eval "$(extract "$engine" ipbx_cd_real)"
		eval "$(extract "$engine" ipbx_chown_r)"
		ipbx_owned_path() { printf '%s\n' "$1"; }
		PATH="$sw/bin:$PATH" ipbx_chown_r asterisk:asterisk "$1" 2>"$sw/err"
		echo "rc=$?"
		cat "$STUBLOG"
	)
}
got=$(swap_run "$sw/tree/mid/leaf")
[ "$got" = "rc=0
-R -P -- asterisk:asterisk . $sw/tree/mid/leaf" ]
check "ipbx_chown_r: a normal tree is walked from inside it (chown -R -P .)" $? "$got"
mv "$sw/tree/mid" "$sw/tree/mid.real" && ln -s "$sw/outside" "$sw/tree/mid"
got=$(swap_run "$sw/tree/mid/leaf")
[[ $got == rc=1 ]] && grep -q "not a directory, or not that one any more" "$sw/err"
check "ipbx_chown_r: middle directory swapped for a symlink after the check: nothing changed" $? "$got / $(cat "$sw/err")"
got=$(swap_run "$sw/tree/mid.real/leaf/missing")
[[ $got == rc=1 ]]
check "ipbx_chown_r: a missing directory is skipped with a warning, no chown" $? "$got"

# --- el motor mantiene chown -R lejos de los enlaces simbólicos ----------------------------------
! grep -vE '^[[:space:]]*#' "$engine" | grep -E 'chown[^|]*-[A-Za-z]*[LH]' | grep -q .
check "engine: no chown -L/-H (no symlink traversal)" $?

# --- amp_mkdir, voicemail.conf y el directorio de módulos (T21v verificador P1-P3) -----
inj_dir=$(mktemp -d)
php -r '
	$runas_uid = "nobody"; $runas_gid = "nobody";
	function out($m) {} function outn($m) {} function debug($m) {}
	require $argv[1];
	amp_mkdir($argv[2]."/spool;touch ".$argv[2]."/pwned_mkdir", "0755", true);
' "$lib" "$inj_dir" >/dev/null 2>&1
[ ! -e "$inj_dir/pwned_mkdir" ]
check "amp_mkdir: a directory name with ;touch is never run by a shell" $?
rm -rf "$inj_dir"
! grep -qE 'exec\("chown -R \$runas_uid' "$lib"
check "amp_mkdir: no unescaped chown -R shell string left" $?
grep -qE "install_(run_as_user|step)\(array\('/usr/bin/cp', '--remove-destination', '--', '/etc/asterisk/voicemail.conf.template'" "$here/../install_amp" &&
	! grep -qE '^[[:space:]]*copy\("/etc/asterisk/voicemail.conf.template"' "$here/../install_amp"
check "install_amp: voicemail.conf is copied as asterisk, not by root copy()" $?
grep -qF "amp_mkdir(\$amp_conf['AMPWEBROOT'].'/admin/modules/_cache',\"0777\",true);" "$here/../install_amp" &&
	! grep -qE "^[[:space:]]*l?chown\(\\\$amp_conf\['AMPWEBROOT'\]\.'/admin/modules'" "$here/../install_amp"
check "install_amp: the web modules dir is created as asterisk, never chown'ed by root" $?

# --- directorio de sesiones PHP de la capa (dir.php_sessions, T14.4); el %post mantiene la contraseña de BD fuera de argv -
owned() { # archivo de datos, ruta -> ruta real impresa o "REFUSED"
	( . "$fns"; export TLANIA_PLATFORM_FILE=$1 READLINK_MAP=/dev/null
	  PATH="$tmp/bin:$PATH" ipbx_owned_path "$2" 2>/dev/null || echo REFUSED )
}
sed 's#^dir.php_sessions=.*#dir.php_sessions=/var/lib/php/sessions-custom#' "$DATA" >"$tmp/custom.conf"
[ "$(owned "$DATA" /var/lib/php/session-asterisk)" = /var/lib/php/session-asterisk ] &&
	[ "$(owned "$DATA" /var/lib/php/session-asterisk/sess_1)" = /var/lib/php/session-asterisk/sess_1 ]
check "allowlist: dir.php_sessions of Debian (/var/lib/php/session-asterisk) and below" $?
[ "$(owned "$tmp/custom.conf" /var/lib/php/sessions-custom/a)" = /var/lib/php/sessions-custom/a ] &&
	[ "$(owned "$tmp/custom.conf" /var/lib/php/session-asterisk)" = REFUSED ]
check "allowlist: the session dir follows the platform data (not a literal)" $?
[ "$(owned "$DATA" /var/lib/php/session)" = /var/lib/php/session ] &&
	[ "$(owned "$DATA" /var/lib/php/sessions-custom-evil)" = REFUSED ] &&
	[ "$(owned "$DATA" /var/lib/php)" = REFUSED ]
check "allowlist: php.ini default /var/lib/php/session kept, siblings and the parent refused" $?
[ "$(owned "$tmp/missing.conf" /var/lib/php/session-asterisk)" = REFUSED ] &&
	[ "$(owned "$tmp/missing.conf" /etc/asterisk)" = /etc/asterisk ]
check "allowlist: without platform data the session dir is refused, the rest unchanged" $?
bad_ok=0
for bad in / // '' relative/dir; do
	sed "s#^dir.php_sessions=.*#dir.php_sessions=$bad#" "$DATA" >"$tmp/bad.conf"
	for target in / /etc/shadow; do
		if [ "$(owned "$tmp/bad.conf" "$target")" != REFUSED ]; then
			echo "dir.php_sessions='$bad' allowed $target"; bad_ok=1
		fi
	done
done
[ "$bad_ok" = 0 ]
check "allowlist: a session dir of /, // (cut to /), empty or relative allows nothing" $?

# --- install_amp: amportal.conf -> tlaniapbx_settings solo con --force, en cualquier distribución -
# (FreePBX lo copiaba siempre cuando no existía /etc/redhat-release: en Debian esa detección hacía que cada
# ejecución de install_amp sobrescribiera los ajustes; en EL solo ocurría con --force)
grep -n 'redhat-release' "$installamp" >"$tmp/rh" 2>&1
! [ -s "$tmp/rh" ]
check "install_amp: no /etc/redhat-release sniffing (amportal.conf copied only with --force)" $? "$(cat "$tmp/rh")"
n=$(grep -c 'if (\$set_tlaniapbx_settings && \$force_amportal_conf)' "$installamp")
[ "$n" = 2 ]
check "install_amp: both amportal.conf copies depend only on --force" $? "found $n"

# --- install_amp: comprobación de SELinux ------------------------------------------------
sel=$(sed -n '/^outn("Checking for selinux..");$/,/^out("OK");$/p' "$installamp")
[ -n "$sel" ]
check "install_amp: SELinux check block found" $?
printf '%s\n' "$sel" >"$tmp/sel.php"
phpbin=$(command -v php)
selrun() { # PATH -> "rc|stdout|stderr"
	local o e rc
	o=$(PATH=$1 "$phpbin" -r 'function out($t) { echo "$t\n"; } function outn($t) { echo $t; }
		function fatal($t) { echo "FATAL: $t\n"; exit(1); } eval(file_get_contents($argv[1]));' "$tmp/sel.php" 2>"$tmp/sel.err")
	rc=$?; e=$(cat "$tmp/sel.err")
	printf '%s|%s|%s' "$rc" "$o" "$e"
}
mkdir -p "$tmp/nosel" "$tmp/sel"
for t in sh dash bash; do command -v $t >/dev/null && ln -sf "$(command -v $t)" "$tmp/nosel/$t"; done
[ "$(selrun "$tmp/nosel")" = "0|Checking for selinux..OK|" ]
check "install_amp SELinux: no getenforce/restorecon/semanage/selinuxenabled/matchpathcon: OK, rc 0, no stderr" $? "$(selrun "$tmp/nosel")"
for mode in Enforcing Permissive Disabled; do
	printf '#!/bin/sh\necho %s\n' "$mode" >"$tmp/sel/getenforce"; chmod +x "$tmp/sel/getenforce"
	got=$(selrun "$tmp/sel:$tmp/nosel")
	case $mode in
		Enforcing) [[ $got == 1\|*"FATAL: selinux is ENABLED"*\| ]] ;;
		*) [ "$got" = "0|Checking for selinux..OK|" ] ;;
	esac
	check "install_amp SELinux: getenforce prints $mode" $? "$got"
done
# el ejecutor de install_amp del paquete construido (/usr/libexec/tlaniapbx/run-install-amp, leído
# del .deb en $TLANIA_DEB_DIR: falla cuando no está definido)
# shellcheck source=../../tests/lib/deb.sh
. "$here/../../tests/lib/deb.sh"
if deb_open; then
	runner=$(deb_cat /usr/libexec/tlaniapbx/run-install-amp)
	! grep -qE 'install_amp[^#]*--dbpass=' <<<"$runner" &&
		grep -q 'IPBX_INSTALL_DBPASS=$ipbx_pw "$IPBX_SRC/framework/install_amp"' <<<"$runner" &&
		! grep -q '^[^#]*export IPBX_INSTALL_DBPASS' <<<"$runner" &&
		grep -q "getenv('IPBX_INSTALL_DBPASS')" "$installamp"
	check "run-install-amp passes the MariaDB root password in install_amp's own environment (never exported), not argv" $?
	deb_close
else
	check "run-install-amp: built package readable" 1 "$DEB_ERR"
fi

echo
if [ $failures -gt 0 ]; then
	echo "$failures assertion(s) failed"
	exit 1
fi
echo "all assertions passed"
