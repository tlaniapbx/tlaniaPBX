# Batería de pruebas en un servidor real

Pruebas de punta a punta de un Tlania **instalado en un servidor** (no en Docker):
Debian 13 es la plataforma objetivo y AlmaLinux 10 sigue soportado como línea base.
Se ejecutan desde otra máquina por SSH; en el servidor todo corre bajo
`$TLANIA_INSTALL_DIR/t45` (por defecto `/root/tlania-install/t45`; en un servidor
instalado antes del cambio de nombre y aún no migrado, exporte `TLANIA_INSTALL_DIR`
con el directorio de trabajo anterior).

La capa de plataforma se elige en el servidor a partir de `/etc/os-release`
(`lib.sh`): gestor de paquetes, rutas de logs, herramientas de Cyrus, paquete de
webmail y sistema de control de acceso obligatorio (SELinux en EL, AppArmor en
Debian). Un sistema que no sea Debian ni EL detiene la etapa con `ABORT`. En Debian
con Tlania instalado, el log de correo, el log de errores de Apache, el directorio de
las herramientas de Cyrus (el de `bin.reconstruct`) y la consulta de paquetes salen de
la capa de plataforma del servidor (`/usr/share/tlania/platform.sh`, paquete
`tlania-config-helpers`); si la capa existe pero no se puede leer, la etapa se detiene con
`ABORT`. En un Debian sin Tlania (la base de docker) se usan los mismos valores escritos en
`lib.sh`. `tests/real_server_lib_test.sh` comprueba los tres casos.

## Requisitos

- El servidor instalado con Tlania (deja `$TLANIA_INSTALL_DIR/{credentials.txt,web.sh}`
  y `test.env`). Sin Tlania instalado, las etapas que lo necesitan se detienen con
  `ABORT: Tlania is not installed on this server (...)` y código de salida 3: nunca
  pasan en silencio.
- Un usuario con `sudo` en el servidor y `sshpass` en la máquina local; `go`
  (opcional) para la prueba de portknock.
- El destino y las credenciales llegan solo por el entorno, nunca por la línea de
  comandos ni desde el repositorio:

| Variable | Uso |
|---|---|
| `VM` | Dirección del servidor (obligatoria) |
| `VMUSER` | Usuario con `sudo` en el servidor (obligatoria) |
| `SSHPASS_FILE` | Archivo 0600 con la contraseña de SSH/sudo (o bien `SSHPASS` exportada) |
| `VMPORT` | Puerto SSH si no es el 22 |
| `VMSSHOPTS` | Opciones extra de `ssh`, por ejemplo un `UserKnownHostsFile` propio |
| `TLANIA_INSTALL_DIR` | Directorio de trabajo en el servidor |
| `PSTN`, `PSTN_NUMBER`, `TRUNK` | Llamada saliente real de la etapa 05 (solo con `PSTN=1`) |
| `T05`, `T11` | Limitan las etapas 05 y 11 a los escenarios o secciones indicados |

```sh
umask 077; printf '%s\n' '<contraseña ssh/sudo>' > ~/.tlania-ssh   # nunca en la línea de comandos
VM=<servidor> VMUSER=<usuario-con-sudo> SSHPASS_FILE=~/.tlania-ssh ./vm.sh          # toda la batería
VM=... VMUSER=... SSHPASS_FILE=... ./vm.sh setup 00 01 11 10 09                      # servicios (etapa 11)
VM=... VMUSER=... SSHPASS_FILE=... PSTN=1 PSTN_NUMBER=<número> TRUNK=<troncal> T05=outbound ./vm.sh setup 00 01 02 04 05 09
# la troncal debe poder marcar: con servidor (el contacto del AOR). Una troncal solo de entrada (la pasarela se
# registra con nosotros) no marca ("Could not create dialog to invalid URI").
```

`vm.sh` termina con una línea `== stages (...)` con el código de salida de cada etapa
(0 = pasó, 3 = Tlania no instalado) y devuelve 0 solo si todas pasaron.

