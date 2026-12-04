# Paso 12: pruebas funcionales de todos los módulos web

Las mismas baterías que valida el laboratorio Docker, ejecutadas en el servidor
real (`docker/tests/gui_functional_a.sh` y `gui_functional_b.sh`, la parte que corre
dentro del equipo), como `admin`:

- **A:** framework (usuarios, grupos, permisos, preferencias, sesión, utilidades),
  system (dashboard, red y DHCP solo validación, ping, apagado solo validación,
  hardware, canal beta, respaldo/restauración, fecha y hora, moneda), pbx (alta
  masiva, QR, voicemail, monitoreo, conferencias, CLI, editor de archivos,
  grabaciones) y my_extension.
- **B:** reports, security (+portknock, geoip), agenda, email_admin (+packetbl),
  endpointconfig2, storage, extras (sin Meet, retirado en EXT-001), prosody-auth y
  tlania-control-panel.

Cada petición falla con un código HTTP inesperado, el formulario de login, texto de
error PHP/SQL o líneas nuevas de error en los logs de PHP-FPM, Apache o tlaniaPBX.
Los datos de prueba llevan la marca `GUITEST` y se borran al terminar.

## Adaptación al servidor real

- Contraseñas en un archivo `0600` (`test.env`, generado de `credentials.txt` y
  `/etc/tlania.conf`), no en la línea de comandos: el login usa
  `--data-urlencode input_pass@-` y MariaDB `MYSQL_PWD` (corregido también en las
  baterías del laboratorio).
- Partes que en un servidor real serían destructivas ya estaban hechas para no
  aplicarse: red, DHCP y apagado solo validan formularios; fecha y hora guarda la
  zona actual; el ciclo de activar/desactivar el firewall se salta si ya está
  activo; portknock protege solo `eth0` y, si la interfaz no existe (aquí: `ens18`,
  `ens19`), esa parte se omite.

```sh
cd /root/tlania-install && ./runfunc.sh
```

## Primera vuelta: 6 fallos (A 359/360, B 464/469)

| Fallo | Causa | Corrección |
|---|---|---|
| `wk_save` (Seguridad → Claves débiles) | `UPDATE sip ... WHERE id = ?` con el id enlazado como número (paloDB convierte las cadenas numéricas a entero); con una troncal PJSIP en la tabla `sip` (`pjsip-1`), MariaDB en modo estricto rechaza: `SQLSTATE[22007]: 1292 Truncated incorrect DECIMAL value: 'pjsip-1'` | security 5.0.0-8: `WHERE id = CAST(? AS CHAR)`. Lo mismo en la actualización `iax` de la carga masiva (pbx 5.0.0-11) |
| `betachannel: result true` | El repositorio beta `issabel-cinco-beta` estaba en `Issabel5.repo` (EL8), que el framework ya no instala; desactivarlo fallaba | system 5.0.0-17: desactivar un repositorio inexistente ya es el estado pedido; activarlo informa que no está configurado |
| `acc_export_has` | La exportación CSV de cuentas de correo ahora entrecomilla cada celda (RFC 4180) y la prueba esperaba el formato anterior | Prueba actualizada |
| `pkif_save_persist`, `pkif_list_has` | La prueba protege `eth0`, que no existe en este servidor | Prueba: se omite si no hay `eth0` (proteger una interfaz real cortaría su tráfico) |

Reproducción del error de MariaDB (en una transacción revertida):

```sql
UPDATE sip SET data=data WHERE id=7999 AND keyword='secret';
-- ERROR 1292 (22007): Truncated incorrect DECIMAL value: 'pjsip-1'
UPDATE sip SET data=data WHERE id=CAST(7999 AS CHAR) AND keyword='secret';
-- OK
```

## Segunda vuelta (con las correcciones desplegadas)

```
A: RESUMEN: PASS=360 FAIL=0 SKIP=1
B: RESUMEN: PASS=456 FAIL=0
```

Omitidos: conferencia con participante en vivo (falta el plan de marcado de prueba
`600@test` del laboratorio), ciclo activar/desactivar del firewall (ya estaba
activo), interfaz de portknock (no hay `eth0`) y "PDF exports need TCPDF" (la
condición de la prueba busca el paquete `php-tcpdf`; TCPDF va incluido en el
framework: revisar).

## Telefonía, transporte y servicios (agentes de prueba en la VM)

Batería `docker/tests/real-server/` (SIPp 3.7.3 compilado en la VM, porque EPEL 10 no
trae `sipp`; cliente WebSocket propio; cliente XMPP SASL; generador de golpes de
portknock con la criptografía del cliente Go de ejemplo).

