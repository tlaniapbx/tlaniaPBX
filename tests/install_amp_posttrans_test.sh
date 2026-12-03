#!/usr/bin/env bash
# Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
#
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-3.0-or-later
# install_amp es un paso empaquetado: /usr/libexec/tlaniapbx/run-install-amp (el cuerpo del antiguo
# %posttrans de RPM, sin cambios de comportamiento) se ejecuta una vez por ejecución de dpkg, después
# de que todos los paquetes de esa ejecución están configurados: postinst configure solo activa el
# disparador propio de tlaniapbx (interest-noawait tlaniapbx-install-amp) y postinst triggered
# ejecuta el helper. Si Asterisk y MariaDB están en ejecución, corre install_amp; de lo contrario
# deja la marca /installamp y tlania-firstboot ejecuta install_amp en el primer arranque. Es
# idempotente: una ejecución exitosa posterior elimina una marca obsoleta; una fallida la deja para
# el siguiente arranque.
# La contraseña va en IPBX_INSTALL_DBPASS solo cuando /etc/tlania.conf tiene una (un valor heredado
# se descarta). Los puntos de sustitución de rutas (IPBX_SRC, IPBX_MARKER, TLANIA_CONF) solo se
# respetan con TLANIA_SCRIPTLET_TEST=1: dpkg ejecuta el disparador como root con el entorno de quien lo invoca.
# Tras un install_amp exitoso, el helper ejecuta sip2pjsip --upgrade como asterisk (simulación,
# informe en /var/log/asterisk, se aplica solo cuando hay dispositivos chan_sip); una conversión
# fallida nunca hace fallar el paquete. IPBX_SIP2PJSIP es un punto de sustitución como los demás.
# Después ejecuta /usr/libexec/tlaniapbx/post-install-amp como root (ganchos de otros paquetes);
# un ejecutor que falla nunca hace fallar el paquete. IPBX_POST_HOOKS es un punto de sustitución
# como los demás.
# La parte 1 lee el .deb construido ($TLANIA_DEB_DIR, falla si no está definido); la parte 2
# ejecuta el helper del árbol de fuentes con comandos simulados. Cualquier usuario.
set -uo pipefail
here=$(cd "$(dirname "$0")" && pwd)
helper=$here/../usr/libexec/tlaniapbx/run-install-amp
tmp=$(mktemp -d); trap 'rm -rf "$tmp"; deb_close' EXIT
pass=0; fail=0
ok()  { pass=$((pass+1)); echo "PASS $*"; }
bad() { fail=$((fail+1)); echo "FAIL $*"; }
# shellcheck source=lib/deb.sh
. "$here/lib/deb.sh"