## Etapas

Orden de la batería (el predeterminado de `vm.sh`): `setup 00 01 02 03 04 05 06 11 10 09`.

| Etapa | Contenido |
|---|---|
| setup | Instala con el gestor de paquetes del servidor (`apt-get` en Debian, `dnf` en EL) las dependencias de compilación y las herramientas que usan las etapas, compila SIPp 3.7.3 desde el tarball fijado (SHA-256 comprobado en local) y sube las etapas y los escenarios XML (incluido `../sipp/uac_call.xml`, el de la etapa 03) |
| 00 | Marca de inicio (época en `t45/start`, ventana de la etapa 10; en Debian también se escribe en el journal con la etiqueta `tlania-battery`) y comprobación de SIPp; informa si Tlania está instalado |
| 01 | Extensiones GUITEST 7901-7903 y 7905-7907 creadas por la GUI de tlaniaPBX (7904 queda libre para un teléfono físico: `PHONE_EXT`, que ninguna etapa crea, cambia ni borra) |
| 02 | Registro con autenticación y rechazo de clave errónea |
| 03 | Llamada interna, CDR/CEL y grabación |
| 04 | Objetos por la GUI: grupo, cola, conferencia, IVR, anuncio, horarios, día/noche, DISA, callback, sígueme, paginación, ruta saliente GUITEST-OUT... |
| 05 | Escenarios de telefonía (`T05="ivr paging ..."` limita); `outbound` hace UNA llamada real solo con `PSTN=1` y `PSTN_NUMBER` |
| 06 | TLS, SRTP, WebRTC (WSS), AMI, IAX2 |
|  — | `webrtc/run.sh` (en su máquina, no en el servidor): WebRTC con un navegador real, registra la 7906 por WSS y llama al `*43` comprobando ICE y DTLS-SRTP; necesita chromium y node, y las etapas `00 01` hechas |
| 11 | Servicios (`T11="xmpp_pk mail fw f2b backup reports agenda endpoint panel rec"`) |
| 10 | Plataforma (`10_platform.sh`): imprime `systemctl --failed` y exige 0 unidades fallidas y estado `running`; 0 rechazos nuevos del control de acceso obligatorio desde la marca de la etapa 00 (EL: SELinux enforcing y AVC/USER_AVC en `audit.log`; Debian: AppArmor habilitado, resumen de modos de `aa-status`, registros `apparmor="DENIED"` en `journalctl -k` y, si auditd está instalado, en `/var/log/audit/audit.log`, agrupados por perfil y operación); directorios del sistema propiedad de root |
| 09 | Limpieza: detiene todos los SIPp de la batería (`sipp_stop_all`, también los UAS de `uas_start`, que corren desde `t45/w` con `-timeout 1200s`), borra todo lo GUITEST por la GUI y verifica que no quede nada |

**Prueba de fax, aparte:** `install_amp` instala hoy el módulo `fax`; el paso de instalación del script es un
rodeo de cuando no lo instalaba. `fax_td17.sh <árbol tlaniaPBX>`
(como root en el servidor, con las extensiones GUITEST de la etapa 01) lo instala temporalmente si falta,
manda un fax real (SendFAX → ReceiveFAX por canales Local) con un identificador de llamada que
contiene `$(...)` y comillas invertidas, y comprueba que `fax2mail.php` corre sin ejecutar nada;
al salir deja todo como estaba. Lee el log de correo de la plataforma (`/var/log/mail.log` en
Debian, `/var/log/maillog` en EL).

No toca la troncal indicada en `TRUNK`, la ruta entrante DID 400 ni
`[tlania-test-echo]`, no reinicia nada, no desactiva SELinux/AppArmor ni el firewall y no
cambia reglas de SSH/HTTP(S)/SIP. Las contraseñas se pasan por archivos 0600 o por la
entrada estándar, nunca como argumentos.