| Área | Resultado |
|---|---|
| Telefonía (registro, llamadas, CDR/CEL, grabación, grupos, colas, conferencia, IVR, anuncios, horarios, día/noche, DISA, callback, sígueme, desvío, no molestar, llamada en espera, buzón de voz, vmblast, marcación rápida, transferencias, parqueo, lista negra, ruta entrante, ruta saliente real por trunk2) | 40/40 (tras corregir paginación e IVR) |
| Transporte: TLS :5061, SRTP, WebRTC (WSS :8089), AMI, IAX2 | 13/13 |
| Servicios: XMPP, correo (SMTP/IMAP), fail2ban, portknock, firewall, respaldo/restauración, reportes y PDF, agenda con recordatorio, aprovisionamiento, panel, grabaciones y música en espera | 34/34 en la repetición (tras corregir XMPP y fail2ban) |

Defectos encontrados y corregidos:

| Defecto | Corrección |
|---|---|
| Paginación/intercomunicador: nadie sonaba (`macro-autoanswer` caía al vacío tras el paso de Macro a Gosub) | tlaniaPBX 2.12.0-10: `Return()` explícito |
| IVR: con MariaDB estricto se perdían las opciones (`''` en `ivr_ret`, tinyint) | tlaniaPBX 2.12.0-10 |
| TLS en 5067 mientras el firewall abre 5061 | tlaniaPBX 2.12.0-10 + sipsettings 2.12.0.1 (migra 5067 → 5061) |
| CEL: eventos de puentes con varios canales rechazados (`peer` varchar(80)) | tlaniaPBX 2.12.0-11 + cdr 2.12.0.1 (`peer`, `appdata` → 1024) |
| Condiciones de horario sin `</select>`; aviso en sígueme sin usuarios | tlaniaPBX 2.12.0-10 |
| XMPP: ningún login funcionaba (SELinux, `prosody_t` → `acl.db`) | framework 5.0.0-20 |
| fail2ban: ningún baneo llegaba a nftables (opcache de CLI bajo `fail2ban_t`; estado en `/run`, `runuser`) | security 5.0.0-9 + framework 5.0.0-20 |
| fail2ban detenido tras desactivar firewalld (`PartOf=firewalld.service`) | documentado en el paso 10 |
| Zona horaria de PHP fuera de la web en UTC | framework 5.0.0-19 |
| `qr_batch`: `<select>` anidado | pbx 5.0.0-12 |

## Regresión final (2026-11-19, todos los paquetes en la última versión de cada repositorio)

| Batería | Resultado |
|---|---|
| Páginas del menú | 83/83 |
| Funcional A | 360/360 (1 omitida: conferencia con participante en vivo) |
| Funcional B | 457/457 (incluye exportación PDF con TCPDF) |
| Registro / llamada, CDR y grabación | 5/5, 3/3 |
| Telefonía (grupos, colas, conferencia, IVR, paginación, horarios, DISA, transferencias, parqueo...) | 26/26 |
| Transporte: TLS :5061, SRTP, WebRTC (WSS), AMI, IAX2 | 13/13 |
| Servicios (XMPP, correo, fail2ban, portknock, firewall, respaldo/restauración, reportes, agenda, aprovisionamiento, panel, grabaciones, música en espera) | 171/171 (1 omitida: Roundcube aún no integrado; ver "Webmail" más abajo) |
| SELinux | Enforcing, 0 rechazos nuevos durante toda la regresión |

Llamadas reales por la troncal `trunk2` (línea 2 del GXW4104) en toda la validación:
salientes al 5550100 (eco y ruta saliente normal) y entrante desde un celular al
5550101 (DID 400 → eco con grabación forzada).

## Pendientes y límites conocidos (no bloquean)

- GeoIP: los datos GeoLite2 necesitan una clave de MaxMind; el temporizador de
  actualización queda programado.
- endpointconfig2: solo configura teléfonos con la IP detectada por el escaneo de
  red; sin ninguno, la configuración ahora da un error claro (endpointconfig2 5.0.0-7).
- Borrar una grabación del sistema no borra el archivo (comportamiento original).
- Módulos de tlaniaPBX sin `embedcategory` (bulkdids, hotelwakeup, manager...) no
  se muestran dentro de Tlania (diseño de la integración).
- La agenda de contactos de los teléfonos (phonesrv) verifica la contraseña con
  PBKDF2 en cada consulta: 0,225 s de CPU en este servidor (los 0,8 s eran del
  laboratorio Docker). Es el mismo costo que el login web y frena la fuerza bruta;
  no se agrega una caché de autenticación.

## Recordatorio hablado de la agenda (flite)

```sh
dnf -y install flite        # EPEL: flite 2.2
```

Prueba (`tests/real-server`, `T11=agenda`): evento con recordatorio por llamada a
una extensión registrada con SIPp. Resultado 29/29:

