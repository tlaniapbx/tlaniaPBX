# shellcheck shell=bash disable=SC2034  # los tests que cargan este archivo leen DEB_*
# Lo cargan las pruebas que verifican el .deb de tlaniapbx construido (sin analizar el spec).
# Los paquetes provienen de $TLANIA_DEB_DIR (exportado por .github/ci/deb13.sh); una prueba que
# los necesita falla, nunca omite, cuando no está definido o falta el paquete.
# deb_open: define DEB (ruta del .deb), DEB_VER (versión de debian/changelog; en el árbol instalado
# /usr/src/tlaniaPBX, que no tiene debian/, el PACKAGE-VERSION que escribió la construcción), DEB_LIST
# (archivo con "<modo> <propietario> <ruta>" por entrada) y DEB_CTL (directorio con los archivos de
# control); define DEB_ERR con el motivo y devuelve 1 cuando no se puede leer el paquete.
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
# deb_entry <ruta>: "<modo> <propietario>" de la entrada (directorios sin la barra final)
deb_entry() {
    awk -v p="$1" '{ q = $3; sub(/\/$/, "", q) } q == p { print $1, $2; exit }' "$DEB_LIST"
}
# deb_cat <ruta>: contenido de un archivo del paquete
deb_cat() {
    dpkg-deb --fsys-tarfile "$DEB" | tar -xOf - ".$1"
}
deb_close() {
    [ -n "${DEB_WORK:-}" ] && rm -rf "$DEB_WORK"
    return 0
}