# --- 1. el paquete construido: disparador propio, postinst, helper -----------------------------------
if deb_open; then
    ok "built package $(basename "$DEB")"
    [ "$(grep -v '^[[:space:]]*\(#\|$\)' "$DEB_CTL/triggers" 2>/dev/null)" = "interest-noawait tlaniapbx-install-amp" ] \
        && ok "triggers: exactly interest-noawait tlaniapbx-install-amp" || bad "triggers: $(cat "$DEB_CTL/triggers" 2>/dev/null)"
    [ "$(deb_entry /usr/libexec/tlaniapbx/run-install-amp)" = "-rwxr-xr-x root/root" ] \
        && ok "run-install-amp shipped root:root 0755" || bad "run-install-amp entry: $(deb_entry /usr/libexec/tlaniapbx/run-install-amp)"
    deb_cat /usr/libexec/tlaniapbx/run-install-amp | cmp -s - "$helper" \
        && ok "shipped run-install-amp is the source helper" || bad "shipped run-install-amp differs from $helper"
    pi=$DEB_CTL/postinst
    [ -f "$pi" ] && ok "postinst present" || bad "no postinst"
    grep -q 'install_amp' <<< "$(grep -v '^ *#' "$pi" 2>/dev/null | sed 's/run-install-amp//g; s/tlaniapbx-install-amp//g')" \
        && bad "postinst runs install_amp itself (before the other packages are configured)" \
        || ok "postinst never runs install_amp directly"
    # configure: solo activa el disparador (el dpkg-trigger simulado registra sus argumentos)
    mkdir -p "$tmp/pbin"
    printf '#!/bin/sh\nprintf "%%s\\n" "$*" >> "$TRIG"\n' > "$tmp/pbin/dpkg-trigger"; chmod +x "$tmp/pbin/dpkg-trigger"
    out=$(TRIG="$tmp/trig" PATH="$tmp/pbin:$PATH" sh "$pi" configure "" 2>&1); rc=$?
    [ "$rc" = 0 ] && [ "$(cat "$tmp/trig" 2>/dev/null)" = "--no-await tlaniapbx-install-amp" ] \
        && ok "postinst configure activates dpkg-trigger --no-await tlaniapbx-install-amp" \
        || bad "postinst configure: rc $rc, trigger calls '$(cat "$tmp/trig" 2>/dev/null)' $out"
    rm -f "$tmp/trig"
    out=$(TRIG="$tmp/trig" PATH="$tmp/pbin:$PATH" sh "$pi" configure 2.12.0.27 2>&1); rc=$?
    [ "$rc" = 0 ] && [ "$(cat "$tmp/trig" 2>/dev/null)" = "--no-await tlaniapbx-install-amp" ] \
        && ok "postinst configure on upgrade activates the trigger too (the RPM ran %posttrans on every upgrade)" \
        || bad "postinst configure upgrade: rc $rc $out"
    awk '/^ *triggered\)/,/;;/' "$pi" | grep -q '/usr/libexec/tlaniapbx/run-install-amp' \
        && ok "postinst triggered runs /usr/libexec/tlaniapbx/run-install-amp" || bad "postinst triggered does not run the helper"
    awk '/^ *triggered\)/,/;;/' "$pi" | grep -q 'tlaniapbx-install-amp' \
        && ok "postinst triggered runs it only for the tlaniapbx-install-amp trigger" || bad "postinst triggered ignores the trigger name"
    rm -f "$tmp/trig"
    out=$(TRIG="$tmp/trig" PATH="$tmp/pbin:$PATH" sh "$pi" triggered /some/other/path 2>&1); rc=$?
    [ "$rc" = 0 ] && [ ! -e "$tmp/trig" ] && ok "postinst triggered by another name: nothing runs, exit 0" \
        || bad "postinst triggered other: rc $rc $out"
    TRIG="$tmp/trig" PATH="$tmp/pbin:$PATH" sh "$pi" bogus-action >/dev/null 2>&1 \
        && bad "postinst accepts an unknown action" || ok "postinst rejects an unknown action"
else
    bad "$DEB_ERR"
fi

# --- 2. el helper ------------------------------------------------------------------------
[ -f "$helper" ] && ok "helper $helper exists" || { bad "no $helper"; echo "pass=$pass fail=$fail"; exit 1; }
head -1 "$helper" | grep -qx '#!/bin/sh' && ok "helper is a POSIX sh script" || bad "helper shebang: $(head -1 "$helper")"
if command -v shellcheck >/dev/null 2>&1; then
    shellcheck -s sh "$helper" >/dev/null && ok "helper: shellcheck -s sh clean" || bad "helper: shellcheck: $(shellcheck -s sh "$helper" | head -5)"
fi