```
callfile: Application: AGI
callfile: Data: tlania-tts.agi,"GUITEST reminder",flite,L3Vzci9iaW4vZmxpdGU=,
res_agi.c: Launched AGI Script /var/lib/asterisk/agi-bin/tlania-tts.agi
res_agi.c: ... Generated WAV file: /var/lib/asterisk/sounds/custom/tts/flite-tts-....wav
```

Defectos encontrados y corregidos:

| Defecto | Corrección |
|---|---|
| El recordatorio usaba siempre Festival (no existe en EL10): llamada muda | agenda 5.0.0-9: mismo motor que la prueba de voz (flite vía `tlania-tts.agi`) |
| `picotts.agi` lo instala el módulo announcement de tlaniaPBX, pero `pico2wave` no existe en EL10: la agenda lo elegía y la llamada era muda | agenda 5.0.0-9: picotts solo con `pico2wave` instalado |
| Tras actualizar un RPM, PHP-FPM seguía ejecutando el código anterior: `rpmbuild` fija las fechas de los archivos a la del changelog y el opcache no ve el cambio | framework 5.0.0-21: *file trigger* que recarga php-fpm cuando un paquete instala archivos en `/var/www/html` |

## Segunda regresión completa (2026-11-19, con flite y fail2ban activos)

| Batería | Resultado |
|---|---|
| Páginas del menú | 83/83 |
| Funcional A | 354/354 (2 omitidas: conferencia con participante en vivo; restauración de sonidos, porque `sounds/custom/tts` tiene los audios de flite) |
| Funcional B | 457/457 |
| Registro / llamada, CDR y grabación / telefonía / transporte | 5/5, 3/3, 26/26, 13/13 |
| Servicios (incluye el recordatorio hablado de la agenda) | 175/175 (1 omitida: Roundcube aún no integrado) |
| SELinux | Enforcing, 0 rechazos nuevos |

La primera ejecución de la batería B dio un falso "admin login failed": comprobaba
el login con `curl | grep -q Logout` bajo `pipefail` y, con la página grande, curl
recibe SIGPIPE. El registro de auditoría mostraba el login aceptado. Corregido en la
prueba (se guarda la página y luego se busca).

## Correcciones posteriores (2026-11-19)

| Defecto | Corrección |
|---|---|
| Firewall: una regla nueva quedaba después del rechazo final de su cadena y no tenía efecto hasta reordenarla | security 5.0.0-10 y 5.0.0-11: se inserta antes del `REJECT`/`DROP` general de su cadena (uno limitado a una interfaz no cuenta; hallazgo de la revisión de gentle-ai) |
| Configurador de equipos: "configurar" informaba éxito sin hacer nada si ningún equipo tenía IP conocida | endpointconfig2 5.0.0-7: error "None of the selected endpoints has a known IP address: scan the network first" |

## Teléfono IP real: Grandstream GXP1610 (<phone>)

Aprovisionado desde **PBX → Configurador de equipos**: escaneo `<phone>/32`,
asignación de la extensión de prueba 7904, IP fija y **Configurar**. Resultado: el
teléfono quedó registrado en Tlania (`pjsip show contacts` → `7904 ... Avail`),
recibe llamadas (`PJSIP/7904 is ringing` → `answered`) y su configuración apunta al
servidor (`P47`, `P237` = IP de Tlania; descarga por TFTP).

El teléfono venía registrado en otra central (cuentas 160 y 161); el aprovisionamiento
reemplaza toda su configuración. Para volver a la central anterior hay que
reconfigurarlo a mano con las contraseñas originales.

Defectos encontrados y corregidos (endpointconfig2 5.0.0-8 a 5.0.0-14, agenda 5.0.0-10):

| Defecto | Corrección |
|---|---|
| El escaneo veía el teléfono (`nmap`: `MAC Address: <mac> (Grandstream Networks)`) pero lo descartaba: solo se conocía el prefijo `00:0B:82` | Prefijos `C0:74:AD` y `EC:74:D7`; modelos GXP1610/1615/1620/1628/1630 |
| Al actualizar el RPM no se aplicaba ninguna actualización de base de datos: `%pre` guarda la versión sin salto de línea y `read -r preversion < archivo \|\| preversion=""` la borraba | Se lee con `$(cat ...)` (también en agenda) |
| "There is a network scan in progress" / "There is an endpoint configuration in progress" para siempre si la página no seguía el progreso (pestaña cerrada); cancelar no lo limpiaba | El estado se da por terminado cuando el escaneo o la configuración ya acabaron; el registro de la configuración se guarda igual |
| `HTTP Error 403: Forbidden` al configurar: el firmware 1.0.7.x exige `Referer` en `/cgi-bin/dologin` | Se envía `Referer` |
| fail2ban baneaba el teléfono: conservaba como servidor de respaldo (`P2312`, `P2412`) la central anterior y lo registraba a través del proxy de Tlania; ese registro fallaba | Se vacía el servidor de respaldo de cada cuenta |

