# Paso 5: issabelPBX

Con Asterisk y MariaDB corriendo, el `%post` del RPM ejecuta `install_amp`
(unos minutos):

```sh
systemctl is-active asterisk mariadb     # active active
cd /root/issabel-install/rpmbuild/RPMS
dnf -y install noarch/issabelPBX-*.rpm
```

Salida esperada del `%post`:

```
asterisk is up and running
mariadb is up and running
perform installation
...
Installing new IssabelPBX files..OK (199 files copied, 0 skipped)
Checking ODBC DSNs in /etc/odbc.ini..added
...
Generating AMP configs..OK
```

Si Asterisk o MariaDB no están activos, el `%post` no instala y deja el archivo
`/installamp`; entonces se ejecuta a mano:
`/usr/src/issabelPBX/framework/install_amp --dbuser=root --installdb --scripted`.

Verificación:

```sh
test -e /installamp && echo "install_amp pendiente"
mariadb -N -e "select count(*) from asterisk.modules where enabled=1"   # 60
asterisk -rx "dialplan show" | tail -1    # -= 382 extensions (1998 priorities) in 144 contexts. =-
```