## SIPp en Debian

Debian 13 empaqueta SIPp 3.7.3 como `sip-tester`, pero enlazado con wolfSSL: su cliente
TLS no completa el handshake contra un servidor OpenSSL (`SSL_connect failed ...
SSL_ERROR_WANT_READ`), y Asterisk usa OpenSSL, así que la etapa 06 (TLS, SRTP sobre TLS)
fallaría. Por eso `setup` compila en las dos plataformas el mismo SIPp 3.7.3 con OpenSSL
y PCAP (`-DUSE_SSL=1 -DUSE_PCAP=1`), como antes en EL. El audio de prueba sigue en
`t45/sipp-3.7.3/pcap/g711a.pcap`.

## Supuestos de EL y su sustituto en Debian

Inventario: una fila por cada línea de la batería que suponía EL en la etiqueta
`el10-final` (`git diff el10-final debian13 -- tests/real-server`). Los números de línea de la primera columna son los de los archivos en esa etiqueta (`git show el10-final:tests/real-server/<archivo>`), no los de la rama actual. La columna "Origen" dice de
dónde sale el valor de Debian: una clave de la capa de plataforma (`/usr/share/tlania/platform.sh`
con `platform.d/debian13.conf`, paquete `tlania-config-helpers`), que `lib.sh` lee cuando Tlania
está instalado; `OS`, la distribución que `lib.sh` toma de `/etc/os-release`; o un valor escrito
en el script cuando la capa no tiene clave para él. Sin Tlania instalado (la base de docker)
`lib.sh` usa los mismos valores escritos en el propio `lib.sh`.