El teléfono quedó en **Seguridad → Lista blanca** (nota "Test phone GXP1610 (ext
7904)"): la lista blanca va en nftables antes del bloqueo de fail2ban. Comprobado
baneándolo a propósito (`fail2ban-client set asterisk banip <phone>`): sigue
`Avail` y accesible por HTTP.

Después de estas correcciones: batería B 459/459, SELinux sin rechazos nuevos. Revisión de gentle-ai (con tu consentimiento): security aprobada tras una corrección, endpointconfig2 y agenda aprobadas.

La limpieza de la batería B borraba todos los dispositivos `GUITEST%`, incluidas
las extensiones 7901-7906 del arnés de la VM (el teléfono quedó `NonQual`, sin
AOR). Ahora solo borra sus propias extensiones 1001-1003; tras la corrección, B
459/459 y el teléfono sigue `Avail`.

## Webmail (Roundcube)

EPEL 10 trae Roundcube (`roundcubemail` 1.6.20). tlania-email_admin 5.0.0-9/-10 lo
integra: `Recommends: roundcubemail` (dnf lo instala con el paquete), menú **Email →
Webmail** (todos los grupos) que muestra `https://<servidor>/mail/` dentro de Tlania.
`/usr/lib/tlania-email/tlania-webmail-config` (en el `%post` y cada vez que se
instala o actualiza `roundcubemail`):

- base `roundcubedb` (el nombre de Issabel 5) y usuario `roundcube@localhost` con
  contraseña aleatoria; crea o actualiza el esquema; sin MariaDB en marcha lo deja
  para el primer arranque;
- `/etc/roundcubemail/config.inc.php`: IMAP `localhost:143` (Cyrus), SMTP
  `localhost:25` sin autenticación, `des_key` aleatoria; no toca un archivo
  modificado a mano;
- PHP corre como `asterisk`: lo agrega al grupo `apache`, dueño de los archivos de
  Roundcube;
- `/mail` publica solo `public_html` (config, SQL, `bin`, instalador y logs no se
  sirven: 404);
- fail2ban: jail `roundcube-auth` sobre `/var/log/roundcubemail/userlogins.log`,
  banea por el firewall de Tlania (5 intentos, 12 h).

```sh
dnf -y install roundcubemail      # si no se instaló con email_admin
```

Prueba (`tests/real-server`, etapa 11, `webmail_e2e.py`): login con una cuenta de
correo de prueba, la bandeja muestra el mensaje enviado por SMTP, logout y
contraseña incorrecta rechazada; el menú Webmail carga; seis logins fallidos desde
una IP de prueba la banean en `f2b_v4`. Resultado: servicios 186/186 sin omisiones,
páginas del menú 84/84, SELinux sin rechazos nuevos.

Las pruebas detectaban el login buscando el texto "Logout" y algunos mensajes en
inglés; con la interfaz en español fallaban. Ahora usan el enlace `logout=yes` y
aceptan ambos idiomas.

Las baterías A y B comprueban los mensajes en inglés: mientras corren ponen la
interfaz en inglés y al terminar (también si fallan) restauran el idioma que tenía
el servidor. Con la interfaz en español: A 354/354 (2 omitidas, las mismas de
antes), B 459/459, SELinux sin rechazos nuevos.



## Revisión de los pendientes menores (2026-11-19)

| Punto | Resultado |
|---|---|
| Avisos al recargar el plan de marcado: `Unable to register extension 's' ... in 'macro-hangupcall', already in use` | Esperado: `extensions_override_tlania.conf` (paquete pbx) reemplaza `[macro-hangupcall]` y se carga antes. Su versión trae el manejo de grabaciones y `Return()`; la extensión `h` generada (desapila el Gosub) sí se registra. Sin cambios |
| `Context 'vm-callme' tries to include nonexistent context 'vm-callme-custom'` | Cada contexto generado incluye su `-custom` para personalizarlo; faltan unos 100 y Asterisk solo avisa del primero. Es el mecanismo previsto; sin cambios |
| `The use of '_.' ... Please use '_X.'` | Patrones comodín intencionales; `_X.` cambiaría qué marcaciones coinciden. Sin cambios |
| phonesrv: PBKDF2 por consulta | 0,225 s; sin cambios (ver arriba) |
| Login con doble factor sin token JWT de pbxapi (lo usa el addon `ai_assistant`) | framework 5.0.0-22: el token se pide con la contraseña antes de pedir el código, queda pendiente en la sesión y se entrega solo con el código correcto; al bloquearse se descarta. El módulo `sec_2fa` no está en estos repositorios: probado con pruebas unitarias; el login normal sigue recibiendo su token (verificado en la VM) |

