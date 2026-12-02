#!/usr/bin/env bash
# Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
#
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-3.0-or-later
# Prueba de ciclo de vida y actualización del .deb de tlaniapbx (véase README.md en este directorio).
# En un contenedor systemd desechable de tlania/base:deb13 (Debian 13):
#   A. instala tlania-config-helpers, tlania-framework, tlania-asterisk(-odbc, sounds, moh) y
#      tlaniapbx ANTERIOR en UNA sola ejecución de apt con todos los servicios detenidos (construcción
#      de imagen): el disparador propio se ejecuta una vez, cuando todos los paquetes de la ejecución están configurados, y deja /installamp;
#   B. ruta similar al primer arranque: arrancan MariaDB y Asterisk, se ejecuta el install_amp diferido (el mismo
#      helper que ejecuta tlania-firstboot), /admin/config.php responde 200 y las pruebas de la
#      disposición de root pasan contra el árbol instalado;
#   C. siembra una extensión, una troncal, una cola y filas de CDR más ediciones del administrador, y luego actualiza ANTERIOR ->
#      NUEVO con los servicios en ejecución, en una sola ejecución de apt junto con un paquete de prueba que distribuye un
#      gancho de post-install-amp.d: install_amp se ejecuta una vez, después de configurar el paquete de prueba, y cada
#      fila sembrada, secreto y archivo del administrador sobrevive; una reinstalación no cambia nada;
#   D. remove: bases de datos, /etc/asterisk y archivos generados se conservan, los conffiles quedan inertes;
#   E. purge: se van la marca, los conffiles y el código desplegado; las bases de datos, sus credenciales y
#      /etc/asterisk permanecen; una reinstalación tras purge encuentra los datos intactos.
# Uso: DEP_DEBS=<directorio con los .deb de dependencias> tests/upgrade/deb_upgrade_test.sh
#   OLD_DEB/NEW_DEB  paquetes construidos por usar (por omisión: ambos construidos desde el árbol de trabajo en
#                    $BUILD_IMAGE, NEW con la siguiente versión en un changelog temporal)
#   WORK (bitácoras), KEEP=1 (conserva el contenedor), DOCKER ("sudo docker"), IMAGE, BUILD_IMAGE, CTR,
#   RUN_OPTS (opciones adicionales de "docker run" del contenedor de prueba, por ejemplo un drop-in de dpkg unsafe-io)
set -uo pipefail
# sort (en el contenedor) y comm (aquí) deben ordenar igual
export LC_ALL=C

DOCKER=${DOCKER:-sudo docker}
REPO=$(cd "$(dirname "$0")/../.." && pwd)
HERE=$REPO/tests/upgrade
IMAGE=${IMAGE:-tlania/base:deb13}
BUILD_IMAGE=${BUILD_IMAGE:-tlania/deb-build:13}
CTR=${CTR:-tlania-deb-upgrade-test}
WORK=${WORK:-$(mktemp -d)}
KEEP=${KEEP:-0}
DEP_DEBS=${DEP_DEBS:-}
mkdir -p "$WORK"; WORK=$(cd "$WORK" && pwd)

fail=0
pass() { printf 'PASS  %s\n' "$1" | tee -a "$WORK/result.txt"; }
bad()  { printf 'FAIL  %s\n' "$1" | tee -a "$WORK/result.txt"; fail=1; }
info() { printf -- '----  %s\n' "$1" | tee -a "$WORK/result.txt"; }
die()  { bad "$1"; exit 1; }
inc()  { $DOCKER exec "$CTR" "$@"; }
incsh() { $DOCKER exec "$CTR" bash -c "$1"; }

cleanup() {
    local rc=$?
    if $DOCKER inspect "$CTR" >/dev/null 2>&1; then
        $DOCKER exec "$CTR" journalctl --no-pager -b >"$WORK/journal.txt" 2>&1 || true
        $DOCKER exec "$CTR" cat /var/log/asterisk/tlaniapbx.log >"$WORK/log-tlaniapbx.log" 2>/dev/null || true
        $DOCKER exec "$CTR" bash -c 'tail -n 300 /var/log/apache2/error.log /var/log/apache2/ssl_error.log /var/log/php*-fpm.log 2>&1' >"$WORK/log-web.txt" 2>&1 || true
        if [[ $KEEP == 1 ]]; then echo "container $CTR kept (KEEP=1)"; else $DOCKER rm -f "$CTR" >/dev/null 2>&1 || true; fi
    fi
    echo "logs: $WORK"
    exit "$rc"
}
trap cleanup EXIT
: >"$WORK/result.txt"
info "work dir $WORK"
[[ -n $DEP_DEBS && -d $DEP_DEBS ]] || die "DEP_DEBS must name the directory with the dependency .debs"
$DOCKER inspect "$CTR" >/dev/null 2>&1 && die "container $CTR already exists; remove it first"