mkdir -p "$tmp/bin" "$tmp/src/framework"
# pgrep simulado: RUNNING lista los procesos que "se ejecutan"
cat > "$tmp/bin/pgrep" <<'EOF'
#!/bin/bash
pat=${@: -1}
for p in $RUNNING; do [[ $p =~ ^($pat)$ ]] && exit 0; done
exit 1
EOF
cat > "$tmp/src/framework/install_amp" <<'EOF'
#!/bin/bash
printf '%s\n' "$*" > "$CALLS"
printf '%s' "${IPBX_INSTALL_DBPASS-<unset>}" > "$CALLS.env"
if [ -t 0 ]; then echo tty; else readlink /proc/$$/fd/0; fi > "$CALLS.stdin"
exit "${AMP_RC:-0}"
EOF
# runuser simulado: registra sus argumentos y luego ejecuta el comando (como este usuario)
cat > "$tmp/bin/runuser" <<'EOF'
#!/bin/bash
printf '%s\n' "$*" >> "$CALLS.runuser"
# whether the caller's controlling terminal is still reachable (m1: TIOCSTI)
{ (: </dev/tty) 2>/dev/null && echo tty || echo notty; } > "$CALLS.runuser.tty"
[ "$1" = -u ] && [ "$3" = -- ] && shift 3
exec "$@"
EOF
cat > "$tmp/sip2pjsip" <<'EOF'
#!/bin/bash
printf '%s\n' "$*" >> "$CALLS.sip2pjsip"
env > "$CALLS.sip2pjsip.env"
exit "${CONV_RC:-0}"
EOF
# ejecutor post-install-amp simulado: registra su llamada y si el conversor se ejecutó antes
cat > "$tmp/hooks" <<'EOF'
#!/bin/bash
printf 'hooks %s\n' "$*" >> "$CALLS.hooks"
env > "$CALLS.hooks.env"
{ (: </dev/tty) 2>/dev/null && echo tty || echo notty; } > "$CALLS.hooks.tty"
[ -e "$CALLS.sip2pjsip" ] && echo after-sip2pjsip >> "$CALLS.hooks"
exit "${HOOKS_RC:-0}"
EOF
chmod +x "$tmp/bin/pgrep" "$tmp/bin/runuser" "$tmp/sip2pjsip" "$tmp/src/framework/install_amp" "$tmp/hooks"
run() { # <procesos en ejecución> [mysqlrootpwd] [código de install_amp]
    rm -f "$tmp/calls" "$tmp/calls.env" "$tmp/calls.stdin" "$tmp/calls.runuser" "$tmp/calls.sip2pjsip" "$tmp/calls.hooks" \
        "$tmp/calls.sip2pjsip.env" "$tmp/calls.hooks.env"
    printf 'amiadminpwd=x\n%s' "${2:+mysqlrootpwd=$2
}" > "$tmp/tlania.conf"
    out=$(cd "$tmp" && RUNNING="$1" AMP_RC="${3:-0}" CALLS="$tmp/calls" PATH="$tmp/bin:$PATH" \
        TLANIA_SCRIPTLET_TEST=1 IPBX_INSTALL_DBPASS="${INHERITED-}" \
        IPBX_SRC="$tmp/src" IPBX_MARKER="$tmp/installamp" TLANIA_CONF="$tmp/tlania.conf" \
        IPBX_SIP2PJSIP="${CONV-$tmp/sip2pjsip}" CONV_RC="${CONV_RC:-0}" \
        IPBX_POST_HOOKS="${HOOKS-$tmp/hooks}" HOOKS_RC="${HOOKS_RC:-0}" sh "$helper" 2>&1)
    rc=$?
}

run "asterisk mariadbd"
[ "$rc" = 0 ] && ok "helper exits 0" || bad "helper rc $rc"
[ "$(cat "$tmp/calls" 2>/dev/null)" = "--dbuser=root --installdb --scripted --language=en" ] \
    && ok "services running: install_amp --dbuser=root --installdb --scripted --language=en" || bad "install_amp call: $(cat "$tmp/calls" 2>/dev/null)"
[ ! -e "$tmp/installamp" ] && ok "no marker after a successful install_amp" || bad "marker left"
[ "$(cat "$tmp/calls.stdin" 2>/dev/null)" = /dev/null ] && ok "install_amp reads stdin from /dev/null (never prompts the dpkg frontend)" \
    || bad "install_amp stdin: $(cat "$tmp/calls.stdin" 2>/dev/null)"
[ "$(cat "$tmp/calls.env")" = "<unset>" ] && ok "no password yet: IPBX_INSTALL_DBPASS not exported" \
    || bad "IPBX_INSTALL_DBPASS exported without a password: '$(cat "$tmp/calls.env")'"
INHERITED=leaked-pw run "asterisk mariadbd"
[ "$(cat "$tmp/calls.env")" = "<unset>" ] && ok "no password yet: an inherited IPBX_INSTALL_DBPASS is dropped" \
    || bad "inherited IPBX_INSTALL_DBPASS passed: '$(cat "$tmp/calls.env")'"