| `el10-final` | Supuesto de EL | Sustituto en Debian | Origen |
|---|---|---|---|
| `vm.sh:34` | `dnf -y -q install cmake libpcap-devel openssl-devel ncurses-devel gcc-c++` | `apt-get install --no-install-recommends cmake make g++ libssl-dev libpcap-dev libncurses-dev`, más `python3 sqlite3 curl openssl iproute2 procps`, que un Debian mínimo no trae y las etapas usan | `vm.sh` (setup) prueba `command -v apt-get` en el servidor; es el `bin.pkg_manager` de la capa (`/usr/bin/apt-get`), que todavía no está instalada cuando corre setup |
| `vm.sh:30` | SIPp desde el tarball porque EPEL 10 no tiene `sipp` | El mismo tarball 3.7.3, ahora comprobado con SHA-256; el `sip-tester` de Debian se descarta (TLS con wolfSSL, ver "SIPp en Debian") | Medido, igual en las dos plataformas |
| `vm.sh:17-18` | `VMUSER` con un valor por defecto del laboratorio; contraseña solo en `SSHPASS` | `VM` y `VMUSER` obligatorias; contraseña desde `SSHPASS_FILE` (o `SSHPASS`); `VMPORT` y `VMSSHOPTS` opcionales | Entorno de quien ejecuta (no depende de la plataforma) |
| `vm.sh:26` | `uac_call.xml` de la etapa 03 no se subía (estaba en el servidor de referencia) | `vm.sh` lo sube desde `tests/sipp/` a `t45/xml/` | — |
| `vm.sh:43` | Etapa 10 = `10_selinux.sh` | `10_platform.sh` | `OS` |
| `00_start.sh:6` | `grep -c denied /var/log/audit/audit.log` | Marca de inicio también en el journal (`logger -t tlania-battery`); cuenta informativa de `apparmor="DENIED"` en `journalctl -k -b` y en `audit.log` si existe | `OS`; el control de acceso obligatorio no es una clave de la capa (AppArmor tal como lo entrega Debian) |
| `03_call_cdr_recording.sh:22` | `ls -Z` de la grabación (informativo) | No se imprime | `OS` (solo en EL) |
| `10_selinux.sh:4-5` | AVC/USER_AVC de `/var/log/audit/audit.log` desde la marca, agrupados por contexto | Registros `apparmor="DENIED"` en `journalctl -k --since @marca` y, con auditd instalado, en `audit.log` desde la marca, agrupados por perfil y operación; en un contenedor sin auditd la cuenta queda como `SKIP` visible | `OS` |
| `10_selinux.sh:4` | La ventana leía el campo de los milisegundos (`awk -F'[(:.]'`, `$3`), así que nunca entraba ninguna denegación | Las dos plataformas toman la época de `msg=audit(ÉPOCA.ms:serie)` | — (defecto de EL corregido también allí) |
| `10_selinux.sh:6` | `getenforce` | AppArmor habilitado en `/sys/module/apparmor/parameters/enabled` (`FAIL` en un servidor, `SKIP` en un contenedor) y resumen de modos de `aa-status` o de `/sys/kernel/security/apparmor/profiles` | `OS` |
| `10_selinux.sh:6`, `:13` | Solo imprimía cifras: sin `audit.log` daba "0 AVC" | `check` en las dos plataformas; sin evidencia (log ilegible, falta la marca de 00) la etapa falla | — |
| `10_selinux.sh:10` | `/etc/sasl2` en la lista de directorios que deben ser de root | Se conserva y se omite si no existe (en Debian la base SASL es `/etc/sasldb2`, no hay `/etc/sasl2`); se añaden `/etc/apache2` y `/etc/php` | Directorios padre de `file.sasldb`, `dir.apache_conf` y `dir.php_fpm_confd`, escritos en `10_platform.sh` |
| — | (no existía) | 0 unidades systemd fallidas y estado `running`, en las dos plataformas | — |
| `11_services.sh:15` | `/var/log/php-fpm/www-error.log` (pool `www`) | `/var/log/tlania-php/error.log` (`php_admin_value[error_log]` del pool `tlania`) | Escrito en `lib.sh` (`WEBLOGS`): la capa no tiene clave para el log del pool |
| `11_services.sh:15` | `/var/log/php-fpm/error.log` (maestro de FPM) | `/var/log/php*-fpm.log` | Escrito en `lib.sh`; el nombre sigue a `unit.php_fpm` (`php8.4-fpm`), de ahí el comodín de versión |
| `11_services.sh:15` | `/var/log/httpd/ssl_error_log` | `/var/log/apache2/error.log` | `file.apache_error_log` (`APACHE_LOG`) |
| `11_services.sh:121` | Unidades `postfix`, `cyrus-imapd`, `saslauthd` | Mismos nombres | `unit.postfix`, `unit.imap`; `saslauthd` no tiene clave |
| `11_services.sh:130`, `:169` | `ctl_mboxlist` en el `PATH` | `/usr/lib/cyrus/bin/ctl_mboxlist` | Directorio de `bin.reconstruct` (`CYR_BIN`; la capa no tiene clave propia para `ctl_mboxlist`) |
| `11_services.sh:136` | `journalctl -u postfix` | `journalctl -u "postfix*"` | `unit.postfix` es `postfix.service`, que en Debian solo agrupa: registra la instancia `postfix@-.service` |
| `11_services.sh:147-148` | `cyr_quota` en el `PATH` | `/usr/lib/cyrus/bin/quota` | `CYR_BIN/quota`, el mismo valor que `bin.cyr_quota` |
| `11_services.sh:150` | `rpm -q roundcubemail` | `platform_pkg_installed roundcube` (`dpkg-query`) | `bin.pkg_query`; el nombre `roundcube` es el de `pkg.RoundCubeMail` (`WEBMAIL_PKG` en `lib.sh`) |
| `11_services.sh:160`, `:313` | `SKIP` con "dnf install roundcubemail" / "dnf install flite" | `SKIP` con el nombre del paquete, sin gestor | — |
| `11_services.sh:367`, `:368`, `:377` | `/tftpboot` | `/srv/tftp` | `dir.tftp_root` (`TFTP_ROOT`) |
| `11_services.sh:422` | Tipo SELinux de la grabación subida distinto de `*tmp_t` | El usuario `asterisk` puede leer el archivo (`runuser -u asterisk -- test -r`): misma intención, misma cuenta | `OS` |
| `11_services.sh:183-219` | Tabla nft `inet tlania`, `/var/log/fail2ban.log`, unidad `fail2ban` | Iguales | `unit.fail2ban`; el firewall es el de Tlania (nftables) en las dos |
| — | Los logs vigilados que no existen se ignoraban en silencio | Nueva comprobación: el log de errores del servidor web existe | `file.apache_error_log` |
| `fax_td17.sh:38`, `:41` | `restorecon` tras copiar el módulo fax | No-op (el error se descarta; no hay SELinux) | — |
| `fax_td17.sh:63`, `:71` | `/var/log/maillog` | `/var/log/mail.log` | `file.mail_log` (`MAILLOG`) |
| `lib.sh:10`, `11_services.sh:14`, `fax_td17.sh:16` | Cliente `mariadb` con root de MariaDB | Igual | — |
| — | Etapas de PBX sobre un servidor sin Tlania: errores dispersos | `need_tlania` en 01-06, 09 y 11: `ABORT` y código 3 | — |

