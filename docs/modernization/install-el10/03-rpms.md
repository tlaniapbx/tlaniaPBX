# Paso 3: construcción de los RPM de Issabel

Los RPM se construyen en el propio servidor con `rpmbuild` a partir de los
repositorios `tlaniapbx/*` (rama `main`).

## Fuentes

Desde una máquina con los repositorios clonados (rama `main` = `modernization`),
un `git archive` por repositorio:

```sh
for r in config_helpers firstboot framework issabelPBX pbx system my_extension security \
         reports email_admin portknock packetbl agenda endpointconfig2 geoip prosody-auth \
         storage extras panel-issabel5; do
    git -C $r archive --prefix=$r/ HEAD | gzip > src/$r.tar.gz
done
```

Se copian a `/root/issabel-install/src/` en el servidor y se extraen en
`src/tree/`.

## Construcción

Cada spec espera `SOURCES/<nombre>-<versión>.tar.gz` con el directorio
`<nombre>-<versión>/` dentro:

```sh
cd /root/issabel-install
dnf -y install rpm-build 'dnf-command(builddep)'
mkdir -p src/tree rpmbuild/SOURCES
for t in src/*.tar.gz; do tar -C src/tree -xzf "$t"; done
for repo in config_helpers firstboot framework issabelPBX pbx system my_extension security \
            reports email_admin portknock packetbl agenda endpointconfig2 geoip prosody-auth \
            storage extras panel-issabel5; do
    spec=$(ls src/tree/$repo/*.spec)
    nv=$(rpmspec -q --srpm --qf '%{name}-%{version}' "$spec")
    dnf -y builddep "$spec"
    tar -C src/tree --exclude="$repo/.git" --transform "s,^$repo,$nv," \
        -czf "rpmbuild/SOURCES/$nv.tar.gz" "$repo"
    rpmbuild -bb --define "_topdir /root/issabel-install/rpmbuild" "$spec" > "build-$repo.log" 2>&1 \
        || echo "FAILED $repo"
done
```

**No excluir el directorio `build/`** del tarball: `issabelPBX` toma de ahí
`build/5.0/files/issabelpbx.logrotate` y `geoip` toma
`build/4.0/files/geoip-csv-to-dat.cpp`. Con `--exclude=$repo/build` fallan con:

```
cp: cannot stat '.../build/5.0/files/issabelpbx.logrotate': No such file or directory
sed: can't read build/4.0/files/geoip-csv-to-dat.cpp: No such file or directory
```

## Resultado

`rpmbuild/RPMS/noarch` y `rpmbuild/RPMS/x86_64` (sin contar los `-debuginfo` y
`-debugsource`):

```
issabel-agenda-5.0.0-8           issabel-pbx-5.0.0-10
issabel-config_helpers-5.0.0-2   issabel-portknock-5.0.0-1.el10 (x86_64)
issabel-control-panel-5.0.0-4    issabel-prosody-auth-1.0-6
issabel-email_admin-5.0.0-8      issabel-reports-5.0.0-7
issabel-endpointconfig2-5.0.0-6  issabel-security-5.0.0-7
issabel-extras-5.0.0-3           issabel-storage-4.0.0-4
issabel-firstboot-5.0.0-4        issabel-system-5.0.0-16
issabel-framework-5.0.0-15       issabel-geoip-1.6.12-6 (x86_64)
issabel-framework-themes-extra-5.0.0-15
issabel-my_extension-5.0.0-3     issabel-packetbl-1.0-6.el10 (x86_64)
issabelPBX-2.12.0-8
```

Las dependencias de compilación (`gcc`, `libpcap-devel`, `dotconf-devel`,
`libnetfilter_queue-devel`, `ldns-devel`, `GeoIP-devel`...) las instala
`dnf builddep` desde AppStream, CRB y EPEL.