# ---------------------------------------------------------------- packages
build() { # <dir> [versión nueva]: tlaniapbx desde el árbol de trabajo (con seguimiento y sin él, no ignorados)
    local d=$1
    mkdir -p "$d/src"
    (cd "$REPO" && git ls-files -co --exclude-standard -z | while IFS= read -r -d '' f; do [ -e "$f" ] && printf '%s\0' "$f"; done \
        | tar --null -T - -cf -) | tar -x -C "$d/src"
    $DOCKER run --rm -u 0 --network none -v "$d:/w" -w /w/src -e NV="${2:-}" -e HU="$(id -u):$(id -g)" "$BUILD_IMAGE" bash -c '
        trap "chown -R $HU /w" EXIT
        set -e
        if [ -n "$NV" ]; then
            DEBEMAIL=taniapbx@gmail.com DEBFULLNAME="Evert Daniel Romero Garrido" \
                dch -v "$NV" -D trixie "Upgrade test build (tests/upgrade/deb_upgrade_test.sh)." >/dev/null
        fi
        dpkg-buildpackage -us -uc -b >/w/build.log 2>&1 || { tail -30 /w/build.log; exit 1; }'
}
if [[ -z ${OLD_DEB:-} || -z ${NEW_DEB:-} ]]; then
    ver=$(cd "$REPO" && dpkg-parsechangelog -S Version 2>/dev/null) \
        || ver=$($DOCKER run --rm -v "$REPO/debian:/d:ro" "$BUILD_IMAGE" dpkg-parsechangelog -l /d/changelog -S Version)
    next=${ver%.*}.$(( ${ver##*.} + 1 ))
    build "$WORK/old" >"$WORK/build-old.log" 2>&1 || die "build OLD failed ($WORK/build-old.log)"
    build "$WORK/new" "$next" >"$WORK/build-new.log" 2>&1 || die "build NEW failed ($WORK/build-new.log)"
    OLD_DEB=$WORK/old/tlaniapbx_${ver}_all.deb; NEW_DEB=$WORK/new/tlaniapbx_${next}_all.deb
fi
[[ -f $OLD_DEB && -f $NEW_DEB ]] || die "packages not found: $OLD_DEB $NEW_DEB"
OLD_V=$(basename "$OLD_DEB" | cut -d_ -f2); NEW_V=$(basename "$NEW_DEB" | cut -d_ -f2)
pass "packages: OLD $OLD_V, NEW $NEW_V"

# ---------------------------------------------------------------- container
$DOCKER run -d --name "$CTR" --hostname tlania-deb-upgrade-test --cgroupns=host \
    --tmpfs /run --tmpfs /run/lock --tmpfs /tmp -v /sys/fs/cgroup:/sys/fs/cgroup:rw \
    --stop-signal SIGRTMIN+3 ${RUN_OPTS:-} "$IMAGE" >/dev/null || die "cannot start container from $IMAGE"
for _ in $(seq 60); do
    st=$(inc systemctl is-system-running 2>/dev/null | tr -d '\r')
    [[ $st == running || $st == degraded ]] && break
    sleep 2
done
info "systemd: ${st:-unknown}"
mkdir -p "$WORK/payload/debs" "$WORK/payload/probe/DEBIAN" "$WORK/payload/probe/usr/share/tlania/post-install-amp.d"
cp "$DEP_DEBS"/*.deb "$WORK/payload/debs/"
cp "$OLD_DEB" "$WORK/payload/old.deb"; cp "$NEW_DEB" "$WORK/payload/new.deb"
cp "$HERE/seed.php" "$HERE/state.sh" "$WORK/payload/"
# paquete de prueba: su postinst registra que está configurado; su gancho registra si install_amp
# se ejecutó después de eso (la garantía de %posttrans de RPM que el disparador propio debe mantener)
cat >"$WORK/payload/probe/DEBIAN/control" <<EOF
Package: tlaniapbx-hook-probe
Version: 1.0
Architecture: all
Maintainer: test <test@example.invalid>
Depends: tlaniapbx
Description: upgrade test probe
 Ships a post-install-amp.d hook.
EOF
printf '#!/bin/sh\nset -e\n[ "$1" = configure ] && date +%%s.%%N > /var/tmp/probe-configured\nexit 0\n' >"$WORK/payload/probe/DEBIAN/postinst"
printf '#!/bin/sh\nif [ -e /var/tmp/probe-configured ]; then echo configured-before-hook; else echo hook-before-configure; fi >> /var/tmp/probe-hook\n' \
    >"$WORK/payload/probe/usr/share/tlania/post-install-amp.d/90-probe"
chmod 0755 "$WORK/payload/probe/DEBIAN/postinst" "$WORK/payload/probe/usr/share/tlania/post-install-amp.d/90-probe"
tar --owner=0 --group=0 -C "$WORK" --transform "s,^payload,upgrade-test," -cf - payload | $DOCKER cp - "$CTR:/opt/" || die "cannot copy payload"
inc dpkg-deb -b --root-owner-group /opt/upgrade-test/probe /opt/upgrade-test/probe.deb >/dev/null || die "probe package"
incsh 'command -v curl >/dev/null || apt-get -qq -o=Dpkg::Use-Pty=0 install -y curl >/dev/null 2>&1' || true
incsh 'apt-get -qq update >/dev/null 2>&1' || die "apt-get update"
# inventario de archivos antes de los paquetes de Tlania (para listar lo que install_amp genera)
inv() { incsh "find / -xdev \\( -path /proc -o -path /sys -o -path /opt -o -path /run -o -path /tmp -o -path /var/lib/mysql -o -path /var/cache -o -path /var/lib/apt -o -path /var/lib/dpkg -o -path /var/log/journal \\) -prune -o -print 2>/dev/null | sort"; }
owned() { incsh "dpkg-query -W -f='\${Package}\n' | xargs dpkg-query -L 2>/dev/null | sort -u"; }
inv >"$WORK/fs-0.txt"

# ---------------------------------------------------------------- A. install, services stopped
inc systemctl stop mariadb asterisk >/dev/null 2>&1 || true
incsh 'cp /usr/sbin/policy-rc.d /opt/upgrade-test/policy-rc.d.orig && printf "#!/bin/sh\nexit 101\n" >/usr/sbin/policy-rc.d'
# --force-confnew: tlania/base:deb13 ya incluye /etc/php/8.4/fpm/pool.d/tlania.conf (una solución
# provisional de docker de la imagen), que tlania-framework distribuye como conffile; tlaniapbx aún no tiene
# ningún conffile en el sistema, así que esto solo resuelve el archivo de la imagen
if incsh 'DEBIAN_FRONTEND=noninteractive apt-get install -y -o Dpkg::Options::=--force-confnew /opt/upgrade-test/debs/*.deb /opt/upgrade-test/old.deb' >"$WORK/apt-install.log" 2>&1; then
    pass "A: one apt run installs the dependencies and tlaniapbx $OLD_V with services stopped"
else
    tail -20 "$WORK/apt-install.log"; die "A: apt install failed ($WORK/apt-install.log)"
fi
[[ $(inc dpkg-query -W -f='${Status} ${Version}' tlaniapbx) == "install ok installed $OLD_V" ]] \
    && pass "A: tlaniapbx installed" || bad "A: tlaniapbx status $(inc dpkg-query -W -f='${Status}' tlaniapbx)"
inc test -e /installamp && pass "A: /installamp marker left for the first boot" || bad "A: no /installamp marker"
n=$(grep -c 'installation process has been skipped' "$WORK/apt-install.log")
[[ $n == 1 ]] && grep -q 'asterisk is not running, installation process has been skipped' "$WORK/apt-install.log" \
    && pass "A: run-install-amp ran once and deferred (asterisk is not running)" || bad "A: run-install-amp runs: $n"
last_setup=$(grep -n '^Setting up ' "$WORK/apt-install.log" | tail -1 | cut -d: -f1)
trig=$(grep -n '^Processing triggers for tlaniapbx' "$WORK/apt-install.log" | cut -d: -f1 | tr '\n' ' ')
[[ -n $trig && ${trig%% *} -gt ${last_setup:-0} && $(wc -w <<<"$trig") == 1 ]] \
    && pass "A: one 'Processing triggers for tlaniapbx', after the last 'Setting up' of the run (line $trig > $last_setup)" \
    || bad "A: trigger lines '$trig' vs last Setting up $last_setup"
grep -nE '^(Setting up|Processing triggers for) (tlania|tlaniapbx)' "$WORK/apt-install.log" | sed 's/^/      /' >>"$WORK/result.txt"
inc pgrep -x asterisk >/dev/null && bad "A: asterisk started inside the image build" || pass "A: no service started (policy-rc.d 101)"

# ---------------------------------------------------------------- B. first boot
inc cp /opt/upgrade-test/policy-rc.d.orig /usr/sbin/policy-rc.d
inc systemctl start mariadb asterisk || die "B: cannot start mariadb/asterisk"
wait_ast() { for _ in $(seq 60); do inc asterisk -rx 'core waitfullybooted' >/dev/null 2>&1 && return 0; sleep 2; done; return 1; }
wait_ast || die "B: asterisk not running"
# el install_amp diferido: tlania-firstboot ejecuta los mismos pasos (install_amp, sip2pjsip, ganchos)
if inc /usr/libexec/tlaniapbx/run-install-amp >"$WORK/first-boot.log" 2>&1 && grep -q 'perform installation' "$WORK/first-boot.log" \
   && ! grep -qE 'install_amp failed|installation process has been skipped' "$WORK/first-boot.log"; then
    pass "B: first boot: install_amp ran (Asterisk and MariaDB running)"
else
    tail -30 "$WORK/first-boot.log"; die "B: install_amp failed on first boot ($WORK/first-boot.log)"
fi
inc test -e /installamp && bad "B: marker still present" || pass "B: marker removed after a successful install_amp"
# Asterisk arrancó con un /etc/asterisk vacío (tlania-asterisk no distribuye configuración): rechazó
# pbx_config y app_queue, y una recarga nunca carga un módulo rechazado. Se reinicia para que
# se cargue la configuración que escribió install_amp (punto abierto del contrato de primer arranque)
inc systemctl restart asterisk && wait_ast && pass "B: asterisk restarted on the generated configuration" \
    || die "B: asterisk restart failed"
http() { inc curl -sk -o /dev/null -w '%{http_code}' "$1"; }
code=$(http http://127.0.0.1/admin/config.php)
[[ $code == 200 ]] && pass "B: /admin/config.php answers 200" || bad "B: /admin/config.php answers $code"
# Apache (www-data) debe poder recorrer cada directorio del árbol web que escribió install_amp
web_dirs() { # <fase>
    local closed asset code
    closed=$(incsh 'find /var/www/html/admin -type d ! -perm -0005 2>/dev/null | head -3' | tr -d '\r' | tr '\n' ' ')
    [[ -z $closed ]] && pass "$1: every directory of /var/www/html/admin is searchable by Apache" || bad "$1: web directories closed to Apache: $closed"
    asset=$(incsh 'cd /var/www/html && find admin/assets -type f -name "*.js" 2>/dev/null | sort | head -1' | tr -d '\r')
    code=$(http "http://127.0.0.1/$asset")
    [[ -n $asset && $code == 200 ]] && pass "$1: static asset /$asset answers 200" || bad "$1: static asset '/$asset' answers $code"
}
web_dirs B
# /etc/asterisk, amportal.conf y tlaniapbx.conf contienen el secreto de AMI y las credenciales de la base de datos y de PJSIP:
# ningún otro usuario local (nobody, www-data de Apache) los lee
secrets_closed() { # <fase>
    local r open missing
    r=$(incsh 'for f in /etc/asterisk/manager.conf /etc/asterisk/res_odbc_additional.conf /etc/asterisk/res_mysql.conf \
            /etc/asterisk/cbmysql.conf /etc/asterisk/pjsip_additional.conf /etc/amportal.conf /etc/tlaniapbx.conf; do
        [ -e "$f" ] || { echo "missing $f"; continue; }
        for u in nobody www-data; do runuser -u "$u" -- cat "$f" >/dev/null 2>&1 && echo "open $u:$f"; done
    done
    runuser -u nobody -- ls /etc/asterisk >/dev/null 2>&1 && echo "open nobody:ls /etc/asterisk"
    # el directorio y los archivos de secretos mismos: sin bits para otros usuarios (0770, 0660/0640)
    for f in /etc/asterisk /etc/asterisk/manager.conf /etc/asterisk/res_odbc_additional.conf /etc/asterisk/res_mysql.conf \
            /etc/asterisk/cbmysql.conf /etc/asterisk/pjsip_additional.conf /etc/amportal.conf /etc/tlaniapbx.conf; do
        [ -e "$f" ] && [ -n "$(find "$f" -maxdepth 0 ! -type l -perm /o=rwx)" ] && echo "open mode:$(stat -c %a "$f"):$f"
    done
    echo "other $(find /etc/asterisk -mindepth 1 ! -type l -perm /o=rwx 2>/dev/null | wc -l)"' | tr -d '\r')
    open=$(sed -n 's/^open //p' <<<"$r" | xargs); missing=$(sed -n 's/^missing //p' <<<"$r" | xargs)
    [[ -z $open ]] && pass "$1: nobody and www-data neither list /etc/asterisk nor read the secret files; /etc/asterisk and the secret files have no bits for other users" \
        || bad "$1: secrets open to other users: $open"
    [[ -z $missing ]] || info "$1: not present (nothing to check): $missing"
    info "$1: other files below /etc/asterisk with bits for other users (closed by the 0770 directory): $(sed -n 's/^other //p' <<<"$r")"
}
secrets_closed B
inv >"$WORK/fs-1.txt"; owned >"$WORK/owned-1.txt"
comm -13 "$WORK/fs-0.txt" "$WORK/fs-1.txt" | comm -23 - "$WORK/owned-1.txt" >"$WORK/generated.txt"
info "B: $(wc -l <"$WORK/generated.txt") paths created after A and owned by no package ($WORK/generated.txt)"
# estas pruebas toman la capa de plataforma de un checkout de tlania-config_helpers junto al árbol
# (/usr/src aquí), se ejecutan como usuario normal igual que en CI (como root la capa de plataforma ignora
# TLANIA_PLATFORM_FILE) y crean ejecutables simulados en TMPDIR (el /tmp del contenedor es noexec)
inc useradd -m tltest >/dev/null 2>&1 || true
(cd "$REPO/../tlania-config_helpers" && git archive --prefix=tlania-config_helpers/ HEAD) | $DOCKER exec -i "$CTR" tar -x -C /usr/src \
    || bad "B: cannot copy the tlania-config_helpers checkout for the installed-tree tests"
for t in framework/tests/root_layout_test.sh framework/tests/install_root_reads_test.sh framework/tests/install_privilege_test.sh; do
    if inc bash -c "mkdir -p /opt/upgrade-test/debs-old && cp /opt/upgrade-test/old.deb /opt/upgrade-test/debs-old/tlaniapbx_${OLD_V}_all.deb && runuser -u tltest -- env TMPDIR=/var/tmp TLANIA_DEB_DIR=/opt/upgrade-test/debs-old bash /usr/src/tlaniaPBX/$t" >"$WORK/installed-$(basename "$t").log" 2>&1; then
        pass "B: $t passes against the installed tree"
    else
        bad "B: $t fails against the installed tree: $(grep -m3 FAIL "$WORK/installed-$(basename "$t").log" | tr '\n' ' ')"
    fi
done

inc rm -rf /usr/src/tlania-config_helpers

# ---------------------------------------------------------------- seed
if inc runuser -u asterisk -- php /opt/upgrade-test/seed.php >"$WORK/seed.log" 2>&1 && ! grep -qiE 'fatal|failed' "$WORK/seed.log"; then
    pass "seed: $(tail -1 "$WORK/seed.log")"
else
    cat "$WORK/seed.log"; die "seed.php failed"
fi
grep -qi warning "$WORK/seed.log" && info "seed: PHP warnings ($WORK/seed.log)"
incsh 'cat >>/etc/asterisk/extensions_custom.conf <<EOF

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
printf "# upgrade-test: edited by the admin (dpkg conffile)\n" >>/etc/logrotate.d/tlaniapbx'
apply_conf() { # lo que hace Apply Config: retrieve_conf y luego recarga
    local rc=0
    inc runuser -u asterisk -- /var/lib/asterisk/bin/retrieve_conf >"$WORK/retrieve_conf-$1.log" 2>&1 || rc=$?
    inc asterisk -rx 'core reload' >/dev/null 2>&1; sleep 3
    return $rc
}
apply_conf seed || die "retrieve_conf failed after seeding ($WORK/retrieve_conf-seed.log)"
inc bash /opt/upgrade-test/state.sh >"$WORK/state-pre.txt"
for k in ast.endpoint.7001=1 ast.endpoint.upgtrunk=1 ast.queue.7100=1 db.cdr.upgtest.rows=3 vm.conf.7001=1; do
    grep -qx "$k" "$WORK/state-pre.txt" || { cat "$WORK/state-pre.txt"; die "seed: expected $k"; }
done
pass "seeded: extension 7001 (PJSIP + voicemail), trunk upgtrunk, queue 7100, 3 CDR rows loaded"
inc cat /etc/asterisk/extensions_additional.conf >"$WORK/extensions_additional-pre.conf"
asha() { incsh 'cd /etc/asterisk && find . -type f | sort | xargs sha256sum'; }

check_after() { # <etiqueta> <estado> <estado de referencia>
    local label=$1 st=$2 ref=$3 k a b
    for k in file.extensions_custom.conf file.pjsip_custom.conf file.musiconhold.conf \
             file.tlaniapbx.logrotate file.cron.hourly.tlaniaPBX \
             secret.AMPDBPASS secret.AMPDBUSER secret.AMPMGRPASS.db secret.AMPMGRUSER.db \
             secret.manager.conf secret.ampusers.admin secret.res_odbc \
             db.users.7001 db.devices.7001 db.sip.7001 db.sip.7001.rows db.trunks.upgtrunk \
             db.sip.trunk db.sip.trunk.rows db.queues_config.7100 db.queues_details.7100 \
             db.queues_details.7100.rows db.cdr.upgtest db.cdr.upgtest.rows db.cdr.rows \
             gen.files.7001 gen.files.upgtrunk vm.conf.7001; do
        a=$(grep -m1 "^$k=" "$ref" | cut -d= -f2-); b=$(grep -m1 "^$k=" "$st" | cut -d= -f2-)
        if [[ -n $a && $a != e3b0c44298fc1c14 && $a == "$b" ]]; then pass "$label: $k unchanged"; else bad "$label: $k changed: '$a' -> '$b'"; fi
    done
    for k in ast.endpoint.7001=1 ast.endpoint.upgtrunk=1 ast.queue.7100=1 ast.dialplan.custom7999=1 \
             ast.macro.calls=0 gen.macro.extensions_additional=0 vm.ast.7001=1 dup.odbc.dsn=1 \
             dup.crontab.asterisk=0 dup.extensions_custom.include=1 dup.amportal.conf=0; do
        grep -qx "$k" "$st" && pass "$label: $k" || bad "$label: expected $k, got $(grep -m1 "^${k%%=*}=" "$st")"
    done
    # ninguna tabla de ninguna de las dos bases de datos perdió filas (se listan las tablas que crecieron)
    local lost="" grew=""
    while IFS='=' read -r k a; do
        b=$(grep -m1 "^$k=" "$st" | cut -d= -f2-)
        if [[ -z $b ]] || (( b < a )); then lost+=" ${k#rows.}($a->${b:-gone})"; elif (( b > a )); then grew+=" ${k#rows.}($a->$b)"; fi
    done < <(grep '^rows\.' "$ref")
    [[ -z $lost ]] && pass "$label: no table of asterisk/asteriskcdrdb lost a row ($(grep -c '^rows\.' "$ref") tables)" || bad "$label: rows lost:$lost"
    [[ -n $grew ]] && info "$label: tables that grew:$grew"
    return 0
}

# ---------------------------------------------------------------- C. upgrade with services running
asha >"$WORK/etc-asterisk-pre.sha"
if incsh 'DEBIAN_FRONTEND=noninteractive apt-get install -y /opt/upgrade-test/new.deb /opt/upgrade-test/probe.deb' >"$WORK/apt-upgrade.log" 2>&1; then
    pass "C: apt upgrade $OLD_V -> $NEW_V (with the probe package in the same run) exit 0"
else
    tail -20 "$WORK/apt-upgrade.log"; bad "C: apt upgrade failed ($WORK/apt-upgrade.log)"
fi
[[ $(inc dpkg-query -W -f='${Version}' tlaniapbx) == "$NEW_V" ]] && pass "C: installed version is $NEW_V" || bad "C: version $(inc dpkg-query -W -f='${Version}' tlaniapbx)"
[[ $(grep -c 'perform installation' "$WORK/apt-upgrade.log") == 1 ]] && pass "C: install_amp ran exactly once in the run" \
    || bad "C: install_amp runs: $(grep -c 'perform installation' "$WORK/apt-upgrade.log")"
grep -qE 'install_amp failed|\[FATAL\]|^FATAL|PHP Fatal' "$WORK/apt-upgrade.log" && bad "C: install_amp errors in the apt output" || pass "C: install_amp output without errors"
[[ $(inc cat /var/tmp/probe-hook 2>/dev/null | tr -d '\r') == configured-before-hook ]] \
    && pass "C: the hook of a package of the same run ran once, after that package was configured (posttrans guarantee)" \
    || bad "C: probe hook record: '$(inc cat /var/tmp/probe-hook 2>/dev/null)'"
inc test -e /installamp && bad "C: marker after a successful upgrade" || pass "C: no marker"
apply_conf upgrade && pass "C: retrieve_conf exit 0" || bad "C: retrieve_conf failed ($WORK/retrieve_conf-upgrade.log)"
inc bash /opt/upgrade-test/state.sh >"$WORK/state-post.txt"
check_after upgrade "$WORK/state-post.txt" "$WORK/state-pre.txt"
secrets_closed C
inc cat /etc/asterisk/extensions_additional.conf >"$WORK/extensions_additional-post.conf"
if diff -I '^;' "$WORK/extensions_additional-pre.conf" "$WORK/extensions_additional-post.conf" >"$WORK/dialplan.diff"; then
    pass "C: generated dialplan identical after the upgrade (comment lines aside)"
else
    info "C: generated dialplan differs ($(grep -c '^[<>]' "$WORK/dialplan.diff") lines, $WORK/dialplan.diff)"
fi
asha >"$WORK/etc-asterisk-post.sha"
d=$(diff "$WORK/etc-asterisk-pre.sha" "$WORK/etc-asterisk-post.sha" | grep '^[<>]' | awk '{print $3}' | sort -u | tr '\n' ' ')
info "C: /etc/asterisk files rewritten by install_amp/retrieve_conf: ${d:-none}"
nf=$(grep -m1 '^newfiles=' "$WORK/state-post.txt" | cut -d= -f2-)
info "C: .dpkg-new/.dpkg-old/.dpkg-dist/.ipbxnew present: ${nf:-none}"
# La reinstalación ejecuta install_amp como root con enlaces que el usuario asterisk colocó en su propio directorio de
# bitácoras: root nunca debe escribir a través de ellos. Los destinos son archivos de root.
incsh 'for v in log dbug; do printf "keep\n" > /etc/upgrade-victim-$v; chmod 0644 /etc/upgrade-victim-$v; done
runuser -u asterisk -- sh -c "rm -f /var/log/asterisk/tlaniapbx.log /var/log/asterisk/tlaniapbx_dbug
ln -s /etc/upgrade-victim-log /var/log/asterisk/tlaniapbx.log; ln -s /etc/upgrade-victim-dbug /var/log/asterisk/tlaniapbx_dbug"'
victims() { incsh 'for v in log dbug; do printf "%s %s\n" "$(stat -c "%U:%G %a" /etc/upgrade-victim-$v)" "$(sha256sum < /etc/upgrade-victim-$v | cut -c1-16)"; done'; }
victims_pre=$(victims)
if incsh 'DEBIAN_FRONTEND=noninteractive apt-get install -y --reinstall /opt/upgrade-test/new.deb' >"$WORK/apt-reinstall.log" 2>&1; then
    grep -q 'perform installation' "$WORK/apt-reinstall.log" && pass "C: reinstall ran install_amp (services up)" \
        || bad "C: reinstall did not run install_amp"
    victims_post=$(victims)
    [[ $victims_post == "$victims_pre" ]] \
        && pass "C: links planted by asterisk at tlaniapbx.log and tlaniapbx_dbug: their root-owned targets byte-identical" \
        || bad "C: root wrote through the planted log links: '$victims_pre' -> '$victims_post'"
    incsh 'runuser -u asterisk -- rm -f /var/log/asterisk/tlaniapbx.log /var/log/asterisk/tlaniapbx_dbug; rm -f /etc/upgrade-victim-log /etc/upgrade-victim-dbug'
    apply_conf reinstall >/dev/null
    inc bash /opt/upgrade-test/state.sh >"$WORK/state-reinstall.txt"
    check_after reinstall "$WORK/state-reinstall.txt" "$WORK/state-post.txt"
else
    bad "C: reinstall failed ($WORK/apt-reinstall.log)"
fi

# ---------------------------------------------------------------- D. remove
asha >"$WORK/etc-asterisk-before-remove.sha"
inc bash /opt/upgrade-test/state.sh >"$WORK/state-before-remove.txt"
if incsh 'DEBIAN_FRONTEND=noninteractive apt-get remove -y tlaniapbx' >"$WORK/apt-remove.log" 2>&1; then
    pass "D: apt-get remove tlaniapbx exit 0 (the probe goes with it)"
else
    tail -20 "$WORK/apt-remove.log"; bad "D: remove failed"
fi
[[ $(inc dpkg-query -W -f='${db:Status-Status}' tlaniapbx) == config-files ]] && pass "D: state config-files" || bad "D: state $(inc dpkg-query -W -f='${db:Status-Status}' tlaniapbx)"
left=$(incsh 'find /usr/src/tlaniaPBX -type f 2>/dev/null' | tr -d '\r' | tr '\n' ' ')
[[ $left == "/usr/src/tlaniaPBX/framework/upgrades/installed-config.md5 " ]] && ! inc test -e /usr/libexec/tlaniapbx \
    && pass "D: the source tree and /usr/libexec/tlaniapbx gone; only the install_amp state file stays until purge" \
    || bad "D: left in /usr/src/tlaniaPBX: $left"
inc test -f /etc/cron.hourly/tlaniaPBX && inc test -f /etc/logrotate.d/tlaniapbx && pass "D: conffiles kept until purge" || bad "D: conffiles gone on remove"
out=$(inc env PATH=/nonexistent:/usr/bin:/bin sh -x /etc/cron.hourly/tlaniaPBX 2>&1); rc=$?
[[ $rc == 0 && $out != *runuser* ]] && pass "D: the kept cron script exits 0 without running the scheduler" || bad "D: cron script after remove: rc $rc $out"
inc bash /opt/upgrade-test/state.sh >"$WORK/state-removed.txt"
for k in db.users.7001 db.trunks.upgtrunk db.queues_config.7100 db.cdr.upgtest db.cdr.rows secret.AMPDBPASS; do
    a=$(grep -m1 "^$k=" "$WORK/state-before-remove.txt" | cut -d= -f2-); b=$(grep -m1 "^$k=" "$WORK/state-removed.txt" | cut -d= -f2-)
    [[ -n $a && $a == "$b" ]] && pass "D: $k kept" || bad "D: $k: '$a' -> '$b'"
done
asha >"$WORK/etc-asterisk-removed.sha"
cmp -s "$WORK/etc-asterisk-before-remove.sha" "$WORK/etc-asterisk-removed.sha" && pass "D: /etc/asterisk byte-identical" || bad "D: /etc/asterisk changed on remove"
inc test -d /var/www/html/admin && inc test -f /etc/tlaniapbx.conf && pass "D: generated web tree and /etc/tlaniapbx.conf kept" || bad "D: generated files removed on remove"

# ---------------------------------------------------------------- E. purge
incsh 'crontab -l -u asterisk 2>/dev/null | grep ID=tlaniapbx_backup_ | sort' >"$WORK/cron-backup-before-purge.txt"
[[ -s $WORK/cron-backup-before-purge.txt ]] && pass "E: backup cron lines present before purge" || bad "E: no backup cron line before purge"
inc touch /installamp
# los enlaces colocados por asterisk en los árboles que purge vacía nunca deben llevar a
# root fuera de ellos (un directorio y un archivo víctima propiedad de root)
incsh 'mkdir -p /opt/victim && echo keep >/opt/victim/file && echo keep >/opt/victim-file
runuser -u asterisk -- ln -s /opt/victim /var/www/html/admin/zz-planted-dir
runuser -u asterisk -- ln -s /opt/victim-file /var/lib/asterisk/bin/zz-planted-file'
if inc dpkg --purge tlaniapbx >"$WORK/dpkg-purge.log" 2>&1; then pass "E: dpkg --purge exit 0"; else cat "$WORK/dpkg-purge.log"; bad "E: purge failed"; fi
inc dpkg-query -W tlaniapbx >/dev/null 2>&1 && bad "E: package still known to dpkg" || pass "E: package gone from the dpkg database"
inc test -e /installamp && bad "E: /installamp left" || pass "E: /installamp removed"
inc test -e /usr/src/tlaniaPBX && bad "E: /usr/src/tlaniaPBX left" || pass "E: /usr/src/tlaniaPBX gone (install state removed)"
incsh 'ls /var/log/asterisk/tlaniapbx.log* /var/log/asterisk/tlaniapbx_dbug 2>/dev/null | grep -q .' && bad "E: tlaniapbx logs left" || pass "E: tlaniapbx logs removed"
incsh 'crontab -l -u asterisk 2>/dev/null | grep -q ID=tlaniapbx_' && bad "E: tlaniapbx cron jobs left in the asterisk crontab" || pass "E: tlaniapbx cron jobs removed from the asterisk crontab"
inc test -e /etc/cron.hourly/tlaniaPBX -o -e /etc/logrotate.d/tlaniapbx && bad "E: conffiles left" || pass "E: conffiles removed"
grep -q 'asteriskcdrdb' "$WORK/dpkg-purge.log" && pass "E: purge says where the databases stay" || bad "E: no purge message"
inc bash /opt/upgrade-test/state.sh >"$WORK/state-purged.txt" 2>/dev/null
for k in db.users.7001 db.trunks.upgtrunk db.queues_config.7100 db.queues_details.7100 db.cdr.upgtest db.cdr.rows; do
    a=$(grep -m1 "^$k=" "$WORK/state-before-remove.txt" | cut -d= -f2-); b=$(grep -m1 "^$k=" "$WORK/state-purged.txt" | cut -d= -f2-)
    [[ -n $a && $a == "$b" ]] && pass "E: $k kept (databases are never dropped)" || bad "E: $k: '$a' -> '$b'"
done
asha >"$WORK/etc-asterisk-purged.sha"
cmp -s "$WORK/etc-asterisk-before-remove.sha" "$WORK/etc-asterisk-purged.sha" && pass "E: /etc/asterisk byte-identical" || bad "E: /etc/asterisk changed on purge"
inc test -f /etc/tlaniapbx.conf && inc test -f /etc/amportal.conf && pass "E: database credentials kept (/etc/tlaniapbx.conf, /etc/amportal.conf)" || bad "E: credentials removed"
inv >"$WORK/fs-2.txt"; owned >"$WORK/owned-2.txt"
comm -13 "$WORK/fs-0.txt" "$WORK/fs-2.txt" | comm -23 - "$WORK/owned-2.txt" >"$WORK/left-after-purge.txt"
info "E: $(wc -l <"$WORK/left-after-purge.txt") unowned paths left after purge ($WORK/left-after-purge.txt)"
comm -12 "$WORK/generated.txt" "$WORK/left-after-purge.txt" | grep -E '^/var/www/html/admin(/|$)|^/var/lib/asterisk/bin(/|$)|^/usr/sbin/amportal$' >"$WORK/deployed-left.txt"
[[ $(inc cat /opt/victim/file /opt/victim-file 2>/dev/null | tr -d '\r' | tr '\n' ' ') == "keep keep " ]] \
    && pass "E: links planted by asterisk in the purged trees were not followed (targets intact)" || bad "E: a planted link was followed"
[[ ! -s $WORK/deployed-left.txt ]] && pass "E: deployed code removed (web admin tree, AMPBIN, amportal)" || bad "E: deployed code left: $(head -3 "$WORK/deployed-left.txt" | tr '\n' ' ')"

# ---------------------------------------------------------------- F. reinstall after purge
if incsh 'DEBIAN_FRONTEND=noninteractive apt-get install -y /opt/upgrade-test/new.deb' >"$WORK/apt-reinstall-purged.log" 2>&1 \
   && grep -q 'perform installation' "$WORK/apt-reinstall-purged.log" && ! grep -q 'install_amp failed' "$WORK/apt-reinstall-purged.log"; then
    pass "F: reinstall after purge: install_amp ran on the kept databases"
else
    tail -20 "$WORK/apt-reinstall-purged.log"; bad "F: reinstall after purge failed"
fi
apply_conf reinstall-purged >/dev/null || bad "F: retrieve_conf failed"
inc bash /opt/upgrade-test/state.sh >"$WORK/state-reinstall-purged.txt"
for k in db.users.7001 db.trunks.upgtrunk db.queues_config.7100 db.cdr.upgtest secret.AMPDBPASS; do
    a=$(grep -m1 "^$k=" "$WORK/state-before-remove.txt" | cut -d= -f2-); b=$(grep -m1 "^$k=" "$WORK/state-reinstall-purged.txt" | cut -d= -f2-)
    [[ -n $a && $a == "$b" ]] && pass "F: $k intact" || bad "F: $k: '$a' -> '$b'"
done
incsh 'crontab -l -u asterisk 2>/dev/null | grep ID=tlaniapbx_backup_ | sort' >"$WORK/cron-backup-reinstall-purged.txt"
[[ -s $WORK/cron-backup-reinstall-purged.txt ]] && cmp -s "$WORK/cron-backup-before-purge.txt" "$WORK/cron-backup-reinstall-purged.txt" \
    && pass "F: the backup cron lines are back, identical to those before the purge (from the kept backup rows)" \
    || bad "F: backup cron lines after reinstall: '$(tr '\n' ' ' <"$WORK/cron-backup-reinstall-purged.txt")'"
grep -qx 'ast.endpoint.7001=1' "$WORK/state-reinstall-purged.txt" && pass "F: extension 7001 loaded again" || bad "F: 7001 not loaded"
code=$(http http://127.0.0.1/admin/config.php)
[[ $code == 200 ]] && pass "F: /admin/config.php answers 200" || bad "F: /admin/config.php answers $code"
web_dirs F

echo
if [[ $fail -eq 0 ]]; then echo "RESULT: PASS" | tee -a "$WORK/result.txt"; else echo "RESULT: FAIL" | tee -a "$WORK/result.txt"; fi
exit $fail
