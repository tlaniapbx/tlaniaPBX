#!/usr/bin/env bash
# Prueba de actualización de RPM in situ para issabelPBX (véase README.md en este directorio).
#   1. construye los RPM VIEJO (OLD_REF) y NUEVO (NEW_REF) con rpmbuild en un
#      contenedor desechable, a partir de `git archive` (el árbol de trabajo no se toca);
#   2. en un contenedor nuevo de issabel/framework:alma10 instala el VIEJO con dnf,
#      completa el primer arranque como la imagen issabelpbx (issabel-docker-init)
#      y siembra datos y ediciones del administrador;
#   3. actualiza al NUEVO con dnf (el %post ejecuta install_amp), comprueba que los datos,
#      secretos y archivos de usuario sobrevivieron, y luego reinstala el NUEVO (idempotencia).
# Usage: tests/upgrade/rpm_upgrade_test.sh   (DOCKER="sudo docker" by default)
set -uo pipefail

DOCKER=${DOCKER:-sudo docker}
REPO=$(cd "$(dirname "$0")/../.." && pwd)
HERE=$REPO/tests/upgrade
OLD_REF=${OLD_REF:-bca33d33}
NEW_REF=${NEW_REF:-HEAD}
IMAGE=${IMAGE:-issabel/framework:alma10}
CTR=${CTR:-issabel-upgrade-test}
WORK=${WORK:-$(mktemp -d)}
KEEP=${KEEP:-0}            # 1: dejar el contenedor en ejecución para inspección
mkdir -p "$WORK"
WORK=$(cd "$WORK" && pwd)

fail=0
pass() { printf 'PASS  %s\n' "$1" | tee -a "$WORK/result.txt"; }
bad()  { printf 'FAIL  %s\n' "$1" | tee -a "$WORK/result.txt"; fail=1; }
info() { printf -- '----  %s\n' "$1" | tee -a "$WORK/result.txt"; }
die()  { bad "$1"; exit 1; }
inc()  { $DOCKER exec "$CTR" "$@"; }

cleanup() {
    local rc=$?
    if $DOCKER inspect "$CTR" >/dev/null 2>&1; then
        $DOCKER exec "$CTR" journalctl --no-pager -b >"$WORK/journal.txt" 2>&1 || true
        for f in /var/log/asterisk/issabelpbx.log /var/log/php-fpm/error.log /var/log/php-fpm/www-error.log /var/log/httpd/error_log /var/log/httpd/ssl_error_log; do
            $DOCKER exec "$CTR" cat "$f" >"$WORK/log-$(basename "$f")" 2>/dev/null || rm -f "$WORK/log-$(basename "$f")"
        done
        if [[ $KEEP == 1 ]]; then
            echo "container $CTR kept (KEEP=1)"
        else
            $DOCKER rm -f "$CTR" >/dev/null 2>&1 || true
        fi
    fi
    $DOCKER rm -f "$CTR-build" >/dev/null 2>&1 || true
    echo "logs: $WORK"
    exit "$rc"
}
trap cleanup EXIT

: >"$WORK/result.txt"
info "work dir $WORK"
if $DOCKER inspect "$CTR" >/dev/null 2>&1; then
    die "container $CTR already exists; remove it first"
fi

# ---------------------------------------------------------------- 1. RPMs
build_tree() {  # $1 old|new  $2 referencia git
    local d=$WORK/build/$1 ver
    rm -rf "$d"; mkdir -p "$d/SOURCES"
    git -C "$REPO" show "$2:issabelPBX.spec" >"$d/issabelPBX.spec" || return 1
    ver=$(sed -n 's/^Version:[[:space:]]*//p' "$d/issabelPBX.spec")
    git -C "$REPO" archive --format=tar.gz --prefix="issabelPBX-$ver/" -o "$d/SOURCES/issabelPBX-$ver.tar.gz" "$2" || return 1
    git -C "$REPO" rev-parse --short=12 "$2^{commit}" >"$d/commit"
}
build_tree old "$OLD_REF" || die "cannot export OLD ($OLD_REF)"
build_tree new "$NEW_REF" || die "cannot export NEW ($NEW_REF)"
evr() { sed -n "s/^$2:[[:space:]]*//p" "$WORK/build/$1/issabelPBX.spec"; }
old_vr="$(evr old Version)-$(evr old Release)"
new_vr="$(evr new Version)-$(evr new Release)"
if [[ $old_vr == "$new_vr" ]]; then
    # misma Version-Release en ambos specs: rpm vería una reinstalación, no una
    # actualización. Se incrementa Release solo en la copia temporal (issabelPBX.spec queda intacto).
    sed -i "s/^Release:[[:space:]]*\(.*\)$/Release:        \1.1.upgradetest/" "$WORK/build/new/issabelPBX.spec"
    info "OLD and NEW specs are both $old_vr: NEW Release bumped to $(evr new Release) in the scratch spec only"
