#!/bin/bash
# Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
#
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-3.0-or-later
# shellcheck disable=SC2016  # check() evalúa el texto de su condición más tarde, con eval
# UL-058, decisión D3 «Mixto»: tts y digium_phones contienen archivos GPL-2.0-only que no pueden
# combinarse con el framework GPL-3.0-or-later. Mientras sus titulares no concedan «or later», viajan
# en paquetes binarios opcionales que la instalación predeterminada no trae:
#   tlaniapbx-module-tts            /usr/src/tlaniaPBX/tts
#   tlaniapbx-module-digium-phones  /usr/src/tlaniaPBX/digium_phones
# Parte estática: debian/control, debian/rules y los archivos de empaquetado. Parte construida (cuando
# $TLANIA_DEB_DIR está definido, como en .github/ci/deb13.sh): el contenido y los campos de los .deb.
set -u
top=$(cd "$(dirname "$0")/.." && pwd)
pass=0; fail=0
ok()  { pass=$((pass + 1)); echo "PASS: $*"; }
bad() { fail=$((fail + 1)); echo "FAIL: $*"; }
check() { if eval "$2"; then ok "$1"; else bad "$1"; fi; }
ctl=$top/debian/control
# stanza PAQUETE: el párrafo de debian/control de ese paquete binario
stanza() { awk -v p="Package: $1" '$0 == p { on = 1 } on && /^$/ { exit } on' "$ctl"; }
# rel PAQUETE CAMPO: los elementos del campo (con sus líneas de continuación), uno por línea
rel() { stanza "$1" | awk -v f="$2:" '$1 == f { on = 1; sub(/^[^:]*:/, ""); print; next } on && /^ / { print; next } { on = 0 }' \
        | tr ',' '\n' | sed 's/^ *//; s/ *$//' | grep -v '^$'; }
ver=$(dpkg-parsechangelog -l "$top/debian/changelog" -S Version 2>/dev/null)
mods="tts:tlaniapbx-module-tts digium_phones:tlaniapbx-module-digium-phones"

check "changelog version is 2.12.0.51 or later (first version without the GPL-2.0-only modules)" \
    'dpkg --compare-versions "$ver" ge 2.12.0.51'
for d in tlaniapbx-module-tts tlaniapbx-module-digium-phones; do
    check "tlaniapbx Suggests $d (never Depends or Recommends)" \
        'rel tlaniapbx Suggests | grep -qx "$d" && ! { rel tlaniapbx Depends; rel tlaniapbx Recommends; } | grep -qE "^$d( |$)"'
