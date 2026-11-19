# Paso 4: MariaDB 11.8 y paquetes base (framework)

## MariaDB 11.8

AppStream de EL10 trae dos versiones: `mariadb-server` (10.11) y
`mariadb11.8-server`. Los RPM de Issabel aceptan cualquiera
(`mariadb-server or mariadb-server-any`); si no se elige, `dnf` instala la 10.11.
Para usar la 11.8 (la versión objetivo) hay que instalarla antes:

```sh
dnf -y install mariadb11.8-server mariadb11.8
systemctl enable --now mariadb
mariadb --version     # mariadb from 11.8.8-MariaDB ...
```

El usuario `root` de MariaDB entra por socket (`unix_socket`) sin contraseña
hasta el paso 6.

## Framework, firstboot y config_helpers

```sh
cd /root/issabel-install/rpmbuild/RPMS
dnf -y install noarch/issabel-framework-5*.rpm noarch/issabel-firstboot-*.rpm \
    noarch/issabel-config_helpers-*.rpm
```

`dnf` trae Apache, `mod_ssl`, PHP 8.5.12 de Remi (php-fpm, gd, intl, mbstring,
mysqlnd, pdo, soap, sodium, xml...), sudo, sqlite y perl. El `%post` del
framework:

- crea el usuario `asterisk` si no existe (aquí ya existía, ver paso 2);
- configura Apache (`/etc/httpd/conf.d/issabel.conf`: `User/Group asterisk`) y
  PHP-FPM (`user = asterisk`, `listen.acl_users = asterisk,apache`);
- crea las bases SQLite en `/var/www/db` (`acl.db`, `menu.db`, `settings.db`...);
- crea `/etc/issabel.conf` (0600, `asterisk`) con `amiadminpwd`, `cyrususerpwd` y
  `pbxapijwtsecret`, y el usuario `admin` en `/etc/asterisk/manager.conf`;
- habilita `httpd`, `php-fpm` e `issabel-firstboot`.

Mensaje esperado (instalación nueva): `WARN: database settings already exists,
renaming to settings_<fecha>...`. No es un error: el instalador encuentra la
`settings.db` que creó un paso anterior del mismo `%post` y la conserva renombrada.

```sh
systemctl enable --now php-fpm httpd
```

## SELinux: la web devuelve 500

Con SELinux en `enforcing`, `https://<servidor>/` responde **500**:

```
AH01071: Got error 'PHP message: PHP Fatal error:  Uncaught  --> Smarty: unable to create directory /var/www/html/var/templates_c <--
```

PHP-FPM corre en el dominio `httpd_t` y `/var/www/html` tiene la etiqueta
`httpd_sys_content_t` (solo lectura para `httpd_t`). En `/var/log/audit/audit.log`:

```
avc:  denied  { write } for comm="php-fpm" name="var" scontext=system_u:system_r:httpd_t:s0
      tcontext=system_u:object_r:httpd_sys_content_t:s0 tclass=dir permissive=0
```

Issabel necesita escribir en varios lugares (`/var/www/db`, `/var/www/html/var`,
respaldos...), ejecutar ayudantes con `sudo` y conectarse a MariaDB y a la AMI
desde PHP. La política para eso está en preparación (ver
[SELinux](selinux.md)). Mientras tanto, **solo los dominios de Apache/PHP y de
Asterisk** quedan en modo permisivo; el resto del sistema sigue en `enforcing` y los
rechazos de esos dominios se siguen registrando para construir la política:

```sh
semanage permissive -a httpd_t
semanage permissive -a asterisk_t
semanage permissive -l            # httpd_t, asterisk_t
```

Para depurar SELinux también se registran los accesos `dontaudit`:
`semodule -DB` (volver con `semodule -B`).

Verificación: `curl -sk https://localhost/ | grep -c input_user` → `1` (página de
login).
