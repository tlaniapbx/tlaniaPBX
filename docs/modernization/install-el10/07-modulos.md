# Paso 7: módulos de Issabel

Con Asterisk, MariaDB, Apache y PHP-FPM activos, los `%post` de los módulos
fusionan sus menús y ejecutan sus scripts de instalación directamente (en Docker se
difieren al primer arranque porque ahí no hay servicios durante la construcción de
la imagen).

## Antes: no usar los repositorios Issabel EL8

`issabel-framework` hasta 5.0.0-15 instalaba `/etc/yum.repos.d/Issabel.repo` e
`Issabel5.repo` (repositorios de **EL8**) habilitados. Al instalar `issabel-security`
(que requiere `issabel-portknock`) `dnf` intentó bajar `issabel-portknock-4.0.0-2`
de EL8 y solo lo impidió la política criptográfica de EL10:

```
error: Verifying a signature, but no certificate was provided:
  ... signature relies on legacy cryptography ... SHA1 is not considered secure
Error: FALLÓ la verificación de GPG
```

Corregido en issabel-framework 5.0.0-16 (ya no instala esos archivos; al actualizar
se borran). Comprobación:

```sh
ls /etc/yum.repos.d/ | grep -i issabel || echo "sin repositorios Issabel"
```

## Instalación (en este orden, con los RPM locales)

`issabel-security` requiere `issabel-portknock`: se instala el RPM local en la misma
transacción.

```sh
cd /root/issabel-install/rpmbuild/RPMS
dnf -y install noarch/issabel-pbx-*.rpm noarch/issabel-system-*.rpm \
    noarch/issabel-my_extension-*.rpm noarch/issabel-reports-*.rpm \
    noarch/issabel-security-*.rpm x86_64/issabel-portknock-5*.el10.x86_64.rpm
dnf -y install noarch/issabel-agenda-*.rpm noarch/issabel-email_admin-*.rpm \
    noarch/issabel-endpointconfig2-*.rpm
dnf -y install x86_64/issabel-geoip-1*.x86_64.rpm noarch/issabel-prosody-auth-*.rpm \
    noarch/issabel-storage-*.rpm noarch/issabel-extras-*.rpm \
    x86_64/issabel-packetbl-1*.el10.x86_64.rpm noarch/issabel-control-panel-*.rpm
rpm -qa 'issabel*' | wc -l     # 19 (más issabelPBX)
```

`dnf` trae de EPEL/AppStream/Remi: fail2ban, prosody, cyrus-imapd, postfix,
php-pecl-imap (Remi), GeoIP, kea, etc.

## Verificación: todas las páginas del menú

Recorrido de las 83 entradas de `menu.db` como `admin` (mismo script que
`docker/tests/gui_modules_test.sh`, adaptado para leer la contraseña de
`credentials.txt`): cada página debe responder 200, no mostrar el formulario de
login ni texto de error PHP/SQL, y no agregar líneas de error a los logs de
PHP-FPM, Apache ni issabelPBX.

```
RESUMEN: PASS=83 FAIL=0
```

Nota sobre el script: comprobar el login con `curl ... | grep -q Logout` bajo
`set -o pipefail` falla aunque el login funcione (grep termina antes y curl recibe
SIGPIPE en páginas grandes); se guarda la página en un archivo y luego se busca.