run "asterisk mysqld" 's3cr.t-pw'
[ "$(cat "$tmp/calls.env")" = 's3cr.t-pw' ] && ok "mysqlrootpwd passed in IPBX_INSTALL_DBPASS" || bad "env: $(cat "$tmp/calls.env")"
grep -q 's3cr' "$tmp/calls" && bad "password in argv" || ok "password not in argv"
grep -q 's3cr' <<< "$out" && bad "password in the output" || ok "password not in the output"
# la contraseña llega solo a install_amp; sip2pjsip (como asterisk) y los ganchos (ejecutan PHP
# desde la raíz web escribible por asterisk) nunca la ven, ni siquiera mediante una variable heredada
for f in sip2pjsip hooks; do
    if [ ! -s "$tmp/calls.$f.env" ]; then bad "$f did not record its environment"
    elif grep -q 's3cr' "$tmp/calls.$f.env"; then bad "$f got the MariaDB root password: $(grep -c s3cr "$tmp/calls.$f.env") variable(s)"
    else ok "$f runs without the MariaDB root password in its environment"; fi
done
MYSQL_ROOTPWD=inherited-pw INHERITED=leaked-pw run "asterisk mariadbd" 's3cr.t-pw'
# (INHERITED es la variable propia de esta prueba que run() convierte en un IPBX_INSTALL_DBPASS heredado)
leak=$(cat "$tmp/calls.sip2pjsip.env" "$tmp/calls.hooks.env" 2>/dev/null | grep -v '^INHERITED=' \
    | grep -E 's3cr|inherited-pw|leaked-pw' | cut -d= -f1 | sort -u | xargs)
[ -s "$tmp/calls.hooks.env" ] && [ -z "$leak" ] \
    && ok "inherited MYSQL_ROOTPWD/IPBX_INSTALL_DBPASS never reach sip2pjsip or the hooks" \
    || bad "inherited passwords reach sip2pjsip or the hooks: ${leak:-(no environment recorded)}"
[ "$(cat "$tmp/calls.env")" = 's3cr.t-pw' ] && ok "install_amp still gets the password of /etc/tlania.conf" || bad "install_amp env: $(cat "$tmp/calls.env")"

touch "$tmp/installamp"; run "asterisk mariadbd"
[ ! -e "$tmp/installamp" ] && ok "a successful run removes a stale marker" || bad "stale marker kept"

run "mariadbd"
[ -e "$tmp/installamp" ] && ok "asterisk stopped: marker /installamp left" || bad "no marker without asterisk"
[ ! -e "$tmp/calls" ] && ok "asterisk stopped: install_amp not run" || bad "install_amp ran without asterisk"
grep -q 'asterisk is not running' <<< "$out" && ok "says asterisk is not running" || bad "output: $out"

rm -f "$tmp/installamp"; run "asterisk"
[ -e "$tmp/installamp" ] && [ ! -e "$tmp/calls" ] && ok "mariadb stopped: deferred with the marker" || bad "mariadb stopped not deferred"

rm -f "$tmp/installamp"; run "asterisk mariadbd" "" 1
[ "$rc" = 0 ] && ok "failed install_amp does not fail the package (exit 0)" || bad "rc $rc"
[ -e "$tmp/installamp" ] && ok "failed install_amp leaves the marker for first boot" || bad "no marker after a failure"

# sip2pjsip al actualizar: tras un install_amp exitoso, como asterisk, en modo --upgrade
rm -f "$tmp/installamp"; run "asterisk mariadbd"
[ "$(cat "$tmp/calls.runuser" 2>/dev/null)" = "-u asterisk -- $tmp/sip2pjsip --upgrade" ] \
    && ok "after install_amp: runuser -u asterisk -- sip2pjsip --upgrade" || bad "runuser call: $(cat "$tmp/calls.runuser" 2>/dev/null)"
[ "$(cat "$tmp/calls.sip2pjsip" 2>/dev/null)" = "--upgrade" ] && ok "the converter ran once with --upgrade" \
    || bad "converter calls: $(cat "$tmp/calls.sip2pjsip" 2>/dev/null)"
