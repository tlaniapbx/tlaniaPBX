#!/usr/bin/env bash
# install_amp is a packaged step (install-el10/05-issabelpbx.md was a manual one): the RPM runs
# it from %posttrans, when the whole transaction is installed (/etc/issabel.conf comes from
# issabel-framework), if Asterisk and MariaDB are running; otherwise it leaves the /installamp
# marker and issabel-firstboot runs it on first boot. Idempotent: a later successful run
# removes a stale marker, a failed run leaves it for the next boot.
# The password goes in IPBX_INSTALL_DBPASS only when /etc/issabel.conf has one (an inherited
# value is dropped). The path seams (IPBX_SRC, IPBX_MARKER, ISSABEL_CONF) are honoured only with
# TLANIA_SCRIPTLET_TEST=1: rpm runs the scriptlet as root in the caller's environment.
# After a successful install_amp the same scriptlet runs sip2pjsip --upgrade as asterisk (dry
# run, report in /var/log/asterisk, apply only when there are chan_sip devices); a failed
# conversion never fails the transaction. IPBX_SIP2PJSIP is a seam like the others.
# Runs the %posttrans fragment of the spec against stub commands. Any user.
set -uo pipefail
here=$(cd "$(dirname "$0")" && pwd)
spec=$here/../issabelPBX.spec
frag=$(sed -n '/^%posttrans$/,/^%files$/p' "$spec" | sed -e '1d' -e '$d' -e 's/%%/%/g')
post=$(sed -n '/^%post$/,/^%posttrans$/p' "$spec")
tmp=$(mktemp -d); trap 'rm -rf "$tmp"' EXIT
pass=0; fail=0
ok()  { pass=$((pass+1)); echo "PASS $*"; }
bad() { fail=$((fail+1)); echo "FAIL $*"; }

[ -n "$frag" ] && ok "spec has a %posttrans" || { bad "no %posttrans in the spec"; echo "pass=$pass fail=$fail"; exit 1; }
grep -q 'install_amp' <<< "$post" && bad "%post still runs install_amp (before the transaction ends)" \
    || ok "%post does not run install_amp"

mkdir -p "$tmp/bin" "$tmp/src/framework"
# pgrep stub: RUNNING lists the processes that "run"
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
exit "${AMP_RC:-0}"
EOF
# runuser stub: records its arguments, then runs the command (as this user)
cat > "$tmp/bin/runuser" <<'EOF'
#!/bin/bash
printf '%s\n' "$*" >> "$CALLS.runuser"
[ "$1" = -u ] && [ "$3" = -- ] && shift 3
exec "$@"
EOF
cat > "$tmp/sip2pjsip" <<'EOF'
#!/bin/bash
printf '%s\n' "$*" >> "$CALLS.sip2pjsip"
exit "${CONV_RC:-0}"
EOF
chmod +x "$tmp/bin/pgrep" "$tmp/bin/runuser" "$tmp/sip2pjsip" "$tmp/src/framework/install_amp"
run() { # <running processes> [mysqlrootpwd] [install_amp rc]
    rm -f "$tmp/calls" "$tmp/calls.env" "$tmp/calls.runuser" "$tmp/calls.sip2pjsip"
    printf 'amiadminpwd=x\n%s' "${2:+mysqlrootpwd=$2
}" > "$tmp/issabel.conf"
    out=$(cd "$tmp" && RUNNING="$1" AMP_RC="${3:-0}" CALLS="$tmp/calls" PATH="$tmp/bin:$PATH" \
        TLANIA_SCRIPTLET_TEST=1 IPBX_INSTALL_DBPASS="${INHERITED-}" \
        IPBX_SRC="$tmp/src" IPBX_MARKER="$tmp/installamp" ISSABEL_CONF="$tmp/issabel.conf" \
        IPBX_SIP2PJSIP="${CONV-$tmp/sip2pjsip}" CONV_RC="${CONV_RC:-0}" bash -c "$frag" 2>&1)
    rc=$?
}

run "asterisk mariadbd"
[ "$rc" = 0 ] && ok "scriptlet exits 0" || bad "scriptlet rc $rc"
[ "$(cat "$tmp/calls" 2>/dev/null)" = "--dbuser=root --installdb --scripted --language=en" ] \
    && ok "services running: install_amp --dbuser=root --installdb --scripted --language=en" || bad "install_amp call: $(cat "$tmp/calls" 2>/dev/null)"
[ ! -e "$tmp/installamp" ] && ok "no marker after a successful install_amp" || bad "marker left"
[ "$(cat "$tmp/calls.env")" = "<unset>" ] && ok "no password yet: IPBX_INSTALL_DBPASS not exported" \
    || bad "IPBX_INSTALL_DBPASS exported without a password: '$(cat "$tmp/calls.env")'"
INHERITED=leaked-pw run "asterisk mariadbd"
[ "$(cat "$tmp/calls.env")" = "<unset>" ] && ok "no password yet: an inherited IPBX_INSTALL_DBPASS is dropped" \
    || bad "inherited IPBX_INSTALL_DBPASS passed: '$(cat "$tmp/calls.env")'"

run "asterisk mysqld" 's3cr.t-pw'
[ "$(cat "$tmp/calls.env")" = 's3cr.t-pw' ] && ok "mysqlrootpwd passed in IPBX_INSTALL_DBPASS" || bad "env: $(cat "$tmp/calls.env")"
grep -q 's3cr' "$tmp/calls" && bad "password in argv" || ok "password not in argv"
grep -q 's3cr' <<< "$out" && bad "password in the output" || ok "password not in the output"

touch "$tmp/installamp"; run "asterisk mariadbd"
[ ! -e "$tmp/installamp" ] && ok "a successful run removes a stale marker" || bad "stale marker kept"

