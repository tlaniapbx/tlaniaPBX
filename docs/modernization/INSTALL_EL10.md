# Instalación de Tlania en AlmaLinux 10

> **Histórico.** La línea AlmaLinux 10/RPM quedó congelada en la etiqueta `el10-final`. Tlania se
> empaqueta ahora para Debian 13 (paquete `.deb` `tlaniapbx`, directorio `debian/`; ver
> *Compilar e instalar* en el README). Esta guía y `install-el10/` describen esa línea.

Guía de instalación del stack modernizado: AlmaLinux 10 x86_64, PHP 8.5 (compatible
con PHP 8.3/8.4 de AppStream), Asterisk 24 LTS, MariaDB 11.8 y los paquetes RPM de
los repositorios `tlaniapbx/*` (rama `main`).

Lo descrito aquí está validado en el laboratorio Docker (imágenes `tlania/*:alma10`,
que instalan los mismos RPM con `dnf`) con las pruebas indicadas al final.

## 1. Requisitos

- AlmaLinux 10 x86_64 (instalación mínima), 2 GB de RAM o más, 20 GB de disco.
- Acceso a los repositorios de AlmaLinux, EPEL 10 y, si se quiere PHP 8.5, Remi.
- SELinux en `enforcing` está soportado (tlania-framework >= 5.0.0-17, ver
  `install-el10/selinux.md`).
- Instalación detallada paso a paso, probada en un servidor real:
  `install-el10/README.md`.

## 2. Repositorios

```sh
dnf -y install epel-release dnf-plugins-core
dnf config-manager --set-enabled crb

# Opcional: PHP 8.5 de Remi (sin esto se usa el PHP 8.3 de AppStream)
dnf -y install https://rpms.remirepo.net/enterprise/remi-release-10.rpm
dnf -y module enable php:remi-8.5
```

**No use los repositorios Issabel EL8** (`issabel-cinco-*`): su clave GPG está
firmada con SHA1, que la política criptográfica de EL10 rechaza (`GPG check
FAILED`), y sus paquetes están compilados para EL8. Todo lo que se tomaba de ahí
está incluido en los paquetes nuevos o tiene un reemplazo (sección 6).

## 3. Asterisk 24

Asterisk no está empaquetado para EL10; se compila desde las fuentes oficiales:

```sh
dnf -y install gcc gcc-c++ make patch bzip2 diffutils file pkgconf-pkg-config python3 \
    libedit-devel jansson-devel libuuid-devel sqlite-devel libxml2-devel openssl-devel \
    ncurses-devel libsrtp-devel speexdsp-devel spandsp-devel libcurl-devel unixODBC-devel \
    uriparser-devel libxslt-devel
V=24.0.0
curl -fsSLO https://downloads.asterisk.org/pub/telephony/asterisk/releases/asterisk-$V.tar.gz
curl -fsSLO https://downloads.asterisk.org/pub/telephony/asterisk/releases/asterisk-$V.sha256
sha256sum -c asterisk-$V.sha256 && tar xzf asterisk-$V.tar.gz && cd asterisk-$V
./configure --libdir=/usr/lib64 --with-pjproject-bundled --with-jansson-bundled=no
make menuselect.makeopts
menuselect/menuselect --disable BUILD_NATIVE --enable app_confbridge --enable app_mixmonitor \
    --enable res_fax --enable res_fax_spandsp --enable cdr_adaptive_odbc --enable res_odbc \
    --enable func_odbc menuselect.makeopts
make -j"$(nproc)" && make install
make samples && make install-logrotate
restorecon -R /etc/asterisk /var/lib/asterisk /var/spool/asterisk /var/log/asterisk /usr/lib64/asterisk
```

`make install` no crea el servicio de systemd ni el usuario: ver
`install-el10/02-asterisk.md` (usuario `asterisk`, `asterisk.service`, etiquetas
SELinux). Si la red tiene una ruta IPv6 sin salida a Internet, la descarga de
pjproject falla: ver `install-el10/01-repositorios.md`.

`install_amp` acepta Asterisk 21 a 24 y rechaza 25 o superior. chan_sip ya no existe:
las extensiones y troncales son PJSIP.

## 4. Paquetes Tlania

Se construyen con `rpmbuild -ba <repo>/*.spec` y se instalan con `dnf` (nunca con
`rpm --nodeps`), en este orden:

| Orden | Paquete | Repo |
|---|---|---|
| 0 | `mariadb11.8-server` (antes que todo: si no, `dnf` elige MariaDB 10.11) | AppStream |
| 1 | `tlania-framework`, `tlania-firstboot`, `tlania-config_helpers` | framework, firstboot, config_helpers |
| 2 | `tlaniaPBX` | tlaniaPBX |
| 3 | `tlania-pbx`, `tlania-system`, `tlania-my_extension`, `tlania-reports`, `tlania-security`, `tlania-portknock` | pbx, system, my_extension, reports, security, portknock |
| 4 | `tlania-agenda`, `tlania-email_admin`, `tlania-endpointconfig2` | agenda, email_admin, endpointconfig2 |
| 5 | `tlania-geoip`, `tlania-prosody-auth`, `tlania-storage`, `tlania-extras`, `tlania-portknock`, `tlania-packetbl`, `tlania-control-panel` | repos del mismo nombre, tlania-control-panel |