[ -s "$tmp/calls" ] && ok "install_amp still runs before the converter" || bad "install_amp not run"
CONV_RC=1 run "asterisk mariadbd"
[ "$rc" = 0 ] && ok "a failed conversion does not fail the package" || bad "rc $rc with a failed conversion"
grep -q 'sip2pjsip --upgrade failed' <<< "$out" && ok "a failed conversion is reported" || bad "output: $out"
[ ! -e "$tmp/installamp" ] && ok "a failed conversion does not leave the install_amp marker" || bad "marker after a failed conversion"
run "asterisk mariadbd" "" 1
[ ! -e "$tmp/calls.sip2pjsip" ] && ok "install_amp failed: the converter does not run" || bad "converter ran after a failed install_amp"
rm -f "$tmp/installamp"; run "mariadbd"
[ ! -e "$tmp/calls.sip2pjsip" ] && ok "deferred (asterisk stopped): the converter does not run" || bad "converter ran while deferred"
rm -f "$tmp/installamp"; CONV="$tmp/missing" run "asterisk mariadbd"
[ "$rc" = 0 ] && [ -s "$tmp/calls" ] && [ ! -e "$tmp/calls.runuser" ] && [ ! -e "$tmp/installamp" ] \
    && ok "no converter installed: install_amp as before, nothing else" || bad "missing converter: rc $rc"

# ganchos de post-install-amp: tras un install_amp exitoso, como root, después del conversor;
# nunca tras un install_amp fallido o diferido; un fallo nunca hace fallar la transacción
rm -f "$tmp/installamp"; run "asterisk mariadbd"
[ "$(cat "$tmp/calls.hooks" 2>/dev/null | tr '\n' '|')" = "hooks |after-sip2pjsip|" ] \
    && ok "after install_amp: post-install-amp runs once, without arguments, after sip2pjsip" \
    || bad "hooks calls: $(cat "$tmp/calls.hooks" 2>/dev/null)"
grep -q -- "$tmp/hooks" "$tmp/calls.runuser" && bad "hooks run through runuser (must be root)" \
    || ok "post-install-amp runs as root (no runuser)"
HOOKS_RC=1 run "asterisk mariadbd"
[ "$rc" = 0 ] && [ ! -e "$tmp/installamp" ] && grep -q 'post-install-amp hooks failed' <<< "$out" \
    && ok "a failing runner is reported and does not fail the package" || bad "failing runner: rc $rc $out"
run "asterisk mariadbd" "" 1
[ ! -e "$tmp/calls.hooks" ] && ok "install_amp failed: hooks do not run" || bad "hooks ran after a failed install_amp"
rm -f "$tmp/installamp"; run "mariadbd"
[ ! -e "$tmp/calls.hooks" ] && ok "deferred: hooks do not run" || bad "hooks ran while deferred"
rm -f "$tmp/installamp"; HOOKS="$tmp/missing" run "asterisk mariadbd"
[ "$rc" = 0 ] && [ -s "$tmp/calls" ] && [ ! -e "$tmp/installamp" ] \
    && ok "no runner installed: install_amp as before" || bad "missing runner: rc $rc"

# sip2pjsip se ejecuta como asterisk, desacoplado de la terminal de control de quien invoca
# (setsid -w runuser), de modo que el código escribible por asterisk no puede inyectar entrada en la
# terminal de root (TIOCSTI). El helper se ejecuta en una pseudoterminal (script); el ejecutor de
# ganchos de root sí la conserva (control).
if command -v script >/dev/null 2>&1; then
    rm -f "$tmp/installamp" "$tmp/calls.runuser.tty" "$tmp/calls.hooks.tty" "$tmp/calls.runuser"
    printf 'amiadminpwd=x\n' > "$tmp/tlania.conf"
    (cd "$tmp" && RUNNING="asterisk mariadbd" CALLS="$tmp/calls" PATH="$tmp/bin:$PATH" TLANIA_SCRIPTLET_TEST=1 \
        IPBX_SRC="$tmp/src" IPBX_MARKER="$tmp/installamp" TLANIA_CONF="$tmp/tlania.conf" \
        IPBX_SIP2PJSIP="$tmp/sip2pjsip" IPBX_POST_HOOKS="$tmp/hooks" \
        script -qec "sh '$helper'" /dev/null >/dev/null 2>&1 < /dev/null)
    [ "$(cat "$tmp/calls.hooks.tty" 2>/dev/null)" = tty ] \
        && ok "control: the helper ran on a terminal (the root hooks runner reaches it)" \
        || bad "control: no terminal under script (hooks tty: $(cat "$tmp/calls.hooks.tty" 2>/dev/null))"
    [ "$(cat "$tmp/calls.runuser.tty" 2>/dev/null)" = notty ] \
        && ok "sip2pjsip as asterisk runs without the caller's controlling terminal (setsid)" \
        || bad "runuser for sip2pjsip reaches the controlling terminal: $(cat "$tmp/calls.runuser.tty" 2>/dev/null)"