## Cifras esperadas por etapa

Línea base EL10: AlmaLinux 10 con SELinux enforcing, 2026-11
(`docs/modernization/install-el10/12-pruebas-modulos.md`).

| Etapa | EL10 (referencia) | Debian 13 (esperado) | Diferencia |
|---|---|---|---|
| 00 | sin verificaciones | sin verificaciones | Marca en el journal y cuenta informativa de AppArmor en lugar de `audit.log` |
| 01 | sin verificaciones (crea extensiones) | igual | — |
| 02 | 5/5 | 5/5 | — |
| 03 | 3/3 | 3/3 | — |
| 04 | sin cifra publicada | igual que EL | — |
| 05 | 26/26 | 26/26 | — |
| 06 | 13/13 | 13/13 | Requiere el SIPp compilado con OpenSSL (ver arriba) |
| 11 | 186/186 | 187/187 | Nueva comprobación de que existe el log de errores del servidor web (EL: 187/187 también); el tipo SELinux de la grabación se sustituye por la lectura como `asterisk` (1 por 1); el webmail depende de cómo se empaquete `roundcube` en Debian |
| 10 | 0 AVC y directorios de root (solo impreso) | 4/4 en un servidor (unidades, AppArmor habilitado, 0 denegaciones, directorios); en un contenedor sin auditd 2/2 + 2 `SKIP` (AppArmor habilitado y denegaciones) | En EL la etapa da ahora 4/4 (unidades, enforcing, AVC, directorios) |
| 09 | sin verificaciones | igual | — |

Ensayo contra un contenedor systemd de `tlania/base:deb13-clean` (solo la plataforma, sin
paquetes de Tlania): `setup`, `00` y `10` pasan (10: 2/2 + 2 `SKIP`); 01-06, 09 y 11
terminan con `ABORT` y código 3.

Ensayo contra la pila de docker sobre los `.deb` (`docker/deb/Dockerfile` de tlania-distro, todos
los paquetes construidos desde su `HEAD`, 2026-11-23), con `sshd` y un usuario con `sudo` añadidos
solo para la prueba: 02 5/5, 03 3/3, 04 2/2, 05 28/28, 06 13/13, 11 184/186 + 1 `SKIP`,
10 1/2 + 2 `SKIP`, 09 sin restos. Repetido el mismo día (imagen `tlania/pbx:deb13-b3`,
anterior a la corrección de la etapa 09): 02 5/5, 03 3/3, 04 2/2, 05 28/28, 06 13/13, 11 186/186 + 1 `SKIP` (la
restauración terminó a tiempo), 10 1/2 + 2 `SKIP` (`roundcube-gc`).