## Pendientes de seguridad revisados contra el código (2026-11-19)

| Punto | Resultado |
|---|---|
| `generic-cloexec` (sudo para `asterisk`) podía detener o deshabilitar cualquier servicio (firewall, nftables, fail2ban) | framework 5.0.0-23: solo cambia el estado de los servicios que administra la interfaz; consultar sigue permitido. Verificado en la VM: `fail2ban stop` e `tlania-firewall disable` rechazados |
| `hardware_detector` (root) seguía enlaces simbólicos en `/etc/asterisk` (dueño `asterisk`) | system 5.0.0-18: escribe con archivo temporal + `mv`, lee con `O_NOFOLLOW` |
| portknock (root) abría `acl.db` / `iptables.db` (dueño `asterisk`) | security 5.0.0-12: las consultas corren en un proceso hijo como `asterisk`. Golpes reales en la VM: 30/30 |
| Acceso directo a tlaniaPBX desactivado pero el login propio funcionaba | pbx 5.0.0-13: sin sesión de Tlania, `/admin/config.php` redirige al login de Tlania. Verificado en la VM |
| email_admin guardaba en claro las contraseñas de buzones y del relay SMTP | email_admin 5.0.0-12: buzones solo en `sasldb2` (la carpeta Spam se suscribe con el administrador de Cyrus actuando por el usuario), relay solo en `/etc/postfix/sasl/passwd`; copias existentes borradas al actualizar; la exportación CSV ya no incluye contraseñas |
| Agenda: un contacto privado cambiaba el nombre de llamada entrante de todos | agenda 5.0.0-11 |
| DHCP "solo teléfonos" sin prefijos MAC válidos abría el rango a todos | system 5.0.0-19: se rechaza (solo prueba unitaria: un DHCP real en la red de la oficina no es seguro) |
| Token CSRF de escritura en la URL de los flujos de eventos | endpointconfig2 5.0.0-15: token propio derivado (HMAC), solo de lectura |
| Meet sin límite de invitaciones | extras 5.0.0-4: 100 destinatarios por usuario y hora. Nota posterior: Tlania Meet se retiró de esta versión (EXT-001); tlania-extras quedó como paquete de transición que quita el menú y los archivos al actualizar |
| Cisco phonesrv: `name` sin escapar en el XML | Sin cambio: todo recurso exige `name` = `SEP` + 12 hex (`_checkSEP`) |
| Reportes: Top 10 de cualquier extensión | Sin cambio: el módulo es solo para administradores y su listado ya muestra todas las extensiones |

Batería B 459/459 tras todos los cambios; SELinux sin rechazos nuevos.

## Pendientes funcionales revisados contra el código (2026-11-19)

| Punto | Resultado |
|---|---|
| Carpeta "spam" duplicada | No ocurre en la práctica: los buzones los crea el administrador y el autocreate de Cyrus nunca actúa (verificado en la VM). El ajuste quedó en "Spam" (email_admin 5.0.0-13) |
| Firewalls actualizados sin SIP-TCP 5060 / SIP-TLS 5061 | security 5.0.0-13: la actualización agrega puertos y reglas antes del rechazo final. Transporte 13/13 |
| GeoLite2 sin actualización periódica | Sin cambio: `tlania-geoip-update.timer` (diario) está activo; falta solo la clave de MaxMind |
| Flujos de eventos bloqueaban la sesión hasta 2 min | endpointconfig2 5.0.0-16: la sesión se libera mientras esperan. En la VM otra petición respondió en 0,07 s durante un flujo abierto |
| Panel: respuestas AMI emparejadas por orden de llegada | panel 5.0.0-5: cada acción espera su `ActionID`; una respuesta tardía se descarta |
| Panel: troncales con registro saliente sin estado | panel 5.0.0-5: `PJSIPShowRegistrationsOutbound` al iniciar y eventos `Registry` |
| Cambio de contraseña de la base no atómico | security 5.0.0-14: si un paso falla se deshacen los anteriores |
| Reimportación masiva PJSIP perdía ajustes | pbx 5.0.0-14: lo que el CSV no trae conserva el valor guardado |
| reports sin dependencia de tlania-pbx | reports 5.0.0-8: `Requires: tlania-pbx` |
| `%post` de pbx con éxito aunque falle `installer.php` | Sin cambio: avisar sin fallar es la convención de todos los módulos (un `%post` fallido deja el paquete a medias) |
| "Mi extensión": error con DND/desvío ya aplicado | my_extension 5.0.0-4: si falla el estado del dispositivo se deshace el cambio |
| Migración desde EL8: mapas `hash:` | email_admin 5.0.0-13: pasan a `lmdb:`. El `sasldb2` de EL8 (Berkeley DB) no se lee en EL10: las contraseñas vuelven restaurando un respaldo de EL8 |
| portknock en enlaces PPP | portknock 5.0.0-2: cabecera PPP de 4 o 2 bytes detectada por paquete |