else
    bad "script (util-linux) not installed: the controlling-terminal check cannot run"
fi

# puntos de sustitución de rutas: sin TLANIA_SCRIPTLET_TEST=1 el entorno no puede redirigir el
# scriptlet (asterisk "detenido" para que no se ejecute nada; en su lugar se imprimen las rutas resueltas)
seams() { # [valor de TLANIA_SCRIPTLET_TEST]
    env -u TLANIA_SCRIPTLET_TEST ${1:+TLANIA_SCRIPTLET_TEST=$1} RUNNING= PATH="$tmp/bin:$PATH" \
        IPBX_SRC=/evil/src IPBX_MARKER=/evil/marker TLANIA_CONF=/evil/conf \
        sh -c "touch() { :; }; . \"\$0\"
echo \"SRC=\$IPBX_SRC MARKER=\$IPBX_MARKER CONF=\$TLANIA_CONF\"" "$helper" 2>&1 | tail -1
}
r=$(seams)
[ "$r" = "SRC=/usr/src/tlaniaPBX MARKER=/installamp CONF=/etc/tlania.conf" ] \
    && ok "environment IPBX_SRC/IPBX_MARKER/TLANIA_CONF ignored without TLANIA_SCRIPTLET_TEST=1" || bad "seams leak: $r"
r=$(seams 0)
[ "$r" = "SRC=/usr/src/tlaniaPBX MARKER=/installamp CONF=/etc/tlania.conf" ] \
    && ok "TLANIA_SCRIPTLET_TEST=0: seams ignored" || bad "seams with 0: $r"
r=$(seams 1)
[ "$r" = "SRC=/evil/src MARKER=/evil/marker CONF=/evil/conf" ] \
    && ok "TLANIA_SCRIPTLET_TEST=1: seams honoured (tests)" || bad "seams with 1: $r"

conv_seam() { # [valor de TLANIA_SCRIPTLET_TEST]
    env -u TLANIA_SCRIPTLET_TEST ${1:+TLANIA_SCRIPTLET_TEST=$1} RUNNING= PATH="$tmp/bin:$PATH" IPBX_SIP2PJSIP=/evil/conv \
        sh -c "touch() { :; }; . \"\$0\"
echo \"CONV=\$IPBX_SIP2PJSIP\"" "$helper" 2>&1 | tail -1
}
r=$(conv_seam)
[ "$r" = "CONV=/usr/libexec/tlaniapbx/sip2pjsip" ] \
    && ok "environment IPBX_SIP2PJSIP ignored without TLANIA_SCRIPTLET_TEST=1" || bad "converter seam leaks: $r"
r=$(conv_seam 1)
[ "$r" = "CONV=/evil/conv" ] && ok "TLANIA_SCRIPTLET_TEST=1: converter seam honoured (tests)" || bad "converter seam with 1: $r"

hooks_seam() { # [valor de TLANIA_SCRIPTLET_TEST]
    env -u TLANIA_SCRIPTLET_TEST ${1:+TLANIA_SCRIPTLET_TEST=$1} RUNNING= PATH="$tmp/bin:$PATH" IPBX_POST_HOOKS=/evil/hooks \
        sh -c "touch() { :; }; . \"\$0\"
echo \"HOOKS=\$IPBX_POST_HOOKS\"" "$helper" 2>&1 | tail -1
}
r=$(hooks_seam)
[ "$r" = "HOOKS=/usr/libexec/tlaniapbx/post-install-amp" ] \
    && ok "environment IPBX_POST_HOOKS ignored without TLANIA_SCRIPTLET_TEST=1" || bad "hooks seam leaks: $r"
r=$(hooks_seam 1)
[ "$r" = "HOOKS=/evil/hooks" ] && ok "TLANIA_SCRIPTLET_TEST=1: hooks seam honoured (tests)" || bad "hooks seam with 1: $r"

echo "pass=$pass fail=$fail"
[ "$fail" = 0 ]