Las dependencias opcionales se declaran como `Recommends`: `dnf` las instala si el
repositorio que las trae (EPEL, CRB o Remi) está habilitado, y la instalación no
falla si faltan.

## 5. Primer arranque

1. `systemctl enable --now mariadb asterisk httpd php-fpm`.
2. Ejecute `install_amp --dbuser=root --installdb --scripted` desde
   `/usr/src/tlaniaPBX/framework` (unos 5 minutos): crea la base `asterisk` e instala los
   módulos de tlaniaPBX. En el laboratorio lo hace el servicio de primer arranque
   de la imagen.
3. Defina las contraseñas con `tlania-admin-passwords` (administrador web, MariaDB,
   AMI): en la consola al reiniciar, o sin consola con `--cli init` y las variables
   `TLANIA_MARIADB_PASSWORD` / `TLANIA_ADMIN_PASSWORD`
   (`install-el10/06-contrasenas.md`). No quedan contraseñas por defecto.
4. Entre a `https://<servidor>/` con el usuario `admin`.

## 6. Funciones opcionales y reemplazos en EL10

| Función | En EL10 | Cómo activarla |
|---|---|---|
| Exportación PDF de los reportes | TCPDF 6.11.4 incluido en el framework (`libs/tcpdf`) | Nada: funciona al instalar |
| Gráficos (correo, reportes) | Chart.js 4.6.1 incluido en el framework (`libs/js/chart.js`); JpGraph se retiró | Nada: se dibujan en el navegador |
| Texto a voz (módulo TTS, recordatorios de agenda) | `flite` 2.2 de EPEL; festival no existe en EL10 | `dnf install flite`; en TTS elija el motor `flite` |
| Let's Encrypt | `certbot` y `python3-certbot-apache` 5.x de EPEL | `dnf install certbot python3-certbot-apache`; luego Seguridad → Let's Encrypt |
| Fax (PDF → TIFF) | `ghostscript` y `libtiff-tools` (CRB) | `dnf install ghostscript libtiff-tools` |
| IMAP desde PHP (correo, respaldos) | `php-pecl-imap` de Remi (`php-imap` no existe en EL10) | Habilitar Remi y `dnf install php-pecl-imap` |
| Antispam | `spamassassin` de EPEL | `dnf install spamassassin` |
| GeoIP en el firewall | `php-pecl-geoip` y `GeoIP` (EPEL) | `dnf install php-pecl-geoip GeoIP` |

**No disponibles en EL10:**

- **festival**: Red Hat no lo distribuye en RHEL 10. Use `flite`.
- **Mailman** (listas de correo): no hay paquete de Mailman 2 ni 3 para EL10. El
  módulo `email_list` muestra las listas ya guardadas con un aviso y no crea nuevas.
- **DAHDI** y tarjetas analógicas o E1: no hay módulos de kernel para EL10. Use
  gateways SIP.
- **chan_sip**: Asterisk 24 ya no lo incluye; las extensiones y troncales SIP son
  PJSIP. IAX2 (`chan_iax2`) sigue disponible.

## 7. Bibliotecas incluidas

El framework trae sus bibliotecas de terceros dentro del paquete; ningún paquete
del sistema las reemplaza.

| Biblioteca | Versión | Licencia | Ruta (bajo `/var/www/html`) |
|---|---|---|---|
| Smarty | 5.8.5 | LGPL-3.0 | `libs/smarty/` |
| TCPDF | 6.11.4 | LGPL-3.0-or-later | `libs/tcpdf/` |
| Chart.js | 4.6.1 | MIT | `libs/js/chart.js/` |
| jQuery | 3.7.1 | MIT | `libs/js/jquery/` |
| jQuery UI (y sus 24 temas) | 1.14.2 | MIT | `libs/js/jquery/` |
| Bootstrap (JavaScript) | 3.4.1 | MIT | `themes/{tania,tania2,tania3,farsi_rtl}/js/` |
| jQuery Validation | 1.22.1 | MIT | `themes/{tania,tania2,tania3,farsi_rtl}/js/` |
| Timepicker Addon, BlockUI, colResizable, jQuery Easing | 1.6.3, 2.70, 1.6, 1.4.1 | MIT | `libs/js/jquery/` |

El CSS `bootstrap.css` de los temas es una compilación propia del tema Neon (basada
en Bootstrap 3.1) y no se reemplazó. tlaniaPBX (`/admin`) trae su propio jQuery.

Cada carpeta tiene un archivo `VERSION` o `README.tlania` con el origen y el
sha256 del archivo publicado.

## 8. Verificación

- `asterisk -rx "core show version"` muestra 24.x, y `asterisk -rx "pjsip show endpoints"`
  lista las extensiones.
- `runuser -u asterisk -- /var/lib/asterisk/bin/retrieve_conf` termina con código 0 y
  el dialplan no contiene `Macro(`.
- Todas las páginas del menú cargan sin errores de PHP (`/var/log/php-fpm/www-error.log`)
  ni de JavaScript en el navegador.
- Las llamadas generan CDR y CEL en `asteriskcdrdb` (vía ODBC).

Resultados de las pruebas del laboratorio: `TEST_RESULTS.md`. Actualización de
instalaciones existentes y migración desde Tlania/FreePBX anteriores:
`MIGRATION_GUIDE.md`.