Durante esta revisión aparecieron dos problemas más:

- **Regresión propia**: al dejar de guardar contraseñas de buzones en `email.db`, la
  restauración del correo descartaba las cuentas. Corregido en system 5.0.0-20 a -22:
  el respaldo incluye `/etc/sasl2/sasldb2`, y la restauración lo repone (root:mail
  0640) antes del login del administrador. Verificado en la VM: respaldo → borrar
  buzón → restaurar → la cuenta entra con su contraseña y conserva su correo.
- **`/etc` con dueño `asterisk`** en la VM (`rpm -V filesystem`): escalada a root para
  el usuario de la web. No se encontró la causa en el código (el motor de tlaniaPBX
  se niega explícitamente a entregar `/etc`; otra sesión trabajaba en la VM al mismo
  tiempo). Se restauró a `root:root` y la etapa 10 de `tests/real-server` ahora falla
  si un directorio del sistema no es de root.

## Pendientes menores (2026-11-19)

| Punto | Resultado |
|---|---|
| Envío de correo desde clientes fuera de la red | email_admin 5.0.0-14 + security 5.0.0-16: servicio *submission* en el puerto 587 (STARTTLS obligatorio, usuario `buzón@dominio` y contraseña del buzón). Probado desde la LAN: sin TLS 530, sin login 554, clave mala 535, clave buena 235 y reenvío 250; el puerto 25 sigue sin AUTH |
| Revocar autorizaciones de portknock con error | security 5.0.0-15: muestra el formulario con el error (antes, página en blanco) |
| Ayuda de Let's Encrypt | Un solo dominio, como acepta el formulario |
| ping: "Invalid host" sin traducir | system 5.0.0-23 |
| Scripts de migración con `mysqlrootpwd = x` | system 5.0.0-23: se aceptan espacios alrededor de `=` |
| Registro de depuración de wakeup.agi | pbx 5.0.0-15: apagado por defecto |
| Nombres de grabación terminados en salto de línea | pbx 5.0.0-15: rechazados |
| Visor del log de Asterisk sin color en INFO | reports 5.0.0-9 |
| Crons de vacaciones y antispam tras desinstalar | email_admin 5.0.0-15: se borran |
| Montajes FAT del spool con `dosfs_t` | storage 4.0.0-5: `context=` con la etiqueta del spool |

Sin cambio, con motivo: la base de endpointconfig2 queda al desinstalar (el borrado no
respalda antes), las filas de OpenFire/MGCP del firewall (quitarlas renumeraría reglas
existentes), el panel con Ember 1.5 (rediseño, no arreglo menor) y la licencia de
portknock (upstream solo dice "GPL", sin versión: decisión del dueño del proyecto).

## Validaciones con llamadas reales (2026-11-19)

| Punto | Resultado |
|---|---|
| Cabeceras SIP (`Alert-Info`) | El `Alert-Info` de un grupo de timbrado llega en el INVITE real a cada miembro, y también cuando la llamada pasa por el sígueme de un miembro (`7905#`, canales Local FMPR/FMGL). Etapa 05 `rg` y `followme` |
| Inyección de comandos en fax | Fax real (SendFAX → ReceiveFAX) con identificador de llamada `x$(touch …)y` y `` `touch …` ``: `fax2mail.php` corrió y mandó el correo, no se ejecutó ningún comando. `tests/real-server/fax_td17.sh` instala el módulo (que `install_amp` no instalaba entonces) solo durante la prueba |
| MeetMe en `cbmysql.conf` | Inerte: nada lo lee en Asterisk 24; las conferencias reservadas usan ConfBridge |

Las pruebas destaparon tres fallas que no tenían que ver con las llamadas:

- **Sígueme no abría en español**: la traducción `"Modificar %s %S"` hace que `sprintf()` lance
  `ValueError` en PHP 8 y la página se corta tras el título. Se corrigieron siete traducciones así
  (findmefollow es/pt_BR, customcontexts pt_BR, ringgroups he_IL, amp ru_RU) y
  `framework/tests/i18n_printf_test.php` revisa todos los `.po` (2253 textos con formato).
