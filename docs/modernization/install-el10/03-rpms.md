# Paso 3: construcción de los RPM de Tlania

Los RPM se construyen en el propio servidor con `rpmbuild` a partir de los
repositorios `tlaniapbx/*` (rama `main`).

## Fuentes

Desde una máquina con los repositorios clonados (rama `main` = `modernization`),
un `git archive` por repositorio:

```sh
for r in config_helpers firstboot framework tlaniaPBX pbx system my_extension security \
         reports email_admin portknock packetbl agenda endpointconfig2 geoip prosody-auth \
         storage extras tlania-control-panel; do
    git -C $r archive --prefix=$r/ HEAD | gzip > src/$r.tar.gz
done
```

Se copian a `/root/tlania-install/src/` en el servidor y se extraen en
`src/tree/`.

## Construcción

Cada spec espera `SOURCES/<nombre>-<versión>.tar.gz` con el directorio
`<nombre>-<versión>/` dentro:

```sh
cd /root/tlania-install
dnf -y install rpm-build 'dnf-command(builddep)'
mkdir -p src/tree rpmbuild/SOURCES
for t in src/*.tar.gz; do tar -C src/tree -xzf "$t"; done
for repo in config_helpers firstboot framework tlaniaPBX pbx system my_extension security \
            reports email_admin portknock packetbl agenda endpointconfig2 geoip prosody-auth \
            storage extras tlania-control-panel; do
    spec=$(ls src/tree/$repo/*.spec)
    nv=$(rpmspec -q --srpm --qf '%{name}-%{version}' "$spec")
    dnf -y builddep "$spec"
    tar -C src/tree --exclude="$repo/.git" --transform "s,^$repo,$nv," \
        -czf "rpmbuild/SOURCES/$nv.tar.gz" "$repo"
    rpmbuild -bb --define "_topdir /root/tlania-install/rpmbuild" "$spec" > "build-$repo.log" 2>&1 \
        || echo "FAILED $repo"
done
```

**No excluir el directorio `build/`** del tarball: `tlaniaPBX` toma de ahí
`build/5.0/files/tlaniapbx.logrotate` y `geoip` toma
`build/4.0/files/geoip-csv-to-dat.cpp`. Con `--exclude=$repo/build` fallan con:

```
cp: cannot stat '.../build/5.0/files/tlaniapbx.logrotate': No such file or directory
sed: can't read build/4.0/files/geoip-csv-to-dat.cpp: No such file or directory
```

## Resultado

`rpmbuild/RPMS/noarch` y `rpmbuild/RPMS/x86_64` (sin contar los `-debuginfo` y
`-debugsource`):

```
tlania-agenda-5.0.0-8           tlania-pbx-5.0.0-10
tlania-config_helpers-5.0.0-2   tlania-portknock-5.0.0-1.el10 (x86_64)
tlania-control-panel-5.0.0-4    tlania-prosody-auth-1.0-6
tlania-email_admin-5.0.0-8      tlania-reports-5.0.0-7
tlania-endpointconfig2-5.0.0-6  tlania-security-5.0.0-7
tlania-extras-5.0.0-3           tlania-storage-4.0.0-4
tlania-firstboot-5.0.0-4        tlania-system-5.0.0-16
tlania-framework-5.0.0-15       tlania-geoip-1.6.12-6 (x86_64)
tlania-framework-themes-extra-5.0.0-15
tlania-my_extension-5.0.0-3     tlania-packetbl-1.0-6.el10 (x86_64)
tlaniaPBX-2.12.0-8
```

Las dependencias de compilación (`gcc`, `libpcap-devel`, `dotconf-devel`,
`libnetfilter_queue-devel`, `ldns-devel`, `GeoIP-devel`...) las instala
`dnf builddep` desde AppStream, CRB y EPEL.