Verificación posterior (2026-11-23, `vm.sh setup 00 01 02 03 04 05 06 11 10 09`, contenedor de
`tlania/pbx:deb13-b3` actualizado con `apt-get install` a los paquetes de la ISO más reciente
y con el complemento (drop-in) `roundcube-docker.conf` de `docker/deb`, segunda ejecución seguida con la etapa
09 corregida): 02 5/5, 03 3/3, 04 2/2, 05 28/28, 06 13/13, 11 187/187 + 1 `SKIP`, 10 2/2 + 2
`SKIP`, 09 sin restos ni SIPp vivos; todos los códigos de salida 0. Lo que no pasaba antes era del
entorno de docker, no de la batería:

- 11, restauración: HTTP 504 de Apache (`Timeout 300`) porque la restauración por la GUI tardó
  unos 6 minutos en un anfitrión cargado; terminó bien (tablas idénticas, Asterisk en marcha).
- 11, `SKIP` del panel de operador: el contenedor no tiene la troncal `trunk2`.
- 10, unidades: `roundcube-gc.service` falla con `217/USER` (sin `CAP_SYS_ADMIN` docker no deja
  aplicar el endurecimiento de la unidad), igual que `polkit`, que la imagen enmascara.
- 10, los dos `SKIP` de AppArmor: un contenedor comparte el núcleo del anfitrión.

El repositorio `tlania-13-testing` de `/etc/apt/sources.list.d/tlania.sources` todavía no está
publicado y hace fallar `apt-get update` de `setup`: en el ensayo se apartó durante la ejecución.

Dos ejecuciones seguidas sobre el mismo servidor (2026-11-23): antes, la etapa 09 solo mataba los
SIPp cuya línea de órdenes contenía `t45/xml/`; los UAS de `uas_start` (`t45/w/uas_media.xml`)
seguían vivos hasta 20 minutos y la etapa 02 de la ejecución siguiente fallaba con "Unable to
bind main socket, errno = 98" en 7902, 7903 y 7907. `tests/real_server_lib_test.sh` lo comprueba.

Los puertos de señalización de SIPp (`sport` en `lib.sh`, 27000-27999) y de medios (`mport`,
30000-30999) quedan fuera del rango RTP de Asterisk (10000-20000): con la base anterior, 17000,
una llamada de la etapa 05 falló con "Unable to bind main socket, errno = 98" porque Asterisk
acababa de tomar ese puerto para el RTP de la otra llamada de la conferencia.

## Controles negativos de la etapa 10

Una etapa que no puede fallar no prueba nada. `tests/real_server_lib_test.sh` los ejecuta sin
servidor (etapas 00 y 10 sobre datos de prueba, con `systemctl`, `journalctl` y `logger` simulados):
marca de inicio en el journal, denegación anterior a la marca no contada, denegación posterior en
el journal del núcleo y en `audit.log` contada con su grupo perfil/operación y `FAIL`, unidad fallida
`FAIL`, AppArmor deshabilitado `FAIL` y sin marca `FAIL`. A mano, después de `00`, en el servidor (o en un
contenedor de prueba):

```sh
# una denegación con fecha posterior a la marca (si auditd no está instalado, en un contenedor
# basta con crear /var/log/audit/audit.log; en un servidor sin auditd sirve
# printf '<5>apparmor="DENIED" operation="open" profile="prueba" ...\n' > /dev/kmsg)
printf 'type=AVC msg=audit(%s.100:77): apparmor="DENIED" operation="open" class="file" profile="/usr/sbin/prueba" name="/etc/shadow"\n' "$(date +%s)" >> /var/log/audit/audit.log
systemd-run --unit=prueba-fallida /bin/false     # una unidad transitoria fallida
./10_platform.sh   # FAIL de "0 failed units" y de "0 new DENIED records" con "1 denials" y su grupo perfil/operación
systemctl reset-failed prueba-fallida            # y quitar la línea añadida al audit.log
```