- **Dashboard de tlaniaPBX**: cada refresco AJAX fallaba (`Undefined constant
  NOTIFICATION_TYPE_CRITICAL`, 106 veces en el log). Corregido en tlaniaPBX 2.12.0-13.
- **Portugués (br)**: `sec_advanced_settings` (security 5.0.0-17) y `asterisk_log` (reports
  5.0.0-10) tenían errores de sintaxis en su `br.lang`; todo el módulo fallaba en ese idioma.
  Las pruebas de empaquetado ahora compilan cada `.lang`.

Nota: el arnés usaba 7904 para el sígueme; 7904 es ahora el teléfono físico, así que el sígueme
de prueba pasó a 7905.

## Dashboard y teléfonos Digium (2026-11-19)

| Punto | Resultado |
|---|---|
| Lecturas de `/proc` en EL10 | Correctas: carga, CPU (0 % en reposo, 100 % con carga), memoria, swap, discos y red coinciden con el sistema. Las tasas de red marcaban 0 con refrescos de 10 s o más (la configuración ofrece de 6 a 600 s); corregido en tlaniaPBX 2.12.0-14 y comprobado con 20 s entre lecturas (7,2 MB/s) |
| `res_digium_phone` | Existe para Asterisk 24 (DPMA 3.6.13, x86_64). `digium_phones` viene en el RPM y se instala a mano; sin teléfonos serie D no hay prueba funcional |

**Incidente del laboratorio**: el teléfono GXP1610 estaba aprovisionado sobre la extensión
"GUITEST 7904", que la limpieza de la batería borraba. Se recreó la 7904 como "GXP1610 lab phone"
(contraseña nueva en `/root/tlania-install/phone_7904_secret`, 0600) y se reaprovisionó; la
batería ahora usa 7907 y nunca toca `PHONE_EXT` (7904 por defecto).


## Módulos que `install_amp` no instalaba (2026-11-19)

El RPM traía 78 módulos y `install_amp` instalaba 60. Los otros 18 se probaron uno por uno
en la VM (copiados de `/usr/src/tlaniaPBX`, `module_admin install`, aplicar cambios): los 18
instalan y la configuración se aplica sin error.

| Punto | Resultado |
|---|---|
| Actualización a tlaniaPBX 2.12.0-15 | Instala los 16 nuevos una vez (`admin.pkg_modules_batch` = 1); `motif` y `digium_phones` no; 76 módulos habilitados |
| Páginas dentro de Tlania | Las 12 páginas de esos módulos abren con el usuario de Tlania, sin errores PHP. Antes respondían "No encontrado": el login de Tlania solo da acceso a módulos con `<embedcategory>` |
| Módulo borrado | `phpinfo` borrado con Module Admin no vuelve al correr `install_amp` de nuevo; reinstalado a mano |
| Códigos de función nuevos | `*34`/`*35` (dictate), `666` (fax), `411` (pbdirectory): sin choques con los existentes |
| Registros | Sin avisos PHP nuevos (se corrigieron dos del módulo `fax`) y 0 AVC de SELinux |
| Batería completa (etapas 00–06, 09–11) | Todo PASS con los 76 módulos instalados; el teléfono 7904 sigue registrado |

`install_amp` corrido a mano con `umask 077` fallaba: escribía `installed-config.md5` en 0600 y
después, como usuario asterisk, no lo podía copiar. Corregido en 2.12.0-16 (el archivo queda
0644).

La etapa 11 comparaba la tabla nft completa antes y después de agregar y quitar una regla, y
fallaba siempre que hubiera un elemento con tiempo de expiración (la lista blanca del teléfono):
el `expires …` cambia cada segundo. Ahora se ignora ese contador y, si hay diferencia, la prueba
muestra el diff.

## DAHDI sin tarjeta (2026-11-19)

Prueba en la VM, con el kernel en ejecución (`6.12.0-264.16.1.el10_3`, SELinux enforcing, sin
*lockdown*), compilando fuera del sistema y cargando con `insmod`; al terminar se descargaron los
módulos y se borró todo.

| Punto | Resultado |
|---|---|
| Compilación | `dahdi-linux` 3.4.0 con la serie de 8 parches contra `kernel-devel` del kernel en ejecución: 33 `.ko`, `vermagic` igual al del kernel |
| Carga | `dahdi.ko`: versión 3.4.0, "Telephony Interface Registered on major 196", dispositivos `/dev/dahdi/{ctl,channel,timer,pseudo}`; solo los avisos esperados de módulo sin firmar |
| Spans | `dahdi_dynamic` y `dahdi_dynamic_loc` crean dos spans de 24 canales enlazados (`dynamic=loc,1:1` y `1:2`); `dahdi_cfg` configura 48 canales; `dahdi_scan` los lista con `active=yes` y `alarms=OK`. Una línea `span=` no corresponde a un span dinámico |
| GUI | La página `dahdi` carga (HTTP 200) con los spans como `23/24 (DYNAM)`; el usuario del web necesita acceso a `/dev/dahdi/ctl` (lo da una regla de udev en una instalación real) |
| Descarga | `dahdi_cfg -s` y `rmmod` de los tres módulos sin errores; "Telephony Interface Unloaded" |
| Kernel y SELinux | 0 oops, 0 avisos de kernel, 0 rechazos AVC |