done
for pair in $mods; do
    m=${pair%%:*}; p=${pair#*:}
    check "$p: binary package in debian/control, Architecture: all" '[ "$(stanza "$p" | sed -n "s/^Architecture: //p")" = all ]'
    check "$p: Depends on tlaniapbx of the same version" 'rel "$p" Depends | grep -qxF "tlaniapbx (= \${binary:Version})"'
    for f in Replaces Breaks; do
        check "$p: $f tlaniapbx (<< 2.12.0.51~) (takes over /usr/src/tlaniaPBX/$m on upgrade)" \
            'rel "$p" "$f" | grep -qxF "tlaniapbx (<< 2.12.0.51~)"'
    done
    check "$p: description names the license reason (GPL-2.0-only)" 'stanza "$p" | grep -q "GPL-2.0-only"'
    check "$p: triggers install_amp (activate-noawait tlaniapbx-install-amp)" \
        'grep -qx "activate-noawait tlaniapbx-install-amp" "$top/debian/$p.triggers"'
    check "debian/rules leaves $m out of the tlaniapbx tree" 'grep -qE "^OPTIONAL_MODULES :=.*\b$m\b" "$top/debian/rules"'
done
check "debian/rules filters OPTIONAL_MODULES out of TREE" 'grep -qE "^TREE := \\\$\(filter-out .*\\\$\(OPTIONAL_MODULES\)" "$top/debian/rules"'
check "the CodeMirror lintian override moved with tts" \
    '! grep -q "tts/assets" "$top/debian/tlaniapbx.lintian-overrides" && grep -q "usr/src/tlaniaPBX/tts/assets" "$top/debian/tlaniapbx-module-tts.lintian-overrides"'
check "CI does not install the optional packages on their own (their Depends come from tlaniapbx)" \
    'grep -q "^tlaniapbx-module-tts\b" "$top/.github/ci/noinstall" && grep -q "^tlaniapbx-module-digium-phones\b" "$top/.github/ci/noinstall"'

# ttsprompts («Mensajes de voz sintetizada», GPL-3.0-or-later): opcional por decisión de producto, no por licencia.
# Viaja en tlaniapbx-module-ttsprompts con el mismo mecanismo (fuera del árbol de tlaniapbx, disparador de
# install_amp); el motor Piper y las voces son recomendaciones, y convive con el módulo heredado tts (S9).
tp=tlaniapbx-module-ttsprompts
check "$tp: binary package in debian/control, Architecture: all" '[ "$(stanza "$tp" | sed -n "s/^Architecture: //p")" = all ]'
for d in 'tlaniapbx (= ${binary:Version})' sox; do
    check "$tp: Depends $d" 'rel "$tp" Depends | grep -qxF "$d"'
done
for r in tlania-piper tlania-piper-voices-es-mx; do
    check "$tp: Recommends $r (never Depends)" 'rel "$tp" Recommends | grep -qx "$r" && ! rel "$tp" Depends | grep -q "^$r"'
done
check "$tp: coexists with tlaniapbx-module-tts (no Conflicts, Replaces or Breaks)" \
    '[ -z "$(for f in Conflicts Replaces Breaks; do rel "$tp" "$f"; done)" ]'
check "$tp: triggers install_amp (activate-noawait tlaniapbx-install-amp)" \
    'grep -qx "activate-noawait tlaniapbx-install-amp" "$top/debian/$tp.triggers"'
check "debian/rules leaves ttsprompts out of the tlaniapbx tree" 'grep -qE "^OPTIONAL_MODULES :=.*\bttsprompts\b" "$top/debian/rules"'
# release-beta2 S8: tlaniapbx recomienda ttsprompts (texto a voz de anuncios y directorio con tlania-tts), sin depender
check "tlaniapbx Recommends $tp (never Depends or Suggests)" \
    'rel tlaniapbx Recommends | grep -qx "$tp" && ! { rel tlaniapbx Depends; rel tlaniapbx Suggests; } | grep -qE "^$tp( |$)"'
check "debian/rules links /usr/bin/tlania-tts to the ttsprompts command" \
    'grep -qF "ln -s ../src/tlaniaPBX/ttsprompts/cli/tlania-tts \$(call optpkg,ttsprompts)/usr/bin/tlania-tts" "$top/debian/rules"'
check "ttsprompts/cli/tlania-tts is executable in the tree" '[ -x "$top/ttsprompts/cli/tlania-tts" ]'
check "CI does not install $tp on its own (its Depends come from tlaniapbx)" 'grep -q "^$tp\b" "$top/.github/ci/noinstall"'
check "$tp: no maintainer scripts (remove keeps the module data; see debian/$tp.README.Debian)" \
    '! ls "$top"/debian/"$tp".{preinst,postinst,prerm,postrm} >/dev/null 2>&1'
check "$tp: README.Debian stays under 4096 bytes (dh_compress would install it as README.Debian.gz)" \
    '[ "$(wc -c < "$top/debian/$tp.README.Debian")" -lt 4096 ]'

# licencia de los archivos nuevos de empaquetado (sin cabecera propia): última anotación de REUSE.toml que coincide
reuse_of() {
    python3 -I - "$top/REUSE.toml" "$1" <<'TOML'
import re, sys, tomllib
def rx(g):
    return re.compile(''.join('.*' if t == '**' else '[^/]*' if t == '*' else re.escape(t)
                              for t in re.findall(r'\*\*|\*|[^*]+', g)) + r'\Z')
hit = ''
for a in tomllib.load(open(sys.argv[1], 'rb'))['annotations']:
    paths = a['path'] if isinstance(a['path'], list) else [a['path']]
    if any(rx(p).match(sys.argv[2]) for p in paths):
        h = a['SPDX-FileCopyrightText']
        hit = a['SPDX-License-Identifier'] + ' | ' + ' ; '.join(h if isinstance(h, list) else [h])
print(hit)
TOML
}
for f in debian/tlaniapbx-module-tts.triggers debian/tlaniapbx-module-digium-phones.triggers \
         debian/tlaniapbx-module-tts.lintian-overrides debian/tlaniapbx-module-ttsprompts.triggers \
         debian/tlaniapbx-module-ttsprompts.README.Debian ttsprompts/module.xml; do
    check "$f is GPL-3.0-or-later of Tlania in REUSE.toml" \
        '[ "$(reuse_of "$f")" = "GPL-3.0-or-later | 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>" ]'
done

# paquetes construidos
if [ -n "${TLANIA_DEB_DIR:-}" ]; then
    main=$TLANIA_DEB_DIR/tlaniapbx_${ver}_all.deb
    list() { dpkg-deb -c "$1" | awk '{ print $6 }' | sed 's|^\./|/|; s|/$||'; }
    check "built tlaniapbx present" '[ -f "$main" ]'
    for pair in $mods; do
        m=${pair%%:*}; p=${pair#*:}
        deb=$TLANIA_DEB_DIR/${p}_${ver}_all.deb
        check "tlaniapbx.deb has nothing under /usr/src/tlaniaPBX/$m" '! list "$main" | grep -qE "^/usr/src/tlaniaPBX/$m(/|$)"'
        check "built $p present" '[ -f "$deb" ]'
        [ -f "$deb" ] || continue
        check "$p ships /usr/src/tlaniaPBX/$m/module.xml" 'list "$deb" | grep -qx "/usr/src/tlaniaPBX/$m/module.xml"'
        check "$p ships only $m under /usr/src/tlaniaPBX" \
            '! list "$deb" | grep "^/usr/src/tlaniaPBX/." | grep -vqE "^/usr/src/tlaniaPBX/$m(/|$)"'
        check "$p: every file root:root" '! dpkg-deb -c "$deb" | awk "\$2 != \"root/root\"" | grep -q .'
        check "built tlaniapbx Depends/Recommends never name $p" '! dpkg-deb -f "$main" Depends Recommends | grep -qE "(^|[ ,:])$p(,| |$)"'
    done
    tpdeb=$TLANIA_DEB_DIR/${tp}_${ver}_all.deb
    check "tlaniapbx.deb has nothing under /usr/src/tlaniaPBX/ttsprompts" '! list "$main" | grep -qE "^/usr/src/tlaniaPBX/ttsprompts(/|$)"'
    check "built $tp present" '[ -f "$tpdeb" ]'
    if [ -f "$tpdeb" ]; then
        for f in module.xml install.php uninstall.php functions.inc.php page.ttsprompts.php lib/PiperEngine.php LICENSE; do
            check "$tp ships /usr/src/tlaniaPBX/ttsprompts/$f" 'list "$tpdeb" | grep -qx "/usr/src/tlaniaPBX/ttsprompts/$f"'
        done
        check "$tp ships only ttsprompts under /usr/src/tlaniaPBX" \
            '! list "$tpdeb" | grep "^/usr/src/tlaniaPBX/." | grep -vqE "^/usr/src/tlaniaPBX/ttsprompts(/|$)"'
        check "$tp: every file root:root" '! dpkg-deb -c "$tpdeb" | awk "\$2 != \"root/root\"" | grep -q .'
        check "$tp: no maintainer scripts in the built package" \
            '! dpkg-deb -I "$tpdeb" | grep -qE "^ +[0-9]+ bytes, +[0-9]+ lines +\*? *(preinst|postinst|prerm|postrm)\b"'
        check "$tp: README.Debian explains remove and purge" 'list "$tpdeb" | grep -qx "/usr/share/doc/$tp/README.Debian"'
        check "built tlaniapbx Recommends $tp and never Depends on it" \
            'dpkg-deb -f "$main" Recommends | grep -q "$tp" && ! dpkg-deb -f "$main" Depends | grep -q "$tp"'
        check "$tp ships /usr/bin/tlania-tts -> ../src/tlaniaPBX/ttsprompts/cli/tlania-tts" \
            'dpkg-deb -c "$tpdeb" | grep -qE "^l.* \./usr/bin/tlania-tts -> \.\./src/tlaniaPBX/ttsprompts/cli/tlania-tts$"'
        check "$tp ships the command executable" \
            '[ "$(dpkg-deb -c "$tpdeb" | awk "\$6 == \"./usr/src/tlaniaPBX/ttsprompts/cli/tlania-tts\" { print \$1 }")" = "-rwxr-xr-x" ]'
    fi
    tdeb=$TLANIA_DEB_DIR/tlaniapbx-module-tts_${ver}_all.deb
    [ -f "$tdeb" ] && check "tlaniapbx-module-tts keeps the AGI programs executable" \
        '[ "$(dpkg-deb -c "$tdeb" | awk "\$6 == \"./usr/src/tlaniaPBX/tts/agi-bin/tlania-tts.agi\" { print \$1 }")" = "-rwxr-xr-x" ]'
else
    echo "NOTE: TLANIA_DEB_DIR is not set; only the packaging files were checked"
fi
echo "tests: pass=$pass fail=$fail"
[ "$fail" -eq 0 ]
