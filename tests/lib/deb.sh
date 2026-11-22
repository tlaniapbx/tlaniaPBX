# shellcheck shell=bash disable=SC2034  # DEB_* are read by the sourcing tests
# Sourced by the tests that assert on the built tlaniapbx .deb (no spec parsing).
# The packages come from $TLANIA_DEB_DIR (exported by .github/ci/deb13.sh); a test that
# needs them fails, never skips, when it is unset or the package is missing.
# deb_open: sets DEB (path of the .deb), DEB_VER (debian/changelog version; in the installed
# tree /usr/src/tlaniaPBX, which has no debian/, the PACKAGE-VERSION the build wrote), DEB_LIST
# (file with "<mode> <owner> <path>" per entry) and DEB_CTL (directory with the control files);
# sets DEB_ERR to the reason and returns 1 when the package cannot be read.
deb_open() {
    local top
    top=$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)
    if [ -z "${TLANIA_DEB_DIR:-}" ]; then
        DEB_ERR="TLANIA_DEB_DIR is not set (directory of the built .deb packages)"; return 1
    fi
    if [ -f "$top/debian/changelog" ]; then
        DEB_VER=$(dpkg-parsechangelog -l "$top/debian/changelog" -S Version 2>/dev/null) \
            || { DEB_ERR="cannot read $top/debian/changelog"; return 1; }
    else
        DEB_VER=$(cat "$top/PACKAGE-VERSION" 2>/dev/null) || { DEB_ERR="no debian/changelog or PACKAGE-VERSION in $top"; return 1; }
    fi
    DEB=$TLANIA_DEB_DIR/tlaniapbx_${DEB_VER}_all.deb
    [ -f "$DEB" ] || { DEB_ERR="built package $DEB not found"; return 1; }
    DEB_ERR=
    DEB_WORK=$(mktemp -d)
    DEB_LIST=$DEB_WORK/list
    DEB_CTL=$DEB_WORK/ctl
    dpkg-deb -c "$DEB" | awk '{ p = $6; for (i = 7; i <= NF; i++) p = p " " $i; sub(/^\./, "", p); print $1, $2, p }' > "$DEB_LIST" \
        || { DEB_ERR="dpkg-deb -c $DEB failed"; return 1; }
    dpkg-deb -e "$DEB" "$DEB_CTL" || { DEB_ERR="dpkg-deb -e $DEB failed"; return 1; }
}
# deb_entry <path>: "<mode> <owner>" of the entry (directories without the trailing slash)
deb_entry() {
    awk -v p="$1" '{ q = $3; sub(/\/$/, "", q) } q == p { print $1, $2; exit }' "$DEB_LIST"
}
# deb_cat <path>: content of a file of the package
deb_cat() {
    dpkg-deb --fsys-tarfile "$DEB" | tar -xOf - ".$1"
}
deb_close() {
    [ -n "${DEB_WORK:-}" ] && rm -rf "$DEB_WORK"
    return 0
}
