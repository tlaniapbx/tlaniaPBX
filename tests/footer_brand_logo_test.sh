#!/bin/bash
# Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
#
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-3.0-or-later
# Las imágenes de marca de la PBX (pie de página y diálogo de acceso) deben ser el logo de Tlania,
# no el heredado del proyecto de origen. Se comparan contra las sumas MD5 conocidas de ese arte
# y se comprueba que conserven la medida que esperan mainstyle.css y pbxlib.js.
# Uso: bash tests/footer_brand_logo_test.sh
set -u
root=$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)
img=$root/framework/amp_conf/htdocs/admin/images
fail=0
check() { # archivo suma_heredada ancho alto
  local f=$img/$1 sum dims
  [ -f "$f" ] || { echo "FAIL $1: no existe"; fail=1; return; }
  sum=$(md5sum "$f" | cut -d' ' -f1)
  if [ "$sum" = "$2" ]; then echo "FAIL $1: sigue siendo el logo heredado"; fail=1; else echo "ok   $1: no es el logo heredado"; fi
  dims=$(python3 -I -c 'import struct,sys;d=open(sys.argv[1],"rb").read(24);print("%dx%d"%struct.unpack(">II",d[16:24]))' "$f")
  if [ "$dims" = "$3x$4" ]; then echo "ok   $1: mide $dims"; else echo "FAIL $1: mide $dims, se esperaba $3x$4"; fail=1; fi
}
check tlaniapbx_small.png 033f00924492fbcad629a9d19beda29a 244 81
check tlaniapbx.png 317eff7c692582e66963dc43a1878ebe 67 81
grep -q "imageUrl: './images/tlaniapbx_small.png'" "$root/framework/amp_conf/htdocs/admin/assets/js/pbxlib.js" \
  && echo "ok   pbxlib.js usa tlaniapbx_small.png" || { echo "FAIL pbxlib.js ya no usa tlaniapbx_small.png"; fail=1; }
exit $fail
