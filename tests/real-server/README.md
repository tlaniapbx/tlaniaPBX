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
| 09 | Limpieza: borra todo lo GUITEST por la GUI y verifica que no quede nada |

**Fax (TD-17), aparte:** el módulo `fax` no se empaqueta todavía (TD-55). `fax_td17.sh <árbol tlaniaPBX>`
(como root en el servidor, con las extensiones GUITEST de la etapa 01) lo instala temporalmente,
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

## Supuestos de EL y su tratamiento en Debian

| Supuesto de EL (archivo) | Tratamiento en Debian |
|---|---|
| `dnf -y install cmake libpcap-devel openssl-devel ncurses-devel gcc-c++` (`vm.sh`, setup) | `apt-get install cmake make g++ libssl-dev libpcap-dev libncurses-dev` más `python3 sqlite3 curl openssl iproute2 procps`, que un servidor Debian mínimo no trae |
| "EPEL no trae `sipp`" (`vm.sh`) | Existe `sip-tester`, descartado por su TLS con wolfSSL (ver arriba); se compila el tarball fijado, ahora con SHA-256 |
| `VMUSER` con valor por defecto del laboratorio; `SSHPASS` solo por variable (`vm.sh`) | `VM` y `VMUSER` obligatorias; contraseña desde `SSHPASS_FILE` (o `SSHPASS`); `VMPORT` y `VMSSHOPTS` opcionales |
| `grep -c denied /var/log/audit/audit.log` (`00_start.sh`) | La marca de inicio se escribe también en el journal (`logger -t tlania-battery`); cuenta informativa de `apparmor="DENIED"` en `journalctl -k -b` y en `audit.log` si existe |
| AVC de `audit.log` desde la marca de inicio (`10_selinux.sh`) | `10_platform.sh`: registros `apparmor="DENIED"` en `journalctl -k --since @inicio` y, cuando auditd está instalado (entonces recibe él los registros de auditoría del kernel en lugar del log del kernel), en `audit.log` desde la marca; agrupados por perfil y operación (decisión D32: AppArmor tal como lo entrega Debian). En un contenedor no hay log del kernel propio: sin auditd la cuenta queda como `SKIP` visible |
| `getenforce` (`10_selinux.sh`) | Sin modo enforcing que exigir: se exige que AppArmor esté habilitado (`/sys/module/apparmor/parameters/enabled`; `FAIL` en un servidor, `SKIP` en un contenedor, que comparte el kernel del anfitrión) y se imprime el resumen de modos de `aa-status` (o de `/sys/kernel/security/apparmor/profiles` si `aa-status` no está instalado) |
| La ventana de AVC de `audit.log` leía el campo de los milisegundos (`awk -F'[(:.]'`, `$3`) en lugar de la época: ninguna denegación entraba nunca en la cuenta (`10_selinux.sh`, también en EL) | Las dos plataformas toman la época de `msg=audit(ÉPOCA.ms:serie)` |
| La etapa 10 solo imprimía cifras: `audit.log` ausente daba "0 AVC" | Las dos plataformas usan `check`; sin evidencia (log ilegible, falta la marca de 00) la etapa falla |
| — (no existía) | Nueva comprobación en las dos plataformas: 0 unidades systemd fallidas y estado `running` |
| `/etc/sasl2` entre los directorios propiedad de root (`10_selinux.sh`) | Se mantiene (se omite si no existe); se añaden `/etc/apache2` y `/etc/php` |
| `ls -Z` de la grabación (`03_call_cdr_recording.sh`, informativo) | Solo en EL |
| Logs `/var/log/php-fpm/www-error.log`, `/var/log/php-fpm/error.log`, `/var/log/httpd/ssl_error_log` (`11_services.sh`) | `/var/log/tlania-php/error.log` (pool `tlania`), `/var/log/php*-fpm.log` (maestro de FPM), `/var/log/apache2/error.log`; `/var/log/asterisk/tlaniapbx.log` igual |
| `ctl_mboxlist`, `cyr_quota` en el `PATH` (`11_services.sh`) | `/usr/lib/cyrus/bin/ctl_mboxlist`, `/usr/lib/cyrus/bin/quota` |
| `journalctl -u postfix` (`11_services.sh`) | `journalctl -u "postfix*"` (en Debian el servicio real es `postfix@-.service`) |
| `rpm -q roundcubemail` (`11_services.sh`) | `dpkg-query` del paquete `roundcube` |
| Tipo SELinux de la grabación subida distinto de `*tmp_t` (`11_services.sh`) | Sin SELinux: se comprueba que el usuario `asterisk` pueda leer el archivo (misma intención, misma cuenta) |
| Mensajes "dnf install flite/roundcubemail" en los `SKIP` (`11_services.sh`) | Mensajes neutros con el nombre del paquete |
| `uac_call.xml` de la etapa 03 no se subía (estaba en el servidor de referencia de ejecuciones anteriores) (`vm.sh`) | `vm.sh` lo sube desde `tests/sipp/` a `t45/xml/` |
| Los logs vigilados que no existen se ignoran en silencio (`11_services.sh`) | Nueva comprobación: el log de errores del servidor web de la plataforma existe (`/var/log/apache2/error.log` en Debian, `/var/log/httpd/ssl_error_log` en EL) |
| `/var/log/maillog` (`fax_td17.sh`) | `/var/log/mail.log` (lo escribe rsyslog, decisión D31) |
| `restorecon` tras copiar el módulo fax (`fax_td17.sh`) | No-op: el error se descarta y no hay SELinux |
| Unidades `postfix`, `cyrus-imapd`, `saslauthd`, `fail2ban` (`11_services.sh`) | Mismos nombres en Debian; sin cambio |
| `/var/log/fail2ban.log`, tabla nft `inet tlania` (`11_services.sh`) | Mismas rutas en Debian; sin cambio |
| Etapas de PBX sobre un servidor sin Tlania: errores dispersos, "foreign 79xx users", "7910 in use" | `need_tlania` en 01-06, 09 y 11: `ABORT` explícito y código 3 |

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

## Controles negativos de la etapa 10

Una etapa que no puede fallar no prueba nada. Después de `00`, en el servidor (o en un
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
