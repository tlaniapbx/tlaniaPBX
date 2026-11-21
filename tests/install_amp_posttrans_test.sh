#!/usr/bin/env bash
# install_amp is a packaged step (install-el10/05-issabelpbx.md was a manual one): the RPM runs
# it from %posttrans, when the whole transaction is installed (/etc/issabel.conf comes from
# issabel-framework), if Asterisk and MariaDB are running; otherwise it leaves the /installamp
# marker and issabel-firstboot runs it on first boot. Idempotent: a later successful run
# removes a stale marker, a failed run leaves it for the next boot.
# The password goes in IPBX_INSTALL_DBPASS only when /etc/issabel.conf has one (an inherited
# value is dropped). The path seams (IPBX_SRC, IPBX_MARKER, ISSABEL_CONF) are honoured only with
# TLANIA_SCRIPTLET_TEST=1: rpm runs the scriptlet as root in the caller's environment.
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
chmod +x "$tmp/bin/pgrep" "$tmp/src/framework/install_amp"
run() { # <running processes> [mysqlrootpwd] [install_amp rc]
    rm -f "$tmp/calls" "$tmp/calls.env"
    printf 'amiadminpwd=x\n%s' "${2:+mysqlrootpwd=$2
}" > "$tmp/issabel.conf"
    out=$(cd "$tmp" && RUNNING="$1" AMP_RC="${3:-0}" CALLS="$tmp/calls" PATH="$tmp/bin:$PATH" \
        TLANIA_SCRIPTLET_TEST=1 IPBX_INSTALL_DBPASS="${INHERITED-}" \
        IPBX_SRC="$tmp/src" IPBX_MARKER="$tmp/installamp" ISSABEL_CONF="$tmp/issabel.conf" bash -c "$frag" 2>&1)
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

echo "pass=$pass fail=$fail"
[ "$fail" = 0 ]
