#!/usr/bin/env bash
#
# Verificación de compilación EL10 desde extracción limpia para la serie de parches
# de DAHDI Linux 3.4.0 (patches/dahdi-3.4.0-modern-kernels).
#
# Lanza un contenedor AlmaLinux 10 desechable con los headers de kernel-devel de EL10,
# extrae el tarball original sin modificar, aplica toda la
# serie en orden y compila los módulos. Es la misma evidencia que acepta el
# pipeline de modernización para TD-13: salida 0 más archivos .ko
# generados (los .ko NO se cargan aquí: solo se verifica la compilación).
#
# Usage: bash framework/tests/dahdi_el10_build_test.sh
# Requiere: docker (usa sudo automáticamente cuando hace falta), acceso a la red
# para el dnf install del contenedor.
# Prints one PASS/FAIL line per assertion; exits 1 when any fails.

here=$(cd "$(dirname "$0")" && pwd)
repo_root=$(cd "$here/../.." && pwd)
patches_dir="$repo_root/patches/dahdi-3.4.0-modern-kernels"
tarball="$repo_root/../assets/dahdi-3.4.0-modern-kernels/dahdi-linux-3.4.0.tar.gz"

image="almalinux/10-init:10.2"
cname="dahdi-el10-test-$$"
expected_ko=33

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

cleanup() {
	$DOCKER rm -f "$cname" >/dev/null 2>&1
	rm -rf "$tmp"
}
trap cleanup EXIT

tmp=$(mktemp -d)

# Localiza un cliente docker que funcione (con sudo como respaldo según la convención del workspace).
DOCKER=${DOCKER:-docker}
if ! $DOCKER info >/dev/null 2>&1; then
	if sudo -n docker info >/dev/null 2>&1; then
		DOCKER="sudo docker"
	else
		DOCKER="docker" # conservar el mensaje de error original de abajo
	fi
fi
$DOCKER info >/dev/null 2>&1
check "docker client available" $? "run: $DOCKER info"

[ -f "$patches_dir/series" ]
check "series file present ($patches_dir/series)" $?

[ -f "$tarball" ]
check "upstream tarball present ($tarball)" $?
[ $failures -gt 0 ] && exit 1

# El checksum del tarball está fijado en el directorio de la serie; se verifica cuando es posible.
if command -v sha256sum >/dev/null 2>&1; then
	want=$(awk '$2 ~ /dahdi-linux-3.4.0.tar.gz$/ {print $1}' "$patches_dir/SHA256SUMS")
	got=$(sha256sum "$tarball" | awk '{print $1}')
	[ -n "$want" ] && [ "$want" = "$got" ]
	check "tarball sha256 matches SHA256SUMS" $? "want=$want got=$got"
fi

# Todo parche referenciado por la serie debe existir.
missing=""
while read -r p; do
	[ -z "$p" ] && continue
	[ -f "$patches_dir/patches/$p" ] || missing="$missing $p"
done < "$patches_dir/series"
[ -z "$missing" ]
check "all patches referenced by series exist" $? "missing:$missing"

# Contenedor de compilación desechable (los montajes son de solo lectura).
$DOCKER run -d --name "$cname" \
	-v "$(cd "$(dirname "$tarball")" && pwd)":/assets:ro \
	-v "$patches_dir":/repo-patches:ro \
	"$image" sleep infinity >/dev/null
check "container started ($cname)" $?
[ $failures -gt 0 ] && exit 1

$DOCKER exec "$cname" sh -c \
	'dnf install -y kernel-devel make gcc patch tar gzip wget elfutils-libelf-devel >/dev/null 2>&1'
check "kernel-devel + toolchain installed" $?

# Extracción limpia -> aplicar toda la serie -> make modules, todo dentro del
# contenedor. Códigos de salida distintos corresponden a fallos distintos más abajo.
cat > "$tmp/build.sh" <<'EOS'
set -u
ksrc_dir=$(ls /usr/src/kernels 2>/dev/null | head -1)
[ -n "$ksrc_dir" ] || { echo ERR_NO_KERNELS_DIR; exit 2; }
mkdir -p "/lib/modules/$(uname -r)"
ln -sfn "/usr/src/kernels/$ksrc_dir" "/lib/modules/$(uname -r)/build"
mkdir -p /build || exit 3
cd /build || exit 3
tar xzf /assets/dahdi-linux-3.4.0.tar.gz || { echo ERR_TAR; exit 4; }
cd dahdi-linux-3.4.0 || exit 5
while read -r p; do
	[ -z "$p" ] && continue
	echo "APPLY $p"
	patch -p1 -N --batch < "/repo-patches/patches/$p" >/dev/null 2>&1 || {
		echo "ERR_PATCH $p"
		exit 6
	}
done < /repo-patches/series
make modules "KSRC=/usr/src/kernels/$ksrc_dir" > /build/build.log 2>&1 || {
	echo ERR_MAKE
	tail -30 /build/build.log
	exit 7
}
nko=$(find /build/dahdi-linux-3.4.0 -name '*.ko' | wc -l)
echo "KOCOUNT $nko"
find /build/dahdi-linux-3.4.0 -name '*.ko' -printf '%f\n' | sort
[ -f /build/dahdi-linux-3.4.0/drivers/dahdi/dahdi.ko ] || { echo ERR_NO_DAHDI_KO; exit 8; }
echo "KVER $ksrc_dir"
EOS

$DOCKER exec -i "$cname" sh -s < "$tmp/build.sh" > "$tmp/out.log" 2>&1
rc=$?

case $rc in
	0) check "full series applies + make modules exits 0 (fresh extract)" 0 ;;
	2) check "full series applies + make modules exits 0 (fresh extract)" 1 "no /usr/src/kernels in container" ;;
	3) check "full series applies + make modules exits 0 (fresh extract)" 1 "mkdir /build failed" ;;
	4) check "full series applies + make modules exits 0 (fresh extract)" 1 "tar extract failed" ;;
	5) check "full series applies + make modules exits 0 (fresh extract)" 1 "missing dahdi-linux-3.4.0 dir" ;;
	6) check "full series applies + make modules exits 0 (fresh extract)" 1 "$(grep '^ERR_PATCH' "$tmp/out.log" | head -1) failed to apply" ;;
	7) check "full series applies + make modules exits 0 (fresh extract)" 1 "make modules failed: $(grep -m1 -B1 'Error' "$tmp/out.log" | tr '\n' ' ')" ;;
	8) check "full series applies + make modules exits 0 (fresh extract)" 1 "dahdi.ko not generated" ;;
	*) check "full series applies + make modules exits 0 (fresh extract)" 1 "unexpected exit $rc" ;;
esac

nko=$(sed -n 's/^KOCOUNT //p' "$tmp/out.log")
kver=$(sed -n 's/^KVER //p' "$tmp/out.log")
[ -n "$nko" ] && [ "$nko" -eq "$expected_ko" ]
check "generated .ko count == $expected_ko (got ${nko:-none}, kernel ${kver:-?})" $?

grep -q '^APPLY 7200' "$tmp/out.log"
check "7200 from_timer RHEL backport is part of the series" $?

echo "---- .ko generated ----"
sed -n '/^KOCOUNT/,$p' "$tmp/out.log" | grep -v '^KOCOUNT\|^KVER\|^APPLY' | sed 's/^/  /'

[ "$failures" -eq 0 ] && echo "ALL PASS" || echo "FAILURES: $failures"
exit $((failures > 0 ? 1 : 0))