run "mariadbd"
[ -e "$tmp/installamp" ] && ok "asterisk stopped: marker /installamp left" || bad "no marker without asterisk"
[ ! -e "$tmp/calls" ] && ok "asterisk stopped: install_amp not run" || bad "install_amp ran without asterisk"
grep -q 'asterisk is not running' <<< "$out" && ok "says asterisk is not running" || bad "output: $out"

rm -f "$tmp/installamp"; run "asterisk"
[ -e "$tmp/installamp" ] && [ ! -e "$tmp/calls" ] && ok "mariadb stopped: deferred with the marker" || bad "mariadb stopped not deferred"

rm -f "$tmp/installamp"; run "asterisk mariadbd" "" 1
[ "$rc" = 0 ] && ok "failed install_amp does not fail the transaction" || bad "rc $rc"
[ -e "$tmp/installamp" ] && ok "failed install_amp leaves the marker for first boot" || bad "no marker after a failure"

# sip2pjsip on upgrade (T4.5): after a successful install_amp, as asterisk, in --upgrade mode
rm -f "$tmp/installamp"; run "asterisk mariadbd"
[ "$(cat "$tmp/calls.runuser" 2>/dev/null)" = "-u asterisk -- $tmp/sip2pjsip --upgrade" ] \
    && ok "after install_amp: runuser -u asterisk -- sip2pjsip --upgrade" || bad "runuser call: $(cat "$tmp/calls.runuser" 2>/dev/null)"
[ "$(cat "$tmp/calls.sip2pjsip" 2>/dev/null)" = "--upgrade" ] && ok "the converter ran once with --upgrade" \
    || bad "converter calls: $(cat "$tmp/calls.sip2pjsip" 2>/dev/null)"
[ -s "$tmp/calls" ] && ok "install_amp still runs before the converter" || bad "install_amp not run"
CONV_RC=1 run "asterisk mariadbd"
[ "$rc" = 0 ] && ok "a failed conversion does not fail the transaction" || bad "rc $rc with a failed conversion"
grep -q 'sip2pjsip --upgrade failed' <<< "$out" && ok "a failed conversion is reported" || bad "output: $out"
[ ! -e "$tmp/installamp" ] && ok "a failed conversion does not leave the install_amp marker" || bad "marker after a failed conversion"
run "asterisk mariadbd" "" 1
[ ! -e "$tmp/calls.sip2pjsip" ] && ok "install_amp failed: the converter does not run" || bad "converter ran after a failed install_amp"
rm -f "$tmp/installamp"; run "mariadbd"
[ ! -e "$tmp/calls.sip2pjsip" ] && ok "deferred (asterisk stopped): the converter does not run" || bad "converter ran while deferred"
rm -f "$tmp/installamp"; CONV="$tmp/missing" run "asterisk mariadbd"
[ "$rc" = 0 ] && [ -s "$tmp/calls" ] && [ ! -e "$tmp/calls.runuser" ] && [ ! -e "$tmp/installamp" ] \
    && ok "no converter installed: install_amp as before, nothing else" || bad "missing converter: rc $rc"

# path seams: without TLANIA_SCRIPTLET_TEST=1 the environment cannot redirect the scriptlet
# (asterisk "stopped" so nothing runs; the resolved paths are printed instead)
seams() { # [TLANIA_SCRIPTLET_TEST value]
    env -u TLANIA_SCRIPTLET_TEST ${1:+TLANIA_SCRIPTLET_TEST=$1} RUNNING= PATH="$tmp/bin:$PATH" \
        IPBX_SRC=/evil/src IPBX_MARKER=/evil/marker ISSABEL_CONF=/evil/conf \
        bash -c "touch() { :; }; $frag
echo \"SRC=\$IPBX_SRC MARKER=\$IPBX_MARKER CONF=\$ISSABEL_CONF\"" 2>&1 | tail -1
}
r=$(seams)
[ "$r" = "SRC=/usr/src/issabelPBX MARKER=/installamp CONF=/etc/issabel.conf" ] \
    && ok "environment IPBX_SRC/IPBX_MARKER/ISSABEL_CONF ignored without TLANIA_SCRIPTLET_TEST=1" || bad "seams leak: $r"
r=$(seams 0)
[ "$r" = "SRC=/usr/src/issabelPBX MARKER=/installamp CONF=/etc/issabel.conf" ] \
    && ok "TLANIA_SCRIPTLET_TEST=0: seams ignored" || bad "seams with 0: $r"
r=$(seams 1)
[ "$r" = "SRC=/evil/src MARKER=/evil/marker CONF=/evil/conf" ] \
    && ok "TLANIA_SCRIPTLET_TEST=1: seams honoured (tests)" || bad "seams with 1: $r"

conv_seam() { # [TLANIA_SCRIPTLET_TEST value]
    env -u TLANIA_SCRIPTLET_TEST ${1:+TLANIA_SCRIPTLET_TEST=$1} RUNNING= PATH="$tmp/bin:$PATH" IPBX_SIP2PJSIP=/evil/conv \
        bash -c "touch() { :; }; $frag
echo \"CONV=\$IPBX_SIP2PJSIP\"" 2>&1 | tail -1
}
r=$(conv_seam)
[ "$r" = "CONV=/usr/libexec/issabelpbx/sip2pjsip" ] \
    && ok "environment IPBX_SIP2PJSIP ignored without TLANIA_SCRIPTLET_TEST=1" || bad "converter seam leaks: $r"
r=$(conv_seam 1)
[ "$r" = "CONV=/evil/conv" ] && ok "TLANIA_SCRIPTLET_TEST=1: converter seam honoured (tests)" || bad "converter seam with 1: $r"

echo "pass=$pass fail=$fail"
[ "$fail" = 0 ]