fi
info "OLD = $OLD_REF ($(cat "$WORK/build/old/commit")), NEW = $NEW_REF ($(cat "$WORK/build/new/commit"))"

$DOCKER run --rm --name "$CTR-build" --network bridge -e HOST_UID="$(id -u)" -v "$WORK/build:/w" --entrypoint /bin/bash "$IMAGE" -c '
set -e
dnf -q -y install rpm-build >/dev/null
for t in old new; do
    rpmbuild -bb --define "_topdir /w/$t" /w/$t/issabelPBX.spec >/w/$t/rpmbuild.log 2>&1 \
        || { tail -20 /w/$t/rpmbuild.log; exit 1; }
done
o=$(ls /w/old/RPMS/noarch/*.rpm); n=$(ls /w/new/RPMS/noarch/*.rpm)
ovr=$(rpm -qp --qf "%{VERSION}-%{RELEASE}" "$o"); nvr=$(rpm -qp --qf "%{VERSION}-%{RELEASE}" "$n")
echo "$ovr" >/w/old/vr; echo "$nvr" >/w/new/vr
cmp=$(rpm --eval "%{lua: print(rpm.vercmp(\"$nvr\", \"$ovr\"))}")
echo "$cmp" >/w/vercmp
chown -R "$HOST_UID" /w
' >"$WORK/build.log" 2>&1 || { cat "$WORK/build.log"; die "rpmbuild failed (see $WORK/build.log)"; }
OLD_RPM=$(ls "$WORK"/build/old/RPMS/noarch/*.rpm); NEW_RPM=$(ls "$WORK"/build/new/RPMS/noarch/*.rpm)
[[ $(cat "$WORK/build/vercmp") == 1 ]] && pass "RPMs built: OLD $(cat "$WORK/build/old/vr") < NEW $(cat "$WORK/build/new/vr")" \
    || die "NEW $(cat "$WORK/build/new/vr") is not newer than OLD $(cat "$WORK/build/old/vr")"

# ---------------------------------------------------------------- 2. container + OLD
$DOCKER create --name "$CTR" --hostname issabel-upgrade-test --cgroupns host \
    --tmpfs /run --tmpfs /run/lock --tmpfs /tmp -v /sys/fs/cgroup:/sys/fs/cgroup:rw \
    --stop-signal SIGRTMIN+3 "$IMAGE" >/dev/null || die "cannot create container"
# issabel-docker-init se retiene (una condición drop-in) hasta que el VIEJO esté
# instalado: el init de la imagen ejecuta install_amp solo cuando issabelPBX está presente
# en el primer arranque. La imagen entrega la unidad en /etc/systemd/system, así que no puede
# enmascararse allí.
d=etc/systemd/system/issabel-docker-init.service.d
mkdir -p "$WORK/hold/$d"
printf '[Unit]\nConditionPathExists=/opt/upgrade-test/run-first-boot\n' >"$WORK/hold/$d/upgrade-test-hold.conf"
tar --owner=0 --group=0 -C "$WORK/hold" -cf - "$d/upgrade-test-hold.conf" | $DOCKER cp - "$CTR:/" \
    || die "cannot hold issabel-docker-init"
mkdir -p "$WORK/payload/rpms"
cp "$OLD_RPM" "$WORK/payload/rpms/old.rpm"; cp "$NEW_RPM" "$WORK/payload/rpms/new.rpm"
cp "$HERE/seed.php" "$HERE/state.sh" "$WORK/payload/"
tar --owner=0 --group=0 --mode=go+rX -C "$WORK" --transform "s,^payload,upgrade-test," -cf - payload | $DOCKER cp - "$CTR:/opt/" || die "cannot copy payload"
$DOCKER start "$CTR" >/dev/null || die "cannot start container"

for _ in $(seq 90); do
    st=$(inc systemctl is-system-running 2>/dev/null | tr -d '\r')
    [[ $st == running || $st == degraded ]] && break
    sleep 2
done
info "systemd: ${st:-unknown}"
wait_ast() { for _ in $(seq 60); do inc asterisk -rx 'core waitfullybooted' >/dev/null 2>&1 && return 0; sleep 2; done; return 1; }
wait_ast || die "asterisk not running in $CTR"
inc systemctl is-active --quiet mariadb || die "mariadb not active"

# Como la imagen issabelpbx: el RPM se instala mientras Asterisk no está en
# ejecución, así que el %post deja /installamp y el primer arranque ejecuta install_amp.
inc systemctl stop asterisk
for _ in $(seq 30); do inc pgrep -x asterisk >/dev/null 2>&1 || break; sleep 1; done
if inc dnf -y --refresh install /opt/upgrade-test/rpms/old.rpm >"$WORK/dnf-install-old.log" 2>&1; then
    pass "dnf install OLD ($(inc rpm -q issabelPBX | tr -d '\r'))"
else
    tail -20 "$WORK/dnf-install-old.log"; die "dnf install OLD failed (see $WORK/dnf-install-old.log)"
fi
inc test -f /installamp && info "OLD %post skipped install_amp (no Asterisk), /installamp left as in the image build"
inc systemctl start asterisk; wait_ast || die "asterisk did not restart"
inc rm -f /etc/systemd/system/issabel-docker-init.service.d/upgrade-test-hold.conf
inc systemctl daemon-reload
if inc systemctl start issabel-docker-init; then
    inc journalctl --no-pager -u issabel-docker-init >"$WORK/first-boot-old.log" 2>&1
    inc test -f /var/lib/issabel-docker/issabelpbx-installed && pass "first boot (issabel-docker-init: install_amp + passwords) on OLD" \
        || die "issabel-docker-init did not install issabelPBX"
else
    inc journalctl --no-pager -u issabel-docker-init >"$WORK/first-boot-old.log" 2>&1
    tail -30 "$WORK/first-boot-old.log"; die "issabel-docker-init failed on OLD"
fi

# ---------------------------------------------------------------- seed
if inc runuser -u asterisk -- php /opt/upgrade-test/seed.php >"$WORK/seed.log" 2>&1 \
   && ! grep -qiE 'error|warning|fatal' "$WORK/seed.log"; then
    pass "seed: $(tail -1 "$WORK/seed.log")"
else
    cat "$WORK/seed.log"; die "seed.php failed"
fi
inc bash -c 'cat >>/etc/asterisk/extensions_custom.conf <<EOF

; upgrade-test custom line
[upgrade-test-custom]
exten => 7999,1,NoOp(upgrade-test custom line)
 same => n,Hangup()
EOF
cat >>/etc/asterisk/pjsip_custom.conf <<EOF

; upgrade-test custom line
[upgtest-custom-aor]
type=aor
max_contacts=1
EOF
printf "\n; upgrade-test: edited by the admin (shipped, non-custom file)\n" >>/etc/asterisk/musiconhold.conf
printf "# upgrade-test: edited by the admin (rpm %%config(noreplace))\n" >>/etc/logrotate.d/issabelpbx.logrotate'
apply_conf() {  # lo que hace el "Apply Config" de la GUI: retrieve_conf, luego reload
    local out rc=0
    out=$(inc runuser -u asterisk -- /var/lib/asterisk/bin/retrieve_conf 2>&1) || rc=$?
    printf '%s\n' "$out" >"$WORK/retrieve_conf-$1.log"
    inc asterisk -rx 'core reload' >/dev/null 2>&1
    sleep 3
    return $rc
}
apply_conf seed || die "retrieve_conf failed after seeding (see $WORK/retrieve_conf-seed.log)"
inc bash /opt/upgrade-test/state.sh >"$WORK/state-pre.txt"
grep -qE '^ast.endpoint.7001=1$' "$WORK/state-pre.txt" && grep -qE '^vm.conf.7001=1$' "$WORK/state-pre.txt" \
    && pass "OLD seeded: extension 7001 (PJSIP + voicemail) and trunk upgtrunk loaded" \
    || { cat "$WORK/state-pre.txt"; die "seeded fixtures not loaded on OLD"; }
inc bash -c 'find /var/log -type f \( -name "*.log" -o -name "*error_log" \) -exec grep -lE "PHP Fatal|Fatal error" {} + 2>/dev/null' >"$WORK/fatals-pre.txt"

# ---------------------------------------------------------------- 3. upgrade
check_after() {  # $1 etiqueta  $2 archivo de estado  $3 archivo de estado de referencia
    local label=$1 st=$2 ref=$3 k
    # claves sin cambios
    for k in file.extensions_custom.conf file.pjsip_custom.conf file.musiconhold.conf \
             file.issabelpbx.logrotate file.cron.hourly.issabelPBX \
             secret.AMPDBPASS secret.AMPDBUSER secret.AMPMGRPASS.db secret.AMPMGRUSER.db \
             secret.manager.conf secret.mysqlrootpwd secret.ampusers.admin secret.res_odbc \
             db.users.7001 db.devices.7001 db.sip.7001 db.sip.7001.rows db.trunks.upgtrunk \
             db.sip.trunk db.sip.trunk.rows gen.files.7001 gen.files.upgtrunk vm.conf.7001; do
        a=$(grep -m1 "^$k=" "$ref" | cut -d= -f2-); b=$(grep -m1 "^$k=" "$st" | cut -d= -f2-)
        # e3b0c44298fc1c14: sha256 de la nada (el valor no se encontró)
        if [[ -n $a && $a != e3b0c44298fc1c14 && $a == "$b" ]]; then pass "$label: $k unchanged ($b)"; else bad "$label: $k changed: '$a' -> '$b'"; fi
    done
    # expectativas absolutas
    for k in ast.endpoint.7001=1 ast.endpoint.upgtrunk=1 ast.dialplan.custom7999=1 \
             ast.macro.calls=0 gen.macro.extensions_additional=0 vm.conf.7001=1 vm.ast.7001=1 \
             dup.odbc.dsn=1 dup.crontab.asterisk=0 dup.extensions_custom.include=1 \
             dup.issabel.conf=0 dup.amportal.conf=0; do
        grep -qx "$k" "$st" && pass "$label: $k" || bad "$label: expected $k, got $(grep -m1 "^${k%%=*}=" "$st")"
    done
    b=$(grep -m1 '^ast.dialplan.7001=' "$st" | cut -d= -f2)
    [[ ${b:-0} -ge 1 ]] && pass "$label: dialplan 7001@ext-local loaded ($b)" || bad "$label: dialplan 7001@ext-local missing"
}
fatals() {  # $1 etiqueta: fatales de PHP en los logs o en la salida de dnf/%post
    local f
    f=$(inc bash -c 'find /var/log -type f \( -name "*.log" -o -name "*error_log" \) -exec grep -hE "PHP Fatal|Fatal error" {} + 2>/dev/null' | tr -d '\r')
    f+=$(grep -hE 'PHP Fatal|Fatal error' "$WORK"/dnf-*.log 2>/dev/null)
    if [[ -z $f ]]; then pass "$1: no PHP fatals in /var/log or dnf output"; else bad "$1: PHP fatals: $(head -3 <<<"$f" | tr '\n' ' ')"; fi
}
postinst() {  # $1 etiqueta  $2 log de dnf: el %post ejecutó install_amp y terminó limpiamente
    if grep -q 'perform installation' "$2"; then pass "$1: %post ran install_amp"; else bad "$1: %post did not run install_amp: $(grep -m1 'skipped' "$2")"; fi
    local e
    e=$(grep -nE 'install_amp failed|\[FATAL\]|^FATAL|ERROR:|failed \(exit' "$2" | head -5)
    [[ -z $e ]] && pass "$1: install_amp output has no errors" || bad "$1: install_amp errors: $(tr '\n' ' ' <<<"$e")"
    grep -A20 'Kept [0-9]* locally modified' "$2" | grep -E '^  /' >"$WORK/kept-$1.txt" || true
    info "$1: install_amp kept (locally modified): $(tr '\n' ' ' <<<"$(cat "$WORK/kept-$1.txt")")"
}
newfiles() {  # $1 etiqueta  $2 estado: lista de .rpmnew/.ipbxnew/.rpmsave (no se espera ninguno: archivos entregados sin cambios)
    local nf
    nf=$(grep -m1 '^newfiles=' "$2" | cut -d= -f2-)
    info "$1: .rpmnew/.rpmsave/.ipbxnew present: ${nf:-none}"
    grep -q '/etc/asterisk/musiconhold.conf' "$WORK/kept-$1.txt" \
        && pass "$1: user-edited musiconhold.conf kept by install_amp (not overwritten)" \
        || bad "$1: musiconhold.conf not reported as kept by install_amp"
    # el musiconhold.conf entregado y los archivos %config de logrotate/cron son los
    # mismos en VIEJO y NUEVO: se conserva la copia del usuario y no se espera archivo lateral
    [[ -z $nf ]] && pass "$1: no .rpmnew/.ipbxnew created (shipped versions unchanged OLD->NEW)" \
        || info "$1: side files created (check they are next to user-edited files only): $nf"
}

inc rpm -q issabelPBX >"$WORK/rpm-q-before.txt"
if inc dnf -y upgrade /opt/upgrade-test/rpms/new.rpm >"$WORK/dnf-upgrade.log" 2>&1; then
    pass "dnf upgrade OLD -> NEW exit 0 ($(inc rpm -q issabelPBX | tr -d '\r'))"
else
    tail -20 "$WORK/dnf-upgrade.log"; bad "dnf upgrade failed (see $WORK/dnf-upgrade.log)"
fi
[[ $(inc rpm -q --qf '%{VERSION}-%{RELEASE}' issabelPBX) == "$(cat "$WORK/build/new/vr")" ]] \
    && pass "installed version is NEW" || bad "installed version is not NEW: $(inc rpm -q issabelPBX)"
postinst upgrade "$WORK/dnf-upgrade.log"
if apply_conf upgrade; then pass "upgrade: retrieve_conf exit 0"; else bad "upgrade: retrieve_conf failed: $(tail -3 "$WORK/retrieve_conf-upgrade.log" | tr '\n' ' ')"; fi
inc bash /opt/upgrade-test/state.sh >"$WORK/state-post1.txt"
check_after upgrade "$WORK/state-post1.txt" "$WORK/state-pre.txt"
newfiles upgrade "$WORK/state-post1.txt"
fatals upgrade
inc bash -c 'cd /etc/asterisk && find . -type f -name "*.conf" | sort | xargs sha256sum' >"$WORK/etc-asterisk-post1.sha"

# ---------------------------------------------------------------- idempotence
if inc dnf -y reinstall /opt/upgrade-test/rpms/new.rpm >"$WORK/dnf-reinstall.log" 2>&1; then
    pass "dnf reinstall NEW exit 0"
else
    tail -20 "$WORK/dnf-reinstall.log"; bad "dnf reinstall failed (see $WORK/dnf-reinstall.log)"
fi
postinst reinstall "$WORK/dnf-reinstall.log"
if apply_conf reinstall; then pass "reinstall: retrieve_conf exit 0"; else bad "reinstall: retrieve_conf failed: $(tail -3 "$WORK/retrieve_conf-reinstall.log" | tr '\n' ' ')"; fi
inc bash /opt/upgrade-test/state.sh >"$WORK/state-post2.txt"
check_after reinstall "$WORK/state-post2.txt" "$WORK/state-post1.txt"
newfiles reinstall "$WORK/state-post2.txt"
fatals reinstall
inc bash -c 'cd /etc/asterisk && find . -type f -name "*.conf" | sort | xargs sha256sum' >"$WORK/etc-asterisk-post2.sha"
d=$(diff "$WORK/etc-asterisk-post1.sha" "$WORK/etc-asterisk-post2.sha" | grep '^[<>]' | awk '{print $1, $3}' | sort -u -k2 | tr '\n' ' ')
[[ -z $d ]] && pass "reinstall: every /etc/asterisk/*.conf byte-identical to after the first upgrade" \
    || info "reinstall: /etc/asterisk files that changed on the second run: $d"

echo
if [[ $fail -eq 0 ]]; then echo "RESULT: PASS" | tee -a "$WORK/result.txt"; else echo "RESULT: FAIL" | tee -a "$WORK/result.txt"; fi
exit $fail