La prueba destapó dos defectos en la VM, ambos corregidos y con prueba: la página `dahdi` llenaba
el log de avisos de PHP 8 con cualquier span nuevo (`framing`, `coding` y `additional_groups`
aún no guardados; `2.12.0-17`) y `core` escribía `stir_shaken=off`, que Asterisk 24 ya no soporta,
con un aviso por endpoint en cada recarga (`2.12.0-18`).

No se probaron los drivers de las tarjetas (`wct4xxp`, `wctdm`, `wcte13xp`...): necesitan hardware.

## Llamada saliente real por una pasarela SIP (2026-11-19)

Una sola llamada de la batería (`PSTN=1`, `T05=outbound`): la extensión 7901 llama por una ruta
creada en la GUI (`GUITEST-OUT`) a un número de la red telefónica, a través de una troncal PJSIP
hacia el GXW4104 del laboratorio (firmware 1.4.1.5), que la saca por una línea FXO. La llamada se
cortó sola a los pocos segundos.

| Punto | Resultado |
|---|---|
| Alcance de la pasarela | `OPTIONS` desde la VM: `200 OK`; la troncal queda `Avail` (2 ms) |
| Llamada | `ANSWERED`, 21 s de duración y 12 s hablados, canal `PJSIP/gw160`; el destino la recibió |
| SIP | `INVITE` aceptado por la pasarela; `BYE` con `Reason: Q.850;cause=16` al colgar |

La primera tentativa no marcó: `trunk2` se creó solo para recibir (la pasarela se registra con
nosotros: autenticación `inbound`, registro `receive`, sin servidor) y Asterisk no tenía a dónde
enviar el `INVITE` ("Could not create dialog to invalid URI"). Para marcar hace falta una troncal
con servidor: `gw160` (autenticación `none`, registro `none`, servidor = IP de la pasarela).

La llamada destapó dos errores del log, corregidos y con prueba (`2.12.0-19`): `core` escribía una
sección `auth` con contraseña vacía para una troncal sin autenticación (Asterisk 24 la rechaza con
un `ERROR` en cada carga) y el AGI de `trunkbalance` respondía "Unknown database type: mysqli" en
cada llamada saliente y nunca leía sus reglas.

## WebRTC con un navegador real (2026-11-19)

Prueba con Chromium 157 sin cabeza (micrófono y cámara falsos) y el cliente JsSIP 3.10.1, corriendo
en la máquina de desarrollo contra la VM por la red (`wss://<ip de la VM de pruebas>:8089/ws`). Usa la
extensión 7906, la "PJSIP WebRTC" que crea la etapa 01 de la batería. Está en
`tests/real-server/webrtc/` (`run.sh`).

| Punto | Resultado |
|---|---|
| Registro | `REGISTER` por WSS: contacto `transport=ws` agregado, endpoint `Reachable` (101 ms) |
| Llamada | al `*43` (prueba de eco): `200 OK` + `ACK`; CDR `7906 → *43 ANSWERED` |
| SDP | oferta `UDP/TLS/RTP/SAVPF` con `a=setup:actpass` (DTLS), respuesta `a=setup:active`; códec PCMU |
| Medio | 298 paquetes enviados y 248 recibidos; DTLS `connected`, cifrado `SRTP_AES128_CM_HMAC_SHA1_80`; ICE `connected` (par candidato exitoso) |
| Servidor | sin avisos ni errores nuevos y 0 AVC de SELinux |

Hasta ahora la batería solo comprobaba el registro por WSS con un cliente propio (`ws_sip.py`); esta
prueba cubre el medio (ICE y DTLS-SRTP) con una pila WebRTC de verdad.

Tres detalles del navegador de pruebas (no del servidor): Chromium bloquea desde `about:blank` las
conexiones a IPs de la red local (`ERR_BLOCKED_BY_LOCAL_NETWORK_ACCESS_CHECKS`; se desactiva esa
verificación solo en ese navegador), `about:blank` no es un contexto seguro y no tiene
`getUserMedia` (la página se sirve desde `http://localhost`) y el certificado de la VM es
autofirmado con `CN=localhost` (se aceptan certificados inseguros).

